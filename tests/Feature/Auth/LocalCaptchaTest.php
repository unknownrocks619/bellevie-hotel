<?php

namespace Tests\Feature\Auth;

use App\Models\Setting;
use App\Models\User;
use App\Services\RecaptchaService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** The admin sign-in asks for no captcha on a developer's own computer, and always does everywhere else. */
class LocalCaptchaTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::set('recaptcha_enabled', '1');
        Setting::set('recaptcha_site_key', 'site-key-for-tests');
        Setting::set('recaptcha_secret_key', 'secret-key-for-tests');
        Setting::set('two_factor_enabled', '0');
        Cache::flush();
        $this->withoutMiddleware([\App\Http\Middleware\VerifyCsrfToken::class, \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class]);
    }

    /** $box: what the captcha box sends; '' is a box nobody ticked, null is a page without the box. */
    private function signIn(string $url, ?string $box = ''): \Illuminate\Testing\TestResponse
    {
        $user = User::create([
            'name' => 'Lc ' . uniqid(), 'email' => uniqid('lc') . '@example.test', 'login_type' => 'email',
            'password' => bcrypt('secret-pass1'), 'role' => 'super_admin', 'permissions' => [], 'is_active' => true,
        ]);

        return $this->post($url, ['login' => $user->email, 'password' => 'secret-pass1'] + ($box === null ? [] : ['g-recaptcha-response' => $box]));
    }

    public function test_on_a_developers_own_computer_the_admin_sign_in_has_no_captcha(): void
    {
        $this->app['env'] = 'local';

        $this->get('http://localhost/admin/login')->assertOk()->assertDontSee('g-recaptcha', false)->assertDontSee('recaptcha/api.js', false);
        $this->signIn('http://localhost/admin/login', null)->assertSessionHasNoErrors();
        $this->assertAuthenticated();
        // the website's own forms are not the admin sign-in: they keep it
        $this->assertTrue(RecaptchaService::isEnabled());
    }

    public function test_the_live_site_keeps_it(): void
    {
        $this->app['env'] = 'production';

        $this->get('http://localhost/admin/login')->assertOk()->assertSee('g-recaptcha', false);
        $this->signIn('http://localhost/admin/login')->assertSessionHasErrors('g-recaptcha-response');
        $this->assertGuest();
    }

    public function test_a_server_marked_local_by_mistake_still_asks_visitors(): void
    {
        $this->app['env'] = 'local';

        // somebody on another computer
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5']);
        $this->get('http://localhost/admin/login')->assertOk()->assertSee('g-recaptcha', false);
        $this->signIn('http://localhost/admin/login')->assertSessionHasErrors('g-recaptcha-response');
        // the hotel's own address, reached through something on the same machine
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1']);
        $this->get('http://hotel.example.com/admin/login')->assertOk()->assertSee('g-recaptcha', false);
        $this->signIn('http://hotel.example.com/admin/login')->assertSessionHasErrors('g-recaptcha-response');
        $this->assertGuest();
    }
}
