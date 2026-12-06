<?php

namespace Tests\Feature\Inventory;

use App\Models\InvPurchaseOrder;
use App\Models\InvSupplier;
use App\Services\Inventory\PurchaseReceiver;

/** Discount and tax on purchase order lines, and editing an order after it was submitted. */
class PurchaseOrderPricingTest extends InventoryTestCase
{
    private array $extra = [];

    private function savePo(array $lines, ?InvPurchaseOrder $po = null, string $action = 'save')
    {
        $data = [
            'supplier_id' => InvSupplier::firstOrCreate(['name' => 'Fresh Foods'])->id, 'location_id' => $this->loc('Main Store')->id,
            'order_date' => now()->toDateString(), 'action' => $action, 'lines' => $lines,
        ] + $this->extra;
        return $po
            ? $this->put(route('admin.inventory.purchase-orders.update', $po), $data)
            : $this->post(route('admin.inventory.purchase-orders.store'), $data);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->setting('currency', 'USD');
        $this->setting('inventory_po_approval_limit', '10000');
        $this->actingAs($this->superAdmin());
    }

    public function test_each_line_takes_a_discount_and_a_tax_rate_and_the_order_totals_add_up(): void
    {
        $rice = $this->food();
        // 10 bags × 100 = 1,000 − 10% = 900 + 16% VAT = 1,044 ; 5 bags × 40 = 200, no discount, exempt
        $this->savePo([
            ['item_id' => $rice->id, 'qty_entered' => 10, 'unit' => 'purchase', 'unit_price' => 100, 'discount_pct' => 10, 'tax_rate' => 16],
            ['item_id' => $rice->id, 'qty_entered' => 5, 'unit' => 'purchase', 'unit_price' => 40, 'discount_pct' => '', 'tax_rate' => 0],
        ])->assertRedirect();

        $po = InvPurchaseOrder::latest('id')->first();
        $first = $po->lines->first();
        $this->assertEqualsWithDelta(900, $first->amount, 0.001);       // after discount, before tax
        $this->assertEqualsWithDelta(144, $first->tax_amount, 0.001);
        $this->assertEqualsWithDelta(1044, $first->lineTotal(), 0.001);
        $this->assertEqualsWithDelta(1200, $po->subtotal, 0.001);
        $this->assertEqualsWithDelta(100, $po->discount_total, 0.001);
        $this->assertEqualsWithDelta(144, $po->tax_total, 0.001);
        $this->assertEqualsWithDelta(1244, $po->total, 0.001);

        $this->get(route('admin.inventory.purchase-orders.show', $po))->assertOk()->assertSee('1,244.00')->assertSee('VAT 16%');
        $this->get(route('admin.inventory.purchase-orders.print', $po))->assertOk()->assertSee('1,244.00')->assertSee('Discount');
    }

    public function test_only_the_configured_tax_rates_are_accepted(): void
    {
        $this->savePo([['item_id' => $this->food()->id, 'qty_entered' => 1, 'unit' => 'purchase', 'unit_price' => 10, 'tax_rate' => 7]])
            ->assertSessionHasErrors('lines.0.tax_rate');
    }

    public function test_stock_is_costed_after_discount_and_without_reclaimable_vat(): void
    {
        $rice = $this->food();
        $this->savePo([['item_id' => $rice->id, 'qty_entered' => 1, 'unit' => 'purchase', 'unit_price' => 100, 'discount_pct' => 20, 'tax_rate' => 16]], null, 'submit');
        $po = InvPurchaseOrder::latest('id')->first();
        $line = $po->lines->first();

        app(PurchaseReceiver::class)->receive($po, ['doc_date' => now()->toDateString()], [$line->id => ['qty_entered' => 1, 'unit' => 'purchase']], $this->superAdmin());
        $this->assertEqualsWithDelta(80 / 25000, $rice->fresh()->avg_cost, 1e-9);
    }

    public function test_vat_goes_into_stock_cost_when_the_hotel_cannot_reclaim_it(): void
    {
        $this->setting('inventory_vat_in_cost', 1);
        $rice = $this->food();
        $this->savePo([['item_id' => $rice->id, 'qty_entered' => 1, 'unit' => 'purchase', 'unit_price' => 100, 'tax_rate' => 16]], null, 'submit');
        $po = InvPurchaseOrder::latest('id')->first();

        app(PurchaseReceiver::class)->receive($po, ['doc_date' => now()->toDateString()], [$po->lines->first()->id => ['qty_entered' => 1, 'unit' => 'purchase']], $this->superAdmin());
        $this->assertEqualsWithDelta(116 / 25000, $rice->fresh()->avg_cost, 1e-9);
    }

    public function test_an_order_waiting_for_approval_can_be_edited_and_goes_back_to_draft(): void
    {
        $rice = $this->food();
        $this->savePo([['item_id' => $rice->id, 'qty_entered' => 150, 'unit' => 'purchase', 'unit_price' => 150]], null, 'submit');
        $po = InvPurchaseOrder::latest('id')->first();
        $this->assertSame('pending_approval', $po->status);

        $this->get(route('admin.inventory.purchase-orders.show', $po))->assertSee(route('admin.inventory.purchase-orders.edit', $po));
        $this->get(route('admin.inventory.purchase-orders.edit', $po))->assertOk()->assertSee('goes back to draft');
        $this->savePo([['item_id' => $rice->id, 'qty_entered' => 10, 'unit' => 'purchase', 'unit_price' => 150]], $po)->assertRedirect();

        $po->refresh();
        $this->assertSame('draft', $po->status);
        $this->assertEqualsWithDelta(1500, $po->total, 0.001);
        $this->assertNull($po->submitted_at);
    }

    public function test_an_approved_order_can_be_edited_until_goods_arrive(): void
    {
        $rice = $this->food();
        $this->savePo([['item_id' => $rice->id, 'qty_entered' => 1, 'unit' => 'purchase', 'unit_price' => 100]], null, 'submit');
        $po = InvPurchaseOrder::latest('id')->first();
        $this->assertSame('ordered', $po->status);
        $this->assertTrue($po->isEditable());

        app(PurchaseReceiver::class)->receive($po, ['doc_date' => now()->toDateString()], [$po->lines->first()->id => ['qty_entered' => 0.5, 'unit' => 'purchase']], $this->superAdmin());
        $this->assertFalse($po->fresh()->isEditable());
        $this->get(route('admin.inventory.purchase-orders.edit', $po))->assertRedirect(route('admin.inventory.purchase-orders.show', $po));
    }

    public function test_prices_can_include_vat_when_the_setting_says_so(): void
    {
        $this->setting('inventory_prices_include_vat', 1);
        $rice = $this->food();
        $this->get(route('admin.inventory.purchase-orders.create'))->assertOk()->assertSee('Include VAT (VAT is part of the price)');
        // 10 bags at 116 with VAT, 16%: line total 1,160 = 1,000 + 160 VAT
        $this->savePo([['item_id' => $rice->id, 'qty_entered' => 10, 'unit' => 'purchase', 'unit_price' => 116, 'tax_rate' => 16]]);

        $po = InvPurchaseOrder::latest('id')->first();
        $this->assertTrue($po->prices_include_tax);
        $line = $po->lines->first();
        $this->assertEqualsWithDelta(1000, $line->amount, 0.001);
        $this->assertEqualsWithDelta(160, $line->tax_amount, 0.001);
        $this->assertEqualsWithDelta(1160, $po->total, 0.001);
        $this->assertEqualsWithDelta(1160, $po->subtotal, 0.001);
        $this->assertEqualsWithDelta(160, $po->tax_total, 0.001);
        $this->assertEqualsWithDelta(100, $line->netUnitPrice(), 0.0001);   // stock cost per bag, without VAT
        $this->get(route('admin.inventory.purchase-orders.show', $po))->assertSee('VAT included');
    }

    public function test_discount_on_vat_inclusive_prices(): void
    {
        $rice = $this->food();
        $this->extra = ['prices_include_tax' => 1];
        // 10 × 116 = 1,160 − 10% = 1,044 paid, of which VAT 144
        $this->savePo([['item_id' => $rice->id, 'qty_entered' => 10, 'unit' => 'purchase', 'unit_price' => 116, 'discount_pct' => 10, 'tax_rate' => 16]]);

        $po = InvPurchaseOrder::latest('id')->first();
        $this->assertEqualsWithDelta(116, $po->discount_total, 0.001);
        $this->assertEqualsWithDelta(144, $po->tax_total, 0.001);
        $this->assertEqualsWithDelta(1044, $po->total, 0.001);
        $this->assertEqualsWithDelta(90, $po->lines->first()->netUnitPrice(), 0.0001);
    }

    public function test_changing_the_setting_does_not_change_existing_orders(): void
    {
        $rice = $this->food();
        $this->savePo([['item_id' => $rice->id, 'qty_entered' => 1, 'unit' => 'purchase', 'unit_price' => 100, 'tax_rate' => 16]]);
        $po = InvPurchaseOrder::latest('id')->first();

        $this->setting('inventory_prices_include_vat', 1);
        $this->assertFalse($po->fresh()->prices_include_tax);
        $this->assertEqualsWithDelta(116, $po->fresh()->total, 0.001);
        $this->get(route('admin.inventory.purchase-orders.edit', $po))->assertOk()->assertSee('value="0" selected', false);
    }
}
