<?php

namespace App\Services\Common;

use App\Models\Project;
use App\Models\User;
use App\Models\WorkspaceMember;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

final class ProjectAccess
{
    public function canManage(User $user, WorkspaceMember $membership, Project $project): bool
    {
        if ($membership->workspace_id !== $project->workspace_id) {
            return false;
        }

        return $membership->workspace_role === 'WORKSPACE_OWNER'
            || $project->owner_user_id === $user->user_id
            || DB::table('project_members')
                ->where('project_id', $project->project_id)
                ->where('user_id', $user->user_id)
                ->where('member_status', 'ACTIVE')
                ->exists();
    }

    public function visibleInWorkspace(User $user, WorkspaceMember $membership): Builder
    {
        $projects = Project::query()->where('workspace_id', $membership->workspace_id);

        if ($membership->workspace_role === 'WORKSPACE_OWNER') {
            return $projects;
        }

        $hasTeams = Schema::hasTable('team_members');

        return $projects->where(function (Builder $query) use ($user, $hasTeams): void {
            $query->where('visibility', 'WORKSPACE')
                ->orWhere('owner_user_id', $user->user_id)
                ->orWhereExists(function (QueryBuilder $members) use ($user): void {
                    $members->selectRaw('1')
                        ->from('project_members')
                        ->whereColumn('project_members.project_id', 'projects.project_id')
                        ->where('project_members.user_id', $user->user_id)
                        ->where('project_members.member_status', 'ACTIVE');
                });

            if ($hasTeams) {
                $query->orWhere(function (Builder $teams) use ($user): void {
                    $teams->where('visibility', 'TEAM')
                        ->whereExists(function (QueryBuilder $members) use ($user): void {
                            $members->selectRaw('1')
                                ->from('team_members')
                                ->whereColumn('team_members.team_id', 'projects.team_id')
                                ->where('team_members.user_id', $user->user_id)
                                ->where('team_members.member_status', 'ACTIVE');
                        });
                });
            }
        });
    }
}
