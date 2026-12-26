---
title: Bulk upload
group: Report and Analytics
order: 50
icon: bi-cloud-upload
summary: Bring many inventory items, and what was bought of them, into the system from one Excel or CSV file, with a check on screen before anything is saved.
access: route:admin.bulk-upload.index
pages: admin.bulk-upload.*
---

## What it is for

Bulk upload brings many records in at once from a spreadsheet. Today it has one upload: **Upload Inventory Items**. It adds items with their units, category, supplier and location, and it can also record what was bought of them.

It works in two steps. You choose the file, then you check every line on screen. Nothing is saved until you click **Run import** on the second step.

You find it in the sidebar under **Report and Analytics → Bulk Upload**. Click the **Upload Inventory Items** card.

Use it when you start with inventory, or when a whole new range of items arrives. For one or two items, add them on the [Items](doc:inventory-items) page.

## Step 1: choose the file

![The upload page with the template button, the file box and Preview](shot:bulk-upload-start)

1. **Bulk upload** goes back to the list of uploads. **Download template** gives you a CSV file with the columns of an item sheet and two example lines. It opens in Excel.
2. The file box. Choose an Excel file (.xlsx) or a CSV file, up to 5 MB.
3. **Preview** reads the file and shows step 2. It does not save anything.

### What the file must look like

An item sheet is any sheet whose first row has the column names **name** and **base_unit**. An Excel file may have several item sheets (for example one for the restaurant, one for the bar, one for supplies). A CSV file holds items only.

| Column | What to put in it |
|---|---|
| **name** | The item's name. Required. |
| **sku** | Your code for the item. Leave it empty and a code is suggested. |
| **category** | The item's category. Needed for a new item. A new name makes a new category. |
| **category_group** | What a new category counts as: food, liquor, beverage, minibar, housekeeping or other. Anything else counts as other. |
| **base_unit** | The unit the stock is kept in, for example g, ml or pcs. Required. |
| **bought_in**, **bought_in_size** | The unit the supplier delivers (for example "Bag 5 kg") and how many base units are in one (5000). Needed for a new item. |
| **counted_in**, **counted_in_size** | The unit you count in and how many base units are in one. Needed for a new item. |
| **supplier** | The usual supplier. A new name makes a new supplier. |
| **location** | Only used for purchases: where they go when the purchase line names no location (the main store when both are empty). A new name makes a new location when a purchase goes there. |
| **to_check** | A note to yourself. It is shown in the preview so you do not forget to check that line. |

The three units are explained in [Items and units](doc:inventory-items). Wrong sizes are the most common mistake: check them in the preview.

An Excel file can also hold a **Purchases** sheet, with one line per item and day. The template does not contain it. Its first row has these column names:

| Column | What to put in it |
|---|---|
| **item** | The item's name, as written on the item sheet. Required. |
| **date** | The day it was bought, not in the future. A date typed as text is read day first. Required. |
| **qty** | How many, counted in the item's **bought in** unit. Required. |
| **price_usd** or **price_fc** | The price of one **bought in** unit: **price_usd** when the hotel's currency is US dollars, **price_fc** when it is Congolese francs. Required. |
| **supplier** | Who it was bought from. Required. |
| **location** | Where it was put. Optional. |

A purchase line whose item is not on an item sheet, or is unticked in the preview, is left out without any message.

Another sheet, with the column names **name** and **pays_in**, can list suppliers and the currency each is paid in.

A file can hold up to 2,000 items and 10,000 purchase lines.

::: if route:admin.bulk-upload.read "Preview and run an import"
## Step 2: check the upload

After **Preview** you see every item of the file in a table that you can correct.

![The preview with a line that has missing information, a line that already exists and a line with a note](shot:bulk-upload-preview)

1. The filters: **Search item**, the sheet, and what to show: **All items**, **Missing information**, **With a note to check** or **Already in the system**. The counter beside them tells you how many lines are shown.
2. The tick at the top ticks or unticks all the lines shown. Each line has its own tick. An unticked line is left out of the import.
3. A red box is missing information. Fill it in here, or untick the line.
4. **Already in system … kept as it is**: an item with this name or code exists. It will not be changed, but its purchases are still recorded.
5. Your **to_check** note from the file.
6. How many items are ticked, and how many still have missing information.
7. **Run import**. It stays grey while a ticked line has missing information.

What you can change in the table: **SKU**, **Category**, **Base unit**, **Bought in** and its **Size**, **Counted in** and its **Size**, **Supplier** and **Location**. The name cannot be changed here: correct it in the file and upload again. For an item already in the system, only the bought in **Size** and the **Location** can be changed.

The **SKU** box shows a suggested code in grey, made from the first three letters of the category and a number. Leave it empty to accept the suggestion.

The columns **Bought** and **Total** show what the Purchases sheet holds for the item. If the file has no Purchases sheet, a line under the table says so.

### Recording the purchases

When the file has a Purchases sheet, a tick box **Record the … purchases** appears beside **Run import**, already ticked. With it ticked, the import also makes goods received entries, one per supplier, day and location. They add to stock and are locked once posted, like any posted entry ([Stock entries](doc:stock-entries)).

Purchases can only be recorded when the hotel's currency is US dollars or Congolese francs.

### Running the import

1. Fill in every red box, or untick the lines you do not want.
2. Decide whether to record the purchases.
3. Click **Run import**.

The import is all or nothing. If anything is wrong, nothing is saved, and the problems are listed at the top of the preview (the first 40 of them). Correct them and run it again.

When it succeeds you return to step 1 with a summary: how many new items were made, how many were already in the system, how many purchases were recorded, and any new suppliers, categories and locations. One line is written to the History.

What the import never does:

- It never changes an item that already exists.
- It does not record the same purchase twice. A purchase with the same supplier, date, item and quantity as one already recorded is skipped, so the same file can be uploaded again. But if you change the quantity, date or supplier of a purchase that was already imported and upload it again, it is recorded as a second purchase, and a changed price alone is ignored.

The preview is kept for 4 hours. After that you are told that it has expired, and you upload the file again.

### What cannot be undone

There is no button to undo an import. New items can be removed one by one on the Items page; an item that has stock entries is deactivated instead of deleted. Goods received entries made by the import are posted and locked: only a super admin can reverse them, one at a time. Check the preview carefully, above all the units and sizes, before you click **Run import**.
:::

## Who can do it

Permissions are ticked per person under **System → Staffs**, row **Bulk upload**. It is not given to anyone until it is ticked.

| Action | Permission on the Staffs form |
|---|---|
| Open Bulk upload, see the upload page, **Download template** | Bulk upload → **View** |
| **Preview** and **Run import** | Bulk upload → **Create** |
| Every import, even one that only records purchases | also Items → **Create** |
| Import new categories or locations | also Inventory setup → **Edit** |
| Import new suppliers | also Purchase orders & suppliers → **Create** |
| **Record the purchases** | also **Receive goods** and **Direct purchase** |

The upload cannot do more than the person could do by hand. Someone who may not add suppliers cannot add them through a file either.

## Problems and fixes

### Why does the page say "You can see this page but not upload"?

You have Bulk upload → **View** but not **Create**.

### Why is Run import grey?

A ticked line still has a red box. Choose **Missing information** in the filter to find it. Fill it in or untick the line.

### Why does a sheet of my Excel file not show up?

Its first row does not have the column names **name** and **base_unit**. Use the template's column names exactly, in the first row.

### Why does it say "That preview has expired. Upload the file again."?

The preview is kept for 4 hours. Upload the file again. Corrections typed in the old preview are lost, so for a large file make the corrections in the file itself.

### Why was nothing imported?

The import is all or nothing. Read the list of problems at the top, correct them and run it again. Common causes are a missing permission for something the file adds, such as a new supplier, and a purchase line with no supplier, price or quantity, or with a date in the future.

### Why does it say an item "is already in the system with different units"?

The size of one **bought in** unit in the file matches none of the units the item has, so the quantity cannot be converted. If the size is wrong, correct **Size** on the preview. If it is right, untick the line and record that purchase by hand.

### Why was an item of my file not changed?

Existing items are never changed by an upload. Edit the item on the Items page.

### Why can't I record the purchases?

You need **Receive goods** and **Direct purchase**, and the hotel's currency must be US dollars or Congolese francs. Without them, untick **Record the purchases** and import the items only.

### Why is the stock of the new items zero?

A CSV file and an item sheet only make the items. Stock comes from the Purchases sheet with **Record the … purchases** ticked, or from an opening stock entry ([Stock entries](doc:stock-entries)).
