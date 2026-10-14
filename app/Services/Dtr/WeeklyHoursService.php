<?php

namespace App\Services\Dtr;

use App\Exceptions\Dtr\DtrException;
use App\Models\DtrShift;
use App\Models\Employee;
use App\Support\Dtr\WeeklyHours;
use DateTimeImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class WeeklyHoursService
{
    public function limitMinutes(): int
    {
        return max(0, (int) config('dtr.schedule.weekly_limit_hours', 40)) * 60;
    }

    public function minutesFor(string $startTime, string $endTime): int
    {
        return WeeklyHours::shiftMinutes(
            $startTime,
            $endTime,
            (int) config('dtr.schedule.lunch_minutes', 60),
            (int) config('dtr.schedule.lunch_threshold_minutes', 480),
        );
    }

    public function externalMinutes(array $employeeIds, string $periodStart, string $periodEnd, int $excludeScheduleId): array
    {
        $employeeIds = array_values(array_unique(array_map('intval', $employeeIds)));

        if ($employeeIds === []) {
            return [];
        }

        $from = WeeklyHours::weekStart($periodStart);
        $to   = WeeklyHours::weekEnd($periodEnd);
        $out  = [];

        foreach (array_chunk($employeeIds, 500) as $chunk) {
            $rows = DB::table('dtr_schedule_entries as e')
                ->join('dtr_shifts as s', 's.id', '=', 'e.shift_id')
                ->where('e.schedule_id', '!=', $excludeScheduleId)
                ->whereIn('e.employee_id', $chunk)
                ->whereBetween('e.work_date', [$from, $to])
                ->get(['e.employee_id', 'e.work_date', 's.start_time', 's.end_time']);

            foreach ($rows as $row) {
                $key       = $row->employee_id.'|'.WeeklyHours::weekStart(substr((string) $row->work_date, 0, 10));
                $out[$key] = ($out[$key] ?? 0) + $this->minutesFor($row->start_time, $row->end_time);
            }
        }

        return $out;
    }

    public function assertSchedule(int $scheduleId, Collection $incoming, Collection $existing, string $periodStart, string $periodEnd): void
    {
        $minutes = $this->minutesByShift(
            $incoming->pluck('shift_id')->merge($existing->pluck('shift_id'))->unique()->all(),
        );

        $new = [];
        $old = [];

        foreach ($incoming as $entry) {
            $key       = $entry['employee_id'].'|'.WeeklyHours::weekStart($entry['work_date']);
            $new[$key] = ($new[$key] ?? 0) + ($minutes[(int) $entry['shift_id']] ?? 0);
        }

        foreach ($existing as $entry) {
            $key       = $entry->employee_id.'|'.WeeklyHours::weekStart($entry->work_date->toDateString());
            $old[$key] = ($old[$key] ?? 0) + ($minutes[(int) $entry->shift_id] ?? 0);
        }

        $employeeIds = $incoming->pluck('employee_id')->merge($existing->pluck('employee_id'))->unique()->all();
        $external    = $this->externalMinutes($employeeIds, $periodStart, $periodEnd, $scheduleId);
        $limit       = $this->limitMinutes();
        $offenders   = [];

        foreach ($new as $key => $weekMinutes) {
            $total    = $weekMinutes + ($external[$key] ?? 0);
            $previous = ($old[$key] ?? 0) + ($external[$key] ?? 0);

            if ($total > $limit && $total > $previous) {
                $offenders[$key] = $total;
            }
        }

        $this->throwIfAny($offenders, $limit);
    }

    public function assertChange(int $employeeId, string $workDate, ?int $fromShiftId, int $toShiftId): void
    {
        $weekStart = WeeklyHours::weekStart($workDate);

        $rows = DB::table('dtr_schedule_entries as e')
            ->join('dtr_shifts as s', 's.id', '=', 'e.shift_id')
            ->where('e.employee_id', $employeeId)
            ->whereBetween('e.work_date', [$weekStart, WeeklyHours::weekEnd($workDate)])
            ->get(['s.start_time', 's.end_time']);

        $current = 0;
        foreach ($rows as $row) {
            $current += $this->minutesFor($row->start_time, $row->end_time);
        }

        $minutes = $this->minutesByShift(array_values(array_filter([$fromShiftId, $toShiftId])));
        $next    = $current - ($fromShiftId ? ($minutes[$fromShiftId] ?? 0) : 0) + ($minutes[$toShiftId] ?? 0);
        $limit   = $this->limitMinutes();

        if ($next > $limit && $next > $current) {
            $this->throwIfAny([$employeeId.'|'.$weekStart => $next], $limit);
        }
    }

    private function minutesByShift(array $shiftIds): array
    {
        if ($shiftIds === []) {
            return [];
        }

        return DtrShift::query()
            ->whereIn('id', $shiftIds)
            ->get(['id', 'start_time', 'end_time'])
            ->mapWithKeys(fn (DtrShift $s) => [(int) $s->id => $this->minutesFor($s->start_time, $s->end_time)])
            ->all();
    }

    private function throwIfAny(array $offenders, int $limit): void
    {
        if ($offenders === []) {
            return;
        }

        $ids   = array_unique(array_map(fn (string $key) => (int) explode('|', $key)[0], array_keys($offenders)));
        $names = Employee::query()->whereIn('id', $ids)->get()->keyBy('id');
        $lines = [];

        foreach (array_slice($offenders, 0, 3, true) as $key => $total) {
            [$employeeId, $weekStart] = explode('|', $key);

            $from = new DateTimeImmutable($weekStart);
            $to   = $from->modify('+6 days');
            $name = $names->get((int) $employeeId)?->full_name ?? 'An employee';

            $lines[] = sprintf(
                '%s would have %s hrs in the week of %s - %s',
                $name,
                WeeklyHours::formatHours($total),
                $from->format('M j'),
                $to->format('M j'),
            );
        }

        $more = count($offenders) - count($lines);

        throw new DtrException(
            implode('; ', $lines)
            .($more > 0 ? "; and {$more} more" : '')
            .'. The maximum is '.WeeklyHours::formatHours($limit).' hrs per week (Monday to Sunday).',
            422,
        );
    }
}