<?php

namespace Tests\Feature\Auth;

use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\TwoFactor;
use App\Services\UsernameLogin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Staffs page, approvals page and My Account for username accounts. */
class UsernameStaffAdminTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::set('two_factor_enabled', '0');
        Cache::flush();
    }

    private function boss(): User
    {
        return User::create([
            'name' => 'Boss ' . uniqid(), 'email' => uniqid('boss') . '@example.test', 'password' => bcrypt('secret-pass1'),
            'role' => 'super_admin', 'is_active' => true,
        ]);
    }

    private function staffUser(array $extra = []): User
    {
        $user = User::create($extra + [
            'name' => 'Su ' . uniqid(), 'username' => 'su' . substr(uniqid(), -8), 'login_type' => 'username',
            'password' => bcrypt('secret-pass1'), 'role' => 'staff', 'permissions' => ['dashboard.view'], 'is_active' => true,
        ]);
        app(UsernameLogin::class)->setNewCode($user);
        return $user->fresh();
    }

    private function asBoss(?User $boss = null)
    {
        $boss ??= $this->boss();
        return $this->actingAs($boss)->withSession([TwoFactor::SESSION => $boss->id]);
    }

    private function payload(array $extra = []): array
    {
        return $extra + [
            'name' => 'Rita K', 'login_type' => 'username', 'username' => 'Rita.K' . substr(uniqid(), -4), 'role' => 'staff',
            'password' => 'Secret123x', 'password_confirmation' => 'Secret123x', 'is_active' => '1',
        ];
    }

    public function test_super_admin_creates_a_username_account_without_email_and_a_code_is_generated(): void
    {
        $data = $this->payload();
        $this->asBoss()->post(route('admin.staff.store'), $data)->assertSessionHasNoErrors();

        $user = User::where('username', strtolower($data['username']))->firstOrFail();
        $this->assertSame('username', $user->login_type);
        $this->assertNull($user->email);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $user->login_code);
        $this->assertNotNull($user->login_code_set_at);
        $this->assertTrue(ActivityLog::where('event', 'code_created')->where('subject_id', $user->id)->exists());
        $this->assertDoesNotMatchRegularExpression('/' . $user->login_code . '/', ActivityLog::where('subject_id', $user->id)->get()->toJson());
    }

    public function test_username_rules(): void
    {
        $boss = $this->boss();
        $this->asBoss($boss)->post(route('admin.staff.store'), $this->payload(['username' => 'ab']))->assertSessionHasErrors('username');
        $this->asBoss($boss)->post(route('admin.staff.store'), $this->payload(['username' => 'has space']))->assertSessionHasErrors('username');
        $this->asBoss($boss)->post(route('admin.staff.store'), $this->payload(['username' => '']))->assertSessionHasErrors('username');

        $existing = $this->staffUser(['username' => 'taken.name']);
        $this->asBoss($boss)->post(route('admin.staff.store'), $this->payload(['username' => 'TAKEN.NAME']))->assertSessionHasErrors('username');
    }

    public function test_super_admin_cannot_be_a_username_account_and_email_accounts_still_need_an_email(): void
    {
        $boss = $this->boss();
        $this->asBoss($boss)->post(route('admin.staff.store'), $this->payload(['role' => 'super_admin']))->assertSessionHasErrors('login_type');

        $this->asBoss($boss)->post(route('admin.staff.store'), $this->payload(['login_type' => 'email', 'username' => null, 'email' => null]))->assertSessionHasErrors('email');
        $this->asBoss($boss)->post(route('admin.staff.store'), $this->payload(['login_type' => 'email', 'username' => null, 'email' => uniqid('e') . '@example.test']))->assertSessionHasNoErrors();
    }

    public function test_show_and_regenerate_code_are_super_admin_only_and_logged(): void
    {
        $boss = $this->boss();
        $user = $this->staffUser();
        $old = $user->login_code;

        $this->asBoss($boss)->postJson(route('admin.staff.login-code.show', $user))->assertOk()->assertJson(['code' => $old]);
        $this->assertTrue(ActivityLog::where('event', 'code_shown')->where('subject_id', $user->id)->where('user_id', $boss->id)->exists());

        $this->asBoss($boss)->post(route('admin.staff.login-code.regenerate', $user))->assertRedirect();
        $this->assertTrue(ActivityLog::where('event', 'code_regenerated')->where('subject_id', $user->id)->exists());
        $new = $user->fresh()->login_code;
        $this->assertMatchesRegularExpression('/^\d{6}$/', $new);
        if ($old !== $new) {
            $this->assertSame('wrong', app(UsernameLogin::class)->verifyCode($user->fresh(), $old), 'the old code stops working');
        }
        $this->assertSame('ok', app(UsernameLogin::class)->verifyCode($user->fresh(), $new));

        // Staff, even with every permission, cannot reach any of it.
        $other = $this->staffUser(['permissions' => ['dashboard.view', 'dashboard.history']]);
        $this->actingAs($other)->withSession([UsernameLogin::SESSION_CODE => $other->id, UsernameLogin::SESSION_DEVICE => UserDevice::create([
            'user_id' => $other->id, 'device_hash' => UserDevice::hashOf(str_repeat('a', 40)), 'status' => 'approved',
        ])->id]);
        $this->postJson(route('admin.staff.login-code.show', $user))->assertForbidden();
        $this->post(route('admin.staff.login-code.regenerate', $user))->assertForbidden();
        $this->get(route('admin.device-approvals.index'))->assertForbidden();
        $this->post(route('admin.staff.unblock', $user))->assertForbidden();
    }

    public function test_switching_the_type_resets_the_other_factor(): void
    {
        $boss = $this->boss();
        $user = $this->staffUser();
        UserDevice::create(['user_id' => $user->id, 'device_hash' => UserDevice::hashOf(str_repeat('b', 40)), 'status' => 'approved']);

        $this->asBoss($boss)->put(route('admin.staff.update', $user), [
            'name' => $user->name, 'login_type' => 'email', 'email' => uniqid('sw') . '@example.test', 'role' => 'staff', 'is_active' => '1', 'permissions' => ['dashboard.view'],
        ])->assertSessionHasNoErrors();
        $user->refresh();
        $this->assertSame('email', $user->login_type);
        $this->assertNull($user->username);
        $this->assertNull($user->login_code);
        $this->assertSame(0, $user->devices()->count());

        $this->asBoss($boss)->put(route('admin.staff.update', $user), [
            'name' => $user->name, 'login_type' => 'username', 'username' => 'switched.' . substr(uniqid(), -5), 'role' => 'staff', 'is_active' => '1', 'permissions' => ['dashboard.view'],
        ])->assertSessionHasNoErrors();
        $user->refresh();
        $this->assertSame('username', $user->login_type);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $user->login_code);
        $this->assertFalse($user->hasTwoFactor());
    }

    public function test_unblock_and_revoke_devices(): void
    {
        $boss = $this->boss();
        $user = $this->staffUser(['blocked_at' => now(), 'blocked_reason' => 'x']);
        $a = UserDevice::create(['user_id' => $user->id, 'device_hash' => UserDevice::hashOf(str_repeat('c', 40)), 'status' => 'approved']);
        $b = UserDevice::create(['user_id' => $user->id, 'device_hash' => UserDevice::hashOf(str_repeat('d', 40)), 'status' => 'approved']);
        $foreign = UserDevice::create(['user_id' => $this->staffUser()->id, 'device_hash' => UserDevice::hashOf(str_repeat('e', 40)), 'status' => 'approved']);

        $this->asBoss($boss)->post(route('admin.staff.unblock', $user))->assertRedirect();
        $this->assertFalse($user->fresh()->isBlocked());

        $this->asBoss($boss)->post(route('admin.staff.devices.revoke', [$user, $a]))->assertRedirect();
        $this->assertSame('revoked', $a->fresh()->status);
        $this->asBoss($boss)->post(route('admin.staff.devices.revoke', [$user, $foreign]))->assertNotFound();
        $this->asBoss($boss)->post(route('admin.staff.devices.revoke-all', $user))->assertRedirect();
        $this->assertSame('revoked', $b->fresh()->status);
        $this->assertSame('approved', $foreign->fresh()->status);
        $this->assertTrue(ActivityLog::where('event', 'revoked_all')->where('subject_id', $user->id)->exists());
    }

    public function test_pages_render_for_accounts_without_an_email(): void
    {
        $boss = $this->boss();
        $user = $this->staffUser();
        $waiting = UserDevice::create([
            'user_id' => $user->id, 'device_hash' => UserDevice::hashOf(str_repeat('f', 40)), 'status' => 'pending',
            'requested_at' => now(), 'expires_at' => now()->addMinutes(20), 'last_ip' => '10.0.0.5',
            'info' => ['ip' => '10.0.0.5', 'browser' => 'Chrome 120', 'os' => 'Windows 10/11', 'kind' => 'Computer', 'user_agent' => 'UA', 'client' => ['timezone' => 'Africa/Lubumbashi', 'screen' => '1920x1080']],
        ]);

        $this->asBoss($boss)->get(route('admin.staff.index'))->assertOk()->assertSee($user->username);
        $this->asBoss($boss)->get(route('admin.staff.edit', $user))->assertOk()->assertSee('Show code')->assertDontSee($user->login_code);
        $this->asBoss($boss)->get(route('admin.staff.create'))->assertOk()->assertSee('Sign in with');
        $this->asBoss($boss)->get(route('admin.device-approvals.index'))->assertOk()->assertSee($user->name)->assertSee('&#64;' . $user->username, false)->assertDontSee('{{', false)->assertSee('Public IP')->assertSee('hidden by the browser');
        $this->asBoss($boss)->getJson(route('admin.device-approvals.count'))->assertOk()->assertJson(['count' => UsernameLogin::waitingCount()]);
        $this->asBoss($boss)->get(route('admin.dashboard'))->assertOk()->assertSee('Device approvals');

        $device = UserDevice::create(['user_id' => $user->id, 'device_hash' => UserDevice::hashOf(str_repeat('g', 40)), 'status' => 'approved']);
        $this->actingAs($user)->withSession([UsernameLogin::SESSION_CODE => $user->id, UsernameLogin::SESSION_DEVICE => $device->id]);
        $this->get(route('admin.profile.edit'))->assertOk()->assertSee('Your 6-digit code')->assertSee($user->username);
        $this->put(route('admin.profile.update'), ['name' => 'New Name', 'email' => '', 'phone' => '', 'job_title' => ''])->assertSessionHasNoErrors();
        $this->assertNull($user->fresh()->email);
    }

    public function test_approving_and_rejecting_are_logged_and_cannot_be_repeated(): void
    {
        $boss = $this->boss();
        $user = $this->staffUser();
        $device = UserDevice::create([
            'user_id' => $user->id, 'device_hash' => UserDevice::hashOf(str_repeat('h', 40)), 'status' => 'pending',
            'requested_at' => now(), 'expires_at' => now()->addMinutes(20), 'info' => ['browser' => 'Edge 120', 'os' => 'Windows 10/11'],
        ]);

        $this->asBoss($boss)->post(route('admin.device-approvals.approve', $device), ['label' => 'Reception'])->assertRedirect();
        $this->assertTrue(ActivityLog::where('event', 'approved')->where('action', 'device_access')->where('subject_id', $user->id)->exists());
        $this->asBoss($boss)->post(route('admin.device-approvals.reject', $device))->assertStatus(422);
        $this->assertFalse($user->fresh()->isBlocked());
    }
}
