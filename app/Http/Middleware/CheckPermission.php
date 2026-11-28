<?php
namespace App\Http\Middleware;

use App\Support\Permissions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route-level permission gate for the admin panel. The required permission is
 * derived from the route name via App\Support\Permissions, so new resource routes
 * are covered automatically once their prefix is registered there.
 */
class CheckPermission
{
    public function handle(Request $request, Closure $next): Response
    {
        $user  = $request->user();
        $route = (string) optional($request->route())->getName();

        if (!$user || $user->canRoute($route)) {
            return $next($request);
        }

        $resolved = Permissions::forRoute($route);
        $needed = Permissions::isSuperAdminOnly($route)
            ? 'Super Admin access'
            : ($resolved
                ? (Permissions::ACTIONS[$resolved[1]] ?? $resolved[1]) . ' — ' . Permissions::modules()[$resolved[0]]['label']
                : 'access to this page');

        if ($request->expectsJson()) {
            return response()->json(['message' => "Permission denied. You need: {$needed}."], 403);
        }

        return response()->view('admin.errors.permission-denied', ['needed' => $needed], 403);
    }
}
