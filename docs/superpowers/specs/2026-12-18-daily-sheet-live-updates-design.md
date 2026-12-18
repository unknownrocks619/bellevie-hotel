# Daily Sheet: live updates between staff, no websockets (design, 2026-12-18)

Status: APPROVED by the user on 2026-12-18 (drawer = field-level merge, poll every 3 s, names visible to everyone with Daily Sheet view). Mockup (clickable, real admin chrome, nothing saved): `live-updates-mockup.html` in this folder.

## Intent and why

Front desk and back office use the Daily Sheet at the same time. Today a change by person A (status, check-in, check-out, move, charge, payment, invoice, guest, dates) only shows on person B's screen after B reloads. The hotel wants B to see it within a few seconds, silently, in every place the sheet shows it: the ledger rows, the floor map tiles, the counters, chips and totals, and the room drawer if B has it open. Staff must never lose what they are typing. The hotel does not want websockets, Pusher, Reverb or any extra server process: only plain HTTP requests from the page.

## Goals

1. Another person's change shows on every open Daily Sheet within about 3 seconds (rows, map tiles, KPI strip, chip counts, floor totals), with no reload and no loader.
2. The same for an open room drawer: only the sections that changed are updated, in place.
3. What B is typing is never wiped by a change that does not touch the same field. If A changed the very field B is editing, B's field is replaced and a banner says exactly what B lost (and offers to put it back).
4. If the open stay was checked out, moved or removed by someone else, the drawer says so clearly (who, when) and stops offering buttons that would fail.
5. A small "Live" pill (Reconnecting… / Signed out when it fails) and a short "Room 216 updated by Admin" toast; changed rows and tiles flash once.
6. One cheap poll per open tab. Many staff can keep the sheet open all day.
7. A user's own action is never announced to them as "changed by someone else".

## Non-goals and anti-goals

- No websockets / SSE / long polling / Reverb / Pusher / queue worker / scheduler task / extra process. (SSE and long polling hold a PHP worker per tab: that is what kills a shared host.)
- Not a collaborative editor: no cursors, no field locking, no "X is typing". Last save wins, as today, except that the person who lost is told.
- Does not change who may see or do what. Fragments are rendered per viewer by the same routes as today.
- Not the Door cards grid, Company statements, Day Close or the other pages (Daily Sheet and its drawer only).
- Anti-goal: a screen that jumps, flickers, loses scroll, closes the drawer, drops filters or the search text, or wipes a half-typed payment.

## Constraints (from the project)

- Laravel 11, Blade, plain JS in the sheet page (no build step). Hotel clock is Africa/Kinshasa (UTC+1), the PC runs UTC: show times through `DayCloser::clock()`.
- `.env` here has `CACHE_STORE=file`, `SESSION_DRIVER=database`, `QUEUE_CONNECTION=sync`. A file cache cannot give a safe shared counter (read-modify-write race), and production may differ, so the change counter lives in the database, not in the cache.
- Several Claude sessions edit the same checkout: new code goes in new files where possible; shared files (`index.blade.php`, `_panel.blade.php`, `SheetController.php`, `AppServiceProvider.php`, `AGENTS.md`, `HistoryRecorder.php`) get small hunks, staged with `git apply --cached --unidiff-zero`.
- New permission: none needed. The poll is `admin.sheet.pulse`, which already needs Daily Sheet view. Nothing amount-like is put in the poll's text (it names rooms, people and the kind of change only), so no extra permission can leak.

## Approaches considered

| | Way | Verdict |
|---|---|---|
| A | **Change log table + short polling + merge in the page** (below) | **Chosen.** One indexed read per poll; knows which room, who, what; reuses the sheet's own refresh code. |
| B | A bare counter (cache or one DB row), page refetches everything when it moves | Rejected: cannot say which room changed or who did it, so no "changed by Admin", no stale-stay message, and the drawer would be refetched on every change anywhere in the hotel. A file cache counter is also racy. |
| C | Server-sent events / long polling | Rejected by the brief (holds a PHP process per tab, bad on shared hosting, an "extra process" in practice). |

Chosen by the user in conversation: drawer = field-level merge (see below); polling every 3 seconds.

## Design

### 1. The change log (`cs_changes`)

Append-only table, migration `2026_12_18_0001xx_create_sheet_changes_table`:
`id` (auto-increment, **this is the version number**), `created_at` (indexed), `stay_id` null, `room_id` null (the stay's room now), `prev_room_id` null (set on moves), `into_stay_id` null (set on merges), `user_id` null, `user_name` (kept, survives user deletion), `client` null (the tab id, see 4), `kind`, `text` (short, no amounts).
Kinds: `check_in`, `check_out`, `reopen`, `status`, `move`, `merge`, `edit`, `charge`, `payment`, `refund`, `facture`, `people`, `invoice`, `removed`, `room` (blocked/unblocked/tags), `other` (anything that may affect any row: status names and colours, company details, bulk writes).
Model `App\Models\Sheet\Change`, service `App\Services\Sheet\ChangeFeed` (`version()`, `since($id, $client, $limit)`, `note(Model, event)`, `flush()`, `register()`). The model is added to `HistoryRecorder::IGNORED_MODELS`.

### 2. One central place that cannot be forgotten

`ChangeFeed::register()` (called from `AppServiceProvider::boot`, like `PushQueue::register()`) listens to Eloquent `created / updated / deleted` for the sheet models: `Stay, Charge, Payment, PaymentAllocation, Refund, RefundSource, Facture, StayPerson, StayMove, Room, Floor, Building, Tag, Status, SyncWarning` and the models of `invoices`/`companies` that show on the sheet. It maps the event to (stay, room, kind, short text), keeps them in memory for the request (deduplicated by stay + kind), and writes them in **one insert after the surrounding transaction commits** (`DB::afterCommit`; immediately when there is no transaction), so a rolled-back save leaves no trace and a reader never sees a version before its data.
Safety net: a `DB::listen` hook looks at every INSERT / UPDATE / DELETE statement and, when it touches a watched table (`cs_stays, cs_charges, cs_payments, cs_payment_allocations, cs_factures, cs_stay_people, cs_stay_moves, cs_refunds, cs_rooms, cs_room_tag, cs_statuses, invoice_stay`) but no model event for that table fired in the request (bulk `->update()`, pivot `sync()`, `DB::table()`), writes one `other` entry. So no write path can forget it, now or later.
Actor: the signed-in user; `Google Sheet` for the console sync; `System` for other console code. Works for the Google Sheet pull because it uses Eloquent too.
Kill switch: `config('sheet.live.enabled')` (env `SHEET_LIVE_ENABLED`, default true). Off = no hooks, no polling.
Housekeeping: about 1 write in 100 deletes entries older than 2 days. No scheduler needed.

### 3. The poll (`admin.sheet.pulse`, extended)

`GET /admin/sheet/pulse?since=<id>&client=<tab id>&full=1?` (same route, still Daily Sheet view).
Response adds `live: { v, reset, changes: [{id, stay, room, prev_room, kind, text, by, at}] }`:
- no `since` (first call) or `since` greater than the newest id (table emptied) → `reset: true`, `v` = newest id.
- `since == newest` → `changes: []` (this is the normal case: one `MAX(id)` read, plus the auth the page already does).
- otherwise the entries with `id > since`, excluding those made by the same `client`, at most 50; more than 50 → `reset: true`.
The old `token` / `clock` / `tip` fields stay (Google Sheet sync token, check-out clock, sync icon hover text); `tip` is only recomputed every ~20th call (`full=1`) to keep the common poll tiny. `Cache-Control: no-store`.
Times are formatted on the hotel clock. Text names rooms, people and the kind of change, never amounts.

### 4. The page (all in the existing quiet-refresh machinery)

- Each tab makes a random `client` id and sends it as `X-Live-Client` on every non-GET request (one small `fetch` wrapper), so the server can mark its own entries. A tab never announces its own actions to itself; another tab of the same user does see them.
- `#sxPage` carries `data-live-version` (read **before** the page is rendered, so nothing committed during the render is missed).
- Poll loop: every 3 s (`config('sheet.live.poll_seconds')`) ±15 % jitter, only while the tab is visible; coming back to the tab polls at once; hidden for more than 10 minutes = full reset. Errors: back off 3 → 6 → 12 → 30 s, "Reconnecting…" after the 2nd failure, "Signed out" on a 401 or a redirect to login (today the poll silently dies for good). Success returns to 3 s and "Live".
- On changes: advance the pointer and **refetch on every change hotel-wide**, not only for rooms in the building on screen: the KPI strip, the Movement block and the building tabs' counts are hotel-wide figures (`summary()`, `movement()`, `$perBuilding`), so a check-out in building B must move them on a tab showing building A. The entries are still used for what to announce (toast "Room 216 updated by Admin", grouped "3 rooms updated by Admin, Rita"; entries of another building are announced only when they change a hotel-wide figure, i.e. never as a toast for rooms the person cannot see on screen, only silently patched) and for which stay the drawer must refresh. The refetch patches the sheet in place (rows, floor totals, KPI strip, chips, map tiles; changed rows and tiles flash once). Changes arriving while a refresh is in flight coalesce into one more refresh.
- **Light background render** (reviewer finding, decided by me): the background refetch sends `X-Live-Refresh: 1` and `SheetController@index` answers with only the Blade fragment that holds `#sxPage`'s head and `#sxMain` (`@fragment`), and skips data only the modals outside it need (the unbounded `lastRates` query over every company stay ever, tags and companies lists for dialogs). It is the same route, the same Blade, the same per-viewer permission checks, so what is rendered is identical to a normal load for that viewer; only the parts the patcher throws away are left out. Fan-out is spread with a random delay of 0 to 1.5 s before each refetch (`config('sheet.live.jitter_ms')`), so 30 tabs do not hit the server in the same instant. Worst case from a change to another screen: about 3 s poll + 1.5 s delay + render, i.e. under 5 s, which keeps "a few seconds". Design target: 30 sheets open at once on shared hosting; AGENTS.md records the measured render time and what the load comes to.
- What the old guard did and what changes: the page patch used to stop whenever a dialog, the drawer or a menu was open. It now stops only for what it can actually harm (a status menu being open, a load in flight, the filter box having focus: handled per block as today). An open drawer or dialog no longer freezes the rows behind it.
- Pill: `Live` (green, pulsing dot) in the Daily Sheet title, `Reconnecting…` (amber), `Signed out` (red + "Sign in again"); click shows what it means and the last check time.

### 5. The drawer: update the part that changed, keep the person's work

The drawer (`StayController@show`) is refetched in the background when a change names its stay (or `other`). The new HTML is **morphed into the open drawer** instead of replacing it (`sxMorph`, ~120 lines, no library):
- Walks old and new DOM together; untouched nodes are not touched at all; changed text/attributes/rows are patched; list rows are matched by `data-key` (charge, payment, person, invoice, facture, move, history event) so inserts and removals do not shift their neighbours.
- Browser-owned state is never overwritten on an existing element: which tab is on, `hidden` on panes and on the forms above the bar, `open` on `<details>`, scroll, focus, selection.
- **Your typing:** a form control is "dirty" when its value differs from the default it was rendered with. If its server default did not change, the typed value stays (only the default is updated). If the server default changed (someone else changed that same field), the control takes the new value, is outlined, and a banner says: "Admin changed Rate to 90.00 at 14:03 while you were editing it. What you typed (85.00) was replaced. [Put my 85.00 back] [Keep 90.00]". Other fields of the same form keep what was typed.
- A form that can no longer exist (check-out form when the guest is already out) is closed with the banner explaining.
- Stay-level banners at the top of the drawer, from the change entries: red "This stay was checked out by Admin at 14:03…" (the bottom bar switches to Undo check-out by the normal render), blue "Admin moved this guest from room 216 to 212…", red "This guest record was removed by Admin…" (panel greyed, Close this panel; a 404 on refetch does the same). **Merge** (a stay deleted because `StayMerge` / `SheetMoves` joined it into another record; the guest is still in the house): kind `merge`, `cs_changes.into_stay_id` = the surviving stay, blue banner "Admin merged this record into the record in room 216 at 14:03. [Open that record]" (the button opens the surviving stay in the same drawer). `StayMerge` and `SheetMoves` make one explicit `ChangeFeed::merged($ending, $survivor)` call for this; if it were ever missing the stay shows as plainly removed (the model event still fires), so the central rule is not weakened. A small green "Updated by Rita · 14:21" note sits next to the close button for a few seconds, and the changed card (bill, stay strip, bar) glows once.
- A dialog open over the drawer (Record payment, Refund, Split, invoice email) is never touched; if the entries name its stay a toast says "Rita recorded a payment on this room while this dialog was open: check the amount before saving". The server still refuses what is no longer allowed and the dialog already shows refusals in place.
- The drawer refresh keeps what `csxPanel.refresh()` keeps today (scroll, tab, open sections) and reuses its fetch; the in-place save path (`_inplace-js`) is unchanged.

### 6. Permissions

Nothing new. Poll: Daily Sheet view. Page and drawer fragments come from `SheetController@index` and `StayController@show`, rendered for the viewer exactly as a normal load (a person without Record payment gets no Record payment button in a refreshed drawer; money columns follow their existing permissions). Poll text, toasts, the pill and the banners carry **no amounts, no payment methods and no move reasons** (those are in the drawer, behind their existing permissions); they name the room, the person and the kind of change. The mockup's amounts in toast second lines, its "N changes by others today" counter and its "caught up with 2 changes" toast are dropped. History tab content and all drawer sections follow `canHistory`, `canKeyCards`, etc. as before.
**Who sees who did it (decision for the user, see the end of this file):** default = everyone with Daily Sheet view sees the actor's name and the generic description, because the sheet already shows that to them (the drawer's "Added by Rita · 14:21" on every charge and payment, "Room moves ... by Rita", the header's "Google Sheet last edited by ..."), and a checked-out or moved guest is visible on the row anyway.

### 7. Cost

Common poll: session + user + device check (what every admin request does today) + one `MAX(id)` on the `cs_changes` primary key. A poll with changes adds one range read of at most 50 rows. A change triggers one sheet render per open tab that shows that room (jittered up to 400 ms) and one drawer render for the tab that has that stay open. 30 staff at 3 s ≈ 10 small requests per second. Measured numbers go in AGENTS.md after verification.

## Left to the builder

Exact wording of change texts; CSS of the pill, banner and flashes (follow the mockup); the exact morph matching rules and which attributes are browser-owned (list them in the code); the migration and index names; whether `full=1` is every 20th call or by time; the `data-key` placement in the drawer partials; test names. Tests required: each write path writes an entry (check-in, check-out, reopen, status, move, merge, edit, charge add/remove, payment add/remove/split, refund, facture, person, invoice, room block, bulk update and pivot via the safety net); rollback writes nothing; dedupe; the poll's output (reset, empty, entries, own client excluded, more than 50, text without amounts); permission behaviour of the refreshed fragments; unauthenticated and no-permission poll; kill switch.

## Verification plan

Two browser tabs (one user in two tabs, plus a throw-away second staff account with fewer permissions created and deleted in the dev DB): change status, check out, move, charge, payment in one tab and watch the other, with and without the drawer open and with half-typed input; stop the dev server to see Reconnecting; log out to see Signed out. Measure the poll's query count and time.

## Calls I made (after the reviewer's read; the user can overrule any)

1. **Every change refetches the sheet on every open tab**, whatever the building, because the KPI strip, Movement block and building-tab counts are hotel-wide.
2. **The background refetch is a light render** (same route, same Blade, same permissions, only the `#sxPage` head + `#sxMain` fragment; no `lastRates` scan or dialog-only lists), with a random 0 to 1.5 s delay per tab. Target 30 open sheets. Worst-case latency about 5 s, normal about 3 s.
3. **Merge is its own kind** with the surviving stay id; the drawer says "merged into the record in room 216" and offers "Open that record", instead of the wrong "removed".
4. Toasts, pill and banners carry no amounts, payment methods or move reasons; no "changes today" counter. A "Back online" toast has no count.
5. Poll runs every 3 s (user's choice), configurable in `.env` (`SHEET_LIVE_POLL_SECONDS`), with a kill switch (`SHEET_LIVE_ENABLED`).

## Decision for the user

Who may see the name of the person who made a change and its one-line description (toast, banner): (A, my default) everyone with Daily Sheet view, as the drawer already shows who added each charge and payment; or (B) only people with Daily Sheet → History, everyone else gets a generic "Room 216 updated" with no name.
