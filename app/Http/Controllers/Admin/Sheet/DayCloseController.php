<?php

namespace App\Http\Controllers\Admin\Sheet;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\Sheet\DayClose;
use App\Services\Sheet\DayCloser;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Day Close (night audit): the list, insights, one closed day, and the actions on it (permission module sheet_audit). */
class DayCloseController extends Controller
{
    public const PER_PAGE = 31;

    public function __construct(private DayCloser $closer)
    {
    }

    // ------------------------------------------------------------------ list

    public function index(Request $request)
    {
        $f = [
            'from'   => $this->date($request->query('from')),
            'to'     => $this->date($request->query('to')),
            'status' => in_array($request->query('status'), ['closed', 'reopened'], true) ? $request->query('status') : '',
            'method' => array_key_exists((string) $request->query('method'), DayClose::METHODS) ? $request->query('method') : '',
            'issues' => $request->query('issues') === '1' ? '1' : '',
        ];
        $q = DayClose::query()->with(['closer', 'reviewer'])
            ->when($f['from'], fn ($w) => $w->whereDate('business_date', '>=', $f['from']))
            ->when($f['to'], fn ($w) => $w->whereDate('business_date', '<=', $f['to']))
            ->when($f['status'], fn ($w) => $w->where('status', $f['status']))
            ->when($f['method'], fn ($w) => $w->where('method', $f['method']))
            ->when($f['issues'], fn ($w) => $w->where('issues', '>', 0));

        $closes = $q->orderByDesc('business_date')->paginate(self::PER_PAGE)->withQueryString();
        $latest = DayClose::orderByDesc('business_date')->first();

        // the last two weeks as a strip: closed, reopened, or still open
        $today = $this->closer->today();
        $due = $this->closer->dueDate();
        $existing = DayClose::whereDate('business_date', '>=', $today->copy()->subDays(13))->get()->keyBy(fn ($c) => $c->business_date->toDateString());
        $firstClose = DayClose::min('business_date');   // days before the very first close are not "missed", the audit had not started
        $strip = [];
        for ($i = 13; $i >= 0; $i--) {
            $d = $today->copy()->subDays($i);
            $c = $existing->get($d->toDateString());
            $strip[] = ['date' => $d, 'close' => $c, 'state' => $c ? ($c->isReopened() ? 'reopened' : ($c->issues ? 'issues' : 'closed')) : ($d->gt($due) || !$firstClose || $d->lte(Carbon::parse($firstClose)) ? 'open' : 'missing')];
        }

        return view('admin.sheet.audit.index', [
            'closes' => $closes, 'latest' => $latest, 'f' => $f, 'strip' => $strip, 'schedule' => $this->scheduleInfo(), 'today' => $today,
            'dueDate' => $due, 'currency' => Setting::get('currency_symbol', '$'), 'timezones' => timezone_identifiers_list(),
            'canCreate' => auth()->user()->canRoute('admin.sheet-audit.store'), 'canSchedule' => auth()->user()->canRoute('admin.sheet-audit.schedule'),
            'canInsights' => auth()->user()->canRoute('admin.sheet-audit.insights'), 'canExport' => auth()->user()->canRoute('admin.sheet-audit.export'),
        ]);
    }

    private function scheduleInfo(): array
    {
        return [
            'enabled' => DayCloser::enabled(), 'time' => DayCloser::time(), 'timezone' => DayCloser::timezone(),
            'next' => $this->closer->nextRun(), 'now' => DayCloser::clock(),
            'last_run' => Setting::get('sheet_eod_last_run_at', ''), 'error' => Setting::get('sheet_eod_error', ''),
        ];
    }

    // ------------------------------------------------------------------ insights

    public function insights(Request $request)
    {
        $range = (string) $request->query('range', '30');
        $today = $this->closer->today();
        [$from, $to] = match (true) {
            $range === 'month' => [$today->copy()->startOfMonth(), $today->copy()],
            $range === 'last-month' => [$today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth()->startOfDay()],
            in_array($range, ['7', '30', '90', '365'], true) => [$today->copy()->subDays((int) $range - 1), $today->copy()],
            $range === 'custom' && $this->date($request->query('from')) && $this->date($request->query('to')) => [$this->date($request->query('from')), $this->date($request->query('to'))],
            default => [$today->copy()->subDays(29), $today->copy()],
        };
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }
        $closes = DayClose::whereDate('business_date', '>=', $from)->whereDate('business_date', '<=', $to)->orderBy('business_date')->get();

        return view('admin.sheet.audit.insights', [
            'closes' => $closes, 'from' => $from, 'to' => $to, 'range' => $range, 'data' => $this->aggregate($closes),
            'currency' => Setting::get('currency_symbol', '$'), 'canExport' => auth()->user()->canRoute('admin.sheet-audit.export'),
        ]);
    }

    /** Totals, averages and series over a set of closes. */
    private function aggregate($closes): array
    {
        $n = $closes->count();
        $sold = (int) $closes->sum('rooms_occupied');
        $avail = (int) $closes->sum('rooms_total');
        $room = (float) $closes->sum('room_revenue');
        $billed = (float) $closes->sum('billed');
        $collected = (float) $closes->sum('collected');

        $methods = [];
        $buildings = [];
        foreach ($closes as $c) {
            foreach ($c->payments_by_method ?? [] as $m => $v) {
                $methods[$m] = ($methods[$m] ?? 0) + (float) $v;
            }
            foreach ($c->by_building ?? [] as $b) {
                $k = $b['name'];
                $buildings[$k] ??= ['name' => $k, 'sold' => 0, 'avail' => 0, 'revenue' => 0.0, 'collected' => 0.0];
                $buildings[$k]['sold'] += $b['occupied'];
                $buildings[$k]['avail'] += $b['rooms'];
                $buildings[$k]['revenue'] += $b['room_revenue'] + $b['extras'];
                $buildings[$k]['collected'] += $b['collected'];
            }
        }
        arsort($methods);

        $weekdays = [];
        foreach ($closes as $c) {
            $w = (int) $c->business_date->dayOfWeekIso; // 1 = Monday
            $weekdays[$w] ??= ['n' => 0, 'sold' => 0, 'avail' => 0, 'billed' => 0.0];
            $weekdays[$w]['n']++;
            $weekdays[$w]['sold'] += $c->rooms_occupied;
            $weekdays[$w]['avail'] += $c->rooms_total;
            $weekdays[$w]['billed'] += (float) $c->billed;
        }

        $first = $closes->first();
        $last = $closes->last();

        return [
            'days' => $n,
            'occupancy' => $avail ? round($sold / $avail * 100, 1) : 0,
            'adr' => $sold ? round($room / $sold, 2) : 0,
            'revpar' => $avail ? round($room / $avail, 2) : 0,
            'billed' => round($billed, 2), 'collected' => round($collected, 2),
            'collection_rate' => $billed > 0 ? round($collected / $billed * 100, 1) : 0,
            'avg_billed' => $n ? round($billed / $n, 2) : 0,
            'room_revenue' => round($room, 2), 'resto' => round((float) $closes->sum('resto'), 2), 'laundry' => round((float) $closes->sum('laundry'), 2), 'other' => round((float) $closes->sum('other'), 2),
            'closing_now' => $last ? (float) $last->closing_due : 0, 'closing_change' => $first && $last ? round((float) $last->closing_due - (float) $first->opening_due, 2) : 0,
            'no_shows' => (int) $closes->sum('no_shows'), 'arrivals' => (int) $closes->sum('arrivals'), 'departures' => (int) $closes->sum('departures'),
            'with_issues' => $closes->where('issues', '>', 0)->count(),
            'with_difference' => $closes->filter(fn ($c) => $c->hasDifference())->count(),
            'auto' => $closes->whereIn('method', ['auto', 'catchup'])->count(), 'manual' => $closes->where('method', 'manual')->count(),
            'reviewed' => $closes->whereNotNull('reviewed_at')->count(),
            'methods' => $methods,
            'buildings' => collect($buildings)->map(fn ($b) => $b + ['pct' => $b['avail'] ? round($b['sold'] / $b['avail'] * 100, 1) : 0])->sortBy('name')->values()->all(),
            'weekdays' => collect(range(1, 7))->map(fn ($w) => [
                'label' => ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'][$w - 1], 'n' => $weekdays[$w]['n'] ?? 0,
                'pct' => !empty($weekdays[$w]) && $weekdays[$w]['avail'] ? round($weekdays[$w]['sold'] / $weekdays[$w]['avail'] * 100, 1) : 0,
                'billed' => !empty($weekdays[$w]) ? round($weekdays[$w]['billed'] / $weekdays[$w]['n'], 2) : 0,
            ])->all(),
            'best' => $closes->sortByDesc('billed')->take(3)->values(),
            'busiest' => $closes->sortByDesc(fn ($c) => $c->occupancyPct())->take(3)->values(),
        ];
    }

    // ------------------------------------------------------------------ one day

    public function show(DayClose $close)
    {
        $close->load(['closer', 'reviewer', 'reopener', 'lines']);
        $user = auth()->user();
        // floor of each room and the building list, for the guests filters (the lines keep the room and building ids)
        $floors = \App\Models\Sheet\Room::with('floor')->whereIn('id', $close->lines->pluck('room_id')->filter()->unique())->get()
            ->mapWithKeys(fn ($r) => [$r->id => $r->floor ? ['number' => (int) $r->floor->number, 'name' => $r->floor->heading()] : null])->filter();
        $buildings = \App\Models\Sheet\Building::whereIn('id', $close->lines->pluck('building_id')->filter()->unique())->orderBy('name')->get()->mapWithKeys(fn ($b) => [$b->id => $b->tabLabel()]);

        // The lines keep the company's name, not its id, so a name is linked to its statement only when exactly one company has it
        // (two companies with the same name, or one renamed or removed since, stay plain text rather than guessing). Needs the statements permission.
        $companyIds = !$user->canRoute('admin.sheet.companies.show') ? collect()
            : \App\Models\Company::whereIn('name', $close->lines->pluck('company_name')->filter()->unique()->values())->get(['id', 'name'])
                ->groupBy(fn ($c) => mb_strtolower($c->name))->filter(fn ($g) => $g->count() === 1)->map(fn ($g) => $g->first()->id);

        return view('admin.sheet.audit.show', [
            'shiftDay' => $user->hasPermission('sheet_shifts', 'all') ? (app(\App\Services\Sheet\ShiftCloser::class)->days(1, $close->business_date)[0] ?? null) : null,
            'close' => $close, 'lines' => $close->lines, 'floors' => $floors, 'buildings' => $buildings, 'companyIds' => $companyIds, 'revisions' => $close->revisions()->get(),
            'prev' => DayClose::whereDate('business_date', '<', $close->business_date)->orderByDesc('business_date')->first(),
            'next' => DayClose::whereDate('business_date', '>', $close->business_date)->orderBy('business_date')->first(),
            'currency' => Setting::get('currency_symbol', '$'), 'methods' => \App\Models\Sheet\Payment::methods(),
            'can' => [
                'edit' => $user->canRoute('admin.sheet-audit.retake'), 'delete' => $user->canRoute('admin.sheet-audit.destroy'),
                'review' => $user->canRoute('admin.sheet-audit.review'), 'export' => $user->canRoute('admin.sheet-audit.export'),
                'sheet' => $user->canRoute('admin.sheet.index'),
            ],
        ]);
    }

    /** The close against the live data (loaded on demand: it recomputes the whole day). */
    public function compare(DayClose $close)
    {
        return view('admin.sheet.audit._compare', ['close' => $close, 'drift' => $this->closer->drift($close), 'currency' => Setting::get('currency_symbol', '$')]);
    }

    // ------------------------------------------------------------------ actions

    public function store(Request $request)
    {
        $data = $request->validate(['business_date' => ['required', 'date']]);
        try {
            $close = $this->closer->close(Carbon::parse($data['business_date']), $request->user(), 'manual');
        } catch (\DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.sheet-audit.show', $close)->with('success', $close->business_date->format('d M Y') . ' is closed.' . ($close->issues ? ' ' . $close->issues . ' check(s) to review.' : ' Everything checks out.'));
    }

    public function retake(Request $request, DayClose $close)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:250']]);
        $this->closer->retake($close, $request->user(), $data['reason']);

        return redirect()->route('admin.sheet-audit.show', $close)->with('success', 'The day was re-taken from the live data.');
    }

    public function reopen(Request $request, DayClose $close)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:250']]);
        $this->closer->reopen($close, $request->user(), $data['reason']);

        return redirect()->route('admin.sheet-audit.show', $close)->with('success', 'The day is open for correction. Re-take it when the data is right.');
    }

    public function review(Request $request, DayClose $close)
    {
        $this->closer->review($close, $request->user());

        return redirect()->route('admin.sheet-audit.show', $close)->with('success', 'Signed off.');
    }

    public function note(Request $request, DayClose $close)
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:2000']]);
        $this->closer->note($close, $request->user(), $data['note'] ?? null);

        return redirect()->route('admin.sheet-audit.show', $close)->with('success', 'Note saved.');
    }

    public function destroy(DayClose $close)
    {
        $date = $close->business_date->format('d M Y');
        $this->closer->delete($close);

        return redirect()->route('admin.sheet-audit.index')->with('success', "The close of {$date} was deleted.");
    }

    public function schedule(Request $request)
    {
        $data = $request->validate([
            'time'     => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'timezone' => ['required', Rule::in(timezone_identifiers_list())],
        ]);
        Setting::set('sheet_eod_enabled', $request->boolean('enabled') ? '1' : '0');
        Setting::set('sheet_eod_time', $data['time']);
        Setting::set('sheet_eod_timezone', $data['timezone']);
        Setting::set('sheet_eod_retry_after', '0');

        return redirect()->route('admin.sheet-audit.index')->with('success', $request->boolean('enabled')
            ? 'The day closes by itself every day at ' . $data['time'] . ' (' . $data['timezone'] . ').'
            : 'The automatic close is off. Days can still be closed by hand.');
    }

    // ------------------------------------------------------------------ export

    public function export(Request $request)
    {
        $money = fn ($v) => number_format((float) $v, 2, '.', '');
        if ($id = (int) $request->query('close')) {
            $close = DayClose::with('lines')->findOrFail($id);
            $rows = [['Room', 'Guest', 'Company', 'Status', 'Pax', 'Days', 'Rate', 'Room', 'Resto', 'Laundry', 'Other', 'Total', 'Paid', 'Due', 'Billed that day', 'Paid that day']];
            foreach ($close->lines as $l) {
                $rows[] = [$l->room_label, $l->guest_name, $l->company_name ?: 'INDIVIDUAL', $l->stateLabel(), $l->pax, $l->days, $money($l->rate), $money($l->room), $money($l->resto), $money($l->laundry), $money($l->other), $money($l->total), $money($l->paid), $money($l->due), $money($l->day_billed), $money($l->day_paid)];
            }
            $name = 'day-close-' . $close->business_date->toDateString();
        } else {
            $from = $this->date($request->query('from'));
            $to = $this->date($request->query('to'));
            $closes = DayClose::query()->when($from, fn ($w) => $w->whereDate('business_date', '>=', $from))->when($to, fn ($w) => $w->whereDate('business_date', '<=', $to))->orderBy('business_date')->get();
            $rows = [['Date', 'Status', 'Closed', 'Closed by', 'Rooms', 'Occupied', 'Occupancy %', 'Pax', 'Arrivals', 'Departures', 'Not arrived', 'Room revenue', 'Resto', 'Laundry', 'Other', 'Billed', 'Collected', 'Opening balance', 'Closing balance', 'Difference', 'Checks to review', 'Signed off']];
            foreach ($closes as $c) {
                $rows[] = [$c->business_date->toDateString(), $c->status, $c->methodLabel(), $c->closedByLabel(), $c->rooms_total, $c->rooms_occupied, $c->occupancyPct(), $c->pax, $c->arrivals, $c->departures, $c->no_shows, $money($c->room_revenue), $money($c->resto), $money($c->laundry), $money($c->other), $money($c->billed), $money($c->collected), $money($c->opening_due), $money($c->closing_due), $money($c->difference), $c->issues, $c->reviewed_at ? $c->reviewed_at->format('Y-m-d H:i') : ''];
            }
            $name = 'day-closes';
        }

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($rows as $r) {
                fputcsv($out, $r);
            }
            fclose($out);
        }, $name . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function date($v): ?Carbon
    {
        try {
            return $v ? Carbon::parse((string) $v)->startOfDay() : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
