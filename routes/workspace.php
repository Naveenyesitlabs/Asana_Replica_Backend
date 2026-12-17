<?php

use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/workspaces')->middleware('auth:sanctum')->group(function (): void {
    Route::get('/my-workspaces', [WorkspaceController::class, 'index'])
        ->name('api.v1.workspaces.my-workspaces');
    Route::post('/create-workspace', [WorkspaceController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('api.v1.workspaces.create-workspace');
});
