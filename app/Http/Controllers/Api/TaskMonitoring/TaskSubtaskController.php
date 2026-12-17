<?php

namespace App\Http\Controllers\Api\TaskMonitoring;

use App\Http\Controllers\Controller;
use App\Http\Requests\TaskMonitoring\SaveSubtaskRequest;
use App\Models\Task;
use App\Models\TaskSubtask;
use App\Services\TaskMonitoring\TaskService;
use App\Support\TaskMonitoring\TaskPresenter;
use Illuminate\Http\JsonResponse;

class TaskSubtaskController extends Controller
{
    public function __construct(
        private readonly TaskService $tasks,
        private readonly TaskPresenter $presenter,
    ) {
    }

    public function store(SaveSubtaskRequest $request, Task $task): JsonResponse
    {
        $subtask = $this->tasks->addSubtask($task, $request->validated('title'), $request->user());

        return response()->json(['data' => $this->presenter->subtask($subtask)], 201);
    }

    public function update(SaveSubtaskRequest $request, TaskSubtask $subtask): JsonResponse
    {
        $subtask = $this->tasks->updateSubtask($subtask, $request->validated(), $request->user());

        return response()->json(['data' => $this->presenter->subtask($subtask)]);
    }
}
