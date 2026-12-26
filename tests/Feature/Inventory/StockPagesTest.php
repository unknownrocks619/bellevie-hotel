<?php

namespace Tests\Feature\Inventory;

use App\Models\InvDocument;
use App\Models\InvPurchaseOrder;
use App\Models\InvSupplier;
use App\Services\Inventory\ReorderPlanner;
use App\Services\Inventory\StockPoster;

class StockPagesTest extends InventoryTestCase
{
    private function stock($item, float $base, float $cost): void
    {
        $doc = InvDocument::create(['type' => 'opening', 'number' => InvDocument::nextNumber('opening'), 'status' => 'draft',
            'doc_date' => now()->toDateString(), 'to_location_id' => $this->loc('Main Store')->id]);
        $doc->lines()->create(['item_id' => $item->id, 'qty_entered' => $base, 'unit' => 'base', 'unit_factor' => 1, 'qty' => $base, 'unit_price' => $cost]);
        app(StockPoster::class)->post($doc, $this->superAdmin());
    }

    public function test_costs_are_hidden_without_see_costs(): void
    {
        $rice = $this->food(['name' => 'Costly rice zz']);
        $this->stock($rice, 10000, 0.25); // Rs 2,500

        $this->actingAs($this->staff(['inventory_stock.view']));
        $this->get(route('admin.inventory.stock.index'))->assertOk()->assertSee('Costly rice zz')->assertDontSee('2,500.00');
        $csv = $this->get(route('admin.inventory.stock.export'))->streamedContent();
        $this->assertStringNotContainsString('Value', $csv);

        $this->actingAs($this->staff(['inventory_stock.view', 'inventory_stock.see_costs']));
        $this->get(route('admin.inventory.stock.index'))->assertSee('2,500.00');
    }

    public function test_reorder_suggests_whole_cases_up_to_par(): void
    {
        $supplier = InvSupplier::create(['name' => 'Himalayan Spirits']);
        $od = $this->liquor(['name' => 'Old Durbar 750 ml', 'reorder_level' => 6, 'par_level' => 24, 'default_supplier_id' => $supplier->id]);
        $this->stock($od, 3000, 2); // 4 bottles

        $groups = app(ReorderPlanner::class)->suggestions();
        $line = collect($groups[$supplier->id]['lines'])->firstWhere('item.id', $od->id);
        $this->assertEquals(2, $line['suggested']);

        $this->actingAs($this->superAdmin())->post(route('admin.inventory.reorder.store'), [
            'supplier_id' => $supplier->id, 'items' => [$od->id => 2],
        ])->assertRedirect();
        $po = InvPurchaseOrder::where('supplier_id', $supplier->id)->latest('id')->firstOrFail();
        $this->assertSame('draft', $po->status);
        $this->assertEquals(18000, $po->lines()->first()->qty);
    }

    public function test_reorder_without_a_bought_in_unit_suggests_in_the_counted_in_unit(): void
    {
        $supplier = InvSupplier::create(['name' => 'Kivu Grains ' . uniqid()]);
        // Rice kept in grams and counted in kg, with no "Bought in" unit: 6.5 kg in store, par 150 kg.
        $rice = $this->food(['name' => 'Loose rice zz', 'purchase_unit_name' => null, 'purchase_unit_factor' => 1, 'default_supplier_id' => $supplier->id]);
        $this->stock($rice, 6500, 0.002); // 2 per kg

        $groups = app(ReorderPlanner::class)->suggestions();
        $line = collect($groups[$supplier->id]['lines'])->firstWhere('item.id', $rice->id);
        $this->assertEquals(144, $line['suggested']); // kilos, not 143,500 grams
        $this->assertEquals(2, $line['unit_price']);
        $this->assertEquals(288, $line['amount']);

        $this->actingAs($this->superAdmin())->post(route('admin.inventory.reorder.store'), [
            'supplier_id' => $supplier->id, 'items' => [$rice->id => $line['suggested']],
        ])->assertRedirect();
        $ordered = InvPurchaseOrder::where('supplier_id', $supplier->id)->latest('id')->firstOrFail()->lines()->first();
        $this->assertEquals(144000, $ordered->qty);
        $this->assertSame('kg', $ordered->unit_name);
        $this->assertEquals(288, $ordered->amount);
    }

    public function test_reorder_with_no_named_units_orders_in_the_base_unit(): void
    {
        $supplier = InvSupplier::create(['name' => 'Plain Goods ' . uniqid()]);
        // A leftover size with no unit name must not scale the order either way.
        $salt = $this->food(['name' => 'Salt zz', 'purchase_unit_name' => null, 'purchase_unit_factor' => 25000,
            'count_unit_name' => null, 'count_unit_factor' => 1, 'reorder_level' => 500, 'par_level' => 2000, 'default_supplier_id' => $supplier->id]);
        $this->stock($salt, 100, 0.01);

        $line = collect(app(ReorderPlanner::class)->suggestions()[$supplier->id]['lines'])->firstWhere('item.id', $salt->id);
        $this->assertEquals(1900, $line['suggested']);

        $this->actingAs($this->superAdmin())->post(route('admin.inventory.reorder.store'), [
            'supplier_id' => $supplier->id, 'items' => [$salt->id => 1900],
        ])->assertRedirect();
        $ordered = InvPurchaseOrder::where('supplier_id', $supplier->id)->latest('id')->firstOrFail()->lines()->first();
        $this->assertEquals(1900, $ordered->qty);
        $this->assertSame('g', $ordered->unit_name);
    }
}
