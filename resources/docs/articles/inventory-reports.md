---
title: Inventory reports
group: Inventory
order: 90
icon: bi-file-bar-graph
summary: What each item costs and how much there is, what was bought and at what price, and what the hotel used, lost and holds - food and beverage cost %, wastage, bar yield, stock value, forecast, loss signals and departments.
access: route:admin.inventory.reports.index
pages: admin.inventory.reports.*
---

## What it is for

The reports turn the posted stock entries into answers: what does each item cost us now, what did we buy and at what price, what did we use this month, what is the food cost, what was wasted, what will run out, and where should a manager take a closer look.

You find them in the sidebar under **Report and Analytics → Inventory reports**. They are not in the Inventory menu.

It opens on a page of cards, one for each report. Click a card to open that report. **Back** takes you to the cards again.

Nothing is typed here. The reports only read posted entries, so a draft does not count until it is posted. The **Consumption & cost %** report also uses the monthly sales figures typed in **Inventory Setup → Outlet sales**.

Everyone who can open the reports sees the money values in them, also without the **See costs** permission. Give the reports only to people who may see costs.

## Choosing a report

![The Inventory reports page with a card for each report](shot:inventory-reports-menu)

1. The cards. First the **Item report**, then the four about buying: **Purchase history**, **Purchase orders**, **Items purchased** and **Price changes**. Then **Consumption & cost %**, **Wastage & variance**, **Bar yield**, **Stock valuation**, **Usage forecast**, **Loss watch** and **Departments**.

A card opens its report with the location, and the month or the dates, of the report you opened last, as far as both use them.

## A report at a glance

![The Consumption and cost % report with Back, its name, the location and month pickers, the cards and the table](shot:inventory-reports-consumption)

1. **Back** to the cards, to choose another report.
2. The report you are on. Under it: the location and the period it covers.
3. The location, the month, and **Export CSV**. Changing a picker reloads the report. You cannot pick a future month.
4. The headline figures of the report.
5. The detail table.

Under a chart, **Show as table** gives the same figures as numbers.

**Item report**, **Stock valuation** and **Usage forecast** always show today, so they have no month picker. The four reports about buying cover the dates you choose instead of a month.

## Item report

Use it to price a dish or a drink: it shows what you have and what one kilo, litre or piece of each item costs you.

![The Item report with the search and filters, and one line for each item with its stock and costs](shot:inventory-reports-items)

1. The filters: **Item or SKU**, the category and the location.
2. **Unit**: what the two costs are for. Items kept in grams are priced per kg, and those in millilitres per litre.
3. **Last purchase cost**: from the newest delivery or direct purchase, with its date and supplier. **Not bought yet** means there is none.
4. **Average cost**: what the stock on the shelves is valued at. For liquor the cost of each peg size is shown under it.
5. **Bought as**: the pack you buy, how much is in it, and what one pack cost last time.

**Last vs average** shows how far the last price is from the average. A rise in red means the next dishes may cost more than the average says.

To work out a dish, take the cost of each ingredient for the amount you use: 150 g of beef at 9.00 per kg is 0.15 × 9.00 = 1.35. Costs are as bought, after discount, so allow for trimming and cooking loss. The line under the table says whether VAT is in them.

Choosing a location changes only **In stock**: the two costs are for the whole hotel. Every item that is in use is listed, whether or not you have any.

## The four reports about buying

Set **From** and **to**, then click **Show**. Until you choose dates of your own, they run from the first day of the month two months ago until today; after that they stay as you chose while you move between these four reports. You can also narrow them by supplier and by location (where the goods were received, or were to be delivered).

**Purchase history**, **Items purchased** and **Price changes** count posted deliveries and direct purchases only. Returns to a supplier are not taken off. Every price is for one "bought in" unit, in the hotel currency, after discount and the exchange rate.

| Report | What each line shows |
|---|---|
| **Purchase history** | One delivered line, newest first, 100 to a page: the date, the entry (click to open it), the item, the supplier, the quantity as typed, the price, how much the price changed since the purchase before it in the period, and the amount. |
| **Purchase orders** | One order: its number, date, supplier, where it is delivered, status, the supplier's bill number, number of lines, total, and the value of what has been received against it. |
| **Items purchased** | One item: how often it was bought, the quantity, the money spent, the average and last price, when it was last bought and from whom. The biggest spend comes first. |
| **Price changes** | One item: the first and latest price in the period, the change, the lowest and highest price and how often it moved. It lists only items whose price moved by more than 0.5%; choose **All items bought** to see the rest. The biggest change comes first. |

On **Purchase orders**, searching by order number or bill number looks at all dates, and the totals at the bottom leave out cancelled orders.

Click an item's name to see every price paid for it, with a chart. **All items** takes you back.

### Purchase history

![The Purchase history report with one line for each delivered item](shot:inventory-reports-purchases)

1. The filters: **Item or SKU**, the supplier, the location, **From** and **to**, then **Show**.
2. The entry number. Click it to open the delivery or direct purchase.
3. The item. Click it to see every price paid for it.

### Purchase orders

![The Purchase orders report with one line for each order](shot:inventory-reports-orders)

1. The filters: **PO or bill number**, the supplier, the status, the location and the dates, then **Show**.
2. The order number. Click it to open the order, if you may see purchase orders.
3. **Received**: the value of the goods booked into stock against the order.

### Items purchased

![The Items purchased report with one line for each item](shot:inventory-reports-purchased)

1. The filters: **Item or SKU**, the supplier, the location and the dates.
2. The item. Click it to see every price paid for it.
3. **Spent**: what was paid for the item in the period. The biggest comes first.

### Price changes

![The Price changes report showing all items bought](shot:inventory-reports-prices)

1. **Only prices that moved** or **All items bought**, which is chosen in this picture.
2. The item. Click it to see every price paid for it.
3. **Change**: the latest price against the first one in the period.

## Consumption & cost %

What the hotel used up in the month, per group: Food, Liquor, Beverage, Minibar, Housekeeping and Other. The group of an item comes from its category ([Inventory setup](doc:inventory-setup)).

The table, for all locations together:

| Column | Meaning |
|---|---|
| **Opening value** | What the stock was worth at the start of the month. |
| **+ Purchases** | Goods received and direct purchases in the month, less returns to suppliers. Opening stock entered in the month is counted here too. |
| **− Closing value** | What the stock is worth at the end of the month (or now, for the current month). |
| **= Consumption** | Opening + purchases − closing: what was used up. |
| **of which wastage / variance** | Wastage, every complimentary entry (kitchen use too) and count differences. |

For all locations together, consumption is what has left the hotel's stock: sales, wastage, complimentary entries, count differences and pieces put into use by Engineering. Issuing or transferring stock does not count by itself: stock issued to the kitchen counts once it is recorded as used (a complimentary entry with the reason **Kitchen use (cooking)**), wasted or found missing. The note under the table on screen says "issued"; go by what is written here.

The cards:

- **Food consumption** and **Beverage consumption**.
- **Food cost %** = food consumption ÷ the month's food sales.
- **Beverage cost %** = liquor and beverage consumption ÷ the month's beverage sales.

The sales come from **Inventory Setup → Outlet sales**. If the month has no sales typed in, the percentage shows a dash. Cost % is shown for the whole hotel only, not for a single location.

The chart **Usage by category** shows the last six months, with this month and the next projected at the current pace.

When you pick one location, the table changes: **Arrivals** replaces purchases (what was bought plus what was moved in, less what was moved out), and for a kitchen, banquet or housekeeping location everything that arrives counts as used when it arrives, because those places do not keep counted stock.

## Wastage & variance

What was lost in the month. Every complimentary entry is included, also those with the reason **Kitchen use (cooking)**. An entry that was reversed later is still counted here, and in the **of which wastage / variance** column.

- A chart of the value lost per day.
- **By reason**: the wastage reasons (Expired, Spoiled, Broken and so on), plus the differences found at counts.
- **Top items**: the items that lost most, with quantity, value and where.

Positive values are stock lost. Negative values, in green, are counts that found more than expected.

## Bar yield

What the bar should have earned from the liquor it poured, from the posted [bar closing sheets](doc:bar-sheet) of the month.

- **Expected revenue** = pegs sold × the sale price of the item.
- **Cost of liquor sold** = what was sold, at average cost.
- **Pour cost** = cost ÷ expected revenue.

The table lists per item the small and large pegs, the quantity sold, revenue, cost, pour % and the variance with its value. Compare the expected revenue with the bar's real takings: a gap means drinks were poured but not rung up, or rung up at another price.

Sale prices are set on each item ([Items and units](doc:inventory-items)). An item without a sale price brings no expected revenue, but its cost is still in the total **Pour cost**.

## Stock valuation

What the stock is worth today, per group and per location, at weighted-average cost. A chart shows the trend of the last 90 days. The average cost is explained in [Stock on hand](doc:stock-on-hand).

## Usage forecast

How fast each item is being used, and when it will run out.

![The Usage forecast with its cards and columns](shot:inventory-reports-forecast)

1. The cards: items **Out of stock** but still being used, items that **Run out within a week**, items that are **Low**, and the expected usage of the **Next 30 days** at average cost.
2. The columns, explained below.

| Column | Meaning |
|---|---|
| **Used, 28 days** | What was used in the last 28 days. |
| **Per day** | That figure ÷ 28. |
| **Trend** | Up or down against the 28 days before. |
| **In stock** | The stock in the stores, bar and minibar. |
| **On order** | What is still expected on purchase orders. |
| **Days left** | In stock ÷ per day. |
| **Runs out** | Today plus the days left. |
| **Next 30 days** | Per day × 30, and its value at average cost. |
| **Status** | See below. |

The status:

- **Out of stock**: none left, and the item is still being used.
- **Under a week**: less than 7 days left.
- **Low**: less than 14 days left, or at or below its reorder level.
- **OK**: enough.
- **Not used**: no usage in the last 28 days.

What counts as usage: stock that arrives at the kitchen, banquet and housekeeping (issued, or delivered there), plus what the bar, minibar and stores sell, waste, give away or find missing at counts. Transfers between stores and the bar do not count.

The forecast assumes the next weeks look like the last four. It does not know about a wedding next Saturday.

## Loss watch

Signals that an item deserves a closer look.

![The Loss watch report with its caution, cards, flagged items and the table by person](shot:inventory-reports-loss)

1. The caution: these are signals to check, not proof. A miscount, a missing issue slip or a broken case look the same in the numbers. Recount the item and check its entries before you talk to anyone.
2. The cards: **Items flagged**, **Found missing at counts** and **Wastage and giveaways** for the month.
3. **Flagged items**: each item with the reasons it was flagged and the **Value at risk**.
4. **Wastage and giveaways by person**: who posted them, how many entries and their value.

The chart **Found missing per week** covers counts and bar sheets of the last 12 weeks.

An item is flagged when one of these is true:

| Signal | Level |
|---|---|
| Stock found missing at counts, worth more than the count variance limit | High |
| The same, worth more than half the limit | Medium |
| Short on 3 of its last 5 counts | High |
| A bar sheet short beyond twice the spillage allowance | Medium for one sheet, High for two or more |
| Wastage and giveaways worth more than 500 in the hotel currency, and above the set share of the item's usage | Medium |
| Last week's usage more than twice the usual week, and more than 1,000 in the hotel currency above it | Medium |

The limits ("Flag a count variance above" and "Flag an item when wastage and giveaways pass this share of its usage") are set in **Inventory Setup → Rules**.

## Departments

What each department ordered, received, used and damaged in the month.

![The Departments report with a line for each department](shot:inventory-reports-departments)

1. The month and the location picker. Choose a department to see its items and orders.
2. **Damaged / wasted**, next to **Used**.
3. **In stock now**: what each department holds today.

| Column | Meaning |
|---|---|
| **Ordered** | Order lines for the department on purchase orders dated in the month, before tax. |
| **Received from orders** | What arrived for it in the month from purchase orders, at the price paid. |
| **Issued from stores** | What was issued or transferred to it. Goods that went straight on to it from a delivery are not counted here. |
| **Used** | What it used, at average cost. |
| **Damaged / wasted** | What was recorded as damaged, spoilt or thrown away with a wastage entry, at average cost. A reversed entry is taken off again. |
| **Pending on orders** | What is still to arrive on open orders. |
| **In stock now** | What it holds today. |

"For a department" means order lines marked with that department, or lines without one that are delivered to it. A kitchen, banquet or housekeeping uses what it receives, so what it damaged or wasted is part of its **Used** figure as well as having its own column. Elsewhere, stock is used when it is sold, given away, found missing or put into use by Engineering, and damaged stock is not counted as used.

Reversing a delivery takes it off **Received from orders** again, in the month you reverse it. If the delivery was in an earlier month, this month can show a minus.

Click a department's name (or choose it in the location picker) to see its items and its orders.

::: if route:admin.inventory.reports.export "Export a report"
## How to export a report

1. Open the report and set the location and month.
2. Click **Export CSV**.

The file holds the table of the report you are looking at, for the chosen location and month. For **Wastage & variance** that is the **Top items** table, up to 25 items. For the four reports about buying it holds every line that matches your dates and filters, not just the page you see. It opens in Excel.
:::

## Who can do it

Permissions are ticked per person under **System → Staffs**, in the **Report and Analytics** group, row **Inventory reports**.

| Action | Permission on the Staffs form |
|---|---|
| Open the reports | Inventory reports → **View** |
| **Export CSV** | **Export reports** |
| Type the monthly sales used for cost % | Inventory setup → **Edit** |

## Problems and fixes

### Why do I see only my own departments?

Your account has **Only their own departments** switched on: in Inventory you see and enter stock only for the departments chosen for you. Every report and download covers your departments only, and there is no **Usage forecast**, because it reckons with what the stores hold. To see more, ask a super admin to add the department or to switch it off.

### Why does Food cost % show a dash?

No food sales are typed for that month. Ask someone who may edit Inventory setup to enter the month under **Outlet sales**. (With a single location picked, the cost % cards are not shown at all.)

### Why is the food cost % much too high or too low?

Check these in order: the sales of the month (typed correctly, for the right month), a big delivery that was not yet entered or was entered twice, kitchen use that was never recorded, a count that was not done at month end (uncounted losses stay in the closing value and make the cost look lower), and items whose category is in the wrong report group.

### Why is an entry not in the report?

Only posted entries count, and they count in the month of their own date, not the day they were typed. A draft or an entry awaiting approval is left out.

### Why does an item show in the wrong group?

The group comes from the item's category. Change the category's report group in [Inventory setup](doc:inventory-setup), or move the item to another category.

### Why is Bar yield empty?

It needs posted bar closing sheets in that month. Without sale prices on the items, the expected revenue stays at zero.

### Why does the forecast say "Not used" for an item we use every day?

Its usage is not being recorded. Stock that goes to the kitchen must be issued to it, and bar sales must be posted on the bar sheet.

### Why is someone listed under "Wastage and giveaways by person"?

The table lists who **posted** the entries, not who caused the loss. The person who posts the kitchen's weekly usage will always be at the top. Read it together with the reasons on the entries.

### Why is there no Export CSV button?

You do not have the **Export reports** permission.
