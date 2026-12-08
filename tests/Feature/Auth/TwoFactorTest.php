<?php

namespace Tests\Feature\Auth;

use App\Models\ActivityLog;
use App\Models\Setting;
use App\Models\User;
use App\Services\TwoFactor;
use App\Support\Totp;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Two-factor sign-in with an authenticator app (App\Services\TwoFactor, AdminAuth gate, TwoFactorController). */
class TwoFactorTest extends TestCase
{
    use DatabaseTransactions;

    private const SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    protected function setUp(): void
    {
        parent::setUp();
        Setting::set('two_factor_enabled', '1');
        Setting::set('two_factor_remember_days', '15');
        Setting::set('recaptcha_enabled', '0');
        Cache::flush();
    }

    private function user(bool $withApp = true, string $role = 'super_admin'): User
    {
        $user = User::create([
            'name' => 'Tf ' . uniqid(), 'email' => uniqid('tf') . '@example.test',
            'password' => bcrypt('secret-pass1'), 'role' => $role, 'permissions' => ['dashboard.view'], 'is_active' => true,
        ]);
        if ($withApp) {
            $user->forceFill(['two_factor_secret' => self::SECRET, 'two_factor_confirmed_at' => now(), 'two_factor_device_key' => 'key-' . uniqid()])->save();
            $user->forceFill(['two_factor_recovery_codes' => [hash('sha256', 'abcde-12345')]])->save();
        }
        return $user->fresh();
    }

    private function login(User $user, bool $remember = false)
    {
        return $this->post(route('admin.login.post'), ['email' => $user->email, 'password' => 'secret-pass1', 'remember' => $remember ? '1' : null]);
    }

    private function code(int $offset = 0): string
    {
        return Totp::code(self::SECRET, Totp::step() + $offset);
    }

    public function test_off_means_no_gate(): void
    {
        Setting::set('two_factor_enabled', '0');
        Cache::flush();
        $user = $this->user(false);
        $this->login($user)->assertRedirect($user->homeUrl());
        $this->get(route('admin.dashboard'))->assertOk();
    }

    public function test_login_goes_to_challenge_and_admin_is_closed_until_the_code(): void
    {
        $user = $this->user();
        $this->login($user)->assertRedirect(route('admin.two-factor.challenge'));
        $this->assertAuthenticatedAs($user);
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.two-factor.challenge'));
        $this->getJson(route('admin.dashboard'))->assertStatus(401);
        $this->get(route('admin.two-factor.challenge'))->assertOk()->assertSee('Enter the code from your app')->assertSee('Remember this device for 15 days');

        $this->post(route('admin.two-factor.verify'), ['code' => $this->code()])->assertRedirect(route('admin.dashboard'));
        $this->get(route('admin.dashboard'))->assertOk();
        $this->assertTrue(ActivityLog::where('user_id', $user->id)->where('action', 'two_factor')->where('event', 'passed')->exists());
    }

    public function test_user_without_app_is_sent_to_setup_and_can_set_it_up(): void
    {
        $user = $this->user(false, 'staff');
        $this->login($user)->assertRedirect(route('admin.two-factor.setup'));
        $this->get(route('admin.two-factor.challenge'))->assertRedirect(route('admin.two-factor.setup'));
        $this->get(route('admin.two-factor.setup'))->assertOk()->assertSee('Scan this code')->assertSee('<svg', false);

        $secret = session(TwoFactor::SETUP_SECRET);
        $this->post(route('admin.two-factor.confirm'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post(route('admin.two-factor.confirm'), ['code' => Totp::code($secret, Totp::step())])->assertRedirect(route('admin.two-factor.codes'));

        $user->refresh();
        $this->assertTrue($user->hasTwoFactor());
        $this->assertSame($secret, $user->two_factor_secret);
        $this->assertCount(8, $user->two_factor_recovery_codes);

        $page = $this->get(route('admin.two-factor.codes'))->assertOk()->assertSee('Save your recovery codes');
        $this->assertMatchesRegularExpression('/[a-z0-9]{5}-[a-z0-9]{5}/', $page->getContent());
        $this->get(route('admin.two-factor.codes'))->assertRedirect(); // shown once
        $this->get(route('admin.dashboard'))->assertOk();
        $this->assertTrue(ActivityLog::where('user_id', $user->id)->where('event', 'setup')->exists());
    }

    public function test_secret_is_stored_encrypted_and_kept_out_of_history(): void
    {
        $user = $this->user();
        $raw = \DB::table('users')->where('id', $user->id)->value('two_factor_secret');
        $this->assertNotSame(self::SECRET, $raw);
        $this->assertStringNotContainsString('abcde-12345', (string) \DB::table('users')->where('id', $user->id)->value('two_factor_recovery_codes'));
        $this->assertContains('two_factor_secret', $user->historyHidden);
        $this->assertArrayNotHasKey('two_factor_secret', $user->toArray());
    }

    public function test_code_cannot_be_reused(): void
    {
        $user = $this->user();
        $code = $this->code();
        $this->login($user);
        $this->post(route('admin.two-factor.verify'), ['code' => $code])->assertRedirect(route('admin.dashboard'));
        $this->post(route('admin.logout'));

        $this->login($user);
        $this->post(route('admin.two-factor.verify'), ['code' => $code])->assertSessionHasErrors('code');
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.two-factor.challenge'));
    }

    public function test_five_wrong_codes_sign_the_user_out(): void
    {
        $user = $this->user();
        $this->login($user);
        for ($i = 1; $i <= 4; $i++) {
            $this->post(route('admin.two-factor.verify'), ['code' => '000000'])->assertSessionHasErrors('code');
        }
        $this->post(route('admin.two-factor.verify'), ['code' => '000000'])->assertRedirect(route('admin.login'));
        $this->assertGuest();
        $this->assertSame(5, ActivityLog::where('user_id', $user->id)->where('event', 'failed')->count());
        $this->assertTrue(ActivityLog::where('user_id', $user->id)->where('event', 'locked')->exists());
    }

    public function test_recovery_code_works_once(): void
    {
        $user = $this->user();
        $this->login($user);
        $this->post(route('admin.two-factor.recovery'), ['recovery_code' => 'ABCDE 12345'])->assertRedirect(route('admin.dashboard'));
        $this->assertSame(0, app(TwoFactor::class)->recoveryCodesLeft($user->fresh()));
        $this->post(route('admin.logout'));

        $this->login($user);
        $this->post(route('admin.two-factor.recovery'), ['recovery_code' => 'abcde-12345'])->assertSessionHasErrors('recovery_code');
    }

    public function test_remembered_device_skips_the_code(): void
    {
        $user = $this->user();
        $this->login($user);
        $response = $this->post(route('admin.two-factor.verify'), ['code' => $this->code(), 'remember_device' => '1']);
        $cookie = $response->getCookie(TwoFactor::COOKIE, false);
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertEqualsWithDelta(now()->addDays(15)->timestamp, $cookie->getExpiresTime(), 5);
        $this->assertTrue(ActivityLog::where('user_id', $user->id)->where('event', 'device')->exists());
        $value = $cookie->getValue();
        $this->post(route('admin.logout'));
        $this->flushSession();

        $this->withUnencryptedCookie(TwoFactor::COOKIE, $value);
        $this->login($user)->assertRedirect($user->homeUrl());
        $this->get(route('admin.dashboard'))->assertOk();
    }

    public function test_device_cookie_dies_on_password_change_and_forget(): void
    {
        $user = $this->user();
        $twoFactor = app(TwoFactor::class);
        $value = $twoFactor->deviceCookie(request(), $user)->getValue();
        $request = fn (string $v) => tap(\Illuminate\Http\Request::create('/'), fn ($r) => $r->cookies->set(TwoFactor::COOKIE, $v));

        $this->assertTrue($twoFactor->deviceRemembered($request($value), $user));
        $this->assertFalse($twoFactor->deviceRemembered($request($value), $this->user()), 'another user');

        $user->forceFill(['password' => bcrypt('new-pass-22')])->save();
        $this->assertFalse($twoFactor->deviceRemembered($request($value), $user->fresh()));

        $value = $twoFactor->deviceCookie(request(), $user->fresh())->getValue();
        $this->assertTrue($twoFactor->deviceRemembered($request($value), $user->fresh()));
        $twoFactor->forgetDevices($user->fresh());
        $this->assertFalse($twoFactor->deviceRemembered($request($value), $user->fresh()));

        $value = $twoFactor->deviceCookie(request(), $user->fresh())->getValue();
        Setting::set('two_factor_remember_days', '0');
        Cache::flush();
        $this->assertFalse($twoFactor->deviceRemembered($request($value), $user->fresh()), 'remembering switched off');
    }

    public function test_remember_me_is_given_only_after_the_code(): void
    {
        $user = $this->user();
        $response = $this->login($user, true);
        $this->assertNull($response->getCookie(Auth::guard()->getRecallerName(), false));
        $response = $this->post(route('admin.two-factor.verify'), ['code' => $this->code()]);
        $this->assertNotNull($response->getCookie(Auth::guard()->getRecallerName(), false));
    }

    public function test_remember_me_session_is_gated(): void
    {
        // A session that came back through the "Remember me" cookie never saw the login form.
        $user = $this->user();
        $this->actingAs($user)->get(route('admin.dashboard'))->assertRedirect(route('admin.two-factor.challenge'));
    }

    public function test_signed_in_session_is_gated_when_switched_on(): void
    {
        Setting::set('two_factor_enabled', '0');
        Cache::flush();
        $user = $this->user(false);
        $this->actingAs($user)->get(route('admin.dashboard'))->assertOk();

        Setting::set('two_factor_enabled', '1');
        Cache::flush();
        $this->get(route('admin.dashboard'))->assertRedirect(route('admin.two-factor.setup'));
    }

    public function test_pages_need_a_signed_in_admin(): void
    {
        $this->get(route('admin.two-factor.challenge'))->assertRedirect(route('admin.login'));
        $this->post(route('admin.two-factor.verify'), ['code' => '123456'])->assertRedirect(route('admin.login'));
        $this->get(route('admin.two-factor.setup'))->assertRedirect(route('admin.login'));
    }

    public function test_passed_session_is_sent_on_from_the_challenge(): void
    {
        $user = $this->user();
        $this->login($user);
        $this->post(route('admin.two-factor.verify'), ['code' => $this->code()]);
        $this->get(route('admin.two-factor.challenge'))->assertRedirect($user->homeUrl());
    }
}
