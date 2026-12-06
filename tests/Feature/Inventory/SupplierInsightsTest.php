<?php

namespace Tests\Feature\Inventory;

use App\Models\InvDocument;
use App\Models\InvItem;
use App\Models\InvPurchaseOrder;
use App\Models\InvSupplier;
use App\Services\Inventory\PurchaseReceiver;
use App\Services\Inventory\StockPoster;
use App\Services\Inventory\SupplierInsights;

class SupplierInsightsTest extends InventoryTestCase
{
    private InvSupplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setting('currency', 'USD');
        $this->setting('inventory_po_approval_limit', '1000000');
        $this->supplier = InvSupplier::create(['name' => 'Kivu Foods']);
    }

    /** Direct purchase of $bags 25 kg bags at $price a bag, $daysAgo days ago. */
    private function buy(InvItem $item, float $bags, float $price, int $daysAgo, bool $post = true): InvDocument
    {
        $doc = InvDocument::create(['type' => 'purchase', 'number' => InvDocument::nextNumber('purchase'), 'status' => 'draft',
            'doc_date' => now()->subDays($daysAgo)->toDateString(), 'to_location_id' => $this->loc('Main Store')->id, 'supplier_id' => $this->supplier->id]);
        $doc->lines()->create(['item_id' => $item->id, 'qty_entered' => $bags, 'unit' => 'purchase', 'unit_factor' => 25000,
            'qty' => $bags * 25000, 'unit_price' => $price]);
        return $post ? app(StockPoster::class)->post($doc, $this->superAdmin()) : $doc;
    }

    private function po(InvItem $item, float $bags, int $orderedDaysAgo, ?int $expectedDaysAgo): InvPurchaseOrder
    {
        $po = InvPurchaseOrder::create(['number' => InvPurchaseOrder::nextNumber(), 'supplier_id' => $this->supplier->id,
            'location_id' => $this->loc('Main Store')->id, 'status' => 'draft', 'order_date' => now()->subDays($orderedDaysAgo)->toDateString(),
            'expected_date' => $expectedDaysAgo === null ? null : now()->subDays($expectedDaysAgo)->toDateString()]);
        $po->lines()->create(['item_id' => $item->id, 'qty_entered' => $bags, 'unit' => 'purchase', 'unit_factor' => 25000,
            'qty' => $bags * 25000, 'unit_price' => 50, 'amount' => $bags * 50]);
        $po->recalculateTotal();
        $po->submit($this->superAdmin());
        return $po->fresh('lines');
    }

    public function test_spend_counts_posted_purchases_only(): void
    {
        $rice = $this->food();
        $this->buy($rice, 2, 50, 3);        // 100 this month (or last month early in the month)
        $this->buy($rice, 4, 50, 40);       // 200
        $this->buy($rice, 9, 50, 2, post: false);   // draft
        $reversed = $this->buy($rice, 1, 50, 1);
        app(StockPoster::class)->reverse($reversed->fresh(), $this->superAdmin(), 'Wrong supplier');

        $s = app(SupplierInsights::class)->spend($this->supplier);
        $this->assertEqualsWithDelta(300, $s['year_home'], 0.01);
        $this->assertEqualsWithDelta(300, $s['year'], 0.01);
        $this->assertCount(12, $s['chart']['labels']);
        $this->assertEqualsWithDelta(300, array_sum($s['chart']['series'][0]['data']), 0.01);
    }

    public function test_delivery_measures_lead_time_on_time_and_fill_rate(): void
    {
        $rice = $this->food();
        $po = $this->po($rice, 4, 10, 6);   // expected 4 days after ordering
        $line = $po->lines->first();
        app(PurchaseReceiver::class)->receive($po, ['doc_date' => now()->subDays(2)->toDateString()], [   // arrived after 8 days: late
            $line->id => ['qty_entered' => 3, 'unit' => 'purchase', 'rejected' => 0],
        ], $this->superAdmin(), closeShort: true);

        $d = app(SupplierInsights::class)->delivery($this->supplier);
        $this->assertSame(1, $d['orders']);
        $this->assertEqualsWithDelta(8, $d['lead_days'], 0.01);
        $this->assertSame(0.0, $d['on_time_pct']);
        $this->assertEqualsWithDelta(75, $d['fill_pct'], 0.01);
    }

    public function test_price_changes_compare_the_last_two_prices(): void
    {
        $rice = $this->food();
        $this->buy($rice, 2, 50, 20);
        $this->buy($rice, 2, 55, 5);

        $p = collect(app(SupplierInsights::class)->prices($this->supplier))->firstWhere('item.id', $rice->id);
        $this->assertEqualsWithDelta(55, $p['last'], 0.001);
        $this->assertEqualsWithDelta(50, $p['previous'], 0.001);
        $this->assertEqualsWithDelta(10, $p['change_pct'], 0.01);
    }

    public function test_each_insight_shows_only_with_its_own_permission(): void
    {
        $this->buy($this->food(), 2, 50, 3);
        $staff = $this->staff(['inventory_purchases.view', 'inventory_purchases.edit', 'inventory_purchases.supplier_spend']);

        $this->actingAs($staff)->get(route('admin.inventory.suppliers.edit', $this->supplier))->assertOk()
            ->assertSee('data-insight="spend"', false)
            ->assertDontSee('data-insight="delivery"', false)
            ->assertDontSee('data-insight="prices"', false)
            ->assertDontSee('data-insight="orders"', false);

        $this->actingAs($this->superAdmin())->get(route('admin.inventory.suppliers.edit', $this->supplier))->assertOk()
            ->assertSee('data-insight="spend"', false)->assertSee('data-insight="delivery"', false)
            ->assertSee('data-insight="prices"', false)->assertSee('data-insight="orders"', false);
    }

    public function test_the_supplier_currency_is_saved(): void
    {
        $this->actingAs($this->superAdmin())->put(route('admin.inventory.suppliers.update', $this->supplier), [
            'name' => 'Kivu Foods', 'currency' => 'CDF', 'is_active' => 1,
        ])->assertRedirect();
        $this->assertSame('CDF', $this->supplier->fresh()->currency);
    }
}
