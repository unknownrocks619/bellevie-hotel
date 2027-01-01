<?php

namespace Tests\Feature\Inventory;

use App\Models\InvDocument;
use App\Models\User;
use App\Support\InventoryNav;
use App\Support\Permissions;

/**
 * A limited person's reports, downloads, suppliers, setup figures, menu counts and history hold only their own
 * departments' figures. The Kitchen's goods are flour, the Bar's are lemons, so a lemon anywhere is a leak.
 */
class DepartmentLimitReportTest extends DepartmentLimitTestCase
{
    private InvDocument $mine;
    private InvDocument $theirs;

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([1, 2] as $twice) {   // 10 kg of each, so that 5 kg stays after the wastage
            $this->posted($this->draft('opening', null, 'Kitchen', ['Flour' => null]));
            $this->posted($this->draft('opening', null, 'Bar', ['Lemons' => null]));
        }
        $this->mine = $this->posted($this->draft('wastage', 'Kitchen', null, ['Flour' => null]));
        $this->theirs = $this->posted($this->draft('wastage', 'Bar', null, ['Lemons' => null]));
    }

    private function cook(array $extra = []): User
    {
        $all = array_values(array_filter(Permissions::all(), fn ($p) => str_starts_with($p, 'inventory_') && $p !== self::TICK));
        $cook = $this->limited(['Kitchen'], array_merge($all, $extra));
        $this->actingAs($cook);

        return $cook;
    }

    private function report(string $report, array $query = [])
    {
        return $this->get(route('admin.inventory.reports.index', ['report' => $report] + $query))->assertOk();
    }

    private function csv(string $report, array $query = []): string
    {
        return $this->get(route('admin.inventory.reports.export', ['report' => $report] + $query))->assertOk()->streamedContent();
    }

    public function test_no_report_or_download_shows_another_departments_goods(): void
    {
        $barOrder = $this->order(['Bar' => ['Lemons', 200]]);
        $this->posted($this->draft('purchase', null, 'Main Store', ['Lemons' => 'Bar']));
        $this->cook();
        $bar = $this->loc('Bar')->id;

        foreach (['purchases', 'orders', 'purchased', 'prices', 'consumption', 'wastage', 'bar_yield', 'valuation', 'loss', 'departments'] as $report) {
            foreach ([[], ['location' => $bar]] as $query) {
                $this->report($report, $query)->assertDontSee('Lemons')->assertDontSee($barOrder->number);
                $this->assertStringNotContainsString('Lemons', $this->csv($report, $query), $report);
            }
        }
    }

    public function test_report_totals_are_their_own(): void
    {
        $this->order(['Kitchen' => ['Flour', 100], 'Bar' => ['Lemons', 777]]);
        $this->cook();

        $page = $this->report('wastage');
        $this->assertSame([$this->loc('Kitchen')->id], $page->viewData('locations')->pluck('id')->all());
        $this->assertSame(['Flour'], $page->viewData('data')['byItem']->pluck('item.name')->values()->all());

        $this->assertSame(1000.0, (float) $this->report('orders')->viewData('data')['ordered']);
        $this->assertSame([$this->loc('Kitchen')->id], $this->report('valuation')->viewData('data')['locations']->pluck('id')->all());
        $this->assertSame(['Kitchen'], $this->report('departments')->viewData('data')['rows']->pluck('name')->values()->all());
    }

    public function test_the_item_report_counts_only_their_stock(): void
    {
        $this->cook();

        $rows = $this->report('item_costs')->viewData('data')['rows']->keyBy(fn ($r) => $r['item']->name);

        $this->assertGreaterThan(0, $rows['Flour']['stock']);
        $this->assertSame(0.0, $rows['Lemons']['stock']);
    }

    public function test_the_usage_forecast_is_not_for_a_limited_person(): void
    {
        $this->cook();

        $this->get(route('admin.inventory.reports.index'))->assertOk()->assertDontSee('Usage forecast');
        $this->get(route('admin.inventory.reports.index', ['report' => 'forecast']))->assertOk()->assertDontSee('Runs out');
        $this->get(route('admin.inventory.reports.export', ['report' => 'forecast']))->assertForbidden();
    }

    public function test_supplier_figures_are_from_their_own_orders(): void
    {
        $this->order(['Kitchen' => ['Flour', 100]]);
        $barOrder = $this->order(['Bar' => ['Lemons', 777]]);
        $this->cook();

        $list = $this->get(route('admin.inventory.suppliers.index'))->assertOk();
        $row = $list->viewData('suppliers')->firstWhere('name', 'Fresh Foods');
        $this->assertSame(1, (int) $row->open_orders_count);

        $this->get(route('admin.inventory.suppliers.edit', $this->supplier()))->assertOk()
            ->assertDontSee($barOrder->number)->assertDontSee('Lemons')->assertDontSee('7,770.00');
    }

    public function test_setup_counts_and_opening_entries_are_their_own(): void
    {
        $bar = InvDocument::where('type', 'opening')->where('to_location_id', $this->loc('Bar')->id)->firstOrFail();
        $this->cook(['inventory_setup.view']);

        $page = $this->get(route('admin.inventory.setup.index'))->assertOk()->assertDontSee($bar->number);
        $this->assertSame([$this->loc('Kitchen')->id], $page->viewData('openings')->pluck('to_location_id')->unique()->values()->all());
    }

    public function test_the_menu_badge_counts_only_orders_they_may_approve(): void
    {
        $this->order(['Bar' => ['Lemons', 200]], 'Main Store', 'pending_approval');
        $this->order(['Kitchen' => ['Flour', 100], 'Bar' => ['Lemons', 200]], 'Main Store', 'pending_approval');
        $this->order(['Kitchen' => ['Flour', 100]], 'Main Store', 'pending_approval');
        $cook = $this->cook();

        $badges = collect(InventoryNav::linksFor($cook))->pluck('badge', 'route');

        $this->assertSame(1, (int) $badges['admin.inventory.purchase-orders.index']);
    }

    public function test_history_shows_nothing_about_other_departments_records(): void
    {
        $mine = $this->draft('wastage', 'Kitchen', null, ['Flour' => null]);
        $theirs = $this->draft('wastage', 'Bar', null, ['Lemons' => null]);
        $this->actingAs($this->superAdmin());
        $this->post(route('admin.inventory.wastage.post', $theirs))->assertSessionHasNoErrors();
        $this->post(route('admin.inventory.wastage.post', $mine))->assertSessionHasNoErrors();
        $this->cook();

        $this->get(route('admin.history.index'))->assertOk()->assertSee($mine->number)->assertDontSee($theirs->number);
        $this->get(route('admin.history.index', ['module' => 'inventory_wastage', 'search' => $theirs->number]))->assertOk()
            ->assertDontSee('Lemons')->assertViewHas('logs', fn ($logs) => $logs->isEmpty());
    }

    public function test_supplier_spend_takes_their_returns_off(): void
    {
        $this->posted($this->draft('purchase', null, 'Kitchen', ['Flour' => null]));
        $this->posted($this->draft('purchase', null, 'Kitchen', ['Flour' => null]));
        $this->posted($this->draft('purchase_return', 'Kitchen', null, ['Flour' => null]));
        $this->cook();

        $spend = $this->get(route('admin.inventory.suppliers.edit', $this->supplier()))->assertOk()->viewData('insight')['spend'];

        $this->assertSame(500.0, (float) $spend['month']);
        $this->assertSame(500.0, (float) $spend['year']);
    }

    public function test_searching_orders_by_bill_number_does_not_match_a_shared_bill(): void
    {
        $po = $this->order(['Kitchen' => ['Flour', 100], 'Bar' => ['Lemons', 200]]);
        $shared = $this->draft('purchase', null, 'Main Store', ['Flour' => 'Kitchen', 'Lemons' => 'Bar']);
        $shared->update(['bill_number' => 'BILL-SHARED', 'purchase_order_id' => $po->id]);
        $this->posted($shared);
        $this->cook();

        $this->assertStringNotContainsString($po->number, $this->csv('orders', ['q' => 'BILL-SHARED']));
        $this->assertStringContainsString($po->number, $this->csv('orders', ['q' => $po->number]));
    }

    public function test_every_shared_record_in_a_list_is_trimmed_not_only_the_first(): void
    {
        // Kitchen's own records are met first, whichever way a list is sorted, so one that stops trimming at them is caught.
        $this->order(['Kitchen' => ['Flour', 1]]);                                          // all Kitchen's: 10
        $shared = $this->order(['Kitchen' => ['Flour', 100], 'Bar' => ['Lemons', 777]]);   // Kitchen's part: 1,000
        $this->order(['Kitchen' => ['Flour', 111]]);                                       // all Kitchen's: 1,110
        $own = $this->draft('purchase', null, 'Kitchen', ['Flour' => null]);               // 500
        $own->update(['purchase_order_id' => $shared->id]);
        $this->posted($own);
        $split = $this->draft('purchase', null, 'Main Store', ['Flour' => 'Kitchen', 'Lemons' => 'Bar']); // Kitchen's part: 500
        $split->update(['purchase_order_id' => $shared->id, 'bill_number' => 'BILL-SHARED']);
        $this->posted($split);
        $this->cook();
        $seen = [];

        $orders = $this->get(route('admin.inventory.purchase-orders.index', ['tab' => 'all']))->assertOk();
        $seen['orders list shows the full total'] = str_contains($orders->getContent(), '8,770.00');
        $seen['waiting value'] = (float) $orders->viewData('kpi')['awaiting_value'];
        $order = $this->get(route('admin.inventory.purchase-orders.show', $shared))->assertOk();
        $seen['receipts show the shared bill'] = str_contains($order->getContent(), 'BILL-SHARED');
        $list = $this->get(route('admin.inventory.suppliers.index'))->assertOk();
        $seen['supplier list spend'] = (float) $list->viewData('spend')[$this->supplier()->id]->v;
        $page = $this->get(route('admin.inventory.suppliers.edit', $this->supplier()))->assertOk();
        $seen['supplier page open value'] = (float) $page->viewData('insight')['spend']['open_value'];
        $row = collect(array_map('str_getcsv', explode("\n", $this->csv('orders'))))->firstWhere(0, $shared->number);
        $seen['report received value'] = (float) $row[9];

        $this->assertSame([
            'orders list shows the full total' => false, 'waiting value' => 2120.0, 'receipts show the shared bill' => false,
            'supplier list spend' => 1000.0, 'supplier page open value' => 2120.0, 'report received value' => 1000.0,
        ], $seen);
    }
}
