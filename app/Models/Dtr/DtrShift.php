<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DtrShift extends Model
{
    protected $table = 'dtr_shifts';

    protected $fillable = [
        'name', 'start_time', 'end_time', 'grace_minutes', 'is_default', 'is_active', 'created_by', 'department_id',
    ];

    protected $casts = [
        'grace_minutes' => 'integer',
        'is_default'    => 'boolean',
        'is_active'     => 'boolean',
        'department_id' => 'integer',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function employeeShifts(): HasMany
    {
        return $this->hasMany(DtrEmployeeShift::class, 'shift_id');
    }

    public function scheduleEntries(): HasMany
    {
        return $this->hasMany(DtrScheduleEntry::class, 'shift_id');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(DtrAttendance::class, 'shift_id');
    }

    public function scopeAvailableToDepartment(Builder $query, int $departmentId): Builder
    {
        return $query->where(
            fn (Builder $q) => $q->whereNull('department_id')->orWhere('department_id', $departmentId),
        );
    }

    public function getCrossesMidnightAttribute(): bool
    {
        return $this->end_time <= $this->start_time;
    }
}