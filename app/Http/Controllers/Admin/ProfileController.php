<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\TwoFactor;
use App\Support\Permissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** "My account" — every staff member can update their details and change their own password. */
class ProfileController extends Controller
{
    public function edit()
    {
        return view('admin.profile.edit', [
            'user'    => Auth::user(),
            'modules' => Permissions::MODULES,
            'twoFactor' => app(TwoFactor::class),
        ]);
    }

    /** Remembered devices must enter a code again (rotates the device key). */
    public function forgetDevices(Request $request, TwoFactor $twoFactor)
    {
        $twoFactor->forgetDevices($request->user());
        $twoFactor->log($request, 'forget', 'Forgot all remembered devices');
        return back()->with('success', 'Remembered devices forgotten. Every browser will ask for a code at the next sign-in.')
            ->withCookie(cookie()->forget(TwoFactor::COOKIE));
    }

    /** A fresh set of recovery codes, shown once. */
    public function newRecoveryCodes(Request $request, TwoFactor $twoFactor)
    {
        $user = $request->user();
        abort_unless($user->hasTwoFactor(), 404);
        $request->session()->put(TwoFactor::NEW_CODES, $twoFactor->newRecoveryCodes($user));
        $request->session()->put('url.intended', route('admin.profile.edit'));
        $twoFactor->log($request, 'codes', 'Made new recovery codes (the old ones stopped working)');
        return redirect()->route('admin.two-factor.codes');
    }

    /** New phone: forget the current app and scan a new QR code straight away. */
    public function resetTwoFactor(Request $request, TwoFactor $twoFactor)
    {
        $request->validateWithBag('twoFactor', ['current_password' => 'required|current_password'], [
            'current_password.current_password' => 'Your password is incorrect.',
        ]);
        $twoFactor->reset($request->user());
        $twoFactor->log($request, 'reset', 'Removed their authenticator app to set up a new one');
        $request->session()->forget(TwoFactor::SESSION);

        if (!$twoFactor->enabled()) {
            return back()->with('success', 'Your authenticator app was removed.');
        }
        $request->session()->put('url.intended', route('admin.profile.edit'));
        return redirect()->route('admin.two-factor.setup');
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name'      => 'required|string|max:255',
            // A username account keeps an optional contact email; it never becomes a sign-in.
            'email'     => [$user->isUsernameAccount() ? 'nullable' : 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone'     => 'nullable|string|max:50',
            'job_title' => 'nullable|string|max:100',
        ]);
        $user->update($data);

        return back()->with('success', 'Profile updated.');
    }

    public function password(Request $request)
    {
        $request->validate([
            'current_password' => 'required|current_password',
            'password'         => ['required', 'confirmed', 'different:current_password', Password::min(8)->letters()->numbers()],
        ], [
            'current_password.current_password' => 'Your current password is incorrect.',
            'password.different' => 'The new password must be different from your current one.',
        ]);

        $user = $request->user();
        $user->forceFill(['password' => Hash::make($request->password)])->save();

        // Sign out every other browser. Laravel's logoutOtherDevices() alone ends nothing here (it relies on the
        // AuthenticateSession middleware); it is called to give this browser a fresh "Remember me" cookie.
        $user->endSignIns($request->session()->getId());
        Auth::logoutOtherDevices($request->password);

        return back()->with('success', 'Your password has been changed.');
    }
}
