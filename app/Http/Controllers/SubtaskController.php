<?php

namespace App\Http\Controllers;

use App\Http\Requests\Subtask\CreateSubtaskRequest;
use App\Services\TaskService;
use Illuminate\Http\JsonResponse;

final class SubtaskController extends Controller
{
    public function store(CreateSubtaskRequest $request, TaskService $tasks): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Subtask created successfully.',
            'data' => ['subtask' => $tasks->createSubtask($request->user(), $request->validated())],
        ], 201);
    }
}
