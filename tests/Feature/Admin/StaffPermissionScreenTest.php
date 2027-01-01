<?php

namespace Tests\Feature\Admin;

use App\Models\InvLocation;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** The staff add / edit page: permissions by area in a side list, with the department choice inside Inventory. */
class StaffPermissionScreenTest extends TestCase
{
    use DatabaseTransactions;

    private function user(array $permissions = [], string $role = 'staff'): User
    {
        return User::create(['name' => 'Ps ' . uniqid(), 'email' => uniqid('ps') . '@example.test', 'password' => bcrypt('secret-pass1'),
            'role' => $role, 'permissions' => $role === 'super_admin' ? null : $permissions, 'is_active' => true]);
    }

    private function page(?User $staff = null): string
    {
        $url = $staff ? route('admin.staff.edit', $staff) : route('admin.staff.create');

        return $this->actingAs($this->user([], 'super_admin'))->get($url)->assertOk()->getContent();
    }

    private function input(string $html, string $name, string $value): ?string
    {
        preg_match('/<input[^>]*name="' . preg_quote($name, '/') . '"[^>]*value="' . preg_quote($value, '/') . '"[^>]*>/', $html, $m);

        return $m[0] ?? null;
    }

    public function test_every_permission_is_on_the_page_exactly_once(): void
    {
        $html = $this->page();

        foreach (Permissions::all() as $permission) {
            $this->assertSame(1, substr_count($html, 'name="permissions[]" value="' . $permission . '"'), $permission);
        }
    }

    public function test_each_area_has_a_button_in_the_side_list_and_its_own_panel(): void
    {
        $html = $this->page();

        foreach (array_keys(Permissions::MODULES) as $area) {
            $this->assertStringContainsString('data-area-button="' . e($area) . '"', $html, $area);
            $this->assertStringContainsString('data-area="' . e($area) . '"', $html, $area);
        }
        $this->assertStringContainsString('id="permSearch"', $html);
        $this->assertStringContainsString('id="permOnly"', $html);
        $this->assertStringContainsString('data-pane="account"', $html);
        $this->assertStringContainsString('data-pane="permissions"', $html);
    }

    public function test_restrictions_are_marked_so_that_presets_never_tick_them(): void
    {
        $html = $this->page();

        foreach (['inventory_stock.own_departments', 'bookings.payment_proof_required'] as $permission) {
            $this->assertStringContainsString('data-restriction', (string) $this->input($html, 'permissions[]', $permission), $permission);
        }
        $this->assertStringNotContainsString('data-restriction', (string) $this->input($html, 'permissions[]', 'inventory_stock.view'));
        // The department switch has its own box; it is not one of the section's ordinary ticks.
        $this->assertStringNotContainsString('class="form-check-input perm"', (string) $this->input($html, 'permissions[]', 'inventory_stock.own_departments'));
    }

    public function test_the_departments_are_offered_and_theirs_are_ticked(): void
    {
        $kitchen = InvLocation::firstOrCreate(['name' => 'Kitchen'], ['type' => 'kitchen', 'is_active' => true]);
        $store = InvLocation::where('type', 'store')->first() ?? InvLocation::create(['name' => 'Main Store', 'type' => 'store', 'is_active' => true]);
        $staff = $this->user(['inventory_stock.own_departments']);
        $closed = InvLocation::create(['name' => 'Rooftop ' . uniqid(), 'type' => 'bar', 'is_active' => false]);
        $gone = InvLocation::create(['name' => 'Annexe ' . uniqid(), 'type' => 'bar', 'is_active' => false]);
        $staff->departments()->sync([$kitchen->id, $closed->id]);

        $html = $this->page($staff);
        // One they already have stays on the page after it is switched off, so saving does not drop it unseen.
        $this->assertStringContainsString('checked', (string) $this->input($html, 'departments[]', (string) $closed->id));
        $this->assertNull($this->input($html, 'departments[]', (string) $gone->id));

        $this->assertStringContainsString('checked', (string) $this->input($html, 'departments[]', (string) $kitchen->id));
        $this->assertNull($this->input($html, 'departments[]', (string) $store->id));
        $this->assertStringContainsString('checked', (string) $this->input($html, 'permissions[]', 'inventory_stock.own_departments'));
        $this->assertStringContainsString('name="departments[]" value=""', $html);   // so that "none" arrives too
    }

    public function test_saving_without_a_department_comes_back_to_the_permissions_tab_with_the_reason(): void
    {
        $staff = $this->user(['inventory_stock.view']);
        $boss = $this->user([], 'super_admin');

        $this->actingAs($boss)->from(route('admin.staff.edit', $staff))->put(route('admin.staff.update', $staff), [
            'name' => $staff->name, 'email' => $staff->email, 'login_type' => 'email', 'role' => 'staff', 'is_active' => 1,
            'permissions' => ['inventory_stock.view', 'inventory_stock.own_departments'], 'departments' => [''],
        ])->assertRedirect(route('admin.staff.edit', $staff))->assertSessionHasErrors('departments');

        $html = $this->actingAs($boss)->get(route('admin.staff.edit', $staff))->getContent();
        $this->assertStringContainsString('data-start-tab="permissions"', $html);
        $this->assertStringContainsString('Choose at least one department for', $html);
        $this->assertStringContainsString('checked', (string) $this->input($html, 'permissions[]', 'inventory_stock.own_departments'));
    }

    public function test_a_new_person_starts_on_the_account_tab(): void
    {
        $this->assertStringContainsString('data-start-tab="account"', $this->page());
    }
}
