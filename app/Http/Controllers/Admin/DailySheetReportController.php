<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\Sheet\DailySheetReport;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\MessageBag;

/**
 * Analytics → Daily Sheet report. The page opens with the filters only; a report is made when they are submitted (?run=1).
 * The route is not named ".index" on purpose: filters are not remembered, so the page always opens empty.
 */
class DailySheetReportController extends Controller
{
    public const PER_PAGE = 100;

    public function __invoke(Request $request, DailySheetReport $report)
    {
        $f = $report->filters($request);
        $run = $request->boolean('run');
        $problems = $run ? $report->problems($f) : new MessageBag();
        $rows = $totals = $insights = null;

        if ($run && $problems->isEmpty()) {
            $all = $report->rows($f);
            $totals = $report->totals($all);
            $insights = $f['insights'] ? $report->insights($all, $f) : null;
            $page = min(max(1, (int) $request->query('page', 1)), max(1, (int) ceil($all->count() / self::PER_PAGE)));
            $rows = new LengthAwarePaginator($all->forPage($page, self::PER_PAGE)->values(), $all->count(), self::PER_PAGE, $page, [
                'path'  => route('admin.analytics.daily-sheet'),
                'query' => collect($request->query())->except('page')->all(),
            ]);
        }

        return view('admin.analytics.daily-sheet', [
            'f'        => $f,
            'problems' => $problems,
            'rows'     => $rows,
            'totals'   => $totals,
            'insights' => $insights,
            'options'  => $report->options(),
            'currency' => Setting::get('currency_symbol', '$'),
        ]);
    }

    /** The same filters as the page, every listed stay, as a spreadsheet. */
    public function csv(Request $request, DailySheetReport $report)
    {
        $f = $report->filters($request);
        if (!$request->boolean('run') || $report->problems($f)->isNotEmpty()) {
            return redirect()->route('admin.analytics.daily-sheet', $request->query());
        }
        $lines = $report->csvLines($report->rows($f));

        return response()->streamDownload(function () use ($lines) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel opens accents correctly
            foreach ($lines as $line) {
                fputcsv($out, $line);
            }
            fclose($out);
        }, "daily-sheet-report-{$f['from']}-to-{$f['to']}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
