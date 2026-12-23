<?php

namespace App\Http\Controllers;

use App\Http\Requests\Team\AddTeamMemberRequest;
use App\Http\Requests\Team\CreateTeamRequest;
use App\Http\Requests\Team\GetTeamDetailsRequest;
use App\Http\Requests\Team\ListTeamMembersRequest;
use App\Http\Requests\Team\ListTeamProjectsRequest;
use App\Http\Requests\Team\ListTeamsRequest;
use App\Http\Requests\Team\RemoveTeamMemberRequest;
use App\Http\Requests\Team\UpdateTeamRequest;
use App\Services\TeamService;
use Illuminate\Http\JsonResponse;

final class TeamController extends Controller
{
    public function listProjects(ListTeamProjectsRequest $request, TeamService $teams): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Team projects fetched successfully.',
            'data' => [
                'team_id' => $request->validated('team_id'),
                'projects' => $teams->listProjects($request->user(), $request->validated('team_id')),
            ],
        ]);
    }

    public function index(ListTeamsRequest $request, TeamService $teams): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Teams fetched successfully.',
            'data' => [
                'workspace_id' => $request->validated('workspace_id'),
                'teams' => $teams->listForWorkspace($request->user(), $request->validated('workspace_id')),
            ],
        ]);
    }

    public function show(GetTeamDetailsRequest $request, TeamService $teams): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Team details fetched successfully.',
            'data' => ['team' => $teams->getDetails($request->user(), $request->validated('team_id'))],
        ]);
    }

    public function listMembers(ListTeamMembersRequest $request, TeamService $teams): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Team members fetched successfully.',
            'data' => [
                'team_id' => $request->validated('team_id'),
                'members' => $teams->listMembers($request->user(), $request->validated('team_id')),
            ],
        ]);
    }

    public function memberActivity(ListTeamMembersRequest $request, TeamService $teams): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Team member activity fetched successfully.',
            'data' => [
                'team_id' => $request->validated('team_id'),
                'members' => $teams->memberActivity($request->user(), $request->validated('team_id')),
            ],
        ]);
    }

    public function addMember(AddTeamMemberRequest $request, TeamService $teams): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Team member added successfully.',
            'data' => ['member' => $teams->addMember(
                $request->user(),
                $request->validated('team_id'),
                $request->validated('workspace_member_id'),
            )],
        ], 201);
    }

    public function removeMember(RemoveTeamMemberRequest $request, TeamService $teams): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Team member removed successfully.',
            'data' => ['member' => $teams->removeMember(
                $request->user(),
                $request->validated('team_id'),
                $request->validated('workspace_member_id'),
            )],
        ]);
    }

    public function store(CreateTeamRequest $request, TeamService $teams): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Team created successfully.',
            'data' => ['team' => $teams->create($request->user(), $request->validated())],
        ], 201);
    }

    public function update(UpdateTeamRequest $request, TeamService $teams): JsonResponse
    {
        $attributes = $request->validated();
        $teamId = $attributes['team_id'];
        unset($attributes['team_id']);

        return response()->json([
            'success' => true,
            'message' => 'Team updated successfully.',
            'data' => ['team' => $teams->update($request->user(), $teamId, $attributes)],
        ]);
    }

}
