<?php

use App\Http\Controllers\AdminController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/admin')->middleware(['auth:sanctum', 'app.admin'])->group(function (): void {
    Route::post('/get-user-permissions', [AdminController::class, 'getUserPermissions']);
    Route::post('/set-module-permission', [AdminController::class, 'setModulePermission']);
});
