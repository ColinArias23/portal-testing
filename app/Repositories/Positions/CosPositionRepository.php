<?php

namespace App\Repositories\Positions;

use App\Models\CosPosition;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class CosPositionRepository
{
    public function paginate(?string $search, int $perPage): LengthAwarePaginator
    {
        $query = CosPosition::query()
            ->withCount('activeEmployees as holders_count')
            ->orderBy('title');

        if ($search) {
            $query->search($search);
        }

        return $query->paginate($perPage);
    }

    public function holders(CosPosition $position): Collection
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

    public function create(array $data): CosPosition
    {
        return CosPosition::create($data);
    }

    public function update(CosPosition $position, array $data): CosPosition
    {
        $position->update($data);

        return $position->fresh();
    }

    public function delete(CosPosition $position): void
    {
        $position->delete();
    }
}