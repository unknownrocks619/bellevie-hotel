# Client Sheet → Google Sheet push (system → sheet)

Date: 2026-12-15. Follows `2026-12-15-google-sheet-sync-design.md` (sheet → system). Decided with the client's representative in chat; the
service account will be given **Editor** access by the client, so nothing here depends on code for that.

## Intent

Changes staff make to a guest in the Client Sheet (Daily Sheet) are written back into the client's Google Sheet, so the people who still work
in the sheet see them. The admin panel must never wait for Google: a change only drops a small row in an outbox, and a background step
(the scheduler, every 5 seconds) writes it.

## What is sent (only what the Excel sheet has)

| Sheet column | From the system | Notes |
|---|---|---|
| B guest | name | |
| D pax | pax | |
| E company | company name, or INDIVIDUAL | |
| F date from | arrival date | |
| G date to | check-out date | only when checked out; an in-house guest keeps the sheet's `=$B$1`; undoing a check-out puts `=$B$1` back |
| H rent | rate | |
| I days, J total | **never when the cell is a formula** | written (computed) only when the cell is a plain value |
| K resto, L laundry, M other, N payment | charge / payment totals as of today | see "Amounts" |
| O amount due, P status | **never when the cell is a formula** | plain cells get the computed due / DUE or PAID |
| Q rooms status | CHECKIN, CONTINUE, CHECKOUT, RESERVED (the sheet's dropdown) | OVERDUE → CONTINUE, NOT ARRIVED → RESERVED; a custom word that is not in the dropdown is not sent |

Not sent: factures (R), room blocking, deleting a guest, room changes. Columns are individually switchable.

## Amounts

K–N may hold a typed sum (`=46+32+20+24`). When the system's total for the column differs from the sheet:
- plain number or empty → write the new total (clear the cell when it is 0);
- a literal sum → append `+x` / `-x` so the itemisation is kept;
- any other formula → not touched, reported as "Not sent".

## Safety

1. **Three modes** (setting `sheet_push_mode`): Off (default, nothing queued), Preview (queued and processed as a dry run: the history shows
   exactly which cells would change, nothing is written, works with view-only access), On.
2. **Right tab, right row**: the tab is the building's code (BV2 / BV3), matched by title on the spreadsheet's own tab list (never by position);
   the row is found by room number inside the tab's `R.NO.` … `ROOMS OCCUPIED` block, then identity-checked (guest name and arrival date must
   still be what the sheet had at the last pull). A different guest → nothing sent.
3. **Sheet wins on conflict**: a field is written only when the sheet still holds what it held at the last pull (`cs_sync_links.last_state`). If
   someone changed that cell in the sheet meanwhile, the change is not sent and the history says why.
4. **Event driven**: only fields staff touched are considered, so the first edit of a guest does not "fix" unrelated differences.
5. **New guest** in an empty row → whole row written; the row must be empty (no guest, status blank/EMPTY), otherwise nothing is written.
6. Writes are typed cell updates (`updateCells`), never parsed text, so a name like `=1+1` stays text and cell formats are untouched.
7. After a write the link's baseline is updated, so the next pull sees no change; the pull labels that edit "This system".
8. A failed run leaves the outbox rows pending; refusals wait a minute, timeouts retry at the next tick; rows older than 3 days expire.

## History

`cs_sync_runs.direction` and `cs_sync_changes.direction` (`pull` | `push`). A push entry has the cell (`BV2!H24`), what the sheet held
before, what was written, and **who changed it in the system** (`user_id`, `user_name` from the outbox). Kinds: `pushed`, `push_preview`,
`push_skipped` (with the reason), `push_failed`. The history page gets a Pulled / Pushed filter and a "By" column; the guest panel and room
history show both directions.

## Approaches considered

- Write at the moment of the click (inline / `afterResponse`): rejected, a slow Google would slow the admin panel and a failure loses the change.
- Laravel queue worker: rejected, the host has no worker; the scheduler already runs every minute.
- **Chosen:** outbox table + scheduled processor sharing the pull's lock.
- Diff the whole system against the sheet and push everything that differs: rejected (mass-writes on first use).

## Not verified

No access to the real sheet or an editor-level service account here: Google calls are tested with a fake client. The first live run should use
Preview mode.
