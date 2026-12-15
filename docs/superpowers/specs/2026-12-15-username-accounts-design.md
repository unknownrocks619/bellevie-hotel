# Username staff accounts, 6-digit code, device approval (design)

Status: approved (the user accepted the per-browser cookie as the device identity) and built on 2026-12-15. Plan: `docs/superpowers/plans/2026-12-15-username-accounts.md`.

## Intent
About 100 hotel staff have no email address. Super admins can create them as **username accounts**. These staff sign in with
username + password, then a **6-digit code the super admin tells them out loud**, and the first time they sign in from a
computer/browser the super admin has not seen, the super admin must **approve that device**. Email accounts and the existing
authenticator (TOTP) flow do not change at all.

## Goals / non-goals / anti-goals
- Goals: username-only accounts; fixed encrypted code revealed only by a super admin; per-user list of approved devices; a pending-approvals
  screen with everything a browser can tell us; reject = username blocked until a super admin unlocks it; everything in History.
- Non-goals: changing email accounts or TOTP; hardware identification (a web page cannot do it); password reset by email; self-service code change.
- Anti-goals: a username account that can dodge the code or the device check by picking another sign-in route; a code or device id ever
  appearing in History diffs, logs, stored email copies or `$hidden`-less JSON.

## Constraints found in the code
- `users.email` is NOT NULL UNIQUE (MariaDB 10.4, `utf8mb4_unicode_ci`, so a unique `username` is case-insensitive); must become nullable.
- `AdminAuth` gates every admin page on `TwoFactor::required()` / `passed()`; username accounts get their own gate next to it.
- `admin.staff.` is already in `Permissions::SUPER_ADMIN_ONLY`: reveal / regenerate / unblock / revoke routes under it are super-admin only for free.
  New `admin.device-approvals.` prefix is added to that list.
- Places that print `$user->email` and need a null guard: TOTP setup/recovery pages (email accounts only), Settings mail-test "Me" button,
  proforma / invoice / collated "prepared by", My Account (email field `required`), Staffs list/search.
- Admin login has reCAPTCHA: no browser login testing; covered by tests only.

## Decided (user's words)
1. Username-only staff; super admins stay email-only. Staff sign in with username + password.
2. Then a 6-digit code (fixed per person, stored encrypted, only a super admin can reveal it). Asked at **every** sign-in.
3. If this device is not yet approved for that user: a "Please wait, your login is being approved by an administrator" page that waits on its own
   and redirects to `User::homeUrl()` when approved.
4. Super admin sees full device info, approves or rejects. Rejected = username blocked until a super admin unlocks it.
5. An approved device signs in without approval next time; a user may have several approved devices; any other device needs approval.
6. Email accounts: unchanged ("do not change anything for now").

## Approaches for the device identity
- **A. Random per-browser cookie (recommended).** On the code step the server sets `blv_dev` (httpOnly, secure on https, SameSite=Lax, ~2 years),
  a 40-character random value. The server stores only `sha256(value)` together with the user id, so an approval belongs to one user on one
  browser. Same idea as the existing `blv_2fa` cookie. Cost: clearing cookies, a private window or another browser on the same PC counts as a new
  device and needs approval again.
- B. Browser fingerprint (screen, fonts, canvas). Rejected as the identity: it changes with updates and zoom, collides between identical
  hotel PCs, and is easy to fake. It is only used as extra *display* information for the admin.
- C. Hardware / machine name / MAC via a native agent or client certificates. Rejected: needs software on 100+ PCs and is outside "a web page".

## What the admin will and will not see (honest limits)
Available: time, public IP (server side; the app trusts proxy headers only as configured), browser + version and OS (user agent),
language, timezone, screen size and pixel ratio, platform, CPU core count, device memory (Chrome/Edge only), whether it is the first
request from this browser, how many times this browser asked, and other users already approved on the same browser.
**Not available:** the computer's name (browsers never expose it) and, in practice, the internal address 192.168.x.x (browsers hide it
behind random `xxxx.local` names; we try once and show it only when a real address comes back, otherwise "hidden by the browser").
The admin can type a **label** when approving ("Front desk PC 2") and that label is what the Staffs page shows afterwards, which solves
"which computer is this" better than anything a browser reveals. Browser-reported fields are marked "reported by the browser" because
they can be faked; IP and user agent header come from the server.

## Design
### Data (one migration, also run on `bellevie_claude_test`)
- `users`: `email` nullable; `username` (unique, nullable, stored lowercase, 3-30 of `a-z 0-9 . _ -`), `login_type` (`email` | `username`, default
  email), `login_code` (encrypted, 6 digits), `login_code_set_at`, `blocked_at`, `blocked_reason`, `blocked_by`.
  `login_code`, `login_code_set_at` hidden (`$hidden`, `$historyHidden`). Existing rows stay `email`.
- `user_devices`: `user_id`, `device_hash` (sha256, unique with user), `label`, `status` (pending | approved | rejected | revoked), `requested_at`,
  `expires_at` (pending only), `decided_at`, `decided_by`, `last_seen_at`, `last_ip`, `requests` counter, `info` JSON (the details above).
  Hidden from History diffs (`HistoryRecorder` ignores it; events are logged explicitly instead).
### Sign-in flow (username accounts)
1. Login form: one field "Email or username" (contains `@` = email). A username account that is typed by email, or an email account typed by
   username, is just "Invalid credentials" (a username account has no email login, so there is no weaker route).
2. Password ok -> signed in but gated. **Code screen** (`admin.login-code.*`, outside `admin.auth`, throttled, same look as the 2FA challenge).
   Wrong codes: 5 per session signs out (as today), plus 10 per account per 15 minutes locks the code step for 15 minutes (cache).
3. Code ok -> if the browser's cookie matches an **approved** device for this user: done, `touch` it, go to `homeUrl()`.
   Otherwise create/refresh a **pending** request (one per browser, at most 5 pending per user, expires after 30 minutes) and show the **waiting
   page**, which polls `admin.login-code.status` every 3 seconds (JSON, session-bound, throttled) and redirects on approval; on rejection or
   expiry it says so ("Sign in again to ask again" for expiry).
4. The code is checked before any request is created, so someone with only a stolen password cannot flood the queue.
5. `AdminAuth` keeps all admin pages closed for a username account until the session holds both `code_ok` and `device_ok` for that user id;
   JSON requests get 401 with the redirect, like 2FA. Deactivated or blocked accounts are signed out at the next request.
6. "Remember this device for N days" is **not** offered to username accounts: the approved-device list replaces it. The code is still asked at every sign-in.
### Super admin
- **Pending approvals** page (System menu, `admin.device-approvals.index`, super admin only): cards with the details above; **Approve**
  (optional label) / **Reject** (optional reason). Sidebar badge with the pending count, refreshed by a light poll so a super admin who has the
  panel open sees a waiting colleague quickly. Optional email to super admins is out of scope for v1.
- **Reject** = that device row `rejected` and the username **blocked** (`blocked_at`, reason). Login after a correct password says
  "Your account is blocked. Please contact the administrator." **Unblock** is a button on the Staffs edit page (clears the block; the rejected
  device stays rejected and asks again next time).
- **Staffs create/edit:** "Sign in with" choice (Email | Username). Username: username field, optional contact email (not a login), no TOTP.
  Email: as today. Super admins cannot be username accounts (server-side check as well). The code is generated on create (random 6 digits,
  `random_int`); **Show code** (modal, logged), **Regenerate** (logged, confirm via SweetAlert); the Staffs list shows "Username" badge and "no email".
  Switching type: to email requires an email, clears the code and devices; to username generates a code and clears the TOTP secret.
- **Approved devices** card on the Staffs edit page: label, browser/OS, last IP, last seen, Revoke / Revoke all (revoked = needs approval again).
  Approved devices have **no expiry** (user: "next time from the same device should not be a problem"); the card shows last seen so unused ones
  can be revoked by hand.
- **History** (module `auth`, new action `device_access`): requested, approved, rejected, revoked, revoked-all, blocked, unblocked, code shown,
  code regenerated, wrong code, code locked. The code and cookie values are never written.
- Password reset / change and code regeneration do not touch approved devices (the code and password are still asked at every sign-in).
### Not changed
Email accounts, TOTP setup/challenge/recovery, `two_factor_*` settings, remembered-device cookie `blv_2fa`.

## Tests (`tests/Feature/Auth/`)
Username login happy path; unknown device -> waiting -> approve -> home; approved device skips approval; second device needs approval; reject
blocks, unblock restores; wrong code counts, lockout; email login unchanged; username cannot use email route and vice versa; super admin
cannot be username; code never in History / JSON; only super admin reaches reveal / regenerate / approvals; pending expiry and re-request;
cookie bound to the user (another user on the same browser still needs approval); AdminAuth gating incl. JSON 401; null-email pages render.

## Open question: answered
A per-browser random cookie is accepted as "the device". Consequence: a different browser, a private window or cleared cookies on the same
computer needs a new approval, and nothing hardware-related is read.

## Left to the builder (my calls)
Exact page styling (copy the 2FA pages), poll interval (3 s status, 30 s badge), device-name parsing by a small user-agent parser written in
`App\Support`, pending expiry 30 min, 5 pending devices per user, 10 wrong codes per 15 minutes.
