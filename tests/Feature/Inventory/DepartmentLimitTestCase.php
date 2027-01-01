<?php

namespace Tests\Feature\Inventory;

use App\Models\InvDocument;
use App\Models\InvItem;
use App\Models\InvLocation;
use App\Models\InvPurchaseOrder;
use App\Models\InvSupplier;
use App\Models\User;
use App\Services\Inventory\StockPoster;

/** Shared set-up for "Only their own departments": a limited person, and orders and entries for different departments. */
abstract class DepartmentLimitTestCase extends InventoryTestCase
{
    protected const TICK = 'inventory_stock.own_departments';

    private array $items = [];

    /** A staff member with the tick, in these departments. */
    protected function limited(array $departments, array $permissions = []): User
    {
        $user = $this->staff(array_merge($permissions, [self::TICK]));
        $user->departments()->sync(array_map(fn ($name) => $this->loc($name)->id, $departments));

        return $user;
    }

    /**
     * One item per name, so a page can be checked for another department's item. It belongs to every department,
     * so what hides a record from a limited person in these tests is the record's own department.
     */
    protected function thing(string $name): InvItem
    {
        return $this->items[$name] ??= tap($this->food(['name' => $name]),
            fn (InvItem $i) => $i->departments()->sync(InvLocation::departments()->modelKeys()));
    }

    /** thing() with these departments only ([] = none). */
    protected function tagged(string $name, array $departments): InvItem
    {
        $item = $this->thing($name);
        $item->departments()->sync(array_map(fn ($d) => $this->loc($d)->id, $departments));

        return $item;
    }

    protected function supplier(): InvSupplier
    {
        return InvSupplier::firstOrCreate(['name' => 'Fresh Foods']);
    }

    /**
     * An order with one line per entry: department name (or '' = kept where delivered) => [item name, price per kg].
     * 10 kg each, so a line's total is ten times its price.
     */
    protected function order(array $lines, string $deliverTo = 'Main Store', string $status = 'ordered'): InvPurchaseOrder
    {
        $po = InvPurchaseOrder::create([
            'number' => InvPurchaseOrder::nextNumber(), 'supplier_id' => $this->supplier()->id, 'location_id' => $this->loc($deliverTo)->id,
            'status' => 'draft', 'order_date' => now()->toDateString(), 'created_by' => $this->superAdmin()->id,
        ]);
        foreach ($lines as $department => [$name, $price]) {
            $po->lines()->create([
                'item_id' => $this->thing($name)->id, 'department_id' => $department === '' ? null : $this->loc($department)->id,
                'qty_entered' => 10, 'unit' => 'count', 'unit_name' => 'kg', 'unit_factor' => 1000, 'qty' => 10000,
                'unit_price' => $price, 'amount' => 10 * $price,
            ]);
        }
        $po->recalculateTotal();
        $po->update(['status' => $status]);

        return $po->fresh('lines');
    }

    /** A draft entry. $lines: item name => department name (or null). */
    protected function draft(string $type, ?string $from, ?string $to, array $lines): InvDocument
    {
        $doc = InvDocument::create([
            'type' => $type, 'number' => InvDocument::nextNumber($type), 'status' => 'draft', 'doc_date' => now()->toDateString(),
            'from_location_id' => $from ? $this->loc($from)->id : null, 'to_location_id' => $to ? $this->loc($to)->id : null,
            'supplier_id' => in_array($type, ['purchase', 'purchase_return'], true) ? $this->supplier()->id : null,
            'reason' => in_array($type, ['wastage', 'complimentary'], true) ? 'spoiled' : null,
        ]);
        foreach ($lines as $name => $department) {
            $doc->lines()->create([
                'item_id' => $this->thing($name)->id, 'department_id' => $department ? $this->loc($department)->id : null,
                'qty_entered' => 5, 'unit' => 'count', 'unit_name' => 'kg', 'unit_factor' => 1000, 'qty' => 5000, 'unit_price' => 100, 'amount' => 500,
            ]);
        }

        return $doc;
    }

    protected function posted(InvDocument $doc): InvDocument
    {
        return app(StockPoster::class)->post($doc, $this->superAdmin());
    }
}
