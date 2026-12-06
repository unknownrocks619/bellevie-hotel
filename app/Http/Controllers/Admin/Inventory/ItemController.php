<?php

namespace App\Http\Controllers\Admin\Inventory;

use App\Models\InvItem;
use App\Models\InvItemLocation;
use App\Models\InvLocation;
use App\Models\InvMovement;
use App\Models\InvPurchaseOrderLine;
use App\Models\InvSupplier;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Item master: units, liquor details, reorder / par levels (store-wide and per location), item card. */
class ItemController extends InventoryController
{
    use ImportsCsv;

    protected function importConfig(): array
    {
        return [
            'what' => 'items', 'singular' => 'item', 'title' => 'Import items', 'columns' => \App\Services\Inventory\ItemImporter::COLUMNS,
            'withDate' => true,
            'examples' => [
                ['Basmati rice', 'RICE-25', 'Dry store', 'food', 'g', 'kg', '1000', 'Bag 25 kg', '25000', '10', '40', 'Grain Co', '30', '2.40', 'Main Store'],
                ['Basmati rice', 'RICE-25', '', '', '', '', '', '', '', '', '', '', '5', '2.40', 'Kitchen'],
                ['Black Label 750 ml', 'JW-BL', 'Whisky', 'liquor', 'ml', 'Bottle', '750', 'Case of 12', '9000', '6', '18', 'Spirits Ltd', '12', '28', 'Pool Bar'],
                ['Hand soap', '', 'Guest supplies', 'housekeeping', 'pcs', '', '', 'Box of 50', '50', '', '', '', '', '', ''],
            ],
            'runner' => fn (string $path, Request $r) => app(\App\Services\Inventory\ItemImporter::class)
                ->import($path, $r->user(), $r->input('date'), $r->file('file')->getClientOriginalName()),
        ];
    }

    public function index(Request $request)
    {
        $items = InvItem::query()->with(['category', 'supplier'])
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%' . $request->q . '%')->orWhere('sku', 'like', '%' . $request->q . '%')))
            ->when($request->filled('category'), fn ($q) => $q->where('category_id', $request->category))
            ->when($request->query('status') === 'inactive', fn ($q) => $q->where('is_active', false), fn ($q) => $q->where('is_active', true))
            ->orderBy('name')->paginate(50)->withQueryString();

        return view('admin.inventory.items.index', ['items' => $items, 'categories' => $this->categories(), 'seeCosts' => $this->seeCosts()]);
    }

    public function create()
    {
        $item = new InvItem([
            'base_unit' => 'pcs', 'purchase_unit_factor' => 1, 'count_unit_factor' => 1, 'is_active' => true,
            'peg_small_ml' => Setting::get('inventory_peg_small_ml', 30), 'peg_large_ml' => Setting::get('inventory_peg_large_ml', 60),
            'spillage_pct' => 0, 'reorder_level' => 0, 'par_level' => 0,
        ]);
        return $this->form($item);
    }

    public function store(Request $request)
    {
        $item = DB::transaction(function () use ($request) {
            $item = InvItem::create($this->validated($request, null));
            $this->saveLevels($item, $request);
            return $item;
        });
        return redirect()->route('admin.inventory.items.show', $item)->with('success', "{$item->name} added.");
    }

    public function show(InvItem $item)
    {
        $item->load(['category', 'supplier', 'balances', 'levels']);
        $locations = InvLocation::ordered()->get();
        $movements = InvMovement::where('item_id', $item->id)->with(['location', 'document'])->orderByDesc('id')->paginate(25);
        $onOrder = InvPurchaseOrderLine::where('item_id', $item->id)
            ->whereHas('order', fn ($q) => $q->whereIn('status', ['pending_approval', 'ordered', 'partial']))
            ->with('order.supplier')->get();
        $monthStart = now()->startOfMonth()->toDateString();
        $used = -(float) InvMovement::where('item_id', $item->id)->whereIn('kind', ['issue_in', 'sold', 'wastage', 'complimentary'])
            ->where('moved_on', '>=', now()->subDays(30)->toDateString())->where('qty', '<', 0)->sum('qty');

        return view('admin.inventory.items.show', [
            'item' => $item, 'locations' => $locations, 'movements' => $movements, 'onOrder' => $onOrder,
            'seeCosts' => $this->seeCosts(), 'used30' => $used, 'monthStart' => $monthStart,
        ]);
    }

    public function edit(InvItem $item)
    {
        return $this->form($item->load('levels'));
    }

    public function update(Request $request, InvItem $item)
    {
        DB::transaction(function () use ($request, $item) {
            $item->update($this->validated($request, $item));
            $this->saveLevels($item, $request);
        });
        return redirect()->route('admin.inventory.items.show', $item)->with('success', "{$item->name} saved.");
    }

    public function destroy(InvItem $item)
    {
        if ($item->movements()->exists() || InvPurchaseOrderLine::where('item_id', $item->id)->exists()) {
            $item->update(['is_active' => false]);
            return redirect()->route('admin.inventory.items.index')->with('success', "{$item->name} has stock history, so it was deactivated instead of deleted.");
        }
        $item->delete();
        return redirect()->route('admin.inventory.items.index')->with('success', "{$item->name} deleted.");
    }

    private function form(InvItem $item)
    {
        return view('admin.inventory.items.form', [
            'item' => $item, 'categories' => $this->categories(), 'suppliers' => InvSupplier::active()->orderBy('name')->get(),
            'locations' => InvLocation::active()->ordered()->get(),
            'hasMovements' => $item->exists && $item->movements()->exists(),
        ]);
    }

    private function validated(Request $request, ?InvItem $item): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'sku' => ['nullable', 'string', 'max:60', Rule::unique('inv_items', 'sku')->ignore($item?->id)],
            'category_id' => 'required|exists:inv_categories,id',
            'base_unit' => 'required|in:g,ml,pcs',
            'purchase_unit_name' => 'nullable|string|max:60',
            'purchase_unit_factor' => 'required|numeric|min:0.001',
            'count_unit_name' => 'nullable|string|max:60',
            'count_unit_factor' => 'required|numeric|min:0.001',
            'is_liquor' => 'boolean',
            'bottle_ml' => 'nullable|required_if:is_liquor,1|numeric|min:1',
            'peg_small_ml' => 'nullable|numeric|min:1',
            'peg_large_ml' => 'nullable|numeric|min:1',
            'spillage_pct' => 'nullable|numeric|min:0|max:50',
            'bottle_empty_g' => 'nullable|numeric|min:0',
            'bottle_full_g' => 'nullable|numeric|gt:bottle_empty_g',
            'sale_price_small' => 'nullable|numeric|min:0',
            'sale_price_large' => 'nullable|numeric|min:0',
            'reorder_level' => 'nullable|numeric|min:0',
            'par_level' => 'nullable|numeric|min:0|gte:reorder_level',
            'is_key_item' => 'boolean',
            'default_supplier_id' => 'nullable|exists:inv_suppliers,id',
            'is_active' => 'boolean',
        ], [
            'par_level.gte' => 'Par level should be at least the reorder level.',
            'bottle_full_g.gt' => 'A full bottle must weigh more than an empty one.',
        ]);

        foreach (['is_liquor', 'is_key_item', 'is_active'] as $flag) {
            $data[$flag] = $request->boolean($flag);
        }
        $data['spillage_pct'] = $data['spillage_pct'] ?? 0;
        $data['reorder_level'] = $data['reorder_level'] ?? 0;
        $data['par_level'] = $data['par_level'] ?? 0;
        if ($data['is_liquor']) {
            $data['base_unit'] = 'ml';
            $data['count_unit_name'] = $data['count_unit_name'] ?: 'Bottle';
            $data['count_unit_factor'] = $data['bottle_ml'];
        }
        // Quantities are stored in the base unit: it can't change once stock has moved.
        if ($item && $item->base_unit !== $data['base_unit'] && $item->movements()->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['base_unit' => "The base unit can't change once {$item->name} has stock movements."]);
        }
        return $data;
    }

    /** levels[location_id][reorder|par|bin]; blank reorder and par = use the item's own levels. */
    private function saveLevels(InvItem $item, Request $request): void
    {
        foreach ((array) $request->input('levels', []) as $locationId => $row) {
            $reorder = ($row['reorder'] ?? '') === '' ? null : (float) $row['reorder'];
            $par = ($row['par'] ?? '') === '' ? null : (float) $row['par'];
            $bin = trim((string) ($row['bin'] ?? '')) ?: null;
            if ($reorder === null && $par === null && $bin === null) {
                InvItemLocation::where('item_id', $item->id)->where('location_id', $locationId)->delete();
                continue;
            }
            InvItemLocation::updateOrCreate(['item_id' => $item->id, 'location_id' => (int) $locationId],
                ['reorder_level' => $reorder, 'par_level' => $par, 'bin' => $bin]);
        }
    }
}
