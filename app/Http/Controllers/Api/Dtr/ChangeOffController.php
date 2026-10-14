<?php

namespace App\Http\Controllers\Api\Dtr;

use App\Http\Controllers\Controller;
use App\Http\Requests\Dtr\RejectChangeOffRequest;
use App\Http\Requests\Dtr\StoreChangeOffRequest;
use App\Models\Department;
use App\Models\DtrChangeOff;
use App\Models\DtrSchedule;
use App\Services\Dtr\ChangeOffService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChangeOffController extends Controller
{
    public function __construct(private readonly ChangeOffService $changeOffs)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'month'         => ['required', 'integer', 'between:1,12'],
            'year'          => ['required', 'integer', 'between:2000,2100'],
        ]);

        $department = Department::query()->findOrFail($data['department_id']);

        return response()->json([
            'data' => $this->changeOffs->list($request->user(), $department, (int) $data['month'], (int) $data['year']),
        ]);
    }

    public function store(StoreChangeOffRequest $request, DtrSchedule $schedule): JsonResponse
    {
        $data = $request->validated();

        $changeOff = $this->changeOffs->request(
            $request->user(),
            $schedule,
            (int) $data['employee_id'],
            $data['work_date'],
            (int) $data['shift_id'],
            $data['reason'],
            $request->ip(),
            $request->userAgent(),
        );

        return response()->json(['data' => ['id' => $changeOff->id, 'status' => $changeOff->status->value]], 201);
    }

    public function approve(Request $request, DtrChangeOff $changeOff): JsonResponse
    {
        $result = $this->changeOffs->approve(
            $request->user(),
            $changeOff,
            $request->ip(),
            $request->userAgent(),
        );

        return response()->json([
            'data' => [
                'id'              => $result['change_off']->id,
                'status'          => $result['change_off']->status->value,
                'records_updated' => $result['records_updated'],
            ],
        ]);
    }

    public function reject(RejectChangeOffRequest $request, DtrChangeOff $changeOff): JsonResponse
    {
        $row = $this->changeOffs->reject(
            $request->user(),
            $changeOff,
            $request->validated('remarks'),
            $request->ip(),
            $request->userAgent(),
        );

        return response()->json(['data' => ['id' => $row->id, 'status' => $row->status->value]]);
    }
}
