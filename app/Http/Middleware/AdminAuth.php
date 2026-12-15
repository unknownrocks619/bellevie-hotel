<?php
namespace App\Http\Middleware;

use App\Services\TwoFactor;
use App\Services\UsernameLogin;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AdminAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!Auth::check() || !Auth::user()->isAdmin()) {
            if (Auth::check()) {
                // Deactivated while logged in — end the session
                $blocked = Auth::user()->isBlocked();
                Auth::logout();
                $request->session()->invalidate();
                return redirect()->route('admin.login')->withErrors(['email' => $blocked ? 'Your account is blocked. Please contact the administrator.' : 'Your account has been deactivated.']);
            }
            return redirect()->route('admin.login');
        }

        // Two-factor sign-in: every admin page stays closed until this session has passed the check.
        // This also catches "Remember me" logins and sessions signed in before 2FA was switched on.
        $user = Auth::user();
        $twoFactor = app(TwoFactor::class);
        if ($twoFactor->required($user) && !$twoFactor->passed($request, $user)) {
            if ($user->hasTwoFactor() && $twoFactor->deviceRemembered($request, $user)) {
                $twoFactor->markPassed($request, $user, 'device');
            } else {
                if ($request->expectsJson()) {
                    return response()->json(['message' => 'Two-factor check needed.', 'redirect' => route($twoFactor->nextRoute($user))], 401);
                }
                if ($request->isMethod('GET')) {
                    $request->session()->put('url.intended', $request->fullUrl());
                }
                return redirect()->route($twoFactor->nextRoute($user));
            }
        }

        // Username accounts: the 6-digit code and an approved device (App\Services\UsernameLogin).
        $usernameLogin = app(UsernameLogin::class);
        if ($usernameLogin->required($user) && !$usernameLogin->passed($request, $user)) {
            $next_route = $usernameLogin->nextRoute($request, $user);
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Sign-in code or device approval needed.', 'redirect' => route($next_route)], 401);
            }
            if ($request->isMethod('GET')) {
                $request->session()->put('url.intended', $request->fullUrl());
            }
            return redirect()->route($next_route);
        }

        return $next($request);
    }
}
