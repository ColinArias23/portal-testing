<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TaskSprint extends Model
{
    public const STATE_FUTURE = 'future';

    public const STATE_ACTIVE = 'active';

    public const STATE_CLOSED = 'closed';

    public const REASON_EXPIRED = 'expired';

    public const REASON_MANUAL = 'manual';

    protected $table = 'task_sprints';

    protected $fillable = [
        'name', 'goal', 'department_id', 'state', 'start_at', 'end_at', 'started_at',
        'closed_at', 'closed_reason', 'created_by', 'closed_by',
    ];

    protected $casts = [
        'start_at'   => 'datetime',
        'end_at'     => 'datetime',
        'started_at' => 'datetime',
        'closed_at'  => 'datetime',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class, 'sprint_id');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(TaskSprintHistory::class, 'sprint_id');
    }

    public function scopeExpired(Builder $query): Builder
    {
        return $query->where('state', self::STATE_ACTIVE)
            ->whereNotNull('end_at')
            ->where('end_at', '<=', now());
    }

    public function hasEnded(): bool
    {
        return $this->end_at !== null && $this->end_at->lte(now());
    }
}
