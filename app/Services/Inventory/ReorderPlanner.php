<?php

namespace App\Services\Inventory;

use App\Models\InvBalance;
use App\Models\InvItem;
use App\Models\InvLocation;
use App\Models\InvPurchaseOrder;
use App\Models\InvPurchaseOrderLine;

/**
 * Items at or below their reorder level in the default store, with a suggested order in whole
 * order units (InvItem::orderUnit()) up to par: ceil((par − balance − already on order) / order unit size).
 */
class ReorderPlanner
{
    /** supplier_id (0 = none) => ['supplier' => ?InvSupplier, 'lines' => [...], 'total' => float] */
    public function suggestions(): array
    {
        $store = InvLocation::defaultStore();
        if (!$store) {
            return [];
        }
        $items = InvItem::active()->where('reorder_level', '>', 0)->with(['supplier', 'levels', 'category'])->orderBy('name')->get();
        $balances = InvBalance::where('location_id', $store->id)->pluck('qty', 'item_id');
        $onOrder = $this->onOrder($store->id);

        $groups = [];
        foreach ($items as $item) {
            $balance = (float) ($balances[$item->id] ?? 0);
            if ($balance > $item->reorderBase($store->id) + 0.0005) {
                continue;
            }
            [, $unitName, $factor] = $item->orderUnit();
            $incoming = (float) ($onOrder[$item->id] ?? 0);
            $need = $item->parBase($store->id) - $balance - $incoming;
            $suggested = $need > 0 ? (int) ceil(round($need / $factor, 6)) : 0;
            $price = $item->last_cost ?: $item->avg_cost;

            $sid = (int) $item->default_supplier_id;
            $groups[$sid] ??= ['supplier' => $item->supplier, 'lines' => [], 'total' => 0.0];
            $groups[$sid]['lines'][] = [
                'item' => $item, 'balance' => $balance, 'on_order' => $incoming, 'suggested' => $suggested, 'unit_name' => $unitName,
                'unit_price' => round($price * $factor, 2), 'amount' => round($suggested * $price * $factor, 2),
            ];
            $groups[$sid]['total'] += round($suggested * $price * $factor, 2);
        }
        ksort($groups);
        return $groups;
    }

    public function count(): int
    {
        return array_sum(array_map(fn ($g) => count($g['lines']), $this->suggestions()));
    }

    /** Base qty still pending on open purchase orders delivering to the location, per item. */
    private function onOrder(int $locationId): array
    {
        return InvPurchaseOrderLine::query()
            ->whereHas('order', fn ($q) => $q->where('location_id', $locationId)->whereIn('status', ['pending_approval', 'ordered', 'partial']))
            ->get()->groupBy('item_id')->map(fn ($lines) => $lines->sum(fn ($l) => $l->pendingQty()))->all();
    }
}
