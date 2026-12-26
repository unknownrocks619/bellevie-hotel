<?php

namespace Tests\Feature\Inventory;

use App\Models\InvCategory;
use App\Models\InvItem;

class ItemUnitsTest extends InventoryTestCase
{
    public function test_liquor_quantities_convert_to_ml(): void
    {
        $item = $this->liquor();

        $this->assertSame(18000.0, $item->toBase(2, 'purchase'));
        $this->assertSame(2250.0, $item->toBase(3, 'count'));
        $this->assertSame(120.0, $item->toBase(120, 'base'));
    }

    public function test_liquor_is_shown_as_bottles_and_ml(): void
    {
        $item = $this->liquor();

        $this->assertSame('2 btl + 120 ml', $item->formatQty(1620));
        $this->assertSame('3 btl', $item->formatQty(2250));
        $this->assertSame('0 btl + 640 ml', $item->formatQty(640));
    }

    public function test_weight_items_are_shown_in_their_count_unit(): void
    {
        $item = $this->food();

        $this->assertSame('42.5 kg', $item->formatQty(42500));
        $this->assertSame(50000.0, $item->reorderBase());
    }

    public function test_unit_choices_list_base_count_and_purchase_units(): void
    {
        $choices = $this->liquor()->unitChoices();

        $this->assertSame(['base', 'count', 'purchase'], array_keys($choices));
        $this->assertSame(750.0, $choices['count']['factor']);
        $this->assertSame('Case of 12', $choices['purchase']['label']);
    }

    public function test_an_item_can_be_kept_in_the_added_units(): void
    {
        $this->actingAs($this->superAdmin());
        $category = InvCategory::create(['name' => 'Zz units', 'group' => 'food', 'is_active' => true]);
        $this->get(route('admin.inventory.items.create'))->assertOk()
            ->assertSee('Kilograms (kg)')->assertSee('Packets (packet)')->assertSee('data-category-picker', false);

        foreach (['kg', 'l', 'packet', 'bunch'] as $unit) {
            $this->post(route('admin.inventory.items.store'), ['name' => "Zz item {$unit}", 'category_id' => $category->id, 'base_unit' => $unit,
                'purchase_unit_factor' => 1, 'count_unit_factor' => 1])->assertSessionHasNoErrors();
            $this->assertSame($unit, InvItem::where('name', "Zz item {$unit}")->value('base_unit'));
        }
    }

    public function test_items_missing_a_unit_are_listed_and_fixed_together(): void
    {
        $this->actingAs($this->superAdmin());
        $category = InvCategory::create(['name' => 'Zz missing', 'group' => 'food', 'is_active' => true]);
        $make = fn (string $name, array $extra = []) => InvItem::create($extra + ['name' => $name, 'category_id' => $category->id, 'base_unit' => 'g',
            'purchase_unit_factor' => 1, 'count_unit_factor' => 1, 'is_active' => true]);
        $rice = $make('Zz bare rice');
        $half = $make('Zz half', ['purchase_unit_name' => 'Bag', 'purchase_unit_factor' => 5000]);
        $done = $make('Zz complete', ['purchase_unit_name' => 'Bag', 'count_unit_name' => 'kg', 'count_unit_factor' => 1000]);
        $missing = InvItem::active()->missingUnit()->count();

        $this->get(route('admin.inventory.items.index'))->assertOk()->assertSee('missing a measurement unit');
        $this->get(route('admin.inventory.items.index', ['units' => 'missing']))->assertOk()
            ->assertSee("items[{$rice->id}]", false)->assertSee("items[{$half->id}]", false)->assertDontSee("items[{$done->id}]", false);

        // A wrong size saves nothing.
        $this->post(route('admin.inventory.items.units'), ['items' => [
            $rice->id => ['purchase_unit_name' => 'Sack', 'purchase_unit_factor' => -1],
        ]])->assertSessionHasErrors();
        $this->assertNull($rice->fresh()->purchase_unit_name);

        $this->post(route('admin.inventory.items.units'), ['items' => [
            $rice->id => ['base_unit' => 'kg', 'purchase_unit_name' => 'Sack', 'purchase_unit_factor' => 25, 'count_unit_name' => 'kg', 'count_unit_factor' => 1],
            $half->id => ['base_unit' => 'g', 'purchase_unit_name' => 'Bag', 'purchase_unit_factor' => 5000, 'count_unit_name' => '', 'count_unit_factor' => 1],
        ]])->assertSessionHas('success', '1 item updated.');
        $this->assertSame(['kg', 'Sack', 25.0], [$rice->fresh()->base_unit, $rice->fresh()->purchase_unit_name, (float) $rice->fresh()->purchase_unit_factor]);
        $this->assertSame($missing - 1, InvItem::active()->missingUnit()->count());
    }

    public function test_viewing_without_edit_cannot_save_units(): void
    {
        $this->actingAs($this->staff(['inventory_items.view']));
        $this->get(route('admin.inventory.items.index', ['units' => 'missing']))->assertOk()->assertDontSee('Save units');
        $this->post(route('admin.inventory.items.units'), ['items' => [1 => []]])->assertForbidden();
    }

    public function test_after_stock_moved_the_base_unit_only_changes_to_one_of_the_same_size(): void
    {
        $this->actingAs($this->superAdmin());
        $item = $this->food(); // kept in grams
        $this->assertSame(['g', 'ml'], array_keys($item->baseUnitChoices(true)));
        $this->assertSame(InvItem::BASE_UNITS, $item->baseUnitChoices(false));

        $this->entry('opening', $item, 5000, 0, null, 'Main Store');
        $this->post(route('admin.inventory.items.units'), ['items' => [$item->id => ['base_unit' => 'ml']]]);
        $this->assertSame('ml', $item->fresh()->base_unit);
        $this->get(route('admin.inventory.items.index'))->assertOk()->assertSee("items[{$item->id}][base_unit]", false)->assertSee('Save changes');
    }

    public function test_a_stocked_item_is_converted_with_its_quantities_and_costs(): void
    {
        $this->actingAs($this->superAdmin());
        $item = $this->food(); // grams, counted in kg
        $item->update(['purchase_unit_name' => 'Bag 25 kg', 'purchase_unit_factor' => 25000, 'reorder_level' => 4]);
        $doc = $this->entry('opening', $item, 50000, 1, null, 'Main Store');
        $value = (float) \App\Models\InvBalance::where('item_id', $item->id)->sum('value');
        $cost = $item->fresh()->avg_cost;

        // The list posts the old sizes along with the new base unit.
        $row = ['base_unit' => 'kg', 'purchase_unit_name' => 'Bag 25 kg', 'purchase_unit_factor' => 25000,
            'count_unit_name' => $item->count_unit_name, 'count_unit_factor' => $item->count_unit_factor];
        $this->post(route('admin.inventory.items.units'), ['items' => [$item->id => $row]])->assertSessionHasNoErrors();

        $item = $item->fresh();
        $this->assertSame(['kg', 25.0, 1.0, 4.0], [$item->base_unit, (float) $item->purchase_unit_factor, (float) $item->count_unit_factor, (float) $item->reorder_level]);
        $this->assertSame(50.0, $item->totalQty());
        $this->assertEqualsWithDelta($cost * 1000, $item->avg_cost, 0.000001);
        $this->assertSame($value, (float) \App\Models\InvBalance::where('item_id', $item->id)->sum('value'));
        $this->assertSame(50.0, (float) $doc->lines()->first()->qty);
        $this->assertSame(50.0, (float) \App\Models\InvMovement::where('item_id', $item->id)->sum('qty'));

        // And back again.
        $this->post(route('admin.inventory.items.units'), ['items' => [$item->id => ['base_unit' => 'g']]])->assertSessionHasNoErrors();
        $this->assertSame(50000.0, $item->fresh()->totalQty());
    }

    public function test_conversion_is_refused_for_staff_and_while_an_entry_is_open(): void
    {
        $item = $this->food();
        $this->actingAs($this->superAdmin());
        $this->entry('opening', $item, 5000, 1, null, 'Main Store');

        $this->actingAs($this->staff(['inventory_items.view', 'inventory_items.edit']));
        $this->post(route('admin.inventory.items.units'), ['items' => [$item->id => ['base_unit' => 'kg']]]);
        $this->assertSame('g', $item->fresh()->base_unit);

        $this->actingAs($this->superAdmin());
        $draft = \App\Models\InvDocument::create(['type' => 'wastage', 'number' => 'ZZ-DRAFT', 'status' => 'draft', 'doc_date' => now()->toDateString(),
            'from_location_id' => $this->loc('Main Store')->id]);
        $draft->lines()->create(['item_id' => $item->id, 'qty_entered' => 1, 'unit' => 'base', 'qty' => 1]);
        $this->post(route('admin.inventory.items.units'), ['items' => [$item->id => ['base_unit' => 'kg']]])->assertSessionHasErrors('base_unit');
        $this->assertSame('g', $item->fresh()->base_unit);
        $this->assertSame(5000.0, $item->fresh()->totalQty());
    }

    public function test_a_new_item_without_a_sku_gets_one(): void
    {
        $this->actingAs($this->superAdmin());
        $category = \App\Models\InvCategory::create(['name' => 'Qzx test', 'group' => 'food', 'is_active' => true]);
        $add = function (string $name, string $sku = '') use ($category) {
            $this->post(route('admin.inventory.items.store'), ['name' => $name, 'sku' => $sku, 'category_id' => $category->id, 'base_unit' => 'pcs',
                'purchase_unit_name' => 'pcs', 'purchase_unit_factor' => 1, 'count_unit_name' => 'pcs', 'count_unit_factor' => 1,
                'reorder_level' => 0, 'par_level' => 0])->assertSessionHasNoErrors();

            return InvItem::where('name', $name)->value('sku');
        };

        $this->assertSame('QZX-0001', $add('Zz auto one'));
        $this->assertSame('QZX-0002', $add('Zz auto two'));
        $this->assertSame('MINE-7', $add('Zz own code', 'MINE-7'));
    }

    public function test_the_edit_units_button_lists_every_item_and_saves_one_packed_field(): void
    {
        $this->actingAs($this->superAdmin());
        $item = $this->food(); // has its units already

        $this->get(route('admin.inventory.items.index'))->assertOk()->assertSee('Edit units');
        $this->get(route('admin.inventory.items.index', ['units' => 'all']))->assertOk()->assertSee($item->name)->assertSee("items[{$item->id}][base_unit]", false);

        $this->post(route('admin.inventory.items.units'), ['items_json' => json_encode([$item->id => ['count_unit_name' => 'Sack', 'count_unit_factor' => '5000']])])
            ->assertSessionHasNoErrors();
        $this->assertSame(['Sack', 5000.0], [$item->fresh()->count_unit_name, (float) $item->fresh()->count_unit_factor]);
    }
}
