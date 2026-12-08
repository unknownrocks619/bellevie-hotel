# Payments, Normalisée, Invoices menu and Companies — design

Date: 2026-12-08 · Status: approved questions settled, awaiting approval of the doc

## Intent

The hotel must be able to prove every payment it records and keep its own invoices in step with the official
DGI "facture normalisée" (e-MCF, https://edef.dgirdc.cd/esfe/pos). Corporate clients are billed either per stay,
or once for a period ("collated"), or both. Today a booking has one payment status + method, one internal invoice,
no link to the official invoice and no notion of a company.

## Goals

1. **Payments with evidence.** A booking holds several payments (partial payments add up). Each payment has an amount,
   date, method and the fields that method needs; required fields and proof are enforced.
2. **Normalisée.** After check-out, "Send to Normalisée" opens the DGI site in a new tab and asks for the official
   invoice number (unique). Works with or without our internal invoice; the internal invoice form also takes the number.
3. **Invoices menu.** One list of every invoice (internal booking invoices, lead invoices, Normalisée-only records,
   collated invoices) with filters, insights and alerts; a **Collate invoice** action.
4. **Companies** (System → Companies, CRUD) with an invoice type and collation schedule; bookings can be linked to one.
5. **Permissions** for every new action, including amending a Normalisée number.
6. Clean, modern, interactive UI in the existing admin style (bk-/iv- style scoped CSS, SweetAlert helpers).

## Non-goals

- No API integration with DGI e-MCF: staff create the official invoice on the DGI site by hand and type its number back.
- No accounting ledger, no multi-currency payments (payments are in the hotel currency, setting `currency`).
- No automatic emailing of collated invoices to companies (they are printed / downloaded).

## Anti-goals

- A stay must never be billed twice without the user explicitly choosing it (collate mode A is a deliberate choice).
- Recording a payment must never silently change booking amounts or break the invoiced lock.
- Proof files must never get a public URL.

## Approaches considered (invoice side)

1. **One `invoices` table for everything** — add `type` (internal | normalisee | collated), `normalisee_number`,
   `company_id`, period, and an `invoice_booking` link table. **Chosen** by the user: one list, one lock rule,
   one soft-delete/history/PDF path. Cost: code that assumes "one booking per invoice" must be adjusted carefully.
2. Separate `normalisee_records` and `collated_invoices` tables — safer for current code, but the list must union
   three sources and the lock check looks in three places.
3. Normalisée number as a booking field + separate collated table — fewest tables, but Normalisée-only bookings
   don't appear as invoices without special handling.

Payments go in their own `booking_payments` table regardless.

## Design

### 1. Payments (`booking_payments`)

Columns: `booking_id`, `amount` (decimal 12,2, > 0), `paid_at` (date), `method`, `reference` (the method's main
number, indexed for search), `bank_name`, `account_holder`, `details` (JSON for the remaining method fields),
`proof_public_id` / `proof_name` / `proof_mime` / `proof_bytes`, `created_by`, soft deletes + `deleted_by`.

Methods and fields (`BookingPayment::METHODS`, one definition drives validation, the form and the display):

| Method | Fields (* = required) |
|---|---|
| Cash | Voucher / receipt number*, proof* |
| Cheque | Cheque number*, bank name* (text), account owner*, cheque date*, proof* |
| Card | Bank* (from Settings list), auth code*, last 4 digits (optional), proof (optional) |
| Virtual card | Transaction ID*, transaction date*, card holder name*, proof (optional) |
| Bank transfer | Received into* (hotel account from Settings list), sender name*, sender bank*, transfer reference*, transfer date*, proof* |
| Other | Reference*, note*, proof (optional) |

"Online wallet / gateway" from the old list stays readable on old bookings but is not offered for new payments
(*my call*: the user's list doesn't include it; Virtual card covers it).

**Proof:** PDF / JPG / PNG / WebP / HEIC, ≤ 10 MB, stored as a **private** Cloudinary asset
(`{upload_folder}/payment-proofs/{year}`), opened through a 5-minute signed URL — same pattern as inventory receipts
(`ReceiptStore`); a shared private-file helper is fine.

**Payment status** (`bookings.payment_status`) becomes derived whenever the booking has payments:
sum = 0 → Unpaid, 0 < sum < total → Partial, sum ≥ total → Paid. **Refunded** stays a manual flag
("Mark refunded", needs `bookings.payment_refund`). Bookings with no payment rows keep their old manual status and
method (shown as "Recorded before payment details"). `payment_method` on the booking = method of the latest payment
(kept for the list / export / filters).

**Booking page Payment card** (redesign): summary bar (total · paid · balance, progress bar, status pill), a list of
payments (method icon, amount, date, reference, bank, proof link, who recorded it), "Record payment" opens a modal with
a method picker as cards and only that method's fields, amount prefilled with the balance.

**Payments after invoicing:** allowed — payments don't change booking amounts,
so `payment_status` is added to `Booking::EDITABLE_WHEN_INVOICED`; deleting a payment on an invoiced booking is
super admin only.

**Permissions** (bookings extras): `payment_record` (Record payments; replaces the `edit` mapping of
`admin.bookings.payment`), `payment_delete`, `payment_refund`, `payment_proof` (open proof files). Migration grants
`payment_record` + `payment_proof` to staff who had `bookings.edit`.

### 2. Settings → Payments tab

- **Banks** list (`payment_banks`, JSON): name, plus optional account name / account number / SWIFT for the hotel's
  own accounts. Card payments pick a bank from it; bank transfers pick "Received into" from it.
  Add / edit / remove like the no-show reasons list. At least one bank must exist before Card / Bank transfer can be
  recorded (the modal says so with a link to Settings if the user may edit settings).

### 3. Companies (System → Companies)

Table `companies` (sidebar: System → Companies, as asked): `name`* (unique), `legal_name`, `tax_number` (labelled with `Setting::vatLabel()` like other
tax-number fields), `rccm`, `id_nat` (DRC registration numbers, optional), `address`, `city`, `country`,
`contact_name`, `email`, `phone`, `notes`, `invoice_type` (`individual` | `collate` | `collate_individual`,
default individual), `collate_day`, `last_collated_until`, `is_active`, soft deletes.

"Collate invoice" flag = `invoice_type` is `collate` or `collate_individual` (not a separate column).

- List: name, invoice type pill, bookings this month, balance due, last collated period, next due (red when overdue).
- Create / edit form with an **insights panel** on the edit page: bookings (this month / this year), revenue,
  outstanding balance, queued bookings, last collated invoice (+ Normalisée number), collation status
  (on time / due / overdue) with a "Collate now" button, recent invoices.
- Contact fields follow the masking rules (`Contact::*`, `guests.see_contacts`).
- Permission module `companies` (view / create / edit / delete / history), group "System".

**Booking ↔ company:** `bookings.company_id`. A Select2 search picker ("Company — optional") right after the guest
details on the booking create / edit form and on the booking page's Guest card (editable until invoiced).
*My call:* when the guest's previous booking had a company, it is prefilled.

### 4. Invoice actions on the booking page (after check-out)

What the Invoice card offers depends on the booking's company:

| Company invoice type | Buttons |
|---|---|
| none / Individual | Generate invoice · Send to Normalisée |
| Collate | Add to queue (or "In queue · Remove from queue") |
| Collate with individual | Generate invoice · Send to Normalisée · Add to queue |

- **Add to queue:** sets `bookings.collate_queued_at` / `collate_queued_by`. Does not lock the booking. Removed
  automatically when the booking is invoiced individually; restored when a mode-B collated invoice is deleted.
- **Send to Normalisée:** opens the DGI URL (setting `normalisee_url`, default https://edef.dgirdc.cd/esfe/pos) in a
  new tab and opens a modal: Normalisée invoice number* (unique), Normalisée invoice date* (default today).
  Saving creates an `invoices` row of type `normalisee` for the booking (no INV number), which **locks the booking**
  like an internal invoice. If the booking already has an internal invoice, the number is added to that invoice instead.
- **Generate invoice** (existing modal) gets an optional "Normalisée invoice number" field. If a Normalisée-only row
  exists, generating the internal invoice upgrades that row to `internal` (keeps the number) rather than creating a
  second invoice. One active invoice per booking stays the rule for individual invoices.
- After a number is recorded the card shows a row: `INV-2026-0012 · Normalisée 0123456789 · date · by`.
- **Amend Normalisée number** (pencil next to it) needs `invoices.normalisee_amend`; every change is in History.

### 5. Invoices data model changes

`invoices` gains: `type` (internal | normalisee | collated, existing rows → internal), `number` nullable
(Normalisée-only rows have none; display falls back to the Normalisée number), `normalisee_number` (nullable),
`normalisee_date`, `normalisee_by`, `normalisee_at`, `company_id`, `period_from`, `period_to`, `collate_mode` (A/B).

**Uniqueness:** `normalisee_number` unique among non-deleted invoices (checked in validation inside a transaction with
a lock; MySQL unique index can't ignore soft-deleted rows, so a generated column `normalisee_active` =
number when `deleted_at` is null carries the unique index). *My call:* a deleted invoice's number may be reused,
with a warning that it was on deleted invoice X.

`invoice_booking` (invoice_id, booking_id, amount snapshot): every booking an invoice covers. Existing booking
invoices are backfilled. **Lock rule:** a booking is invoiced when any non-deleted invoice links to it through
`invoice_booking`. `Booking::invoice()` (the booking's own individual invoice) stays for existing code;
`Booking::isInvoiced()` / `assertNotInvoiced()` use the link table and name the locking invoice.
Lead invoices (no booking) are unchanged and appear in the list as "Internal · lead".

### 6. Collated invoices

"Collate invoice" button on the Invoices page (and "Collate now" on a company / alert) opens a two-step dialog:

1. Company (picker, only collate types), period: start month → end month (default: month after the last collated
   period → last month), **Include**: (B) "Queued bookings only" or (A) "All the company's bookings in the period",
   defaulting to B for `collate` and A for `collate_individual`.
2. Preview: the matching **checked-out** bookings (check-out date inside the period) with checkboxes, reference,
   guest, dates, total, paid, and a tag when the booking already has an individual invoice (A only) or is already
   on another collated invoice (always excluded, shown greyed). Totals update live. Issue date, notes, terms,
   optional Normalisée number.

Generating creates one `internal`-numbered invoice of type `collated` (`INV-YYYY-NNNN`), one line per booking
(booking ref, guest, room, dates, nights, amount before tax), discount = sum of booking discounts, tax = sum of
booking tax, total = sum of booking totals (*my call*: individually invoiced bookings in mode A use their invoice's
total). Linked bookings are locked; queued ones leave the queue; the company's last collated period moves to
`period_to`. Printable page + dompdf PDF stored privately (same as lead invoices). Payments shown on it: paid so far
and balance (from the bookings' payments). Deleting it (soft) unlocks the bookings, re-queues mode-B ones and resets
the company's last collated period to its previous collated invoice.

### 7. Invoices menu (`admin.invoices.*`)

Sidebar: Reservations → **Invoices**, under All Bookings (*my call*), with a red count of collations overdue.

**Insights strip** (each tile is clickable and applies the matching filter):
invoiced this month (amount + count, vs last month) · missing Normalisée number · bookings checked out but not
invoiced or queued · queued for collation · balance due on invoiced bookings.

**Alerts:** "Collation due" cards per company whose collation is due / overdue, with **Collate now**.

**List** columns: Invoice (INV number, or Normalisée number for Normalisée-only) · Type pill (Internal / Normalisée /
Collated / Lead) · Normalisée number (or "Missing" + add button when permitted) · Booking (ref, or "N bookings" for
collated) · Company / guest · Payment type (methods of the payments; "Several") · Payment date (latest) ·
Invoice date · Created (date + by) · Total · row menu (open / print, PDF, add / amend Normalisée number, delete).

**Filters** (GET, remembered by `RememberListPreferences`): search (INV / Normalisée number, booking ref, guest,
company), type, Normalisée (has number / missing), company, payment method, invoice date from–to, created by,
deleted (super admin). Tabs: All · Internal · Normalisée · Collated · Missing Normalisée. CSV export of the filtered list.

### 8. Permissions

New module `invoices` (group "Reservations", label "Invoices"): `view`, `delete`, `history`; extras:
`collate` (generate collated invoices), `normalisee` (send to Normalisée / record a number),
`normalisee_amend` (change a recorded number), `export`, `print` (open / PDF of collated invoices).
Booking-page Generate / print / delete of individual invoices keep their existing `bookings.invoice_*` extras;
"Add to queue" needs `bookings.invoice_create`. New module `companies` (CRUD + history). Nothing new is granted to
existing staff except the payment migration in §1.

### 9. History, tests

All writes go through `RecordHistory`; proof file ids hidden (`historyHidden`). Tests (feature): payment validation
per method, derived status, proof upload (fake store), Normalisée record / unique / amend permission, lock via
link table, queue behaviour per company type, collate modes A/B, delete collated invoice, invoice list filters,
company CRUD + permissions.

## Decided with the user

- **Collation schedule:** `companies.collate_day` (1–28, day of the month the previous period's collated invoice is
  due by) and `companies.last_collated_until` (date, end of the last collated period, kept by the system; editable
  once when a company is created, for companies already billed by hand). A collate company is **Due** from the 1st
  and **Overdue** after its collate day, while last month isn't covered.
- **Payments after invoicing:** allowed (they don't change booking amounts); `payment_status` joins
  `Booking::EDITABLE_WHEN_INVOICED`. Deleting a payment on an invoiced booking is super admin only.

## Calls made by Claude (check these)

- "Online wallet / gateway" is no longer offered for new payments; "Other" (reference + note) stays.
- Proof required for cash, cheque **and bank transfer**; optional for card, virtual card, other.
- Payment status is derived from payments; Refunded stays manual (`bookings.payment_refund`).
- Send to Normalisée locks the booking like an internal invoice; Generate invoice later upgrades that same row.
- A deleted invoice's Normalisée number may be reused, with a warning.
- Collated invoice lines use booking amounts, or the individual invoice's total for bookings already invoiced (mode A).
- Invoices sit under Reservations in the sidebar and permissions; Companies under System.
- The guest's previous company is prefilled on a new booking.
