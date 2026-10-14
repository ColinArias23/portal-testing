<?php

namespace App\Services\Dtr;

use App\Enums\DtrChangeOffStatus;
use App\Enums\DtrScheduleStatus;
use App\Exceptions\Dtr\DtrException;
use App\Models\ActivityLog;
use App\Models\Department;
use App\Models\DtrChangeOff;
use App\Models\DtrSchedule;
use App\Models\DtrScheduleEntry;
use App\Models\DtrShift;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ChangeOffService
{
    public function __construct(
        private readonly ScheduleService $schedules,
        private readonly WeeklyHoursService $weeklyHours,
    )
    {
    }

    public function list(User $user, Department $department, int $month, int $year): array
    {
        $canEdit = $this->schedules->canEdit($user, $department);

        if (! $canEdit && ! $this->schedules->canViewAll($user)) {
            throw new DtrException('You are not allowed to view change-offs for this department.', 403);
        }

        [$start] = $this->schedules->period($month, $year);

        $schedule = DtrSchedule::query()
            ->where('department_id', $department->id)
            ->where('period_start', $start->toDateString())
            ->first();

        if (! $schedule) {
            return [];
        }

        return DtrChangeOff::query()
            ->where('schedule_id', $schedule->id)
            ->with(['employee', 'fromShift', 'toShift', 'requester', 'decider'])
            ->orderByDesc('id')
            ->get()
            ->map(fn (DtrChangeOff $changeOff) => $this->present($changeOff, $user, $canEdit))
            ->all();
    }

    public function request(
        User $user,
        DtrSchedule $schedule,
        int $employeeId,
        string $workDate,
        int $toShiftId,
        string $reason,
        ?string $ip = null,
        ?string $userAgent = null,
    ): DtrChangeOff {
        $department = $schedule->department()->firstOrFail();

        if (! $this->schedules->canEdit($user, $department)) {
            throw new DtrException('Only the department head or a designated scheduler can file a change-off.', 403);
        }

        return DB::transaction(function () use ($user, $schedule, $department, $employeeId, $workDate, $toShiftId, $reason, $ip, $userAgent) {
            $row = DtrSchedule::query()->whereKey($schedule->getKey())->lockForUpdate()->firstOrFail();

            if ($row->status !== DtrScheduleStatus::Approved) {
                throw new DtrException('A change-off can only be filed on an approved schedule.', 409);
            }

            if ($workDate < $row->period_start->toDateString() || $workDate > $row->period_end->toDateString()) {
                throw new DtrException("{$workDate} is outside this schedule's cutoff.", 422);
            }

            if (! $this->schedules->staff($department)->contains('id', $employeeId)) {
                throw new DtrException('The employee is not assigned to this department.', 422);
            }

            $toShift = DtrShift::query()
                ->availableToDepartment($department->id)
                ->whereKey($toShiftId)
                ->first();

            if (! $toShift || ! $toShift->is_active) {
                throw new DtrException('The selected shift is not available to this department.', 422);
            }

            $current = $this->entryFor($row->id, $employeeId, $workDate);

            if ((int) $current?->shift_id === $toShiftId) {
                throw new DtrException('The employee is already on that shift for this date.', 422);
            }

            $this->weeklyHours->assertChange($employeeId, $workDate, $current?->shift_id ? (int) $current->shift_id : null, $toShiftId);

            $alreadyPending = DtrChangeOff::query()
                ->where('schedule_id', $row->id)
                ->where('employee_id', $employeeId)
                ->whereDate('work_date', $workDate)
                ->where('status', DtrChangeOffStatus::Pending)
                ->exists();

            if ($alreadyPending) {
                throw new DtrException('There is already a pending change-off for this employee and date.', 409);
            }

            $changeOff = DtrChangeOff::query()->create([
                'schedule_id'   => $row->id,
                'department_id' => $department->id,
                'employee_id'   => $employeeId,
                'work_date'     => $workDate,
                'from_shift_id' => $current?->shift_id,
                'to_shift_id'   => $toShiftId,
                'reason'        => trim($reason),
                'status'        => DtrChangeOffStatus::Pending,
                'requested_by'  => $user->id,
            ]);

            $this->audit('dtr.schedule.change_off.requested', $changeOff, $user, [], $ip, $userAgent);

            return $changeOff;
        });
    }

    public function approve(User $user, DtrChangeOff $changeOff, ?string $ip = null, ?string $userAgent = null): array
    {
        return DB::transaction(function () use ($user, $changeOff, $ip, $userAgent) {
            $schedule = DtrSchedule::query()->whereKey($changeOff->schedule_id)->lockForUpdate()->firstOrFail();
            $row      = $this->lockPending($changeOff);

            $this->assertCanDecide($user, $row);

            if ($schedule->status !== DtrScheduleStatus::Approved) {
                throw new DtrException('This schedule is no longer approved, so the change-off cannot be applied.', 409);
            }

            $toShift = DtrShift::query()
                ->availableToDepartment($row->department_id)
                ->whereKey($row->to_shift_id)
                ->first();

            if (! $toShift || ! $toShift->is_active) {
                throw new DtrException('The requested shift is no longer available.', 422);
            }

            $workDate = $row->work_date->toDateString();
            $entry    = DtrScheduleEntry::query()
                ->where('schedule_id', $schedule->id)
                ->where('employee_id', $row->employee_id)
                ->where('work_date', $workDate)
                ->lockForUpdate()
                ->first();

            if ((int) $entry?->shift_id !== (int) $row->from_shift_id) {
                throw new DtrException('The schedule for this date changed after the change-off was filed. File it again.', 409);
            }

            $this->weeklyHours->assertChange((int) $row->employee_id, $workDate, $entry?->shift_id ? (int) $entry->shift_id : null, (int) $toShift->id);

            $now = now();

            DtrScheduleEntry::upsert(
                [[
                    'schedule_id' => $schedule->id,
                    'employee_id' => $row->employee_id,
                    'work_date'   => $workDate,
                    'shift_id'    => $toShift->id,
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ]],
                ['schedule_id', 'employee_id', 'work_date'],
                ['shift_id', 'updated_at'],
            );

            $recordsUpdated = DB::table('dtr_attendances')
                ->where('employee_id', $row->employee_id)
                ->where('work_date', $workDate)
                ->update([
                    'shift_id'            => $toShift->id,
                    'shift_start'         => $toShift->start_time,
                    'shift_end'           => $toShift->end_time,
                    'shift_grace_minutes' => $toShift->grace_minutes,
                    'updated_at'          => $now,
                ]);

            $row->update([
                'status'     => DtrChangeOffStatus::Approved,
                'decided_by' => $user->id,
                'decided_at' => $now,
            ]);

            $this->audit('dtr.schedule.change_off.approved', $row, $user, [
                'records_updated' => $recordsUpdated,
            ], $ip, $userAgent);

            return ['change_off' => $row, 'records_updated' => $recordsUpdated];
        });
    }

    public function reject(User $user, DtrChangeOff $changeOff, string $remarks, ?string $ip = null, ?string $userAgent = null): DtrChangeOff
    {
        return DB::transaction(function () use ($user, $changeOff, $remarks, $ip, $userAgent) {
            DtrSchedule::query()->whereKey($changeOff->schedule_id)->lockForUpdate()->firstOrFail();
            $row = $this->lockPending($changeOff);

            $this->assertCanDecide($user, $row);

            $row->update([
                'status'           => DtrChangeOffStatus::Rejected,
                'decided_by'       => $user->id,
                'decided_at'       => now(),
                'decision_remarks' => trim($remarks),
            ]);

            $this->audit('dtr.schedule.change_off.rejected', $row, $user, [
                'remarks' => $row->decision_remarks,
            ], $ip, $userAgent);

            return $row;
        });
    }

    private function lockPending(DtrChangeOff $changeOff): DtrChangeOff
    {
        $row = DtrChangeOff::query()->whereKey($changeOff->getKey())->lockForUpdate()->firstOrFail();

        if ($row->status !== DtrChangeOffStatus::Pending) {
            throw new DtrException('This change-off was already decided.', 409);
        }

        return $row;
    }

    private function assertCanDecide(User $user, DtrChangeOff $changeOff): void
    {
        $department = Department::query()->findOrFail($changeOff->department_id);

        if (! $this->schedules->canEdit($user, $department)) {
            throw new DtrException('Only the department head or a designated scheduler can decide a change-off.', 403);
        }

        if (! $this->canDecideOwnership($user, $changeOff)) {
            throw new DtrException('A change-off needs a second person to approve it. You cannot decide one you filed or one for your own shift.', 403);
        }
    }

    private function canDecideOwnership(User $user, DtrChangeOff $changeOff): bool
    {
        if ((int) $changeOff->requested_by === (int) $user->id) {
            return false;
        }

        return ! $user->employee_id || (int) $changeOff->employee_id !== (int) $user->employee_id;
    }

    private function entryFor(int $scheduleId, int $employeeId, string $workDate): ?DtrScheduleEntry
    {
        return DtrScheduleEntry::query()
            ->where('schedule_id', $scheduleId)
            ->where('employee_id', $employeeId)
            ->where('work_date', $workDate)
            ->first();
    }

    private function present(DtrChangeOff $changeOff, User $user, bool $canEdit): array
    {
        $isPending = $changeOff->status === DtrChangeOffStatus::Pending;

        return [
            'id'               => $changeOff->id,
            'employee'         => [
                'id'              => $changeOff->employee_id,
                'employee_number' => $changeOff->employee?->employee_number,
                'name'            => $changeOff->employee?->full_name,
            ],
            'work_date'        => $changeOff->work_date->toDateString(),
            'from_shift'       => $this->shiftSummary($changeOff->fromShift),
            'to_shift'         => $this->shiftSummary($changeOff->toShift),
            'reason'           => $changeOff->reason,
            'status'           => $changeOff->status->value,
            'requested_by'     => $changeOff->requester?->name,
            'requested_at'     => $changeOff->created_at?->toIso8601String(),
            'decided_by'       => $changeOff->decider?->name,
            'decided_at'       => $changeOff->decided_at?->toIso8601String(),
            'decision_remarks' => $changeOff->decision_remarks,
            'can_decide'       => $isPending && $canEdit && $this->canDecideOwnership($user, $changeOff),
        ];
    }

    private function shiftSummary(?DtrShift $shift): ?array
    {
        if (! $shift) {
            return null;
        }

        return [
            'id'         => $shift->id,
            'name'       => $shift->name,
            'start_time' => substr($shift->start_time, 0, 5),
            'end_time'   => substr($shift->end_time, 0, 5),
        ];
    }

    private function audit(string $action, DtrChangeOff $changeOff, User $actor, array $extra, ?string $ip, ?string $userAgent): void
    {
        $changeOff->loadMissing(['department', 'employee', 'fromShift', 'toShift', 'requester', 'schedule']);

        ActivityLog::record(
            action: $action,
            userId: $actor->id,
            subjectType: DtrChangeOff::class,
            subjectId: $changeOff->id,
            subjectLabel: $changeOff->department?->name,
            payload: $extra + [
                'employee'     => $changeOff->employee?->full_name,
                'work_date'    => $changeOff->work_date->toDateString(),
                'from_shift'   => $this->shiftSummary($changeOff->fromShift),
                'to_shift'     => $this->shiftSummary($changeOff->toShift),
                'requested_by' => $changeOff->requester?->name,
                'approved_by'  => $action === 'dtr.schedule.change_off.approved' ? $actor->name : null,
                'reason'       => $changeOff->reason,
                'period'       => $changeOff->schedule->period_start->toDateString().' to '.$changeOff->schedule->period_end->toDateString(),
            ],
            ip: $ip,
            userAgent: $userAgent,
        );
    }
}