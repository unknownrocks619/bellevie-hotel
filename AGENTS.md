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
- **Cc is not editable** in the lead or booking composers: it always shows / uses `MailCc::current($to)` (the "CC every outgoing email" setting). `LeadMailer` ignores any posted `cc`.
- **Bookings list** (`admin/bookings/index.blade.php`, scoped `.bx-*` CSS): KPI strip (arriving today, in house, pending, revenue this month vs last, not yet paid) shown only with `bookings.stats`; view tabs (`view_tab`: upcoming, arrivals, in_house, pending, completed, cancelled) with counts; auto-submitting filters (search, status, room, source, payment, stay dates `date_from`/`date_to` = overlapping stays); row menu. `BookingAdminController::filtered()` is shared by the list and the CSV export, so Export CSV downloads exactly the filtered list. Export needs `bookings.export` (`admin.bookings.export` → `export`). Migration `…000009` gave both extras to staff who had `bookings.view`.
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

## Booking detail page (redesigned 2026-12-04)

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
