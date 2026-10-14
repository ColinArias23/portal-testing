<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DtrScheduleEntry extends Model
{
    protected $table = 'dtr_schedule_entries';

    protected $fillable = ['schedule_id', 'employee_id', 'work_date', 'shift_id'];

    protected $casts = [
        'work_date' => 'date:Y-m-d',
    ];

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(DtrSchedule::class, 'schedule_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(DtrShift::class, 'shift_id');
    }
}