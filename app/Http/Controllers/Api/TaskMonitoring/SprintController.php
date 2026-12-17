<?php

namespace App\Http\Controllers\Api\TaskMonitoring;

use App\Http\Controllers\Controller;
use App\Http\Requests\TaskMonitoring\CompleteSprintRequest;
use App\Http\Requests\TaskMonitoring\SaveSprintRequest;
use App\Http\Requests\TaskMonitoring\StartSprintRequest;
use App\Models\TaskSprint;
use App\Services\TaskMonitoring\SprintService;
use App\Support\TaskMonitoring\TaskPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SprintController extends Controller
{
    public function __construct(
        private readonly SprintService $sprints,
        private readonly TaskPresenter $presenter,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $this->sprints->closeExpired();

        return response()->json([
            'data' => $this->sprints->list($request->user())->map(fn (TaskSprint $s) => $this->presenter->sprint($s))->all(),
        ]);
    }

    public function store(SaveSprintRequest $request): JsonResponse
    {
        $sprint = $this->sprints->create($request->validated(), $request->user());

        return response()->json(['data' => $this->presenter->sprint($sprint)], 201);
    }

    public function update(SaveSprintRequest $request, TaskSprint $sprint): JsonResponse
    {
        return response()->json([
            'data' => $this->presenter->sprint($this->sprints->update($sprint, $request->validated(), $request->user())),
        ]);
    }

    public function start(StartSprintRequest $request, TaskSprint $sprint): JsonResponse
    {
        $started = $this->sprints->start($sprint, $request->validated(), $request->user());

        return response()->json(['data' => $this->presenter->sprint($started)]);
    }

    public function complete(CompleteSprintRequest $request, TaskSprint $sprint): JsonResponse
    {
        $closed = $this->sprints->complete(
            $sprint,
            $request->validated('target_sprint_id'),
            $request->user(),
        );

        return response()->json(['data' => $this->presenter->sprint($closed)]);
    }
}
