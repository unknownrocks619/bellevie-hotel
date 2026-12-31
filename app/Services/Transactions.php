<?php

namespace App\Services;

use App\Models\BookingPayment;
use App\Models\Sheet\PaymentAllocation;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Every payment recorded in the system as one list: booking payments, lead payments (before a booking exists) and the
 * Client Sheet's guest and company payments. Read-only: each row links back to where it was recorded.
 * The same query serves the Transactions menu and the Payments tab of a company statement (company filter).
 */
class Transactions
{
    public const SOURCES = [
        'booking'       => ['label' => 'Booking',                'icon' => 'bi-calendar-check', 'color' => '#1D4ED8'],
        'lead'          => ['label' => 'Lead',                   'icon' => 'bi-funnel',         'color' => '#7C3AED'],
        'sheet_guest'   => ['label' => 'Daily sheet · guest',    'icon' => 'bi-person',         'color' => '#0F766E'],
        'sheet_company' => ['label' => 'Daily sheet · company',  'icon' => 'bi-buildings',      'color' => '#B45309'],
    ];

    public const PERIODS = ['today' => 'Today', '7' => 'Last 7 days', '30' => 'Last 30 days', '90' => 'Last 90 days', 'this_month' => 'This month', 'last_month' => 'Last month', 'this_year' => 'This year'];

    /** sort key => [SQL column, natural direction] */
    public const SORTS = [
        'date'      => ['t.paid_on', 'desc'], 'amount' => ['t.amount', 'desc'], 'source' => ['t.kind', 'asc'], 'method' => ['t.method', 'asc'],
        'party'     => ['t.party', 'asc'], 'company' => ['co.name', 'asc'], 'reference' => ['t.reference', 'asc'], 'by' => ['u.name', 'asc'], 'recorded' => ['t.created_at', 'desc'],
    ];

    public const PER_PAGE = 30;

    /** Both payment tables with the same columns. */
    private function union(): Builder
    {
        $proof = fn (string $a) => "(CASE WHEN {$a}.proof_public_id IS NULL OR {$a}.proof_public_id = '' THEN 0 ELSE 1 END)";

        $booking = DB::table('booking_payments as bp')
            ->leftJoin('bookings as b', 'b.id', '=', 'bp.booking_id')
            ->leftJoin('leads as l', 'l.id', '=', 'bp.lead_id')
            ->whereNull('bp.deleted_at')
            ->selectRaw("CASE WHEN bp.booking_id IS NOT NULL THEN 'booking' ELSE 'lead' END AS kind, bp.id AS id, bp.paid_at AS paid_on, bp.amount AS amount, bp.method AS method,
                bp.reference AS reference, bp.bank_name AS bank_name, bp.account_holder AS account_holder, bp.details AS details, {$proof('bp')} AS has_proof,
                CASE WHEN bp.booking_id IS NOT NULL THEN TRIM(CONCAT(COALESCE(b.guest_first_name, ''), ' ', COALESCE(b.guest_last_name, ''))) ELSE COALESCE(l.contact_name, '') END AS party,
                CASE WHEN bp.booking_id IS NOT NULL THEN b.booking_reference ELSE l.reference END AS party_ref,
                bp.booking_id AS booking_id, bp.lead_id AS lead_id, NULL AS stay_id, b.company_id AS company_id, NULL AS invoice_id, 0 AS from_sheet,
                bp.created_by AS created_by, bp.created_at AS created_at");

        $first = fn (string $col) => "(SELECT {$col} FROM cs_payment_allocations a JOIN cs_stays s ON s.id = a.stay_id JOIN cs_rooms r ON r.id = s.room_id WHERE a.payment_id = cp.id ORDER BY a.id LIMIT 1)";

        // "Room 101", or "Rooms 101, 202" for a payment that is shared between rooms (the first room is the one that paid)
        $rooms = "(SELECT CONCAT(IF(COUNT(*) > 1, 'Rooms ', 'Room '), COALESCE(GROUP_CONCAT(r.number ORDER BY a.id SEPARATOR ', '), '')) FROM cs_payment_allocations a JOIN cs_stays s ON s.id = a.stay_id JOIN cs_rooms r ON r.id = s.room_id WHERE a.payment_id = cp.id)";

        $sheet = DB::table('cs_payments as cp')
            ->leftJoin('companies as pc', 'pc.id', '=', 'cp.company_id')
            ->selectRaw("CASE WHEN cp.company_id IS NULL THEN 'sheet_guest' ELSE 'sheet_company' END AS kind, cp.id AS id, cp.paid_on AS paid_on, cp.amount AS amount, cp.method AS method,
                cp.reference AS reference, cp.bank_name AS bank_name, cp.account_holder AS account_holder, cp.details AS details, {$proof('cp')} AS has_proof,
                CASE WHEN cp.company_id IS NULL THEN COALESCE({$first('s.guest_name')}, '') ELSE COALESCE(pc.name, '') END AS party,
                CASE WHEN cp.company_id IS NULL THEN {$rooms} ELSE CONCAT((SELECT COUNT(*) FROM cs_payment_allocations a WHERE a.payment_id = cp.id), ' stays') END AS party_ref,
                NULL AS booking_id, NULL AS lead_id, {$first('s.id')} AS stay_id, COALESCE(cp.company_id, {$first('s.company_id')}) AS company_id, cp.invoice_id AS invoice_id,
                cp.from_sheet AS from_sheet, cp.created_by AS created_by, cp.created_at AS created_at");

        return $booking->unionAll($sheet);
    }

    /** The unified list with company, recorder and invoice names joined on. */
    public function base(): Builder
    {
        return DB::query()->fromSub($this->union(), 't')
            ->leftJoin('companies as co', 'co.id', '=', 't.company_id')
            ->leftJoin('users as u', 'u.id', '=', 't.created_by')
            ->leftJoin('invoices as inv', 'inv.id', '=', 't.invoice_id')
            ->select('t.*', 'co.name as company_name', 'u.name as by_name', 'inv.number as invoice_number');
    }

    /** Filters from the request, cleaned. $forceCompany pins the company (statement tab). */
    public function filters(Request $r, ?int $forceCompany = null): array
    {
        $sort = array_key_exists((string) $r->query('sort'), self::SORTS) ? (string) $r->query('sort') : 'date';
        $natural = self::SORTS[$sort][1];
        $dir = in_array($r->query('dir'), ['asc', 'desc'], true) ? $r->query('dir') : $natural;
        $num = fn ($v) => is_numeric($v) ? (string) $v : '';
        $date = fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) ? (string) $v : '';

        return [
            'q'       => trim((string) $r->query('q')),
            'source'  => array_key_exists((string) $r->query('source'), self::SOURCES) ? (string) $r->query('source') : '',
            'method'  => array_key_exists((string) $r->query('method'), BookingPayment::METHODS) ? (string) $r->query('method') : '',
            'period'  => array_key_exists((string) $r->query('period'), self::PERIODS) ? (string) $r->query('period') : '',
            'from'    => $date($r->query('from')),
            'to'      => $date($r->query('to')),
            'min'     => $num($r->query('min')),
            'max'     => $num($r->query('max')),
            'company' => $forceCompany ? (string) $forceCompany : $num($r->query('company')),
            'by'      => $num($r->query('by')),
            'proof'   => in_array($r->query('proof'), ['has', 'missing'], true) ? (string) $r->query('proof') : '',
            'invoice' => in_array($r->query('invoice'), ['against', 'general'], true) ? (string) $r->query('invoice') : '',
            'sort'    => $sort,
            'dir'     => $dir,
        ];
    }

    /** [from, to] dates of the chosen period / range, or nulls. Typed dates win over the preset. */
    public function range(array $f): array
    {
        if ($f['from'] || $f['to']) {
            return [$f['from'] ?: null, $f['to'] ?: null];
        }
        $today = today();

        return match ($f['period']) {
            'today'      => [$today->toDateString(), $today->toDateString()],
            '7', '30', '90' => [$today->copy()->subDays((int) $f['period'] - 1)->toDateString(), $today->toDateString()],
            'this_month' => [$today->copy()->startOfMonth()->toDateString(), $today->toDateString()],
            'last_month' => [$today->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(), $today->copy()->subMonthNoOverflow()->endOfMonth()->toDateString()],
            'this_year'  => [$today->copy()->startOfYear()->toDateString(), $today->toDateString()],
            default      => [null, null],
        };
    }

    /** Filtered, not yet sorted. */
    public function filtered(array $f): Builder
    {
        $q = $this->base();
        [$from, $to] = $this->range($f);
        $q->when($from, fn ($x) => $x->where('t.paid_on', '>=', $from))
          ->when($to, fn ($x) => $x->where('t.paid_on', '<=', $to))
          ->when($f['source'], fn ($x) => $x->where('t.kind', $f['source']))
          ->when($f['method'], fn ($x) => $x->where('t.method', $f['method']))
          ->when($f['min'] !== '', fn ($x) => $x->where('t.amount', '>=', (float) $f['min']))
          ->when($f['max'] !== '', fn ($x) => $x->where('t.amount', '<=', (float) $f['max']))
          ->when($f['company'] !== '', fn ($x) => $x->where('t.company_id', (int) $f['company']))
          ->when($f['by'] !== '', fn ($x) => $x->where('t.created_by', (int) $f['by']))
          ->when($f['proof'] === 'has', fn ($x) => $x->where('t.has_proof', 1))
          ->when($f['proof'] === 'missing', fn ($x) => $x->where('t.has_proof', 0))
          ->when($f['invoice'] === 'against', fn ($x) => $x->whereNotNull('t.invoice_id'))
          ->when($f['invoice'] === 'general', fn ($x) => $x->whereNull('t.invoice_id')->whereIn('t.kind', ['sheet_guest', 'sheet_company']));
        if ($f['q'] !== '') {
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            $q->where(fn ($w) => $w->where('t.reference', 'like', $like)->orWhere('t.bank_name', 'like', $like)->orWhere('t.account_holder', 'like', $like)
                ->orWhere('t.party', 'like', $like)->orWhere('t.party_ref', 'like', $like)->orWhere('co.name', 'like', $like)->orWhere('inv.number', 'like', $like));
        }

        return $q;
    }

    public function sorted(Builder $q, array $f): Builder
    {
        [$col] = self::SORTS[$f['sort']];

        return $q->orderBy($col, $f['dir'])->orderByDesc('t.paid_on')->orderByDesc('t.created_at')->orderByDesc('t.id');
    }

    /** Totals of the filtered list and its breakdowns (method, source, month). */
    public function summary(array $f): array
    {
        $base = fn () => $this->filtered($f);
        $row = DB::query()->fromSub($base(), 'x')
            ->selectRaw('COUNT(*) AS n, COALESCE(SUM(amount), 0) AS total, COALESCE(AVG(amount), 0) AS average, COALESCE(MAX(amount), 0) AS largest, COALESCE(SUM(CASE WHEN has_proof = 0 THEN 1 ELSE 0 END), 0) AS no_proof')
            ->first();
        $group = fn (string $col) => DB::query()->fromSub($base(), 'x')->selectRaw("{$col} AS k, COUNT(*) AS n, SUM(amount) AS total")->groupBy('k')->orderByDesc('total')->get()
            ->map(fn ($r) => ['key' => (string) $r->k, 'n' => (int) $r->n, 'total' => round((float) $r->total, 2)]);

        return [
            'n'       => (int) $row->n,
            'total'   => round((float) $row->total, 2),
            'average' => round((float) $row->average, 2),
            'largest' => round((float) $row->largest, 2),
            'no_proof' => (int) $row->no_proof,
            'methods' => $group('method'),
            'sources' => $group('kind'),
            'months'  => $group("DATE_FORMAT(paid_on, '%Y-%m')")->sortBy('key')->values()->take(-12)->values(),
        ];
    }

    /**
     * "Applied to" stay names for the company payments on one page, and for guest payments that are shared between rooms (a payment held by
     * one room has nothing to list): payment id => [names…].
     */
    public function appliedTo(iterable $rows): array
    {
        $rows = collect($rows);
        $ids = $rows->whereIn('kind', ['sheet_company', 'sheet_guest'])->pluck('id')->all();
        if (!$ids) {
            return [];
        }
        $guest = $rows->where('kind', 'sheet_guest')->pluck('id')->flip();

        return PaymentAllocation::whereIn('payment_id', $ids)->orderBy('id')->with('stay:id,guest_name')->get()
            ->groupBy('payment_id')
            ->reject(fn ($g, $id) => $guest->has($id) && $g->count() < 2)
            ->map(fn ($g) => $g->map(fn ($a) => ['name' => $a->stay?->guest_name ?? '—', 'amount' => (float) $a->amount])->values()->all())->all();
    }

    public static function sourceLabel(string $kind): string
    {
        return self::SOURCES[$kind]['label'] ?? $kind;
    }

    public static function methodLabel(?string $m): string
    {
        return BookingPayment::METHODS[$m]['label'] ?? \Illuminate\Support\Str::headline((string) $m);
    }

    /** Where this payment was recorded: [url, route name checked for permission]. */
    public static function origin(object $r): array
    {
        return match ($r->kind) {
            'booking'       => [route('admin.bookings.show', $r->booking_id) . '#payments', 'admin.bookings.show'],
            'lead'          => [route('admin.leads.show', $r->lead_id) . '#lead-payments', 'admin.leads.show'],
            'sheet_guest'   => [route('admin.sheet.index', ['date' => substr((string) $r->paid_on, 0, 10), 'open' => $r->stay_id]), 'admin.sheet.index'],
            default         => [$r->company_id ? route('admin.sheet.companies.show', [$r->company_id, 'view' => 'payments']) : '#', 'admin.sheet.companies.show'],
        };
    }

    /** Private proof file of this payment: [url, route name], or null when it has none. */
    public static function proof(object $r): ?array
    {
        if (!$r->has_proof) {
            return null;
        }

        return match ($r->kind) {
            'booking'       => [route('admin.bookings.payments.proof', [$r->booking_id, $r->id]), 'admin.bookings.payments.proof'],
            'lead'          => [route('admin.leads.payments.proof', [$r->lead_id, $r->id]), 'admin.leads.payments.proof'],
            'sheet_guest'   => [route('admin.sheet.payments.proof', $r->id), 'admin.sheet.payments.proof'],
            default         => $r->company_id ? [route('admin.sheet.companies.payments.proof', [$r->company_id, $r->id]), 'admin.sheet.companies.payments.proof'] : null,
        };
    }

    /** Where to send DELETE to remove this payment: [url, route name]. */
    public static function editTarget(object $r): ?array
    {
        return match ($r->kind) {
            'booking'       => [route('admin.bookings.payments.edit', [$r->booking_id, $r->id]), 'admin.bookings.payments.edit'],
            'lead'          => [route('admin.leads.payments.edit', [$r->lead_id, $r->id]), 'admin.leads.payments.edit'],
            'sheet_guest'   => [route('admin.sheet.payments.edit', [$r->id, '_back' => request()->getRequestUri()]), 'admin.sheet.payments.edit'],
            default         => $r->company_id ? [route('admin.sheet.companies.payments.edit', [$r->company_id, $r->id]), 'admin.sheet.companies.payments.edit'] : null,
        };
    }

    public static function deleteTarget(object $r): ?array
    {
        return match ($r->kind) {
            'booking'       => [route('admin.bookings.payments.destroy', [$r->booking_id, $r->id]), 'admin.bookings.payments.destroy'],
            'lead'          => [route('admin.leads.payments.destroy', [$r->lead_id, $r->id]), 'admin.leads.payments.destroy'],
            'sheet_guest'   => [route('admin.sheet.payments.destroy', $r->id), 'admin.sheet.payments.destroy'],
            default         => $r->company_id ? [route('admin.sheet.companies.payments.destroy', [$r->company_id, $r->id]), 'admin.sheet.companies.payments.destroy'] : null,
        };
    }
}
