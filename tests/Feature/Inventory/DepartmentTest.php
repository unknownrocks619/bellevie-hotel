<?php

namespace Tests\Feature\Inventory;

use App\Models\InvBalance;
use App\Models\InvDocument;
use App\Models\InvItem;
use App\Models\InvPurchaseOrder;
use App\Models\InvSupplier;
use App\Services\Inventory\LossWatch;
use App\Services\Inventory\PurchaseReceiver;
use App\Services\Inventory\StockPoster;
use App\Services\Inventory\UsageForecast;

/** Purchase order lines are bought for a department; goods received are handed to it. */
class DepartmentTest extends InventoryTestCase
{
    private function qty(InvItem $item, string $loc): float
    {
        return (float) InvBalance::where('item_id', $item->id)->where('location_id', $this->loc($loc)->id)->value('qty');
    }

    /** A PO to Main Store with one line per [item, base qty, department name|null]. */
    private function po(array $lines): InvPurchaseOrder
    {
        $po = InvPurchaseOrder::create([
            'number' => InvPurchaseOrder::nextNumber(), 'supplier_id' => InvSupplier::create(['name' => 'Fresh Foods'])->id,
            'location_id' => $this->loc('Main Store')->id, 'status' => 'draft', 'order_date' => now()->toDateString(),
            'created_by' => $this->superAdmin()->id,
        ]);
        foreach ($lines as [$item, $base, $dept]) {
            $po->lines()->create(['item_id' => $item->id, 'department_id' => $dept ? $this->loc($dept)->id : null,
                'qty_entered' => $base, 'unit' => 'base', 'unit_name' => $item->base_unit, 'unit_factor' => 1, 'qty' => $base,
                'unit_price' => 0.01, 'amount' => $base * 0.01]);
        }
        $po->recalculateTotal();
        $po->submit($this->superAdmin());
        return $po->fresh('lines');
    }

    private function receiveAll(InvPurchaseOrder $po): InvDocument
    {
        $in = [];
        foreach ($po->lines as $l) {
            $in[$l->id] = ['qty_entered' => $l->qty, 'unit' => 'base'];
        }
        return app(PurchaseReceiver::class)->receive($po, ['doc_date' => now()->toDateString()], $in, $this->superAdmin());
    }

    public function test_the_same_item_can_be_ordered_for_two_departments_and_is_handed_to_each_on_receipt(): void
    {
        $sauce = $this->food(['name' => 'Tomato sauce']);
        $po = $this->po([[$sauce, 2000, 'Bar'], [$sauce, 5000, 'Kitchen']]);

        $grn = $this->receiveAll($po);

        $this->assertSame(0.0, $this->qty($sauce, 'Main Store'));
        $this->assertSame(2000.0, $this->qty($sauce, 'Bar'));
        $this->assertSame(5000.0, $this->qty($sauce, 'Kitchen'));
        $handovers = InvDocument::where('parent_id', $grn->id)->get();
        $this->assertCount(2, $handovers);
        $this->assertTrue($handovers->every(fn ($d) => $d->type === 'issue' && $d->status === 'posted'
            && $d->from_location_id === $this->loc('Main Store')->id));
        $this->assertSame($this->loc('Bar')->id, $grn->lines->firstWhere('qty', 2000)->department_id);
    }

    public function test_lines_without_a_department_stay_in_the_store(): void
    {
        $rice = $this->food();
        $this->receiveAll($this->po([[$rice, 25000, null]]));

        $this->assertSame(25000.0, $this->qty($rice, 'Main Store'));
        $this->assertSame(0, InvDocument::where('type', 'issue')->count());
    }

    public function test_rejected_goods_are_not_handed_over(): void
    {
        $sauce = $this->food(['name' => 'Tomato sauce']);
        $po = $this->po([[$sauce, 3000, 'Bar']]);
        $line = $po->lines->first();

        app(PurchaseReceiver::class)->receive($po, ['doc_date' => now()->toDateString()], [
            $line->id => ['qty_entered' => 2000, 'unit' => 'base', 'rejected' => 1000, 'reject_reason' => 'damaged'],
        ], $this->superAdmin());

        $this->assertSame(2000.0, $this->qty($sauce, 'Bar'));
    }

    public function test_reversing_goods_received_takes_the_handover_back_first(): void
    {
        $sauce = $this->food(['name' => 'Tomato sauce']);
        $po = $this->po([[$sauce, 2000, 'Bar']]);
        $grn = $this->receiveAll($po);

        app(StockPoster::class)->reverse($grn, $this->superAdmin(), 'Wrong supplier');

        $this->assertSame(0.0, $this->qty($sauce, 'Bar'));
        $this->assertSame(0.0, $this->qty($sauce, 'Main Store'));
        $this->assertSame('reversed', InvDocument::where('parent_id', $grn->id)->first()->status);
        $this->assertSame(0.0, $po->lines()->first()->received_qty);
    }

    public function test_a_direct_purchase_line_can_be_bought_for_a_department(): void
    {
        $sauce = $this->food(['name' => 'Tomato sauce']);
        $this->entry('purchase', $sauce, 1500, 0, null, 'Main Store', ['department_id' => $this->loc('Bar')->id]);

        $this->assertSame(1500.0, $this->qty($sauce, 'Bar'));
    }

    public function test_forecast_and_loss_watch_can_be_narrowed_to_one_location(): void
    {
        $this->setting('inventory_variance_alert_value', 100);
        $whisky = $this->liquor();
        $rice = $this->food();
        $this->entry('purchase', $whisky, 9000, 20, null, 'Bar');
        $this->entry('purchase', $rice, 50000, 20, null, 'Main Store');
        $this->entry('wastage', $whisky, 1000, 5, 'Bar', null, ['reason' => 'breakage']);
        $this->entry('wastage', $rice, 5000, 5, 'Main Store', null, ['reason' => 'spoiled']);
        $this->entry('count', $whisky, 0, 2, 'Bar', null, ['counted_qty' => 7000]);   // 1000 ml missing at the bar

        $bar = $this->loc('Bar')->id;
        $rows = collect(app(UsageForecast::class)->itemForecasts($bar));
        $this->assertSame([$whisky->id], $rows->pluck('item.id')->all());
        $this->assertSame(7000.0, $rows->first()['on_hand']);

        $watch = app(LossWatch::class);
        $this->assertSame([$whisky->id], collect($watch->flagged(now()->subDays(30), now(), $bar))->pluck('item.id')->all());
        $this->assertSame([], $watch->flagged(now()->subDays(30), now(), $this->loc('Kitchen')->id));
    }

    public function test_reports_filter_by_location(): void
    {
        $whisky = $this->liquor();
        $rice = $this->food();
        $this->entry('purchase', $whisky, 9000, 0, null, 'Bar');
        $this->entry('purchase', $rice, 50000, 0, null, 'Main Store');
        $this->entry('wastage', $whisky, 750, 0, 'Bar', null, ['reason' => 'breakage']);
        $this->entry('wastage', $rice, 1000, 0, 'Main Store', null, ['reason' => 'spoiled']);

        $bar = $this->loc('Bar')->id;
        $this->actingAs($this->superAdmin());
        foreach (array_keys(\App\Http\Controllers\Admin\Inventory\ReportController::REPORTS) as $report) {
            $this->get(route('admin.inventory.reports.index', ['report' => $report, 'location' => $bar]))->assertOk()->assertSee('Bar');
        }
        $this->get(route('admin.inventory.reports.index', ['report' => 'wastage', 'location' => $bar]))
            ->assertSee('Black Label 750 ml')->assertDontSee('Basmati rice');
        $csv = $this->get(route('admin.inventory.reports.export', ['report' => 'valuation', 'location' => $bar]))->streamedContent();
        $this->assertStringContainsString('Bar', $csv);
        $this->assertStringNotContainsString('Main Store', $csv);
    }

    public function test_the_purchase_order_form_saves_and_shows_the_department(): void
    {
        $sauce = $this->food(['name' => 'Tomato sauce']);
        $this->actingAs($this->superAdmin());
        $this->get(route('admin.inventory.purchase-orders.create'))->assertOk()->assertSee('For department');

        $this->post(route('admin.inventory.purchase-orders.store'), [
            'supplier_id' => InvSupplier::create(['name' => 'Fresh Foods'])->id, 'location_id' => $this->loc('Main Store')->id,
            'order_date' => now()->toDateString(), 'action' => 'save',
            'lines' => [
                ['item_id' => $sauce->id, 'department_id' => $this->loc('Bar')->id, 'qty_entered' => 2, 'unit' => 'count', 'unit_price' => 3],
                ['item_id' => $sauce->id, 'department_id' => '', 'qty_entered' => 5, 'unit' => 'count', 'unit_price' => 3],
            ],
        ])->assertRedirect();

        $po = InvPurchaseOrder::latest('id')->first();
        $this->assertSame([$this->loc('Bar')->id, null], $po->lines->pluck('department_id')->all());
        $this->get(route('admin.inventory.purchase-orders.show', $po))->assertOk()->assertSee('for Bar');
        $this->get(route('admin.inventory.purchase-orders.edit', $po))->assertOk();
        $this->get(route('admin.inventory.purchase-orders.print', $po))->assertOk()->assertSee('for Bar');
        $this->get(route('admin.inventory.purchases.create', ['type' => 'purchase']))->assertOk()->assertSee('For department');
    }

    public function test_the_goods_received_entry_links_its_handovers_both_ways(): void
    {
        $sauce = $this->food(['name' => 'Tomato sauce']);
        $grn = $this->receiveAll($this->po([[$sauce, 2000, 'Bar']]));
        $issue = InvDocument::where('parent_id', $grn->id)->first();
        $this->actingAs($this->superAdmin());

        $this->get(route('admin.inventory.entries.show', $grn))->assertOk()->assertSee('Handed over to departments')->assertSee($issue->number);
        $this->get(route('admin.inventory.entries.show', $issue))->assertOk()->assertSee('Made automatically');
        $this->expectException(\App\Services\Inventory\StockException::class);
        app(StockPoster::class)->reverse($issue, $this->superAdmin(), 'oops');
    }
}
