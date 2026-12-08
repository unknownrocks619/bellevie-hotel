<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\User;
use App\Services\QrCode;
use App\Services\TwoFactor;
use App\Support\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * The second sign-in step (App\Services\TwoFactor): enter a code from the authenticator app (or a
 * recovery code), or set the app up the first time. Signed in by password but not past AdminAuth yet.
 */
class TwoFactorController extends Controller
{
    public function __construct(private TwoFactor $twoFactor) {}

    public function challenge(Request $request)
    {
        if ($redirect = $this->guard($request, needsApp: true)) {
            return $redirect;
        }
        return view('admin.auth.two-factor.challenge', [
            'user'         => $request->user(),
            'rememberDays' => $this->twoFactor->rememberDays(),
            'codesLeft'    => $this->twoFactor->recoveryCodesLeft($request->user()),
        ]);
    }

    public function verify(Request $request)
    {
        if ($redirect = $this->guard($request, needsApp: true)) {
            return $redirect;
        }
        $request->validate(['code' => 'required|string|max:20'], ['code.required' => 'Enter the 6-digit code from your app.']);
        $user = $request->user();

        if (!$this->twoFactor->verifyCode($user, $request->input('code'))) {
            return $this->failed($request, 'code', 'That code is not right. Check the time on your phone and try the newest code.');
        }
        return $this->passed($request, $user, 'app');
    }

    public function recovery(Request $request)
    {
        if ($redirect = $this->guard($request, needsApp: true)) {
            return $redirect;
        }
        $request->validate(['recovery_code' => 'required|string|max:30'], ['recovery_code.required' => 'Enter one of your recovery codes.']);
        $user = $request->user();

        if (!$this->twoFactor->useRecoveryCode($user, $request->input('recovery_code'))) {
            return $this->failed($request, 'recovery code', 'That recovery code is not right, or it was already used.', 'recovery_code');
        }
        $left = $this->twoFactor->recoveryCodesLeft($user);
        $response = $this->passed($request, $user, 'recovery');
        return $response->with('success', $left > 0
            ? "Recovery code used. You have $left left. If your phone is lost, set up the app again under My Account."
            : 'That was your last recovery code. Make new ones under My Account.');
    }

    public function setup(Request $request)
    {
        if ($redirect = $this->guard($request, needsApp: false)) {
            return $redirect;
        }
        $user = $request->user();
        $secret = $request->session()->get(TwoFactor::SETUP_SECRET);
        if (!$secret) {
            $secret = Totp::generateSecret();
            $request->session()->put(TwoFactor::SETUP_SECRET, $secret);
        }
        $issuer = Setting::get('hotel_name', 'Bellevie') ?: 'Bellevie';

        return view('admin.auth.two-factor.setup', [
            'user'         => $user,
            'qr'           => QrCode::svg(Totp::uri($secret, $user->email, $issuer)),
            'key'          => Totp::readable($secret),
            'issuer'       => $issuer,
            'rememberDays' => $this->twoFactor->rememberDays(),
        ]);
    }

    public function confirm(Request $request)
    {
        if ($redirect = $this->guard($request, needsApp: false)) {
            return $redirect;
        }
        $request->validate(['code' => 'required|string|max:20'], ['code.required' => 'Enter the 6-digit code your app shows.']);
        $secret = $request->session()->get(TwoFactor::SETUP_SECRET);
        $step = $secret ? Totp::verify($secret, $request->input('code')) : null;
        if ($step === null) {
            return back()->withErrors(['code' => 'That code is not right. Make sure you scanned the code on this page, then try the newest code.']);
        }

        $user = $request->user();
        $codes = $this->twoFactor->enable($user, $secret, $step);
        $this->twoFactor->log($request, 'setup', 'Set up two-factor sign-in with an authenticator app');
        $request->session()->put(TwoFactor::NEW_CODES, $codes);

        return $this->passed($request, $user, 'setup', route('admin.two-factor.codes'));
    }

    /** The recovery codes, shown once after setup or after making new ones on My Account. */
    public function codes(Request $request)
    {
        $user = $request->user();
        if (!$user || !$user->isAdmin()) {
            return redirect()->route('admin.login');
        }
        if ($this->twoFactor->required($user) && !$this->twoFactor->passed($request, $user)) {
            return redirect()->route($this->twoFactor->nextRoute($user));
        }
        $codes = $request->session()->pull(TwoFactor::NEW_CODES);
        if (!$codes) {
            return redirect()->intended($user->homeUrl());
        }
        return view('admin.auth.two-factor.recovery-codes', [
            'user'  => $user,
            'codes' => $codes,
            'next'  => $request->session()->get('url.intended', $user->homeUrl()),
        ]);
    }

    /** "Remember me" was ticked on the login form: give the long-lived login cookie now that 2FA is passed. */
    public static function applyRememberLogin(Request $request, User $user): void
    {
        if ($request->session()->pull(TwoFactor::REMEMBER_LOGIN)) {
            Auth::login($user, true);
        }
    }

    /** Only for a signed-in admin who still has to pass the check (and, for the code pages, has an app set up). */
    private function guard(Request $request, bool $needsApp): ?RedirectResponse
    {
        $user = $request->user();
        if (!$user || !$user->isAdmin()) {
            return redirect()->route('admin.login');
        }
        if (!$this->twoFactor->required($user) || $this->twoFactor->passed($request, $user)) {
            return redirect()->intended($user->homeUrl());
        }
        if ($needsApp !== $user->hasTwoFactor()) {
            return redirect()->route($this->twoFactor->nextRoute($user));
        }
        return null;
    }

    private function passed(Request $request, User $user, string $via, ?string $to = null): RedirectResponse
    {
        $this->twoFactor->markPassed($request, $user, $via);
        self::applyRememberLogin($request, $user);

        $response = $to ? redirect($to) : redirect()->intended($user->homeUrl());
        if ($request->boolean('remember_device') && $this->twoFactor->rememberDays() > 0) {
            $response->withCookie($this->twoFactor->deviceCookie($request, $user));
            $this->twoFactor->log($request, 'device', 'Remembered this device for ' . $this->twoFactor->rememberDays() . ' days');
        }
        return $response;
    }

    private function failed(Request $request, string $what, string $message, string $field = 'code'): RedirectResponse
    {
        if ($this->twoFactor->recordFailure($request, $what) >= TwoFactor::MAX_FAILS) {
            $this->twoFactor->log($request, 'locked', 'Signed out after ' . TwoFactor::MAX_FAILS . ' wrong two-factor codes');
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            return redirect()->route('admin.login')->withErrors(['email' => 'Too many wrong codes. Sign in again to try once more.']);
        }
        return back()->withErrors([$field => $message])->withInput($request->only('remember_device'));
    }
}
