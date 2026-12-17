<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/auth.php'));
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/workspace.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // API middleware is registered here when required.
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Keep exception response handling centralized here.
    })
    ->create();
