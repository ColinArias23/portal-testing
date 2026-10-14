<?php

namespace App\Models;

use App\Enums\DtrScheduleStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DtrSchedule extends Model
{
    protected $table = 'dtr_schedules';

    protected $fillable = [
        'department_id', 'period_start', 'period_end', 'status',
        'created_by', 'submitted_by', 'submitted_at',
        'reviewed_by', 'reviewed_at', 'review_remarks',
    ];

    protected $casts = [
        'period_start' => 'date:Y-m-d',
        'period_end'   => 'date:Y-m-d',
        'status'       => DtrScheduleStatus::class,
        'submitted_at' => 'datetime',
        'reviewed_at'  => 'datetime',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(DtrScheduleEntry::class, 'schedule_id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}