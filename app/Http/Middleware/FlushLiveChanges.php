<?php

namespace App\Http\Middleware;

use App\Services\Sheet\ChangeFeed;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Daily Sheet live updates: whatever a request changed on the sheet and no transaction wrote to the change log yet is written before the
 * response leaves, so the person's own tab and everyone else's polls see it at once (see ChangeFeed).
 */
class FlushLiveChanges
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        ChangeFeed::flush();

        return $response;
    }
}
