<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserDevice;
use App\Support\UserAgent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * Sign-in for username-only staff accounts (users.login_type = 'username').
 *   1. username + password (AuthController)
 *   2. the person's fixed 6-digit code, told to them by a super admin (stored encrypted, asked at every sign-in)
 *   3. an approved device: the browser carries the random cookie COOKIE; only its sha256 is stored, per user. The first time a
 *      browser appears for a user a super admin must approve it (UserDevice, status pending → approved).
 * AdminAuth keeps every admin page closed until the session passed steps 2 and 3, and re-checks on each request that the
 * device is still approved, so revoking a device (or blocking the user) ends a live session.
 */
class UsernameLogin
{
    public const SESSION_CODE = 'username_login.code_ok';      // user id once the code was right
    public const SESSION_DEVICE = 'username_login.device_id';  // approved device id used by this session
    public const FAILS = 'username_login.fails';
    public const COOKIE = 'blv_dev';
    public const MAX_FAILS = 5;            // wrong codes in one session before sign-out
    public const THROTTLE_FAILS = 10;      // wrong codes per account ...
    public const THROTTLE_MINUTES = 15;    // ... within this time lock the code step for the rest of the window
    public const PENDING_MINUTES = 30;
    public const MAX_PENDING = 5;
    public const COOKIE_DAYS = 730;

    public function required(?User $user): bool
    {
        return $user !== null && $user->isAdmin() && $user->isUsernameAccount();
    }

    public function codeOk(Request $request, User $user): bool
    {
        return (int) $request->session()->get(self::SESSION_CODE) === (int) $user->id;
    }

    /** Code entered and this session's device still approved for this user. */
    public function passed(Request $request, User $user): bool
    {
        if (!$this->codeOk($request, $user)) {
            return false;
        }
        $deviceId = (int) $request->session()->get(self::SESSION_DEVICE);
        if ($deviceId > 0 && UserDevice::where('id', $deviceId)->where('user_id', $user->id)->where('status', 'approved')->exists()) {
            return true;
        }
        if ($deviceId > 0) {
            // The device was revoked after sign-in: back to the code, so a revoked browser can't just ask again.
            $request->session()->forget([self::SESSION_CODE, self::SESSION_DEVICE]);
        }
        return false;
    }

    public function nextRoute(Request $request, User $user): string
    {
        return $this->codeOk($request, $user) ? 'admin.login-code.wait' : 'admin.login-code.show';
    }

    // ── The code ────────────────────────────────────────────────

    public static function newCode(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    /** Give the user a fresh code (used on create, regenerate, switching to a username account). Returns it. */
    public function setNewCode(User $user): string
    {
        $code = self::newCode();
        $user->forceFill(['login_code' => $code, 'login_code_set_at' => now()])->save();
        Cache::forget($this->failKey($user));
        return $code;
    }

    /** @return 'ok'|'wrong'|'locked' */
    public function verifyCode(User $user, string $input): string
    {
        if ($this->locked($user)) {
            return 'locked';
        }
        $given = preg_replace('/\D/', '', $input);
        $stored = (string) $user->login_code;
        if ($stored !== '' && strlen($given) === 6 && hash_equals($stored, $given)) {
            Cache::forget($this->failKey($user));
            return 'ok';
        }
        Cache::add($this->failKey($user), 0, now()->addMinutes(self::THROTTLE_MINUTES));
        Cache::increment($this->failKey($user));
        return 'wrong';
    }

    public function locked(User $user): bool
    {
        return (int) Cache::get($this->failKey($user), 0) >= self::THROTTLE_FAILS;
    }

    /** Count a wrong code in this session; returns how many it has had. */
    public function recordFailure(Request $request, User $user): int
    {
        $fails = (int) $request->session()->get(self::FAILS, 0) + 1;
        $request->session()->put(self::FAILS, $fails);
        $this->log($request, 'code_failed', "Wrong sign-in code ($fails of " . self::MAX_FAILS . ')', $user);
        return $fails;
    }

    // ── Devices ─────────────────────────────────────────────────

    public function token(Request $request): ?string
    {
        $value = $request->cookie(self::COOKIE);
        return is_string($value) && preg_match('/^[A-Za-z0-9]{40}$/', $value) ? $value : null;
    }

    /** This browser's device row for the user (any status), or null when it has no cookie / no row. */
    public function currentDevice(Request $request, User $user): ?UserDevice
    {
        $token = $this->token($request);
        return $token ? UserDevice::where('user_id', $user->id)->where('device_hash', UserDevice::hashOf($token))->first() : null;
    }

    /**
     * The code was right: find this browser's device for the user or open a request for it. The cookie is (re)queued.
     * Approved → touched and returned approved. Otherwise a pending request that runs out after PENDING_MINUTES.
     */
    public function requestDevice(Request $request, User $user, array $client = []): UserDevice
    {
        $token = $this->token($request) ?? Str::random(40);
        $hash = UserDevice::hashOf($token);
        $info = $this->collectInfo($request, $client);
        $device = UserDevice::where('user_id', $user->id)->where('device_hash', $hash)->first();

        if ($device && $device->isApproved()) {
            $device->forceFill(['last_seen_at' => now(), 'last_ip' => $request->ip()])->save();
        } elseif ($device && $device->isWaiting()) {
            $device->forceFill(['info' => $client ? $info : ($device->info ?? $info), 'last_ip' => $request->ip(), 'last_seen_at' => now()])->save();
        } else {
            $this->makeRoom($user, $device?->id);
            $attributes = [
                'status' => 'pending', 'requested_at' => now(), 'expires_at' => now()->addMinutes(self::PENDING_MINUTES),
                'decided_at' => null, 'decided_by' => null, 'decision_note' => null,
                'info' => $info, 'last_ip' => $request->ip(), 'last_seen_at' => now(),
            ];
            if ($device) {
                $device->forceFill($attributes + ['requests' => $device->requests + 1])->save();
            } else {
                $device = UserDevice::create($attributes + ['user_id' => $user->id, 'device_hash' => $hash, 'requests' => 1]);
            }
            $this->log($request, 'requested', "Asked to approve a new device: {$device->displayName()} ({$request->ip()})", $user);
        }

        Cookie::queue(Cookie::make(self::COOKIE, $token, self::COOKIE_DAYS * 24 * 60, '/', null, $request->isSecure(), true, false, 'lax'));
        return $device;
    }

    /** The session finished both steps. */
    public function complete(Request $request, User $user, UserDevice $device): void
    {
        $request->session()->put(self::SESSION_CODE, $user->id);
        $request->session()->put(self::SESSION_DEVICE, $device->id);
        $request->session()->forget(self::FAILS);
        $device->forceFill(['last_seen_at' => now(), 'last_ip' => $request->ip()])->save();
        $user->forceFill(['last_login_at' => now()])->saveQuietly();
        $this->log($request, 'passed', "Signed in from {$device->displayName()}", $user);
    }

    public function approve(Request $request, UserDevice $device, ?string $label): void
    {
        $device->forceFill([
            'status' => 'approved', 'label' => $label !== null && trim($label) !== '' ? Str::limit(trim($label), 100, '') : $device->label,
            'decided_at' => now(), 'decided_by' => $request->user()->id, 'decision_note' => null, 'expires_at' => null,
        ])->save();
        $this->log($request, 'approved', "Approved {$device->displayName()} for {$device->user->name}", $device->user);
    }

    /** Rejecting blocks the username until a super admin unblocks it. */
    public function reject(Request $request, UserDevice $device, ?string $note): void
    {
        $note = $note !== null && trim($note) !== '' ? Str::limit(trim($note), 250, '') : null;
        $device->forceFill(['status' => 'rejected', 'decided_at' => now(), 'decided_by' => $request->user()->id, 'decision_note' => $note, 'expires_at' => null])->save();
        $device->user->forceFill([
            'blocked_at' => now(), 'blocked_by' => $request->user()->id,
            'blocked_reason' => 'Device request rejected' . ($note ? ": $note" : ''),
        ])->save();
        $this->log($request, 'rejected', "Rejected {$device->displayName()} for {$device->user->name}; the username is blocked", $device->user);
    }

    public function revoke(Request $request, UserDevice $device): void
    {
        $device->forceFill(['status' => 'revoked', 'decided_at' => now(), 'decided_by' => $request->user()->id, 'expires_at' => null])->save();
        $this->log($request, 'revoked', "Revoked {$device->displayName()} of {$device->user->name}", $device->user);
    }

    public function revokeAll(Request $request, User $user): int
    {
        $count = 0;
        foreach ($user->devices()->where('status', 'approved')->get() as $device) {
            $device->forceFill(['status' => 'revoked', 'decided_at' => now(), 'decided_by' => $request->user()->id])->save();
            $count++;
        }
        $this->log($request, 'revoked_all', "Revoked every approved device of {$user->name} ($count)", $user);
        return $count;
    }

    public function unblock(Request $request, User $user): void
    {
        $user->forceFill(['blocked_at' => null, 'blocked_reason' => null, 'blocked_by' => null])->save();
        Cache::forget($this->failKey($user));
        $this->log($request, 'unblocked', "Unblocked {$user->name}", $user);
    }

    public static function waitingCount(): int
    {
        return UserDevice::waiting()->count();
    }

    public function log(Request $request, string $event, string $description, ?User $subject = null): void
    {
        app(HistoryRecorder::class)->log('auth', 'device_access', $event, $description, $request, $subject);
    }

    // ── Internals ───────────────────────────────────────────────

    /** Keep at most MAX_PENDING waiting requests per user: the oldest others run out now. */
    private function makeRoom(User $user, ?int $exceptId): void
    {
        $waiting = UserDevice::waiting()->where('user_id', $user->id)->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))->orderBy('requested_at')->get();
        foreach ($waiting->slice(0, max(0, $waiting->count() - (self::MAX_PENDING - 1))) as $old) {
            $old->forceFill(['expires_at' => now()])->save();
        }
    }

    /** Server-side facts (IP, user agent) plus what the browser reported about itself (clearly separate: it can be faked). */
    private function collectInfo(Request $request, array $client): array
    {
        $ua = UserAgent::parse($request->userAgent());
        return [
            'ip'              => $request->ip(),
            'user_agent'      => Str::limit((string) $request->userAgent(), 300, ''),
            'browser'         => $ua['browser'],
            'os'              => $ua['os'],
            'kind'            => $ua['kind'],
            'accept_language' => Str::limit((string) $request->header('Accept-Language'), 80, ''),
            'client'          => self::cleanClient($client),
        ];
    }

    /** Whitelist and shorten what the page's script posted. */
    public static function cleanClient(array $client): array
    {
        $text = fn ($v, int $max) => is_scalar($v) ? Str::limit(trim(strip_tags((string) $v)), $max, '') : null;
        $raw = $client['local_ips'] ?? [];
        $ips = collect(is_array($raw) ? $raw : (is_string($raw) ? explode(',', $raw) : []))
            ->map(fn ($v) => $text($v, 60))
            ->filter(fn ($v) => $v && preg_match('/^[A-Za-z0-9.:_-]+$/', $v))
            ->take(4)->values()->all();

        return array_filter([
            'timezone'    => $text($client['timezone'] ?? null, 64),
            'screen'      => $text($client['screen'] ?? null, 20),
            'pixel_ratio' => $text($client['pixel_ratio'] ?? null, 10),
            'platform'    => $text($client['platform'] ?? null, 40),
            'language'    => $text($client['language'] ?? null, 20),
            'cores'       => isset($client['cores']) && is_numeric($client['cores']) ? (int) $client['cores'] : null,
            'memory_gb'   => isset($client['memory']) && is_numeric($client['memory']) ? (float) $client['memory'] : null,
            'local_ips'   => $ips ?: null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    private function failKey(User $user): string
    {
        return 'username_login.fails.' . $user->id;
    }
}
