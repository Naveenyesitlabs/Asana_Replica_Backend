<?php

namespace App\Services;

use App\Models\Project;
use App\Models\Team;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Services\Common\ActivityLogger;
use App\Services\Common\InAppNotifier;
use App\Services\Common\MediaUrl;
use App\Services\Common\ProjectAccess;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ProjectService
{
    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly MediaUrl $mediaUrl,
        private readonly ProjectAccess $projectAccess,
        private readonly InAppNotifier $inAppNotifier,
    ) {
    }

    public function createSection(User $user, string $projectId, string $sectionName): array
    {
        return DB::transaction(function () use ($user, $projectId, $sectionName): array {
            [$actor, $project] = $this->editableSectionProject($user, $projectId);

            $sections = DB::table('project_sections')->where('project_id', $projectId);

            if ((clone $sections)->where('section_name', $sectionName)->exists()) {
                throw ValidationException::withMessages(['section_name' => 'A section with this name already exists in the project.']);
            }

            $now = now('UTC');
            $section = [
                'section_id' => (string) Str::uuid(),
                'project_id' => $projectId,
                'section_name' => $sectionName,
                'position' => ((int) $sections->max('position')) + 1,
                'created_by_user_id' => $actor->user_id,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            DB::table('project_sections')->insert($section);

            $this->activityLogger->record(
                'PROJECT', 'PROJECT_SECTION_CREATED', 'SUCCESS',
                $project->owner_user_id, $actor->user_id, 'PROJECT', $projectId,
                ['workspace_id' => $project->workspace_id, 'section_id' => $section['section_id'],
                    'section_name' => $sectionName],
            );

            return [
                'section_id' => $section['section_id'],
                'project_id' => $projectId,
                'section_name' => $sectionName,
                'position' => $section['position'],
                'created_at' => $now->toIso8601String(),
            ];
        });
    }

    public function updateSection(User $user, string $projectId, string $sectionId, string $sectionName): array
    {
        return DB::transaction(function () use ($user, $projectId, $sectionId, $sectionName): array {
            [$actor, $project] = $this->editableSectionProject($user, $projectId);
            $section = DB::table('project_sections')
                ->where('project_id', $projectId)
                ->where('section_id', $sectionId)
                ->lockForUpdate()
                ->first();

            if ($section === null) {
                throw ValidationException::withMessages(['section_id' => 'Section not found in this project.']);
            }

            $updatedAt = Carbon::parse($section->updated_at, 'UTC');

            if ($section->section_name !== $sectionName) {
                if (DB::table('project_sections')
                    ->where('project_id', $projectId)
                    ->where('section_id', '<>', $sectionId)
                    ->where('section_name', $sectionName)
                    ->exists()) {
                    throw ValidationException::withMessages(['section_name' => 'A section with this name already exists in the project.']);
                }

                $updatedAt = now('UTC');
                DB::table('project_sections')->where('section_id', $sectionId)->update([
                    'section_name' => $sectionName,
                    'updated_at' => $updatedAt,
                ]);

                $this->activityLogger->record(
                    'PROJECT', 'PROJECT_SECTION_UPDATED', 'SUCCESS',
                    $project->owner_user_id, $actor->user_id, 'PROJECT', $projectId,
                    ['workspace_id' => $project->workspace_id, 'section_id' => $sectionId,
                        'old_name' => $section->section_name, 'new_name' => $sectionName],
                );
            }

            return [
                'section_id' => $sectionId,
                'project_id' => $projectId,
                'section_name' => $sectionName,
                'position' => $section->position,
                'updated_at' => $updatedAt->toIso8601String(),
            ];
        });
    }

    public function deleteSection(User $user, string $projectId, string $sectionId): array
    {
        return DB::transaction(function () use ($user, $projectId, $sectionId): array {
            [$actor, $project] = $this->editableSectionProject($user, $projectId);
            $section = DB::table('project_sections')
                ->where('project_id', $projectId)
                ->where('section_id', $sectionId)
                ->lockForUpdate()
                ->first();

            if ($section === null) {
                throw ValidationException::withMessages(['section_id' => 'Section not found in this project.']);
            }

            if (DB::table('tasks')->where('section_id', $sectionId)->exists()) {
                throw ValidationException::withMessages(['section_id' => 'Move tasks to another section before deleting this section.']);
            }

            DB::table('project_sections')->where('section_id', $sectionId)->delete();

            $this->activityLogger->record(
                'PROJECT', 'PROJECT_SECTION_DELETED', 'SUCCESS',
                $project->owner_user_id, $actor->user_id, 'PROJECT', $projectId,
                ['workspace_id' => $project->workspace_id, 'section_id' => $sectionId,
                    'section_name' => $section->section_name],
            );

            return [
                'section_id' => $sectionId,
                'project_id' => $projectId,
                'deleted' => true,
            ];
        });
    }

    private function editableSectionProject(User $user, string $projectId): array
    {
        $actor = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

        if ($actor->account_status !== 'ACTIVE' || $actor->email_verified_at === null) {
            throw new AuthorizationException('This account cannot manage project sections.');
        }

        $project = Project::query()->whereKey($projectId)->lockForUpdate()->firstOrFail();
        $membership = WorkspaceMember::query()
            ->where('workspace_id', $project->workspace_id)
            ->where('user_id', $actor->user_id)
            ->where('member_status', 'ACTIVE')
            ->lockForUpdate()
            ->firstOrFail();

        if (! $this->projectAccess->canManage($actor, $membership, $project)) {
            throw new AuthorizationException('You cannot manage sections in this project.');
        }

        if ($project->archived_at !== null) {
            throw ValidationException::withMessages(['project_id' => 'Restore this project before changing sections.']);
        }

        return [$actor, $project];
    }

    public function activityHistory(User $user, array $filters): array
    {
        if ($user->account_status !== 'ACTIVE' || $user->email_verified_at === null) {
            throw new AuthorizationException('This account cannot view project activity.');
        }

        $project = Project::query()->findOrFail($filters['project_id']);
        $membership = WorkspaceMember::query()
            ->where('workspace_id', $project->workspace_id)
            ->where('user_id', $user->user_id)
            ->where('member_status', 'ACTIVE')
            ->firstOrFail();

        $this->projectAccess->visibleInWorkspace($user, $membership)
            ->whereKey($project->project_id)
            ->firstOrFail();

        $perPage = (int) ($filters['per_page'] ?? 20);
        $page = (int) ($filters['page'] ?? 1);
        $history = DB::table('activity_logs')
            ->leftJoin('users', 'users.user_id', '=', 'activity_logs.performed_by_user_id')
            ->where('activity_logs.module_name', 'PROJECT')
            ->where('activity_logs.record_type', 'PROJECT')
            ->where('activity_logs.record_id', $project->project_id)
            ->orderByDesc('activity_logs.occurred_at')
            ->orderByDesc('activity_logs.log_id')
            ->select('activity_logs.log_id', 'activity_logs.action_code', 'activity_logs.result',
                'activity_logs.occurred_at', 'activity_logs.safe_details',
                'activity_logs.performed_by_user_id', 'users.full_name', 'users.profile_picture_storage_key')
            ->paginate($perPage, ['*'], 'page', $page);

        return [
            'project_id' => $project->project_id,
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

    public function addMember(User $user, string $projectId, string $workspaceMemberId): array
    {
        return DB::transaction(function () use ($user, $projectId, $workspaceMemberId): array {
            $actor = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if ($actor->account_status !== 'ACTIVE' || $actor->email_verified_at === null) {
                throw new AuthorizationException('This account cannot add project members.');
            }

            $project = Project::query()->whereKey($projectId)->lockForUpdate()->firstOrFail();
            $membership = WorkspaceMember::query()
                ->where('workspace_id', $project->workspace_id)
                ->where('user_id', $actor->user_id)
                ->where('member_status', 'ACTIVE')
                ->lockForUpdate()
                ->firstOrFail();

            if ($membership->workspace_role !== 'WORKSPACE_OWNER'
                && $project->owner_user_id !== $actor->user_id) {
                throw new AuthorizationException('Only the Workspace Owner or Project Owner can add project members.');
            }

            if ($project->archived_at !== null) {
                throw ValidationException::withMessages(['project_id' => 'Restore this project before adding members.']);
            }

            $member = DB::table('workspace_members')
                ->join('users', 'users.user_id', '=', 'workspace_members.user_id')
                ->where('workspace_members.workspace_member_id', $workspaceMemberId)
                ->where('workspace_members.workspace_id', $project->workspace_id)
                ->where('workspace_members.member_status', 'ACTIVE')
                ->where('users.account_status', 'ACTIVE')
                ->whereNotNull('users.email_verified_at')
                ->select('users.user_id', 'users.full_name', 'users.designation',
                    'users.profile_picture_storage_key', 'workspace_members.workspace_member_id')
                ->lockForUpdate()
                ->first();

            if ($member === null) {
                throw ValidationException::withMessages([
                    'workspace_member_id' => 'Select an active, verified member of this workspace.',
                ]);
            }

            if ($member->user_id === $project->owner_user_id) {
                throw ValidationException::withMessages(['workspace_member_id' => 'This user is already the project owner.']);
            }

            if (DB::table('project_members')
                ->where('project_id', $projectId)
                ->where('user_id', $member->user_id)
                ->where('member_status', 'ACTIVE')
                ->exists()) {
                throw ValidationException::withMessages(['workspace_member_id' => 'This user is already a project member.']);
            }

            $now = now('UTC');
            $projectMemberId = (string) Str::uuid();

            DB::table('project_members')->insert([
                'project_member_id' => $projectMemberId,
                'project_id' => $projectId,
                'user_id' => $member->user_id,
                'member_status' => 'ACTIVE',
                'added_by_user_id' => $actor->user_id,
                'added_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $this->activityLogger->record(
                'PROJECT', 'PROJECT_MEMBER_ADDED', 'SUCCESS',
                $member->user_id, $actor->user_id, 'PROJECT', $projectId,
                ['workspace_id' => $project->workspace_id, 'member_user_id' => $member->user_id],
            );

            $this->inAppNotifier->send(
                User::query()->findOrFail($member->user_id),
                'PROJECT_MEMBER_ADDED',
                'assignment',
                [
                    'title' => 'Added to a project',
                    'message' => 'You were added to '.$project->project_name.'.',
                    'reference_type' => 'PROJECT',
                    'reference_id' => $projectId,
                    'workspace_id' => $project->workspace_id,
                ],
            );

            return [
                'project_member_id' => $projectMemberId,
                'project_id' => $projectId,
                'workspace_member_id' => $member->workspace_member_id,
                'user_id' => $member->user_id,
                'full_name' => $member->full_name,
                'designation' => $member->designation,
                'profile_picture_url' => $this->mediaUrl->forStorageKey($member->profile_picture_storage_key),
                'added_at' => $now->toIso8601String(),
            ];
        });
    }

    public function removeMember(User $user, string $projectId, string $workspaceMemberId): array
    {
        return DB::transaction(function () use ($user, $projectId, $workspaceMemberId): array {
            $actor = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if ($actor->account_status !== 'ACTIVE' || $actor->email_verified_at === null) {
                throw new AuthorizationException('This account cannot remove project members.');
            }

            $project = Project::query()->whereKey($projectId)->lockForUpdate()->firstOrFail();
            $membership = WorkspaceMember::query()
                ->where('workspace_id', $project->workspace_id)
                ->where('user_id', $actor->user_id)
                ->where('member_status', 'ACTIVE')
                ->lockForUpdate()
                ->firstOrFail();

            if ($membership->workspace_role !== 'WORKSPACE_OWNER'
                && $project->owner_user_id !== $actor->user_id) {
                throw new AuthorizationException('Only the Workspace Owner or Project Owner can remove project members.');
            }

            if ($project->archived_at !== null) {
                throw ValidationException::withMessages(['project_id' => 'Restore this project before removing members.']);
            }

            $member = WorkspaceMember::query()
                ->whereKey($workspaceMemberId)
                ->where('workspace_id', $project->workspace_id)
                ->whereNotNull('user_id')
                ->lockForUpdate()
                ->first();

            if ($member === null) {
                throw ValidationException::withMessages(['workspace_member_id' => 'Member not found in this workspace.']);
            }

            if ($member->user_id === $project->owner_user_id) {
                throw ValidationException::withMessages(['workspace_member_id' => 'Transfer project ownership before removing the Owner.']);
            }

            $projectMember = DB::table('project_members')
                ->where('project_id', $projectId)
                ->where('user_id', $member->user_id)
                ->where('member_status', 'ACTIVE')
                ->lockForUpdate()
                ->first();

            if ($projectMember === null) {
                throw ValidationException::withMessages(['workspace_member_id' => 'This user is not an active project member.']);
            }

            $now = now('UTC');
            DB::table('project_members')
                ->where('project_member_id', $projectMember->project_member_id)
                ->update([
                    'member_status' => 'REMOVED',
                    'removed_at' => $now,
                    'removed_by_user_id' => $actor->user_id,
                    'updated_at' => $now,
                ]);

            $this->activityLogger->record(
                'PROJECT', 'PROJECT_MEMBER_REMOVED', 'SUCCESS',
                $member->user_id, $actor->user_id, 'PROJECT', $projectId,
                ['workspace_id' => $project->workspace_id, 'member_user_id' => $member->user_id],
            );

            return [
                'project_member_id' => $projectMember->project_member_id,
                'project_id' => $projectId,
                'workspace_member_id' => $workspaceMemberId,
                'user_id' => $member->user_id,
                'member_status' => 'REMOVED',
                'removed_at' => $now->toIso8601String(),
            ];
        });
    }

    public function getDetails(User $user, string $projectId): array
    {
        if ($user->account_status !== 'ACTIVE' || $user->email_verified_at === null) {
            throw new AuthorizationException('This account cannot access projects.');
        }

        $project = Project::query()->findOrFail($projectId);
        $membership = WorkspaceMember::query()
            ->where('workspace_id', $project->workspace_id)
            ->where('user_id', $user->user_id)
            ->where('member_status', 'ACTIVE')
            ->firstOrFail();

        $this->projectAccess->visibleInWorkspace($user, $membership)
            ->whereKey($projectId)
            ->firstOrFail();

        $owner = DB::table('users')
            ->leftJoin('workspace_members', function ($join) use ($project): void {
                $join->on('workspace_members.user_id', '=', 'users.user_id')
                    ->where('workspace_members.workspace_id', $project->workspace_id)
                    ->where('workspace_members.member_status', 'ACTIVE');
            })
            ->where('users.user_id', $project->owner_user_id)
            ->select('users.user_id', 'users.full_name', 'users.designation',
                'users.profile_picture_storage_key', 'workspace_members.workspace_member_id')
            ->first();

        $sections = DB::table('project_sections')
            ->where('project_id', $projectId)
            ->orderBy('position')
            ->orderBy('section_id')
            ->get(['section_id', 'section_name', 'position']);

        $members = DB::table('project_members')
            ->join('users', 'users.user_id', '=', 'project_members.user_id')
            ->join('workspace_members', function ($join) use ($project): void {
                $join->on('workspace_members.user_id', '=', 'project_members.user_id')
                    ->where('workspace_members.workspace_id', $project->workspace_id)
                    ->where('workspace_members.member_status', 'ACTIVE');
            })
            ->where('project_members.project_id', $projectId)
            ->where('project_members.member_status', 'ACTIVE')
            ->where('project_members.user_id', '<>', $project->owner_user_id)
            ->where('users.account_status', 'ACTIVE')
            ->whereNotNull('users.email_verified_at')
            ->orderBy('users.full_name')
            ->get(['project_members.project_member_id', 'project_members.added_at',
                'workspace_members.workspace_member_id', 'users.user_id', 'users.full_name',
                'users.designation', 'users.profile_picture_storage_key'])
            ->map(fn (object $member): array => [
                'project_member_id' => $member->project_member_id,
                'workspace_member_id' => $member->workspace_member_id,
                'user_id' => $member->user_id,
                'full_name' => $member->full_name,
                'designation' => $member->designation,
                'profile_picture_url' => $this->mediaUrl->forStorageKey($member->profile_picture_storage_key),
                'added_at' => Carbon::parse($member->added_at, 'UTC')->toIso8601String(),
            ]);

        return [
            'project_id' => $project->project_id,
            'workspace_id' => $project->workspace_id,
            'team_id' => $project->team_id,
            'project_name' => $project->project_name,
            'description' => $project->description,
            'default_view' => $project->default_view,
            'visibility' => $project->visibility,
            'project_status' => $project->project_status,
            'start_date' => $project->start_date?->toDateString(),
            'due_date' => $project->due_date?->toDateString(),
            'created_by_user_id' => $project->created_by_user_id,
            'created_at' => $project->created_at?->toIso8601String(),
            'updated_at' => $project->updated_at?->toIso8601String(),
            'archived_at' => $project->archived_at?->toIso8601String(),
            'owner' => [
                'workspace_member_id' => $owner->workspace_member_id,
                'user_id' => $owner->user_id,
                'full_name' => $owner->full_name,
                'designation' => $owner->designation,
                'profile_picture_url' => $this->mediaUrl->forStorageKey($owner->profile_picture_storage_key),
            ],
            'sections' => $sections->all(),
            'members' => $members->all(),
        ];
    }

    public function update(User $user, string $projectId, array $attributes): array
    {
        if ($attributes === []) {
            throw ValidationException::withMessages(['project' => 'Provide at least one field to update.']);
        }

        return DB::transaction(function () use ($user, $projectId, $attributes): array {
            $editor = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if ($editor->account_status !== 'ACTIVE' || $editor->email_verified_at === null) {
                throw new AuthorizationException('This account cannot update projects.');
            }

            $project = Project::query()->whereKey($projectId)->lockForUpdate()->firstOrFail();
            $membership = WorkspaceMember::query()
                ->where('workspace_id', $project->workspace_id)
                ->where('user_id', $editor->user_id)
                ->where('member_status', 'ACTIVE')
                ->lockForUpdate()
                ->firstOrFail();

            if (! $this->projectAccess->canManage($editor, $membership, $project)) {
                throw new AuthorizationException('You cannot update this project.');
            }

            if ($project->archived_at !== null) {
                throw ValidationException::withMessages(['project_id' => 'Restore this project before editing it.']);
            }

            if (array_key_exists('owner_workspace_member_id', $attributes)) {
                if ($membership->workspace_role !== 'WORKSPACE_OWNER'
                    && $project->owner_user_id !== $editor->user_id) {
                    throw new AuthorizationException('Only the Workspace Owner or Project Owner can change project ownership.');
                }

                $newOwner = DB::table('workspace_members')
                    ->join('users', 'users.user_id', '=', 'workspace_members.user_id')
                    ->where('workspace_members.workspace_member_id', $attributes['owner_workspace_member_id'])
                    ->where('workspace_members.workspace_id', $project->workspace_id)
                    ->where('workspace_members.member_status', 'ACTIVE')
                    ->where('users.account_status', 'ACTIVE')
                    ->whereNotNull('users.email_verified_at')
                    ->select('users.user_id')
                    ->lockForUpdate()
                    ->first();

                if ($newOwner === null) {
                    throw ValidationException::withMessages([
                        'owner_workspace_member_id' => 'Select an active, verified member of this workspace.',
                    ]);
                }

                $attributes['owner_user_id'] = $newOwner->user_id;
                unset($attributes['owner_workspace_member_id']);
            }

            $startDate = array_key_exists('start_date', $attributes)
                ? $attributes['start_date']
                : $project->start_date?->toDateString();
            $dueDate = array_key_exists('due_date', $attributes)
                ? $attributes['due_date']
                : $project->due_date?->toDateString();

            if ($startDate !== null && $dueDate !== null && $dueDate < $startDate) {
                throw ValidationException::withMessages(['due_date' => 'Due date cannot be before start date.']);
            }

            if (($attributes['visibility'] ?? $project->visibility) === 'TEAM' && $project->team_id === null) {
                throw ValidationException::withMessages(['visibility' => 'Assign this project to a team before using TEAM visibility.']);
            }

            $previousOwnerId = $project->owner_user_id;
            $project->fill($attributes);

            if ($project->isDirty()) {
                $changedFields = array_keys($project->getDirty());
                $project->save();

                $this->activityLogger->record(
                    'PROJECT', 'PROJECT_UPDATED', 'SUCCESS',
                    $project->owner_user_id, $editor->user_id, 'PROJECT', $project->project_id,
                    [
                        'workspace_id' => $project->workspace_id,
                        'updated_fields' => $changedFields,
                        'previous_owner_user_id' => $previousOwnerId,
                    ],
                );
            }

            return [
                'project_id' => $project->project_id,
                'workspace_id' => $project->workspace_id,
                'team_id' => $project->team_id,
                'project_name' => $project->project_name,
                'description' => $project->description,
                'owner_user_id' => $project->owner_user_id,
                'start_date' => $project->start_date?->toDateString(),
                'due_date' => $project->due_date?->toDateString(),
                'default_view' => $project->default_view,
                'visibility' => $project->visibility,
                'project_status' => $project->project_status,
                'updated_at' => $project->updated_at?->toIso8601String(),
            ];
        });
    }

    public function delete(User $user, string $projectId): array
    {
        return DB::transaction(function () use ($user, $projectId): array {
            $actor = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if ($actor->account_status !== 'ACTIVE' || $actor->email_verified_at === null) {
                throw new AuthorizationException('This account cannot delete projects.');
            }

            $project = Project::query()->whereKey($projectId)->lockForUpdate()->firstOrFail();
            $membership = WorkspaceMember::query()
                ->where('workspace_id', $project->workspace_id)
                ->where('user_id', $actor->user_id)
                ->where('member_status', 'ACTIVE')
                ->lockForUpdate()
                ->firstOrFail();

            if ($membership->workspace_role !== 'WORKSPACE_OWNER'
                && $project->owner_user_id !== $actor->user_id) {
                throw new AuthorizationException('Only the Workspace Owner or Project Owner can delete this project.');
            }

            $project->delete();

            $this->activityLogger->record(
                'PROJECT', 'PROJECT_DELETED', 'SUCCESS',
                $project->owner_user_id, $actor->user_id, 'PROJECT', $project->project_id,
                ['workspace_id' => $project->workspace_id],
            );

            return [
                'project_id' => $project->project_id,
                'deleted_at' => $project->deleted_at?->toIso8601String(),
            ];
        });
    }

    public function archiveOrRestore(User $user, string $projectId, string $action): array
    {
        return DB::transaction(function () use ($user, $projectId, $action): array {
            $actor = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if ($actor->account_status !== 'ACTIVE' || $actor->email_verified_at === null) {
                throw new AuthorizationException('This account cannot manage project archives.');
            }

            $project = Project::query()->whereKey($projectId)->lockForUpdate()->firstOrFail();
            $membership = WorkspaceMember::query()
                ->where('workspace_id', $project->workspace_id)
                ->where('user_id', $actor->user_id)
                ->where('member_status', 'ACTIVE')
                ->lockForUpdate()
                ->firstOrFail();

            if ($membership->workspace_role !== 'WORKSPACE_OWNER'
                && $project->owner_user_id !== $actor->user_id) {
                throw new AuthorizationException('Only the Workspace Owner or Project Owner can archive or restore this project.');
            }

            $shouldArchive = $action === 'ARCHIVE';

            if (($project->archived_at !== null) !== $shouldArchive) {
                $project->archived_at = $shouldArchive ? now('UTC') : null;
                $project->save();

                $this->activityLogger->record(
                    'PROJECT', $shouldArchive ? 'PROJECT_ARCHIVED' : 'PROJECT_RESTORED', 'SUCCESS',
                    $project->owner_user_id, $actor->user_id, 'PROJECT', $project->project_id,
                    ['workspace_id' => $project->workspace_id],
                );
            }

            return [
                'project_id' => $project->project_id,
                'archive_status' => $project->archived_at === null ? 'ACTIVE' : 'ARCHIVED',
                'archived_at' => $project->archived_at?->toIso8601String(),
                'updated_at' => $project->updated_at?->toIso8601String(),
            ];
        });
    }

    public function duplicate(User $user, string $sourceProjectId, ?string $projectName): array
    {
        return DB::transaction(function () use ($user, $sourceProjectId, $projectName): array {
            $actor = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if ($actor->account_status !== 'ACTIVE' || $actor->email_verified_at === null) {
                throw new AuthorizationException('This account cannot duplicate projects.');
            }

            $source = Project::query()->whereKey($sourceProjectId)->lockForUpdate()->firstOrFail();
            $membership = WorkspaceMember::query()
                ->where('workspace_id', $source->workspace_id)
                ->where('user_id', $actor->user_id)
                ->where('member_status', 'ACTIVE')
                ->lockForUpdate()
                ->firstOrFail();

            if (! $this->projectAccess->canManage($actor, $membership, $source)) {
                throw new AuthorizationException('You cannot duplicate this project.');
            }

            $now = now('UTC');
            $copy = Project::query()->create([
                'project_id' => (string) Str::uuid(),
                'workspace_id' => $source->workspace_id,
                'team_id' => null,
                'project_name' => $projectName ?? mb_substr($source->project_name, 0, 143).' (Copy)',
                'description' => $source->description,
                'owner_user_id' => $actor->user_id,
                'default_view' => $source->default_view,
                'visibility' => 'PRIVATE',
                'project_status' => 'ON_TRACK',
                'start_date' => $source->start_date?->toDateString(),
                'due_date' => $source->due_date?->toDateString(),
                'created_by_user_id' => $actor->user_id,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $sourceSections = DB::table('project_sections')
                ->where('project_id', $sourceProjectId)
                ->orderBy('position')
                ->lockForUpdate()
                ->get();
            $sectionIds = [];
            $sectionRows = [];

            foreach ($sourceSections as $section) {
                $sectionIds[$section->section_id] = (string) Str::uuid();
                $sectionRows[] = [
                    'section_id' => $sectionIds[$section->section_id],
                    'project_id' => $copy->project_id,
                    'section_name' => $section->section_name,
                    'position' => $section->position,
                    'created_by_user_id' => $actor->user_id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($sectionRows !== []) {
                DB::table('project_sections')->insert($sectionRows);
            }

            $taskRows = [];

            if ($sectionIds !== []) {
                $sourceTasks = DB::table('tasks')
                    ->whereIn('section_id', array_keys($sectionIds))
                    ->whereNull('parent_task_id')
                    ->whereNull('deleted_at')
                    ->lockForUpdate()
                    ->get();

                foreach ($sourceTasks as $task) {
                    $taskRows[] = [
                        'task_id' => (string) Str::uuid(),
                        'section_id' => $sectionIds[$task->section_id],
                        'task_name' => $task->task_name,
                        'description' => $task->description,
                        'position' => $task->position,
                        'assignee_user_id' => null,
                        'assigned_at' => null,
                        'start_date' => $task->start_date,
                        'due_date' => $task->due_date,
                        'priority' => $task->priority,
                        'task_status' => 'TODO',
                        'parent_task_id' => null,
                        'completed_at' => null,
                        'created_by_user_id' => $actor->user_id,
                        'updated_by_user_id' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                        'deleted_at' => null,
                    ];
                }

                if ($taskRows !== []) {
                    DB::table('tasks')->insert($taskRows);
                }
            }

            foreach ([$source->project_id, $copy->project_id] as $loggedProjectId) {
                $this->activityLogger->record(
                    'PROJECT', 'PROJECT_DUPLICATED', 'SUCCESS',
                    $actor->user_id, $actor->user_id, 'PROJECT', $loggedProjectId,
                    [
                        'workspace_id' => $copy->workspace_id,
                        'source_project_id' => $source->project_id,
                        'new_project_id' => $copy->project_id,
                    ],
                );
            }

            return [
                'project_id' => $copy->project_id,
                'source_project_id' => $source->project_id,
                'workspace_id' => $copy->workspace_id,
                'project_name' => $copy->project_name,
                'owner_user_id' => $copy->owner_user_id,
                'team_id' => $copy->team_id,
                'default_view' => $copy->default_view,
                'visibility' => $copy->visibility,
                'project_status' => $copy->project_status,
                'section_count' => count($sectionRows),
                'task_count' => count($taskRows),
            ];
        });
    }

    public function create(User $user, array $attributes): array
    {
        return DB::transaction(function () use ($user, $attributes): array {
            $creator = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if ($creator->account_status !== 'ACTIVE' || $creator->email_verified_at === null) {
                throw new AuthorizationException('Only active, verified users can create projects.');
            }

            $workspace = Workspace::query()
                ->whereKey($attributes['workspace_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $creatorMembership = WorkspaceMember::query()
                ->where('workspace_id', $workspace->workspace_id)
                ->where('user_id', $creator->user_id)
                ->where('member_status', 'ACTIVE')
                ->lockForUpdate()
                ->first();

            if ($creatorMembership === null) {
                throw new AuthorizationException('You are not an active member of this workspace.');
            }

            $ownerMemberId = $attributes['owner_workspace_member_id'] ?? $creatorMembership->workspace_member_id;
            $memberIds = array_values(array_unique([
                $ownerMemberId,
                ...($attributes['workspace_member_ids'] ?? []),
            ]));

            $members = DB::table('workspace_members')
                ->join('users', 'users.user_id', '=', 'workspace_members.user_id')
                ->where('workspace_members.workspace_id', $workspace->workspace_id)
                ->where('workspace_members.member_status', 'ACTIVE')
                ->where('users.account_status', 'ACTIVE')
                ->whereNotNull('users.email_verified_at')
                ->whereIn('workspace_members.workspace_member_id', $memberIds)
                ->select('workspace_members.workspace_member_id', 'workspace_members.user_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('workspace_member_id');

            if (! $members->has($ownerMemberId)) {
                throw ValidationException::withMessages([
                    'owner_workspace_member_id' => 'Select an active, verified workspace member as the project owner.',
                ]);
            }

            if ($members->count() !== count($memberIds)) {
                throw ValidationException::withMessages([
                    'workspace_member_ids' => 'All project members must be active, verified members of this workspace.',
                ]);
            }

            $teamId = $attributes['team_id'] ?? null;

            if ($teamId !== null && ! Team::query()
                ->whereKey($teamId)
                ->where('workspace_id', $workspace->workspace_id)
                ->exists()) {
                throw ValidationException::withMessages(['team_id' => 'Select a team from the same workspace.']);
            }

            $now = now('UTC');
            $project = Project::query()->create([
                'project_id' => (string) Str::uuid(),
                'workspace_id' => $workspace->workspace_id,
                'team_id' => $teamId,
                'project_name' => $attributes['project_name'],
                'description' => $attributes['description'] ?? null,
                'owner_user_id' => $members->get($ownerMemberId)->user_id,
                'default_view' => $attributes['default_view'] ?? 'LIST',
                'visibility' => $attributes['visibility'] ?? 'PRIVATE',
                'project_status' => 'ON_TRACK',
                'start_date' => $attributes['start_date'] ?? null,
                'due_date' => $attributes['due_date'] ?? null,
                'created_by_user_id' => $creator->user_id,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $projectMembers = $members->reject(fn (object $member): bool => $member->user_id === $project->owner_user_id);

            if ($project->owner_user_id !== $creator->user_id && ! $projectMembers->contains('user_id', $creator->user_id)) {
                $projectMembers->put($creatorMembership->workspace_member_id, (object) [
                    'workspace_member_id' => $creatorMembership->workspace_member_id,
                    'user_id' => $creator->user_id,
                ]);
            }

            if ($projectMembers->isNotEmpty()) {
                DB::table('project_members')->insert($projectMembers->map(fn (object $member): array => [
                    'project_member_id' => (string) Str::uuid(),
                    'project_id' => $project->project_id,
                    'user_id' => $member->user_id,
                    'member_status' => 'ACTIVE',
                    'added_by_user_id' => $creator->user_id,
                    'added_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->values()->all());
            }

            foreach ($members as $member) {
                if ($member->user_id === $creator->user_id) {
                    continue;
                }

                $this->inAppNotifier->send(
                    User::query()->findOrFail($member->user_id),
                    'PROJECT_MEMBER_ADDED',
                    'assignment',
                    [
                        'title' => 'Added to a project',
                        'message' => 'You were added to '.$project->project_name.'.',
                        'reference_type' => 'PROJECT',
                        'reference_id' => $project->project_id,
                        'workspace_id' => $workspace->workspace_id,
                    ],
                );
            }

            $this->activityLogger->record(
                'PROJECT', 'PROJECT_CREATED', 'SUCCESS',
                $project->owner_user_id, $creator->user_id, 'PROJECT', $project->project_id,
                ['workspace_id' => $workspace->workspace_id, 'team_id' => $teamId],
            );

            return [
                'project_id' => $project->project_id,
                'workspace_id' => $project->workspace_id,
                'team_id' => $project->team_id,
                'project_name' => $project->project_name,
                'description' => $project->description,
                'owner_user_id' => $project->owner_user_id,
                'default_view' => $project->default_view,
                'visibility' => $project->visibility,
                'project_status' => $project->project_status,
                'start_date' => $project->start_date?->toDateString(),
                'due_date' => $project->due_date?->toDateString(),
                'created_by_user_id' => $project->created_by_user_id,
                'created_at' => $project->created_at?->toIso8601String(),
                'member_count' => $projectMembers->count(),
            ];
        });
    }
}
