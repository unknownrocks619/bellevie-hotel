<?php

namespace Tests\Feature\Auth;

use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\User;
use App\Services\TwoFactor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Settings → Security switch, My Account actions, Staffs reset and the artisan commands for two-factor sign-in. */
class TwoFactorSettingsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::set('two_factor_enabled', '1');
        Setting::set('two_factor_remember_days', '15');
        Cache::flush();
    }

    private function user(string $role = 'super_admin', bool $withApp = true, array $permissions = ['dashboard.view']): User
    {
        $user = User::create([
            'name' => 'Ts ' . uniqid(), 'email' => uniqid('ts') . '@example.test',
            'password' => bcrypt('secret-pass1'), 'role' => $role, 'permissions' => $permissions, 'is_active' => true,
        ]);
        if ($withApp) {
            $user->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now(), 'two_factor_device_key' => 'key-1',
                'two_factor_recovery_codes' => [hash('sha256', 'abcde-12345')]])->save();
        }
        return $user->fresh();
    }

    /** Signed in and past the two-factor check. */
    private function as(User $user): static
    {
        return $this->actingAs($user)->withSession([TwoFactor::SESSION => $user->id]);
    }

    public function test_security_tab_shows_and_saves_the_settings(): void
    {
        $admin = $this->user();
        $this->as($admin)->get(route('admin.settings.index'))->assertOk()
            ->assertSee('Two-factor sign-in')->assertSee('name="two_factor_remember_days"', false);

        $this->as($admin)->post(route('admin.settings.update'), ['two_factor_present' => '1', 'two_factor_remember_days' => '30'])->assertRedirect();
        $this->assertSame('0', Setting::get('two_factor_enabled'));
        $this->assertSame('30', Setting::get('two_factor_remember_days'));

        $this->as($admin)->post(route('admin.settings.update'), ['two_factor_present' => '1', 'two_factor_enabled' => '1', 'two_factor_remember_days' => '15'])->assertRedirect();
        $this->assertSame('1', Setting::get('two_factor_enabled'));

        $this->as($admin)->post(route('admin.settings.update'), ['two_factor_present' => '1', 'two_factor_enabled' => '1', 'two_factor_remember_days' => '400'])
            ->assertSessionHasErrors('two_factor_remember_days');
        $this->assertSame('15', Setting::get('two_factor_remember_days'));
    }

    public function test_settings_without_the_marker_leave_it_alone(): void
    {
        $this->as($this->user())->post(route('admin.settings.update'), ['site_name' => 'x'])->assertRedirect();
        $this->assertSame('1', Setting::get('two_factor_enabled'));
    }

    public function test_my_account_forget_devices_rotates_the_key(): void
    {
        $user = $this->user('staff');
        $this->as($user)->get(route('admin.profile.edit'))->assertOk()->assertSee('Forget remembered devices');
        $this->as($user)->post(route('admin.profile.two-factor.forget'))->assertRedirect();
        $this->assertNotSame('key-1', $user->fresh()->two_factor_device_key);
        $this->assertSame(1, ActivityLog::where('user_id', $user->id)->where('event', 'forget')->count());
    }

    public function test_my_account_new_recovery_codes_are_shown_once(): void
    {
        $user = $this->user('staff');
        $this->as($user)->post(route('admin.profile.two-factor.codes'))->assertRedirect(route('admin.two-factor.codes'));
        $this->get(route('admin.two-factor.codes'))->assertOk()->assertSee('Save your recovery codes');
        $this->assertNotContains(hash('sha256', 'abcde-12345'), $user->fresh()->two_factor_recovery_codes);
        $this->assertCount(8, $user->fresh()->two_factor_recovery_codes);
    }

    public function test_my_account_set_up_again_needs_the_password(): void
    {
        $user = $this->user('staff');
        $this->as($user)->post(route('admin.profile.two-factor.reset'), ['current_password' => 'wrong'])->assertSessionHasErrorsIn('twoFactor', 'current_password');
        $this->assertTrue($user->fresh()->hasTwoFactor());

        $this->as($user)->post(route('admin.profile.two-factor.reset'), ['current_password' => 'secret-pass1'])->assertRedirect(route('admin.two-factor.setup'));
        $this->assertFalse($user->fresh()->hasTwoFactor());
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.two-factor.setup'));
    }

    public function test_super_admin_resets_a_staff_members_two_factor(): void
    {
        $admin = $this->user();
        $staff = $this->user('staff');
        $this->as($admin)->get(route('admin.staff.edit', $staff))->assertOk()->assertSee('Reset two-factor');
        $this->as($admin)->post(route('admin.staff.two-factor-reset', $staff))->assertRedirect();
        $this->assertFalse($staff->fresh()->hasTwoFactor());
        $this->assertTrue(ActivityLog::where('user_id', $admin->id)->where('event', 'reset')->where('subject_id', $staff->id)->exists());
    }

    public function test_staff_cannot_reset_someone_else(): void
    {
        $staff = $this->user('staff');
        $other = $this->user('staff');
        $this->as($staff)->post(route('admin.staff.two-factor-reset', $other))->assertForbidden();
        $this->assertTrue($other->fresh()->hasTwoFactor());
    }

    public function test_history_never_shows_the_secret(): void
    {
        $user = $this->user('staff');
        $this->as($user)->post(route('admin.profile.two-factor.codes'));
        $this->as($user)->post(route('admin.profile.two-factor.forget'));
        foreach (ActivityLog::where('user_id', $user->id)->get() as $log) {
            $this->assertStringNotContainsString('JBSWY3DPEHPK3PXP', json_encode($log->toArray()));
            $this->assertStringNotContainsString('two_factor_secret', json_encode($log->changes));
        }
    }

    public function test_commands(): void
    {
        $user = $this->user('staff');
        $this->artisan('two-factor:reset', ['email' => $user->email])->assertSuccessful();
        $this->assertFalse($user->fresh()->hasTwoFactor());
        $this->artisan('two-factor:reset', ['email' => 'nobody@example.test'])->assertFailed();

        $this->artisan('two-factor:disable')->assertSuccessful();
        $this->assertSame('0', Setting::get('two_factor_enabled'));
    }
}
