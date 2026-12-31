<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Rules\Recaptcha;
use App\Services\RecaptchaService;
use App\Services\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('admin.auth.login');
    }

    public function login(Request $request)
    {
        // One field: an email address, or a username (staff accounts without an email). The form field is "login"; "email" still works.
        $identity = trim((string) $request->input('login', $request->input('email')));
        $request->merge(['login' => $identity]);
        $request->validate([
            'login' => 'required|string|max:255',
            'password' => 'required|min:6',
            'g-recaptcha-response' => RecaptchaService::onAdminSignIn() ? [new Recaptcha()] : [],
        ], ['login.required' => 'Enter your email address or username.']);

        // Email accounts and username accounts are strictly separate: a username account has no email sign-in and the other way round.
        $byEmail = str_contains($identity, '@');
        $credentials = $byEmail
            ? ['email' => $identity, 'login_type' => 'email', 'password' => $request->password]
            : ['username' => strtolower($identity), 'login_type' => 'username', 'password' => $request->password];

        $twoFactor = app(TwoFactor::class);
        // With two-factor sign-in on, "Remember me" is applied only after the code (TwoFactorController).
        $remember = $request->boolean('remember');
        // "Remember me" is not offered to username accounts: they always give the code and pass the device check.
        if (Auth::attempt($credentials, $byEmail && $remember && !$twoFactor->asks())) {
            $user = Auth::user();
            if (!$user->isAdmin()) {
                $inactive = !$user->is_active;
                $blocked = $user->isBlocked();
                Auth::logout();
                return back()->withErrors(['email' => $blocked
                    ? 'Your account is blocked. Please contact the administrator.'
                    : ($inactive ? 'Your account has been deactivated. Please contact the administrator.' : 'Invalid credentials or insufficient permissions.')]);
            }

            $request->session()->regenerate();

            if ($user->isUsernameAccount()) {
                // The 6-digit code comes next, then the device check (LoginCodeController).
                app(\App\Services\HistoryRecorder::class)->log('auth', 'login', 'login', 'Entered the right password (sign-in code next)', $request);
                return redirect()->route('admin.login-code.show');
            }

            $user->forceFill(['last_login_at' => now()])->saveQuietly();

            if ($twoFactor->required($user)) {
                $request->session()->put(TwoFactor::REMEMBER_LOGIN, $remember);
                if ($user->hasTwoFactor() && $twoFactor->deviceRemembered($request, $user)) {
                    app(\App\Services\HistoryRecorder::class)->log('auth', 'login', 'login', 'Logged in', $request);
                    $twoFactor->markPassed($request, $user, 'device');
                    TwoFactorController::applyRememberLogin($request, $user);
                    return redirect()->intended($user->homeUrl());
                }
                app(\App\Services\HistoryRecorder::class)->log('auth', 'login', 'login', 'Entered the right password (two-factor check next)', $request);
                return redirect()->route($twoFactor->nextRoute($user));
            }

            app(\App\Services\HistoryRecorder::class)->log('auth', 'login', 'login', 'Logged in', $request);

            return redirect()->intended($user->homeUrl());
        }

        return back()->withErrors(['email' => 'Invalid credentials.']);
    }

    public function logout(Request $request)
    {
        if (Auth::check()) {
            app(\App\Services\HistoryRecorder::class)->log('auth', 'logout', 'logout', 'Logged out', $request);
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('home');
    }
}
