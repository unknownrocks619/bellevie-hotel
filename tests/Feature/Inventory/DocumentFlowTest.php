<?php

namespace Tests\Feature\Inventory;

use App\Models\InvBalance;
use App\Models\InvDocument;
use App\Models\InvMovement;
use App\Models\InvSupplier;
use App\Services\Inventory\StockPoster;

class DocumentFlowTest extends InventoryTestCase
{
    /** Opening stock of $base at Main Store, Rs $costPerBase each. */
    private function stock($item, float $base, float $costPerBase, string $location = 'Main Store'): void
    {
        $doc = InvDocument::create(['type' => 'opening', 'number' => InvDocument::nextNumber('opening'), 'status' => 'draft',
            'doc_date' => now()->toDateString(), 'to_location_id' => $this->loc($location)->id]);
        $doc->lines()->create(['item_id' => $item->id, 'qty_entered' => $base, 'unit' => 'base', 'unit_factor' => 1, 'qty' => $base, 'unit_price' => $costPerBase]);
        app(StockPoster::class)->post($doc, $this->superAdmin());
    }

    public function test_issue_over_available_is_refused_and_stays_draft(): void
    {
        $rice = $this->food();
        $this->stock($rice, 10000, 0.2); // 10 kg
        $staff = $this->staff(['inventory_issues.view', 'inventory_issues.create', 'inventory_issues.post']);

        $this->actingAs($staff)->post(route('admin.inventory.issues.store'), [
            'type' => 'issue', 'doc_date' => now()->toDateString(),
            'from_location_id' => $this->loc('Main Store')->id, 'to_location_id' => $this->loc('Kitchen')->id,
            'lines' => [['item_id' => $rice->id, 'qty_entered' => 12, 'unit' => 'count']],
            'action' => 'post',
        ])->assertSessionHas('error');

        $doc = InvDocument::where('type', 'issue')->latest('id')->first();
        $this->assertSame('draft', $doc->status);
        $this->assertSame(0, InvMovement::where('document_id', $doc->id)->count());
    }

    public function test_issue_moves_stock_between_locations(): void
    {
        $rice = $this->food();
        $this->stock($rice, 10000, 0.2);
        $this->actingAs($this->superAdmin())->post(route('admin.inventory.issues.store'), [
            'type' => 'issue', 'doc_date' => now()->toDateString(),
            'from_location_id' => $this->loc('Main Store')->id, 'to_location_id' => $this->loc('Kitchen')->id,
            'lines' => [['item_id' => $rice->id, 'qty_entered' => 4, 'unit' => 'count']],
            'action' => 'post',
        ])->assertSessionHasNoErrors();

        $this->assertEquals(6000, $rice->balanceAt($this->loc('Main Store')->id));
        $this->assertEquals(4000, $rice->balanceAt($this->loc('Kitchen')->id));
    }

    public function test_draft_can_be_edited_then_posted_from_its_routes(): void
    {
        $rice = $this->food();
        $this->stock($rice, 10000, 0.2);
        $admin = $this->superAdmin();
        $data = [
            'type' => 'transfer', 'doc_date' => now()->toDateString(),
            'from_location_id' => $this->loc('Main Store')->id, 'to_location_id' => $this->loc('Banquet')->id,
            'lines' => [['item_id' => $rice->id, 'qty_entered' => 1, 'unit' => 'count']], 'action' => 'save',
        ];
        $this->actingAs($admin)->post(route('admin.inventory.issues.store'), $data);
        $doc = InvDocument::where('type', 'transfer')->latest('id')->firstOrFail();

        $this->get(route('admin.inventory.issues.edit', $doc))->assertOk()->assertSee($doc->number);
        $data['lines'][0]['qty_entered'] = 2;
        $this->put(route('admin.inventory.issues.update', $doc), $data)->assertSessionHasNoErrors();
        $this->post(route('admin.inventory.issues.post', $doc))->assertSessionHasNoErrors();
        $this->get(route('admin.inventory.entries.show', $doc))->assertOk();

        $this->assertSame('posted', $doc->fresh()->status);
        $this->assertEquals(2000, $rice->balanceAt($this->loc('Banquet')->id));
    }

    public function test_large_wastage_by_staff_without_approve_waits_for_approval(): void
    {
        $this->setting('inventory_wastage_approval_value', '5000');
        $bl = $this->liquor();
        $this->stock($bl, 7500, 8, 'Bar'); // 10 bottles at Rs 6,000 each
        $staff = $this->staff(['inventory_wastage.view', 'inventory_wastage.create', 'inventory_wastage.post']);

        $this->actingAs($staff)->post(route('admin.inventory.wastage.store'), [
            'type' => 'wastage', 'doc_date' => now()->toDateString(), 'from_location_id' => $this->loc('Bar')->id,
            'lines' => [['item_id' => $bl->id, 'qty_entered' => 1, 'unit' => 'count', 'reason' => 'broken']],
            'action' => 'post',
        ]);

        $doc = InvDocument::where('type', 'wastage')->latest('id')->first();
        $this->assertSame('pending_approval', $doc->status);
        $this->assertSame(0, InvMovement::where('document_id', $doc->id)->count());

        $manager = $this->staff(['inventory_wastage.view', 'inventory_wastage.approve']);
        $this->actingAs($manager)->post(route('admin.inventory.wastage.approve', $doc))->assertSessionHasNoErrors();

        $this->assertSame('posted', $doc->fresh()->status);
        $this->assertEquals(6750, $bl->balanceAt($this->loc('Bar')->id));
    }

    public function test_direct_purchase_needs_its_permission(): void
    {
        $rice = $this->food();
        $supplier = InvSupplier::create(['name' => 'Valley Traders']);
        $data = [
            'type' => 'purchase', 'doc_date' => now()->toDateString(), 'to_location_id' => $this->loc('Main Store')->id,
            'supplier_id' => $supplier->id, 'bill_number' => 'VT-1',
            'lines' => [['item_id' => $rice->id, 'qty_entered' => 1, 'unit' => 'purchase', 'unit_price' => 5000]],
            'action' => 'post',
        ];

        $this->actingAs($this->staff(['inventory_purchases.view', 'inventory_purchases.create']))
            ->post(route('admin.inventory.purchases.store'), $data)->assertForbidden();

        $this->actingAs($this->staff(['inventory_purchases.view', 'inventory_purchases.direct_purchase', 'inventory_purchases.receive']))
            ->post(route('admin.inventory.purchases.store'), $data)->assertSessionHasNoErrors();
        $this->assertEquals(25000, $rice->balanceAt($this->loc('Main Store')->id));
        $this->assertEquals(0.2, $rice->fresh()->avg_cost);
    }

    public function test_reverse_from_entries_page_is_super_admin_only(): void
    {
        $rice = $this->food();
        $this->stock($rice, 10000, 0.2);
        $doc = InvDocument::where('type', 'opening')->latest('id')->first();

        $this->actingAs($this->staff(['inventory_stock.view']))
            ->post(route('admin.inventory.entries.reverse', $doc), ['note' => 'typo'])->assertForbidden();

        $this->actingAs($this->superAdmin())
            ->post(route('admin.inventory.entries.reverse', $doc), ['note' => 'typo'])->assertSessionHasNoErrors();
        $this->assertSame('reversed', $doc->fresh()->status);
        $this->assertEquals(0, $rice->balanceAt($this->loc('Main Store')->id));
    }
}
