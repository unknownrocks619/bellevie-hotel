<?php

namespace App\Services\Sheet;

use App\Models\Company;
use App\Models\Sheet\Payment;
use App\Models\Sheet\Stay;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The numbers behind Company Statements: every stay of a company with its figures and age, and the totals, ageing and
 * monthly collections built from them. Money is computed from stays (Stay::figures), never stored.
 */
class CompanyStatements
{
    /** A balance older than this many days (counted from check-out) is "overdue". */
    public const OVERDUE_DAYS = 30;

    /** Ageing buckets of what is owed. In-house guests are "current": they have not left, so nothing is late yet. */
    public const BUCKETS = ['current' => 'In house', 'd30' => '0–30 days', 'd60' => '31–60 days', 'd90' => '61–90 days', 'd90p' => 'Over 90 days'];

    /** Stays that count on a statement: not cancelled and not only booked. */
    public function query(?Company $company = null, ?int $buildingId = null): Builder
    {
        return Stay::with(['room.building', 'company', 'charges', 'allocations.payment', 'factures', 'invoices'])
            ->whereNotIn('status', ['cancelled', 'reserved'])
            ->when($company, fn ($q) => $q->where('company_id', $company->id), fn ($q) => $q->whereNotNull('company_id'))
            ->when($buildingId, fn ($q) => $q->whereHas('room', fn ($r) => $r->where('building_id', $buildingId)));
    }

    /** @return array{0: string, 1: int} ageing bucket and age in days of what a stay still owes */
    public static function age(Stay $stay, Carbon $asOf): array
    {
        if ($stay->status === 'in_house') {
            return ['current', 0];
        }
        $end = $stay->checked_out_on ?? $stay->planned_departure ?? $stay->arrival_date;
        $days = max(0, (int) $end->copy()->startOfDay()->diffInDays($asOf->copy()->startOfDay()));

        return [match (true) { $days <= 30 => 'd30', $days <= 60 => 'd60', $days <= 90 => 'd90', default => 'd90p' }, $days];
    }

    /**
     * One row per stay. By default the figures are the stay so far, up to `$asOf` (what every other screen uses). With `$whole` a guest who is
     * still in the house is counted to their planned departure instead (Stay::plannedEnd(): checked-out guests keep their real check-out, an
     * overdue guest or one with no planned date is counted up to `$asOf`). `$picked` says `$asOf` is a day somebody picked in the "As of" box,
     * not just today. Every row carries both: 'fig' is what the page shows, 'sofar' is the stay up to `$asOf`, which is what a payment may cover
     * (Quick Pay and the company payment dialog refuse more than that), and 'end' is the planned departure the row was counted to, or null.
     *
     * @return Collection<int, array{stay: Stay, fig: array, sofar: array, end: ?Carbon, bucket: ?string, age: ?int, state: string, invoices: Collection, invoiced_amount: ?float, unbilled: float, billing: string}>
     */
    public function rows(Collection $stays, Carbon $asOf, bool $whole = false, bool $picked = false): Collection
    {
        $billing = app(\App\Services\StayBilling::class);

        return $stays->map(function (Stay $s) use ($asOf, $billing, $whole, $picked) {
            $sofar = $s->figures($asOf);
            $end = $whole ? $s->plannedEnd($picked ? $asOf : null) : null;
            $fig = $end ? $s->figures($asOf, $end) : $sofar;
            $owes = $fig['due'] > 0.004;
            [$bucket, $age] = $owes ? self::age($s, $asOf) : [null, null];
            $state = match (true) {
                $fig['due'] < -0.004 => 'credit',
                !$owes => 'settled',
                $age !== null && $age > self::OVERDUE_DAYS => 'overdue',
                $s->status === 'in_house' => 'inhouse',
                default => 'owing',
            };

            // The invoices this stay is billed on (a deleted one frees what it billed), and what is left to bill today.
            $invoices = $s->loadMissing('invoices')->invoices->sortBy([['issue_date', 'asc'], ['id', 'asc']])->values();
            $left = $billing->unbilled($s)['total'];

            return ['stay' => $s, 'fig' => $fig, 'sofar' => $sofar, 'end' => $end, 'bucket' => $bucket, 'age' => $age, 'state' => $state, 'invoices' => $invoices,
                'invoiced_amount' => $invoices->isNotEmpty() ? round((float) $invoices->sum('pivot.amount'), 2) : null,
                'unbilled' => $left, 'billing' => $invoices->isEmpty() ? 'none' : ($left > 0.004 ? 'part' : 'full')];
        })->values();
    }

    /** Totals, ageing and dates for a set of rows. */
    public function summarise(Collection $rows): array
    {
        $buckets = array_fill_keys(array_keys(self::BUCKETS), 0.0);
        foreach ($rows as $r) {
            if ($r['bucket']) {
                $buckets[$r['bucket']] += $r['fig']['due'];
            }
        }
        $owing = $rows->filter(fn ($r) => $r['fig']['due'] > 0.004);
        $lastPaid = $rows->flatMap(fn ($r) => $r['stay']->allocations)->map->payment->filter()->max('paid_on');
        $oldest = $owing->sortByDesc(fn ($r) => $r['age'] ?? 0)->first();

        return [
            'stays'       => $rows->count(),
            'open'        => $rows->filter(fn ($r) => $r['stay']->status === 'in_house')->count(),
            'billed'      => round($rows->sum(fn ($r) => $r['fig']['total']), 2),
            'room'        => round($rows->sum(fn ($r) => $r['fig']['room']), 2),
            'extras'      => round($rows->sum(fn ($r) => $r['fig']['charges']), 2),
            'paid'        => round($rows->sum(fn ($r) => $r['fig']['paid']), 2),
            'outstanding' => round($owing->sum(fn ($r) => $r['fig']['due']), 2),
            'due_sofar'   => round($rows->sum(fn ($r) => max(0, ($r['sofar'] ?? $r['fig'])['due'])), 2),   // what is due for the nights up to the day looked at (the part a payment can cover today)
            'credit'    => round(-$rows->filter(fn ($r) => $r['fig']['due'] < -0.004)->sum(fn ($r) => $r['fig']['due']), 2),
            'owing_stays' => $owing->count(),
            'overdue'     => round($owing->filter(fn ($r) => ($r['age'] ?? 0) > self::OVERDUE_DAYS)->sum(fn ($r) => $r['fig']['due']), 2),
            'buckets'     => array_map(fn ($v) => round($v, 2), $buckets),
            'oldest_age'  => $oldest['age'] ?? null,
            'oldest_from' => $owing->min(fn ($r) => $r['stay']->arrival_date),
            'last_paid'   => $lastPaid,
        ];
    }

    /** Money received per month for the last $months months (oldest first), for one company or all of them. */
    public function collectedByMonth(Company|array|null $scope = null, int $months = 6, ?Carbon $until = null): array
    {
        $end = ($until ?? today())->copy()->startOfMonth();
        $out = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $m = $end->copy()->subMonths($i);
            $out[$m->format('Y-m')] = ['label' => $m->format('M'), 'month' => $m->format('M Y'), 'amount' => 0.0, 'count' => 0];
        }
        $from = $end->copy()->subMonths($months - 1);
        Payment::query()->whereNotNull('company_id')->when($scope, fn ($q) => $scope instanceof Company ? $q->where('company_id', $scope->id) : $q->whereIn('company_id', $scope))
            ->whereBetween('paid_on', [$from->toDateString(), $end->copy()->endOfMonth()->toDateString()])->get(['amount', 'paid_on'])
            ->each(function ($p) use (&$out) {
                $k = $p->paid_on->format('Y-m');
                if (isset($out[$k])) {
                    $out[$k]['amount'] += (float) $p->amount;
                    $out[$k]['count']++;
                }
            });

        return array_values($out);
    }
}
