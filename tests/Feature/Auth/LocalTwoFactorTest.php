<?php

namespace Tests\Feature\Auth;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** The admin sign-in asks for no two-factor code on a developer's own computer, and always does everywhere else. */
class LocalTwoFactorTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::set('two_factor_enabled', '1');
        Setting::set('recaptcha_enabled', '0');
        Cache::flush();
        $this->withoutMiddleware([\App\Http\Middleware\VerifyCsrfToken::class, \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class]);
    }

    private function user(): User
    {
        return User::create([
            'name' => 'Tf ' . uniqid(), 'email' => uniqid('tf') . '@example.test', 'login_type' => 'email',
            'password' => bcrypt('secret-pass1'), 'role' => 'super_admin', 'permissions' => [], 'is_active' => true,
        ]);
    }

    private function signIn(string $url, User $user, array $more = []): \Illuminate\Testing\TestResponse
    {
        return $this->post($url, ['login' => $user->email, 'password' => 'secret-pass1'] + $more);
    }

    public function test_on_a_developers_own_computer_the_password_is_enough_and_remember_me_still_works(): void
    {
        $this->app['env'] = 'local';
        $user = $this->user();

        $this->signIn('http://localhost/admin/login', $user, ['remember' => '1'])
            ->assertRedirect($user->homeUrl())
            ->assertCookie(Auth::guard()->getRecallerName());
        $this->assertAuthenticatedAs($user);
        $this->get('http://localhost/admin/profile')->assertOk();
        // nothing to do on the code pages
        $this->get('http://localhost/admin/two-factor/setup')->assertRedirect();
    }

    public function test_the_live_site_keeps_asking(): void
    {
        $this->app['env'] = 'production';
        $user = $this->user();

        $this->signIn('http://localhost/admin/login', $user)->assertRedirect(route('admin.two-factor.setup'));
        $this->get('http://localhost/admin/profile')->assertRedirect(route('admin.two-factor.setup'));
    }

    public function test_a_server_marked_local_by_mistake_still_asks_visitors(): void
    {
        $this->app['env'] = 'local';

        // somebody on another computer
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5']);
        $this->signIn('http://localhost/admin/login', $this->user())->assertRedirect('http://localhost/admin/two-factor/setup');
        $this->get('http://localhost/admin/profile')->assertRedirect('http://localhost/admin/two-factor/setup');
        Auth::logout();
        // the hotel's own address, reached through something on the same machine
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);
        $this->signIn('http://hotel.example.com/admin/login', $this->user())->assertRedirect('http://hotel.example.com/admin/two-factor/setup');
        $this->get('http://hotel.example.com/admin/profile')->assertRedirect('http://hotel.example.com/admin/two-factor/setup');
    }
}
