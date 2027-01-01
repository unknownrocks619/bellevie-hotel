<?php

namespace Tests\Feature\Inventory;

use App\Models\ActivityLog;
use App\Models\InvCategory;
use App\Models\InvItem;
use App\Models\User;
use App\Services\Inventory\BulkItemUpload;
use App\Services\Inventory\ImportException;
use App\Support\Permissions;
use Illuminate\Http\UploadedFile;

/** Giving items their departments: the item form, several at once from the list, and the two imports. */
class ItemDepartmentTest extends DepartmentLimitTestCase
{
    private function signIn(array $departments): User
    {
        $all = array_values(array_filter(Permissions::all(), fn ($p) => str_starts_with($p, 'inventory_') && !in_array($p, [self::TICK, 'inventory_stock.negative'], true)));
        $user = $this->limited($departments, $all);
        $this->actingAs($user);

        return $user;
    }

    private function fields(string $name, ?array $departments): array
    {
        return ['name' => $name, 'category_id' => InvCategory::where('group', 'food')->value('id'), 'base_unit' => 'g',
            'purchase_unit_factor' => 1, 'count_unit_factor' => 1, 'is_active' => 1]
            // The form sends a blank first, so that "no box ticked" still says something.
            + ($departments === null ? [] : ['departments' => array_merge([''], array_map(fn ($d) => $this->loc($d)->id, $departments))]);
    }

    private function add(string $name, ?array $departments)
    {
        return $this->post(route('admin.inventory.items.store'), $this->fields($name, $departments));
    }

    private function save(InvItem $item, ?array $departments)
    {
        return $this->put(route('admin.inventory.items.update', $item), $this->fields($item->name, $departments));
    }

    private function departmentsOf(string|InvItem $item): array
    {
        $item = is_string($item) ? InvItem::where('name', $item)->firstOrFail() : $item;

        return $item->departments()->pluck('name')->sort()->values()->all();
    }

    private function setMany(array $items, ?array $departments)
    {
        return $this->post(route('admin.inventory.items.departments'), [
            'item_ids' => array_map(fn ($i) => $i->id, $items),
            'departments' => array_merge([''], array_map(fn ($d) => $this->loc($d)->id, $departments ?? [])),
        ]);
    }

    public function test_an_item_has_no_department_until_one_is_ticked(): void
    {
        $this->actingAs($this->superAdmin());

        $this->add('Rice plain', null)->assertSessionHasNoErrors();
        $this->add('Rice shared', ['Kitchen', 'Bar'])->assertSessionHasNoErrors();

        $this->assertSame([], $this->departmentsOf('Rice plain'));
        $this->assertSame(['Bar', 'Kitchen'], $this->departmentsOf('Rice shared'));
    }

    public function test_saving_without_the_field_keeps_the_departments_and_unticking_all_clears_them(): void
    {
        $this->actingAs($this->superAdmin());
        $item = $this->tagged('Flour', ['Kitchen']);

        $this->save($item, null)->assertSessionHasNoErrors();
        $this->assertSame(['Kitchen'], $this->departmentsOf($item));

        $this->save($item, [])->assertSessionHasNoErrors();
        $this->assertSame([], $this->departmentsOf($item));
    }

    public function test_a_store_is_not_a_department(): void
    {
        $this->actingAs($this->superAdmin());

        $this->add('Rice', ['Main Store'])->assertSessionHasErrors('departments.1');
    }

    public function test_a_switched_off_department_stays_ticked_on_the_item(): void
    {
        $this->actingAs($this->superAdmin());
        $item = $this->tagged('Flour', ['Bar']);
        $this->loc('Bar')->update(['is_active' => false]);

        $page = $this->get(route('admin.inventory.items.edit', $item))->assertOk();

        $this->assertContains($this->loc('Bar')->id, $page->viewData('departments')->pluck('id')->all());
    }

    public function test_the_card_says_which_departments_an_item_is_for(): void
    {
        $this->actingAs($this->superAdmin());

        $this->get(route('admin.inventory.items.show', $this->tagged('Flour', ['Kitchen', 'Bar'])))->assertOk()->assertSee('for Kitchen, Bar');
        $this->get(route('admin.inventory.items.show', $this->tagged('Salt', [])))->assertOk()->assertSee('no department');
    }

    public function test_a_limited_persons_new_item_takes_their_only_department(): void
    {
        $this->signIn(['Kitchen']);

        $this->add('Rice', null)->assertSessionHasNoErrors();
        $this->assertSame(['Kitchen'], $this->departmentsOf('Rice'));

        $this->add('Beans', [])->assertSessionHasNoErrors();
        $this->assertSame(['Kitchen'], $this->departmentsOf('Beans'));

        $this->add('Gin', ['Bar'])->assertSessionHasErrors('departments.1');
    }

    public function test_with_several_departments_they_choose_one_of_theirs(): void
    {
        $this->signIn(['Kitchen', 'Banquet']);

        $this->add('Rice', [])->assertSessionHasErrors('departments');
        $this->add('Rice', ['Bar'])->assertSessionHasErrors('departments.1');
        $this->add('Rice', ['Banquet'])->assertSessionHasNoErrors();
        $this->assertSame(['Banquet'], $this->departmentsOf('Rice'));

        $this->save(InvItem::where('name', 'Rice')->firstOrFail(), [])->assertSessionHasErrors('departments');
    }

    public function test_a_person_with_no_department_cannot_add_an_item(): void
    {
        $this->signIn([]);

        $this->add('Rice', null)->assertSessionHasErrors();
        $this->assertDatabaseMissing('inv_items', ['name' => 'Rice']);
    }

    public function test_several_items_are_set_at_once(): void
    {
        $this->actingAs($this->superAdmin());
        $items = [$this->tagged('Flour', []), $this->tagged('Salt', ['Bar'])];

        $this->setMany($items, ['Kitchen'])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(['Kitchen'], $this->departmentsOf($items[0]));
        $this->assertSame(['Kitchen'], $this->departmentsOf($items[1]));
        $this->assertStringContainsString('departments of 2 items: Kitchen', ActivityLog::latest('id')->value('description'));

        $this->setMany($items, [])->assertSessionHasNoErrors();
        $this->assertSame([], $this->departmentsOf($items[0]));
    }

    public function test_setting_several_by_a_limited_person_leaves_shared_and_foreign_items_alone(): void
    {
        $flour = $this->tagged('Flour', ['Kitchen']);
        $oil = $this->tagged('Oil', ['Kitchen', 'Bar']);
        $lemons = $this->tagged('Lemons', ['Bar']);
        $this->signIn(['Kitchen', 'Banquet']);

        $this->setMany([$flour, $oil, $lemons], ['Banquet'])->assertSessionHasNoErrors();

        $this->assertSame(['Banquet'], $this->departmentsOf($flour));
        $this->assertSame(['Bar', 'Kitchen'], $this->departmentsOf($oil));
        $this->assertSame(['Bar'], $this->departmentsOf($lemons));
        $this->assertStringContainsString('1 item', session('success'));

        $this->setMany([$flour], [])->assertSessionHasErrors('departments');
        $this->setMany([$flour], ['Bar'])->assertSessionHasErrors('departments.1');
    }

    public function test_setting_several_leaves_a_switched_off_department_on_the_item(): void
    {
        $this->actingAs($this->superAdmin());
        $rice = $this->tagged('Rice', ['Banquet']);
        $this->loc('Banquet')->update(['is_active' => false]);

        $this->setMany([$rice], ['Kitchen'])->assertSessionHasNoErrors();

        // It isn't offered there, so it was never unticked.
        $this->assertSame(['Banquet', 'Kitchen'], $this->departmentsOf($rice));
    }

    public function test_setting_several_needs_permission_to_edit_items(): void
    {
        $this->actingAs($this->staff(['inventory_items.view']));

        $this->setMany([$this->tagged('Flour', [])], ['Kitchen'])->assertForbidden();
    }

    public function test_units_are_not_saved_on_an_item_shared_with_another_department(): void
    {
        $flour = $this->tagged('Flour', ['Kitchen']);
        $oil = $this->tagged('Oil', ['Kitchen', 'Bar']);
        $this->signIn(['Kitchen']);

        $this->post(route('admin.inventory.items.units'), ['items' => [
            $flour->id => ['count_unit_name' => 'Tin', 'count_unit_factor' => 500],
            $oil->id => ['count_unit_name' => 'Tin', 'count_unit_factor' => 500],
        ]])->assertSessionHasNoErrors();

        $this->assertSame('Tin', $flour->fresh()->count_unit_name);
        $this->assertSame('kg', $oil->fresh()->count_unit_name);
    }

    public function test_the_item_list_shows_and_filters_by_department(): void
    {
        $this->tagged('Flour', ['Kitchen']);
        $this->tagged('Lemons', ['Bar']);
        $this->tagged('Salt', []);
        $this->actingAs($this->superAdmin());
        $listed = fn (array $query) => collect($this->get(route('admin.inventory.items.index', $query))->assertOk()->viewData('items')->items())
            ->pluck('name')->intersect(['Flour', 'Lemons', 'Salt'])->values()->all();

        $this->assertSame(['Flour', 'Lemons', 'Salt'], $listed([]));
        $this->assertSame(['Flour'], $listed(['department' => $this->loc('Kitchen')->id]));
        $this->assertSame(['Salt'], $listed(['department' => 'none']));
    }

    public function test_the_order_form_asks_for_the_department_before_the_item(): void
    {
        $this->actingAs($this->superAdmin());

        $this->get(route('admin.inventory.purchase-orders.create'))->assertOk()
            ->assertSee('data-narrow-by-department', false)
            ->assertSeeInOrder(['<th>For department</th>', '<th>Item</th>'], false)
            ->assertSeeInOrder(['name="lines[__N__][department_id]"', 'name="lines[__N__][item_id]"'], false);
    }

    /* ---------- imports ---------- */

    private function import(array $rows)
    {
        $csv = "name,sku,category,category_group,base_unit,stock,unit_cost,location,used_by\n";
        foreach ($rows as $row) {
            $csv .= implode(',', $row) . "\n";
        }

        return $this->post(route('admin.inventory.items.import-store'), [
            'date' => now()->toDateString(), 'file' => UploadedFile::fake()->createWithContent('items.csv', $csv),
        ]);
    }

    private function row(string $name, string $usedBy, string $stock = '', string $location = ''): array
    {
        return [$name, '', 'Dry goods', 'food', 'g', $stock, $stock === '' ? '' : '2', $location, $usedBy];
    }

    private function refused(array $rows, string $because): void
    {
        $before = InvItem::count();
        $this->import($rows);

        $this->assertStringContainsString($because, implode(' ', session('import_errors', [])));
        $this->assertSame($before, InvItem::count());
    }

    public function test_the_item_import_reads_who_uses_each_item(): void
    {
        $this->actingAs($this->superAdmin());

        $this->import([$this->row('Rice', 'Kitchen; bar'), $this->row('Beans', '')])->assertSessionHasNoErrors();

        $this->assertSame(['Bar', 'Kitchen'], $this->departmentsOf('Rice'));
        $this->assertSame([], $this->departmentsOf('Beans'));
        $this->refused([$this->row('Peas', 'Garden')], 'Garden');
        $this->refused([$this->row('Peas', 'Main Store')], 'Main Store');
    }

    public function test_the_download_template_imports_as_it_is(): void
    {
        $this->actingAs($this->superAdmin());
        $template = $this->get(route('admin.inventory.items.import-template'))->assertOk()->streamedContent();

        $this->post(route('admin.inventory.items.import-store'), ['date' => now()->toDateString(),
            'file' => UploadedFile::fake()->createWithContent('items.csv', $template)])->assertSessionHasNoErrors();

        $this->assertSame([], session('import_errors', []));
        $this->assertSame(['Kitchen'], $this->departmentsOf('Basmati rice'));
    }

    public function test_a_limited_persons_import_is_for_their_own_departments(): void
    {
        $this->signIn(['Kitchen']);

        $this->import([$this->row('Rice', '', '5', 'Kitchen')])->assertSessionHasNoErrors();
        $this->assertSame(['Kitchen'], $this->departmentsOf('Rice'));
        $this->refused([$this->row('Gin', 'Bar')], 'your own departments');
        $this->refused([$this->row('Gin', 'Kitchen; Bar')], 'your own departments');

        $this->signIn(['Kitchen', 'Banquet']);
        $this->refused([$this->row('Gin', '')], 'used_by');
    }

    public function test_a_limited_persons_import_cannot_add_stock_to_a_hidden_item(): void
    {
        $this->tagged('Lemons', ['Bar']);
        $this->signIn(['Kitchen']);

        $this->refused([$this->row('Lemons', '', '5', 'Kitchen')], 'not set up for your department');
    }

    private function bulk(string $location, User $by): array
    {
        $items = [['include' => 1, 'name' => 'Bulk rice', 'category' => 'Dry goods', 'category_group' => 'food', 'base_unit' => 'g',
            'bought_in' => 'sack', 'bought_in_size' => 1000, 'counted_in' => 'kg', 'counted_in_size' => 1000, 'location' => $location]];

        return app(BulkItemUpload::class)->import($items, [], false, $by, 'book.xlsx');
    }

    public function test_a_bulk_upload_leaves_departments_empty_unless_the_uploader_is_limited(): void
    {
        $this->bulk('Kitchen', $this->superAdmin());

        $this->assertSame([], $this->departmentsOf('Bulk rice'));
    }

    public function test_the_upload_preview_says_nothing_about_a_hidden_item(): void
    {
        $this->tagged('Lemons', ['Bar'])->update(['sku' => 'BAR-0001']);
        $row = ['name' => 'Lemons', 'sku' => '', 'category' => 'Dry goods'];

        $preview = app(BulkItemUpload::class)->preview(['items' => [$row], 'purchases' => []], $this->signIn(['Kitchen']));

        $this->assertTrue($preview[0]['hidden']);
        $this->assertStringNotContainsString('BAR-0001', json_encode($preview));
        try {
            app(BulkItemUpload::class)->import([['include' => 1] + $row], [], false, $this->signIn(['Kitchen']), 'book.xlsx');
            $this->fail('The upload should have been refused.');
        } catch (ImportException $e) {
            $this->assertStringContainsString('not set up for your department', implode(' ', $e->errors));
        }
    }

    public function test_a_limited_persons_bulk_upload_takes_the_rows_location_or_their_only_department(): void
    {
        $user = $this->signIn(['Kitchen', 'Banquet']);
        $this->bulk('Banquet', $user);
        $this->assertSame(['Banquet'], $this->departmentsOf('Bulk rice'));

        InvItem::where('name', 'Bulk rice')->delete();
        $this->bulk('', $this->signIn(['Kitchen']));
        $this->assertSame(['Kitchen'], $this->departmentsOf('Bulk rice'));

        InvItem::where('name', 'Bulk rice')->delete();
        try {
            $this->bulk('Main Store', $this->signIn(['Kitchen', 'Banquet']));
            $this->fail('The upload should have been refused.');
        } catch (ImportException $e) {
            $this->assertStringContainsString('your departments', implode(' ', $e->errors));
        }
    }
}
