---
title: Stock entries
group: Inventory
order: 40
icon: bi-journal-text
summary: Every entry that moves stock, what each kind under "New entry" does, how drafts, posting and approval work, and what can no longer be undone.
access: route:admin.inventory.entries.index
pages: admin.inventory.entries.*, admin.inventory.purchases.*, admin.inventory.issues.*, admin.inventory.wastage.*, admin.inventory.opening.*
---

## What it is for

Stock never changes by itself. Every change is written down as a **stock entry**: goods received, an issue to the kitchen, a transfer, wastage, a count, a bar sheet. The Stock entries page is the list of all of them, the hotel's stock journal.

You find it in the sidebar under **Inventory → Stock Entries**.

Three rules to remember:

- A **draft** changes nothing. Stock moves only when an entry is **posted**.
- A **posted** entry is locked. It cannot be edited or deleted.
- The only way to undo a posted entry is to **reverse** it, which only a super admin can do.

## The screen at a glance

![The list of stock entries with the New entry button, status tabs, filters and rows](shot:stock-entries-list)

1. **New entry** opens the list of entries you may make.
2. The tabs: **All**, **Drafts**, **Awaiting approval**, **Posted** and **Reversed**, each with its count.
3. The filters: **Entry or bill number**, the type, the location and a date range. Click **Filter**. **Clear** removes them.
4. The columns: **Entry** (its number, and the bill number when there is one), **Date**, **Type**, **Where**, **Supplier / reason**, **Lines**, **Value**, **Status** and **By**.
5. One row per entry, newest first, 30 per page. Click the number to open the entry.

In **Where**, an arrow shows the direction: "→ Main Store" means stock came into the main store, "Main Store → Kitchen" means it moved from one to the other.

The **Value** column needs the **See costs** permission. What it means depends on the kind of entry:

- goods received and opening stock: the value that came in,
- issues and transfers: the value that was moved,
- stock counts and bar sheets: the value of the difference found (a minus means stock was missing),
- wastage, complimentary and returns to a supplier: the value that left stock,
- reversals: the value of the entry that was undone, with the opposite sign.

### The entry numbers

Every entry gets a number by itself: a prefix, the year and a running number.

| Prefix | Kind of entry |
|---|---|
| GRN | Goods received (from a purchase order or a direct purchase) |
| RTN | Return to supplier |
| ISS | Issue to a department |
| TRF | Transfer between locations |
| WST | Wastage |
| CMP | Complimentary / staff meal |
| CNT | Stock count |
| BAR | Bar closing sheet |
| OPN | Opening stock |
| FIT | Fitted in a room: a piece put into use by [Engineering](doc:engineering). It is made by itself, never typed in |
| REV | Reversal of another entry |

### The statuses

- **Draft**: saved, not yet posted. It can be edited or deleted.
- **Awaiting approval**: wastage or complimentary above the approval limit. Nothing has moved yet.
- **Posted**: stock has moved. Locked.
- **Reversed**: a posted entry that was undone by a reversal.

## What each "New entry" does

![The New entry menu with its ten kinds of entry](shot:stock-entries-new-entry)

1. **Issue to a department**: stock handed from the store to a department such as the kitchen or the bar. It leaves one location and arrives in the other at the same cost.
2. **Transfer between locations**: stock moved between any two locations. It works like an issue.
3. **Wastage**: stock thrown away because it was spoiled, broken or expired. It leaves stock and is counted as a loss.
4. **Complimentary / staff meal**: stock given away or used without a sale: staff meals, a free drink for a guest, owner use, what the kitchen cooked with.
5. **Purchase order**: an order to a supplier. It does not move stock. See [Purchase orders](doc:purchase-orders).
6. **Direct purchase (no PO)**: goods bought without an order, such as a cash buy at the market. Stock comes in at the price you type.
7. **Return to supplier**: goods sent back to the supplier. Stock goes out.
8. **Stock count**: a count sheet for one location. Posting it sets the stock to what was counted. See [Stock counts](doc:stock-counts).
9. **Bar closing sheet**: opens today's sheet for the bar. See [Bar closing sheet](doc:bar-sheet).
10. **Opening stock**: what was already on the shelves when the hotel started using inventory.

The menu shows only the kinds you are allowed to make. The same gold button is on [Stock on hand](doc:stock-on-hand).

## Stock in Engineering

An item with **Keep a warranty record for each piece** (see [Items](doc:inventory-items)) gets one record per unit when it comes into an Engineering location, by delivery, direct purchase, opening stock, issue or transfer. Taking units out again, with an issue, a transfer, a return or a wastage entry, removes the newest unused records. A stock count or a bar sheet leaves them as they are.

After you post an issue or a transfer into Engineering you read, for example, **ISS-2026-0012 posted. 2 pieces need details before they can be put into use.** If you may fill them in, the **Needs details** page of Engineering opens.

Putting a piece into use takes one unit out of stock with a **Fitted in a room** entry.

## The entry form

Issues, transfers, wastage, complimentary, direct purchases, returns and opening stock all use the same form. On a new entry, tabs at the top let you switch between the two kinds of a pair (issue or transfer, wastage or complimentary, direct purchase or return).

::: if perm:inventory_entries.new_issue | perm:inventory_entries.new_transfer "Issue to a department and Transfer between locations"
## How to issue or transfer stock

1. Click **New entry → Issue to a department** (or **Transfer between locations**).
2. Fill in the form.
3. Click **Save draft**, or **Save & post** to move the stock at once.

![The entry form for an issue from the main store to the kitchen](shot:stock-entries-form)

1. The header:
   - **Date** (required, not in the future).
   - **From**: where the stock leaves. The main store is suggested. The form shows the stock available in this location. If you change it, do so before typing the lines: the form reloads.
   - **To**: where it goes. It cannot be the same as **From**.
   - **Notes**.
2. One line per item: **Item** (type part of the name or SKU), **Quantity** (above zero), **Unit** (the base unit, the unit it is counted in or the unit it is bought in) and a **Note**. The small line under the quantity shows what it comes to in the base unit. A warning appears when you ask for more than the location holds. The cross removes the line.
3. **Add item** adds a line.
4. **Estimated value at cost**: quantity × average cost. Shown with the **See costs** permission.
5. **Delete draft** (on a saved draft), **Save draft** and **Save & post**.

An issue or transfer does not change what the stock is worth: the same value leaves one location and arrives in the other. In the reports, stock that arrives in the kitchen, the banquet or housekeeping counts as used.

**Save & post** needs the **Post issues** permission. Without it you can only save a draft, and someone with that permission posts it.
:::

::: if perm:inventory_entries.new_wastage | perm:inventory_entries.new_complimentary "Wastage and Complimentary / staff meal"
## How to record wastage or complimentary stock

1. Click **New entry → Wastage** (or **Complimentary / staff meal**).
2. Fill in **Date**, **Location** (where the stock is taken from) and **Notes**.
3. Choose a reason. **Reason for every line** sets one reason for the whole entry. Leave it on **Per line** to choose a reason on each line. Every line needs a reason, one way or the other.
4. Add the items with **Quantity** and **Unit**.
5. Click **Save draft** or **Save & post**.

The reasons for wastage are Expired, Spoiled, Damaged, Broken, Spilled, Returned by guest, Remade and Other. For complimentary they are Staff meal, Complimentary (guest), Owner use, Promotion, Kitchen use (cooking) and Other.

The stock leaves the location at its average cost.

### The approval limit

When you post, the value of the entry (quantity × average cost) is compared with the wastage limit in **Inventory Setup → Rules** ("Wastage entries above this value need approval"). On the Wastage form it is shown under the page title.

- At or below the limit: the entry is posted.
- Above the limit, and you do not have the **Approve wastage** permission: the entry becomes **Awaiting approval**. Nothing moves and the entry can no longer be edited. It appears under the **Awaiting approval** tab.

**Save & post** needs the **Post wastage** permission.
:::

::: if route:admin.inventory.wastage.approve "Approve wastage above the limit"
## How to approve wastage

1. Open the **Awaiting approval** tab and click the entry.
2. Check the items, quantities and reason.
3. Click **Approve & post** and confirm. The stock leaves at once.

A waiting entry cannot be edited, deleted or sent back. If it is wrong, do not approve it: it moves no stock while it waits. Enter the right one as a new entry.
:::

::: if perm:inventory_entries.new_direct | perm:inventory_entries.new_return "Direct purchase (no PO) and Return to supplier"
## How to record a direct purchase

Use this for goods bought without a purchase order. When you can, use a purchase order.

1. Click **New entry → Direct purchase (no PO)**.
2. Fill in **Date**, **Into** (the location that receives the goods; the main store is suggested) and **Supplier** (required). If the supplier is new and you may add suppliers, type the name to add it. Prices are in the supplier's currency.
3. Optional: **Bill number**, **Bill amount** (shown with **See costs**), **Notes**, and photos or PDFs of the bill under **Supplier bill / receipts** (up to 10 files at a time, 10 MB each).
4. Add the items: **Item**, **For department**, **Quantity**, **Unit**, **Price per unit**, an **Expiry** date if you want, and a **Note**.
5. Click **Save draft** or **Save & post**.

**For department**: leave it on **Store** to keep the goods in the receiving location. If you pick a department, the goods are received and then handed on at once: an issue to that department is made and posted automatically. If your account is limited to your own departments there is no **Store** choice: pick one of yours (it is filled in when you have only one).

Posting adds the stock and updates the item's average cost and last price. See [Stock on hand](doc:stock-on-hand) for the calculation. A price in another currency is converted at the latest official rate on or before the entry's date. If there is no such rate, posting is refused until one is added in **Inventory Setup → Currencies**.

## How to return goods to a supplier

1. Click **New entry → Return to supplier**.
2. Fill in **Date**, **From** (where the goods leave), **Supplier** (required) and, if you have one, the **Debit note number**.
3. Add the items and quantities. A price is optional; the price box shows with the **See costs** permission.
4. Click **Save draft** or **Save & post**.

The goods leave stock. The supplier's spend figures are reduced by the return.

**Save & post** on a direct purchase or a return needs the **Receive goods** permission.
:::

::: if perm:inventory_entries.new_opening "Opening stock"
## How to enter opening stock

Opening stock is for the day you start: what is already on the shelves, and what it cost.

1. Click **New entry → Opening stock**, or **Enter opening stock** on [Inventory setup](doc:inventory-setup).
2. Choose the **Date** and **Into**, the location you are entering.
3. Add every item with its **Quantity**, **Unit** and **Price per unit**. The price becomes the item's starting cost.
4. Click **Save draft** while you are still counting, then **Save & post** when it is complete.

Make one entry per location. Do not use opening stock later to correct quantities: use a [stock count](doc:stock-counts) for that.
:::

## How to work with drafts

- **Save draft** keeps the entry without moving stock. You find it under the **Drafts** tab.
- Open a draft and click **Edit** to change it. Only drafts can be edited.
- **Post** on the entry page, or **Save & post** on the form, moves the stock. You are asked to confirm, because a posted entry cannot be edited.
- **Delete draft** on the form removes a draft for good. Only drafts can be deleted.

If you do not have the right to post, the form tells you: "You can save a draft; someone with posting rights posts it."

## How to read an entry

Click an entry's number in the list.

![A posted goods received entry with its items, stock movements, details and bill](shot:stock-entries-entry)

1. The buttons for this entry. Depending on its status and your rights: **Edit** (or **Open sheet** for a count or bar sheet), **Post**, **Approve & post** or **Reverse**.
2. A notice when the entry is linked to another one: it reverses an entry, was reversed, was made automatically, handed goods to a department, or is waiting for approval.
3. **Items**: what was entered. With **See costs** you also see **Unit cost**, **Amount** and the **Entry value**.
4. **Stock movements**: what the entry really did when it was posted. One line per item and location with the **Kind** of movement, **Qty**, **Value** and the **Balance after**. A draft has no movements.
5. The details: type, date, locations, supplier, purchase order, bill, who created and posted it, and the notes.
6. **Bill and receipts**, on goods received and returns.

::: if route:admin.inventory.purchases.attachments.store "Attach a bill to an entry"
## How to attach a bill afterwards

On a goods received or return entry, the **Bill and receipts** card lets you add the supplier's bill even after posting.

1. Under **Add files**, choose photos (JPG, PNG, WebP, HEIC) or PDFs, up to 10 MB each. You can attach up to 10 files at a time.
2. Click **Attach**.

Click a file to open it. The files are stored privately, and a link works for 5 minutes. Removing a file needs the Delete permission for purchase orders & suppliers.
:::

::: if super "Reverse a posted entry"
## How to reverse a posted entry

Reversing is the only way to undo a posted entry. Only a super admin can do it.

1. Open the posted entry and click **Reverse**.
2. Answer **Why?** (required) and click **Reverse entry**.

What happens:

- A new entry with a REV number is made and posted. It undoes every movement of the original at the original cost.
- The original is marked **Reversed**. Both stay in the list for the record.
- Reversing goods received that were handed on to a department also reverses those automatic issues first.
- Reversing goods received from a purchase order puts the order back to waiting for those goods. An order that was closed short stays closed.

What you cannot do:

- A reversal cannot be reversed. Enter the original again if you reversed by mistake.
- An issue that was made automatically on receipt cannot be reversed by itself. Reverse the goods received entry, or move the stock back with a new issue.
- A reversal can be refused when the stock is no longer there. For example, goods received cannot be reversed if they were already issued or used and the location would go below zero.
- A **Fitted in a room** entry cannot be reversed. To take back a fitting recorded by mistake, use **Undo fitting** in [Engineering](doc:engineering).
- Goods whose piece is already in use cannot be reversed. The message names the piece and where it is.
:::

## What cannot be undone

| What you did | Can it be undone? |
|---|---|
| Saved a draft | Yes: edit or delete it. |
| Deleted a draft | No. Enter it again. |
| Posted an entry | Not by you. A super admin can reverse it. |
| Sent wastage for approval | No. It cannot be edited or deleted. It waits until it is approved, and moves nothing until then. |
| Reversed an entry | No. A reversal cannot be reversed. |

## Who can do it

Permissions are ticked per person under **System → Staffs**, in the **Inventory** group. Making a kind of entry needs two ticks: the **New: …** tick under **Stock entries**, and the matching permission in its own row.

| Action | Permission on the Staffs form |
|---|---|
| See the list and open entries | Stock entries → **View** |
| **Issue to a department** | **New: Issue to a department** and Issues & transfers → **Create** |
| **Transfer between locations** | **New: Transfer between locations** and Issues & transfers → **Create** |
| Post an issue or transfer | **Post issues** |
| **Wastage** | **New: Wastage** and Wastage & complimentary → **Create** |
| **Complimentary / staff meal** | **New: Complimentary / staff meal** and Wastage & complimentary → **Create** |
| Post wastage or complimentary up to the limit | **Post wastage** |
| **Approve & post** above the limit | **Approve wastage** |
| **Purchase order** | **New: Purchase order** and Purchase orders & suppliers → **Create** |
| **Direct purchase (no PO)** | **New: Direct purchase (no PO)** and **Direct purchase** |
| **Return to supplier** | **New: Return to supplier** and **Direct purchase** |
| Post a direct purchase or a return, attach a bill | **Receive goods** |
| **Stock count** | **New: Stock count** and Counts & bar sheets → **Create** |
| **Bar closing sheet** | **New: Bar closing sheet** and Counts & bar sheets → **Edit** |
| **Opening stock**, and posting it | **New: Opening stock** and Inventory setup → **Edit** |
| Edit a draft | **Edit** in the row of that kind of entry |
| Delete a draft | **Delete** in the row of that kind of entry (opening stock: Inventory setup → **Edit**) |
| See values and costs | **See costs** (row Stock on hand & entries) |
| Post although a location does not have enough stock | **Post below zero** |
| **Reverse** | Super admin only |

## Problems and fixes

### Why do I see only my own departments?

Your account has **Only their own departments** switched on: in Inventory you see and enter stock only for the departments chosen for you. On an issue or a transfer, at least one end must be one of yours. On an entry that also has another department's items you see only your own lines, and cannot change or reverse it or see its bills. To see more, ask a super admin to add the department or to switch it off.

### Why is posting refused with "… available, … requested"?

The location in **From** does not hold enough of that item. Check that you chose the right location and unit. If the stock is really there, the system figure is wrong: receive the goods that were not yet entered, or correct the figure with a [stock count](doc:stock-counts).

Two exceptions: a location marked **May go below zero** in [Inventory setup](doc:inventory-setup), and a staff member with the **Post below zero** permission. A super admin account does not have it, because no ticks are kept on a super admin.

### Why can't I edit an entry?

It is posted, or waiting for approval. A posted entry is locked: ask a super admin to reverse it and enter it again correctly. An entry waiting for approval cannot be changed either: leave it unapproved (it moves no stock) and enter the right one.

### Why is there no Save & post button?

You may save drafts but not post this kind of entry. Someone with the posting permission opens your draft and posts it.

### Why did my wastage go to Awaiting approval?

Its value is above the wastage limit in **Inventory Setup → Rules** and you do not have **Approve wastage**. Ask an approver to open it and click **Approve & post**.

### Why is posting refused because of an exchange rate?

The supplier is paid in another currency and no official rate exists on or before the entry's date. Add a rate in **Inventory Setup → Currencies** and post again.

### Why is an entry kind missing from New entry?

Its **New: …** tick or the permission that goes with it is not ticked for you. Ask whoever manages **System → Staffs**.

### Why is there an issue I did not make?

It was made automatically when goods bought **For department** were received. The notice at the top of the issue names the goods received entry it belongs to.

### Why does it say an entry "was made automatically" when I try to reverse it?

An automatic hand-over cannot be reversed alone. Reverse the goods received entry it came from, or move the stock back with a new issue.
