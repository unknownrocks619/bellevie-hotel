<?php

namespace Tests\Feature\Inventory;

use App\Models\InvDocument;
use App\Models\InvMovement;
use App\Services\Inventory\StockPoster;

class CountAndBarSheetTest extends InventoryTestCase
{
    private function stock($item, float $base, float $cost, string $location): void
    {
        $doc = InvDocument::create(['type' => 'opening', 'number' => InvDocument::nextNumber('opening'), 'status' => 'draft',
            'doc_date' => now()->subDay()->toDateString(), 'to_location_id' => $this->loc($location)->id]);
        $doc->lines()->create(['item_id' => $item->id, 'qty_entered' => $base, 'unit' => 'base', 'unit_factor' => 1, 'qty' => $base, 'unit_price' => $cost]);
        app(StockPoster::class)->post($doc, $this->superAdmin());
    }

    public function test_count_posts_the_variance_at_average_cost(): void
    {
        $rice = $this->food();
        $this->stock($rice, 20000, 0.2, 'Main Store');
        $admin = $this->superAdmin();
        $store = $this->loc('Main Store');

        $this->actingAs($admin)->post(route('admin.inventory.counts.store'), [
            'location_id' => $store->id, 'doc_date' => now()->toDateString(), 'scope' => 'all',
        ]);
        $count = InvDocument::where('type', 'count')->latest('id')->firstOrFail();
        $line = $count->lines()->where('item_id', $rice->id)->firstOrFail();

        $this->put(route('admin.inventory.counts.update', $count), ['lines' => [$line->id => ['counted' => 18.5]]]);
        $this->post(route('admin.inventory.counts.post', $count))->assertSessionHasNoErrors();

        $m = InvMovement::where('document_id', $count->id)->firstOrFail();
        $this->assertEquals(-1500, $m->qty);
        $this->assertEquals(-300, $m->value);
        $this->assertEquals(18500, $rice->balanceAt($store->id));
    }

    public function test_bar_sheet_posts_sold_comp_and_variance(): void
    {
        $bl = $this->liquor();
        $this->stock($bl, 2400, 8, 'Bar');
        $bar = $this->loc('Bar');
        $date = now()->toDateString();
        $this->actingAs($this->superAdmin());

        $this->get(route('admin.inventory.bar-sheet.show', [$bar->id, $date]))->assertOk();
        $this->put(route('admin.inventory.bar-sheet.update', [$bar->id, $date]), ['lines' => [
            $bl->id => ['sold_small' => 0, 'sold_large' => 14, 'comp_qty' => 60, 'full_bottles' => 1, 'open_ml' => 720],
        ]]);
        $this->post(route('admin.inventory.bar-sheet.post', [$bar->id, $date]))->assertSessionHasNoErrors();

        $doc = InvDocument::where('type', 'bar_sheet')->latest('id')->firstOrFail();
        $this->assertSame('posted', $doc->status);
        $moves = InvMovement::where('document_id', $doc->id)->get()->keyBy('kind');
        $this->assertEquals(-840, $moves['sold']->qty);
        $this->assertEquals(-60, $moves['complimentary']->qty);
        $this->assertEquals(-30, $moves['count_variance']->qty);
        $this->assertEquals(1470, $bl->balanceAt($bar->id));
    }

    public function test_red_bar_variance_needs_a_note(): void
    {
        $bl = $this->liquor();
        $this->stock($bl, 2400, 8, 'Bar');
        $bar = $this->loc('Bar');
        $date = now()->toDateString();
        $this->actingAs($this->superAdmin());

        $this->put(route('admin.inventory.bar-sheet.update', [$bar->id, $date]), ['lines' => [
            $bl->id => ['sold_large' => 14, 'comp_qty' => 60, 'full_bottles' => 1, 'open_ml' => 600],
        ]]);
        $this->post(route('admin.inventory.bar-sheet.post', [$bar->id, $date]))->assertSessionHas('error');
        $this->assertSame('draft', InvDocument::where('type', 'bar_sheet')->latest('id')->first()->status);

        $this->put(route('admin.inventory.bar-sheet.update', [$bar->id, $date]), ['lines' => [
            $bl->id => ['sold_large' => 14, 'comp_qty' => 60, 'full_bottles' => 1, 'open_ml' => 600, 'note' => 'Bottle knocked over'],
        ]]);
        $this->post(route('admin.inventory.bar-sheet.post', [$bar->id, $date]))->assertSessionHasNoErrors();
        $this->assertSame('posted', InvDocument::where('type', 'bar_sheet')->latest('id')->first()->status);
    }
}
