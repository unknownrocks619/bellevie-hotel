<?php

namespace App\Services\Inventory;

use App\Models\InvBalance;
use App\Models\InvItem;
use App\Models\InvLocation;
use App\Models\InvPurchaseOrder;
use App\Models\InvPurchaseOrderLine;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Department-wise view of ordering and use, for a month (Reports → Departments).
 *
 * For a location L ("for L" = order lines with "For department" = L, or with no department and delivered to L):
 *  - ordered      order lines for L on orders dated in the month (not drafts or cancelled), before VAT;
 *  - from_orders  goods received for L in the month (net of reversals);
 *  - issued       stock issued or transferred into L in the month by hand (automatic hand-overs from orders excluded);
 *  - used         what L used in the month (a kitchen / banquet / housekeeping uses what arrives, elsewhere stock is used
 *                 when sold, given away or found missing). Unlike UsageForecast, damaged stock is not part of it here;
 *  - wasted       stock of L recorded as damaged or wasted in the month (reversals taken off). At a kitchen, banquet or
 *                 housekeeping that stock had already been counted as used when it arrived;
 *  - pending      still to arrive for L on open orders (today);
 *  - on_hand      L's stock now.
 * Values are in the hotel currency; quantities (items view) in the item's base unit.
 */
class DepartmentReport
{
    private const OPEN = ['pending_approval', 'ordered', 'partial'];
    private const NOT_ORDERED = ['draft', 'cancelled'];

    /** One row per location: name, type, location, ordered, from_orders, issued, used, wasted, pending, on_hand (values). */
    public function summary(CarbonInterface $start, CarbonInterface $end): array
    {
        $ordered = $this->orderLines(null)->whereNotIn('po.status', self::NOT_ORDERED)
            ->whereBetween('po.order_date', [$start->toDateString(), $end->toDateString()])->get();
        $pending = $this->orderLines(null)->whereIn('po.status', self::OPEN)->get();
        $fromOrders = $this->fromOrders($start, $end)->selectRaw('COALESCE(dl.department_id, m.location_id) as loc, SUM(m.value) as v')->groupBy('loc')->pluck('v', 'loc');
        $issued = $this->issued($start, $end)->selectRaw('m.location_id as loc, SUM(m.value) as v')->groupBy('loc')->pluck('v', 'loc');
        $used = UsageForecast::movements($start, $end)->groupBy('loc')
            ->selectRaw('m.location_id as loc, SUM(' . $this->usedSql('m.value') . ') as v, SUM(' . $this->wastedSql('m.value') . ') as w')->get()->keyBy('loc');
        $onHand = InvBalance::groupBy('location_id')->selectRaw('location_id, SUM(value) as v')->pluck('v', 'location_id');

        $rows = [];
        foreach (InvLocation::ordered()->get() as $l) {
            $row = [
                'location' => $l, 'name' => $l->name, 'type' => $l->type,
                'ordered' => round($ordered->where('for_loc', $l->id)->sum(fn ($r) => $this->lineValue($r, (float) $r->qty)), 2),
                'from_orders' => round((float) ($fromOrders[$l->id] ?? 0), 2),
                'issued' => round((float) ($issued[$l->id] ?? 0), 2),
                'used' => round((float) ($used[$l->id]->v ?? 0), 2),
                'wasted' => round((float) ($used[$l->id]->w ?? 0), 2),
                'pending' => round($pending->where('for_loc', $l->id)->sum(fn ($r) => $this->lineValue($r, $this->pendingQty($r))), 2),
                'on_hand' => round((float) ($onHand[$l->id] ?? 0), 2),
            ];
            // Active departments always show; stores and inactive locations only when something happened there.
            $busy = (bool) array_filter(array_slice($row, 3));
            if ($busy || ($l->is_active && $l->type !== 'store')) {
                $rows[] = $row;
            }
        }
        return $rows;
    }

    /** One row per item for $location: item, ordered, from_orders, issued, used, wasted, pending, on_hand (base qty), and the *_value of the last three. */
    public function items(InvLocation $location, CarbonInterface $start, CarbonInterface $end): array
    {
        $id = $location->id;
        $ordered = $this->orderLines($id)->whereNotIn('po.status', self::NOT_ORDERED)
            ->whereBetween('po.order_date', [$start->toDateString(), $end->toDateString()])
            ->get()->groupBy('item_id')->map(fn ($rows) => $rows->sum('qty'));
        $pending = $this->orderLines($id)->whereIn('po.status', self::OPEN)->get()
            ->groupBy('item_id')->map(fn ($rows) => $rows->sum(fn ($r) => $this->pendingQty($r)));
        $fromOrders = $this->fromOrders($start, $end)->whereRaw('COALESCE(dl.department_id, m.location_id) = ?', [$id])
            ->groupBy('m.item_id')->selectRaw('m.item_id, SUM(m.qty) as q')->pluck('q', 'item_id');
        $issued = $this->issued($start, $end)->where('m.location_id', $id)->groupBy('m.item_id')->selectRaw('m.item_id, SUM(m.qty) as q')->pluck('q', 'item_id');
        $used = UsageForecast::movements($start, $end, $id)->groupBy('m.item_id')
            ->selectRaw('m.item_id, SUM(' . $this->usedSql('m.qty') . ') as q, SUM(' . $this->usedSql('m.value') . ') as v, '
                . 'SUM(' . $this->wastedSql('m.qty') . ') as wq, SUM(' . $this->wastedSql('m.value') . ') as wv')->get()->keyBy('item_id');
        $balances = InvBalance::where('location_id', $id)->get()->keyBy('item_id');

        $ids = collect([$ordered, $pending, $fromOrders, $issued])->flatMap(fn ($c) => $c->keys())
            ->merge($used->keys())->merge($balances->filter(fn ($b) => (float) $b->qty != 0)->keys())->unique();
        $items = InvItem::with('category')->whereIn('id', $ids)->orderBy('name')->get();

        return $items->map(fn (InvItem $i) => [
            'item' => $i,
            'ordered' => round((float) ($ordered[$i->id] ?? 0), 3),
            'from_orders' => round((float) ($fromOrders[$i->id] ?? 0), 3),
            'issued' => round((float) ($issued[$i->id] ?? 0), 3),
            'used' => round((float) ($used[$i->id]->q ?? 0), 3),
            'used_value' => round((float) ($used[$i->id]->v ?? 0), 2),
            'wasted' => round((float) ($used[$i->id]->wq ?? 0), 3),
            'wasted_value' => round((float) ($used[$i->id]->wv ?? 0), 2),
            'pending' => round((float) ($pending[$i->id] ?? 0), 3),
            'on_hand' => round((float) ($balances[$i->id]->qty ?? 0), 3),
            'on_hand_value' => round((float) ($balances[$i->id]->value ?? 0), 2),
        ])->filter(fn ($r) => $r['ordered'] || $r['from_orders'] || $r['issued'] || $r['used'] || $r['wasted'] || $r['pending'] || $r['on_hand'])->values()->all();
    }

    /**
     * Order lines for $location: ordered in the month, or still pending. Each: po, line, item, ordered, received,
     * rejected, pending (base qty), value (hotel currency, before VAT).
     */
    public function orders(InvLocation $location, CarbonInterface $start, CarbonInterface $end): array
    {
        $rows = $this->orderLines($location->id)->whereNotIn('po.status', self::NOT_ORDERED)
            ->where(fn ($q) => $q->whereBetween('po.order_date', [$start->toDateString(), $end->toDateString()])->orWhereIn('po.status', self::OPEN))
            ->orderByDesc('po.order_date')->orderByDesc('po.id')->get();
        $pos = InvPurchaseOrder::with('supplier')->whereIn('id', $rows->pluck('purchase_order_id'))->get()->keyBy('id');
        $lines = InvPurchaseOrderLine::with('item')->whereIn('id', $rows->pluck('id'))->get()->keyBy('id');

        return $rows->map(fn ($r) => [
            'po' => $pos[$r->purchase_order_id], 'line' => $lines[$r->id], 'item' => $lines[$r->id]->item,
            'ordered' => (float) $r->qty, 'received' => (float) $r->received_qty, 'rejected' => (float) $r->rejected_qty,
            'pending' => in_array($r->status, self::OPEN, true) ? $this->pendingQty($r) : 0.0,
            'value' => round($this->lineValue($r, (float) $r->qty), 2),
        ])->values()->all();
    }

    /* ---------- queries ---------- */

    /** Signed wasted quantity / value per movement, as SQL (positive = thrown away). */
    private function wastedSql(string $column): string
    {
        return "(CASE WHEN (CASE WHEN m.kind = 'reversal' THEN m.reason ELSE m.kind END) = 'wastage' THEN -$column ELSE 0 END)";
    }

    /** UsageForecast's "used", without the wastage it counts outside kitchens: that has its own column here. */
    private function usedSql(string $column): string
    {
        $points = "'" . implode("','", UsageForecast::CONSUMPTION_TYPES) . "'";

        return '(' . UsageForecast::usedSql($column) . " - (CASE WHEN l.type NOT IN ($points) THEN " . $this->wastedSql($column) . ' ELSE 0 END))';
    }

    /** PO lines with their order and the location they are for (`for_loc`), optionally for one location only. */
    private function orderLines(?int $location): Builder
    {
        return DB::table('inv_purchase_order_lines as pl')
            ->join('inv_purchase_orders as po', 'po.id', '=', 'pl.purchase_order_id')
            ->select('pl.*', 'po.status', 'po.currency', 'po.exchange_rate', 'po.order_date')
            ->selectRaw('COALESCE(pl.department_id, po.location_id) as for_loc')
            ->when($location, fn ($q) => $q->whereRaw('COALESCE(pl.department_id, po.location_id) = ?', [$location]));
    }

    /** Goods received from orders in the period (GRN movements, reversals included), with the GRN line. */
    private function fromOrders(CarbonInterface $start, CarbonInterface $end): Builder
    {
        return DB::table('inv_movements as m')
            ->join('inv_document_lines as dl', 'dl.id', '=', 'm.document_line_id')
            ->whereNotNull('dl.po_line_id')
            ->whereRaw("(CASE WHEN m.kind = 'reversal' THEN m.reason ELSE m.kind END) = 'purchase'")
            ->whereBetween('m.moved_on', [$start->toDateString(), $end->toDateString()]);
    }

    /** Stock moved into a location by hand (issues and transfers in, reversals included), not the automatic hand-overs. */
    private function issued(CarbonInterface $start, CarbonInterface $end): Builder
    {
        return DB::table('inv_movements as m')
            ->join('inv_documents as d', 'd.id', '=', 'm.document_id')
            ->leftJoin('inv_documents as undone', 'undone.id', '=', 'd.reverses_id')
            ->whereNull('d.parent_id')->whereNull('undone.parent_id')   // nor the reversal of a hand-over
            ->whereRaw("(CASE WHEN m.kind = 'reversal' THEN m.reason ELSE m.kind END) IN ('issue_in', 'transfer_in')")
            ->whereBetween('m.moved_on', [$start->toDateString(), $end->toDateString()]);
    }

    private function pendingQty(object $r): float
    {
        return max(0, round((float) $r->qty - (float) $r->received_qty - (float) $r->rejected_qty, 3));
    }

    /** Value of $qty (base) of an order line in the hotel currency, before VAT (0 when the order's rate is unknown). */
    private function lineValue(object $r, float $qty): float
    {
        if ((float) $r->qty <= 0) {
            return 0;
        }
        $home = app(ExchangeRates::class)->home();
        $rate = !$r->currency || strtoupper($r->currency) === $home ? 1.0 : (float) ($r->exchange_rate ?? 0);
        return (float) $r->amount * $qty / (float) $r->qty * $rate;
    }
}
