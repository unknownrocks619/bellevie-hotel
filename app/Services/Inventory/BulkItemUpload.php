<?php

namespace App\Services\Inventory;

use App\Models\InvCategory;
use App\Models\InvDocument;
use App\Models\InvDocumentLine;
use App\Models\InvItem;
use App\Models\InvLocation;
use App\Models\InvSupplier;
use App\Models\User;
use App\Services\HistoryRecorder;
use App\Services\Sheet\XlsxReader;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Report and Analytics → Bulk upload → Inventory items: an .xlsx (or items-only .csv) workbook,
 * previewed and completed on screen, then imported.
 *
 * - Every name on a suppliers sheet (`name`, `pays_in`) is saved as a supplier, with or without items.
 * - Item sheets = any sheet whose first row has `name` and `base_unit`. A sheet with `item`, `date`
 *   and `qty` holds the daily purchases, joined to the items by name.
 * - A new item gets a unique SKU (category prefix + number) unless one is typed. An item already in
 *   the system (same SKU, else same name) is never changed; its purchases are still recorded.
 * - Purchases become posted goods-received entries, one per supplier, date and location, in the
 *   hotel currency (the price the workbook already converted at the rate of the day). A purchase
 *   already recorded (same supplier, date, item and quantity) is skipped, so a second upload of the
 *   same file adds nothing.
 * - A new item is used by no department, unless the uploader is limited to theirs: then by the row's location when
 *   that is one of theirs, else their only department. They cannot upload against an item that isn't theirs.
 * - Everything or nothing: one transaction.
 */
class BulkItemUpload
{
    /** Columns of an item sheet => label. */
    public const ITEM_COLUMNS = [
        'name', 'sku', 'category', 'category_group', 'base_unit', 'bought_in', 'bought_in_size',
        'counted_in', 'counted_in_size', 'supplier', 'location', 'to_check',
    ];

    public function __construct(private StockPoster $poster, private ExchangeRates $rates) {}

    /* ---------- reading ---------- */

    /** @return array{items: array<int, array>, purchases: array<int, array>, currencies: array<string, string>, listed: array<string, string>} */
    public function read(string $path, string $extension): array
    {
        $tables = [];
        if (strtolower($extension) === 'csv') {
            $csv = CsvReader::rows($path);
            $tables['Items'] = $csv['rows'];
        } else {
            try {
                $sheets = app(XlsxReader::class)->read($path, 'Z');
            } catch (\RuntimeException $e) {
                throw new ImportException([$e->getMessage()]);
            }
            foreach ($sheets as $sheet => $rows) {
                $tables[$sheet] = $this->table($rows);
            }
        }

        $items = [];
        $purchases = [];
        $currencies = [];
        $listed = []; // every name on the suppliers sheet, with or without items
        foreach ($tables as $sheet => $rows) {
            if (!$rows) {
                continue;
            }
            $keys = array_keys($rows[0]);
            if (in_array('name', $keys, true) && in_array('base_unit', $keys, true)) {
                foreach ($rows as $r) {
                    if (CsvReader::clean($r['name'] ?? '') === '') {
                        continue;
                    }
                    $item = ['sheet' => $sheet, 'row' => $r['_row']];
                    foreach (self::ITEM_COLUMNS as $c) {
                        $item[$c] = CsvReader::clean($r[$c] ?? '');
                    }
                    $items[] = $item;
                }
            } elseif (in_array('name', $keys, true) && in_array('pays_in', $keys, true)) {
                foreach ($rows as $r) {
                    if (CsvReader::clean($r['name']) !== '') {
                        $currencies[CsvReader::norm($r['name'])] = CsvReader::clean($r['pays_in']);
                        $listed[CsvReader::norm($r['name'])] = CsvReader::clean($r['name']);
                    }
                }
            } elseif (!array_diff(['item', 'date', 'qty'], $keys)) {
                foreach ($rows as $r) {
                    $purchases[] = [
                        'sheet' => $sheet, 'row' => $r['_row'],
                        'item' => CsvReader::clean($r['item'] ?? ''), 'date' => $this->date($r['date'] ?? ''),
                        'supplier' => CsvReader::clean($r['supplier'] ?? ''), 'location' => CsvReader::clean($r['location'] ?? ''),
                        'qty' => CsvReader::number($r['qty'] ?? ''),
                        'price_fc' => CsvReader::number($r['price_fc'] ?? ''), 'price_usd' => CsvReader::number($r['price_usd'] ?? ''),
                        'rate' => CsvReader::number($r['rate'] ?? ''),
                    ];
                }
            }
        }
        if (!$items) {
            throw new ImportException(['No item sheet found. The first row of an item sheet needs the columns "name" and "base_unit". Download the template to see the layout.']);
        }
        if (count($items) > 2000 || count($purchases) > 10000) {
            throw new ImportException(['The file is too large: at most 2,000 items and 10,000 purchase lines at a time.']);
        }

        return ['items' => $items, 'purchases' => $purchases, 'currencies' => $currencies, 'listed' => $listed];
    }

    /** Sheet rows (row => column letter => text) keyed by the headings in row 1. */
    private function table(array $rows): array
    {
        $head = array_shift($rows) ?? [];
        $head = array_map(fn ($h) => CsvReader::key($h), $head);
        $out = [];
        foreach ($rows as $n => $cells) {
            $row = ['_row' => $n];
            foreach ($head as $col => $key) {
                $row[$key] = $cells[$col] ?? '';
            }
            $out[] = $row;
        }

        return $out;
    }

    /** "2026-11-03", or the number Excel keeps a date as. */
    private function date(string $v): ?string
    {
        $v = trim($v);
        if (preg_match('/^\d{5}(\.\d+)?$/', $v)) {
            return \Carbon\Carbon::create(1899, 12, 30)->addDays((int) $v)->toDateString();
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return $v;
        }
        if (preg_match('#^(\d{1,2})[./](\d{1,2})[./](\d{4})$#', $v, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
        }

        return null;
    }

    /* ---------- preview ---------- */

    /** What the preview screen shows: each item with its suggested SKU, whether it exists, and its purchases. */
    public function preview(array $data, ?User $by = null): array
    {
        $existing = InvItem::get(['id', 'name', 'sku']);
        // Someone limited to their departments is told an item exists, not what another department's item is.
        $limit = \App\Support\DepartmentLimit::for($by ?? auth()->user());
        $visible = $limit->active() ? $limit->items(InvItem::query())->pluck('id')->flip() : null;
        $bySku = $existing->filter(fn ($i) => $i->sku)->keyBy(fn ($i) => CsvReader::norm($i->sku));
        $byName = $existing->keyBy(fn ($i) => CsvReader::norm($i->name));

        $bought = [];
        foreach ($data['purchases'] as $p) {
            $k = CsvReader::norm($p['item']);
            $bought[$k] ??= ['count' => 0, 'qty' => 0.0, 'total' => 0.0, 'days' => [], 'last' => null, 'from' => null];
            $bought[$k]['count']++;
            $bought[$k]['qty'] += (float) $p['qty'];
            $bought[$k]['total'] += (float) $p['qty'] * (float) $p[$this->priceKey()];
            $bought[$k]['days'][$p['date']] = true;
            if ($p['date'] && $p['date'] >= (string) $bought[$k]['last']) {
                $bought[$k]['last'] = $p['date'];
                $bought[$k]['price'] = (float) $p[$this->priceKey()];
            }
            $bought[$k]['from'] = min($bought[$k]['from'] ?? $p['date'], $p['date']);
        }

        $next = $this->skuCounters();
        $items = [];
        foreach ($data['items'] as $i => $item) {
            $match = ($item['sku'] !== '' ? $bySku[CsvReader::norm($item['sku'])] ?? null : null) ?? $byName[CsvReader::norm($item['name'])] ?? null;
            $b = $bought[CsvReader::norm($item['name'])] ?? null;
            $hidden = $match && $visible && !isset($visible[$match->id]);
            $items[] = ['i' => $i] + $item + [
                'exists' => !$match ? null : ($hidden ? $item['name'] : ($match->sku ?: $match->name)),
                'hidden' => $hidden,
                'suggested_sku' => $match || $item['sku'] !== '' ? null : $this->nextSku($item['category'], $next),
                'purchases' => $b ? $b['count'] : 0,
                'qty_bought' => $b ? round($b['qty'], 3) : 0,
                'total' => $b ? round($b['total'], 2) : 0,
                'last_price' => $b['price'] ?? null,
            ];
        }

        return $items;
    }

    private function priceKey(): string
    {
        return $this->rates->home() === 'CDF' ? 'price_fc' : 'price_usd';
    }

    /* ---------- SKUs ---------- */

    private function prefix(string $category): string
    {
        $letters = strtoupper(preg_replace('/[^A-Za-z]/', '', Str::ascii($category)));

        return str_pad(substr($letters, 0, 3), 3, 'X');
    }

    /** The next free SKU for a category (also used when an item is added by hand without one). */
    public function newSku(string $category): string
    {
        $counters = $this->skuCounters();

        return $this->nextSku($category, $counters);
    }

    /** prefix => highest number in use. */
    private function skuCounters(): array
    {
        $out = [];
        foreach (InvItem::whereNotNull('sku')->pluck('sku') as $sku) {
            if (preg_match('/^([A-Z]{3})-(\d+)$/', strtoupper($sku), $m)) {
                $out[$m[1]] = max($out[$m[1]] ?? 0, (int) $m[2]);
            }
        }

        return $out;
    }

    private function nextSku(string $category, array &$counters, array $taken = []): string
    {
        $p = $this->prefix($category);
        do {
            $counters[$p] = ($counters[$p] ?? 0) + 1;
            $sku = sprintf('%s-%04d', $p, $counters[$p]);
        } while (isset($taken[CsvReader::norm($sku)]));

        return $sku;
    }

    /* ---------- import ---------- */

    /**
     * @param array $items     rows as edited on the preview (ITEM_COLUMNS keys + `include`)
     * @param array $purchases rows as read from the file
     * @return array{created:int, existing:int, entries:int, lines:int, skipped:int, suppliers:string[], categories:string[], locations:string[]}
     */
    public function import(array $items, array $purchases, bool $withPurchases, User $by, string $source, array $currencies = [], array $listed = []): array
    {
        $plan = $this->check($items, $withPurchases ? $purchases : [], $by, $listed) + ['currencies' => $currencies];

        // One History line for the whole upload, not one per field of a few thousand records.
        $paused = HistoryRecorder::$paused;
        HistoryRecorder::$paused = true;
        try {
            return DB::transaction(fn () => $this->apply($plan, $by, $source));
        } finally {
            HistoryRecorder::$paused = $paused;
        }
    }

    private function check(array $items, array $purchases, User $by, array $listed): array
    {
        $errors = [];
        $items = array_values(array_filter($items, fn ($i) => !empty($i['include'])));
        if (!$items) {
            throw new ImportException(['No item is ticked for import.']);
        }

        $existing = InvItem::get();
        $bySku = $existing->filter(fn ($i) => $i->sku)->keyBy(fn ($i) => CsvReader::norm($i->sku));
        $byName = $existing->keyBy(fn ($i) => CsvReader::norm($i->name));
        $categories = InvCategory::get()->keyBy(fn ($c) => CsvReader::norm($c->name));
        $suppliers = InvSupplier::byName(fn ($name) => CsvReader::norm($name));
        $locations = InvLocation::get()->keyBy(fn ($l) => CsvReader::norm($l->name));
        $limit = \App\Support\DepartmentLimit::for($by);
        $visible = $limit->active() ? $limit->items(InvItem::query())->pluck('id')->flip() : null;

        $newCats = [];
        $newSups = [];
        $newLocs = [];
        $planned = []; // norm name => item plan
        $takenSkus = $bySku->map(fn () => true)->all();

        foreach ($items as $row) {
            $row = array_map(fn ($v) => is_string($v) ? CsvReader::clean($v) : $v, $row);
            $name = $row['name'] ?? '';
            $label = $name !== '' ? $name : 'A row without a name';
            $bad = function (string $m) use (&$errors, $label) { $errors[] = "{$label}: {$m}"; };
            if ($name === '' || mb_strlen($name) > 255) {
                $bad('the name is missing or longer than 255 characters.');
                continue;
            }
            $norm = CsvReader::norm($name);
            if (isset($planned[$norm])) {
                $bad('appears twice in the list. Untick one of them.');
                continue;
            }
            $sku = strtoupper($row['sku'] ?? '');
            $match = ($sku !== '' ? $bySku[CsvReader::norm($sku)] ?? null : null) ?? $byName[$norm] ?? null;

            $size = [];
            foreach (['bought_in_size', 'counted_in_size'] as $f) {
                $v = CsvReader::number((string) ($row[$f] ?? ''));
                if ($v === false || ($v !== null && $v <= 0)) {
                    $bad(str_replace('_', ' ', $f) . ' must be a number above zero.');
                    continue 2;
                }
                $size[$f] = $v ?? 1.0;
            }

            if ($match && $visible && !isset($visible[$match->id])) {
                $bad('is already in the system but is not set up for your department. Untick it.');
                continue;
            }

            if ($match) {
                $planned[$norm] = ['id' => $match->id, 'item' => $match, 'size' => $size['bought_in_size'], 'base' => strtolower($row['base_unit'] ?? ''), 'name' => $name];
                continue;
            }

            if (mb_strlen($sku) > 60) {
                $bad('the SKU is longer than 60 characters.');
                continue;
            }
            if ($sku !== '') {
                if (isset($takenSkus[CsvReader::norm($sku)])) {
                    $bad("SKU {$sku} is used more than once.");
                    continue;
                }
                $takenSkus[CsvReader::norm($sku)] = true;
            }
            $base = strtolower($row['base_unit'] ?? '');
            if (!isset(InvItem::BASE_UNITS[$base])) {
                $bad('choose a base unit.');
                continue;
            }
            if (($row['bought_in'] ?? '') === '' || ($row['counted_in'] ?? '') === '') {
                $bad('fill in both "bought in" and "counted in".');
                continue;
            }
            if (mb_strlen($row['bought_in']) > 60 || mb_strlen($row['counted_in']) > 60) {
                $bad('a unit name is longer than 60 characters.');
                continue;
            }

            $cat = $row['category'] ?? '';
            if ($cat === '') {
                $bad('choose a category.');
                continue;
            }
            $catNorm = CsvReader::norm($cat);
            if (!isset($categories[$catNorm])) {
                $group = CsvReader::norm($row['category_group'] ?? '');
                $newCats[$catNorm] ??= [$cat, isset(InvCategory::GROUPS[$group]) ? $group : 'other'];
            }
            $sup = $row['supplier'] ?? '';
            if ($sup !== '' && !isset($suppliers[CsvReader::norm($sup)])) {
                $newSups[CsvReader::norm($sup)] ??= $sup;
            }

            $departments = [];
            if ($limit->active()) {
                $at = $locations[CsvReader::norm($row['location'] ?? '')] ?? null;
                $mine = $at && $at->type !== 'store' && $limit->has($at->id) ? $at->id : $limit->only();
                if (!$mine) {
                    $bad('say which of your departments uses it (the location column).');
                    continue;
                }
                $departments = [$mine];
            }

            $planned[$norm] = [
                'departments' => $departments,
                'id' => null, 'name' => $name, 'category' => $catNorm, 'supplier' => $sup !== '' ? CsvReader::norm($sup) : null,
                'size' => $size['bought_in_size'], 'base' => $base,
                'data' => [
                    'name' => $name, 'sku' => $sku ?: null, 'base_unit' => $base,
                    'purchase_unit_name' => $row['bought_in'], 'purchase_unit_factor' => $size['bought_in_size'],
                    'count_unit_name' => $row['counted_in'], 'count_unit_factor' => $size['counted_in_size'],
                ],
                'location' => $row['location'] ?? '',
            ];
        }

        // Purchases of the ticked items.
        $buys = [];
        $store = InvLocation::defaultStore();
        $today = now()->toDateString();
        $price = $this->priceKey();
        if ($purchases && !in_array($this->rates->home(), ['USD', 'CDF'], true)) {
            $errors[] = 'Purchases can only be uploaded when the hotel currency is USD or CDF. Untick "Record the purchases".';
            $purchases = [];
        }
        foreach ($purchases as $p) {
            $key = CsvReader::norm($p['item']);
            if (!isset($planned[$key])) {
                continue; // item unticked or not on an item sheet
            }
            $at = "{$p['item']} (purchases row {$p['row']})";
            if (!$p['date'] || $p['date'] > $today) {
                $errors[] = "{$at}: the date is missing, unreadable or in the future.";
                continue;
            }
            if (!$p['qty'] || $p['qty'] <= 0 || $p[$price] === null || $p[$price] === false || $p[$price] < 0) {
                $errors[] = "{$at}: needs a quantity above zero and a price.";
                continue;
            }
            if ($p['supplier'] === '') {
                $errors[] = "{$at}: needs a supplier.";
                continue;
            }
            $supNorm = CsvReader::norm($p['supplier']);
            if (!isset($suppliers[$supNorm])) {
                $newSups[$supNorm] ??= $p['supplier'];
            }
            $loc = $p['location'] !== '' ? $p['location'] : ($planned[$key]['location'] ?? '');
            $locNorm = CsvReader::norm($loc !== '' ? $loc : (string) $store?->name);
            if ($locNorm === '') {
                $errors[] = "{$at}: no location given and there is no store.";
                continue;
            }
            if (isset($locations[$locNorm])) {
                if (!$locations[$locNorm]->is_active) {
                    $errors[] = "{$at}: location \"{$locations[$locNorm]->name}\" is switched off.";
                    continue;
                }
            } else {
                $newLocs[$locNorm] ??= $loc;
            }
            if ($limit->active() && !(isset($locations[$locNorm]) && $limit->has($locations[$locNorm]->id))) {
                $errors[] = "{$at}: you can only add stock to your own departments.";
                continue;
            }

            // The quantity is in the workbook's "bought in" unit; find the same unit on the item.
            $plan = $planned[$key];
            $unit = 'purchase';
            if ($plan['id']) {
                $item = $plan['item'];
                $unit = null;
                // The item may have been converted since (g to kg): read the file's size in its unit.
                $scale = $plan['base'] === $item->base_unit ? 1.0 : (UnitConverter::SCALES[$plan['base']][$item->base_unit] ?? null);
                if ($scale) {
                    foreach ($item->unitChoices() as $k => $choice) {
                        if (abs($choice['factor'] - $plan['size'] / $scale) < 0.001) {
                            $unit = $k;
                        }
                    }
                }
                if (!$unit) {
                    $errors[] = "{$at}: {$item->name} is already in the system with different units, so this purchase can't be converted. Untick the item or correct its units.";
                    continue;
                }
            }
            $buys[] = ['key' => $key, 'sup' => $supNorm, 'loc' => $locNorm, 'date' => $p['date'], 'qty' => (float) $p['qty'],
                'price' => (float) $p[$price], 'rate' => $p['rate'] ?: null, 'unit' => $unit];
        }

        foreach ($listed as $norm => $name) {
            if (!isset($suppliers[$norm])) {
                $newSups[$norm] ??= $name;
            }
        }

        // What this upload creates needs the same rights as creating it by hand.
        $needs = [
            [true, 'inventory_items', 'create', 'add items (Items → Create)'],
            [(bool) ($newCats || $newLocs), 'inventory_setup', 'edit', 'add categories or locations (Inventory setup → Edit)'],
            [(bool) $newSups, 'inventory_purchases', 'create', 'add suppliers (Purchase orders & suppliers → Create)'],
            [(bool) $buys, 'inventory_purchases', 'receive', 'record goods received (Purchase orders & suppliers → Receive)'],
            [(bool) $buys, 'inventory_purchases', 'direct_purchase', 'record direct purchases (Purchase orders & suppliers → Direct purchase)'],
        ];
        foreach ($needs as [$needed, $module, $action, $what]) {
            if ($needed && !$by->hasPermission($module, $action)) {
                array_unshift($errors, "You don't have permission to {$what}.");
            }
        }
        if ($errors) {
            throw new ImportException($errors);
        }

        return compact('planned', 'buys', 'newCats', 'newSups', 'newLocs', 'categories', 'suppliers', 'locations', 'takenSkus');
    }

    private function apply(array $p, User $by, string $source): array
    {
        $categories = $p['categories'];
        foreach ($p['newCats'] as $norm => [$name, $group]) {
            $categories[$norm] = InvCategory::create(['name' => $name, 'group' => $group, 'is_active' => true,
                'sort_order' => (int) InvCategory::max('sort_order') + 1]);
        }
        $suppliers = $p['suppliers'];
        foreach ($p['newSups'] as $norm => $name) {
            // Blank currency = the hotel's own.
            $currency = strtoupper($p['currencies'][$norm] ?? '');
            $currency = isset(ExchangeRates::CURRENCIES[$currency]) && $currency !== $this->rates->home() ? $currency : null;
            $suppliers[$norm] = InvSupplier::create(['name' => $name, 'currency' => $currency, 'is_active' => true]);
        }
        $locations = $p['locations'];
        foreach ($p['newLocs'] as $norm => $name) {
            $locations[$norm] = InvLocation::create(['name' => $name, 'type' => ItemImporter::guessType($name), 'is_active' => true,
                'sort_order' => (int) InvLocation::max('sort_order') + 1]);
        }

        $counters = $this->skuCounters();
        $taken = $p['takenSkus'];
        $items = [];
        $created = 0;
        $existing = 0;
        foreach ($p['planned'] as $key => $plan) {
            if ($plan['id']) {
                $items[$key] = $plan['item'];
                $existing++;
                continue;
            }
            $data = $plan['data'];
            $data['sku'] ??= $this->nextSku($categories[$plan['category']]->name, $counters, $taken);
            $items[$key] = InvItem::create($data + [
                'category_id' => $categories[$plan['category']]->id,
                'default_supplier_id' => $plan['supplier'] ? $suppliers[$plan['supplier']]->id : null,
                'reorder_level' => 0, 'par_level' => 0, 'is_active' => true,
            ]);
            if ($plan['departments']) {
                $items[$key]->departments()->sync($plan['departments']);
            }
            $created++;
        }

        // One goods-received entry per supplier, day and location, oldest first so average cost follows time.
        $groups = [];
        foreach ($p['buys'] as $b) {
            $groups["{$b['date']}|{$b['sup']}|{$b['loc']}"][] = $b;
        }
        ksort($groups);
        $entries = 0;
        $lines = 0;
        $skipped = 0;
        $home = $this->rates->home();
        foreach ($groups as $group) {
            $supplier = $suppliers[$group[0]['sup']];
            $location = $locations[$group[0]['loc']];
            $date = $group[0]['date'];
            $new = [];
            $claimed = [];
            foreach ($group as $b) {
                $item = $items[$b['key']];
                $unit = isset($item->unitChoices()[$b['unit']]) ? $b['unit'] : 'base';
                $qty = round($b['qty'] * $item->unitFactor($unit), 3);
                $done = InvDocumentLine::where('item_id', $item->id)->whereBetween('qty', [$qty - 0.001, $qty + 0.001])
                    ->whereNotIn('id', $claimed)
                    // Limited: only their department's goods count, so another's purchase is neither skipped nor revealed.
                    ->when(\App\Support\DepartmentLimit::for($by)->active(), fn ($q) => $q->where(fn ($w) => $w->where('department_id', $location->id)
                        ->orWhere(fn ($o) => $o->whereNull('department_id')->whereIn('document_id', InvDocument::where('to_location_id', $location->id)->select('id')))))
                    ->whereIn('document_id', InvDocument::where('type', 'purchase')->where('status', 'posted')
                        ->where('supplier_id', $supplier->id)->whereDate('doc_date', $date)->select('id'))
                    ->value('id');
                if ($done) {
                    $claimed[] = $done;
                    $skipped++;
                    continue;
                }
                $new[] = ['item_id' => $item->id, 'qty_entered' => $b['qty'], 'unit' => $unit, 'unit_name' => $item->unitChoices()[$unit]['label'],
                    'unit_factor' => $item->unitFactor($unit), 'qty' => $qty, 'unit_price' => round($b['price'], 4),
                    'amount' => round($b['qty'] * $b['price'], 2)];
            }
            if (!$new) {
                continue;
            }
            $rate = $group[0]['rate'];
            $doc = InvDocument::create([
                'type' => 'purchase', 'number' => InvDocument::nextNumber('purchase'), 'status' => 'draft', 'doc_date' => $date,
                'to_location_id' => $location->id, 'supplier_id' => $supplier->id, 'currency' => $home, 'created_by' => $by->id,
                'notes' => Str::limit("Bulk upload from {$source}." . ($rate && $home !== 'CDF' ? " Francs converted at {$rate} per {$home}." : ''), 1900),
            ]);
            foreach ($new as $line) {
                $doc->lines()->create($line);
            }
            $this->poster->post($doc, $by);
            $entries++;
            $lines += count($new);
        }

        return [
            'created' => $created, 'existing' => $existing, 'entries' => $entries, 'lines' => $lines, 'skipped' => $skipped,
            'suppliers' => array_values($p['newSups']),
            'categories' => array_values(array_map(fn ($c) => $c[0], $p['newCats'])),
            'locations' => array_values($p['newLocs']),
        ];
    }
}
