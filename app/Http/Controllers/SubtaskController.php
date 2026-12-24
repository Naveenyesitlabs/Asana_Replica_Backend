<?php

namespace App\Http\Controllers;

use App\Http\Requests\Subtask\CreateSubtaskRequest;
use App\Http\Requests\Subtask\ReopenSubtaskRequest;
use App\Http\Requests\Task\AddTaskCommentRequest;
use App\Http\Requests\Task\DeleteTaskRequest;
use App\Http\Requests\Task\DownloadTaskAttachmentRequest;
use App\Http\Requests\Task\UploadTaskAttachmentRequest;
use App\Http\Requests\Task\UpdateTaskRequest;
use App\Services\TaskService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

    public function update(UpdateTaskRequest $request, TaskService $tasks): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Subtask updated successfully.',
            'data' => ['subtask' => $tasks->updateSubtask($request->user(), $request->validated())],
        ]);
    }

    public function reopen(ReopenSubtaskRequest $request, TaskService $tasks): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Subtask reopened successfully.',
            'data' => ['subtask' => $tasks->updateSubtask($request->user(), [
                'task_id' => $request->validated('task_id'),
                'task_status' => 'TODO',
            ])],
        ]);
    }

    public function delete(DeleteTaskRequest $request, TaskService $tasks): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Subtask deleted successfully.',
            'data' => ['subtask' => $tasks->deleteSubtask($request->user(), $request->validated('task_id'))],
        ]);
    }

    public function addComment(AddTaskCommentRequest $request, TaskService $tasks): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Subtask comment added successfully.',
            'data' => ['comment' => $tasks->addSubtaskComment(
                $request->user(), $request->validated('task_id'), $request->validated('comment_text'),
            )],
        ], 201);
    }

    public function uploadAttachment(UploadTaskAttachmentRequest $request, TaskService $tasks): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Subtask attachment uploaded successfully.',
            'data' => ['attachment' => $tasks->uploadSubtaskAttachment(
                $request->user(), $request->validated('task_id'), $request->file('attachment'),
            )],
        ], 201);
    }

    public function downloadAttachment(DownloadTaskAttachmentRequest $request, TaskService $tasks): StreamedResponse
    {
        return $tasks->downloadSubtaskAttachment($request->user(), $request->validated('attachment_id'));
    }
}
