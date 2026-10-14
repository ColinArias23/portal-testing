<?php

namespace App\Services\Dtr;

use App\Enums\DtrScheduleStatus;
use App\Exceptions\Dtr\DtrException;
use App\Models\Department;
use App\Models\DtrDepartmentScheduler;
use App\Models\DtrSchedule;
use App\Models\DtrScheduleEntry;
use App\Models\DtrShift;
use App\Models\Employee;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ScheduleService
{
    public const PERM_VIEW    = 'dtr.schedule.view';
    public const PERM_MANAGE  = 'dtr.schedule.manage';
    public const PERM_APPROVE = 'dtr.schedule.approve';
    public const PERM_VIEW_OWN = 'dtr.schedule.view.own';

    public function __construct(private readonly WeeklyHoursService $weeklyHours)
    {
    }

    public function period(int $month, int $year): array
    {
        $end   = CarbonImmutable::create($year, $month, 25)->startOfDay();
        $start = CarbonImmutable::create($year, $month, 1)->subMonthNoOverflow()->day(26)->startOfDay();

        return [$start, $end];
    }

    public function isDepartmentHead(User $user): bool
    {
        return $this->headedDepartmentIds($user) !== [];
    }

    public function overview(User $user, int $month, int $year): array
    {
        [$start, $end] = $this->period($month, $year);

        $query = Department::query()
            ->with('head')
            ->whereNotNull('head_employee_id')
            ->orderBy('name');

        $editableIds = $this->editableDepartmentIds($user);
        $viewAll     = $this->canViewAll($user);

        if (! $viewAll) {
            $query->whereIn('id', array_values(array_unique([
                ...$editableIds,
                ...$this->memberDepartmentIds($user),
            ])));
        }

        $departments = $query->get();
        $staffCounts = $this->staffCounts();

        $schedules = DtrSchedule::query()
            ->whereIn('department_id', $departments->pluck('id'))
            ->where('period_start', $start->toDateString())
            ->withCount('entries')
            ->get()
            ->keyBy('department_id');

        return [
            'period' => $this->periodPayload($start, $end, $month, $year),
            'data'   => $departments->map(function (Department $department) use ($schedules, $staffCounts, $editableIds) {
                $schedule = $schedules->get($department->id);

                return [
                    'id'              => $department->id,
                    'name'            => $department->name,
                    'code'            => $department->code,
                    'head'            => $department->head?->full_name,
                    'staff_count'     => $staffCounts[$department->id] ?? 0,
                    'can_edit'        => in_array($department->id, $editableIds, true),
                    'schedule_id'     => $schedule?->id,
                    'status'          => $schedule?->status->value ?? 'none',
                    'entries_count'   => (int) ($schedule?->entries_count ?? 0),
                    'submitted_at'    => $schedule?->submitted_at?->toIso8601String(),
                    'reviewed_at'     => $schedule?->reviewed_at?->toIso8601String(),
                ];
            })->values()->all(),
        ];
    }

    public function detail(User $user, Department $department, int $month, int $year): array
    {
        $this->assertCanView($user, $department);

        [$start, $end] = $this->period($month, $year);

        $schedule = $this->find($department->id, $start);
        $schedule?->load(['entries', 'submitter', 'reviewer']);

        $staff    = $this->staff($department);
        $staffIds = $staff->pluck('id')->all();
        $status   = $schedule?->status;

        $canManage = $this->canEdit($user, $department);
        $canEdit   = $canManage && ! ($status?->isLocked() ?? false);
        $canReview = $user->can(self::PERM_APPROVE) && $status === DtrScheduleStatus::Submitted;
        $restricted = $this->isRestrictedViewer($user, $department);

        $entries   = $schedule
            ? $schedule->entries->whereIn('employee_id', $staffIds)
            : collect();

        return [
            'department' => [
                'id'   => $department->id,
                'name' => $department->name,
                'head' => $department->head?->full_name,
                'head_employee_id' => $department->head_employee_id ? (int) $department->head_employee_id : null,
            ],
            'period'   => $this->periodPayload($start, $end, $month, $year),
            'schedule' => $schedule ? [
                'id'             => $schedule->id,
                'status'         => $schedule->status->value,
                'submitted_at'   => $schedule->submitted_at?->toIso8601String(),
                'submitted_by'   => $schedule->submitter?->name,
                'reviewed_at'    => $schedule->reviewed_at?->toIso8601String(),
                'reviewed_by'    => $schedule->reviewer?->name,
                'review_remarks' => $restricted ? null : $schedule->review_remarks,
            ] : null,
            'status'     => $status?->value ?? 'none',
            'staff'      => $staff->map(fn (Employee $e) => [
                'id'              => $e->id,
                'employee_number' => $e->employee_number,
                'name'            => $e->full_name,
            ])->values()->all(),
            'shifts'     => DtrShift::query()
                ->availableToDepartment($department->id)
                ->orderBy('start_time')->orderBy('name')
                ->get()
                ->map(fn (DtrShift $s) => [
                    'id'         => $s->id,
                    'name'       => $s->name,
                    'start_time' => substr($s->start_time, 0, 5),
                    'end_time'   => substr($s->end_time, 0, 5),
                    'is_active'  => $s->is_active,
                    'is_default' => $s->is_default,
                    'paid_minutes' => $this->weeklyHours->minutesFor($s->start_time, $s->end_time),
                ])->all(),
            'weekly_limit_minutes' => $this->weeklyHours->limitMinutes(),
            'external_week_minutes' => (object) $this->weeklyHours->externalMinutes(
                $staffIds,
                $start->toDateString(),
                $end->toDateString(),
                $schedule?->id ?? 0,
            ),
            'entries'    => $entries->map(fn (DtrScheduleEntry $e) => [
                'employee_id' => $e->employee_id,
                'work_date'   => $e->work_date->toDateString(),
                'shift_id'    => $e->shift_id,
            ])->values()->all(),
            'can_edit'   => $canEdit,
            'can_submit' => $canEdit
                && $schedule !== null
                && $status->canSubmit()
                && $entries->isNotEmpty(),
            'can_review' => $canReview,
            'can_request_change_off' => $canManage && $status === DtrScheduleStatus::Approved,
            'can_view_change_offs'   => $canManage || $this->canViewAll($user),
            'can_manage_schedulers'  => $this->isHeadOf($user, $department),
            'viewer_employee_id' => $user->employee_id ? (int) $user->employee_id : null,
        ];
    }

    public function save(User $user, Department $department, int $month, int $year, array $entries): array
    {
        $this->assertCanEdit($user, $department);

        [$start, $end] = $this->period($month, $year);

        $schedule = $this->find($department->id, $start);

        if (! $schedule && $entries === []) {
            return ['schedule' => null, 'added' => 0, 'updated' => 0, 'removed' => 0];
        }

        $schedule ??= DtrSchedule::query()->createOrFirst(
            ['department_id' => $department->id, 'period_start' => $start->toDateString()],
            [
                'period_end' => $end->toDateString(),
                'status'     => DtrScheduleStatus::Draft,
                'created_by' => $user->id,
            ],
        );

        return DB::transaction(function () use ($schedule, $department, $start, $end, $entries) {
            $row = DtrSchedule::query()->whereKey($schedule->getKey())->lockForUpdate()->firstOrFail();

            if ($row->status->isLocked()) {
                throw new DtrException('This schedule is waiting for HR review and cannot be edited right now.', 409);
            }

            $staffIds = $this->staff($department)->pluck('id')->all();

            $existing = DtrScheduleEntry::query()
                ->where('schedule_id', $row->id)
                ->whereIn('employee_id', $staffIds)
                ->get()
                ->keyBy(fn (DtrScheduleEntry $e) => $this->key($e->employee_id, $e->work_date->toDateString()));

            $incoming = $this->validatedEntries($department->id, $entries, $staffIds, $start, $end, $existing);

            $this->weeklyHours->assertSchedule($row->id, $incoming, $existing, $start->toDateString(), $end->toDateString());

            $removedIds = $existing->diffKeys($incoming)->pluck('id')->all();
            $now        = now();
            $rows       = [];
            $added      = 0;
            $updated    = 0;

            foreach ($incoming as $key => $entry) {
                $current = $existing->get($key);

                if (! $current) {
                    $added++;
                } elseif ((int) $current->shift_id !== $entry['shift_id']) {
                    $updated++;
                } else {
                    continue;
                }

                $rows[] = $entry + ['schedule_id' => $row->id, 'created_at' => $now, 'updated_at' => $now];
            }

            $removed = count($removedIds);

            if ($added + $updated + $removed === 0) {
                return ['schedule' => $row, 'added' => 0, 'updated' => 0, 'removed' => 0];
            }

            foreach (array_chunk($removedIds, 500) as $chunk) {
                DtrScheduleEntry::query()->whereIn('id', $chunk)->delete();
            }

            foreach (array_chunk($rows, 500) as $chunk) {
                DtrScheduleEntry::upsert($chunk, ['schedule_id', 'employee_id', 'work_date'], ['shift_id', 'updated_at']);
            }

            $wasApproved = $row->status === DtrScheduleStatus::Approved;

            if ($wasApproved) {
                $row->update([
                    'status'         => DtrScheduleStatus::Draft,
                    'reviewed_by'    => null,
                    'reviewed_at'    => null,
                    'review_remarks' => null,
                ]);
            }

            return [
                'schedule' => $row,
                'added'    => $added,
                'updated'  => $updated,
                'removed'  => $removed,
                'reverted' => $wasApproved,
            ];
        });
    }

    public function submit(User $user, DtrSchedule $schedule): DtrSchedule
    {
        $this->assertCanEdit($user, $schedule->department()->firstOrFail());

        return DB::transaction(function () use ($user, $schedule) {
            $row = DtrSchedule::query()->whereKey($schedule->getKey())->lockForUpdate()->firstOrFail();

            if (! $row->status->canSubmit()) {
                throw new DtrException('Only a draft or returned schedule can be submitted.', 409);
            }

            if (! $row->entries()->exists()) {
                throw new DtrException('Add at least one shift before submitting.', 422);
            }

            $row->update([
                'status'         => DtrScheduleStatus::Submitted,
                'submitted_by'   => $user->id,
                'submitted_at'   => now(),
                'reviewed_by'    => null,
                'reviewed_at'    => null,
                'review_remarks' => null,
            ]);

            return $row;
        });
    }

    public function approve(User $user, DtrSchedule $schedule): array
    {
        $this->assertCanReview($user);

        return DB::transaction(function () use ($user, $schedule) {
            $row = $this->lockSubmitted($schedule);

            $row->update([
                'status'         => DtrScheduleStatus::Approved,
                'reviewed_by'    => $user->id,
                'reviewed_at'    => now(),
                'review_remarks' => null,
            ]);

            return ['schedule' => $row, 'records_updated' => $this->applyToAttendance($row)];
        });
    }

    public function returnToHead(User $user, DtrSchedule $schedule, string $remarks): DtrSchedule
    {
        $this->assertCanReview($user);

        return DB::transaction(function () use ($user, $schedule, $remarks) {
            $row = $this->lockSubmitted($schedule);

            $row->update([
                'status'         => DtrScheduleStatus::Returned,
                'reviewed_by'    => $user->id,
                'reviewed_at'    => now(),
                'review_remarks' => trim($remarks),
            ]);

            return $row;
        });
    }

    private function lockSubmitted(DtrSchedule $schedule): DtrSchedule
    {
        $row = DtrSchedule::query()->whereKey($schedule->getKey())->lockForUpdate()->firstOrFail();

        if ($row->status !== DtrScheduleStatus::Submitted) {
            throw new DtrException('Only a submitted schedule can be reviewed.', 409);
        }

        return $row;
    }

    private function applyToAttendance(DtrSchedule $schedule): int
    {
        return DB::table('dtr_attendances')
            ->join('dtr_schedule_entries as e', function ($join) {
                $join->on('e.employee_id', '=', 'dtr_attendances.employee_id')
                    ->on('e.work_date', '=', 'dtr_attendances.work_date');
            })
            ->join('dtr_shifts as s', 's.id', '=', 'e.shift_id')
            ->where('e.schedule_id', $schedule->id)
            ->update([
                'dtr_attendances.shift_id'            => DB::raw('s.id'),
                'dtr_attendances.shift_start'         => DB::raw('s.start_time'),
                'dtr_attendances.shift_end'           => DB::raw('s.end_time'),
                'dtr_attendances.shift_grace_minutes' => DB::raw('s.grace_minutes'),
            ]);
    }

    private function validatedEntries(int $departmentId, array $entries, array $staffIds, CarbonImmutable $start, CarbonImmutable $end, Collection $existing): Collection
    {
        $staffLookup = array_flip($staffIds);
        $shifts      = DtrShift::query()->availableToDepartment($departmentId)->get(['id', 'is_active'])->keyBy('id');
        $from        = $start->toDateString();
        $to          = $end->toDateString();
        $incoming    = collect();

        foreach ($entries as $entry) {
            $employeeId = (int) $entry['employee_id'];
            $workDate   = (string) $entry['work_date'];
            $shiftId    = (int) $entry['shift_id'];
            $key        = $this->key($employeeId, $workDate);

            if (! isset($staffLookup[$employeeId])) {
                throw new DtrException('One of the employees is not assigned to this department.', 422);
            }

            if ($workDate < $from || $workDate > $to) {
                throw new DtrException("{$workDate} is outside the {$from} to {$to} cutoff.", 422);
            }

            $shift = $shifts->get($shiftId);

            if (! $shift) {
                throw new DtrException('One of the selected shifts is not available to this department.', 422);
            }

            $unchanged = (int) $existing->get($key)?->shift_id === $shiftId;

            if (! $shift->is_active && ! $unchanged) {
                throw new DtrException('One of the selected shifts is inactive.', 422);
            }

            if ($incoming->has($key)) {
                throw new DtrException('The same employee and date appear more than once.', 422);
            }

            $incoming->put($key, [
                'employee_id' => $employeeId,
                'work_date'   => $workDate,
                'shift_id'    => $shiftId,
            ]);
        }

        return $incoming;
    }

    private function find(int $departmentId, CarbonImmutable $start): ?DtrSchedule
    {
        return DtrSchedule::query()
            ->where('department_id', $departmentId)
            ->where('period_start', $start->toDateString())
            ->first();
    }

    public function staff(Department $department): Collection
    {
        return Employee::query()
            ->where(function (Builder $query) use ($department) {
                $query->whereJsonContains('department_ids', $department->id)
                    ->orWhereJsonContains('department_ids', (string) $department->id);
            })
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();
    }

    private function staffCounts(): array
    {
        $counts = [];

        Employee::query()
            ->whereNotNull('department_ids')
            ->get(['id', 'department_ids'])
            ->each(function (Employee $employee) use (&$counts) {
                foreach (array_unique(array_map('intval', (array) $employee->department_ids)) as $departmentId) {
                    $counts[$departmentId] = ($counts[$departmentId] ?? 0) + 1;
                }
            });

        return $counts;
    }

    private function key(int $employeeId, string $workDate): string
    {
        return $employeeId.'|'.$workDate;
    }

    private function periodPayload(CarbonImmutable $start, CarbonImmutable $end, int $month, int $year): array
    {
        return [
            'start' => $start->toDateString(),
            'end'   => $end->toDateString(),
            'month' => $month,
            'year'  => $year,
        ];
    }

    public function canViewAll(User $user): bool
    {
        return $user->can(self::PERM_VIEW) || $user->can(self::PERM_APPROVE);
    }

    public function memberDepartmentIds(User $user): array
    {
        if (! $user->employee_id || ! $user->can(self::PERM_VIEW_OWN)) {
            return [];
        }

        $departmentIds = Employee::query()->find($user->employee_id, ['id', 'department_ids'])?->department_ids;

        return array_values(array_unique(array_map('intval', (array) $departmentIds)));
    }

    private function isRestrictedViewer(User $user, Department $department): bool
    {
        return ! $this->canViewAll($user) && ! $this->canEdit($user, $department);
    }

    public function headedDepartmentIds(User $user): array
    {
        if (! $user->employee_id || ! $user->can(self::PERM_MANAGE)) {
            return [];
        }

        return Department::query()
            ->where('head_employee_id', $user->employee_id)
            ->pluck('id')
            ->all();
    }

    public function schedulerDepartmentIds(User $user): array
    {
        if (! $user->employee_id) {
            return [];
        }

        return DtrDepartmentScheduler::query()
            ->where('employee_id', $user->employee_id)
            ->pluck('department_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public function editableDepartmentIds(User $user): array
    {
        return array_values(array_unique([
            ...$this->headedDepartmentIds($user),
            ...$this->schedulerDepartmentIds($user),
        ]));
    }

    public function isHeadOf(User $user, Department $department): bool
    {
        return in_array($department->id, $this->headedDepartmentIds($user), true);
    }

    public function canEdit(User $user, Department $department): bool
    {
        return in_array($department->id, $this->editableDepartmentIds($user), true);
    }

    private function assertCanView(User $user, Department $department): void
    {
        if ($this->canViewAll($user) || $this->canEdit($user, $department)) {
            return;
        }

        if (in_array($department->id, $this->memberDepartmentIds($user), true)) {
            return;
        }

        throw new DtrException('You are not allowed to view this schedule.', 403);
    }

    private function assertCanEdit(User $user, Department $department): void
    {
        if (! $this->canEdit($user, $department)) {
            throw new DtrException('Only the department head or a designated scheduler can edit this schedule.', 403);
        }
    }

    private function assertCanReview(User $user): void
    {
        if (! $user->can(self::PERM_APPROVE)) {
            throw new DtrException('You are not allowed to review schedules.', 403);
        }
    }
}