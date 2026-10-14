<?php

namespace App\Services\Dtr;

use App\Exceptions\Dtr\DtrException;
use App\Models\ActivityLog;
use App\Models\Department;
use App\Models\DtrDepartmentScheduler;
use App\Models\User;

class SchedulerAssignmentService
{
    public function __construct(private readonly ScheduleService $schedules)
    {
    }

    public function list(User $user, Department $department): array
    {
        if (! $this->schedules->canEdit($user, $department) && ! $this->schedules->canViewAll($user)) {
            throw new DtrException('You are not allowed to view the schedulers of this department.', 403);
        }

        return DtrDepartmentScheduler::query()
            ->where('department_id', $department->id)
            ->with(['employee', 'assigner'])
            ->orderBy('started_at')
            ->orderBy('id')
            ->get()
            ->map(fn (DtrDepartmentScheduler $scheduler) => $this->present($scheduler))
            ->all();
    }

    public function assign(User $user, Department $department, int $employeeId, ?string $ip = null, ?string $userAgent = null): DtrDepartmentScheduler
    {
        $this->assertIsHead($user, $department);

        if ($department->head_employee_id !== null && (int) $department->head_employee_id === $employeeId) {
            throw new DtrException('The department head already has full scheduling rights.', 422);
        }

        if (! $this->schedules->staff($department)->contains('id', $employeeId)) {
            throw new DtrException('The employee is not assigned to this department.', 422);
        }

        $scheduler = DtrDepartmentScheduler::query()->createOrFirst(
            ['department_id' => $department->id, 'employee_id' => $employeeId],
            ['started_at' => now()->toDateString(), 'assigned_by' => $user->id],
        );

        if (! $scheduler->wasRecentlyCreated) {
            throw new DtrException('This employee is already a scheduler of the department.', 409);
        }

        $scheduler->load(['employee', 'assigner']);

        $this->audit('dtr.schedule.scheduler.assigned', $scheduler, $department, $user, $ip, $userAgent);

        return $scheduler;
    }

    public function remove(User $user, DtrDepartmentScheduler $scheduler, ?string $ip = null, ?string $userAgent = null): void
    {
        $department = Department::query()->findOrFail($scheduler->department_id);

        $this->assertIsHead($user, $department);

        $scheduler->load('employee');
        $scheduler->delete();

        $this->audit('dtr.schedule.scheduler.removed', $scheduler, $department, $user, $ip, $userAgent);
    }

    public function present(DtrDepartmentScheduler $scheduler): array
    {
        return [
            'id'          => $scheduler->id,
            'employee'    => [
                'id'              => $scheduler->employee_id,
                'employee_number' => $scheduler->employee?->employee_number,
                'name'            => $scheduler->employee?->full_name,
            ],
            'started_at'  => $scheduler->started_at->toDateString(),
            'assigned_by' => $scheduler->assigner?->name,
        ];
    }

    private function assertIsHead(User $user, Department $department): void
    {
        if (! $this->schedules->isHeadOf($user, $department)) {
            throw new DtrException('Only the department head can assign or remove schedulers.', 403);
        }
    }

    private function audit(string $action, DtrDepartmentScheduler $scheduler, Department $department, User $actor, ?string $ip, ?string $userAgent): void
    {
        ActivityLog::record(
            action: $action,
            userId: $actor->id,
            subjectType: DtrDepartmentScheduler::class,
            subjectId: $scheduler->id,
            subjectLabel: $department->name,
            payload: [
                'employee'   => $scheduler->employee?->full_name,
                'employee_id' => $scheduler->employee_id,
                'started_at' => $scheduler->started_at->toDateString(),
            ],
            ip: $ip,
            userAgent: $userAgent,
        );
    }
}
