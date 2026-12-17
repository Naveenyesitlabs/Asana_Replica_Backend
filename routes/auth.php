<?php

use App\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::post('/auth/register', [AuthController::class, 'register'])
        ->middleware('throttle:5,1')
        ->name('api.v1.auth.register');
    Route::post('/auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:5,1')
        ->name('api.v1.auth.login');
    Route::post('/auth/logout', [AuthController::class, 'logout'])
        ->middleware('auth:sanctum')
        ->name('api.v1.auth.logout');
    Route::get('/auth/my-sessions', [AuthController::class, 'mySessions'])
        ->middleware('auth:sanctum')
        ->name('api.v1.auth.my-sessions');
    Route::post('/auth/deactivate-account', [AuthController::class, 'deactivateAccount'])
        ->middleware(['auth:sanctum', 'throttle:3,1'])
        ->name('api.v1.auth.deactivate-account');
    Route::get('/auth/verify-email-change', [AuthController::class, 'verifyEmailChange'])
        ->middleware('throttle:10,1')
        ->name('api.v1.auth.verify-email-change');
    Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])
        ->middleware('throttle:3,1')
        ->name('api.v1.auth.forgot-password');
    Route::post('/auth/reset-password', [AuthController::class, 'resetPassword'])
        ->middleware('throttle:5,1')
        ->name('api.v1.auth.reset-password');
    Route::post('/auth/change-password', [AuthController::class, 'changePassword'])
        ->middleware(['auth:sanctum', 'throttle:5,1'])
        ->name('api.v1.auth.change-password');
    Route::get('/auth/get-profile', [AuthController::class, 'myProfile'])
        ->middleware('auth:sanctum')
        ->name('api.v1.auth.get-profile');
    Route::patch('/auth/update-preferences', [AuthController::class, 'updatePreferences'])
        ->middleware(['auth:sanctum', 'throttle:10,1'])
        ->name('api.v1.auth.update-preferences');
    Route::patch('/auth/update-profile', [AuthController::class, 'updateProfile'])
        ->middleware(['auth:sanctum', 'throttle:10,1'])
        ->name('api.v1.auth.update-profile');
    Route::get('/auth/verify-email', [AuthController::class, 'verifyEmail'])
        ->middleware('throttle:10,1')
        ->name('api.v1.auth.verify-email');
});
