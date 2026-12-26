# One page header for the whole admin

Status: **waiting for approval** (nothing built). Mockup: `docs/superpowers/mockups/admin-page-header-mockup.html`.

## Why
Staff can't find Back, and the breadcrumb and title are too small and tight to read. Today: 132 admin pages with about six header
styles; 87 have no Back button (46 of them create / edit / detail pages); 9 have it at the bottom of the page; several have it on the right.

## Goals
- One header, rendered by `layouts/admin`, on every page that uses that layout.
- Back always top left, clearly visible, and still on screen after scrolling.
- Breadcrumb readable and spaced; title, then a short description, with a clear size difference.
- Works on a phone width.

**Not in scope:** printable pages (proforma, invoices, statement, hand-over lists), the page builder editor, sign-in pages.
Exception: where a print page's toolbar has a Back link after Print, it moves to the front of the toolbar.

## Approaches
1. **The layout renders it (chosen, my call).** A partial `admin/_page-header` fed by `App\Support\PageHeader`, which works out section,
   parent and Back from the route name and the existing menu lists (`AdminNav`, `SheetNav`, `InventoryNav`). A page only says its
   title, description, icon, status pills and action buttons. A new page gets Back and the breadcrumb without doing anything.
2. A Blade component each page calls with its own crumbs and Back address: explicit, but 132 hand-written trails that drift apart.
3. Restyling the existing heads with CSS only: cheapest, but neither one header nor the missing Back buttons.

## The header (mockup A, pending approval)
1. Row 1, sticky under the top bar: **← Back** (40px, dark border) · divider · breadcrumb (14px, links underlined, current page bold).
2. Title (30px Playfair, icon, status pills), description under it (14.5px), page actions on the right (never Back).
3. The section / History tabs follow.

The top bar keeps the menu button and the section links; its copy of the page title goes, so each title is shown once.
Narrow: the first crumb is dropped, actions wrap to their own full-width row.

## Where Back goes (my call)
- A fixed parent, not browser history, so it never returns to a form just submitted.
- Where a page has a Back or breadcrumb destination today, it keeps it (lead edit goes to the lead, shift close to the Daily Sheet).
- Lists are opened with `?restore=1`, so saved filters come back.
- A section's list page with no parent goes to the Dashboard. The Dashboard has no Back.
- A parent the user may not open is skipped for the next one up, ending at their start page.

## Constraints
- Blade + Bootstrap 5, no build step. Permissions as today (`canRoute`); action buttons keep their `@canroute` guards.
- Uncommitted Shift close and menu work shares `layouts/admin`, `audit/show` and the new shift views: edit only the heads, revert nothing, commit nothing.
- Keep the wording tests rely on ("Back to leads", "Back to lead"). `BookingPageTabsTest` checks the old booking Back button's markup and is updated to the new one.

## Done
- A feature test opens every admin page a super admin can reach: exactly one header, a Back link (except Dashboard), no other Back button.
- Existing tests pass (apart from the 10 known `GoogleSheetFetcherTest` errors on this machine).
- Checked in the browser at desktop and phone width on a sample of each old header style (admin sign-in has a reCAPTCHA: through rendered pages, not by signing in).

## Left to the builder
Exact spacing and colours within the look above; which existing sentence becomes each page's description (pages with none get one short line).
