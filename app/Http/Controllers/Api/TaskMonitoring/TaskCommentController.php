<?php

namespace App\Http\Controllers\Api\TaskMonitoring;

use App\Http\Controllers\Controller;
use App\Http\Requests\TaskMonitoring\StoreTaskCommentRequest;
use App\Models\Task;
use App\Services\TaskMonitoring\TaskService;
use App\Support\TaskMonitoring\TaskPresenter;
use Illuminate\Http\JsonResponse;

class TaskCommentController extends Controller
{
    public function __construct(
        private readonly TaskService $tasks,
        private readonly TaskPresenter $presenter,
    ) {
    }

    public function store(StoreTaskCommentRequest $request, Task $task): JsonResponse
    {
        $comment = $this->tasks->addComment($task, $request->validated('body'), $request->user());

        return response()->json(['data' => $this->presenter->comment($comment)], 201);
    }
}
