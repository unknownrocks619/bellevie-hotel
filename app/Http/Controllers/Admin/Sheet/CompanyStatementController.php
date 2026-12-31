<?php

namespace App\Http\Controllers\Admin\Sheet;

use App\Http\Controllers\Admin\Concerns\RecordsPayments;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\Sheet\Building;
use App\Models\Sheet\Payment;
use App\Models\Sheet\Stay;
use App\Models\Sheet\StatementPrint;
use App\Services\PaymentProofs;
use App\Services\HistoryRecorder;
use App\Services\Sheet\CompanyStatements;
use App\Services\Sheet\PaymentCorrection;
use App\Services\Sheet\StatementPrints;
use App\Support\Contact;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use App\Models\User;
use App\Services\Transactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Client Sheet → Company Statements: what each company owes across all its guests (list with filters, sorting and insights),
 * one company's statement (stays, ageing, payments, CSV and print) and one payment spread over many stays.
 */
class CompanyStatementController extends Controller
{
    use RecordsPayments;

    public const PER_PAGE = 25;
    public const STAY_PER_PAGE = 40;
    /** Printed statements listed on the company page. */
    public const PRINT_HISTORY = 30;

    /** Company list: sortable columns and the direction each starts in. */
    public const SORTS = ['company' => 'asc', 'open' => 'desc', 'stays' => 'desc', 'billed' => 'desc', 'paid' => 'desc', 'outstanding' => 'desc', 'oldest' => 'desc', 'last_paid' => 'desc'];
    public const STATUSES = ['owing' => 'With a balance', 'overdue' => 'Overdue', 'inhouse' => 'Guests in house', 'credit' => 'In credit', 'settled' => 'Settled'];

    /** One company's stays: sortable columns. */
    public const STAY_SORTS = ['guest' => 'asc', 'room' => 'asc', 'from' => 'asc', 'to' => 'asc', 'days' => 'desc', 'rate' => 'desc', 'billed' => 'desc', 'paid' => 'desc', 'due' => 'desc', 'age' => 'desc'];
    public const STAY_STATUSES = ['unsettled' => 'Unsettled', 'owing' => 'Unpaid', 'settled' => 'Paid', 'invoiced' => 'Invoiced', 'uninvoiced' => 'Not invoiced', 'overdue' => 'Overdue', 'inhouse' => 'In house', 'credit' => 'In credit', 'all' => 'All stays'];

    /** "Stays in": a length choice keeps stays by how many days they lasted (the number is typed beside it); a month is a window the figures are cut to. */
    public const PERIODS = ['at_least' => 'At least', 'at_most' => 'At most', 'exactly' => 'Exactly', 'this_month' => 'This month', 'last_month' => 'Last month'];
    /** The choices of PERIODS that ask how long a stay lasted. Until a number of days is typed beside one, nothing is filtered. */
    public const LENGTHS = ['at_least', 'at_most', 'exactly'];

    public function __construct(private PaymentProofs $proofs, private CompanyStatements $statements) {}

    // ---- the list

    private function listFilters(Request $r): array
    {
        $sort = array_key_exists((string) $r->query('sort'), self::SORTS) ? (string) $r->query('sort') : 'outstanding';
        $dir = in_array($r->query('dir'), ['asc', 'desc'], true) ? (string) $r->query('dir') : self::SORTS[$sort];

        return [
            'q'        => mb_substr(trim((string) $r->query('q', '')), 0, 80),
            'status'   => array_key_exists((string) $r->query('status'), self::STATUSES) ? (string) $r->query('status') : ($r->boolean('balance') ? 'owing' : ''),
            'type'     => in_array($r->query('type'), array_keys(Company::INVOICE_TYPES), true) ? (string) $r->query('type') : '',
            'building' => ctype_digit((string) $r->query('building', '')) ? (string) $r->query('building') : '',
            'sort'     => $sort,
            'dir'      => $dir,
        ];
    }

    /** The day picked in the "As of" box, or null when it is empty (the default: nobody cut the statement at a day). */
    private function picked(Request $r): ?Carbon
    {
        try {
            return trim((string) $r->query('date', '')) !== '' ? Carbon::parse($r->query('date'))->startOfDay() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * The day the figures are as of: the picked day, or today when none is picked. With none picked every guest runs to their own end: a guest
     * who has left to their check-out, a guest still in the house to their planned departure (today when it has passed or there is none).
     * Nothing here limits the picked day to the past: a future day shows the stay up to that day, or the whole planned stay once it has passed.
     */
    private function asOf(Request $r): Carbon
    {
        return $this->picked($r) ?? today();
    }

    /** One entry per company: its summary plus the company. Search, type and building applied; status not yet. */
    private function companyRows(array $f, Carbon $asOf, ?Carbon $picked): Collection
    {
        $stays = $this->statements->query(null, $f['building'] !== '' ? (int) $f['building'] : null)->whereDate('arrival_date', '<=', $asOf)->get();

        return $stays->groupBy('company_id')->map(function (Collection $group) use ($asOf, $picked) {
            $company = $group->first()->company;
            $rows = $this->statements->rows($group, $asOf, true, $picked !== null);

            return $company ? ['company' => $company, 'sum' => $this->statements->summarise($rows)] : null;
        })->filter()
            ->filter(function ($r) use ($f) {
                if ($f['type'] !== '' && $r['company']->invoice_type !== $f['type']) {
                    return false;
                }
                if ($f['q'] !== '') {
                    $hay = mb_strtolower($r['company']->name . ' ' . $r['company']->legal_name . ' ' . $r['company']->contact_name);

                    return str_contains($hay, mb_strtolower($f['q']));
                }

                return true;
            })->values();
    }

    private static function matchesStatus(array $r, string $status): bool
    {
        $s = $r['sum'];

        return match ($status) {
            'owing'   => $s['outstanding'] > 0.004,
            'overdue' => $s['overdue'] > 0.004,
            'inhouse' => $s['open'] > 0,
            'credit'  => $s['credit'] > 0.004,
            'settled' => $s['outstanding'] <= 0.004 && $s['credit'] <= 0.004,
            default   => true,
        };
    }

    private function sortCompanies(Collection $rows, string $sort, string $dir): Collection
    {
        $key = fn ($r) => match ($sort) {
            'company'   => mb_strtolower($r['company']->name),
            'open'      => $r['sum']['open'],
            'stays'     => $r['sum']['stays'],
            'billed'    => $r['sum']['billed'],
            'paid'      => $r['sum']['paid'],
            'oldest'    => $r['sum']['oldest_age'] ?? -1,
            'last_paid' => $r['sum']['last_paid']?->timestamp ?? 0,
            default     => $r['sum']['outstanding'],
        };

        return ($dir === 'desc' ? $rows->sortByDesc($key, SORT_NATURAL | SORT_FLAG_CASE) : $rows->sortBy($key, SORT_NATURAL | SORT_FLAG_CASE))->values();
    }

    public function index(Request $request)
    {
        $f = $this->listFilters($request);
        $picked = $this->picked($request);
        $asOf = $picked ?? today();
        $base = $this->companyRows($f, $asOf, $picked);
        $counts = ['' => $base->count()] + collect(self::STATUSES)->map(fn ($l, $k) => $base->filter(fn ($r) => self::matchesStatus($r, $k))->count())->all();
        $rows = $f['status'] !== '' ? $base->filter(fn ($r) => self::matchesStatus($r, $f['status']))->values() : $base;
        $rows = $this->sortCompanies($rows, $f['sort'], $f['dir']);

        $totals = [
            'companies'   => $rows->count(),
            'billed'      => round($rows->sum(fn ($r) => $r['sum']['billed']), 2),
            'paid'        => round($rows->sum(fn ($r) => $r['sum']['paid']), 2),
            'outstanding' => round($rows->sum(fn ($r) => $r['sum']['outstanding']), 2),
            'overdue'     => round($rows->sum(fn ($r) => $r['sum']['overdue']), 2),
            'credit'      => round($rows->sum(fn ($r) => $r['sum']['credit']), 2),
            'open'        => $rows->sum(fn ($r) => $r['sum']['open']),
            'owing'       => $rows->filter(fn ($r) => $r['sum']['outstanding'] > 0.004)->count(),
        ];
        $buckets = array_fill_keys(array_keys(CompanyStatements::BUCKETS), 0.0);
        foreach ($rows as $r) {
            foreach ($r['sum']['buckets'] as $k => $v) {
                $buckets[$k] += $v;
            }
        }
        $page = min(max(1, (int) $request->query('page', 1)), max(1, (int) ceil($rows->count() / self::PER_PAGE)));
        $pager = new LengthAwarePaginator($rows->forPage($page, self::PER_PAGE)->values(), $rows->count(), self::PER_PAGE, $page, [
            'path'  => route('admin.sheet.companies.index'),
            'query' => collect($request->query())->except(['page', 'restore'])->all(),
        ]);

        return view('admin.sheet.companies', [
            'rows'      => $pager,
            'f'         => $f,
            'asOf'      => $asOf,
            'picked'    => $picked,
            'counts'    => $counts,
            'totals'    => $totals,
            'buckets'   => array_map(fn ($v) => round($v, 2), $buckets),
            'top'       => $rows->filter(fn ($r) => $r['sum']['outstanding'] > 0.004)->sortByDesc(fn ($r) => $r['sum']['outstanding'])->take(5)->values(),
            'collected' => $this->statements->collectedByMonth($f['q'] === '' && $f['type'] === '' ? null : $rows->pluck('company.id')->all(), 6, $asOf),
            'buildings' => Building::active()->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'code']),
            'types'     => Company::INVOICE_TYPES,
            'currency'  => Setting::get('currency_symbol', '$'),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $f = $this->listFilters($request);
        $picked = $this->picked($request);
        $asOf = $picked ?? today();
        $rows = $this->companyRows($f, $asOf, $picked);
        if ($f['status'] !== '') {
            $rows = $rows->filter(fn ($r) => self::matchesStatus($r, $f['status']));
        }
        $rows = $this->sortCompanies($rows, $f['sort'], $f['dir']);

        return $this->download('company-statements-' . $asOf->format('Y-m-d') . '.csv',
            ['Company', 'Invoicing', 'In house', 'Stays', 'Billed', 'Room', 'Extras', 'Paid', 'Outstanding', 'Credit', 'Overdue (over ' . CompanyStatements::OVERDUE_DAYS . ' days)', 'Oldest unpaid (days since check-out)', 'Last payment'],
            $rows->map(fn ($r) => [$r['company']->name, Company::INVOICE_TYPES[$r['company']->invoice_type]['short'] ?? $r['company']->invoice_type, $r['sum']['open'], $r['sum']['stays'], $r['sum']['billed'], $r['sum']['room'], $r['sum']['extras'], $r['sum']['paid'], $r['sum']['outstanding'], $r['sum']['credit'], $r['sum']['overdue'], $r['sum']['oldest_age'], $r['sum']['last_paid']?->format('Y-m-d')])->all());
    }

    // ---- one company

    private function stayFilters(Request $r): array
    {
        $sort = array_key_exists((string) $r->query('sort'), self::STAY_SORTS) ? (string) $r->query('sort') : 'from';
        $dir = in_array($r->query('dir'), ['asc', 'desc'], true) ? (string) $r->query('dir') : self::STAY_SORTS[$sort];
        $status = (string) $r->query('status', $r->boolean('all') ? 'all' : 'unsettled');
        $date = fn ($v) => ($v && strtotime((string) $v)) ? Carbon::parse($v)->toDateString() : '';
        $period = array_key_exists((string) $r->query('period'), self::PERIODS) ? (string) $r->query('period') : '';
        $days = (string) $r->query('days');

        return [
            'q'        => mb_substr(trim((string) $r->query('q', '')), 0, 80),
            'status'   => array_key_exists($status, self::STAY_STATUSES) ? $status : 'unsettled',
            'building' => ctype_digit((string) $r->query('building', '')) ? (string) $r->query('building') : '',
            'from'     => $date($r->query('from')),
            'to'       => $date($r->query('to')),
            'period'   => $period,
            'days'     => in_array($period, self::LENGTHS, true) && ctype_digit($days) && (int) $days > 0 ? (string) min((int) $days, 3650) : '',
            'sort'     => $sort,
            'dir'      => $dir,
        ];
    }

    /** [from, to] of a month choice as of a day, or [null, null]. */
    private function periodRange(string $period, Carbon $asOf): array
    {
        return match (true) {
            $period === 'this_month' => [$asOf->copy()->startOfMonth(), $asOf->copy()],
            $period === 'last_month' => [$asOf->copy()->subMonthNoOverflow()->startOfMonth(), $asOf->copy()->subMonthNoOverflow()->endOfMonth()->startOfDay()],
            default                  => [null, null],
        };
    }

    /** Statement rows for a company: all of them (as of the day), then the filtered and sorted ones. */
    private function statement(Company $company, Request $request): array
    {
        $f = $this->stayFilters($request);
        $picked = $this->picked($request);
        $asOf = $picked ?? today();
        // A length choice ("At least", "At most", "Exactly") asks how long the stay lasted: it chooses the stays and cuts nothing.
        // The period the rows are counted in: a "Stays in" month and "Arrived to" together (a day has to be inside both). Null = no period.
        // "Arrived from" never cuts anything: every stay listed arrived on or after it, so its first day is already inside.
        [$pf, $pt] = $f['period'] !== '' ? $this->periodRange($f['period'], $asOf) : [null, null];
        $et = $f['to'] !== '' ? Carbon::parse($f['to'])->startOfDay() : null;
        $wFrom = $pf;
        $wTo = $pt && $et ? $pt->min($et) : ($pt ?? $et);
        $win = $wFrom || $wTo ? ['from' => $wFrom, 'to' => $wTo] : null;

        $stays = $this->statements->query($company, $f['building'] !== '' ? (int) $f['building'] : null)->whereDate('arrival_date', '<=', $asOf)
            ->when($f['from'] !== '', fn ($q) => $q->whereDate('arrival_date', '>=', $f['from']))
            ->when($f['to'] !== '', fn ($q) => $q->whereDate('arrival_date', '<=', $f['to']))
            // in the house on at least one day of the period (a guest who left counts up to their last night)
            ->when($pf, fn ($q) => $q->whereDate('arrival_date', '<=', $pt)->where(fn ($w) => $w->whereNull('checked_out_on')->orWhereRaw(Stay::sqlLastDay() . ' >= ?', [$pf->toDateString()])))
            ->orderBy('arrival_date')->get();
        // Arrival and departure day both count, and only days already spent: up to the check-out, else the day looked at, never past today.
        $spentTo = $asOf->copy()->min(today());
        $lasted = fn (array $r) => (int) $r['stay']->arrival_date->copy()->startOfDay()->diffInDays($r['stay']->countedUntil($spentTo)) + 1;
        // Each row also carries 'p': From, To, Days and what was billed inside the period (the whole stay when there is none). Paid and Due stay real.
        $all = $this->statements->rows($stays, $asOf, true, $picked !== null)->map(function (array $r) use ($asOf, $win) {
            $r['p'] = $r['stay']->figuresWithin($asOf, $win['from'] ?? null, $win['to'] ?? null, $r['end']) + ['cut' => $win !== null];

            return $r;
        });
        if ($f['days'] !== '') {
            $n = (int) $f['days'];
            $all = $all->filter(fn (array $r) => match ($f['period']) {
                'at_least' => $lasted($r) >= $n,
                'at_most'  => $lasted($r) <= $n,
                default    => $lasted($r) === $n,
            })->values();
        }

        $counts = ['all' => $all->count()];
        foreach (array_keys(self::STAY_STATUSES) as $k) {
            $counts[$k] = $all->filter(fn ($r) => $this->rowMatches($r, $k))->count();
        }
        $rows = $all->filter(fn ($r) => $this->rowMatches($r, $f['status']))
            ->filter(function ($r) use ($f) {
                if ($f['q'] === '') {
                    return true;
                }
                $s = $r['stay'];
                $hay = mb_strtolower($s->guest_name . ' ' . $s->loadMissing('people')->people->pluck('name')->implode(' ') . ' ' . $s->room->number . ' ' . $s->factures->pluck('number')->implode(' '));   // everyone in the room can be searched

                return str_contains($hay, mb_strtolower($f['q']));
            });
        $key = fn ($r) => match ($f['sort']) {
            'guest'  => mb_strtolower($r['stay']->guest_name),
            'room'   => $r['stay']->room->number,
            'to'     => $r['p']['to']->timestamp,
            'days'   => $r['p']['days'],
            'rate'   => (float) $r['stay']->rate,
            'billed' => $r['p']['total'],
            'paid'   => $r['fig']['paid'],
            'due'    => $r['fig']['due'],
            'age'    => $r['age'] ?? -1,
            default  => $r['p']['from']->timestamp,
        };
        $rows = ($f['dir'] === 'desc' ? $rows->sortByDesc($key, SORT_NATURAL | SORT_FLAG_CASE) : $rows->sortBy($key, SORT_NATURAL | SORT_FLAG_CASE))->values();

        return [$f, $asOf, $all, $rows, $counts, $win, $picked];
    }

    /** The totals of the rows shown, with Billed (and its room / extras parts) for the period when the rows are cut to one. */
    private function shownTotals(Collection $rows, ?array $win): array
    {
        $sum = $this->statements->summarise($rows);
        if (!$win) {
            return $sum;
        }

        return [
            'billed' => round($rows->sum(fn ($r) => $r['p']['total']), 2),
            'room'   => round($rows->sum(fn ($r) => $r['p']['room']), 2),
            'extras' => round($rows->sum(fn ($r) => $r['p']['charges']), 2),
        ] + $sum;
    }

    private function rowMatches(array $r, string $status): bool
    {
        return match ($status) {
            'unsettled' => abs($r['fig']['due']) > 0.004 || $r['stay']->status === 'in_house',
            'owing'     => $r['fig']['due'] > 0.004,
            'overdue'   => $r['state'] === 'overdue',
            'inhouse'   => $r['stay']->status === 'in_house',
            'credit'    => $r['fig']['due'] < -0.004,
            'settled'   => abs($r['fig']['due']) <= 0.004,
            'invoiced'  => $r['billing'] === 'full',
            'uninvoiced' => $r['billing'] !== 'full',
            default     => true,
        };
    }

    public function show(Request $request, Company $company)
    {
        [$f, $asOf, $all, $rows, $counts, $win, $picked] = $this->statement($company, $request);
        $sum = $this->statements->summarise($all);
        $shownSum = $this->shownTotals($rows, $win);
        $page = min(max(1, (int) $request->query('page', 1)), max(1, (int) ceil($rows->count() / self::STAY_PER_PAGE)));
        $pager = new LengthAwarePaginator($rows->forPage($page, self::STAY_PER_PAGE)->values(), $rows->count(), self::STAY_PER_PAGE, $page, [
            'path'  => route('admin.sheet.companies.show', $company),
            'query' => collect($request->query())->except(['page', 'restore'])->all(),
        ]);
        // Payments tab: every payment that belongs to this company (its own, its guests' on the sheet, its bookings')
        $tx = app(Transactions::class);
        $tab = $request->query('view') === 'payments' ? 'payments' : 'stays';
        $paymentsTab = ['count' => $tx->filtered($tx->filters(new Request(), $company->id))->count()];
        if ($tab === 'payments') {
            $txF = $tx->filters($request, $company->id);
            $txRows = $tx->sorted($tx->filtered($txF), $txF)->paginate(Transactions::PER_PAGE)->withQueryString();
            $paymentsTab += [
                'f' => $txF, 'rows' => $txRows, 'summary' => $tx->summary($txF), 'applied' => $tx->appliedTo($txRows->items()),
                'users' => User::whereIn('id', $tx->base()->where('t.company_id', $company->id)->whereNotNull('t.created_by')->distinct()->pluck('t.created_by'))->orderBy('name')->get(['id', 'name']),
                'filtered' => collect($txF)->except(['sort', 'dir', 'company'])->filter(fn ($v) => $v !== '')->isNotEmpty(),
            ];
        }

        // The company's invoices (collated, and one guest's own) (print / PDF / email / Normalisée / what was sent), and what each still lets a payment settle.
        $invoices = Invoice::where('company_id', $company->id)->whereIn('type', ['collated', 'stay'])
            ->with(['stays.allocations.payment', 'bookings.payments', 'emails.user:id,name', 'creator:id,name'])->withCount(['stays', 'bookings'])
            ->orderByDesc('issue_date')->orderByDesc('id')->limit(30)->get();
        $stayInvoice = [];   // stay id => [invoice id => still to pay against it, ...] (a stay can be on several invoices)
        $openInvoices = $invoices->map(function (Invoice $iv) use (&$stayInvoice) {
            $rem = $iv->stayRemaining();
            foreach ($rem as $sid => $left) {
                if ($left > 0.004) {
                    $stayInvoice[$sid]['asks'][$iv->id] = round($left, 2);
                    $stayInvoice[$sid]['numbers'][] = $iv->displayNumber();
                }
            }

            return $rem->sum() > 0.004 ? ['id' => $iv->id, 'number' => $iv->displayNumber(), 'period' => $iv->period_from?->format('M Y') . ($iv->period_to && !$iv->period_to->isSameMonth($iv->period_from) ? ' – ' . $iv->period_to->format('M Y') : ''), 'balance' => round($rem->sum(), 2)] : null;
        })->filter()->values();

        return view('admin.sheet.company', [
            'invoices'   => $invoices,
            'openInvoices' => $openInvoices,
            'stayInvoice' => $stayInvoice,
            'invoiceStayIds' => $rows->filter(fn ($r) => $r['unbilled'] > 0.004)->pluck('stay.id')->take(500)->values()->all(),
            // "Add to company invoice" on a guest's panel: the dialog opens with just that stay.
            'collateStay' => $all->first(fn ($r) => $r['stay']->id === (int) $request->query('collate_stay'))['stay'] ?? null,
            'normaliseeUrl' => \App\Http\Controllers\Admin\InvoiceController::normaliseeUrl(),
            'periods'    => self::PERIODS,
            'lengths'    => self::LENGTHS,
            'company'    => $company,
            'asOf'       => $asOf,
            'picked'     => $picked,
            'f'          => $f,
            'rows'       => $pager,
            'shown'      => $shownSum,
            // the line under the total, split by where the guest is (same rows, same figures as the total)
            'split'      => [
                'in'  => $this->shownTotals($rows->filter(fn ($r) => $r['stay']->status === 'in_house'), $win),
                'out' => $this->shownTotals($rows->filter(fn ($r) => $r['stay']->status !== 'in_house'), $win),
            ],
            'win'        => $win,
            'sum'        => $sum,
            'counts'     => $counts,
            // What the payment dialog offers: what is due for the nights up to today. A payment may not cover more (storePayment), so these rows
            // carry the "so far" figures even when the page shows the whole planned stay.
            'owing'      => $all->map(fn ($r) => ['fig' => $r['sofar']] + $r)->filter(fn ($r) => $r['fig']['due'] > 0.004)->sortBy(fn ($r) => $r['stay']->arrival_date->timestamp)->values(),
            'tab'        => $tab,
            'printsCount' => $request->user()->canRoute('admin.sheet.companies.print') ? StatementPrint::where('company_id', $company->id)->count() : 0,   // the Printed button's number
            'paymentsTab' => $paymentsTab,
            'collected'  => $this->statements->collectedByMonth($company, 12, $asOf),
            'buildings'  => Building::active()->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'code']),
            'methods'    => Payment::methods(),
            'currency'   => Setting::get('currency_symbol', '$'),
            'buckets'    => CompanyStatements::BUCKETS,
            'sortable'   => array_keys(self::STAY_SORTS),
            'statuses'   => self::STAY_STATUSES,
        ]);
    }

    public function csv(Request $request, Company $company): StreamedResponse
    {
        [, $asOf, , $rows] = $this->statement($company, $request);

        return $this->download(\Illuminate\Support\Str::slug($company->name) . '-statement-' . $asOf->format('Y-m-d') . '.csv',
            ['Guest', 'Room', 'Building', 'From', 'To', 'Days', 'Rate', 'Room total', 'Resto', 'Laundry', 'Other', 'Billed', 'Paid', 'Due', 'Status', 'Days since check-out', 'Factures'],
            $rows->map(function ($r) use ($asOf) {
                $s = $r['stay'];
                $f = $r['fig'];

                return [$s->guest_name, $s->room->number, $s->room->building->tabLabel(), $r['p']['from']->format('Y-m-d'), $r['p']['to']->format('Y-m-d'), $r['p']['days'], $s->rate, $r['p']['room'], $r['p']['resto'], $r['p']['laundry'], $r['p']['other'], $r['p']['total'], $f['paid'], $f['due'], $r['state'], $r['age'], $s->factures->pluck('number')->implode(' ')];
            })->all());
    }

    /**
     * Print: the statement exactly as the page shows it for the filters in the address (every row that matches, not only the page on screen).
     * The rows and the totals come from statement() / shownTotals(), the page's own code. The print is recorded first (who, when, the filters in
     * words, the stays and the billed / paid / due totals, and the page itself), then the browser is sent to the saved page, which opens the print
     * dialog. Nothing is saved, and nothing is shown, when no stay matches.
     */
    public function print(Request $request, Company $company, StatementPrints $prints)
    {
        [$f, $asOf, , $rows, , $win, $picked] = $this->statement($company, $request);
        if ($rows->isEmpty()) {
            return redirect()->route('admin.sheet.companies.show', [$company] + $request->query())->with('error', 'There is nothing to print: no stay matches the filters.');
        }

        $print = $prints->record($request->user(), $company, $f, $asOf, $picked, $win, $rows, $this->shownTotals($rows, $win), self::STAY_STATUSES, self::PERIODS);
        app(HistoryRecorder::class)->describeAs('Printed the statement of ' . $print->title . ' (' . $print->filters_label . ')');

        return redirect()->route('admin.sheet.companies.prints.show', [$print, 'print' => 1], 303);
    }

    /** A saved print as a printable page: the statement as it was printed (standalone, so it prints even for staff whose admin pages cannot be printed). */
    public function printShow(Request $request, StatementPrint $statementPrint)
    {
        $first = $statementPrint->source();

        return view('admin.sheet.company-print', [
            'print'     => $statementPrint,
            'first'     => $first,
            'snap'      => $first->snapshot,
            'company'   => Company::find($first->company_id),
            'hotel'     => Setting::hotelProfile(),
            'autoprint' => $request->boolean('print'),
        ]);
    }

    /** The saved page was printed again (its Print button, or Ctrl+P): a row of its own for whoever did it, so every print is on the list. */
    public function reprint(Request $request, StatementPrint $statementPrint, StatementPrints $prints): JsonResponse
    {
        $again = $prints->reprint($request->user(), $statementPrint);
        app(HistoryRecorder::class)->describeAs('Printed again the statement of ' . $again->title . ' (' . $again->filters_label . ')');

        return response()->json(['ok' => true, 'id' => $again->id]);
    }

    /** The "Printed statements" list of one company, newest first: who printed what and when (HTML for the dialog on the statement page). */
    public function prints(Company $company)
    {
        return response()->view('admin.sheet._company-prints', [
            'prints'   => StatementPrint::where('company_id', $company->id)->latest('id')->limit(self::PRINT_HISTORY)->get(),
            'total'    => StatementPrint::where('company_id', $company->id)->count(),
            'currency' => Setting::get('currency_symbol', '$'),
        ])->header('Cache-Control', 'no-store, private');
    }

    private function download(string $name, array $head, array $lines): StreamedResponse
    {
        return response()->streamDownload(function () use ($head, $lines) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel opens accents correctly
            fputcsv($out, $head);
            foreach ($lines as $l) {
                fputcsv($out, $l);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // ---- payments

    /** One payment from the company, spread over its stays. The spread must add up to the amount received. */
    public function storePayment(Request $request, Company $company)
    {
        $today = today();
        $owing = $this->statements->query($company)->get()->mapWithKeys(fn (Stay $s) => [$s->id => max(0, $s->figures($today)['due'])]);
        // Against an invoice the limit is what that invoice still asks (it may include TVA the sheet does not know about).
        $against = $request->filled('invoice_id') ? Invoice::whereIn('type', ['collated', 'stay'])->where('company_id', $company->id)->find((int) $request->input('invoice_id')) : null;
        $room = $against ? round($against->stayRemaining()->sum(), 2) : round($owing->sum(), 2);
        [$attrs, $stored] = $this->paymentInput($request, $room, 'sheet'); // errors go to the "payment" bag and reopen the dialog

        try {
            $request->validateWithBag('payment', ['apply' => ['required', 'array'], 'apply.*' => ['nullable', 'numeric', 'min:0'], 'invoice_id' => ['nullable', 'integer']]);
            $apply = collect($request->input('apply'))->map(fn ($v) => round((float) $v, 2))->filter(fn ($v) => $v > 0);
            $stays = $this->statements->query($company)->whereIn('id', $apply->keys())->get()->keyBy('id');
            if ($apply->keys()->diff($stays->keys())->isNotEmpty()) {
                throw ValidationException::withMessages(['apply' => 'One of the stays does not belong to this company.'])->errorBag('payment');
            }
            if (abs($apply->sum() - $attrs['amount']) > 0.009) {
                throw ValidationException::withMessages(['apply' => 'The amounts applied to the stays (' . number_format($apply->sum(), 2) . ') must add up to the amount received (' . number_format($attrs['amount'], 2) . ').'])->errorBag('payment');
            }
            foreach ($against ? [] : $apply as $id => $amount) {
                if ($amount > $owing[$id] + 0.009) {
                    throw ValidationException::withMessages(['apply' => "{$stays[$id]->guest_name} only owes " . number_format($owing[$id], 2) . '.'])->errorBag('payment');
                }
            }
            // Against an invoice: only its own stays, and no more per stay than the invoice still asks of it.
            $invoice = null;
            $left = null;
            if ($request->filled('invoice_id')) {
                $invoice = Invoice::whereIn('type', ['collated', 'stay'])->where('company_id', $company->id)->find((int) $request->input('invoice_id'));
                if (!$invoice) {
                    throw ValidationException::withMessages(['apply' => 'That invoice does not belong to this company.'])->errorBag('payment');
                }
                $left = $invoice->stayRemaining();
                foreach ($apply as $id => $amount) {
                    if (!isset($left[$id])) {
                        throw ValidationException::withMessages(['apply' => "{$stays[$id]->guest_name} is not on invoice {$invoice->displayNumber()}."])->errorBag('payment');
                    }
                    if ($amount > $left[$id] + 0.009) {
                        throw ValidationException::withMessages(['apply' => "Invoice {$invoice->displayNumber()} only asks " . number_format($left[$id], 2) . " more for {$stays[$id]->guest_name}."])->errorBag('payment');
                    }
                }
            }
            $attrs['paid_on'] = $attrs['paid_at'];
            unset($attrs['paid_at']);

            DB::transaction(function () use ($attrs, $company, $apply, $invoice) {
                $payment = Payment::create($attrs + ['company_id' => $company->id, 'invoice_id' => $invoice?->id]);
                foreach ($apply as $id => $amount) {
                    $payment->allocations()->create(['stay_id' => $id, 'amount' => $amount]);
                }
                Stay::whereIn('id', $apply->keys())->whereNotNull('payment_status_id')->update(['payment_status_id' => null]);   // a payment takes REFUND (or a hand-picked label) off the rows
            });
        } catch (\Throwable $e) {
            if ($stored) {
                $this->proofs->forget($stored); // the file went up first; the payment didn't happen
            }
            throw $e;
        }

        return redirect()->route('admin.sheet.companies.show', $company)->with('success', 'Payment of ' . Setting::get('currency_symbol', '$') . number_format($attrs['amount'], 2) . ' recorded across ' . $apply->count() . ' ' . ($apply->count() === 1 ? 'stay' : 'stays') . ($invoice ? ' against invoice ' . $invoice->displayNumber() : '') . '.');
    }

    public function editPayment(Company $company, Payment $payment, PaymentCorrection $correction)
    {
        abort_unless($payment->company_id === $company->id, 404);
        abort_if($payment->isRefund(), 404);
        $back = route('admin.sheet.companies.show', [$company, 'view' => 'payments']);

        return view('admin.payments.edit', [
            'payment'  => $payment,
            'paidOn'   => $payment->paid_on,
            'who'      => $company->name,
            'action'   => route('admin.sheet.companies.payments.update', [$company, $payment]),
            'back'     => $back,
            'proofUrl' => $payment->hasProof() && auth()->user()->canRoute('admin.sheet.companies.payments.proof') ? route('admin.sheet.companies.payments.proof', [$company, $payment]) : null,
            'module'   => 'sheet',
            'lines'    => $correction->lines($payment),
        ]);
    }

    /** Correct a company payment and its spread over the stays ("Edit company payments"). The old proof file is never deleted. */
    public function updatePayment(Request $request, Company $company, Payment $payment, PaymentCorrection $correction)
    {
        abort_unless($payment->company_id === $company->id, 404);
        abort_if($payment->isRefund(), 404);
        $was = (float) $payment->amount;
        [$attrs, $stored] = $this->paymentInput($request, 99999999, 'sheet', $payment);   // the stays' own limits are checked when saving
        try {
            $changes = $correction->save($payment, $attrs, $request->input('apply'));
        } catch (\Throwable $e) {
            if ($stored) {
                $this->proofs->forget($stored);
            }
            throw $e;
        }

        // What each stay had and has now, written down: a stay the money leaves keeps no line of its own to compare with.
        $cur = Setting::get('currency_symbol', '$');
        $history = app(HistoryRecorder::class);
        $moved = [];
        foreach ($changes as $change) {
            $share = $cur . number_format($change['from'], 2) . ' → ' . $cur . number_format($change['to'], 2);
            $guest = $change['stay']->displayName();
            $moved[] = "{$guest} {$share}";
            $history->log('sheet', 'edit', 'update', "Share of a payment of {$company->name}: {$share} ({$guest}, room " . ($change['stay']->room->number ?? '?') . ')', $request, $change['stay']);
        }
        $history->describeAs("Edited a payment of {$company->name}: " . $this->correctedAmount($was, (float) $attrs['amount']) . ($moved ? '; ' . implode(', ', $moved) : ''));
        $history->subjectAs($company);

        return redirect()->route('admin.sheet.companies.show', [$company, 'view' => 'payments'])->with('success', 'Payment updated.');
    }

    public function destroyPayment(Company $company, Payment $payment)
    {
        abort_unless($payment->company_id === $company->id, 404);
        if (\App\Models\Sheet\RefundSource::where('payment_id', $payment->id)->exists()) {
            return redirect()->route('admin.sheet.companies.show', $company)->with('error', 'Part of this payment was refunded to a guest. Remove the refund first.');
        }
        $payment->delete(); // its allocations go with it

        return redirect()->route('admin.sheet.companies.show', $company)->with('success', 'Payment removed.');
    }

    /** Open a payment's proof through a short-lived signed link (never a public URL). */
    public function proof(Company $company, Payment $payment)
    {
        abort_unless($payment->company_id === $company->id && $payment->hasProof(), 404);

        return redirect()->away($this->proofs->signedLink($payment->proof_public_id, (string) $payment->proof_format, $payment->proof_resource_type ?: 'image'));
    }
}
