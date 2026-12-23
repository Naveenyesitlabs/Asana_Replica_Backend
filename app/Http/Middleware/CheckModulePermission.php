<?php

namespace App\Http\Middleware;

use App\Services\Common\ModulePermissions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class CheckModulePermission
{
    public function __construct(private readonly ModulePermissions $permissions)
    {
    }

    public function handle(Request $request, Closure $next, string $module, string $action): Response
    {
        if (! $request->user() || ! $this->permissions->allows($request->user(), $module, $action)) {
            return response()->json(['success' => false, 'message' => 'You do not have '.$action.' access to the '.strtolower($module).' module.'], 403);
        }

        return $next($request);
    }
}
