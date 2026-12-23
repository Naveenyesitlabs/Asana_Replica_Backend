<?php

use App\Http\Controllers\TaskController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/tasks')->middleware('auth:sanctum')->group(function (): void {
    Route::post('/upload-task-attachment', [TaskController::class, 'uploadAttachment'])
        ->middleware(['module.access:TASK,write', 'throttle:10,1'])
        ->name('api.v1.tasks.upload-task-attachment');
    Route::post('/download-task-attachment', [TaskController::class, 'downloadAttachment'])
        ->middleware('module.access:TASK,read')
        ->name('api.v1.tasks.download-task-attachment');
    Route::post('/add-task-comment', [TaskController::class, 'addComment'])
        ->middleware(['module.access:TASK,write', 'throttle:20,1'])
        ->name('api.v1.tasks.add-task-comment');
    Route::post('/task-activity-history', [TaskController::class, 'activityHistory'])
        ->middleware('module.access:TASK,read')
        ->name('api.v1.tasks.task-activity-history');
    Route::post('/delete-task', [TaskController::class, 'delete'])
        ->middleware(['module.access:TASK,write', 'throttle:10,1'])
        ->name('api.v1.tasks.delete-task');
    Route::post('/duplicate-task', [TaskController::class, 'duplicate'])
        ->middleware(['module.access:TASK,write', 'throttle:10,1'])
        ->name('api.v1.tasks.duplicate-task');
    Route::post('/update-task', [TaskController::class, 'update'])
        ->middleware(['module.access:TASK,write', 'throttle:10,1'])
        ->name('api.v1.tasks.update-task');
    Route::post('/get-task-details', [TaskController::class, 'show'])
        ->middleware('module.access:TASK,read')
        ->name('api.v1.tasks.get-task-details');
    Route::post('/list-tasks', [TaskController::class, 'index'])
        ->middleware('module.access:TASK,read')
        ->name('api.v1.tasks.list-tasks');
    Route::post('/create-task', [TaskController::class, 'store'])
        ->middleware(['module.access:TASK,write', 'throttle:10,1'])
        ->name('api.v1.tasks.create-task');
});
