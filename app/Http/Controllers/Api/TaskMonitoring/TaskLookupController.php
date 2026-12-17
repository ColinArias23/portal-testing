<?php

namespace App\Http\Controllers\Api\TaskMonitoring;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeDepartmentAssignment;
use App\Services\TaskMonitoring\TaskAccessService;
use App\Support\TaskMonitoring\TaskPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TaskLookupController extends Controller
{
    public function __construct(
        private readonly TaskPresenter $presenter,
        private readonly TaskAccessService $access,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $user    = $request->user();
        $isAdmin = $this->access->isAdmin($user);
        $headed  = $isAdmin ? null : $this->access->headedDepartmentIds($user);

        $departments = ($headed === [])
            ? collect()
            : Department::query()
                ->when($headed !== null, fn ($q) => $q->whereIn('id', $headed))
                ->orderBy('name')
                ->get(['id', 'name']);

        $departmentIds = $departments->pluck('id')->all();

        $membership = $departmentIds === []
            ? collect()
            : EmployeeDepartmentAssignment::query()
                ->whereNull('end_date')
                ->whereIn('department_id', $departmentIds)
                ->get(['employee_id', 'department_id'])
                ->groupBy('employee_id');

        $employees = $membership->isEmpty()
            ? collect()
            : Employee::query()
                ->whereIn('id', $membership->keys())
                ->whereHas('user', fn ($q) => $q->approved())
                ->orderBy('last_name')
                ->orderBy('first_name')
                ->get(['id', 'prefix', 'first_name', 'middle_name', 'last_name', 'suffix']);

        return response()->json([
            'access'      => [
                'is_admin'       => $isAdmin,
                'can_create'     => $this->access->canCreate($user),
                'department_ids' => array_map('intval', $departmentIds),
            ],
            'employees'   => $employees->map(fn (Employee $e) => $this->presenter->employee($e) + [
                'department_ids' => $membership->get($e->id)->pluck('department_id')->map(fn ($id) => (int) $id)->all(),
            ])->values()->all(),
            'departments' => $departments->map(fn (Department $d) => [
                'id'   => $d->id,
                'name' => $d->name,
            ])->values()->all(),
        ]);
    }
}
