<?php

namespace Tests\Feature\Inventory;

use App\Models\InvSupplier;

class SupplierMergeTest extends InventoryTestCase
{
    public function test_merging_moves_everything_and_the_old_name_leads_to_the_kept_supplier(): void
    {
        $this->actingAs($this->superAdmin());
        $from = InvSupplier::create(['name' => 'Zz Old Market', 'phone' => '123', 'is_active' => true]);
        $into = InvSupplier::create(['name' => 'Zz New Market', 'is_active' => true]);
        $item = $this->food(['default_supplier_id' => $from->id]);
        $doc = $this->entry('purchase', $item, 1000, 1, null, 'Main Store');
        \Illuminate\Support\Facades\DB::table('inv_documents')->where('id', $doc->id)->update(['supplier_id' => $from->id]);

        $this->get(route('admin.inventory.suppliers.index'))->assertOk()->assertSee('Merge two suppliers');
        $this->post(route('admin.inventory.suppliers.merge'), ['from' => $from->id, 'into' => $into->id])->assertSessionHasNoErrors();

        $this->assertSame($into->id, $doc->fresh()->supplier_id);
        $this->assertSame($into->id, $item->fresh()->default_supplier_id);
        $this->assertSame('123', $into->fresh()->phone);
        $this->assertSame([$into->id, false], [$from->fresh()->merged_into_id, $from->fresh()->is_active]);
        $this->assertSame($into->id, InvSupplier::byName(fn ($n) => mb_strtolower($n))['zz old market']->id);
        $this->get(route('admin.inventory.suppliers.index', ['status' => 'inactive', 'q' => 'Zz Old']))->assertDontSee('data-bs-toggle="tooltip">Zz Old', false)->assertSee('No suppliers yet.');
        $this->postJson(route('admin.inventory.suppliers.store'), ['name' => 'zz old market'])->assertOk()->assertJson(['id' => $into->id]);
        $this->post(route('admin.inventory.suppliers.merge'), ['from' => $into->id, 'into' => $into->id])->assertSessionHasErrors('merge');
    }

    public function test_merging_needs_its_own_permission(): void
    {
        $this->actingAs($this->staff(['inventory_purchases.view', 'inventory_purchases.edit', 'inventory_purchases.delete']));
        $this->get(route('admin.inventory.suppliers.index'))->assertOk()->assertDontSee('Merge two suppliers');
        $this->post(route('admin.inventory.suppliers.merge'), ['from' => 1, 'into' => 2])->assertForbidden();
    }
}
