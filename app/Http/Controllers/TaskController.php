<?php

namespace App\Http\Controllers;

use App\Http\Requests\Task\AddTaskCommentRequest;
use App\Http\Requests\Task\CreateTaskRequest;
use App\Http\Requests\Task\DeleteTaskRequest;
use App\Http\Requests\Task\DownloadTaskAttachmentRequest;
use App\Http\Requests\Task\DuplicateTaskRequest;
use App\Http\Requests\Task\GetTaskDetailsRequest;
use App\Http\Requests\Task\ListTasksRequest;
use App\Http\Requests\Task\TaskActivityHistoryRequest;
use App\Http\Requests\Task\UpdateTaskRequest;
use App\Http\Requests\Task\UploadTaskAttachmentRequest;
use App\Services\TaskService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class TaskController extends Controller
{
    public function uploadAttachment(UploadTaskAttachmentRequest $request, TaskService $tasks): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Task attachment uploaded successfully.',
            'data' => ['attachment' => $tasks->uploadAttachment(
                $request->user(),
                $request->validated('task_id'),
                $request->file('attachment'),
            )],
        ], 201);
    }

    public function downloadAttachment(DownloadTaskAttachmentRequest $request, TaskService $tasks): StreamedResponse
    {
        return $tasks->downloadAttachment($request->user(), $request->validated('attachment_id'));
    }

    public function addComment(AddTaskCommentRequest $request, TaskService $tasks): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Task comment added successfully.',
            'data' => ['comment' => $tasks->addComment(
                $request->user(),
                $request->validated('task_id'),
                $request->validated('comment_text'),
            )],
        ], 201);
    }

    public function activityHistory(TaskActivityHistoryRequest $request, TaskService $tasks): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Task activity history fetched successfully.',
            'data' => $tasks->activityHistory($request->user(), $request->validated()),
        ]);
    }

    public function delete(DeleteTaskRequest $request, TaskService $tasks): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Task deleted successfully.',
            'data' => ['task' => $tasks->delete($request->user(), $request->validated('task_id'))],
        ]);
    }

    public function duplicate(DuplicateTaskRequest $request, TaskService $tasks): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Task duplicated successfully.',
            'data' => ['task' => $tasks->duplicate($request->user(), $request->validated('task_id'))],
        ], 201);
    }

    public function update(UpdateTaskRequest $request, TaskService $tasks): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Task updated successfully.',
            'data' => ['task' => $tasks->update($request->user(), $request->validated())],
        ]);
    }

    public function show(GetTaskDetailsRequest $request, TaskService $tasks): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Task details fetched successfully.',
            'data' => ['task' => $tasks->getDetails($request->user(), $request->validated('task_id'))],
        ]);
    }

    public function index(ListTasksRequest $request, TaskService $tasks): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Tasks fetched successfully.',
            'data' => $tasks->list($request->user(), $request->validated()),
        ]);
    }

    public function store(CreateTaskRequest $request, TaskService $tasks): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Task created successfully.',
            'data' => ['task' => $tasks->create($request->user(), $request->validated())],
        ], 201);
    }
}
