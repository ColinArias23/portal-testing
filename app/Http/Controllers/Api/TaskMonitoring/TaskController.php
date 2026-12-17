<?php

namespace App\Http\Controllers\Api\TaskMonitoring;

use App\Http\Controllers\Controller;
use App\Http\Requests\TaskMonitoring\ListTasksRequest;
use App\Http\Requests\TaskMonitoring\SaveTaskRequest;
use App\Models\Task;
use App\Services\TaskMonitoring\TaskService;
use App\Support\TaskMonitoring\TaskPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TaskController extends Controller
{
    private const DEFAULT_PER_PAGE = 200;

    public function __construct(
        private readonly TaskService $tasks,
        private readonly TaskPresenter $presenter,
    ) {
    }

    public function index(ListTasksRequest $request): JsonResponse
    {
        $page = $this->tasks->paginate(
            $request->validated(),
            (int) ($request->validated('per_page') ?? self::DEFAULT_PER_PAGE),
            $request->user(),
        );

        return response()->json([
            'data' => $page->getCollection()->map(fn (Task $t) => $this->presenter->task($t))->all(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page'    => $page->lastPage(),
                'total'        => $page->total(),
            ],
        ]);
    }

    public function show(Request $request, Task $task): JsonResponse
    {
        $task = $this->tasks->find($task, $request->user());

        return response()->json(['data' => $this->presenter->task($task, true)]);
    }

    public function store(SaveTaskRequest $request): JsonResponse
    {
        $task = $this->tasks->create($request->validated(), $request->user());

        return response()->json(['data' => $this->presenter->task($task)], 201);
    }

    public function update(SaveTaskRequest $request, Task $task): JsonResponse
    {
        $task = $this->tasks->update($task, $request->validated(), $request->user());

        return response()->json(['data' => $this->presenter->task($task, true)]);
    }
}
