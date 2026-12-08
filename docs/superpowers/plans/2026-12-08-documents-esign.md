# Documents and e-signature Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A CRM → Documents section where staff upload a PDF, mark signature boxes, and get it signed by one person online (emailed link + separate 6-digit code), by email attachment, or in person — with versions, a signed PDF in private Cloudinary storage, and a full History trail.

**Architecture:** Five tables (`documents`, `document_versions`, `document_requests`, `document_signatures`, `document_emails`) behind an admin controller set under `App\Http\Controllers\Admin\Documents\*` and a public `Frontend\DocumentSignController`. PDFs are normalised in the admin's browser with pdf-lib, checked and stamped on the server with FPDI (`App\Services\Documents\DocumentStamper`, the one class to swap for a Node implementation later), and stored privately through `DocumentFiles`. Mail goes through `DocumentMailer`, which masks the code in stored copies and in the Sent-folder copy.

**Tech Stack:** Laravel 11, Blade, Bootstrap 5, MySQL, `setasign/fpdi` + `setasign/fpdf`, dompdf (existing), Cloudinary SDK (existing), CDN: pdf.js 3.11.174, pdf-lib 1.17.1, signature_pad 4.1.7.

**Spec:** `docs/superpowers/specs/2026-12-08-documents-esign-design.md`

## Global Constraints

- One signer per document. Every signature records **name, company name, title, date** (all required).
- The 6-digit code never expires. **5 wrong attempts lock the request** (`status = locked`); staff must resend.
- Link expiry = setting `document_link_days` (integer 1–90, default 14). Resend creates a **new token and new code**; every earlier request of the document becomes `replaced`.
- Code: `str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT)`, stored with Laravel's `encrypted` cast, listed in `$historyHidden`. Visible only to a super admin (document page) and in the signer's inbox. The code email is CC'd as normal; its `document_emails` copy and its Sent-folder copy show `••••••`.
- Token: `Str::random(64)` emailed; only `hash('sha256', $token)` stored (`token_hash`).
- Document title ≤150, description ≤500, PDF upload ≤20 MB (`max:20480`), paper copy PDF/JPG/PNG ≤20 MB.
- Signed = locked: no upload, box, send, edit or delete; a super admin may delete.
- Only the current version can be sent / signed / downloaded by staff; older versions open for super admin only.
- Cloudinary: private (`type=private`), `resource_type=raw` for PDFs, folder `{upload_folder}/documents/{year}`; links via `privateDownloadUrl`, 300 s.
- Categories setting `document_categories` (JSON list), default `["Conference contract","Event agreement","Supplier agreement","Other"]`.
- Permission module `documents` (group CRM, label "Documents", `self::CRUD`, routes `admin.documents.`), extras `send` "Send for signature", `record` "Record signed copies", `download` "Download signed PDFs" — not granted to existing staff.
- Admin views extend `layouts.admin`, scoped CSS prefix `.dx-*`, gold `#C9A227` / navy `#0D1B2A`, no flash boxes (layout toasts `session('success')` / pops `session('error')`), confirms via `data-confirm` / `appConfirm()`, write buttons wrapped in `@canroute`.
- Contact masking: `signer_email` / `to_email` shown through `@contactEmail`, inputs via `Contact::inputValue()` + `Contact::keep()`.
- Tests run on `bellevie_claude_test`; migrate it with `DB_DATABASE=bellevie_claude_test php artisan migrate --path=<file>`; tests `use DatabaseTransactions` and fake `DocumentFiles` / `DocumentStamper` like `LeadInvoiceTest` fakes `InvoicePdf`.

## Review Focus

1. **New version uploaded while the signer has the page open and verified, then they submit** → refused with "This document was changed. Please ask the hotel for a new link." and nothing signed (test in Task 8).
2. **Signer submits twice** (double click, back button) → second post sees status `signed`, shows "Already signed", no second signature or PDF (test in Task 8).
3. **Signature PNG with transparency and non-Latin names** (`Željko Ćorić`, `Mbuyi Kabasele`) → FPDF can't take alpha PNGs or UTF-8: flatten onto white with GD, convert text with `iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE')` (test in Task 9).
4. **Landscape or mixed-size pages** → each box is placed on its own page's size; boxes on pages a new version no longer has are dropped (tests in Tasks 5 and 9).
5. **Stamping or upload fails at signing** → request stays `active` and verified, document not signed, signer sees "We couldn't save your signature, please try again in a minute" (test in Task 8).

---

### Task 1: Dependencies, tables, models

**Files:**
- Modify: `composer.json` (`composer require setasign/fpdi:^2.6 setasign/fpdf:^1.8`)
- Create: `database/migrations/2026_12_08_000003_create_documents_tables.php`
- Create: `app/Models/Document.php`, `DocumentVersion.php`, `DocumentRequest.php`, `DocumentSignature.php`, `DocumentEmail.php`
- Modify: `app/Models/Lead.php` (`documents()` hasMany)
- Test: `tests/Feature/Documents/DocumentModelTest.php`

**Interfaces — Produces:**
- Columns exactly as the spec's Data section. `documents` soft deletes. `document_versions.page_sizes` / `fields` JSON (`fields`: `[{id:string, page:int (1-based), x, y, w, h}]`, fractions 0–1 from the page's top-left).
- `Document`: `STATUSES = ['draft','sent','signed','cancelled']`, `STATUS_STYLES` (pill colours), relations `versions()`, `currentVersion()`, `requests()`, `signature()` (hasOne), `emails()`, `lead()`, `creator()`; `isLocked(): bool` (status signed); `displayStatus(): string` (`'expired'` when status sent and latest link request is active but past `expires_at`); `static categories(): array` (setting JSON, else defaults); `static linkDays(): int` (setting clamped 1–90, default 14); `$historyHidden = []`; `historyLink()` → `admin.documents.show`.
- `DocumentVersion`: `$casts` page_sizes/fields array; `isCurrent(): bool`.
- `DocumentRequest`: `$casts = ['code' => 'encrypted', 'expires_at' => 'datetime', …]`; `$hidden = ['code','token_hash']`; `$historyHidden = ['code','token_hash']`; `static findByToken(string $token): ?self`; `isUsable(): bool` (status active and (method attachment or expires_at future)); `MAX_ATTEMPTS = 5`.
- `DocumentSignature`: `$historyHidden = ['signature_png']`; `METHODS = ['online'=>'Signed online','returned'=>'Returned by email','in_person'=>'Signed at the office']`.
- `DocumentEmail`: `$historyHidden = ['html']`; `KINDS = ['sign_link','sign_code','attachment','signed_copy']`.

- [ ] **Step 1: Write failing tests** — `test_code_is_encrypted_at_rest` (raw `DB::table('document_requests')->value('code')` ≠ `'123456'`, model `->code === '123456'`); `test_find_by_token_uses_hash`; `test_link_request_past_expiry_is_not_usable`; `test_display_status_expired`; `test_categories_default_list` (equals the four defaults); `test_link_days_clamped` (setting `'500'` → 90, `'abc'` → 14).
- [ ] **Step 2: Run** `php artisan test --filter=DocumentModelTest` → FAIL (classes missing).
- [ ] **Step 3: composer require, migration, models.** Migrate dev DB and test DB.
- [ ] **Step 4: Run tests** → PASS.
- [ ] **Step 5: Commit** `feat(documents): tables and models`.

### Task 2: Permission module, sidebar, settings tab

**Files:**
- Modify: `app/Support/Permissions.php` (CRM `documents`; `EXTRAS['documents']`; `ACTION_OVERRIDES`; `SUPER_ADMIN_ONLY` add `admin.documents.requests.code`)
- Modify: `resources/views/layouts/admin.blade.php` (CRM link "Documents", icon `bi-file-earmark-text`, after Guests; add `admin.documents.index` to the CRM list in the nav `@php` block)
- Modify: `app/Http/Controllers/Admin/SettingsController.php`, `resources/views/admin/settings/index.blade.php` (new "Documents" tab: `document_link_days`, `document_categories[]` with `document_categories_present` marker, same editor pattern as no-show reasons)
- Test: `tests/Feature/Documents/DocumentPermissionsTest.php`

**Interfaces — Produces:** `ACTION_OVERRIDES` entries: `admin.documents.composer|preview|send|requests.cancel => 'send'`, `admin.documents.record => 'record'`, `admin.documents.signed => 'download'`, `admin.documents.versions.show|emails.show => 'view'`, `admin.documents.versions.store|fields|status => 'edit'`.

- [ ] **Step 1: Failing tests** — `test_documents_module_in_crm_group`; `test_staff_without_view_gets_403_on_index`; `test_sidebar_shows_documents_only_with_view`; `test_send_route_needs_send_extra`; `test_show_code_route_super_admin_only`; `test_settings_save_link_days_and_categories` (trimmed, de-duplicated, `'500'` rejected by validation `integer|min:1|max:90`).
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement.** (Routes are registered in Task 4; for this task's route tests add the route group stub from Task 4 first or order Task 4's route file creation here — create `routes/documents.php` now with all admin routes listed in Task 4 pointing at controllers created in later tasks, required from `routes/web.php` inside the admin middleware group next to `inventory.php`.)
- [ ] **Step 4: Run** → PASS.
- [ ] **Step 5: Commit** `feat(documents): permissions, sidebar, settings`.

### Task 3: Private files and PDF check

**Files:**
- Create: `app/Services/Documents/DocumentFiles.php`, `app/Services/Documents/PdfInspector.php`, `app/Services/Documents/InvalidPdf.php` (exception)
- Test: `tests/Feature/Documents/PdfInspectorTest.php`

**Interfaces — Produces:**
- `DocumentFiles::push(string $bytes, string $filename, string $kind): array{public_id:string, bytes:int, resource_type:string}` — `$kind` = `versions|signed|paper`, folder `{upload_folder}/documents/{year}/{kind}`, raw / private; image paper scans as `image`.
- `DocumentFiles::fetch(string $publicId, string $resourceType = 'raw'): string` (bytes via a signed URL + `Http::get`).
- `DocumentFiles::signedUrl(string $publicId, string $resourceType = 'raw', ?string $format = 'pdf'): string` (300 s).
- `DocumentFiles::remove(string $publicId, string $resourceType = 'raw'): void`.
- `PdfInspector::pageSizes(string $bytes): array` — `[[w,h], …]` in points via `Fpdi` (`setSourceFile(StreamReader::createByString($bytes))`, `getTemplateSize`); throws `InvalidPdf` with "This PDF can't be used. If it is password-protected, unlock it, or print it to PDF again and upload that." on any parser exception or 0 pages.

- [ ] **Step 1: Failing tests** — `test_reads_page_sizes_of_portrait_and_landscape_pages` (build a 2-page PDF in the test with `new \FPDF('P','pt','A4')` + `AddPage('L')`; expect `[[595.28,841.89],[841.89,595.28]]` ±0.1); `test_garbage_bytes_throw_invalid_pdf`.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement** (copy the private-upload calls from `ReceiptStore::push()` / `InvoicePdf`).
- [ ] **Step 4: Run** → PASS.
- [ ] **Step 5: Commit** `feat(documents): private files and PDF check`.

### Task 4: Admin list, create, edit details, delete

**Files:**
- Create: `app/Http/Controllers/Admin/Documents/DocumentController.php`
- Create: `resources/views/admin/documents/index.blade.php`, `create.blade.php`, `show.blade.php` (shell with cards filled by later tasks via `@include`s: `_file-card`, `_boxes-card`, `_send-card`, `_requests-card`, `_signed-card`, `_timeline`), `_ui.blade.php` (scoped `.dx-*` styles)
- Modify: `routes/documents.php`
- Test: `tests/Feature/Documents/DocumentCrudTest.php`

**Interfaces — Produces (routes, all under `admin.`):**
| Method | URI | Name | Action |
|---|---|---|---|
| GET | /documents | documents.index | index |
| GET | /documents/create | documents.create | create |
| POST | /documents | documents.store | store |
| GET | /documents/{document} | documents.show | show |
| PUT | /documents/{document} | documents.update | update (title, description, category, lead_id, signer_* prefill) |
| PATCH | /documents/{document}/status | documents.status | `cancel` (sent/draft → cancelled, cancels active requests) / `reopen` (cancelled → draft) |
| DELETE | /documents/{document} | documents.destroy | destroy (refuse signed unless super admin) |
| POST | /documents/{document}/versions | documents.versions.store | Task 5 |
| GET | /documents/{document}/versions/{version} | documents.versions.show | Task 5 |
| PUT | /documents/{document}/fields | documents.fields | Task 5 |
| GET | /documents/{document}/composer | documents.composer | Task 7 (`?method=link|attachment`) |
| POST | /documents/{document}/preview | documents.preview | Task 7 |
| POST | /documents/{document}/send | documents.send | Task 7 |
| POST | /documents/{document}/requests/{signRequest}/cancel | documents.requests.cancel | Task 7 |
| GET | /documents/{document}/requests/{signRequest}/code | documents.requests.code | Task 7 (JSON `{code}`) |
| POST | /documents/{document}/record | documents.record | Task 10 |
| GET | /documents/{document}/signed | documents.signed | Task 11 |
| GET | /documents/{document}/emails/{email} | documents.emails.show | Task 7 |

- Index columns: Title (+ description muted), Created (`d M Y`), Category, Status pill (`displayStatus()`), Lead (reference link). Filters GET: `search` (title like), `category`, `status` (incl. `expired`), `lead`. Clear → bare route. Paginate 25.
- Store validation: `title required|max:150`, `description nullable|max:500`, `category required|in:categories()`, `lead_id nullable|exists:leads,id` and visible to the user (`Lead::isVisibleTo`). With a lead and empty signer fields, prefill `signer_email`, `signer_name` (contact_name), `signer_company` (organization). `created_by` = user. Redirect → show.
- Update refused when `isLocked()` → back with `error` "This document is signed and can't be changed."

- [ ] **Step 1: Failing tests** — `test_list_shows_title_created_category`; `test_filters_by_category_and_status`; `test_store_prefills_signer_from_lead`; `test_store_rejects_unknown_category`; `test_update_refused_when_signed`; `test_staff_cannot_delete_signed_super_admin_can`; `test_cancel_and_reopen`; `test_masked_staff_see_masked_signer_email`.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** → PASS.
- [ ] **Step 5: Commit** `feat(documents): list, create, edit, delete`.

### Task 5: Upload versions and draw signature boxes

**Files:**
- Create: `app/Http/Controllers/Admin/Documents/DocumentVersionController.php` (`store`, `show`, `fields`)
- Create: `resources/views/admin/documents/_file-card.blade.php`, `_boxes-card.blade.php`, `public/js/documents.js` (scoped closure; pdf.js render, pdf-lib normalise, box editor)
- Test: `tests/Feature/Documents/DocumentVersionTest.php`

**Behaviour:**
- Browser: on file pick, `PDFDocument.load(bytes)` → `save({ useObjectStreams: false })` → post as `file` (multipart, `application/pdf`) with `original_filename`. pdf-lib load failure (encrypted) → inline error with the `InvalidPdf` message; nothing posted.
- `store`: `file required|file|mimetypes:application/pdf|max:20480`; refuse locked; `PdfInspector::pageSizes()` (422 / back error on `InvalidPdf`); `DocumentFiles::push(..., 'versions')`; create version `version = max+1`, `sha256`, `page_sizes`, `fields` = previous version's fields filtered to `page <= count(page_sizes)`; set `current_version_id`; every `active` request → `replaced`; status `sent` → `draft`.
- `show`: streams the version bytes (`DocumentFiles::fetch`) as `application/pdf`, `Cache-Control: private, no-store`, for pdf.js. Not current version → super admin only (403 for staff).
- `fields`: `fields required|array|max:20`, each `page integer|min:1|max:{pages}`, `x,y,w,h numeric|min:0|max:1`, `x+w ≤ 1`, `y+h ≤ 1`, `w ≥ 0.05`, `h ≥ 0.03`; ids regenerated server-side if missing. Refuse locked or no version.
- Box editor: "Add signature box" then drag on a page; move / resize handles; delete; Save. Hint text inside each box: "Signature · name, title, company and date print below".

- [ ] **Step 1: Failing tests** (fake `DocumentFiles`, `PdfInspector` real with FPDF-built PDFs) — `test_first_upload_creates_v1`; `test_second_upload_copies_boxes_and_drops_missing_pages` (v1 3 pages with a box on page 3, v2 2 pages → page-3 box gone); `test_upload_replaces_active_requests_and_returns_to_draft`; `test_invalid_pdf_refused`; `test_upload_refused_when_signed`; `test_old_version_super_admin_only`; `test_fields_validation_rejects_box_outside_page`.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement** server side, then `documents.js` and the two cards (CDN tags pushed with `@push('page_script')`).
- [ ] **Step 4: Run** → PASS; open a document in the browser preview, upload a Word-exported PDF, draw two boxes, Save, reload → boxes persist.
- [ ] **Step 5: Commit** `feat(documents): versions and signature boxes`.

### Task 6: History entries for signers, masked Sent-folder copy

**Files:**
- Modify: `app/Services/HistoryRecorder.php` — `log(string $module, string $action, string $event, string $description, ?Request $request = null, ?Model $subject = null, ?string $actorName = null): void`; when `$actorName` given, `user_id` null and `user_name` = `$actorName`.
- Modify: `app/Services/SentFolderCopy.php` — `public static function maskNext(array $replacements): void`; `public static function clearMask(): void`; in `handle()`, when a mask is pending: clone `$event->sent->getOriginalMessage()`, replace in subject / text body / HTML body, remove `Bcc`, `$raw = $clone->toString()`; always clear the mask after one message.
- Test: `tests/Feature/Documents/SentCopyMaskTest.php`

- [ ] **Step 1: Failing tests** — `test_log_with_actor_name_has_no_user`; `test_masked_copy_hides_code` (send a `Mail::html` message containing `482913` through a fake account with `save_to_sent` while `SentFolderCopy::$inline = true` and `save()` swapped by a test seam — add `public static ?\Closure $saver = null` used instead of `self::save` when set — assert captured raw contains `••••••` (as encoded) and not `482913`, Message-ID preserved); `test_mask_applies_to_one_message_only`.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** → PASS, plus `php artisan test --filter=Lead` (existing mail behaviour unchanged).
- [ ] **Step 5: Commit** `feat: signer history entries and masked Sent-folder copies`.

### Task 7: Sending — templates, composer, requests card

**Files:**
- Create: `database/migrations/2026_12_08_000004_seed_document_email_templates.php` (the four `document_*` templates from the spec; plain friendly copy; `document_sign_request` uses `[sign_button]`, `[link_expiry_date]` and says the code follows separately; `document_sign_code` contains `[sign_code]` and no link)
- Modify: `app/Models/EmailTemplate.php` (`$shortcodes` += `signer_name, signer_company, document_title, sign_link, sign_button, sign_code, link_expiry_date`; `SEND_TIME_SHORTCODES` += `sign_button`; `static dataForDocument(Document $d, ?DocumentRequest $r = null, ?User $user = null, ?string $token = null, ?string $code = null): array`; `scopeForDocuments`)
- Create: `app/Services/Documents/DocumentMailer.php`, `app/Mail/DocumentMail.php`, `resources/views/emails/document.blade.php` (brand layout, `banner` variant, `$kind`)
- Create: `app/Http/Controllers/Admin/Documents/DocumentSendController.php` (`composer`, `preview`, `send`, `cancel`, `code`, `email`)
- Create: `resources/views/admin/documents/_send-card.blade.php`, `_composer.blade.php`, `_requests-card.blade.php`, `email.blade.php`
- Test: `tests/Feature/Documents/DocumentSendTest.php`

**Interfaces — Produces:**
- `DocumentMailer::sendLink(Document $d, User $by, ?MailAccount $account, array $data): DocumentRequest` — `$data` = `to, subject, message`; requires current version with ≥1 box and not locked; replaces other active requests; creates request (`method link`, token hash, code, `expires_at = now()->addDays(Document::linkDays())`); sends link email then code email (`SentFolderCopy::maskNext([$code => '••••••'])` before the code email); stores both `DocumentEmail`s (code masked); document status `sent`, `signer_email` = to; lead timeline `system` entry "Sent "{title}" for signature" when linked.
- `DocumentMailer::sendAttachment(Document $d, User $by, ?MailAccount $account, array $data): DocumentRequest` — attaches current version (`{title}-v{n}.pdf`); no token/code; status `sent`.
- `DocumentMailer::sendSigned(DocumentSignature $s): void` — used in Task 8; never throws (logs).
- `DocumentMailer::render(...)`: HTML for preview and storage.
- Account: `MailAccount::resolveFor($user, $request->integer('mail_account_id') ?: null)`; To uses `Contact::keep` semantics (blank → stored `signer_email`); Cc shown read-only from `MailCc::current($to)`.
- `code` route returns JSON `{code}` for the active link request; super admin only (Task 2). The requests card shows "Show code" only to super admins.

- [ ] **Step 1: Failing tests** (`Mail::fake()` not usable for raw HTML — use `MAIL_MAILER=array` and read `app('mailer')->getSymfonyTransport()->messages()`) — `test_send_link_sends_two_emails_and_creates_request`; `test_code_email_stored_masked_and_staff_page_has_no_code`; `test_history_has_no_code` (search `activity_logs.changes` and `description` for the code); `test_super_admin_can_read_code`; `test_resend_replaces_previous_request`; `test_needs_a_box_before_sending_link`; `test_attachment_email_attaches_current_version`; `test_masked_staff_blank_to_keeps_stored_email`; `test_staff_without_send_extra_403`; `test_link_expiry_follows_setting` (setting 3 → `expires_at` ≈ now+3 days).
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement** (composer and preview copy the lead composer: `admin/leads` `#emailModal` pattern, template select filtered to `document_*` per method).
- [ ] **Step 4: Run** → PASS.
- [ ] **Step 5: Commit** `feat(documents): send signing link, code and attachment emails`.

### Task 8: Public signing page

**Files:**
- Create: `app/Http/Controllers/Frontend/DocumentSignController.php`, `app/Services/Documents/DocumentSigning.php`
- Create: `resources/views/frontend/documents/sign.blade.php` (standalone branded page, own Bootstrap CDN, phone-first), `invalid.blade.php`, `done.blade.php`
- Modify: `routes/web.php` (public routes beside `review.*`)
- Test: `tests/Feature/Documents/DocumentSignTest.php`

**Routes:** `GET /sign/{token}` `documents.sign.show`; `POST /sign/{token}/verify` `documents.sign.verify` (`throttle:10,1`); `GET /sign/{token}/file` `documents.sign.file`; `POST /sign/{token}` `documents.sign.store` (`throttle:10,1`); `GET /sign/{token}/signed` `documents.sign.download`.

**Interfaces — Produces:**
- `DocumentSigning::verify(DocumentRequest $r, string $code, Request $req): bool` — `hash_equals`; wrong → `attempts++`, History "Wrong code entered (n of 5)", at 5 → `locked` + History; right → `verified_at`, session `doc_sign.{id}` = version id, History "Code verified".
- `DocumentSigning::sign(DocumentRequest $r, array $input, Request $req): DocumentSignature` — inside a DB transaction with `lockForUpdate` on the request: re-check usable, verified in session, session version id === `document.current_version_id` === `r.version_id` (else `SigningRefused` "This document was changed. Please ask the hotel for a new link."); fetch version bytes, check sha256; `DocumentStamper::stamp()`; `DocumentFiles::push(..., 'signed')`; create signature (`method online`, ip, user_agent, code_verified_at, signed_at, hashes); request `signed`; document `signed`, `signed_at`; History "Signed by {name}" with actor `"Signer · {email}"`; lead timeline entry. Mail `sendSigned` after commit.
- Input validation: `name, company, title required|max:120`, `date required|date|before_or_equal:today+1day`, `signature required` (`data:image/png;base64,…`, decoded ≤ 500 KB, valid PNG via `imagecreatefromstring`), `agree accepted`.
- Show: invalid / replaced / cancelled / expired / locked → `invalid` with the matching sentence; signed → "Already signed on {date}"; first open sets `viewed_at` + History "Opened the signing link".
- `file` only when verified in session for this request; streams current version bytes.
- `download` only when the session signed this request; streams the signed PDF.
- All History entries for the public page use module `documents`, subject the `Document`.

- [ ] **Step 1: Failing tests** (fake stamper returns `'%PDF-1.4 signed'`, fake files) — `test_wrong_code_five_times_locks`; `test_expired_link_shows_invalid`; `test_replaced_token_shows_invalid`; `test_file_requires_verification`; `test_sign_happy_path_stores_signature_and_marks_signed`; `test_sign_refused_after_new_version` (Review Focus 1); `test_second_submit_refused` (Review Focus 2); `test_stamper_failure_leaves_request_active` (Review Focus 5); `test_history_entries_have_signer_actor`; `test_missing_company_rejected`.
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement** controller, service, views (code step: six inputs, paste-friendly; sign step: pdf.js pages with highlighted boxes, "Next box", signature modal with Draw (signature_pad) / Type (canvas text in a script font, e.g. Google Font "Dancing Script"), "Apply to every box", four fields, agree checkbox, submit with a spinner).
- [ ] **Step 4: Run** → PASS; in the browser preview sign a test document on a phone-sized viewport (`resize_window` mobile).
- [ ] **Step 5: Commit** `feat(documents): online signing page`.

### Task 9: DocumentStamper (FPDI)

**Files:**
- Create: `app/Services/Documents/DocumentStamper.php`, `resources/views/documents/signing-record.blade.php` (dompdf, tables only)
- Test: `tests/Feature/Documents/DocumentStamperTest.php`

**Interfaces — Produces:** `DocumentStamper::stamp(DocumentVersion $v, string $sourceBytes, array $sig): string` — `$sig` = `name, company, title, date (Y-m-d), png (binary), email, ip, user_agent, code_verified_at, signed_at, sent_by, request_id`. Returns PDF bytes.

**Approach:** `Fpdi('P','pt')`; per page `importPage`, `getTemplateSize`, `AddPage($orientation, [$w,$h])`, `useTemplate`. For each box on that page: box in points = fraction × page size; signature image fitted (keep ratio) into the top 62% of the box; four text lines (Helvetica, size `max(6, min(9, boxH*0.09))`) under it inside the box: name, title, company, `Date: d M Y`. PNG flattened onto white with GD and written to a temp file (FPDF rejects alpha); text via `iconv('UTF-8','windows-1252//TRANSLIT//IGNORE')`. Then render `signing-record` with dompdf (document title, version, source sha256, signer details, email, code verified, signed at, IP, browser, sent by, request id), import its pages and append. Temp files removed in `finally`.

- [ ] **Step 1: Failing tests** — `test_output_has_source_pages_plus_record_page` (2-page source → `PdfInspector::pageSizes` count 3); `test_landscape_page_keeps_size` (Review Focus 4); `test_transparent_png_and_accented_name_do_not_fail` (Review Focus 3: `imagecreatetruecolor` + `imagesavealpha`, name `Željko Ćorić`); `test_output_contains_signer_name_text` (uncompressed: `$pdf->SetCompression(false)` in a test-only flag `DocumentStamper::$compress = false`, assert string contains `Kabasele`).
- [ ] **Step 2: Run** → FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4: Run** → PASS; open one produced PDF (`storage/app/tmp`) and look at it.
- [ ] **Step 5: Commit** `feat(documents): stamp signatures and signing record onto the PDF`.

### Task 10: Record a paper-signed copy

**Files:**
- Modify: `app/Http/Controllers/Admin/Documents/DocumentController.php` (`record`)
- Create: `resources/views/admin/documents/_record-modal.blade.php`
- Test: `tests/Feature/Documents/DocumentRecordTest.php`

**Behaviour:** validation `file required|file|mimes:pdf,jpg,jpeg,png|max:20480`, `method required|in:returned,in_person`, `name, company, title required|max:120`, `date required|date`. Needs a current version; refuse locked. Upload (`paper`), create signature (`recorded_by`, `version_id` = current, `request_id` = latest attachment request if any), cancel active requests, document `signed`, lead timeline entry, History via middleware.

- [ ] **Step 1: Failing tests** — `test_record_marks_signed_and_cancels_active_link`; `test_record_needs_record_extra`; `test_record_requires_all_four_fields`.
- [ ] **Step 2: Run** → FAIL. **Step 3: Implement.** **Step 4: Run** → PASS.
- [ ] **Step 5: Commit** `feat(documents): record paper-signed copies`.

### Task 11: Signed card, download, timeline, lead page card

**Files:**
- Create: `resources/views/admin/documents/_signed-card.blade.php`, `_timeline.blade.php`, `resources/views/admin/leads/_documents-card.blade.php`
- Modify: `DocumentController@signed` (redirect to `DocumentFiles::signedUrl`; image paper scans use `image` resource type), `resources/views/admin/leads/show.blade.php` (include the card in Overview when `$lead->documents` not empty)
- Test: `tests/Feature/Documents/DocumentSignedViewTest.php`

**Timeline sources:** document created; each version (uploader); each request (sent, viewed_at, attempts, verified_at, status changes); signature; cancellations — sorted newest first.

- [ ] **Step 1: Failing tests** — `test_download_needs_download_extra`; `test_signed_card_shows_signer_details_and_method`; `test_lead_page_lists_documents`; `test_timeline_lists_sent_viewed_signed`.
- [ ] **Step 2: Run** → FAIL. **Step 3: Implement.** **Step 4: Run** → PASS.
- [ ] **Step 5: Commit** `feat(documents): signed card, download, timeline, lead card`.

### Task 12: Email Design previews, docs, full check

**Files:**
- Modify: `app/Http/Controllers/Admin/EmailDesignController.php` (four `document_*` previews with sample unsaved models, code `123456` in sample only)
- Modify: `AGENTS.md` (new "Documents and e-signature (added 2026-12-08)" section: tables, routes, services, permissions, settings, code-masking rules, Node fallback = replace `DocumentStamper`)
- Test: `tests/Feature/Documents/DocumentEmailDesignTest.php` (`test_previews_render`)

- [ ] **Step 1:** failing preview test → **Step 2:** run FAIL → **Step 3:** implement → **Step 4:** run PASS.
- [ ] **Step 5: Full suite** `php artisan test` → all pass (report any pre-existing failures separately).
- [ ] **Step 6: End-to-end in the browser preview:** create document → upload PDF → 2 boxes → send link (mail log) → open link, wrong code once, right code → sign by drawing on a phone viewport → download signed PDF and look at it → History shows the signer entries, no code anywhere as staff.
- [ ] **Step 7: Commit** `docs(documents): email previews and AGENTS.md`.
