# Two-factor sign-in (authenticator app) — design

Approved 2026-12-08.

## Why
The admin panel holds guest data, bookings, invoices and staff permissions. A stolen password alone should not open it. The owner asked: "in setting > security tab, add option for 2fa, I want 2fa enabled, give option to remember for 15 days."

## Goals
- Settings → Security: switch "Two-factor sign-in" (setting `two_factor_enabled`, default off) and "Remember a device for N days" (`two_factor_remember_days`, default 15, 0 = never offer).
- Method: authenticator app (TOTP, RFC 6238, 6 digits, 30 s, SHA-1), chosen by the owner over emailed codes.
- Applies to every admin user (super admin and staff).
- Remembered device skips the code for N days; stops working on password change/reset, "Forget remembered devices", a 2FA reset, or deactivation.

## Non-goals
Emailed / SMS codes, WebAuthn, per-role opt-out, a per-device list.

## Approaches
- **A — Gate after sign-in (picked).** Password signs the user in; `AdminAuth` sends any session not marked as passed to the challenge (or setup) page. Covers the existing "Remember me" cookie login, which never passes through the form.
- B — Pending sign-in: only log in after the code. Re-gating a "Remember me" login would need `Auth::logout()`, which cycles `remember_token` and signs the user out everywhere. Rejected.
- Library: own `App\Support\Totp` (~50 lines) instead of `pragmarx/google2fa`; QR via existing `App\Services\QrCode`.

## Design
- **Columns on `users`:** `two_factor_secret` (encrypted cast), `two_factor_confirmed_at`, `two_factor_recovery_codes` (encrypted JSON of sha256 hashes), `two_factor_last_step` (replay guard), `two_factor_device_key` (random; rotated to forget devices). All in `$hidden` and `$historyHidden`.
- **Session:** `two_factor.passed` = user id. Set after a good code / recovery code / valid device cookie. Login with 2FA required calls `Auth::attempt` without remember; the "Remember me" choice is kept in the session and applied (`Auth::login($user, true)`) after the code.
- **Gate (`AdminAuth`):** if `two_factor_enabled` and the session isn't passed → device cookie valid? mark passed : redirect to `admin.two-factor.setup` (no confirmed secret) or `admin.two-factor.challenge`. Sessions signed in before 2FA was switched on are gated on their next page.
- **Routes** (outside `admin.auth`, behind `auth` + throttle): challenge GET/POST, recovery POST, setup GET/POST, recovery-codes GET (shown once after setup). Profile: forget devices, new recovery codes, set up a new phone. Staff: reset two-factor (super admin).
- **Codes:** accept the current step ±1; reject steps ≤ `two_factor_last_step`. 5 wrong codes in a session → sign out. Route throttle 10/min.
- **Recovery codes:** 8 codes `xxxxx-xxxxx`, shown once, each usable once; new set from My Account.
- **Device cookie** `blv_2fa`: `user_id|expires|hmac(app key, user_id|expires|device_key|password hash)`, httpOnly, secure when the request is https, SameSite=Lax, lifetime N days.
- **History** (`HistoryRecorder::log('auth', …)`): 2FA set up, passed (app / recovery code / remembered device), wrong code, locked out, device remembered, devices forgotten, recovery codes renewed, reset by super admin.
- **Emergency:** `php artisan two-factor:disable`, `php artisan two-factor:reset {email}`.
- **UI:** standalone pages in the style of the login page; plain copy; SweetAlert helpers in admin pages.
