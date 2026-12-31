<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Services\TwoFactor;
use App\Support\AdminNav;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** The sidebar: grouped, searchable, and only what the user may open. */
class AdminMenuTest extends TestCase
{
    use DatabaseTransactions;

    private function user(array $perms = [], string $role = 'staff'): User
    {
        return User::create(['name' => 'U ' . uniqid(), 'email' => uniqid('am') . '@example.test', 'password' => bcrypt('x'), 'role' => $role, 'permissions' => $perms, 'is_active' => true]);
    }

    public function test_the_menu_holds_only_what_the_user_may_open(): void
    {
        $menu = AdminNav::menu($this->user(['sheet_shifts.view', 'guests.view']));

        $this->assertSame(['Client Sheet', 'CRM'], array_keys($menu));
        $this->assertSame(['Shift Close'], array_column($menu['Client Sheet'], 'label'));
        $this->assertSame(['Guests'], array_column($menu['CRM'], 'label'));
    }

    public function test_a_super_admin_gets_every_group_in_order_with_the_super_only_pages(): void
    {
        $menu = AdminNav::menu($this->user([], 'super_admin'));

        $this->assertSame(['Rooms', 'Reservations', 'Client Sheet', 'Report and Analytics', 'CRM', 'Content', 'Inventory', 'Engineering', 'System'], array_keys($menu));
        $this->assertSame(['Work list', 'Machines', 'Needs details', 'Engineering setup'], array_column($menu['Engineering'], 'label'));
        $this->assertContains('Staffs', array_column($menu['System'], 'label'));
        $this->assertContains('Amount Changes', array_column($menu['Reservations'], 'label'));
    }

    private function sheetShifts(User $u): string
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id])->get(route('admin.sheet-shifts.index'))->assertOk()->getContent();
    }

    public function test_staff_get_the_search_box_and_every_group_open(): void
    {
        $html = $this->sheetShifts($this->user(['sheet_shifts.view', 'guests.view']));

        $this->assertStringContainsString('id="amSearch"', $html);
        $this->assertStringContainsString('id="amNav" aria-label="Menu" data-default="open"', $html);
        $this->assertStringContainsString('<div class="am-group open here" data-group="Client Sheet">', $html);
        $this->assertStringContainsString('<div class="am-group open" data-group="CRM">', $html);
        $this->assertStringNotContainsString('data-group="System"', $html);
    }

    public function test_a_super_admin_gets_only_the_current_group_open(): void
    {
        $html = $this->sheetShifts($this->user([], 'super_admin'));

        $this->assertStringContainsString('id="amNav" aria-label="Menu" data-default="closed"', $html);
        $this->assertStringContainsString('<div class="am-group open here" data-group="Client Sheet">', $html);
        $this->assertStringContainsString('<div class="am-group" data-group="CRM">', $html);
        $this->assertStringContainsString('<div class="am-group" data-group="System">', $html);
    }
}
