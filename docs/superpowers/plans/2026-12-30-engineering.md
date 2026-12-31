# Engineering module Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement your task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Per-machine repair history, warranty warnings, regular checks and problem reports, fed by inventory purchases.

**Architecture:** A new Engineering module (models under `App\Models\Eng`, services under `App\Services\Engineering`, controllers under `Admin\Engineering`, views under `resources/views/admin/engineering`). Inventory gets small hooks: one call after posting/reversing, three PO line columns, one item flag.

**Tech Stack:** Laravel 11, PHP 8.3 (`C:\MAMP\bin\php\php8.3.1\php.exe`), Blade + Bootstrap 5, MySQL, private Cloudinary.

**Spec:** `docs/superpowers/specs/2026-12-30-engineering-design.md` (read it first; it is the source of every rule and value).

## Global Constraints

- Work in `C:\Users\Mukundhan\Documents\bellevie` on `master`. No worktree, no branch, **no commits, no stash, no reset, no checkout of files.**
- The folder already holds uncommitted work that is not yours (Daily Sheet live updates and help-guide updates). Do not revert or reformat it. In files it has modified (`AGENTS.md`, `SheetController.php`, `AppServiceProvider.php`, `HistoryRecorder.php`, `SheetMoves.php`, `StayHistory.php`, `StayMerge.php`, `bootstrap/app.php`, `config/sheet.php`, `sheet/_panel*.blade.php`, `sheet/index.blade.php`) add only small, self-contained hunks, and only if the task needs them.
- Keep each file's existing line endings.
- Read the parts of `AGENTS.md` that cover what you touch (it is large: search headings, do not read it whole).
- Follow existing patterns: `App\Support\Permissions`, `InventoryNav`, the shared page header, `ReceiptStore`, `tests/Feature/Inventory/InventoryTestCase.php`.
- Tests use database `bellevie_claude_test` with `DatabaseTransactions`; run **one** phpunit process at a time. Known failures that are not yours: 10 `GoogleSheetFetcherTest` openssl errors and `ClientSheetTest::test_the_ledger_filters_by_quick_filter_company_floor_tag_and_search`.
- The local database `bellevie_hotel` is a copy of live data: never write to it (tests and the docs demo database only). No real uploads, no email: fake the storage in tests.
- Never print credentials or `.env` values. No real guest, staff or supplier names in any file (the repository is public).
- New permissions are granted to nobody (no grant migration).

## Review Focus

- Reversing a goods-received entry after one of its pieces was fitted: refused with a clear message, and nothing half-reversed.
- Two people finishing the same job, or fitting the same piece: the second gets a message, stock moves once.
- A room blocked for another reason: finishing an engineering job must not free it.
- A person with only `report`: can report from the Daily Sheet, sees no costs, gets 403 on the other pages.
- An item with `keeps_record` received in cartons (purchase unit factor > 1): one piece per base unit, price per piece.

---

### Task 1: Records, permissions and rules

**Files:**
- Create: `database/migrations/2026_12_30_000001_create_engineering_tables.php`, `..._000002_add_engineering_to_inventory.php`
- Create: `app/Models/Eng/{Asset,Job,JobPhoto}.php`, `app/Services/Engineering/{Warnings,Jobs,RoomBlock,EngineeringSettings}.php`
- Modify: `app/Support/Permissions.php`, `app/Models/InvLocation.php`, `app/Models/InvDocument.php`
- Test: `tests/Feature/Engineering/EngineeringRulesTest.php`

**Interfaces (produces):**
- `Asset`: constants none required; `state(): string` (`retired|fitted|installed|stock`), `setWarranty(?int $months, ?CarbonInterface $start): void`, `inWarranty(): bool`, `detailsDone(): bool`, `whereLabel(): string` ("Room 204" or the place), scopes `installed()`, `inStock()`, `needsDetails()`, `checkDue(int $noticeDays)`, `warrantyEndingWithin(int $days)`; relations `parts()`, `parent()`, `room()`, `jobs()`, `item()`, `supplier()`.
- `Jobs::report(array $data, User $by): array{job: Job, roomNotBlocked: bool}`, `Jobs::finish(Job $job, array $data, User $by): Job`, `Jobs::cancel(Job $job, string $reason, User $by): Job`, `Jobs::checkDone(Asset $asset, array $data, User $by): Job`, `Jobs::move(Asset $asset, ?int $roomId, ?string $place, User $by): Job`. `finish` throws `\RuntimeException` with a user message if the job is not open. Task 3 adds the `part_stock_id` key to `finish`; this task handles `part_name`, `part_serial`, `part_warranty_months`.
- `RoomBlock::block(Room $room, string $fault): bool` (false when a guest is staying or it is already blocked), `RoomBlock::release(Job $job): void`.
- `Warnings::for(Asset $asset, ?string $fault = null): array<int, array{type: 'repeat'|'warranty', text: string}>`.
- `EngineeringSettings::faults(): array<int,string>` (default: Not cooling, Leaking, No power, Noise, No picture, No internet, Broken, Other), `warrantyNoticeDays(): int` (30), `checkNoticeDays(): int` (7), stored in the `settings` table, group `engineering`.
- Permissions: module `engineering`, routes `admin.engineering.`, extras `report`, `see_costs`, `setup`; overrides `admin.engineering.report.create|report.store|report.machines` => `report`, `setup.*` => `setup`, finish/move/check/details routes => `edit`, cancel/retire => `delete`.
- `InvLocation::TYPES['engineering'] = 'Engineering'`; `InvDocument::TYPES['fitted'] = ['FIT', 'Fitted in a room', null]`.

- [ ] Write the failing tests: `test_warranty_ends_without_month_overflow` (31 Jan 2026 + 1 month = 28 Feb 2026), `test_reporting_blocks_a_free_room_and_finishing_frees_it`, `test_a_room_with_a_guest_is_not_blocked`, `test_finishing_does_not_free_a_room_blocked_for_another_reason`, `test_second_finish_is_refused`, `test_done_check_sets_next_date_from_the_day_done`, `test_same_fault_warns_and_names_the_part_in_warranty`, `test_no_existing_staff_has_engineering_permissions`.
- [ ] Run them, see them fail; implement; run to PASS. Also run `tests/Feature/Admin` permission and settings tests.

### Task 2: Screens

**Files:**
- Create: `app/Http/Controllers/Admin/Engineering/*`, `resources/views/admin/engineering/*` (work list, machines list, machine page, report form, finish form, setup, shared photo drop zone), `app/Services/Engineering/PhotoStore.php`, `app/Support/EngineeringNav.php` (only if that is how `InventoryNav`-style menus are built)
- Modify: `routes/web.php` (or where admin routes live), the sidebar, the Daily Sheet room panel (one "Report a problem" link)
- Test: `tests/Feature/Engineering/EngineeringScreensTest.php`

**Interfaces:** Consumes Task 1. Produces route names `admin.engineering.work.index`, `.machines.index|create|store|show|update|move|retire|check`, `.report.create|store|machines`, `.jobs.finish|cancel`, `.jobs.photos.show`, `.setup.index|update`; partial `admin/engineering/_photos.blade.php` (input name `photos[]`); `PhotoStore` modelled on `ReceiptStore` with `rules()`, `attach(Job, array, User, string $stage)`, `signedUrl(JobPhoto)`.

- [ ] Failing tests: `test_work_list_shows_open_problems_and_due_checks`, `test_report_only_staff_can_report_and_get_403_elsewhere`, `test_report_stores_several_photos` (faked store), `test_finish_records_history_and_cost_hidden_without_see_costs`, `test_a_text_file_is_refused_as_a_photo`, `test_machine_page_shows_repeat_warning`, `test_move_keeps_history`, `test_every_engineering_page_renders`.
- [ ] Implement. Layout follows the mockup `C:\Users\Mukundhan\Documents\claude\engineering-mockup.html`, built with the app's real components, not the mockup's CSS. Drag and drop with thumbnails and remove, as in the mockup.
- [ ] Run to PASS, plus `AdminMenuTest`, `PageHeaderTest`, `SectionTopNavTest`.

### Task 3: Purchasing and stock link

**Files:**
- Create: `app/Services/Engineering/Stock.php`, `Admin/Engineering/DetailsController.php`, details views
- Modify: `StockPoster.php`, `PurchaseReceiver.php` only if needed, `PurchaseOrderController.php`, PO form/show views, `ItemController.php` + item form, document post redirect, any place that lists entry types (reports, entries list, forecasts)
- Test: `tests/Feature/Engineering/EngineeringStockTest.php`

**Interfaces:** Consumes Tasks 1-2. Produces `Stock::sync(InvDocument $posted): void` (called inside the posting and reversing transaction), `Stock::putToUse(Asset $piece, ?Asset $machine, ?int $roomId, ?string $place, User $by): void` (throws `StockException`), routes `admin.engineering.details.index|edit|update`, `admin.engineering.machines.install`; `Jobs::finish` accepts `part_stock_id`.

- [ ] Failing tests: `test_goods_bought_for_engineering_become_pieces_with_order_details`, `test_cartons_become_one_piece_per_unit`, `test_untracked_items_make_no_pieces`, `test_piece_without_details_cannot_be_fitted`, `test_fitting_a_piece_takes_it_out_of_stock_once`, `test_reversing_a_receipt_with_a_fitted_piece_is_refused_and_nothing_changes`, `test_reversing_an_unused_receipt_removes_its_pieces`, `test_return_to_store_removes_unused_pieces`, `test_keeps_record_needs_base_unit_pcs`, `test_po_line_details_can_be_edited_after_approval`.
- [ ] Implement. Check every `InvDocument::TYPES` consumer handles `fitted`.
- [ ] Run to PASS, then all of `tests/Feature/Inventory`.

### Task 4: Help guide, screenshots, AGENTS.md

**Files:**
- Create: `resources/docs/articles/engineering.md`, `tools/docs-screenshots/shots/engineering.json`, `database/seeders/DocsDemo/Engineering.php` (made-up data)
- Modify: `DocsDemo/Demo.php`, inventory articles, `staff.md`, `AGENTS.md`, `app/Support/Docs.php` only if needed
- Test: `tests/Feature/Admin/DocsTest.php`

- [ ] Read `resources/docs/README.md` and `tools/docs-screenshots/README.md`; follow the rule "Help & docs move with the feature" in `AGENTS.md`.
- [ ] Add demo data, write articles, take the new shots and retake those whose screens changed (sidebar changes: the rule says which), look at each picture. Use only `bellevie_docs_demo`; stop the demo server you start.
- [ ] `DocsTest.php` passes. Add a short "Engineering" section to `AGENTS.md` (where the code is, the pieces/stock rules).
