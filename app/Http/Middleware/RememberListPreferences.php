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
 */
class RememberListPreferences
{
    /** Query keys never remembered. */
    private const IGNORED = ['page', 'reset', 'restore', 'search', 'q', '_token'];

    /** List pages not named *.index that should also remember their filters. */
    private const EXTRA_ROUTES = ['admin.analytics.sessions', 'admin.analytics.leads', 'admin.bookings.calendar'];

    /** Extra query keys not remembered on one page (e.g. the month being looked at). */
    private const IGNORED_ON = ['admin.bookings.calendar' => ['m'], 'admin.documents.index' => ['deleted']];

    /** List pages that should not remember (their filters are links to one record). */
    private const EXCLUDED_ROUTES = ['admin.history.index'];

    public function handle(Request $request, Closure $next): Response
    {
        $route = (string) optional($request->route())->getName();
        $user = $request->user();

        if (!$user || !$request->isMethod('GET') || $request->ajax() || $request->expectsJson()
            || in_array($route, self::EXCLUDED_ROUTES, true)
            || !(str_starts_with($route, 'admin.') && (str_ends_with($route, '.index') || in_array($route, self::EXTRA_ROUTES, true)))) {
            return $next($request);
        }

        try {
            if ($request->boolean('reset')) {
                UserPreference::forget($user, $route);
                return redirect()->to($request->url());
            }

            if ($request->has('restore')) {
                $saved = UserPreference::read($user, $route);
                $rest = collect($request->query())->except('restore')->all();
                $target = $saved && !$rest ? $saved : $rest;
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
