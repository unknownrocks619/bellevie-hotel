# Client Sheet (front-desk register) — design

Branch `binod/feature/client-sheet`. Source: the client's Excel workbook (`client sheet.xlsx`, one tab per building, one block per floor, one row per room).

## Why
The front office tracks who is in which room, what each guest owes (room + restaurant + laundry + other), what was paid and which official receipt ("facture") numbers were issued, in Excel. Long-stay company guests (TMB: 36 of ~90 rows) are invoiced monthly and settled in lumps, so the sheet is hard to trust: balances are hand-typed sums (`=37+30+28…`), check-in/out status is typed by hand, and nothing says who is overdue to leave. They want the same view, automated.

## Goals
- Buildings → floors → rooms setup, separate from the existing website rooms/bookings.
- A daily sheet that looks like their sheet (building tabs, floor blocks, same columns) but is computed.
- Per-stay charges and payments recorded as entries, not formulas; running balance and PAID / DUE derived.
- Several facture numbers per stay; company statements for month-end settlement, including one payment spread over many stays.
- "Needs attention": overdue check-outs, arrivals not checked in, credits and balances.

## Non-goals
- No link to the website `rooms` / `bookings` / `invoices` tables (explicit instruction: separate). Companies are the only shared table (the COMPANY column is the existing Companies list).
- No payment proofs, no PDF/email in this first cut. No xlsx import (no spreadsheet library installed).

## Decisions made with the user
- Buildings belong to the hotel name from Settings (shown as the parent heading; no company table).
- A floor can only exist inside a building. "Generate floors": starting floor number + how many, in one go.
- Rooms belong to a floor and carry free tags (e.g. "Double bed").

## My calls (change if wrong)
- Tables prefixed `cs_`; routes `admin.sheet.*` (daily work, permission module `sheet`) and `admin.sheet-setup.*` (buildings, floors, rooms, tags; module `sheet_setup`).
- Day counting follows their sheet: days = to − from + 1 (arrival day and the as-of day both count), setting `sheet_inclusive_days` (default 1; 0 = nights).
- Row status is derived, not typed: Arrival (from = day), Continue, Departing / Checked out (on the day), plus Overdue and Not arrived.
- Payments: one `cs_payments` row + allocations to stays (a stay payment has one allocation; a company payment fills oldest stays first, editable). Methods reuse `BookingPayment::METHODS` labels.
- Factures are free references (number, note) per stay; not tied to Normalisée records.

## Approaches considered
1. Extend `bookings`/`rooms` (rejected: user wants it separate; website bookings have a different lifecycle).
2. Separate `cs_*` module with its own ledger of charges and payments (chosen).
3. Import the xlsx and keep it as a read-only report (rejected: does not remove the manual work).

## Data
`cs_buildings`, `cs_floors` (unique building+number), `cs_rooms` (unique building+number, status active|blocked + reason, default rate), `cs_tags` + `cs_room_tag`, `cs_stays` (room, guest, company, pax, arrival, planned departure, status reserved|in_house|checked_out|cancelled, checked_out_on, rate), `cs_charges` (kind resto|laundry|other, amount, date), `cs_payments` + `cs_payment_allocations`, `cs_factures`.
