# Admin docs ("Help & docs"): design

## Intent
The owner wants hotel staff to find out, inside the admin, what each screen does, how to do every action on it, and how to
fix common problems themselves. Staff see only what they may open.

## Goals / non-goals
- One article per admin section and sub-section, with annotated screenshots, steps, who can do it, problems and fixes, search.
- Same permission checks as the admin itself; no new staff permission.
- Not: an in-app editor for articles, translations, public help, video.

## Approaches
1. **Markdown files in the repository** (chosen): articles change in the same commit as the feature, no migration, no editor
   to secure. Trade-off: the owner cannot edit text in the browser.
2. Articles in the database with an editor: editable in the browser, but drifts from the code, needs a migration, image
   uploads and a new permission (ruled out by the brief).
3. An outside help site: cannot follow the admin's permissions.

## Parts
- `resources/docs/articles/*.md` + `resources/docs/screenshots/*.webp` (format: `resources/docs/README.md`).
- `App\Support\Docs`: loads, gates, renders (CommonMark), searches. Only what the person may see is ever rendered or searched.
- `Admin\DocsController`: `admin.docs.home` (index + search), `admin.docs.show`, `admin.docs.shot` (image, permission-checked,
  `Cache-Control: private`; nothing under `public/`). `admin.docs.` joins `Permissions::ALWAYS_ALLOWED`.
- Sidebar: book button left of the globe. Page header: a help button to the article of the current page.
- Screenshots: `tools/docs-screenshots` against the throwaway `bellevie_docs_demo` database.

## Open for the owner (mockup)
Where the buttons sit, how the index and an article look, and whether actions a person may not do are shown as a locked line
(recommended) or left out entirely.

## Articles
Getting started: Signing in and your account; Finding your way around; Dashboard.
Rooms: Rooms; Room types; Amenities; Guest reviews; Pricing optimizer.
Reservations: Bookings and calendar; One booking; Invoices; Transactions; Amount changes.
Client Sheet: Daily Sheet; Checking a guest in; The guest panel; Payments, refunds and Quick Pay; Check-out, moves and
merges; Hand over lists; Room history; Company statements; Shift close; Day close; Door cards; Buildings and rooms; Excel
data and Google Sheet.
Report and Analytics: Traffic overview; Visitor sessions; Lead report; Daily Sheet report; Bulk upload.
CRM: Leads and enquiries; One lead; Proposals, proformas, invoices and payments of a lead; Guests; Documents and signing.
Content: Blog; Blog categories; Pages; Gallery; Testimonials; FAQ; Events; Restaurant; Conference hall; Menus.
Inventory: Stock on hand; Purchase orders; Reorder list; Stock entries; Stock counts; Bar closing sheet; Items and units;
Suppliers; Inventory reports; Inventory setup.
System: Page builder and contact page; Email templates; Email design; Companies; History; Staff and permissions; Device
approvals.
Settings: General; Appearance; Social media; Pricing; Payments; Invoices; Bookings; Documents; Leads and analytics;
Statuses; Email / SMTP; Security.
