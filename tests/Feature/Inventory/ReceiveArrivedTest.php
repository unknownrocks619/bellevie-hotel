<?php

namespace Tests\Feature\Inventory;

use App\Models\InvPurchaseOrder;
use App\Models\InvSupplier;
use App\Models\User;
use App\Services\Inventory\PurchaseReceiver;
use Illuminate\Validation\ValidationException;

/**
 * Receive goods with "arrived" = everything delivered (rejected included) and a rejected quantity
 * in its own unit: 2 cases arrive, 3 bottles are broken → 21 bottles go into stock.
 */
class ReceiveArrivedTest extends InventoryTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->superAdmin();
        $this->setting('inventory_po_approval_limit', '1000000');
    }

    /** Ordered: $cases cases of Black Label at 72,000 a case (6,000 a bottle), sent to the supplier. */
    private function po(float $cases = 2): InvPurchaseOrder
    {
        $item = $this->liquor();
        $po = InvPurchaseOrder::create([
            'number' => InvPurchaseOrder::nextNumber(), 'supplier_id' => InvSupplier::create(['name' => 'Himalayan Spirits'])->id,
            'location_id' => $this->loc('Main Store')->id, 'status' => 'draft', 'order_date' => now()->toDateString(),
            'created_by' => $this->admin->id,
        ]);
        $po->lines()->create(['item_id' => $item->id, 'qty_entered' => $cases, 'unit' => 'purchase', 'unit_name' => 'Case of 12',
            'unit_factor' => 9000, 'qty' => $cases * 9000, 'unit_price' => 72000, 'amount' => $cases * 72000]);
        $po->recalculateTotal();
        $po->submit($this->admin);
        return $po->fresh('lines');
    }

    private function receive(InvPurchaseOrder $po, array $line)
    {
        return app(PurchaseReceiver::class)->receive($po, ['doc_date' => now()->toDateString()],
            [$po->lines->first()->id => $line + ['unit_price' => 72000]], $this->admin);
    }

    public function test_arrived_includes_rejected_goods_counted_in_their_own_unit(): void
    {
        $po = $this->po(2);
        $grn = $this->receive($po, ['arrived' => 2, 'unit' => 'purchase', 'rejected' => 3, 'reject_unit' => 'count', 'reject_reason' => 'broken']);

        $line = $grn->lines()->first();
        $this->assertEqualsWithDelta(21 * 750, $line->qty, 0.001);          // into stock
        $this->assertEqualsWithDelta(3 * 750, $line->rejected_qty, 0.001);  // refused
        // 21 bottles is not a whole number of cases, so the line is kept in bottles at the bottle price.
        $this->assertSame('count', $line->unit);
        $this->assertEqualsWithDelta(21, $line->qty_entered, 0.001);
        $this->assertEqualsWithDelta(6000, $line->unit_price, 0.01);
        $this->assertEqualsWithDelta(126000, $line->amount, 0.01);
        // Everything that arrived counts against the order: nothing is pending.
        $this->assertSame(0.0, $po->fresh('lines')->lines->first()->pendingQty());
        $this->assertSame('received', $po->fresh()->status);
    }

    public function test_a_whole_rejection_keeps_the_arrived_unit(): void
    {
        $grn = $this->receive($this->po(2), ['arrived' => 2, 'unit' => 'purchase', 'rejected' => 1, 'reject_unit' => 'purchase', 'reject_reason' => 'damaged']);

        $line = $grn->lines()->first();
        $this->assertSame('purchase', $line->unit);
        $this->assertEqualsWithDelta(1, $line->qty_entered, 0.001);
        $this->assertEqualsWithDelta(72000, $line->amount, 0.01);
    }

    public function test_rejecting_more_than_arrived_is_refused(): void
    {
        $this->expectException(ValidationException::class);
        $this->receive($this->po(2), ['arrived' => 1, 'unit' => 'count', 'rejected' => 2, 'reject_unit' => 'count', 'reject_reason' => 'broken']);
    }

    public function test_more_arriving_than_pending_is_refused(): void
    {
        try {
            $this->receive($this->po(2), ['arrived' => 25, 'unit' => 'count']);
            $this->fail('Expected a validation error');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('still pending', collect($e->errors())->flatten()->implode(' '));
        }
    }

    public function test_receive_form_posts_arrived_and_reject_unit(): void
    {
        $po = $this->po(2);
        $id = $po->lines->first()->id;
        $this->actingAs($this->admin)->post(route('admin.inventory.purchase-orders.receive-store', $po), [
            'doc_date' => now()->toDateString(),
            'lines' => [$id => ['arrived' => 2, 'unit' => 'purchase', 'rejected' => 3, 'reject_unit' => 'count', 'reject_reason' => 'broken', 'unit_price' => 72000]],
        ])->assertRedirect(route('admin.inventory.purchase-orders.show', $po));

        $this->assertEqualsWithDelta(21 * 750, $po->fresh()->receipts()->first()->lines()->first()->qty, 0.001);
    }

    public function test_receive_form_shows_pending_in_the_order_unit_with_the_count_below(): void
    {
        $po = $this->po(2);
        $html = $this->actingAs($this->admin)->get(route('admin.inventory.purchase-orders.receive', $po))->assertOk()->getContent();

        $this->assertStringContainsString('2 Case of 12', $html);
        $this->assertStringContainsString('24 btl', $html);
        $this->assertStringContainsString('Arrived', $html);
        $this->assertStringContainsString('Into stock', $html);
        $this->assertStringContainsString('name="lines[' . $po->lines->first()->id . '][reject_unit]"', $html);
    }
}
