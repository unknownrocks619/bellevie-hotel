<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** Super-admin only (enforced by CheckPermission via Permissions::SUPER_ADMIN_ONLY). */
class StaffController extends Controller
{
    public function index(Request $request)
    {
        $staff = User::query()
            ->when($request->search, fn ($q, $s) => $q->where(fn ($q) => $q->where('name', 'like', "%$s%")->orWhere('email', 'like', "%$s%")))
            ->when($request->status === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($request->status === 'active', fn ($q) => $q->where('is_active', true))
            ->orderByRaw("role = 'super_admin' desc")->orderBy('name')
            ->get();

        return view('admin.staff.index', [
            'staff'        => $staff,
            'moduleCount'  => count(Permissions::modules()),
        ]);
    }

    public function create()
    {
        return view('admin.staff.create', [
            'staff'   => new User(['role' => 'staff', 'is_active' => true, 'permissions' => []]),
            'modules' => Permissions::MODULES,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['password'] = Hash::make($request->password);

        $user = User::create($data);

        return redirect()->route('admin.staff.index')->with('success', "{$user->name} has been added. Share the password with them securely — they can change it under My Account.");
    }

    public function edit(User $staff)
    {
        return view('admin.staff.edit', [
            'staff'   => $staff,
            'modules' => Permissions::MODULES,
        ]);
    }

    public function update(Request $request, User $staff)
    {
        $data = $this->validated($request, $staff);
        $this->guardSelfAndLastAdmin($request, $staff, $data['role'], $data['is_active']);

        $staff->update($data);

        return redirect()->route('admin.staff.index')->with('success', "{$staff->name}'s account and permissions were updated.");
    }

    public function destroy(Request $request, User $staff)
    {
        if ($staff->id === $request->user()->id) {
            return back()->withErrors(['staff' => 'You cannot delete your own account.']);
        }
        if ($staff->isSuperAdmin() && User::where('role', 'super_admin')->where('is_active', true)->count() <= 1) {
            return back()->withErrors(['staff' => 'You cannot delete the last active super admin.']);
        }

        // Keep history intact: unassign leads, keep authored content
        DB::table('leads')->where('assigned_to', $staff->id)->update(['assigned_to' => null]);
        $name = $staff->name;
        $staff->delete();

        return redirect()->route('admin.staff.index')->with('success', "{$name} was removed.");
    }

    public function toggle(Request $request, User $staff)
    {
        $this->guardSelfAndLastAdmin($request, $staff, $staff->role, !$staff->is_active);
        $staff->update(['is_active' => !$staff->is_active]);

        return back()->with('success', $staff->name . ($staff->is_active ? ' can sign in again.' : ' has been deactivated and can no longer sign in.'));
    }

    /** Super admin sets a new password for a staff member (e.g. they forgot theirs). */
    public function resetPassword(Request $request, User $staff)
    {
        $request->validate([
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ]);

        $staff->forceFill([
            'password'       => Hash::make($request->password),
            'remember_token' => Str::random(60), // invalidate "remember me" logins
        ])->save();

        // End their active sessions (database session driver); file sessions expire naturally
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))->where('user_id', $staff->id)->delete();
        }

        return back()->with('success', "Password for {$staff->name} has been reset. Share it with them securely.");
    }

    /** Super admin: a staff member lost their phone. Next sign-in asks them to scan a new QR code. */
    public function resetTwoFactor(Request $request, User $staff, \App\Services\TwoFactor $twoFactor)
    {
        $twoFactor->reset($staff);
        $twoFactor->log($request, 'reset', "Reset two-factor sign-in for {$staff->name}", $staff);

        return back()->with('success', "Two-factor sign-in reset for {$staff->name}. At their next sign-in they'll scan a new QR code.");
    }

    // ── Internals ───────────────────────────────────────────────

    private function validated(Request $request, ?User $staff = null): array
    {
        $rules = [
            'name'          => 'required|string|max:255',
            'email'         => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($staff?->id)],
            'phone'         => 'nullable|string|max:50',
            'job_title'     => 'nullable|string|max:100',
            'role'          => ['required', Rule::in(array_keys(User::ROLES))],
            'is_active'     => 'nullable|boolean',
            'permissions'   => 'nullable|array',
            'permissions.*' => ['string', Rule::in(Permissions::all())],
            'mail_account_id' => 'nullable|exists:mail_accounts,id',
            'home_route'    => ['nullable', Rule::in(array_keys(Permissions::landingPages()))],
        ];
        if (!$staff) {
            $rules['password'] = ['required', 'confirmed', Password::min(8)->letters()->numbers()];
        }

        $data = $request->validate($rules);
        $data['is_active'] = $request->boolean('is_active');
        $data['mail_account_id'] = $data['mail_account_id'] ?? null;
        $data['home_route'] = $data['home_route'] ?? null;

        // A permission set without "view" is meaningless (menus are hidden) — add view automatically
        $perms = collect($data['permissions'] ?? []);
        foreach ($perms as $p) {
            [$module, $action] = explode('.', $p);
            if ($action !== Permissions::HISTORY && in_array('view', Permissions::modules()[$module]['actions'] ?? [], true)) {
                $perms->push("$module.view");
            }
        }
        $data['permissions'] = $data['role'] === 'super_admin' ? null : $perms->unique()->values()->all();

        unset($data['password']);
        return $data;
    }

    private function guardSelfAndLastAdmin(Request $request, User $staff, string $newRole, bool $newActive): void
    {
        $isSelf = $staff->id === $request->user()->id;
        if ($isSelf && ($newRole !== 'super_admin' || !$newActive)) {
            abort(back()->withErrors(['staff' => 'You cannot remove your own super admin access or deactivate yourself.'])->withInput());
        }
        $losingAdmin = $staff->isSuperAdmin() && ($newRole !== 'super_admin' || !$newActive);
        if ($losingAdmin && User::where('role', 'super_admin')->where('is_active', true)->where('id', '!=', $staff->id)->count() === 0) {
            abort(back()->withErrors(['staff' => 'There must always be at least one active super admin.'])->withInput());
        }
    }
}
