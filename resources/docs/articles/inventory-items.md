---
title: Items and units
group: Inventory
order: 70
icon: bi-tags
summary: The list of everything the hotel stocks, the units each item is kept, bought and counted in, liquor settings and reorder levels.
access: route:admin.inventory.items.index
pages: admin.inventory.items.*
---

## What it is for

An item is one thing the hotel keeps in stock: rice, a brand of gin, bath towels. The Items page is where you add items, set the units they are bought and counted in, mark liquor that is sold by the peg, and say when to reorder.

You find it in the sidebar under **Inventory → Items**.

Quantities are not changed here. Stock only moves through [Stock entries](doc:stock-entries).

Each item can also be given the **departments** that use it. No item has one to begin with. Staff limited to their own departments see only the items of theirs.

## The screen at a glance

![The item list with its buttons, filters and the unit columns](shot:inventory-items-list)

1. **Edit units** opens all items for quick unit editing. **Import** loads items from a file. **Add item** opens an empty form.
2. The filters: **Search item or SKU**, the category, the department (or **No department**), and **Active** or **Inactive**. Click **Filter**.
3. **Base unit**: the unit the stock is kept in.
4. **Bought in · size**: the unit the supplier delivers, and how many base units are in one.
5. **Counted in · size**: the unit you count and issue in, and how many base units are in one.
6. **Reorder / par**: the two levels, in the counting unit.
7. The pencil opens the item's form. Click the item's name to open its card.
8. The departments that use the item, or **No department**.
9. Tick items to set the departments of several at once (see below).

The list also shows the usual **Supplier** and the **Last cost** (the price last paid for one purchase unit, with the **See costs** permission).

A banner appears above the list when items are missing a unit. Click **Show and fix** to see only those.

## How the three units work

Every item has up to three units. This is the part of inventory that most often goes wrong, so take a minute for it.

- **Base unit**: the smallest unit, in which the system keeps the stock: grams, millilitres, pieces and so on.
- **Counted in**: the unit staff count, issue and read on the screens, with its size in base units. Example: **kg** = 1000 (grams).
- **Bought in**: the unit on the supplier's bill, with its size in base units. Example: **Bag 25 kg** = 25000 (grams).

Example for rice: base unit grams, counted in kg (1000), bought in Bag 25 kg (25000). You order 2 bags, the system adds 50,000 g, and the screens show 50 kg.

On every entry you can choose which of the three units you type the quantity in. The system converts it. Reorder levels are always in the counting unit.

A wrong size makes every quantity and cost of the item wrong by the same factor. If a 25 kg bag is entered with size 2500, a delivery of 2 bags shows as 5 kg.

::: if route:admin.inventory.items.create "Add an item"
## How to add an item

1. Click **Add item**.
2. Fill in the four cards described below.
3. Click **Save item**.

![The item form with the Item, Units, Liquor and Reorder cards](shot:inventory-items-form)

1. **Item**:
   - **Name** (required).
   - **Category** (required). Type to search. With the right to edit Inventory setup you can add a new category from here: you are asked for its name and what it counts as.
   - **SKU / code**: your own code. Leave it empty on a new item and one is made for you from the category (three letters and four digits). No two items can share one.
   - **Usual supplier**: used by the [Reorder list](doc:reorder-list) to group items.
   - **Key item**: marks the items you watch most closely. You can filter and count key items only.
   - **Active**: untick it to retire an item. It disappears from the lists and can no longer be picked.
   - **Departments**: who uses the item. You can tick more than one, or none. See "Which departments use an item" below.
   - **Keep a warranty record for each piece**: for things Engineering installs, such as a fan motor or a television. Each piece received into Engineering gets its own serial number and warranty. See below.
2. **Units**: **Base unit**, **Bought in** with "= how many base units", and **Counted in** with "= how many base units".
3. **Liquor sold by the peg**: tick it for spirits poured by the measure. See below.
4. **Reorder**: **Reorder at** and **Order up to (par)**, and a table with a row per location.
5. **Cancel**, **Delete** (on an existing item) and **Save item**.

### Liquor sold by the peg

Tick **Liquor sold by the peg** and the base unit becomes millilitres and the item is counted in bottles.

| Field | What it is for |
|---|---|
| **Bottle size (ml)** | Required. The content of one bottle. |
| **Small peg (ml)**, **Large peg (ml)** | The two measures. They start with the defaults from **Inventory Setup → Rules**. |
| **Spillage allowance (%)** | The loss you accept when pouring, from 0 to 50. Used on the [Bar closing sheet](doc:bar-sheet). |
| **Sale price small peg**, **Sale price large peg** | What a guest pays. Used for the expected revenue and pour cost. |
| **Empty bottle weight (g)**, **Full bottle weight (g)** | Optional. With both, the bar sheet can measure an open bottle on a scale. The full weight must be more than the empty weight. |

### Items with a warranty record

Tick **Keep a warranty record for each piece** only for items counted in pieces (pcs). Otherwise you read **A warranty record can only be kept for an item counted in pieces (pcs).**

From then on every unit received into an Engineering location becomes a piece of its own, listed under [Engineering](doc:engineering). Units already in stock before you ticked the box get no record.

### Reorder levels

- **Reorder at**: when the main store has this much or less, the item joins the Reorder list and shows as **Low** on Stock on hand.
- **Order up to (par)**: the level to bring the stock back to. It must be at least the reorder level.
- Both are in the counting unit, and apply to the main store.

The table under them has one row per location, with **Reorder**, **Par** and **Bin**:

- Leave a row empty to use the item's own levels.
- **Bin** is where the item sits in that location, for example "Shelf B3", to help people find it.
- Filling in any box of a row also puts the item on that location's count sheet, even when it has no stock there yet.
:::

::: if route:admin.inventory.items.edit "Edit an item"
## How to edit an item

Click the pencil on the list, or **Edit** on the item's card. Change what you need and click **Save item**.

Once an item has stock movements, the **Base unit** can only be swapped for a unit of the same size. The form tells you so. This protects the quantities already recorded.
:::

::: if route:admin.inventory.items.departments "Give items their departments"
## Which departments use an item

Departments are the places under **Inventory → Setup** that are not stores. Tick them on the item's form (**Item** card, **Departments**), or for many items at once on the list:

1. Filter the list, for example on **No department**.
2. Tick the items, or the box at the top of that column for every item on the page.
3. In the bar at the bottom tick the departments and click **Set departments**.

![The bar for setting the departments of the ticked items](shot:inventory-items-departments)

1. How many items are ticked.
2. The departments. What you tick **replaces** what each item had (a department switched off in Setup stays, as it is not offered here). With nothing ticked you are asked first, and the items are left with no department.
3. **Set departments** saves them.

**Give items their departments before you switch Only their own departments on for someone** (see [Staffs](doc:staff)). An item with no department is hidden from that person.

For someone limited to their own departments:

- They see only the items of their departments: on this list and the item's card, in the item search on orders and entries, on Stock on hand and its download, on new count sheets and bar sheets, in the Item report and in the imports.
- An item that another department uses too they can see, order and enter, but not change: no form, units, reorder levels or departments.
- A new item they add gets their department. With several departments they must tick one of them.
- Orders and entries already made keep all their lines, and the reports built from them still count every line. Money totals, such as stock value, cover everything their departments hold. In the Departments report, an item that is only sitting in stock, with nothing recorded that month, is listed only when it is ticked for their department.
:::

::: if route:admin.inventory.items.units "Edit units for many items"
## How to change units for many items at once

You can change units straight in the list, without opening each item.

1. In the list, or after clicking **Edit units** (which shows all items with a search box), change the **Base unit**, **Bought in**, **Counted in** and their sizes on any rows.
2. A bar appears at the bottom. Click **Save changes** to save all changed rows together, or **Discard** to drop them.

All rows are saved together or not at all. If one row has a mistake, nothing is saved and you are told what to correct.
:::

::: if super "Convert grams to kilograms or millilitres to litres"
## How to convert an item between g and kg, or ml and l

A super admin can change the base unit of an item that already has stock between grams and kilograms, or millilitres and litres. Do it in the items list or under **Edit units**, not on the item's form: in the **Base unit** box pick the choice ending in ": convert", then click **Save changes**.

- All recorded quantities and per-unit costs of the item are rewritten in the new unit. Money values stay the same.
- It is refused while a draft entry, an entry awaiting approval or an open purchase order holds the item. Finish or delete that first.
- It is refused when quantities smaller than one unit would be lost by rounding.
- It is not offered for liquor sold by the peg.
:::

::: if route:admin.inventory.items.destroy "Delete an item"
## How to delete an item

Open the item's form, click **Delete** and confirm.

- An item that was never used is removed for good.
- An item that has stock history, or is on any purchase order, is **not** deleted. It is made inactive, so that old entries and reports stay complete. You find it again with the **Inactive** filter and can tick **Active** to bring it back.
- Delete fails with an error page if the item sits on a draft entry or count sheet that was never posted. Delete that draft first, or just untick **Active**.
:::

## How to read an item's card

Click an item's name in the list.

![The item card with its figures, stock per location, bar details and movements](shot:inventory-items-card)

1. **Edit** opens the form. **Order** starts a purchase order to the item's usual supplier.
2. The figures: **On hand (all locations)**, **Used last 30 days** (sold, wasted and given away, and for an item with a warranty record also pieces fitted by Engineering; issues to departments are not counted, although the card says "issued"), **On order**, **Average cost** per counting unit with the last price paid, and **Stock value**.
3. **By location**: the stock in each location and its reorder level there.
4. **Bar** (liquor only): bottle and peg sizes, pegs per bottle, sale prices and pour cost. With **See costs** and Inventory reports → **View**, **Price history** here opens what was paid for the item over time.
5. **Movements**: every posted movement of the item, newest first, 25 per page, with the entry it came from, the location, the kind, the quantity, the value and the balance after it.

**Open orders** lists the purchase orders on which the item is still expected.

How the bar figures are worked out:

- Pegs per bottle = bottle size × (1 − spillage %) ÷ peg size.
- **Pour cost** = the cost of one large peg (average cost per millilitre × the large peg size) ÷ the sale price of a large peg.

Average cost and stock value are explained in [Stock on hand](doc:stock-on-hand). They need the **See costs** permission.

::: if route:admin.inventory.items.import "Import items from a file"
## How to import items from a CSV file

Use this to load many items at once, with their opening stock if you like.

1. Click **Import** on the list.
2. Download the template and fill it in. Keep the column names of the first row.
3. Choose your file (CSV, up to 5 MB), set the **Opening stock date** and start the import.

The columns: name, sku, category, category_group, base_unit, count_unit, count_unit_size, purchase_unit, purchase_unit_size, bottle_ml, reorder_level, par_level, supplier, opening_qty, unit_cost, location and used_by.

Rules:

- The whole file is checked first. If any line has an error, nothing is imported and the errors are listed.
- An item that already exists (same SKU, or same name) is never changed.
- Several lines for the same item with different locations put stock in several locations.
- **used_by** names the departments of a new item, separated by a semicolon (Kitchen; Bar). Leave it empty for none. Someone limited to their own departments can name only theirs, and with one department it is filled in. (A column headed **department** still means the location of the stock.)
- Opening stock is only added where the item has none, so importing the same file twice does not double the stock.
- New locations, categories and opening stock need the right to edit Inventory setup. New suppliers need the right to create suppliers.

For Excel files with several sheets, and a preview before anything is saved, use [Bulk upload](doc:bulk-upload).
:::

## Who can do it

Permissions are ticked per person under **System → Staffs**, in the **Inventory** group, row **Items**.

| Action | Permission on the Staffs form |
|---|---|
| See the list and an item's card | Items → **View** |
| **Add item**, **Import** | Items → **Create** |
| Open the form and **Save item** | Items → **Edit** |
| **Delete** | Items → **Delete** |
| **Edit units**, and changing units in the list | **Edit units** |
| **Set departments** on the list | Items → **Edit** |
| Convert g and kg, or ml and l, on an item with stock | Super admin only |
| See **Last cost**, **Average cost**, **Stock value** | **See costs** (row Stock on hand & entries) |
| Add a category from the item form | Inventory setup → **Edit** |
| **Order** on the card | **New: Purchase order** and Purchase orders & suppliers → **Create** |

## Problems and fixes

### Why do I see only my own departments?

Your account has **Only their own departments** switched on: in Inventory you see and enter stock only for the departments chosen for you, and only the items those departments use. An item's card shows the stock, movements and orders of your departments only. To see more, ask a super admin to add the department or to switch it off.

### Why can't a staff member find an item?

They are limited to their own departments and none of theirs is ticked on the item. Open the item and tick the department.

### Why can I see an item but not change it?

Another department uses it too, and your account is limited to your own. Ask someone who is not limited.

### Why can't I change the base unit?

The item already has stock movements. Only units of the same size are offered, because changing grams to pieces would make the recorded quantities meaningless. If you need grams to kilograms or millilitres to litres, ask a super admin to convert the item. For anything else, make a new item and retire the old one.

### Why did Delete only make the item inactive?

The item has stock history or is on a purchase order. Its record is kept so that old entries and reports stay right.

### Why are the quantities of an item absurdly large or small?

A unit size is wrong. Check "= how many base units" for **Bought in** and **Counted in**. A 5 kg box with base unit grams must read 5000.

### Why does the form say "Par level should be at least the reorder level."?

**Order up to (par)** is lower than **Reorder at**. Par is the level you fill up to, so it cannot be below the level at which you order.

### Why is an item never on the Reorder list?

It has no **Reorder at** level, or it is inactive.

### Why is the conversion refused with "… is still open. Finish or delete it first."?

A draft entry, an entry awaiting approval or an open purchase order still holds the item. Post or delete the draft, approve the waiting entry, or complete, close or cancel the order, and try again.

### Why can't I find an item when making an entry?

It is inactive: filter the list on **Inactive**, open the item and tick **Active**. Or, on a purchase order, the line has a **For department** chosen and the item is not ticked for that department.

### Why was nothing imported?

One line of the file had an error, and the import is all or nothing. Correct the lines listed and upload the file again.
