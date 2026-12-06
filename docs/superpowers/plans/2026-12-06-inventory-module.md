# Inventory Module (Phase 1 + Purchase Orders) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Kitchen, bar and store inventory in the Bellevie admin: items, locations, suppliers, purchase orders
with an approval/receiving status flow, stock entries posted to an append-only ledger, counts, the daily bar
closing sheet, reorder list and reports.

**Architecture:** Users create *documents* (`inv_documents` + lines). `App\Services\Inventory\StockPoster` posts
a document in one transaction: it writes signed rows to `inv_movements` (never edited), updates the cached
`inv_balances` and the item's weighted-average cost. Purchase orders (`inv_purchase_orders`) never move stock;
goods-received documents against them do, and posting/reversing them recomputes the PO status. Every route has
its own name prefix so the existing `Permissions` registry and `CheckPermission` middleware cover it unchanged.

**Tech Stack:** Laravel 11, PHP 8.2, MySQL, Blade + Bootstrap 5 + Bootstrap Icons, jQuery (already loaded),
SweetAlert helpers (`partials/swal`), PHPUnit 11. No build step: one CSS file `public/css/inventory.css`, one JS
file `public/js/inventory.js`.

**Spec:** `docs/superpowers/specs/2026-12-06-inventory-module-design.md` (incl. §5.2a Purchase orders).
Mockups: https://claude.ai/artifact/QEVXJiLcPzLfMyRpoVaW9f

## Global Constraints

- Quantities stored in the item's base unit (`g`, `ml`, `pcs`) as `decimal(14,3)`; money `decimal(12,2)`; unit cost `decimal(14,4)`.
- Weighted-average cost per item (one `avg_cost` for all locations); everything except purchases moves at the current `avg_cost`.
- Posted documents and movements can't be updated or deleted (model events throw); undo = reversal document (super admin only).
- Negative stock blocked unless the location `allows_negative` or the user has `inventory_stock.negative`.
- Numbers `PREFIX-YYYY-0001`, never reused: PO, GRN (purchase), RTN, ISS, TRF, WST, CMP, CNT, BAR, OPN, REV.
- Settings (Setting model, group `inventory`): `inventory_po_approval_limit` 10000, `inventory_wastage_approval_value` 5000, `inventory_variance_alert_value` 2000, `inventory_price_alert_pct` 15, `inventory_peg_small_ml` 30, `inventory_peg_large_ml` 60, `inventory_bar_empty_for_full` 1.
- Design system: gold `#C9A227`, navy `#0D1B2A`, Bootstrap 5, `bi-*` icons; buttons on gold use navy text (`.iv-btn-gold`); views `@extends('layouts.admin')`; confirms via `data-confirm` / `appConfirm()`, never native `confirm()`; no flash boxes in views.
- New sidebar links `route('admin.inventory.x.index', ['restore' => 1])`, wrapped in `canRoute`; list filters are GET params.
- No commits unless the user asks. Review docs under `docs/inventory-review/` are never committed.

## Review Focus

1. Posting the same draft twice (double click / two tabs) → second post refused, stock moved once. Test in Task 2.
2. Receiving more than is pending on a PO line → refused with the line named. Test in Task 3.
3. Reversing a GRN after the stock was already issued out (would go negative) → refused, nothing changes. Test in Task 2.
4. Liquor quantities entered as bottles vs ml vs cases all land as the same base ml. Test in Task 1.
5. Staff without `inventory_stock.see_costs` never see costs/values in lists or CSV. Test in Task 7.

---

### Task 1: Schema, models, units, test harness

**Files:**
- Create: `phpunit.xml`, `tests/TestCase.php`, `tests/Feature/Inventory/InventoryTestCase.php`
- Create: `database/migrations/2026_12_06_000001_create_inventory_tables.php`
- Create: `app/Models/Inv{Category,Location,Supplier,Item,ItemLocation,PurchaseOrder,PurchaseOrderLine,Document,DocumentLine,Movement,Balance,OutletSale}.php`
- Modify: `app/Services/HistoryRecorder.php` (ignore `InvMovement`, `InvBalance`)
- Test: `tests/Feature/Inventory/ItemUnitsTest.php`

**Interfaces — Produces:**
- `InvItem::toBase(float $qty, string $unit): float` — `$unit` ∈ `base | count | purchase`.
- `InvItem::unitChoices(): array` — `[key => ['label' => string, 'factor' => float]]`.
- `InvItem::formatQty(?float $base): string` — liquor: `"2 btl + 120 ml"`; factor>1: `"42.5 kg"`; else `"38 pcs"`.
- `InvItem::balanceAt(int $locationId): float`, `InvItem::reorderBase(): float` (`reorder_level × count_unit_factor`), `parBase()`.
- `InvDocument::TYPES` (type ⇒ prefix, label, group), `InvDocument::nextNumber(string $type): string`, `InvPurchaseOrder::nextNumber()`.
- `InvDocument::REASONS` list (spec §4.2), `InvPurchaseOrder::STATUSES` (draft, pending_approval, ordered, partial, received, closed_short, cancelled ⇒ label + badge style).
- Migration also seeds locations Main Store (default store), Kitchen, Bar, Banquet, Minibar; categories from spec; the settings above.

- [ ] Step 1: `phpunit.xml` with `DB_CONNECTION=mysql`, `DB_DATABASE=bellevie_claude_test`, `CACHE_STORE=array`, `MAIL_MAILER=array`; create the database (`CREATE DATABASE IF NOT EXISTS bellevie_claude_test`). `InventoryTestCase` uses `RefreshDatabase` and helpers `superAdmin()`, `item(array $attrs)`, `loc(string $name)`.
- [ ] Step 2: Failing test `ItemUnitsTest`: Black Label (`base ml`, count Bottle 750, purchase Case 9000, bottle_ml 750) → `toBase(2,'purchase') == 18000`, `toBase(3,'count') == 2250`, `toBase(120,'base') == 120`, `formatQty(1620) == '2 btl + 120 ml'`; rice (`g`, count kg 1000) → `formatQty(42500) == '42.5 kg'`.
- [ ] Step 3: Write migration + models (casts, relations, scopes `active()`).
- [ ] Step 4: `php artisan test --filter=ItemUnitsTest` → PASS.

### Task 2: StockPoster (posting, costing, reversal)

**Files:** Create `app/Services/Inventory/StockPoster.php`, `app/Services/Inventory/StockException.php`; Test `tests/Feature/Inventory/StockPosterTest.php`

**Interfaces — Produces:**
- `StockPoster::post(InvDocument $doc, User $by): InvDocument` — locks the doc row (`lockForUpdate`), refuses if not `draft`/`pending_approval`; builds movements per type (table in spec §4.2; count/bar_sheet per Task 6); updates balances, `avg_cost`, `last_cost`, line `unit_cost/amount`, `total_value`, status `posted`; for purchases with `purchase_order_id` calls `$po->applyReceipt($doc, +1)` then `$po->refreshStatus()`.
- `StockPoster::reverse(InvDocument $doc, User $by, string $note): InvDocument` — creates + posts a `reversal` doc with opposite movements at the original costs; original → `reversed`; PO receipts undone with `applyReceipt($doc, -1)`.
- `StockException` (message lists each short line: `"{item} at {location}: {available} available, {requested} requested"`).

- [ ] Step 1: Failing tests: `test_purchase_sets_average_cost` (100 ml @ 2 then 100 ml @ 4 → avg 3); `test_issue_moves_quantity_and_value_between_locations`; `test_outgoing_beyond_available_is_refused` (nothing written); `test_allows_negative_location_can_go_below_zero`; `test_posting_twice_is_refused`; `test_reverse_restores_balances`; `test_reverse_refused_when_stock_already_issued_out`; `test_posted_document_cannot_be_edited`.
- [ ] Step 2: Run → FAIL. Step 3: implement. Step 4: Run → PASS.

### Task 3: Purchase orders, approval and receiving

**Files:** Create `app/Http/Controllers/Admin/Inventory/PurchaseOrderController.php`, views `admin/inventory/purchase-orders/{index,form,show,receive}.blade.php`; modify `InvPurchaseOrder`; Test `tests/Feature/Inventory/PurchaseOrderFlowTest.php`

**Interfaces — Produces:**
- `InvPurchaseOrder::submit(User)`: draft → `ordered` (total ≤ limit, approved_by = submitter) or `pending_approval`.
- `approve(User)`, `reject(User, string $note)` (→ draft), `markSent(User)`, `closeShort(User, string $note)`, `cancel(User)` (refused once anything received).
- `applyReceipt(InvDocument $grn, int $sign)`; `refreshStatus()`: none received → `ordered`; some → `partial`; all lines `received+rejected ≥ ordered` → `received` (`closed_at`).
- Routes `admin.inventory.purchase-orders.{index,create,store,show,edit,update,destroy,submit,approve,reject,send,close,cancel,receive,receive-store}`.

- [ ] Step 1: Failing tests: submit under limit → `ordered`; over → `pending_approval`; approve → `ordered`; receive part → `partial`; receive rest → `received`; over-receiving a line → validation error naming the item; close short → `closed_short`; cancel after a receipt → refused; reversing the GRN reopens `received` → `partial`.
- [ ] Step 2–4: implement controller (receive form creates a `purchase` doc with `po_line_id`, `qty`, `rejected_qty`, reject reason, then posts it unless "Save draft") → PASS.

### Task 4: Registry, routes, sidebar, items, suppliers, setup

**Files:** Create `routes/inventory.php` (required inside the admin middleware group of `routes/web.php`), controllers `ItemController`, `SupplierController`, `SetupController`; views `items/{index,form,show}`, `suppliers/{index,form}`, `setup/index`; `public/css/inventory.css`, `public/js/inventory.js`; modify `app/Support/Permissions.php`, `resources/views/layouts/admin.blade.php` (head `@stack('page_styles')`, Inventory sidebar section + `$__navShow['Inventory']`).
Test: `tests/Feature/Inventory/InventoryRoutesTest.php`

**Permissions (group "Inventory"):** modules `inventory_stock` (view; extras `see_costs`, `negative`), `inventory_items` (CRUD), `inventory_purchases` (CRUD; extras `po_approve`, `receive`, `direct_purchase`; routes `admin.inventory.purchase-orders.`, `.suppliers.`, `.purchases.`, `.reorder.`), `inventory_issues` (CRUD; `post`), `inventory_wastage` (CRUD; `post`, `approve`), `inventory_counts` (CRUD; `post`, `see_expected`; routes `.counts.`, `.bar-sheet.`), `inventory_reports` (view; `export`), `inventory_setup` (view, edit; routes `.setup.`, `.opening.`). `admin.inventory.stock.` and `.entries.` → `inventory_stock`; `admin.inventory.entries.reverse` super-admin only. Overrides map `*.post` → `post`, PO `approve|reject` → `po_approve`, `receive|receive-store` → `receive`, `purchases.create|store` → `direct_purchase`, `purchases.post` → `receive`, `wastage.approve` → `approve`, `reports.export` → `export`.

- [ ] Step 1: Failing test: every route named `admin.inventory.*` either resolves with `Permissions::forRoute()` or is super-admin-only; super admin gets 200 on every parameter-less GET index page.
- [ ] Step 2–4: implement → PASS.

### Task 5: Stock documents (issue/transfer, wastage/comp, opening, direct purchase, return), entries list and view

**Files:** Create `DocumentController` (groups `purchases`, `issues`, `wastage`, `opening` via route default `group`), views `documents/{form,show}`, `entries/index`; Test `tests/Feature/Inventory/DocumentFlowTest.php`

**Interfaces:** `DocumentController::GROUPS` = group ⇒ allowed types + permission module. Form lines `lines[n][item_id|qty_entered|unit|unit_price|reason|note|expiry_date|empties_returned]`. Actions: `create, store, edit, update, destroy (draft only), post`; wastage over limit without `approve` → `pending_approval`, `approve` posts it. JS line editor in `inventory.js` (`ivLines.init(table)`): add/remove rows, unit select per item (from `data-units` JSON), live base qty + amount + available warning.

- [ ] Step 1: Failing tests: issue over available → error, stays draft; wastage of Rs 6,000 by staff without approve → `pending_approval`, no movement; approve → posted; direct purchase needs `direct_purchase`.
- [ ] Step 2–4: implement → PASS.

### Task 6: Stock counts and the bar closing sheet

**Files:** `CountController`, `BarSheetController`, views `counts/{index,create,sheet}`, `bar-sheet/show`; StockPoster count/bar logic; Test `tests/Feature/Inventory/CountAndBarSheetTest.php`

**Rules:** count variance = counted − balance at posting. Bar line (ml): `sold = small×peg_small + large×peg_large`; `counted = full×bottle_ml + open_ml` (open by weight: `(g−empty)/(full−empty)×bottle_ml`); `expected = balance − sold − comp`; variance = counted − expected; allowance `spillage_pct% × sold`; red when `|variance| > 2× allowance` → note required to post. Non-liquor bar items: counts in pieces (`sold_large` = units sold). One sheet per location per date (unique).

- [ ] Step 1: Failing tests: count posting writes ± variance at avg cost; bar sheet (balance 2400 ml, 14 large, comp 60, count 2 full + 120) posts −840 sold, −60 comp, −30 variance; red variance without note refused.
- [ ] Step 2–4: implement → PASS.

### Task 7: Stock on hand, item card, reorder list, reports

**Files:** `StockController`, `ReorderController`, `ReportController`; views `stock/index`, `reorder/index`, `reports/index`; Test `tests/Feature/Inventory/StockPagesTest.php`

**Rules:** reorder = active items whose default-store balance ≤ `reorderBase()`, suggested qty = `ceil((parBase − balance) / purchase_unit_factor)` purchase units, grouped by `default_supplier_id`, "Create purchase order" per supplier → draft PO. Reports (`?report=consumption|wastage|bar_yield|valuation`, `?month=YYYY-MM`): consumption = opening value + in − closing per category group, cost % vs `inv_outlet_sales`.

- [ ] Step 1: Failing tests: staff without `see_costs` sees no "Rs" value column on stock page and CSV; reorder suggests 2 cases for Old Durbar (balance 4 btl = 3000 ml, par 24 btl = 18000 ml → (18000−3000)/9000 = 1.67 → ceil 2).
- [ ] Step 2–4: implement → PASS.

### Task 8: Browser check and review docs

- [ ] Run full suite `php artisan test --testsuite=Feature --filter=Inventory`; migrate local DB with `php artisan migrate --path=database/migrations/2026_12_06_000001_create_inventory_tables.php`; click through every page in the preview.
- [ ] Write `docs/inventory-review/` (README, models, controllers & routes, views/CSS/JS, diagrams in Mermaid); add `docs/inventory-review/` to `.git/info/exclude` so it is never committed; append an "Inventory (added 2026-12-06)" section to `AGENTS.md`.
