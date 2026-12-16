# Daily-sheet stay invoices Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** From the Daily Sheet guest panel, issue several invoices per stay (only items not billed yet) and settle a chosen invoice when recording a payment.

**Architecture:** One service, `App\Services\StayBilling`, owns "what is billed / unbilled" and "which invoice a payment counts on". `invoice_stay` remembers what each invoice billed. A guest invoice is `invoices.type = 'stay'` and reuses the existing `admin.invoices.*` show / PDF / email / delete routes.

**Tech Stack:** Laravel 11, Blade, Bootstrap 5, dompdf, PHPUnit on `bellevie_claude_test`.

**Spec:** `docs/superpowers/specs/2026-12-16-sheet-stay-invoices-design.md`

**Execution:** native, in this session. No commits (the user hasn't asked). Don't touch `DashboardController`, `admin/dashboard.blade.php` or the dashboard service.

## Global Constraints
- Sheet prices are without TVA; TVA on top unless `prices_include_tax`; 0 for a company with a ready exemption.
- Numbers `INV-YYYY-0001`; soft delete; never reused. Delete refused while the invoice shows money paid.
- Permission `invoices.stay_create`; open/PDF `invoices.print`, email `invoices.email`, delete `invoices.delete`.
- `data-confirm` / `appConfirm()` only. No Google calls.
- Blade: a directive glued to a word or to `@endif` is not compiled; separate with a space.

## Review Focus
- Two submits of the same invoice: the second is refused, nothing billed twice.
- A billed charge lowered or removed afterwards: no negative line, the panel warns.
- One payment bigger than the oldest invoice: the rest counts on the next, never on both.
- Rate or arrival date corrected after billing: unbilled never negative.
- A user without invoice permissions: no section, POST is 403.

---

### Task 1: Billing records and `StayBilling`
**Files:** Create `database/migrations/2026_12_16_000001_add_stay_invoices.php`, `app/Services/StayBilling.php`; Modify `app/Models/Sheet/Stay.php` (`invoices()` pivot columns), `app/Models/Invoice.php` (`TYPES['stay']`, `stayRemaining`, `paidSummary`, `normaliseeBlocker`, `adminUrl`); Test `tests/Feature/Sheet/StayBillingTest.php`.

**Interfaces (produces):**
- Pivot `invoice_stay`: `amount`, `days` int, `room_amount` decimal, `charges` JSON `{chargeId: sheetAmount}`.
- `StayBilling::billed(Stay): array{days:int, room:float, charges:array<int,float>}`
- `StayBilling::unbilled(Stay, ?Carbon $upTo = null): array{days:int, from:?Carbon, to:?Carbon, room:float, charges:list<array{id,kind,date,description,amount}>, total:float}` (all in sheet prices; `$upTo` bounds room days only; charges dated after today are left out)
- `StayBilling::warnings(Stay): list<string>`
- `StayBilling::paidByInvoice(Stay): array<int,float>` (payments with `invoice_id` first, the rest oldest invoice first, capped at `pivot.amount`, `paid_on <= today`)
- `StayBilling::openInvoices(Stay): Collection<array{id:int, number:string, remaining:float}>`
- Migration also: backfills existing rows from `invoices.items` (days = item `duration`; charges = the stay's charges created and dated no later than the invoice), grants `invoices.stay_create` to staff with `invoices.collate`, seeds email template `invoice_stay`.

- [ ] Tests: `unbilled` for a fresh stay (days × rate + charges); after attaching a pivot row, only later days and new / raised charges remain (charge 46 billed, now 56 → 10); lowered charge and lowered rate → nothing negative and `warnings()` non-empty; `paidByInvoice` with invoices 100 + 100 and a general payment 150 → 100 / 50; a payment with `invoice_id` = second goes there first.
- [ ] Run `php artisan test tests/Feature/Sheet/StayBillingTest.php` → FAIL (class missing).
- [ ] Implement; run the migration on the test DB: `DB_DATABASE=bellevie_claude_test php artisan migrate --path=database/migrations/2026_12_16_000001_add_stay_invoices.php --force`.
- [ ] Tests PASS.

### Task 2: Issue, open and delete a guest invoice
**Files:** Create `app/Http/Controllers/Admin/StayInvoiceController.php`, `resources/views/admin/invoices/stay.blade.php`; Modify `app/Services/StayBilling.php`, `app/Services/CollatedInvoice.php` (`stayTaxRate(?Company)`), `routes/invoices.php`, `app/Support/Permissions.php`, `InvoiceController` (show, pdf, destroy, search, list), `InvoicePdf::render`, `admin/invoices/index.blade.php`, `StayController::destroy`, `SheetSeeder` removal keep rule; Test `tests/Feature/Sheet/SheetStayInvoiceTest.php`.

**Interfaces:**
- `POST admin.invoices.stay-store` `/invoices/stay/{stay}`: `issue_date`, `room` bool, `upto` date, `charge_ids[]`, `prices_include_tax`, `notes`, `terms`, `normalisee_number`, `normalisee_date`, `exempt_consent`, `email_after`, `_back`.
- `StayBilling::issue(Stay, array $data, User): Invoice` (locks the stay; `ValidationException` when nothing is ticked, the stay is reserved / cancelled, or the company is `collate` only).
- Invoice: `type='stay'`, `company_id` or null, `booking_snapshot` = guest name / email / phone / room label / stay id, `items` lines like the collated ones plus `category` `room|resto|laundry|other`.

- [ ] Tests: guest with no company gets `INV-` invoice (totals net + TVA; gross switch; exempt company needs consent and gives 0); individual company → `company_id` set; `collate` company refused; split: room first, charges second, third refused "nothing left"; print page and PDF show lines and balance; delete frees items; delete refused with a payment; stay delete refused; Normalisée refused without a payment; Invoices list shows guest and room; no `stay_create` → 403.
- [ ] Run → FAIL. Implement. Run → PASS.

### Task 3: Panel "Invoices" section
**Files:** Create `resources/views/admin/sheet/_panel-invoices.blade.php`; Modify `_panel.blade.php`, `StayController::show`, `admin/sheet/index.blade.php` (delegated JS: live total, composer button), `Admin/Sheet/ReturnsToSheet` use in `InvoiceController::destroy`.

- [ ] Tests (in `SheetStayInvoiceTest`): panel lists invoices with paid state and shows "New invoice" only when something is unbilled; company `collate` shows the statement link instead; `collate_individual` shows both; warning text after a charge is lowered; no permission → no "Invoices" heading.
- [ ] Run → FAIL. Implement. Run → PASS.

### Task 4: Record payment against an invoice
**Files:** Create `resources/views/admin/sheet/_pay-invoice.blade.php`; Modify `LedgerController::storePayment`, `_stay-pay.blade.php`, `_panel.blade.php` (`data-pay`), `index.blade.php` (`payCfg`, cash icon), `SheetService::stays` (eager load `invoices`), `CompanyStatementController` (`show`, `storePayment` include `type='stay'`).

**Interfaces:** `data-pay` gains `invoices: [{id, number, remaining}]`; the form posts `invoice_id`.

- [ ] Tests: payment with `invoice_id` saved and invoice shows paid; more than `remaining` refused (`payment` bag); an invoice of another stay refused; ledger row has the invoice in `data-pay` and keeps the cash icon when the sheet says paid; company statement pays a `stay` invoice.
- [ ] Run → FAIL. Implement. Run → PASS.

### Task 5: Collated invoice and statement use what is unbilled
**Files:** Modify `CollatedInvoice` (`stayLine`, `stayQuery`, `preview`, `create` pivot), `InvoiceController::collatePreview`, `CompanyStatements::rows`, `CompanyStatementController` (`rowMatches`, `invoiceStayIds`, `?collate_stay=` opens the dialog), `admin/sheet/company.blade.php`.

**Interfaces:** `CompanyStatements::rows` adds `invoices` (collection), `unbilled` float, `billing` `none|part|full`; `invoiced` tab = `full`, `uninvoiced` = not `full`.

- [ ] Tests: after a guest invoice for the room, the collated invoice bills only the charges; an in-house stay collated up to today offers the next day tomorrow; statement shows "Part invoiced"; nothing left → not listed.
- [ ] Run → FAIL. Implement. Run `tests/Feature/Sheet tests/Feature/Invoices` → PASS.

### Task 6: Email a guest invoice
**Files:** Modify `InvoiceMailer` (`STAY` kind, recipient, data, defaults), `InvoiceEmailController` (save address), `_email-composer.blade.php` wording.

- [ ] Tests (`Mail::fake` as in `InvoiceEmailTest`): composer opens with the stay's email; company invoice goes to the company; no address → typed one is used; send records an `InvoiceEmail`.
- [ ] Run → FAIL. Implement. Run → PASS.

### Task 7: Docs and full check
- [ ] AGENTS.md: short section "Invoices for daily-sheet guests (2026-12-16)".
- [ ] `php artisan test` → all PASS (compare with the baseline); `node --check` the sheet page script; render the panel and the invoice page and look at them.
