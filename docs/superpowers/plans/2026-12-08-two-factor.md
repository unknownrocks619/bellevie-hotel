# Two-factor sign-in Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Authenticator-app 2FA for admin sign-in, switched on in Settings → Security, with "remember this device for N days" (default 15).

**Architecture:** Password signs the user in; `AdminAuth` holds every admin page until the session is marked as passed (`two_factor.passed` = user id), sending the user to setup (no confirmed secret) or the challenge page. `App\Services\TwoFactor` holds all logic (verify, recovery codes, device cookie, history); `App\Support\Totp` is RFC 6238.

**Tech Stack:** Laravel 11, Blade, Bootstrap 5, `App\Services\QrCode` (chillerlan).

**Spec:** `docs/superpowers/specs/2026-12-08-two-factor-design.md`

## Global Constraints
- Settings: `two_factor_enabled` ('0'/'1', default '0', group `security`), `two_factor_remember_days` (int 0–90, default 15).
- TOTP: 6 digits, 30 s period, SHA-1, 20-byte secret, base32, window ±1 step, issuer = `Setting::get('hotel_name', 'Bellevie')`.
- 5 wrong codes in one session → signed out. Challenge POST throttled `throttle:10,1`.
- 8 recovery codes, format `xxxxx-xxxxx` (lowercase a–z0–9), stored as sha256 hashes in an encrypted column.
- Device cookie `blv_2fa`, httpOnly, secure when https, SameSite lax.
- Plain-language copy; gold `#C9A227`; no native alert/confirm (use `data-confirm` in admin pages).

## Review Focus
- "Remember me" login cookie (`viaRemember`) must still be gated → test `test_remember_me_session_is_gated`.
- Same code used twice (replay) → refused → `test_code_cannot_be_reused`.
- Password change after remembering a device → cookie stops working → `test_device_cookie_dies_on_password_change`.
- Switching 2FA on while signed in → next admin page goes to setup → `test_signed_in_session_is_gated_when_switched_on`.
- 2FA off → login goes straight in, no gate → `test_off_means_no_gate`.

---

### Task 1: Totp + migration + User fields
**Files:** Create `app/Support/Totp.php`, `database/migrations/2026_12_08_000007_add_two_factor_to_users.php`; Modify `app/Models/User.php`; Test `tests/Unit/TotpTest.php`.
**Produces:** `Totp::generateSecret(): string`, `Totp::code(string $secret, int $step): string`, `Totp::step(?int $time = null): int`, `Totp::verify(string $secret, string $code, int $afterStep = 0): ?int` (matched step or null), `Totp::uri(string $secret, string $label, string $issuer): string`. User columns `two_factor_secret` (text, cast `encrypted`), `two_factor_confirmed_at` (datetime), `two_factor_recovery_codes` (text, cast `encrypted:array`), `two_factor_last_step` (unsigned bigint), `two_factor_device_key` (string 64); `User::hasTwoFactor(): bool`; all in `$hidden` and `$historyHidden`.
- [ ] Test RFC 6238 vector: secret base32 of "12345678901234567890" at time 59 → `287082` (6-digit truncation of 94287082); verify accepts ±1 step, rejects step ≤ afterStep.
- [ ] Implement, migrate on `bellevie_claude` and `bellevie_claude_test` with `--path`, run, commit.

### Task 2: TwoFactor service, gate, challenge/setup pages
**Files:** Create `app/Services/TwoFactor.php`, `app/Http/Controllers/Admin/TwoFactorController.php`, views `admin/auth/two-factor/{_layout,challenge,setup,recovery-codes}.blade.php`; Modify `AdminAuth`, `AuthController`, `routes/web.php`; Test `tests/Feature/Auth/TwoFactorTest.php`.
**Produces:** `TwoFactor::enabled(): bool`, `rememberDays(): int`, `passed(Request): bool`, `markPassed(Request, User, string $via)`, `verifyCode(User, string): bool`, `useRecoveryCode(User, string): bool`, `newRecoveryCodes(User): array`, `deviceCookie(User): Cookie`, `deviceRemembered(Request, User): bool`, `forgetDevices(User)`, `reset(User)`. Routes `admin.two-factor.challenge` (GET/POST), `.recovery` (POST), `.setup` (GET/POST), `.codes` (GET).
- [ ] Tests: login with 2FA on → redirect to setup (no secret) / challenge (with secret); dashboard blocked until code; good code → dashboard + history "Two-factor passed"; wrong code ×5 → signed out; replay refused; recovery code works once; remember ticked → `blv_2fa` cookie → new session with cookie skips challenge; password change kills cookie; forget devices kills cookie; remember-me session gated; switching on while signed in gates; off → no gate; setup confirms secret and shows 8 codes once.
- [ ] Implement, run `php artisan test --filter=TwoFactor`, commit.

### Task 3: Settings, My Account, Staffs reset, artisan commands
**Files:** Modify settings view + `SettingsController`, `profile/edit.blade.php` + `ProfileController` (routes `admin.profile.two-factor.forget|codes|reset`), staff `_form` + `StaffController` (`admin.staff.two-factor-reset`), `routes/console.php` (`two-factor:disable`, `two-factor:reset {email}`).
- [ ] Tests: settings save both values (days clamped 0–90); profile forget rotates key; staff reset clears secret (super admin only); commands work.
- [ ] Implement, full `php artisan test`, AGENTS.md section, commit; check in browser.
