<?php

namespace Tests\Feature\Auth;

use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\UsernameLogin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Username staff accounts: password → 6-digit code → approved device (App\Services\UsernameLogin, LoginCodeController, AdminAuth). */
class UsernameLoginTest extends TestCase
{
    use DatabaseTransactions;

    private const TOKEN = 'AbCdEfGhIjKlMnOpQrStUvWxYz0123456789abcd'; // 40 chars

    protected function setUp(): void
    {
        parent::setUp();
        Setting::set('two_factor_enabled', '0');
        Setting::set('recaptcha_enabled', '0');
        Cache::flush();
    }

    private function staff(array $extra = []): User
    {
        $user = User::create($extra + [
            'name' => 'Ul ' . uniqid(), 'username' => 'ul' . substr(uniqid(), -8), 'login_type' => 'username', 'email' => null,
            'password' => bcrypt('secret-pass1'), 'role' => 'staff', 'permissions' => ['dashboard.view'], 'is_active' => true,
        ]);
        app(UsernameLogin::class)->setNewCode($user);
        return $user->fresh();
    }

    private function admin(): User
    {
        return User::create([
            'name' => 'Boss ' . uniqid(), 'email' => uniqid('boss') . '@example.test', 'password' => bcrypt('secret-pass1'),
            'role' => 'super_admin', 'is_active' => true,
        ]);
    }

    private function approvedDevice(User $user, string $token = self::TOKEN): UserDevice
    {
        return UserDevice::create([
            'user_id' => $user->id, 'device_hash' => UserDevice::hashOf($token), 'status' => 'approved',
            'requested_at' => now(), 'decided_at' => now(), 'last_seen_at' => now(), 'info' => ['browser' => 'Chrome 120', 'os' => 'Windows 10/11'],
        ]);
    }

    private function login(string $identity, string $password = 'secret-pass1')
    {
        return $this->post(route('admin.login.post'), ['login' => $identity, 'password' => $password]);
    }

    /** The plain value of the device cookie a response sets (cookies are encrypted on the way out). */
    private function deviceCookieValue($response): string
    {
        $cookie = $response->getCookie(UsernameLogin::COOKIE, false);
        $this->assertNotNull($cookie, 'device cookie was not set');
        return \Illuminate\Cookie\CookieValuePrefix::remove(app('encrypter')->decrypt($cookie->getValue(), false));
    }

    public function test_username_and_password_lead_to_the_code_page_and_admin_stays_closed(): void
    {
        $user = $this->staff();
        $this->login($user->username)->assertRedirect(route('admin.login-code.show'));
        $this->assertAuthenticatedAs($user);
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login-code.show'));
        $this->getJson(route('admin.dashboard'))->assertStatus(401)->assertJsonPath('redirect', route('admin.login-code.show'));
        $this->get(route('admin.login-code.show'))->assertOk()->assertSee('Enter your 6-digit code');
    }

    public function test_username_is_not_case_sensitive(): void
    {
        $user = $this->staff(['username' => 'rita.k']);
        $this->login('RITA.K')->assertRedirect(route('admin.login-code.show'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_username_account_cannot_sign_in_by_its_contact_email_and_email_account_not_by_username(): void
    {
        $user = $this->staff(['email' => uniqid('contact') . '@example.test']);
        $this->login($user->email)->assertSessionHasErrors('email');
        $this->assertGuest();

        $boss = $this->admin();
        $boss->forceFill(['username' => 'bossname'])->save();
        $this->login('bossname')->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_wrong_code_is_refused_right_code_with_unknown_device_waits_for_approval(): void
    {
        $user = $this->staff();
        $this->login($user->username);
        $this->post(route('admin.login-code.verify'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertTrue(ActivityLog::where('user_id', $user->id)->where('action', 'device_access')->where('event', 'code_failed')->exists());

        $response = $this->post(route('admin.login-code.verify'), [
            'code' => $user->login_code, 'client' => ['timezone' => 'Africa/Lubumbashi', 'screen' => '1920x1080', 'local_ips' => 'abc.local,192.168.1.20', 'evil' => '<script>'],
        ]);
        $response->assertRedirect(route('admin.login-code.wait'));
        $token = $this->deviceCookieValue($response);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{40}$/', $token);
        $this->assertTrue($response->getCookie(UsernameLogin::COOKIE, false)->isHttpOnly());

        $device = UserDevice::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('pending', $device->status);
        $this->assertSame(UserDevice::hashOf($token), $device->device_hash);
        $this->assertSame('Africa/Lubumbashi', $device->info['client']['timezone']);
        $this->assertSame(['abc.local', '192.168.1.20'], $device->info['client']['local_ips']);
        $this->assertArrayNotHasKey('evil', $device->info['client']);
        $this->assertTrue($device->expires_at->isFuture());

        $this->withCookie(UsernameLogin::COOKIE, $token); // a browser sends its cookie back
        $this->get(route('admin.login-code.wait'))->assertOk()->assertSee('Please wait, your login is being approved');
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login-code.wait'));
        $this->withCredentials()->getJson(route('admin.login-code.status'))->assertOk()->assertJsonPath('state', 'pending');
    }

    public function test_after_the_super_admin_approves_the_waiting_page_moves_on_to_the_home_page(): void
    {
        $user = $this->staff();
        $boss = $this->admin();
        $this->login($user->username);
        $response = $this->post(route('admin.login-code.verify'), ['code' => $user->login_code]);
        $token = $this->deviceCookieValue($response);
        $device = UserDevice::where('user_id', $user->id)->firstOrFail();

        $this->actingAs($boss)->withSession([\App\Services\TwoFactor::SESSION => $boss->id])
            ->post(route('admin.device-approvals.approve', $device), ['label' => 'Front desk PC 2'])->assertRedirect();
        $this->assertSame('approved', $device->fresh()->status);
        $this->assertSame('Front desk PC 2', $device->fresh()->label);

        // The staff member's own browser polls.
        $this->flushSession();
        auth()->logout();
        $this->actingAs($user)->withSession([UsernameLogin::SESSION_CODE => $user->id])->withCookie(UsernameLogin::COOKIE, $token);
        $this->withCredentials()->getJson(route('admin.login-code.status'))->assertOk()->assertJsonPath('state', 'approved')->assertJsonPath('redirect', $user->homeUrl());
        $this->get(route('admin.dashboard'))->assertOk();
        $this->assertTrue(ActivityLog::where('event', 'passed')->where('action', 'device_access')->where('subject_id', $user->id)->exists());
    }

    public function test_an_approved_device_goes_straight_in_after_the_code_and_a_second_device_needs_approval(): void
    {
        $user = $this->staff();
        $this->approvedDevice($user);

        $this->login($user->username);
        $this->withCookie(UsernameLogin::COOKIE, self::TOKEN)
            ->post(route('admin.login-code.verify'), ['code' => $user->login_code])->assertRedirect($user->homeUrl());
        $this->get(route('admin.dashboard'))->assertOk();

        // Another browser of the same person: no cookie.
        $this->post(route('admin.logout'));
        $this->flushSession();
        $this->defaultCookies = [];
        $this->login($user->username);
        $this->post(route('admin.login-code.verify'), ['code' => $user->login_code])->assertRedirect(route('admin.login-code.wait'));
        $this->assertSame(2, UserDevice::where('user_id', $user->id)->count());
    }

    public function test_the_same_browser_cookie_does_not_carry_approval_to_another_user(): void
    {
        $first = $this->staff();
        $second = $this->staff();
        $this->approvedDevice($first);

        $this->login($second->username);
        $this->withCookie(UsernameLogin::COOKIE, self::TOKEN)
            ->post(route('admin.login-code.verify'), ['code' => $second->login_code])->assertRedirect(route('admin.login-code.wait'));
        $this->assertSame('pending', UserDevice::where('user_id', $second->id)->firstOrFail()->status);
    }

    public function test_five_wrong_codes_sign_the_user_out_and_ten_lock_the_account(): void
    {
        $user = $this->staff();
        $this->login($user->username);
        for ($i = 0; $i < 4; $i++) {
            $this->post(route('admin.login-code.verify'), ['code' => '111111'])->assertSessionHasErrors('code');
        }
        $this->post(route('admin.login-code.verify'), ['code' => '111111'])->assertRedirect(route('admin.login'));
        $this->assertGuest();

        // Ten wrong codes for the account within 15 minutes lock the code step, even for the right code.
        Cache::put('username_login.fails.' . $user->id, UsernameLogin::THROTTLE_FAILS, now()->addMinutes(15));
        $this->login($user->username);
        $this->post(route('admin.login-code.verify'), ['code' => $user->login_code])->assertRedirect(route('admin.login'));
        $this->assertGuest();
        $this->assertTrue(ActivityLog::where('event', 'code_locked')->where('subject_id', $user->id)->exists());
    }

    public function test_rejecting_blocks_the_username_until_a_super_admin_unblocks(): void
    {
        $user = $this->staff();
        $boss = $this->admin();
        $this->login($user->username);
        $this->post(route('admin.login-code.verify'), ['code' => $user->login_code]);
        $device = UserDevice::where('user_id', $user->id)->firstOrFail();

        $this->actingAs($boss)->withSession([\App\Services\TwoFactor::SESSION => $boss->id])
            ->post(route('admin.device-approvals.reject', $device), ['note' => 'Unknown computer'])->assertRedirect();
        $user->refresh();
        $this->assertTrue($user->isBlocked());
        $this->assertSame('rejected', $device->fresh()->status);

        auth()->logout();
        $this->flushSession();
        $this->login($user->username)->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertStringContainsString('blocked', session('errors')->first('email'));

        $this->actingAs($boss)->withSession([\App\Services\TwoFactor::SESSION => $boss->id])
            ->post(route('admin.staff.unblock', $user))->assertRedirect();
        $this->assertFalse($user->fresh()->isBlocked());
        $this->assertTrue(ActivityLog::where('event', 'unblocked')->where('subject_id', $user->id)->exists());
    }

    public function test_revoking_a_device_ends_an_open_session_and_asks_for_the_code_again(): void
    {
        $user = $this->staff();
        $device = $this->approvedDevice($user);
        $this->actingAs($user)->withSession([UsernameLogin::SESSION_CODE => $user->id, UsernameLogin::SESSION_DEVICE => $device->id]);
        $this->get(route('admin.dashboard'))->assertOk();

        $device->update(['status' => 'revoked']);
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login-code.show'));
    }

    public function test_blocking_a_user_ends_an_open_session(): void
    {
        $user = $this->staff();
        $device = $this->approvedDevice($user);
        $this->actingAs($user)->withSession([UsernameLogin::SESSION_CODE => $user->id, UsernameLogin::SESSION_DEVICE => $device->id]);
        $user->forceFill(['blocked_at' => now()])->save();
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
    }

    public function test_pending_request_expires_and_can_be_asked_again(): void
    {
        $user = $this->staff();
        $this->login($user->username);
        $token = $this->deviceCookieValue($this->post(route('admin.login-code.verify'), ['code' => $user->login_code]));
        $device = UserDevice::where('user_id', $user->id)->firstOrFail();
        $device->update(['expires_at' => now()->subMinute()]);
        $this->withCookie(UsernameLogin::COOKIE, $token);

        $this->withCredentials()->getJson(route('admin.login-code.status'))->assertJsonPath('state', 'expired');
        $this->post(route('admin.login-code.retry'))->assertRedirect(route('admin.login-code.wait'));
        $device->refresh();
        $this->assertSame('pending', $device->status);
        $this->assertTrue($device->expires_at->isFuture());
        $this->assertSame(2, $device->requests);
    }

    public function test_email_accounts_and_two_factor_are_unchanged(): void
    {
        Setting::set('two_factor_enabled', '1');
        Cache::flush();
        $boss = $this->admin();
        $this->login($boss->email)->assertRedirect(route('admin.two-factor.setup'));

        // A username account is not asked for the authenticator even when it is on.
        $this->post(route('admin.logout'));
        $this->flushSession();
        $user = $this->staff();
        $this->login($user->username)->assertRedirect(route('admin.login-code.show'));
        $this->assertFalse(app(\App\Services\TwoFactor::class)->required($user));
    }

    public function test_code_is_encrypted_hidden_and_never_in_history(): void
    {
        $user = $this->staff();
        $raw = \DB::table('users')->where('id', $user->id)->value('login_code');
        $this->assertNotSame($user->login_code, $raw);
        $this->assertStringNotContainsString($user->login_code, json_encode($user->toArray()));
        $this->assertContains('login_code', $user->historyHidden);
        $this->assertDoesNotMatchRegularExpression('/' . $user->login_code . '/', ActivityLog::latest('id')->limit(20)->get()->toJson());
    }

    public function test_remember_me_is_not_given_to_username_accounts(): void
    {
        $user = $this->staff();
        $this->post(route('admin.login.post'), ['login' => $user->username, 'password' => 'secret-pass1', 'remember' => '1']);
        $this->assertNull($user->fresh()->remember_token);
    }
}
