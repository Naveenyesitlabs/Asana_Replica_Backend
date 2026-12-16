<?php

use App\Http\Controllers\MediaController;
use App\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', HealthController::class)->name('api.v1.health');
    Route::get('/media', [MediaController::class, 'show'])
        ->middleware('auth:sanctum')
        ->name('api.v1.media.show');
});
