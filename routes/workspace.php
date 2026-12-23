<?php

use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::get('/v1/workspaces/invite-member', [WorkspaceController::class, 'acceptInviteLink'])
    ->middleware('throttle:10,1')
    ->name('api.v1.workspaces.invite-member-link');

Route::prefix('v1/workspaces')->middleware('auth:sanctum')->group(function (): void {
    Route::get('/my-workspaces', [WorkspaceController::class, 'index'])
        ->name('api.v1.workspaces.my-workspaces');
    Route::get('/list-workspace-members', [WorkspaceController::class, 'listMembers'])
        ->name('api.v1.workspaces.list-workspace-members');
    Route::post('/list-workspace-projects', [WorkspaceController::class, 'listProjects'])
        ->name('api.v1.workspaces.list-workspace-projects');
    Route::get('/get-workspace-member-profile', [WorkspaceController::class, 'getMemberProfile'])
        ->name('api.v1.workspaces.get-workspace-member-profile');
    Route::post('/invite-member', [WorkspaceController::class, 'inviteMember'])
        ->middleware('throttle:5,1')
        ->name('api.v1.workspaces.invite-member');
    Route::delete('/remove-workspace-member', [WorkspaceController::class, 'removeMember'])
        ->middleware('throttle:10,1')
        ->name('api.v1.workspaces.remove-workspace-member');
    Route::post('/leave-workspace', [WorkspaceController::class, 'leaveWorkspace'])
        ->middleware('throttle:10,1')
        ->name('api.v1.workspaces.leave-workspace');
    Route::post('/create-workspace', [WorkspaceController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('api.v1.workspaces.create-workspace');
    Route::patch('/update-workspace', [WorkspaceController::class, 'update'])
        ->middleware('throttle:10,1')
        ->name('api.v1.workspaces.update-workspace');
});
