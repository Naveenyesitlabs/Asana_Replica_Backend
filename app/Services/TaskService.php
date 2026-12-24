<?php

namespace App\Services;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkspaceMember;
use App\Services\Common\ActivityLogger;
use App\Services\Common\MediaUrl;
use App\Services\Common\ProjectAccess;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Throwable;

final class TaskService
{
    public function __construct(
        private readonly ProjectAccess $projectAccess,
        private readonly ActivityLogger $activityLogger,
        private readonly MediaUrl $mediaUrl,
    ) {
    }

    public function uploadSubtaskAttachment(User $user, string $taskId, UploadedFile $file): array
    {
        return $this->uploadAttachment($user, $taskId, $file, true);
    }

    public function uploadAttachment(User $user, string $taskId, UploadedFile $file, bool $subtaskOnly = false): array
    {
        $storageKey = null;

        try {
            return DB::transaction(function () use ($user, $taskId, $file, $subtaskOnly, &$storageKey): array {
                [$actor, $task, $project] = $this->accessibleTask($user, $taskId);
                if ($subtaskOnly && $task->parent_task_id === null) {
                    throw ValidationException::withMessages(['task_id' => 'Select a subtask ID.']);
                }
                if ($project->archived_at !== null) {
                    throw ValidationException::withMessages(['task_id' => 'Restore this project before uploading attachments.']);
                }

                $fileName = basename(str_replace('\\', '/', $file->getClientOriginalName()));
                $fileName = mb_substr(preg_replace('/[\x00-\x1F\x7F]/u', '', $fileName), 0, 255) ?: 'attachment';
                $storageKey = $file->storeAs('task-attachments/'.$task->task_id, (string) Str::uuid(), 'local');
                if (! is_string($storageKey)) {
                    throw new ServiceUnavailableHttpException(null, 'The attachment could not be saved.');
                }

                $now = now('UTC');
                $attachmentId = (string) Str::uuid();
                $mimeType = $file->getMimeType() ?: 'application/octet-stream';
                $size = (int) $file->getSize();
                DB::table('task_attachments')->insert([
                    'attachment_id' => $attachmentId,
                    'task_id' => $task->task_id,
                    'uploaded_by_user_id' => $actor->user_id,
                    'original_file_name' => $fileName,
                    'storage_key' => $storageKey,
                    'mime_type' => $mimeType,
                    'file_size_bytes' => $size,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $this->activityLogger->record(
                    'TASK_MANAGEMENT', 'TASK_ATTACHMENT_ADDED', 'SUCCESS',
                    $task->assignee_user_id ?? $actor->user_id, $actor->user_id, 'TASK', $task->task_id,
                    ['project_id' => $project->project_id, 'attachment_id' => $attachmentId],
                );

                return [
                    'attachment_id' => $attachmentId,
                    'task_id' => $task->task_id,
                    'original_file_name' => $fileName,
                    'mime_type' => $mimeType,
                    'file_size_bytes' => $size,
                    'uploaded_by' => ['user_id' => $actor->user_id, 'full_name' => $actor->full_name],
                    'created_at' => $now->toIso8601String(),
                ];
            });
        } catch (Throwable $exception) {
            if (is_string($storageKey)) {
                Storage::disk('local')->delete($storageKey);
            }

            throw $exception;
        }
    }

    public function downloadSubtaskAttachment(User $user, string $attachmentId): StreamedResponse
    {
        return $this->downloadAttachment($user, $attachmentId, true);
    }

    public function downloadAttachment(User $user, string $attachmentId, bool $subtaskOnly = false): StreamedResponse
    {
        $attachment = DB::table('task_attachments')
            ->where('attachment_id', $attachmentId)
            ->whereNull('deleted_at')
            ->first();
        if ($attachment === null) {
            abort(404);
        }
        [$actor, $task, $project] = $this->accessibleTask($user, $attachment->task_id);
        if ($subtaskOnly && $task->parent_task_id === null) {
            throw ValidationException::withMessages(['attachment_id' => 'Select a subtask attachment.']);
        }
        $disk = Storage::disk('local');
        if (! $disk->exists($attachment->storage_key)) {
            abort(404);
        }

        $this->activityLogger->record(
            'TASK_MANAGEMENT', 'TASK_ATTACHMENT_DOWNLOADED', 'SUCCESS',
            $task->assignee_user_id ?? $actor->user_id, $actor->user_id, 'TASK', $task->task_id,
            ['project_id' => $project->project_id, 'attachment_id' => $attachmentId],
        );

        return $disk->download($attachment->storage_key, $attachment->original_file_name, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function addSubtaskComment(User $user, string $taskId, string $text): array
    {
        return $this->addComment($user, $taskId, $text, true);
    }

    public function addComment(User $user, string $taskId, string $text, bool $subtaskOnly = false): array
    {
        return DB::transaction(function () use ($user, $taskId, $text, $subtaskOnly): array {
            $task = Task::query()->whereKey($taskId)->lockForUpdate()->first();
            if ($task === null) {
                abort(404);
            }
            $section = DB::table('project_sections')->where('section_id', $task->section_id)->first(['project_id']);
            if ($section === null) {
                abort(404);
            }
            [$actor, $project] = $this->readableProject($user, $section->project_id);
            if ($subtaskOnly && $task->parent_task_id === null) {
                throw ValidationException::withMessages(['task_id' => 'Select a subtask ID.']);
            }
            if ($project->archived_at !== null) {
                throw ValidationException::withMessages(['task_id' => 'Restore this project before commenting on tasks.']);
            }

            $now = now('UTC');
            $commentId = (string) Str::uuid();
            DB::table('task_comments')->insert([
                'comment_id' => $commentId,
                'task_id' => $task->task_id,
                'author_user_id' => $actor->user_id,
                'comment_text' => $text,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $this->activityLogger->record(
                'TASK_MANAGEMENT', 'TASK_COMMENT_CREATED', 'SUCCESS',
                $task->assignee_user_id ?? $actor->user_id, $actor->user_id, 'TASK', $task->task_id,
                ['project_id' => $project->project_id, 'comment_id' => $commentId],
            );

            return [
                'comment_id' => $commentId,
                'task_id' => $task->task_id,
                'comment_text' => $text,
                'author' => [
                    'user_id' => $actor->user_id,
                    'full_name' => $actor->full_name,
                    'profile_picture_url' => $this->mediaUrl->forStorageKey($actor->profile_picture_storage_key),
                ],
                'created_at' => $now->toIso8601String(),
                'updated_at' => $now->toIso8601String(),
            ];
        });
    }

    public function activityHistory(User $user, array $filters): array
    {
        $task = Task::query()->withTrashed()->find($filters['task_id']);
        if ($task === null) {
            abort(404);
        }
        $section = DB::table('project_sections')->where('section_id', $task->section_id)->first(['project_id']);
        if ($section === null) {
            abort(404);
        }
        $this->readableProject($user, $section->project_id);

        $history = DB::table('activity_logs')
            ->leftJoin('users', 'users.user_id', '=', 'activity_logs.performed_by_user_id')
            ->where('activity_logs.module_name', 'TASK_MANAGEMENT')
            ->where('activity_logs.record_type', 'TASK')
            ->where('activity_logs.record_id', $task->task_id)
            ->orderByDesc('activity_logs.occurred_at')
            ->orderByDesc('activity_logs.log_id')
            ->select('activity_logs.log_id', 'activity_logs.action_code', 'activity_logs.result',
                'activity_logs.occurred_at', 'activity_logs.safe_details',
                'activity_logs.performed_by_user_id', 'users.full_name', 'users.profile_picture_storage_key')
            ->paginate($filters['per_page'] ?? 20, ['*'], 'page', $filters['page'] ?? 1);

        return [
            'task_id' => $task->task_id,
            'activities' => $history->getCollection()->map(fn (object $log): array => [
                'log_id' => $log->log_id,
                'action' => $log->action_code,
                'result' => $log->result,
                'actor' => $log->performed_by_user_id === null ? null : [
                    'user_id' => $log->performed_by_user_id,
                    'full_name' => $log->full_name,
                    'profile_picture_url' => $this->mediaUrl->forStorageKey($log->profile_picture_storage_key),
                ],
                'details' => json_decode($log->safe_details ?? '{}', true) ?? [],
                'occurred_at' => Carbon::parse($log->occurred_at, 'UTC')->toIso8601String(),
            ])->all(),
            'pagination' => [
                'current_page' => $history->currentPage(),
                'per_page' => $history->perPage(),
                'total' => $history->total(),
                'last_page' => $history->lastPage(),
            ],
        ];
    }

    public function deleteSubtask(User $user, string $taskId): array
    {
        return $this->delete($user, $taskId, true);
    }

    public function delete(User $user, string $taskId, bool $subtaskOnly = false): array
    {
        return DB::transaction(function () use ($user, $taskId, $subtaskOnly): array {
            [$actor, $task, $project] = $this->editableTask($user, $taskId, 'delete');
            if ($subtaskOnly && $task->parent_task_id === null) {
                throw ValidationException::withMessages(['task_id' => 'Select a subtask ID.']);
            }
            $now = now('UTC');
            $updates = ['deleted_at' => $now, 'updated_at' => $now, 'updated_by_user_id' => $actor->user_id];

            $deletedSubtasks = DB::table('tasks')
                ->where('parent_task_id', $task->task_id)
                ->whereNull('deleted_at')
                ->update($updates);
            DB::table('tasks')->where('task_id', $task->task_id)->update($updates);

            $this->activityLogger->record(
                'TASK_MANAGEMENT', 'TASK_DELETED', 'SUCCESS',
                $task->assignee_user_id ?? $actor->user_id, $actor->user_id, 'TASK', $task->task_id,
                ['project_id' => $project->project_id, 'deleted_subtasks' => $deletedSubtasks],
            );

            return [
                'task_id' => $task->task_id,
                'deleted' => true,
                'deleted_subtasks' => $deletedSubtasks,
                'deleted_at' => $now->toIso8601String(),
            ];
        });
    }

    public function duplicate(User $user, string $taskId): array
    {
        return DB::transaction(function () use ($user, $taskId): array {
            [$actor, $source, $project] = $this->editableTask($user, $taskId, 'duplicate');
            if ($source->parent_task_id !== null) {
                throw ValidationException::withMessages(['task_id' => 'Subtask duplication is handled in Module 6.']);
            }

            $section = DB::table('project_sections')
                ->where('section_id', $source->section_id)
                ->lockForUpdate()
                ->first();
            if ($section === null) {
                abort(404);
            }

            $copy = Task::query()->create([
                'task_id' => (string) Str::uuid(),
                'section_id' => $source->section_id,
                'task_name' => $source->task_name,
                'description' => $source->description,
                'position' => ((int) DB::table('tasks')->where('section_id', $source->section_id)
                    ->whereNull('deleted_at')->max('position')) + 1,
                'assignee_user_id' => null,
                'assigned_at' => null,
                'start_date' => $source->start_date?->toDateString(),
                'due_date' => $source->due_date?->toDateString(),
                'priority' => $source->priority,
                'task_status' => 'TODO',
                'parent_task_id' => null,
                'completed_at' => null,
                'created_by_user_id' => $actor->user_id,
                'updated_by_user_id' => $actor->user_id,
            ]);

            $this->activityLogger->record(
                'TASK_MANAGEMENT', 'TASK_DUPLICATED', 'SUCCESS',
                $actor->user_id, $actor->user_id, 'TASK', $copy->task_id,
                ['project_id' => $project->project_id, 'source_task_id' => $source->task_id],
            );

            return $this->getDetails($actor, $copy->task_id);
        });
    }

    public function updateSubtask(User $user, array $data): array
    {
        return $this->update($user, $data, true);
    }

    public function update(User $user, array $data, bool $subtaskOnly = false): array
    {
        return DB::transaction(function () use ($user, $data, $subtaskOnly): array {
            [$actor, $task, $project] = $this->editableTask($user, $data['task_id'], 'update');
            if ($subtaskOnly && $task->parent_task_id === null) {
                throw ValidationException::withMessages(['task_id' => 'Select a subtask ID.']);
            }

            $newStart = array_key_exists('start_date', $data) ? $data['start_date'] : $task->start_date?->toDateString();
            $newDue = array_key_exists('due_date', $data) ? $data['due_date'] : $task->due_date?->toDateString();
            if ($newStart !== null && $newDue !== null && $newDue < $newStart) {
                throw ValidationException::withMessages(['due_date' => 'Due date cannot be before start date.']);
            }

            $oldAssigneeId = $task->assignee_user_id;
            $newAssigneeId = array_key_exists('assignee_user_id', $data) ? $data['assignee_user_id'] : $oldAssigneeId;
            $oldCollaboratorIds = DB::table('task_collaborators')->where('task_id', $task->task_id)->pluck('user_id')->all();
            $replaceCollaborators = array_key_exists('collaborator_user_ids', $data) || ($data['clear_collaborators'] ?? false);
            $newCollaboratorIds = ($data['clear_collaborators'] ?? false)
                ? [] : ($data['collaborator_user_ids'] ?? $oldCollaboratorIds);
            if ($newAssigneeId !== null && in_array($newAssigneeId, $newCollaboratorIds, true)) {
                throw ValidationException::withMessages(['collaborator_user_ids' => 'The assignee cannot also be a collaborator.']);
            }
            if ($newAssigneeId !== null && $newAssigneeId !== $oldAssigneeId) {
                $this->ensureParticipantCanAccess($project, $newAssigneeId, 'assignee_user_id');
            }
            $collaboratorsToAdd = $replaceCollaborators ? array_values(array_diff($newCollaboratorIds, $oldCollaboratorIds)) : [];
            $collaboratorsToRemove = $replaceCollaborators ? array_values(array_diff($oldCollaboratorIds, $newCollaboratorIds)) : [];
            foreach ($collaboratorsToAdd as $collaboratorId) {
                $this->ensureParticipantCanAccess($project, $collaboratorId, 'collaborator_user_ids');
            }

            $oldSectionId = $task->section_id;
            if (isset($data['section_id']) && $data['section_id'] !== $oldSectionId) {
                $target = DB::table('project_sections')
                    ->where('section_id', $data['section_id'])
                    ->where('project_id', $project->project_id)
                    ->lockForUpdate()
                    ->first();
                if ($target === null) {
                    throw ValidationException::withMessages(['section_id' => 'Section not found in this project.']);
                }
                $task->section_id = $target->section_id;
                $task->position = ((int) DB::table('tasks')->where('section_id', $target->section_id)
                    ->whereNull('deleted_at')->max('position')) + 1;
            }

            foreach (['task_name', 'description', 'start_date', 'due_date', 'priority', 'task_status', 'assignee_user_id'] as $field) {
                if (array_key_exists($field, $data)) {
                    $task->{$field} = $data[$field];
                }
            }
            $now = now('UTC');
            if ($newAssigneeId !== $oldAssigneeId) {
                $task->assigned_at = $newAssigneeId === null ? null : $now;
            }
            if (array_key_exists('task_status', $data) && $task->task_status !== $task->getOriginal('task_status')) {
                $task->completed_at = $task->task_status === 'COMPLETED' ? $now : null;
            }
            $changedFields = array_keys($task->getDirty());
            if ($collaboratorsToAdd !== [] || $collaboratorsToRemove !== []) {
                $changedFields[] = 'collaborators';
            }

            if ($changedFields !== []) {
                $task->updated_by_user_id = $actor->user_id;
                $task->updated_at = $now;
                $task->save();

                if ($collaboratorsToRemove !== []) {
                    DB::table('task_collaborators')->where('task_id', $task->task_id)
                        ->whereIn('user_id', $collaboratorsToRemove)->delete();
                }
                if ($collaboratorsToAdd !== []) {
                    DB::table('task_collaborators')->insert(array_map(static fn (string $id): array => [
                        'task_id' => $task->task_id,
                        'user_id' => $id,
                        'added_by_user_id' => $actor->user_id,
                        'added_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ], $collaboratorsToAdd));
                }
                $this->activityLogger->record(
                    'TASK_MANAGEMENT', 'TASK_UPDATED', 'SUCCESS',
                    $newAssigneeId ?? $actor->user_id, $actor->user_id, 'TASK', $task->task_id,
                    ['project_id' => $project->project_id, 'changed_fields' => $changedFields,
                        'old_section_id' => $oldSectionId, 'new_section_id' => $task->section_id,
                        'old_assignee_user_id' => $oldAssigneeId, 'new_assignee_user_id' => $newAssigneeId],
                );
            }

            return $this->getDetails($actor, $task->task_id);
        });
    }

    public function getDetails(User $user, string $taskId): array
    {
        $task = Task::query()->find($taskId);
        if ($task === null) {
            abort(404);
        }
        $section = DB::table('project_sections')
            ->where('section_id', $task->section_id)
            ->first(['project_id', 'section_name']);
        if ($section === null) {
            abort(404);
        }
        [$actor] = $this->readableProject($user, $section->project_id);

        $assignee = $task->assignee_user_id === null ? null : User::query()->find($task->assignee_user_id);
        $collaborators = DB::table('task_collaborators')
            ->join('users', 'users.user_id', '=', 'task_collaborators.user_id')
            ->where('task_collaborators.task_id', $taskId)
            ->orderBy('users.full_name')
            ->get(['users.user_id', 'users.full_name', 'users.profile_picture_storage_key', 'task_collaborators.added_at'])
            ->map(fn (object $member): array => [
                'user_id' => $member->user_id,
                'full_name' => $member->full_name,
                'profile_picture_url' => $this->mediaUrl->forStorageKey($member->profile_picture_storage_key),
                'added_at' => Carbon::parse($member->added_at, 'UTC')->toIso8601String(),
            ])->all();

        $comments = DB::table('task_comments')
            ->join('users as author', 'author.user_id', '=', 'task_comments.author_user_id')
            ->where('task_comments.task_id', $taskId)
            ->whereNull('task_comments.deleted_at')
            ->orderBy('task_comments.created_at')
            ->get(['task_comments.comment_id', 'task_comments.comment_text', 'task_comments.created_at',
                'task_comments.updated_at', 'author.user_id as author_user_id', 'author.full_name as author_name',
                'author.profile_picture_storage_key as author_picture_key'])
            ->map(fn (object $comment): array => [
                'comment_id' => $comment->comment_id,
                'comment_text' => $comment->comment_text,
                'author' => [
                    'user_id' => $comment->author_user_id,
                    'full_name' => $comment->author_name,
                    'profile_picture_url' => $this->mediaUrl->forStorageKey($comment->author_picture_key),
                ],
                'created_at' => Carbon::parse($comment->created_at, 'UTC')->toIso8601String(),
                'updated_at' => Carbon::parse($comment->updated_at, 'UTC')->toIso8601String(),
            ])->all();

        $attachments = DB::table('task_attachments')
            ->join('users as uploader', 'uploader.user_id', '=', 'task_attachments.uploaded_by_user_id')
            ->where('task_attachments.task_id', $taskId)
            ->whereNull('task_attachments.deleted_at')
            ->orderBy('task_attachments.created_at')
            ->get(['task_attachments.attachment_id', 'task_attachments.original_file_name',
                'task_attachments.mime_type', 'task_attachments.file_size_bytes', 'task_attachments.created_at',
                'uploader.user_id as uploader_user_id', 'uploader.full_name as uploader_name'])
            ->map(static fn (object $attachment): array => [
                'attachment_id' => $attachment->attachment_id,
                'original_file_name' => $attachment->original_file_name,
                'mime_type' => $attachment->mime_type,
                'file_size_bytes' => (int) $attachment->file_size_bytes,
                'uploaded_by' => [
                    'user_id' => $attachment->uploader_user_id,
                    'full_name' => $attachment->uploader_name,
                ],
                'created_at' => Carbon::parse($attachment->created_at, 'UTC')->toIso8601String(),
            ])->all();

        $today = now($actor->account_preferences['timezone'] ?? 'UTC')->toDateString();

        $subtasks = $task->parent_task_id === null
            ? DB::table('tasks as subtasks')
                ->leftJoin('users as subtask_assignee', 'subtask_assignee.user_id', '=', 'subtasks.assignee_user_id')
                ->where('subtasks.parent_task_id', $task->task_id)
                ->whereNull('subtasks.deleted_at')
                ->orderBy('subtasks.position')
                ->orderBy('subtasks.task_id')
                ->get([
                    'subtasks.task_id', 'subtasks.task_name', 'subtasks.description',
                    'subtasks.assignee_user_id', 'subtask_assignee.full_name as assignee_name',
                    'subtask_assignee.profile_picture_storage_key as assignee_picture_key',
                    'subtasks.start_date', 'subtasks.due_date', 'subtasks.priority',
                    'subtasks.task_status', 'subtasks.position', 'subtasks.completed_at',
                ])
                ->map(fn (object $subtask): array => [
                    'task_id' => $subtask->task_id,
                    'task_name' => $subtask->task_name,
                    'description' => $subtask->description,
                    'assignee_user_id' => $subtask->assignee_user_id,
                    'assignee' => $subtask->assignee_user_id === null ? null : [
                        'user_id' => $subtask->assignee_user_id,
                        'full_name' => $subtask->assignee_name,
                        'profile_picture_url' => $this->mediaUrl->forStorageKey($subtask->assignee_picture_key),
                    ],
                    'start_date' => $subtask->start_date,
                    'due_date' => $subtask->due_date,
                    'priority' => $subtask->priority,
                    'task_status' => $subtask->task_status,
                    'position' => $subtask->position,
                    'completed_at' => $subtask->completed_at === null ? null : Carbon::parse($subtask->completed_at, 'UTC')->toIso8601String(),
                ])
                ->all()
            : [];
        $totalSubtasks = count($subtasks);
        $completedSubtasks = count(array_filter($subtasks, static fn (array $subtask): bool => $subtask['task_status'] === 'COMPLETED'));

        return [
            'task_id' => $task->task_id,
            'parent_task_id' => $task->parent_task_id,
            'project_id' => $section->project_id,
            'section_id' => $task->section_id,
            'section_name' => $section->section_name,
            'task_name' => $task->task_name,
            'description' => $task->description,
            'position' => $task->position,
            'assignee_user_id' => $task->assignee_user_id,
            'assignee' => $assignee === null ? null : [
                'user_id' => $assignee->user_id,
                'full_name' => $assignee->full_name,
                'profile_picture_url' => $this->mediaUrl->forStorageKey($assignee->profile_picture_storage_key),
            ],
            'collaborators' => $collaborators,
            'start_date' => $task->start_date?->toDateString(),
            'due_date' => $task->due_date?->toDateString(),
            'priority' => $task->priority,
            'task_status' => $task->task_status,
            'is_overdue' => $task->due_date !== null && $task->due_date->toDateString() < $today && $task->task_status !== 'COMPLETED',
            'assigned_at' => $task->assigned_at?->toIso8601String(),
            'completed_at' => $task->completed_at?->toIso8601String(),
            'created_by_user_id' => $task->created_by_user_id,
            'updated_by_user_id' => $task->updated_by_user_id,
            'created_at' => $task->created_at?->toIso8601String(),
            'updated_at' => $task->updated_at?->toIso8601String(),
            'comments' => $comments,
            'attachments' => $attachments,
            'subtasks' => $subtasks,
            'subtask_progress' => $task->parent_task_id === null ? [
                'total' => $totalSubtasks,
                'completed' => $completedSubtasks,
                'completion_percentage' => $totalSubtasks === 0 ? 0 : round($completedSubtasks * 100 / $totalSubtasks, 2),
            ] : null,
        ];
    }

    public function list(User $user, array $filters): array
    {
        [$actor, $project] = $this->readableProject($user, $filters['project_id']);

        $today = now($actor->account_preferences['timezone'] ?? 'UTC')->toDateString();
        $tasks = DB::table('tasks')
            ->join('project_sections', 'project_sections.section_id', '=', 'tasks.section_id')
            ->leftJoin('users as assignee', 'assignee.user_id', '=', 'tasks.assignee_user_id')
            ->where('project_sections.project_id', $project->project_id)
            ->whereNull('tasks.deleted_at')
            ->whereNull('tasks.parent_task_id');

        if (! empty($filters['search'])) {
            $tasks->where('tasks.task_name', 'like', '%'.$filters['search'].'%');
        }
        foreach (['section_id', 'assignee_user_id', 'task_status', 'priority'] as $field) {
            if (isset($filters[$field])) {
                $tasks->where('tasks.'.$field, $filters[$field]);
            }
        }
        if ($filters['assigned_to_me'] ?? false) {
            $tasks->where('tasks.assignee_user_id', $actor->user_id);
        }
        if ($filters['overdue'] ?? false) {
            $tasks->where('tasks.due_date', '<', $today)
                ->where('tasks.task_status', '<>', 'COMPLETED');
        }
        if (isset($filters['due_date_from'])) {
            $tasks->where('tasks.due_date', '>=', $filters['due_date_from']);
        }
        if (isset($filters['due_date_to'])) {
            $tasks->where('tasks.due_date', '<=', $filters['due_date_to']);
        }

        $direction = $filters['sort_direction'] ?? 'asc';
        $sortBy = $filters['sort_by'] ?? 'position';
        $tasks->orderBy('project_sections.position');
        if ($sortBy === 'priority') {
            $tasks->orderByRaw("CASE tasks.priority WHEN 'LOW' THEN 1 WHEN 'MEDIUM' THEN 2 WHEN 'HIGH' THEN 3 WHEN 'URGENT' THEN 4 END {$direction}");
        } else {
            if ($sortBy === 'due_date') {
                $tasks->orderByRaw('tasks.due_date IS NULL');
            }
            $tasks->orderBy('tasks.'.$sortBy, $direction);
        }
        $page = $tasks->orderBy('tasks.task_id')
            ->select(
                'tasks.task_id', 'tasks.section_id', 'project_sections.section_name',
                'tasks.task_name', 'tasks.position', 'tasks.assignee_user_id',
                'assignee.full_name as assignee_name',
                'assignee.profile_picture_storage_key as assignee_picture_key',
                'tasks.start_date', 'tasks.due_date', 'tasks.priority',
                'tasks.task_status', 'tasks.completed_at', 'tasks.created_at',
            )
            ->paginate($filters['per_page'] ?? 20, ['*'], 'page', $filters['page'] ?? 1);

        return [
            'project_id' => $project->project_id,
            'tasks' => array_map(fn (object $task): array => [
                'task_id' => $task->task_id,
                'section_id' => $task->section_id,
                'section_name' => $task->section_name,
                'task_name' => $task->task_name,
                'position' => $task->position,
                'assignee_user_id' => $task->assignee_user_id,
                'assignee' => $task->assignee_user_id === null ? null : [
                    'user_id' => $task->assignee_user_id,
                    'full_name' => $task->assignee_name,
                    'profile_picture_url' => $this->mediaUrl->forStorageKey($task->assignee_picture_key),
                ],
                'start_date' => $task->start_date,
                'due_date' => $task->due_date,
                'priority' => $task->priority,
                'task_status' => $task->task_status,
                'is_overdue' => $task->due_date !== null && $task->due_date < $today && $task->task_status !== 'COMPLETED',
                'completed_at' => $task->completed_at === null ? null : Carbon::parse($task->completed_at, 'UTC')->toIso8601String(),
                'created_at' => Carbon::parse($task->created_at, 'UTC')->toIso8601String(),
            ], $page->items()),
            'pagination' => [
                'current_page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
            ],
        ];
    }

    public function createSubtask(User $user, array $data): array
    {
        $parent = Task::query()->find($data['parent_task_id']);
        if ($parent === null) {
            throw ValidationException::withMessages(['parent_task_id' => 'Parent task not found.']);
        }
        if ($parent->parent_task_id !== null) {
            throw ValidationException::withMessages(['parent_task_id' => 'A subtask cannot have its own subtasks.']);
        }
        $projectId = DB::table('project_sections')->where('section_id', $parent->section_id)->value('project_id');
        if ($projectId === null) {
            throw ValidationException::withMessages(['parent_task_id' => 'Parent task not found.']);
        }

        return $this->create($user, array_merge($data, [
            'project_id' => $projectId,
            'section_id' => $parent->section_id,
        ]));
    }

    public function create(User $user, array $data): array
    {
        return DB::transaction(function () use ($user, $data): array {
            $actor = User::query()->whereKey($user->user_id)->lockForUpdate()->first();
            if ($actor?->account_status !== 'ACTIVE' || $actor->email_verified_at === null) {
                throw new AuthorizationException('Only active, verified users can create tasks.');
            }

            $project = Project::query()->whereKey($data['project_id'])->lockForUpdate()->first();
            if ($project === null) {
                throw ValidationException::withMessages(['project_id' => 'Project not found.']);
            }
            $membership = WorkspaceMember::query()
                ->where('workspace_id', $project->workspace_id)
                ->where('user_id', $actor->user_id)
                ->where('member_status', 'ACTIVE')
                ->first();
            if ($membership === null || ! $this->projectAccess->canManage($actor, $membership, $project)) {
                throw new AuthorizationException('You cannot create tasks in this project.');
            }
            if ($project->archived_at !== null) {
                throw ValidationException::withMessages(['project_id' => 'Restore this project before creating tasks.']);
            }

            $section = DB::table('project_sections')
                ->where('section_id', $data['section_id'])
                ->where('project_id', $project->project_id)
                ->lockForUpdate()
                ->first();
            if ($section === null) {
                throw ValidationException::withMessages(['section_id' => 'Section not found in this project.']);
            }

            $parentTaskId = $data['parent_task_id'] ?? null;
            if ($parentTaskId !== null) {
                $parent = Task::query()->whereKey($parentTaskId)->lockForUpdate()->first();
                if ($parent === null || $parent->section_id !== $section->section_id) {
                    throw ValidationException::withMessages(['parent_task_id' => 'Parent task not found in this section.']);
                }
                if ($parent->parent_task_id !== null) {
                    throw ValidationException::withMessages(['parent_task_id' => 'A subtask cannot have its own subtasks.']);
                }
            }

            $assigneeId = $data['assignee_user_id'] ?? null;
            $collaboratorIds = $data['collaborator_user_ids'] ?? [];
            if ($assigneeId !== null && in_array($assigneeId, $collaboratorIds, true)) {
                throw ValidationException::withMessages(['collaborator_user_ids' => 'The assignee cannot also be a collaborator.']);
            }
            foreach (array_unique(array_merge($assigneeId ? [$assigneeId] : [], $collaboratorIds)) as $participantId) {
                $this->ensureParticipantCanAccess(
                    $project,
                    $participantId,
                    $participantId === $assigneeId ? 'assignee_user_id' : 'collaborator_user_ids',
                );
            }

            $now = now('UTC');
            $status = $data['task_status'] ?? 'TODO';
            $task = Task::query()->create([
                'task_id' => (string) Str::uuid(),
                'section_id' => $section->section_id,
                'task_name' => $data['task_name'],
                'description' => $data['description'] ?? null,
                'position' => ((int) DB::table('tasks')->where('section_id', $section->section_id)->whereNull('deleted_at')->max('position')) + 1,
                'assignee_user_id' => $assigneeId,
                'assigned_at' => $assigneeId ? $now : null,
                'start_date' => $data['start_date'] ?? null,
                'due_date' => $data['due_date'] ?? null,
                'priority' => $data['priority'] ?? 'MEDIUM',
                'task_status' => $status,
                'parent_task_id' => $parentTaskId,
                'completed_at' => $status === 'COMPLETED' ? $now : null,
                'created_by_user_id' => $actor->user_id,
                'updated_by_user_id' => $actor->user_id,
            ]);

            if ($collaboratorIds !== []) {
                DB::table('task_collaborators')->insert(array_map(static fn (string $id): array => [
                    'task_id' => $task->task_id,
                    'user_id' => $id,
                    'added_by_user_id' => $actor->user_id,
                    'added_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $collaboratorIds));
            }

            $this->activityLogger->record(
                'TASK_MANAGEMENT', $parentTaskId === null ? 'TASK_CREATED' : 'SUBTASK_CREATED', 'SUCCESS',
                $assigneeId ?? $actor->user_id, $actor->user_id, 'TASK', $task->task_id,
                ['project_id' => $project->project_id, 'section_id' => $section->section_id, 'parent_task_id' => $parentTaskId],
            );

            return [
                'task_id' => $task->task_id,
                'parent_task_id' => $task->parent_task_id,
                'project_id' => $project->project_id,
                'section_id' => $task->section_id,
                'task_name' => $task->task_name,
                'description' => $task->description,
                'assignee_user_id' => $task->assignee_user_id,
                'collaborator_user_ids' => $collaboratorIds,
                'start_date' => $task->start_date?->toDateString(),
                'due_date' => $task->due_date?->toDateString(),
                'priority' => $task->priority,
                'task_status' => $task->task_status,
                'position' => $task->position,
                'completed_at' => $task->completed_at?->toIso8601String(),
                'created_at' => $task->created_at?->toIso8601String(),
            ];
        });
    }

    private function accessibleTask(User $user, string $taskId): array
    {
        $task = Task::query()->find($taskId);
        if ($task === null) {
            abort(404);
        }
        $section = DB::table('project_sections')->where('section_id', $task->section_id)->first(['project_id']);
        if ($section === null) {
            abort(404);
        }
        [$actor, $project] = $this->readableProject($user, $section->project_id);

        return [$actor, $task, $project];
    }

    private function editableTask(User $user, string $taskId, string $action): array
    {
        $actor = User::query()->whereKey($user->user_id)->lockForUpdate()->first();
        if ($actor?->account_status !== 'ACTIVE' || $actor->email_verified_at === null) {
            throw new AuthorizationException('Only active, verified users can '.$action.' tasks.');
        }

        $task = Task::query()->whereKey($taskId)->lockForUpdate()->first();
        if ($task === null) {
            abort(404);
        }
        $section = DB::table('project_sections')->where('section_id', $task->section_id)->first(['project_id']);
        if ($section === null || ($project = Project::query()->whereKey($section->project_id)->lockForUpdate()->first()) === null) {
            abort(404);
        }
        $membership = WorkspaceMember::query()
            ->where('workspace_id', $project->workspace_id)
            ->where('user_id', $actor->user_id)
            ->where('member_status', 'ACTIVE')
            ->first();
        if ($membership === null || ! $this->projectAccess->canManage($actor, $membership, $project)) {
            throw new AuthorizationException('You cannot '.$action.' tasks in this project.');
        }
        if ($project->archived_at !== null) {
            throw ValidationException::withMessages(['task_id' => 'Restore this project before '.$action.' tasks.']);
        }

        return [$actor, $task, $project];
    }

    private function readableProject(User $user, string $projectId): array
    {
        $actor = User::query()->find($user->user_id);
        if ($actor?->account_status !== 'ACTIVE' || $actor->email_verified_at === null) {
            throw new AuthorizationException('Only active, verified users can view tasks.');
        }

        $project = Project::query()->find($projectId);
        if ($project === null) {
            throw ValidationException::withMessages(['project_id' => 'Project not found.']);
        }
        $membership = WorkspaceMember::query()
            ->where('workspace_id', $project->workspace_id)
            ->where('user_id', $actor->user_id)
            ->where('member_status', 'ACTIVE')
            ->first();
        if ($membership === null || ! $this->projectAccess->visibleInWorkspace($actor, $membership)
            ->whereKey($project->project_id)->exists()) {
            throw new AuthorizationException('You cannot view tasks in this project.');
        }

        return [$actor, $project];
    }

    private function ensureParticipantCanAccess(Project $project, string $userId, string $field): void
    {
        $participant = User::query()->whereKey($userId)
            ->where('account_status', 'ACTIVE')
            ->whereNotNull('email_verified_at')
            ->first();
        $membership = $participant === null ? null : WorkspaceMember::query()
            ->where('workspace_id', $project->workspace_id)
            ->where('user_id', $userId)
            ->where('member_status', 'ACTIVE')
            ->first();

        if ($membership === null || ! $this->projectAccess->visibleInWorkspace($participant, $membership)
            ->whereKey($project->project_id)->exists()) {
            throw ValidationException::withMessages([$field => 'Select active, verified users who can access this project.']);
        }
    }
}
