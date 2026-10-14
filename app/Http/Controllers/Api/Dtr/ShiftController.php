<?php

namespace App\Http\Controllers\Api\Dtr;

use App\Exceptions\Dtr\DtrException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Dtr\SaveShiftRequest;
use App\Models\ActivityLog;
use App\Models\Department;
use App\Models\DtrShift;
use App\Models\User;
use App\Services\Dtr\ScheduleService;
use App\Services\Dtr\ShiftService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ShiftController extends Controller
{
    private const ADMIN_PERMISSION = 'dtr.manage';

    private const VIEW_PERMISSION = 'dtr.view';

    public function __construct(
        private readonly ShiftService $shifts,
        private readonly ScheduleService $schedules,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $user    = $request->user();
        $isAdmin = $user->can(self::ADMIN_PERMISSION);
        $headed  = $isAdmin ? [] : $this->schedules->headedDepartmentIds($user);
        $seesAll = $isAdmin
            || $user->can(self::VIEW_PERMISSION)
            || $this->schedules->canViewAll($user);

        $query = DtrShift::query()
            ->with('department:id,name,code')
            ->withCount('scheduleEntries')
            ->orderByDesc('is_default')
            ->orderBy('start_time')
            ->orderBy('name');

        if (! $seesAll) {
            $query->where(
                fn ($q) => $q->whereNull('department_id')->orWhereIn('department_id', $headed),
            );
        }

        $departments = $headed === []
            ? collect()
            : Department::query()->whereIn('id', $headed)->orderBy('name')->get(['id', 'name']);

        return response()->json([
            'data' => $query->get()->map(fn (DtrShift $s) => $this->present(
                $s,
                $isAdmin || ($s->department_id !== null && in_array($s->department_id, $headed, true)),
            ))->all(),
            'meta' => [
                'departments' => $departments->map(fn (Department $d) => [
                    'id'   => $d->id,
                    'name' => $d->name,
                ])->all(),
            ],
        ]);
    }

    public function store(SaveShiftRequest $request): JsonResponse
    {
        $user    = $request->user();
        $isAdmin = $this->authorizeWrite($user);

        $shift = $this->shifts->create(
            ['department_id' => $request->targetDepartmentId()] + $request->validated(),
            $user->id,
            $isAdmin,
        );

        $shift->load('department:id,name,code');

        $this->audit($request, 'dtr.shift.created', $shift, ['after' => $this->snapshot($shift)]);

        return response()->json(['data' => $this->present($shift->loadCount('scheduleEntries'), true)], 201);
    }

    public function update(SaveShiftRequest $request, DtrShift $shift): JsonResponse
    {
        $isAdmin = $this->authorizeWrite($request->user(), $shift);

        $shift->load('department:id,name,code');
        $before = $this->snapshot($shift);

        $shift = $this->shifts->update($shift, $request->validated(), $isAdmin);

        $shift->load('department:id,name,code');

        $this->audit($request, 'dtr.shift.updated', $shift, [
            'before' => $before,
            'after'  => $this->snapshot($shift),
        ]);

        return response()->json(['data' => $this->present($shift->loadCount('scheduleEntries'), true)]);
    }

    public function destroy(Request $request, DtrShift $shift): Response
    {
        $this->authorizeWrite($request->user(), $shift);

        $shift->load('department:id,name,code');
        $before = $this->snapshot($shift);

        $this->shifts->delete($shift);

        $this->audit($request, 'dtr.shift.deleted', $shift, ['before' => $before]);

        return response()->noContent();
    }

    private function authorizeWrite(User $user, ?DtrShift $shift = null): bool
    {
        if ($user->can(self::ADMIN_PERMISSION)) {
            return true;
        }

        if (! $this->schedules->isDepartmentHead($user)) {
            throw new DtrException('Only a department head can manage shift types.', 403);
        }

        if ($shift && ! in_array($shift->department_id, $this->schedules->headedDepartmentIds($user), true)) {
            throw new DtrException('You can only change shift types of your own department.', 403);
        }

        return false;
    }

    private function snapshot(DtrShift $shift): array
    {
        return [
            'name'          => $shift->name,
            'start_time'    => substr($shift->start_time, 0, 5),
            'end_time'      => substr($shift->end_time, 0, 5),
            'grace_minutes' => $shift->grace_minutes,
            'is_default'    => $shift->is_default,
            'is_active'     => $shift->is_active,
            'department'    => $shift->department?->name,
        ];
    }

    private function audit(Request $request, string $action, DtrShift $shift, array $payload): void
    {
        ActivityLog::record(
            action: $action,
            userId: $request->user()?->id,
            subjectType: DtrShift::class,
            subjectId: $shift->id,
            subjectLabel: $shift->name,
            payload: $payload,
            ip: $request->ip(),
            userAgent: $request->userAgent(),
        );
    }

    private function present(DtrShift $shift, bool $canEdit): array
    {
        return [
            'id'              => $shift->id,
            'name'            => $shift->name,
            'start_time'      => substr($shift->start_time, 0, 5),
            'end_time'        => substr($shift->end_time, 0, 5),
            'grace_minutes'   => $shift->grace_minutes,
            'is_default'      => $shift->is_default,
            'is_active'       => $shift->is_active,
            'crosses_midnight' => $shift->crosses_midnight,
            'scheduled_count' => $shift->schedule_entries_count ?? 0,
            'department'      => $shift->department ? [
                'id'   => $shift->department->id,
                'name' => $shift->department->name,
                'code' => $shift->department->code,
            ] : null,
            'can_edit'        => $canEdit,
        ];
    }
}