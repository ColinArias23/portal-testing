<?php

namespace App\Services\TaskMonitoring;

use App\Exceptions\TaskMonitoring\TaskMonitoringException;
use App\Models\ActivityLog;
use App\Models\Task;
use App\Models\TaskActivity;
use App\Models\TaskSprint;
use App\Models\TaskSprintHistory;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use Throwable;

class SprintService
{
    private const WINDOW_FORMAT = 'M j, Y g:i A';

    public function __construct(private readonly TaskAccessService $access)
    {
    }

    public function list(User $actor): Collection
    {
        return $this->access->constrainSprints(TaskSprint::query(), $actor)->orderBy('id')->get();
    }

    public function create(array $data, User $actor): TaskSprint
    {
        $departmentId = (int) $data['department_id'];

        if (! $this->access->canPlanDepartment($actor, $departmentId)) {
            throw new TaskMonitoringException('Only the head of this department can create sprints for it.', 403);
        }

        return DB::transaction(function () use ($data, $actor, $departmentId) {
            $this->assertSchedule($data['start_at'] ?? null, $data['end_at'] ?? null);

            $sprint = TaskSprint::create([
                'name'       => trim((string) ($data['name'] ?? '')) ?: 'Sprint',
                'goal'          => $data['goal'] ?? null,
                'department_id' => $departmentId,
                'state'      => TaskSprint::STATE_FUTURE,
                'start_at'   => $this->parse($data['start_at'] ?? null),
                'end_at'     => $this->parse($data['end_at'] ?? null),
                'created_by' => $actor->id,
            ]);

            if (trim((string) ($data['name'] ?? '')) === '') {
                $sprint->update(['name' => 'Sprint '.$sprint->id]);
            }

            return $sprint;
        });
    }

    public function update(TaskSprint $sprint, array $data, User $actor): TaskSprint
    {
        return DB::transaction(function () use ($sprint, $data, $actor) {
            $row = TaskSprint::query()->whereKey($sprint->getKey())->lockForUpdate()->firstOrFail();

            $this->assertCanManage($actor, $row);

            if ($row->state === TaskSprint::STATE_CLOSED) {
                throw new TaskMonitoringException('A closed sprint can no longer be edited.', 409);
            }

            $scheduleTouched = array_key_exists('start_at', $data) || array_key_exists('end_at', $data);

            if ($scheduleTouched && $row->state === TaskSprint::STATE_ACTIVE) {
                throw new TaskMonitoringException('The schedule of a running sprint cannot be changed.', 409);
            }

            $attributes = array_intersect_key($data, array_flip(['name', 'goal', 'start_at', 'end_at']));

            if (array_key_exists('name', $attributes)) {
                $attributes['name'] = trim((string) $attributes['name']);
            }

            foreach (['start_at', 'end_at'] as $field) {
                if (array_key_exists($field, $attributes)) {
                    $attributes[$field] = $this->parse($attributes[$field]);
                }
            }

            $this->assertSchedule(
                array_key_exists('start_at', $attributes) ? $attributes['start_at'] : $row->start_at,
                array_key_exists('end_at', $attributes) ? $attributes['end_at'] : $row->end_at,
            );

            $row->update($attributes);

            return $row;
        });
    }

    public function start(TaskSprint $sprint, array $data, User $actor): TaskSprint
    {
        return DB::transaction(function () use ($sprint, $data, $actor) {
            $open = TaskSprint::query()
                ->whereIn('state', [TaskSprint::STATE_FUTURE, TaskSprint::STATE_ACTIVE])
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $row = $open->get($sprint->getKey());

            if (! $row || $row->state !== TaskSprint::STATE_FUTURE) {
                throw new TaskMonitoringException('Only an upcoming sprint can be started.', 409);
            }

            $this->assertCanManage($actor, $row);

            $runningInDepartment = $open->contains(
                fn (TaskSprint $s) => $s->state === TaskSprint::STATE_ACTIVE
                    && $s->department_id === $row->department_id,
            );

            if ($runningInDepartment) {
                throw new TaskMonitoringException('Another sprint is already running for this department. Complete it first.', 409);
            }

            $startAt = isset($data['start_at']) ? Carbon::parse($data['start_at']) : ($row->start_at ?? now());
            $endAt   = isset($data['end_at']) ? Carbon::parse($data['end_at']) : $row->end_at;

            if ($endAt === null) {
                throw new TaskMonitoringException('Set the end date and time before starting the sprint.', 422);
            }

            if ($endAt->lte(now())) {
                throw new TaskMonitoringException('The end date and time must be in the future.', 422);
            }

            $this->assertSchedule($startAt, $endAt);

            if (! Task::query()->where('sprint_id', $row->id)->exists()) {
                throw new TaskMonitoringException('Add at least one issue before starting the sprint.', 422);
            }

            $row->update([
                'state'      => TaskSprint::STATE_ACTIVE,
                'start_at'   => $startAt,
                'end_at'     => $endAt,
                'started_at' => now(),
            ]);

            ActivityLog::record(
                action: 'task_monitoring.sprint.started',
                userId: $actor->id,
                subjectType: TaskSprint::class,
                subjectId: $row->id,
                subjectLabel: $row->name,
                payload: ['start_at' => $startAt->toIso8601String(), 'end_at' => $endAt->toIso8601String()],
            );

            return $row;
        });
    }

    public function complete(TaskSprint $sprint, ?int $targetSprintId, User $actor): TaskSprint
    {
        $this->assertCanManage($actor, $sprint);

        return $this->close($sprint->getKey(), $targetSprintId, $actor->id, TaskSprint::REASON_MANUAL)
            ?? throw new TaskMonitoringException('Only a running sprint can be completed.', 409);
    }

    public function closeExpired(): int
    {
        $ids = TaskSprint::query()->expired()->pluck('id');
        $closed = 0;

        foreach ($ids as $id) {
            try {
                if ($this->close($id, null, null, TaskSprint::REASON_EXPIRED)) {
                    $closed++;
                }
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $closed;
    }

    private function close(int $sprintId, ?int $targetId, ?int $actorId, string $reason): ?TaskSprint
    {
        return DB::transaction(function () use ($sprintId, $targetId, $actorId, $reason) {
            $sprint = TaskSprint::query()->whereKey($sprintId)->lockForUpdate()->firstOrFail();

            if ($sprint->state !== TaskSprint::STATE_ACTIVE) {
                return null;
            }

            if ($reason === TaskSprint::REASON_EXPIRED && ! $sprint->hasEnded()) {
                return null;
            }

            $target   = $targetId === null ? null : $this->lockTarget($targetId, $sprint);
            $closedAt = now();

            $unfinished = Task::query()
                ->where('sprint_id', $sprint->id)
                ->whereNotIn('status', Task::CLOSED_STATUSES)
                ->lockForUpdate()
                ->get(['id', 'status', 'progress']);

            if ($unfinished->isNotEmpty()) {
                $this->returnUnfinished($sprint, $unfinished, $target, $reason, $actorId, $closedAt);
            }

            $sprint->update([
                'state'         => TaskSprint::STATE_CLOSED,
                'closed_at'     => $closedAt,
                'closed_reason' => $reason,
                'closed_by'     => $actorId,
            ]);

            ActivityLog::record(
                action: $reason === TaskSprint::REASON_EXPIRED
                    ? 'task_monitoring.sprint.expired'
                    : 'task_monitoring.sprint.completed',
                userId: $actorId,
                subjectType: TaskSprint::class,
                subjectId: $sprint->id,
                subjectLabel: $sprint->name,
                payload: [
                    'unfinished_issues' => $unfinished->count(),
                    'moved_to'          => $target?->name ?? 'Backlog',
                ],
            );

            return $sprint;
        });
    }

    private function lockTarget(int $targetId, TaskSprint $sprint): TaskSprint
    {
        $target = TaskSprint::query()->whereKey($targetId)->lockForUpdate()->first();

        if (! $target
            || $target->id === $sprint->id
            || $target->state !== TaskSprint::STATE_FUTURE
            || $target->department_id !== $sprint->department_id) {
            throw new TaskMonitoringException('Choose an upcoming sprint of the same department to move the open issues to.', 422);
        }

        return $target;
    }

    private function returnUnfinished(
        TaskSprint $sprint,
        SupportCollection $unfinished,
        ?TaskSprint $target,
        string $reason,
        ?int $actorId,
        Carbon $closedAt,
    ): void {
        $movedTo = $target?->name ?? 'Backlog';
        $window  = $this->window($sprint);

        $note = $reason === TaskSprint::REASON_EXPIRED
            ? "{$sprint->name} ended ({$window}) before this issue was completed. Returned to {$movedTo}."
            : "{$sprint->name} was completed ({$window}) while this issue was still open. Moved to {$movedTo}.";

        TaskSprintHistory::query()->insertOrIgnore(
            $unfinished->map(fn (Task $task) => [
                'task_id'           => $task->id,
                'sprint_id'         => $sprint->id,
                'sprint_name'       => $sprint->name,
                'sprint_start_at'   => $sprint->start_at,
                'sprint_end_at'     => $sprint->end_at,
                'status_at_close'   => $task->status,
                'progress_at_close' => $task->progress,
                'moved_to'          => $movedTo,
                'closed_reason'     => $reason,
                'closed_at'         => $closedAt,
                'created_at'        => $closedAt,
                'updated_at'        => $closedAt,
            ])->all(),
        );

        TaskActivity::query()->insert(
            $unfinished->map(fn (Task $task) => [
                'task_id'     => $task->id,
                'user_id'     => $actorId,
                'description' => $note,
                'created_at'  => $closedAt,
            ])->all(),
        );

        Task::query()
            ->whereIn('id', $unfinished->pluck('id'))
            ->update(['sprint_id' => $target?->id, 'updated_at' => $closedAt]);
    }

    private function window(TaskSprint $sprint): string
    {
        return $sprint->start_at?->format(self::WINDOW_FORMAT).' - '.$sprint->end_at?->format(self::WINDOW_FORMAT);
    }

    private function assertCanManage(User $actor, TaskSprint $sprint): void
    {
        if (! $this->access->canPlanSprint($actor, $sprint)) {
            throw new TaskMonitoringException('Only the head of this department can manage its sprints.', 403);
        }
    }

    private function parse(mixed $value): ?Carbon
    {
        return $value === null || $value === '' ? null : Carbon::parse($value);
    }

    private function assertSchedule($startAt, $endAt): void
    {
        if ($startAt === null || $endAt === null) {
            return;
        }

        if (Carbon::parse($endAt)->lte(Carbon::parse($startAt))) {
            throw new TaskMonitoringException('The end date and time must be after the start.', 422);
        }
    }
}
