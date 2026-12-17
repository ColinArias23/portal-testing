<?php

namespace App\Services\TaskMonitoring;

use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeDepartmentAssignment;
use App\Models\Task;
use App\Models\TaskSprint;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class TaskAccessService
{
    private const ADMIN_ROLE = 'SuperAdmin';

    private const ADMIN_PERMISSION = 'task_monitoring.manage';

    private array $headed = [];

    public function isAdmin(User $user): bool
    {
        return $user->hasRole(self::ADMIN_ROLE) || $user->can(self::ADMIN_PERMISSION);
    }

    public function headedDepartmentIds(User $user): array
    {
        if (! $user->employee_id) {
            return [];
        }

        return $this->headed[$user->id] ??= $this->withDescendants(
            Department::query()->where('head_employee_id', $user->employee_id)->pluck('id')->all(),
        );
    }

    public function canCreate(User $user): bool
    {
        return $this->isAdmin($user) || $this->headedDepartmentIds($user) !== [];
    }

    public function canPlanDepartment(User $user, ?int $departmentId): bool
    {
        if ($this->isAdmin($user)) {
            return true;
        }

        return $departmentId !== null && in_array($departmentId, $this->headedDepartmentIds($user), true);
    }

    public function canPlanTask(User $user, Task $task): bool
    {
        return $this->canPlanDepartment($user, $task->department_id);
    }

    public function canPlanSprint(User $user, TaskSprint $sprint): bool
    {
        return $this->canPlanDepartment($user, $sprint->department_id);
    }

    public function isAssignee(User $user, Task $task): bool
    {
        return $user->employee_id !== null && (int) $task->assigned_to === (int) $user->employee_id;
    }

    public function canView(User $user, Task $task): bool
    {
        return $this->canPlanTask($user, $task)
            || $this->isAssignee($user, $task)
            || (int) $task->created_by === (int) $user->id;
    }

    public function isMember(int $employeeId, int $departmentId): bool
    {
        return in_array($departmentId, $this->membership([$departmentId])[$employeeId] ?? [], true);
    }

    public function membership(array $departmentIds): array
    {
        if ($departmentIds === []) {
            return [];
        }

        $wanted = array_flip(array_map('intval', $departmentIds));
        $map    = [];

        EmployeeDepartmentAssignment::query()
            ->whereNull('end_date')
            ->whereIn('department_id', array_keys($wanted))
            ->get(['employee_id', 'department_id'])
            ->each(function ($row) use (&$map) {
                $map[(int) $row->employee_id][(int) $row->department_id] = true;
            });

        Employee::query()
            ->whereNotNull('department_ids')
            ->get(['id', 'department_ids'])
            ->each(function (Employee $employee) use (&$map, $wanted) {
                foreach ((array) $employee->department_ids as $id) {
                    if (isset($wanted[(int) $id])) {
                        $map[$employee->id][(int) $id] = true;
                    }
                }
            });

        return array_map(fn (array $ids) => array_keys($ids), $map);
    }

    public function constrainTasks(Builder $query, User $user): Builder
    {
        if ($this->isAdmin($user)) {
            return $query;
        }

        $headed = $this->headedDepartmentIds($user);

        return $query->where(function (Builder $w) use ($user, $headed) {
            $w->where('created_by', $user->id);

            if ($headed !== []) {
                $w->orWhereIn('department_id', $headed);
            }

            if ($user->employee_id) {
                $w->orWhere('assigned_to', $user->employee_id);
            }
        });
    }

    public function constrainSprints(Builder $query, User $user): Builder
    {
        if ($this->isAdmin($user)) {
            return $query;
        }

        $headed = $this->headedDepartmentIds($user);

        $visibleSprintIds = $this->constrainTasks(Task::query(), $user)
            ->whereNotNull('sprint_id')
            ->select('sprint_id');

        return $query->where(function (Builder $w) use ($headed, $visibleSprintIds) {
            $w->whereIn('id', $visibleSprintIds);

            if ($headed !== []) {
                $w->orWhereIn('department_id', $headed);
            }
        });
    }

    private function withDescendants(array $ids): array
    {
        $all      = array_map('intval', $ids);
        $frontier = $all;

        while ($frontier !== []) {
            $frontier = Department::query()
                ->whereIn('parent_id', $frontier)
                ->whereNotIn('id', $all)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $all = array_merge($all, $frontier);
        }

        return $all;
    }
}