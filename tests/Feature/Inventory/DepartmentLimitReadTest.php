<?php

namespace Tests\Feature\Inventory;

use App\Models\InvLocation;
use App\Models\InvDocument;
use App\Models\User;
use App\Support\Permissions;

/** A limited person reads only their departments' records: lists, pages typed by address, stock and search. */
class DepartmentLimitReadTest extends DepartmentLimitTestCase
{
    /** Every inventory permission, so that only the department limit can refuse. */
    protected function everything(): array
    {
        return array_values(array_filter(Permissions::all(), fn ($p) => str_starts_with($p, 'inventory_') && $p !== self::TICK));
    }

    private function cook(array $departments = ['Kitchen']): User
    {
        $cook = $this->limited($departments, $this->everything());
        $this->actingAs($cook);

        return $cook;
    }

    public function test_another_departments_records_are_refused_by_address(): void
    {
        $po = $this->order(['Bar' => ['Lemons', 200]]);
        $waste = $this->draft('wastage', 'Bar', null, ['Lemons' => null]);
        $grn = $this->draft('purchase', null, 'Main Store', ['Lemons' => 'Bar']);
        $count = $this->draft('count', 'Bar', null, ['Lemons' => null]);
        $this->cook();
        $bar = $this->loc('Bar')->id;

        foreach ([
            route('admin.inventory.purchase-orders.show', $po), route('admin.inventory.purchase-orders.print', $po),
            route('admin.inventory.purchase-orders.edit', $po), route('admin.inventory.purchase-orders.receive', $po),
            route('admin.inventory.entries.show', $waste), route('admin.inventory.wastage.edit', $waste),
            route('admin.inventory.purchases.edit', $grn), route('admin.inventory.counts.show', $count),
            route('admin.inventory.bar-sheet.show', [$bar, now()->toDateString()]),
        ] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->post(route('admin.inventory.purchase-orders.cancel', $po))->assertForbidden();
        $this->delete(route('admin.inventory.wastage.destroy', $waste))->assertForbidden();
        $this->post(route('admin.inventory.counts.post', $count))->assertForbidden();
        $this->assertSame('ordered', $po->fresh()->status);
        $this->assertNotNull(InvDocument::find($waste->id));
    }

    public function test_the_orders_list_shows_only_theirs_with_their_own_total(): void
    {
        $mine = $this->order(['Kitchen' => ['Flour', 111]]);
        $shared = $this->order(['Kitchen' => ['Flour', 100], 'Bar' => ['Lemons', 777]]);
        $theirs = $this->order(['Bar' => ['Lemons', 200]]);
        $this->cook();

        $this->get(route('admin.inventory.purchase-orders.index', ['tab' => 'all']))->assertOk()
            ->assertSee($mine->number)->assertSee($shared->number)->assertDontSee($theirs->number)
            ->assertSee('1,000.00')->assertDontSee('8,770.00');
    }

    public function test_a_shared_order_shows_only_their_lines_and_no_buttons_that_change_it(): void
    {
        $shared = $this->order(['Kitchen' => ['Flour', 100], 'Bar' => ['Lemons', 777]], 'Main Store', 'pending_approval');
        $this->cook();

        $this->get(route('admin.inventory.purchase-orders.show', $shared))->assertOk()
            ->assertSee('Flour')->assertDontSee('Lemons')->assertDontSee('8,770.00')
            ->assertSee('Other departments also have items on this order')
            ->assertDontSee(route('admin.inventory.purchase-orders.approve', $shared))
            ->assertDontSee(route('admin.inventory.purchase-orders.print', $shared))
            ->assertDontSee('aria-label="Order history"', false);
    }

    public function test_the_entries_list_and_a_shared_delivery_show_only_their_part(): void
    {
        $shared = $this->posted($this->draft('purchase', null, 'Main Store', ['Flour' => 'Kitchen', 'Lemons' => 'Bar']));
        $barWaste = $this->draft('wastage', 'Bar', null, ['Lemons' => null]);
        $this->cook();

        $this->get(route('admin.inventory.entries.index'))->assertOk()
            ->assertSee($shared->number)->assertDontSee($barWaste->number);

        $this->get(route('admin.inventory.entries.show', $shared))->assertOk()
            ->assertSee('Flour')->assertDontSee('Lemons')
            ->assertDontSee(route('admin.inventory.entries.reverse', $shared));
        $this->post(route('admin.inventory.entries.reverse', $shared), ['note' => 'x'])->assertForbidden();
        $this->assertSame('posted', $shared->fresh()->status);
    }

    public function test_stock_shows_only_their_locations_and_items(): void
    {
        $this->posted($this->draft('opening', null, 'Kitchen', ['Flour' => null]));
        $this->posted($this->draft('opening', null, 'Bar', ['Lemons' => null]));
        $this->posted($this->draft('opening', null, 'Main Store', ['Sugar' => null]));
        $this->cook();

        $page = $this->get(route('admin.inventory.stock.index'))->assertOk()
            ->assertSee('Flour')->assertDontSee('Lemons')->assertDontSee('Sugar')
            ->assertDontSee('Below reorder level');
        $this->assertSame([$this->loc('Kitchen')->id], $page->viewData('locations')->pluck('id')->all());

        $csv = $this->get(route('admin.inventory.stock.export', ['location' => $this->loc('Bar')->id]))->assertOk()->streamedContent();
        $this->assertStringContainsString('Flour', $csv);
        $this->assertStringNotContainsString('Lemons', $csv);
        $this->assertStringNotContainsString('Bar', strtok($csv, "\n"));
    }

    public function test_the_item_card_shows_only_their_movements_and_orders(): void
    {
        $here = $this->posted($this->draft('opening', null, 'Kitchen', ['Flour' => null]));
        $there = $this->posted($this->draft('opening', null, 'Bar', ['Flour' => null]));
        $barOrder = $this->order(['Bar' => ['Flour', 200]]);
        $this->cook();

        $page = $this->get(route('admin.inventory.items.show', $this->thing('Flour')))->assertOk()
            ->assertSee($here->number)->assertDontSee($there->number)->assertDontSee($barOrder->number);
        $this->assertSame([$this->loc('Kitchen')->id], $page->viewData('locations')->pluck('id')->all());
    }

    public function test_item_search_does_not_tell_what_another_location_holds(): void
    {
        $this->posted($this->draft('opening', null, 'Main Store', ['Flour' => null]));
        $this->posted($this->draft('opening', null, 'Kitchen', ['Flour' => null]));
        $this->cook();
        $find = fn (string $at) => $this->getJson(route('admin.inventory.item-search', ['q' => 'Flour', 'location' => $this->loc($at)->id]))
            ->assertOk()->json('results.0.available');

        $this->assertNull($find('Main Store'));
        $this->assertSame(5000.0, (float) $find('Kitchen'));
    }

    public function test_counts_and_bar_sheets_list_only_their_own(): void
    {
        $mine = $this->draft('count', 'Kitchen', null, ['Flour' => null]);
        $store = $this->draft('count', 'Main Store', null, ['Flour' => null]);
        $bar = $this->draft('bar_sheet', 'Bar', null, ['Lemons' => null]);
        $this->cook();

        $this->get(route('admin.inventory.counts.index'))->assertOk()->assertSee($mine->number)->assertDontSee($store->number);
        $this->get(route('admin.inventory.bar-sheet.index'))->assertOk()->assertDontSee($bar->number);
    }

    public function test_the_reorder_list_is_not_for_a_limited_person(): void
    {
        $cook = $this->cook();

        $this->get(route('admin.inventory.reorder.index'))->assertForbidden();
        $this->assertFalse($cook->canRoute('admin.inventory.reorder.store'));
        $this->get(route('admin.inventory.stock.index'))->assertOk()->assertDontSee(route('admin.inventory.reorder.index'));
    }

    public function test_someone_not_limited_still_sees_everything(): void
    {
        $po = $this->order(['Bar' => ['Lemons', 200]]);
        $waste = $this->draft('wastage', 'Bar', null, ['Lemons' => null]);
        $this->actingAs($this->staff($this->everything()));

        $this->get(route('admin.inventory.purchase-orders.show', $po))->assertOk();
        $this->get(route('admin.inventory.entries.show', $waste))->assertOk();
        $this->get(route('admin.inventory.reorder.index'))->assertOk();
    }

    public function test_a_shared_delivery_does_not_show_the_bill(): void
    {
        $po = $this->order(['Kitchen' => ['Flour', 100], 'Bar' => ['Lemons', 200]]);
        $shared = $this->draft('purchase', null, 'Main Store', ['Flour' => 'Kitchen', 'Lemons' => 'Bar']);
        $shared->update(['bill_number' => 'BILL-SHARED', 'bill_amount' => 4321, 'purchase_order_id' => $po->id]);
        $this->posted($shared);
        $mine = $this->draft('purchase', null, 'Kitchen', ['Flour' => null]);
        $mine->update(['bill_number' => 'BILL-MINE', 'bill_amount' => 500]);
        $this->posted($mine);
        $this->cook();

        foreach ([route('admin.inventory.entries.show', $shared), route('admin.inventory.entries.index'), route('admin.inventory.purchase-orders.show', $po)] as $url) {
            $this->get($url)->assertOk()->assertSee($shared->number)->assertDontSee('BILL-SHARED')->assertDontSee('4,321.00');
        }
        $this->get(route('admin.inventory.entries.show', $mine))->assertOk()->assertSee('BILL-MINE');
        $this->get(route('admin.inventory.entries.index', ['q' => 'BILL-SHARED']))->assertOk()->assertDontSee($shared->number);
        $this->get(route('admin.inventory.entries.index', ['q' => 'BILL-MINE']))->assertOk()->assertSee($mine->number);
    }

    public function test_the_new_entry_menu_links_their_own_bar_sheet_or_none(): void
    {
        $pool = InvLocation::create(['name' => 'Pool bar', 'type' => 'bar', 'is_active' => true, 'sort_order' => 99]);
        $sheet = fn (int $bar) => route('admin.inventory.bar-sheet.show', ['location' => $bar, 'date' => now()->toDateString()]);

        $this->cook(['Pool bar']);
        $this->get(route('admin.inventory.entries.index'))->assertOk()
            ->assertSee($sheet($pool->id), false)->assertDontSee($sheet($this->loc('Bar')->id), false);

        $this->cook(['Kitchen']);
        $this->get(route('admin.inventory.entries.index'))->assertOk()
            ->assertDontSee($sheet($this->loc('Bar')->id), false)->assertDontSee($sheet($pool->id), false);
    }

    public function test_item_history_does_not_tell_another_departments_levels(): void
    {
        $item = $this->thing('Flour');
        $this->actingAs($this->superAdmin());
        $this->put(route('admin.inventory.items.update', $item), [
            'name' => 'Flour fine', 'category_id' => $item->category_id, 'base_unit' => 'g',
            'purchase_unit_factor' => 25000, 'count_unit_factor' => 1000, 'is_active' => 1,
            'levels' => [$this->loc('Bar')->id => ['reorder' => 3, 'par' => 9, 'bin' => 'BARSHELF-9']],
        ])->assertSessionHasNoErrors();
        $this->cook();

        $this->get(route('admin.history.index', ['module' => 'inventory_items']))->assertOk()
            ->assertSee('Flour fine')->assertDontSee('BARSHELF-9')->assertDontSee('Inv Item Location');
    }

    public function test_a_records_history_tabs_do_not_name_another_departments_entry(): void
    {
        $theirs = $this->draft('wastage', 'Bar', null, ['Lemons' => null]);
        $this->cook();

        $this->get(route('admin.history.index', ['module' => 'inventory_wastage', 'subject_type' => InvDocument::class, 'subject_id' => $theirs->id]))
            ->assertOk()->assertDontSee($theirs->number);
    }
}
