<?php

namespace App\Http\Controllers\Admin\Inventory;

use App\Models\InvCategory;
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
                ['Basmati rice', 'RICE-25', 'Dry store', 'food', 'g', 'kg', '1000', 'Bag 25 kg', '25000', '', '10', '40', 'Grain Co', '30', '2.40', 'Main Store', 'Kitchen'],
                ['Basmati rice', 'RICE-25', '', '', '', '', '', '', '', '', '', '', '', '5', '2.40', 'Kitchen', ''],
                ['Black Label 750 ml', 'JW-BL', 'Whisky', 'liquor', 'ml', 'Bottle', '750', 'Case of 12', '9000', '750', '6', '18', 'Spirits Ltd', '12', '28', 'Pool Bar', ''],
                ['Hand soap', '', 'Guest supplies', 'housekeeping', 'pcs', '', '', 'Box of 50', '50', '', '', '', '', '', '', '', ''],
            ],
            'runner' => fn (string $path, Request $r) => app(\App\Services\Inventory\ItemImporter::class)
                ->import($path, $r->user(), $r->input('date'), $r->file('file')->getClientOriginalName()),
        ];
    }

    public function index(Request $request)
    {
        $limit = $this->limit();
        // Units are about changing: someone limited gets only the items that are wholly theirs.
        $missingCount = $limit->ownedItems(InvItem::active()->missingUnit())->count();
        // "missing": only items without a unit. "all": every item, to edit units in one go.
        if (in_array($mode = $request->query('units'), ['missing', 'all'], true)) {
            abort_unless($mode === 'missing' || $request->user()->canRoute('admin.inventory.items.units'), 403);
            return view('admin.inventory.items.units', [
                'items' => $limit->ownedItems(InvItem::active())->when($mode === 'missing', fn ($q) => $q->missingUnit())->with('category')->withExists('movements')->orderBy('name')->get(),
                'missingCount' => $missingCount,
                'all' => $mode === 'all',
            ]);
        }

        $departments = $this->departmentChoices();
        // A department that isn't offered to them is ignored; "none" finds what still has to be given one.
        $department = $request->query('department');
        $department = ($department === 'none' && !$limit->active()) || $departments->contains('id', (int) $department) ? $department : null;

        $items = $limit->items(InvItem::query())->with(['category', 'supplier', 'departments'])->withExists('movements')
            ->when($department === 'none', fn ($q) => $q->doesntHave('departments'))
            ->when((int) $department, fn ($q, $id) => $q->whereHas('departments', fn ($d) => $d->where('inv_locations.id', $id)))
            ->when($request->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%' . $request->q . '%')->orWhere('sku', 'like', '%' . $request->q . '%')))
            ->when($request->filled('category'), fn ($q) => $q->where('category_id', $request->category))
            ->when($request->query('status') === 'inactive', fn ($q) => $q->where('is_active', false), fn ($q) => $q->where('is_active', true))
            ->orderBy('name')->paginate(50)->withQueryString();

        return view('admin.inventory.items.index', [
            'items' => $items, 'missingCount' => $missingCount, 'categories' => $this->categories(), 'seeCosts' => $this->seeCosts(),
            'departments' => $departments, 'department' => $department, 'limit' => $limit,
        ]);
    }

    /** Departments of several items at once, from the item list: what is ticked replaces what each item had. */
    public function saveDepartments(Request $request)
    {
        $limit = $this->limitForWriting();
        $choices = $this->departmentChoices();
        $data = $request->validate([
            'item_ids' => 'required|array', 'item_ids.*' => 'integer',
        ] + $this->departmentFieldRules($choices), ['departments.*.in' => 'Choose one of the departments listed.']);
        $departments = $this->departmentIds($data['departments'] ?? []);
        if ($limit->active() && !$departments) {
            throw \Illuminate\Validation\ValidationException::withMessages(['departments' => 'Tick at least one of your departments.']);
        }

        // Someone limited changes only what is wholly theirs; a shared or foreign item is left as it is.
        $items = $limit->ownedItems(InvItem::query())->with('departments')->whereKey($data['item_ids'])->get();
        // A department that isn't offered here (switched off) was never unticked, so the item keeps it.
        $changed = DB::transaction(fn () => $items->filter(fn (InvItem $i) => array_filter($i->departments()
            ->sync(array_merge($departments, array_diff($i->departments->modelKeys(), $choices->modelKeys())))))->count());
        $left = count(array_unique($data['item_ids'])) - $items->count();

        $words = fn (int $n) => $n . ' ' . \Illuminate\Support\Str::plural('item', $n);
        if ($changed) {
            $names = InvLocation::whereIn('id', $departments)->ordered()->pluck('name')->implode(', ');
            app(\App\Services\HistoryRecorder::class)->describeAs(\Illuminate\Support\Str::limit(
                'Set the departments of ' . $words($changed) . ': ' . ($names ?: 'none'), 240));
        }

        return redirect()->back(302, [], route('admin.inventory.items.index'))->with('success',
            ($changed ? $words($changed) . ' updated.' : 'Nothing was changed.')
            . ($left ? ' ' . $words($left) . ' shared with another department left as ' . ($left === 1 ? 'it was.' : 'they were.') : ''));
    }

    /** Units edited in the items lists, several items at once. All rows are saved, or none. */
    public function saveUnits(Request $request)
    {
        // The long list posts its changes as one field, so PHP's max_input_vars can't cut them off.
        if (is_string($json = $request->input('items_json'))) {
            $request->merge(['items' => json_decode($json, true)]);
        }
        $rows = $request->validate([
            'items' => 'required|array',
            'items.*.base_unit' => 'nullable|in:' . implode(',', array_keys(InvItem::BASE_UNITS)),
            'items.*.purchase_unit_name' => 'nullable|string|max:60',
            'items.*.purchase_unit_factor' => 'nullable|numeric|min:0.001',
            'items.*.count_unit_name' => 'nullable|string|max:60',
            'items.*.count_unit_factor' => 'nullable|numeric|min:0.001',
        ], [], [
            'items.*.purchase_unit_factor' => '"bought in" size', 'items.*.count_unit_factor' => '"counted in" size',
        ])['items'];

        $converter = app(\App\Services\Inventory\UnitConverter::class);
        $mayConvert = $request->user()->isSuperAdmin();
        $converted = [];
        $saved = DB::transaction(function () use ($rows, $converter, $mayConvert, &$converted) {
            $saved = 0;
            foreach ($this->limit()->ownedItems(InvItem::withExists('movements'))->whereKey(array_keys($rows))->get() as $item) {
                $row = $rows[$item->id];
                $hasMovements = (bool) $item->movements_exists;
                unset($item->movements_exists);
                $base = (string) ($row['base_unit'] ?? '');
                $before = $item->only(['purchase_unit_name', 'purchase_unit_factor', 'count_unit_name', 'count_unit_factor']);
                $data = [];
                $changed = false;

                if ($base !== '' && $base !== $item->base_unit && !$item->is_liquor) {
                    if (isset($item->baseUnitChoices($hasMovements)[$base])) {
                        $data['base_unit'] = $base;
                    } elseif ($mayConvert && $converter::scale($item, $base)) {
                        $from = $item->base_unit;
                        $converter->convert($item, $base);
                        $converted[] = "{$item->name} ({$from} to {$base})";
                        $changed = true;
                        // The row still shows the old units: only what was typed over them counts.
                        foreach ($before as $field => $old) {
                            $sent = $row[$field] ?? null;
                            $same = str_ends_with($field, '_factor') ? (float) $sent === (float) $old : trim((string) $sent) === (string) $old;
                            if ($same) {
                                unset($row[$field]);
                            }
                        }
                    }
                }

                foreach (['purchase', 'count'] as $u) {
                    $name = trim((string) ($row["{$u}_unit_name"] ?? ''));
                    $size = $row["{$u}_unit_factor"] ?? null;
                    if ($name !== '') {
                        $data["{$u}_unit_name"] = $name;
                        $data["{$u}_unit_factor"] = $size ?? 1;
                    } elseif (array_key_exists("{$u}_unit_name", $row) && (string) $item->{"{$u}_unit_name"} !== '') {
                        $data["{$u}_unit_name"] = null; // cleared in the list
                        $data["{$u}_unit_factor"] = 1;
                    } elseif ($changed && $size !== null) {
                        $data["{$u}_unit_factor"] = $size;
                    }
                }
                // A bottle of liquor is counted by its size.
                if ($item->is_liquor) {
                    unset($data['count_unit_factor']);
                }
                $item->fill($data);
                if ($item->isDirty()) {
                    $item->save();
                    $changed = true;
                }
                $saved += (int) $changed;
            }
            return $saved;
        });

        if ($converted) {
            app(\App\Services\HistoryRecorder::class)->describeAs(\Illuminate\Support\Str::limit('Converted the base unit of ' . implode(', ', $converted)
                . "; {$saved} item(s) updated", 240));
        }

        return redirect()->back(302, [], route('admin.inventory.items.index'))
            ->with('success', $saved ? $saved . ' ' . \Illuminate\Support\Str::plural('item', $saved) . ' updated.' : 'Nothing was changed.');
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
            [$data, $departments] = $this->validated($request, null);
            if (($data['sku'] ?? '') === '') {
                $data['sku'] = app(\App\Services\Inventory\BulkItemUpload::class)->newSku((string) InvCategory::find($data['category_id'])?->name);
            }
            $item = InvItem::create($data);
            $this->saveLevels($item, $request);
            $this->syncDepartments($item, $departments, 'Created');
            return $item;
        });
        return redirect()->route('admin.inventory.items.show', $item)->with('success', "{$item->name} added.");
    }

    public function show(InvItem $item)
    {
        $limit = $this->limit();
        $item->load(['category', 'supplier', 'balances', 'levels', 'departments']);
        if ($limit->active()) {
            $item->setRelation('balances', $item->balances->filter(fn ($b) => $limit->has((int) $b->location_id))->values());
        }
        $locations = $limit->locations(InvLocation::ordered()->get());
        $here = fn ($q) => $q->when($limit->active(), fn ($w) => $w->whereIn('location_id', $limit->ids()));
        $movements = $here(InvMovement::where('item_id', $item->id))->with(['location', 'document'])->orderByDesc('id')->paginate(25);
        $onOrder = InvPurchaseOrderLine::where('item_id', $item->id)
            ->whereHas('order', fn ($q) => $q->whereIn('status', ['pending_approval', 'ordered', 'partial']))
            ->with('order.supplier')->get()
            ->filter(fn ($l) => $limit->has((int) ($l->department_id ?: $l->order->location_id)))->values();
        $monthStart = now()->startOfMonth()->toDateString();
        $used = -(float) $here(InvMovement::where('item_id', $item->id))->whereIn('kind', ['issue_in', 'sold', 'wastage', 'complimentary', 'fitted'])
            ->where('moved_on', '>=', now()->subDays(30)->toDateString())->where('qty', '<', 0)->sum('qty');

        return view('admin.inventory.items.show', [
            'item' => $item, 'locations' => $locations, 'movements' => $movements, 'onOrder' => $onOrder,
            'seeCosts' => $this->seeCosts(), 'used30' => $used, 'monthStart' => $monthStart, 'limited' => $limit->active(),
            'mayChange' => $limit->ownsItem($item),
        ]);
    }

    public function edit(InvItem $item)
    {
        return $this->form($item->load('levels'));
    }

    public function update(Request $request, InvItem $item)
    {
        DB::transaction(function () use ($request, $item) {
            [$data, $departments] = $this->validated($request, $item);
            $item->update($data);
            $this->saveLevels($item, $request);
            $this->syncDepartments($item, $departments, 'Updated');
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
            'locations' => $this->limit()->locations(InvLocation::active()->ordered()->get()),
            'hasMovements' => $item->exists && $item->movements()->exists(),
            'departments' => $this->departmentChoices($item), 'mustChoose' => $this->limit()->active(),
            'ticked' => array_map('intval', array_filter((array) old('departments',
                $item->exists ? $item->departments->modelKeys() : array_filter([$this->limit()->only()])))),
        ]);
    }

    /** Departments to offer: those in use, plus any the item already has (saving must not drop it unseen); theirs only when limited. */
    private function departmentChoices(?InvItem $item = null)
    {
        $has = $item?->exists ? $item->departments->modelKeys() : [];

        return $this->limit()->locations(InvLocation::where('type', '!=', 'store')
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $has))->ordered()->get());
    }

    private function departmentFieldRules($choices): array
    {
        return ['departments' => 'nullable|array', 'departments.*' => ['nullable', 'integer', Rule::in($choices->modelKeys())]];
    }

    /** The ticked ids of a submitted list; the form's blank marker is dropped. */
    private function departmentIds(array $values): array
    {
        return array_values(array_unique(array_map('intval', array_filter($values))));
    }

    /** The departments an item form sets (null = leave them). Someone limited always keeps one of theirs. */
    private function formDepartments(Request $request, array $values, ?InvItem $item): ?array
    {
        $limit = $this->limit();
        $departments = $request->has('departments') ? $this->departmentIds($values) : null;
        if (!$limit->active()) {
            return $departments;
        }
        $refuse = fn (string $why) => throw \Illuminate\Validation\ValidationException::withMessages(['departments' => $why]);
        if (!$limit->ids()) {
            $refuse('You have not been given a department yet, so you cannot add or change items. Ask your administrator.');
        }
        if (!$item && !$departments && $limit->only()) {
            return [$limit->only()];
        }
        if (!$departments && ($departments !== null || !$item)) {
            $refuse('Tick at least one of your departments.');
        }

        return $departments;
    }

    /** The pivot fires no model events, so History is told in words when the departments change. */
    private function syncDepartments(InvItem $item, ?array $ids, string $verb): void
    {
        if ($ids === null || !array_filter($item->departments()->sync($ids))) {
            return;
        }
        app(\App\Services\HistoryRecorder::class)->describeAs(\Illuminate\Support\Str::limit(
            "{$verb} {$item->name}: departments " . ($item->departments()->pluck('name')->implode(', ') ?: 'none'), 240));
    }

    /** @return array{0: array, 1: ?array} the item's own fields, and its departments */
    private function validated(Request $request, ?InvItem $item): array
    {
        $choices = $this->departmentChoices($item);
        $data = $request->validate($this->departmentFieldRules($choices) + [
            'name' => 'required|string|max:255',
            'sku' => ['nullable', 'string', 'max:60', Rule::unique('inv_items', 'sku')->ignore($item?->id)],
            'category_id' => 'required|exists:inv_categories,id',
            'base_unit' => 'required|in:' . implode(',', array_keys(InvItem::BASE_UNITS)),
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
            'departments.*.in' => 'Choose one of the departments listed.',
        ]);
        $departments = $this->formDepartments($request, $data['departments'] ?? [], $item);
        unset($data['departments']);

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
        // Engineering's record per piece: only for things counted in pcs. A form without the box leaves it as it is.
        if ($request->has('keeps_record')) {
            $data['keeps_record'] = $request->boolean('keeps_record');
            if ($data['keeps_record'] && $data['base_unit'] !== 'pcs') {
                throw \Illuminate\Validation\ValidationException::withMessages(['keeps_record' => 'A warranty record can only be kept for an item counted in pieces (pcs).']);
            }
        }
        // Quantities are stored in the base unit: after stock has moved only a unit of the same size may replace it.
        if ($item && $item->base_unit !== $data['base_unit'] && !isset($item->baseUnitChoices($item->movements()->exists())[$data['base_unit']])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['base_unit' => "{$item->name} has stock movements, so its base unit can only change to a unit of the same size."]);
        }
        return [$data, $departments];
    }

    /** levels[location_id][reorder|par|bin]; blank reorder and par = use the item's own levels. */
    private function saveLevels(InvItem $item, Request $request): void
    {
        $limit = $this->limit();
        foreach ((array) $request->input('levels', []) as $locationId => $row) {
            if (!$limit->has((int) $locationId)) {
                continue;   // another department's levels are left as they are
            }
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
