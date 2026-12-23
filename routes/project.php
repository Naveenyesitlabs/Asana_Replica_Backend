<?php

use App\Http\Controllers\ProjectController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/projects')->middleware('auth:sanctum')->group(function (): void {
    Route::post('/create-section', [ProjectController::class, 'createSection'])
        ->middleware(['module.access:PROJECT,write', 'throttle:10,1'])
        ->name('api.v1.projects.create-section');
    Route::post('/update-section', [ProjectController::class, 'updateSection'])
        ->middleware(['module.access:PROJECT,write', 'throttle:10,1'])
        ->name('api.v1.projects.update-section');
    Route::post('/delete-section', [ProjectController::class, 'deleteSection'])
        ->middleware(['module.access:PROJECT,write', 'throttle:10,1'])
        ->name('api.v1.projects.delete-section');
    Route::post('/project-activity-history', [ProjectController::class, 'activityHistory'])
        ->middleware('module.access:PROJECT,read')
        ->name('api.v1.projects.project-activity-history');
    Route::post('/add-project-member', [ProjectController::class, 'addMember'])
        ->middleware(['module.access:PROJECT,write', 'throttle:10,1'])
        ->name('api.v1.projects.add-project-member');
    Route::post('/remove-project-member', [ProjectController::class, 'removeMember'])
        ->middleware(['module.access:PROJECT,write', 'throttle:10,1'])
        ->name('api.v1.projects.remove-project-member');
    Route::post('/get-project-details', [ProjectController::class, 'show'])
        ->middleware('module.access:PROJECT,read')
        ->name('api.v1.projects.get-project-details');
    Route::post('/create-project', [ProjectController::class, 'store'])
        ->middleware(['module.access:PROJECT,write', 'throttle:10,1'])
        ->name('api.v1.projects.create-project');
    Route::post('/update-project', [ProjectController::class, 'update'])
        ->middleware(['module.access:PROJECT,write', 'throttle:10,1'])
        ->name('api.v1.projects.update-project');
    Route::post('/delete-project', [ProjectController::class, 'deleteProject'])
        ->middleware(['module.access:PROJECT,write', 'throttle:5,1'])
        ->name('api.v1.projects.delete-project');
    Route::post('/archive-restore-project', [ProjectController::class, 'archiveOrRestore'])
        ->middleware(['module.access:PROJECT,write', 'throttle:10,1'])
        ->name('api.v1.projects.archive-restore-project');
    Route::post('/duplicate-project', [ProjectController::class, 'duplicateProject'])
        ->middleware(['module.access:PROJECT,write', 'throttle:5,1'])
        ->name('api.v1.projects.duplicate-project');
});
