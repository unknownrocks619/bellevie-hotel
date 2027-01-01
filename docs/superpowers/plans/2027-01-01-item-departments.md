# Item departments: plan

**Spec:** [../specs/2027-01-01-item-departments-design.md](../specs/2027-01-01-item-departments-design.md)

**Architecture:** a pivot `inv_item_department`, `InvItem::departments()`, and the whole visibility rule in
`App\Support\DepartmentLimit` beside the order and entry rules. Explicit scoping, no global scope.

**Constraints:** work on `master`, stage only own hunks (held live-update work stays out), one phpunit run at a time with
`vendor/bin/phpunit`, dev database rows are a copy of live data. No commit until asked.

**Review focus**

1. A limited person keeps or learns a hidden item through a side door (POST of its id, old input, History, upload).
2. A record loses lines or totals because an item is not tagged.
3. Saving an item form without the departments field clears its departments.
4. A department switched off later disappears from an item on the next save.
5. Bulk set of units, or of departments, reaches a shared item.

## Tasks

1. **Data and rule** — migration `2027_01_01_000002_create_inv_item_department_table.php`; `InvItem::departments()`;
   `DepartmentLimit::items($query, $column = 'inv_items.id')`, `ownedItems($query)`, `seesItem(InvItem)`,
   `ownsItem(InvItem)`, `allows()` for `InvItem` route parameters, `history()` for item rows.
   Tests: `tests/Feature/Inventory/ItemDepartmentLimitTest.php`.
2. **Setting departments** — item form (`departments[]` with a blank marker), card, list column and filter, bulk
   `POST items/departments` (`admin.inventory.items.departments`, item edit permission), units saving skips shared items.
   Tests: `tests/Feature/Inventory/ItemDepartmentTest.php`.
3. **Hiding** — search, line validation on orders and entries (lines already on the record stay), count and bar sheet
   items, stock list and download, Item report.
4. **Imports** — `used_by` column in Items → Import; Bulk upload takes the row's location, else their only department.
5. **Order form** — "For department" first, new line copies the one above, search takes `department`.
6. **Report** — `wasted` in `DepartmentReport`, taken out of `used` outside kitchens, banquet and housekeeping.
7. **Help** — `inventory-items.md`, `inventory-purchasing.md`, `inventory-reports.md`, `staff.md`, screenshots from the
   demo hotel.
