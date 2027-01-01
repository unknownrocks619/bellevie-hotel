<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\InvLocation;
use App\Models\User;
use App\Models\UserDevice;
use App\Services\UsernameLogin;
use App\Support\DepartmentLimit;
use App\Support\Permissions;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/** Super-admin only (enforced by CheckPermission via Permissions::SUPER_ADMIN_ONLY). */
class StaffController extends Controller
{
    public function index(Request $request)
    {
        $staff = User::query()
            ->when($request->search, fn ($q, $s) => $q->where(fn ($q) => $q->where('name', 'like', "%$s%")->orWhere('email', 'like', "%$s%")->orWhere('username', 'like', "%$s%")))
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
            'staff'       => new User(['role' => 'staff', 'is_active' => true, 'permissions' => []]),
            'departments' => $this->departmentChoices(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $departments = Arr::pull($data, 'departments', []);
        $data['password'] = Hash::make($request->password);

        $user = User::create($data);
        $user->departments()->sync($departments);

        if ($user->isUsernameAccount()) {
            $login = app(UsernameLogin::class);
            $login->setNewCode($user);
            $login->log($request, 'code_created', "Generated the sign-in code for {$user->name}", $user);

            return redirect()->route('admin.staff.edit', $user)->with('success', "{$user->name} was added with the username “{$user->username}”. Share the password with them securely, and read out their 6-digit code (Sign-in code card).");
        }

        return redirect()->route('admin.staff.index')->with('success', "{$user->name} has been added. Share the password with them securely — they can change it under My Account.");
    }

    public function edit(User $staff)
    {
        return view('admin.staff.edit', [
            'staff'       => $staff,
            'departments' => $this->departmentChoices($staff),
        ]);
    }

    public function update(Request $request, User $staff)
    {
        $data = $this->validated($request, $staff);
        $this->guardSelfAndLastAdmin($request, $staff, $data['role'], $data['is_active']);

        $departments = Arr::pull($data, 'departments', []);
        $from = $staff->login_type;
        $staff->update($data);
        $this->syncDepartments($staff, $departments);
        $this->afterTypeChange($request, $staff, $from);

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

        $staff->forceFill(['password' => Hash::make($request->password)])->save();
        $staff->endSignIns();

        return back()->with('success', "Password for {$staff->name} has been reset. Share it with them securely.");
    }

    /** Super admin: a staff member lost their phone. Next sign-in asks them to scan a new QR code. */
    public function resetTwoFactor(Request $request, User $staff, \App\Services\TwoFactor $twoFactor)
    {
        $twoFactor->reset($staff);
        $twoFactor->log($request, 'reset', "Reset two-factor sign-in for {$staff->name}", $staff);

        return back()->with('success', "Two-factor sign-in reset for {$staff->name}. At their next sign-in they'll scan a new QR code.");
    }

    /** Super admin: read the person's 6-digit code out to them. Logged; never put in a page or a flash message. */
    public function showLoginCode(Request $request, User $staff, UsernameLogin $login)
    {
        abort_unless($staff->isUsernameAccount() && $staff->login_code, 404);
        $login->log($request, 'code_shown', "Looked at the sign-in code of {$staff->name}", $staff);

        return response()->json(['code' => $staff->login_code])->header('Cache-Control', 'no-store, private');
    }

    /** A new code; the old one stops working at once. Approved devices stay. */
    public function regenerateLoginCode(Request $request, User $staff, UsernameLogin $login)
    {
        abort_unless($staff->isUsernameAccount(), 404);
        $login->setNewCode($staff);
        $login->log($request, 'code_regenerated', "Generated a new sign-in code for {$staff->name}", $staff);

        return back()->with('success', "New code made for {$staff->name}. Use “Show code” to read it out; the old code no longer works.");
    }

    public function unblock(Request $request, User $staff, UsernameLogin $login)
    {
        abort_unless($staff->isBlocked(), 404);
        $login->unblock($request, $staff);

        return back()->with('success', "{$staff->name} can sign in again (a new device still needs approval).");
    }

    public function revokeDevice(Request $request, User $staff, UserDevice $device, UsernameLogin $login)
    {
        abort_unless($device->user_id === $staff->id, 404);
        abort_unless($device->isApproved(), 422, 'Only an approved device can be revoked.');
        $login->revoke($request, $device);

        return back()->with('success', "Device revoked. {$staff->name} needs approval again to sign in from it.");
    }

    public function revokeAllDevices(Request $request, User $staff, UsernameLogin $login)
    {
        abort_unless($staff->isUsernameAccount(), 404);
        $count = $login->revokeAll($request, $staff);

        return back()->with('success', $count ? "$count device(s) revoked for {$staff->name}." : 'There were no approved devices.');
    }

    // ── Internals ───────────────────────────────────────────────

    /** Every department in use, plus any this person already has that was switched off since (saving must not drop it unseen). */
    private function departmentChoices(?User $staff = null)
    {
        return InvLocation::where('type', '!=', 'store')
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $staff?->departments->modelKeys() ?? []))
            ->ordered()->get();
    }

    /** The pivot fires no model events, so History is told in words when the departments change. */
    private function syncDepartments(User $staff, array $ids): void
    {
        $changed = $staff->departments()->sync($ids);
        if (!array_filter($changed)) {
            return;
        }
        $names = $staff->departments()->orderBy('sort_order')->orderBy('name')->pluck('name')->implode(', ');
        app(\App\Services\HistoryRecorder::class)->describeAs(\Illuminate\Support\Str::limit(
            "Updated {$staff->name}: departments " . ($names === '' ? 'none' : $names), 240));
    }

    /** Switching "Sign in with": to username = new code and no authenticator app; to email = no code and no devices. */
    private function afterTypeChange(Request $request, User $staff, string $from): void
    {
        if ($from === $staff->login_type) {
            return;
        }
        $login = app(UsernameLogin::class);
        if ($staff->isUsernameAccount()) {
            app(\App\Services\TwoFactor::class)->reset($staff);
            $login->setNewCode($staff);
            $login->log($request, 'type_changed', "{$staff->name} now signs in with a username and a 6-digit code", $staff);
        } else {
            $staff->forceFill(['login_code' => null, 'login_code_set_at' => null, 'blocked_at' => null, 'blocked_reason' => null, 'blocked_by' => null])->save();
            $staff->devices()->delete();
            $login->log($request, 'type_changed', "{$staff->name} now signs in with an email address", $staff);
        }
    }

    private function validated(Request $request, ?User $staff = null): array
    {
        // Usernames are stored lowercase; a form without the choice (older callers) means an email account.
        $request->merge([
            'login_type' => $request->input('login_type', 'email'),
            'username'   => $request->filled('username') ? strtolower(trim((string) $request->input('username'))) : null,
        ]);
        $byUsername = $request->input('login_type') === 'username';
        $emailRule = ['email', 'max:255', Rule::unique('users', 'email')->ignore($staff?->id)];

        $rules = [
            'name'          => 'required|string|max:255',
            'login_type'    => ['required', Rule::in(array_keys(User::LOGIN_TYPES)), function ($attr, $value, $fail) use ($request) {
                if ($value === 'username' && $request->input('role') === 'super_admin') {
                    $fail('Super admins sign in with an email address.');
                }
            }],
            // A username account may keep an email as a contact address only; it is never a sign-in.
            'email'         => $byUsername ? array_merge(['nullable'], $emailRule) : array_merge(['required'], $emailRule),
            'username'      => $byUsername
                ? ['required', 'regex:/^[a-z0-9._-]{3,30}$/', Rule::unique('users', 'username')->ignore($staff?->id)]
                : ['nullable'],
            'phone'         => 'nullable|string|max:50',
            'job_title'     => 'nullable|string|max:100',
            'role'          => ['required', Rule::in(array_keys(User::ROLES))],
            'is_active'     => 'nullable|boolean',
            'permissions'   => 'nullable|array',
            'permissions.*' => ['string', Rule::in(Permissions::all())],
            'departments'   => 'nullable|array',
            'departments.*' => ['integer', Rule::exists('inv_locations', 'id')->where(fn ($q) => $q->where('type', '!=', 'store'))],
            'mail_account_id' => 'nullable|exists:mail_accounts,id',
            'home_route'    => ['nullable', Rule::in(array_keys(Permissions::landingPages()))],
        ];
        if (!$staff) {
            $rules['password'] = ['required', 'confirmed', Password::min(8)->letters()->numbers()];
        }

        // The form sends an empty value first, so that "no department" arrives too.
        $request->merge(['departments' => array_values(array_filter((array) $request->input('departments')))]);

        $data = $request->validate($rules, [
            'username.regex' => 'Use 3 to 30 letters, numbers, dots, dashes or underscores (no spaces).',
            'departments.*.exists' => 'Choose a department, not a store.',
        ]);
        $data['departments'] = $data['role'] === 'super_admin' ? [] : array_map('intval', $data['departments'] ?? []);
        if ($data['role'] !== 'super_admin' && !$data['departments'] && in_array(DepartmentLimit::PERMISSION, $data['permissions'] ?? [], true)) {
            throw ValidationException::withMessages(['departments' => 'Choose at least one department for "Only their own departments".']);
        }
        $data['is_active'] = $request->boolean('is_active');
        $data['mail_account_id'] = $data['mail_account_id'] ?? null;
        $data['username'] = $byUsername ? ($data['username'] ?? null) : null;
        $data['email'] = $data['email'] ?? null;
        $data['home_route'] = $data['home_route'] ?? null;

        // A permission set without "view" is meaningless (menus are hidden) — add view automatically
        $perms = collect($data['permissions'] ?? []);
        foreach ($perms as $p) {
            [$module, $action] = explode('.', $p);
            if ($action !== Permissions::HISTORY && !isset(Permissions::EXTRA_NEEDS[$p]) && !in_array($p, Permissions::STANDALONE, true)
                && in_array('view', Permissions::modules()[$module]['actions'] ?? [], true)) {
                $perms->push("$module.view");
            }
        }
        // The Settings tree: a row needs the rows above it (Lead status → Edit needs Statuses → Edit and Settings → View), so add them.
        foreach ($perms->all() as $p) {
            [$module, $action] = explode('.', $p);
            foreach (Permissions::requirements($module, $action) as [$m, $a]) {
                $perms->push("$m.$a");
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
