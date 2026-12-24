<?php

namespace App\Services;

use App\Models\PlanVersion;
use App\Models\Project;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceMember;
use App\Notifications\WorkspaceInvitationEmail;
use App\Services\Common\ActionTokenService;
use App\Services\Common\ActivityLogger;
use App\Services\Common\InAppNotifier;
use App\Services\Common\MediaUrl;
use App\Services\Common\ProjectAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Throwable;

final class WorkspaceService
{
    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly MediaUrl $mediaUrl,
        private readonly ActionTokenService $actionTokens,
        private readonly ProjectAccess $projectAccess,
        private readonly InAppNotifier $inAppNotifier,
    ) {
    }

    public function listForUser(User $user): array
    {
        return DB::transaction(function () use ($user): array {
            $lockedUser = User::query()->whereKey($user->user_id)->lockForUpdate()->firstOrFail();
            $this->ensureActive($lockedUser);

            $members = WorkspaceMember::query()
                ->where('user_id', $lockedUser->user_id)
                ->where('member_status', 'ACTIVE')
                ->with('workspace.planVersion')
                ->orderByDesc('joined_at')
                ->get();

            $selected = $members->first(fn (WorkspaceMember $member): bool =>
                $member->workspace_id === $lockedUser->selected_workspace_id
            ) ?? $members->first();

            if ($lockedUser->selected_workspace_id !== $selected?->workspace_id) {
                $lockedUser->forceFill(['selected_workspace_id' => $selected?->workspace_id])->save();
            }

            $workspaces = $members->map(fn (WorkspaceMember $member): array => $this->workspaceData(
                $member->workspace, $member->workspace_role,
            ))->all();

            return [
                'selected_workspace_id' => $selected?->workspace_id,
                'selected_workspace' => $selected === null ? null : [
                    ...$this->workspaceData($selected->workspace, $selected->workspace_role),
                    'current_active_members' => WorkspaceMember::query()
                        ->where('workspace_id', $selected->workspace_id)
                        ->where('member_status', 'ACTIVE')
                        ->count(),
                ],
                'workspaces' => $workspaces,
            ];
        });
    }

    public function switchWorkspace(User $user, string $workspaceId): array
    {
        return DB::transaction(function () use ($user, $workspaceId): array {
            $lockedUser = User::query()->whereKey($user->user_id)->lockForUpdate()->firstOrFail();
            $this->ensureActive($lockedUser);

            $member = WorkspaceMember::query()
                ->where('user_id', $lockedUser->user_id)
                ->where('workspace_id', $workspaceId)
                ->where('member_status', 'ACTIVE')
                ->with('workspace.planVersion')
                ->first();
            if ($member === null) {
                throw ValidationException::withMessages([
                    'workspace_id' => 'You are not an active member of this workspace.',
                ]);
            }

            if ($lockedUser->selected_workspace_id !== $workspaceId) {
                $lockedUser->forceFill(['selected_workspace_id' => $workspaceId])->save();
            }

            return $this->workspaceData($member->workspace, $member->workspace_role);
        });
    }

    public function listProjects(User $user, array $filters): array
    {
        $this->ensureActive($user);
        $workspaceId = $filters['workspace_id'];
        $membership = $this->activeMembership($user, $workspaceId);

        $projects = $this->projectAccess->visibleInWorkspace($user, $membership);

        $archiveStatus = $filters['archive_status'] ?? 'ACTIVE';

        if ($archiveStatus === 'ACTIVE') {
            $projects->whereNull('archived_at');
        } elseif ($archiveStatus === 'ARCHIVED') {
            $projects->whereNotNull('archived_at');
        }

        if (! empty($filters['search'])) {
            $projects->where('project_name', 'like', '%'.$filters['search'].'%');
        }

        foreach (['project_status', 'visibility', 'default_view', 'team_id', 'owner_user_id'] as $field) {
            if (isset($filters[$field])) {
                $projects->where($field, $filters[$field]);
            }
        }

        $sortBy = $filters['sort_by'] ?? 'created_at';
        $sortDirection = $filters['sort_direction'] ?? 'desc';

        if (in_array($sortBy, ['start_date', 'due_date'], true)) {
            $projects->orderByRaw($sortBy.' IS NULL');
        }

        return $projects->orderBy($sortBy, $sortDirection)->orderBy('project_id')->get()
            ->map(fn (Project $project): array => [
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
                'created_at' => $project->created_at?->toIso8601String(),
                'updated_at' => $project->updated_at?->toIso8601String(),
                'archived_at' => $project->archived_at?->toIso8601String(),
            ])->all();
    }

    public function listMembers(User $user, string $workspaceId): array
    {
        $this->ensureActive($user);

        $membership = $this->activeMembership($user, $workspaceId);

        $activeMembers = WorkspaceMember::query()
            ->where('workspace_id', $workspaceId)
            ->where('member_status', 'ACTIVE')
            ->with('user:user_id,full_name,email,profile_picture_storage_key,designation')
            ->orderBy('joined_at')
            ->get()
            ->map(fn (WorkspaceMember $member): array => [
                'workspace_member_id' => $member->workspace_member_id,
                'full_name' => $member->user->full_name,
                'email' => $member->user->email,
                'designation' => $member->user->designation,
                'profile_picture_url' => $this->mediaUrl->forStorageKey($member->user->profile_picture_storage_key),
                'workspace_role' => $member->workspace_role,
            ])
            ->all();

        $isOwner = $membership->workspace_role === 'WORKSPACE_OWNER';
        $now = now('UTC');
        $invitationCutoff = $now->copy()->subMinutes(config('workspace.invitation_ttl_minutes'));

        $pendingInvites = $isOwner
            ? WorkspaceMember::query()
                ->where('workspace_id', $workspaceId)
                ->where('member_status', 'INVITED')
                ->where('invitation_expires_at', '>', $now)
                ->where('invited_at', '>', $invitationCutoff)
                ->orderByDesc('invited_at')
                ->get()
                ->map(fn (WorkspaceMember $invite): array => [
                    'workspace_member_id' => $invite->workspace_member_id,
                    'email' => $invite->invited_email,
                    'invited_email' => $invite->invited_email,
                    'invited_at' => $invite->invited_at?->toIso8601String(),
                    'expires_at' => $this->invitationExpiresAt($invite),
                ])
                ->all()
            : [];

        return [
            'workspace_id' => $workspaceId,
            'active_members' => $activeMembers,
            'pending_invites' => $pendingInvites,
            'can_view_pending_invites' => $isOwner,
        ];
    }

    public function getMemberProfile(User $user, string $workspaceMemberId): array
    {
        $this->ensureActive($user);

        $member = WorkspaceMember::query()
            ->whereKey($workspaceMemberId)
            ->where('member_status', 'ACTIVE')
            ->with('user')
            ->firstOrFail();

        $this->activeMembership($user, $member->workspace_id);

        return [
            'workspace_id' => $member->workspace_id,
            'workspace_member_id' => $member->workspace_member_id,
            'user_id' => $member->user_id,
            'full_name' => $member->user->full_name,
            'email' => $member->user->email,
            'contact_number' => $member->user->contact_number,
            'designation' => $member->user->designation,
            'profile_picture_url' => $this->mediaUrl->forStorageKey($member->user->profile_picture_storage_key),
            'workspace_role' => $member->workspace_role,
            'joined_at' => $member->joined_at?->toIso8601String(),
        ];
    }

    public function inviteMember(User $user, array $attributes): array
    {
        if (config('mail.default') !== 'smtp') {
            throw new ServiceUnavailableHttpException(null, 'Configure SMTP before inviting members.');
        }

        return DB::transaction(function () use ($user, $attributes): array {
            $owner = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $this->ensureActive($owner);

            $workspace = Workspace::query()
                ->whereKey($attributes['workspace_id'])
                ->lockForUpdate()
                ->firstOrFail();
            $workspace->load('planVersion');

            if ($this->activeMembership($owner, $workspace->workspace_id, true)->workspace_role !== 'WORKSPACE_OWNER') {
                throw new AuthorizationException('Only the Workspace Owner can invite members.');
            }

            $now = now('UTC');
            $invitationCutoff = $now->copy()->subMinutes(config('workspace.invitation_ttl_minutes'));
            $email = $attributes['email'];

            WorkspaceMember::query()
                ->where('workspace_id', $workspace->workspace_id)
                ->where('member_status', 'INVITED')
                ->where(fn ($query) => $query
                    ->where('invitation_expires_at', '<=', $now)
                    ->orWhere('invited_at', '<=', $invitationCutoff))
                ->update([
                    'member_status' => 'EXPIRED',
                    'invitation_token_hash' => null,
                    'invitation_expires_at' => DB::raw('LEAST(invitation_expires_at, DATE_ADD(invited_at, INTERVAL 60 MINUTE))'),
                    'responded_at' => $now,
                    'updated_at' => $now,
                ]);

            $target = User::query()->where('email_normalized', $email)->first();

            if ($target !== null && $target->account_status === 'DEACTIVATED') {
                throw ValidationException::withMessages(['email' => 'This account is deactivated.']);
            }

            if ($target !== null && WorkspaceMember::query()
                ->where('workspace_id', $workspace->workspace_id)
                ->where('user_id', $target->user_id)
                ->where('member_status', 'ACTIVE')
                ->exists()) {
                throw ValidationException::withMessages(['email' => 'This user is already a workspace member.']);
            }

            if (WorkspaceMember::query()
                ->where('workspace_id', $workspace->workspace_id)
                ->where('invited_email', $email)
                ->where('member_status', 'INVITED')
                ->exists()) {
                throw ValidationException::withMessages(['email' => 'An invitation is already pending for this email.']);
            }

            $occupied = WorkspaceMember::query()
                ->where('workspace_id', $workspace->workspace_id)
                ->whereIn('member_status', ['ACTIVE', 'INVITED'])
                ->count();

            if ($occupied >= $workspace->planVersion->max_active_users) {
                throw ValidationException::withMessages(['workspace_id' => 'The workspace member limit has been reached.']);
            }

            $token = $this->actionTokens->issue();
            $minutes = config('workspace.invitation_ttl_minutes');
            $invite = WorkspaceMember::query()->create([
                'workspace_member_id' => (string) Str::uuid(),
                'workspace_id' => $workspace->workspace_id,
                'user_id' => null,
                'invited_email' => $email,
                'member_status' => 'INVITED',
                'workspace_role' => 'WORKSPACE_MEMBER',
                'invitation_token_hash' => $token['hash'],
                'invited_by_user_id' => $owner->user_id,
                'invited_at' => $now,
                'invitation_expires_at' => $now->copy()->addMinutes($minutes),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $this->activityLogger->record(
                'WORKSPACE', 'MEMBER_INVITED', 'SUCCESS',
                $target?->user_id, $owner->user_id, 'WORKSPACE_MEMBER', $invite->workspace_member_id,
                ['workspace_id' => $workspace->workspace_id],
            );

            try {
                Notification::route('mail', $email)->notify(new WorkspaceInvitationEmail(
                    $workspace->workspace_name,
                    $owner->full_name,
                    $token['plain'],
                    $minutes,
                ));
            } catch (Throwable) {
                throw new ServiceUnavailableHttpException(null, 'Invitation email could not be delivered. Check SMTP settings.');
            }

            if ($target !== null) {
                $this->notifyInvitation($target, $workspace, $invite->workspace_member_id);
            }

            return [
                'workspace_member_id' => $invite->workspace_member_id,
                'workspace_id' => $workspace->workspace_id,
                'invited_email' => $invite->invited_email,
                'member_status' => $invite->member_status,
                'expires_at' => $invite->invitation_expires_at?->toIso8601String(),
            ];
        });
    }

    public function acceptInviteLink(string $plainToken): string
    {
        $tokenHash = $this->actionTokens->hash($plainToken);

        return DB::transaction(function () use ($tokenHash): string {
            $invitation = WorkspaceMember::query()
                ->where('invitation_token_hash', $tokenHash)
                ->where('member_status', 'INVITED')
                ->first();

            if ($invitation === null) {
                throw ValidationException::withMessages(['token' => 'Invitation link is invalid or already used.']);
            }

            $now = now('UTC');

            if ($invitation->invitation_expires_at <= $now
                || $invitation->invited_at->addMinutes(config('workspace.invitation_ttl_minutes')) <= $now) {
                throw ValidationException::withMessages(['token' => 'Invitation link has expired. Ask the Owner to invite you again.']);
            }

            $user = User::query()
                ->where('email_normalized', $invitation->invited_email)
                ->lockForUpdate()
                ->first();

            if ($user === null) {
                return 'register';
            }

            if ($user->account_status === 'PENDING_VERIFICATION' || $user->email_verified_at === null) {
                return 'email-verification';
            }

            if ($user->account_status !== 'ACTIVE') {
                throw ValidationException::withMessages(['email' => 'The invited account is not active.']);
            }

            $workspace = Workspace::query()
                ->whereKey($invitation->workspace_id)
                ->lockForUpdate()
                ->firstOrFail();
            $workspace->load('planVersion');

            $invitation = WorkspaceMember::query()
                ->whereKey($invitation->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($invitation->member_status !== 'INVITED' || $invitation->invitation_token_hash !== $tokenHash) {
                throw ValidationException::withMessages(['token' => 'Invitation link is invalid or already used.']);
            }

            if ($invitation->invitation_expires_at <= $now
                || $invitation->invited_at->addMinutes(config('workspace.invitation_ttl_minutes')) <= $now) {
                throw ValidationException::withMessages(['token' => 'Invitation link has expired. Ask the Owner to invite you again.']);
            }

            if (WorkspaceMember::query()
                ->where('workspace_id', $workspace->workspace_id)
                ->where('user_id', $user->user_id)
                ->where('member_status', 'ACTIVE')
                ->exists()) {
                throw ValidationException::withMessages(['email' => 'This user is already a workspace member.']);
            }

            $activeCount = WorkspaceMember::query()
                ->where('workspace_id', $workspace->workspace_id)
                ->where('member_status', 'ACTIVE')
                ->count();

            if ($activeCount >= $workspace->planVersion->max_active_users) {
                throw ValidationException::withMessages(['workspace_id' => 'The workspace member limit has been reached.']);
            }

            $invitation->forceFill([
                'user_id' => $user->user_id,
                'member_status' => 'ACTIVE',
                'invitation_token_hash' => null,
                'responded_at' => $now,
                'joined_at' => $now,
                'updated_at' => $now,
            ])->save();

            $this->activityLogger->record(
                'WORKSPACE', 'INVITATION_ACCEPTED', 'SUCCESS',
                $user->user_id, $user->user_id, 'WORKSPACE_MEMBER', $invitation->workspace_member_id,
                ['workspace_id' => $workspace->workspace_id],
            );

            $this->notifyInvitation($user, $workspace, $invitation->workspace_member_id);

            return 'accepted';
        });
    }

    public function activatePendingInvitesForUser(User $user): void
    {
        $now = now('UTC');
        $cutoff = $now->copy()->subMinutes(config('workspace.invitation_ttl_minutes'));

        $invites = WorkspaceMember::query()
            ->where('invited_email', $user->email_normalized)
            ->where('member_status', 'INVITED')
            ->where('invitation_expires_at', '>', $now)
            ->where('invited_at', '>', $cutoff)
            ->orderBy('workspace_id')
            ->get();

        foreach ($invites as $invite) {
            $workspace = Workspace::query()
                ->whereKey($invite->workspace_id)
                ->lockForUpdate()
                ->first();

            if ($workspace === null) {
                continue;
            }

            $workspace->load('planVersion');
            $lockedInvite = WorkspaceMember::query()->whereKey($invite->getKey())->lockForUpdate()->first();

            if ($lockedInvite?->member_status !== 'INVITED'
                || $lockedInvite->invitation_expires_at <= $now
                || $lockedInvite->invited_at->addMinutes(config('workspace.invitation_ttl_minutes')) <= $now) {
                continue;
            }

            $alreadyMember = WorkspaceMember::query()
                ->where('workspace_id', $workspace->workspace_id)
                ->where('user_id', $user->user_id)
                ->where('member_status', 'ACTIVE')
                ->exists();
            $activeCount = WorkspaceMember::query()
                ->where('workspace_id', $workspace->workspace_id)
                ->where('member_status', 'ACTIVE')
                ->count();

            if ($alreadyMember || $activeCount >= $workspace->planVersion->max_active_users) {
                continue;
            }

            $lockedInvite->forceFill([
                'user_id' => $user->user_id,
                'member_status' => 'ACTIVE',
                'invitation_token_hash' => null,
                'responded_at' => $now,
                'joined_at' => $now,
                'updated_at' => $now,
            ])->save();

            $this->activityLogger->record(
                'WORKSPACE', 'INVITATION_ACCEPTED', 'SUCCESS',
                $user->user_id, $user->user_id, 'WORKSPACE_MEMBER', $lockedInvite->workspace_member_id,
                ['workspace_id' => $workspace->workspace_id],
            );

            $this->notifyInvitation($user, $workspace, $lockedInvite->workspace_member_id);
        }
    }

    public function removeMember(User $user, array $attributes): array
    {
        return DB::transaction(function () use ($user, $attributes): array {
            $owner = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $this->ensureActive($owner);

            $workspace = Workspace::query()
                ->whereKey($attributes['workspace_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($this->activeMembership($owner, $workspace->workspace_id, true)->workspace_role !== 'WORKSPACE_OWNER') {
                throw new AuthorizationException('Only the Workspace Owner can remove members.');
            }

            $member = WorkspaceMember::query()
                ->whereKey($attributes['workspace_member_id'])
                ->where('workspace_id', $workspace->workspace_id)
                ->where('member_status', 'ACTIVE')
                ->lockForUpdate()
                ->first();

            if ($member === null) {
                throw ValidationException::withMessages([
                    'workspace_member_id' => 'Active member not found in this workspace.',
                ]);
            }

            if ($member->workspace_role === 'WORKSPACE_OWNER') {
                throw ValidationException::withMessages([
                    'workspace_member_id' => 'Transfer workspace ownership before removing the Owner.',
                ]);
            }

            $now = now('UTC');
            $member->forceFill([
                'member_status' => 'REMOVED',
                'removed_at' => $now,
                'removed_by_user_id' => $owner->user_id,
                'updated_at' => $now,
            ])->save();

            User::query()->whereKey($member->user_id)
                ->where('selected_workspace_id', $workspace->workspace_id)
                ->update(['selected_workspace_id' => null]);

            $this->activityLogger->record(
                'WORKSPACE', 'MEMBER_REMOVED', 'SUCCESS',
                $member->user_id, $owner->user_id, 'WORKSPACE_MEMBER', $member->workspace_member_id,
                ['workspace_id' => $workspace->workspace_id],
            );

            return [
                'workspace_id' => $workspace->workspace_id,
                'workspace_member_id' => $member->workspace_member_id,
                'member_status' => $member->member_status,
            ];
        });
    }

    public function leaveWorkspace(User $user, string $workspaceId): array
    {
        return DB::transaction(function () use ($user, $workspaceId): array {
            $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $this->ensureActive($lockedUser);

            $workspace = Workspace::query()->whereKey($workspaceId)->lockForUpdate()->first();

            if ($workspace === null) {
                throw ValidationException::withMessages(['workspace_id' => 'Workspace not found.']);
            }

            $membership = WorkspaceMember::query()
                ->where('workspace_id', $workspaceId)
                ->where('user_id', $lockedUser->user_id)
                ->where('member_status', 'ACTIVE')
                ->lockForUpdate()
                ->first();

            if ($membership === null) {
                throw ValidationException::withMessages(['workspace_id' => 'You are not an active member of this workspace.']);
            }

            if ($membership->workspace_role === 'WORKSPACE_OWNER') {
                throw ValidationException::withMessages([
                    'workspace_id' => 'Transfer workspace ownership before leaving.',
                ]);
            }

            $now = now('UTC');
            $membership->forceFill([
                'member_status' => 'LEFT',
                'removed_at' => $now,
                'removed_by_user_id' => null,
                'updated_at' => $now,
            ])->save();

            if ($lockedUser->selected_workspace_id === $workspaceId) {
                $lockedUser->forceFill(['selected_workspace_id' => null])->save();
            }

            $this->activityLogger->record(
                'WORKSPACE', 'MEMBER_LEFT', 'SUCCESS',
                $lockedUser->user_id, $lockedUser->user_id, 'WORKSPACE_MEMBER', $membership->workspace_member_id,
                ['workspace_id' => $workspaceId],
            );

            return [
                'workspace_id' => $workspaceId,
                'workspace_member_id' => $membership->workspace_member_id,
                'member_status' => $membership->member_status,
            ];
        });
    }

    public function create(User $user, array $attributes): array
    {
        $this->ensureActive($user);

        $plan = PlanVersion::query()
            ->where('plan_code', 'FREE')
            ->orderByDesc('version_number')
            ->first();

        if ($plan === null) {
            throw new ServiceUnavailableHttpException(null, 'The Free plan is not configured.');
        }

        $workspaceId = (string) Str::uuid();
        $logo = $attributes['logo'] ?? null;
        $logoKey = null;

        if ($logo instanceof UploadedFile) {
            $logoKey = $logo->store('workspace-logos/'.$workspaceId, 'local');

            if (! is_string($logoKey)) {
                throw new ServiceUnavailableHttpException(null, 'The workspace logo could not be saved.');
            }
        }

        try {
            $workspace = DB::transaction(function () use ($user, $attributes, $plan, $workspaceId, $logoKey): Workspace {
                $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
                $this->ensureActive($lockedUser);
                $now = now('UTC');

                $workspace = Workspace::query()->create([
                    'workspace_id' => $workspaceId,
                    'workspace_name' => $attributes['workspace_name'],
                    'workspace_type' => $attributes['workspace_type'],
                    'description' => $attributes['description'] ?? null,
                    'logo_storage_key' => $logoKey,
                    'created_by_user_id' => $lockedUser->user_id,
                    'plan_version_id' => $plan->plan_version_id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                WorkspaceMember::query()->create([
                    'workspace_member_id' => (string) Str::uuid(),
                    'workspace_id' => $workspaceId,
                    'user_id' => $lockedUser->user_id,
                    'invited_email' => $lockedUser->email_normalized,
                    'member_status' => 'ACTIVE',
                    'workspace_role' => 'WORKSPACE_OWNER',
                    'joined_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                if ($lockedUser->selected_workspace_id === null) {
                    $lockedUser->forceFill(['selected_workspace_id' => $workspaceId])->save();
                }

                $this->activityLogger->record(
                    'WORKSPACE',
                    'WORKSPACE_CREATED',
                    'SUCCESS',
                    $lockedUser->user_id,
                    $lockedUser->user_id,
                    'WORKSPACE',
                    $workspaceId,
                    ['workspace_id' => $workspaceId, 'plan_code' => $plan->plan_code],
                );

                return $workspace;
            });
        } catch (Throwable $exception) {
            if ($logoKey !== null) {
                Storage::disk('local')->delete($logoKey);
            }

            throw $exception;
        }

        $workspace->setRelation('planVersion', $plan);

        return $this->workspaceData($workspace, 'WORKSPACE_OWNER');
    }

    public function update(User $user, string $workspaceId, array $attributes): array
    {
        $this->ensureActive($user);

        if ($attributes === []) {
            throw ValidationException::withMessages(['workspace' => 'Provide at least one field to update.']);
        }

        $workspace = Workspace::query()
            ->whereKey($workspaceId)
            ->whereHas('members', fn ($query) => $query
                ->where('user_id', $user->user_id)
                ->where('member_status', 'ACTIVE')
                ->where('workspace_role', 'WORKSPACE_OWNER'))
            ->firstOrFail();

        $logo = $attributes['logo'] ?? null;
        unset($attributes['logo']);
        $newLogoKey = null;

        if ($logo instanceof UploadedFile) {
            $newLogoKey = $logo->store('workspace-logos/'.$workspaceId, 'local');

            if (! is_string($newLogoKey)) {
                throw new ServiceUnavailableHttpException(null, 'The workspace logo could not be saved.');
            }

            $attributes['logo_storage_key'] = $newLogoKey;
        }

        if ($attributes === []) {
            throw ValidationException::withMessages(['workspace' => 'Provide at least one field to update.']);
        }

        $oldLogoKey = $workspace->logo_storage_key;

        try {
            $workspace = DB::transaction(function () use ($user, $workspaceId, $attributes): Workspace {
                $workspace = Workspace::query()->whereKey($workspaceId)->lockForUpdate()->firstOrFail();
                WorkspaceMember::query()
                    ->where('workspace_id', $workspaceId)
                    ->where('user_id', $user->user_id)
                    ->where('member_status', 'ACTIVE')
                    ->where('workspace_role', 'WORKSPACE_OWNER')
                    ->lockForUpdate()
                    ->firstOrFail();

                $workspace->forceFill([...$attributes, 'updated_at' => now('UTC')])->save();

                $this->activityLogger->record(
                    'WORKSPACE', 'WORKSPACE_UPDATED', 'SUCCESS',
                    $user->user_id, $user->user_id, 'WORKSPACE', $workspaceId,
                    ['updated_fields' => array_keys($attributes)],
                );

                return $workspace;
            });
        } catch (Throwable $exception) {
            if ($newLogoKey !== null) {
                Storage::disk('local')->delete($newLogoKey);
            }

            throw $exception;
        }

        if ($newLogoKey !== null && is_string($oldLogoKey)
            && str_starts_with($oldLogoKey, 'workspace-logos/'.$workspaceId.'/')) {
            Storage::disk('local')->delete($oldLogoKey);
        }

        $workspace->load('planVersion');

        return $this->workspaceData($workspace, 'WORKSPACE_OWNER');
    }

    private function notifyInvitation(User $user, Workspace $workspace, string $invitationId): void
    {
        $this->inAppNotifier->send($user, 'WORKSPACE_INVITATION', 'invitation', [
            'title' => 'Workspace invitation',
            'message' => 'You were invited to '.$workspace->workspace_name.'.',
            'reference_type' => 'WORKSPACE',
            'reference_id' => $workspace->workspace_id,
        ], 'workspace-invitation:'.$invitationId);
    }

    private function activeMembership(User $user, string $workspaceId, bool $lock = false): WorkspaceMember
    {
        $query = WorkspaceMember::query()
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $user->user_id)
            ->where('member_status', 'ACTIVE');

        return ($lock ? $query->lockForUpdate() : $query)->firstOrFail();
    }

    private function invitationExpiresAt(WorkspaceMember $invite): string
    {
        $newExpiry = $invite->invited_at->addMinutes(config('workspace.invitation_ttl_minutes'));

        return ($newExpiry < $invite->invitation_expires_at
            ? $newExpiry
            : $invite->invitation_expires_at)->toIso8601String();
    }

    private function ensureActive(User $user): void
    {
        if ($user->account_status !== 'ACTIVE' || $user->email_verified_at === null) {
            throw new AuthorizationException('This account cannot access workspaces.');
        }
    }

    private function workspaceData(Workspace $workspace, string $role): array
    {
        return [
            'workspace_id' => $workspace->workspace_id,
            'workspace_name' => $workspace->workspace_name,
            'workspace_type' => $workspace->workspace_type,
            'description' => $workspace->description,
            'logo_url' => $this->mediaUrl->forStorageKey($workspace->logo_storage_key),
            'workspace_role' => $role,
            'plan_code' => $workspace->planVersion->plan_code,
            'max_active_users' => $workspace->planVersion->max_active_users,
            'created_at' => $workspace->created_at?->toIso8601String(),
        ];
    }
}
