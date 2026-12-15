<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\UsernameLogin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Second and third sign-in steps of a username account (App\Services\UsernameLogin): the 6-digit code, then
 * "please wait while an administrator approves this device". Signed in by password but not past AdminAuth yet.
 */
class LoginCodeController extends Controller
{
    public function __construct(private UsernameLogin $login) {}

    public function show(Request $request)
    {
        if ($redirect = $this->guard($request)) {
            return $redirect;
        }
        if ($this->login->codeOk($request, $request->user())) {
            return redirect()->route('admin.login-code.wait');
        }
        return view('admin.auth.username.code', ['user' => $request->user()]);
    }

    public function verify(Request $request)
    {
        if ($redirect = $this->guard($request)) {
            return $redirect;
        }
        $request->validate(['code' => 'required|string|max:20'], ['code.required' => 'Enter your 6-digit code.']);
        $user = $request->user();

        $result = $this->login->verifyCode($user, (string) $request->input('code'));
        if ($result === 'locked') {
            $this->login->log($request, 'code_locked', 'Sign-in code locked after too many wrong codes', $user);
            return $this->signOut($request, 'Too many wrong codes. Try again in ' . UsernameLogin::THROTTLE_MINUTES . ' minutes, or ask a super admin.');
        }
        if ($result === 'wrong') {
            if ($this->login->recordFailure($request, $user) >= UsernameLogin::MAX_FAILS) {
                return $this->signOut($request, 'Too many wrong codes. Sign in again to try once more.');
            }
            return back()->withErrors(['code' => 'That code is not right. Ask a super admin for your code.']);
        }

        $request->session()->put(UsernameLogin::SESSION_CODE, $user->id);
        $request->session()->forget(UsernameLogin::FAILS);

        $device = $this->login->requestDevice($request, $user, (array) $request->input('client', []));
        if ($device->isApproved()) {
            $this->login->complete($request, $user, $device);
            return redirect()->intended($user->homeUrl());
        }
        return redirect()->route('admin.login-code.wait');
    }

    /** "Please wait, your login is being approved." */
    public function wait(Request $request)
    {
        if ($redirect = $this->guard($request)) {
            return $redirect;
        }
        $user = $request->user();
        if (!$this->login->codeOk($request, $user)) {
            return redirect()->route('admin.login-code.show');
        }

        [$state, $device] = $this->state($request, $user);
        if ($state === 'approved') {
            $this->login->complete($request, $user, $device);
            return redirect()->intended($user->homeUrl());
        }
        if (in_array($state, ['rejected', 'blocked'], true)) {
            return $this->signOut($request, 'Your account is blocked. Please contact the administrator.');
        }

        return view('admin.auth.username.wait', ['user' => $user, 'state' => $state, 'device' => $device]);
    }

    /** Polled by the waiting page. */
    public function status(Request $request)
    {
        $user = $request->user();
        if (!$user || !$user->isAdmin() || !$user->isUsernameAccount() || !$this->login->codeOk($request, $user)) {
            return response()->json(['state' => 'signed_out', 'redirect' => route('admin.login')], 401);
        }
        if ($this->login->passed($request, $user)) {
            return response()->json(['state' => 'approved', 'redirect' => $this->target($request, $user)]);
        }

        [$state, $device] = $this->state($request, $user);
        if ($state === 'approved') {
            $this->login->complete($request, $user, $device);
            return response()->json(['state' => 'approved', 'redirect' => $this->target($request, $user)]);
        }
        if (in_array($state, ['rejected', 'blocked'], true)) {
            $this->endSession($request);
            return response()->json(['state' => 'blocked', 'redirect' => route('admin.login'), 'message' => 'Your account is blocked. Please contact the administrator.']);
        }
        return response()->json(['state' => $state]);
    }

    /** The request ran out: ask again (the code was already given in this session). */
    public function retry(Request $request)
    {
        if ($redirect = $this->guard($request)) {
            return $redirect;
        }
        $user = $request->user();
        if (!$this->login->codeOk($request, $user)) {
            return redirect()->route('admin.login-code.show');
        }
        $this->login->requestDevice($request, $user, (array) $request->input('client', []));
        return redirect()->route('admin.login-code.wait');
    }

    // ── Internals ───────────────────────────────────────────────

    /** @return array{0:string, 1:?\App\Models\UserDevice} pending | approved | rejected | blocked | expired */
    private function state(Request $request, $user): array
    {
        $device = $this->login->currentDevice($request, $user);
        $state = match (true) {
            $user->isBlocked()                    => 'blocked',
            $device === null                      => 'expired',
            $device->isApproved()                 => 'approved',
            $device->status === 'rejected'        => 'rejected',
            $device->isWaiting()                  => 'pending',
            default                               => 'expired',
        };
        return [$state, $device];
    }

    private function target(Request $request, $user): string
    {
        return $request->session()->pull('url.intended', $user->homeUrl());
    }

    /** Only for a signed-in username account that has not finished both steps. */
    private function guard(Request $request): ?RedirectResponse
    {
        $user = $request->user();
        if (!$user || !$user->isAdmin()) {
            return redirect()->route('admin.login');
        }
        if (!$user->isUsernameAccount() || $this->login->passed($request, $user)) {
            return redirect()->intended($user->homeUrl());
        }
        return null;
    }

    private function signOut(Request $request, string $message): RedirectResponse
    {
        $this->endSession($request);
        return redirect()->route('admin.login')->withErrors(['email' => $message]);
    }

    private function endSession(Request $request): void
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
