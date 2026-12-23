<?php

namespace App\Services;

use App\Models\Team;
use App\Models\User;
use App\Models\WorkspaceMember;
use App\Services\Common\ActivityLogger;
use App\Services\Common\InAppNotifier;
use App\Services\Common\MediaUrl;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class TeamService
{
    public function __construct(
        private readonly ActivityLogger $activityLogger,
        private readonly MediaUrl $mediaUrl,
        private readonly WorkspaceService $workspaces,
        private readonly InAppNotifier $inAppNotifier,
    ) {
    }

    public function listProjects(User $user, string $teamId): array
    {
        $team = Team::query()->findOrFail($teamId);

        return $this->workspaces->listProjects($user, [
            'workspace_id' => $team->workspace_id,
            'team_id' => $teamId,
        ]);
    }

    public function listForWorkspace(User $user, string $workspaceId): array
    {
        $this->activeMembership($user, $workspaceId);

        return Team::query()
            ->where('workspace_id', $workspaceId)
            ->orderBy('team_name')
            ->get()
            ->map(fn (Team $team): array => $this->teamData($team))
            ->all();
    }

    public function getDetails(User $user, string $teamId): array
    {
        $team = Team::query()->findOrFail($teamId);
        $this->activeMembership($user, $team->workspace_id);

        $activeMembers = $this->activeTeamMembersQuery($team)
            ->distinct()
            ->count('team_members.user_id');

        return [
            ...$this->teamData($team),
            'active_member_count' => $activeMembers,
            'updated_at' => $team->updated_at?->toIso8601String(),
        ];
    }

    public function listMembers(User $user, string $teamId): array
    {
        $team = Team::query()->findOrFail($teamId);
        $this->activeMembership($user, $team->workspace_id);

        return $this->activeTeamMembersQuery($team)
            ->orderBy('users.full_name')
            ->get()
            ->map(fn (object $member): array => $this->memberData($member))
            ->all();
    }

    public function memberActivity(User $user, string $teamId): array
    {
        $team = Team::query()->findOrFail($teamId);
        $membership = $this->activeMembership($user, $team->workspace_id);

        if ($membership->workspace_role !== 'WORKSPACE_OWNER'
            && ! $this->activeTeamMembersQuery($team)
                ->where('team_members.user_id', $user->user_id)
                ->exists()) {
            throw new AuthorizationException('Only team members and the Workspace Owner can view team activity.');
        }

        $members = $this->activeTeamMembersQuery($team)
            ->addSelect('users.last_login_at')
            ->orderBy('users.full_name')
            ->get();

        $activity = DB::table('activity_logs')
            ->select('performed_by_user_id')
            ->selectRaw('COUNT(*) AS activity_count, MAX(occurred_at) AS last_team_activity_at')
            ->where('module_name', 'TEAM')
            ->where('record_type', 'TEAM')
            ->where('record_id', $teamId)
            ->whereIn('performed_by_user_id', $members->pluck('user_id')->all())
            ->groupBy('performed_by_user_id')
            ->get()
            ->keyBy('performed_by_user_id');

        return $members->map(function (object $member) use ($activity): array {
            $summary = $activity->get($member->user_id);

            return [
                'user_id' => $member->user_id,
                'full_name' => $member->full_name,
                'last_login_at' => $member->last_login_at
                    ? Carbon::parse($member->last_login_at, 'UTC')->toIso8601String()
                    : null,
                'team_activity_count' => (int) ($summary->activity_count ?? 0),
                'last_team_activity_at' => $summary?->last_team_activity_at
                    ? Carbon::parse($summary->last_team_activity_at, 'UTC')->toIso8601String()
                    : null,
            ];
        })->all();
    }

    public function addMember(User $user, string $teamId, string $workspaceMemberId): array
    {
        return DB::transaction(function () use ($user, $teamId, $workspaceMemberId): array {
            $owner = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $team = Team::query()->whereKey($teamId)->lockForUpdate()->firstOrFail();
            $membership = $this->activeMembership($owner, $team->workspace_id, true);

            if ($membership->workspace_role !== 'WORKSPACE_OWNER') {
                throw new AuthorizationException('Only the Workspace Owner can add team members.');
            }

            $workspaceMember = WorkspaceMember::query()
                ->whereKey($workspaceMemberId)
                ->where('workspace_id', $team->workspace_id)
                ->where('member_status', 'ACTIVE')
                ->lockForUpdate()
                ->first();

            if ($workspaceMember?->user_id === null) {
                throw ValidationException::withMessages([
                    'workspace_member_id' => 'Select an active member of this workspace.',
                ]);
            }

            $target = User::query()->whereKey($workspaceMember->user_id)->lockForUpdate()->first();

            if ($target === null || $target->account_status !== 'ACTIVE' || $target->email_verified_at === null) {
                throw ValidationException::withMessages([
                    'workspace_member_id' => 'Select an active, verified workspace member.',
                ]);
            }

            $existing = DB::table('team_members')
                ->where('team_id', $teamId)
                ->where('user_id', $target->user_id)
                ->lockForUpdate()
                ->first();

            if ($existing?->member_status === 'ACTIVE') {
                throw ValidationException::withMessages([
                    'workspace_member_id' => 'This member is already in the team.',
                ]);
            }

            $now = now('UTC');
            $values = [
                'member_status' => 'ACTIVE',
                'joined_at' => $now,
                'removed_at' => null,
                'added_by_user_id' => $owner->user_id,
                'removed_by_user_id' => null,
                'updated_at' => $now,
            ];

            if ($existing === null) {
                DB::table('team_members')->insert([
                    'team_id' => $teamId,
                    'user_id' => $target->user_id,
                    'created_at' => $now,
                    ...$values,
                ]);
            } else {
                DB::table('team_members')
                    ->where('team_id', $teamId)
                    ->where('user_id', $target->user_id)
                    ->update($values);
            }

            $this->activityLogger->record(
                'TEAM', 'TEAM_MEMBER_ADDED', 'SUCCESS',
                $target->user_id, $owner->user_id, 'TEAM', $teamId,
                ['workspace_id' => $team->workspace_id, 'member_user_id' => $target->user_id],
            );

            $this->inAppNotifier->send($target, 'TEAM_MEMBER_ADDED', 'assignment', [
                'title' => 'Added to a team',
                'message' => 'You were added to '.$team->team_name.'.',
                'reference_type' => 'TEAM',
                'reference_id' => $teamId,
                'workspace_id' => $team->workspace_id,
            ]);

            $member = $this->activeTeamMembersQuery($team)
                ->where('team_members.user_id', $target->user_id)
                ->first();

            return $this->memberData($member);
        });
    }

    public function removeMember(User $user, string $teamId, string $workspaceMemberId): array
    {
        return DB::transaction(function () use ($user, $teamId, $workspaceMemberId): array {
            $owner = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $team = Team::query()->whereKey($teamId)->lockForUpdate()->firstOrFail();
            $membership = $this->activeMembership($owner, $team->workspace_id, true);

            if ($membership->workspace_role !== 'WORKSPACE_OWNER') {
                throw new AuthorizationException('Only the Workspace Owner can remove team members.');
            }

            $workspaceMember = WorkspaceMember::query()
                ->whereKey($workspaceMemberId)
                ->where('workspace_id', $team->workspace_id)
                ->whereNotNull('user_id')
                ->lockForUpdate()
                ->first();

            if ($workspaceMember === null) {
                throw ValidationException::withMessages([
                    'workspace_member_id' => 'Member not found in this workspace.',
                ]);
            }

            $teamMember = DB::table('team_members')
                ->where('team_id', $teamId)
                ->where('user_id', $workspaceMember->user_id)
                ->where('member_status', 'ACTIVE')
                ->lockForUpdate()
                ->first();

            if ($teamMember === null) {
                throw ValidationException::withMessages([
                    'workspace_member_id' => 'This member is not active in the team.',
                ]);
            }

            $now = now('UTC');
            DB::table('team_members')
                ->where('team_id', $teamId)
                ->where('user_id', $workspaceMember->user_id)
                ->update([
                    'member_status' => 'REMOVED',
                    'removed_at' => $now,
                    'removed_by_user_id' => $owner->user_id,
                    'updated_at' => $now,
                ]);

            $this->activityLogger->record(
                'TEAM', 'TEAM_MEMBER_REMOVED', 'SUCCESS',
                $workspaceMember->user_id, $owner->user_id, 'TEAM', $teamId,
                ['workspace_id' => $team->workspace_id, 'member_user_id' => $workspaceMember->user_id],
            );

            return [
                'team_id' => $teamId,
                'workspace_member_id' => $workspaceMemberId,
                'user_id' => $workspaceMember->user_id,
                'member_status' => 'REMOVED',
            ];
        });
    }

    public function create(User $user, array $attributes): array
    {
        try {
            return DB::transaction(function () use ($user, $attributes): array {
                $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
                $membership = $this->activeMembership($lockedUser, $attributes['workspace_id'], true);

                if ($membership->workspace_role !== 'WORKSPACE_OWNER') {
                    throw new AuthorizationException('Only the Workspace Owner can create teams.');
                }

                $team = Team::query()->create([
                    'team_id' => (string) Str::uuid(),
                    'workspace_id' => $attributes['workspace_id'],
                    'team_name' => $attributes['team_name'],
                    'description' => $attributes['description'] ?? null,
                    'created_by_user_id' => $lockedUser->user_id,
                ]);

                $this->activityLogger->record(
                    'TEAM', 'TEAM_CREATED', 'SUCCESS',
                    $lockedUser->user_id, $lockedUser->user_id, 'TEAM', $team->team_id,
                    ['workspace_id' => $team->workspace_id],
                );

                return $this->teamData($team);
            });
        } catch (QueryException $exception) {
            if (($exception->errorInfo[1] ?? null) === 1062) {
                throw ValidationException::withMessages([
                    'team_name' => 'A team with this name already exists in the workspace.',
                ]);
            }

            throw $exception;
        }
    }

    public function update(User $user, string $teamId, array $attributes): array
    {
        if ($attributes === []) {
            throw ValidationException::withMessages(['team' => 'Provide at least one field to update.']);
        }

        try {
            return DB::transaction(function () use ($user, $teamId, $attributes): array {
                $lockedUser = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
                $team = Team::query()->whereKey($teamId)->lockForUpdate()->firstOrFail();
                $membership = $this->activeMembership($lockedUser, $team->workspace_id, true);

                if ($membership->workspace_role !== 'WORKSPACE_OWNER') {
                    throw new AuthorizationException('Only the Workspace Owner can update teams.');
                }

                $team->fill($attributes);

                if ($team->isDirty()) {
                    $team->save();

                    $this->activityLogger->record(
                        'TEAM', 'TEAM_UPDATED', 'SUCCESS',
                        $lockedUser->user_id, $lockedUser->user_id, 'TEAM', $team->team_id,
                        ['workspace_id' => $team->workspace_id, 'updated_fields' => array_keys($attributes)],
                    );
                }

                return [
                    ...$this->teamData($team),
                    'updated_at' => $team->updated_at?->toIso8601String(),
                ];
            });
        } catch (QueryException $exception) {
            if (($exception->errorInfo[1] ?? null) === 1062) {
                throw ValidationException::withMessages([
                    'team_name' => 'A team with this name already exists in the workspace.',
                ]);
            }

            throw $exception;
        }
    }

    private function activeMembership(User $user, string $workspaceId, bool $lock = false): WorkspaceMember
    {
        if ($user->account_status !== 'ACTIVE' || $user->email_verified_at === null) {
            throw new AuthorizationException('This account cannot access teams.');
        }

        $query = WorkspaceMember::query()
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $user->user_id)
            ->where('member_status', 'ACTIVE');

        $membership = ($lock ? $query->lockForUpdate() : $query)->first();

        if ($membership === null) {
            throw new AuthorizationException('You are not an active member of this workspace.');
        }

        return $membership;
    }

    private function activeTeamMembersQuery(Team $team): QueryBuilder
    {
        return DB::table('team_members')
            ->join('users', 'users.user_id', '=', 'team_members.user_id')
            ->join('workspace_members', function ($join) use ($team): void {
                $join->on('workspace_members.user_id', '=', 'team_members.user_id')
                    ->where('workspace_members.workspace_id', $team->workspace_id)
                    ->where('workspace_members.member_status', 'ACTIVE');
            })
            ->where('team_members.team_id', $team->team_id)
            ->where('team_members.member_status', 'ACTIVE')
            ->where('users.account_status', 'ACTIVE')
            ->whereNotNull('users.email_verified_at')
            ->select([
                'team_members.team_id',
                'team_members.user_id',
                'team_members.joined_at',
                'workspace_members.workspace_member_id',
                'users.full_name',
                'users.designation',
                'users.profile_picture_storage_key',
            ]);
    }

    private function memberData(object $member): array
    {
        return [
            'team_id' => $member->team_id,
            'workspace_member_id' => $member->workspace_member_id,
            'user_id' => $member->user_id,
            'full_name' => $member->full_name,
            'designation' => $member->designation,
            'profile_picture_url' => $this->mediaUrl->forStorageKey($member->profile_picture_storage_key),
            'joined_at' => Carbon::parse($member->joined_at, 'UTC')->toIso8601String(),
        ];
    }

    private function teamData(Team $team): array
    {
        return [
            'team_id' => $team->team_id,
            'workspace_id' => $team->workspace_id,
            'team_name' => $team->team_name,
            'description' => $team->description,
            'created_by_user_id' => $team->created_by_user_id,
            'created_at' => $team->created_at?->toIso8601String(),
        ];
    }
}
