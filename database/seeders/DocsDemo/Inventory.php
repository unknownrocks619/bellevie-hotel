<?php

namespace Database\Seeders\DocsDemo;

use App\Models\InvCategory;
use App\Models\InvDocument;
use App\Models\InvItem;
use App\Models\InvItemLocation;
use App\Models\InvLocation;
use App\Models\InvPurchaseOrder;
use App\Models\InvSupplier;
use App\Models\User;
use App\Services\Inventory\BarMath;
use App\Services\Inventory\PurchaseReceiver;
use App\Services\Inventory\StockPoster;

/** Stock: suppliers, items, opening stock, purchase orders in every state, receipts, issues, wastage, counts and a bar sheet. */
class Inventory
{
    /** @var array<string, InvItem> */
    private array $items = [];

    /** @var array<string, InvLocation> */
    private array $locations = [];

    /** @var array<string, InvSupplier> */
    private array $suppliers = [];

    public function __construct(private Demo $demo)
    {
    }

    public function run(): void
    {
        $d = $this->demo;
        $d->at(-70, '09:00', fn () => $d->as($d->get('owner'), function () {
            $this->setup();
            $this->items();
        }));
        $this->opening();
        $this->orders();
        $this->movements();
        $this->counting();

        $d->keep('invItems', $this->items);
    }

    private function setup(): void
    {
        foreach (InvLocation::all() as $location) {
            $this->locations[$location->type] = $location;
        }
        $this->locations['housekeeping'] = InvLocation::firstOrCreate(['name' => 'Housekeeping'], ['type' => 'housekeeping', 'sort_order' => 6, 'is_active' => true, 'allows_negative' => false, 'is_default_store' => false]);

        $rows = [
            'foods' => ['Sample Foods Wholesale (demo)', 'Pat Example', 'USD', 'Dry goods, dairy, meat.'],
            'bev' => ['Example Beverage Distributors (demo)', 'Lee Placeholder', 'USD', 'Drinks. Delivers on weekdays.'],
            'market' => ['Placeholder Fresh Market (demo)', 'Jo Specimen', 'USD', 'Fresh vegetables and fish.'],
            'linen' => ['Fictional Linen Supplies (demo)', 'Sam Mockup', 'EUR', 'Linen and guest supplies, billed in euros.'],
            'old' => ['Retired Trading Co. (demo)', 'Max Testcase', 'USD', 'No longer used.'],
        ];
        $n = 0;
        foreach ($rows as $key => [$name, $contact, $currency, $notes]) {
            $n++;
            $this->suppliers[$key] = InvSupplier::create([
                'name' => $name, 'contact_person' => $contact, 'phone' => '+000 000 03' . str_pad((string) $n, 2, '0', STR_PAD_LEFT), 'email' => "orders{$n}@supplier.example.test",
                'pan_number' => 'DEMO-SUP-' . $n, 'currency' => $currency, 'address' => $n . ' Warehouse Lane, Sampleville', 'notes' => $notes, 'is_active' => $key !== 'old',
            ]);
        }
    }

    private function items(): void
    {
        // key => [category, name, base unit, count unit, count factor, bought as, bought factor, reorder, par, supplier, extra]
        $rows = [
            'chicken' => ['Meat & fish', 'Chicken breast', 'g', 'kg', 1000, 'Box 10 kg', 10000, 15, 40, 'foods', []],
            'beef' => ['Meat & fish', 'Beef fillet', 'g', 'kg', 1000, 'Box 5 kg', 5000, 8, 20, 'foods', ['is_key_item' => true]],
            'fish' => ['Meat & fish', 'Tilapia', 'g', 'kg', 1000, 'Crate 10 kg', 10000, 10, 25, 'market', []],
            'tomato' => ['Vegetables & fruit', 'Tomatoes', 'g', 'kg', 1000, 'Crate 10 kg', 10000, 8, 20, 'market', []],
            'onion' => ['Vegetables & fruit', 'Onions', 'g', 'kg', 1000, 'Sack 25 kg', 25000, 10, 30, 'market', []],
            'potato' => ['Vegetables & fruit', 'Potatoes', 'g', 'kg', 1000, 'Sack 25 kg', 25000, 20, 50, 'market', []],
            'milk' => ['Dairy', 'Fresh milk', 'ml', 'L', 1000, 'Crate 12 x 1 L', 12000, 24, 48, 'foods', []],
            'cheese' => ['Dairy', 'Cheddar cheese', 'g', 'kg', 1000, 'Block 2 kg', 2000, 3, 8, 'foods', []],
            'eggs' => ['Dairy', 'Eggs', 'pcs', 'pcs', 1, 'Tray of 30', 30, 90, 300, 'foods', []],
            'rice' => ['Dry goods', 'Long grain rice', 'g', 'kg', 1000, 'Bag 25 kg', 25000, 25, 75, 'foods', ['is_key_item' => true]],
            'oil' => ['Dry goods', 'Cooking oil', 'ml', 'L', 1000, 'Drum 20 L', 20000, 15, 40, 'foods', []],
            'flour' => ['Dry goods', 'Wheat flour', 'g', 'kg', 1000, 'Bag 25 kg', 25000, 20, 50, 'foods', []],
            'coffee' => ['Dry goods', 'Coffee beans', 'g', 'kg', 1000, 'Bag 5 kg', 5000, 4, 10, 'foods', []],
            'bread' => ['Bakery', 'Bread rolls', 'pcs', 'pcs', 1, 'Tray of 24', 24, 48, 120, 'foods', []],
            'gin' => ['Liquor', 'Sample London Gin 750 ml', 'ml', 'Bottle', 750, 'Case of 6', 4500, 6, 12, 'bev', ['is_liquor' => true, 'bottle_ml' => 750, 'peg_small_ml' => 30, 'peg_large_ml' => 60, 'spillage_pct' => 3, 'bottle_empty_g' => 480, 'bottle_full_g' => 1180, 'sale_price_small' => 5, 'sale_price_large' => 9, 'is_key_item' => true]],
            'vodka' => ['Liquor', 'Demo Vodka 750 ml', 'ml', 'Bottle', 750, 'Case of 6', 4500, 4, 10, 'bev', ['is_liquor' => true, 'bottle_ml' => 750, 'peg_small_ml' => 30, 'peg_large_ml' => 60, 'spillage_pct' => 3, 'sale_price_small' => 5, 'sale_price_large' => 9]],
            'whisky' => ['Liquor', 'Example Blended Whisky 700 ml', 'ml', 'Bottle', 700, 'Case of 6', 4200, 6, 12, 'bev', ['is_liquor' => true, 'bottle_ml' => 700, 'peg_small_ml' => 30, 'peg_large_ml' => 60, 'spillage_pct' => 3, 'sale_price_small' => 6, 'sale_price_large' => 11, 'is_key_item' => true]],
            'lager' => ['Beer', 'Test Lager 33 cl', 'pcs', 'pcs', 1, 'Case of 24', 24, 72, 192, 'bev', ['sale_price_large' => 3]],
            'stout' => ['Beer', 'Mock Stout 33 cl', 'pcs', 'pcs', 1, 'Case of 24', 24, 48, 96, 'bev', ['sale_price_large' => 4]],
            'wine' => ['Wine', 'Demo Red Wine 750 ml', 'pcs', 'pcs', 1, 'Case of 12', 12, 12, 36, 'bev', ['sale_price_large' => 22]],
            'tonic' => ['Mixers & soft drinks', 'Tonic water 25 cl', 'pcs', 'pcs', 1, 'Case of 24', 24, 48, 120, 'bev', []],
            'cola' => ['Mixers & soft drinks', 'Cola 33 cl', 'pcs', 'pcs', 1, 'Case of 24', 24, 48, 144, 'bev', []],
            'water' => ['Mixers & soft drinks', 'Mineral water 1.5 L', 'pcs', 'pcs', 1, 'Pack of 6', 6, 60, 180, 'bev', ['is_key_item' => true]],
            'choc' => ['Minibar', 'Chocolate bar', 'pcs', 'pcs', 1, 'Box of 40', 40, 30, 80, 'foods', []],
            'nuts' => ['Minibar', 'Salted nuts 50 g', 'pcs', 'pcs', 1, 'Box of 30', 30, 20, 60, 'foods', []],
            'towel' => ['Housekeeping', 'Bath towel', 'pcs', 'pcs', 1, 'Bundle of 10', 10, 40, 100, 'linen', []],
            'sheet' => ['Housekeeping', 'Bed sheet (king)', 'pcs', 'pcs', 1, 'Bundle of 10', 10, 30, 60, 'linen', []],
            'soap' => ['Housekeeping', 'Guest soap bar', 'pcs', 'pcs', 1, 'Carton of 200', 200, 150, 500, 'linen', []],
            'paper' => ['Housekeeping', 'Toilet roll', 'pcs', 'pcs', 1, 'Pack of 48', 48, 96, 288, 'linen', []],
        ];
        $categories = InvCategory::all()->keyBy('name');
        $n = 0;
        foreach ($rows as $key => [$category, $name, $base, $count, $countF, $bought, $boughtF, $reorder, $par, $supplier, $extra]) {
            $n++;
            $this->items[$key] = InvItem::create($extra + [
                'category_id' => $categories[$category]->id, 'name' => $name, 'sku' => 'DEMO-' . str_pad((string) $n, 3, '0', STR_PAD_LEFT), 'base_unit' => $base,
                'count_unit_name' => $count, 'count_unit_factor' => $countF, 'purchase_unit_name' => $bought, 'purchase_unit_factor' => $boughtF,
                'reorder_level' => $reorder, 'par_level' => $par, 'default_supplier_id' => $this->suppliers[$supplier]->id, 'is_active' => true,
            ]);
        }
        $this->items['retired'] = InvItem::create([
            'category_id' => $categories['Mixers & soft drinks']->id, 'name' => 'Old brand juice (discontinued)', 'sku' => 'DEMO-999', 'base_unit' => 'pcs',
            'count_unit_name' => 'pcs', 'count_unit_factor' => 1, 'purchase_unit_name' => 'Case of 12', 'purchase_unit_factor' => 12, 'is_active' => false,
        ]);
        // Which departments use what; coffee and the retired juice are left with none on purpose.
        $uses = [
            'kitchen' => ['chicken', 'beef', 'fish', 'tomato', 'onion', 'potato', 'milk', 'cheese', 'eggs', 'rice', 'oil', 'flour', 'bread'],
            'bar' => ['gin', 'vodka', 'whisky', 'lager', 'stout', 'wine', 'tonic', 'cola', 'water', 'nuts'],
            'banquet' => ['rice', 'bread', 'wine', 'cola', 'water'],
            'minibar' => ['choc', 'nuts', 'cola', 'water'],
            'housekeeping' => ['towel', 'sheet', 'soap', 'paper'],
        ];
        foreach ($uses as $department => $keys) {
            foreach ($keys as $key) {
                $this->items[$key]->departments()->attach($this->locations[$department]->id);
            }
        }
        foreach ([['water', 'minibar', 12, 24], ['choc', 'minibar', 6, 18], ['towel', 'housekeeping', 10, 30]] as [$item, $location, $reorder, $par]) {
            InvItemLocation::create(['item_id' => $this->items[$item]->id, 'location_id' => $this->locations[$location]->id, 'reorder_level' => $reorder, 'par_level' => $par]);
        }
    }

    private function opening(): void
    {
        // [quantity in count units, cost per count unit in USD]
        $main = [
            'chicken' => [30, 4.2], 'beef' => [14, 11], 'fish' => [18, 5], 'tomato' => [16, 1.6], 'onion' => [24, 0.9], 'potato' => [45, 0.8], 'milk' => [36, 1.1], 'cheese' => [6, 8.5],
            'eggs' => [240, 0.18], 'rice' => [80, 1.3], 'oil' => [30, 2.1], 'flour' => [40, 0.9], 'coffee' => [9, 9.5], 'bread' => [96, 0.25], 'gin' => [12, 11], 'vodka' => [8, 9], 'whisky' => [10, 16],
            'lager' => [168, 0.8], 'stout' => [60, 1.1], 'wine' => [30, 6.5], 'tonic' => [96, 0.45], 'cola' => [120, 0.4], 'water' => [150, 0.55], 'choc' => [60, 0.7], 'nuts' => [40, 0.6],
            'towel' => [90, 4.5], 'sheet' => [44, 12], 'soap' => [420, 0.15], 'paper' => [200, 0.3],
        ];
        $bar = ['gin' => [4, 11], 'vodka' => [3, 9], 'whisky' => [4, 16], 'lager' => [48, 0.8], 'stout' => [24, 1.1], 'tonic' => [24, 0.45], 'cola' => [24, 0.4], 'wine' => [8, 6.5]];
        $this->entry('opening', -62, ['to_location_id' => $this->locations['store']->id, 'notes' => 'Opening stock of the main store.'], $this->priced($main));
        $this->entry('opening', -62, ['to_location_id' => $this->locations['bar']->id, 'notes' => 'Opening stock of the bar.'], $this->priced($bar));
    }

    private function orders(): void
    {
        $d = $this->demo;
        $owner = $d->get('owner');
        $store = $d->get('store');
        $receiver = app(PurchaseReceiver::class);

        // Received in full, part of it handed straight to the kitchen.
        $full = $this->order('foods', -30, -27, [['chicken', 2, 41, 'kitchen'], ['rice', 2, 31], ['oil', 1, 40], ['eggs', 8, 5.2]], 'Monthly dry goods order.');
        $this->submit($full, -30);
        $d->at(-28, '09:00', fn () => $full->fresh()->markSent($store));
        $this->receive($full, -27, ['bill_number' => 'DEMO-BILL-1001', 'bill_amount' => 196.6, 'notes' => 'Delivered complete.'], null);
        $d->keep('receivedOrder', $full->fresh());

        // Partly received, some rejected.
        $part = $this->order('bev', -14, -11, [['lager', 6, 19], ['tonic', 4, 10.8], ['whisky', 2, 92]], 'Drinks for the weekend.');
        $this->submit($part, -14);
        $d->at(-13, '10:00', fn () => $part->fresh()->markSent($store));
        $lines = $part->lines()->with('item')->get()->keyBy(fn ($l) => $l->item->name);
        $this->receive($part, -11, ['bill_number' => 'DEMO-BILL-1002', 'notes' => 'Short delivery: rest to follow.'], [
            $lines['Test Lager 33 cl']->id => ['arrived' => 4, 'unit' => 'purchase', 'rejected' => 0],
            $lines['Tonic water 25 cl']->id => ['arrived' => 4, 'unit' => 'purchase', 'rejected' => 6, 'reject_unit' => 'count', 'reject_reason' => 'Dented cans'],
        ]);
        $d->keep('partialOrder', $part->fresh());

        // Sent, still expected (late).
        $late = $this->order('linen', -10, -4, [['towel', 4, 38], ['soap', 1, 26], ['paper', 2, 12]], 'Linen and guest supplies.');
        $this->submit($late, -10);
        $d->at(-9, '11:00', fn () => $late->fresh()->markSent($store));
        $d->keep('lateOrder', $late->fresh());

        $sent = $this->order('market', -2, 2, [['tomato', 3, 16], ['onion', 1, 22], ['fish', 2, 50]], 'Fresh produce for the week.');
        $this->submit($sent, -2);
        $d->at(-2, '16:00', fn () => $sent->fresh()->markSent($store));

        // Over the approval limit: waiting for a manager.
        $big = $this->order('bev', -1, 6, [['whisky', 10, 95], ['wine', 12, 74], ['gin', 6, 66]], 'End of year stock-up.');
        $this->submit($big, -1);
        $d->keep('approvalOrder', $big->fresh());

        $this->order('foods', 0, 5, [['coffee', 2, 47], ['flour', 2, 22]], 'To be completed before sending.');

        $short = $this->order('foods', -22, -19, [['cheese', 4, 17], ['milk', 3, 13]], 'Dairy.');
        $this->submit($short, -22);
        $shortLines = $short->lines()->with('item')->get()->keyBy(fn ($l) => $l->item->name);
        $this->receive($short, -19, ['bill_number' => 'DEMO-BILL-1003'], [$shortLines['Fresh milk']->id => ['arrived' => 3, 'unit' => 'purchase', 'rejected' => 0], $shortLines['Cheddar cheese']->id => ['arrived' => 2, 'unit' => 'purchase', 'rejected' => 0]]);
        $d->at(-18, '09:00', fn () => $short->fresh()->closeShort($owner, 'Supplier cannot deliver the rest of the cheese this month.'));

        $cancelled = $this->order('foods', -17, -14, [['choc', 2, 27]], 'Ordered twice by mistake.');
        $this->submit($cancelled, -17);
        $d->at(-16, '09:00', fn () => $cancelled->fresh()->cancel($owner));

        // A delivery without a purchase order, and part of it sent back.
        $direct = $this->entry('purchase', -7, [
            'to_location_id' => $this->locations['store']->id, 'supplier_id' => $this->suppliers['foods']->id, 'bill_number' => 'DEMO-BILL-1004', 'notes' => 'Cash purchase at the market.',
        ], [['item' => 'bread', 'qty' => 4, 'unit' => 'purchase', 'price' => 5.5], ['item' => 'eggs', 'qty' => 3, 'unit' => 'purchase', 'price' => 5.4], ['item' => 'coffee', 'qty' => 1, 'unit' => 'purchase', 'price' => 55]]);
        $d->keep('directReceipt', $direct);
        $this->entry('purchase_return', -6, [
            'from_location_id' => $this->locations['store']->id, 'supplier_id' => $this->suppliers['foods']->id, 'reason' => 'damaged', 'notes' => 'Cracked eggs returned.',
        ], [['item' => 'eggs', 'qty' => 1, 'unit' => 'purchase', 'price' => 5.4]]);
    }

    private function movements(): void
    {
        $store = $this->locations['store']->id;
        $to = fn (string $type) => $this->locations[$type]->id;
        $lines = fn (array $list) => array_map(fn ($r) => ['item' => $r[0], 'qty' => $r[1], 'unit' => $r[2] ?? 'count'], $list);

        foreach ([-21, -14, -7, -2] as $i => $day) {
            $this->entry('issue', $day, ['from_location_id' => $store, 'to_location_id' => $to('kitchen'), 'notes' => 'Weekly kitchen requisition.'],
                $lines([['chicken', 6 + $i], ['beef', 2], ['tomato', 3], ['onion', 3], ['potato', 8], ['rice', 12], ['oil', 4], ['milk', 6]]));
        }
        // What the kitchen actually cooked with (this is what the food cost comes from).
        foreach ([-18, -11, -4, -1] as $i => $day) {
            $this->entry('complimentary', $day, ['from_location_id' => $to('kitchen'), 'reason' => 'kitchen_use', 'notes' => 'Used in the kitchen this week.'],
                $lines([['chicken', 5 + $i], ['beef', 1.5], ['tomato', 2.5], ['onion', 2], ['potato', 6], ['rice', 9], ['oil', 3], ['milk', 4]]));
        }
        $this->entry('issue', -9, ['from_location_id' => $store, 'to_location_id' => $to('bar')], $lines([['lager', 48], ['stout', 12], ['tonic', 24], ['cola', 24], ['gin', 2], ['whisky', 2]]));
        $this->entry('issue', -5, ['from_location_id' => $store, 'to_location_id' => $to('housekeeping')], $lines([['towel', 40], ['sheet', 20], ['soap', 300], ['paper', 120]]));
        $this->entry('issue', -4, ['from_location_id' => $store, 'to_location_id' => $to('minibar')], $lines([['water', 48], ['choc', 30], ['nuts', 25]]));
        $this->entry('transfer', -3, ['from_location_id' => $to('bar'), 'to_location_id' => $to('banquet'), 'notes' => 'For the conference dinner.'], $lines([['wine', 6], ['cola', 12]]));
        $this->entry('issue', -1, ['from_location_id' => $store, 'to_location_id' => $to('kitchen'), 'notes' => 'Draft: still being picked.'], $lines([['flour', 5], ['cheese', 1]]), false);

        $this->entry('wastage', -9, ['from_location_id' => $to('kitchen'), 'reason' => 'spoiled', 'notes' => 'Left out of the cold room.'], $lines([['tomato', 1.5], ['milk', 2]]));
        $this->entry('wastage', -3, ['from_location_id' => $to('bar'), 'reason' => 'broken'], $lines([['wine', 1]]));
        $this->entry('complimentary', -4, ['from_location_id' => $to('bar'), 'reason' => 'complimentary_guest', 'notes' => 'Welcome drinks for a VIP guest.'], $lines([['lager', 4], ['tonic', 2]]));
        // Started and not finished: a delivery without an order, and opening stock for the banquet store.
        $this->entry('purchase', 0, ['to_location_id' => $store, 'supplier_id' => $this->suppliers['bev']->id, 'bill_number' => 'DEMO-BILL-1005', 'notes' => 'Draft: waiting for the bill.'],
            [['item' => 'water', 'qty' => 10, 'unit' => 'purchase', 'price' => 3.3]], false);
        $this->entry('opening', 0, ['to_location_id' => $to('banquet'), 'notes' => 'Draft: still being counted.'],
            [['item' => 'wine', 'qty' => 6, 'unit' => 'count', 'price' => 6.5], ['item' => 'water', 'qty' => 24, 'unit' => 'count', 'price' => 0.55]], false);

        $waste = $this->entry('wastage', -1, ['from_location_id' => $store, 'reason' => 'damaged', 'notes' => 'Water damage in the store: needs approval.'], $lines([['sheet', 6], ['towel', 8]]), false);
        $waste->forceFill(['status' => 'pending_approval', 'total_value' => 108])->save();
        $this->demo->keep('wastageAwaiting', $waste);
    }

    private function counting(): void
    {
        $d = $this->demo;
        $store = $this->locations['store'];

        // A posted count of the main store with a few differences.
        $differences = ['rice' => -3.0, 'soap' => -35, 'water' => -4, 'oil' => 1.0];
        $lines = [];
        foreach (['rice', 'oil', 'flour', 'coffee', 'water', 'soap', 'paper', 'towel', 'cola'] as $key) {
            $item = $this->items[$key]->fresh();
            $have = $item->inCountUnits($item->balanceAt($store->id));
            $counted = max(0, $have + ($differences[$key] ?? 0));
            $lines[] = ['item' => $key, 'qty' => $counted, 'unit' => 'count', 'counted' => $item->toBase($counted, 'count')];
        }
        $count = $this->entry('count', -1, ['from_location_id' => $store->id, 'notes' => 'Month-end spot count.'], $lines);
        $d->keep('stockCount', $count);
        $draft = [];
        foreach (['chicken', 'beef', 'tomato', 'potato'] as $key) {
            $item = $this->items[$key];
            $draft[] = ['item' => $key, 'qty' => 0, 'unit' => 'count', 'counted' => null];
        }
        $this->entry('count', 0, ['from_location_id' => $this->locations['kitchen']->id, 'notes' => 'Kitchen count in progress.'], $draft, false);

        // Bar closing sheets: yesterday posted (one bottle short), today in progress.
        $bar = $this->locations['bar'];
        $sheet = function (array $rows) use ($bar) {
            $lines = [];
            foreach ($rows as [$key, $small, $large, $comp, $off]) {
                $item = $this->items[$key]->fresh();
                $balance = $item->balanceAt($bar->id);
                $sold = $item->soldByPeg() ? $small * $item->peg_small_ml + $large * $item->peg_large_ml : $large * ($item->count_unit_factor ?: 1);
                $left = max(0, $balance - $sold - $comp + $off);
                if ($item->is_liquor) {
                    $full = floor($left / $item->bottle_ml);
                    $open = round($left - $full * $item->bottle_ml, 1);
                } else {
                    $full = $left;
                    $open = null;
                }
                $lines[] = [
                    'item' => $key, 'qty' => 0, 'unit' => 'count', 'counted' => BarMath::countedQty($item, $full, $open, null),
                    'extra' => ['sold_small' => $item->soldByPeg() ? $small : null, 'sold_large' => $large ?: null, 'comp_qty' => $comp ?: null, 'full_bottles' => $full, 'open_ml' => $open,
                        'note' => $off < -100 ? 'Bottle unaccounted for: asked the night shift.' : null],
                ];
            }

            return $lines;
        };
        $posted = $this->entry('bar_sheet', -1, ['from_location_id' => $bar->id, 'notes' => 'Closing sheet.'], $sheet([
            ['gin', 8, 3, 0, 0], ['vodka', 4, 1, 0, -40], ['whisky', 6, 4, 0, -700], ['lager', 0, 21, 2, 0], ['stout', 0, 7, 0, 0], ['tonic', 0, 9, 0, -2], ['cola', 0, 14, 0, 0],
        ]));
        $d->keep('barSheet', $posted);
        $this->entry('bar_sheet', 0, ['from_location_id' => $bar->id], $sheet([['gin', 2, 1, 0, 0], ['lager', 0, 5, 0, 0]]), false);
    }

    // ------------------------------------------------------------------ helpers

    private function priced(array $rows): array
    {
        $out = [];
        foreach ($rows as $key => [$qty, $price]) {
            $out[] = ['item' => $key, 'qty' => $qty, 'unit' => 'count', 'price' => $price];
        }

        return $out;
    }

    private function user(): User
    {
        return $this->demo->get('owner');
    }

    /** One stock entry made (and, by default, posted) on a day. */
    private function entry(string $type, int $day, array $fields, array $lines, bool $post = true): InvDocument
    {
        $d = $this->demo;

        return $d->at($day, $type === 'bar_sheet' ? '23:00' : ($type === 'count' ? '17:00' : '10:00'), fn () => $d->as($this->user(), function () use ($d, $type, $fields, $lines, $post) {
            $doc = InvDocument::create($fields + [
                'type' => $type, 'number' => InvDocument::nextNumber($type), 'status' => 'draft', 'doc_date' => today()->toDateString(), 'created_by' => $d->get('store')->id,
            ]);
            foreach ($lines as $line) {
                $item = $this->items[$line['item']];
                $unit = $line['unit'];
                $doc->lines()->create(($line['extra'] ?? []) + [
                    'item_id' => $item->id, 'qty_entered' => $line['qty'], 'unit' => $unit, 'unit_name' => $item->unitLabel($unit), 'unit_factor' => $item->unitFactor($unit),
                    'qty' => $item->toBase($line['qty'], $unit), 'unit_price' => $line['price'] ?? 0, 'counted_qty' => $line['counted'] ?? null,
                ]);
            }

            return $post ? app(StockPoster::class)->post($doc, $this->user()) : $doc->fresh();
        }));
    }

    /** A purchase order: lines are [item, quantity in "bought as" units, price per that unit in the supplier's currency, department?]. */
    private function order(string $supplier, int $day, int $expected, array $lines, string $notes): InvPurchaseOrder
    {
        $d = $this->demo;

        return $d->at($day, '09:30', fn () => $d->as($d->get('store'), function () use ($d, $supplier, $expected, $lines, $notes) {
            $po = InvPurchaseOrder::create([
                'number' => InvPurchaseOrder::nextNumber(), 'supplier_id' => $this->suppliers[$supplier]->id, 'location_id' => $this->locations['store']->id, 'status' => 'draft',
                'order_date' => today()->toDateString(), 'expected_date' => $d->date($expected), 'notes' => $notes, 'created_by' => $d->get('store')->id,
                'prices_include_tax' => InvPurchaseOrder::pricesIncludeTaxByDefault(),
            ]);
            foreach ($lines as $line) {
                [$key, $qty, $price] = $line;
                $item = $this->items[$key];
                [$amount, $tax] = InvPurchaseOrder::lineAmounts($qty, $price, 0, 0, (bool) $po->prices_include_tax);
                $po->lines()->create([
                    'item_id' => $item->id, 'department_id' => isset($line[3]) ? $this->locations[$line[3]]->id : null, 'qty_entered' => $qty, 'unit' => 'purchase',
                    'unit_name' => $item->unitLabel('purchase'), 'unit_factor' => $item->unitFactor('purchase'), 'qty' => $item->toBase($qty, 'purchase'), 'unit_price' => $price,
                    'discount_pct' => 0, 'tax_rate' => 0, 'amount' => $amount, 'tax_amount' => $tax,
                ]);
            }
            $po->recalculateTotal();

            return $po->fresh();
        }));
    }

    private function submit(InvPurchaseOrder $po, int $day): void
    {
        $d = $this->demo;
        $d->at($day, '10:00', fn () => $d->as($d->get('store'), fn () => $po->fresh()->submit($d->get('store'))));
        $po->refresh();
        // Anything over the limit is approved by the manager, except the order left waiting on purpose (dated yesterday).
        if ($po->status === 'pending_approval' && $day < -1) {
            $d->at($day, '11:00', fn () => $d->as($d->get('owner'), fn () => $po->fresh()->approve($d->get('owner'))));
        }
    }

    /** $lines null = everything ordered arrived. */
    private function receive(InvPurchaseOrder $po, int $day, array $header, ?array $lines): void
    {
        $d = $this->demo;
        $d->at($day, '12:00', fn () => $d->as($d->get('store'), function () use ($d, $po, $header, $lines) {
            $po = $po->fresh();
            $lines ??= $po->lines->mapWithKeys(fn ($l) => [$l->id => ['arrived' => $l->qty_entered, 'unit' => 'purchase', 'rejected' => 0]])->all();
            app(PurchaseReceiver::class)->receive($po, $header + ['doc_date' => today()->toDateString()], $lines, $d->get('store'));
        }));
    }
}
