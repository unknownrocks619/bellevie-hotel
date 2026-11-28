<?php
namespace App\Http\Middleware;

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
                Auth::logout();
                $request->session()->invalidate();
                return redirect()->route('admin.login')->withErrors(['email' => 'Your account has been deactivated.']);
            }
            return redirect()->route('admin.login');
        }

        return $next($request);
    }
}
