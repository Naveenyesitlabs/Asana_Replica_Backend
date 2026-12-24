<?php

use App\Http\Controllers\SubtaskController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/subtasks')->middleware('auth:sanctum')->group(function (): void {
    Route::post('/create-subtask', [SubtaskController::class, 'store'])
        ->middleware(['module.access:TASK,write', 'throttle:10,1'])
        ->name('api.v1.subtasks.create-subtask');
    Route::post('/update-subtask', [SubtaskController::class, 'update'])
        ->middleware(['module.access:TASK,write', 'throttle:10,1'])
        ->name('api.v1.subtasks.update-subtask');
    Route::post('/reopen-subtask', [SubtaskController::class, 'reopen'])
        ->middleware(['module.access:TASK,write', 'throttle:10,1'])
        ->name('api.v1.subtasks.reopen-subtask');
    Route::post('/delete-subtask', [SubtaskController::class, 'delete'])
        ->middleware(['module.access:TASK,write', 'throttle:10,1'])
        ->name('api.v1.subtasks.delete-subtask');
    Route::post('/add-subtask-comment', [SubtaskController::class, 'addComment'])
        ->middleware(['module.access:TASK,write', 'throttle:20,1'])
        ->name('api.v1.subtasks.add-subtask-comment');
    Route::post('/upload-subtask-attachment', [SubtaskController::class, 'uploadAttachment'])
        ->middleware(['module.access:TASK,write', 'throttle:10,1'])
        ->name('api.v1.subtasks.upload-subtask-attachment');
    Route::post('/download-subtask-attachment', [SubtaskController::class, 'downloadAttachment'])
        ->middleware('module.access:TASK,read')
        ->name('api.v1.subtasks.download-subtask-attachment');
});
