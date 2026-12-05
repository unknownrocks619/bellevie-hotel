<?php

namespace App\Http\Middleware;

use App\Services\HistoryRecorder;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Records every admin write action (and a few GET actions like exports) in History. */
class RecordHistory
{
    public function __construct(private HistoryRecorder $recorder) {}

    public function handle(Request $request, Closure $next): Response
    {
        $route = (string) optional($request->route())->getName();
        $record = !$request->isMethod('GET') && !$request->isMethod('HEAD')
            || in_array($route, HistoryRecorder::RECORDED_GET_ROUTES, true);

        if (!$record) {
            return $next($request);
        }

        $this->recorder->start();
        $response = $next($request);
        $this->recorder->finish($request, $response);

        return $response;
    }
}
