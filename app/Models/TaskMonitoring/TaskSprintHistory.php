<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskSprintHistory extends Model
{
    protected $table = 'task_sprint_histories';

    protected $fillable = [
        'task_id', 'sprint_id', 'sprint_name', 'sprint_start_at', 'sprint_end_at',
        'status_at_close', 'progress_at_close', 'moved_to', 'closed_reason', 'closed_at',
    ];

    protected $casts = [
        'sprint_start_at'   => 'datetime',
        'sprint_end_at'     => 'datetime',
        'closed_at'         => 'datetime',
        'progress_at_close' => 'integer',
    ];

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function sprint(): BelongsTo
    {
        return $this->belongsTo(TaskSprint::class, 'sprint_id');
    }
}
