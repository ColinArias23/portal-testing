<?php

namespace App\Http\Controllers\Api\Dtr;

use App\Http\Controllers\Controller;
use App\Http\Requests\Dtr\ReturnScheduleRequest;
use App\Http\Requests\Dtr\SaveScheduleRequest;
use App\Models\ActivityLog;
use App\Models\Department;
use App\Models\DtrSchedule;
use App\Services\Dtr\ScheduleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ScheduleController extends Controller
{
    public function __construct(private readonly ScheduleService $schedules)
    {
    }

    public function departments(Request $request): JsonResponse
    {
        $data = $request->validate([
            'month' => ['required', 'integer', 'between:1,12'],
            'year'  => ['required', 'integer', 'between:2000,2100'],
        ]);

        return response()->json($this->schedules->overview($request->user(), (int) $data['month'], (int) $data['year']));
    }

    public function show(Request $request): JsonResponse
    {
        $data = $request->validate([
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'month'         => ['required', 'integer', 'between:1,12'],
            'year'          => ['required', 'integer', 'between:2000,2100'],
        ]);

        $department = Department::query()->findOrFail($data['department_id']);

        return response()->json([
            'data' => $this->schedules->detail($request->user(), $department, (int) $data['month'], (int) $data['year']),
        ]);
    }

    public function save(SaveScheduleRequest $request): JsonResponse
    {
        $data       = $request->validated();
        $department = Department::query()->findOrFail($data['department_id']);
        $month      = (int) $data['month'];
        $year       = (int) $data['year'];

        $result = $this->schedules->save($request->user(), $department, $month, $year, $data['entries']);

        if ($result['schedule'] && ($result['added'] + $result['updated'] + $result['removed']) > 0) {
            $this->audit($request, 'dtr.schedule.saved', $result['schedule'], [
                'added'    => $result['added'],
                'updated'  => $result['updated'],
                'removed'  => $result['removed'],
                'reverted' => $result['reverted'] ?? false,
            ]);
        }

        return response()->json([
            'data' => $this->schedules->detail($request->user(), $department, $month, $year),
        ]);
    }

    public function submit(Request $request, DtrSchedule $schedule): JsonResponse
    {
        $schedule = $this->schedules->submit($request->user(), $schedule);

        $this->audit($request, 'dtr.schedule.submitted', $schedule);

        return response()->json(['data' => $this->detailFor($request, $schedule)]);
    }

    public function approve(Request $request, DtrSchedule $schedule): JsonResponse
    {
        $result = $this->schedules->approve($request->user(), $schedule);

        $this->audit($request, 'dtr.schedule.approved', $result['schedule'], [
            'records_updated' => $result['records_updated'],
        ]);

        return response()->json(['data' => $this->detailFor($request, $result['schedule'])]);
    }

    public function sendBack(ReturnScheduleRequest $request, DtrSchedule $schedule): JsonResponse
    {
        $schedule = $this->schedules->returnToHead(
            $request->user(),
            $schedule,
            $request->validated('remarks'),
        );

        $this->audit($request, 'dtr.schedule.returned', $schedule, ['remarks' => $schedule->review_remarks]);

        return response()->json(['data' => $this->detailFor($request, $schedule)]);
    }

    private function detailFor(Request $request, DtrSchedule $schedule): array
    {
        return $this->schedules->detail(
            $request->user(),
            $schedule->department()->firstOrFail(),
            (int) $schedule->period_end->month,
            (int) $schedule->period_end->year,
        );
    }

    private function audit(Request $request, string $action, DtrSchedule $schedule, array $payload = []): void
    {
        $schedule->loadMissing('department');

        ActivityLog::record(
            action: $action,
            userId: $request->user()?->id,
            subjectType: DtrSchedule::class,
            subjectId: $schedule->id,
            subjectLabel: $schedule->department?->name,
            payload: $payload + [
                'period' => $schedule->period_start->toDateString().' to '.$schedule->period_end->toDateString(),
            ],
            ip: $request->ip(),
            userAgent: $request->userAgent(),
        );
    }
}