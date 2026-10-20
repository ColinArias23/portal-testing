<?php

namespace App\Repositories\Positions;

use App\Models\ConsultantPosition;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class ConsultantPositionRepository
{
    public function paginate(?string $search, int $perPage): LengthAwarePaginator
    {
        $query = ConsultantPosition::query()
            ->withCount('activeEmployees as holders_count')
            ->orderBy('title');

        if ($search) {
            $query->search($search);
        }

        return $query->paginate($perPage);
    }

    public function holders(ConsultantPosition $position): Collection
    {
        return $position->activeEmployees()
            ->select([
                'id',
                'employee_number',
                'prefix',
                'first_name',
                'middle_name',
                'last_name',
                'suffix',
                'department_ids',
            ])
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get();
    }

    public function create(array $data): ConsultantPosition
    {
        return ConsultantPosition::create($data);
    }

    public function update(ConsultantPosition $position, array $data): ConsultantPosition
    {
        $position->update($data);

        return $position->fresh();
    }

    public function delete(ConsultantPosition $position): void
    {
        $position->delete();
    }
}