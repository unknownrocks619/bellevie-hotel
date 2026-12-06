<?php

namespace Tests\Feature\Inventory;

use App\Models\InvItem;
use App\Models\InvPurchaseOrder;
use App\Models\InvSupplier;
use App\Models\User;
use App\Services\Inventory\DepartmentReport;
use App\Services\Inventory\PurchaseReceiver;
use Carbon\Carbon;

/**
 * Departments report: per department, what was ordered for it, what arrived from those orders, what was
 * issued to it from the store, what it used, what is still pending, and what it holds now.
 *
 * Fixture: 10 kg rice opening at Main Store (0.2 a gram). One order: 2 bags (25 kg, 100 a bag) for Kitchen,
 * 1 bag for Banquet. The Kitchen bags arrive; Banquet's is still pending. 5 kg is issued from the store to Kitchen.
 */
class DepartmentReportTest extends InventoryTestCase
{
    private User $admin;
    private InvItem $rice;
    private InvPurchaseOrder $po;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->superAdmin();
        $this->setting('inventory_po_approval_limit', '1000000');
        $this->rice = $this->food();
        $this->entry('opening', $this->rice, 10000, 0, null, 'Main Store');

        $this->po = InvPurchaseOrder::create([
            'number' => InvPurchaseOrder::nextNumber(), 'supplier_id' => InvSupplier::create(['name' => 'Grain Co'])->id,
            'location_id' => $this->loc('Main Store')->id, 'status' => 'draft', 'order_date' => now()->toDateString(), 'created_by' => $this->admin->id,
        ]);
        foreach (['Kitchen' => 2, 'Banquet' => 1] as $dept => $bags) {
            $this->po->lines()->create(['item_id' => $this->rice->id, 'department_id' => $this->loc($dept)->id, 'qty_entered' => $bags, 'unit' => 'purchase',
                'unit_name' => 'Bag 25 kg', 'unit_factor' => 25000, 'qty' => $bags * 25000, 'unit_price' => 100, 'amount' => $bags * 100]);
        }
        $this->po->recalculateTotal();
        $this->po->submit($this->admin);
        $kitchenLine = $this->po->lines()->where('department_id', $this->loc('Kitchen')->id)->first();
        app(PurchaseReceiver::class)->receive($this->po->fresh(), ['doc_date' => now()->toDateString()],
            [$kitchenLine->id => ['arrived' => 2, 'unit' => 'purchase', 'unit_price' => 100]], $this->admin);
        $this->entry('issue', $this->rice, 5000, 0, 'Main Store', 'Kitchen');
    }

    private function month(): array
    {
        return [Carbon::now()->startOfMonth(), Carbon::now()->endOfMonth()];
    }

    public function test_summary_per_department(): void
    {
        $rows = collect(app(DepartmentReport::class)->summary(...$this->month()))->keyBy('name');

        $k = $rows['Kitchen'];
        $this->assertEqualsWithDelta(200, $k['ordered'], 0.01);
        $this->assertEqualsWithDelta(200, $k['from_orders'], 0.01);
        // The store's average cost after the order arrived: (2000 + 200) / 60 kg, so 5 kg = 183.33.
        $this->assertEqualsWithDelta(183.33, $k['issued'], 0.01);
        // Hand-overs and issues are valued at average cost (0.036667 a gram): 55 kg = 2016.69.
        // Ordered and received stay at the price paid.
        $this->assertEqualsWithDelta(2016.69, $k['used'], 0.05);     // a kitchen uses what arrives
        $this->assertEqualsWithDelta(0, $k['pending'], 0.01);
        $this->assertEqualsWithDelta(2016.69, $k['on_hand'], 0.05);

        $b = $rows['Banquet'];
        $this->assertEqualsWithDelta(100, $b['ordered'], 0.01);
        $this->assertEqualsWithDelta(0, $b['from_orders'], 0.01);
        $this->assertEqualsWithDelta(100, $b['pending'], 0.01);
    }

    public function test_items_and_orders_for_one_department(): void
    {
        $r = app(DepartmentReport::class);
        $items = collect($r->items($this->loc('Kitchen'), ...$this->month()))->keyBy(fn ($row) => $row['item']->id);
        $rice = $items[$this->rice->id];
        $this->assertEqualsWithDelta(50000, $rice['ordered'], 0.001);
        $this->assertEqualsWithDelta(50000, $rice['from_orders'], 0.001);
        $this->assertEqualsWithDelta(5000, $rice['issued'], 0.001);
        $this->assertEqualsWithDelta(55000, $rice['used'], 0.001);
        $this->assertEqualsWithDelta(0, $rice['pending'], 0.001);
        $this->assertEqualsWithDelta(55000, $rice['on_hand'], 0.001);

        $orders = $r->orders($this->loc('Banquet'), ...$this->month());
        $this->assertCount(1, $orders);
        $this->assertSame($this->po->number, $orders[0]['po']->number);
        $this->assertEqualsWithDelta(25000, $orders[0]['pending'], 0.001);
    }

    public function test_report_page_and_export(): void
    {
        $this->actingAs($this->admin);
        $this->get(route('admin.inventory.reports.index', ['report' => 'departments']))->assertOk()
            ->assertSee('Departments')->assertSee('Kitchen')->assertSee('Banquet');
        $this->get(route('admin.inventory.reports.index', ['report' => 'departments', 'location' => $this->loc('Banquet')->id]))->assertOk()
            ->assertSee('Basmati rice')->assertSee($this->po->number);
        $csv = $this->get(route('admin.inventory.reports.export', ['report' => 'departments']))->assertOk()->streamedContent();
        $this->assertStringContainsString('Kitchen', $csv);
        $this->assertStringContainsString('Ordered', $csv);
    }
}
