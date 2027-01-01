# Departments on inventory items

Follows [the department limit](2027-01-01-department-limit-and-permissions-screen-design.md).

## What was asked

> in the inventory allow to select department, by default it should not have any department that's fine. but if staff has
> been allocated to department than display only the items from related department. by doing show we can generate report
> like how much item we have, how much was used, how much has been damaged on remaining stock etc. will be easier, also
> when creating purchase order only selecting those item related department will be much easier

## Agreed

1. Each item can have departments (the non-store places), none by default, more than one allowed. Several items can be
   set at once from the item list.
2. Someone with "Only their own departments" sees only their departments' items. An item with no department is hidden
   from them.
3. On a purchase order, choosing a line's department narrows the item search to it; left empty, every item shows.
4. The Departments report gets a column for damaged and wasted stock.

## Decided while building

- **See = any is theirs, change = all are theirs**, as for orders and entries. An item shared with another department is
  read-only for a limited person, including its reorder levels.
- A limited person's new item must have at least one of their departments; with exactly one it is filled in.
- **Records keep all their lines.** Orders, entries, counts and bar sheets already recorded for their department are
  shown whole, and the reports built from them keep counting every line.
- The item rule covers: item list, card, units lists, item search, every form that picks an item (a line already on the
  record may stay), count sheets and bar sheets being made, stock on hand and its download, the Item report, both
  imports, and item changes in History.
- Money totals (stock value, wastage, the valuation and consumption reports) still count everything their departments
  hold, so they stay true even when an item has not been given its department yet.
- In the Departments report a line with something recorded in the month (or still pending) stays. An item that is only
  sitting in that department's stock follows the item rule, as on Stock on hand.
- Setting several items at once leaves a switched-off department on them, since it is not offered there.
- The reorder list needs nothing: limited staff cannot open it.
- **"Used" in the Departments report no longer includes damaged or wasted stock**, which has its own column. A kitchen,
  banquet or housekeeping counts what arrives as used, so there damaged stock stays inside "Used" and the page says so.
- On the purchase order form "For department" moves in front of the item, and a new line starts with the department of
  the line above, so the item search is already narrowed.
- The item list gets a Departments column and a department filter (with "No department"), to make bulk setting workable.

## Data

`inv_item_department` (item_id, location_id), one row per item and department. No rows = no department.

## Not doing

No departments are guessed from stock or past orders. No change to what a super admin or an unticked person sees.
