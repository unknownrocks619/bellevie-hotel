---
title: Stock counts
group: Inventory
order: 50
icon: bi-clipboard-check
summary: Count what is really on the shelf, compare it with the system, and correct the stock to the count.
access: route:admin.inventory.counts.index
pages: admin.inventory.counts.*
---

## What it is for

A stock count compares what the system thinks a location holds with what is really there. You make a count sheet for one location, type what you find, and post it. Posting sets the stock to what you counted and records the difference as a **variance**.

You find it in the sidebar under **Inventory → Stock Counts**.

The bar has its own nightly sheet, which also records what was sold. See [Bar closing sheet](doc:bar-sheet).

## The screen at a glance

![The list of stock counts with its buttons, filters and rows](shot:stock-counts-list)

1. **Bar closing sheets** opens the bar sheets. **Start a count** makes a new count sheet.
2. The filters: the location and the status (**In progress** or **Posted**).
3. One row per count: **Count** (its number), **Date**, **Location**, **Items**, **Variance**, **Status** and **By**. Click the number to open the sheet.

The **Variance** column shows the value of the difference a posted count found. A minus, in red, means stock was missing. It needs the **See costs** permission.

::: if route:admin.inventory.counts.create "Start a count"
## How to start a count

1. Click **Start a count**. You can also use **Start a stock count** on Stock on hand, or **New entry → Stock count**.
2. Fill in the form and click **Create count sheet**.

![The Start a count form](shot:stock-counts-start)

1. **Location**: the place you are going to count. One sheet covers one location.
2. **Count date**: today or an earlier day, not the future.
3. **What to count**: **Everything there**, **Key items only**, or **One category** (then pick the category beside it).
4. **Notes**: for example "Month-end count".
5. **Create count sheet**.

The sheet lists the active items that have stock recorded in that location, or that have a row filled in for it on the item's form (reorder, par or bin). If nothing matches, you are told that there are no items to count there yet.

Creating the sheet changes nothing in stock. It is saved as **In progress**.
:::

## How to fill in the sheet

![A count sheet in progress, with the system quantity and the box for the counted quantity](shot:stock-counts-sheet)

1. The location, the count date and how many lines have been counted so far.
2. **Print sheet** prints the list to take to the shelves. While **Block copying** is on (see [Settings: Security](doc:settings-security)), staff without **Copy, print & screenshot** cannot print it: the printed page only says **Printing admin pages is turned off for your account.** **Delete** removes a sheet that is still in progress.
3. **System**: what the system expects. You only see it with the **See expected quantities** permission. Without it the count is **blind**, so that you count what is there and are not led by the expected number.
4. **Counted**: type what you found, in the unit shown beside the box (the unit the item is counted in).
5. **Note**: an explanation for a difference.
6. **Save counts** keeps your work. **Post count** applies it.

Steps:

1. Print the sheet, or take a tablet to the store.
2. Type every quantity in **Counted**. You can save as often as you like with **Save counts** and continue later.
3. Type **0** for an item that is gone. Leave the box **empty** only for an item you did not count.

The difference between empty and zero matters:

- **0** is a count. Posting sets the stock of that item to zero.
- An **empty** box is skipped. Posting leaves that item as it is.

**Variance** and **Value** appear for a line once its count is saved. They need **See expected quantities**, and **Value** also needs **See costs**.

::: if route:admin.inventory.counts.post "Post a count"
## How to post a count

1. Open the sheet and check the lines. Rows with a shortage are shown in amber.
2. Click **Post count** and confirm.

![A posted count, with the variance of each line](shot:stock-counts-posted)

1. **Print sheet**, and **View entry** which opens the stock entry the count made.
2. **Variance**: counted minus system. A minus is a shortage, a plus is a surplus.
3. **Value**: the variance at the item's average cost.

### How the variance is worked out

- Variance = what you counted − what the system holds **at the moment you post**.
- It is not compared with the figure shown when the sheet was made. If stock moved in between, the newer figure is used.
- The value of the variance = variance × the item's average cost.
- A shortage is taken out of stock and a surplus is added, each at the average cost. The average cost itself does not change.
- Empty lines are removed from the sheet and are not adjusted.

For this reason, count when the location is quiet, and post soon after counting. Deliveries or issues entered between counting and posting would show up as false differences.

The count's variances feed the **Wastage & variance** and **Loss watch** reports. A large shortage is flagged there. See [Inventory reports](doc:inventory-reports).

A posted count is locked. It cannot be edited or deleted. If it was wrong, count again and post a new sheet, or ask a super admin to reverse its entry ([Stock entries](doc:stock-entries)).
:::

::: if route:admin.inventory.counts.destroy "Delete a count sheet"
## How to delete a count sheet

Open a sheet that is still **In progress**, click **Delete** and confirm. Nothing in stock changes, because the sheet was never posted. A posted count cannot be deleted.
:::

## Who can do it

Permissions are ticked per person under **System → Staffs**, in the **Inventory** group, row **Counts & bar sheets**.

| Action | Permission on the Staffs form |
|---|---|
| See the list and open a sheet, **Print sheet** | Counts & bar sheets → **View**. While **Block copying** is on, printing also needs **Copy, print & screenshot** (in the **Guests** row) |
| **Start a count** | **New: Stock count** (under Stock entries) and Counts & bar sheets → **Create** |
| Type counts and **Save counts** | Counts & bar sheets → **Edit** |
| **Post count** | **Post counts** |
| **Delete** a sheet in progress | Counts & bar sheets → **Delete** |
| See the **System** column and the variance | **See expected quantities** |
| See the **Value** of a variance | **See costs** (row Stock on hand & entries) and **See expected quantities** |

A common set-up: the person who counts gets **Edit** without **See expected quantities** and without **Post counts**. A supervisor checks the sheet and posts it.

## Problems and fixes

### Why do I see only my own departments?

Your account has **Only their own departments** switched on: in Inventory you see and enter stock only for the departments chosen for you. You can count your own departments only, not the store. To see more, ask a super admin to add the department or to switch it off.

### Why can't I see the System column?

You do not have **See expected quantities**. The sheet tells you it is a blind count. This is on purpose.

### Why is an item not on my sheet?

The sheet only lists active items that have stock recorded in that location or a level or bin set for it, and only those of the category or key items you chose. If you find an item on the shelf that is not on the sheet, give it a level for that location on the item's form ([Items and units](doc:inventory-items)) and start a new sheet, or bring it in with a transfer.

### Why does it say "Nothing has been counted yet."?

Every **Counted** box was empty when you clicked **Post count**. That attempt also takes all the lines off the sheet, so delete it and start a new count.

### Why did an item I did not count keep its old quantity?

Empty lines are skipped. If the item is really gone, type 0.

### Why is the variance different from what I expected when I counted?

The variance is worked out when you post, against the stock at that moment. An issue or delivery entered after you counted changes it. Post counts promptly.

### Why can't I change a posted count?

Posted entries are locked. Do a new count for the same location: it will set the stock to the new figures.

### Why is there no Post count button?

You do not have the **Post counts** permission, or the sheet is already posted.
