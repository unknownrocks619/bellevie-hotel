<?php
namespace App\Http\Middleware;

use App\Models\Lead;
use App\Support\DepartmentLimit;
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

        if (!$user) {
            return $next($request);
        }

        if ($user->canRoute($route)) {
            // Record-level rule: staff without "See all leads" only open their own or unassigned leads.
            $lead = optional($request->route())->parameter('lead');
            if ($lead instanceof Lead && !$lead->isVisibleTo($user)) {
                $needed = 'See all leads — this lead is assigned to ' . ($lead->assignee->name ?? 'another staff member');
            } elseif (str_starts_with($route, 'admin.inventory.') && !DepartmentLimit::for($user)->allows($route, $request->route()->parameters())) {
                $needed = 'a department of this record — you are limited to your own departments';
            } else {
                return $next($request);
            }
        } else {
            // No dashboard access (e.g. revenue hidden from this staff member): go to their start page instead.
            if ($route === 'admin.dashboard' && !$request->expectsJson()) {
                $home = $user->homeUrl();
                if (rtrim(strtok($home, '?'), '/') !== rtrim($request->url(), '/')) {
                    return redirect()->to($home);
                }
            }
            $resolved = Permissions::forRoute($route);
            $needed = Permissions::isSuperAdminOnly($route)
                ? 'Super Admin access'
                : ($resolved
                    ? Permissions::actionLabel($resolved[0], $resolved[1]) . ' — ' . Permissions::modules()[$resolved[0]]['label']
                    : 'access to this page');
            if (str_starts_with($route, 'admin.inventory.reorder.') && DepartmentLimit::for($user)->active()) {
                $needed = 'the whole store — the reorder list is not shown to people limited to their departments';
            }
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => "Permission denied. You need: {$needed}."], 403);
        }

        return response()->view('admin.errors.permission-denied', ['needed' => $needed], 403);
    }
}
