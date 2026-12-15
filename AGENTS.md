# Bellevie Hotel — AI Agent Context Guide

> Read this file at the start of every session. It tells you exactly what this project is, how it's structured, and the conventions to follow so you don't repeat work or break things.

---

## Project Overview

**Bellevie** is a full-stack hotel management CMS built with **Laravel 11**. It covers:
- Public-facing hotel website (rooms, blog, booking, contact, pages)
- Full admin panel (`/admin`) with CRUD for all entities
- Drag-and-drop **Page Builder** for the home page and CMS pages
- **CRM** for guests and bookings
- Cloudinary image management

**Stack:**
- PHP 8.2 / Laravel 11
- Blade templates (no Livewire, no Inertia, no Vue/React)
- Bootstrap 5 + Bootstrap Icons (`bi-*`)
- Cloudinary for image storage (`cloudinary-labs/cloudinary-laravel ^3.0`)
- MySQL database
- No build pipeline (Vite/Mix not used — CDN assets only)

**Admin URL:** `/admin` — protected by `admin.auth` middleware (`AdminAuth.php`)  
**Admin login:** `AuthController` → custom session-based auth (not Laravel's built-in Auth guard)

---

## Directory Structure

```
app/
  Http/
    Controllers/
      Admin/          — all admin CRUD controllers
      Frontend/       — public-facing page controllers
    Middleware/
      AdminAuth.php   — checks session('admin_user')
  Models/             — Eloquent models
  Services/
    CloudinaryService.php   — Cloudinary upload/delete
    ImageService.php        — wraps CloudinaryService, used by controllers
  Traits/
    HasImages.php     — polymorphic image relationship trait

database/
  migrations/         — numbered 000000–000021

resources/views/
  layouts/
    admin.blade.php   — admin shell with sidebar nav
    app.blade.php     — frontend shell
  admin/              — all admin views (CRUD)
  frontend/           — public pages
    blocks/           — Page Builder block partials (one per block type)
    builder-content.blade.php — renders builder_data sections on frontend
  components/
    image-picker.blade.php

routes/web.php        — all routes (frontend + admin)
```

---

## Models & Database

| Model | Table | Key Fields |
|---|---|---|
| User | users | name, email, password, is_admin |
| Room | rooms | room_type_id, name, slug, price_per_night, is_active, is_featured, builder_data |
| RoomType | room_types | name, slug |
| Amenity | amenities | name, icon, is_active |
| Booking | bookings | room_id, guest_id, check_in, check_out, status, total_price, cancellation_token |
| Guest | guests | first_name, last_name, email, phone, is_vip |
| GuestNote | guest_notes | guest_id, user_id, note, type |
| BlogPost | blog_posts | title, slug, content, user_id, blog_category_id, is_published, featured_image |
| BlogCategory | blog_categories | name, slug, description, is_active |
| Gallery | gallery | title, url, url_thumb, category, sort_order, is_active |
| Testimonial | testimonials | guest_name, guest_title, content, rating, is_featured, is_active, avatar |
| Page | pages | title, slug, content, use_builder, builder_data (JSON), is_published |
| Menu | menus | name, location, is_active |
| MenuItem | menu_items | menu_id, parent_id, title, url, sort_order, is_active |
| Setting | settings | key, value, group — accessed via `Setting::get('key', 'default')` / `Setting::set('key', 'value')` |
| SysSeo | sys_seo | page, title, description, og_image_url |
| Image | images | url, url_thumb, original_filename, cloudinary_public_id |
| ImageRelation | image_relations | polymorphic pivot |
| **Faq** | **faqs** | **title, description, category, is_active, sort_order** |

### Faq Model — Categories
```php
Faq::CATEGORIES = [
    'booking'    => 'Booking',
    'hotel'      => 'Hotel',
    'restaurant' => 'Restaurant',
    'conference' => 'Conference',
    'finance'    => 'Finance',
    'general'    => 'General',
]
```
Scopes: `scopeActive()`, `scopeByCategory()`  
Accessor: `$faq->category_label`

---

## Routes Reference

### Frontend
| Method | URI | Name | Controller |
|---|---|---|---|
| GET | / | home | HomeController@index |
| GET | /about | about | HomeController@about |
| GET | /contact | contact | ContactController@index |
| POST | /contact | contact.send | ContactController@send |
| GET | /rooms | rooms.index | RoomController@index |
| GET | /rooms/{room} | rooms.show | RoomController@show |
| GET | /booking | booking.create | BookingController@create |
| POST | /booking | booking.store | BookingController@store |
| GET | /blog | blog.index | BlogController@index |
| GET | /blog/{post} | blog.show | BlogController@show |
| GET | /blog/category/{category} | blog.category | BlogController@category |
| GET | /page/{slug} | page.show | PageController@show |

### Admin (all prefixed `/admin`, named `admin.*`, behind `admin.auth` middleware)

**Rooms & Types**
- `resource /room-types` → `RoomTypeController`
- `resource /rooms` → `RoomAdminController` + `POST /rooms/{room}/toggle-status`

**Bookings**
- Custom routes (index, calendar, export, show, status patch, destroy, create, store)

**Guests**
- index, show, edit, update, destroy, note

**Content**
- `resource /blog` → `BlogAdminController`
- `resource /blog-categories` → `BlogCategoryController`
- `resource /pages` → `PageAdminController`
- `resource /gallery` → `GalleryController` + `DELETE /gallery/bulk`
- `resource /testimonials` → `TestimonialController`
- `resource /faqs` → `FaqController`
- `GET /faqs/by-category` → `FaqController@byCategory` (JSON, used by page builder)
- `resource /menus` → `MenuController` (acts on `MenuItem` model)
- `resource /amenities` → `AmenityController`

**Page Builder**
- `GET /pages/{page}/builder` → `PageBuilderController@editPage`
- `POST /pages/{page}/builder/save` → `PageBuilderController@savePage`
- `GET /home/builder` → `PageBuilderController@editHome`
- `POST /home/builder/save` → `PageBuilderController@saveHome`

**Other**
- `resource /images` → `ImageController` (Cloudinary image library)
- `GET /pricing`, `POST /pricing/{room}/apply|reset|clear-cooldown` → `PricingOptimizerController`
- `GET /settings`, `POST /settings` → `SettingsController`
- `POST /seo/{seo}/remove-image` → `SeoController`

---

## Admin Sidebar Navigation (admin.blade.php)

Sections in order:
1. **Dashboard** — `admin.dashboard`
2. **Hotel** — Rooms, Room Types, Amenities
3. **Bookings** — Bookings, Calendar
4. **CRM** — Guests
5. **Content** — Blog, Blog Categories, Pages, Gallery, Testimonials, **FAQ**, Menus
6. **System** — Page Builder, Settings

---

## Page Builder

**Editor view:** `resources/views/admin/builder/editor.blade.php`  
Standalone HTML page (does NOT extend `layouts.admin`) — has its own Bootstrap/SortableJS CDN imports.

### Block Types (BLOCK_TYPES JS object)
| Key | Label | Icon |
|---|---|---|
| hero | Hero Banner | bi-image |
| hero-slider | Hero Image Slider | bi-collection-play |
| about | About Section | bi-building |
| why-choose | Why Choose Us | bi-star-fill |
| rooms | Rooms Grid | bi-door-open |
| testimonials | Testimonials | bi-chat-quote |
| gallery | Gallery | bi-images |
| text | Text Block | bi-file-text |
| cta | Call to Action | bi-megaphone |
| video | Video Block | bi-play-circle |
| floating-btn | Floating Button | bi-cursor-fill |
| contact | Contact Info | bi-geo-alt |
| **faq** | **FAQ Section** | **bi-question-circle** |
| divider | Divider | bi-dash-lg |

Each block type has: `label`, `icon`, `desc`, `defaults` (config object), `fields` (array), `preview(cfg)` function.

**Field types:** `text`, `number`, `textarea`, `richtext`, `select`, `toggle`, `color`, `range`, `image`, `feature-list`

**FAQ block config:**
```js
{
  title: 'Frequently Asked Questions',
  subtitle: '',
  category: 'all',   // all|booking|hotel|restaurant|conference|finance|general
  layout: 'expandable',  // expandable = accordion click-to-reveal | rows = always show title+description
  maxItems: '10',
  bgColor: '#ffffff',
}
```

### Frontend Block Rendering
Each block type has a corresponding Blade partial at:
`resources/views/frontend/blocks/{type}.blade.php`

These are rendered by `resources/views/frontend/builder-content.blade.php` which loops through `builder_data` sections.

> **TODO:** `frontend/blocks/faq.blade.php` still needs to be created to render the FAQ block on the public site. It should query `Faq::active()->byCategory($cfg['category'])->take($cfg['maxItems'])->get()` and render based on `$cfg['layout']`.

### How builder data is saved
- **Pages:** stored as `pages.builder_data` (JSON column), `pages.use_builder = true`
- **Home page:** stored as `settings.home_builder_data` via `Setting::set()`

---

## Design System

| Token | Value |
|---|---|
| Primary Gold | `#C9A227` |
| Dark Navy | `#0D1B2A` |
| Framework | Bootstrap 5 |
| Icons | Bootstrap Icons (`bi-*`) |

### Admin View Conventions
- All views `@extend('layouts.admin')`
- Section: `@section('page-title', '...')` and `@section('content')`
- Buttons: `<button class="btn text-white" style="background:#C9A227;border:none;">`
- Gold badge: `<span class="badge" style="background:#C9A22720;color:#C9A227;border:1px solid #C9A22740;">`
- Forms always include `@csrf`; PUT/DELETE use `@method('PUT')` / `@method('DELETE')`
- File uploads: `enctype="multipart/form-data"`
- Error display: `@error('field')<div class="invalid-feedback">{{ $message }}</div>@enderror`

---

## Services

### ImageService
Wraps Cloudinary. Used by controllers that handle image uploads.
```php
$this->images->upload($request->file('image'), 'folder-name');
// returns Image model
```

### CloudinaryService
Direct Cloudinary SDK wrapper. Used internally by ImageService.

### Setting Model
Key-value store for site configuration.
```php
Setting::get('hotel_name', 'Default');
Setting::set('key', 'value');
```

---

## Auth System

- Laravel `Auth` (web guard). `AdminAuth` (`admin.auth`) requires an active user with role `super_admin`, `staff` (or legacy `manager`); deactivated users are logged out.
- Middleware aliases are registered in `bootstrap/app.php` (`app/Http/Kernel.php` is unused in Laravel 11).
- See **Staff & Permissions** below for per-module access control.

---

## Known Pending Work

- [ ] Seeders for FAQ sample data
- [ ] Any new Page Builder block needs a matching `frontend/blocks/{type}.blade.php`

---

## Session History Summary

| Session | Key Work |
|---|---|
| "Build hotel CRM website with Laravel" | Core CMS: rooms, bookings, blog, pages, gallery, testimonials, menus, guests, settings, pricing optimizer, SEO, image library, Cloudinary, blog categories, page builder (all blocks except FAQ) |
| "Build Laravel CMS with admin backend" | Earlier architecture session |
| Current | FAQ CRUD (model, controller, migration, views), FAQ sidebar nav, FAQ routes, FAQ page builder block, AGENTS.md |

---

## Quick Start for New Sessions

1. Read this file (`AGENTS.md`) first
2. Check `routes/web.php` to understand all available endpoints
3. Check `resources/views/layouts/admin.blade.php` for sidebar nav (add new sections here)
4. When adding a new content type: model → migration → controller → routes → views → sidebar link
5. When adding a new page builder block: add to `BLOCK_TYPES` in `editor.blade.php` AND create `frontend/blocks/{type}.blade.php`
6. Always follow the Design System (gold `#C9A227`, Bootstrap 5, Bootstrap Icons)

---

## Analytics & Leads (added 2026-11-27)

**Visit tracking** — `TrackVisit` middleware (appended to the `web` group in `bootstrap/app.php`) calls `App\Services\VisitorTracker`.
- Cookies: `blv_vid` (visitor, 2 years) and `blv_sid` (session, 30 min inactivity). A new `utm_campaign` starts a new session.
- Skips: non-GET, AJAX/JSON, non-200, non-HTML, `/admin/*`, logged-in admins, bots, and when setting `analytics_enabled` = 0.
- Source classification: `direct | organic | social | referral | campaign | email | paid` (UTM params, gclid/fbclid, referrer host).
- Tables: `visitor_sessions` (one row per visit, `lead_id` / `booking_id` = conversion), `page_views` (journey + seconds on page).

**Leads (enquiry pipeline)** — `Lead`, `LeadItem`, `LeadActivity`, `Proforma` models; `Admin\LeadController`.
- Stages: `new → contacted → quoted (Proforma Sent) → negotiation → won | lost` (lost requires `lost_reason`).
- `LeadItem` rows (room / hall / food / service / other: qty × nights-or-days × rate) drive `leads.estimated_value` and proformas.
- Proforma = snapshot of items + discount, service charge %, VAT % (0 when `tax_exempt`). Printable view `admin/leads/proforma.blade.php`.
- Website capture: `App\Services\LeadCapture::fromWebsite()` — used by the contact form and conference inquiry form; links the lead to the visitor session.
- Alerts (`LeadAlertService` + `LeadAlertMail`): new lead, deal won/lost, and daily 09:00 `php artisan leads:remind` digest (follow-up due or `expected_decision_date` passed). Needs the scheduler cron.
- Winning a lead with an email creates/links a `Guest`.

**Routes:** `admin.analytics.index|sessions|sessions.show|leads`, `resource admin.leads` + `leads.status` (PATCH), `leads.activity`, `leads.assign`, `leads.proformas.store|show|destroy`.

**Settings (Leads & Analytics tab):** `lead_alert_email`, `hotel_pan_number`, `service_charge_rate`, `proforma_bank_details`, `proforma_terms`, `analytics_enabled`, `analytics_respect_dnt`.

**Sidebar:** new **Analytics** section (Traffic Overview, Visitor Sessions, Lead Report); **CRM → Leads & Enquiries** (red badge = leads needing follow-up).

---

## Staff & Permissions (added 2026-11-28)

- `users.permissions` (JSON array of `"module.action"`, e.g. `"rooms.edit"`); `super_admin` ignores it and can do everything.
- Registry: `App\Support\Permissions` — groups → modules → actions (`view|create|edit|delete`) → route-name prefixes.
- `CheckPermission` middleware (`admin.permission`) runs on every admin route and maps the route name to module + action
  (index/show/calendar/export → view, create/store → create, destroy → delete, everything else → edit, plus `ACTION_OVERRIDES`).
  Denied → `admin/errors/permission-denied.blade.php` (403) or JSON 403 for AJAX.
- **When adding an admin route:** its name must match a module prefix in `Permissions::MODULES` (or `ALWAYS_ALLOWED`),
  otherwise staff are denied by default. New sidebar links: wrap in `@if($__navUser->canRoute('admin.x.index'))` and add the route to the section list in the `@php` block at the top of the nav.
- **Action buttons in views:** wrap Create/Edit/Delete (and other write) links, forms and buttons in `@canroute('admin.x.create') … @endcanroute` (Blade `if` directive registered in `AppServiceProvider`). Drag-to-reorder lists pass `disabled: @json(!auth()->user()->canRoute('admin.x.reorder'))` to Sortable.
- `User::hasPermission($module, $action)`, `canAccessModule($module)`, `canRoute($routeName)`, `isSuperAdmin()`.
- Staffs menu (super admin only): `admin.staff.*` — add/edit staff, permission matrix, activate/deactivate, reset password. Guards prevent removing the last active super admin or demoting yourself.
- My Account: `admin.profile.*` — every user can edit their profile and change their own password.


---

## Guest Reviews & Booking Complete (added 2026-11-28)

- Marking a booking **Checked out / Complete** (`checked_out`) sets `bookings.completed_at`, logs a "Stay" entry on related leads, and opens a "Stay complete" prompt: **Show QR on screen** (full-screen modal for the guest to scan), **Send thank-you & review email**, or **Copy review link**. The same actions live in the "Guest Review" card on the booking page.
- Each booking has a `review_token`; public page `GET/POST /review/{token}` (`review.show` / `review.store`, `Frontend\ReviewController`). `?via=email|qr|desk|link` records where the guest came from.
- `reviews` table (`Review` model): one per booking, linked to room/guest, `status` pending → approved (shown on the room page) / hidden. Admin: **Rooms → Guest Reviews** (`admin.reviews.index|status|destroy`, permission module `reviews`).
- Email template `booking_complete` (seeded by migration). New shortcodes: `[review_link]`, `[review_button]`, `[review_qr]`, `[check_out_date]`. `[review_button]`/`[review_qr]` stay as text in the editor and become a button / embedded PNG QR when sent (`emails/partials/booking-body.blade.php`, works in any booking template).
- QR codes: `App\Services\QrCode::svg()` / `::png()` (package `chillerlan/php-qrcode`).
- Leads: `Booking::relatedLeads()` / `Lead::relatedBookings()` match on `leads.booking_id`, guest, or email. Stay completed, thank-you email sent and review received are logged on the lead timeline; the lead page has a "Stays & Reviews" card.

---

## History / Audit Trail (added 2026-12-04)

- Every admin write request (POST/PUT/PATCH/DELETE, plus `admin.bookings.export`) is recorded by the `RecordHistory` middleware (`admin.history`, on the admin route group) into `activity_logs` (`ActivityLog` model): user, section (permission module), action, description, main record, and every model field change (before → after) collected from Eloquent events by `App\Services\HistoryRecorder`. Failed / validation-rejected requests are not logged. Login and logout are logged in `AuthController`.
- Secrets (password, token, secret, api_key fields and matching Setting keys) are masked. Tracking models (`VisitorSession`, `PageView`) are ignored.
- Read-only: **System → History** (`admin.history.index`, filters by section/user/action/date/record). A "Section | History | This record's history" tab bar is added automatically above every admin section the user may read history for (`admin/history/_section-tabs.blade.php`, included in the layout).
- Permission: every module has a `history` action (`Permissions::HISTORY`, a "History" column in the staff matrix, independent of View). `User::historyModules()` / `canViewHistory($module)`. Staffs / My Account / Login history is super-admin only.
- Analytics permission is split into `analytics_traffic`, `analytics_sessions`, `analytics_leads` (migration converts old `analytics.view`).

---

## Saved List Preferences (added 2026-12-04)

- Generic per-user store: `user_preferences` table (`UserPreference` model) — `user_id`, `area`, `key` (default `filters`), `value` JSON; unique per user + area + key.
  Helpers: `UserPreference::read($user, $area, $key = 'filters')`, `write($user, $area, $value, $key)`, `forget($user, $area, $key)`.
- `RememberListPreferences` middleware (`admin.prefs`, on the admin route group) remembers the query string (filters, tabs, `view=list|board`, sort…) of every admin GET route named `admin.*.index` plus `EXTRA_ROUTES`; `area` = route name.
  - Page opened with filters → saved. Sidebar links and the "Section" tab carry `?restore=1` → always reopen the saved filters (even when clicked from the same page); the flag is stripped by a redirect. Bare page opened from another page (breadcrumb, back) → also restored.
  - Bare page opened from the page itself ("Clear" links), a filter form submitted with all fields empty, or `?reset=1` → forgotten.
  - Never remembered: `page`, `search`, `q`. `admin.history.index` is excluded. Not recorded in History.
- **New list pages** get this automatically if their filters are GET query params; the "Clear" link should point to the bare route. New sidebar links to list pages: `route('admin.x.index', ['restore' => 1])`.

## Lead list redesign (2026-12-04)

- `admin/leads/index.blade.php` list view restyled (scoped `.lx-*` CSS): KPI strip, view tabs with counts (All, Open, My leads, Follow-up due, Conferences, Won, Lost), filter chips (stage multi-select `stage[]`, source, priority, owner, stay/event dates `from`/`to`), "Next step" column, row menu.
- Lead **detail** (`show.blade.php`) and **new/edit form** (`_form.blade.php`) rebuilt to the same design:
  - Shared styles: `admin/leads/_ui.blade.php` (scoped under `.lx`, included once). Stage colours: `Lead::STAGE_STYLES`. Initials avatar: `<x-admin-avatar :name :seed size="sm|lg" />`.
  - Form: section menu (only ≥1600px wide), enquiry type cards and source/seating chips (radio inputs, same field names), rooms + hall/meals/services tables (same `items[n][…]` JS as before), sticky summary with stage, priority, owner, follow-up shortcuts and live estimated value.
  - Detail: header with call/email/WhatsApp, flat stage bar + Mark lost, tabs Overview / Quote and proformas / Stays and reviews / Website journey (`#quote` etc. in the URL opens a tab), owner card, activity composer + timeline (first 8, "Show all").
- Overview tab = `admin/leads/_overview.blade.php`: one-line story of the enquiry + chips + first note / latest activity, then every recorded field grouped (Contact, Stay, Conference, Payment and tax, Pipeline; empty fields hidden), special requirements and the rates table. Links with `data-open-tab="quote"` switch tabs.
- Board view (same filters/tabs as the list): pipeline value bar, stage columns (pill, count, sum; Won tinted), cards with value, date/rooms/pax tags, next step and owner; priority colour edge, red edge when follow-up/decision is overdue. Drag hooks unchanged: `.board-col-body[data-status]`, `.lead-card[data-url]` (PATCH `leads.status`), `#lostModal` for Lost.


## Lead page editing, emailing leads, mail accounts (added 2026-12-04)

- **Edit in place:** every Overview card on the lead page (Contact, Enquiry, Conference / event, Follow-up, Special requirements, Requirements and rates) has an Edit pencil (or click a value). The card turns into a form where it is; Save posts to `PATCH admin.leads.quick-update` (`LeadController@quickUpdate`) with `_section`. The posted fields are laid over the lead's current values (`currentInput()`) and saved through the same `save()` as the full Edit form (validation, item sync, timeline "Updated" entry). JSON 422 errors show under the fields; on success the page reloads at the same scroll position. Rates use `admin/leads/_overview-item.blade.php` rows (room picker fills description and rate). The full Edit page still exists.
- **Mail accounts:** `mail_accounts` table / `MailAccount` (host, port, encryption, username, encrypted password, from, reply-to, `is_default`, `is_active`). Managed in Settings → Email / SMTP (`admin.settings.mail-accounts.store|update|destroy|test`, `MailAccountController`). `$account->mailer()` builds a per-account SMTP mailer at runtime. The default account also becomes the app's default mailer (`AppServiceProvider::configureMail`, skipped in local env). The old single `mail_*` settings were copied into a "Main" default account by the migration.
- **Staff sending account:** `users.mail_account_id` (Staffs form → "Send emails from"). `MailAccount::forUser()` = own active account, else default. Super admins may pick any active account in the composer; staff always send from theirs.
- **Emailing a lead:** header "Email" button, the email address in Contact, "Reply by email" under the customer's message and "Reply / Follow up" on timeline entries open the composer (`#emailModal`): From, To, Cc, template, subject, message, quote original, follow-up, live preview (`admin.leads.emails.preview`, not recorded in History). `LeadMailer` renders `emails/lead-reply.blade.php` (message + signature from the user's name/job title/phone + optional quoted message) and sends; `LeadEmailController@store` saves a `LeadEmail` (exact HTML kept), logs an `email` activity (`meta.email_id`, subject, to, cc, from), sets last contacted, moves New → Contacted. "View email" shows it (`admin.leads.emails.show`). Website messages stored as "Subject: …\n\nmessage" reply as "Re: …".
- **Templates for leads:** email templates whose key starts with `lead_` (seeded `lead_reply`, `lead_follow_up`); lead shortcodes `[contact_name] [first_name] [organization] [lead_reference] [stay_dates] [hotel_name] [user]` (`EmailTemplate::dataForLead`).
- **History:** models can declare `public array $historyHidden` (fields left out of the diff) and `historyLink()` (a "View" link next to the record in History); `HistoryRecorder::ROUTE_VERBS` / `NOT_RECORDED_ROUTES`; requests that flash `error` / `email_error` with no changes aren't logged.

## Lead access, dashboard permission, start page (added 2026-12-04)

- **Lead visibility:** `Lead::scopeVisibleTo($user)` / `isVisibleTo()`. Staff without `leads.view_all` ("See all leads") only see leads assigned to them plus unassigned ones — list, board, KPIs, pipeline value, sidebar badge and the Lead Report (`AnalyticsController`) all use it. Opening another person's lead is denied by `CheckPermission` (checks any `{lead}` route parameter).
- **Assigning:** `leads.assign` ("Assign to staff") is needed for `admin.leads.assign` and for changing the owner in the forms (`LeadController::validated()` keeps the current owner otherwise; `Lead::ownerChoicesFor()` / `ownerLockedFor()` drive the selects). Anyone who can view leads can take an unassigned lead: `POST admin.leads.claim` ("Take this lead" in the Owner card).
- **Module extras:** `Permissions::EXTRAS` (module → extra actions with label + hint), shown under the module in the staff form; `Permissions::actionLabel()`.
- **Dashboard** is a permission module (`dashboard.view`, group "General", no History). Migration `…000006` granted it to existing staff.
- **Start page:** `users.home_route` (Staff form → "Start page after login", options = `Permissions::landingPages()`, only sections they can view). `User::homeUrl()` = start page → dashboard → first section they can open → profile. Login redirects there; `/admin/dashboard` without permission redirects there too.
- Staff form permission editor: one row per section with toggle chips (View/Create/Edit/Delete | History), "Full", "Select all in this group", extras panel.
- Lead page: "Requirements and rates" is one partial `admin/leads/_rates-card.blade.php` (`$ctx` = `ov` | `qt`) used on Overview and Quote tabs; edit and "Generate proforma" happen inside the card; after saving the page returns to the same tab and card.
- History tabs on a record page (`_section-tabs`) are scoped to that record: "<record>" | "History" (record only). The record-history page hides the Section filter. List pages have no History tab (only record pages do); section-wide history is under System → History.
- **CC every outgoing email:** setting `mail_cc_all` (Settings → Email / SMTP, comma-separated). `App\Support\MailCc::apply` listens to `MessageSending` and adds those addresses as Cc on every email the app sends, skipping any already on To/Cc/Bcc.
- **Lead progress:** `Lead::PIPELINE` (new → won, 5 steps) and `$lead->progress` (`step`, `of`, `pct`, `lost`, `won`, `label`; lost leads show "Lost at <stage>" when the timeline is loaded). Shown as a bar under the stage bar on the lead page and under the stage pill in the list.
- **Created by:** `leads.created_by` / `Lead::creator()` — set in `LeadController@store` only (website leads stay null). Shown in the lead header ("Created … by …") and as a third line under the name in the list. Migration `…000007` backfilled it from the first timeline entry.
- **Booking emails:** confirmation and thank-you composers (`admin/bookings/_email-composer.blade.php`) show To and the system Cc read-only, plus a live preview (`POST admin.bookings.email-preview`, not recorded in History). Every send is stored in `booking_emails` (`BookingEmail`: kind, from, to, cc, subject, body, exact HTML) and listed in the "Emails sent" card on the booking page with a viewer (`admin.bookings.emails.show`).
- **Cc** in the lead, booking and invoice composers is the "CC every outgoing email" setting (`MailCc::current($to)`), read-only for staff (a posted `cc` is ignored). A **super admin** gets an editable Cc field prefilled with it (see "Email to one person, super admin Cc" below).
- **Bookings list** (`admin/bookings/index.blade.php`, scoped `.bx-*` CSS): KPI strip (arriving today, in house, pending, revenue this month vs last, payment to collect = confirmed / in-house bookings marked Unpaid or Partial; Paid and Refunded left out) shown only with `bookings.stats`; view tabs (`view_tab`: upcoming, arrivals, in_house, pending, completed, cancelled) with counts; auto-submitting filters (search, status, room, source, payment, stay dates `date_from`/`date_to` = overlapping stays); row menu. `BookingAdminController::filtered()` is shared by the list and the CSV export, so Export CSV downloads exactly the filtered list. Export needs `bookings.export` (`admin.bookings.export` → `export`). Migration `…000009` gave both extras to staff who had `bookings.view`.
- Website bookings: nights are measured check-in → check-out (Carbon 3 `diffInDays` is signed; the old reversed call stored negative nights and totals).
- Migration `…000010` repaired bookings saved with negative nights / amounts (recalculated from the stay dates, same tax rate).

## Booking email from the list, booking calendar, remembered view (added 2026-12-04)

- **Email from the bookings list:** row menu "Email confirmation" / "Thank-you & review" open the same composer as the booking page. `GET admin.bookings.email-composer` (`?kind=thank_you`) returns `_email-composer.blade.php` built by `BookingAdminController::composerData()` (also used by `show()`); `_email-composer-js.blade.php` (`@once`) provides `bmInitComposer(form)` and `bmOpenComposer(url, trigger)`. Sent from the list, the form carries `_back=1` so the send returns to the same filtered list.
- **Calendar** (`admin/bookings/calendar.blade.php`, scoped `.bc-*` CSS, no FullCalendar): "Rooms" mode = rooms × nights timeline grouped by room type (bars check-in → check-out at half-day offsets, pending striped, double bookings flagged, sticky header/room column, occupancy row, click an empty future night → `bookings.create?room=&date=`); "Month" mode = Mon–Sun grid with occupancy, arrivals and departures per day. Click a bar / day → side panel (offcanvas) with booking details, Email (composer) and Call. Month KPIs: occupancy, room nights, arrivals, departures (+ room revenue and average rate with `bookings.stats`). Query: `mode=timeline|month`, `m=YYYY-MM` (not remembered), `room_type`, `status[]` (default `CALENDAR_STATUSES`). ← / → change month, T = this month.
- **List or calendar, remembered:** the sidebar has no Calendar link any more; "All Bookings" points to `admin.bookings.open`, which opens whichever view the user picked last (`UserPreference` area `admin.bookings`, key `view`). The List | Calendar switch (`_view-switch.blade.php`) links to `bookings.open?view=list|calendar`, which saves the choice. The calendar remembers its filters like list pages (`RememberListPreferences::EXTRA_ROUTES`, `IGNORED_ON` drops `m`).

## Lead outcome, requirement versions, proforma permissions (added 2026-12-04)

- **Stage bar** (`leads/show.blade.php`): "Stage" = the 4 working steps (New → Contacted → Proforma Sent → Negotiation); "Outcome" = separate Won / Lost buttons (Won confirms, Lost opens `#lostModal`). A closed lead shows "Won · date" / "Lost · reason"; clicking a step reopens it there. `Lead::progress` label: "Step n of 4 · outcome open" / "Won" / "Lost at …" (lost with unknown stage = step 0).
- **Negotiation** is set by hand, and automatically when a new requirement version is started on a lead at Proforma Sent (the client asked for changes after seeing the quote).
- **Requirement versions:** `leads.requirement_version` (current version = the lead's `items`), `proformas.requirement_version`. A version is locked once it has a proforma (`Lead::requirementsLocked()`, `currentProformas()`); deleting that proforma unlocks it. Locked lines can't change: `LeadController::save()` rejects changed `items` (422 / validation error, `itemsChanged()`), the in-place Edit is hidden, the full Edit form shows the lines disabled (not posted). `POST admin.leads.requirements.amend` (`amendRequirements`, needs `leads.edit`) bumps the version, keeping the lines as the editable copy, and logs it. Earlier versions (`Lead::requirementHistory()`) are rebuilt from their proformas' item snapshots and shown under "Earlier versions" in `_rates-card.blade.php`.
- **Proforma permissions** (lead extras): `leads.proforma_create` (Generate), `leads.proforma_print` (open / print), `leads.proforma_delete` — mapped in `Permissions::ACTION_OVERRIDES`, so `CheckPermission` enforces them on the routes; buttons are hidden to match. Migration `…000011` granted them from leads.edit / view / delete.
- Route audit: every `admin/*` route except login/logout goes through `admin.permission` and maps to a module action (or `ALWAYS_ALLOWED` / super-admin only).
- **Super admin is not locked** (`Lead::requirementsLockedFor($user)`): staff lose Edit and Generate proforma on a locked version (also rejected in `save()` / `storeProforma()`); super admin keeps both ("Locked for staff"). At status `quoted` the lead page opens on the Quote tab (a URL `#tab` wins).

## Booking detail page (first redesign 2026-12-04; replaced by the tabbed page below, 2026-12-11)

- `admin/bookings/show.blade.php` (scoped `.bk-*`): header with call / WhatsApp / Email confirmation, the next action (Confirm → Check in → Check out) and a delete menu; "Stay status" step bar with "Fell through" (Cancel / No show) kept apart — all post to `bookings.status`, with a confirm for check-out, cancel, no-show and backward moves; one arrival/departure notice; Stay, Payment, Emails sent on the left, Guest review, Guest (+ other bookings), Timeline on the right. `show()` passes `$otherStays` and `$currency`. Modals and `#booking-emails` anchor unchanged.

## Booking payment, invoices, amount alerts (added 2026-12-04)

- **Payment** is edited on the booking page (`PATCH admin.bookings.payment`, `bookings.edit`; `Booking::PAYMENT_STYLES` incl. refunded, `PAYMENT_METHODS`).
- **Invoice** (`invoices` table, `Invoice`, `BookingInvoiceController`, `admin/bookings/invoice.blade.php`, `_invoice-modal.blade.php`): generated only after `checked_out`, one active per booking, calculated with `Proforma::calculate` from the booking's room line (`Invoice::draftFor`). Soft deleted so numbers (`INV-YYYY-0001`) are never reused. Permissions `bookings.invoice_create|invoice_print|invoice_delete`.
- **Invoiced = locked** for everyone, super admin included: `Booking` updating/deleting events throw unless only `thank_you_sent_at` / `review_token` change; delete the invoice to change anything. Emails and reviews still work.
- **Amount changes** (`booking_alerts`, `BookingAlert`, super admin only: `admin.amount-alerts.*`, sidebar "Amount Changes" with red count + banner on the booking page): raised from model events when `Booking::AMOUNT_FIELDS` change, a booking is deleted, an invoice's total differs from the booking total, or an invoice is deleted. Raised for every user, including super admins.
- **Guest stays/spend** are recounted (`Guest::recalculateStats()`, invoice total when invoiced), never incremented.
- Pagination: `Paginator::useBootstrapFive()` in `AppServiceProvider`.
- Hotel details for printed documents: `Setting::hotelProfile()`. Optional setting `invoice_terms`.

## Room price change, invoice extras (2026-12-05)

- **Room price** of a booking: "Change price" on the Payment card → `PATCH admin.bookings.price` (`BookingAdminController@updatePrice`, `Booking::repriced()` keeps the tax share). Extra permission `bookings.price` ("Change room price", not granted to existing staff). Blocked while invoiced.
- **Payment status / method changes are not reported** to the super admin any more (removed from `Booking::AMOUNT_FIELDS`; migration `2026_12_05_000013` closed the open ones). Amount alerts: price / amount fields, discount added on the invoice (above the booking's), invoice deleted, booking deleted.
- **Invoice extras:** the Generate invoice modal takes extra lines (`items[n][category|description|quantity|duration|unit_price]`, categories and presets from `LeadItem`, row partial `_invoice-row.blade.php`). `Invoice::extraLine()`; rates are before VAT; extras are marked `extra => true`. A new invoice after a delete is prefilled from the deleted one (`Invoice::draftFor`). No restaurant / conference module exists, so these are typed by hand.
- Tax on the booking page is labelled with `Setting::vatLabel()`. "Prepared by" on invoices / proformas adds the creator's job title when set (Staffs or My Account).

## Winning room leads, invoice pre-fill, proforma disparity, SweetAlert (2026-12-05)

- **Stay dates** are required for `Lead::ROOM_ENQUIRIES` (rooms, rooms_conference) on the new / edit form and the Enquiry card only (other cards still save without them).
- **Won:** `admin/leads/_won-flow.blade.php` (lead page, board drag, form with Stage = Won) asks whether to create the booking(s). `App\Services\LeadBooking` creates confirmed bookings from the room lines (specific room, or free rooms of the room type; quoted rate), all or nothing inside the transaction: unavailable room / missing email, dates or room → 422 on `booking`, lead unchanged. `Booking::scopeOverlapping` (pending, confirmed, checked_in; check-out day is free). Needs `bookings.create`. A won lead without a booking has a "Create booking" button. `bookings.lead_id`, `Lead::activeBookings()`, `Booking::sourceLead()`.
- **Invoice pre-fill:** `Invoice::draftFor` takes the lead's non-room requirements and the latest proforma's discount, service charge and VAT (extras and discount only on the lead's first invoiced booking); a deleted invoice still wins as the starting point.
- **Disparity:** `invoice_disparities` (`InvoiceDisparity::refreshFor`, run when an invoice is issued / deleted) compares the lead's latest proforma with its invoices once all its bookings are invoiced, by category, discount, service charge, tax and total. Shown to super admins in **Analytics → Lead Report** (`admin/analytics/_disparities.blade.php`, sidebar count). Resolve (note) or Reject (note; deletes the invoice) via `admin.disparities.*` (`DisparityController`, super admin only). Conference-only leads have no booking, so no invoice and no comparison.
- **SweetAlert:** `partials/swal.blade.php` (admin layout and page builder). Use `data-confirm="…"` on forms / submit buttons, `await appConfirm()`, `appAlert()`, `appToast()` — never native `confirm` / `alert`. The layout shows `session('success')` as a toast and errors / `session('error')` as a pop-up, so views must not print their own flash boxes.

## Room numbers on quotes and invoices (2026-12-05)

- Room numbers are internal: room line descriptions are the room name only, and proforma / invoice printouts go through `LeadItem::printedDescription()`, which drops a trailing "#number" from room lines (older documents stored it). Room picker dropdowns still show the number. Migration `2026_12_05_000016` cleaned existing lead lines.
- **Stay dates in the rates editor** (`_rates-card.blade.php`): optional Check-in / Check-out (the lead's own `check_in` / `check_out`, one pair for all room lines) shown only when there is a room line; picking both sets the nights of room lines.

## Per-room stay dates and booking date changes (2026-12-05)

- `lead_items.check_in|check_out` (migration `2026_12_05_000017`): a room line's own stay; blank = the lead's dates (`LeadItem::stay($lead)`, `hasOwnStay()`, `stayText()`). Own dates set the line's nights (server and editors). "Different dates for this room" in the rates editor and the lead form; `LeadBooking` checks and books each room for its own dates; `Lead::wonDates()` feeds the Won pop-up, which lists the rooms and confirms "N separate bookings" for the guest before creating them; proforma / invoice room lines print their dates (stored in the item snapshot).
- Booking page "Edit dates": `PATCH admin.bookings.dates` (`updateDates`, `Booking::restayed()`), extra permission `bookings.dates` ("Change stay dates", not granted to existing staff). Refused while invoiced or if the room is taken; amount alerts are raised for the super admin.

## Sent-folder copy over IMAP (2026-12-05)

- SMTP never files a copy in the mailbox's Sent folder, so mail accounts have **"Save a copy in the mailbox's Sent folder"** (`mail_accounts.save_to_sent`, `imap_host` (blank = SMTP host), `imap_port` 993, `imap_encryption` ssl|tls|null, `sent_folder` (blank = detect), status `sent_copy_at` / `sent_copy_error`; migration `2026_12_05_000018`).
- `App\Services\SentFolderCopy` listens to `MessageSent` (registered in `AppServiceProvider`) and finds the account from the mailer name (`account_N`), else the From address, else the default account (outside local). It uploads the exact sent message with IMAP APPEND (`\Seen`) **after the response** (`app()->terminating`), so a send never waits on it. Failures are logged and shown on the account row in Settings, and the email is still sent. The Test button runs it inline (`SentFolderCopy::$inline`) and reports the folder or the error.
- Folder: the configured name (must exist), else the folder the server flags `\Sent`, else common names (`INBOX.Sent`, `Sent`, …). A detected folder is saved to `sent_folder`.
- `App\Support\ImapClient` is a small IMAP client written on raw sockets (LOGIN, LIST, APPEND, STARTTLS, literals), so the host doesn't need PHP's `imap` extension. Status columns are written with a query update (`recordSentCopy`) and listed in `historyHidden`.

## Which account admin emails are sent from (2026-12-05)

- **Rule for every email a user sends from the admin panel** (lead emails, booking confirmation, thank-you & review): `MailAccount::resolveFor($user, $requestedId)`. Staff send from their assigned active account, else the default account, else `.env` mail if there are no accounts. A **super admin** gets a From dropdown (`MailAccount::choicesFor()`, every active account, preselected with their own or the default) when there is more than one account. Staff can't pick: a posted `mail_account_id` outside their choices is ignored.
- Booking composer (`_email-composer.blade.php`) shows From like the lead composer. `BookingConfirmationMail` takes the account (From / Reply-To from it) and is sent through `$account->mailer()`. Without an account it keeps the old From (`booking_enquiry_email` / `hotel_email`).
- Automatic emails (website booking enquiry, lead alerts, daily reminder) always use the default mailer.
- `LeadMailer::accountsFor()` / `resolveAccount()` delegate to the model.
- Mail account **Test** opens a dialog to choose the recipient (own address or the last one used, kept in `session('mail_test_to')`).

## Branded email layout and Email Design page (2026-12-05)

- Every email extends **`emails/layouts/brand.blade.php`** (table-based with inline styles, so it holds up in Gmail, Outlook and Apple Mail). The child sets `$b = App\Support\MailBrand::data()`, `$variant`, `$preheader`, `$pageTitle`, `$headerRight` and `$footerReason` in a top-level `@php`, then fills `@section('content')` with `<tr>` rows.
  - Variants: `banner` (guest emails: navy header with logo or wordmark, full footer), `letter` (lead emails: letterhead, enquiry reference on the right, slim footer), `internal` (staff alerts: compact header, accent line = `$accent`).
- `MailBrand::data()`: name and wordmark (the "Hotel" suffix moves under the name), logo, address / phone / email / website, currency, check-in and check-out times, colours (navy `#0D1B2A`, gold `#C9A227`, `goldText` `#8A6D12` for small text), font stacks. Logo = setting `email_logo_url`, else `logo_url` when `site_logo_type` = image, else the wordmark. `MailBrand::money()` and `::time()`.
- Emails: `booking-confirmation` (`$kind` confirmation | thank_you, passed by `BookingConfirmationMail`). The confirmation adds a stay card, payment summary and "Before you arrive" under the staff message. In `partials/booking-body`, `[review_button]` becomes a "How was your stay?" box whose 5 star links open the review page with `?rating=n` (the review form preselects it), and `[review_qr]` becomes the QR block. Also `lead-reply` (`$reference`, signature with initials), `lead-alert` and `booking-enquiry-staff`.
- **System → Email Design** (`/admin/settings/email-design`, `EmailDesignController`, permission module `email_design`: view / edit; `admin.email-design.preview` → view): email logo (image picker; use a light PNG, since it sits on navy; the letter header puts it on a navy badge), optional footer line (`email_footer_note`), and live previews of all 5 emails with **sample data only** (unsaved Booking / Lead models; desktop / phone toggle). Linked from the sidebar (System), the Settings › Email / SMTP tab and the Email Templates page.
- Migration `2026_12_05_000019` gave `email_design.view` to staff with `email_templates.view` or `settings.view`. It also shortened the default booking-confirmation template text, but only where it was unchanged, because the details card now shows those details.

## Inventory (added 2026-12-06)

- **Spec / plan:** `docs/superpowers/specs/2026-12-06-inventory-module-design.md`, `docs/superpowers/plans/2026-12-06-inventory-module.md`. Routes in `routes/inventory.php` (required inside the admin group of `routes/web.php`), controllers `App\Http\Controllers\Admin\Inventory\*` (base `InventoryController`), views `admin/inventory/**`, assets `public/css/inventory.css` (scoped `.iv-*`) + `public/js/inventory.js` (`ivLines` line editor, `ivBarSheet`), pushed with the new `@stack('page_styles')` / `page_script` via `admin/inventory/_assets`.
- **Ledger:** every stock change is an `InvDocument` (types purchase/GRN, purchase_return, issue, transfer, wastage, complimentary, count, bar_sheet, opening, reversal; numbers `PREFIX-YYYY-0001`) with `InvDocumentLine`s. `App\Services\Inventory\StockPoster::post()` writes append-only `InvMovement`s (signed base qty, cost, `balance_after`), updates cached `InvBalance` (qty + value per item × location) and the item's weighted-average `avg_cost`, all in one transaction. Posted entries are locked (model guards); only a super admin can `reverse()` (a `reversal` entry at the original cost). Never write movements / balances any other way. `HistoryRecorder` ignores both.
- **Units:** quantities stored in the item's base unit (g / ml / pcs); purchase and count units have factors (`InvItem::toBase()`, `formatQty()` → "2 btl + 120 ml"). Reorder / par levels are in count units (per-location overrides in `inv_item_locations`).
- **Negative stock** is refused (`StockException` lists the shortages) unless the location `allows_negative` (Banquet) or the user has `inventory_stock.negative` ticked explicitly (super admins too).
- **Purchase orders** (`InvPurchaseOrder`): draft → pending_approval (total > setting `inventory_po_approval_limit`, default 10000) → ordered ("Awaiting supplier") → partial → received, plus closed_short / cancelled. POs never move stock: `PurchaseReceiver::receive()` creates and posts a GRN linked by `po_line_id`; posting / reversing it calls `applyReceipt(±1)` → `refreshStatus()`.
- **Wastage** above `inventory_wastage_approval_value` (5000) by staff without `inventory_wastage.approve` → `pending_approval`; approving posts it. Counts: blank lines skipped; blind unless `inventory_counts.see_expected`. Bar sheet: one per bar per date, maths in `BarMath` (mirrored in JS); a shortage beyond 2× the spillage allowance needs a note.
- **Permissions:** group "Inventory" in `Permissions::MODULES` (`inventory_stock|items|purchases|issues|wastage|counts|reports|setup`) with extras (`see_costs`, `negative`, `po_approve`, `receive`, `direct_purchase`, `post`, `approve`, `see_expected`, `export`) mapped in `ACTION_OVERRIDES`; `admin.inventory.entries.reverse` is super-admin only. Costs and values are hidden without `inventory_stock.see_costs` (reports excepted).
- **Settings** (Inventory Setup → Rules): `inventory_po_approval_limit`, `inventory_wastage_approval_value`, `inventory_variance_alert_value`, `inventory_price_alert_pct`, `inventory_peg_small_ml`, `inventory_peg_large_ml`. Monthly food / beverage sales for cost % are typed in Setup → Outlet sales (`inv_outlet_sales`).
- **Reports** (`?report=`): consumption, wastage, bar_yield, valuation, `forecast` (`UsageForecast`: run rate over 28 days, days left, run-out date, next month projected) and `loss` (`LossWatch`: theft warning signals: shortages at counts, repeated shortages, bar sheets over allowance, write-offs vs usage (`inventory_writeoff_alert_pct`), usage spikes; "signals to check, not proof"). Charts: `ReportController` returns `charts` specs drawn by `ivChart` in `inventory.js` (`reports/_chart.blade.php` adds a table view); fixed colours per category group in `ReportController::GROUP_COLORS`. Usage = arrivals at kitchen / banquet / housekeeping, or sold / wasted / given away / missing elsewhere.
- **Currencies:** buying is in the supplier's currency (`inv_suppliers.currency`, null = hotel currency); stock, movements, sales and reports are in the hotel currency (setting `currency`, USD; `ExchangeRates::symbol()` / view vars `$cur`, `$home`). POs take their supplier's currency (draft `saving` hook; `exchange_rate` = order-date estimate used for the approval limit, `homeTotal()`). `StockPoster::setCurrency()` fixes `inv_documents.currency` / `exchange_rate` on posting purchases and returns, using the official rate on the entry date, and costs lines at price × rate; a missing rate refuses the post. Rates: `exchange_rates` (CDF per unit, mid of buy/sell), synced from the Banque Centrale du Congo page (`ExchangeRates::sync()` / `parseBcc()`, which reads the JSON embedded in the Next.js payload) by `php artisan rates:sync` at 10:30 and 15:30 Kinshasa time, or **Sync now** / a typed rate in Inventory Setup → Currencies (`setup.rates.sync|store`). Conversion between any two currencies goes through CDF, using the latest rate on or before the date. Migration `2026_12_06_000002_add_currencies_to_inventory.php` (run with `--path`).
- **PO discount and tax** (migration `2026_12_06_000004`): each PO line has `discount_pct` and `tax_rate` (one of `InvPurchaseOrder::taxRates()`, setting `inventory_tax_rates`, default DRC VAT `0,8,16`); `amount` = after discount, before tax; `tax_amount`; `lineTotal()`. The order keeps `subtotal`, `discount_total`, `tax_total`, `total` (= what is paid; the approval limit uses it). Stock is costed at `netUnitPrice()`: after discount, without VAT, unless setting `inventory_vat_in_cost` = 1. Price per unit is per the chosen unit (e.g. per carton).
- **Prices with or without VAT** (migration `…000006`): `inv_purchase_orders.prices_include_tax`, set from setting `inventory_prices_include_vat` (Setup → Rules, 0/1) when the order is created and changeable on the order ("Prices" select), so the setting never changes existing orders. `InvPurchaseOrder::lineAmounts()` does the maths for both: inclusive → VAT taken out of the discounted price; exclusive → added on top. `amount` is always without VAT; `subtotal` / `discount_total` are in the prices as entered; `total` = what is paid. `netUnitPrice()` handles both. JS: `table.iv-lines[data-tax-inclusive]`, `[data-vat-mode]` select fires `iv:recalc` on the table.
- **Receipts / supplier bills** (migration `…000007`, `inv_attachments`, `InvAttachment`, `App\Services\Inventory\ReceiptStore`): several files (JPG, PNG, WebP, HEIC, PDF, ≤10 MB, ≤10 per upload) on the Receive goods form, the direct purchase / return form, and the entry page ("Bill and receipts" card: add later, download, remove). Stored as **private** Cloudinary assets (`type=private`, folder `{upload_folder}/inventory-receipts/{year}`): no public URL; `AttachmentController@show` redirects to `privateDownloadUrl` signed for 5 minutes. Routes `admin.inventory.purchases.attachments.store|show|destroy` (permissions: purchases receive / view / delete). Uploads run after the entry is saved or posted; a failed upload is reported and never undoes the entry. Deleting a draft deletes its files. Tests swap `ReceiptStore` for a fake (`push()` / `remove()` / `signedUrl()`).
- **PO timeline** (`InvPurchaseOrder::timeline()`, `.iv-timeline` on the order page): a list of what actually happened (created, submitted / approved or "within the approval limit", sent, each delivery with its GRN, share of the order, rejects, reversals) followed by the current state or next step. It replaces the old fixed stepper, so a single full delivery never shows a "partial" step.
- **VAT rules in Setup → Rules** are plain choices, not 1/0 boxes: `SetupController::VAT_CHOICES` (title, hint, two labelled options) for `inventory_prices_include_vat` and `inventory_vat_in_cost`; tax rates are chips (`inventory_tax_rates[]`, add / remove, at least one, 0–100) saved sorted and de-duplicated as "0,8,16".
- **Receive goods form:** Pending shows the order unit ("20 Cartoon of 12") with the count below ("240 Bottle"). **Arrived** = everything delivered, rejected goods included, starting filled with what is pending and the ordered cost per unit (after discount, VAT per the rules); changing its unit converts them until typed over. **Rejected** has its own unit (3 bottles out of 2 cartons) and a reason; "Into stock" shows the difference live and warns when more arrived than pending or more was rejected than arrived. `PurchaseReceiver` takes `arrived` + `reject_unit` (form) or the older `qty_entered` (= into stock, rejected on top); with `arrived` the GRN line is kept in the first unit that gives a whole number (arrived unit, reject unit, base) with the price converted.
- **Editing a submitted PO:** `isEditable()` = draft, waiting for approval, or approved with nothing received. Saving a non-draft calls `reopen()` (back to draft, approval cleared), so it must be submitted (and approved) again.
- **Cost precision:** per-base costs (`avg_cost`, `last_cost`, line / movement `unit_cost`) are DECIMAL(18,6) (migration `…000005`), rounded to 6 in `StockPoster`.
- **Look (2026-12-06 redesign):** all styling lives in `public/css/inventory.css` (tokens as CSS variables on `.iv`): cards with a soft shadow, KPI tiles (`.iv-kpi` + icon chip `<span class="iv-kpi-i [red|green|blue|navy]"><i class="bi …"></i></span>`), pill tabs (`.iv-tabs`), filter toolbar card (`.iv-filters`), status pills with a dot, empty states with an icon (`.iv-empty`), a node-and-line PO timeline. Page heads use `<div class="iv-head has-ic"><div>@include('admin.inventory._head-icon')…` (icon = the page's section in `InventoryNav::currentIcon()`). Detail pages use `.iv-main-side` / `.iv-main` / `.iv-side` (side panel moves under the content below 1600px so line tables get the full width).
- **Item picker (Select2 + AJAX):** line editors (PO form, purchases / issues / wastage / opening forms) carry only the items already on their lines (`itemOptions(..., $ids)` + `lineItemIds()`); the item box is a Select2 search (CDN, loaded by `_assets`) calling `GET admin.inventory.item-search` (`ItemSearchController`: name or SKU, 20 per page, `?location` = the table's `data-location` for stock available; prices only with see_costs or PO create). The route is in `Permissions::ALWAYS_ALLOWED`; the controller requires a route from `ItemSearchController::FORMS`. Select2 events are jQuery-only, so `select2:select` re-dispatches a native `change`.
- **JS:** `inventory.js` has the line editor's `fmt()` and the chart's `chartFmt()`: they are in one closure, so never reuse a function name there.
- **Header navigation:** see "Header navigation (every section)" under Client Sheet; Inventory's list and badges come from `App\Support\InventoryNav`.
- **Departments** (migration `2026_12_06_000003_add_departments_to_inventory.php`, run with `--path`): a department is an inventory location that isn't a store (`InvLocation::departments()`). PO lines and direct-purchase lines have `department_id` ("For department"; blank = keep in the delivery location), so the same item can be ordered for Bar and Kitchen on one PO. `PurchaseReceiver` copies it to the GRN line; posting a purchase (`StockPoster::handOver`) then creates and posts one `issue` per department from the receiving location (`inv_documents.parent_id` = the GRN, `InvDocument::parent()` / `handovers()`). Rejected goods are not handed over. Reversing the GRN reverses its handovers first; a handover can't be reversed on its own.
- **Reports by location:** every report takes `?location=` (picker on the reports page; tabs and CSV export keep it). `UsageForecast::movements|usedByItem|itemForecasts|monthlyUsage` and every `LossWatch` method take an optional location id. At one location consumption = the usage rule there (arrivals include stock moved in), cost % is whole-hotel only; the forecast's on order = lines for that department (or delivered there with none); a consumption point's stock cover is the stores'.
- **Departments report** (`?report=departments`, `App\Services\Inventory\DepartmentReport`, view `reports/_departments.blade.php`): per location for the month: **ordered** for it (PO lines with that department, or none and delivered there; orders dated in the month, not draft / cancelled; before VAT, in hotel currency via the PO's `exchange_rate`), **received from orders** (GRN purchase movements, at the price paid), **issued from stores** (issue / transfer in by hand; hand-overs from orders excluded via `parent_id`), **used** (`UsageForecast::usedSql` rule), **pending on orders** (open orders, today) and **in stock now**. Used and stock are at average cost (hand-overs are costed at the item's average, not the purchase price). With `?location=` it shows that department's items (base qty, `formatQty`) and its order lines (dated in the month or still open). CSV = the summary, or the items with a location.
- **CSV import** (Items → Import, Suppliers → Import; routes `admin.inventory.{items|suppliers}.import|import-template|import-store`, mapped to `create` in `ACTION_OVERRIDES`; trait `Admin\Inventory\ImportsCsv`, view `admin/inventory/import.blade.php`, result panel `_import-result.blade.php`). `CsvReader` handles BOM, `;` / tab separators, header aliases and "1,234.5" numbers. Whole file checked first: any error → `ImportException` lists every row, nothing imported.
  - `ItemImporter`: columns in `ItemImporter::COLUMNS`. Existing item (same SKU, else name, case ignored) is never changed; several rows for one item = stock at several locations. Category / supplier / location matched by `CsvReader::norm()` (case + spaces) and created once when new (location type from `guessType()`; a switched-off location is refused, never duplicated). `opening_qty` in the count unit, `unit_cost` per count unit → one posted `opening` entry per location; an existing item gets opening stock only where it has no stock yet (re-import is safe). Stock, new locations and new categories need `inventory_setup.edit`; new suppliers need `inventory_purchases.create`.
  - `SupplierImporter`: skips names already in the system or earlier in the file; `tax_number` → `pan_number`; currency = home currency stored as blank.
- **Tax label:** inventory pages never print a fixed "VAT": views get `$tax` (= `Setting::vatLabel()`, shared by the `admin.inventory.*` view composer), JS reads `window.ivTaxLabel` (set in `_assets`), `InvPurchaseOrder::taxLabel()` and the Setup rule texts (`SetupController::withTaxLabel()`) use it too. Proforma / invoice "PAN / … No" and the Settings tax-number label follow it as well.
- **Supplier insights** (`SupplierInsights`, `suppliers/_insights.blade.php`): Spend, Delivery, Price changes and Recent orders cards on the supplier page, each behind its own extra on `inventory_purchases` (`supplier_spend|supplier_delivery|supplier_prices|supplier_orders`, not granted to existing staff).
- **History tabs on inventory pages:** a view can name its record with `historyRecord` (model, or `false` for none), e.g. the bar sheet page passes that day's sheet. On a record history page the record tab links to the model's `historyLink()` (`InvDocument`: bar sheet → its bar and day, count → count sheet, else the entry); the fallback `.show` route is used only when its parameter is that model's class. Inventory history pages (`module=inventory_*`) also show the inventory links in the top bar.
- **Tests:** `phpunit.xml` + `tests/Feature/Inventory/*` run on `bellevie_claude_test`, a copy of the dev schema (`php tests/Support/clone-schema.php`, then migrate the inventory migration with `--path`), each test in a rolled-back transaction: `php artisan test --filter=Inventory`.
- Migrate the inventory tables alone with `php artisan migrate --path=database/migrations/2026_12_06_000001_create_inventory_tables.php`.

## No-show reasons, apology email, cancel permission (added 2026-12-08)

- **No show** on the booking page opens `#noShowModal` (`admin/bookings/_no-show-modal.blade.php`) → `POST admin.bookings.no-show` (`BookingAdminController@markNoShow`, permission `bookings.edit`). Left: reason (radio list from setting `no_show_reasons`, JSON array, or "Other" + typed text), internal note (appended to `internal_notes`), "Send an apology email" (ticked by default) with From / To / Cc / subject / message. Right: live preview (`email-preview`, kind `no_show`), hidden when unticked. Staff must pick a listed reason; "Other" (typed) is super admin only (`Booking::allowsOtherNoShowReason()`, enforced in validation), unless no reasons are set up. Saves `bookings.no_show_reason|no_show_at|no_show_by` (`Booking::noShowUser()`); shown in the notice and timeline; cleared if the booking is moved back to another status. `bookings.status` refuses `no_show`.
- Apology email = template `booking_no_show` (Email Templates), sent through `sendBookingEmail()` like the other booking emails → stored in `booking_emails` (kind `no_show`, sender = `user_id`). `emails/booking-confirmation.blade.php` `$kind = no_show` ("We missed you" header + booking reference card). Also previewed on System → Email Design. New shortcode value `[hotel_name]` for booking templates.
- **Settings → Bookings** tab: add / remove no-show reasons (`no_show_reasons_present` marker; trimmed, de-duplicated). `Booking::noShowReasons()`.
- **Cancel** needs the extra `bookings.cancel` ("Cancel bookings"; not granted to existing staff). Without it the Cancel button is hidden and `bookings.status` refuses `cancelled`. Cancelling now sets `cancelled_at`.
- **Revenue this month** (bookings list KPI) uses `Booking::EARNING_STATUSES` (confirmed, checked_in, checked_out); pending, cancelled and no-show never count.
- Tests: `tests/Feature/Bookings/NoShowTest.php`.

## Lead invoices and the invoiced lock (added 2026-12-08)

- A **won** lead with **no booking** and at least one proforma gets **Generate invoice** (Outcome area and Quote tab → `#leadInvoiceModal`) → `POST admin.leads.invoices.store` (`LeadInvoiceController`). Lines, discount, service charge, tax (and tax-exempt) are copied exactly from the **latest proforma**; staff type the date, notes and terms. One active invoice per lead (`Lead::invoiceBlocker()`). Shares the `invoices` table and `INV-YYYY-0001` numbers with booking invoices (`booking_id` null; `lead_id`, `proforma_id`, `lead_snapshot`, `tax_exempt`). `Invoice::booted` skips booking-only logic when there's no booking. A directly invoiced lead can't create a booking (`LeadBooking`).
- Page `admin.leads.invoices.show` (`admin/leads/invoice.blade.php`, tables only so dompdf can render it; `$pdf` flag), **Download PDF** `admin.leads.invoices.pdf`, delete `admin.leads.invoices.destroy` (soft delete, number never reused; listed as deleted under the Invoice section).
- **PDF + Cloudinary:** `App\Services\InvoicePdf` renders with dompdf (`dompdf/dompdf`; logo embedded as data URI, no remote access) and uploads it as a **private** Cloudinary asset (`{upload_folder}/invoices/{year}`), recording `pdf_public_id|pdf_bytes|pdf_stored_at|pdf_error`. Download = 5-minute signed `privateDownloadUrl`; if the copy is missing it renders and stores again. A failed upload never undoes the invoice. Tests swap `InvoicePdf` for a fake.
- **Permissions** (lead extras, not granted to existing staff; super admin always): `leads.invoice_create`, `leads.invoice_print` (open + PDF), `leads.invoice_delete` — mapped in `ACTION_OVERRIDES`.
- **Invoiced = stage locked:** `Lead::invoiceNumbers()` / `isInvoiced()` (its own invoice or an invoice on one of its active bookings); `LeadController::changeStatus()` refuses any stage change (422 / `status` error), the stage bar and form select are disabled, board cards can't be dragged. Shown as a navy "Invoiced · INV-…" chip next to Won (lead page), an "Invoiced" pill under the stage (list) and on the board card (`Lead::invoicedIds()`). Delete the invoice to unlock.
- Tests: `tests/Feature/Leads/LeadInvoiceTest.php`.

## Masked emails and phone numbers (added 2026-12-08)

- Guest / client emails and phones are shown in full only with the extra **`guests.see_contacts`** ("See emails & phone numbers", not granted to existing staff; super admin always). Everyone else sees `f••••••@domain.org` / `••••••• 234`.
- `App\Support\Contact`: `visible()`, `email()`, `phone()`, `any()`, `text()` (masks emails and 8+ digit numbers inside free text: timeline notes, History descriptions, flash toasts), `field()` (History diffs, by `Contact::FIELDS`). Blade: `@contactEmail($v)`, `@contactPhone($v)`, `@contacts … @else … @endcontacts`. Hide `mailto:` / `tel:` / WhatsApp links when not visible.
- Masked on: leads list / board / page / composer / timeline, bookings list / page / calendar panel (JSON carries masked values; `mailto` / `tel` only when visible) / composers / no-show modal, booking CSV export, guests, reviews, conference enquiries, History.
- **Search:** use `Contact::orWhereEmail($q, $col, $term)` / `orWherePhone()` instead of `like` on contact columns. Masked users only match the whole email (case ignored) or the whole number (8+ digits, with or without country code), so a partial search can't rebuild a value.
- **Edit forms:** contact inputs use `Contact::inputValue()` / `placeholder()` (empty with the masked value as placeholder); controllers call `Contact::keep($request, $model, [...])` first, so a blank field keeps the stored value. Lead emails always go to `$lead->email` for masked users.
- Not masked: printed / PDF proformas and invoices, and emails sent to staff mailboxes (lead alerts, booking enquiry).
- Tests: `tests/Feature/Contacts/ContactMaskingTest.php`.

## Copy block and screenshot blur (added 2026-12-08)

- `App\Support\Protect::blocksCopy()` + `partials/protect.blade.php` (included right after `<body>` in `layouts/admin` and, with `printable => true`, in the proforma / booking invoice / lead invoice pages; never in the dompdf render). Staff only; super admins are never affected.
- Setting `admin_block_copy` (default on, Settings → Security → "Block copying"): no text selection, copy / cut, right-click, drag, Ctrl/Cmd+A/S/P and printing of admin pages (print shows a "turned off" note). Form fields (input, textarea, select, contenteditable) keep selection, copy and paste. Lifted by the extra `guests.copy_text` ("Copy text & print pages"). Printable documents can still be printed.
- **Page blur** (`Protect::blursScreenshots()`, setting `admin_blur_screenshots`, default on, own switch "Blur the page"): a shield ("… · Click to show the page") hides the blurred page for three reasons, in `partials/protect.blade.php`:
  - `key`: Cmd+Shift (Mac), the Windows key, Alt (not while typing in a field; AltGr ignored), PrintScreen, and the developer-tools shortcuts (F12, Ctrl+Shift+I/J/C, Ctrl+U, Cmd+Opt+I/J/C/U, also prevented). Stays until clicked (Cmd+Shift+4 releases the keys before the drag); any other key reaching the page (an ordinary Cmd+Shift+T) unblurs it.
  - `away`: tab hidden or window lost focus (focus moving into an iframe on the page doesn't count); clears when focus returns.
  - `tools`: developer tools open, found by timing a `debugger` statement every 1.5 s (pauses only when tools are open, docked or not); can't be clicked away. Window-size checks are deliberately not used (Chrome's side panel / zoom give false positives). Deactivating breakpoints in the tools defeats it.
  - **Reload on tampering** (both copy block and blur): a MutationObserver (started only at `DOMContentLoaded`: while a long page is still arriving the browser appends text to text nodes it already started, which looks exactly like an in-place edit and made long staff pages reload themselves into "This page was changed in the browser") reloads the page when a text node is edited in place outside a form field (page scripts replace text, they never edit nodes; the Elements panel does), when the shield / `style[data-pg-style]` is removed or its attributes change, when `pg-nocopy` / an expected `pg-blur` is removed from body, or when a filter is put on a body child while blurred. Closing developer tools (after two slow `debugger` checks in a row, > 300 ms) also reloads. `reloadPage()` never reloads twice within 15 s (`sessionStorage.pg-reload`): it shows "This page was changed in the browser · Click to reload it" instead (protects against extensions that keep rewriting the page).
  - Testing note: browser automation that attaches the DevTools protocol (e.g. the in-app browser's script / page-read tools) makes `debugger` pause, so the page looks like it has developer tools open and reloads; test with real clicks or leave the page idle.
  - A plain PrintScreen, screen recorders and phone cameras can't be caught. Lifted by `guests.copy_text` ("Copy, print & screenshot").
- No watermark (tried and removed at the user's request).
- Tests: `tests/Feature/Contacts/CopyProtectionTest.php`.

## Documents and e-signature (added 2026-12-08)

- **Spec / plan:** `docs/superpowers/specs/2026-12-08-documents-esign-design.md`, `docs/superpowers/plans/2026-12-08-documents-esign.md`. Admin routes in `routes/documents.php` (required inside the admin group), controllers `Admin\Documents\*`, views `admin/documents/**`, assets `public/css/documents.css` + `public/js/documents.js` (force-added: `/public/css|js/*` is git-ignored).
- **CRM → Documents** (permission module `documents`: view / create / edit / delete, extras `send` "Send for signing", `record` "Record a signed copy", `download` "Download signed PDFs", `attach` "Attach to leads", `detach` "Remove from leads"; not granted to existing staff). List: title, created, category (+ status, lead filters). A document has a title, short description, category (setting `document_categories`, JSON list, Settings → Documents) and optionally a lead; one signer (name, company, title, email).
- **Tables:** `documents` (soft deletes; status draft → sent → signed, or cancelled; `expired` is derived), `document_versions` (every upload is a new version; only the current one is used; older ones super admin only), `document_requests` (one per send; token stored as sha256, `code` encrypted), `document_signatures` (one per signed document), `document_emails` (stored copies of every email sent).
- **Files:** private Cloudinary assets (`App\Services\Documents\DocumentFiles`: `push` / `fetch` / `signedUrl` (5 min) / `remove`; folder `{upload_folder}/documents/{year}/{versions|signed|paper}`). Uploads are normalised in the browser with pdf-lib (`dxNormalisePdf`) so FPDI can read them, then checked on the server by `PdfInspector` (page sizes; `InvalidPdf` = locked / unreadable). Tests swap `DocumentFiles` for an in-memory fake.
- **Signature boxes:** drawn on the PDF pages in the edit screen (`fields` JSON on the version, page + x/y/w/h as fractions, at most 20). A new version keeps the boxes whose page still exists; uploading a new version closes any active link (status back to draft).
- **Three ways to sign:** (1) **Signing link** — `DocumentMailer::sendLink` sends the link email and then the 6-digit code in a separate email; the signer opens `/sign/{token}` (`Frontend\DocumentSignController`, throttled), enters the code (5 wrong = locked), draws or types a signature, fills name / company / title / date, agrees, and `DocumentSigning::sign` stamps it (`DocumentStamper::stamp()`: FPDI, the signature + four lines in every box, the document's own pages only) and emails the signed copy. The **signing record** (`DocumentStamper::record()`, dompdf: who, when, IP, browser, code check, fingerprints of the version shown and of the signed copy) is a separate private file (`document_signatures.record_public_id|record_sha256`, migration `2026_12_08_000005`), **super admin only**: "Signing record" button on the Signed card, `admin.documents.signing-record` (in `SUPER_ADMIN_ONLY`). The signer and staff never get it (download, signed-copy email, Signed PDF); the signer's IP is shown to super admins only. (2) **PDF by email** — `sendAttachment`; the office later records the returned copy. (3) **At the office** — print, then **Record signed copy** (`admin.documents.record`: PDF / JPG / PNG + the four fields). Recording or signing locks the document and cancels any active link.
- **Link and code:** the code never expires; the link expires after setting `document_link_days` (default 14, 1–90, Settings → Documents). Sending again creates a new link and a new code; the old ones stop working (`replaced`). If the document changed (new version) the old link says so.
- **Who can see the code:** only the signer's mailbox and super admins ("Show code" on an active link, `admin.documents.requests.code`, in `SUPER_ADMIN_ONLY`). Stored email copies and previews show `••••••` and hide the link (`#link-hidden`); `SentFolderCopy::maskNext()` masks the code in the IMAP Sent-folder copy; `code` / `token_hash` are hidden from History. The Cc-all setting does get the code (the Cc'd address is a super admin).
- **Email templates:** `document_sign_request`, `document_sign_code`, `document_attachment`, `document_signed` (Email Templates; shortcodes `[signer_name] [signer_company] [document_title] [sign_link] [sign_button] [sign_code] [link_expiry_date]`). Layout `emails/document.blade.php` (brand banner). Previewed on System → Email Design with a sample document (sample code 123456).
- **History:** admin actions through `RecordHistory`; the signer's own steps (opened, wrong code, code entered, signed) are written by `DocumentSigning` with actor "Signer · email" (`HistoryRecorder::log(..., $actorName)`). Lead timeline gets a system entry for sends and signing; the lead Overview has a Documents card (`admin/leads/_documents-card.blade.php`).
- **Document page:** Signed card (signer details, method, signature image, download), file / versions, boxes editor, Sent (each request with opened / code entered / wrong codes / status), Get it signed, Details, Timeline (built from versions, requests, signature and emails).
- **Delete = soft delete** (`deleted_at`, `deleted_by`, migration `2026_12_08_000006`): versions, signature, requests, emails and every Cloudinary file are kept; active links are cancelled. Super admins get a **Deleted** tab on the list (`?deleted=1`, not remembered by list preferences) with who / when and **Restore** (`PATCH admin.documents.restore`, route `->withTrashed()`, `SUPER_ADMIN_ONLY`; a sent document comes back as draft because its link was cancelled). `Document::resolveRouteBinding` lets a super admin open a deleted document on GET routes only (page, PDFs, emails), read-only (`isLocked()` is true when trashed); staff get 404.
- **Lead page → Documents tab** (`admin/leads/_documents-tab.blade.php`, `$part` = pane | modals; shown only with `documents.view`, count on the tab, opens from `#documents`): the lead's documents (category, created by, updated, status). **New document** (`documents.create`) = modal posting to `documents.store` with the lead (signer filled from it), then the document page for the PDF and boxes; **Add existing** (`documents.attach`) = document search, `PATCH admin.documents.attach` (`attachLead`; the lead must be visible; moving a document off another lead also needs `detach`, and without it the search only lists documents on no lead); **Remove from lead** × (`documents.detach`) = `DELETE admin.documents.detach` (`detachLead`). Both are only filing, so they work on signed documents. Migration `2026_12_08_000008` turned any `documents.link` into both; **Delete** (`documents.delete`, signed = super admin) posts `back_to_lead` and returns to the lead. Replaces the old Overview documents card.
- **Search-as-you-type pickers** (Select2 + AJAX, `admin/documents/_picker.blade.php`: `<select data-dx-picker data-url data-placeholder data-extra data-submit>`, works in modals; only the chosen option is in the HTML): `GET admin.documents.lead-search` (`DocumentLookupController@leads`: by reference, name or organization, lost last; only leads assigned to the user or unassigned, all with "See all leads"; needs documents view) on the create form, the Edit details modal and the list's lead filter; `GET admin.documents.search` (`@documents`: by title, leaving out `?lead`'s own documents, not deleted; mapped to `link`). 20 per page, `{results, more}`. `lead-search` is mapped to `view`, `search` and `attach` to `attach`, `detach` to `detach` in `ACTION_OVERRIDES`. Saving details keeps a linked lead the user can't see; picking a new one needs it visible.
- **Documents list:** columns Title, Created by (+ date), Last updated, Category, Status, Lead. Filters: search, category, status, lead (picker), and for super admins **Created by** (`?created_by=`, ignored for staff); a `?lead=` the user may not see is ignored. Filters other than search are remembered (`RememberListPreferences`).
- **Fallback if FPDI stamping isn't good enough:** replace `DocumentStamper::stamp()` with a Node (pdf-lib) script on the server; nothing else changes.
- Tests: `tests/Feature/Documents/*` (`php artisan test tests/Feature/Documents`).

## Local email goes to MailHog (added 2026-12-08)

- `config('mail.catch_all')` (env `MAIL_CATCH_ALL`, on by default when `APP_ENV=local`): every email goes to the `catch` mailer (MailHog, `MAIL_CATCH_HOST` / `MAIL_CATCH_PORT`, default 127.0.0.1:1025): the default mailer is switched to it (`AppServiceProvider::configureMail`) and `MailAccount::mailer()` returns it for account emails (leads, bookings, documents).
- Only the mail account **Test** button (Settings → Email / SMTP) sends through the real server: `MailAccount::mailer(real: true)`. Caught emails never get a Sent-folder copy (`SentFolderCopy::accountFor` returns null for anything not sent by an `account_N` mailer).
- Open MailHog at http://127.0.0.1:8025. Tests: `tests/Feature/Mail/LocalMailCatchTest.php`.

## Two-factor sign-in (added 2026-12-08)

- **Spec / plan:** `docs/superpowers/specs/2026-12-08-two-factor-design.md`, `docs/superpowers/plans/2026-12-08-two-factor.md`. Method: authenticator app (TOTP, RFC 6238: 6 digits, 30 s, SHA-1), written in `App\Support\Totp` (no package); QR via `App\Services\QrCode`.
- **Settings → Security:** `two_factor_enabled` (default 0) and `two_factor_remember_days` (default 15, 0–90, 0 = never offer "Remember this device"). Saved only when the form carries `two_factor_present`. Applies to every admin user, super admins included.
- **Flow:** the password signs the user in (`AuthController@login`; with 2FA on, "Remember me" is held in the session and given only after the code). `AdminAuth` then keeps every admin page closed until the session has `TwoFactor::SESSION` = user id, redirecting to `admin.two-factor.setup` (no app yet) or `admin.two-factor.challenge` (JSON requests get 401). This also gates "Remember me" logins and sessions signed in before 2FA was switched on. Pages: `TwoFactorController` (routes `admin.two-factor.*`, outside `admin.auth`, POSTs `throttle:10,1`), standalone views `admin/auth/two-factor/*` in the login page's style.
- **Users columns** (migration `2026_12_08_000007`): `two_factor_secret` (encrypted), `two_factor_confirmed_at`, `two_factor_recovery_codes` (encrypted list of sha256 hashes), `two_factor_last_step` (a code works once), `two_factor_device_key`. All in `$hidden` and `User::$historyHidden`. `User::hasTwoFactor()`.
- **App\Services\TwoFactor:** `enabled()`, `rememberDays()`, `required($user)`, `passed()`, `markPassed($req, $user, app|recovery|device|setup)`, `verifyCode()`, `useRecoveryCode()`, `newRecoveryCodes()` (8, `xxxxx-xxxxx`, shown once via `admin.two-factor.codes`), `enable()`, `reset()`, `forgetDevices()`, `deviceCookie()` / `deviceRemembered()`. 5 wrong codes in a session → signed out.
- **Remembered device:** cookie `blv_2fa` = `user_id|expiry|HMAC(app key, id, expiry, device key, password hash)`, httpOnly, secure on https. It stops working when the password changes, the device key is rotated ("Forget remembered devices" on My Account, or a 2FA reset), the user is deactivated (AdminAuth), or remembering is set to 0.
- **My Account** card: status, recovery codes left, Forget remembered devices, New recovery codes, "Set up again" (password required; `admin.profile.two-factor.*`). **Staffs** edit page (super admin): Reset two-factor (`admin.staff.two-factor-reset`).
- **History:** module `auth`, action `two_factor` ("Two-factor"), events `setup`, `passed` (with method), `failed`, `locked`, `device`, `forget`, `codes`, `reset`. The profile / staff 2FA routes are in `HistoryRecorder::NOT_RECORDED_ROUTES` because they write their own entry.
- **Emergency:** `php artisan two-factor:disable` (switch off) and `php artisan two-factor:reset {email}` (lost phone, no recovery codes).
- Tests: `tests/Unit/TotpTest.php`, `tests/Feature/Auth/TwoFactor*Test.php`. Tests that act as an admin while 2FA is on must add `withSession([TwoFactor::SESSION => $user->id])`.

## Payments, Normalisée, Invoices menu and companies (added 2026-12-08)

- **Spec:** `docs/superpowers/specs/2026-12-08-payments-invoices-companies-design.md`. Migration `2026_12_08_000009_add_payments_invoices_companies.php`. Routes in `routes/invoices.php` (required inside the admin group). Shared styles: `admin/invoices/_ui.blade.php` (scoped `.fx-*`).
- **Payments** (`booking_payments`, `BookingPayment`, `BookingPaymentController`): a booking can have several payments. Each one has an amount, a date and a method from `BookingPayment::METHODS`. Each method defines its fields (stored in `details` JSON; reference / bank / holder are also copied to columns) and whether a proof is required:
  - cash: voucher number (unique among payments that aren't deleted, `BookingPayment::uniqueReference()`) and proof
  - cheque: number, bank, owner, date and proof
  - card: bank from Settings, auth code, optional last 4 digits
  - virtual card: transaction ID, date, holder
  - bank transfer: received into, sender, sender bank, reference, date and proof
  - other: reference, description and proof
  Each method has a `hint`, shown under its section header (`.pm-head`) in the modal.
  Rules come from `BookingPayment::rules($method)`; errors go into the `payment` error bag, which reopens `_payment-modal`. A payment above the balance is refused.
  - **Proofs** are private Cloudinary files (`App\Services\PaymentProofs`, folder `{upload_folder}/payment-proofs/{year}`, opened through a 5-minute signed link).
  - **Banks** are configured in Settings → Payments (`payment_banks` JSON: name, account name / number, swift; `BookingPayment::banks()`), together with `normalisee_url`.
  - **Payment status is derived** by `Booking::refreshPaymentStatus()`: no payments = pending, then partial or paid against `amountDue()` (the invoiced amount once invoiced, else `total_amount`). Refunded is a manual toggle (`bookings.payment`). Bookings that never had a payment record keep their old status. The booking create form no longer sets a payment status.
  - Payments can still be recorded after invoicing (`Booking::EDITABLE_WHEN_INVOICED`). Deleting a payment is a soft delete; on an invoiced booking only a super admin can do it.
  - Permissions (booking extras): `payment_record`, `payment_proof` (both granted to staff with `bookings.edit`), `payment_delete`, `payment_refund`.
- **Invoices** now have `type` = internal | normalisee | collated (`Invoice::TYPES`, `typeStyle()`, `displayNumber()`), and the link table `invoice_booking` (`amount` = that stay's share). The invoiced lock goes through the pivot (`Booking::invoices()`, `lockingInvoice()`, `isInvoiced()`), so a collated invoice locks every stay on it. `Invoice::nextNumber()` gives `INV-YYYY-0001`; a type-normalisee record has no number of ours.
- **Normalisée** (DGI e-invoicing, https://edef.dgirdc.cd/esfe/pos): the number is stored as `invoices.normalisee_number|date|by|at`. It is unique among invoices that aren't deleted, enforced by the generated column `normalisee_active` with a unique index; a deleted invoice's number can be used again, with a note.
  - **"Send to Normalisée"** on a checked-out booking (`admin.invoices.booking-normalisee`, `_normalisee-modal`) opens the DGI site and records the number. Only the first click opens the site: after that the button (`[data-open-dgi="booking-{id}|invoice-{id}"]`, remembered in the browser's localStorage `nrm-dgi:<key>`) reads "Normalisée entry" and only reopens the dialog, whose link opens the site again. If the stay has no invoice of ours yet, it creates a normalisee-type invoice with the amount typed in. Generating our own invoice later upgrades the same row to internal and keeps the number.
  - The Generate invoice modal and the collate dialog also take an optional number.
  - Recording a number needs `invoices.normalisee`; changing one already recorded needs `invoices.normalisee_amend` (`PATCH admin.invoices.normalisee`). Errors go into the `normalisee` error bag.
- **Companies** (System → Companies, `Company`, `CompanyController`, module `companies`: CRUD; soft delete): legal details, billing contact, and `invoice_type`:
  - `individual`: Generate invoice and Normalisée.
  - `collate`: "Add to queue" only.
  - `collate_individual`: both.
  `Booking::invoiceModes()` gives `[individual allowed, queue allowed]`. Collating companies also have `collate_day` (default 5) and `last_collated_until`, which the system keeps up to date; staff can't change it once a collated invoice exists.
  - The bookings list has a Company column (name links to the list filtered by it, with the invoicing type) and a company filter (`?company=`, Select2 picker, remembered like the other filters); the CSV export has a Company column.
  - Bookings get a `company_id`, set with the picker on the booking create form or the Guest card (`PATCH admin.bookings.company`; refused when invoiced). Choosing the company picker uses `admin.companies.search` (always allowed; `?collating=1`).
  - Queue: `bookings.collate_queued_at|by` (`admin.bookings.queue|unqueue`, needs `bookings.invoice_create`).
  - The edit page shows insights: stays, revenue, balance, queue, 6-month chart, recent invoices and stays, and collation status with "Collate now".
- **Collation** (`App\Services\CollatedInvoice`): over a month range, for checked-out stays whose check-out falls in the range and that are on no other collated invoice. Mode A = every such stay; mode B = queued stays only (default B for `collate`, A for the others). A stay that already has its own invoice goes in with that invoice's figures, and its own invoice still decides what the guest owes.
  - Preview: `GET admin.invoices.collate-preview` (JSON). Create: `POST admin.invoices.collate`; this stores the PDF (`admin/invoices/collated.blade.php` through `InvoicePdf`), clears the queue and moves `last_collated_until` forward.
  - Deleting a collated invoice (`admin.invoices.destroy`) puts mode-B stays back in the queue and resets `last_collated_until` (the snapshot keeps the previous value).
  - `Company::collationStatus()` gives ok / due / overdue: stays up to the end of last month that aren't collated yet, overdue after `collate_day`. Shown as alerts on Invoices and Companies, and as a red sidebar count on Invoices.
- **Invoices menu** (Reservations → Invoices, `InvoiceController`, module `invoices`: view / delete, extras `print`, `collate`, `normalisee`, `normalisee_amend`, `export`):
  - KPIs and collation alerts.
  - Tabs: All, Internal, Normalisée, Collated, Missing Normalisée, plus Not invoiced and Queued, which list bookings.
  - Filters: search, type, Normalisée has / missing, company, payment method, invoice dates, created by, and Deleted for super admins.
  - Columns: invoice / Normalisée number, booking(s), company, payment type and date, invoice date, created date.
  - A tax column (`Setting::vatLabel()`, amount + rate, or "Exempt") and a footer with the totals of every invoice matching the filters (count, tax, total, before tax; plus "This page" when paginated). The CSV export has the tax rate and amount.
  - CSV export of the filtered list, and the Collate dialog (`_collate-modal.blade.php`; `?collate={company}` opens it preselected).
- Tests: `tests/Feature/Invoices/PaymentsInvoicesTest.php` (fakes `PaymentProofs` and `InvoicePdf`).
- Blade gotcha: a directive glued to a word (`yet@if(...)`) is not compiled. Leave a space or a non-word character before `@`.

## Lead payments and Normalisée (added 2026-12-09)

A won (or open) lead **without a booking** now follows the same path as a booking: proforma → record payments → invoice, and it can be sent to Normalisée.

- **Payments** reuse `booking_payments` (migration `2026_12_09_000001_add_lead_payments`: `booking_id` nullable, new `lead_id`). A payment belongs to a booking *or* a lead. `Lead::payments()`, `amountDue()` (invoice total once invoiced, else the latest proforma), `amountPaid()`, `balance()`, `paymentBlocker()` (lost, has a booking, or no proforma yet). A lead that has payments can't be turned into a booking (`LeadBooking`).
- Shared recording logic: trait `Admin\Concerns\RecordsPayments::paymentInput()` (method rules, `payment` error bag, no more than the balance, details / reference / bank columns, proof uploaded first), used by `BookingPaymentController` and `LeadPaymentController` (`admin.leads.payments.store|proof|destroy`). Voucher numbers stay unique across bookings **and** leads. Each payment is logged on the lead timeline (type `payment`).
- **Permissions** (lead extras, granted by the migration to staff with `leads.edit`): `leads.payment_record`, `leads.payment_proof`, `leads.payment_delete`. Once the lead is invoiced only a super admin can remove a payment. Payments can still be recorded after invoicing.
- **UI:** Quote tab → "Payments" card (`admin/leads/_payments-card.blade.php`: proforma/invoice total, paid, balance, progress bar, list with proof links). The booking modals `_payment-modal` and `_normalisee-modal` are shared: pass `$payAction`, `$payRef`, `$payWhat` / `$nrmAction`, `$nrmTotal`, `$nrmSubject`, `$nrmKind` instead of `$booking`.
- **Normalisée on leads:** "Send to Normalisée" (outcome area and Invoice section; `admin.invoices.lead-normalisee`, needs `invoices.normalisee` **and** `leads.invoice_create`). It records the official number on the lead's invoice if there is one, otherwise creates a Normalisée-only record (`type = normalisee`, `number` null) from the latest proforma; the amount typed becomes the total (tax derived when it differs from the proforma). The record locks the stage like an invoice (`Lead::invoiceNumbers()` shows "Normalisée …"). Same "first click opens the DGI site, afterwards 'Normalisée entry'" behaviour (`nrm-dgi:lead-{id}`). Record / amend on an existing invoice uses `admin.invoices.normalisee` (amend needs `invoices.normalisee_amend`).
- **Generate invoice** takes an optional Normalisée number and date (needs `invoices.normalisee`; unique). If the lead already has a Normalisée-only record, Generate invoice turns that row into our invoice (`INV-…`, number kept), as on bookings. A record can't be printed (redirects with a note) until then; deleting it frees the number and unlocks the lead.
- The lead invoice print page shows the Normalisée number, and Paid / Balance due when payments exist. The Invoices menu payment columns, method filter and CSV include lead payments (`InvoiceController::paymentsFor`).
- Tests: `tests/Feature/Leads/LeadPaymentsTest.php`.

## Tax exemption document, back button, PDF upload (added 2026-12-09)

- **Tax-exempt leads need the uploaded document first.** `Lead::taxDocument()` = a not-deleted document on the lead in the category `Document::TAX_CATEGORY` ("Tax exemption") that has its PDF (`current_version_id`); `taxDocumentReady()` / `taxDocumentBlocker()`. Until it exists a tax-exempt lead can't be: quoted (`storeProforma`), marked Won (`changeStatus`; a new lead can't be created as Won + exempt), booked (`LeadBooking`), invoiced / sent to Normalisée (`invoiceBlocker()`), or paid (`paymentBlocker()`). Stages before Won, notes, emails and documents still work. The lead page shows a warning (also in the Documents tab, whose New document dialog is prefilled with the category and a title); when the file is there it shows "exemption document on file".
- The old manual "Document received" tick (`leads.tax_document_received`) is no longer shown or saved; the column is unused. "Exemption document they will provide" stays as a free-text note.
- `Document::categoriesForUse()` = Settings categories + "Tax exemption" (always offered when creating / editing a document and validating its category); `Document::categories()` stays exactly what Settings holds.
- Lead page and Edit form have a visible **Back to leads** (`admin.leads.index?restore=1`, so the saved filters / view reopen) / **Back to lead** button before the breadcrumb.
- **Document PDF upload** (`documents.js`): if the browser can't prepare the PDF (pdf-lib missing or failing) it uploads the original and lets the server's FPDI check decide (a second CDN is tried for pdf-lib). A server refusal is logged (`Document PDF refused: …`) and shows the real reason in brackets after the standard text. Both the browser and the server used to show the same "This PDF can't be used" text with no log.
- Tests: `tests/Feature/Leads/LeadTaxDocumentTest.php`.

## Organization picker on leads (added 2026-12-09)

- Lead **Organization** (new / edit form and the in-place edit on the lead page) is `admin/leads/_org-picker.blade.php`: a Select2 field with tags. The user types a new name ("Use “…” as a new organization") or searches the companies list and picks one; either way it is saved as plain text in `leads.organization` (no company link). Search = `GET admin.companies.search?names=1` (returns `{id: name, text: name}`; inactive companies left out), allowed for anyone who can create / edit leads as well as the earlier roles. Reuses the Select2 assets and styles of `admin/documents/_picker`.
- Tests: `tests/Feature/Leads/LeadOrganizationPickerTest.php`.

## Documents: Mark as completed (added 2026-12-09)

- For a document that only needs its file on record (tax exemption certificate, ID copy…), no signature: **Mark as completed** on the document page (`PATCH admin.documents.status`, `action=complete`, same `documents.edit` permission as Cancel / Reopen) and a one-click **Mark completed** on each draft row of the lead's Documents tab (posts `back_to_lead`).
- New status `completed` (`Document::STATUSES`, teal pill; `isCompleted()`, `canBeCompleted()`); `documents.completed_at|completed_by` (migration `2026_12_09_000002`). Needs the PDF; allowed from draft or sent (an active signing link is cancelled); never from signed / cancelled / deleted. Writes a "marked completed" system entry on the lead timeline.
- A completed document can't be sent or recorded as signed and hides the "Get it signed" card and editable boxes; **Reopen** returns it to draft (also clears who / when). Cancel still works. Not locked like signed: the file can be replaced and it can be deleted by anyone with `documents.delete`. The documents list filters by Completed.
- The lead tax-exemption rule (`Lead::taxDocument()`) accepts any not-cancelled document in the "Tax exemption" category that has its PDF, completed or not.
- Tests: `tests/Feature/Documents/DocumentCompleteTest.php`.

## Documents added to several leads = one copy per lead (added 2026-12-09)

- An **original** document (no lead, not a copy) can be added to many leads. Lead page → Documents → **Add existing** (`PATCH admin.documents.attach`, permission `documents.attach`) now creates a **copy** for that lead (`Document::copyForLead()`): same title / category / description, the same Cloudinary file and signature boxes (a new `DocumentVersion` row pointing at the same `public_id`; files are never deleted when versions or documents go), a fresh draft, signer from the lead. `documents.master_id` (original) and `documents.follows_master` (migration `2026_12_09_000003`).
- Everything that used to be per document is now per lead: status, signing link and code, signature, **Mark as completed**, signed record, emails, history. Completing or signing Ram's copy never touches Shyam's.
- Only originals are offered by the picker (`DocumentLookupController::documents`: `lead_id` and `master_id` null; ones the lead already has a copy of are left out). A lead's own document (created from the lead, or older ones with `lead_id`) can't be added to another lead. The same original can't be added twice to one lead. A lead timeline entry is written.
- **Remove from lead** (×, `documents.detach`) on a copy **deletes the copy** (soft delete like any document: versions, signature and emails kept; signing links cancelled; signed copy = super admin only). The original and other copies are untouched. On a lead's own (non-copy) document × still just detaches it.
- **Versions:** a new file or changed boxes on the **original** (`DocumentVersionController::store|fields` → `Document::syncFollowingCopies()`) reach copies that `follows_master` and are still **drafts**. Sent / signed / completed / cancelled copies keep their file and show "The original has a newer file" with **Use the newer file** (`PATCH admin.documents.use-master`, permission edit; replaces the file, cancelling an active signing link). A new file or changed boxes **on a copy** sets `follows_master = false` (only that copy changes; banner "This copy has its own file or boxes" with **Use the original again**).
- A copy stays on its lead (the lead picker is read-only in Details); an original with copies can't be attached to a lead. The original's page has an **Added to leads** card (`_copies-card.blade.php`); the documents list has a "Copy" chip and an Originals / Lead copies filter (`?kind=original|copy`).
- Tests: `tests/Feature/Documents/DocumentCopyTest.php`.

## Files on the lead activity log (added 2026-12-09)

- The activity composer (Note / Phone Call / Email / Meeting / WhatsApp) has **Attach files**: photos (JPG, PNG, WebP, HEIC) or PDFs, up to 10 files of 10 MB per entry. Text is optional when a file is attached (`leads.activity`, `leads.edit`).
- Files are **private Cloudinary assets** (`App\Services\LeadFiles`, folder `{upload_folder}/lead-files/{year}`, same pattern as `PaymentProofs`); table `lead_activity_files` (`LeadActivityFile`, migration `2026_12_09_000004`). Uploaded before the entry is saved: if Cloudinary refuses, nothing is logged and the typed text stays. Shown as chips under the entry; opening one (`GET admin.leads.activity-files.show`, `leads.view`, lead visibility rules apply) redirects to a 5-minute signed link. No remove button yet. Word / Excel files aren't accepted (raw Cloudinary assets need a signed-link format check against the real account first).
- Tests: `tests/Feature/Leads/LeadActivityFilesTest.php` (swaps `LeadFiles` for a fake).

## Tax exemption belongs to companies (added 2026-12-09)

- **Only companies are exempt, never individuals.** Migration `2026_12_09_000005`: `companies.tax_exempt`, `documents.company_id`, `bookings.tax_exempt` + `tax_amount_prev`, `leads.tax_number`.
- **Company** (System → Companies → "Tax exemption" switch): legal name, tax number and address are **optional for now** (`Company::EXEMPT_DETAILS` is empty; put fields back in it to require them again). They print on the invoice when filled in. The certificate is a Document in the "Tax exemption" category filed against the company (`documents.company_id`): the company page's "Add the certificate" (`POST admin.companies.tax-document`) creates it, then the PDF is uploaded on the document page. `Company::taxDocument()` (not cancelled, has its PDF), `taxExemptionReady()`, `taxExemptionBlocker()`.
- **Booking:** "Mark exempt" in the Guest card (`PATCH admin.bookings.tax-exempt`, extra `bookings.tax_exempt`, not granted to existing staff) and a switch on the create form. Needs a company that is exempt, complete and has its certificate (`Booking::exemptionBlocker()`); the lead's rule applies to a stay made from an exempt lead. Marking removes the tax from the total (`Booking::exempted()`: keeps the removed tax in `tax_amount_prev`, takes VAT out of a VAT-inclusive room price); switching off restores it (`unexempted()`). Raises the usual amount-change alert; blocked once invoiced. The company can't be changed while a stay is exempt.
- **Invoices:** an exempt stay (booking flag, or its source lead is exempt even with no proforma) is invoiced at 0 tax with `invoices.tax_exempt`, "TVA EXEMPT" mark, the company's legal name and tax number on the print (`Invoice::draftFor()` → `tax_exempt`; the modal's tax field is locked). If the papers go missing later (certificate cancelled, details removed) `Booking::exemptionProblem()` blocks invoice generation, Normalisée and payments until fixed. Lead invoices already copied exempt from the proforma; they now print the lead's tax number.
- **Lead:** an exempt lead needs the **organization** (the tax number `leads.tax_number` is optional; form + Enquiry card; `Lead::taxDetailsMissing()`); `taxDocumentBlocker()` names the missing organization first, then the missing document. Same gates as before (quote, won, booking, invoice, payments).
- Tests: `tests/Feature/Invoices/TaxExemptionTest.php`.
- **Lead uses its company's certificate:** `Lead::taxDocument()` is the lead's own "Tax exemption" document, else the certificate of the exempt company in the Companies list that the lead's **organization** names (`Lead::exemptCompany()`: active, marked exempt, certificate in order; matched on name or legal name, ignoring case). So picking "Rainforest foundation" from the company list is enough; nothing is re-uploaded on the lead. A company that isn't exempt or has no certificate doesn't count.

## Lead spam filter (added 2026-12-11)

- Junk website enquiries (random names like `YtfpRtpQKxXDwZicrxrwSf`, "Xxxxx LLC" organizations, bot sign-ups) are scored by `App\Services\SpamDetector::check()` in `LeadCapture::fromWebsite()`. Score ≥ 3 (`THRESHOLD`) files the lead as spam: `leads.spam_at|spam_reason|spam_by` (migration `2026_12_11_000001`; `spam_by` null = automatic). Spam sends **no alert**, is not linked to the visitor session as a conversion, has no follow-up date, and conference spam isn't added to `conference_inquiries`. The visitor still sees the normal thank-you.
- Signals: honeypot field `website` (hidden), encrypted form-shown time `_ft` (sent < 2 s = bot), > 3 enquiries from one IP in 10 min, random upper / lower case words, unpronounceable words, single word + "LLC", links / spam phrases, disposable email domains, repeated phone digits. Every public enquiry form includes `<x-spam-guard />` (honeypot + stamp); the conference form also has `<x-recaptcha />` now. Add the component to any new public form that calls `LeadCapture`.
- **Spam is out of everything by default:** `Lead::visibleTo($user, $withSpam = false)` and `needsAttention()` exclude it, so list, board, KPIs, sidebar badge, Analytics, reminders and the documents lead picker never see it. `Lead::visibleTo($user, true)->spam()` is the Spam tab. Direct URLs to a spam lead still open (banner + "Not spam").
- Admin: **Spam** tab on Leads (count, "Delete all spam" with `leads.delete`), row menu and lead page "Mark as spam" / "Not spam" (`admin.leads.spam` POST is **super admin only** (`Permissions::SUPER_ADMIN_ONLY`); `admin.leads.spam.restore` DELETE needs `leads.edit`; both logged on the timeline and in History). `Lead::spamBlocker()`: won, booked, quoted, invoiced or paid leads can't be marked spam.
- **Existing junk:** `php artisan leads:mark-spam` lists website leads that look like spam (untouched only: no proforma, booking, payment, invoice or staff email); `--apply` moves them to Spam. Restoring is safe, so run it on the live server after deploying.
- Tests: `tests/Feature/Leads/LeadSpamTest.php`.

## Emailing proformas and invoices, company contract amount (added 2026-12-11)

- **Company → Invoicing:** `companies.contract_amount` (decimal 14,2, nullable, "Contractual amount"). Informational for now; nothing is calculated from it yet.
- **Proforma / invoice by email** uses the existing lead composer (`#emailModal`: fields on the left, live preview of the exact email on the right). The composer has an **Attach PDF** select (`attach` = `proforma:{id}` / `invoice:{id}`); `LeadMailer::attachableDocs()` lists what the user may attach (proformas need `leads.proforma_print`, the lead's invoice needs `leads.invoice_print`; a Normalisée-only record has no PDF), `resolveAttachment()` rejects anything else with a validation error. `LeadMailer::send()` renders the PDF and attaches it (`attachData`); the email carries an "attached" card, and `lead_emails.attachment_ref|attachment_name` + the timeline entry's `meta.attachment` record it.
- **Where it starts:** a "Send by email" envelope on each proforma row and on the invoice (Quote tab); and a tick-box **"Email it to … after creating / generating"** on the New proforma form and the Generate invoice dialog (`email_after`). Ticked, the controller redirects to the lead page with `session('open_email')` = `proforma:{id}` and the composer opens with that PDF and the standard text; nothing is sent until the user presses Send. The proforma form's `target=_blank` is dropped when the box is ticked.
- **Standard texts:** email templates `lead_proforma` ("Lead: Send proforma") and `lead_invoice` ("Lead: Send invoice"), seeded by migration `2026_12_11_000002` and editable under Email Templates. New shortcodes: `[document_number] [document_total] [valid_until] [balance_due]` (`EmailTemplate::documentData()`). Choosing the template in the composer also attaches the latest proforma / the invoice (`LeadMailer::templateOptions()`); opening from a document button uses that document's own numbers (`documentMessages()`).
- **PDFs:** `InvoicePdf::renderProforma()` renders `admin/leads/proforma.blade.php` in PDF mode (`$pdf`): that page is now tables and plain CSS only (no flexbox), like the lead invoice, so one template serves the print page and the PDF. Lead invoices use `InvoicePdf::render()` as before. Booking and collated invoices are emailed from the Invoices menu / booking page (next section).
- Tests: `tests/Feature/Leads/LeadBillingEmailTest.php` (real dompdf for proformas, fake for invoices).

## Emailing booking and collated invoices (added 2026-12-11)

- **Booking invoice → guest, collated invoice → company's billing contact**, as a PDF attachment. Lead invoices stay on the lead page. Service `App\Services\InvoiceMailer` (`kind()`, `recipient()`, `blocker()`, `defaults()`, `render()`, `send()`), controller `Admin\InvoiceEmailController`, routes `admin.invoices.email-composer|email-preview|email-send|emails.show`, composer `admin/invoices/_email-composer.blade.php` (fields left, exact live preview right; opened with `bmOpenComposer()` from `admin/bookings/_email-composer-js`). Only issued `internal` booking invoices and `collated` ones qualify (not Normalisée-only records, not deleted).
- **Who / from:** From = `MailAccount::resolveFor()` (super admin may choose); To = the guest's email, or the company's `email` (a company without one can't be emailed: add it under Companies); Cc = system "CC every outgoing email" (read-only). Users without `guests.see_contacts` can't type an address: it goes to the one on file.
- **Standard texts:** templates `invoice_booking` ("Invoice: Send to guest") and `invoice_collated` ("Invoice: Send to company"), editable in Email Templates (migration `2026_12_11_000003`). Shortcodes: the booking ones, plus `[document_number] [document_total] [balance_due]` and, for collated, `[company_name] [invoice_period] [contact_name]`. Layout `emails/lead-reply.blade.php` with `$referenceLabel` = INVOICE.
- **Copies:** every send is an `InvoiceEmail` (`invoice_emails`, exact HTML; View at `admin.invoices.emails.show`). A booking invoice is also added to the booking's "Emails sent" (`BookingEmail` kind `invoice`) and logged on the lead timeline.
- **Where it starts:** "Email invoice" on the booking page's invoice card and in the Invoices list row menu; tick-box **"Email it … after generating"** on the booking Generate invoice dialog and the Collate dialog (`email_after`): the page then opens the composer (`session('open_invoice_email')`); nothing is sent until Send.
- **Permission:** invoices extra `invoices.email` ("Email invoices"; granted by the migration to staff who could already open invoices). The preview route isn't recorded in History.
- **PDF:** `admin/bookings/invoice.blade.php` is now tables-only with a `$pdf` flag (dompdf); `InvoicePdf::render()` handles `internal` invoices that have a booking, collated ones and lead invoices.
- Tests: `tests/Feature/Invoices/InvoiceEmailTest.php`.

## "Won" is shown as "Confirmed" (2026-12-11)

- In the lead pipeline the word **Won** is now **Confirmed** everywhere users see it (stage bar, tabs, filters, alerts, Lead Report, messages). Only the display changed: the stored status key, route names, CSS classes (`is-won`) and code identifiers are still `won`.

## Normalisée only after a payment is recorded (added 2026-12-11)

- "Send to Normalisée" (and recording any new Normalisée number) needs at least one recorded payment: on the booking (`Booking::normaliseeBlocker()`), on the lead (`Lead::normaliseeBlocker()`), or, for a collated invoice, on at least one of its stays (`Invoice::normaliseeBlocker()` covers all three).
- **UI:** the Send to Normalisée / Add Normalisée number buttons (booking page, lead page, Invoices list) and the optional Normalisée number field in the Generate invoice dialogs are hidden until then (the booking page says "record a payment first"). The collate dialog keeps its field, labelled "needs a payment on one of the stays".
- **Server:** `InvoiceController::bookingNormalisee|leadNormalisee|normalisee`, `BookingInvoiceController::store`, `LeadInvoiceController::store` and `collate` refuse with the reason. **Amending** a number already recorded is not blocked, and deleting a payment later does not remove a recorded number.
- Tests: `PaymentsInvoicesTest::test_normalisee_needs_a_recorded_payment`, `test_collated_normalisee_needs_a_paid_stay`, `LeadPaymentsTest::test_send_to_normalisee_needs_a_recorded_payment`. Tests that record a number must create a payment first (helpers `paid()` / `paidLead()`).


## Several people on one booking (added 2026-12-11)

- **Model:** `booking_people` / `BookingPerson` (migration `2026_12_11_000004`, backfilled: every existing booking got one primary person). One row per person: own contact details (`first_name`, `last_name`, `email`, `phone`, optional CRM `guest_id` found / created by email), own `room_id`, `check_in`, `check_out`, `nights`, `price_per_night`, `subtotal` (= nights × rate, recalculated in the model's `saving` hook unless `keepAmounts`), `adults`, `children`, `is_primary`, `sort_order`. Exactly one person is **primary**.
- **The booking still owns** status, payments, invoice(s), company, tax exemption, discount, notes, review, emails, collation: one payment record per booking, and one booking-level status (pending / confirmed / cancelled / no show are booking-wide; **checked in / checked out are derived from the people**, see below). The discount is booking-wide (capped at the subtotal), never split per person.
- **The booking's own columns are a summary of its people** (`Booking::syncFromPeople()`): `guest_*` and `guest_id` = primary contact, `room_id` = primary's room, `check_in` = earliest, `check_out` = latest, `nights` / `subtotal` / `adults` / `children` summed, `price_per_night` = the person's rate (one person) or subtotal ÷ nights, tax keeps the same share of the subtotal (an exempt booking's `tax_amount_prev` scales too). So older code (lists, CSV, emails, review, dashboard, Pricing Optimizer) keeps working on the summary. `Booking::created` adds the primary person from the columns (so website bookings, `LeadBooking` and tests need nothing); a booking with exactly one person that is changed through its own columns mirrors them onto the person (`Booking::MIRRORED`). New code must change people through `App\Services\BookingPeople`, never write the summary by hand.
- **Service `App\Services\BookingPeople`:** `add`, `updateDetails`, `changeDates`, `changeRoom` (rate becomes the new room's price unless typed), `changePrice`, `remove` (not the primary, not the last person), and `Booking::makePrimary()` (needs an email). All refuse when invoiced (`assertNotInvoiced`; `BookingPerson` has the same guard), check the room is free (`assertFree`: `BookingPerson::clashing()`, the booking's own people are ignored, so **people of one booking may share a room**, e.g. a second person with rate 0) and report money changes to the super admin through `syncFromPeople($personChanges)` (labels like "Room — Ana", "Stay — Ana", "Rate — …"; single-person bookings keep the old alert lines). `Booking::$skipAlert` / `$skipDefaultPerson` are for building a booking from its people (create form).
- **Availability** is by person: `Booking::scopeOverlapping($in, $out, $roomIds = null)`, `BookingPerson::scopeClashing(...)`, `Room::people()` / `Room::isAvailable()`, `LeadBooking` (clash messages from people). Never filter `bookings.room_id` for availability.
- **Routes** (`bookings.people.*`, all under `admin.bookings.`): `store` (add person, `edit`), `update` (details, `edit`), `dates` (extra `dates`), `room` (new extra `room` "Change a person's room", not granted to existing staff), `price` (extra `price`), `primary`, `destroy` (`edit`). The old `bookings.dates` / `bookings.price` still work for a single-person booking and answer with an error when there are several people.
- **Create form** (`admin/bookings/create.blade.php`): the flat fields (room, dates, guest_*) are the **primary contact**; extra people are `people[n][first_name|last_name|email|phone|room_id|check_in|check_out|price_per_night|adults|children]` (row partial `_person-row`, validated per row, blank rows dropped). Summary sidebar totals every person.
- **Booking page:** Stay card (`_stay-card`) has one block per person; the **CHECK-IN / CHECK-OUT tiles are the date pickers** (flatpickr opens under the tile, the new date is saved straight away through `bookings.people.dates`; the old "Edit dates" button is gone; check-in can't pass check-out and vice versa, so move check-out first when shifting a stay later). "Change room" per person scrolls to and opens that person's inline editor in the Payment card. The Guest card (`_people-list`) lists every person (email, phone, past stays, room and dates) with a **Primary** badge, Make primary, Edit, Remove and **Add person**; company / tax rows stay below. The Payment card lists one line per person with a pencil (see "Inline stay editor" below).
- **Invoice:** still **one per booking**. `Invoice::draftFor()` returns `lines` (one room line per person: description "Room · Person" when several, own dates / nights / rate / VAT flag) plus `line` (the first). Bill-to = the company (legal name, tax number, "Attn: primary contact") when the booking has one, else the primary contact; the Stay box lists each person's room and dates (`booking_snapshot.people`). The Generate-invoice dialog sums every line (per-line VAT-inclusive handling mirrors `Proforma::calculate`). Collated invoices keep one line per booking (rooms joined, nights summed). Payments, Normalisée, tax exemption, collation, alerts and the invoiced lock are unchanged (keyed on the booking).
- **Calendar:** one bar per person in their room (`$stays`), occupancy counts rooms (people sharing a room count once), double-booking is flagged only across different bookings; the side panel is still per booking. **List:** "+N" next to the name, "+N rooms" under the room, search matches every person's name, room filter matches any person's room; CSV lists every room. **Emails:** `[room_name]` lists every room; the confirmation email shows each person's room and dates and one payment line per person (`Booking::stayLines()`).
- **Guest stats:** `Guest::recalculateStats()` counts stays where the guest is primary or another person; spend only for the primary. `Booking::recalculateGuestStats()` refreshes everyone.
- **Not people-aware yet (use the summary):** Pricing Optimizer (primary room only), the guest review page (primary room), dashboard.
- Tests: `tests/Feature/Bookings/BookingPeopleTest.php`.

### Check-in and check-out per person (2026-12-11)

- **Decision:** each person is checked in and out on their own, or everyone at once. `booking_people.checked_in_at|checked_in_by|checked_out_at|checked_out_by` (migration `2026_12_11_000005`, backfilled from the booking status). `BookingPerson::stayState()` = `waiting` | `in` | `out`.
- **The booking status follows the people** (`BookingPeople::settle()`): stays pending / confirmed until the first person is in; `checked_in` while anyone is in (or only some are out); `checked_out` only when every person is out. Cancelled and no-show stay booking-level.
- **Service `BookingPeople`:** `checkIn`, `checkOut` (must be in first), `checkInAll`, `checkOutAll` (also checks in people who never arrived; both return `[count, completed]`). Allowed only on a confirmed or checked-in booking that isn't invoiced (errors under `person`). Each logs a timeline entry naming the person and who did it.
- **Routes** (PATCH, permission = `bookings.edit` like `bookings.status`): `bookings.people.check-in`, `bookings.people.check-out`, `bookings.check-in-all`, `bookings.check-out-all`. Controller actions `personCheckIn|personCheckOut|checkInAll|checkOutAll`.
- **Completion:** when the last person checks out (per person, bulk, or the status bar) `Booking::onCheckedOut()` sets `completed_at`, recounts guest stats and logs the lead "Stay" entry; the controller flashes `open_complete_modal` (Stay complete prompt). An invoice can still be generated only when the booking status is `checked_out`, i.e. everyone is out.
- **Status bar (`bookings.status`) still works:** moving to checked_in / checked_out applies it to everyone (`Booking::applyStatusToPeople()`, via the `updated` hook; `$statusFromPeople` stops the loop), moving back to confirmed / pending clears the stamps, and leaving checked_out clears `completed_at`. A booking created as checked_in has everyone in.
- **UI:** per-person pill (Not arrived / In house / Checked out) + Check in / Check out button in each person's head on the Stay card (`_person-checkin.blade.php`; the confirm for the last person says it completes the stay); "Check in all (n)" / "Check out all (n)" in the Stay card header and on the next-step button of the status bar; "n of N in house" beside "Stay status". Single-person bookings look and work as before.
- Tests: `BookingPeopleTest` (check-in / check-out tests at the end).

### Inline stay editor (2026-12-11)

- The **pencil icon** (no text) on each Payment-card line (`_stay-line.blade.php`, used for one person too) turns that line into inputs in place: **room, check-in, check-out, rate per night**, with live nights × rate = amount, Save / Cancel icon buttons (Enter saves, Esc cancels). No modal. The Stay card's "Change room" button opens the same editor. The Rate, Change room and old "Change price" collapse are gone; **Add a person** and **Edit person** (name, email, phone, adults, children: contact details, in the Guest card) are still dialogs.
- Saves to `PATCH admin.bookings.people.stay` (`BookingAdminController@personStay`, JSON for the editor): one `BookingPeople::changeStay()` call, in one transaction: one availability check, one recalculation, **one amount alert** listing room / stay / rate / subtotal. Errors come back as 422 JSON shown under the row; success flashes a message and reloads at the same scroll position (`sessionStorage.bkReturn`). A new room fills in its list price (editable).
- **Permissions:** the route itself maps to `view` (`Permissions::ACTION_OVERRIDES`); the controller requires each part's own permission only when that part changes: room → `admin.bookings.people.room` (extra "Change a person's room"), dates → `people.dates` (extra "Change stay dates"), rate → `people.price` (extra "Change room price"; a new room's list price is allowed with the room permission). Inputs the user may not change are read-only / disabled. Invoiced bookings are locked (the pencil is hidden and `assertNotInvoiced` refuses). History logs it as "Changed a person's stay on". The older `people.dates|room|price` routes still exist (date tiles use `people.dates`).
- The **date tiles** on the Stay card stay as they were: they already edit in place (click the tile, pick a date, saved straight away) with no dialog.
- Tests: `BookingPeopleTest` (inline editor tests at the end).

### Email to one person, super admin Cc (2026-12-11)

- **Email icon per person:** on the booking page's Guest card (several people only) each person with an email address has an envelope button (icon only, `title` / `aria-label` "Email <name>") that opens the booking email composer addressed to them: `GET admin.bookings.email-composer?person={id}` (`BookingAdminController::composer`, `recipient()`): the person must belong to the booking (404) and have an email (422); the primary resolves to the normal booking email. Shown only with the composer + `send-confirmation-email` permissions. The primary's existing header / Email buttons stay.
- The composer shows "Name · address" in To (masked without `guests.see_contacts`), a hidden `person_id`, and greets the person (`EmailTemplate::renderForBooking($booking, $person)`; the email view uses `$recipient->first_name`). Confirmation and thank-you accept `person_id` (also on the live preview). The mail always goes to the **stored** address (a posted `to` is never used); `booking_emails.to_address` records who got it and the success message names them. A thank-you to another person doesn't set `thank_you_sent_at`.
- **Super admin can change the Cc on the go** in the lead, booking and invoice composers: the Cc field is editable (prefilled with the system Cc, may be emptied or replaced; invalid addresses are dropped, the recipient is never added). `MailCc::forSender($user, $postedCc, $to)` decides (staff or no `cc` field = system list) and `MailCc::sendingOwn()` stops the `MessageSending` listener from adding the system Cc on top. The Cc actually used is stored on the email row (`booking_emails.cc`, `lead_emails.cc`, `invoice_emails.cc`). Not yet editable: documents (signing) and the no-show apology.
- Tests: `BookingPeopleTest` (email icon, composer for a person, stored address, super admin Cc).

## Tax-exempt bookings need payment-by-company consent (added 2026-12-11)

- **Any tax-exempt booking** (marked exempt, or made from an exempt lead), whatever its number of people (`Booking::needsExemptionConsent()`), is only exempt when the **company** pays, never as a personal payment. Before the invoice can be generated, the Generate invoice dialog shows an amber confirmation ("I have checked that the payment for this booking is made through the company's billing"); the button stays disabled until it is ticked, and `BookingInvoiceController::store` refuses without `exempt_consent` (validation error on that field).
- Who confirmed and when: `invoices.exempt_consent_by` / `exempt_consent_at` (migration `2026_12_11_000006`). **Leads without a booking** ask the same (`Lead::needsExemptionConsent()` = the lead or its latest proforma is exempt): the lead's Generate invoice dialog and its Send to Normalisée dialog, enforced in `LeadInvoiceController::store` and `InvoiceController::leadNormalisee` (a missing certificate or payment is reported first). The same confirmation is asked on **collated invoices** (the Collate dialog shows it when any ticked stay needs it: the preview marks each line with `consent`; `CollatedInvoice::create` refuses without `exempt_consent`) and on a **Normalisée-only record** for the booking (`_normalisee-modal` with `$nrmConsent`; error in the `normalisee` bag), both stored in the same `exempt_consent_by/at` columns.
- Tests: `TaxExemptionTest::test_exempt_booking_with_several_people_needs_the_company_billing_consent`, `test_single_person_exempt_booking_needs_the_consent_too_and_normal_bookings_do_not`, `test_collated_invoice_with_an_exempt_multi_person_stay_needs_the_consent`, `test_normalisee_record_for_an_exempt_multi_person_booking_needs_the_consent`, `LeadTaxDocumentTest::test_exempt_lead_invoice_and_normalisee_need_the_company_payment_consent`.

## Booking page: hero, tabs, lazy Emails and History (2026-12-11)

- **Files:** `admin/bookings/show.blade.php` is the shell (permission / state variables in one `@php`, modals, the tab script). Partials in `admin/bookings/show/`: `_styles` (scoped `.bk-*` CSS), `_hero`, `_overview`, `_stay-tab`, `_payment-tab`, `_billing-card`, `_inv-rows`, `_inv-actions`, `_paybar`, `_payments-list`. Lazy tabs in `admin/bookings/tabs/` (`emails`, `history`, `_review-card`). Older partials still used: `_stay-card` (`$compact` on the Overview), `_stay-line` (`$editable`), `_people-list`, `_people-modals`, `_person-checkin`. Partials share the shell's variables, so put anything several partials need in the shell's `@php` (a variable set inside one include is not visible to its siblings).
- **Hero:** breadcrumb on its own line, title ("Ana and 1 other" or the guest's name), status pill, four labelled facts (Stay, Rooms = names only, Billed to = company or primary guest, Booked). Actions: email icon, **More** menu (call, WhatsApp, move back one step, reopen, no-show, cancel, delete: everything rare or destructive) and **one dark primary button** for the next step: Confirm booking → Check in (or Check in all n) → Check out (or Check out all n) → Generate invoice. All reuse the old handlers, confirmations (`$ask()`) and permissions (`$canStatus`, `$canCancel`, `$canNoShow`, `$canCheck`, `$canInvoice`).
- **Progress strip** (Confirmed › Checked in n of m › Checked out › Invoiced › Paid) is **display only**: no click, no hover, a title tooltip says why. The clickable stage bar is gone; status changes only through explicit buttons.
- **Tabs** (Overview · Stay and guests · Payment and invoice · Emails · History), state in the URL hash: `#overview|stay|payment|emails|history`. Old anchors still work (`#guests`→stay, `#payments` / `#invoice`→payment, `#booking-emails`→emails, `#notes` / `#billing`→overview, any element id inside a pane) and the page scrolls to the element. `back()` redirects lose the hash, so a form submit stores the current tab in `sessionStorage` (`bkTab-{id}`, used once; an address hash wins).
- **Overview** (no emails, no timeline): amount-change banner (super admin), lock notice, today's notice (no-show / cancelled / arrival), KPI tiles (Total, Paid, Balance, Nights), Stay card (date tiles, per-person status + Check in / Check out, Add person), Payment summary, Invoice and Normalisée status with the real actions, Notes and requests (pencil → in-place form, `PATCH admin.bookings.notes`, blocked once invoiced), Primary contact, Billing (company Add / Change, exempt state + certificate state + "pay through the company" warning, Mark exempt), Guest review status. **Stay and guests:** stay card, full people list (contact, room, rate, make primary, remove, email icon), rooms and rates editor (pencil = inline). **Payment and invoice:** itemised lines (inline pencil), discount, tax, total, payments with proofs, refund toggle, invoice card.
- **Lazy tabs:** Emails and History are fetched the first time they are opened (or when the hash points to them): `GET admin.bookings.tab-emails` and `admin.bookings.tab-history` return HTML fragments (`BookingAdminController::tabEmails|tabHistory`), mapped to `view` in `Permissions::ACTION_OVERRIDES`; a spinner shows meanwhile and a retry button on failure. `show()` no longer loads `emails`, deleted invoices / payments or timeline data (the "was paid before payments were recorded" check queries deleted payments only in that rare case). The composer modals, the sent-email viewer, the stay-complete prompt and the QR modal stay in the shell, so buttons inside lazy content open them through delegated handlers (`data-bs-toggle` or `[data-person-email]`, `[data-invoice-email]`, `[data-bm-view]`, `.js-copy-review`, `[data-open-tab]`).
- **Inline editors** exist once per tab (Stay and guests, Payment and invoice); a pencil on a tab without one (Overview) switches to Stay and guests and opens it (`window.bkShowTab`). Room options show the room name only, plus the number only when two rooms share a name.
- Tests: `tests/Feature/Bookings/BookingPageTabsTest.php` (hero, tabs, Overview runs no emails query, tab endpoints 200 / 403 / masking / other booking's data, notes, More menu).
- **Hero revisions (2026-12-12):** no reference line under the title (it is in the breadcrumb); a **Back** button (to `admin.bookings.open`) leads the action row; Stay / Rooms / Billed to / Booked and the display-only progress strip live in one white card (`.bk-sum`, Stay is the largest cell). **Needs-attention banner** (`.bk-attn`, `$attention` in the shell's `@php`, rendered at the end of `_hero` so it shows above the tabs on every tab): overdue arrival ("The guest has not arrived", with Check in / Check in all and Mark as no-show), arriving today, leaving today, overdue check-out; it reuses the next-step button through `show/_primary-btn.blade.php`. Quiet one-liners (arrives in N days, in house, no-show / cancelled details) stay in `$notice` on the Overview.

- **Status, dates and alerts (2026-12-13):** the status pill in the hero is a **"Change status to" dropdown** (Pending, Confirmed, Checked in, Checked out, No-show (opens the dialog), Cancelled (needs `bookings.cancel`); current one marked; same `bookings.status` handler and `$ask()` confirmations). It replaces the old Move back / Reopen / Cancel / No-show items, so **More** now only holds Call, WhatsApp and Delete. Locked bookings show a plain pill with a lock. **Date tiles:** check-in has no limit; if it is moved on or past check-out, check-out follows and keeps the stay's length (JS in `_people-modals`, and `BookingAdminController::personDates` does the same server-side; the pencil editor does it too). **Amount Changes** are about money only: `Booking::hasMoneyChange()` skips date / nights / "Stay —" lines, so moving a stay without changing its cost raises no alert, while a new length, rate or room does. Tests: `BookingPeopleTest` (check-in past check-out, no alert for a same-cost move), `BookingPageTabsTest` (status menu).
- **Status menu (2026-12-14):** the pill opens a custom card menu (`.bk-st-menu`, coloured icon chips, one-line hints, tick on the current one, "If it fell through" group for No-show / Cancelled, footer saying Invoiced and Paid follow by themselves). Status is free in both directions among Pending, Confirmed, Checked in, Checked out, Cancelled and No-show: no question for moving back or reopening; confirmations remain only for Check out, Cancel and No-show (the reason dialog). Invoiced and Paid are not statuses: they come from the invoice and the recorded payments (`refreshPaymentStatus()`). An invoiced booking is still locked.
- **Change status button (2026-12-14):** the hero's dark primary button is now **Change status ⌄**, which opens the status menu underneath it (right-aligned). The status pill is display only again. The next-step button (Check in / Check out) is gone from the hero but stays inside the needs-attention banner; when the stay is complete and an invoice can be generated, **Generate invoice** appears as a plain button beside Change status.

## Lead page: hero, facts card, tabs, lazy Activity (2026-12-14)

- **Files:** `admin/leads/show.blade.php` is the shell (permission / state variables in one `@php`, tabs, modals). Partials in `admin/leads/show/`: `_styles` (scoped `.ld-*`, the in-place edit cards `.ov-*`, the email composer `.em-*`; variables are set on `.lx, .modal`), `_hero`, `_alerts`, `_script` (all page JS), `_modal-invoice`, `_modal-lost`, `_modal-email` (composer + sent-email viewer). Tab bodies: `_overview` (+ `_overview-card` per section), `_quote-tab` (+ `_rates-card`, `_payments-card`), `_documents-tab`, and the lazy `admin/leads/tabs/{activity,stays,journey}.blade.php`. The whole page (modals included) sits inside `<div class="lx" id="leadPage">`. Partials need their own `use` lines (a `use` in the shell does not reach them).
- **Hero:** breadcrumb "Leads › LD-…" and "Created … by …" on the top line; avatar, name, **stage pill** (a "Change stage to" dropdown: the four working steps, then Confirmed through the won flow `data-won` and Lost through `#lostModal`; reopening a closed lead keeps its confirm; invoiced = plain pill with a lock, only Confirmed / Lost while the lead is open) and priority pill; actions in this order: **Back** (`admin.leads.index?restore=1`, title "Back to leads"), call, email icon (opens `#emailModal`; greyed with a tooltip when there is no address; masked rules unchanged), WhatsApp, **More** (Edit full form, New proforma, Mark as spam, Delete) and **one dark primary button** for the next step: New → Mark as contacted, Contacted → New proforma, Proforma sent → Move to negotiation, Negotiation → Confirmed; Confirmed and not invoiced → Create booking / Generate invoice / Send to Normalisée (first available is dark, the rest light). All reuse the old handlers, confirmations and permissions (`$canStatus`, `$canOutcome`, `$canProforma`, `$canInvoice`, `$canNrmSend`).
- **Facts card** (Stay / event, Enquiry, Estimated value, Owner with the assign select or "Take this lead"): the "Invoiced · INV-…" chip and booking chips sit under it; its bottom row is the **display-only progress strip** (New · Contacted · Proforma sent · Negotiation · Confirmed or Lost). The old clickable stage bar is gone: the stage changes only through the primary button and the stage menu. A lost lead's strip takes the stage it was lost at from its status entries (`show()` loads only those).
- **Alert banners** (`_alerts`, under the facts card, above the tabs, so every tab shows them; coloured left bar, icon, heading, text, buttons): spam (Not spam), decision overdue / follow-up overdue (Log a call = `data-log="call"` opens the Activity composer, Send reminder = the email composer), tax exemption details or document missing (button to the Documents tab or the Enquiry card), a `proforma` error.
- **Tabs** (Bootstrap tabs, hash in the URL): Overview · Quote and payments · Documents · Activity · Stays and reviews · Website journey (the last two only with content). Old hashes `#quote #documents #stays #journey #activity #overview`, `#activity-12` (right after an email is sent) and any element id inside a tab (`#lead-invoice`, `#ov-contact`) still work (`resolve()` in `_script`). A form that sends the page away and back returns to the same tab through `sessionStorage` (`ldTab-{id}`, 20 s, not for `…/status` forms); `$openTab` still opens Quote at "Proforma sent", an address hash wins.
- **Lazy tabs:** Activity (composer + timeline, first 8 + Show all), Stays and reviews, Website journey are fetched when first opened (or when the hash points to them): `GET admin.leads.tab-activity|tab-stays|tab-journey` (`LeadController::tabActivity|tabStays|tabJourney`, mapped to `view` in `Permissions::ACTION_OVERRIDES`; the `{lead}` parameter goes through `CheckPermission`'s lead-visibility rule, so another owner's lead is 403). A spinner shows meanwhile and a retry button on failure. Buttons inside the fetched HTML work through delegated click handlers (`[data-email-compose]`, `[data-email-view]`, `[data-log]`, `[data-follow]`, `#ldShowAll`); per-element wiring (the file attach) lives in `initLoaded()`. **`show()` no longer loads** `activities`, activity files, `visitorSession.pageViews` or `lead_emails`: it runs one `limit 1` query for the customer's first message (`$enquiryNote`) and counts for the tab badges (`$activityCount`, `$staysCount`); only a lost lead loads its `status` entries (for "Lost at …"). Keep it that way: anything new that needs the timeline belongs in the Activity tab.
- **Overview** (two columns, stacking under 900px): left = Their enquiry (story, chips, first message, Reply by email), Enquiry / payment / tax card, Requirements and rates (`_rates-card` ctx `ov`), Special requirements; right = Contact, Pipeline (priority, owner, next follow-up, decision expected, source, website source, last contacted, …), What is next checklist, Conference / event. Every card still edits in place through `admin.leads.quick-update` (same sections: contact, enquiry, conference, pipeline, requirements, rates). **Quote and payments** = requirement lines and versions, Proformas (print, email, generate invoice, delete, New proforma), Payments, Invoice / Normalisée.
- Tests: `tests/Feature/Leads/LeadPageTabsTest.php` (Overview runs no `lead_emails` / full-timeline query, tab endpoints 200 / 403 / masked / never another lead's data, banner order, primary button per stage). Tests for the timeline composer fetch `admin.leads.tab-activity`.

### Invoiced lead can still get its booking (2026-12-14)

- **Rule change:** a lead invoiced straight from its proforma (`invoices.lead_id`, no booking) is no longer refused a booking. `LeadBooking::create()` runs in **record mode**: the same availability check, then each booking is created as `checked_out` (everyone on it checked in and out, `completed_at` set through `onCheckedOut()` *before* the invoice is attached, since an invoiced booking is frozen) and the lead's invoice(s) are attached through the `invoice_booking` pivot (the link collated invoices use). `invoices.booking_id` stays null, so the invoice is still opened and deleted from the lead (`LeadInvoiceController::belongs()` needs no booking).
- With several bookings the invoice total is split over them in proportion to each booking's subtotal (the last gets the remainder). Payments recorded on the lead (`booking_payments.lead_id`) move to the booking (`booking_id` set, `lead_id` null) and its payment status is recalculated; **payments + more than one booking is refused** (a payment can't be split). A lead without an invoice still refuses to book while it has payments.
- Deleting the lead's invoice unlocks the bookings (`Invoice::deleted` refreshes their payment status and guest stats); the booking can then be invoiced from its own page.
- **UI:** `show.blade.php` `$wonInfo['room']` no longer excludes invoiced leads and carries `invoice` (numbers); `$canWonFlow` loads the Confirmed pop-up for a closed invoiced lead; the hero's **Create booking** shows for a confirmed invoiced lead with no booking; the pop-up (`_won-flow`) says "Already invoiced (INV-…): the booking is added as a record…". The booking page's invoice row (`show/_inv-rows`) shows Open / print and Open lead for such an invoice (no email or delete there).
- Tests: `tests/Feature/Leads/LeadInvoicedBookingTest.php`.

### Booking hero: compact card, clickable progress (2026-12-14)

- The summary card under the booking title (`.bk-sum`, same look as the lead page's facts card) is compact: cells 10px 16px, labels 11px, values 15px, Stay 17px, and the progress strip is one 44px row (16px dots, label beside the dot, notes hidden below 1000px wide through a container query).
- **The strip is clickable again** (`show/_hero.blade.php`): **Confirmed**, **Checked in** and **Checked out** are submit buttons (`form="bkStripForm"`, `name="status"`) posting `PATCH admin.bookings.status`, with the same confirmations (`$ask()`) and the same rules as the Change status menu (checking in/out moves everyone on a multi-person booking; moving back is allowed). The step the booking is on is a plain element; **Invoiced** and **Paid** are never clickable (they follow the invoice and the payments). With no permission, or a locked (invoiced) booking, no step is a button and the tooltip says why.
- Tests: `BookingPageTabsTest` (`test_the_progress_strip_steps_change_the_status_...`, `..._not_clickable_without_permission_or_when_invoiced`).

## Client Sheet: buildings, floors, rooms, daily sheet (added 2026-12-14)

- **Spec:** `docs/superpowers/specs/2026-12-14-client-sheet-design.md`. Replaces the client's Excel sheet (one tab per building, one block per floor, one row per room, running RESTO / LAUNDRY / OTHER / PAYMENT sums, FACTURE numbers). **Separate from the website's `rooms` / `bookings` / `invoices`**; the only shared table is `companies` (the COMPANY column).
- **Tables** (migration `2026_12_14_000001`, models in `App\Models\Sheet\*`, prefix `cs_`): `cs_buildings` → `cs_floors` (unique building + number) → `cs_rooms` (unique building + number; `status` active | blocked + `block_reason`, `default_rate`), `cs_tags` + `cs_room_tag`, `cs_stays`, `cs_charges`, `cs_payments` + `cs_payment_allocations`, `cs_factures`.
- **Setup** (module `sheet_setup`, routes `admin.sheet-setup.*`, sidebar Client Sheet → Buildings & Rooms): buildings sit under the hotel name from Settings (`hotel_name`, shown as the parent heading). **Generate floors** on a building = starting floor number + how many (existing numbers are skipped; 0 = ground floor). **Add rooms** on a floor = optional prefix, first number, how many, tags and usual rate for all of them (numbers that exist anywhere in the building are skipped). Click a room tile to edit number / tags / blocked + reason / rate / notes; tick tiles for a bulk "Add tag / Remove tag" bar; tag chips filter the tiles. Tags are free text (`Tag::named()` matches case-insensitively and creates), colours rotate through `Tag::COLORS`. Rooms and floors with guest records can't be deleted; a room with a guest can't be blocked. **`Floor::heading()`, not `title()`**: `HistoryRecorder::label()` reads a `title` attribute and a `title()` method breaks it.
- **Daily Sheet** (module `sheet`, routes `admin.sheet.*`, `SheetController`, view `admin/sheet/index.blade.php`): date picker (default today, looking back works), building tabs, KPI strip, "Needs attention" (overdue to leave, not arrived, left owing in the last 30 days, in credit; today only), one card per floor with their columns (Room, Guest, Company, Pax, From, To, Rent, Days, Total, Resto, Laundry, Other, Paid, Amount due, Status, Factures), a "Movement since yesterday" block (Total / Opening / Difference, their reconciliation rows). Rows are coloured per company (`Stay::companyColor()`), vacant and blocked rooms are rows too, with **Check in** on vacant ones. Click a row (or ⋯) for the side panel (`admin.sheet.stays.show`, loaded with fetch, forms post back to the sheet and reopen the panel via `?open=`, `_back` validated by `ReturnsToSheet`).
- **Figures are computed, never typed** (`Stay::figures($asOf)`): days = to − from + 1 (their convention; setting `sheet_inclusive_days` = 0 counts nights), `to` = check-out day once left, else the day looked at; charges and payments only count up to the day looked at; `due` = room + charges − paid; `pay` = due | paid | credit (an overpaid stay is "Credit", not "Paid"). Row state (`Stay::state($day)`): expected, noshow ("Not arrived"), checkin, continue, departing, overdue, checkout.
- **Stays:** `StayService` — a room holds one guest at a time, a guest may arrive the day another leaves; status reserved | in_house | checked_out | cancelled; check-out takes a date and freezes the days; "Undo check-out" reopens (room must still be free). A stay with charges, payments or factures can't be removed.
- **Entries:** `cs_charges` (resto | laundry | other, amount, date, note) replace the `=37+30+28…` formulas; `cs_factures` are free references (number, optional amount / date / note), several per stay.
- **Payments:** one `cs_payments` row plus `cs_payment_allocations` (a guest payment has one allocation). A **company payment** (`Sheet\CompanyStatementController::storePayment`, Company Statements page) is spread over that company's stays: the Apply amounts must add up to the amount received and none may exceed what the stay owes (button "Spread oldest first"). Deleting the payment removes all its allocations. Methods = `BookingPayment::METHODS` labels; no proofs yet.
- **Company Statements** (`admin.sheet.companies.index|show`): per company billed / paid / outstanding / oldest unpaid / last payment; statement as of a date with all unsettled stays (tick "Include settled").
- **Permissions (rewritten 2026-12-14, see "Client Sheet permissions and company statements" below):** one module per sidebar screen: `sheet`, `sheet_companies`, `sheet_setup`, `sheet_statuses`, `sheet_data`.
- **Header navigation (every section):** every page of a sidebar section shows that section's links in the top bar (`admin/_topnav.blade.php`, included by the layout; Rooms, Reservations, Analytics, CRM, Content and System come from `App\Support\AdminNav::SECTIONS`, Inventory from `InventoryNav`, Client Sheet from `SheetNav`; the History page of an inventory_ / sheet module follows that module). Links are filtered by permission and the bar only appears with two or more. Adding a page to a section: add it to the matching list there and to the sidebar in `layouts/admin.blade.php`.
- **Building page (2026-12-14):** "Generate floors" is a button in the header that opens a dialog (start number, how many, live preview); there is no inline card. Below the KPIs an **Overview** card shows every floor as a row of room cells (green = guest in, hatched = blocked, grey = free; hover shows tags; click a cell to open that floor and flash the room; tag filter chips dim cells). Floors are **collapsed accordions** (state remembered per building in `sessionStorage` `csOpen-{id}`, Expand all / Collapse all). Page scripts must run on `DOMContentLoaded` (the layout loads Bootstrap after the content): a script that calls `new bootstrap.Modal` at top level kills every handler after it. `.cs-modal` carries the CSS variables too, because Bootstrap moves dialogs outside `.cs`.
- **Payments use the shared dialog (2026-12-14):** guest and company payments on the sheet use `admin/bookings/_payment-modal` (method cards, per-method details, private proof), validated by `RecordsPayments::paymentInput()`; `cs_payments` got `bank_name`, `account_holder`, `details` (JSON) and `proof_*` columns (migration `2026_12_14_000002`). The dialog is pointed at a record from the page with the `pm:configure` event (`{action, ref, balance, what, cap, amount, stay}`); optional `$payExtra` view renders a block after the date row (company statements: `admin/sheet/_pay-spread`, the "Apply to stays" table whose amounts must add up) and `$payHidden` adds hidden inputs. Guests: `admin/sheet/_stay-pay` (include once per page; buttons carry `data-pay='{action,ref,balance,stay}'`; the guest panel closes first because an offcanvas traps focus; a refused payment reloads with the dialog open on the same stay). A guest may pay ahead (no cap at what is due). Errors are in the `payment` bag. Proofs open through `admin.sheet.payments.proof` (extra `payments`, 5-minute signed link via `PaymentProofs::signedLink()`). Cash voucher numbers are unique across bookings, leads and the sheet.
- **Daily Sheet redesign (2026-12-14):** floor map on top, smart ledger below. (1) **Floor map** (`sx-cell`): every room of the chosen building(s) as a cell coloured by state (green in house, red problem = overdue / not arrived, amber leaves today, blue arriving / expected, grey empty, hatched blocked), with a short caption (money due or the problem); click scrolls to and flashes the row, or opens the guest when the row is filtered out; cells outside the filters are dimmed. (2) **Ledger**: one table, floor group rows, columns Room, Guest (+facture numbers), Company, Stay, Rent, Total, Extras (or Resto / Laundry / Other), Paid, Due, Status, actions. The status cell names the problem (`SheetService::issue()`); the **action button is on the row**: reserved → Check in, in house → Check out (dark when it is the next step, confirm only when money is still due), a cash icon records a payment (shared dialog), `…` opens the guest panel; vacant rooms have Check in. Actions only when looking at today. (3) **Filters** are plain query parameters so they are remembered per user (`RememberListPreferences`, `date` / `open` / `focus` are not remembered) and double as saved views: `building` (id or `all`), `f` (quick filter: `SheetService::QUICK` = action, owing, leaving, arriving, inhouse, credit, empty; chips show counts), `company` (id or `none`), `floor`, `tag`, `q` (room, guest, company, facture, tag). Logic in `SheetService::filter()` / `counts()` / `rowMatches()`; the controller filters twice (everything but the quick filter → counts; then the quick filter). Sidebar and header links carry `?restore=1`. (4) **Saved views**: `SheetViewController` (`admin.sheet.views.store|destroy`), stored per user in `UserPreference` (area `admin.sheet.index`, key `views`: `[{id, name, query}]`, max 20, same name replaces, only `SheetService::FILTER_KEYS` are kept); a view bar under the KPIs lists them (the active one is highlighted when its filters equal the current ones, "Save this view" appears when there are unsaved filters). (5) **Screen preferences** (`admin.sheet.preferences.update`, JSON, key `ui`: `map`, `density` comfortable|compact, `extras` sum|split) from the Display menu, saved as toggled. Views and preferences are private to the user, map to the `view` permission (so view-only staff can keep them) and are never recorded in History.
- **Status words match the Excel sheet (2026-12-14):** two columns like theirs. **Status** = `DUE` / `PAID` (their formula: amount due ≤ 0 is PAID; an advance payment shows PAID with a "credit" caption under the amount). **Rooms status** = `CHECKIN` (arrives today), `CONTINUE`, `CHECKOUT` (leaves or left today), `EMPTY`, `BLOCK`; our extra problem flags sit beside them: `NOT ARRIVED` and a red "Should have left …" note under CONTINUE. Floor headings read "Rooms occupied n · Pax n" and the KPI / quick-filter chips use the same words (Check-in, Check-out, Continue, Due). Room tags are **not** shown on ledger rows (only in the floor map tooltip, the tag filter and search).
- **Ledger paging, floor totals, in-place loading (2026-12-14):** the ledger shows **24 rooms a page** (`SheetController::PER_PAGE`, `paginate()`, `?page=`, never remembered; Laravel Bootstrap-5 pager under the table). A floor heading is just its name; the **floor details (Rooms occupied, Pax, totals of Total / Extras / Paid / Due for the whole floor) are a totals row under the floor's last room** (`.sx-sub`), so a floor that continues on the next page shows it only where it ends. The table footer still totals every filtered stay. Empty numeric cells show a grey `–` and numeric columns have thin dividers so values can't be read under the wrong heading. The floor map cells carry `data-room-page`; clicking a room on another page loads that page and flashes the row. **No full reloads:** filters, chips, building tabs, saved views, KPI links, date navigation and pager links are fetched as the same page (`X-Requested-With`) and `#sxMain` (plus `#sxTitle`, `#sxDateNav`, the save-view dialog) is swapped in place, the address bar is updated with `history.pushState` (back / forward reload through the same loader), a **"Loading…" overlay** (`#sxLoader`) covers the sheet while it loads, a newer request aborts an older one, and any failure falls back to a normal page load. The filter box being typed in is kept (only its hidden inputs / Clear button refresh). Row buttons (`data-new-stay`, `data-pay`, `data-open-stay`) use delegated handlers so they keep working after a swap; add any new page script the same way.
- **Sorting, status menus, configurable statuses (2026-12-14):**
  - **Sorting:** every ledger header (Room, Guest, Company, Stay, Rent, Total, Extras, Paid, Due, Status, Rooms status) is a link: click once = low to high, again = high to low, again = back to floors. Query keys `sort` (`SheetController::SORTS`) and `dir` (`desc`; blank = ascending) are filters like the others, so they are remembered and saved in views. A sorted list is **flat** (no floor headings or floor totals; each room shows its floor under the number), rooms with no stay always come last, ties fall back to room number. A bar above the table says what it is sorted by, with Clear sort.
  - **Status menus:** the two status pills are buttons that open a menu in the same card design as the booking and lead status menus (`.sx-st-menu`, coloured icon chip, hint line, tick on the current one, info footer; one floating menu built by JS from the pill's `data-st-menu` JSON, closed by Esc, outside click or scroll). **Rooms status** pill (only when looking at today and with edit permission): CHECKIN checks a reserved guest in, CONTINUE undoes a check-out (or clears a label), CHECKOUT checks out (asks first when money is due), custom statuses only label the stay; unavailable ones are greyed with the reason. Posts JSON to `admin.sheet.stays.status` (`StayController::setStatus`), the sheet then reloads in place. An EMPTY room's pill offers "Check in a guest". The **Status** (DUE / PAID) pill offers PAID (opens the shared payment dialog; DUE is automatic and can't be picked).
  - **Statuses setting** (Client Sheet → **Statuses**, `admin.sheet-setup.statuses.*`, module `sheet_setup`, `Admin\Sheet\StatusController`, table `cs_statuses`, model `Sheet\Status`, migration `2026_12_14_000003`; also run it on the test DB): Rooms status = CHECKIN, CONTINUE, CHECKOUT, OVERDUE, NOT ARRIVED, EMPTY, BLOCK (system rows: tied to what the sheet works out from dates, can be renamed and recoloured, not deleted), plus custom ones (name + colour, on/off, deletable; stays that carried a deleted one go back to normal); Payment status = DUE, PAID (name + colour). One room status is the **default** (CONTINUE): what a running stay shows when nothing else applies. `Status::key($kind, $key)`, `Status::default()`, `Status::pickable()`, cached per request on the request attributes (`Status::flush()` after changes). `SheetService::roomStatus($row)` / `payStatus($row)` / `roomMenu($row)`. A custom status is stored in `cs_stays.status_id` and wins over the worked-out one while the stay is reserved or in the house; check-in, check-out and undo clear it.
  - **Row highlight:** each stay row is tinted with its room status colour (`tr.tinted`, CSS var `--rs`, 8% mix, 14% on hover; pills mix the same colour), so pick light colours for statuses that should not shout. OVERDUE is a status of its own (red) where the Excel sheet only has CONTINUE; rename or recolour it under Statuses if you prefer.
- **Ledger column rule (2026-12-14):** every row of the ledger table must add up to the same number of columns (`$cols` in the view: 12, or 14 with Resto / Laundry / Other split). The split columns are **rendered or not** (`$ui['extras']`), never hidden with CSS: a hidden cell still counts in a row's `colspan`, which once made vacant / heading rows 15 columns wide and left a blank strip on the right of every other row. Switching the Display option reloads the table in place. `ClientSheetTest::test_every_ledger_row_has_as_many_columns_as_the_header_in_both_extras_modes` guards it. **Floor map:** floors with no rooms are left out (one line says how many), and the map is a 230px box that scrolls, so a building with many floors never pushes the ledger off the screen.
- **Ledger actions slimmed (2026-12-14):** rows no longer have Check in / Check out buttons: the **Rooms status** pill menu is the one way to move a guest (CHECKIN / CONTINUE / CHECKOUT). The action column keeps only the cash icon (also the hook for the PAID menu item) and `…` (open the guest panel). The EMPTY menu's "Check in a guest" clicks a hidden `[data-new-stay]` button in the row, so keep that hook. Status pills show no arrow; the menu is compact (230px, one line per status, the reason only shows on options that can't be used, hints are tooltips, no footer).
- **Views keep their own filters and sorting (2026-12-14):** the view bar's **Everything** = no view selected; it keeps its own remembered filters/sort (`RememberListPreferences`, which now also accepts the sheet's ajax loads). A saved view is opened with `?view={id}&sync=1&{its query}`; while a view is selected the middleware remembers nothing, and `SheetController::index` saves any change of filters or sorting **into that view only** (`storeViewQuery`; clearing filters inside a view clears that view). Every link/form inside a view carries `view` + `sync` (`$viewQ` / `$keepQ` in the page); `?view={id}` alone (address typed) redirects to the view as saved; a deleted/unknown view just opens the sheet. "Save this view" creates a new view from the current filters + sort and opens it; inside a view it reads "Save as new view". The last view used (`UserPreference` key `last`) is reopened by the sidebar/top-bar link (`SheetController::lastViewQuery`); the Everything tab links to Everything's own remembered query.
- **Excel data (2026-12-14):** Client Sheet → **Excel data** (`admin.sheet-setup.data.*`, `Admin\Sheet\DataController`, view `admin/sheet/setup/data.blade.php`, also `php artisan sheet:seed {file} [--apply|--remove]`). The workbook is **never stored in the repo**: it is uploaded (kept in `storage/app/sheet-import` only until you load or cancel) or given as a path. `XlsxReader` (no package; only columns A–R, so loose notes/credentials typed elsewhere are never read) → `WorkbookParser` (one tab = one building, tab name = code; a block starts at the `R.NO.` header and ends at the `ROOMS OCCUPIED` row; floor from the room number: 1–99 ground = 0, 101 = 1, SD-3001 = 3; `INDIVIDUAL` = no company; `CHECKOUT` rooms are checked out on DATE TO, BLOCK rooms are blocked with the FACTURE cell as the reason; RESTO/LAUNDRY/OTHER become charges dated the sheet day, PAYMENT one payment (method Other, ref "Excel sheet"), FACTURE digits become facture rows) → `SheetSeeder`. Safe to run on a database that has data: buildings (by code or name), rooms, floors and companies that exist are reused, never changed; a room that already has a guest in those dates is skipped and listed. Every row it creates is recorded in `cs_seed_log` (`SeedLog`, migration `2026_12_14_000004`; also run on the test DB), so **Remove loaded Excel data** (`SheetSeeder::remove()`) deletes only those rows, children first, and keeps any loaded row that now has staff-entered data on it (a charge/payment/facture added later, a guest checked into a loaded room…). The preview checks the sheet's own AMT DUE against days × rent + extras − paid. Verified on the client's real workbook: per-floor guests and pax equal its `ROOMS OCCUPIED` totals.
- **Excel data permissions:** page = module `sheet_data` (view; extras `import` "Load the Excel sheet" and `remove_seeded` "Remove loaded Excel data", mapped in `ACTION_OVERRIDES`). Tests: `tests/Feature/Sheet/SheetExcelDataTest.php` (uses a made-up workbook).
- **Floors in the ledger (2026-12-14):** each floor is its own `<tbody class="sx-fl" data-floor>` with a clickable heading row (`data-floor-toggle`, chevron) and its totals row; a collapsed floor keeps its heading and totals and hides its rooms. Collapsed floors are remembered on the device (`localStorage` `sxCollapsedFloors`; Display menu has Expand / Collapse floors; clicking a room on the floor map opens its floor first). A light 14px gap row (`.sx-gap`) separates floors. **Sorting is per floor** by default (each floor sorted on its own, floors keep their order); Display → **Merge floors when sorting** (`ui.merge`) gives the old single flat table. Display → **Show empty rooms** (`ui.empty`, default **off** since 2026-12-14; compact rows (`ui.density`) are on by default): off hides vacant rooms from the ledger (blocked rooms stay; the Empty quick filter and a room search still list them; the floor map always shows every room). Both are saved screen preferences (`admin.sheet.preferences.update`) and reload the table in place. The EMPTY pill also has no arrow now.
- **Excel import, PAID without an amount (2026-12-14):** a stay marked `PAID` in the STATUS column with no (or too small a) PAYMENT amount is imported as paid in full (`WorkbookParser`: `paid_assumed`; the payment's note says so), so the amount shows in the Paid column. Rows that already carry a payment keep exactly that amount.
- **Not done yet:** linking sheet stays to website bookings or Normalisée records, PDF (not just print) of a company statement.
- Tests: `tests/Feature/Sheet/ClientSheetTest.php`. The test DB is a schema clone: after `php tests/Support/clone-schema.php` copy the seeded rows back (`email_templates`, `inv_locations`, `inv_categories`) or Inventory / email tests fail.


### Client Sheet permissions and company statements (2026-12-14)

- **Modules (staff matrix, each with View / Create / Edit / Delete as applicable + History):** `sheet` (Daily Sheet; prefix `admin.sheet.`), `sheet_companies` (Company Statements; view only, prefix `admin.sheet.companies.`), `sheet_setup` (Buildings & Rooms), `sheet_statuses` (prefix `admin.sheet-setup.statuses.`), `sheet_data` (Excel Data, prefix `admin.sheet-setup.data.`). The longest prefix wins, so the narrower modules take their routes away from `sheet` / `sheet_setup`. Migration `2026_12_14_000005_split_client_sheet_permissions` converts existing staff (run on the test DB too).
- **Daily Sheet extras:** `status` (Rooms status menu, check-in / check-out / reopen), `charges`, `factures`, `payments` (record + open proofs), `payment_delete`. `sheet.edit` now only edits guest details. The status pill and the panel's check-in / out buttons use `$canStatus` (`admin.sheet.stays.status`); the rooms-status pill has `data-rooms-status`.
- **Company Statements extras:** `payments` (record), `payment_delete`, `export` (list CSV and statement CSV), `print`. Company-scoped payment routes (`admin.sheet.companies.payments.destroy|proof`, the payment must belong to that company) so company staff don't need the Daily Sheet module.
- **List** (`CompanyStatementController::index`, service `App\Services\Sheet\CompanyStatements`, `App\Support\SheetUi` for sort links): KPIs (companies, billed, paid, outstanding, overdue = left more than 30 days ago, in house), ageing bar (In house / 0–30 / 31–60 / 61–90 / over 90 days from check-out), top five debtors, payments by month; status tabs with counts (owing, overdue, in house, in credit, settled), filters (search, invoicing type, building, as-of date), sortable columns (`sort`, `dir`), 25 a page, CSV export of the filtered list. Filters are plain query parameters, so `RememberListPreferences` remembers them.
- **Company page:** company details and contract usage, KPIs (room vs extras, overdue, last payment), ageing, 12-month payments chart, stay status tabs (unsettled default, owing, overdue, in house, credit, settled, all), filters (search guest/room/facture, building, arrival range, as-of), sortable columns, age pill, selection check-boxes with "Record payment for selected" prefilling the shared payment dialog's spread, payments history showing which stays each payment settled (+ proof, remove), CSV (same filters) and a printable statement (`admin/sheet/company-print.blade.php`, standalone, `partials.protect` printable).
- **Excel import never duplicates:** companies match on `SheetSeeder::companyKey()` (case, accents, spaces and punctuation ignored, against name and legal name), inside the file and against existing companies ("MSF (FRANCE)" = "MSF(FRANCE)"); the preview lists reused and merged spellings. A ROOMS STATUS word that isn't one of the sheet's own (CHECKIN, CONTINUE, CHECKOUT, EMPTY, BLOCK, OVERDUE, NOT ARRIVED) maps to the existing status of that name or creates it once (logged, removed again by "Remove loaded Excel data" when no guest carries it).
- Tests: `tests/Feature/Sheet/CompanyStatementsTest.php`.

### Room history (2026-12-15)

- **Who has stayed in a room:** `GET admin.sheet.rooms.history` (`/admin/sheet/rooms/{room}/history`, `Admin\Sheet\RoomHistoryController`, view `admin/sheet/room-history.blade.php`) and `admin.sheet.rooms.history.csv`. Both map to **Daily Sheet → view** in `Permissions::ACTION_OVERRIDES`; the Daily Sheet header link stays highlighted (`SheetNav`).
- Page: room header (building, floor, tags, usual rate), KPIs (guests and stays, days used, average stay, occupancy over the last 365 days, billed, paid, still due), a "Right now" card (guest in the room, or empty since the last check-out and who left, plus the next reservation), filters (search guest / company / facture, company or Individual, status, "stayed from / until" = stays overlapping the dates), sortable columns (guest, company, stay, days, total, paid, due; ties by newest arrival), 25 a page, CSV of the filtered list. Cancelled stays are hidden unless the status filter asks for them (`all` shows everything). Figures are `Stay::figures(today)`; sorting and paging are in memory (a room has a few hundred stays at most).
- **Where it opens from:** the room number in every Daily Sheet ledger row, the room number and a "history" link in the guest panel, and a **History** button in the Buildings & Rooms room dialog (only with the Daily Sheet view permission). Guest names on the page open the guest panel on the Daily Sheet (`?open={stay}`), companies open their statement.
- Planned: the Google Sheet sync history (see `docs/superpowers/specs/2026-12-15-google-sheet-sync-design.md`) will also show per room here.
- Tests: `tests/Feature/Sheet/RoomHistoryTest.php`.

### Google Sheet sync (2026-12-15)

- **Spec:** `docs/superpowers/specs/2026-12-15-google-sheet-sync-design.md` (approved). One way, sheet → system. The client's Google Sheet is private, so the app signs in as a **service account** (`App\Services\Sheet\GoogleSheetFetcher`: RS256 JWT with `openssl`, Guzzle through `Http`, read-only Drive scope, downloads the file as `.xlsx` through the Drive export (waits up to 4 minutes, one retry on a dropped / timed-out connection, then a plain "Google did not answer in time" message; the scheduled run tries again a minute later), or `alt=media` for an uploaded xlsx). The key file stays **outside the repo**: only its path is in `.env` (`GOOGLE_SHEETS_CREDENTIALS`, `config/sheet.php`). The sheet address is the setting `sheet_google_id` (an id or any Sheets link). The fetcher's errors name the service account e-mail to share the sheet with.
- **Same parser as the Excel loader:** `XlsxReader` → `WorkbookParser` → `App\Services\Sheet\SheetSync` (tabs = buildings, columns A–R only). `php artisan sheet:sync [--scheduled] [--force]`; scheduled **every 5 seconds** in `routes/console.php` (`everyFiveSeconds()->withoutOverlapping(10)`; sub-minute tasks need the cron job to run `schedule:run` **every minute**, and `schedule:run` then keeps looping until the minute ends) (`--scheduled` does nothing unless a sheet is chosen, the key file exists and automatic sync isn't off; `sheet_sync_enabled`). Needs the scheduler cron. A file whose sha256 equals the last good run is skipped (`sheet_sync_hash`, stored with `SheetSync::LOGIC`: bump that constant when the rules change so an unchanged sheet is read again once); one sync at a time (`Cache::lock('sheet-sync')`).
- **Matching:** a stay = tab code + room number + arrival date (`s|tb9|101|2026-12-10`, `cs_sync_links`, kind `stay`; kind `room` links remember the sheet's BLOCK state). An existing stay with the same room + arrival date is **adopted** (nothing duplicated, the Excel loader's lines are claimed). A corrected arrival date (same room, same name, one row gone and one new) re-keys the stay instead of removing it and adding another.
- **What is applied:** only fields whose **sheet** value changed since the last sync (three-way: `cs_sync_links.last_state`), or all of them for a new / adopted stay, so a correction staff made in the system survives until the sheet changes that field. Guest, company (spelling-proof `SheetSeeder::companyKey`), pax, rate, check-out (`StayService`), the **ROOMS STATUS word, mirrored** (CHECKIN / CONTINUE / OVERDUE / NOT ARRIVED or a custom word is stored as the stay's `status_id` label, so the Daily Sheet shows exactly what the sheet shows; blank / EMPTY / BLOCK / CHECKOUT leave it to the system; an unknown word creates a status once), and the sheet's money lines: one `from_sheet` charge per kind, one `from_sheet` payment, `from_sheet` factures (`cs_charges|cs_payments|cs_factures.from_sheet`; the Excel loader sets it too). Charges, payments and factures staff add are never touched. Rooms/floors/buildings that don't exist are created; BLOCK in the sheet blocks a room unless a guest is in it. A room blocked here is **unblocked** when the sheet has a guest in it. A room already taken (another open guest) → the new guest is **not** added, reported once as "Not applied" and retried every run.
- **Rows that disappear** (decided by the client): left after check-out (system check-out, or the sheet's last state was CHECKOUT, which is then applied) → `removed_ok`, room empty, no flag. **Without check-out information** → the stay is kept as it is, a `cs_sync_warnings` row is opened and shown on the Daily Sheet (banner `_sync-warnings`, also in the guest panel), "Dealt with" = `admin.sheet.sync-warnings.resolve` (needs `sheet.status`); it clears itself when the row comes back or the guest is checked out. Nothing is ever deleted by the sync.
- **Safety guard:** if 10 or more stays are synced and more than 30% would be removed / flagged at once, the run is `stopped` before anything is written; **Sync anyway** (`force`) applies it. Failures and stops are recorded once with a repeat counter, not once per check.
- **History (pruned to the newest 500 runs per direction, see below):** `cs_sync_runs` (every run; a check where the file had not changed is status `unchanged`, and a streak of them is one row with `counts.repeats`, so the page's "Recent runs" (last 20) stays readable; `sheet_sync_checked_at` is updated too) and `cs_sync_changes` (one row per change: kind, building, room, guest, field, before → after, message; no foreign keys so it outlives deleted stays). Shown on **Excel data → Google Sheet history** (`admin.sheet-setup.data.sync.index`, filters run / what / building / dates / search, CSV), the guest panel ("Google Sheet history") and the room history page. `HistoryRecorder::$paused` keeps the sync out of System → History.
- **Test connection** (button in the Google Sheet card header, next to Sync now; `admin.sheet-setup.data.sync.test`, extra `connect`, not recorded in History): `App\Services\Sheet\SyncConnectionTest` walks key file → sheet address (the one typed in the box, unsaved, else the saved one) → fresh Google sign-in → download → read the tabs, and shows each step with a tick / cross and the reason (`GoogleSheetFetcher::keyProblem()` words the key-file problems; the sign-in and 404/403 messages name the account to share with). It writes nothing; the downloaded copy is deleted at once. **Sync now** is on the card header whenever the user has `sync`, even before the key exists (it then reports what is missing).
- **Who edited the sheet** (migration `2026_12_15_000002`, run it on the test DB too): when a run reads a changed file, `GoogleSheetFetcher::lastEditor()` asks Drive for the file's last editor (**name only**; Google hides e-mails of people outside the service account's organisation; never throws). Stored as `cs_sync_runs.editor_name|edited_at`, `cs_sync_changes.editor_name` and `cs_sync_warnings.editor_name|edited_at`, and shown as "Sheet last edited by …" on the history page (runs, changes, CSV), the removed-row banner, the guest panel and the room history. It is the **last editor at the time of the sync**, not who changed a given cell (Drive has no per-cell history, and this sheet returns no revision list): if two people edit between two syncs, only the later one is named.
- **Daily Sheet header:** under the date it reads "Google Sheet last edited by <name>, 13:41" (settings `sheet_last_editor` / `sheet_last_edited_at`, `SheetController` `syncInfo.editor|edited_at`). They are refreshed whenever a run reads a changed file, and once when they were never learned (an unchanged file has the same last editor, so no extra call each time).
- **Quiet refresh of the open Daily Sheet:** the page polls `GET admin.sheet.pulse` every 5 s (only while the tab is visible; `SheetController::pulse()`, permission `sheet.view`, not recorded). It returns a token (`pulseToken()` = latest `cs_sync_changes` id + the sheet's last-edited time; `data-sync-token` on `#sxPage`) plus the sync icon's hover text, so "synced 3 minutes ago" stays true on a page left open. When the token moves the page fetches itself once in the background and **patches only what differs** (`window.sxQuietRefresh`, script in `admin/sheet/index.blade.php`): rows are compared one by one (changed rows replaced and flashed, identical rows keep their DOM node, also when a floor gains or loses a row), floor totals, KPI strip, floor-map cells, header and warnings. No loader. It never touches the page while a dialog, the guest panel, a status menu, a pressed Sync icon or a load is active, or while the person is typing in the filter box; the token is kept so the next tick tries again. A structure change (different floors / pages) falls back to swapping that block. Only sync changes trigger it (not other staff's edits). Checked by running the script against real before / after renders in jsdom (rows kept / replaced, no-change, dialog open, typing, collapsed floor); PHP tests cover the endpoint. Keep new ledger markup inside `tbody.sx-fl` rows so the diff keeps working.
- **30-second cap for scheduled runs:** a scheduled run gives Google 30 seconds to hand over the file (`SheetSync::SCHEDULED_LIMIT`, passed to `GoogleSheetFetcher::fetch($id, 30)`: one try, no retry) and then gives up, so a slow Google never holds up the next 5-second check. A timeout is a `SyncException::transient()`: it is logged as a failed run (repeats are one row) but sets **no** waiting period, so the very next check tries again; a refusal still waits a minute. **Sync now** and the terminal stay patient (up to 4 minutes, one retry).
- **Scheduled check every few seconds (quiet fast path):** a scheduled run first asks Drive for the file's modified time (one tiny call, `lastEditor()`); if it equals the one stored at the last download (`sheet_sync_modified_at`), the last download is under 5 minutes old (`sheet_sync_downloaded_at`, a safety net in case a change is not yet reflected in the time) and a hash exists, it stops there: no download, no run row (`checked_at` is refreshed at most every 15 s). Otherwise the normal path runs. After a **failed** run scheduled checks wait a minute (`sheet_sync_retry_after`); a **stopped** run is not asked again until the sheet's modified time moves (`sheet_sync_stopped_modified`); changing the sheet address clears all the markers. Manual / command runs and `--force` always download. Needs the scheduler cron every minute (cPanel: `* * * * *` with `schedule:run`); each tick starts a short PHP process, so on a host that limits CPU consider a longer interval.
- **Terminal check:** `php artisan sheet:test [sheet]` runs the same steps as Test connection with the seconds each took (and the PHP / curl / OpenSSL versions), to find where a slow or stuck sync waits on a host. Google calls use IPv4 + HTTP/1.1 (`GoogleSheetFetcher::NET`). A run left "running" by a killed process is closed ("interrupted") by the next sync once it is 20 minutes old.
- **Daily Sheet icon:** a small round sync icon beside the "Today" pill (`admin/sheet/_sync-icon.blade.php`, inside `#sxTitle`, shown only once a sheet is connected). Users with `sheet_data.sync` get a button (POST `sync.run` with `back=1`, so they return to the same filtered sheet; it spins while syncing); others see a static icon. Green = fine, amber = the last sync failed; the tooltip says "synced 3 minutes ago" or the error.
- **Permissions:** Excel Data (`sheet_data`) extras `sync` (Sync now / Sync anyway) and `connect` (choose the sheet, Test connection, automatic on/off), not granted to existing staff; history and warnings follow `sheet_data.view` / `sheet.view`.
- **One-time setup:** create a Google Cloud project with the Drive API on, a service account + JSON key; put the key on the server outside the web folder, set `GOOGLE_SHEETS_CREDENTIALS`; share the sheet with the account's e-mail as Viewer; paste the sheet link on Excel data → Google Sheet. The first sync adopts what the Excel loader created.
- **Not verified against the real sheet:** no service account exists yet, so the first run on the client's sheet should be checked on staging; the Google calls are tested with `Http::fake`.
- Tests: `tests/Feature/Sheet/SheetSyncTest.php` (fake fetcher serving workbooks built in the client's layout), `GoogleSheetFetcherTest.php`.

### Google Sheet push: system → sheet (2026-12-15)

- **Spec:** `docs/superpowers/specs/2026-12-15-google-sheet-push-design.md`. The other direction of the sync: what staff change on a guest here is written into the same row of the client's Google Sheet, **in the background**. Migration `2026_12_15_000003` (run it on live and on the test DB): `cs_sync_runs.direction`, `cs_sync_changes.direction|user_id|user_name|cell`, table `cs_push_queue` (`PushItem`).
- **Never slows a save:** model events (`PushQueue::register()`, called from `AppServiceProvider::boot`) only add a row to the outbox `cs_push_queue` (one waiting row per stay + field, keeping the first old value and the last user). `php artisan sheet:push --scheduled` (every 5 seconds, `withoutOverlapping`, same cron as the pull) sends it. It shares `Cache::lock('sheet-sync')` with the pull, so the two never run together; a scheduled run with nothing waiting touches neither Google nor the history.
- **Modes** (setting `sheet_push_mode`, Excel data → "Send changes to the Google Sheet"): **off** (default; nothing is queued, switching off drops what was waiting), **preview** (the history shows exactly which cell and value *would* be sent, nothing is written, works with view-only access: start here on the live sheet), **on**. `sheet_push_columns` (JSON) switches columns off: name, pax, company, arrival, departure, rent, resto, laundry, other, paid, status. Buttons: Test sending (`SheetPush::check()`: key, sheet, Sheets API, one step per building with its tab and how many rooms were found, Editor or viewer; writes nothing), Send now (`sheet` + `sync` extra), settings need `connect`.
- **Right sheet, right row:** the tab is found by the building's `code`, then its `name`, against the spreadsheet's own tab list (`GoogleSheetsApi::tabs`, cached 5 min, never by position), so two tabs both having room 101 are never mixed up; the write carries that tab's `sheetId`. The row is found by room number inside the tab's block (`SheetTab::findRoom`, same block rules as the parser) and identity-checked against the last pulled state (guest name + arrival date).
- **Cells:** B name, D pax, E company ("INDIVIDUAL" when none), F arrival (serial date), G departure (only on check-out, a real date; reopening writes `=$B$1` back), H rent, K/L/M resto/laundry/other, N paid, Q rooms status. **Formula cells are never written** (I days, J total, O amount due, P DUE/PAID); where they hold plain numbers they are recomputed so they stay right, and empty ones only on a brand-new row. K–N: a plain/empty cell gets the number (blank when 0); a typed sum like `=46+32` is extended (`=46+32+10`, `-10` for a removed charge); any other formula is skipped with a reason. Q words: CHECKIN, CHECKOUT, CONTINUE, RESERVED, EXPECTED CHECK-OUT (OVERDUE → CONTINUE, NOT ARRIVED → RESERVED; custom words and BLOCK are never sent). A new guest is written only into an **empty** row (B blank, Q blank/EMPTY); an occupied or BLOCK row is reported and not touched. Not sent: factures, blocking rooms, removing a guest, room changes.
- **The sheet wins:** a cell is written only if it still equals what the last pull saw (`cs_sync_links.last_state`). If someone changed it in the sheet meanwhile the change is dropped with a note (the pull will bring the sheet's value in); a cell that already holds the value is not rewritten. After a successful write the link baseline is updated, so the next pull sees no change; that pull labels the sheet edit "This system (push)" (`sheet_pushed_modified_at`). The pull and the Excel loader pause the outbox (`PushQueue::$paused`) so what they change here is never sent back. The Daily Sheet's quiet-refresh token counts pull changes only.
- **Failures:** the batch is one Sheets API `batchUpdate` (`updateCells`, `userEnteredValue`). Timeouts / 429 / 5xx are retried at the next 5-second check; a refusal (not an Editor, API off) sets `sheet_push_retry_after` (+1 min, Send now ignores it); items stay waiting, are dropped after 5 tries (history "Could not be sent") or after 3 days. Repeats are one history row. Errors name the account to share with as Editor.
- **History (both directions, who changed what):** `cs_sync_changes.direction` pull | push; kinds `pushed` (Sent to the sheet), `push_preview` (Would be sent), `push_skipped` (Not sent, with the reason) and `push_failed`; a push row carries `user_name` (the person who made the change here), the `cell` ("BV2!H5"), before → after. Excel data → Google Sheet history has a Direction filter, a "Changed by" column ("Rita · in the system" / "Mohan · in the Google Sheet") and CSV with direction, cell and user; the guest panel and room history list both. Processed outbox rows are kept 14 days. `HistoryRecorder::$paused` keeps the push out of System → History.
- **Needs:** the service account must be an **Editor** of the sheet and the **Google Sheets API** must be enabled in the Cloud project (the pull only needed Drive read access). Settings: `sheet_push_mode|columns|retry_after|error|last_at`, `sheet_pushed_modified_at`.
- **Not verified against the real sheet:** no editor-level account existed when this was built; Google is only tested with an in-memory fake (`tests/Feature/Sheet/SheetPushTest.php`, including a push → pull round trip through a real .xlsx) and `Http::fake`. First live use: Test sending, then Preview for a day, check the history, then On.
- **Deleting a guest here clears their row (2026-12-15):** `Stay::deleting` queues a `remove` item with a snapshot (room, guest, arrival) in `cs_push_queue` (anything else waiting for that guest is dropped). `SheetPush::removeRow()` blanks B, D, E, F, G (also the sheet's `=$B$1`), H, K–N and plain-number I, J, O, P, and sets Q to EMPTY; formula cells are never touched. Only when the row still shows the same guest and arrival (else "now shows X instead of Y"), and K–N still equal what the last pull saw (money typed in the sheet since wins, row kept); an already empty row is left alone. Needs "Guest name" and "Date from" switched on. The guest's `cs_sync_links` row gets `gone_at`, so the next pull flags nothing. While the removal waits, `SheetSync::stay()` refuses to re-create that guest from the still-filled sheet row (`PushQueue::removalPending`). A stay with charges, payments or factures still can't be deleted; cancelling a stay does not clear its row yet. Tests: `SheetPushTest` ("a guest deleted here …").
- **History is pruned (2026-12-15):** `php artisan sheet:prune-history` (scheduled `0 */5 * * *`, i.e. every 5 hours; needs the same minute cron) keeps the newest 500 `cs_sync_runs` of each direction (`SyncRun::KEEP`, `--keep=N`) and deletes the older runs together with their `cs_sync_changes`. Who changed what in the system stays in System → History; the sheet log only keeps the recent past, so older sheet changes disappear from the Excel data history, guest panel and room history. Tests: `SheetPushTest` ("history keeps only the newest runs").
- Also fixed on the way: `XlsxReader` fallback for a workbook without relationships always read sheet 1.
