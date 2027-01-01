<?php

namespace App\Http\Controllers\Admin\Inventory;

use App\Http\Controllers\Controller;
use App\Models\InvBalance;
use App\Models\InvCategory;
use App\Models\InvItem;
use App\Models\User;
use App\Support\DepartmentLimit;
use Illuminate\Validation\ValidationException;

/** Shared helpers for the inventory admin controllers. */
abstract class InventoryController extends Controller
{
    protected function user(): User
    {
        return auth()->user();
    }

    protected const DEPARTMENT_MESSAGES = [
        'lines.*.item_id.in' => 'That item is not set up for your department.',
        'lines.*.department_id.required' => 'Choose which department each item is for.',
        'lines.*.department_id.in' => 'You can only order or enter stock for your own departments.',
    ];

    /** A line's "For department": free for everyone; one of their own, and required, for someone limited. */
    protected function departmentRules(DepartmentLimit $limit): array
    {
        return $limit->active()
            ? ['required', 'integer', \Illuminate\Validation\Rule::in($limit->ids())]
            : ['nullable', 'exists:inv_locations,id'];
    }

    /** A line's item for someone limited: one of their departments', or one the record being changed already has. */
    protected function itemRules(DepartmentLimit $limit, $savedLines = []): array
    {
        $rules = ['required', 'exists:inv_items,id'];

        return $limit->active() ? [...$rules, \Illuminate\Validation\Rule::in($this->usableItemIds($limit, $savedLines))] : $rules;
    }

    private function usableItemIds(DepartmentLimit $limit, $savedLines): array
    {
        return $limit->items(InvItem::query())->pluck('id')->merge(collect($savedLines)->pluck('item_id'))
            ->map(fn ($id) => (int) $id)->all();
    }

    /** What "Only their own departments" lets this person see and change. */
    protected function limit(): DepartmentLimit
    {
        return DepartmentLimit::for($this->user());
    }

    /** The limit for a form that writes: someone with no department can't order or enter anything. */
    protected function limitForWriting(): DepartmentLimit
    {
        $limit = $this->limit();
        if ($limit->active() && !$limit->ids()) {
            throw ValidationException::withMessages(['lines' => 'You have not been given a department yet, so you cannot order or enter stock. Ask your administrator.']);
        }

        return $limit;
    }

    /** Validation rule for a location field of a limited person: theirs, or also a store when goods may come from or go to one. */
    protected function locationRule(DepartmentLimit $limit, bool $storeToo): \Closure
    {
        return function (string $attribute, $value, \Closure $fail) use ($limit, $storeToo) {
            if (!($storeToo ? $limit->mayUse((int) $value) : $limit->has((int) $value))) {
                $fail($storeToo ? 'Choose a store or one of your own departments.' : 'Choose one of your own departments.');
            }
        };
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
            ->when($ids === null, fn ($q) => $this->limit()->items($q->active()))
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
            ->when($groups, fn ($q) => $q->whereHas('category', fn ($c) => $c->whereIn('group', $groups)))
            ->get();
        return $this->itemPayloads($items, $locationId, $withCosts);
    }

    /** id, name, sku, category, unit choices, stock available at $locationId (null = not shown), last price and cost. */
    protected function itemPayloads($items, ?int $locationId, bool $withCosts): array
    {
        if ($locationId && !$this->limit()->has($locationId)) {
            $locationId = null;   // what another location holds is not theirs to see
        }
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
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

        // A refused form comes back with what was sent: never name an item that isn't theirs.
        return is_array($old) && $this->limit()->active()
            ? array_values(array_intersect($ids, $this->usableItemIds($this->limit(), $savedLines))) : $ids;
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
