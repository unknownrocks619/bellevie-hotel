<?php
namespace App\Http\Middleware;

use App\Services\VisitorTracker;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Records public page views for Admin → Analytics.
 * Only successful, full-page GET requests from humans are counted; admin pages,
 * AJAX calls, assets and bots are ignored. Tracking errors never break the page.
 */
class TrackVisit
{
    private const SKIP_PREFIXES = ['admin', 'api', 'storage', 'up', 'build', 'vendor', '_debugbar', 'livewire', 'sanctum'];

    public function __construct(private VisitorTracker $tracker) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($this->shouldTrack($request, $response)) {
            try {
                $this->tracker->track($request);
            } catch (\Throwable $e) {
                Log::warning('Visit tracking failed: ' . $e->getMessage());
            }
        }

        return $response;
    }

    private function shouldTrack(Request $request, Response $response): bool
    {
        if (!$request->isMethod('GET') || $request->ajax() || $request->expectsJson() || $request->prefetch()) {
            return false;
        }
        if ($response->getStatusCode() !== 200) {
            return false;
        }
        if (!str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
            return false;
        }
        $first = explode('/', trim($request->path(), '/'))[0];
        if (in_array($first, self::SKIP_PREFIXES, true)) {
            return false;
        }
        if ($request->headers->get('DNT') === '1' && \App\Models\Setting::get('analytics_respect_dnt', '0') === '1') {
            return false;
        }
        if (\App\Models\Setting::get('analytics_enabled', '1') !== '1') {
            return false;
        }
        // Don't count logged-in staff browsing the site
        if (auth()->check() && auth()->user()->isAdmin()) {
            return false;
        }
        return !$this->tracker->isBot($request->userAgent());
    }
}
