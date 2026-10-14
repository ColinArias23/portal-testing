<?php

namespace App\Services\Dtr;

use App\Enums\DtrScheduleStatus;
use App\Exceptions\Dtr\DtrException;
use App\Models\DtrSchedule;
use App\Models\DtrScheduleEntry;
use App\Models\DtrShift;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ShiftService
{
    public function forEmployee(int $employeeId): ?DtrShift
    {
        return $this->forEmployeeOn($employeeId, CarbonImmutable::now((string) config('dtr.timezone'))->toDateString());
    }

    public function forEmployeeOn(int $employeeId, string $workDate): ?DtrShift
    {
        $entry = DtrScheduleEntry::query()
            ->where('employee_id', $employeeId)
            ->where('work_date', $workDate)
            ->whereIn(
                'schedule_id',
                DtrSchedule::query()->where('status', DtrScheduleStatus::Approved->value)->select('id'),
            )
            ->with('shift')
            ->orderByDesc('id')
            ->first();

        return $entry?->shift ?? $this->default();
    }

    public function default(): ?DtrShift
    {
        return DtrShift::query()
            ->where('is_default', true)
            ->where('is_active', true)
            ->orderBy('id')
            ->first();
    }

    public function snapshot(?DtrShift $shift): array
    {
        return [
            'shift_id'            => $shift?->id,
            'shift_start'         => $shift?->start_time,
            'shift_end'           => $shift?->end_time,
            'shift_grace_minutes' => $shift?->grace_minutes ?? 0,
        ];
    }

    public function create(array $data, ?int $createdBy = null, bool $isAdmin = true): DtrShift
    {
        return DB::transaction(function () use ($data, $createdBy, $isAdmin) {
            $this->lockDefaults();

            $attributes = $this->attributes($data) + ['created_by' => $createdBy];

            if (! $isAdmin || $attributes['department_id'] !== null) {
                $attributes['is_default'] = false;
            }

            $shift = DtrShift::create($attributes);

            if ($shift->is_default) {
                $this->clearOtherDefaults($shift);
            }

            return $shift;
        });
    }

    public function update(DtrShift $shift, array $data, bool $isAdmin = true): DtrShift
    {
        return DB::transaction(function () use ($shift, $data, $isAdmin) {
            $this->lockDefaults();

            $row = DtrShift::query()->whereKey($shift->getKey())->lockForUpdate()->firstOrFail();
            $attributes = $this->attributes($data);

            $attributes['department_id'] = $row->department_id;

            if ($row->department_id !== null) {
                $attributes['is_default'] = false;
            }

            if (! $isAdmin) {
                $attributes['is_default'] = $row->is_default;

                if ($row->is_default && ! $attributes['is_active']) {
                    throw new DtrException('The default shift must stay active.', 422);
                }

                if ($this->definitionChanged($row, $attributes) && $this->isInUse($row)) {
                    throw new DtrException(
                        'This shift is already scheduled or used in attendance. Deactivate it and add a new shift instead.',
                        409,
                    );
                }
            }

            $row->update($attributes);

            if ($row->is_default) {
                $this->clearOtherDefaults($row);
            }

            return $row;
        });
    }

    public function delete(DtrShift $shift): void
    {
        DB::transaction(function () use ($shift) {
            $row = DtrShift::query()->whereKey($shift->getKey())->lockForUpdate()->firstOrFail();

            if ($this->isInUse($row)) {
                throw new DtrException('This shift is already in use. Deactivate it instead of deleting it.', 409);
            }

            $row->delete();
        });
    }

    public function label(?DtrShift $shift): ?array
    {
        return $shift ? [
            'id'    => $shift->id,
            'name'  => $shift->name,
            'start' => $shift->start_time,
            'end'   => $shift->end_time,
        ] : null;
    }

    private function attributes(array $data): array
    {
        return [
            'name'          => trim($data['name']),
            'start_time'    => $data['start_time'].':00',
            'end_time'      => $data['end_time'].':00',
            'grace_minutes' => (int) config('dtr.shift.default_grace_minutes'),
            'is_default'    => (bool) ($data['is_default'] ?? false),
            'is_active'     => (bool) ($data['is_active'] ?? true),
            'department_id' => isset($data['department_id']) ? (int) $data['department_id'] : null,
        ];
    }

    private function isInUse(DtrShift $shift): bool
    {
        return $shift->scheduleEntries()->exists()
            || $shift->employeeShifts()->exists()
            || $shift->attendances()->exists();
    }

    private function definitionChanged(DtrShift $row, array $attributes): bool
    {
        return $row->name !== $attributes['name']
            || substr($row->start_time, 0, 5) !== substr($attributes['start_time'], 0, 5)
            || substr($row->end_time, 0, 5) !== substr($attributes['end_time'], 0, 5);
    }

    private function lockDefaults(): void
    {
        DtrShift::query()->where('is_default', true)->lockForUpdate()->get(['id']);
    }

    private function clearOtherDefaults(DtrShift $keep): void
    {
        DtrShift::query()
            ->where('is_default', true)
            ->whereKeyNot($keep->getKey())
            ->update(['is_default' => false]);
    }
}