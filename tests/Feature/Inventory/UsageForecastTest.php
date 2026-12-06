<?php

namespace Tests\Feature\Inventory;

use App\Services\Inventory\UsageForecast;

class UsageForecastTest extends InventoryTestCase
{
    public function test_kitchen_issues_count_as_usage_but_bar_transfers_do_not(): void
    {
        $rice = $this->food();
        $this->entry('opening', $rice, 100000, 40, to: 'Main Store');      // 100 kg
        $this->entry('issue', $rice, 14000, 10, 'Main Store', 'Kitchen');  // used
        $this->entry('issue', $rice, 14000, 3, 'Main Store', 'Kitchen');   // used
        $this->entry('transfer', $rice, 5000, 2, 'Main Store', 'Bar');     // only moved
        $this->entry('wastage', $rice, 1000, 1, 'Kitchen', line: ['reason' => 'spoiled']); // already counted on issue

        $f = collect(app(UsageForecast::class)->itemForecasts())->firstWhere('item.id', $rice->id);

        $this->assertEquals(28000, $f['used']);            // last 28 days
        $this->assertEquals(1000, $f['per_day']);          // 1 kg a day
        $this->assertEquals(72000, $f['on_hand']);         // store 67 kg + bar 5 kg (kitchen stock is already used)
        $this->assertEquals(72, $f['days_cover']);
        $this->assertSame(now()->addDays(72)->toDateString(), $f['runs_out']->toDateString());
        $this->assertEquals(30000, $f['next_30']);
        $this->assertSame('ok', $f['status']);
    }

    public function test_items_running_out_within_a_week_are_critical(): void
    {
        $rice = $this->food();
        $this->entry('opening', $rice, 33000, 30, to: 'Main Store');
        $this->entry('issue', $rice, 28000, 5, 'Main Store', 'Kitchen');  // 1 kg/day, 5 kg left

        $f = collect(app(UsageForecast::class)->itemForecasts())->firstWhere('item.id', $rice->id);
        $this->assertEquals(5, $f['days_cover']);
        $this->assertSame('critical', $f['status']);
    }

    public function test_bar_sales_wastage_and_shortages_count_as_usage_at_the_bar(): void
    {
        $bl = $this->liquor();
        $this->entry('opening', $bl, 7500, 20, to: 'Bar');
        $this->entry('wastage', $bl, 750, 4, 'Bar', line: ['reason' => 'broken']);

        $f = collect(app(UsageForecast::class)->itemForecasts())->firstWhere('item.id', $bl->id);
        $this->assertEquals(750, $f['used']);
    }

    public function test_monthly_usage_projects_the_current_month(): void
    {
        $rice = $this->food();
        $this->entry('opening', $rice, 100000, 60, to: 'Main Store');
        $this->entry('issue', $rice, 10000, 0, 'Main Store', 'Kitchen'); // Rs 2,000 today

        $m = app(UsageForecast::class)->monthlyUsage(3);
        $this->assertCount(3, $m['labels']);
        $this->assertEquals(2000, array_sum(array_map(fn ($s) => end($s), $m['actual'])));
        // month-to-date scaled to the whole month
        $expected = round(2000 / now()->day * now()->daysInMonth, 2);
        $this->assertEquals($expected, round(array_sum(array_map(fn ($s) => end($s), $m['projected'])), 2));
    }
}
