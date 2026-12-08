<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Rules\Recaptcha;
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
        $request->validate([
            'email' => 'required|email',
            'password' => 'required|min:6',
            'g-recaptcha-response' => [new Recaptcha()],
        ]);

        $twoFactor = app(TwoFactor::class);
        // With two-factor sign-in on, "Remember me" is applied only after the code (TwoFactorController).
        $remember = $request->boolean('remember');
        if (Auth::attempt(['email' => $request->email, 'password' => $request->password], $remember && !$twoFactor->enabled())) {
            $user = Auth::user();
            if (!$user->isAdmin()) {
                $inactive = !$user->is_active;
                Auth::logout();
                return back()->withErrors(['email' => $inactive ? 'Your account has been deactivated. Please contact the administrator.' : 'Invalid credentials or insufficient permissions.']);
            }

            $request->session()->regenerate();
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
