<?php

namespace App\Support\TaskMonitoring;

use App\Models\Employee;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\TaskSprint;
use App\Models\TaskSprintHistory;
use App\Models\TaskSubtask;
use Carbon\CarbonInterface;

class TaskPresenter
{
    public const SCHEDULE_FORMAT = 'Y-m-d\TH:i';

    public function sprint(TaskSprint $sprint): array
    {
        return [
            'id'            => $sprint->id,
            'name'          => $sprint->name,
            'goal'          => $sprint->goal,
            'department_id' => $sprint->department_id,
            'state'         => $sprint->state,
            'start_at'      => $sprint->start_at?->format(self::SCHEDULE_FORMAT),
            'end_at'        => $sprint->end_at?->format(self::SCHEDULE_FORMAT),
            'started_at'    => $sprint->started_at?->toIso8601String(),
            'closed_at'     => $sprint->closed_at?->toIso8601String(),
            'closed_reason' => $sprint->closed_reason,
        ];
    }

    public function task(Task $task, bool $withActivities = false): array
    {
        $payload = [
            'id'              => $task->id,
            'key'             => $task->key_label,
            'title'           => $task->title,
            'description'     => $task->description,
            'type'            => $task->type,
            'status'          => $task->status,
            'is_overdue'      => $task->isOverdue(),
            'priority'        => $task->priority,
            'points'          => $task->points,
            'progress'        => $task->progress,
            'estimated_hours' => $task->estimated_hours,
            'start_date'      => $task->start_date?->toDateString(),
            'due_date'        => $task->due_date?->toDateString(),
            'completed_at'    => $task->completed_at?->toIso8601String(),
            'created_at'      => $task->created_at?->toIso8601String(),
            'sprint_id'       => $task->sprint_id,
            'assignee'        => $task->assignee ? $this->employee($task->assignee) : null,
            'department'      => $task->department ? ['id' => $task->department->id, 'name' => $task->department->name] : null,
            'created_by'      => $task->creator ? ['id' => $task->creator->id, 'name' => $task->creator->name] : null,
            'subtasks'        => $task->subtasks->map(fn (TaskSubtask $s) => $this->subtask($s))->all(),
            'comments'        => $task->comments->map(fn (TaskComment $c) => $this->comment($c))->all(),
            'sprint_history'  => $task->sprintHistories->map(fn (TaskSprintHistory $h) => $this->history($h))->all(),
        ];

        if ($withActivities) {
            $payload['activities'] = $task->activities()->with('actor.employee')->get()->map(fn ($a) => [
                'id'          => $a->id,
                'description' => $a->description,
                'actor'       => $a->actor?->name ?? 'System',
                'created_at'  => $a->created_at?->toIso8601String(),
            ])->all();
        }

        return $payload;
    }

    public function subtask(TaskSubtask $subtask): array
    {
        return [
            'id'      => $subtask->id,
            'title'   => $subtask->title,
            'is_done' => $subtask->is_done,
        ];
    }

    public function comment(TaskComment $comment): array
    {
        $name = $comment->author?->name ?? 'Unknown';

        return [
            'id'         => $comment->id,
            'body'       => $comment->body,
            'author'     => $name,
            'initials'   => $this->initials($name),
            'created_at' => $comment->created_at?->toIso8601String(),
        ];
    }

    public function history(TaskSprintHistory $history): array
    {
        return [
            'id'                => $history->id,
            'sprint_id'         => $history->sprint_id,
            'sprint_name'       => $history->sprint_name,
            'start_at'          => $this->schedule($history->sprint_start_at),
            'end_at'            => $this->schedule($history->sprint_end_at),
            'status_at_close'   => $history->status_at_close,
            'progress_at_close' => $history->progress_at_close,
            'moved_to'          => $history->moved_to,
            'closed_reason'     => $history->closed_reason,
            'closed_at'         => $history->closed_at?->toIso8601String(),
        ];
    }

    public function employee(Employee $employee): array
    {
        return [
            'id'       => $employee->id,
            'name'     => $employee->full_name,
            'initials' => $this->initials($employee->full_name),
        ];
    }

    public function initials(?string $name): string
    {
        $parts = preg_split('/\s+/', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY);

        if (! $parts) {
            return '?';
        }

        $first = mb_substr($parts[0], 0, 1);
        $last  = count($parts) > 1 ? mb_substr(end($parts), 0, 1) : '';

        return mb_strtoupper($first.$last);
    }

    private function schedule(?CarbonInterface $value): ?string
    {
        return $value?->format(self::SCHEDULE_FORMAT);
    }
}
