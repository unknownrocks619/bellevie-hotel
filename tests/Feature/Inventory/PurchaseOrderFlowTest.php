<?php

namespace Tests\Feature\Inventory;

use App\Models\InvBalance;
use App\Models\InvPurchaseOrder;
use App\Models\InvSupplier;
use App\Models\User;
use App\Services\Inventory\PurchaseReceiver;
use App\Services\Inventory\StockPoster;
use Illuminate\Validation\ValidationException;
use LogicException;

class PurchaseOrderFlowTest extends InventoryTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->superAdmin();
        $this->setting('inventory_po_approval_limit', '10000');
    }

    /** PO for $cases cases of Black Label at Rs $price per case. */
    private function po(float $cases, float $price): InvPurchaseOrder
    {
        $item = $this->liquor();
        $po = InvPurchaseOrder::create([
            'number' => InvPurchaseOrder::nextNumber(), 'supplier_id' => InvSupplier::create(['name' => 'Himalayan Spirits'])->id,
            'location_id' => $this->loc('Main Store')->id, 'status' => 'draft', 'order_date' => now()->toDateString(),
            'created_by' => $this->admin->id,
        ]);
        $po->lines()->create(['item_id' => $item->id, 'qty_entered' => $cases, 'unit' => 'purchase', 'unit_name' => 'Case of 12',
            'unit_factor' => 9000, 'qty' => $cases * 9000, 'unit_price' => $price, 'amount' => $cases * $price]);
        $po->recalculateTotal();
        return $po->fresh('lines');
    }

    private function receive(InvPurchaseOrder $po, float $bottles, float $rejectedBottles = 0, bool $closeShort = false)
    {
        $line = $po->lines()->first();
        return app(PurchaseReceiver::class)->receive($po, [
            'doc_date' => now()->toDateString(), 'bill_number' => 'B1',
        ], [
            $line->id => ['qty_entered' => $bottles, 'unit' => 'count', 'rejected' => $rejectedBottles, 'reject_reason' => $rejectedBottles ? 'damaged' : null, 'unit_price' => 6000],
        ], $this->admin, post: true, closeShort: $closeShort);
    }

    public function test_submit_under_limit_goes_straight_to_awaiting_supplier(): void
    {
        $staff = $this->staff(['inventory_purchases.create']);
        $po = $this->po(1, 8000);
        $po->submit($staff);

        $this->assertSame('ordered', $po->fresh()->status);
        $this->assertSame($staff->id, $po->fresh()->approved_by);
    }

    public function test_submit_over_limit_waits_for_approval(): void
    {
        $po = $this->po(2, 72000);
        $po->submit($this->staff(['inventory_purchases.create']));

        $this->assertSame('pending_approval', $po->fresh()->status);
    }

    public function test_approve_moves_to_awaiting_supplier_and_reject_goes_back_to_draft(): void
    {
        $po = $this->po(2, 72000);
        $po->submit($this->admin);
        $po->reject($this->admin, 'Too many cases');
        $this->assertSame('draft', $po->fresh()->status);
        $this->assertSame('Too many cases', $po->fresh()->rejected_note);

        $po->submit($this->admin);
        $po->approve($this->admin);
        $this->assertSame('ordered', $po->fresh()->status);
        $this->assertNotNull($po->fresh()->approved_at);
    }

    public function test_receiving_part_then_the_rest(): void
    {
        $po = $this->po(1, 72000); // 12 bottles
        $po->submit($this->admin);
        $po->approve($this->admin);

        $this->receive($po, 8);
        $this->assertSame('partial', $po->fresh()->status);
        $this->assertSame(6000.0, (float) InvBalance::where('location_id', $this->loc('Main Store')->id)->value('qty'));

        $this->receive($po->fresh(), 3, 1); // 3 good + 1 broken = rest
        $this->assertSame('received', $po->fresh()->status);
        $this->assertNotNull($po->fresh()->closed_at);
        $this->assertSame(8250.0, (float) InvBalance::where('location_id', $this->loc('Main Store')->id)->value('qty'));
    }

    public function test_receiving_more_than_pending_is_refused(): void
    {
        $po = $this->po(1, 72000);
        $po->submit($this->admin);
        $po->approve($this->admin);

        try {
            $this->receive($po, 13);
            $this->fail('Expected ValidationException');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Black Label 750 ml', collect($e->errors())->flatten()->implode(' '));
        }
        $this->assertSame('ordered', $po->fresh()->status);
    }

    public function test_close_short_from_the_receive_form(): void
    {
        $po = $this->po(1, 72000);
        $po->submit($this->admin);
        $po->approve($this->admin);

        $this->receive($po, 8, closeShort: true);
        $this->assertSame('closed_short', $po->fresh()->status);
    }

    public function test_cancel_is_refused_once_something_arrived(): void
    {
        $po = $this->po(1, 72000);
        $po->submit($this->admin);
        $po->approve($this->admin);
        $this->receive($po, 2);

        $this->expectException(LogicException::class);
        $po->fresh()->cancel($this->admin);
    }

    public function test_reversing_a_receipt_reopens_the_order(): void
    {
        $po = $this->po(1, 72000);
        $po->submit($this->admin);
        $po->approve($this->admin);
        $this->receive($po, 4);
        $last = $this->receive($po->fresh(), 8);
        $this->assertSame('received', $po->fresh()->status);

        app(StockPoster::class)->reverse($last, $this->admin, 'wrong count');

        $this->assertSame('partial', $po->fresh()->status);
        $this->assertSame(3000.0, (float) $po->fresh()->lines->first()->received_qty);
    }
}
