<?php

use App\Http\Controllers\SubtaskController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/subtasks')->middleware('auth:sanctum')->group(function (): void {
    Route::post('/create-subtask', [SubtaskController::class, 'store'])
        ->middleware(['module.access:TASK,write', 'throttle:10,1'])
        ->name('api.v1.subtasks.create-subtask');
});
