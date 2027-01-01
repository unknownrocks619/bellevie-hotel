<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Booking;
use App\Models\BookingAlert;
use App\Models\Company;
use App\Models\Document;
use App\Models\InvItem;
use App\Models\Invoice;
use App\Models\InvoiceDisparity;
use App\Models\InvPurchaseOrder;
use App\Models\Lead;
use App\Models\MailAccount;
use App\Models\Review;
use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\DayClose;
use App\Models\Sheet\Stay;
use App\Models\Sheet\SyncRun;
use App\Models\Sheet\SyncWarning;
use App\Models\User;
use App\Models\VisitorSession;
use App\Services\Inventory\LossWatch;
use App\Services\Sheet\CompanyStatements;
use App\Services\Sheet\DayCloser;
use App\Services\Sheet\SheetService;
use App\Support\Contact;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The figures and warnings of the admin dashboard. Every block is returned only when the user may open the section it
 * comes from (null otherwise), so the dashboard never shows more than the menus do. Read-only.
 */
class DashboardInsights
{
    public const PERIODS = ['today' => 'Today', '7' => '7 days', '30' => '30 days', 'month' => 'This month'];

    /** Where money comes from, in the fixed chart order. */
    public const MONEY_SOURCES = ['sheet' => 'Client Sheet', 'web' => 'Website bookings', 'lead' => 'Leads and events'];

    /** A balance older than this is overdue (same rule as Company Statements). */
    private const OVERDUE_DAYS = CompanyStatements::OVERDUE_DAYS;

    private ?Collection $owedCache = null;

    private ?int $reorderCache = null;

    /** Items at or below their reorder level (worked out once per page). */
    private function reorderCount(): int
    {
        return $this->reorderCache ??= InvItem::belowReorderCount();
    }

    public function __construct(private User $user) {}

    private function can(string $route): bool
    {
        return $this->user->canRoute($route);
    }

    // ------------------------------------------------------------------ period

    /** The chosen window and the one before it that it is compared with. */
    public function period(?string $key): array
    {
        $key = array_key_exists((string) $key, self::PERIODS) ? (string) $key : 'month';
        $to = today();

        if ($key === 'month') {
            $from = $to->copy()->startOfMonth();
            $prevFrom = $from->copy()->subMonthNoOverflow();
            $prevTo = $prevFrom->copy()->addDays($to->day - 1)->min($prevFrom->copy()->endOfMonth())->startOfDay();
            $vs = 'vs ' . $prevFrom->format('j') . '–' . $prevTo->format('j M');
        } else {
            $days = $key === 'today' ? 1 : (int) $key;
            $from = $to->copy()->subDays($days - 1);
            $prevTo = $from->copy()->subDay();
            $prevFrom = $prevTo->copy()->subDays($days - 1);
            $vs = $key === 'today' ? 'vs yesterday' : "vs previous {$days} days";
        }

        return [
            'key' => $key, 'from' => $from, 'to' => $to, 'prevFrom' => $prevFrom, 'prevTo' => $prevTo, 'vs' => $vs,
            'name' => ['today' => 'today', '7' => 'last 7 days', '30' => 'last 30 days', 'month' => 'this month'][$key],
        ];
    }

    /** Percentage change, or null when there is nothing to compare with. */
    public static function change(float $now, float $before): ?int
    {
        return abs($before) < 0.005 ? null : (int) round(($now - $before) / abs($before) * 100);
    }

    // ------------------------------------------------------------------ right now

    /** Daily-sheet occupancy and movements today, plus the website bookings' own movements. */
    public function rightNow(): ?array
    {
        $sheet = $this->user->hasPermission('sheet', 'kpi_rooms') ? $this->sheetToday() : null;
        $web = $this->can('admin.bookings.index') ? [
            'in_house'   => Booking::where('status', 'checked_in')->count(),
            'arriving'   => Booking::whereIn('status', ['pending', 'confirmed'])->whereDate('check_in', today())->count(),
            'leaving'    => Booking::where('status', 'checked_in')->whereDate('check_out', today())->count(),
        ] : null;

        return $sheet || $web ? ['sheet' => $sheet, 'web' => $web] : null;
    }

    private function sheetToday(): ?array
    {
        $buildings = Building::where('is_active', true)->with('rooms:id,building_id,status')->orderBy('name')->get();
        $totalRooms = $buildings->sum(fn ($b) => $b->rooms->count());
        if (!$totalRooms) {
            return null;
        }
        $today = today();
        // "Occupied" is the Daily Sheet's own rule (SheetService::occupancy): a room with a guest in it today, each room once. Same figure as the
        // sheet's top card, so the dashboard and the sheet never say different things.
        $sheet = app(SheetService::class);
        $roomIds = $buildings->flatMap(fn ($b) => $b->rooms->pluck('id'))->all();
        $stays = Stay::onSheet($today)->whereIn('room_id', $roomIds)->get();
        $now = $sheet->occupancyOnDay($stays, $today);

        $rows = $buildings->map(function (Building $b) use ($stays, $sheet, $today) {
            $blocked = $b->rooms->where('status', 'blocked')->count();
            $occupied = $sheet->occupancyOnDay($stays->whereIn('room_id', $b->rooms->pluck('id')->all()), $today)['rooms'];
            $lettable = max(0, $b->rooms->count() - $blocked);

            return ['name' => $b->code ?: $b->name, 'occupied' => $occupied, 'rooms' => $b->rooms->count(), 'lettable' => $lettable,
                'blocked' => $blocked, 'pct' => $lettable ? (int) min(100, round($occupied / $lettable * 100)) : 0];
        })->values();

        $lettable = $rows->sum('lettable');
        $occupied = $rows->sum('occupied');
        $pct = $lettable ? (int) min(100, round($occupied / $lettable * 100)) : 0;

        // The same figure a week ago, by the same rule on that day: rooms with a guest in them then.
        $then = $today->copy()->subDays(7);
        $before = $sheet->occupancyOnDay(Stay::onSheet($then)->whereIn('room_id', $roomIds)->get(), $then)['rooms'];

        return [
            'buildings'   => $rows,
            'occupied'    => $occupied,
            'rooms'       => $totalRooms,
            'blocked'     => $rows->sum('blocked'),
            'empty'       => max(0, $lettable - $occupied),
            'pct'         => $pct,
            'week_points' => $lettable && $before ? $pct - (int) min(100, round($before / $lettable * 100)) : null,
            'stays'       => $now['stays'],
            'pax'         => $now['pax'],
            'arrived'     => Stay::whereIn('status', ['in_house', 'checked_out'])->whereDate('arrival_date', $today)->count(),
            'to_arrive'   => Stay::where('status', 'reserved')->whereDate('arrival_date', $today)->count(),
            'left'        => Stay::where('status', 'checked_out')->whereDate('checked_out_on', $today)->count(),
            'to_leave'    => Stay::where('status', 'in_house')->whereDate('planned_departure', $today)->count(),
        ];
    }

    // ------------------------------------------------------------------ money

    public function money(array $p): ?array
    {
        if (!$this->can('admin.transactions.index')) {
            return null;
        }
        $chartFrom = $p['key'] === 'today' ? $p['to']->copy()->subDays(6) : $p['from'];
        $rows = $this->payments($p['prevFrom']->copy()->min($chartFrom), $p['to']);

        $in = fn (Carbon $a, Carbon $b) => $rows->filter(fn ($r) => $r->d >= $a->toDateString() && $r->d <= $b->toDateString());
        $current = $in($p['from'], $p['to']);
        $collected = round($current->sum('total'), 2);
        $collectedBefore = round($in($p['prevFrom'], $p['prevTo'])->sum('total'), 2);

        $days = [];
        $byDay = $rows->groupBy('d');
        for ($d = $chartFrom->copy(); $d->lte($p['to']); $d->addDay()) {
            $mine = $byDay->get($d->toDateString(), collect());
            $day = ['label' => $d->format('j M')];
            foreach (array_keys(self::MONEY_SOURCES) as $s) {
                $day[$s] = round($mine->where('source', $s)->sum('total'), 2);
            }
            $days[] = $day;
        }

        $billed = $this->billed($p['from'], $p['to']);
        $owed = $this->owed();
        $over = $owed->filter(fn ($r) => $r['bucket'] !== 'current' && $r['age'] > self::OVERDUE_DAYS);
        $buckets = [];
        foreach (CompanyStatements::BUCKETS as $k => $label) {
            $buckets[] = ['label' => $k === 'current' ? 'Still staying' : $label, 'amount' => round($owed->where('bucket', $k)->sum('due'), 2)];
        }

        return [
            'collected'      => $collected,
            'collected_delta' => self::change($collected, $collectedBefore),
            'billed'         => $billed,
            'billed_delta'   => self::change($billed, $this->billed($p['prevFrom'], $p['prevTo'])),
            'owed'           => round($owed->sum('due'), 2),
            'owed_staying'   => round($owed->where('bucket', 'current')->sum('due'), 2),
            'overdue'        => round($over->sum('due'), 2),
            'overdue_count'  => $over->count(),
            'days'           => $days,
            'by_source'      => collect(self::MONEY_SOURCES)->map(fn ($label, $k) => ['label' => $label, 'key' => $k, 'amount' => round($current->where('source', $k)->sum('total'), 2)])->values(),
            'by_method'      => $current->groupBy('method')->map(fn ($g, $m) => ['label' => Transactions::methodLabel($m), 'amount' => round($g->sum('total'), 2)])->sortByDesc('amount')->values(),
            'debtors'        => $this->debtors($owed),
            'ageing'         => $buckets,
        ];
    }

    /** Money received per day, source and method (every payment the Transactions menu lists). */
    private function payments(Carbon $from, Carbon $to): Collection
    {
        $base = app(Transactions::class)->base()->where('t.paid_on', '>=', $from->toDateString())->where('t.paid_on', '<=', $to->toDateString());

        return DB::query()->fromSub($base, 'x')
            ->selectRaw("DATE(x.paid_on) AS d, CASE WHEN x.kind = 'booking' THEN 'web' WHEN x.kind = 'lead' THEN 'lead' ELSE 'sheet' END AS source, x.method AS method, SUM(x.amount) AS total")
            ->groupByRaw('d, source, method')->get()
            ->map(function ($r) {
                $r->total = (float) $r->total;

                return $r;
            });
    }

    /**
     * What was sold in a window: daily-sheet nights and charges, website bookings by check-in date, and invoices raised
     * straight on a lead (no booking).
     */
    private function billed(Carbon $from, Carbon $to): float
    {
        $inc = Stay::inclusiveDays() ? 1 : 0;
        $f = $from->toDateString();
        $t = $to->toDateString();
        $before = $from->copy()->subDay()->toDateString();
        $days = 'GREATEST(0, DATEDIFF(LEAST(COALESCE(' . Stay::sqlLastDay() . ', ?), ?), arrival_date) + ?)'; // a guest who has left stops at their last night

        $rooms = (float) DB::table('cs_stays')->whereIn('status', ['in_house', 'checked_out'])->where('arrival_date', '<=', $t)
            ->where(fn ($q) => $q->whereNull('checked_out_on')->orWhere('checked_out_on', '>=', $before))
            ->selectRaw("COALESCE(SUM(({$days} - {$days}) * rate), 0) AS v", [$t, $t, $inc, $before, $before, $inc])->value('v');
        $charges = (float) DB::table('cs_charges as c')->join('cs_stays as s', 's.id', '=', 'c.stay_id')
            ->whereIn('s.status', ['in_house', 'checked_out'])->whereBetween('c.charged_on', [$f, $t])->sum('c.amount');
        $web = (float) Booking::whereIn('status', Booking::EARNING_STATUSES)->whereDate('check_in', '>=', $f)->whereDate('check_in', '<=', $t)->sum('total_amount');
        $leads = (float) $this->leadInvoices()->whereDate('issue_date', '>=', $f)->whereDate('issue_date', '<=', $t)->sum('total');

        return round($rooms + $charges + $web + $leads, 2);
    }

    /** Invoices raised on a lead that has no booking behind them (the others are counted through the booking). */
    private function leadInvoices()
    {
        return Invoice::whereNotNull('lead_id')->whereNull('booking_id')->whereDoesntHave('bookings');
    }

    /**
     * Every unpaid balance today: daily-sheet stays, website bookings and lead invoices.
     *
     * @return Collection<int, array{source: string, party: string, company_id: ?int, ref: int, due: float, age: int, bucket: string}>
     */
    private function owed(): Collection
    {
        return $this->owedCache ??= $this->owedSheet()->concat($this->owedBookings())->concat($this->owedLeads())->values();
    }

    private static function bucket(int $age): string
    {
        return match (true) { $age <= 30 => 'd30', $age <= 60 => 'd60', $age <= 90 => 'd90', default => 'd90p' };
    }

    private static function daysSince(Carbon|string|null $date): int
    {
        return $date ? max(0, (int) Carbon::parse($date)->startOfDay()->diffInDays(today())) : 0;
    }

    /** The same sum as Stay::figures(today)['due'], done in SQL so years of stays don't have to be loaded. */
    private function owedSheet(): Collection
    {
        $today = today()->toDateString();
        $inc = Stay::inclusiveDays() ? 1 : 0;
        $charges = DB::table('cs_charges')->where('charged_on', '<=', $today)->groupBy('stay_id')->selectRaw('stay_id, SUM(amount) AS total');
        $paid = DB::table('cs_payment_allocations as a')->join('cs_payments as p', 'p.id', '=', 'a.payment_id')
            ->where('p.paid_on', '<=', $today)->groupBy('a.stay_id')->selectRaw('a.stay_id, SUM(a.amount) AS total');

        $rows = DB::table('cs_stays as s')
            ->leftJoinSub($charges, 'ch', 'ch.stay_id', '=', 's.id')
            ->leftJoinSub($paid, 'pd', 'pd.stay_id', '=', 's.id')
            ->leftJoin('companies as co', 'co.id', '=', 's.company_id')
            ->whereIn('s.status', ['in_house', 'checked_out'])
            ->selectRaw('s.id, s.company_id, co.name AS company, s.guest_initials, s.guest_name, s.status, s.arrival_date, s.planned_departure, s.checked_out_on,
                ROUND(GREATEST(0, DATEDIFF(LEAST(COALESCE(' . Stay::sqlLastDay('s.checked_out_on', 's.arrival_date') . ', ?), ?), s.arrival_date) + ?) * s.rate + COALESCE(ch.total, 0) - COALESCE(pd.total, 0), 2) AS due', [$today, $today, $inc])
            ->having('due', '>', 0.004)->get();

        return $rows->map(function ($r) {
            $staying = $r->status === 'in_house';
            $age = $staying ? 0 : self::daysSince($r->checked_out_on ?? $r->planned_departure ?? $r->arrival_date);

            return ['source' => 'sheet', 'party' => $r->company ?: trim($r->guest_initials . ' ' . $r->guest_name), 'company_id' => $r->company_id,
                'ref' => (int) $r->id, 'due' => (float) $r->due, 'age' => $age, 'bucket' => $staying ? 'current' : self::bucket($age)];
        });
    }

    private function owedBookings(): Collection
    {
        return Booking::with('company:id,name')->withSum('payments as paid_sum', 'amount')
            ->whereIn('status', Booking::EARNING_STATUSES)->whereIn('payment_status', ['pending', 'partial'])->get()
            ->map(function (Booking $b) {
                $due = round($b->amountDue() - (float) $b->paid_sum, 2);
                $staying = $b->status !== 'checked_out';
                $age = $staying ? 0 : self::daysSince($b->check_out);

                return ['source' => 'web', 'party' => $b->company?->name ?: trim($b->guest_first_name . ' ' . $b->guest_last_name), 'company_id' => $b->company_id,
                    'ref' => (int) $b->id, 'due' => $due, 'age' => $age, 'bucket' => $staying ? 'current' : self::bucket($age)];
            })->filter(fn ($r) => $r['due'] > 0.004)->values();
    }

    private function owedLeads(): Collection
    {
        $invoices = $this->leadInvoices()->with('lead')->get();
        $paid = DB::table('booking_payments')->whereNull('deleted_at')->whereIn('lead_id', $invoices->pluck('lead_id'))
            ->groupBy('lead_id')->selectRaw('lead_id, SUM(amount) AS total')->pluck('total', 'lead_id');

        return $invoices->map(function (Invoice $i) use ($paid) {
            $age = self::daysSince($i->issue_date);

            return ['source' => 'lead', 'party' => $i->lead?->organization ?: ($i->lead?->contact_name ?? 'Lead'), 'company_id' => null,
                'ref' => (int) $i->lead_id, 'due' => round((float) $i->total - (float) ($paid[$i->lead_id] ?? 0), 2), 'age' => $age, 'bucket' => self::bucket($age)];
        })->filter(fn ($r) => $r['due'] > 0.004)->values();
    }

    /** The five who owe the most; a company's balances are added together. */
    private function debtors(Collection $owed): Collection
    {
        return $owed->groupBy(fn ($r) => $r['company_id'] ? 'c' . $r['company_id'] : $r['source'] . '|' . mb_strtolower($r['party']))
            ->map(function (Collection $g) {
                $first = $g->sortByDesc('age')->first();

                return ['name' => $first['party'] ?: '—', 'due' => round($g->sum('due'), 2), 'age' => (int) $g->max('age'),
                    'staying' => $g->every(fn ($r) => $r['bucket'] === 'current'), 'url' => $this->debtorUrl($first)];
            })->sortByDesc('due')->take(5)->values();
    }

    private function debtorUrl(array $r): ?string
    {
        if ($r['company_id'] && $r['source'] === 'sheet' && $this->can('admin.sheet.companies.show')) {
            return route('admin.sheet.companies.show', $r['company_id']);
        }

        return match (true) {
            $r['source'] === 'sheet' && $this->can('admin.sheet.index') => route('admin.sheet.index', ['open' => $r['ref']]),
            $r['source'] === 'web' && $this->can('admin.bookings.show') => route('admin.bookings.show', $r['ref']) . '#payment',
            $r['source'] === 'lead' && $this->can('admin.leads.show') => route('admin.leads.show', $r['ref']),
            default => null,
        };
    }

    // ------------------------------------------------------------------ sales and traffic

    public function sales(array $p): ?array
    {
        $traffic = $this->can('admin.analytics.index') ? $this->traffic($p) : null;
        $leads = $this->can('admin.leads.index') ? $this->leads($p) : null;

        return $traffic || $leads ? ['traffic' => $traffic, 'leads' => $leads] : null;
    }

    private function traffic(array $p): array
    {
        $between = fn (Carbon $a, Carbon $b) => VisitorSession::between($a->copy()->startOfDay(), $b->copy()->endOfDay());
        $visitors = $between($p['from'], $p['to'])->distinct()->count('visitor_key');
        $before = $between($p['prevFrom'], $p['prevTo'])->distinct()->count('visitor_key');

        $chartFrom = $p['to']->copy()->subDays(max(6, (int) $p['from']->diffInDays($p['to'])));
        $daily = $between($chartFrom, $p['to'])->selectRaw('DATE(started_at) AS d, COUNT(DISTINCT visitor_key) AS v')->groupBy('d')->pluck('v', 'd');
        $days = [];
        for ($d = $chartFrom->copy(); $d->lte($p['to']); $d->addDay()) {
            $days[] = ['label' => $d->format('j M'), 'visitors' => (int) ($daily[$d->toDateString()] ?? 0)];
        }

        return [
            'visitors' => $visitors,
            'delta'    => self::change($visitors, $before),
            'days'     => $days,
            'sources'  => $between($p['from'], $p['to'])->selectRaw('source, COUNT(*) AS n')->groupBy('source')->orderByDesc('n')->get()
                ->map(fn ($r) => ['label' => VisitorSession::SOURCES[$r->source] ?? ucfirst((string) $r->source), 'n' => (int) $r->n]),
        ];
    }

    private function leads(array $p): array
    {
        $mine = fn () => Lead::visibleTo($this->user);
        $created = fn (Carbon $a, Carbon $b) => $mine()->whereBetween('leads.created_at', [$a->copy()->startOfDay(), $b->copy()->endOfDay()])->count();
        $confirmed = fn (Carbon $a, Carbon $b) => $mine()->where('status', 'won')->whereBetween('closed_at', [$a->copy()->startOfDay(), $b->copy()->endOfDay()])->count();
        $open = $mine()->open()->selectRaw('status, COUNT(*) AS n, COALESCE(SUM(estimated_value), 0) AS value')->groupBy('status')->get()->keyBy('status');
        $stages = \App\Models\LeadStatus::book()->open()->map(fn ($s) => ['key' => $s->key, 'label' => $s->name, 'n' => (int) ($open[$s->key]->n ?? 0), 'value' => (float) ($open[$s->key]->value ?? 0)])->values();
        $enquiries = $created($p['from'], $p['to']);

        return [
            'enquiries'       => $enquiries,
            'enquiries_delta' => self::change($enquiries, $created($p['prevFrom'], $p['prevTo'])),
            'confirmed'       => $confirmed($p['from'], $p['to']),
            'confirmed_delta' => self::change($confirmed($p['from'], $p['to']), $confirmed($p['prevFrom'], $p['prevTo'])),
            'pipeline'        => round($stages->sum('value'), 2),
            'open'            => (int) $stages->sum('n'),
            'stages'          => $stages,
        ];
    }

    // ------------------------------------------------------------------ needs attention

    /** Everything that is wrong or waiting, worst first. Only non-zero items, only what the user can open. */
    public function attention(): Collection
    {
        $items = collect();
        $add = function (string $level, int $count, string $title, string $detail, string $route, string $where, array $params = [], string $hash = '') use ($items) {
            if ($count > 0 && $this->can($route)) {
                $items->push(compact('level', 'count', 'title', 'detail', 'where') + ['url' => route($route, $params) . $hash]);
            }
        };
        $n = fn (int $count, string $one, string $many) => $count === 1 ? $one : $many;
        $money = fn (float $v) => Setting::get('currency_symbol', '$') . number_format($v, 0);
        $today = today();

        if ($this->can('admin.sheet.index')) {
            $overdue = Stay::where('status', 'in_house')->whereDate('planned_departure', '<', $today)->whereDate('arrival_date', '<', $today);
            $c = (clone $overdue)->count();
            $add('crit', $c, $n($c, 'Guest should have left', 'Guests should have left'), $c ? 'Oldest planned departure ' . Carbon::parse((clone $overdue)->min('planned_departure'))->format('j M') : '',
                'admin.sheet.index', 'Daily Sheet', ['f' => 'action']);
            $c = Stay::where('status', 'reserved')->whereDate('arrival_date', '<', $today)->count();
            $add('warn', $c, $n($c, 'Arrival not checked in', 'Arrivals not checked in'), 'Expected before today', 'admin.sheet.index', 'Daily Sheet', ['f' => 'action']);
            $c = $this->user->hasPermission('sheet', 'sync_warnings') ? SyncWarning::open()->count() : 0;
            $add('warn', $c, $n($c, 'Row removed from the Google Sheet', 'Rows removed from the Google Sheet'), 'Without a check-out', 'admin.sheet.index', 'Daily Sheet');
        }

        if ($this->can('admin.bookings.index')) {
            $c = Booking::where('status', 'checked_in')->whereDate('check_out', '<', $today)->count();
            $add('crit', $c, $n($c, 'Website booking past check-out', 'Website bookings past check-out'), 'Still marked checked in', 'admin.bookings.index', 'Bookings', ['view_tab' => 'in_house']);
            $c = Booking::where('status', 'confirmed')->whereDate('check_in', '<', $today)->count();
            $add('warn', $c, $n($c, 'Website arrival overdue', 'Website arrivals overdue'), 'Check in or mark as no-show', 'admin.bookings.index', 'Bookings', ['status' => 'confirmed']);
        }

        $this->syncAttention($add);
        $this->dayCloseAttention($add, $n);

        if ($this->user->isSuperAdmin()) {
            $c = BookingAlert::unreviewed()->count();
            $add('crit', $c, $n($c, 'Booking amount changed', 'Booking amounts changed'), 'Waiting for your review', 'admin.amount-alerts.index', 'Amount Changes');
            $c = InvoiceDisparity::where('status', 'open')->count();
            $add('warn', $c, $n($c, 'Invoice differs from its proforma', 'Invoices differ from their proforma'), 'Resolve or reject', 'admin.analytics.leads', 'Lead Report');
        }

        if ($this->can('admin.invoices.index')) {
            $alerts = Company::collationAlerts();
            $late = $alerts->where('status.state', 'overdue')->count();
            $add('crit', $late, $n($late, 'Company overdue for a collated invoice', 'Companies overdue for a collated invoice'), 'Past the collation day', 'admin.invoices.index', 'Invoices');
            $due = $alerts->where('status.state', 'due')->count();
            $add('info', $due, $n($due, 'Company ready for a collated invoice', 'Companies ready for a collated invoice'), 'Last month is not invoiced yet', 'admin.invoices.index', 'Invoices');
            $c = Invoice::whereNull('normalisee_number')->where(fn ($q) => $q->whereHas('bookings.payments')->orWhereHas('lead.payments')->orWhereHas('stays.allocations'))->count();
            $add('warn', $c, $n($c, 'Paid invoice without a Normalisée number', 'Paid invoices without a Normalisée number'), 'DGI entry still to be recorded', 'admin.invoices.index', 'Invoices', ['view' => 'missing']);
        }

        if ($this->can('admin.sheet.companies.index')) {
            $over = $this->owed()->filter(fn ($r) => $r['bucket'] !== 'current' && $r['age'] > self::OVERDUE_DAYS);
            $add('warn', $over->count(), $n($over->count(), 'Balance older than ' . self::OVERDUE_DAYS . ' days', 'Balances older than ' . self::OVERDUE_DAYS . ' days'),
                $money((float) $over->sum('due')) . ' in total', 'admin.sheet.companies.index', 'Company Statements');
        }

        if ($this->can('admin.leads.index')) {
            $q = Lead::visibleTo($this->user)->needsAttention();
            $c = (clone $q)->count();
            $add('warn', $c, $n($c, 'Lead needs follow-up', 'Leads need follow-up'), $c ? $money((float) (clone $q)->sum('estimated_value')) . ' of pipeline waiting' : '', 'admin.leads.index', 'Leads');
        }

        if ($this->can('admin.inventory.reports.index')) {
            $c = count(app(LossWatch::class)->flagged($today->copy()->subDays(29), $today, \App\Support\DepartmentLimit::for($this->user)->ids()));
            $add('warn', $c, $n($c, 'Item with stock-loss signals', 'Items with stock-loss signals'), 'Last 30 days: signals to check, not proof', 'admin.inventory.reports.index', 'Inventory reports', ['report' => 'loss']);
        }
        if ($this->can('admin.inventory.reorder.index')) {
            $c = $this->reorderCount();
            $add('info', $c, $n($c, 'Item needs reordering', 'Items need reordering'), 'At or below the reorder level', 'admin.inventory.reorder.index', 'Reorder list');
        }

        if ($this->can('admin.settings.index')) {
            $c = MailAccount::where('is_active', true)->where('save_to_sent', true)->whereNotNull('sent_copy_error')->where('sent_copy_error', '!=', '')->count();
            $add('warn', $c, $n($c, 'Mailbox not saving sent emails', 'Mailboxes not saving sent emails'), 'The copy to the Sent folder is failing', 'admin.settings.index', 'Settings');
        }

        if ($this->user->isSuperAdmin()) {
            $c = UsernameLogin::waitingCount();
            $add('warn', $c, $n($c, 'Device waiting for login approval', 'Devices waiting for login approval'), 'A staff member cannot get in', 'admin.device-approvals.index', 'Device approvals');
            $c = User::whereNotNull('blocked_at')->count();
            $add('info', $c, $n($c, 'Blocked staff account', 'Blocked staff accounts'), 'Unblock on the staff page', 'admin.staff.index', 'Staffs');
        }

        $order = ['crit' => 0, 'warn' => 1, 'info' => 2];

        return $items->sortBy(fn ($i) => $order[$i['level']])->values();
    }

    private function syncAttention(\Closure $add): void
    {
        if (!$this->can('admin.sheet-setup.data.index') || !Setting::get('sheet_google_id')) {
            return;
        }
        $last = SyncRun::where('direction', 'pull')->where('status', '!=', 'running')->latest('id')->first();
        if ($last && in_array($last->status, ['failed', 'stopped'], true)) {
            $good = SyncRun::where('direction', 'pull')->whereIn('status', ['ok', 'unchanged'])->latest('id')->first();
            $add('crit', 1, $last->status === 'stopped' ? 'Google Sheet sync is stopped' : 'Google Sheet sync is failing',
                $good ? 'Last success ' . ($good->finished_at ?? $good->started_at)->diffForHumans() : 'It has not succeeded yet', 'admin.sheet-setup.data.index', 'Excel Data');
        }
        if (Setting::get('sheet_push_mode') === 'on' && Setting::get('sheet_push_error')) {
            $add('warn', 1, 'Changes are not reaching the Google Sheet', 'Sending to the sheet is failing', 'admin.sheet-setup.data.index', 'Excel Data');
        }
    }

    private function dayCloseAttention(\Closure $add, \Closure $n): void
    {
        if (!$this->can('admin.sheet-audit.index') || !DayCloser::enabled()) {
            return;
        }
        $due = app(DayCloser::class)->dueDate();
        $last = DayClose::max('business_date');
        $missed = $last ? (int) max(0, Carbon::parse($last)->startOfDay()->diffInDays($due->copy()->startOfDay(), false)) : 0;
        $add('warn', $missed, $n($missed, 'Day not closed', 'Days not closed'), 'Due up to ' . $due->format('j M'), 'admin.sheet-audit.index', 'Day Close');
        if (Setting::get('sheet_eod_error')) {
            $add('crit', 1, 'Day close is failing', mb_strimwidth((string) Setting::get('sheet_eod_error'), 0, 90, '…'), 'admin.sheet-audit.index', 'Day Close');
        }
    }

    // ------------------------------------------------------------------ operations

    /** Rows of "Waiting on someone". */
    public function waiting(): Collection
    {
        $rows = collect();
        $add = function (string $label, string $route, \Closure $value, array $params = []) use ($rows) {
            if ($this->can($route)) {
                $rows->push(['label' => $label, 'value' => $value(), 'url' => route($route, $params)]);
            }
        };
        if ($this->can('admin.inventory.purchase-orders.approve')) {
            $add('Purchase orders to approve', 'admin.inventory.purchase-orders.index', fn () => \App\Support\DepartmentLimit::for($this->user)->ownedOrders(InvPurchaseOrder::where('status', 'pending_approval'))->count(), ['status' => 'pending_approval']);
        }
        $add('Items at or below reorder level', 'admin.inventory.reorder.index', fn () => $this->reorderCount());
        $add('Documents sent, not signed', 'admin.documents.index', fn () => Document::where('status', 'sent')->count(), ['status' => 'sent']);
        $add('Guest reviews to approve', 'admin.reviews.index', fn () => Review::where('status', 'pending')->count(), ['status' => 'pending']);
        $add('Website bookings pending', 'admin.bookings.index', fn () => Booking::where('status', 'pending')->count(), ['status' => 'pending']);

        return $rows;
    }

    /** The last few changes, limited to the sections whose history the user may read. */
    public function activity(int $limit = 6): ?Collection
    {
        $modules = $this->user->historyModules();
        if ($modules !== null && !$modules) {
            return null;
        }

        return \App\Support\DepartmentLimit::for($this->user)->history(ActivityLog::query())
            ->when($modules !== null, fn ($q) => $q->whereIn('module', $modules))->latest('id')->limit($limit)->get()
            ->map(fn (ActivityLog $a) => ['at' => $a->created_at, 'who' => $a->user_name ?: 'System', 'what' => Contact::text($a->description, $this->user)]);
    }

    /** A short to-do list for staff (a super admin has the whole page). */
    public function myDay(): ?Collection
    {
        if ($this->user->isSuperAdmin()) {
            return null;
        }
        $rows = collect();
        $today = today();
        $sheet = $this->can('admin.sheet.index');
        $web = $this->can('admin.bookings.index');
        if ($sheet || $web) {
            $rows->push(['label' => 'Guests to check in', 'url' => route($sheet ? 'admin.sheet.index' : 'admin.bookings.index'), 'value' =>
                ($sheet ? Stay::where('status', 'reserved')->whereDate('arrival_date', '<=', $today)->count() : 0)
                + ($web ? Booking::where('status', 'confirmed')->whereDate('check_in', '<=', $today)->count() : 0)]);
            $rows->push(['label' => 'Guests to check out', 'url' => route($sheet ? 'admin.sheet.index' : 'admin.bookings.index'), 'value' =>
                ($sheet ? Stay::where('status', 'in_house')->whereDate('planned_departure', '<=', $today)->count() : 0)
                + ($web ? Booking::where('status', 'checked_in')->whereDate('check_out', '<=', $today)->count() : 0)]);
        }
        if ($this->can('admin.leads.index')) {
            $rows->push(['label' => 'My lead follow-ups due', 'url' => route('admin.leads.index'), 'value' =>
                Lead::visibleTo($this->user)->needsAttention()->where('assigned_to', $this->user->id)->count()]);
        }

        return $rows->isEmpty() ? null : $rows;
    }
}
