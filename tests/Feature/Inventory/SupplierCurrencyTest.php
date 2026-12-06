<?php

namespace Tests\Feature\Inventory;

use App\Models\ExchangeRate;
use App\Models\InvDocument;
use App\Models\InvPurchaseOrder;
use App\Models\InvSupplier;
use App\Services\Inventory\PurchaseReceiver;
use App\Services\Inventory\StockException;
use App\Services\Inventory\StockPoster;

class SupplierCurrencyTest extends InventoryTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->setting('currency', 'USD');
        $this->setting('inventory_po_approval_limit', '10000');
        // 1 EUR = 1.10 USD on the 1st, 1.20 USD from the 4th
        ExchangeRate::create(['rate_date' => now()->subDays(10)->toDateString(), 'currency' => 'USD', 'cdf_per_unit' => 2000]);
        ExchangeRate::create(['rate_date' => now()->subDays(10)->toDateString(), 'currency' => 'EUR', 'cdf_per_unit' => 2200]);
        ExchangeRate::create(['rate_date' => now()->subDays(3)->toDateString(), 'currency' => 'EUR', 'cdf_per_unit' => 2400]);
    }

    private function euroPo(float $cases, float $pricePerCase): InvPurchaseOrder
    {
        $item = $this->liquor();
        $supplier = InvSupplier::create(['name' => 'Bordeaux Wines', 'currency' => 'EUR']);
        $po = InvPurchaseOrder::create([
            'number' => InvPurchaseOrder::nextNumber(), 'supplier_id' => $supplier->id, 'location_id' => $this->loc('Main Store')->id,
            'status' => 'draft', 'order_date' => now()->subDays(5)->toDateString(), 'created_by' => $this->superAdmin()->id,
        ]);
        $po->lines()->create(['item_id' => $item->id, 'qty_entered' => $cases, 'unit' => 'purchase', 'unit_name' => 'Case of 12',
            'unit_factor' => 9000, 'qty' => $cases * 9000, 'unit_price' => $pricePerCase, 'amount' => $cases * $pricePerCase]);
        $po->recalculateTotal();
        return $po->fresh('lines');
    }

    public function test_a_purchase_order_is_always_in_the_supplier_currency_at_the_order_date_rate(): void
    {
        $po = $this->euroPo(1, 900);

        $this->assertSame('EUR', $po->currency);
        $this->assertEqualsWithDelta(1.1, $po->exchange_rate, 1e-9);
        $this->assertEqualsWithDelta(990, $po->homeTotal(), 0.001);
    }

    public function test_the_approval_limit_is_checked_in_the_hotel_currency(): void
    {
        $po = $this->euroPo(10, 950);          // EUR 9,500 = USD 10,450
        $po->submit($this->superAdmin());

        $this->assertSame('pending_approval', $po->fresh()->status);
    }

    public function test_received_stock_is_costed_in_the_hotel_currency_at_the_receipt_date_rate(): void
    {
        $po = $this->euroPo(1, 900);           // EUR 900 a case = EUR 0.10 per ml
        $po->submit($this->superAdmin());
        $line = $po->lines()->first();

        $grn = app(PurchaseReceiver::class)->receive($po, ['doc_date' => now()->toDateString()], [
            $line->id => ['qty_entered' => 1, 'unit' => 'purchase'],
        ], $this->superAdmin());

        $this->assertSame('EUR', $grn->currency);
        $this->assertEqualsWithDelta(1.2, $grn->exchange_rate, 1e-9);       // today's rate, not the order date's 1.1
        $this->assertEqualsWithDelta(0.12, $line->item->fresh()->avg_cost, 1e-6);
        $this->assertEqualsWithDelta(1080, $grn->movements()->sum('value'), 0.01);
    }

    public function test_a_direct_purchase_from_a_foreign_supplier_is_converted(): void
    {
        $item = $this->food();
        $doc = InvDocument::create(['type' => 'purchase', 'number' => InvDocument::nextNumber('purchase'), 'status' => 'draft',
            'doc_date' => now()->toDateString(), 'to_location_id' => $this->loc('Main Store')->id,
            'supplier_id' => InvSupplier::create(['name' => 'Kinshasa Market', 'currency' => 'CDF'])->id]);
        $doc->lines()->create(['item_id' => $item->id, 'qty_entered' => 1, 'unit' => 'purchase', 'unit_factor' => 25000, 'qty' => 25000, 'unit_price' => 100000]);

        $doc = app(StockPoster::class)->post($doc, $this->superAdmin());

        $this->assertSame('CDF', $doc->currency);
        $this->assertEqualsWithDelta(50, $doc->movements()->sum('value'), 0.01);   // CDF 100,000 / 2,000
    }

    public function test_a_supplier_in_the_hotel_currency_needs_no_rate(): void
    {
        ExchangeRate::query()->delete();
        $item = $this->food();
        $doc = InvDocument::create(['type' => 'purchase', 'number' => InvDocument::nextNumber('purchase'), 'status' => 'draft',
            'doc_date' => now()->toDateString(), 'to_location_id' => $this->loc('Main Store')->id,
            'supplier_id' => InvSupplier::create(['name' => 'Local'])->id]);
        $doc->lines()->create(['item_id' => $item->id, 'qty_entered' => 1, 'unit' => 'base', 'unit_factor' => 1, 'qty' => 1000, 'unit_price' => 2]);

        $doc = app(StockPoster::class)->post($doc, $this->superAdmin());
        $this->assertSame('USD', $doc->currency);
        $this->assertEqualsWithDelta(2000, $doc->movements()->sum('value'), 0.01);
    }

    public function test_receiving_without_a_rate_is_refused(): void
    {
        $po = $this->euroPo(1, 900);
        $po->submit($this->superAdmin());
        ExchangeRate::where('currency', 'EUR')->delete();

        $this->expectException(StockException::class);
        app(PurchaseReceiver::class)->receive($po, ['doc_date' => now()->toDateString()], [
            $po->lines()->first()->id => ['qty_entered' => 1, 'unit' => 'purchase'],
        ], $this->superAdmin());
    }
}
