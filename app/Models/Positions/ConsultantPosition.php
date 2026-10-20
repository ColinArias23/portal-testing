<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\Concerns\AutoUppercase;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ConsultantPosition extends Model
{

    use AutoUppercase;

    protected $table = 'consultant_positions';

    protected array $uppercaseExclude = [
        'created_at',
        'updated_at',
    ];
    
    protected $fillable = [
        'title',
        'description',
    ];

    public function activeEmployees(): HasMany
    {
        return $this->hasMany(Employee::class, 'consultant_position_id')
            ->where('employment_status', 'ACTIVE');
    }

    public function scopeSearch(Builder $query, string $term): Builder
    {
        return $query->where('title', 'like', "%{$term}%");
    }
}