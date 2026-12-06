<?php

namespace Tests\Feature\Inventory;

use App\Models\InvCategory;

class CategoryTest extends InventoryTestCase
{
    public function test_migration_seeds_the_default_categories(): void
    {
        $names = InvCategory::ordered()->pluck('group', 'name')->all();
        foreach (['Meat & fish' => 'food', 'Liquor' => 'liquor', 'Beer' => 'beverage', 'Minibar' => 'minibar', 'Housekeeping' => 'housekeeping'] as $name => $group) {
            $this->assertSame($group, $names[$name] ?? null, "$name not seeded");
        }
    }

    public function test_item_form_lists_categories_from_the_database(): void
    {
        InvCategory::create(['name' => 'Spices zz', 'group' => 'food', 'sort_order' => 99, 'is_active' => true]);
        InvCategory::create(['name' => 'Retired zz', 'group' => 'food', 'is_active' => false]);

        $this->actingAs($this->superAdmin())->get(route('admin.inventory.items.create'))
            ->assertSee('Spices zz')->assertDontSee('Retired zz')->assertSee('Add a new category');
    }

    public function test_category_can_be_added_from_the_item_form(): void
    {
        $this->actingAs($this->superAdmin())
            ->postJson(route('admin.inventory.setup.categories.store'), ['name' => 'Spices', 'group' => 'food'])
            ->assertCreated()->assertJsonPath('name', 'Spices')->assertJsonStructure(['id', 'name', 'group']);
        $this->assertTrue(InvCategory::where('name', 'Spices')->where('is_active', true)->exists());

        $this->postJson(route('admin.inventory.setup.categories.store'), ['name' => 'spices', 'group' => 'food'])->assertStatus(422);
    }

    public function test_add_option_hidden_without_setup_edit(): void
    {
        $this->actingAs($this->staff(['inventory_items.view', 'inventory_items.create']))
            ->get(route('admin.inventory.items.create'))->assertOk()->assertDontSee('Add a new category');
    }
}
