---
title: Suppliers
group: Inventory
order: 80
icon: bi-truck
summary: The companies the hotel buys from, the currency each is paid in, and how well each one delivers.
access: route:admin.inventory.suppliers.index
pages: admin.inventory.suppliers.*
---

## What it is for

A supplier is a company or trader the hotel buys stock from. Every purchase order, delivery and return names a supplier. This page keeps their contact details and the currency you pay them in, and shows how much you buy from each and how reliably they deliver.

You find it in the sidebar under **Inventory → Suppliers**.

## The screen at a glance

![The supplier list with its buttons, filters and columns](shot:suppliers-list)

1. **Merge** joins two records of one supplier. **Import** loads suppliers from a file. **Add supplier** opens an empty form. You only see the buttons you have permission for.
2. The filters: **Name, contact or phone**, and **Active** or **Inactive**. Click **Filter**.
3. The columns, explained below.
4. **New PO** starts a purchase order to that supplier. The pencil opens the supplier.

| Column | What it shows |
|---|---|
| **Supplier** | The name and address. |
| **Contact** | The contact person, phone and email. |
| **PAN** | The supplier's tax number. |
| **Items** | How many items have this supplier as their usual supplier. |
| **Open orders** | Purchase orders that are not finished: drafts, and orders still being approved or delivered. |
| **Bought (90 days)** | The value bought in the last 90 days. Needs the **See costs** permission. |
| **Last delivery** | The date of the last goods received in the last 90 days. A dash means none in that time. |

::: if route:admin.inventory.suppliers.create "Add a supplier"
## How to add a supplier

1. Click **Add supplier**.
2. Fill in the form and click **Save supplier**.

| Field | What to enter |
|---|---|
| **Name** | Required. |
| **Contact person**, **Phone**, **Email** | Who you call or write to. |
| **PAN / tax number** | The supplier's tax registration number. The label uses your hotel's tax name. |
| **Address** | Printed on purchase orders. |
| **Buying currency** | The currency you pay this supplier in. |
| **Notes** | Anything useful: delivery days, minimum order. |
| **Active** | Untick to retire the supplier. |

You can also add a supplier while writing a direct purchase: type the new name in the **Supplier** box.

### The buying currency

Purchase orders, deliveries and returns for a supplier are always in the supplier's **Buying currency**. You type the prices as they are on the bill.

Stock is valued in the hotel's own currency. Each delivery is converted at the latest official rate on or before the day the goods arrive. The rates are kept in **Inventory Setup → Currencies** ([Inventory setup](doc:inventory-setup)).
:::

::: if route:admin.inventory.suppliers.edit "Open and edit a supplier"
## How to open and edit a supplier

Click the pencil on the list. The supplier's page holds the form on the left and, on the right, the insight cards you are allowed to see. Change the details and click **Save supplier**.

![A supplier's page with the form and the insight cards](shot:suppliers-form)

1. The supplier's details.
2. **Buying currency**.
3. **Cancel**, **Delete** and **Save supplier**.
4. **Spend**.
5. **Delivery**.
6. **Price changes**.
7. **Recent orders**.

Changing the buying currency affects new orders and drafts. Orders that were already submitted keep the currency they were made in. The prices already typed on a draft are not converted, so check them.
:::

::: if perm:inventory_purchases.supplier_spend "Supplier insight: spend"
## How to read the Spend card

- **This month** and **Last 12 months**: what was bought from the supplier, in the supplier's currency. Returns to the supplier are taken off.
- **Open orders**: how many orders are still open, and the value still to come.
- **Bought per month**: a chart of the last 12 months, in the hotel's currency. **Show as table** gives the same figures as numbers.
:::

::: if perm:inventory_purchases.supplier_delivery "Supplier insight: delivery"
## How to read the Delivery card

The card looks at the supplier's orders of the last 12 months.

- **Lead time**: the average number of days from the order to the first delivery.
- **On time**: the share of orders whose first delivery came by the expected date.
- **Fill rate**: how much of what was ordered arrived, on orders that are partly received, received or closed short.
- **Rejected**: how much of what was delivered was refused at the door.

Fill rate and Rejected add up the quantities of all items in their base units. An item kept in millilitres or grams therefore weighs far more in these two figures than an item kept in pieces. Read them as a rough signal.
:::

::: if perm:inventory_purchases.supplier_prices "Supplier insight: price changes"
## How to read the Price changes card

The card lists the items you buy most from this supplier, up to six. For each it shows the last price paid for one purchase unit, the date, and the change against the price before it. A dash means there is no earlier price to compare with.
:::

::: if perm:inventory_purchases.supplier_orders "Supplier insight: recent orders"
## How to read the Recent orders card

The last five purchase orders to this supplier, with their date, status and total. Click a number to open the order, or **All orders** for the full list.
:::

::: if route:admin.inventory.suppliers.edit & route:admin.inventory.suppliers.destroy "Delete a supplier"
## How to delete a supplier

Open the supplier, click **Delete** and confirm.

- A supplier that was never used is removed for good.
- A supplier with purchase orders or stock entries is **not** deleted. It is made inactive, so that old orders stay complete. You find it with the **Inactive** filter and can tick **Active** to bring it back.
:::

::: if route:admin.inventory.suppliers.merge "Merge suppliers"
## How to merge two records of one supplier

Use this when the same supplier was entered twice. **It cannot be undone.**

Click **Merge** on the list. This window opens:

![The Merge two suppliers window](shot:suppliers-merge)

1. Under **Remove this supplier**, choose the record that should go.
2. Under **Keep this supplier**, choose the one that stays.
3. Click **Merge** and confirm.

What happens:

- All purchase orders, stock entries (posted ones too) and items of the first move to the second, and so do the machines and parts [Engineering](doc:engineering) bought from it.
- A contact person, phone, email, tax number, address or notes that the kept one is missing are copied over. Its name and buying currency do not change.
- The removed record no longer shows in lists or pickers. If either of the two was active, the kept one is active.
- A file import or a new name typed in a supplier box that uses the old name finds the kept supplier.
- If the two are paid in different currencies and the one being removed still has a draft or open order, or an unposted entry, the merge is refused and the number is named. Finish or delete it first.
:::

::: if route:admin.inventory.suppliers.import "Import suppliers from a file"
## How to import suppliers from a CSV file

1. Click **Import** on the list.
2. Download the template and fill it in.
3. Choose your file and start the import.

The columns: name, contact_person, phone, email, tax_number, currency, address and notes. A supplier whose name already exists is skipped, not changed.
:::

## Who can do it

Permissions are ticked per person under **System → Staffs**, in the **Inventory** group, row **Purchase orders & suppliers**.

| Action | Permission on the Staffs form |
|---|---|
| See the supplier list | Purchase orders & suppliers → **View** |
| **Add supplier**, **Import** | Purchase orders & suppliers → **Create** |
| Open a supplier and **Save supplier** | Purchase orders & suppliers → **Edit** |
| **Delete** | Purchase orders & suppliers → **Edit** and **Delete** |
| **Merge** | **Merge suppliers** |
| **New PO** | **New: Purchase order** (under Stock entries) and Purchase orders & suppliers → **Create** |
| The **Spend** card and chart | **Supplier insight: spend** |
| The **Delivery** card | **Supplier insight: delivery** |
| The **Price changes** card | **Supplier insight: price changes** |
| The **Recent orders** card | **Supplier insight: recent orders** |
| **Bought (90 days)** in the list | **See costs** (row Stock on hand & entries) |

The four cards are on the supplier's page, so they also need **Edit**.

## Problems and fixes

### Why did Delete only make the supplier inactive?

The supplier has purchase orders or stock entries. Its record is kept so that history stays complete.

### Why can't I pick a supplier on a purchase order?

It is inactive. Filter the list on **Inactive**, open the supplier, tick **Active** and click **Save supplier**.

### Why can't I see the cards on the right?

Each card has its own permission. Someone who may edit suppliers does not automatically see what the hotel spends.

### Why is the supplier's page the only place to see these figures?

There is no separate view page for a supplier. The pencil opens the form and the cards together, so opening a supplier needs the **Edit** permission.

### Why are the prices on an order in another currency?

Orders follow the supplier's **Buying currency**. The order page shows roughly what the total is in the hotel currency.

### Why is posting a delivery refused because of an exchange rate?

No official rate exists for that currency on or before the delivery date. Add it in **Inventory Setup → Currencies**.
