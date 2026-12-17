<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Task extends Model
{
    public const TYPES = ['Task', 'Story', 'Bug'];

    public const STATUSES = ['Pending', 'In Progress', 'Review', 'Completed', 'Cancelled'];

    public const CLOSED_STATUSES = ['Completed', 'Cancelled'];

    public const PRIORITIES = ['Low', 'Medium', 'High', 'Critical'];

    public const POINTS = [0, 1, 2, 3, 5, 8, 13];

    public const STATUS_LABELS = [
        'Pending'     => 'To do',
        'In Progress' => 'In progress',
        'Review'      => 'In review',
        'Completed'   => 'Done',
        'Cancelled'   => 'Cancelled',
    ];

    public const LIST_RELATIONS = [
        'assignee:id,prefix,first_name,middle_name,last_name,suffix',
        'department:id,name',
        'creator.employee',
        'subtasks',
        'comments.author.employee',
        'sprintHistories',
    ];

    protected $table = 'tasks';

    protected $fillable = [
        'title', 'description', 'type', 'status', 'priority', 'points', 'progress',
        'estimated_hours', 'start_date', 'due_date', 'completed_at',
        'sprint_id', 'assigned_to', 'department_id', 'created_by',
    ];

    protected $casts = [
        'points'          => 'integer',
        'progress'        => 'integer',
        'estimated_hours' => 'integer',
        'start_date'      => 'date:Y-m-d',
        'due_date'        => 'date:Y-m-d',
        'completed_at'    => 'datetime',
        'sprint_id'       => 'integer',
        'assigned_to'     => 'integer',
        'department_id'   => 'integer',
    ];

    public function sprint(): BelongsTo
    {
        return $this->belongsTo(TaskSprint::class, 'sprint_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'assigned_to');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(TaskComment::class)->orderBy('id');
    }

    public function subtasks(): HasMany
    {
        return $this->hasMany(TaskSubtask::class)->orderBy('id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(TaskActivity::class)->orderByDesc('id');
    }

    public function sprintHistories(): HasMany
    {
        return $this->hasMany(TaskSprintHistory::class)->orderBy('closed_at');
    }

    public function getKeyLabelAttribute(): string
    {
        return 'TSK-'.str_pad((string) $this->id, 3, '0', STR_PAD_LEFT);
    }

    public function isOpen(): bool
    {
        return ! in_array($this->status, self::CLOSED_STATUSES, true);
    }

    public function isOverdue(): bool
    {
        return $this->isOpen()
            && $this->due_date !== null
            && $this->due_date->lt(now()->startOfDay());
    }
}
