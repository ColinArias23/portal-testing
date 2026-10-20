<?php

namespace App\Services\Positions;

use App\Repositories\Shared\EmployeeRepository;
use Illuminate\Support\Collection;

class PositionHolderFormatter
{
    public function __construct(
        private readonly EmployeeRepository $employees,
    ) {
    }

    public function format(Collection $holders): array
    {
        $departments = $this->employees->cachedDepartmentsById();

        return $holders
            ->map(fn ($employee) => [
                'id'              => $employee->id,
                'employee_number' => $employee->employee_number,
                'full_name'       => $employee->full_name,
                'departments'     => collect($employee->department_ids ?? [])
                    ->map(fn ($id) => $departments->get($id)?->name)
                    ->filter()
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();
    }
}