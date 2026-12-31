<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use App\Support\LocalDevelopment;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Two-factor sign-in with an authenticator app.
 * The password signs the user in; AdminAuth then keeps every admin page closed until this session has
 * passed the check (SESSION = user id): a code from the app, a one-time recovery code, or a device
 * remembered for Setting two_factor_remember_days days (signed cookie COOKIE).
 */
class TwoFactor
{
    public const SESSION = 'two_factor.passed';
    public const FAILS = 'two_factor.fails';
    public const REMEMBER_LOGIN = 'two_factor.remember_login'; // "Remember me" ticked on the login form
    public const SETUP_SECRET = 'two_factor.setup_secret';
    public const NEW_CODES = 'two_factor.new_codes';
    public const COOKIE = 'blv_2fa';
    public const MAX_FAILS = 5;
    public const MAX_REMEMBER_DAYS = 90;
    public const RECOVERY_CODES = 8;

    public const VIA = [
        'app'      => 'authenticator app',
        'recovery' => 'recovery code',
        'device'   => 'remembered device',
        'setup'    => 'new authenticator app',
    ];

    public function enabled(): bool
    {
        return Setting::get('two_factor_enabled', '0') === '1';
    }

    /** Days a device may be remembered; 0 = the option isn't offered. */
    public function rememberDays(): int
    {
        return max(0, min(self::MAX_REMEMBER_DAYS, (int) Setting::get('two_factor_remember_days', '15')));
    }

    /** Whether this request asks for the second step at all: it is switched on, and this is not a developer's own computer. */
    public function asks(): bool
    {
        return $this->enabled() && !LocalDevelopment::ownComputer();
    }

    public function required(?User $user): bool
    {
        // Username accounts use their 6-digit code + approved device instead (App\Services\UsernameLogin).
        return $user !== null && $this->asks() && $user->isAdmin() && !$user->isUsernameAccount();
    }

    public function passed(Request $request, User $user): bool
    {
        return (int) $request->session()->get(self::SESSION) === (int) $user->id;
    }

    /** Where the user has to go next: set up the app, or enter a code. */
    public function nextRoute(User $user): string
    {
        return $user->hasTwoFactor() ? 'admin.two-factor.challenge' : 'admin.two-factor.setup';
    }

    public function markPassed(Request $request, User $user, string $via): void
    {
        $request->session()->put(self::SESSION, $user->id);
        $request->session()->forget([self::FAILS, self::SETUP_SECRET]);
        if ($via !== 'setup') {
            $this->log($request, 'passed', 'Passed the two-factor check (' . self::VIA[$via] . ')');
        }
    }

    /** A code from the app. Each code works once. */
    public function verifyCode(User $user, string $code): bool
    {
        if (!$user->hasTwoFactor()) {
            return false;
        }
        $step = Totp::verify($user->two_factor_secret, $code, (int) $user->two_factor_last_step);
        if ($step === null) {
            return false;
        }
        $user->forceFill(['two_factor_last_step' => $step])->saveQuietly();
        return true;
    }

    public function useRecoveryCode(User $user, string $code): bool
    {
        $hash = hash('sha256', self::normaliseRecovery($code));
        $codes = $user->two_factor_recovery_codes ?? [];
        $left = array_values(array_filter($codes, fn ($h) => !hash_equals($h, $hash)));
        if (count($left) === count($codes)) {
            return false;
        }
        $user->forceFill(['two_factor_recovery_codes' => $left])->saveQuietly();
        return true;
    }

    public function recoveryCodesLeft(User $user): int
    {
        return count($user->two_factor_recovery_codes ?? []);
    }

    /** A fresh set of recovery codes (the old ones stop working). Returns the plain codes to show once. */
    public function newRecoveryCodes(User $user): array
    {
        $plain = [];
        for ($i = 0; $i < self::RECOVERY_CODES; $i++) {
            $plain[] = Str::lower(Str::random(5)) . '-' . Str::lower(Str::random(5));
        }
        $user->forceFill(['two_factor_recovery_codes' => array_map(fn ($c) => hash('sha256', $c), $plain)])->saveQuietly();
        return $plain;
    }

    /** Save a confirmed app secret (setup / new phone). */
    public function enable(User $user, string $secret, int $step): array
    {
        $user->forceFill([
            'two_factor_secret'       => $secret,
            'two_factor_confirmed_at' => now(),
            'two_factor_last_step'    => $step,
            'two_factor_device_key'   => Str::random(40),
        ])->saveQuietly();
        return $this->newRecoveryCodes($user);
    }

    /** Back to "not set up": the next sign-in asks to scan a new QR code. Remembered devices are forgotten. */
    public function reset(User $user): void
    {
        $user->forceFill([
            'two_factor_secret'         => null,
            'two_factor_confirmed_at'   => null,
            'two_factor_recovery_codes' => null,
            'two_factor_last_step'      => 0,
            'two_factor_device_key'     => Str::random(40),
        ])->saveQuietly();
    }

    public function forgetDevices(User $user): void
    {
        $user->forceFill(['two_factor_device_key' => Str::random(40)])->saveQuietly();
    }

    /** Signed cookie that lets this browser skip the code for rememberDays() days. */
    public function deviceCookie(Request $request, User $user): Cookie
    {
        if (!$user->two_factor_device_key) {
            $this->forgetDevices($user);
        }
        $days = $this->rememberDays();
        $expires = now()->addDays($days)->timestamp;
        $value = $user->id . '|' . $expires . '|' . $this->signature($user, $expires);

        return cookie(self::COOKIE, $value, $days * 24 * 60, '/', null, $request->isSecure(), true, false, 'lax');
    }

    /**
     * The cookie is valid only for this user, before its expiry, and while the user's device key and
     * password are unchanged (password change / reset, "Forget remembered devices", 2FA reset end it).
     */
    public function deviceRemembered(Request $request, User $user): bool
    {
        if ($this->rememberDays() === 0 || !$user->two_factor_device_key) {
            return false;
        }
        $parts = explode('|', (string) $request->cookie(self::COOKIE));
        if (count($parts) !== 3 || (int) $parts[0] !== (int) $user->id || (int) $parts[1] < time()) {
            return false;
        }
        return hash_equals($this->signature($user, (int) $parts[1]), $parts[2]);
    }

    /** Count a wrong code; returns how many this session has had. */
    public function recordFailure(Request $request, string $what): int
    {
        $fails = (int) $request->session()->get(self::FAILS, 0) + 1;
        $request->session()->put(self::FAILS, $fails);
        $this->log($request, 'failed', "Wrong two-factor $what ($fails of " . self::MAX_FAILS . ')');
        return $fails;
    }

    public function log(Request $request, string $event, string $description, ?User $subject = null): void
    {
        app(HistoryRecorder::class)->log('auth', 'two_factor', $event, $description, $request, $subject);
    }

    public static function normaliseRecovery(string $code): string
    {
        $code = strtolower(preg_replace('/[^A-Za-z0-9]/', '', $code));
        return strlen($code) === 10 ? substr($code, 0, 5) . '-' . substr($code, 5) : $code;
    }

    private function signature(User $user, int $expires): string
    {
        return hash_hmac('sha256', $user->id . '|' . $expires . '|' . $user->two_factor_device_key . '|' . $user->getAuthPassword(), (string) config('app.key'));
    }
}
