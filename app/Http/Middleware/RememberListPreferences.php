<?php

namespace App\Http\Middleware;

use App\Models\UserPreference;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Remembers each user's filters, tabs and view (list / board…) on admin list pages.
 *
 * Applies to every admin GET route named "admin.*.index" (plus EXTRA_ROUTES), so a new
 * list page gets it for free as long as its filters live in the query string.
 *  - Opening the page with filters saves them (per user, area = route name).
 *  - Sidebar / section-tab links carry ?restore=1: they always reopen the saved filters
 *    (even when clicked while already on that page), and the flag is dropped from the URL.
 *  - Opening the bare page from another page (breadcrumb, back button…) also restores them.
 *  - Going to the bare page from the page itself ("Clear" links), submitting a filter form with
 *    every field empty, or adding ?reset=1 forgets them.
 *  - A page in GRID_UNTIL is left alone until a choice is made on it.
 */
class RememberListPreferences
{
    /** Query keys never remembered. */
    private const IGNORED = ['page', 'reset', 'restore', 'search', 'q', '_token'];

    /** List pages not named *.index that should also remember their filters. */
    private const EXTRA_ROUTES = ['admin.analytics.sessions', 'admin.analytics.leads', 'admin.bookings.calendar'];

    /** Extra query keys not remembered on one page (e.g. the month being looked at). */
    private const IGNORED_ON = ['admin.bookings.calendar' => ['m'], 'admin.documents.index' => ['deleted'], 'admin.sheet.index' => ['date', 'open', 'focus', 'view', 'sync', 'checkin'], 'admin.sheet.companies.index' => ['date'], 'admin.inventory.items.index' => ['units']];   // a picked day is a one-time look, never the next visit's starting point

    /** Pages that are a grid of choices until this query key names one: the bare page is never sent on to the last choice, and opening it forgets nothing. */
    private const GRID_UNTIL = ['admin.inventory.reports.index' => 'report'];

    /** List pages that should not remember (their filters are links to one record; Door cards always opens on what needs attention). */
    private const EXCLUDED_ROUTES = ['admin.history.index', 'admin.sheet.door-cards.index'];

    public function handle(Request $request, Closure $next): Response
    {
        $route = (string) optional($request->route())->getName();
        $user = $request->user();

        // The Daily Sheet loads in place (ajax) and its filters must still be remembered; a saved view keeps its own filters, so
        // while one is selected nothing is remembered here (SheetController saves them into the view).
        $sheet = $route === 'admin.sheet.index';
        if ($sheet && $request->has('view')) {
            return $next($request);
        }

        if (!$user || !$request->isMethod('GET') || ($request->ajax() && !$sheet) || $request->expectsJson()
            || in_array($route, self::EXCLUDED_ROUTES, true)
            || !(str_starts_with($route, 'admin.') && (str_ends_with($route, '.index') || in_array($route, self::EXTRA_ROUTES, true)))) {
            return $next($request);
        }

        if (isset(self::GRID_UNTIL[$route]) && !$request->filled(self::GRID_UNTIL[$route])) {
            return $next($request);
        }

        try {
            if ($request->boolean('reset')) {
                UserPreference::forget($user, $route);
                return redirect()->to($request->url());
            }

            if ($request->has('restore') && !$request->ajax()) {
                $saved = UserPreference::read($user, $route);
                $rest = collect($request->query())->except('restore')->all();
                $target = $saved && !$rest ? $saved : $rest;
                if ($sheet && !array_intersect_key($rest, array_flip(\App\Services\Sheet\SheetService::FILTER_KEYS)) && ($last = \App\Http\Controllers\Admin\Sheet\SheetController::lastViewQuery($user))) {
                    $target = $last + array_intersect_key($rest, ['date' => 1]); // reopen the view that was open last
                }
                return redirect()->to($request->url() . ($target ? '?' . http_build_query($target) : ''));
            }

            $query = $request->query();
            $ignored = array_merge(self::IGNORED, self::IGNORED_ON[$route] ?? []);
            $filters = collect($query)->except($ignored)
                ->filter(fn ($v) => $v !== null && $v !== '' && $v !== [])
                ->all();

            if ($filters) {
                ksort($filters);
                if (UserPreference::read($user, $route) !== $filters) {
                    UserPreference::write($user, $route, $filters);
                }
            } elseif (collect($query)->except($ignored)->isNotEmpty()) {
                // A filter form submitted with every field empty ("All statuses", etc.).
                UserPreference::forget($user, $route);
            } elseif (!$query) {
                $fromSamePage = parse_url((string) $request->headers->get('referer'), PHP_URL_PATH) === parse_url($request->url(), PHP_URL_PATH);
                if ($fromSamePage) {
                    UserPreference::forget($user, $route);
                } elseif ($sheet && ($last = \App\Http\Controllers\Admin\Sheet\SheetController::lastViewQuery($user))) {
                    return redirect()->to($request->url() . '?' . http_build_query($last));
                } elseif ($saved = UserPreference::read($user, $route)) {
                    return redirect()->to($request->url() . '?' . http_build_query($saved));
                }
            }
        } catch (\Throwable $e) {
            report($e); // Preferences must never block the page.
        }

        return $next($request);
    }
}
