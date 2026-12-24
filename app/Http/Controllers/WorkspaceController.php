<?php

namespace App\Http\Controllers;

use App\Http\Requests\Workspace\AcceptWorkspaceInviteLinkRequest;
use App\Http\Requests\Workspace\CreateWorkspaceRequest;
use App\Http\Requests\Workspace\GetMemberProfileRequest;
use App\Http\Requests\Workspace\InviteMemberRequest;
use App\Http\Requests\Workspace\LeaveWorkspaceRequest;
use App\Http\Requests\Workspace\ListWorkspaceMembersRequest;
use App\Http\Requests\Workspace\ListWorkspaceProjectsRequest;
use App\Http\Requests\Workspace\RemoveWorkspaceMemberRequest;
use App\Http\Requests\Workspace\SwitchWorkspaceRequest;
use App\Http\Requests\Workspace\UpdateWorkspaceRequest;
use App\Services\WorkspaceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class WorkspaceController extends Controller
{
    public function acceptInviteLink(AcceptWorkspaceInviteLinkRequest $request, WorkspaceService $workspaces): RedirectResponse
    {
        $result = $workspaces->acceptInviteLink($request->validated('token'));

        $frontend = $request->validated('frontend', 'deployed');
        $url = config('account.frontend_'.$frontend.'_url');

        $page = $result === 'accepted' ? 'login' : ($result === 'register' ? 'register' : 'email-verification');

        return redirect()->away(rtrim($url, '/').'/'.$page.'?invitation='.$result);
    }

    public function index(Request $request, WorkspaceService $workspaces): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Workspaces fetched successfully.',
            'data' => $workspaces->listForUser($request->user()),
        ]);
    }

    public function switchWorkspace(SwitchWorkspaceRequest $request, WorkspaceService $workspaces): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Workspace selected successfully.',
            'data' => ['selected_workspace' => $workspaces->switchWorkspace(
                $request->user(), $request->validated('workspace_id'),
            )],
        ]);
    }

    public function listMembers(ListWorkspaceMembersRequest $request, WorkspaceService $workspaces): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Workspace members fetched successfully.',
            'data' => $workspaces->listMembers($request->user(), $request->validated('workspace_id')),
        ]);
    }

    public function listProjects(ListWorkspaceProjectsRequest $request, WorkspaceService $workspaces): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Workspace projects fetched successfully.',
            'data' => [
                'workspace_id' => $request->validated('workspace_id'),
                'projects' => $workspaces->listProjects($request->user(), $request->validated()),
            ],
        ]);
    }

    public function getMemberProfile(GetMemberProfileRequest $request, WorkspaceService $workspaces): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Member profile fetched successfully.',
            'data' => ['profile' => $workspaces->getMemberProfile(
                $request->user(),
                $request->validated('workspace_member_id'),
            )],
        ]);
    }

    public function inviteMember(InviteMemberRequest $request, WorkspaceService $workspaces): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Invitation sent successfully.',
            'data' => ['invitation' => $workspaces->inviteMember($request->user(), $request->validated())],
        ], 201);
    }

    public function removeMember(RemoveWorkspaceMemberRequest $request, WorkspaceService $workspaces): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Workspace member removed successfully.',
            'data' => ['member' => $workspaces->removeMember($request->user(), $request->validated())],
        ]);
    }

    public function leaveWorkspace(LeaveWorkspaceRequest $request, WorkspaceService $workspaces): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'You left the workspace successfully.',
            'data' => ['membership' => $workspaces->leaveWorkspace(
                $request->user(),
                $request->validated('workspace_id'),
            )],
        ]);
    }

    public function store(CreateWorkspaceRequest $request, WorkspaceService $workspaces): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Workspace created successfully.',
            'data' => ['workspace' => $workspaces->create($request->user(), $request->validated())],
        ], 201);
    }

    public function update(UpdateWorkspaceRequest $request, WorkspaceService $workspaces): JsonResponse
    {
        $attributes = $request->validated();
        $workspaceId = $attributes['workspace_id'];
        unset($attributes['workspace_id']);

        return response()->json([
            'success' => true,
            'message' => 'Workspace updated successfully.',
            'data' => ['workspace' => $workspaces->update($request->user(), $workspaceId, $attributes)],
        ]);
    }
}
