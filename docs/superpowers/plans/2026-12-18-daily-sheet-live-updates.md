# Daily Sheet live updates Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** One person's change on the Daily Sheet (rows, floor map, counters, open room drawer) shows on every other open sheet within about 3 seconds, silently, without websockets.

**Architecture:** A small change-log table (`cs_changes`, its auto-increment id is the version) is written once per request after commit by a central listener (`ChangeFeed`: model events plus a SQL safety net). The existing `admin.sheet.pulse` poll (now every 3 s with back-off and jitter) returns the entries newer than the page's version; the page then refetches a light render of itself and patches it with the existing quiet-refresh code, and merges the open drawer field by field (`sxMorph`) keeping what the person is typing.

**Tech Stack:** Laravel 11 (PHP 8.3, MySQL), Blade, plain JS in the sheet page, PHPUnit 11 (`DatabaseTransactions`), the in-app browser for verification.

**Spec:** `docs/superpowers/specs/2026-12-18-daily-sheet-live-updates-design.md` (approved 2026-12-18). Clickable mockup: `C:\Users\Mukundhan\AppData\Roaming\Claude\side-session-notes\local_9bc29f9f-75da-4896-8599-101914996b48\live-updates-mockup.html` (served by the `live-mockup` entry in `C:\Users\Mukundhan\Documents\claude\.claude\launch.json`, port 8123).

## Global Constraints

- No websockets, SSE, long polling, Reverb, Pusher, queue worker, scheduler task or extra process: only plain HTTP requests from the page.
- Poll every 3 seconds (`config('sheet.live.poll_seconds')`, env `SHEET_LIVE_POLL_SECONDS`, default 3), ±15 % jitter, only while the tab is visible; kill switch `config('sheet.live.enabled')` (env `SHEET_LIVE_ENABLED`, default true).
- The change counter is in the database (the `.env` cache is `file`, not safe for a shared counter).
- The poll route stays `admin.sheet.pulse` (Daily Sheet view). No new permission. Poll text, toasts, the pill and banners carry **no amounts, no payment methods, no move reasons**; they name the room, the person and the kind of change. Everyone with Daily Sheet view sees the actor's name.
- Hotel clock for every time shown: `App\Services\Sheet\DayCloser::clock($carbon)` (Africa/Kinshasa; the PC runs UTC).
- Refreshed fragments are rendered by the normal routes for the viewer (`SheetController@index`, `StayController@show`), so permissions apply exactly as on a normal load.
- Repo rules: work on `master` in `C:\Users\Mukundhan\Documents\bellevie`; no worktree/branch; other sessions edit the same folder, so stage only own files/hunks (shared files: `git diff -U0` + `git apply --cached --unidiff-zero`); never stash/reset/switch; never commit `.phpunit.result.cache` or `storage/framework/`; **do NOT commit or push** until the user says so; no Claude trail in any commit message.
- Tests: PHPUnit 11, one phpunit process at a time: `& "C:\MAMP\bin\php\php8.3.1\php.exe" vendor\phpunit\phpunit\phpunit <file>`. Test DB `bellevie_claude_test` (migrate a new migration there with `$env:DB_DATABASE='bellevie_claude_test'; & "C:\MAMP\bin\php\php8.3.1\php.exe" artisan migrate --path=database/migrations/<file> --force`), dev DB `bellevie_hotel`. Known baseline failures: 10 `GoogleSheetFetcherTest` openssl errors and `ClientSheetTest::test_the_ledger_filters_by_quick_filter_company_floor_tag_and_search`.
- Dev server: `preview_start` config `bellevie` (port 8000), never Bash; seeded admin `admin@belleviehotel.com` (password in `setup.sh`, never repeat it). Do not flip `SHEET_SYNC_ENABLED` or `DOORCARDS_ENABLED`; do not touch the dev reader "Front desk" (id 2). A second test user is a throw-away staff user created and deleted in the dev DB.

## Review Focus

Failure modes the spec implies that no single task's happy path covers (each has its test in the owning task):
1. A save that rolls back leaves no log entry and no version bump (Task 1).
2. A write with no model event (bulk `->update()`, `invoice_stay` pivot `sync()`, `DB::table()`) still produces an entry (Task 1).
3. A request that writes 200 stays (Google Sheet sync) produces a bounded number of rows, and a poll further behind than 50 entries gets `reset: true` instead of a huge list (Tasks 1, 2).
4. Session expired or logged out mid-poll: the pill says "Signed out", the loop does not hammer the login page and does not die silently (Task 3).
5. The person is typing in a field the colleague did not touch while a refresh lands: the value, focus and cursor survive; typing in the field the colleague changed: replaced and the banner names what was lost (Task 4).
6. Kill switch off: nothing is recorded, the page does not poll (Tasks 1, 3).

---

## File structure

| File | Responsibility |
|---|---|
| `database/migrations/2026_12_18_000100_create_sheet_changes_table.php` (new) | `cs_changes` table |
| `app/Models/Sheet/Change.php` (new) | model, no timestamps column `updated_at` |
| `app/Services/Sheet/ChangeFeed.php` (new) | one place that records and reads changes |
| `config/sheet.php` (modify) | `live` keys |
| `app/Providers/AppServiceProvider.php` (modify, one line) | `ChangeFeed::register()` |
| `app/Services/HistoryRecorder.php` (modify, one line) | ignore the `Change` model |
| `app/Http/Middleware/FlushLiveChanges.php` (new) + `bootstrap/app.php` (one line) | flush at the end of every web request |
| `app/Http/Controllers/Admin/Sheet/SheetController.php` (modify) | `pulse()` returns `live`; `index()` light render and `liveVersion` |
| `app/Services/Sheet/StayMerge.php`, `app/Services/Sheet/SheetMoves.php` (modify, one call each) | `ChangeFeed::merged()` |
| `resources/views/admin/sheet/index.blade.php` (modify, small hunks) | fragment, data attributes, pill, tick(), include |
| `resources/views/admin/sheet/_live-js.blade.php` (new) | `window.sxLive`: client id, poll timing, pill, toasts, flashes |
| `resources/views/admin/sheet/_live-drawer-js.blade.php` (new) | `sxMorph`, drawer refresh, banners |
| `resources/views/admin/sheet/_panel.blade.php`, `_panel-people.blade.php`, `_panel-invoices.blade.php` (modify) | `data-key`, `data-live-skip` markers |
| `tests/Feature/Sheet/LiveChangeLogTest.php`, `LiveUpdatesPollTest.php`, `LiveDrawerTest.php` (new) | PHPUnit |
| `AGENTS.md` (modify) | one section, measured numbers |

---

### Task 1: The change log and the central recorder

**Files:**
- Create: `database/migrations/2026_12_18_000100_create_sheet_changes_table.php`, `app/Models/Sheet/Change.php`, `app/Services/Sheet/ChangeFeed.php`, `app/Http/Middleware/FlushLiveChanges.php`, `tests/Feature/Sheet/LiveChangeLogTest.php`
- Modify: `config/sheet.php`, `app/Providers/AppServiceProvider.php`, `app/Services/HistoryRecorder.php` (`IGNORED_MODELS`), `bootstrap/app.php` (append the middleware to the `web` group)

**Interfaces:**
- Produces: table `cs_changes` (`id` bigint unsigned auto-increment PK, `created_at` timestamp indexed, `stay_id` bigint unsigned null, `room_id` null, `prev_room_id` null, `into_stay_id` null, `user_id` null, `user_name` varchar(120) null, `client` varchar(40) null, `kind` varchar(20), `text` varchar(160)); model `App\Models\Sheet\Change` (`$table='cs_changes'`, `$guarded=['id']`, `const UPDATED_AT = null`).
- Produces `App\Services\Sheet\ChangeFeed` (all static):
  - `enabled(): bool` (`config('sheet.live.enabled')`).
  - `register(): void` – hooks, see below.
  - `version(): int` – `Change::max('id') ?? 0`.
  - `since(int $after, ?string $client, int $limit = 50): array{v:int, reset:bool, changes:list<array{id:int,stay:?int,room:?int,prev_room:?int,into:?int,kind:string,text:string,by:string,at:string}>}` – `$after < 0` or `> version()` → `reset:true, changes:[]`; `== version()` → empty; else entries with `id > $after` oldest first, those whose `client` equals `$client` left out (the pointer `v` still advances), more than `$limit` entries → `reset:true, changes:[]`. `at` = `DayCloser::clock($created_at)->format('H:i')`; `by` = `user_name ?? 'System'`.
  - `flush(): void` – insert everything pending in one statement, then clear; takes `GET_LOCK('cs_changes', 2)` around the insert so ids become visible in commit order (release in `finally`).
  - `merged(Stay $ending, Stay $survivor): void` – marks the ending stay's pending/next `removed` entry as kind `merge` with `into_stay_id = $survivor->id` and text "merged this record into the record in room {survivor room number}".
  - `reset(): void` – clears in-memory state (used by tests and the middleware).
- Produces middleware `FlushLiveChanges::handle()`: runs `$next`, then `ChangeFeed::flush()`, returns the response.

**Rules for `register()` (all inside `if (self::enabled())`):**
- Listen to Eloquent `created`, `updated`, `deleted` (per class, not a wildcard) for `Stay, Charge, Payment, PaymentAllocation, Refund, RefundSource, Facture, StayPerson, StayMove, Room, Floor, Building, Tag, Status, SyncWarning` (`App\Models\Sheet\*`), `Invoice` and `Company` (`App\Models`), plus `deleting` on `Payment` (stay ids are read from its allocations before they go).
- Mapping to (stay, room, kind, text), deduplicated per request by (stay, kind):
  - `Stay` created → `check_in` ("checked in" when status `in_house`, else "added a reservation"). Updated: `status` reserved→in_house `check_in`; →checked_out `check_out` ("checked out"); checked_out→in_house `reopen` ("undid the check-out"); `room_id` changed `move` ("moved from room {old} to room {new}", `prev_room_id` = old); only `status_id`/`payment_status_id` changed `status` ("changed the status"); anything else `edit` ("changed the stay details"); updates that change nothing but `updated_at` are ignored. Deleted `removed` ("removed the guest record").
  - `Charge`, `Facture`, `StayPerson`, `StayMove` → `charge` / `facture` / `people` / `move`, stay from `stay_id`. `Payment` (stays from `allocations`), `PaymentAllocation` → `payment` ("changed the payments"); `Refund`, `RefundSource` → `refund`. `Invoice` (stays from table `invoice_stay`) → `invoice`. `SyncWarning` → `edit`. `Room` → `room` (room_id = its id, no stay). `Floor, Building, Tag, Status, Company` → `other` (no stay, no room, "changed the sheet setup").
- Safety net: `DB::listen` collects the table name of every `insert into` / `update` / `delete from` statement (regex on the SQL, ignoring `cs_changes`) on `cs_stays, cs_charges, cs_payments, cs_payment_allocations, cs_factures, cs_stay_people, cs_stay_moves, cs_refunds, cs_rooms, cs_room_tag, cs_statuses, invoice_stay`; at flush, every written table that no model event covered becomes one `other` entry.
- Flush points: a transaction is open (`DB::transactionLevel() > 0`) when the first note arrives → `DB::afterCommit(fn () => self::flush())` once; otherwise flush right after a model event (autocommit); leftovers (SQL-only writes) are flushed by the `FlushLiveChanges` middleware at the end of the request. Nothing is written when the transaction rolls back.
- Actor: signed-in user (`id`, `name`); else `'Google Sheet'` when `HistoryRecorder::$paused`; else `'System'`. `client` = header `X-Live-Client` if it matches `/^[A-Za-z0-9_-]{6,40}$/`, else null.
- Housekeeping: after a flush, with probability 1/100, `Change::where('created_at', '<', now()->subDays(2))->delete()`.
- `config/sheet.php` gets `'live' => ['enabled' => filter_var(env('SHEET_LIVE_ENABLED', true), FILTER_VALIDATE_BOOLEAN), 'poll_seconds' => max(1, (int) env('SHEET_LIVE_POLL_SECONDS', 3)), 'jitter_ms' => 1500]`.

- [ ] **Step 1: Write the failing tests** in `tests/Feature/Sheet/LiveChangeLogTest.php` (setup like `DueTodayStillInHouseTest`: `DatabaseTransactions`, helpers `admin()`, `act()`, `room()`, a stay in the house). Each test calls `ChangeFeed::reset()` first, performs the write, `ChangeFeed::flush()` where it writes without HTTP, and asserts rows of `Change`:
  - `test_check_in_writes_check_in` (`StayService::create`), `test_check_out_writes_check_out_with_actor_and_client` (HTTP `POST admin.sheet.stays.check-out` with header `X-Live-Client: tab-abcdef` → one row `kind=check_out`, `user_name` = the user's name, `client='tab-abcdef'`), `test_reopen`, `test_status_label_writes_status` (`admin.sheet.stays.status`), `test_move_writes_move_with_both_rooms` (`prev_room_id` set, text names both room numbers), `test_edit`, `test_charge_add_and_remove`, `test_payment_add_remove_and_split_name_every_room` (a split payment writes entries for both stays), `test_refund`, `test_facture`, `test_person_add_remove`, `test_stay_invoice_create_and_delete_writes_invoice`, `test_room_block_writes_room`, `test_status_rename_writes_other`.
  - `test_a_rolled_back_save_writes_nothing`: `DB::transaction(function () { Stay create...; throw }` caught → `Change::count()` unchanged, `ChangeFeed::version()` unchanged.
  - `test_a_write_without_model_events_still_writes_other`: `Charge::where('stay_id', $s->id)->update(['amount' => 9])` and `DB::table('invoice_stay')->insert(...)` → after `flush()` one `other` row per table not covered.
  - `test_many_events_in_one_request_are_deduplicated_and_inserted_together`: 3 charges on one stay → one `charge` row.
  - `test_the_kill_switch_records_nothing`: `config(['sheet.live.enabled' => false])`, `ChangeFeed::register()` not active → no rows (assert `ChangeFeed::enabled()` false and writes leave `Change::count()` unchanged).
  - `test_housekeeping_removes_entries_older_than_two_days` (call the prune method directly, make it `public static function prune(): void`).
  - `test_texts_never_contain_amounts`: for payment, charge, refund entries `assertDoesNotMatchRegularExpression('/\d+[.,]\d{2}/', $row->text)`.
- [ ] **Step 2: Run** `phpunit tests/Feature/Sheet/LiveChangeLogTest.php`; expected: errors (class `ChangeFeed` / table missing).
- [ ] **Step 3: Implement** the migration (also create `cs_changes_client_idx` is not needed; index `created_at` only), model, `ChangeFeed`, middleware (append `\App\Http\Middleware\FlushLiveChanges::class` to `$middleware->web(append: [...])` in `bootstrap/app.php`), config keys, the `register()` call after `PushQueue::register()` in `AppServiceProvider::boot`, and `\App\Models\Sheet\Change::class` in `HistoryRecorder::IGNORED_MODELS`.
- [ ] **Step 4: Migrate** dev (`php artisan migrate --path=... --force`) and test DB (command in Global Constraints); run `LiveChangeLogTest` until green; then run `tests/Feature/Sheet` to see nothing else moved (known baseline failures only).
- [ ] **Step 5: Stage only these files** (do not commit): `git add` the new files; for `AppServiceProvider.php`, `HistoryRecorder.php`, `bootstrap/app.php`, `config/sheet.php` stage hunks with `git diff -U0 <file> | git apply --cached --unidiff-zero`.

---

### Task 2: The poll answers with changes; the light render

**Files:**
- Modify: `app/Http/Controllers/Admin/Sheet/SheetController.php`, `resources/views/admin/sheet/index.blade.php` (wrap lines of `#sxPage` in `@fragment('sx') … @endfragment`, add `data-live-version` / `data-live-poll` / `data-live-jitter` / `data-live-on` attributes to `#sxPage`)
- Test: `tests/Feature/Sheet/LiveUpdatesPollTest.php`

**Interfaces:**
- Consumes: `ChangeFeed::since()`, `ChangeFeed::version()`, `ChangeFeed::enabled()`.
- Produces: `GET admin.sheet.pulse?since=&client=&full=` JSON gains `live: null | {v:int, reset:bool, changes:[...]}` (`null` when the kill switch is off); `tip` / `bad` / `on` are computed only when `full=1` or `since` is absent (otherwise `tip`/`bad` are omitted and `on` still returned); `token` and `clock` stay. Header `Cache-Control: no-store`.
- Produces: `SheetController@index` answers a request with header `X-Live-Refresh: 1` with `$view->fragment('sx')` (the `#sxPage` markup only) and a `lastRates` of `collect()` (that query is only for the dialogs outside the fragment); `#sxPage` carries `data-live-version="{{ $liveVersion }}"` where `$liveVersion = ChangeFeed::version()` is read **first thing in `index()`**, before any query.

- [ ] **Step 1: Write the failing tests** in `LiveUpdatesPollTest`:
  - `test_a_first_poll_without_since_is_a_reset`, `test_nothing_new_returns_empty_changes_and_the_same_version`, `test_changes_after_since_are_returned_oldest_first_with_who_and_when_on_the_hotel_clock` (a check-out at 12:03 UTC is "13:03"), `test_entries_made_by_the_polling_tab_are_left_out_but_the_version_advances`, `test_more_than_fifty_entries_is_a_reset`, `test_a_since_beyond_the_newest_id_is_a_reset`, `test_the_kill_switch_makes_live_null`, `test_the_poll_needs_daily_sheet_view` (a staff user with no sheet permission gets 403; a guest gets a redirect to login; `getJson` unauthenticated gets 401/302 as the other admin routes do), `test_poll_text_has_no_amounts_or_move_reasons` (record a 123.45 payment and a move with reason "secret reason": the JSON string contains neither "123.45" nor "secret reason"), `test_tip_only_comes_with_full`.
  - `test_the_light_render_is_just_the_sheet_page`: `get(route('admin.sheet.index'), ['X-Live-Refresh' => '1'])` content contains `id="sxPage"`, `id="sxMain"`, `data-live-version="` and does not contain `id="csPanel"` or `<html`; a normal GET still contains both.
  - `test_the_light_render_follows_the_viewers_permissions`: a user without `kpi_money` gets no `Billed` figure in the light render, same as in the normal page (compare the KPI strip text of both responses).
- [ ] **Step 2: Run** the file; expected FAIL (no `live` key, no fragment).
- [ ] **Step 3: Implement** `pulse(Request)` and the `index()` changes; in `index.blade.php` wrap from the `<div class="cs sx …" id="sxPage"` line to its closing `</div>` (before the `#csPanel` offcanvas) in the fragment; add the attributes (`data-live-poll` = `config('sheet.live.poll_seconds')`, `data-live-jitter` = `config('sheet.live.jitter_ms')`, `data-live-on` = `ChangeFeed::enabled() ? 1 : 0`).
- [ ] **Step 4: Run** `LiveUpdatesPollTest`, `DueTodayStillInHouseTest` (it tests the pulse clock token) and `SheetSyncTest` pulse tests; all green.
- [ ] **Step 5: Stage own hunks** (`SheetController.php`, `index.blade.php` via `-U0` apply) plus the new test file.

---

### Task 3: The page polls, announces and patches

**Files:**
- Create: `resources/views/admin/sheet/_live-js.blade.php` (script + styles for the pill, toasts, flashes; include once, after `_inplace-js`)
- Modify: `resources/views/admin/sheet/index.blade.php` (the pill in `#sxTitle`, the include, the quiet-refresh IIFE: `tick()`, `userBusy()`, `refresh()`)
- Test: `tests/Feature/Sheet/LiveUpdatesPollTest.php` (page markup)

**Interfaces:**
- Produces `window.sxLive`:
  - `clientId: string` (random, per page load, 12 chars `[a-z0-9]`);
  - `version: number` (starts at `#sxPage[data-live-version]`, set again after every in-place swap of the page);
  - `state: 'live'|'reconnecting'|'signedout'`; `paint(): void` re-applies the pill (the pill element `#sxLive` sits inside `#sxTitle`, so `load()` swaps it: call `sxLive.paint()` after each swap);
  - `nextDelay(): number` ms = `poll_seconds*1000` ±15 %, or the back-off 3→6→12→30 s while failing;
  - `onPulse(j): {refresh: boolean, changes: Change[]}` – sets `state='live'`, resets back-off; `live.reset` → `refresh:true`; non-empty `changes` → `refresh:true`; advances `version = j.live.v`;
  - `onError(kind: 'network'|'auth'): void` – `'auth'` (HTTP 401, or `redirected` to the login URL) → `state='signedout'` and stop polling; `'network'` → back-off, `state='reconnecting'` after the 2nd consecutive failure;
  - `announce(changes): void` – one toast: "Room 216 updated by Admin · checked out" for one entry, "3 rooms updated by Admin, Rita" for several (rooms listed up to 3), through the page's `appToast`; entries made by someone else only (the server already left out this tab's own);
  - `flash(roomIds): void` – adds `lv-flash` (2.6 s glow, CSS `@keyframes lvglow` as in the mockup) to `tr#room-{id}` and `[data-cell-room="{id}"]`.
- Fetch wrapper: every same-origin `fetch` whose method is not GET/HEAD gets header `X-Live-Client: <clientId>` (wrap `window.fetch` once in `_live-js`).
- Changes to the quiet-refresh IIFE in `index.blade.php`:
  - polling is a self-scheduling `setTimeout(tick, sxLive.nextDelay())` (not `setInterval`, and a failure no longer calls `clearInterval`); `tick()` calls `pulseUrl + '?since=' + sxLive.version + '&client=' + sxLive.clientId + (every 20th call or first call ? '&full=1' : '')`; it returns early only for `document.hidden || working` (a hidden tab for more than 10 minutes sends no `since`, i.e. asks for a reset); `visibilitychange` to visible polls at once;
  - `userBusy()` is renamed/split: the **poll** never waits for the drawer or a dialog; the **page patch** waits only for `menuEl || inflight || $('.sx-sync.spin') || $('.sx-busy')` (remove `modal-open` and `.offcanvas.show`);
  - on `onPulse(...).refresh` call `refresh(false, 'live')` after a random delay `0…jitter_ms`; `refresh()` sends header `X-Live-Refresh: 1`, after patching sets `sxLive.version` from the new `#sxPage[data-live-version]`, calls `sxLive.flash()` for the changed rooms and `sxLive.announce()` (replacing the old "Updated from the Google Sheet" count text only for live refreshes; the sync-token and clock-token refreshes keep their texts);
  - changes arriving while a refresh is in flight set a flag so exactly one more refresh follows;
  - if the open drawer's stay (`csxPanel.id()`) is named by `changes[].stay`, `prev…`, or any entry is `other`/`reset`, call `window.csxPanel.refreshLive(changes)` (Task 4) after the page patch.
- Pill markup in `#sxTitle`: `<span id="sxLive" class="lv-pill" role="status" tabindex="0">…Live</span>` with the popover text from the mockup; hidden when `data-live-on` is 0.

- [ ] **Step 1: Write the failing test** `test_the_sheet_page_carries_the_live_pill_the_attributes_and_the_script`: GET the sheet as an admin → contains `id="sxLive"`, `data-live-poll="3"`, `data-live-on="1"`, `window.sxLive`; with the kill switch off → `data-live-on="0"` and no `id="sxLive"`.
- [ ] **Step 2: Run** it; FAIL.
- [ ] **Step 3: Implement** `_live-js.blade.php`, the pill, the include and the IIFE changes described above (the old `clockToken` / `syncToken` triggers stay and share the same single refresh).
- [ ] **Step 4: Run** `LiveUpdatesPollTest` and `node --check` on the extracted script text.
- [ ] **Step 5: Verify in the browser pane** (`preview_start bellevie`, log in as the seeded admin; open the sheet in two tabs): change a room's status in tab 1; tab 2's row, map tile and counters update within about 5 s with a toast and no reload; tab 1 shows no toast for its own action; stop the dev server → pill `Reconnecting…` after two failures, restart → `Live`; sign out in tab 1 → tab 2 pill `Signed out`.
- [ ] **Step 6: Stage own hunks.**

---

### Task 4: The drawer merge and the stay banners

**Files:**
- Create: `resources/views/admin/sheet/_live-drawer-js.blade.php` (include after `_live-js`)
- Modify: `resources/views/admin/sheet/_panel.blade.php`, `_panel-people.blade.php`, `_panel-invoices.blade.php` (markers), `index.blade.php` (include)
- Test: `tests/Feature/Sheet/LiveDrawerTest.php`

**Interfaces:**
- Consumes: `window.csxPanel` (`id()`, `open()`, `refresh()`), `sxLive.announce`, `window.csxTab / csxTabNow`.
- Produces `window.csxPanel.refreshLive(changes: Change[]): Promise<void>` – fetches `stayUrl(id)` (same GET the drawer uses), then:
  - 404 → banner "This guest record was removed by {by} at {at}." (`danger`), panel greyed (`lv-gone`), button "Close this panel"; if a `merge` entry names the stay (`into`) → blue banner "{by} merged this record into the record in room {n} at {at}. [Open that record]" (button calls `csxPanel.open(into)`);
  - 200 → `sxMorph(body.querySelector('[data-dx]'), parsedDx, {changes})`, then banners for `check_out`, `reopen`, `move` entries of this stay (texts as in the mockup: "This stay was checked out by Admin at 14:03. …", "Admin moved this guest from room 216 to 212 at 14:03."), the "Updated by Rita · 14:21" note next to the close button (fades after 9 s) and one glow on the changed cards (`.dx-bill`, `.dx-stay`, `.dx-bar`, `.dx-head .dx-chips`); an open dialog (`.modal.show`) for the same stay → toast "{by} changed this room while this dialog was open: check the amount before saving".
- Produces `window.sxMorph(oldRoot: Element, newRoot: Element, opts?: {}): {changed: number, conflicts: {label: string, mine: string, theirs: string, name: string}[], closedForms: string[]}`. Rules:
  - Children are matched by `data-key` when present, else by position and tag; untouched nodes are left alone (compare normalized `outerHTML`); added/removed keyed rows are inserted/removed.
  - Browser-owned state is never written on an existing element: `hidden` on `[data-dx-pane], .dx-panel, #cpKeyCard`, `open` on `details`, class `on` and `aria-selected` on `.dx-tab`, `aria-expanded`, `style` on `[data-late-now]`; elements marked `data-live-skip` (the move form with its JS-filled selects, `#cpKeyCard`, `ul[data-dx-will]`) are not entered.
  - Form controls (`input, select, textarea`): dirty = `value !== defaultValue` (`checked !== defaultChecked` for radio/checkbox). If the new default equals the old default the typed value stays and only the default attribute moves; if the new default differs the control takes the new value, gets class `lv-changed-field`, and a conflict `{label (the field's <label> text), mine, theirs, name}` is recorded when it was dirty (a non-dirty control just takes the new value).
  - A `.dx-panel` form that exists in the old tree and not in the new one (the check-out form after a check-out) is removed and its `data-dx-panel` name is returned in `closedForms`; the dock bar around it is patched normally. After morphing, if `form[data-dx-out]` still exists dispatch `input` on its date field so `recompute()` re-runs with the new `data-legs`.
  - Conflicts produce one `warn` banner (pulsing outline 4×): "{by} changed {label} to {theirs} at {at} while you were editing it. What you typed ({mine}) was replaced. Your other changes are still there. [Put my {mine} back] [Keep {theirs}]" (the first button sets the control's value back and removes the outline).
- Markers in the partials: `data-key` on every list row (`charge-{id}`, `pay-{allocation id}`, `person-{id}`, `invoice-{id}`, `facture-{id}`, `move-{id}`, `ev-{index}` for history events), `data-live-skip` on `form[data-move-tree]`, `#cpKeyCard`, `ul[data-dx-will]`.
- `window.csxPanel.refresh()` (own saves) is left as it is.

- [ ] **Step 1: Write the failing tests** in `LiveDrawerTest` (PHP side of the drawer): `test_every_list_row_of_the_drawer_has_a_unique_data_key` (GET `admin.sheet.stays.show` for a stay with charges, payments, a person, a facture, a move: the `data-key` values of `.dx-row`/history events are unique and present), `test_the_markers_are_on_the_js_filled_parts` (`data-live-skip` on the move form, key card box, `data-dx-will`), `test_a_refreshed_drawer_follows_the_viewers_permissions` (a staff user with `sheet.view` only gets no `data-pay`, no `data-dx-open="charge"`, no Check out button; the manager gets them) and `test_the_drawer_of_a_removed_stay_is_404` (`stays.show` for a deleted id → 404, which the JS turns into the banner).
- [ ] **Step 2: Run** it; FAIL on the markers.
- [ ] **Step 3: Implement** the markers, then `_live-drawer-js` (`sxMorph`, `refreshLive`, banners and CSS from the mockup), then the include.
- [ ] **Step 4: Run** `LiveDrawerTest`, `InPlaceSaveTest`, `ClientSheetTest` (panel tests) – green except the known baseline.
- [ ] **Step 5: Verify `sxMorph` in the browser pane** with a harness run through `javascript_tool` on the real sheet: render the real drawer HTML twice (before and after a change made through the app: payment added; rate changed; guest checked out; moved) and morph, asserting: an untouched node keeps identity (`===`), a typed value in an untouched field stays, a typed value in the changed field is replaced and listed in `conflicts`, the open Add-charge form stays open, the check-out form is closed with `closedForms = ['out']` after a check-out, `.dx-tab.on` and `details[open]` are unchanged.
- [ ] **Step 6: Verify with two tabs**: tab 2 has the drawer open on room X and is typing a charge amount; tab 1 records a payment on room X: tab 2's bill and bar update, the typed amount stays. Tab 1 changes the rate while tab 2 edits the rate: tab 2's rate field is replaced and the banner appears; "Put my … back" restores it. Tab 1 checks the guest out while tab 2 has the check-out form open: red banner, form closed. Tab 1 moves the guest: blue banner and new room in the header.
- [ ] **Step 7: Stage own hunks.**

---

### Task 5: Merges say "merged", not "removed"

**Files:**
- Modify: `app/Services/Sheet/StayMerge.php`, `app/Services/Sheet/SheetMoves.php` (one `ChangeFeed::merged($ending, $survivor)` call where the ending record is deleted, before the delete)
- Test: `tests/Feature/Sheet/LiveChangeLogTest.php` (add)

**Interfaces:** Consumes `ChangeFeed::merged(Stay $ending, Stay $survivor): void` (Task 1).

- [ ] **Step 1: Write the failing test** `test_a_merge_writes_merge_with_the_surviving_stay` (use the merge flow of `ClientSheetTest`'s "A & B names, moving onto the same guest = merge" tests: move guest A onto the room of the same guest B): exactly one entry for the ending stay with `kind='merge'`, `into_stay_id` = the survivor's id, text containing the survivor's room number, and no `removed` entry for it. Also `test_the_sheet_moves_join_writes_merge` for the "Moved" warning flow (`SheetSyncTest` "Moved" block).
- [ ] **Step 2: Run** them; FAIL (kind is `removed`).
- [ ] **Step 3: Implement** the two calls; `merged()` must work when the model event has not fired yet (store the annotation by stay id and apply it when the `removed` entry is built or flushed).
- [ ] **Step 4: Run** `LiveChangeLogTest`, `ClientSheetTest` (merge tests), `SheetSyncTest`; green except baseline.
- [ ] **Step 5: Stage own hunks.**

---

### Task 6: Measure, document, verify end to end

**Files:**
- Modify: `AGENTS.md` (new section "Daily Sheet: live updates between staff (2026-12-18)")
- Test: full `tests/Feature` run

- [ ] **Step 1: Measure** on the dev DB through the browser pane (`javascript_tool` timing `fetch` of the pulse and of the sheet with and without `X-Live-Refresh`, 10 runs each) and count queries for one pulse (a temporary `DB::listen` in tinker is not allowed to stay in the repo): record median ms and query counts for: idle pulse, pulse with changes, full page, light render. If the light render is not clearly lighter than the full page, say so in AGENTS.md rather than claim it.
- [ ] **Step 2: Write the AGENTS.md section**: why (polling, no websockets), the table and version, the recorder (model events + SQL net, flush points, actor, client), the poll contract, the page loop (3 s, jitter, back-off, states), light render, drawer merge rules and banners, the permission statement (no amounts, names for everyone with sheet view), config keys and kill switch, tests, measured numbers, known limits (a Record payment dialog open over the drawer is only warned with a toast; the New check-in free-room map is not live; Door cards grid not covered; hidden for more than 10 minutes resets).
- [ ] **Step 3: Full run**: `phpunit tests/Feature` (one process, in the background, can take several minutes). Expected: only the 10 `GoogleSheetFetcherTest` errors and the one known `ClientSheetTest` failure.
- [ ] **Step 4: Final two-person check in the browser pane** with a throw-away staff user (created in the dev DB, deleted afterwards) with fewer permissions in tab 2 and the admin in tab 1: status change, check-in, check-out, move, charge, payment, invoice, label; rows, map, counters, drawer; a permissions difference visible (the limited user's refreshed drawer has no payment button); Reconnecting and Signed out states. Take screenshots as proof.
- [ ] **Step 5: Report** what was built and measured and ask in plain text: "Commit and push this to master?" (do not commit before the answer). Also copy the design doc status and this plan into the same staged set.

---

## Self-review (done)

- Spec coverage: change log + central recorder + safety net + kill switch + prune (Task 1); poll contract, reset rules, no amounts, tip every 20th call, light render, hotel-wide refetch (Task 2, 3); client id and own-action suppression, jitter, back-off, pill states, toasts, flashes, hidden-tab behaviour, refresh coalescing (Task 3); drawer field-level merge, browser-owned state, conflicts banner with put-back, removed/checked-out/moved/merged banners, dialog toast (Task 4, 5); permissions (Tasks 2, 4 tests); cost measurement and AGENTS.md (Task 6).
- Names used across tasks: `ChangeFeed::{enabled, register, version, since, flush, merged, reset, prune}`, `window.sxLive.{clientId, version, state, paint, nextDelay, onPulse, onError, announce, flash}`, `window.csxPanel.refreshLive`, `window.sxMorph`, header names `X-Live-Client`, `X-Live-Refresh`, fragment `sx`, attributes `data-live-version|poll|jitter|on`.
