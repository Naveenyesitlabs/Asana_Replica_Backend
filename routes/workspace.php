<?php

use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::get('/v1/workspaces/invite-member', [WorkspaceController::class, 'acceptInviteLink'])
    ->middleware('throttle:10,1')
    ->name('api.v1.workspaces.invite-member-link');

Route::prefix('v1/workspaces')->middleware('auth:sanctum')->group(function (): void {
    Route::get('/my-workspaces', [WorkspaceController::class, 'index'])
        ->middleware('module.access:WORKSPACE,read')
        ->name('api.v1.workspaces.my-workspaces');
    Route::post('/switch-workspace', [WorkspaceController::class, 'switchWorkspace'])
        ->middleware(['module.access:WORKSPACE,read', 'throttle:20,1'])
        ->name('api.v1.workspaces.switch-workspace');
    Route::get('/list-workspace-members', [WorkspaceController::class, 'listMembers'])
        ->middleware('module.access:WORKSPACE,read')
        ->name('api.v1.workspaces.list-workspace-members');
    Route::post('/list-workspace-projects', [WorkspaceController::class, 'listProjects'])
        ->middleware(['module.access:WORKSPACE,read', 'module.access:PROJECT,read'])
        ->name('api.v1.workspaces.list-workspace-projects');
    Route::get('/get-workspace-member-profile', [WorkspaceController::class, 'getMemberProfile'])
        ->middleware('module.access:WORKSPACE,read')
        ->name('api.v1.workspaces.get-workspace-member-profile');
    Route::post('/invite-member', [WorkspaceController::class, 'inviteMember'])
        ->middleware(['module.access:WORKSPACE,write', 'throttle:5,1'])
        ->name('api.v1.workspaces.invite-member');
    Route::delete('/remove-workspace-member', [WorkspaceController::class, 'removeMember'])
        ->middleware(['module.access:WORKSPACE,write', 'throttle:10,1'])
        ->name('api.v1.workspaces.remove-workspace-member');
    Route::post('/leave-workspace', [WorkspaceController::class, 'leaveWorkspace'])
        ->middleware(['module.access:WORKSPACE,write', 'throttle:10,1'])
        ->name('api.v1.workspaces.leave-workspace');
    Route::post('/create-workspace', [WorkspaceController::class, 'store'])
        ->middleware(['module.access:WORKSPACE,write', 'throttle:10,1'])
        ->name('api.v1.workspaces.create-workspace');
    Route::patch('/update-workspace', [WorkspaceController::class, 'update'])
        ->middleware(['module.access:WORKSPACE,write', 'throttle:10,1'])
        ->name('api.v1.workspaces.update-workspace');
});
