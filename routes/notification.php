<?php

use App\Http\Controllers\NotificationController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/notifications')->middleware('auth:sanctum')->group(function (): void {
    Route::post('/list-notifications', [NotificationController::class, 'index'])
        ->middleware('module.access:NOTIFICATION,read')
        ->name('api.v1.notifications.list-notifications');
    Route::get('/unread-count', [NotificationController::class, 'unreadCount'])
        ->middleware('module.access:NOTIFICATION,read')
        ->name('api.v1.notifications.unread-count');
    Route::post('/mark-as-read', [NotificationController::class, 'markAsRead'])
        ->middleware(['module.access:NOTIFICATION,write', 'throttle:30,1'])
        ->name('api.v1.notifications.mark-as-read');
});
