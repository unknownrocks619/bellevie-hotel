# Inventory Module — Design

Status: **draft** (2026-12-06). Written without a requirements interview ("just dive in"), so every
decision below marked *(assumption)* is open to correction before planning.

---

## 1. Intent

Give the hotel one place to see **what stock it has, where it is, what it cost, and where it went**:
kitchen (food and dry goods), bar (liquor, beer, wine, mixers), minibar, housekeeping and cleaning
supplies. The main outcomes:

1. **Stop loss:** every unit that leaves the stock has a reason, a person and a time, and counts are
   compared with what the system expected (variance).
2. **Know cost:** food cost % and pour cost % per month, cost per plate and per peg.
3. **Order on time:** a reorder list from par levels.
4. **Bill guests correctly** (phase 2): bar, restaurant and minibar charges posted to a booking flow into
   the invoice instead of being typed by hand.

### Goals
- Items with base unit / purchase unit conversion, liquor-specific fields (bottle ml, peg sizes, empty/full weight).
- Multiple stock locations (Main Store, Kitchen, Bar, Banquet, Minibar).
- Stock documents: Purchase (GRN), Purchase Return, Issue / Transfer, Wastage & Breakage,
  Complimentary / Staff meal, Stock Count, Bar Closing Sheet, Opening Stock.
- A ledger that is never edited, only added to; balances always explainable.
- Weighted-average costing; stock value at any date.
- Reports: stock on hand, movement ledger, variance, wastage, reorder, food/pour cost, supplier purchases.
- Permission modules, History, saved list filters — same as the rest of the admin.

### Non-goals (v1)
- A POS / order-taking system. Bellevie has none; restaurant and bar sales come from the bar sheet
  (manual) or a CSV export of whatever POS the hotel uses.
- Supplier accounts payable (bills, payments, ageing). GRNs store the bill number and amount only.
- Batch-level FIFO and expiry tracking per batch (an optional expiry date on GRN lines is recorded for
  display only).
- Multi-property / multi-company.
- Full double-entry accounting export.

### Anti-goals (this would be a failure even if it "works")
- Stock that changes without a document a person can open and read.
- Being able to edit or delete a posted document (it is reversed by a new one, like invoices lock bookings).
- Staff who can enter stock seeing purchase costs and margins without being allowed to.
- Daily bar closing that takes the bartender more than ~10 minutes.

---

## 2. Constraints from the existing app

- Laravel 11, Blade, Bootstrap 5, CDN assets, no build step. Gold `#C9A227` / navy `#0D1B2A`.
- Every admin route must map to a module in `App\Support\Permissions::MODULES` (else staff are denied).
- History is automatic through `RecordHistory` + `HistoryRecorder`; models may declare `$historyHidden`
  and `historyLink()`.
- List pages get saved filters automatically if filters are GET params (`RememberListPreferences`).
- Confirmations via `data-confirm` / `appConfirm()` (SweetAlert); flash via `session('success'|'error')`.
- `RestaurantMenuItem` is website content only (name, price, photo) — no sales are recorded anywhere.
- Invoices take extra lines (`Invoice::extraLine`, categories from `LeadItem::CATEGORIES`); an
  invoiced booking is locked.
- Super-admin alert pattern already exists (`BookingAlert`, "Amount Changes" with red count).

---

## 3. Approaches considered

| | Approach | Trade-off |
|---|---|---|
| A | **Simple balances**: a `quantity` column per item/location, updated in place by each form. | Fastest to build; no audit of *why* stock changed, no stock-at-date, variance impossible to explain. Rejected. |
| B | **Document + ledger** *(chosen)*: users create documents (GRN, Issue, Wastage, Count…). Posting a document writes immutable rows to `stock_movements`; a `stock_balances` table caches qty and value per item × location. | More tables and a posting service, but every balance is the sum of movements, each with a document, a user and a reason. Matches how invoices/proformas already work (snapshot, lock, reverse). |
| C | **Recipe-driven from sales first**: build menu recipes and a sales entry, deduct ingredients automatically. | The most insight (theoretical vs actual), but depends on sales data the hotel does not have in the system. Planned as phase 3 on top of B. |

Consumption in v1 *(assumption)*: **issue-based for the kitchen** (what is issued to the kitchen is
consumed, the kitchen count catches the rest) and **sheet-based for the bar** (pegs sold per brand are
entered on the daily bar closing sheet, or imported from a POS CSV).

---

## 4. Data model

All quantities stored in the item's **base unit** as `decimal(14,3)`; money `decimal(12,2)`,
unit cost `decimal(14,4)`.

### 4.1 Master data

**`inv_categories`** — id, name, `kind` (`food|beverage|liquor|minibar|housekeeping|other`),
sort_order, is_active.

**`inv_units`** *(assumption: a fixed seeded list, not user-editable in v1)* — `g, kg, ml, l, pcs`
plus conversions within mass/volume. Items pick a base unit from `g | ml | pcs`.

**`inv_items`**
| field | note |
|---|---|
| category_id, name, sku (nullable, unique) | |
| base_unit | `g`, `ml`, `pcs` |
| purchase_unit_name, purchase_unit_factor | e.g. "Case of 12 × 750 ml" = 9000 ml; "Tin 15 L" = 15000 |
| count_unit_name, count_unit_factor | unit used on count sheets, e.g. "Bottle" = 750 ml, "kg" = 1000 g |
| is_liquor | enables the liquor block below |
| bottle_ml, peg_small_ml (30), peg_large_ml (60) | liquor |
| bottle_empty_g, bottle_full_g | optional, enables weighing on counts |
| spillage_pct | default allowance used in variance (liquor ~2.5, draught ~6) |
| reorder_level, par_level | per item; per-location overrides in `inv_item_locations` |
| avg_cost | weighted average cost per base unit (maintained by posting) |
| last_cost, default_supplier_id | |
| sale_price_small, sale_price_large | liquor peg prices (for pour cost % and folio charges) |
| is_active | |

**`inv_item_locations`** — item_id, location_id, par_level, reorder_level, bin (shelf). Optional row;
falls back to item values.

**`inv_locations`** — name, `type` (`store|kitchen|bar|banquet|minibar|housekeeping`), is_active,
`allows_negative` (default false), sort_order. Seeded: Main Store, Kitchen, Bar.
*(assumption: one Minibar location for all rooms in v1; per-room minibar stock is phase 2.)*

**`inv_suppliers`** — name, contact, phone, email, pan_vat_number, address, notes, is_active.

### 4.2 Documents

**`inv_documents`** (header)
| field | note |
|---|---|
| type | `opening, purchase, purchase_return, issue, transfer, wastage, complimentary, count, bar_sheet, sale_import, adjustment, reversal` |
| number | per type and year, e.g. `GRN-2026-0001`, `ISS-…`, `WST-…`, `CNT-…`, `BAR-…`; never reused |
| status | `draft → posted`; `posted → reversed` (by a `reversal` document) |
| doc_date | business date (may differ from created_at) |
| from_location_id, to_location_id | which are required depends on type (table below) |
| supplier_id, bill_number, bill_amount | purchase / return |
| reason | required for wastage / complimentary / adjustment (code list, below) |
| notes, approved_by, approved_at | |
| booking_id, guest_id | complimentary to a guest, or folio charge (phase 2) |
| reverses_id | for reversal documents |
| created_by, posted_by, posted_at | |
| total_value | sum of lines at cost, set on posting |

**`inv_document_lines`**
| field | note |
|---|---|
| document_id, item_id | |
| qty_entered, unit_entered | what the user typed ("2 cases", "3 bottles + 120 ml") |
| qty (base) | converted on save |
| unit_cost | purchase: typed; others: item avg_cost at posting |
| amount | qty × unit_cost |
| count fields | `system_qty`, `counted_qty`, `variance_qty` (count / bar_sheet) |
| bar fields | `open_ml`, `full_bottles`, `weight_g`, `pegs_small`, `pegs_large`, `ml_sold` (bar_sheet) |
| expiry_date | optional, purchase |
| reason | optional per-line override |

Which locations a document needs:

| type | from | to | stock effect |
|---|---|---|---|
| opening | — | ✓ | + to |
| purchase (GRN) | — | ✓ (default Main Store) | + to, updates avg_cost and last_cost |
| purchase_return | ✓ | — | − from at the GRN's cost |
| issue | Main Store | Kitchen / Bar / … | − from, + to |
| transfer | any | any | − from, + to |
| wastage (incl. breakage, expiry, spillage) | ✓ | — | − from |
| complimentary (incl. staff meal, NC, promo) | ✓ | — | − from |
| count | — | ✓ | ± variance at that location |
| bar_sheet | Bar | — | − sold, ± variance (see 5.3) |
| sale_import | Bar / Kitchen | — | − sold (from POS CSV, phase 3 with recipes) |
| adjustment | ✓ | — | ± (super admin / extra permission) |

Reason codes (`inv_documents.reason`) *(assumption: a constant list on the model, like
`Booking::PAYMENT_METHODS`)*: `expired, spoiled, damaged, broken, spilled, returned_by_guest,
remade, staff_meal, complimentary_guest, owner_use, promotion, kitchen_use (liquor for cooking),
count_correction, other`.

### 4.3 Ledger and balances

**`inv_movements`** (append-only; no update/delete — enforced by model events that throw, like the
invoiced-booking lock)
`item_id, location_id, document_id, document_line_id, type, qty (signed, base unit),
unit_cost, value (signed), balance_qty_after, moved_at (= doc_date), created_at`.

**`inv_balances`** — `item_id, location_id, qty, value` (unique item+location). Cache only: a console
command `inventory:rebuild-balances` recomputes it from movements and reports differences.

### 4.4 Costing

Weighted average per item (all locations share one `avg_cost`):

```
on purchase:  new_avg = (total_qty × avg_cost + qty_in × unit_cost) / (total_qty + qty_in)
everything else moves at the current avg_cost (transfers move value, don't change avg)
```
If total stock is ≤ 0 when a purchase arrives, `new_avg = unit_cost`.
Purchase returns go out at the returned GRN line's cost, then avg is recomputed.

---

## 5. Key flows

### 5.1 Posting service — `App\Services\Inventory\StockPoster`
- `post(InvDocument $doc, User $by)` in one DB transaction:
  1. Validate per type (locations, required reason, approval rules below).
  2. `lockForUpdate()` the affected `inv_balances` rows (and the items for avg_cost).
  3. Check available stock for outgoing lines unless the location `allows_negative` or the user has
     `inventory_stock.negative`. Error lists every short line ("Black Label at Bar: 1,200 ml available, 1,500 ml requested").
  4. Write movements, update balances, update avg_cost / last_cost, set line unit_cost/amount, doc totals,
     `status = posted`.
- `reverse(InvDocument $doc, User $by, string $note)`: creates a `reversal` document with opposite lines,
  posts it, marks the original `reversed`. Blocked if the reversal would make stock negative.
- Drafts can be edited and deleted freely; posted documents cannot (model events throw).
- Posting a count or bar sheet uses the **system qty at posting time**, not when the draft was started;
  the form shows a warning if stock moved since the draft was opened.

### 5.2 Purchase (GRN)
Supplier, bill no., bill date, location → lines (item, qty in purchase unit or base unit, unit price,
optional expiry). Totals vs bill amount shown; mismatch is a warning, not an error. Optional VAT
fields *(assumption)* stored for reference only. Unit price above last cost by > X% (setting
`inventory_price_alert_pct`, default 15) highlights the line.

### 5.2a Purchase orders (added 2026-12-06 after mockup review)
Buying goes through a **purchase order (PO)**; goods are received against it. A PO never moves stock —
only the goods-received entries (GRNs) posted against it do.

Statuses (`inv_purchase_orders.status`):

| status | label | how it gets there |
|---|---|---|
| `draft` | Draft (in progress) | created by hand or from the reorder list; lines editable |
| `pending_approval` | Awaiting approval | "Submit" when the PO total is above setting `inventory_po_approval_limit` (default 10,000) |
| `ordered` | Awaiting supplier | approved (or submitted under the limit); "Mark sent / Email to supplier" records `sent_at` |
| `partial` | Partially received | **automatic**: a GRN against it is posted and some quantity is still pending |
| `received` | Received (closed) | **automatic**: every line's received + rejected quantity ≥ ordered |
| `closed_short` | Closed short | by hand (or a tick on the receive form): the rest won't come; pending dropped |
| `cancelled` | Cancelled | by hand, only while nothing has been received |
| (rejected) | — | an approver rejects → back to `draft` with `rejected_note` |

- Lines (`inv_purchase_order_lines`): item, ordered qty (entered unit + base), unit price, `received_qty`,
  `rejected_qty` (base). Lines are locked from `pending_approval` on.
- Receiving = a `purchase` stock document with `purchase_order_id`; each line has `po_line_id`, received qty
  and rejected qty + reason. Posting it updates the PO lines and recomputes the PO status. Reversing such a
  GRN takes the quantities back off the PO and recomputes the status (a `received` PO can reopen to `partial`).
- **Direct purchase** (no PO) stays available for market / cash buys behind the extra permission
  `inventory_purchases.direct_purchase`.
- Permission extras on `inventory_purchases`: `po_approve`, `receive`, `direct_purchase`.

### 5.3 Daily bar closing sheet (the bar's main screen)
One document per bar per date. The grid lists every liquor/beverage item with stock at the Bar:

```
Item            Opening   + Issued   Sold S/L   Comp/Waste   Expected   Count (full + open)   Variance   Allowed
Black Label 750   1,800      750      0 / 14        60         1,650     2 + 120 ml = 1,620       −30       ±25 ⚠
Gorkha Beer 650     24 btl     12      18 btl         0          18 btl   18 btl                     0
```
- Opening = Bar balance at the end of the previous posted sheet; Issued = issues/transfers to Bar since.
- Sold small / large pegs (or bottles for whole-bottle items); `ml_sold = small×peg_small + large×peg_large`.
- Comp / waste lines can be added inline (become lines with reason on the same sheet).
- Count: full bottles + open bottle in ml, **or** weight in grams if empty/full weight is set
  (`ml = (w − empty)/(full − empty) × bottle_ml`), **or** tenths (0.1–1.0).
- Allowed variance = `spillage_pct × ml poured`. Outside allowance → amber; outside 2× → red and
  needs a note before posting.
- Posting writes: sold (out, reason `sold`), comp/waste (out, with reason), variance (± count correction).
- Revenue estimate per line = pegs × sale price → pour cost % on the sheet footer.
- Keyboard-first grid (Tab/Enter moves down), save draft as you go, works on a tablet.

### 5.4 Issues and the empty-bottle rule
Issue Store → Bar has an optional "empties returned" number per liquor line. Setting
`inventory_bar_empty_for_full` (default on) warns when bottles issued > empties returned + par shortfall.
*(assumption: a warning, not a block.)*

### 5.5 Kitchen and store counts
Count document for a location and a category filter (or "all"). Sheet shows items, unit in count unit,
blank count column (the system qty is **hidden** from users without `inventory_counts.see_expected`,
so counts are blind). Posting creates variance movements at avg_cost. Count frequency suggestions:
high-value items (`is_key_item` flag) daily, everything else weekly/monthly.

### 5.6 Consumption and cost (v1, issue-based)
For a period and location: `Opening + In − Closing (last count) = Consumption`, valued at cost.
Food cost % needs food sales: v1 takes a **manual monthly sales figure** per outlet
(`inv_outlet_sales`: outlet, month, food_sales, beverage_sales) *(assumption)*. Bar sheets already
give an estimated beverage revenue.

### 5.7 Alerts
- **Low stock**: items at or below reorder level at a store location — sidebar badge on Inventory and a
  "Reorder list" page that can turn selected lines into a draft GRN per supplier.
- **High variance** (count or bar sheet beyond threshold value, setting `inventory_variance_alert_value`)
  and **reversals of posted documents** → super-admin alert list, same pattern as `BookingAlert`
  (new table `inv_alerts`, or a `type` on a generalised alert table *(builder's call)*).
- Optional daily digest email (reuse the lead reminder scheduler pattern) — phase 2.

---

## 6. Screens (admin, sidebar section **Inventory**)

| Page | Route name | Notes |
|---|---|---|
| Stock on hand | `admin.inventory.stock.index` | items × locations; filters: location, category, below reorder, liquor; value column only with `see_costs`. Click → item card. |
| Item card | `admin.inventory.items.show` | balances per location, avg/last cost, movement ledger with running balance, suppliers, price history |
| Items | `admin.inventory.items.*` | CRUD; liquor block appears when `is_liquor` |
| Documents | `admin.inventory.documents.index` | one list for all documents; tabs by type (GRN, Issues, Transfers, Wastage, Counts, Bar sheets); status filter; "New ▾" menu |
| Document form/show | `admin.inventory.documents.create|store|edit|update|show|destroy` + `post`, `reverse`, `print` | one form, sections switch by type; printable GRN / issue slip / count sheet |
| Bar closing sheet | `admin.inventory.bar-sheet.show` (`?date=&location=`) | grid in 5.3; ←/→ day |
| Suppliers | `admin.inventory.suppliers.*` | CRUD + purchase history |
| Locations & categories | `admin.inventory.setup.*` | small CRUD pages, super admin / `inventory_setup.edit` |
| Reorder list | `admin.inventory.reorder.index` | → draft GRN per supplier |
| Reports | `admin.inventory.reports.*` | stock valuation at date, movement ledger, consumption & cost %, variance, wastage by reason/user, bar yield (pegs per bottle), purchases by supplier; CSV export each |

Visual style: the scoped-CSS approach already used for leads/bookings (`.iv-*`), KPI strip on the
stock page (stock value, items below reorder, today's wastage, last count variance).

---

## 7. Permissions (new group **Inventory** in `Permissions::MODULES`)

| Module | Actions | Extras (`Permissions::EXTRAS`) |
|---|---|---|
| `inventory_stock` | view | `see_costs` (costs, values, cost %), `negative` (post beyond available) |
| `inventory_items` | CRUD | |
| `inventory_purchases` (GRN, returns, suppliers) | CRUD | `post` |
| `inventory_issues` (issues, transfers) | CRUD | `post` |
| `inventory_wastage` (wastage, complimentary) | CRUD | `post`, `approve` (needed above `inventory_wastage_approval_value`) |
| `inventory_counts` (counts, bar sheets) | CRUD | `post`, `see_expected` |
| `inventory_reports` | view | export |
| `inventory_setup` (locations, categories, settings) | view, edit | |

Reversal of any posted document: `adjustment`-level — super admin only *(assumption)*.
`ACTION_OVERRIDES` maps `post`, `reverse`, `print` route names. Document routes are shared, so
`CheckPermission` needs a resolver that maps `{document}` type → module (same idea as the `{lead}`
visibility check). Each module has the standard `history` action.

---

## 8. Phase 2 and 3

**Phase 2 — Guest charges (bar, restaurant, minibar → folio)**
- "Charge to room": a chit (`inv_charges`: booking_id, outlet, lines of item/peg/description, amount,
  created_by) from the bar sheet or a quick form; for stock items it also creates the stock-out.
- `Invoice::draftFor` adds unbilled charges as extra lines (category `food` / new `bar` / `minibar`
  in `LeadItem::CATEGORIES`), marking them billed when the invoice is issued and unbilled when it is
  deleted. Charges on an invoiced booking are refused (booking lock).
- Per-room minibar locations, refill issue after checkout, minibar checklist in the booking page.

**Phase 3 — Recipes and sales**
- `inv_recipes` linking a `RestaurantMenuItem` (or a bar product such as "Black Label — Large",
  "Mojito") to ingredient lines (item, qty base unit, yield %).
- `sale_import` from POS CSV (mapping table POS code → recipe) or a manual daily sales sheet.
- Theoretical vs actual consumption report; cost per plate shown on the restaurant menu admin page.
- Banquet / event issue and return tied to a Lead (conference F&B), feeding proforma vs actual.

---

## 9. Settings (new tab "Inventory")
`inventory_default_store_location`, `inventory_allow_negative` (global default),
`inventory_price_alert_pct`, `inventory_variance_alert_value`, `inventory_wastage_approval_value`,
`inventory_bar_empty_for_full`, `inventory_peg_small_ml` (30), `inventory_peg_large_ml` (60).

---

## 10. Seed / migration
- Migrations `2026_12_06_0000xx_*` for the tables above, seeded locations (Main Store, Kitchen, Bar),
  categories, and a permission migration granting nothing to existing staff (super admin only by default).
- Optional demo seeder with ~30 items (vegetables, meat, dry goods, 10 liquor brands, beer, soft drinks).
- Opening stock is entered through an `opening` document per location (with costs), not imported into
  balances directly.

---

## 11. Testing focus
- Posting: balances = sum of movements; avg cost maths (incl. purchase into zero/negative stock);
  transfers keep total value; reversal restores balances exactly.
- Concurrency: two issues posting against the same balance (lock).
- Bar sheet: ml conversions (pegs, weights, tenths), allowance, variance posting.
- Posted documents and movements cannot be updated/deleted.
- Permissions: every inventory route maps to a module; `see_costs` hides values in views and CSV.

---

## 12. Calls made without the user (check these)
1. Issue-based kitchen consumption and manual bar sheet in v1; recipes/POS later.
2. Weighted average cost, one per item (not per location, not FIFO).
3. Negative stock blocked by default, allowed per location or by permission.
4. Counts are blind (expected qty hidden) unless `see_expected`.
5. One minibar location in v1; guest folio charges are phase 2.
6. Reversal of posted documents is super-admin only.
7. Supplier payments/accounts payable out of scope.
8. Monthly outlet sales typed by hand for food cost % until phase 3.
9. Units list is fixed (g/ml/pcs base with kg/l), not user-editable.

## 13. Left to the builder
- Exact table/column names and index choices; whether alerts reuse `BookingAlert` or get their own table.
- Document numbering implementation (row lock on a counter table vs max+1 in transaction).
- Grid UX details of the bar sheet and count sheet (plain JS, no framework).
- Print layouts (reuse the proforma/invoice print styles).
