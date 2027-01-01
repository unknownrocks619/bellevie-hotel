<?php

namespace App\Services\Inventory;

use App\Models\InvBalance;
use App\Models\InvCategory;
use App\Models\InvDocument;
use App\Models\InvItem;
use App\Models\InvLocation;
use App\Models\InvMovement;
use App\Models\InvSupplier;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Imports items from a CSV (Items → Import). One row per item, or more rows for the same item
 * (same SKU, else same name) to give it stock at several locations; details come from its first row.
 *
 * - An item that already exists (SKU or name, case ignored) is never changed. Its stock row is still
 *   imported as opening stock, but only where it has no stock yet, so a file imported twice doesn't
 *   double the stock.
 * - Category, supplier and location are matched by name (case and extra spaces ignored). A missing
 *   category (group from `category_group`, else other) or supplier is created once. A missing location
 *   is created once, its type guessed from the name; a switched-off one is refused, never duplicated.
 * - opening_qty is in the count unit (base unit when there is none), unit_cost per that unit in the
 *   hotel currency. Stock rows become one posted Opening stock entry per location, dated $date.
 *   A row with stock and no location goes to the default store.
 * - used_by names the departments of a new item (never stores). Someone limited to their departments may only
 *   name theirs, gets their only one when it is blank, and cannot import against an item that isn't theirs.
 * - Everything is checked first: any error and nothing is imported (ImportException lists them all).
 *   Stock and new locations need Inventory setup → Edit; new categories too; new suppliers need
 *   Purchase orders & suppliers → Create.
 */
class ItemImporter
{
    public const COLUMNS = [
        'name' => 'Item name (required)',
        'sku' => 'Your code for the item; used to spot items already in the system',
        'category' => 'Category name (required); created if new',
        'category_group' => 'For a new category: food, liquor, beverage, minibar, housekeeping or other',
        'base_unit' => 'g, kg, ml, l, pcs, packet, box, ctn, btl, can, bag, tray, bunch or roll (blank = pcs)',
        'count_unit' => 'Unit you count in, e.g. kg, Bottle',
        'count_unit_size' => 'How many base units in one count unit, e.g. 1000',
        'purchase_unit' => 'Unit you buy in, e.g. Bag 50 kg, Case of 12',
        'purchase_unit_size' => 'How many base units in one purchase unit, e.g. 50000',
        'bottle_ml' => 'Liquor only: bottle size in ml (makes it a liquor item counted in bottles)',
        'reorder_level' => 'In count units',
        'par_level' => 'In count units',
        'supplier' => 'Usual supplier name; created if new',
        'opening_qty' => 'Stock you hold now, in count units (blank = none)',
        'unit_cost' => 'Cost of one count unit (needed with opening_qty; 0 if unknown)',
        'location' => 'Where that stock is; created if new (blank = default store)',
        'used_by' => 'Departments that use a new item, separated by ; (blank = none; limited to one department = yours)',
    ];

    private const ALIASES = [
        'item' => 'name', 'item_name' => 'name', 'code' => 'sku', 'item_code' => 'sku', 'group' => 'category_group',
        'unit' => 'base_unit', 'stock' => 'opening_qty', 'qty' => 'opening_qty', 'quantity' => 'opening_qty', 'opening_stock' => 'opening_qty',
        'cost' => 'unit_cost', 'price' => 'unit_cost', 'store' => 'location', 'department' => 'location',
        'reorder' => 'reorder_level', 'par' => 'par_level', 'default_supplier' => 'supplier', 'departments' => 'used_by',
    ];

    private const BASE_ALIASES = [
        'g' => 'g', 'gm' => 'g', 'gr' => 'g', 'gram' => 'g', 'grams' => 'g', 'gramme' => 'g', 'grammes' => 'g',
        'ml' => 'ml', 'millilitre' => 'ml', 'millilitres' => 'ml', 'milliliter' => 'ml', 'milliliters' => 'ml',
        'pcs' => 'pcs', 'pc' => 'pcs', 'piece' => 'pcs', 'pieces' => 'pcs', 'each' => 'pcs', 'nos' => 'pcs', 'no' => 'pcs', 'unit' => 'pcs', 'units' => 'pcs',
        'kg' => 'kg', 'kgs' => 'kg', 'kilo' => 'kg', 'kilos' => 'kg', 'kilogram' => 'kg', 'kilograms' => 'kg',
        'l' => 'l', 'ltr' => 'l', 'litre' => 'l', 'litres' => 'l', 'liter' => 'l', 'liters' => 'l',
        'pkt' => 'packet', 'pkts' => 'packet', 'packet' => 'packet', 'packets' => 'packet', 'pack' => 'packet', 'packs' => 'packet',
        'box' => 'box', 'boxes' => 'box', 'ctn' => 'ctn', 'carton' => 'ctn', 'cartons' => 'ctn',
        'btl' => 'btl', 'bottle' => 'btl', 'bottles' => 'btl', 'can' => 'can', 'cans' => 'can',
        'bag' => 'bag', 'bags' => 'bag', 'tray' => 'tray', 'trays' => 'tray',
        'bunch' => 'bunch', 'bunches' => 'bunch', 'roll' => 'roll', 'rolls' => 'roll',
    ];

    public function __construct(private StockPoster $poster) {}

    /** @return array{created:int, skipped:string[], locations:string[], categories:string[], suppliers:string[], entries:string[]} */
    public function import(string $path, User $by, ?string $date = null, string $source = 'CSV'): array
    {
        $rows = CsvReader::rows($path, self::ALIASES)['rows'];
        if (!$rows) {
            throw new ImportException(['The file has no rows under the header.']);
        }
        if (!array_key_exists('name', $rows[0])) {
            throw new ImportException(['The file needs a "name" column. Download the template to see the columns.']);
        }
        $plan = $this->check($rows, $by);
        return DB::transaction(fn () => $this->apply($plan, $by, $date ?: now()->toDateString(), $source));
    }

    /** Validate every row and work out what to create; throws with all errors. */
    private function check(array $rows, User $by): array
    {
        $errors = [];
        $limit = \App\Support\DepartmentLimit::for($by);
        $canSetup = $by->hasPermission('inventory_setup', 'edit');
        $canSupplier = $by->hasPermission('inventory_purchases', 'create');

        $existingItems = InvItem::get(['id', 'name', 'sku']);
        $visible = $limit->active() ? $limit->items(InvItem::query())->pluck('id')->flip() : null;
        $bySku = $existingItems->filter(fn ($i) => $i->sku)->keyBy(fn ($i) => CsvReader::norm($i->sku));
        $byName = $existingItems->keyBy(fn ($i) => CsvReader::norm($i->name));
        $categories = InvCategory::get()->keyBy(fn ($c) => CsvReader::norm($c->name));
        $suppliers = InvSupplier::byName(fn ($name) => CsvReader::norm($name));
        $locations = InvLocation::get()->keyBy(fn ($l) => CsvReader::norm($l->name));

        $items = [];       // key => item plan
        $stock = [];       // list of [itemKey, locKey, qty, cost, row]
        $newCats = [];     // norm => [name, group]
        $newSups = [];     // norm => name
        $newLocs = [];     // norm => name
        $skipped = [];

        foreach ($rows as $r) {
            $n = $r['_row'];
            $err = function (string $m) use (&$errors, $n) { $errors[] = "Row {$n}: {$m}"; };
            $name = CsvReader::clean($r['name'] ?? '');
            $sku = CsvReader::clean($r['sku'] ?? '');
            if ($name === '' && $sku === '') {
                $err('name is missing.');
                continue;
            }
            if (mb_strlen($name) > 255 || mb_strlen($sku) > 60) {
                $err('name (255) or sku (60 characters) is too long.');
                continue;
            }
            // Same item as an earlier row: same SKU, or (no SKU here) same name.
            $key = $sku !== '' ? 'sku:' . CsvReader::norm($sku)
                : (collect($items)->search(fn ($i) => $i['norm'] === CsvReader::norm($name)) ?: 'name:' . CsvReader::norm($name));
            $existing = ($sku !== '' ? $bySku[CsvReader::norm($sku)] ?? null : null) ?? ($name !== '' ? $byName[CsvReader::norm($name)] ?? null : null);

            if (!isset($items[$key]) && !$existing) {
                // A new item: its first row gives the details.
                if ($name === '') {
                    $err("name is missing for new item {$sku}.");
                    continue;
                }
                if (collect($items)->contains(fn ($i) => $i['norm'] === CsvReader::norm($name))) {
                    $err("\"{$name}\" appears twice with different SKUs.");
                    continue;
                }
                $item = ['norm' => CsvReader::norm($name), 'row' => $n, 'id' => null, 'data' => ['name' => $name, 'sku' => $sku ?: null]];

                $base = CsvReader::norm($r['base_unit'] ?? '') ?: 'pcs';
                if (!isset(self::BASE_ALIASES[$base])) {
                    $err("base_unit \"{$r['base_unit']}\" is not a unit we know. Use g, kg, ml, l, pcs, packet, box, ctn, btl, can, bag, tray, bunch or roll.");
                    continue;
                }
                $item['data']['base_unit'] = self::BASE_ALIASES[$base];

                $nums = [];
                foreach (['count_unit_size', 'purchase_unit_size', 'bottle_ml', 'reorder_level', 'par_level'] as $f) {
                    $v = CsvReader::number($r[$f] ?? '');
                    if ($v === false || ($v !== null && $v < 0)) {
                        $err("{$f} \"{$r[$f]}\" is not a number.");
                        continue 2;
                    }
                    $nums[$f] = $v;
                }
                foreach (['count_unit' => 'count_unit_size', 'purchase_unit' => 'purchase_unit_size'] as $unit => $size) {
                    $label = CsvReader::clean($r[$unit] ?? '');
                    if ($label !== '' && !$nums[$size]) {
                        $err("{$size} is needed with {$unit} \"{$label}\" (how many {$item['data']['base_unit']} in one).");
                        continue 2;
                    }
                    $item['data'][$unit . '_name'] = $label ?: null;
                    $item['data'][$unit . '_factor'] = $label !== '' ? $nums[$size] : 1;
                }
                if ($nums['bottle_ml']) {
                    $item['data'] = array_merge($item['data'], ['is_liquor' => true, 'bottle_ml' => $nums['bottle_ml'], 'base_unit' => 'ml',
                        'count_unit_name' => $item['data']['count_unit_name'] ?: 'Bottle', 'count_unit_factor' => $nums['bottle_ml']]);
                }
                $item['data']['reorder_level'] = $nums['reorder_level'] ?? 0;
                $item['data']['par_level'] = $nums['par_level'] ?? 0;
                if ($item['data']['par_level'] && $item['data']['par_level'] < $item['data']['reorder_level']) {
                    $err('par_level should be at least the reorder_level.');
                    continue;
                }

                $cat = CsvReader::clean($r['category'] ?? '');
                if ($cat === '') {
                    $err('category is missing.');
                    continue;
                }
                $catNorm = CsvReader::norm($cat);
                if (!isset($categories[$catNorm]) && !isset($newCats[$catNorm])) {
                    if (!$canSetup) {
                        $err("category \"{$cat}\" doesn't exist (adding categories needs Inventory setup → Edit).");
                        continue;
                    }
                    $group = CsvReader::norm($r['category_group'] ?? '') ?: 'other';
                    if (!isset(InvCategory::GROUPS[$group])) {
                        $err("category_group \"{$r['category_group']}\" must be one of " . implode(', ', array_keys(InvCategory::GROUPS)) . '.');
                        continue;
                    }
                    $newCats[$catNorm] = [$cat, $group];
                }
                $item['category'] = $catNorm;

                $sup = CsvReader::clean($r['supplier'] ?? '');
                if ($sup !== '') {
                    $supNorm = CsvReader::norm($sup);
                    if (!isset($suppliers[$supNorm]) && !isset($newSups[$supNorm])) {
                        if (!$canSupplier) {
                            $err("supplier \"{$sup}\" doesn't exist (adding suppliers needs Purchase orders & suppliers → Create).");
                            continue;
                        }
                        $newSups[$supNorm] = $sup;
                    }
                    $item['supplier'] = $supNorm;
                }
                $item['used_by'] = array_values(array_filter(array_map(fn ($v) => CsvReader::clean($v), preg_split('/[;,|]/', (string) ($r['used_by'] ?? '')))));
                $items[$key] = $item;
            } elseif ($existing && $visible && !isset($visible[$existing->id])) {
                // Said with what was typed: the stored name and details are another department's.
                $err('"' . ($name ?: $sku) . '" is already in the system but is not set up for your department. Ask your administrator.');
                continue;
            } elseif (!isset($items[$key])) {
                $items[$key] = ['norm' => CsvReader::norm($existing->name), 'row' => $n, 'id' => $existing->id, 'name' => $existing->name];
                $skipped[] = "Row {$n}: {$existing->name} is already in the system, so it was left as it is.";
            }

            // Stock on this row.
            $qty = CsvReader::number($r['opening_qty'] ?? '');
            if ($qty === false || ($qty !== null && $qty < 0)) {
                $err("opening_qty \"{$r['opening_qty']}\" is not a number.");
                continue;
            }
            if (!$qty) {
                continue;
            }
            $cost = CsvReader::number($r['unit_cost'] ?? '');
            if ($cost === null || $cost === false || $cost < 0) {
                $err('unit_cost is needed with opening_qty (cost of one count unit; 0 if unknown).');
                continue;
            }
            if (!$canSetup) {
                $err('opening stock needs Inventory setup → Edit. Leave opening_qty blank to import the item only.');
                continue;
            }
            $loc = CsvReader::clean($r['location'] ?? '');
            $locNorm = CsvReader::norm($loc);
            if ($loc === '') {
                $store = InvLocation::defaultStore();
                if (!$store) {
                    $err('no location given and there is no store to put the stock in.');
                    continue;
                }
                $locNorm = CsvReader::norm($store->name);
            } elseif (isset($locations[$locNorm])) {
                if (!$locations[$locNorm]->is_active) {
                    $err("location \"{$locations[$locNorm]->name}\" is switched off in Inventory Setup. Switch it on or use another location.");
                    continue;
                }
            } else {
                $newLocs[$locNorm] ??= $loc;
            }
            if ($limit->active() && !(isset($locations[$locNorm]) && $limit->has($locations[$locNorm]->id))) {
                $err('you can only add stock to your own departments.');
                continue;
            }
            $stock[] = ['item' => $key, 'loc' => $locNorm, 'qty' => $qty, 'cost' => $cost, 'row' => $n];
        }

        // Who uses each new item: a department already set up, or one this file creates as a location.
        foreach ($items as $key => $item) {
            if ($item['id']) {
                continue;
            }
            $err = function (string $m) use (&$errors, $item) { $errors[] = "Row {$item['row']}: {$m}"; };
            $uses = [];
            foreach ($item['used_by'] as $dept) {
                $norm = CsvReader::norm($dept);
                $loc = $locations[$norm] ?? null;
                if ($limit->active() && !($loc && $limit->has($loc->id))) {
                    $err("used_by \"{$dept}\": you can only choose your own departments.");
                } elseif ($loc && ($loc->type === 'store' || !$loc->is_active)) {
                    $err("used_by \"{$loc->name}\" is " . ($loc->type === 'store' ? 'a store, not a department.' : 'switched off in Inventory Setup.'));
                } elseif (!$loc && !(isset($newLocs[$norm]) && self::guessType($newLocs[$norm]) !== 'store')) {
                    $err("used_by \"{$dept}\" is not one of your departments in Inventory Setup.");
                } else {
                    $uses[] = $norm;
                }
            }
            if ($limit->active() && !$item['used_by']) {
                if ($limit->only() && ($mine = $locations->first(fn ($l) => $l->id === $limit->only()))) {
                    $uses[] = CsvReader::norm($mine->name);
                } else {
                    $err($limit->ids() ? 'used_by is needed: say which of your departments uses this item.'
                        : 'you have not been given a department yet, so you cannot add items. Ask your administrator.');
                }
            }
            $items[$key]['used_by'] = array_values(array_unique($uses));
        }

        // The same item twice at one location in the file.
        foreach (collect($stock)->groupBy(fn ($s) => $s['item'] . '|' . $s['loc']) as $group) {
            if ($group->count() > 1) {
                $errors[] = 'Rows ' . $group->pluck('row')->implode(', ') . ': the same item and location appear more than once.';
            }
        }
        if ($errors) {
            throw new ImportException($errors);
        }
        return compact('items', 'stock', 'newCats', 'newSups', 'newLocs', 'skipped', 'categories', 'suppliers', 'locations');
    }

    private function apply(array $p, User $by, string $date, string $source): array
    {
        $categories = $p['categories'];
        foreach ($p['newCats'] as $norm => [$name, $group]) {
            $categories[$norm] = InvCategory::create(['name' => $name, 'group' => $group, 'is_active' => true,
                'sort_order' => (int) InvCategory::max('sort_order') + 1]);
        }
        $suppliers = $p['suppliers'];
        foreach ($p['newSups'] as $norm => $name) {
            $suppliers[$norm] = InvSupplier::create(['name' => $name, 'is_active' => true]);
        }
        $locations = $p['locations'];
        foreach ($p['newLocs'] as $norm => $name) {
            $locations[$norm] = InvLocation::create(['name' => $name, 'type' => self::guessType($name), 'is_active' => true,
                'sort_order' => (int) InvLocation::max('sort_order') + 1]);
        }

        $created = 0;
        $items = [];
        foreach ($p['items'] as $key => $plan) {
            if ($plan['id']) {
                $items[$key] = InvItem::find($plan['id']);
                continue;
            }
            $items[$key] = InvItem::create($plan['data'] + [
                'category_id' => $categories[$plan['category']]->id,
                'default_supplier_id' => isset($plan['supplier']) ? $suppliers[$plan['supplier']]->id : null,
                'is_active' => true,
            ]);
            $items[$key]->departments()->sync(array_map(fn ($norm) => $locations[$norm]->id, $plan['used_by']));
            $created++;
        }

        // Opening stock: one entry per location; an existing item only where it has no stock yet.
        $skipped = $p['skipped'];
        $byLoc = [];
        foreach ($p['stock'] as $s) {
            $item = $items[$s['item']];
            $loc = $locations[$s['loc']];
            if ($p['items'][$s['item']]['id'] && (InvMovement::where('item_id', $item->id)->where('location_id', $loc->id)->exists()
                    || InvBalance::where('item_id', $item->id)->where('location_id', $loc->id)->where('qty', '!=', 0)->exists())) {
                $skipped[] = "Row {$s['row']}: {$item->name} already has stock at {$loc->name}, so its opening stock was not added.";
                continue;
            }
            $byLoc[$loc->id][] = [$item, $s];
        }
        $entries = [];
        foreach ($byLoc as $locId => $lines) {
            $doc = InvDocument::create(['type' => 'opening', 'number' => InvDocument::nextNumber('opening'), 'status' => 'draft',
                'doc_date' => $date, 'to_location_id' => $locId, 'notes' => "Imported from {$source}.", 'created_by' => $by->id]);
            foreach ($lines as [$item, $s]) {
                $unit = isset($item->unitChoices()['count']) ? 'count' : 'base';
                $factor = $item->unitFactor($unit);
                $doc->lines()->create(['item_id' => $item->id, 'qty_entered' => $s['qty'], 'unit' => $unit,
                    'unit_name' => $item->unitChoices()[$unit]['label'], 'unit_factor' => $factor,
                    'qty' => round($s['qty'] * $factor, 3), 'unit_price' => $s['cost'], 'amount' => round($s['qty'] * $s['cost'], 2)]);
            }
            $entries[] = $this->poster->post($doc, $by)->number;
        }

        return [
            'created' => $created, 'skipped' => $skipped, 'entries' => $entries,
            'locations' => array_values($p['newLocs']),
            'categories' => array_values(array_map(fn ($c) => $c[0], $p['newCats'])),
            'suppliers' => array_values($p['newSups']),
        ];
    }

    /** Location type from its name: "Pool Bar" → bar, "Main Kitchen" → kitchen, else store. */
    public static function guessType(string $name): string
    {
        $n = CsvReader::norm($name);
        return match (true) {
            str_contains($n, 'minibar') || str_contains($n, 'mini bar') => 'minibar',
            str_contains($n, 'kitchen') => 'kitchen',
            (bool) preg_match('/banquet|conference|hall|event/', $n) => 'banquet',
            (bool) preg_match('/housekeeping|laundry/', $n) => 'housekeeping',
            (bool) preg_match('/\bbar\b|lounge|pub/', $n) => 'bar',
            default => 'store',
        };
    }
}
