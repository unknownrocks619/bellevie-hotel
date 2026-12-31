<?php

namespace App\Http\Controllers\Admin\Inventory;

use App\Http\Controllers\Controller;
use App\Models\InvBalance;
use App\Models\InvCategory;
use App\Models\InvItem;
use App\Models\User;

/** Shared helpers for the inventory admin controllers. */
abstract class InventoryController extends Controller
{
    protected function user(): User
    {
        return auth()->user();
    }

    protected function can(string $module, string $action): bool
    {
        return $this->user()->hasPermission($module, $action);
    }

    /** Cost prices and stock values are hidden from staff without inventory_stock.see_costs. */
    protected function seeCosts(): bool
    {
        return $this->can('inventory_stock', 'see_costs');
    }

    /**
     * Items for the JS line editor (public/js/inventory.js): id, name, unit choices, stock available at
     * $locationId (null = not checked), last purchase price per purchase unit and average cost per base unit.
     */
    protected function itemOptions(?int $locationId = null, ?array $groups = null, bool $withCosts = true, ?array $ids = null): array
    {
        // With $ids (the items already on a form's lines): just those, active or not. Others are searched for
        // as the user types (ItemSearchController), so a form never carries the whole item list.
        if ($ids !== null && !$ids) {
            return [];
        }
        $items = InvItem::with('category')->orderBy('name')
            ->when($ids === null, fn ($q) => $q->active())
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
            ->when($groups, fn ($q) => $q->whereHas('category', fn ($c) => $c->whereIn('group', $groups)))
            ->get();
        return $this->itemPayloads($items, $locationId, $withCosts);
    }

    /** id, name, sku, category, unit choices, stock available at $locationId (null = not shown), last price and cost. */
    protected function itemPayloads($items, ?int $locationId, bool $withCosts): array
    {
        $balances = $locationId ? InvBalance::where('location_id', $locationId)->whereIn('item_id', $items->pluck('id'))->pluck('qty', 'item_id') : collect();
        return $items->map(fn (InvItem $i) => [
            'id' => $i->id,
            'name' => $i->name,
            'sku' => $i->sku,
            'category' => $i->category?->name,
            'units' => $i->unitChoices(),
            'keeps_record' => (bool) $i->keeps_record,
            'available' => $locationId ? (float) ($balances[$i->id] ?? 0) : null,
            'price' => $withCosts ? round($i->last_cost * ($i->purchase_unit_factor ?: 1), 2) : null,
            'cost' => $withCosts ? (float) $i->avg_cost : null,
        ])->values()->all();
    }

    /** Item ids on a form's lines: the submitted ones after a failed save, else the saved lines. */
    protected function lineItemIds($savedLines): array
    {
        $old = old('lines');
        $ids = is_array($old) ? array_column($old, 'item_id') : collect($savedLines)->pluck('item_id')->all();
        return array_values(array_unique(array_filter(array_map('intval', $ids))));
    }

    protected function categories()
    {
        return InvCategory::active()->ordered()->get();
    }

    protected static function money(?float $n): string
    {
        return \App\Services\Inventory\ExchangeRates::symbol() . number_format((float) $n, 2);
    }
}
