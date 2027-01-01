<?php

namespace Tests\Feature\Inventory;

use App\Models\InvDocument;
use App\Models\InvItem;
use App\Models\InvPurchaseOrder;
use App\Models\User;
use App\Services\Inventory\DepartmentReport;
use App\Support\DepartmentLimit;
use App\Support\Permissions;
use Carbon\Carbon;

/**
 * A limited person sees only the items of their departments, and changes only those that are wholly theirs.
 *
 * Flour: Kitchen. Lemons: Bar. Oil: Kitchen and Bar. Salt: no department.
 */
class ItemDepartmentLimitTest extends DepartmentLimitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->tagged('Flour', ['Kitchen']);
        $this->tagged('Lemons', ['Bar']);
        $this->tagged('Oil', ['Kitchen', 'Bar']);
        $this->tagged('Salt', []);
    }

    private function cook(array $departments = ['Kitchen']): User
    {
        $all = array_values(array_filter(Permissions::all(), fn ($p) => str_starts_with($p, 'inventory_') && !in_array($p, [self::TICK, 'inventory_stock.negative'], true)));
        $cook = $this->limited($departments, $all);
        $this->actingAs($cook);

        return $cook;
    }

    /** Names of the four fixture items among $items. */
    private function names(iterable $items): array
    {
        return collect($items)->map(fn ($i) => $i->name)->intersect(['Flour', 'Lemons', 'Oil', 'Salt'])->sort()->values()->all();
    }

    private function line(string $item, ?string $department = null): array
    {
        return ['item_id' => $this->thing($item)->id, 'qty_entered' => 2, 'unit' => 'count', 'unit_price' => 100]
            + ($department ? ['department_id' => $this->loc($department)->id] : []);
    }

    private function orderForm(array $lines, ?InvPurchaseOrder $po = null)
    {
        $data = ['supplier_id' => $this->supplier()->id, 'location_id' => $this->loc('Main Store')->id,
            'order_date' => now()->toDateString(), 'lines' => $lines];

        return $po ? $this->put(route('admin.inventory.purchase-orders.update', $po), $data)
            : $this->post(route('admin.inventory.purchase-orders.store'), $data);
    }

    private function wastageForm(array $lines, ?InvDocument $doc = null)
    {
        $data = ['type' => 'wastage', 'doc_date' => now()->toDateString(), 'reason' => 'spoiled',
            'from_location_id' => $this->loc('Kitchen')->id, 'lines' => $lines];

        return $doc ? $this->put(route('admin.inventory.wastage.update', $doc), $data)
            : $this->post(route('admin.inventory.wastage.store'), $data);
    }

    public function test_an_item_is_seen_when_any_of_its_departments_is_theirs_and_owned_when_all_are(): void
    {
        $limit = DepartmentLimit::for($this->limited(['Kitchen']));

        $this->assertSame(['Flour', 'Oil'], $this->names($limit->items(InvItem::query())->get()));
        $this->assertSame(['Flour'], $this->names($limit->ownedItems(InvItem::query())->get()));
        foreach (['Flour' => [true, true], 'Oil' => [true, false], 'Lemons' => [false, false], 'Salt' => [false, false]] as $name => [$sees, $owns]) {
            $this->assertSame($sees, $limit->seesItem($this->thing($name)->fresh()), "sees {$name}");
            $this->assertSame($owns, $limit->ownsItem($this->thing($name)->fresh()), "owns {$name}");
        }
    }

    public function test_someone_not_limited_sees_every_item(): void
    {
        $limit = DepartmentLimit::for($this->superAdmin());

        $this->assertSame(['Flour', 'Lemons', 'Oil', 'Salt'], $this->names($limit->items(InvItem::query())->get()));
        $this->assertTrue($limit->ownsItem($this->thing('Salt')));
    }

    public function test_ticked_with_no_department_sees_no_item(): void
    {
        $this->assertSame(0, DepartmentLimit::for($this->limited([]))->items(InvItem::query())->count());
    }

    public function test_the_item_list_shows_only_their_items(): void
    {
        $this->cook();

        // A filter they aren't offered is ignored: it never widens the list.
        foreach ([[], ['department' => $this->loc('Bar')->id], ['department' => 'none']] as $query) {
            $page = $this->get(route('admin.inventory.items.index', $query))->assertOk();
            $this->assertSame(['Flour', 'Oil'], $this->names($page->viewData('items')->items()));
        }
        $units = $this->get(route('admin.inventory.items.index', ['units' => 'all']))->assertOk();
        $this->assertSame(['Flour'], $this->names($units->viewData('items')), 'only what they may change');
    }

    public function test_another_departments_item_is_refused_by_address(): void
    {
        $this->cook();

        $this->get(route('admin.inventory.items.show', $this->thing('Lemons')))->assertForbidden();
        $this->get(route('admin.inventory.items.show', $this->thing('Salt')))->assertForbidden();
        $this->get(route('admin.inventory.items.show', $this->thing('Flour')))->assertOk();
        $this->get(route('admin.inventory.items.edit', $this->thing('Flour')))->assertOk();

        $oil = $this->thing('Oil');
        $this->get(route('admin.inventory.items.show', $oil))->assertOk()
            ->assertDontSee(route('admin.inventory.items.edit', $oil));
        $this->get(route('admin.inventory.items.edit', $oil))->assertForbidden();
        $this->put(route('admin.inventory.items.update', $oil), ['name' => 'Renamed'])->assertForbidden();
        $this->delete(route('admin.inventory.items.destroy', $oil))->assertForbidden();
        $this->assertSame('Oil', $oil->fresh()->name);
    }

    public function test_item_search_finds_only_their_items(): void
    {
        $this->cook();

        $found = $this->getJson(route('admin.inventory.item-search'))->assertOk()->json('results.*.name');

        $this->assertContains('Flour', $found);
        $this->assertContains('Oil', $found);
        $this->assertNotContains('Lemons', $found);
        $this->assertNotContains('Salt', $found);
    }

    public function test_item_search_can_be_narrowed_to_a_department(): void
    {
        $this->actingAs($this->superAdmin());
        $find = fn (array $query) => $this->getJson(route('admin.inventory.item-search', $query))->assertOk()->json('results.*.name');

        $bar = $find(['department' => $this->loc('Bar')->id]);
        $this->assertContains('Lemons', $bar);
        $this->assertContains('Oil', $bar);
        $this->assertNotContains('Flour', $bar);
        $this->assertNotContains('Salt', $bar);
        $this->assertContains('Salt', $find([]), 'no department chosen: every item');

        $this->cook();
        $this->assertSame([], $find(['department' => $this->loc('Bar')->id, 'q' => 'Lemons']), 'narrowing never widens');
    }

    public function test_an_order_or_entry_cannot_take_a_hidden_item(): void
    {
        $this->cook();

        foreach (['Lemons', 'Salt'] as $hidden) {
            $this->orderForm([$this->line($hidden, 'Kitchen')])->assertSessionHasErrors('lines.0.item_id');
            $this->wastageForm([$this->line($hidden)])->assertSessionHasErrors('lines.0.item_id');
        }
        $this->orderForm([$this->line('Flour'), $this->line('Oil')])->assertSessionHasNoErrors();
        $this->wastageForm([$this->line('Flour')])->assertSessionHasNoErrors();
    }

    public function test_a_line_already_on_the_record_stays(): void
    {
        $po = $this->order(['Kitchen' => ['Salt', 100]], 'Main Store', 'draft');
        $waste = $this->draft('wastage', 'Kitchen', null, ['Salt' => null]);
        $this->cook();

        $this->get(route('admin.inventory.purchase-orders.edit', $po))->assertOk()->assertSee('Salt');
        $this->orderForm([$this->line('Salt', 'Kitchen'), $this->line('Flour', 'Kitchen')], $po)->assertSessionHasNoErrors();
        $this->assertCount(2, $po->fresh('lines')->lines);
        $this->wastageForm([$this->line('Salt')], $waste)->assertSessionHasNoErrors();
    }

    public function test_a_refused_form_does_not_name_the_hidden_item(): void
    {
        $this->cook();

        $this->from(route('admin.inventory.purchase-orders.create'))->followingRedirects();
        $this->orderForm([$this->line('Lemons', 'Kitchen')])->assertOk()->assertDontSee('Lemons');
    }

    public function test_records_keep_every_line_and_the_department_report_still_counts_them(): void
    {
        $po = $this->order(['Kitchen' => ['Salt', 100]]);
        $this->posted($this->draft('opening', null, 'Kitchen', ['Salt' => null]));
        $this->cook();

        $this->get(route('admin.inventory.purchase-orders.show', $po))->assertOk()->assertSee('Salt');
        $items = app(DepartmentReport::class)->items($this->loc('Kitchen'), Carbon::now()->startOfMonth(), Carbon::now()->endOfMonth());
        $this->assertContains('Salt', $this->names(array_column($items, 'item')));
    }

    public function test_stock_on_hand_and_its_download_list_only_their_items(): void
    {
        $this->posted($this->draft('opening', null, 'Kitchen', ['Flour' => null, 'Salt' => null]));
        $this->cook();

        $page = $this->get(route('admin.inventory.stock.index'))->assertOk();
        $this->assertSame(['Flour'], $this->names($page->viewData('items')->items()));
        $this->assertSame(1, (int) $page->viewData('counts')[$this->loc('Kitchen')->id]);
        $this->assertEqualsWithDelta(1000, (float) $page->viewData('kpi')['value'], 0.01, 'money totals count everything they hold');

        $csv = $this->get(route('admin.inventory.stock.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString('Flour', $csv);
        $this->assertStringNotContainsString('Salt', $csv);
    }

    public function test_a_new_count_sheet_lists_only_their_items_and_an_old_one_keeps_its_lines(): void
    {
        $this->posted($this->draft('opening', null, 'Kitchen', ['Flour' => null, 'Salt' => null]));
        $old = $this->draft('count', 'Kitchen', null, ['Salt' => null]);
        $this->cook();

        $this->post(route('admin.inventory.counts.store'), ['location_id' => $this->loc('Kitchen')->id, 'doc_date' => now()->toDateString(), 'scope' => 'all'])
            ->assertSessionHasNoErrors();

        $new = InvDocument::with('lines.item')->where('type', 'count')->latest('id')->firstOrFail();
        $this->assertSame(['Flour'], $this->names($new->lines->pluck('item')));
        $this->get(route('admin.inventory.counts.show', $old))->assertOk()->assertSee('Salt');
    }

    public function test_a_bar_sheet_offers_and_takes_only_their_items(): void
    {
        $mine = $this->liquor(['name' => 'House rum']);
        $mine->departments()->sync([$this->loc('Bar')->id]);
        $other = $this->liquor(['name' => 'Untagged gin']);
        foreach ([$mine, $other] as $bottle) {
            $this->entry('opening', $bottle, 1500, 1, null, 'Bar');
        }
        $this->cook(['Bar']);
        $at = ['location' => $this->loc('Bar')->id, 'date' => now()->toDateString()];

        $this->get(route('admin.inventory.bar-sheet.show', $at))->assertOk()->assertSee('House rum')->assertDontSee('Untagged gin');
        $this->put(route('admin.inventory.bar-sheet.update', $at), ['lines' => [
            $mine->id => ['full_bottles' => 1], $other->id => ['full_bottles' => 1],
        ]])->assertSessionHasNoErrors();

        $sheet = InvDocument::with('lines')->where('type', 'bar_sheet')->latest('id')->firstOrFail();
        $this->assertSame([$mine->id], $sheet->lines->pluck('item_id')->all());
    }

    public function test_the_item_report_lists_only_their_items(): void
    {
        $this->cook();

        $page = $this->get(route('admin.inventory.reports.index', ['report' => 'item_costs']))->assertOk();

        $this->assertSame(['Flour', 'Oil'], $this->names($page->viewData('data')['rows']->pluck('item')));
    }

    public function test_the_history_tab_does_not_name_a_hidden_item(): void
    {
        $this->cook();
        $tab = fn (string $item) => $this->get(route('admin.history.index', ['module' => 'inventory_items',
            'subject_type' => InvItem::class, 'subject_id' => $this->thing($item)->id]))->assertOk();

        $tab('Flour')->assertSee('Flour');
        $tab('Lemons')->assertDontSee('Lemons');
        $tab('Salt')->assertDontSee('Salt');
    }

    public function test_the_supplier_list_counts_only_their_items(): void
    {
        $supplier = $this->supplier();
        foreach (['Flour', 'Lemons', 'Salt'] as $item) {
            $this->thing($item)->update(['default_supplier_id' => $supplier->id]);
        }
        $this->cook();

        $listed = $this->get(route('admin.inventory.suppliers.index'))->assertOk()->viewData('suppliers');

        $this->assertSame(1, (int) $listed->firstWhere('id', $supplier->id)->items_count);
    }

    public function test_the_department_report_does_not_name_a_hidden_item_that_is_only_sitting_in_stock(): void
    {
        $this->entry('opening', $this->tagged('Salt', []), 1000, 40, null, 'Kitchen');
        $this->entry('opening', $this->thing('Flour'), 1000, 40, null, 'Kitchen');
        $this->cook();
        $items = fn () => $this->get(route('admin.inventory.reports.index', ['report' => 'departments', 'location' => $this->loc('Kitchen')->id]))
            ->assertOk()->viewData('data')['items']->pluck('item');

        $this->assertSame(['Flour'], $this->names($items()));

        // Something recorded for it this month: the record counts, so the line is there.
        $this->entry('transfer', $this->thing('Salt'), 100, 0, 'Kitchen', 'Bar');
        $this->entry('transfer', $this->thing('Salt'), 100, 0, 'Bar', 'Kitchen');
        $this->assertSame(['Flour', 'Salt'], $this->names($items()));
    }

    public function test_history_does_not_tell_changes_to_another_departments_item(): void
    {
        $this->actingAs($this->superAdmin());
        foreach (['Flour' => 'Flour fine', 'Lemons' => 'Lemons large'] as $name => $new) {
            $item = $this->thing($name);
            $this->put(route('admin.inventory.items.update', $item), [
                'name' => $new, 'category_id' => $item->category_id, 'base_unit' => 'g',
                'purchase_unit_factor' => 25000, 'count_unit_factor' => 1000, 'is_active' => 1,
            ])->assertSessionHasNoErrors();
        }
        $this->flushSession();   // or the "saved" message of the last save shows the name
        $this->cook();

        $this->get(route('admin.history.index', ['module' => 'inventory_items']))->assertOk()
            ->assertSee('Flour fine')->assertDontSee('Lemons large');
    }
}
