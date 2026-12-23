<?php

namespace App\Http\Controllers;

use App\Http\Requests\Project\AddProjectMemberRequest;
use App\Http\Requests\Project\CreateProjectRequest;
use App\Http\Requests\Project\CreateSectionRequest;
use App\Http\Requests\Project\DeleteSectionRequest;
use App\Http\Requests\Project\ArchiveRestoreProjectRequest;
use App\Http\Requests\Project\DeleteProjectRequest;
use App\Http\Requests\Project\DuplicateProjectRequest;
use App\Http\Requests\Project\GetProjectDetailsRequest;
use App\Http\Requests\Project\ProjectActivityHistoryRequest;
use App\Http\Requests\Project\RemoveProjectMemberRequest;
use App\Http\Requests\Project\UpdateProjectRequest;
use App\Http\Requests\Project\UpdateSectionRequest;
use App\Services\ProjectService;
use Illuminate\Http\JsonResponse;

final class ProjectController extends Controller
{
    public function updateSection(UpdateSectionRequest $request, ProjectService $projects): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Section updated successfully.',
            'data' => ['section' => $projects->updateSection(
                $request->user(),
                $request->validated('project_id'),
                $request->validated('section_id'),
                $request->validated('section_name'),
            )],
        ]);
    }

    public function deleteSection(DeleteSectionRequest $request, ProjectService $projects): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Section deleted successfully.',
            'data' => ['section' => $projects->deleteSection(
                $request->user(),
                $request->validated('project_id'),
                $request->validated('section_id'),
            )],
        ]);
    }

    public function createSection(CreateSectionRequest $request, ProjectService $projects): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Section created successfully.',
            'data' => ['section' => $projects->createSection(
                $request->user(),
                $request->validated('project_id'),
                $request->validated('section_name'),
            )],
        ], 201);
    }

    public function activityHistory(ProjectActivityHistoryRequest $request, ProjectService $projects): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Project activity history fetched successfully.',
            'data' => $projects->activityHistory($request->user(), $request->validated()),
        ]);
    }

    public function addMember(AddProjectMemberRequest $request, ProjectService $projects): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Project member added successfully.',
            'data' => ['member' => $projects->addMember(
                $request->user(),
                $request->validated('project_id'),
                $request->validated('workspace_member_id'),
            )],
        ], 201);
    }

    public function removeMember(RemoveProjectMemberRequest $request, ProjectService $projects): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Project member removed successfully.',
            'data' => ['member' => $projects->removeMember(
                $request->user(),
                $request->validated('project_id'),
                $request->validated('workspace_member_id'),
            )],
        ]);
    }

    public function show(GetProjectDetailsRequest $request, ProjectService $projects): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Project details fetched successfully.',
            'data' => ['project' => $projects->getDetails($request->user(), $request->validated('project_id'))],
        ]);
    }

    public function store(CreateProjectRequest $request, ProjectService $projects): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Project created successfully.',
            'data' => ['project' => $projects->create($request->user(), $request->validated())],
        ], 201);
    }

    public function update(UpdateProjectRequest $request, ProjectService $projects): JsonResponse
    {
        $attributes = $request->validated();
        $projectId = $attributes['project_id'];
        unset($attributes['project_id']);

        return response()->json([
            'success' => true,
            'message' => 'Project updated successfully.',
            'data' => ['project' => $projects->update($request->user(), $projectId, $attributes)],
        ]);
    }

    public function deleteProject(DeleteProjectRequest $request, ProjectService $projects): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Project deleted successfully.',
            'data' => ['project' => $projects->delete($request->user(), $request->validated('project_id'))],
        ]);
    }

    public function archiveOrRestore(ArchiveRestoreProjectRequest $request, ProjectService $projects): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $request->validated('action') === 'ARCHIVE'
                ? 'Project archived successfully.'
                : 'Project restored successfully.',
            'data' => ['project' => $projects->archiveOrRestore(
                $request->user(),
                $request->validated('project_id'),
                $request->validated('action'),
            )],
        ]);
    }

    public function duplicateProject(DuplicateProjectRequest $request, ProjectService $projects): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Project duplicated successfully.',
            'data' => ['project' => $projects->duplicate(
                $request->user(),
                $request->validated('source_project_id'),
                $request->validated('project_name'),
            )],
        ], 201);
    }
}
