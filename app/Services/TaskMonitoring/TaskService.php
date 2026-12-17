<?php

namespace App\Services\TaskMonitoring;

use App\Exceptions\TaskMonitoring\TaskMonitoringException;
use App\Models\Employee;
use App\Models\Task;
use App\Models\TaskActivity;
use App\Models\TaskComment;
use App\Models\TaskSprint;
use App\Models\TaskSubtask;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class TaskService
{
    private const ASSIGNEE_FIELDS = ['status', 'progress'];

    private const EDITABLE_FIELDS = [
        'title', 'description', 'type', 'status', 'priority', 'points', 'progress',
        'estimated_hours', 'start_date', 'due_date', 'sprint_id', 'assigned_to', 'department_id',
    ];

    private const TRACKED_LABELS = [
        'title'       => 'summary',
        'description' => 'description',
        'status'      => 'status',
        'assigned_to' => 'assignee',
        'priority'    => 'priority',
        'points'      => 'story points',
        'type'        => 'type',
        'sprint_id'   => 'sprint',
    ];

    public function __construct(private readonly TaskAccessService $access)
    {
    }

    public function paginate(array $filters, int $perPage, User $actor): LengthAwarePaginator
    {
        $sprint = $filters['sprint'] ?? null;

        return $this->access->constrainTasks(Task::query(), $actor)
            ->with(Task::LIST_RELATIONS)
            ->when($sprint === 'backlog', fn ($q) => $q->whereNull('sprint_id'))
            ->when($sprint !== null && $sprint !== 'backlog', fn ($q) => $q->where('sprint_id', (int) $sprint))
            ->when(isset($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->when(isset($filters['priority']), fn ($q) => $q->where('priority', $filters['priority']))
            ->when(isset($filters['assigned_to']), fn ($q) => $q->where('assigned_to', $filters['assigned_to']))
            ->when(isset($filters['department_id']), fn ($q) => $q->where('department_id', $filters['department_id']))
            ->when(isset($filters['q']), fn ($q) => $q->where('title', 'like', '%'.$this->escapeLike($filters['q']).'%'))
            ->orderBy('id')
            ->paginate($perPage);
    }

    public function find(Task $task, User $actor): Task
    {
        $this->assertCanView($task, $actor);

        return $task->load(Task::LIST_RELATIONS);
    }

    public function create(array $data, User $actor): Task
    {
        return DB::transaction(function () use ($data, $actor) {
            $sprint       = $this->lockSprint($data['sprint_id'] ?? null);
            $departmentId = $data['department_id'] ?? $sprint?->department_id;

            if ($departmentId === null) {
                throw new TaskMonitoringException('Choose a department for this issue.', 422);
            }

            if (! $this->access->canPlanDepartment($actor, (int) $departmentId)) {
                throw new TaskMonitoringException('Only the head of this department can create issues for it.', 403);
            }

            $assignedTo = $data['assigned_to'] ?? null;

            $this->assertAssignable($assignedTo, (int) $departmentId);
            $this->assertSprintFits($sprint, (int) $departmentId);

            $status = $data['status'] ?? 'Pending';

            $task = Task::create([
                'title'           => trim($data['title']),
                'description'     => $data['description'] ?? null,
                'type'            => $data['type'] ?? 'Task',
                'status'          => $status,
                'priority'        => $data['priority'] ?? 'Medium',
                'points'          => $data['points'] ?? 0,
                'progress'        => $status === 'Completed' ? 100 : ($data['progress'] ?? 0),
                'estimated_hours' => $data['estimated_hours'] ?? 0,
                'start_date'      => $data['start_date'] ?? null,
                'due_date'        => $data['due_date'] ?? null,
                'completed_at'    => $status === 'Completed' ? now() : null,
                'sprint_id'       => $sprint?->id,
                'assigned_to'     => $assignedTo,
                'department_id'   => $departmentId,
                'created_by'      => $actor->id,
            ]);

            return $task->load(Task::LIST_RELATIONS);
        });
    }

    public function update(Task $task, array $data, User $actor): Task
    {
        return DB::transaction(function () use ($task, $data, $actor) {
            $row = Task::query()->whereKey($task->getKey())->lockForUpdate()->firstOrFail();

            $canPlan = $this->access->canPlanTask($actor, $row);

            if (! $canPlan && ! $this->access->isAssignee($actor, $row)) {
                throw new TaskMonitoringException('You are not allowed to update this issue.', 403);
            }

            $changes = Arr::only($data, self::EDITABLE_FIELDS);

            if (! $canPlan && array_diff(array_keys($changes), self::ASSIGNEE_FIELDS)) {
                throw new TaskMonitoringException('Only the department head can change anything besides status and progress.', 403);
            }

            if (isset($changes['title'])) {
                $changes['title'] = trim($changes['title']);
            }

            $currentSprint = $row->sprint_id ? TaskSprint::query()->find($row->sprint_id) : null;
            $closedSprint  = $currentSprint?->state === TaskSprint::STATE_CLOSED;

            $sprintChanged = array_key_exists('sprint_id', $changes) && $changes['sprint_id'] !== $row->sprint_id;

            if ($sprintChanged && $closedSprint) {
                throw new TaskMonitoringException('Issues stay in the closed sprint they were finished in.', 409);
            }

            $departmentId = array_key_exists('department_id', $changes) ? $changes['department_id'] : $row->department_id;

            if (array_key_exists('department_id', $changes) && ! $this->access->canPlanDepartment($actor, $departmentId)) {
                throw new TaskMonitoringException('You can only move issues into a department you head.', 403);
            }

            if (array_key_exists('department_id', $changes) || array_key_exists('assigned_to', $changes)) {
                $assignee = array_key_exists('assigned_to', $changes) ? $changes['assigned_to'] : $row->assigned_to;
                $this->assertAssignable($assignee, $departmentId);
            }

            if ($sprintChanged || array_key_exists('department_id', $changes)) {
                $sprintId = $sprintChanged ? $changes['sprint_id'] : $row->sprint_id;
                $this->assertSprintFits($this->lockSprint($sprintChanged ? $sprintId : null) ?? $currentSprint, $departmentId);
            }

            $status = $changes['status'] ?? $row->status;

            if (array_key_exists('status', $changes)) {
                $changes['completed_at'] = $status === 'Completed' ? ($row->completed_at ?? now()) : null;
            }

            if ($status === 'Completed') {
                $changes['progress'] = 100;
            }

            $reopenedFromClosedSprint = $closedSprint
                && ! in_array($status, Task::CLOSED_STATUSES, true)
                && ! array_key_exists('sprint_id', $changes);

            if ($reopenedFromClosedSprint) {
                $changes['sprint_id'] = null;
            }

            $row->fill($changes);
            $dirty    = $row->getDirty();
            $original = Arr::only($row->getOriginal(), array_keys($dirty));

            if ($dirty !== []) {
                $row->save();
                $this->recordChanges($row, $original, $dirty, $actor, $reopenedFromClosedSprint);
            }

            return $row->load(Task::LIST_RELATIONS);
        });
    }

    public function addComment(Task $task, string $body, User $actor): TaskComment
    {
        $this->assertCanView($task, $actor);

        $comment = TaskComment::create([
            'task_id' => $task->id,
            'user_id' => $actor->id,
            'body'    => trim($body),
        ]);

        return $comment->load('author.employee');
    }

    public function addSubtask(Task $task, string $title, User $actor): TaskSubtask
    {
        $this->assertCanWorkOn($task, $actor);

        return TaskSubtask::create([
            'task_id' => $task->id,
            'title'   => trim($title),
            'is_done' => false,
        ]);
    }

    public function updateSubtask(TaskSubtask $subtask, array $data, User $actor): TaskSubtask
    {
        $this->assertCanWorkOn($subtask->task, $actor);

        $subtask->update(Arr::only($data, ['title', 'is_done']));

        return $subtask;
    }

    private function assertCanView(Task $task, User $actor): void
    {
        if (! $this->access->canView($actor, $task)) {
            throw new TaskMonitoringException('You are not allowed to view this issue.', 403);
        }
    }

    private function assertCanWorkOn(Task $task, User $actor): void
    {
        if (! $this->access->canPlanTask($actor, $task) && ! $this->access->isAssignee($actor, $task)) {
            throw new TaskMonitoringException('You are not allowed to update this issue.', 403);
        }
    }

    private function assertAssignable(?int $employeeId, ?int $departmentId): void
    {
        if ($employeeId === null) {
            return;
        }

        if ($departmentId === null || ! $this->access->isMember($employeeId, $departmentId)) {
            throw new TaskMonitoringException('That employee is not assigned to the selected department.', 422);
        }
    }

    private function lockSprint(?int $sprintId): ?TaskSprint
    {
        if ($sprintId === null) {
            return null;
        }

        $sprint = TaskSprint::query()->whereKey($sprintId)->sharedLock()->first();

        if (! $sprint) {
            throw new TaskMonitoringException('That sprint does not exist.', 422);
        }

        if ($sprint->state === TaskSprint::STATE_CLOSED) {
            throw new TaskMonitoringException('A closed sprint cannot receive issues.', 422);
        }

        if ($sprint->state === TaskSprint::STATE_ACTIVE && $sprint->hasEnded()) {
            throw new TaskMonitoringException('That sprint has already ended.', 422);
        }

        return $sprint;
    }

    private function assertSprintFits(?TaskSprint $sprint, ?int $departmentId): void
    {
        if ($sprint && $sprint->department_id !== null && (int) $sprint->department_id !== (int) $departmentId) {
            throw new TaskMonitoringException('That sprint belongs to a different department.', 422);
        }
    }

    private function recordChanges(Task $task, array $original, array $dirty, User $actor, bool $returnedToBacklog): void
    {
        $now  = now();
        $rows = [];

        foreach (self::TRACKED_LABELS as $field => $label) {
            if (! array_key_exists($field, $dirty)) {
                continue;
            }

            $rows[] = [
                'task_id'     => $task->id,
                'user_id'     => $actor->id,
                'description' => $field === 'description'
                    ? 'updated the description'
                    : sprintf(
                        'changed %s from %s to %s',
                        $label,
                        $this->display($field, $original[$field] ?? null),
                        $this->display($field, $dirty[$field]),
                    ),
                'created_at'  => $now,
            ];
        }

        if ($returnedToBacklog) {
            $rows[] = [
                'task_id'     => $task->id,
                'user_id'     => $actor->id,
                'description' => 'was reopened after its sprint closed and returned to Backlog',
                'created_at'  => $now,
            ];
        }

        if ($rows !== []) {
            TaskActivity::query()->insert($rows);
        }
    }

    private function display(string $field, mixed $value): string
    {
        return match ($field) {
            'status'      => Task::STATUS_LABELS[$value] ?? (string) $value,
            'assigned_to' => $value ? (Employee::query()->find($value)?->full_name ?: 'Unassigned') : 'Unassigned',
            'sprint_id'   => $value ? (TaskSprint::query()->whereKey($value)->value('name') ?? 'Backlog') : 'Backlog',
            default       => (string) ($value ?? ''),
        };
    }

    private function escapeLike(string $value): string
    {
        return addcslashes($value, '\\%_');
    }
}
