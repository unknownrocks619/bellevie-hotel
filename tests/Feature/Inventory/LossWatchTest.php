<?php

namespace Tests\Feature\Inventory;

use App\Models\InvDocument;
use App\Services\Inventory\LossWatch;
use App\Services\Inventory\StockPoster;

class LossWatchTest extends InventoryTestCase
{
    private function stockCount($item, float $counted, int $daysAgo, string $location = 'Main Store'): InvDocument
    {
        $doc = InvDocument::create(['type' => 'count', 'number' => InvDocument::nextNumber('count'), 'status' => 'draft',
            'doc_date' => now()->subDays($daysAgo)->toDateString(), 'from_location_id' => $this->loc($location)->id]);
        $doc->lines()->create(['item_id' => $item->id, 'unit' => 'count', 'unit_factor' => 1000, 'counted_qty' => $counted]);
        return app(StockPoster::class)->post($doc, $this->superAdmin());
    }

    private function flags($item): array
    {
        $row = collect(app(LossWatch::class)->flagged(now()->subDays(30), now()))->firstWhere('item.id', $item->id);
        return $row ? array_column($row['signals'], 'level', 'code') : [];
    }

    public function test_big_unexplained_shortage_is_flagged_high(): void
    {
        $this->setting('inventory_variance_alert_value', '2000');
        $rice = $this->food();
        $this->entry('opening', $rice, 50000, 20, to: 'Main Store'); // Rs 0.20 / g
        $this->stockCount($rice, 35000, 2);                                 // 15 kg missing = Rs 3,000

        $this->assertSame('high', $this->flags($rice)['shortage'] ?? null);
    }

    public function test_short_on_three_of_the_last_five_counts_is_flagged(): void
    {
        $rice = $this->food();
        $this->entry('opening', $rice, 50000, 25, to: 'Main Store');
        $this->stockCount($rice, 49500, 20);
        $this->stockCount($rice, 49000, 15);
        $this->stockCount($rice, 49000, 10);   // no difference
        $this->stockCount($rice, 48500, 5);

        $this->assertSame('high', $this->flags($rice)['repeated_shortage'] ?? null);
    }

    public function test_heavy_writeoffs_against_usage_are_flagged(): void
    {
        $this->setting('inventory_writeoff_alert_pct', '10');
        $rice = $this->food();
        $this->entry('opening', $rice, 50000, 25, to: 'Main Store');
        $this->entry('issue', $rice, 20000, 10, 'Main Store', 'Kitchen');
        $this->entry('wastage', $rice, 5000, 5, 'Main Store', line: ['reason' => 'spoiled']); // 5 of 25 kg used = 20%

        $this->assertSame('medium', $this->flags($rice)['high_writeoff'] ?? null);
    }

    public function test_clean_item_is_not_flagged_and_writeoffs_are_grouped_by_staff(): void
    {
        $rice = $this->food();
        $this->entry('opening', $rice, 50000, 25, to: 'Main Store');
        $this->entry('issue', $rice, 20000, 10, 'Main Store', 'Kitchen');
        $this->assertSame([], $this->flags($rice));

        $this->entry('wastage', $rice, 1000, 3, 'Main Store', line: ['reason' => 'spoiled']);
        $staff = app(LossWatch::class)->byStaff(now()->subDays(30), now());
        $this->assertEquals(200, collect($staff)->sum('value'));
        $this->assertEquals(1, collect($staff)->sum('entries'));
    }

    public function test_a_reversed_count_is_not_flagged(): void
    {
        $rice = $this->food();
        $this->entry('opening', $rice, 50000, 20, to: 'Main Store');
        $count = $this->stockCount($rice, 35000, 2);
        app(StockPoster::class)->reverse($count->fresh(), $this->superAdmin(), 'Miscounted');

        $this->assertArrayNotHasKey('shortage', $this->flags($rice));
    }

    public function test_a_sudden_jump_in_kitchen_issues_is_a_usage_spike(): void
    {
        $rice = $this->food();
        $this->entry('opening', $rice, 100000, 40, to: 'Main Store');
        $this->entry('issue', $rice, 8000, 20, 'Main Store', 'Kitchen');   // Rs 1,600 over four weeks
        $this->entry('issue', $rice, 20000, 2, 'Main Store', 'Kitchen');   // Rs 4,000 this week

        $this->assertSame('medium', $this->flags($rice)['usage_spike'] ?? null);
    }
}
