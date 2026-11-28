<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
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
        ]);
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name'      => 'required|string|max:255',
            'email'     => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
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

        // Sign out other devices that were using the old password
        Auth::logoutOtherDevices($request->password);

        return back()->with('success', 'Your password has been changed.');
    }
}
