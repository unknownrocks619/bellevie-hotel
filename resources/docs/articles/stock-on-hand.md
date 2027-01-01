---
title: Stock on hand
group: Inventory
order: 10
icon: bi-box-seam
summary: What the hotel has in every store, kitchen and bar right now, what it is worth, and how the cost of an item is worked out.
access: route:admin.inventory.stock.index
pages: admin.inventory.stock.*
---

## What it is for

Stock on hand is the live picture of the hotel's stock: how much of every item sits in each location, what it cost, and which items are running low. Nothing is typed on this page. Every figure comes from the stock entries that have been posted (goods received, issues, wastage, counts and so on).

You find it in the sidebar under **Inventory → Stock on Hand**.

Related articles:

- [Stock entries](doc:stock-entries): every kind of entry that changes these figures, and what the **New entry** button offers.
- [Reorder list](doc:reorder-list): what to order when stock is low.
- [Stock counts](doc:stock-counts): correcting the figures to what is really on the shelf.
- [Items and units](doc:inventory-items): the items themselves, their units and reorder levels.

## The screen at a glance

![Stock on hand with its buttons, summary cards, location tabs, filters and the table](shot:stock-on-hand-overview)

1. The buttons: **Export CSV**, **Start a stock count** and **New entry**. You only see the ones you may use.
2. The summary cards for the whole hotel. See "How the cards at the top are worked out".
3. The location tabs. **All locations** shows one column per location. A single location shows only the items that have stock recorded there. The number on a tab is how many items have stock in that location.
4. The filters: search, category, **Below reorder only** and **Key items**.
5. The column headings.
6. One row per item. Under the name you read the unit the item is counted in and its SKU. A small key marks a key item.

Only active items are listed, 50 per page.

## How to read the table

| Column | What it shows |
|---|---|
| **Item** | The name, the unit it is counted in and the SKU. |
| **Category** | The item's category. |
| One column per location | The quantity in that location. A dash means none. |
| **Total** | The quantity in all the locations shown. |
| **Reorder at** | The item's reorder level for the main store. |
| **Avg cost** | The average cost of one counting unit (for example per kg or per bottle). |
| **Value** | What the stock in the shown locations is worth at cost. |
| **Status** | **OK**, **Low** or **Out**. |

Quantities are shown in the unit the item is counted in. Liquor sold by the peg is shown as full bottles plus the rest in millilitres, for example **5 btl + 330 ml**.

### How the status is decided

The status always looks at the **main store**, whichever tab you are on:

- **Out**: the main store has none, and the item has a reorder level.
- **Low**: the main store has the reorder level or less.
- **OK**: everything else.

An item without a reorder level never turns **Low** or **Out**. Set the levels on the item ([Items and units](doc:inventory-items)).

::: if perm:inventory_stock.see_costs "Average cost and stock value"
## How the average cost and the value are worked out

The hotel keeps **one average cost per item**, for the whole hotel, not per location. It is a weighted average: each delivery moves the average towards its own price, in proportion to its size.

- When goods come in (goods received, a direct purchase or opening stock), the new average is: (quantity already in stock × old average + quantity coming in × its price) ÷ the new total quantity.
- Example: you hold 10 kg at 4.00 and receive 10 kg at 5.00. The new average is (10 × 4.00 + 10 × 5.00) ÷ 20 = 4.50 per kg.
- If there was no stock left (zero or below) when the goods came in, the average simply becomes the price of that delivery.
- Issues, transfers, wastage, complimentary, sales on the bar sheet and count differences are valued at the average of that moment. They do not change the average. A return to a supplier with a price typed on it goes out at that price, so it can move the average.
- A purchase in another currency is converted to the hotel currency at the official rate of the day the goods arrive.
- For a delivery on a purchase order, the price used is the price after discount. Tax is left out, unless **Inventory Setup → Rules** says the tax on purchases is **Not claimed back**. On a direct purchase or opening stock the price you type is used as it is.

**Value** is the running worth of what is in a location: every posted movement adds or takes away quantity × cost. **Stock value (at cost)** at the top is the sum of all of these.

The **Avg cost** column shows the average for one counting unit. The **Export CSV** file shows it per base unit (per gram, millilitre or piece).
:::

## How the cards at the top are worked out

::: if perm:inventory_stock.see_costs "Stock value (at cost)"
**Stock value (at cost)** is the value of all stock in all locations. The small line under it shows the share held by the first two locations.
:::

- **Below reorder level**: the number of items whose main-store stock is at or below the reorder level. Click **Open the reorder list** to order them.
- **Wastage this month**: the value of the wastage entries posted this month, and how many there were. Without the **See costs** permission you see only the number of entries.
- **Last count**: the difference found by the most recent posted stock count, with its location and date. A minus means stock was missing. Without **See costs** you see the count's number.

## How to find an item

1. Type part of the name or the SKU in **Search item or SKU**.
2. Pick a category if you want.
3. Tick **Below reorder only** to see only the items at or below their level, or **Key items** to see only the items marked as key.
4. Click **Filter**. **Clear** removes the filters.

Click a location tab to see one location only.

## How to export the list

1. Set the tab and filters you want.
2. Click **Export CSV**.

The file has one line per item with the base unit, the quantity per location and the total. Quantities in the file are in the base unit (grams, millilitres, pieces), not in counting units. With the **See costs** permission it also holds the average cost and the value.

::: if route:admin.inventory.counts.create "Start a stock count"
## How to start a stock count from here

Click **Start a stock count**. The rest is explained in [Stock counts](doc:stock-counts).
:::

## How to make a new entry from here

The gold **New entry** button opens a list of the entries you are allowed to make: an issue, a transfer, wastage, a purchase order and so on. Each kind is explained in [Stock entries](doc:stock-entries). If you may not make any kind of entry, the button is not shown.

## Who can do it

Permissions are ticked per person under **System → Staffs**, in the **Inventory** group. See [Staff and permissions](doc:staff).

| Action | Permission on the Staffs form |
|---|---|
| Open Stock on hand, filter, **Export CSV** | Stock on hand & entries → **View** |
| See **Avg cost**, **Value**, **Stock value (at cost)** and money in the other cards | **See costs** |
| **Start a stock count** | **New: Stock count** and Counts & bar sheets → **Create** |
| **New entry** | One tick per kind under **Stock entries**, see [Stock entries](doc:stock-entries) |

## Problems and fixes

### Why do I see only my own departments?

Your account has **Only their own departments** switched on: in Inventory you see and enter stock only for the departments chosen for you. The store and other departments are left out of the table, the totals and the export, and the figures about reordering are hidden because they reckon with the whole store. To see more, ask a super admin to add the department or to switch it off.

### Why does an item with no stock show OK?

The status only warns for items that have a reorder level. Open the item and fill in **Reorder at**.

### Why is an item Low although the kitchen is full of it?

The status and **Reorder at** look at the main store only. Stock that was issued to the kitchen or the bar no longer counts for reordering.

### Why is an item missing from a location tab?

A location tab lists only items that have had stock recorded in that location. Items that never went there are left out. Inactive items are never listed.

### Why can't I see Avg cost and Value?

These columns need the **See costs** permission.

### Why did the average cost change?

It changes when goods come in (goods received, a direct purchase, opening stock), when goods are returned to a supplier at a typed price, or when an entry is reversed. Open the item and read its **Movements** to see which entry did it.

### Why is a figure wrong?

The page only adds up posted entries. A draft changes nothing until someone posts it. If the shelf really holds a different quantity, do a [stock count](doc:stock-counts): posting it sets the figure to what you counted.
