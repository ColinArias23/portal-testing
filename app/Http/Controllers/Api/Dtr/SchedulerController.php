<?php

namespace App\Http\Controllers\Api\Dtr;

use App\Http\Controllers\Controller;
use App\Http\Requests\Dtr\AssignSchedulerRequest;
use App\Models\Department;
use App\Models\DtrDepartmentScheduler;
use App\Services\Dtr\SchedulerAssignmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SchedulerController extends Controller
{
    public function __construct(private readonly SchedulerAssignmentService $schedulers)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'department_id' => ['required', 'integer', 'exists:departments,id'],
        ]);

        $department = Department::query()->findOrFail($data['department_id']);

        return response()->json(['data' => $this->schedulers->list($request->user(), $department)]);
    }

    public function store(AssignSchedulerRequest $request): JsonResponse
    {
        $data       = $request->validated();
        $department = Department::query()->findOrFail($data['department_id']);

        $scheduler = $this->schedulers->assign(
            $request->user(),
            $department,
            (int) $data['employee_id'],
            $request->ip(),
            $request->userAgent(),
        );

        return response()->json(['data' => $this->schedulers->present($scheduler)], 201);
    }

    public function destroy(Request $request, DtrDepartmentScheduler $scheduler): JsonResponse
    {
        $this->schedulers->remove($request->user(), $scheduler, $request->ip(), $request->userAgent());

        return response()->json(['message' => 'Scheduler removed.']);
    }
}
