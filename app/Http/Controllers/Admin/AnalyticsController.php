<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\InvoiceDisparity;
use App\Models\Lead;
use App\Models\PageView;
use App\Models\Setting;
use App\Models\VisitorSession;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AnalyticsController extends Controller
{
    /** Resolve the reporting window from ?range=7|30|90|365 or ?from=&to=. */
    private function period(Request $request): array
    {
        if ($request->filled('from') && $request->filled('to')) {
            $from = Carbon::parse($request->from)->startOfDay();
            $to   = Carbon::parse($request->to)->endOfDay();
        } else {
            $days = in_array((int) $request->range, [1, 7, 30, 90, 365], true) ? (int) $request->range : 30;
            $to   = now()->endOfDay();
            $from = now()->subDays($days - 1)->startOfDay();
        }
        $len = $from->diffInDays($to) + 1;
        return [$from, $to, $from->copy()->subDays((int) ceil($len)), $from->copy()->subSecond()];
    }

    private function summary(Carbon $from, Carbon $to): array
    {
        $row = VisitorSession::between($from, $to)->selectRaw('
            COUNT(*) as sessions,
            COUNT(DISTINCT visitor_key) as visitors,
            SUM(is_new_visitor) as new_visitors,
            COALESCE(SUM(page_views),0) as page_views,
            SUM(CASE WHEN page_views = 1 THEN 1 ELSE 0 END) as bounces,
            AVG(TIMESTAMPDIFF(SECOND, started_at, last_activity_at)) as avg_duration,
            SUM(CASE WHEN lead_id IS NOT NULL OR booking_id IS NOT NULL THEN 1 ELSE 0 END) as conversions
        ')->first();

        $sessions = (int) $row->sessions;
        return [
            'sessions'      => $sessions,
            'visitors'      => (int) $row->visitors,
            'new_visitors'  => (int) $row->new_visitors,
            'returning'     => max(0, (int) $row->visitors - (int) $row->new_visitors),
            'page_views'    => (int) $row->page_views,
            'pages_per'     => $sessions ? round($row->page_views / $sessions, 1) : 0,
            'bounce_rate'   => $sessions ? round($row->bounces / $sessions * 100, 1) : 0,
            'avg_duration'  => (int) round((float) $row->avg_duration),
            'conversions'   => (int) $row->conversions,
            'conv_rate'     => $sessions ? round($row->conversions / $sessions * 100, 2) : 0,
            'leads'         => Lead::visibleTo(auth()->user())->whereBetween('created_at', [$from, $to])->count(),
        ];
    }

    public function index(Request $request)
    {
        [$from, $to, $prevFrom, $prevTo] = $this->period($request);

        $current  = $this->summary($from, $to);
        $previous = $this->summary($prevFrom, $prevTo);

        // Daily trend (gap-filled)
        $daily = VisitorSession::between($from, $to)
            ->selectRaw('DATE(started_at) as d, COUNT(*) as sessions, COUNT(DISTINCT visitor_key) as visitors, SUM(page_views) as views,
                SUM(CASE WHEN lead_id IS NOT NULL OR booking_id IS NOT NULL THEN 1 ELSE 0 END) as conversions,
                SUM(CASE WHEN page_views = 1 THEN 1 ELSE 0 END) as bounces,
                AVG(TIMESTAMPDIFF(SECOND, started_at, last_activity_at)) as duration')
            ->groupBy('d')->get()->keyBy('d');
        $leadDaily = Lead::visibleTo(auth()->user())->whereBetween('created_at', [$from, $to])
            ->selectRaw('DATE(created_at) as d, COUNT(*) as c')->groupBy('d')->pluck('c', 'd');
        $trend = ['labels' => [], 'sessions' => [], 'visitors' => [], 'views' => [], 'leads' => [], 'conversions' => [], 'bounce' => [], 'duration' => [], 'pages_per' => []];
        foreach (CarbonPeriod::create($from->copy()->startOfDay(), $to->copy()->startOfDay()) as $day) {
            $k = $day->toDateString();
            $trend['labels'][]   = $day->format('d M');
            $trend['sessions'][] = (int) ($daily[$k]->sessions ?? 0);
            $trend['visitors'][] = (int) ($daily[$k]->visitors ?? 0);
            $trend['views'][]    = (int) ($daily[$k]->views ?? 0);
            $trend['leads'][]    = (int) ($leadDaily[$k] ?? 0);
            $row = $daily[$k] ?? null;
            $trend['conversions'][] = (int) ($row->conversions ?? 0);
            $trend['bounce'][]      = $row && $row->sessions ? round($row->bounces / $row->sessions * 100, 1) : 0;
            $trend['duration'][]    = (int) round((float) ($row->duration ?? 0));
            $trend['pages_per'][]   = $row && $row->sessions ? round($row->views / $row->sessions, 1) : 0;
        }

        // Sessions per day split by source (stacked bars)
        $srcDaily = VisitorSession::between($from, $to)
            ->selectRaw('DATE(started_at) as d, source, COUNT(*) as c')
            ->groupBy('d', 'source')->get()->groupBy('source');
        $sourceTrend = [];
        foreach (array_keys(VisitorSession::SOURCES) as $src) {
            if (!isset($srcDaily[$src])) continue;
            $byDay = $srcDaily[$src]->pluck('c', 'd');
            $sourceTrend[$src] = [];
            foreach (CarbonPeriod::create($from->copy()->startOfDay(), $to->copy()->startOfDay()) as $day) {
                $sourceTrend[$src][] = (int) ($byDay[$day->toDateString()] ?? 0);
            }
        }

        // When do people visit? (hour of day, weekday)
        $hourRows = VisitorSession::between($from, $to)->selectRaw('HOUR(started_at) as h, COUNT(*) as c')->groupBy('h')->pluck('c', 'h');
        $hourly = array_map(fn ($h) => (int) ($hourRows[$h] ?? 0), range(0, 23));
        $dowRows = VisitorSession::between($from, $to)->selectRaw('WEEKDAY(started_at) as w, COUNT(*) as c')->groupBy('w')->pluck('c', 'w');
        $weekday = array_map(fn ($w) => (int) ($dowRows[$w] ?? 0), range(0, 6));

        $bySource = VisitorSession::between($from, $to)
            ->selectRaw('source, COUNT(*) as sessions, SUM(CASE WHEN lead_id IS NOT NULL OR booking_id IS NOT NULL THEN 1 ELSE 0 END) as conversions, SUM(CASE WHEN page_views=1 THEN 1 ELSE 0 END) as bounces')
            ->groupBy('source')->orderByDesc('sessions')->get();

        $devices = VisitorSession::between($from, $to)->selectRaw('device_type, COUNT(*) as c')->groupBy('device_type')->orderByDesc('c')->pluck('c', 'device_type');
        $browsers = VisitorSession::between($from, $to)->selectRaw('browser, COUNT(*) as c')->groupBy('browser')->orderByDesc('c')->limit(6)->pluck('c', 'browser');

        $topPages = PageView::whereBetween('viewed_at', [$from, $to])
            ->selectRaw('path, COUNT(*) as views, COUNT(DISTINCT visitor_session_id) as sessions, AVG(seconds_on_page) as avg_time')
            ->groupBy('path')->orderByDesc('views')->limit(15)->get();

        $landingPages = VisitorSession::between($from, $to)
            ->selectRaw('landing_page, COUNT(*) as sessions, SUM(CASE WHEN page_views=1 THEN 1 ELSE 0 END) as bounces, SUM(CASE WHEN lead_id IS NOT NULL OR booking_id IS NOT NULL THEN 1 ELSE 0 END) as conversions')
            ->groupBy('landing_page')->orderByDesc('sessions')->limit(10)->get();

        $referrers = VisitorSession::between($from, $to)->whereNotNull('referrer_host')
            ->selectRaw('referrer_host, source, COUNT(*) as sessions')
            ->groupBy('referrer_host', 'source')->orderByDesc('sessions')->limit(10)->get();

        $campaigns = VisitorSession::between($from, $to)->where(fn ($q) => $q->whereNotNull('utm_campaign')->orWhereNotNull('utm_source'))
            ->selectRaw('utm_source, utm_medium, utm_campaign, COUNT(*) as sessions, SUM(CASE WHEN lead_id IS NOT NULL OR booking_id IS NOT NULL THEN 1 ELSE 0 END) as conversions')
            ->groupBy('utm_source', 'utm_medium', 'utm_campaign')->orderByDesc('sessions')->limit(10)->get();

        $live = VisitorSession::where('last_activity_at', '>=', now()->subMinutes(5))->count();

        $leadsBySource = Lead::visibleTo(auth()->user())->whereBetween('created_at', [$from, $to])
            ->selectRaw('source, COUNT(*) as c')->groupBy('source')->orderByDesc('c')->pluck('c', 'source');

        return view('admin.analytics.index', compact(
            'from', 'to', 'current', 'previous', 'trend', 'bySource', 'devices', 'browsers',
            'topPages', 'landingPages', 'referrers', 'campaigns', 'live', 'leadsBySource',
            'sourceTrend', 'hourly', 'weekday'
        ));
    }

    public function sessions(Request $request)
    {
        [$from, $to] = $this->period($request);

        $sessions = VisitorSession::between($from, $to)
            ->with('lead:id,reference,contact_name')
            ->when($request->source, fn ($q, $v) => $q->where('source', $v))
            ->when($request->device, fn ($q, $v) => $q->where('device_type', $v))
            ->when($request->converted, fn ($q) => $q->where(fn ($q) => $q->whereNotNull('lead_id')->orWhereNotNull('booking_id')))
            ->when($request->visitor, fn ($q, $v) => $q->where('visitor_key', $v))
            ->when($request->query('path'), fn ($q, $v) => $q->whereHas('pageViews', fn ($q) => $q->where('path', $v)))
            ->when($request->search, fn ($q, $s) => $q->where(fn ($q) => $q
                ->where('landing_page', 'like', "%$s%")->orWhere('referrer_host', 'like', "%$s%")
                ->orWhere('utm_campaign', 'like', "%$s%")->orWhere('ip_address', 'like', "%$s%")))
            ->latest('started_at')
            ->paginate(30)->withQueryString();

        return view('admin.analytics.sessions', compact('sessions', 'from', 'to'));
    }

    public function showSession(VisitorSession $session)
    {
        $session->load(['pageViews', 'lead', 'booking']);
        $history = VisitorSession::where('visitor_key', $session->visitor_key)
            ->where('id', '!=', $session->id)->latest('started_at')->limit(20)->get();

        return view('admin.analytics.session-show', compact('session', 'history'));
    }

    public function leads(Request $request)
    {
        [$from, $to] = $this->period($request);
        $currency = Setting::get('currency_symbol', '$');

        $created = Lead::visibleTo(auth()->user())->whereBetween('leads.created_at', [$from, $to]);

        $funnel = [];
        $total = (clone $created)->count();
        // A lead "reached" a stage if it is currently at that stage or beyond (lost leads count only for stages they passed).
        $stageOrder = \App\Models\LeadStatus::book()->pipeline(); // the open statuses in Settings order, then Confirmed
        $reachedViaLog = DB::table('lead_activities')
            ->join('leads', 'leads.id', '=', 'lead_activities.lead_id')
            ->whereBetween('leads.created_at', [$from, $to])->whereNull('leads.deleted_at')
            ->when(!auth()->user()->hasPermission('leads', 'view_all'), fn ($q) => $q->where(fn ($q) => $q->where('leads.assigned_to', auth()->id())->orWhereNull('leads.assigned_to')))
            ->where('lead_activities.type', 'status')
            ->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(lead_activities.meta, '$.to')) as stage, COUNT(DISTINCT leads.id) as c")
            ->groupBy('stage')->pluck('c', 'stage');
        foreach ($stageOrder as $i => $stage) {
            $beyond = array_slice($stageOrder, $i);
            $funnel[$stage] = $i === 0 ? $total : max(
                (clone $created)->whereIn('status', $beyond)->count(),
                (int) ($reachedViaLog[$stage] ?? 0)
            );
        }

        $closed = (clone $created)->whereIn('status', ['won', 'lost']);
        $won    = (clone $created)->where('status', 'won');

        $stats = [
            'total'        => $total,
            'open'         => (clone $created)->open()->count(),
            'won'          => (clone $won)->count(),
            'lost'         => (clone $created)->where('status', 'lost')->count(),
            'won_value'    => (clone $won)->sum('estimated_value'),
            'pipeline'     => (clone $created)->open()->sum('estimated_value'),
            'win_rate'     => ($c = (clone $closed)->count()) ? round((clone $won)->count() / $c * 100, 1) : null,
            'avg_days'     => round((float) (clone $closed)->selectRaw('AVG(TIMESTAMPDIFF(HOUR, created_at, closed_at))/24 as d')->value('d'), 1),
            'avg_deal'     => round((float) (clone $won)->avg('estimated_value'), 2),
        ];

        $groupStats = fn (string $col) => (clone $created)
            ->selectRaw("$col as k, COUNT(*) as total, SUM(status='won') as won, SUM(status='lost') as lost, SUM(CASE WHEN status='won' THEN estimated_value ELSE 0 END) as won_value")
            ->groupBy($col)->orderByDesc('total')->get();

        $bySource  = $groupStats('source');
        $byOrgType = $groupStats('organization_type');
        // Enquiry type: a lead that asks for several things (rooms + a hall) counts under each of them.
        $byType = collect();
        (clone $created)->get(['id', 'enquiry_type', 'enquiry_types', 'status', 'estimated_value'])->each(function ($l) use ($byType) {
            foreach ($l->enquiryKeys() ?: [null] as $k) {
                $row = $byType->get($k) ?? (object) ['k' => $k, 'total' => 0, 'won' => 0, 'lost' => 0, 'won_value' => 0];
                $row->total++;
                $row->won += $l->status === 'won' ? 1 : 0;
                $row->lost += $l->status === 'lost' ? 1 : 0;
                $row->won_value += $l->status === 'won' ? (float) $l->estimated_value : 0;
                $byType->put($k, $row);
            }
        });
        $byType = $byType->sortByDesc('total')->values();

        $lostReasons = (clone $created)->where('status', 'lost')
            ->selectRaw('lost_reason, COUNT(*) as c')->groupBy('lost_reason')->orderByDesc('c')->pluck('c', 'lost_reason');

        $byStaff = (clone $created)->leftJoin('users', 'users.id', '=', 'leads.assigned_to')
            ->selectRaw("COALESCE(users.name, 'Unassigned') as name, COUNT(*) as total, SUM(leads.status='won') as won, SUM(" . \App\Models\LeadStatus::book()->openSql('leads.status') . ") as open, SUM(CASE WHEN leads.status='won' THEN leads.estimated_value ELSE 0 END) as won_value")
            ->groupBy('name')->orderByDesc('total')->get();

        // Website leads by traffic channel
        $webChannels = (clone $created)->join('visitor_sessions', 'visitor_sessions.id', '=', 'leads.visitor_session_id')
            ->selectRaw("visitor_sessions.source as k, COUNT(*) as total, SUM(leads.status='won') as won")
            ->groupBy('k')->orderByDesc('total')->get();

        // Leads received over time, split by current outcome (day buckets ≤ 45 days, else weeks)
        $byWeek = $from->diffInDays($to) > 45;
        $bucketSql = $byWeek ? "DATE_FORMAT(DATE_SUB(DATE(leads.created_at), INTERVAL WEEKDAY(leads.created_at) DAY), '%Y-%m-%d')" : 'DATE(leads.created_at)';
        $rows = (clone $created)->selectRaw("$bucketSql as b, SUM(status='won') as won, SUM(status='lost') as lost, SUM(" . \App\Models\LeadStatus::book()->openSql() . ") as open")
            ->groupBy('b')->get()->keyBy('b');
        $leadTrend = ['labels' => [], 'won' => [], 'lost' => [], 'open' => [], 'unit' => $byWeek ? 'week' : 'day'];
        $cursor = $byWeek ? $from->copy()->startOfWeek() : $from->copy()->startOfDay();
        while ($cursor <= $to) {
            $k = $cursor->toDateString();
            $leadTrend['labels'][] = $byWeek ? 'w/c ' . $cursor->format('d M') : $cursor->format('d M');
            foreach (['won', 'lost', 'open'] as $f) {
                $leadTrend[$f][] = (int) ($rows[$k]->$f ?? 0);
            }
            $byWeek ? $cursor->addWeek() : $cursor->addDay();
        }

        // Won revenue by month (last 12 months, by close date)
        $wonMonthly = Lead::visibleTo(auth()->user())->where('status', 'won')->where('closed_at', '>=', now()->subMonths(11)->startOfMonth())
            ->selectRaw("DATE_FORMAT(closed_at, '%Y-%m') as m, SUM(estimated_value) as v, COUNT(*) as c")
            ->groupBy('m')->get()->keyBy('m');
        $revenue = ['labels' => [], 'value' => [], 'count' => []];
        for ($i = 11; $i >= 0; $i--) {
            $m = now()->subMonths($i);
            $revenue['labels'][] = $m->format('M y');
            $revenue['value'][]  = (float) ($wonMonthly[$m->format('Y-m')]->v ?? 0);
            $revenue['count'][]  = (int) ($wonMonthly[$m->format('Y-m')]->c ?? 0);
        }

        // Proforma vs invoice, for super admins. Rejected invoices no longer count as money billed.
        $disparities = null;
        if (auth()->user()->isSuperAdmin()) {
            $kept = fn () => InvoiceDisparity::where('status', '!=', 'rejected');
            $disparities = [
                'open'   => InvoiceDisparity::where('status', 'open')->count(),
                'over'   => (float) $kept()->where('difference', '>', 0)->sum('difference'),
                'under'  => abs((float) $kept()->where('difference', '<', 0)->sum('difference')),
                'latest' => InvoiceDisparity::with(['lead', 'handler:id,name'])->orderByRaw("status = 'open' desc")->latest('id')->limit(25)->get(),
                'chart'  => $kept()->with('lead')->latest('id')->limit(12)->get()->reverse()->values(),
            ];
        }

        return view('admin.analytics.leads', compact('leadTrend', 'revenue',
            'from', 'to', 'currency', 'funnel', 'stats', 'bySource', 'byOrgType', 'byType', 'lostReasons', 'byStaff', 'webChannels', 'disparities'
        ));
    }
}
