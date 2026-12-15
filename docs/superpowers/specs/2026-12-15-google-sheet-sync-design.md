# Google Sheet sync (Client Sheet) — design

Status: **approved and built (2026-12-15)**. One refinement while building: a field is applied only when the sheet's value changed since the last sync (so a staff correction is not undone every 5 minutes); the sheet wins the next time it changes that field. See AGENTS.md → Google Sheet sync.

## Intent
The client keeps working in their real Google Sheet. The system must follow it: any change made in the sheet shows up on the Daily Sheet, company statements and room map without anyone re-uploading a file. One way only: **sheet → system**.

## Goals / non-goals
- Goals: automatic sync every few minutes, a **Sync now** button, a readable log of what changed, safe on a database that already holds staff-entered data.
- Non-goals: writing back to the Google Sheet; two-way sync; live push (polling is enough); syncing anything outside columns A–R (same rule as the Excel loader).
- Anti-goals: a sync that silently deletes guests, duplicates companies/statuses, or wipes the system because someone cleared the sheet.

## Access (decided)
The sheet is private (Google answers 401 to an anonymous export). So the app signs in as a **Google service account** that the sheet is shared with as *Viewer*.
- Credentials JSON lives **outside the repo**; `.env` holds only its path (`GOOGLE_SHEETS_CREDENTIALS`). Never committed, never shown in the UI.
- Sheet id (`1SDcIDwJEv7uPmlWHKh5j4SAmYfA-F7oer6vyWLovNzg`) is a setting on the Excel Data page.
- The app asks Google Drive to export the whole file as `.xlsx` (read-only scope) and feeds it to the **existing `XlsxReader` → `WorkbookParser`**. No new parsing rules: what loads today loads the same way.
- Signing the request needs no package (RS256 JWT with PHP `openssl`, Guzzle is already installed).

## Approaches considered
1. **Re-run the loader on each export.** Cheap, but the loader never updates existing rows, so later edits would never appear. Rejected.
2. **Google Sheets API cell by cell.** Precise, but a second parser to keep in step with the first. Rejected.
3. **Export as xlsx + one update-in-place sync step on top of the existing parser (chosen).** One parser, one set of rules, small new surface.

## How a row is matched (stable key)
**Building + room number + arrival date (DATE FROM).** A room holds one guest at a time, so this is unique. Guest name, company, pax, rate, dates-to, extras and payment are *editable* in the sheet and update the same stay. A new arrival date in the same room is a new stay. An existing stay in the system with the same room + arrival date (for example loaded earlier from Excel) is **adopted**, never duplicated.

## What the sheet owns for a synced stay
Guest, company, pax, arrival / departure dates, rate, check-out state, Resto / Laundry / Other amounts, the PAYMENT amount and FACTURE numbers. Each is kept as **one sheet-owned line** (charge per kind, one payment, facture rows) that the sync updates in place. Anything staff add in the system (extra charges, extra payments, proofs) is never touched. If staff edit a sheet-owned field in the system, the next sync puts the sheet's value back and records it in the log (my call: the sheet wins, since it is the source).
Companies and statuses use the same spelling-proof matching as the loader, so they are never duplicated.

## Rows that disappear (decided by you)
When a stay the sheet used to have is no longer in it:
- **It was checked out** (last sync saw `CHECKOUT`, or it is already checked out in the system): fine. The stay stays as history, the room shows **empty**, nothing is flagged.
- **It was not checked out** (no CHECKOUT information): the stay is **kept as it is** and a **warning** "Row removed without proper check-out information" is raised: on the Daily Sheet under *Needs attention*, in the sync log, and on the guest panel. Staff resolve it by checking the guest out (or restoring the row in the sheet; the warning clears itself if the row comes back). Nothing is deleted.

## Safety rules (my calls)
- A sync that would remove or flag more than **30%** of the system's synced stays, or finds a tab with no room rows that had some before, is **stopped and reported**, so a cleared sheet or a layout change can't empty the system. Super admin can force it.
- Tabs are buildings (as in the Excel loader). New tabs create buildings/rooms; existing ones are reused.
- Skipped when the exported file is byte-identical to the last one (hash), only one sync runs at a time, each building is applied in its own transaction.
- A room with an overlapping guest, a row without DATE FROM, etc. are **warnings in the log**, never failures of the whole run.
- Never read or store anything outside columns A–R.

## Sync history (kept)
Every change a sync makes is stored, one row per change, and **never pruned** (history is small text; it is the audit trail for "why did this guest change").
- `cs_sync_changes`: run, time, building, room, stay (if any), kind (`created`, `updated`, `adopted`, `checked_out`, `removed_ok` = left after check-out, `removed_flagged` = left without check-out, `restored`, `reverted` = staff edit put back, `skipped`), and for updates the **field, old value → new value** (guest, company, pax, dates, rate, resto, laundry, other, paid, factures, status).
- `cs_sync_runs`: one row for every run that changed something, failed, or was stopped by the safety guard (with counts and the error). Runs that found the file identical to the last one only update "last checked", so the history isn't filled with empty rows every few seconds.
- Where you see it: the Google Sheet card on Excel Data (run list, open a run to see every change, filter by building / room / kind / date, CSV export), a **"Sheet history"** list on each guest's panel and a sync-changes list on the **room history page** (everything the sheet did to that stay). Rooms/stays removed later keep their history.
- Passwords/keys never appear in it; History (System → History) is not used for this because sync is not an admin user action.

## System parts
- Tables: `cs_sync_runs` (when, trigger, status, counts, error), `cs_sync_changes` (the history, see below), `cs_sync_links` (key → stay, last row snapshot, last seen), `cs_sync_warnings` (stay, kind, message, resolved by/at). `cs_charges` / `cs_payments` get a `from_sheet` flag.
- Services: `GoogleSheetFetcher` (token + export), `SheetSync` (diff + apply, reusing `SheetSeeder` helpers), command `sheet:sync` scheduled every 5 seconds with a one-call "has it changed?" check first (needs the existing scheduler cron).
- UI: Excel Data page gets a **Google Sheet** card (sheet id, connected / error status, last sync, Sync now, run history with the list of changes); Daily Sheet *Needs attention* shows the removal warnings.
- Permissions: `sheet_data` extras `sync` (run Sync now) and `connect` (change the sheet id); warnings visible to anyone who can open the Daily Sheet; resolving needs `sheet.status`.
- Tests with a fake fetcher (including that every change is recorded with old → new values and nothing is pruned) and a made-up workbook: edit, new row, removal after checkout, removal without checkout (warning), row returns, adoption, no duplicates, the 30% guard, staff-added lines untouched, permissions.

## What you need to do on Google's side (one time)
1. In Google Cloud, create a project, enable the **Google Drive API**, create a **service account** and download its JSON key.
2. Share the Google Sheet with the service account's email address as **Viewer**.
3. Put the key file on the server outside the web folder and set `GOOGLE_SHEETS_CREDENTIALS=/path/to/key.json` in `.env`.
Until this is done I can build and test everything with the fake fetcher, but not run a real sync.

## Open / left to the builder
- Whether every tab of this Google Sheet is a building (it should be the same layout as the Excel file; the first real preview will confirm).
- Exact wording of the warning and the log entries.
