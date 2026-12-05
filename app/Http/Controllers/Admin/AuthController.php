<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Rules\Recaptcha;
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

        if (Auth::attempt(['email' => $request->email, 'password' => $request->password], $request->boolean('remember'))) {
            if (!Auth::user()->isAdmin()) {
                $inactive = !Auth::user()->is_active;
                Auth::logout();
                return back()->withErrors(['email' => $inactive ? 'Your account has been deactivated. Please contact the administrator.' : 'Invalid credentials or insufficient permissions.']);
            }

            $request->session()->regenerate();
            Auth::user()->forceFill(['last_login_at' => now()])->saveQuietly();
            app(\App\Services\HistoryRecorder::class)->log('auth', 'login', 'login', 'Logged in', $request);

            return redirect()->intended(Auth::user()->homeUrl());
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
