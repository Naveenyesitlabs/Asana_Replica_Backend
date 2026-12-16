<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/health', HealthController::class)->name('api.v1.health');
    Route::post('/auth/register', [AuthController::class, 'register'])
        ->middleware('throttle:5,1')
        ->name('api.v1.auth.register');
    Route::post('/auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:5,1')
        ->name('api.v1.auth.login');
    Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])
        ->middleware('throttle:3,1')
        ->name('api.v1.auth.forgot-password');
    Route::post('/auth/reset-password', [AuthController::class, 'resetPassword'])
        ->middleware('throttle:5,1')
        ->name('api.v1.auth.reset-password');
    Route::post('/auth/change-password', [AuthController::class, 'changePassword'])
        ->middleware(['auth:sanctum', 'throttle:5,1'])
        ->name('api.v1.auth.change-password');
    Route::get('/auth/verify-email', [AuthController::class, 'verifyEmail'])
        ->middleware('throttle:10,1')
        ->name('api.v1.auth.verify-email');
});
