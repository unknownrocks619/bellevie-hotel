# Day Close (night audit) for the Client Sheet: design

Short design, written from the conversation of 2026-12-15 (the user asked for it to be built, so there was no separate approval round).

## Why
Today the Daily Sheet recomputes every figure live from the current data. Looking at last Tuesday recalculates it, so an edit made today silently changes a day that was already reported. Hotels close each business day (night audit / end of day): the day's figures are frozen as a snapshot, compared with what the day before closed on, and exceptions are reviewed. Corrections afterwards are visible, not silent.

## Goals
- A setting to switch the automatic close on and choose its time (and the hotel's time zone). When that time passes, the day closes by itself.
- Each close stores a snapshot: rooms, guests, money (billed by type, collected by method, outstanding), per building, and one line per guest.
- **Roll-forward check:** opening balance (frozen from the previous close) + billed today - collected today = expected closing. The real closing is compared with it; any difference means earlier days changed after their close.
- **Exception checks** (no room with two guests, guests who should have left, reserved guests who never arrived, guests who left owing, credits, zero-rate stays, Google Sheet in sync and nothing waiting to be sent).
- Manual correction: close a day by hand, **re-take** the snapshot after fixing the data (reason required, before/after kept), **reopen** a day, add a note, sign it off as reviewed, delete a close.
- A closed day can be compared with live data again ("changed since close": which guests differ and by how much).
- Insights over a date range: occupancy, ADR, RevPAR, revenue mix, collections, outstanding trend, payment methods, buildings, exception rate.
- Permissions per action; clean modern UI in the existing `.cs` style.

## Non-goals
- Edits are **not blocked** after a close: the Google Sheet sync and staff keep working on old dates. A close is a snapshot that never changes by itself and flags drift; it is not a lock. (A lock would break the sync, which writes to past stays.)
- No automatic posting of room charges (the sheet already computes them from dates), no late check-out / early check-in fees, no business-date rollover of the Daily Sheet's default date. These need the client's rules.
- No adjustment entries; corrections are made on the underlying data, then the day is re-taken.

## Approaches considered
1. **Snapshot + drift detection (chosen).** Store the day's figures and guest lines; compare live data against them on demand. Works with a sheet that is still being edited and synced.
2. Hard lock of closed days (refuse writes dated on or before the last close). Rejected: the pull sync and corrections would fail.
3. Append-only ledger of adjustments. Rejected: too heavy for a sheet whose figures are computed, not posted.

## Decisions (mine, to be checked)
- Business date: a close time before 12:00 closes **yesterday**; 12:00 or later closes **today**. The time zone is its own setting (default Africa/Kinshasa); the app itself runs in UTC.
- "Rooms occupied" = rooms with a billable day on the date (their sheet's ROOMS OCCUPIED), so the departing guest's room counts, as on their Excel.
- The automatic close is **off by default**; nothing happens on deploy until someone switches it on.
- Missed days are caught up in order (at most 31), marked `catchup`.
- Guests who left more than 45 days before the date are summed with one SQL query instead of loaded, unless they had a charge or payment that day.

## Permissions
New module `sheet_audit` (Day Close): View (open closes), Create (close a day by hand), Edit (note, re-take, reopen), Delete (delete a close), History; extras `insights`, `review`, `schedule`, `export`. Routes prefix `admin.sheet-audit.`.
