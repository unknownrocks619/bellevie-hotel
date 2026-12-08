# Documents and e-signature (CRM → Documents) — design

Date: 2026-12-08 · Status: draft for approval

## Intent

The hotel sends contracts and agreements of mixed kinds (conference contracts, event agreements, supplier
agreements and so on) that one outside person must sign. Today this happens by hand, with no record. The goal:
upload the PDF, mark where the signature goes, and get it signed in one of three ways. All three end with the
office holding a signed PDF and a complete record of who signed, when and how:

1. **Online:** we email a link and a separate 6-digit code. The signer verifies, signs in the browser, and the
   server produces the signed PDF.
2. **By email attachment:** we email the PDF. The signer prints, signs and sends it back, and the office uploads
   the signed copy.
3. **In person:** the office prints the PDF, the signer signs at the hotel, and the office uploads the signed copy.

Every signature records **name, company name, title and date**.

## Goals

- New **CRM → Documents** menu with its own permission module (`documents`) in the staff permission matrix.
- Create a document: **title, short description, category** (plus an optional lead, see below).
- List page columns: **Title, Created date, Category**. *(My call: also show Status and Lead, since without
  them the list can't tell staff what needs chasing.)*
- Edit page: upload a PDF, then draw one or more **signature boxes** on its pages.
- PDFs are stored as **private Cloudinary assets** (no public URL; 5-minute signed download links), the same
  way as `ReceiptStore` / `InvoicePdf`.
- Uploading again creates a **new version**. Only the latest version can be sent, signed or downloaded by staff.
  Older versions are listed (number, date, uploader) but can only be opened by a super admin.
- **History** records everything: admin actions through the existing `RecordHistory`, and the signer's actions
  on the public page (opened, code entered wrong, verified, signed) through entries written directly.
- Email templates for every email this feature sends, editable under Email Templates.

## Non-goals

- More than one signer per document, signing order, or hotel countersignature.
- Certificate-based (PKI / qualified) digital signatures. This is a recorded electronic signature, with an audit
  page and a fingerprint (hash) of the file.
- Editing PDF content, form-filling, or templates that generate contracts.
- Reminders sent automatically (staff resend by hand).

## Anti-goals (a failure even if it works)

- **Staff can see the 6-digit code** anywhere: the page, History, stored email copies, CC copies, the mailbox's
  Sent folder. Only the **super admin** (on the document page) and the signer's inbox may hold it.
- The signer sees one file and signs a different one. The signed PDF must be built on the server from the exact
  version file the signer was shown.
- A signer can't finish because of the PDF tooling. Any problem with a PDF must surface to staff at upload, never
  to the signer at signing time.

## Constraints and what exists

- Laravel 11, Blade, Bootstrap 5, CDN assets only (no build step). Admin views extend `layouts.admin`.
- Private Cloudinary uploads and signed links: copy the pattern of `App\Services\Inventory\ReceiptStore` and
  `App\Services\InvoicePdf` (`type=private`, `privateDownloadUrl`, 5 minutes). Folder:
  `{upload_folder}/documents/{year}`.
- Mail: `MailAccount::resolveFor($user, $requestedId)` decides the From account (super admin may pick).
  `MailCc::apply` adds the "CC every outgoing email" addresses to every email (super admins only, so the code
  email may be CC'd), and `SentFolderCopy` files every sent message in the mailbox's Sent folder, which staff
  may read, so the code must be masked in that copy (see Security).
- Contact masking (`App\Support\Contact`): the signer's email follows the same rules as guest/lead contacts
  (`guests.see_contacts`).
- Copy protection (`partials/protect`) applies to admin pages only. The public signing page doesn't include it.
- History: `HistoryRecorder` masks fields matching `password|secret|token|api_key`; models can list
  `$historyHidden`. `ActivityLog` entries are normally written only by `HistoryRecorder`. For public signer
  events the recorder needs a small entry point (e.g. `HistoryRecorder::logExternal(...)`, with no user and the
  actor shown as "Signer · email") rather than writing `ActivityLog` rows by hand.
- PDF stamping: no installed library can write onto an existing PDF (dompdf only creates new ones).

## Approaches considered

1. **PHP stamping with FPDI, PDFs normalised in the browser at upload (chosen).** Add `setasign/fpdi` +
   `setasign/fpdf`. The free FPDI parser can't read PDFs with compressed cross-reference tables (common from
   Word, scanners and modern exporters). To avoid that, the admin edit page loads the chosen file with pdf-lib
   (CDN) and re-saves it with `useObjectStreams: false` before uploading. The server then checks that FPDI can
   open it, and refuses the upload with a clear message if not. Works on any PHP host. Trade-off: encrypted or
   password-protected PDFs are refused ("Unlock it or print it to PDF again").
2. **Node.js + pdf-lib on the server.** Handles every PDF directly. The user can install Node on the live
   server, so this is **the fallback if approach 1 has trouble with their real files**. Keep the stamping
   behind one service (`DocumentStamper`) so it can be swapped without touching anything else.
3. **No stamping:** keep the original plus a separate certificate PDF. Rejected, because the contract pages
   would never show the signature.

The user picked **1**, with **2** as the fallback.

## Decisions made with the user

- One signer per document.
- Documents are of mixed kinds (not only conference contracts).
- The 6-digit code **does not expire** on its own. The **link expires after N days**, a setting the admin can
  change (`document_link_days`, default 14). After that, staff must **resend**, which creates a new link **and**
  a new code. All earlier links and codes stop working.
- Staff never see the code, including in History. A super admin can see it on the document page.
- The code email is CC'd to the "CC every outgoing email" addresses (they are super admins), and its
  Sent-folder copy has the code masked.
- The emails use templates.

## Design

### Data

`documents`
- `id`, `title` (≤150), `description` (short text, ≤500), `category` (string from the settings list),
  `lead_id` nullable, `status` (`draft | sent | signed | cancelled`), `current_version_id` nullable,
  `signer_name`, `signer_company`, `signer_title`, `signer_email` (prefill for sending; final values live on
  the signature), `signed_at`, `created_by`, timestamps, soft deletes.
- Status meaning: `draft` = not sent for the current version; `sent` = an active online request or an
  attachment email is out; `signed` = done (locked); `cancelled` = withdrawn by staff (can be reopened to draft).
  "Link expired" is derived (sent + latest online request past `expires_at`) and shown as its own pill.

`document_versions`
- `document_id`, `version` (1, 2, …), `original_filename`, `public_id`, `bytes`, `sha256` (of the stored,
  normalised file), `page_sizes` JSON (`[[w,h],…]` in PDF points), `fields` JSON
  (`[{id, page, x, y, w, h}]` as fractions of page width/height, so they don't depend on screen size),
  `uploaded_by`, timestamps.
- A new version starts with the previous version's boxes when its page count is the same (dropping boxes on
  pages that no longer exist). Staff adjust them.

`document_requests` (each send)
- `document_id`, `version_id`, `method` (`link | attachment`), `to_email`, `mail_account_id`, `sent_by`,
  `token_hash` (sha256 of a 64-char random token; the token itself only exists in the email),
  `code` (**encrypted cast**, in `$historyHidden`), `attempts`, `expires_at` (link only), `viewed_at`,
  `verified_at`, `status` (`active | replaced | expired | locked | signed | cancelled`), timestamps.
- Sending, resending, uploading a new version, recording a paper signature or cancelling marks every other
  active request `replaced` / `cancelled`.

`document_signatures` (one per document; the signed record)
- `document_id`, `version_id`, `request_id` nullable, `method` (`online | returned | in_person`),
  `signer_name`, `signer_company`, `signer_title`, `signed_date` (entered by the signer),
  `signer_email` nullable, `signature_png` (base64, online only; one image used for every box),
  `ip`, `user_agent`, `code_verified_at`, `signed_at`,
  `signed_public_id`, `signed_sha256`, `signed_bytes`, `source_sha256` (= version sha256),
  `recorded_by` nullable (staff who uploaded a paper copy), timestamps.

`document_emails` (stored copies, like `booking_emails` / `lead_emails`)
- `document_id`, `request_id`, `kind` (`sign_link | sign_code | attachment | signed_copy`), from, to, cc,
  subject, body, html, `user_id`. **For `sign_code` the code is replaced with "••••••"** in subject, body and
  html before saving.

### Admin pages

- **List** `admin.documents.index`: Title (+ description in small text), Created date, Category, Status pill,
  Lead. Filters: search (title), category, status, lead. Remembered filters through `RememberListPreferences`
  (GET query params, Clear → bare route). "New document" behind `@canroute('admin.documents.create')`.
- **Create** (`create` / `store`): title, description, category (select from settings), lead (optional picker,
  same style as elsewhere; prefills signer email / name / company from the lead). After saving → edit page.
- **Edit / show** (`show`, scoped CSS `.dx-*`, layout like the booking page):
  - Header: title, category, status, lead link, "Created … by …".
  - **File card:** upload (PDF only, ≤20 MB). In the browser: pdf-lib normalises, then the file is posted. The
    server checks FPDI can import every page, reads the page sizes and uploads to Cloudinary. Lists versions
    (current first; older ones with "Open" for super admin only).
  - **Signature boxes:** pdf.js renders the current version's pages. "Add signature box" → drag to draw;
    boxes can be moved, resized and deleted; Save posts `fields`. At least one box is needed before sending
    online. The box should leave room for the signature plus the four detail lines printed under it (shown as
    a hint inside the box).
  - **Get it signed** card (until signed), three actions:
    - *Send signing link* → composer (From per `MailAccount::resolveFor`, To = signer email (masked per
      Contact rules; blank keeps stored), Cc shown read-only, template, subject, message, live preview).
      Sends **two emails**: the link email and the code email (see Security). Needs `documents.send`.
    - *Email as attachment* → same composer, attaches the current version PDF. Status → sent. Needs
      `documents.send`.
    - *Record signed copy* → modal: upload the signed scan (PDF / JPG / PNG, ≤20 MB, private), how it was
      signed (Returned by email / Signed at the office), name, company, title, date. Status → signed. Needs
      `documents.record`. An image scan is stored as uploaded (wrapping it in a PDF is not required).
  - **Requests card:** each send with method, to, sent by, sent at, expires, viewed / verified / attempts,
    status. Actions: Resend (new link + new code), Cancel. **Super admin only:** "Show code" on the active
    link request.
  - **Signed card** (after signing): signer details, method, date, IP / browser (online), Download signed PDF
    (5-minute signed link), email copies.
  - **Timeline:** created, version uploaded, boxes changed, sent, viewed, wrong code, verified, signed, paper
    copy recorded, cancelled. Built from the tables above.
  - History tabs appear automatically (`_section-tabs`), since the routes are in the `documents` module.
- **Signed = locked.** Upload, boxes, sending and editing are refused (model guard + controller). Delete is
  allowed only for unsigned documents, except for a super admin. Soft delete is used, so History keeps them.
- **Lead page:** when a document has `lead_id`, a "Documents" card on the lead page lists them (title, status,
  link), and sent / signed are logged on the lead timeline (`LeadActivity`).

### Signer's page (public)

- `GET /sign/{token}` (`documents.sign.show`), throttled. Unknown, replaced, cancelled, signed or expired
  token → a polite page: "This link is no longer valid. Please ask the hotel to send it again." (Signed shows
  "Already signed on …".) The first open sets `viewed_at` and logs it.
- **Step 1, code:** six-box input. `POST /sign/{token}/verify` checks the code. **After 5 wrong attempts the
  request locks** and staff must resend *(my call: the code doesn't expire, so this is what stops guessing)*.
  Success stores the verification in the session (keyed by request id) and sets `verified_at`.
- **Step 2, review and sign:** pdf.js shows the document, streamed through `GET /sign/{token}/file` (only after
  verification, so the Cloudinary URL isn't exposed). Signature boxes are highlighted, with a "Next box"
  button. Click a box → draw (signature_pad, CDN) or type (rendered to PNG in a script-style font), shown in
  every box. Fields: full name, company name, title, date (default today, editable) — all required. A checkbox
  says "I agree this electronic signature is my signature on this document". Branded, works on a phone.
- `POST /sign/{token}` → server: re-checks the request is active and verified, and that the version sha256
  still matches, then `DocumentStamper` builds the signed PDF:
  - Imports every page of the version file (FPDI) and places the signature image fitted into each box, with
    the name, title, company and date printed small underneath.
  - Appends a **signing record page** (rendered with dompdf, imported with FPDI): document title, version, file
    fingerprint (sha256), signer details, email it was sent to, code verified at, signed at, IP, browser, sent
    by, request id.
  - Uploads it privately, saves `document_signatures`, marks the request and document signed, logs History and
    the lead timeline.
- **Done page:** "Signed. Thank you." with a download of the signed copy (valid for this session), and an email
  to the signer with the signed PDF attached (template `document_signed`) *(my call)*.
- If stamping or uploading fails: nothing is marked signed, the signer sees "We couldn't save your signature,
  please try again in a minute", and the error is logged. Upload-time checks should make this rare.

### Emails and templates

New `EmailTemplate` rows (seeded by migration, editable under Email Templates), keys starting with
`document_`:

| Key | Sent when | Notes |
|---|---|---|
| `document_sign_request` | Send signing link | Contains `[sign_button]` / `[sign_link]`, `[link_expiry_date]`. Says a code follows in a separate email. |
| `document_sign_code` | Right after the link email | Contains `[sign_code]` only, no link. |
| `document_attachment` | Email as attachment | PDF attached; asks them to sign, scan and reply. |
| `document_signed` | After online signing | Signed PDF attached. |

Shortcodes (added to `EmailTemplate::$shortcodes`, values from `EmailTemplate::dataForDocument()`):
`[signer_name] [signer_company] [document_title] [sign_link] [sign_button] [sign_code] [link_expiry_date]
[hotel_name] [user]`. `[sign_button]` becomes a gold button at send time (like `[review_button]`). Emails use
`emails/layouts/brand.blade.php` (`banner` variant). The four templates get sample previews on **System → Email
Design**.

### Security of the code

- Generated with `random_int`, stored encrypted, in `$historyHidden` (so History never shows it, masked or not).
- Shown only to a **super admin** (Requests card, "Show code" on click) and in the signer's email.
- The code email **is CC'd as normal** (decided with the user: the CC-all addresses belong to super admins).
- The code email **is filed in the Sent folder with the code masked:** the signer receives the real code, and the
  copy `SentFolderCopy` uploads over IMAP shows "••••••". The mailer registers the values to hide for the
  message it is about to send (e.g. `SentFolderCopy::maskNext([$code => '••••••'])`). When `handle()` builds
  the copy from the sent `Email`, it replaces them in the subject, text and HTML bodies before rendering the raw
  message to upload. No header carries the code. The pending mask is cleared after one message, and also if the
  send fails. The stored copy in `document_emails` is masked the same way.
- The link token is stored hashed and is in no admin view. History masks `token*` fields already.
- Contact masking applies to `signer_email` in admin views and History.

### Permissions

Module `documents` in group **CRM** (`Permissions::MODULES`): label "Documents", actions view / create / edit /
delete, routes `admin.documents.`, History column as usual. Extras (`Permissions::EXTRAS`, mapped in
`ACTION_OVERRIDES`):
- `send` — "Send for signature" (signing link, attachment email, resend, cancel request).
- `record` — "Record signed copies" (upload a paper-signed copy).
- `download` — "Download signed PDFs".

None of them are granted to existing staff. The super admin can do everything, and only the super admin can
see codes, open older versions and delete a signed document. Sidebar: CRM section, after Guests, wrapped in
`canRoute('admin.documents.index')`, link with `?restore=1`, and added to the CRM route list in the nav
`@php` block.

### Settings

A new **Documents** tab in Settings:
- `document_link_days` (1–90, default 14) — "Signing links expire after N days".
- `document_categories` (JSON list, same editor as no-show reasons). Defaults: Conference contract, Event
  agreement, Supplier agreement, Other.

### Dependencies

- Composer: `setasign/fpdi`, `setasign/fpdf`.
- CDN (exact versions, cdnjs / jsdelivr): pdf.js (render), pdf-lib (normalise on upload), signature_pad.

### Tests (`tests/Feature/Documents/*`, fakes for Cloudinary and the stamper as in the invoice tests)

- Permissions: module and extras enforced; sidebar link hidden without `documents.view`.
- Versions: upload creates v2 and replaces active requests; signed documents refuse uploads and edits.
- Sending: two emails; the code email is CC'd, stored masked, and its Sent-folder copy (raw message built by
  `SentFolderCopy`) contains "••••••" and not the code; staff never see the code (document page and History);
  the super admin can.
- Signing: wrong code ×5 locks; expired link refused; resend invalidates the old token and code; successful
  sign stores signature, hash and status, and logs History with the signer as actor.
- Paper record: marks signed, cancels the active link.
- Settings: link days and categories saved.

## Left to the builder

- Exact layout and CSS of the edit and signing pages (follow the booking / lead page patterns and the gold/navy
  design tokens).
- Signature box drawing UX details, the typed-signature font and the pdf.js page scale.
- Route names beyond those listed; migration file names (`2026_12_08_0000xx_…`).
- Throttle numbers on the public routes.
- AGENTS.md section describing the feature when done.
