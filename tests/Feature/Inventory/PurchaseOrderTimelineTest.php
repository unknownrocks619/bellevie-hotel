<?php

namespace Tests\Feature\Inventory;

use App\Models\InvPurchaseOrder;
use App\Models\InvSupplier;
use App\Services\Inventory\PurchaseReceiver;

/** The order page shows what actually happened, not a fixed list of steps. */
class PurchaseOrderTimelineTest extends InventoryTestCase
{
    private function po(float $price = 10): InvPurchaseOrder
    {
        $this->setting('inventory_po_approval_limit', '10000');
        $rice = $this->food();
        $po = InvPurchaseOrder::create([
            'number' => InvPurchaseOrder::nextNumber(), 'supplier_id' => InvSupplier::create(['name' => 'Fresh Foods'])->id,
            'location_id' => $this->loc('Main Store')->id, 'status' => 'draft', 'order_date' => now()->toDateString(), 'created_by' => $this->superAdmin()->id,
        ]);
        $po->lines()->create(['item_id' => $rice->id, 'qty_entered' => 4, 'unit' => 'purchase', 'unit_name' => 'Bag', 'unit_factor' => 25000,
            'qty' => 100000, 'unit_price' => $price, 'amount' => 4 * $price]);
        $po->recalculateTotal();
        return $po->fresh('lines');
    }

    private function receive(InvPurchaseOrder $po, float $bags): void
    {
        app(PurchaseReceiver::class)->receive($po->fresh(), ['doc_date' => now()->toDateString()],
            [$po->lines->first()->id => ['qty_entered' => $bags, 'unit' => 'purchase']], $this->superAdmin());
    }

    private function labels(InvPurchaseOrder $po): array
    {
        return array_map(fn ($e) => $e['state'] . ':' . $e['label'], $po->fresh(['receipts', 'lines'])->timeline());
    }

    public function test_an_order_received_in_one_delivery_never_shows_partially_received(): void
    {
        $po = $this->po();
        $po->submit($this->superAdmin());
        $this->receive($po, 4);

        $labels = $this->labels($po);
        $this->assertSame(['done:Created', 'done:Ordered', 'done:Delivery 1', 'now:Received in full'], $labels);
        $this->assertStringContainsString('100% of the order', $po->fresh(['receipts', 'lines'])->timeline()[2]['sub']);
    }

    public function test_each_delivery_is_its_own_event_with_its_share(): void
    {
        $po = $this->po();
        $po->submit($this->superAdmin());
        $this->receive($po, 1);
        $this->assertSame(['done:Created', 'done:Ordered', 'done:Delivery 1', 'next:Rest of the goods'], $this->labels($po));

        $this->receive($po, 3);
        $events = $po->fresh(['receipts', 'lines'])->timeline();
        $this->assertSame(['done:Created', 'done:Ordered', 'done:Delivery 1', 'done:Delivery 2', 'now:Received in full'], $this->labels($po));
        $this->assertStringContainsString('25% of the order', $events[2]['sub']);
        $this->assertStringContainsString('75% of the order', $events[3]['sub']);
    }

    public function test_approval_appears_only_when_the_order_needed_it(): void
    {
        $po = $this->po(5000);                       // 20,000 > 10,000
        $po->submit($this->superAdmin());
        $this->assertSame(['done:Created', 'done:Submitted', 'now:Waiting for approval'], $this->labels($po));

        $po->approve($this->superAdmin());
        $this->assertSame(['done:Created', 'done:Submitted', 'done:Approved', 'next:Goods arrive'], $this->labels($po));
    }

    public function test_a_draft_shows_the_next_step_and_a_cancelled_order_ends_there(): void
    {
        $po = $this->po();
        $this->assertSame(['done:Created', 'next:Submit the order'], $this->labels($po));

        $po->cancel($this->superAdmin());
        $this->assertSame(['done:Created', 'now:Cancelled'], $this->labels($po));
    }

    public function test_closing_short_ends_the_timeline(): void
    {
        $po = $this->po();
        $po->submit($this->superAdmin());
        $this->receive($po, 1);
        $po->fresh()->closeShort($this->superAdmin(), 'Supplier out of stock');
        $this->assertSame(['done:Created', 'done:Ordered', 'done:Delivery 1', 'now:Closed short'], $this->labels($po));

        $this->actingAs($this->superAdmin());
        $this->get(route('admin.inventory.purchase-orders.show', $po))->assertOk()->assertSee('Delivery 1')->assertDontSee('Partially received');
    }
}
