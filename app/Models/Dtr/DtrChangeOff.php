<?php

namespace App\Models;

use App\Enums\DtrChangeOffStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DtrChangeOff extends Model
{
    protected $table = 'dtr_change_offs';

    protected $fillable = [
        'schedule_id', 'department_id', 'employee_id', 'work_date',
        'from_shift_id', 'to_shift_id', 'reason', 'status',
        'requested_by', 'decided_by', 'decided_at', 'decision_remarks',
    ];

    protected $casts = [
        'work_date'  => 'date:Y-m-d',
        'status'     => DtrChangeOffStatus::class,
        'decided_at' => 'datetime',
    ];

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(DtrSchedule::class, 'schedule_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function fromShift(): BelongsTo
    {
        return $this->belongsTo(DtrShift::class, 'from_shift_id');
    }

    public function toShift(): BelongsTo
    {
        return $this->belongsTo(DtrShift::class, 'to_shift_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
