<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Services\TwoFactor;
use App\Support\AdminNav;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class SectionTopNavTest extends TestCase
{
    use DatabaseTransactions;

    private function superAdmin(): User
    {
        return $this->user('super_admin');
    }

    private function user(string $role, array $perms = []): User
    {
        return User::create(['name' => 'U ' . uniqid(), 'email' => uniqid('nav') . '@example.test', 'password' => bcrypt('x'), 'role' => $role, 'permissions' => $perms, 'is_active' => true]);
    }

    private function act(User $u)
    {
        return $this->actingAs($u)->withSession([TwoFactor::SESSION => $u->id]);
    }

    public function test_pages_of_a_section_show_the_sections_links_in_the_top_bar(): void
    {
        $u = $this->superAdmin();
        // Leads page: CRM links, the current one marked
        $html = $this->act($u)->get(route('admin.leads.index'))->assertOk()
            ->assertSee('class="tn-nav"', false)->assertSee('aria-label="CRM"', false)
            ->assertSee('Documents')->getContent();
        $this->assertMatchesRegularExpression('/<a href="[^"]*admin\/leads[^"]*" class="on"\s+aria-current="page"/', $html);

        foreach (['admin.rooms.index', 'admin.invoices.index', 'admin.blog.index', 'admin.settings.index', 'admin.analytics.index'] as $route) {
            $this->act($u)->get(route($route))->assertOk()->assertSee('class="tn-nav"', false);
        }
    }

    public function test_dashboard_has_no_section_bar_and_links_follow_permissions(): void
    {
        $u = $this->superAdmin();
        $this->act($u)->get(route('admin.dashboard'))->assertOk()->assertDontSee('class="tn-nav"', false);

        $staff = $this->user('staff', ['leads.view']);
        $this->actingAs($staff);
        $this->get(route('admin.leads.index'));
        $this->assertNull(AdminNav::current($staff), 'one allowed page = no bar');

        $staff->permissions = ['leads.view', 'guests.view'];
        $staff->save();
        $this->get(route('admin.leads.index'));
        $nav = AdminNav::current($staff->fresh());
        $this->assertSame('CRM', $nav['section']);
        $this->assertCount(2, $nav['links']);
    }
}
