<?php

namespace Tests\Feature\Inventory;

use App\Models\User;
use App\Support\Permissions;

class EntryPermissionTest extends InventoryTestCase
{
    /** A staff member with exactly these ticks (the shared helper adds the "New: …" ones by itself). */
    private function only(array $permissions): User
    {
        return User::create(['name' => 'Zz ticks', 'email' => uniqid('zz') . '@example.test', 'password' => bcrypt('password'),
            'role' => 'staff', 'permissions' => $permissions, 'is_active' => true]);
    }

    public function test_each_new_entry_option_has_its_own_tick(): void
    {
        $base = ['inventory_entries.view', 'inventory_issues.view', 'inventory_issues.create'];
        $this->actingAs($this->only($base));
        $this->get(route('admin.inventory.entries.index'))->assertOk()->assertDontSee('Issue to a department')->assertDontSee('Transfer between locations');
        $this->get(route('admin.inventory.issues.create', ['type' => 'issue']))->assertForbidden();

        $this->actingAs($this->only([...$base, 'inventory_entries.new_transfer']));
        $this->get(route('admin.inventory.entries.index'))->assertSee('Transfer between locations')->assertDontSee('Issue to a department');
        $this->get(route('admin.inventory.issues.create', ['type' => 'transfer']))->assertOk();
        $this->get(route('admin.inventory.issues.create', ['type' => 'issue']))->assertForbidden();

        // The tick alone, without the section's Create, gives nothing.
        $this->actingAs($this->only(['inventory_entries.view', 'inventory_entries.new_transfer']));
        $this->get(route('admin.inventory.issues.create', ['type' => 'transfer']))->assertForbidden();
    }

    public function test_the_entries_list_and_edit_units_are_their_own_permissions(): void
    {
        $this->actingAs($this->only(['inventory_stock.view', 'inventory_items.view', 'inventory_items.edit']));
        $this->get(route('admin.inventory.entries.index'))->assertForbidden();
        $this->get(route('admin.inventory.items.index'))->assertOk()->assertDontSee('Edit units');
        $this->get(route('admin.inventory.items.index', ['units' => 'all']))->assertForbidden();
        $this->post(route('admin.inventory.items.units'), ['items' => [1 => ['base_unit' => 'g']]])->assertForbidden();

        $this->actingAs($this->only(['inventory_items.view', 'inventory_items.edit_units']));
        $this->get(route('admin.inventory.items.index'))->assertOk()->assertSee('Edit units');
        $this->get(route('admin.inventory.items.index', ['units' => 'all']))->assertOk();
    }

    public function test_existing_staff_keep_what_they_could_do(): void
    {
        $convert = require database_path('migrations/2026_12_26_000002_add_stock_entry_and_unit_permissions.php');
        $new = $convert::convert(['inventory_stock.view', 'inventory_items.edit', 'inventory_wastage.create']);
        foreach (['inventory_entries.view', 'inventory_items.edit_units', 'inventory_entries.new_wastage', 'inventory_entries.new_complimentary'] as $p) {
            $this->assertContains($p, $new);
        }
        $this->assertNotContains('inventory_entries.new_issue', $new);
        $this->assertSame($new, $convert::convert($new));
    }

    public function test_the_staff_form_lists_the_ticks(): void
    {
        $this->actingAs($this->superAdmin());
        $page = $this->get(route('admin.staff.create'))->assertOk();
        foreach (['inventory_entries.view', 'inventory_entries.new_bar_sheet', 'inventory_items.edit_units'] as $p) {
            $page->assertSee("value=\"{$p}\"", false);
        }
        $this->assertSame([['inventory_issues', 'create']], Permissions::requirements('inventory_entries', 'new_issue'));
    }
}
