---
title: Bar closing sheet
group: Inventory
order: 60
icon: bi-cup-straw
summary: The nightly sheet of a bar - pegs sold, drinks given away and the closing count - and how the variance is worked out.
access: route:admin.inventory.bar-sheet.index
pages: admin.inventory.bar-sheet.*
---

## What it is for

At closing time the bar fills in one sheet: what was sold, what was given away, and what is left in the bottles. The system compares what should be left with what you counted. The difference is the **variance**. Posting the sheet takes the sold and complimentary drinks out of stock and corrects the bar's stock to your count.

There is one sheet per bar per day. A location has a sheet when its type is Bar, Minibar or Banquet ([Inventory setup](doc:inventory-setup)).

You find it in the sidebar under **Inventory → Bar Closing Sheet**.

## The screen at a glance

![The list of bar closing sheets with a button for tonight's sheet of each bar](shot:bar-sheet-list)

1. One **Tonight** button per bar. It opens today's sheet for that bar.
2. The filter by bar.
3. One row per sheet: **Date**, **Bar**, **Sheet** (its number), **Items**, **Variance**, **Status** (**Draft** or **Posted**) and **Posted by**. Click the date to open the sheet.

The **Variance** column shows the value of the difference of a posted sheet. A minus, in red, means drinks were missing. It needs the **See costs** permission.

If no bar exists yet, the page asks you to add a location of type Bar in Inventory Setup first.

## How to read the sheet

![Tonight's bar sheet with its columns](shot:bar-sheet-sheet)

1. The arrows go to the previous or next day (never the future). The box switches to another bar.
2. **Opening**: what the system holds at the bar. Liquor is shown as full bottles plus millilitres.
3. **Small pegs**: the number of small measures sold. Only for liquor sold by the peg.
4. **Large pegs / units**: the number of large measures sold. For beer, soft drinks and other items it is the number of units sold (bottles, cans).
5. **Sold**: worked out for you, in the base unit (millilitres for liquor).
6. **Comp (base)**: what was given away, typed in the **base unit**. For liquor that is millilitres, not pegs.
7. **Expected**: what should be left.
8. **Full**: the number of full, unopened bottles (or units) you count.
9. **Open ml**: what is left in the open bottle, in millilitres.
10. **or weight g**: the weight of the open bottle on a scale, in grams, as another way to measure it. The box is only there for items whose empty and full bottle weights are filled in.
11. **Variance**: counted minus expected.
12. **Note**: required when a row is red.
13. **Save** keeps the sheet as a draft. **Save & post** applies it.

Under each item you read its category and, for liquor, the peg sizes (for example 30/60 ml).

**Opening**, **Expected** and **Variance** are only shown with the **See expected quantities** permission. Without it the sheet is blind: you type what was sold and what you count, and a supervisor sees the result.

## How the figures are worked out

- **Sold** = small pegs × the small peg size + large pegs × the large peg size. For items not sold by the peg: units × the size of one unit.
- **Counted** = full bottles × the bottle size + the open millilitres.
- With a weight in place of millilitres: the open bottle holds (weight − empty bottle weight) ÷ (full bottle weight − empty bottle weight) × the bottle size.
- **Expected** = opening − sold − complimentary.
- **Variance** = counted − expected. A minus means less is left than there should be.

Example: the bar holds 5 bottles of 750 ml and 330 ml in an open one, 4,080 ml in all. Two small pegs of 30 ml and one large peg of 60 ml were sold: 120 ml. Expected is 3,960 ml. You count 5 full bottles and 210 ml: 3,960 ml. The variance is 0.

### The spillage allowance and red rows

A little is always lost in pouring. Each liquor item has a **Spillage allowance (%)** on its form ([Items and units](doc:inventory-items)).

- Allowance = the spillage percentage × the quantity sold.
- A row turns **red** when it is short by more than twice the allowance, and by more than 5 base units in any case.
- A red row needs a **Note** that explains the shortage. Neither **Save** nor **Save & post** goes through without it.

Example: 420 ml sold with a 3% allowance gives 12.6 ml. A shortage above 25.2 ml turns the row red.

::: if route:admin.inventory.bar-sheet.update "Fill in a bar sheet"
## How to fill in tonight's sheet

1. Click **Tonight · (the bar)** on the list, or **New entry → Bar closing sheet**.
2. For every drink that was sold or given away, type **Small pegs** and **Large pegs / units**, and **Comp (base)** if any.
3. Count the bar. Type the **Full** bottles and the **Open ml** (or put the open bottle on the scale and type its weight).
4. If a row turns red, write a **Note**.
5. Click **Save**. You can come back and continue until the sheet is posted.

Rules while filling in:

- An item with nothing typed is skipped. Its stock is left as it is.
- If you type sales or complimentary for an item, you must also type its closing count. Otherwise posting is refused.
- Once you type anything in **Full**, **Open ml** or the weight box, the boxes you leave empty count as zero.
- The sheet lists the active liquor and beverage items that have stock or a level at that bar. If it is empty, issue stock to the bar first ([Stock entries](doc:stock-entries)).
:::

::: if route:admin.inventory.bar-sheet.update & route:admin.inventory.bar-sheet.post "Post a bar sheet"
## How to post the sheet

1. Open the sheet and check the red rows and their notes.
2. Click **Save & post** and confirm.

![A posted bar sheet with two red rows and their notes](shot:bar-sheet-posted)

1. The bar, the day and the status **Posted**.
2. The **Variance** of a red row, in the base unit.
3. The **Note** that explains it.
4. **View entry** opens the stock entry the sheet made.

Posting writes three things to the bar's stock for every item filled in:

- what was **sold** goes out,
- what was **complimentary** goes out,
- the **variance** is taken out (a shortage) or added (a surplus).

After posting, the bar's stock equals what you counted. Everything is valued at the item's average cost. The sales feed the **Bar yield** report and the shortages feed **Loss watch** ([Inventory reports](doc:inventory-reports)).

A posted sheet is locked. It cannot be edited, and there is only one sheet per bar per day. If it was wrong, ask a super admin to reverse its entry ([Stock entries](doc:stock-entries)); the day then opens empty and can be filled in again.
:::

## How to look at an earlier night

Use the arrows at the top of a sheet, or click a date in the list. A day without a sheet opens empty, so a forgotten night can still be filled in. You cannot open a future day.

Be careful with an old night: a sheet that is not posted compares with what the bar holds **now**, not with what it held that night, and posting sets today's stock to the count you type.

## Who can do it

Permissions are ticked per person under **System → Staffs**, in the **Inventory** group, row **Counts & bar sheets**.

| Action | Permission on the Staffs form |
|---|---|
| See the list and open a sheet | Counts & bar sheets → **View** |
| Fill in and **Save** a sheet | **New: Bar closing sheet** (under Stock entries) and Counts & bar sheets → **Edit** |
| **Save & post** | The two above, and **Post counts** |
| See **Opening**, **Expected** and **Variance** | **See expected quantities** |
| See the value of the variance in the list | **See costs** (row Stock on hand & entries) |

## Problems and fixes

### Why do I see only my own departments?

Your account has **Only their own departments** switched on: in Inventory you see and enter stock only for the departments chosen for you. Only the bars of your own departments are offered. To see more, ask a super admin to add the department or to switch it off.

### Why is a drink not on the sheet?

The sheet lists active items of the liquor and beverage groups that have stock or a level at this bar. Issue the item to the bar, or give it a level for the bar on its form. Also check that its category is in a liquor or beverage report group ([Inventory setup](doc:inventory-setup)).

### Why are there no Small pegs boxes for an item?

The item is not set up as **Liquor sold by the peg**. Beer, wine by the bottle and soft drinks are sold in units: use **Large pegs / units**.

### Why does it say "short by … — add a note."?

The row is short by more than twice its spillage allowance. Recount the bottle first. If the shortage is real, explain it in **Note**, then post.

### Why does it say "enter the closing count."?

You typed sales or complimentary for an item and left **Full**, **Open ml** and the weight empty. Type what is left, even if it is 0.

### Why is there no weight box?

The item's **Empty bottle weight** and **Full bottle weight** are not filled in on its form. Use **Open ml**.

### Why can't I type in the sheet?

The sheet is already posted, or you do not have the rights to fill it in.

### Why is the variance not zero although nothing is missing?

Check these in order: pegs typed in the wrong column, a complimentary drink typed in pegs when it must be in millilitres, a delivery to the bar that was not yet posted as an issue, or sales that were not typed.
