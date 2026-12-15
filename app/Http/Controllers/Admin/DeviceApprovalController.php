<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\UserDevice;
use App\Services\UsernameLogin;
use Illuminate\Http\Request;

/** Super-admin only (Permissions::SUPER_ADMIN_ONLY): approve or reject the first sign-in of a username account from a new browser. */
class DeviceApprovalController extends Controller
{
    public function __construct(private UsernameLogin $login) {}

    public function index()
    {
        return view('admin.device-approvals.index', [
            'waiting' => UserDevice::waiting()->with('user')->orderBy('requested_at')->get(),
            // Requests that ran out are listed too, so a super admin can still approve one whose person is still at the screen.
            'expired' => UserDevice::where('status', 'pending')->where('expires_at', '<=', now())->where('expires_at', '>', now()->subDay())->with('user')->latest('requested_at')->limit(20)->get(),
            'recent'  => UserDevice::whereIn('status', ['approved', 'rejected', 'revoked'])->whereNotNull('decided_at')->with(['user', 'decider'])->latest('decided_at')->limit(15)->get(),
        ]);
    }

    /** Polled by the sidebar badge and the approvals page. */
    public function count()
    {
        return response()->json(['count' => UsernameLogin::waitingCount()]);
    }

    public function approve(Request $request, UserDevice $device)
    {
        $request->validate(['label' => 'nullable|string|max:100']);
        abort_unless($device->status === 'pending', 422, 'This request was already decided.');
        $this->login->approve($request, $device, $request->input('label'));

        return back()->with('success', "{$device->user->name} can sign in from this device now.");
    }

    public function reject(Request $request, UserDevice $device)
    {
        $request->validate(['note' => 'nullable|string|max:250']);
        abort_unless($device->status === 'pending', 422, 'This request was already decided.');
        $this->login->reject($request, $device, $request->input('note'));

        return back()->with('success', "Rejected. {$device->user->name} is blocked until you unblock them on the Staffs page.");
    }
}
