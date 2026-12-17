<?php

namespace App\Http\Controllers;

use App\Http\Requests\Workspace\CreateWorkspaceRequest;
use App\Services\WorkspaceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class WorkspaceController extends Controller
{
    public function index(Request $request, WorkspaceService $workspaces): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Workspaces fetched successfully.',
            'data' => ['workspaces' => $workspaces->listForUser($request->user())],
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
}
