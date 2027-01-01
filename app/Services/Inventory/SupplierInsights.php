<?php

namespace App\Services\Inventory;

use App\Models\InvItem;
use App\Models\InvPurchaseOrder;
use App\Models\InvSupplier;
use App\Support\DepartmentLimit;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The insight cards on the supplier page. Each card has its own permission extra under
 * "Purchase orders & suppliers" (SECTIONS), so staff see only what they were given.
 * Only posted entries count; reversed ones are left out.
 * Amounts: the supplier's currency (what was on the bills) and the hotel currency (what it cost the hotel).
 */
class SupplierInsights
{
    /** card => permission extra on inventory_purchases. */
    public const SECTIONS = [
        'spend' => 'supplier_spend',
        'delivery' => 'supplier_delivery',
        'prices' => 'supplier_prices',
        'orders' => 'supplier_orders',
    ];

    private ?DepartmentLimit $limit = null;

    /** The same cards counting only what was ordered and bought for a limited person's departments. */
    public function within(DepartmentLimit $limit): static
    {
        $copy = clone $this;
        $copy->limit = $limit->active() ? $limit : null;

        return $copy;
    }

    /** Purchases minus returns: this month, last 12 months, per month (hotel currency) and open orders. */
    public function spend(InvSupplier $supplier): array
    {
        $today = Carbon::today();
        $first = $today->copy()->startOfMonth()->subMonths(11);

        // Hotel-currency value per entry from its movements; the bill amount = that value ÷ the entry's rate.
        // Limited: the movements are at the delivery location, so their own lines are summed instead.
        $docs = DB::table('inv_documents as d')
            ->where('d.supplier_id', $supplier->id)->where('d.status', 'posted')->whereIn('d.type', ['purchase', 'purchase_return'])
            ->where('d.doc_date', '>=', $first->toDateString())
            ->groupBy('d.id', 'd.doc_date', 'd.exchange_rate');
        $docs = $this->limit
            ? $this->ownLines($docs->join('inv_document_lines as l', 'l.document_id', '=', 'd.id'))
                ->selectRaw("d.doc_date, d.exchange_rate, SUM(CASE WHEN d.type = 'purchase_return' THEN -l.amount ELSE l.amount END) as home")->get()
            : $docs->join('inv_movements as m', 'm.document_id', '=', 'd.id')->selectRaw('d.doc_date, d.exchange_rate, SUM(m.value) as home')->get();

        $monthKeys = [];
        $labels = [];
        for ($i = 0; $i < 12; $i++) {
            $m = $first->copy()->addMonths($i);
            $monthKeys[$m->format('Y-m')] = $i;
            $labels[] = $m->format('M');
        }
        $series = array_fill(0, 12, 0.0);
        $year = $yearHome = $month = $monthHome = 0.0;
        foreach ($docs as $d) {
            $home = (float) $d->home;
            $bill = $home / ((float) $d->exchange_rate ?: 1);
            $year += $bill;
            $yearHome += $home;
            $ym = substr((string) $d->doc_date, 0, 7);
            $series[$monthKeys[$ym]] = round($series[$monthKeys[$ym]] + $home, 2);
            if ($ym === $today->format('Y-m')) {
                $month += $bill;
                $monthHome += $home;
            }
        }

        $open = $this->orders($supplier)->whereIn('status', ['pending_approval', 'ordered', 'partial'])->with('lines')->get();
        $this->limit?->trimEach($open);
        $openValue = $open->sum(fn ($po) => $po->lines->sum(fn ($l) => max(0, $l->qty - $l->received_qty - $l->rejected_qty)
            / ($l->unit_factor ?: 1) * $l->unit_price));

        return [
            'currency' => $this->currency($supplier),
            'month' => round($month, 2), 'month_home' => round($monthHome, 2),
            'year' => round($year, 2), 'year_home' => round($yearHome, 2),
            'open_orders' => $open->count(), 'open_value' => round($openValue, 2),
            'chart' => ['type' => 'bar', 'unit' => 'money', 'symbol' => ExchangeRates::symbol(), 'labels' => $labels,
                'series' => [['label' => 'Bought', 'data' => $series, 'color' => '#257de0']]],
        ];
    }

    /** Orders placed in the last 12 months: lead time, on time, fill rate, rejected share. */
    public function delivery(InvSupplier $supplier): array
    {
        $pos = $this->orders($supplier)->whereNotIn('status', ['draft', 'cancelled'])
            ->where('order_date', '>=', Carbon::today()->subYear()->toDateString())->with('lines')->get();
        $this->limit?->trimEach($pos);
        $firstReceipt = DB::table('inv_documents')->whereIn('purchase_order_id', $pos->pluck('id'))
            ->where('status', 'posted')->where('type', 'purchase')
            ->groupBy('purchase_order_id')->selectRaw('purchase_order_id, MIN(doc_date) as first')->pluck('first', 'purchase_order_id');

        $leads = [];
        $onTime = $dated = 0;
        foreach ($pos as $po) {
            if (!isset($firstReceipt[$po->id])) {
                continue;
            }
            $arrived = Carbon::parse($firstReceipt[$po->id]);
            $leads[] = $po->order_date->diffInDays($arrived);
            if ($po->expected_date) {
                $dated++;
                $onTime += $arrived->lte($po->expected_date) ? 1 : 0;
            }
        }

        $finished = $pos->whereIn('status', ['partial', 'received', 'closed_short'])->flatMap->lines;
        $ordered = $finished->sum('qty');
        $received = $finished->sum('received_qty');
        $rejected = $finished->sum('rejected_qty');

        return [
            'orders' => $pos->count(),
            'received_orders' => count($leads),
            'lead_days' => $leads ? round(array_sum($leads) / count($leads), 1) : null,
            'on_time_pct' => $dated ? round($onTime / $dated * 100, 1) : null,
            'fill_pct' => $ordered > 0 ? round($received / $ordered * 100, 1) : null,
            'rejected_pct' => $received + $rejected > 0 ? round($rejected / ($received + $rejected) * 100, 1) : null,
        ];
    }

    /**
     * Items bought most (by cost), with the last and previous price per purchase unit in the supplier's
     * currency: [item, unit, last, previous, change_pct, last_date].
     */
    public function prices(InvSupplier $supplier, int $limit = 6): array
    {
        $lines = $this->ownLines(DB::table('inv_document_lines as l')->join('inv_documents as d', 'd.id', '=', 'l.document_id'))
            ->where('d.supplier_id', $supplier->id)->where('d.status', 'posted')->where('d.type', 'purchase')
            ->whereNotNull('l.unit_price')->where('l.unit_factor', '>', 0)
            ->orderByDesc('d.doc_date')->orderByDesc('d.id')
            ->get(['l.item_id', 'l.unit_price', 'l.unit_factor', 'l.amount', 'd.doc_date', 'd.currency'])->groupBy('item_id');

        $items = InvItem::whereIn('id', $lines->keys())->get()->keyBy('id');
        $rows = [];
        foreach ($lines as $itemId => $list) {
            $item = $items[$itemId] ?? null;
            if (!$item) {
                continue;
            }
            $unit = $item->purchase_unit_factor ?: 1;
            $latest = $list->first();
            $same = $list->where('currency', $latest->currency)->values(); // never compare across currencies
            $per = fn ($l) => (float) $l->unit_price / (float) $l->unit_factor * $unit;
            $last = $per($latest);
            $prev = $same->count() > 1 ? $per($same[1]) : null;
            $rows[] = [
                'item' => $item, 'unit' => $item->purchase_unit_name ?: $item->base_unit,
                'last' => round($last, 4), 'previous' => $prev === null ? null : round($prev, 4),
                'change_pct' => $prev ? round(($last - $prev) / $prev * 100, 1) : null,
                'last_date' => Carbon::parse($latest->doc_date), 'spend' => (float) $list->sum('amount'),
            ];
        }
        usort($rows, fn ($a, $b) => $b['spend'] <=> $a['spend']);

        return array_slice($rows, 0, $limit);
    }

    public function recentOrders(InvSupplier $supplier, int $limit = 5)
    {
        $orders = $this->orders($supplier)->latest('order_date')->latest('id')->take($limit)->get();
        $this->limit?->trimEach($orders);

        return $orders;
    }

    /** The supplier's orders this person may see. */
    private function orders(InvSupplier $supplier): Builder
    {
        $q = InvPurchaseOrder::where('supplier_id', $supplier->id);

        return $this->limit ? $this->limit->orders($q) : $q;
    }

    /** Lines joined as `l` with their document `d`: for someone limited, only those for their departments. */
    private function ownLines(\Illuminate\Database\Query\Builder $q): \Illuminate\Database\Query\Builder
    {
        return $this->limit ? $q->whereIn(DB::raw('COALESCE(l.department_id, d.to_location_id, d.from_location_id)'), $this->limit->ids()) : $q;
    }

    public function currency(InvSupplier $supplier): string
    {
        return strtoupper($supplier->currency ?: app(ExchangeRates::class)->home());
    }
}
