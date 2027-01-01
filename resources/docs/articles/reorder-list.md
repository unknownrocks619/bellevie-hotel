---
title: Reorder list
group: Inventory
order: 30
icon: bi-arrow-repeat
summary: The items the main store is running short of, how much to order of each, and one click to turn them into a purchase order.
access: route:admin.inventory.reorder.index
pages: admin.inventory.reorder.*
---

## What it is for

The Reorder list answers one question: what do we need to order today? It lists every item whose stock in the **main store** is at or below its reorder level, suggests a quantity, and groups the items by their usual supplier so that each group can become a purchase order.

You find it in the sidebar under **Inventory → Reorder List**. The red number beside the menu entry is how many items are on the list.

The list is worked out again every time you open it. Nothing is saved here until you create a purchase order.

## The screen at a glance

![The reorder list, grouped by supplier, with suggested order quantities](shot:reorder-list-overview)

1. One block per supplier, with the number of items and roughly what the order would cost. Items without a usual supplier come in a block called **No usual supplier**.
2. The columns. See the table below.
3. **Order**: the suggested quantity, in the unit the item is bought in (or counted in, when no bought-in unit is filled in). You can change it.
4. **Create purchase order** turns this block into a draft order.

A row with a red edge is an item the main store has run out of.

| Column | What it shows |
|---|---|
| **Item** | The item and its category. |
| **In store** | What the main store holds now. |
| **Reorder at** | The level at which the item joins this list. |
| **Par** | The level to bring the stock back to. |
| **On order** | What is already coming: the pending quantities on purchase orders for the main store that are awaiting approval, awaiting the supplier or partly received. |
| **Order** | The suggestion, in whole order units (cases, sacks, boxes, or kg and the like). The unit is written beside it. |
| **Last price** | The price last paid for one of those units. If the item was never bought, the average cost is used. |
| **Amount** | **Order** × **Last price**. |

**Last price**, **Amount** and the "about" total of a block are only shown to people with the **See costs** permission. Click an item's name to open its card.

## How the list is worked out

An item is on the list when all of this is true:

- it is active,
- it has a reorder level above zero,
- the main store holds the reorder level or less.

The suggested quantity tops the stock back up to par:

- Needed = **Par** − **In store** − **On order**.
- That is divided by the size of one order unit and rounded **up** to a whole unit. The order unit is **Bought in**; if that is empty, **Counted in**; if both are empty, the base unit.
- If nothing is needed (enough is already on order), the suggestion is 0.

Example: an item has par 40 kg, the store holds 6 kg and nothing is on order. 34 kg are needed. It is bought in boxes of 10 kg, so the list suggests 4 boxes.

Example without a **Bought in** unit: rice kept in grams and counted in kg, par 150 kg, 6.5 kg in store. 143.5 kg are needed, so the list suggests 144 kg.

**Reorder at** and **Par** come from the item ([Items and units](doc:inventory-items)). They are typed in the unit the item is counted in. If the item has its own levels for the main store, those are used; the item's own **Reorder at** must still be above zero for it to be listed.

Only the main store counts. Stock in the kitchen, the bar or other locations is ignored, because it has already been handed out.

::: if route:admin.inventory.reorder.store "Create a purchase order from the list"
## How to create a purchase order from the list

1. Check the **Order** quantities in a supplier's block. Change any of them. Set a quantity to 0 to leave that item out.
2. For the **No usual supplier** block, pick the supplier to order from.
3. Click **Create purchase order** in that block.
4. A **draft** purchase order opens for editing. Check the prices and pick the tax on each line (the lines start with no tax), then save or submit it. See [Purchase orders](doc:purchase-orders).

The draft is dated today, expected in two days, delivered to the main store, and carries the note "From the reorder list." Nothing has been ordered until you submit it.

Each block makes its own order. To order from three suppliers, click the button three times.

Once the order is submitted, its quantities show up in the **On order** column and the suggestion for those items drops.
:::

## Who can do it

Permissions are ticked per person under **System → Staffs**, in the **Inventory** group.

| Action | Permission on the Staffs form |
|---|---|
| Open the Reorder list | Purchase orders & suppliers → **View** |
| **Create purchase order** | **New: Purchase order** (under Stock entries) and Purchase orders & suppliers → **Create** |
| Change and submit the draft that opens | Purchase orders & suppliers → **Edit** |

## Problems and fixes

### Why can I not open the Reorder list?

The list reckons with the whole store, so it is not shown to people whose account is limited to their departments (**Only their own departments**).

### Why is an item that ran out not on the list?

It has no reorder level, or it is inactive. Open the item and fill in **Reorder at** and **Order up to (par)**.

### Why is an item on the list although the kitchen has plenty?

The list looks at the main store only.

### Why is the suggested quantity 0?

Enough is already on order to reach par. Look at the **On order** column. The item stays on the list until the goods are received.

### Why is the suggestion more than I need?

It is rounded up to whole order units and it fills up to **par**, not just to the reorder level. Change the quantity before creating the order, or lower the item's par level.

### Why does it say "Enter a quantity for at least one item."?

Every quantity in the block was 0 or empty. Type at least one quantity.

### Why does the list say "Nothing is below its reorder level."?

No item is at or below its level in the main store. Nothing needs ordering.

### Why did I get a draft and not an order?

By design. The list only prepares the order. You check the prices and submit it, and the usual approval limit applies.
