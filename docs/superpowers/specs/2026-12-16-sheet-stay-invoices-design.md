# Invoices for daily-sheet guests (design, 2026-12-16)

Status: **approved (2026-12-16)**. Built the same day.

## Why

The guest panel on the Daily Sheet records payments but cannot issue an invoice. Today a sheet stay can only be billed on a
collating company's invoice from Company Statements. Guests with no company, or with an individually billed company, can't be
invoiced at all. The `Factures` list is typed reference numbers only.

## Goals

- From the guest panel: generate, open, print, download and email invoices for a stay.
- A stay can have **several invoices**, each covering items not billed yet, including a split between its own invoices and a
  company's collated invoice.
- **Record payment** can settle a chosen invoice.
- Nothing is ever billed twice.

Not wanted: free-amount invoice lines, splitting one charge by hand, editing an issued invoice, locking a stay, any change to
website bookings (still one invoice each) or to factures.

## Approaches considered

| | What | Trade-off | |
|---|---|---|---|
| A | A guest's own `INV-` invoice from the panel | Most work: list, PDF, email and Normalisée must handle an invoice with no booking | **Picked** |
| B | Button only for collating companies | Small, but individual guests still get nothing | No |
| C | Put individual guests on a "collated" invoice | That invoice is built around a company | No |

What each invoice holds: **tick unbilled items** (picked) rather than a typed amount, so lines always match the sheet.

## How it behaves

### What can be billed
A stay that is in the house or checked out (not reserved, not cancelled).

- **Room days:** one line, from the first unbilled day up to a chosen date (default: today, or the check-out day). Days are
  billed in order with no gaps, and counted the way the sheet counts them.
- **Charges:** each restaurant / laundry / other entry with its own tick. Unbilled = its amount minus what was already billed
  from it, so an entry the Google Sheet raises later (`=46+32` → `=46+32+10`) offers only the extra 10.

### Who is billed
| Stay's company | Panel offers | Billed to |
|---|---|---|
| None | New invoice | the guest |
| Individual invoices | New invoice | the company |
| Collated and individual | New invoice, or Add to company invoice | the company |
| Collated only | Company invoice | the company |

"Company invoice" is the existing collate dialog opened with this guest. It takes everything still unbilled on each ticked
stay (no per-item ticking there).

### Money and tax
Sheet prices are without TVA: TVA is added on top, with the existing "prices already include TVA" switch per invoice. A company
whose exemption is in order gets 0 TVA, and staff confirm the company pays (same tick as for bookings).

### Invoice record
`invoices.type = 'stay'` (shown as "Guest stay"), no booking or lead, linked through `invoice_stay`. Same `INV-YYYY-0001`
numbering. Issue date, notes, terms, optional Normalisée number (only once the stay has a payment) and "Email it after
generating", as elsewhere. Its own print / PDF page (guest or company as Bill To, lines, TVA, paid, balance).

### Panel
A new **Invoices** section under Payments: each invoice with number, total, paid / part paid / unpaid and Open, PDF, Email,
Delete; then the unbilled total and the New invoice button (hidden when nothing is unbilled). If the sheet's figures for billed
items changed since (rate corrected, charge lowered or removed), the section says so; delete and reissue to fix.

### Record payment against an invoice
The guest payment dialog (ledger cash icon, status menu, panel) gets an optional **Against invoice** choice listing the stay's
invoices that still ask for money, one-guest and collated alike. Picking one fills in the amount, which may not exceed what that
invoice still asks of this stay. The payment is saved with `cs_payments.invoice_id`. The company statement's existing
"Against invoice" also lists the company's one-guest invoices. The ledger's cash icon stays visible while an invoice asks for
money, even if the sheet says PAID (the invoice includes TVA; the sheet price doesn't).

**Which invoice a payment counts on:** payments recorded against an invoice go to it; all other money on the stay goes to the
oldest invoice first. One shared calculation replaces the three places that do `min(invoiced, paid)` today, so one payment can
never show as paying two invoices.

### Delete
Same rule as now: soft delete, number never reused, its items become unbilled again, and it is refused while the invoice shows
money paid (remove the payment first). A stay with an invoice can't be removed.

## Changes to what exists
- `invoice_stay` also stores what it billed: `days`, `room_amount`, `charges` (charge id → amount), all in sheet prices.
  Migration backfills issued collated invoices from their items and the charges that existed then. Run it on the test DB too.
- A collated invoice picks up stays with something unbilled (today: stays on no invoice), and bills only that.
- Company Statement: "Invoiced" = nothing left to bill; "Not invoiced" includes part-invoiced stays, with a "Part invoiced" pill.
  An in-house guest already on a company invoice will show the later days as not yet invoiced (today they are never billed).
- Invoices list: the new type in the filter, search by guest name, room in the Booking column, payment columns and CSV.
- `Invoice::normaliseeBlocker()` must require a payment for a guest-stay invoice (today it would allow one with none).
- `InvoiceMailer` handles the new type: company address if billed to a company, else the stay's email; blank can be typed.

## Permissions
New Invoices extra **`invoices.stay_create`** ("Invoice daily-sheet guests"), granted by migration to staff with
`invoices.collate`; front desk staff without it need it ticked. Seeing the panel section: `invoices.view` or `stay_create`.
Open / PDF: `invoices.print`. Email: `invoices.email`. Delete: `invoices.delete`. Company invoice: `invoices.collate`.
Normalisée: `invoices.normalisee`. Choosing an invoice when recording a payment needs only the existing payment permission.

## Constraints
No native dialogs (`data-confirm` / `appConfirm()`). Don't touch the dashboard files another session is editing. No calls to
the real Google Sheet. No commit unless asked.

## Tests
`tests/Feature/Sheet/SheetStayInvoiceTest.php`: each row of the "Who is billed" table; permissions; split across two invoices
and nothing twice; raised and lowered charges; gross / net / exempt TVA; payment against an invoice and oldest-first; delete and
its refusal; collated invoice after a guest invoice; backfill; Normalisée blocker. Existing Sheet and Invoices tests pass.

## Left to the builder
Class layout (likely a `StayInvoice` service beside `CollatedInvoice` owning "what is unbilled" and "what is paid"), dialog and
page markup, and the AGENTS.md section.
