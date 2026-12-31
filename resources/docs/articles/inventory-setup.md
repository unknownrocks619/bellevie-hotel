---
title: Inventory setup
group: Inventory
order: 100
icon: bi-sliders
summary: Where stock is kept, how items are grouped, the approval limits and tax rules, monthly outlet sales and exchange rates.
access: route:admin.inventory.setup.index
pages: admin.inventory.setup.*
---

## What it is for

Inventory setup holds the ground rules of the stock system: the locations stock can be in, the categories of items, the limits above which an order or wastage needs approval, the tax treatment of purchases, the monthly sales used for cost percentages, and the exchange rates.

You find it in the sidebar under **Inventory → Inventory Setup**.

It has five tabs: **Locations**, **Categories**, **Rules**, **Outlet sales** and **Currencies**. Changes here affect everyone who works with stock, so few people should be allowed to edit it.

## The screen at a glance

![Inventory setup on the Locations tab](shot:inventory-setup-locations)

1. **Enter opening stock** opens the opening stock form. See [Stock entries](doc:stock-entries).
2. The five tabs.
3. The columns of the tab.
4. One row per location, each with its own **Save** button.
5. The empty last row, to add a new location with **Add**.

::: if route:admin.inventory.setup.locations.store "Add and change locations"
## How to manage locations

A location is a place where stock is kept or used: a store room, the kitchen, a bar.

To add one, fill in the last row and click **Add**. To change one, edit its row and click **Save** on that row. Each row is saved on its own.

| Column | Meaning |
|---|---|
| **Name** | The name shown everywhere. No two locations can share one. |
| **Type** | **Store**, **Kitchen**, **Bar**, **Banquet**, **Minibar**, **Housekeeping** or **Engineering**. See below. |
| **Order** | The position in lists and in the columns of Stock on hand. |
| **Main store** | The store that receives deliveries and feeds the others. Only one location can be the main store. |
| **May go below zero** | Lets entries be posted from this location even when the system shows too little stock. |
| **Active** | Untick to retire a location. |
| **Items** | How many items have ever had stock there, including those now at zero. |

A location cannot be deleted. Untick **Active** to retire it.

### What the type does

- **Bar**, **Minibar** and **Banquet** get a [bar closing sheet](doc:bar-sheet).
- For **Kitchen**, **Banquet** and **Housekeeping**, the usage reports (**Usage forecast**, **Loss watch**, **Departments**, and **Consumption & cost %** with that location picked) count stock as used as soon as it arrives there, because these places do not keep counted stock. The whole-hotel consumption table does not.
- **Store** is a normal stock room.
- **Engineering** is the stock room of [Engineering](doc:engineering). Items with a warranty record get one record per unit there, and only pieces in such a location can be put into use.

### What the main store does

The main store is the heart of ordering:

- The **Low** and **Out** statuses on [Stock on hand](doc:stock-on-hand) look only at the main store.
- The [Reorder list](doc:reorder-list) looks only at the main store, and its orders are delivered there.
- New issues and direct purchases suggest it as the location.

### May go below zero

Normally an entry is refused when a location does not hold enough stock. That protects the figures. Tick **May go below zero** only for a place where stock is often used before the paperwork is typed, such as a banquet kitchen. The stock there can then show a minus until the missing entry is made.
:::

::: if route:admin.inventory.setup.categories.store "Add and change categories"
## How to manage categories

Categories group items: Dry goods, Dairy, Liquor, Housekeeping and so on. The **Categories** tab works like the Locations tab: fill in the last row and click **Add**, or change a row and click **Save**.

| Column | Meaning |
|---|---|
| **Name** | No two categories can share one. |
| **Report group** | What the category counts as in the reports. |
| **Order** | The position in lists. |
| **Active** | Untick to retire a category. |
| **Items** | How many items are in it. |

The **Report group** matters most. It decides whether the items of a category count as food cost or as beverage (bar) cost in the [Inventory reports](doc:inventory-reports), and whether they appear on the bar closing sheet (liquor and beverage groups only).

A category cannot be deleted. Untick **Active** to retire it.
:::

::: if route:admin.inventory.setup.rules.update "Change the rules"
## How to change the rules

Open the **Rules** tab, change what you need and click **Save rules**.

![The Rules tab with the limits, the tax choices and the tax rates](shot:inventory-setup-rules)

1. The limits. See the table below.
2. **Prices on purchase orders**: whether the prices typed on a new order are **Before** tax or **Include** tax. It is only the default for new orders. Each order can still be switched, and existing orders keep their setting.
3. Whether the tax paid on purchases is **Claimed back** or **Not claimed back**. This decides what stock is valued at.
4. The tax rates you can choose from on a purchase order line. Type a percentage and click **Add rate**. Click the cross on a rate to remove it.
5. **Save rules**.

The headings in this part use your hotel's own tax name (VAT in the picture).

| Rule | What it does |
|---|---|
| **Purchase orders above this total need approval** | A purchase order above this total, in the hotel currency, waits for someone with the **Approve purchase orders** permission. At or below it, an order is approved by itself. |
| **Wastage entries above this value need approval** | A wastage or complimentary entry worth more than this waits for someone with the **Approve wastage** permission. |
| **Flag a count variance above** | Stock found missing at counts above this value is a High signal in the Loss watch report. Above half of it, a Medium signal. |
| **Flag an item when wastage and giveaways pass this share of its usage (%)** | Above this share, and when they are worth more than 500 in the hotel currency, the item is flagged in Loss watch. |
| **Warn when a received price differs from the PO by more than (%)** | On Receive goods, a warning shows the ordered price when the cost you type differs by more than this. It warns only: you can still post. |
| **Default small peg (ml)**, **Default large peg (ml)** | The peg sizes suggested for a new liquor item. Existing items keep theirs. |

### Claimed back or not

- **Claimed back**: the hotel recovers the tax it pays on purchases, so stock is valued **without** tax.
- **Not claimed back**: the tax is a real cost to the hotel, so it is **added** to the stock value.

This rule works on goods received against a purchase order. The price typed on a direct purchase or on opening stock is used as it is.

Ask your accountant which applies. Changing it affects goods received from then on. Stock already received keeps its value.

### Tax rates

At least one rate must stay, and there can be at most ten. A rate is between 0 and 100. Keep a 0% rate for goods without tax.
:::

::: if route:admin.inventory.setup.sales.store "Enter monthly outlet sales"
## How to enter the monthly outlet sales

The food cost % and beverage cost % in the reports compare what was used with what was sold. The stock system does not know the sales, so you type them once a month.

1. Open the **Outlet sales** tab.
2. Choose the **Month**.
3. Type the **Food sales** and the **Beverage sales** of that month, in the hotel currency, without tax and service charge.
4. Click **Save**.

The last 12 months entered are listed beside the form. To correct a month, enter it again: the new figures replace the old ones.
:::

::: if route:admin.inventory.setup.rates.store "Exchange rates"
## How to manage exchange rates

Suppliers can be paid in another currency than the hotel's. To value those goods, the system needs the latest exchange rate on or before the day they arrive.

![The Currencies tab with the official rates and the form to type one in](shot:inventory-setup-currencies)

1. **Sync now** fetches today's official rates.
2. The rates held: **Currency**, **Date**, the rate in Congolese francs for one unit, what one unit is worth in the hotel currency, and the **Source** (**BCC** when it was fetched, **Typed in** when someone entered it).
3. **Type a rate in**: **Date**, **Currency**, **Congolese francs for 1 unit**, then **Save rate**.

How it works:

- The official rates come from the Banque Centrale du Congo. The system fetches them by itself every day. The mid rate, between buying and selling, is used.
- The hotel's own currency is set in **Settings → Pricing** ([Pricing settings](doc:settings-pricing)). The text under the table tells you which it is (it says "Settings → General", but the field is under Pricing).
- Purchase orders use the supplier's currency. Stock, sales and reports use the hotel currency.

Type a rate in only when the official site is down and a delivery has to be posted. A later sync for the same day replaces your typed rate with the official one.
:::

## Who can do it

Permissions are ticked per person under **System → Staffs**, in the **Inventory** group, row **Inventory setup**.

| Action | Permission on the Staffs form |
|---|---|
| Open Inventory setup and read all five tabs | Inventory setup → **View** |
| Add or change locations and categories, **Save rules**, enter outlet sales, **Sync now**, **Save rate** | Inventory setup → **Edit** |
| **Enter opening stock** | **New: Opening stock** (under Stock entries) and Inventory setup → **Edit** |

## Problems and fixes

### Why can't I delete a location or a category?

They cannot be deleted, because old entries and reports refer to them. Untick **Active** to retire them.

### Why did the old main store lose its tick?

Only one location can be the main store. Ticking another one moves the tick.

### Why does posting say there is not enough stock although the goods are on the shelf?

The system figure is behind: a delivery or an issue was not entered. Enter the missing entry first. Tick **May go below zero** only for locations where this is normal, not as a quick way around the message.

### Why did an order not ask for approval?

Its total was at or below the limit under **Rules**. Lower the limit if more orders should be approved.

### Why do bar items not appear on the bar sheet?

Their category is not in a liquor or beverage report group, or the items have no stock or level at the bar.

### Why is the cost % in the reports empty?

No outlet sales are typed for that month. Enter them under **Outlet sales**.

### Why is posting a delivery refused because of a missing rate?

There is no rate for the supplier's currency on or before the delivery date. For a delivery dated today, click **Sync now**. For an earlier date, or when the official site is down, type the rate in with that date: **Sync now** only fetches the latest rates.

### Why did the rate I typed change?

A sync for the same day replaced it with the official rate. That is intended.
