<?php

namespace Tests\Feature\Contacts;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Copy block and screenshot blur (App\Support\Protect) for staff; super admins and staff with guests.copy_text are not affected. */
class CopyProtectionTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::set('admin_block_copy', '1');
        Setting::set('admin_blur_screenshots', '1');
        Cache::flush();
    }

    private function user(string $role, array $permissions = []): User
    {
        return User::create([
            'name' => 'Cp ' . uniqid(), 'email' => uniqid('cp') . '@example.test',
            'password' => bcrypt('password'), 'role' => $role, 'permissions' => $permissions, 'is_active' => true,
        ]);
    }

    public function test_staff_get_the_copy_block(): void
    {
        $this->actingAs($this->user('staff', ['leads.view']))->get(route('admin.leads.index'))->assertOk()
            ->assertSee('pg-nocopy', false)->assertSee('Printing admin pages is turned off', false);
    }

    /**
     * The tamper watch must start only once the page has loaded: while a long page is still arriving, the browser
     * appends text to text nodes it already started, which looks exactly like an in-place edit and made every long
     * staff page reload itself until it showed "This page was changed in the browser".
     */
    public function test_tamper_watch_starts_after_the_page_has_loaded(): void
    {
        $html = $this->actingAs($this->user('staff', ['leads.view']))->get(route('admin.leads.index'))->assertOk()->getContent();
        $script = substr($html, strpos($html, 'var watch = function () { new MutationObserver'));
        $this->assertStringContainsString("if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', watch); else watch();", $script);
        $this->assertSame(1, substr_count($html, 'new MutationObserver(function (list)'), 'the observer is only created inside watch()');
    }

    public function test_copy_permission_lifts_the_block(): void
    {
        $this->actingAs($this->user('staff', ['leads.view', 'guests.copy_text']))->get(route('admin.leads.index'))->assertOk()
            ->assertDontSee('pg-nocopy', false);
    }

    public function test_super_admin_is_never_blocked(): void
    {
        $this->actingAs($this->user('super_admin'))->get(route('admin.leads.index'))->assertOk()->assertDontSee('pg-nocopy', false);
    }

    public function test_setting_switches_it_off(): void
    {
        Setting::set('admin_block_copy', '0');
        Setting::set('admin_blur_screenshots', '0');
        Cache::flush();
        $this->actingAs($this->user('staff', ['leads.view']))->get(route('admin.leads.index'))->assertOk()->assertDontSee('pg-nocopy', false);
    }

    public function test_staff_get_the_screenshot_blur(): void
    {
        $this->actingAs($this->user('staff', ['leads.view']))->get(route('admin.leads.index'))->assertOk()
            ->assertSee('data-pg-shield', false);
        $this->actingAs($this->user('staff', ['leads.view', 'guests.copy_text']))->get(route('admin.leads.index'))->assertOk()
            ->assertDontSee('data-pg-shield', false);
        $this->actingAs($this->user('super_admin'))->get(route('admin.leads.index'))->assertOk()->assertDontSee('data-pg-shield', false);
    }

    public function test_blur_has_its_own_switch(): void
    {
        Setting::set('admin_block_copy', '0');
        Cache::flush();
        $this->actingAs($this->user('staff', ['leads.view']))->get(route('admin.leads.index'))->assertOk()
            ->assertSee('data-pg-shield', false)->assertDontSee('Printing admin pages is turned off', false);

        Setting::set('admin_blur_screenshots', '0');
        Cache::flush();
        $this->actingAs($this->user('staff', ['leads.view']))->get(route('admin.leads.index'))->assertOk()->assertDontSee('data-pg-shield', false);
    }
}
