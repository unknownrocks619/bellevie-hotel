<?php

namespace Tests\Feature\Inventory;

use App\Models\InvDocument;
use App\Models\InvPurchaseOrder;
use App\Models\InvSupplier;
use App\Services\Inventory\PurchaseReceiver;
use App\Services\Inventory\StockPoster;

/** Every inventory page renders with real data in it (detail pages, all report and setup tabs). */
class PagesRenderTest extends InventoryTestCase
{
    public function test_pages_render_with_data(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin);
        $supplier = InvSupplier::create(['name' => 'Himalayan Spirits', 'phone' => '01-4400000']);
        $bl = $this->liquor(['default_supplier_id' => $supplier->id, 'bottle_empty_g' => 500, 'bottle_full_g' => 1250, 'sale_price_small' => 450, 'sale_price_large' => 850]);
        $rice = $this->food(['default_supplier_id' => $supplier->id]);

        // PO for 1 case, received in part, then a transfer to the bar and a bar sheet
        $po = InvPurchaseOrder::create(['number' => InvPurchaseOrder::nextNumber(), 'supplier_id' => $supplier->id, 'location_id' => $this->loc('Main Store')->id,
            'status' => 'draft', 'order_date' => now()->toDateString(), 'expected_date' => now()->subDay()->toDateString(), 'created_by' => $admin->id]);
        $line = $po->lines()->create(['item_id' => $bl->id, 'qty_entered' => 1, 'unit' => 'purchase', 'unit_name' => 'Case of 12', 'unit_factor' => 9000, 'qty' => 9000, 'unit_price' => 72000, 'amount' => 72000]);
        $po->recalculateTotal();
        $this->get(route('admin.inventory.purchase-orders.edit', $po))->assertOk();
        $po->submit($admin);
        $this->get(route("admin.inventory.purchase-orders.show", $po))->assertOk()->assertSee("Approve");
        $po->refresh()->approve($admin);
        $po->refresh();
        $grn = app(PurchaseReceiver::class)->receive($po, ['doc_date' => now()->toDateString(), 'bill_number' => 'HS-1'],
            [$line->id => ['qty_entered' => 6, 'unit' => 'count', 'rejected' => 1, 'reject_reason' => 'broken']], $admin);

        $trf = InvDocument::create(['type' => 'transfer', 'number' => InvDocument::nextNumber('transfer'), 'status' => 'draft', 'doc_date' => now()->toDateString(),
            'from_location_id' => $this->loc('Main Store')->id, 'to_location_id' => $this->loc('Bar')->id]);
        $trf->lines()->create(['item_id' => $bl->id, 'qty_entered' => 3, 'unit' => 'count', 'unit_factor' => 750, 'qty' => 2250]);
        app(StockPoster::class)->post($trf, $admin);

        $bar = $this->loc('Bar');
        $date = now()->toDateString();
        $this->put(route('admin.inventory.bar-sheet.update', [$bar->id, $date]), ['lines' => [$bl->id => ['sold_large' => 10, 'full_bottles' => 2, 'open_weight_g' => 800]]]);
        $this->post(route('admin.inventory.bar-sheet.post', [$bar->id, $date]));
        $sheet = InvDocument::where('type', 'bar_sheet')->latest('id')->firstOrFail();

        $this->post(route('admin.inventory.counts.store'), ['location_id' => $this->loc('Main Store')->id, 'doc_date' => $date, 'scope' => 'all']);
        $count = InvDocument::where('type', 'count')->latest('id')->firstOrFail();

        $pages = [
            route('admin.inventory.purchase-orders.show', $po), route('admin.inventory.purchase-orders.receive', $po), route('admin.inventory.purchase-orders.print', $po),
            route('admin.inventory.purchase-orders.index', ['tab' => 'all']),
            route('admin.inventory.entries.show', $grn), route('admin.inventory.entries.show', $trf), route('admin.inventory.entries.show', $sheet),
            route('admin.inventory.entries.index'), route('admin.inventory.items.show', $bl), route('admin.inventory.items.edit', $bl),
            route('admin.inventory.items.show', $rice), route('admin.inventory.stock.index'), route('admin.inventory.stock.index', ['location' => $bar->id, 'low' => 1]),
            route('admin.inventory.counts.show', $count), route('admin.inventory.counts.index'),
            route('admin.inventory.bar-sheet.show', [$bar->id, $date]), route('admin.inventory.bar-sheet.index'),
            route('admin.inventory.reorder.index'), route('admin.inventory.suppliers.index'), route('admin.inventory.suppliers.edit', $supplier),
            route('admin.inventory.wastage.create', ['type' => 'complimentary', 'from' => $bar->id]), route('admin.inventory.purchases.create', ['type' => 'purchase_return']),
        ];
        foreach (array_keys(\App\Http\Controllers\Admin\Inventory\ReportController::REPORTS) as $r) {
            $pages[] = route('admin.inventory.reports.index', ['report' => $r]);
        }
        foreach (['locations', 'categories', 'rules', 'sales', 'currencies'] as $t) {
            $pages[] = route('admin.inventory.setup.index', ['tab' => $t]);
        }
        foreach ($pages as $url) {
            $res = $this->get($url);
            $this->assertSame(200, $res->status(), "$url → {$res->status()} " . substr((string) $res->exception?->getMessage(), 0, 300));
        }

        foreach (array_keys(\App\Http\Controllers\Admin\Inventory\ReportController::REPORTS) as $r) {
            $csv = $this->get(route('admin.inventory.reports.export', ['report' => $r]))->assertOk()->streamedContent();
            $this->assertNotSame('', trim($csv), "$r export is empty");
        }

        $this->assertSame('partial', $po->fresh()->status);
        $this->assertSame('posted', $sheet->status);
        $this->get(route('admin.inventory.purchase-orders.show', $po))->assertSee('Partially received')->assertSee($grn->number);
    }
}
