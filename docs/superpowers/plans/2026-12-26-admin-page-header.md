# Admin page header Implementation Plan

> Executed inline with superpowers:executing-plans (no subagents asked for). Steps use `- [ ]`.

**Goal:** one header (Back, breadcrumb, title, description, actions) rendered by `layouts/admin` on every page that uses it.
**Architecture:** `App\Support\PageHeader` works out section, icon, default description, breadcrumb and Back from the route;
`admin/_page-header` draws it; a page only fills `page-heading|page-sub|page-badges|page-actions|page-here|page-back`.
**Tech stack:** Laravel 11, Blade, Bootstrap 5, no build step.
**Spec:** `docs/superpowers/specs/2026-12-26-admin-page-header-design.md` (mockup A).

## Global constraints
- No commits (only when asked). Uncommitted Shift close / menu work: edit page heads only, revert nothing.
- Back is top left, sticky under the top bar; never on the right; a fixed parent, lists with `?restore=1`.
- Wording kept: "Back to leads", "Back to lead", "Back to the bookings list".
- Action buttons keep their permission guards and their scope class (`cs|lx|bk|fx|iv|dx|bx|bc|ax` + `ph-scope`).

## Review focus
- A user who may not open the parent: Back skips to the next they can, never to a 403.
- Buttons moved out of a form (lead form Save) still submit it.
- Page scripts that swap header parts in place (Daily Sheet, company statement) still update them.
- Page-level sticky blocks and `#anchor` scrolling must not hide under the sticky Back row.
- A phone-width window: title row wraps, nothing scrolls sideways.

### Task 1: PageHeader, partial, layout
- [ ] Test `tests/Feature/Admin/PageHeaderTest.php`: parents for every admin GET page resolve; permission fallback; dashboard has no Back; every parameterless admin page shows exactly one `ph-title` and one `ph-back`. Run, see it fail.
- [ ] `PageHeader::for(User $user, ?string $route, array $params): array{crumbs, back, icon, sub}`; partial; layout include; drop the top bar title.
- [ ] Sticky offsets (settings menu, lead form columns, booking form card), `scroll-padding-top`.

### Task 2: page heads
- [ ] Inventory (scripted, same structure on every page).
- [ ] Client Sheet, Transactions, Shift close.
- [ ] Leads, bookings, companies, invoices, documents.
- [ ] The rest (Rooms, Content, System, Analytics, Dashboard); remove every page's own Back.
- [ ] Print toolbars: Back link first.

### Task 3: verify
- [ ] `php artisan test`: only the known `ClientSheetTest` ledger filter failure.
- [ ] Rendered pages looked at in the browser, desktop and phone width.
