<?php

namespace App\Http\Controllers;

use App\Services\Common\DatabaseHealthService;
use Illuminate\Http\JsonResponse;

final class HealthController extends Controller
{
    public function __invoke(DatabaseHealthService $database): JsonResponse
    {
        $connected = $database->isConnected();

        return response()->json([
            'success' => $connected,
            'message' => $connected
                ? 'API server is running and database connection is active.'
                : 'API server is running but database connection failed.',
            'data' => [
                'api' => 'running',
                'database' => $connected ? 'connected' : 'disconnected',
            ],
            'timestamp' => now()->utc()->toIso8601String(),
        ], $connected ? 200 : 503);
    }
}