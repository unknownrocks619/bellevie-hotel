<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\TwoFactor;
use App\Services\UsernameLogin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** My Account → Change Password ends the account's sign-ins everywhere else. */
class PasswordChangeSignsOutTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        config(['session.driver' => 'database']); // what the site runs on
        \App\Models\Setting::set('two_factor_enabled', '0');
    }

    private function user(): User
    {
        $user = User::create([
            'name' => 'Pw ' . uniqid(), 'email' => uniqid('pw') . '@example.test', 'password' => bcrypt('old-pass-123'),
            'role' => 'super_admin', 'permissions' => [], 'is_active' => true,
        ]);
        $user->forceFill(['remember_token' => 'token-before-change'])->save();

        return $user;
    }

    /** A signed-in browser somewhere else: its row in the sessions table. */
    private function sessionElsewhere(User $user): string
    {
        $id = 'elsewhere' . bin2hex(random_bytes(15));
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'payload' => base64_encode(serialize([])), 'last_activity' => time()]);

        return $id;
    }

    private function change(User $user)
    {
        return $this->actingAs($user)->from(route('admin.profile.edit'))->put(route('admin.profile.password'), [
            'current_password' => 'old-pass-123', 'password' => 'new-pass-456', 'password_confirmation' => 'new-pass-456',
        ]);
    }

    public function test_changing_your_password_ends_your_other_sessions_and_no_one_elses(): void
    {
        $user = $this->user();
        $mine = $this->sessionElsewhere($user);
        $colleague = $this->sessionElsewhere($this->user());

        $this->change($user)->assertRedirect(route('admin.profile.edit'))->assertSessionHas('success');

        $this->assertDatabaseMissing('sessions', ['id' => $mine]);
        $this->assertDatabaseHas('sessions', ['id' => $colleague]);
        $this->assertTrue(Hash::check('new-pass-456', $user->fresh()->password));
        // A "Remember me" cookie held by another device carries the old token.
        $this->assertNotSame('token-before-change', $user->fresh()->remember_token);
        // This browser stays signed in.
        $this->assertTrue(Auth::check());
        $this->get(route('admin.profile.edit'))->assertOk();
    }

    public function test_the_browser_that_changes_the_password_stays_remembered(): void
    {
        $user = $this->user();
        $name = Auth::guard()->getRecallerName();

        $res = $this->withCookie($name, $user->id . '|token-before-change|' . $user->password)->change($user);

        $cookie = $res->getCookie($name);
        $this->assertNotNull($cookie, 'a fresh remember-me cookie is sent');
        $this->assertSame($user->fresh()->remember_token, explode('|', $cookie->getValue())[1]);
        $this->assertNotSame('token-before-change', $user->fresh()->remember_token);
    }

    public function test_a_wrong_current_password_ends_nothing(): void
    {
        $user = $this->user();
        $mine = $this->sessionElsewhere($user);

        $this->actingAs($user)->put(route('admin.profile.password'), [
            'current_password' => 'not-it', 'password' => 'new-pass-456', 'password_confirmation' => 'new-pass-456',
        ])->assertSessionHasErrors('current_password');

        $this->assertDatabaseHas('sessions', ['id' => $mine]);
        $this->assertSame('token-before-change', $user->fresh()->remember_token);
    }

    public function test_a_super_admin_reset_still_ends_every_session(): void
    {
        $admin = $this->user();
        $staff = $this->user();
        $theirs = $this->sessionElsewhere($staff);

        $this->actingAs($admin)->post(route('admin.staff.reset-password', $staff), [
            'password' => 'reset-pass-789', 'password_confirmation' => 'reset-pass-789',
        ])->assertSessionHas('success');

        $this->assertDatabaseMissing('sessions', ['id' => $theirs]);
        $this->assertNotSame('token-before-change', $staff->fresh()->remember_token);
    }
}
