<?php

namespace Tests\Feature\Inventory;

use App\Support\AdminNav;
use App\Support\InventoryNav;

class PurchaseReportTest extends InventoryTestCase
{
    public function test_purchase_history_items_purchased_and_price_changes(): void
    {
        $this->actingAs($this->superAdmin());
        $item = $this->food(['name' => 'Zz report rice']); // grams
        $item->update(['purchase_unit_name' => 'kg', 'purchase_unit_factor' => 1000]);
        $line = fn (float $price) => ['unit' => 'purchase', 'unit_name' => 'kg', 'unit_factor' => 1000, 'unit_price' => $price];
        $this->entry('purchase', $item, 2000, 10, null, 'Main Store', ['qty_entered' => 2] + $line(2));
        $this->entry('purchase', $item, 1000, 2, null, 'Main Store', ['qty_entered' => 1] + $line(3));

        $url = fn (array $q) => route('admin.inventory.reports.index', $q + ['q' => 'Zz report']);
        $this->get($url(['report' => 'purchases']))->assertOk()->assertSee('Zz report rice')->assertSee('+50%')->assertDontSee('No price moved');
        $this->get($url(['report' => 'purchased']))->assertOk()->assertSee('7.00');
        $this->get($url(['report' => 'prices']))->assertOk()->assertSee('+50%')->assertSee('2.00')->assertSee('3.00');
        $this->get($url(['report' => 'prices', 'item' => $item->id]))->assertOk()->assertSee('Price paid')->assertSee('All items');
        // The tabs keep the chosen item: every report must open with it.
        foreach (\App\Http\Controllers\Admin\Inventory\ReportController::REPORTS as $report => $label) {
            $this->get($url(['report' => $report, 'item' => $item->id]))->assertOk();
        }
        $csv = $this->get(route('admin.inventory.reports.export', ['report' => 'prices', 'q' => 'Zz report']))->assertOk()->streamedContent();
        $this->assertStringContainsString('"Zz report rice",kg,2,', $csv);
    }

    public function test_the_tabs_change_the_report_and_it_sits_under_report_and_analytics(): void
    {
        $this->actingAs($this->superAdmin());
        $this->get(route('admin.inventory.reports.index', ['report' => 'consumption']))->assertOk()
            ->assertSee('report=wastage', false)->assertSee('report=prices', false);
        $this->assertContains('admin.inventory.reports.index', array_column(AdminNav::SECTIONS['Report and Analytics'], 0));
        $this->assertNotContains('admin.inventory.reports.index', array_column(InventoryNav::LINKS, 0));
    }
}
