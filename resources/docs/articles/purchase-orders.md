---
title: Purchase orders
group: Inventory
order: 20
icon: bi-cart3
summary: Order from a supplier, get the order approved, receive the goods into stock, and close what will not arrive.
access: route:admin.inventory.purchase-orders.index
pages: admin.inventory.purchase-orders.*
---

## What it is for

A purchase order (PO) is what the hotel asks a supplier to deliver. The order itself never changes stock. Stock only goes up when you **receive goods** against the order.

The life of an order:

1. **Draft**: being written. Nothing is binding yet.
2. **Awaiting approval**: the total is above the approval limit, so a manager has to approve it.
3. **Awaiting supplier**: approved. The supplier can deliver.
4. **Partially received**: part of the goods arrived.
5. **Received**: everything arrived. The order closes itself.

Two more endings: **Closed short** (the rest will not come) and **Cancelled** (nothing was received and the order is dropped).

You find it in the sidebar under **Inventory → Purchase Orders**. The number beside the menu entry counts the orders waiting for your approval.

## The screen at a glance

![The purchase order list with its buttons, cards, tabs, filters and rows](shot:purchase-orders-list)

1. **Reorder list** opens the [Reorder list](doc:reorder-list). **New purchase order** starts an empty order.
2. The cards: **Awaiting approval** (number of orders), **Awaiting supplier** (the order totals still expected, added up without converting other currencies; without **See costs** it shows the number of orders), **Overdue deliveries** (orders past their expected date) and **Received this month**.
3. The tabs: **Open**, **Awaiting approval**, **Awaiting supplier**, **Partially received**, **Received**, **Closed / cancelled** and **All**, each with its count.
4. The filters: **PO number** and the supplier. Click **Filter**.
5. One row per order: number and who made it, **Supplier**, **Deliver to**, **Ordered**, **Expected** (red with **overdue** when late), **Items**, **Total** (with **See costs**), **Received** (how much has arrived, as a bar) and **Status**. Click the number to open the order.

A total in another currency than the hotel's is shown with its currency code.

::: if route:admin.inventory.purchase-orders.create "Write a purchase order"
## How to write a purchase order

1. Click **New purchase order**. You can also start from **New entry → Purchase order**, from **New PO** on a supplier, from **Order** on an item, or from the [Reorder list](doc:reorder-list).
2. Fill in the top part and add the items.
3. Click **Save draft** to keep it for later, or **Save & submit** to send it on.

![The purchase order form with its header, item lines, totals and buttons](shot:purchase-orders-form)

1. The header:
   - **Supplier** (required). Prices are always in the supplier's own currency. The line under the box tells you which.
   - **Deliver to** (required): the location that receives the goods.
   - **Prices**: **Before VAT** (tax is added on top) or **Include VAT** (tax is part of the price). VAT stands for your tax's name. The default comes from **Inventory Setup → Rules**.
   - **Order date** (required).
   - **Expected delivery**: cannot be before the order date. It is pre-filled two days ahead.
   - **Notes for the supplier**: printed on the order.
2. One line per item:
   - **For department**: who the goods are for. Choose it first: the item box then offers only the items that department uses (see [Items](doc:inventory-items)). When the goods arrive they go into the delivery location and are handed straight on to that department. **Store** keeps them in the delivery location and offers every item. A new line starts with the department of the line above. The same item can be on two lines for two departments. If your account is limited to your own departments there is no **Store** choice: pick one of yours (it is filled in when you have only one).
   - **Item**: type part of the name or SKU.
   - **Quantity** and **Unit**: order in the unit the item is bought in (a case, a sack), the unit it is counted in, or the base unit. The small grey line shows what it comes to in the base unit.
   - **Price per unit** (required), **Discount %** (0 to 100) and **Tax** (the rates set in **Inventory Setup → Rules**).
   - **Line total**. The cross at the end removes the line.
   - Under an item that keeps a warranty record: **Machine details: optional here, also at approval or after delivery.** with **Make**, **Model** and **Warranty (months)**.
3. **Add item** adds a line.
4. **Subtotal**, **Discount**, **Tax** and **Total**.
5. **Cancel**, **Save draft** and **Save & submit**.

### How a line is calculated

- After discount = quantity × price × (1 − discount %).
- With prices **Before** tax: tax = that amount × the tax rate, added on top.
- With prices that **Include** tax: the amount already holds the tax. The tax part is taken out of it.
- **Total** is always what the hotel pays the supplier.

### What happens when you submit

You submit with **Save & submit** on the form, or later with **Submit order** on a saved draft. An order needs at least one item. The total is converted to the hotel currency at the official rate of the order date.

- At or below the approval limit: the order is approved at once and becomes **Awaiting supplier**.
- Above the limit: it becomes **Awaiting approval** and waits for someone with the **Approve purchase orders** permission.

The limit is set in **Inventory Setup → Rules** ("Purchase orders above this total need approval"). It is shown under the page title.
:::

## How to read an order

Click an order's number in the list.

![An order that was partly delivered, with its timeline, items, deliveries and details](shot:purchase-orders-order)

1. The buttons you may use at this stage of the order.
2. The timeline: created, ordered or approved, sent to the supplier, each delivery, and what is still to come.
3. **Items**: for every line **Ordered**, **Received**, **Rejected**, **Pending**, **Price**, **Disc.**, **Tax** and **Line total** (the last four with **See costs**). A line is marked **Complete** or **Part**.
4. **Goods received**: one row per delivery, with a link to its stock entry.
5. The details: supplier, delivery location, who created and approved it, when it was submitted, how much has been received, and the notes.

Pending = ordered − received − rejected. Rejected goods count as dealt with on the order, but they never enter stock.

For an order in another currency a line under the total says roughly what it is worth in the hotel currency. Stock is valued at the rate of the day the goods arrive, not of the order date.

### Machine details

An item with **Keep a warranty record for each piece** (see [Items](doc:inventory-items)) has an extra row under it for [Engineering](doc:engineering).

::: if perm:inventory_purchases.edit | route:admin.inventory.purchase-orders.approve "Fill in machine details on an order"
![The machine details row under an item on a purchase order](shot:engineering-order-details)

1. Type **Make**, **Model** and **Warranty (months)**, then press **Save details**. You read **Machine details saved.**

You can do this while the order is open: a draft, waiting for approval, or waiting for goods. It is optional. Anything left out is asked for after delivery, under **Engineering → Needs details**.
:::

Without the right to fill them in you only read them: **Machine details: make, model, warranty**.

::: if route:admin.inventory.purchase-orders.approve "Approve or send back an order"
## How to approve an order or send it back

Orders above the limit wait under the **Awaiting approval** tab.

1. Open the order and check it.
2. Click **Approve** and confirm. The order becomes **Awaiting supplier**.
3. If something is wrong, click **Send back**, write **What needs to change?** (required) and confirm. The order goes back to **Draft** with your remark in a red **Sent back** box, so the writer can correct it and submit again.
:::

::: if route:admin.inventory.purchase-orders.send "Mark as sent, edit, cancel or close an order"
## How to mark an order as sent

Open an order that is **Awaiting supplier** and click **Mark as sent**. This only records the date you passed the order to the supplier. The system does not email anything to the supplier. Use **Print** to get a copy to send.

## How to change an order

Click **Edit** on the order. You can edit an order that is a **Draft**, **Awaiting approval**, or **Awaiting supplier** with nothing received yet.

Saving a change to an order that was already submitted puts it back to **Draft** and removes its approval. Submit it again.

## How to cancel an order

Open the order and click **Cancel order**. This works only while nothing has been received. A cancelled order stays in the list under **Closed / cancelled**. It cannot be reopened: write a new order.

## How to close an order short

When the supplier will not deliver the rest:

1. Open the order and click **Close short**.
2. Answer **Why won't the rest arrive?** (required) and confirm.

The pending quantities are dropped. What was received stays in stock. The order becomes **Closed short** and cannot be reopened.
:::

::: if route:admin.inventory.purchase-orders.destroy "Delete a draft order"
## How to delete an order

Only a **Draft** can be deleted: open it and click **Delete draft**. Any other order has to be cancelled or closed short, so that its record is kept.
:::

::: if route:admin.inventory.purchase-orders.receive "Receive goods"
## How to receive goods

1. Open the order and click **Receive goods**. The button is there while the order is **Awaiting supplier** or **Partially received**.
2. Fill in what arrived.
3. Click **Receive & post** and confirm. Stock is added at once.

![The Receive goods form with the delivery details and one line per item still pending](shot:purchase-orders-receive)

1. The delivery: **Received on** (required, not in the future), **Supplier bill / challan no.**, **Bill amount** and **Notes**. Under **Supplier bill / receipts** you can attach up to 10 photos or PDFs of the bill at a time, 10 MB each.
2. **Everything arrived** fills every line with its pending quantity.
3. **Pending**: what is still expected on this line.
4. **Arrived**: everything the supplier delivered for this line, **including** anything you refuse. Pick the unit beside it.
5. **Rejected**: the part you refuse (broken, spoiled). It can be counted in another unit, for example 3 bottles out of 2 cases.
6. **Reject reason**: required when something is rejected.
7. **Into stock**: arrived minus rejected. This is what will be added.
8. **Cost per arrived unit**: pre-filled with the ordered price after discount. Change it if the bill shows another price. A warning shows the PO price when yours differs by more than the percentage set in **Inventory Setup → Rules**. You only see this column with the **See costs** permission. Without it the goods are received at the ordered price.
9. **Nothing else is coming — close the order short**: tick it to drop whatever is still pending after this delivery.
10. **Receive & post**.

An **Expiry** date can be noted per line.

What happens when you post:

- A **Goods received** entry (number starting with GRN) is made and posted. You find it under [Stock entries](doc:stock-entries).
- Stock goes up in the delivery location, and the item's average cost is updated ([Stock on hand](doc:stock-on-hand) explains how).
- Lines with a **For department** are handed on at once: an issue to that department is made and posted automatically.
- The order becomes **Partially received**, or **Received** when nothing is pending any more.

A posted delivery is locked. It cannot be edited or deleted. If it was wrong, a super admin can reverse the goods received entry (see [Stock entries](doc:stock-entries)), which puts the order back to waiting for those goods (an order closed short stays closed). To send goods back after accepting them, use **New entry → Return to supplier**.
:::

## How to print an order

Open the order and click **Print**. A clean copy of the order opens for printing or saving as a PDF.

## Who can do it

Permissions are ticked per person under **System → Staffs**, in the **Inventory** group, row **Purchase orders & suppliers**.

| Action | Permission on the Staffs form |
|---|---|
| See the list, open and **Print** an order | Purchase orders & suppliers → **View** |
| **New purchase order** | **New: Purchase order** (under Stock entries) and Purchase orders & suppliers → **Create** |
| **Edit**, **Submit order**, **Mark as sent**, **Cancel order**, **Close short** | Purchase orders & suppliers → **Edit** |
| **Save & submit** on a new order | The same two as **New purchase order** |
| **Delete draft** | Purchase orders & suppliers → **Delete** |
| **Approve**, **Send back** | **Approve purchase orders** |
| **Receive goods** | **Receive goods** |
| See and change **Cost per arrived unit** and **Bill amount** | **See costs** (row Stock on hand & entries) |

## Problems and fixes

### Why do I see only my own departments?

Your account has **Only their own departments** switched on: in Inventory you see and enter stock only for the departments chosen for you. On an order that also has another department's items you see only your own lines and total: you can receive your lines, but not change, approve, print or cancel the order. To see more, ask a super admin to add the department or to switch it off.

### Why does the item box find nothing?

The line has a **For department** and no item ticked for that department matches. Tick the department on the item ([Items](doc:inventory-items)), or choose **Store** on the line to see every item.

### Why did my order go to Awaiting approval?

Its total, converted to the hotel currency, is above the approval limit in **Inventory Setup → Rules**. Someone with **Approve purchase orders** has to approve it.

### Why did my order go back to Draft?

Someone edited and saved it after it was submitted, which removes its approval, or an approver clicked **Send back** while it was awaiting approval. The approver's remark is in the red **Sent back** box. Correct the order and submit it again.

### Why can't I cancel an order?

Goods were already received on it. Use **Close short** instead: what arrived stays in stock and the rest is dropped.

### Why can't I delete an order?

Only drafts can be deleted. Cancel the order instead.

### Why does the form say "only … is still pending on this order"?

You typed more in **Arrived** than is still expected. Check the unit beside the quantity. If the supplier really delivered more than ordered, receive the pending quantity here and record the extra as a direct purchase.

### Why does it say that rejected can't be more than what arrived?

**Arrived** must hold everything delivered, including what you refuse. Type the full delivery in **Arrived** and the refused part in **Rejected**.

### Why is posting refused because of an exchange rate?

The supplier is paid in another currency and there is no official rate on or before the delivery date. Ask someone who manages **Inventory Setup → Currencies** to sync or type the rate, then post again.

### Why is there no Receive goods button?

The order is still a draft or waiting for approval, it is already complete, closed or cancelled, or you do not have the **Receive goods** permission.

### Why is the stock cost different from the price on the order?

Stock is valued after discount and normally without tax, at the cost typed on the delivery, converted at the rate of the day the goods arrived.
