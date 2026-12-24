<?php

use Illuminate\Foundation\Application;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use App\Http\Middleware\CheckAdmin;
use App\Http\Middleware\CheckModulePermission;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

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
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/team.php'));
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/project.php'));
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/notification.php'));
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/admin.php'));
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/task.php'));
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/subtask.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'app.admin' => CheckAdmin::class,
            'module.access' => CheckModulePermission::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (ValidationException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json([
                'success' => false,
                'message' => collect($exception->errors())->flatten()->first() ?? 'Invalid request.',
            ], $exception->status);
        });

        $exceptions->render(function (AuthenticationException $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return response()->json(['success' => false, 'message' => 'Unauthenticated.'], 401);
        });

        $exceptions->render(function (HttpExceptionInterface $exception, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            $status = $exception->getStatusCode();
            $message = match ($status) {
                404 => match (true) {
                    $request->routeIs('api.v1.projects.*') => 'Project not found.',
                    $request->routeIs('api.v1.tasks.download-task-attachment') => 'Attachment not found.',
                    $request->routeIs('api.v1.tasks.*') => 'Task not found.',
                    $request->routeIs('api.v1.subtasks.download-subtask-attachment') => 'Attachment not found.',
                    $request->routeIs('api.v1.subtasks.*') => 'Subtask not found.',
                    $request->routeIs('api.v1.notifications.*') => 'Notification not found.',
                    default => 'Resource not found.',
                },
                403 => $exception->getMessage() ?: 'Access denied.',
                429 => 'Too many requests.',
                503 => $exception->getMessage() ?: 'Service unavailable.',
                default => $status >= 500 ? 'Internal server error.' : 'Request failed.',
            };

            return response()->json(['success' => false, 'message' => $message], $status);
        });

        $exceptions->render(function (\Throwable $exception, Request $request) {
            if (! $request->is('api/*') || $exception instanceof HttpResponseException) {
                return null;
            }

            return response()->json(['success' => false, 'message' => 'Internal server error.'], 500);
        });

    })
    ->create();
