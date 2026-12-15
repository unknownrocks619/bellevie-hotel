# Username staff accounts Implementation Plan

> **For agentic workers:** executed natively in one session (user said "go ahead and build it"). Steps use checkboxes.

**Goal:** username-only staff accounts with a fixed encrypted 6-digit code, per-browser device approval by a super admin, email accounts untouched.

**Architecture:** `users.login_type` (email | username) decides the second factor. A new service `App\Services\UsernameLogin` (like `TwoFactor`) owns code checks, throttling, device cookie and approvals; `AdminAuth` gates username accounts on session keys `code_ok` + `device_ok` (and re-checks that the device row is still approved on every request, so revoke / reject end live sessions). `Admin\LoginCodeController` serves the code + waiting pages; `DeviceApprovalController` the super-admin queue; `StaffController` gets the type choice, code reveal / regenerate, unblock, device revoke.

**Tech Stack:** Laravel 11, Blade, Bootstrap 5, MariaDB, PHPUnit (`bellevie_claude_test`).

**Spec:** `docs/superpowers/specs/2026-12-15-username-accounts-design.md`

## Global Constraints
- Super admins are always `login_type = email`; username 3-30 chars `[a-z0-9._-]`, stored lowercase.
- Code: 6 digits, `random_int`, `encrypted` cast, hidden from `$hidden` + `$historyHidden`; asked at every sign-in; 5 wrong per session signs out, 10 wrong per account in 15 min locks 15 min.
- Device cookie `blv_dev` (40 random chars, httpOnly, ~2 years); only `sha256` stored, per (user, hash). Pending expires after 30 min; at most 5 pending per user; approved devices never expire.
- Reject = device `rejected` + user blocked (`blocked_at`) until a super admin unblocks.
- Routes `admin.staff.*` and new `admin.device-approvals.*` are super-admin only; History module `auth`, action `device_access`; never log code or cookie values.
- Migration must also run on `bellevie_claude_test`. No commits without asking, no Claude trailer.

## Review Focus
- Username account typed with its contact email (or email account typed as username) must fail like bad credentials.
- Same browser cookie used by two users: second user still needs approval.
- Revoking / rejecting a device or blocking a user ends an already-open session on the next request.
- Pages that print `$user->email` with a null email (Staffs list, My Account, mail test button) must render.
- Existing email + TOTP tests stay green.

### Task 1: Schema, models, support
- Create migration `2026_12_15_000004_add_username_accounts.php`, `app/Models/UserDevice.php`, `app/Support/UserAgent.php`; modify `app/Models/User.php`.
- Test: `tests/Feature/Auth/UsernameAccountTest.php` (model rules).

### Task 2: UsernameLogin service + login flow + AdminAuth gate
- Create `app/Services/UsernameLogin.php`, `app/Http/Controllers/Admin/LoginCodeController.php`, views `admin/auth/username/{code,wait}.blade.php`; modify `AuthController`, `AdminAuth`, `TwoFactor::required`, `routes/web.php`, login view.
- Tests: `tests/Feature/Auth/UsernameLoginTest.php`.

### Task 3: Super admin screens
- Create `DeviceApprovalController` + view, modify `StaffController`, `_form`, `index`, new `staff/_username-login.blade.php`, sidebar badge, `AdminNav`, `Permissions::SUPER_ADMIN_ONLY`, `HistoryRecorder::NOT_RECORDED_ROUTES`, `ActivityLog::ACTIONS`, `ProfileController` + profile view, null-email guards.
- Tests: `tests/Feature/Auth/UsernameStaffAdminTest.php`.

### Task 4: Docs and verification
- Migrate dev + test DB, run Auth / Sheet tests, add AGENTS.md section.
