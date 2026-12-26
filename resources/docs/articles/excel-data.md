---
title: Excel data and Google Sheet
group: Client Sheet
order: 130
icon: bi-file-earmark-spreadsheet
summary: Load the hotel's Excel workbook once, keep the system in step with the Google Sheet in both directions, and read what every sync changed.
access: route:admin.sheet-setup.data.index
pages: admin.sheet-setup.data.*
---

## What it is for

Before this system, the hotel kept its guests in a spreadsheet: one tab per building, one row per room. This screen connects the two worlds. It does three things:

- **Load the Excel workbook**: bring the whole workbook in once, to start with real data. What was loaded can be removed again.
- **Google Sheet (live)**: follow the hotel's Google Sheet. What people change in the sheet is applied here every minute.
- **Send changes to the Google Sheet**: the other direction. What staff change here is written into the sheet.

You find it in the sidebar under **Client Sheet → Excel Data**.

Most staff never need this screen. It is for the person who sets the system up and for whoever checks that the sync is healthy.

## The screen at a glance

![The Excel data page with the Google Sheet cards and the Excel loader](shot:excel-data-page)

1. **Test connection** checks the way to the Google Sheet without changing anything.
2. **Sync now** reads the Google Sheet at once.
3. **History of every change** opens the list of everything the sync has done.
4. **Google Sheet address** and **Sync automatically (checks every minute)**, with **Save**.
5. Sending to the sheet: **Off**, **Preview** or **On**.
6. **Columns to send**: which fields are written to the sheet.
7. **Load the Excel workbook**: choose the file and check it.
8. **Remove loaded data**: what came from the Excel loader, and the button to remove it.

You only see the buttons you are allowed to use. Without the permission to connect the sheet, the first card only tells you which sheet is followed and whether automatic sync is on.

Under the address, the card reports the state of the sync: the last change with its result (**Ok**, **Stopped** or **Failed**), when the sheet was last checked, any error, and how many guests were removed from the sheet without check-out information.

::: if route:admin.sheet-setup.data.import "Load the Excel workbook"
## How to load the Excel workbook

Do this once, when the system starts, or to bring in a building that is not in the system yet.

What the file must look like:

- An **.xlsx** file of up to 10 MB.
- One tab per building. The tab's name becomes the building's name.
- On each tab, the room table: room number, guest name, pax, company, date from, date to, rent, resto, laundry, other, payment, rooms status and facture numbers. Only this table is read (columns A to R). Notes typed elsewhere on the tab are ignored.
- The floor is taken from the room number: 101 is on floor 1, 201 on floor 2, and one- and two-digit numbers are on the ground floor.

Step by step:

1. Under **Load the Excel workbook**, click **Choose file** and pick the workbook.
2. Click **Check the file**. Nothing is saved yet.
3. Read the summary **What is in …**: the number of buildings, floors, rooms (and how many are blocked), guests (and how many have checked out), companies, payments, charges and factures.
4. Read the lines underneath:
   - Companies that are **already in the system** are reused, not created again.
   - Companies **spelled differently in the file** are treated as one company.
   - If the sheet's own amount due differs from what the system works out (days times rent, plus extras, minus paid), the guests concerned are listed (the first eight, with a count of the rest). Check those rows in the workbook.
   - A tab without room rows is skipped.
5. If everything looks right, click **Load into the sheet** and confirm. Click **Cancel** to drop the file instead.

The **Loaded** card then shows what was created, what was already there and left as it was, and anything that was skipped.

Loading is safe on a system that already holds data. Buildings, floors, rooms and companies that already exist are reused, never duplicated or changed. A room that already has a guest in the same dates is skipped.
:::

::: if route:admin.sheet-setup.data.remove "Remove loaded Excel data"
## How to remove loaded data

**Remove loaded data** lists how many records came from the Excel loader: buildings, floors, rooms, companies, guests, charges, payments and factures.

1. Click **Remove loaded Excel data**.
2. Confirm. This cannot be undone.

Only records the loader created are deleted: the loaded guests with their loaded charges, payments and factures. A loaded guest that staff have since only edited or checked out is deleted too, with those changes. A loaded guest on whom staff added something (a payment, a charge, a facture, an invoice or a person) is kept, but the loaded charges, payments and factures of that guest are still removed, so the balance changes. A loaded room, floor or building that holds something staff entered is kept. Records staff created themselves are not deleted. The message tells you how many records were kept.
:::

## How the Google Sheet sync works

When a Google Sheet is connected and **Sync automatically** is on, the system looks at the sheet every minute. If the sheet has changed, it applies the changes here:

- A new row becomes a guest in that room. A changed name, date, rent, charge, payment or status is changed here too.
- A row that disappears **after** a check-out simply empties the room.
- A row that disappears **without** check-out information does not remove the guest. The guest stays where they are, and a warning card appears on the [Daily Sheet](doc:daily-sheet) so that someone decides what happened: the guest left, or moved to another room.
- A safety guard: if more than 30% of the guests the sync follows are suddenly missing from the sheet (and it follows at least 10), nothing is changed and the sync is **Stopped**. This protects you when someone clears or replaces a whole tab by accident.

When the name cell of a row holds two people, for example "Mr A & Mrs B", the first becomes the main guest and the other is added as a person in the room.

On the Daily Sheet, staff with the **Use the Sync icon** permission see a small round sync icon next to the title once a sheet is connected. Clicking it syncs on the spot, the same as **Sync now** here.

::: if route:admin.sheet-setup.data.sync.settings "Connect the Google Sheet"
## How to connect the Google Sheet

1. A line in the **Google Sheet (live)** card tells you whether the service account is ready. When it is, it shows an email address. If it says the key is not set up on the server, ask the person who looks after the server: this part cannot be done from the screen.
2. In Google Sheets, share the hotel's sheet with that email address as **Viewer**. If you also want to send changes to the sheet, share it as **Editor**.
3. Paste the address of the sheet, copied from the browser, into **Google Sheet address**.
4. Click **Test connection**. Each step of the way to the sheet is listed with a tick or a cross under the result: **The connection works. Nothing was changed.** or **The connection does not work yet**. A failed step says why.
5. Tick **Sync automatically (checks every minute)** and click **Save**.
6. Click **Sync now** to bring the guests in for the first time.

To stop following the sheet for a while, untick **Sync automatically** and save. To disconnect it, empty the address and save.

If you connect a different sheet, it is read in full the first time.
:::

::: if route:admin.sheet-setup.data.sync.run "Sync the Google Sheet now"
## How to sync now

Click **Sync now** on this page. The sheet is read again, even if it has not changed, and a sync that is stuck is ended first. The answer is one of:

- **Synced:** followed by what changed, or by **Nothing changed in the guest data.**
- The reason in red when the sync failed or was stopped by the safety guard.

If the last sync was **Stopped** by the safety guard, a red **Sync anyway** button appears. Use it only when the sheet was changed on purpose. It applies the sheet as it is now: guests without check-out information are flagged with a warning, none is deleted.
:::

::: if route:admin.sheet-setup.data.push.settings "Send changes to the Google Sheet"
## How to send changes to the Google Sheet

With sending on, what staff change on a guest here is written into the same row of the Google Sheet, in the tab of that building. It happens in the background, so saving here never waits for Google.

There are three modes:

| Mode | What happens |
|---|---|
| **Off** | Nothing is sent. Changes made here stay here. |
| **Preview** | Nothing is written to the sheet. Each change is listed in the history as **Would be sent (preview)**, with the exact cell and value. Start here. |
| **On** | Changes are written to the Google Sheet within a minute. The service account must be an **Editor** of the sheet. |

To switch it on:

1. Click **Test sending**. It checks that a tab is found for every building and that Google lets the account edit. It writes nothing.
2. Choose **Preview** and click **Save**.
3. Work as usual for a while, then open **What was sent** and check that the cells and values are what you expect.
4. Choose **On** and click **Save**.

Under **Columns to send**, tick what may be written: **Guest name**, **Pax**, **Company**, **Date from**, **Date to (check-out)**, **Rent**, **Resto**, **Laundry**, **Other**, **Payment** and **Rooms status**. At least one must be ticked.

Good to know:

- The sheet's own formulas (days, total, amount due, status) are never overwritten.
- If someone changed the same cell in the sheet in the meantime, the sheet wins, and the history says so.
- Room blocking and factures are not sent. Removing a guest here (**Remove this stay**) does clear their row in the sheet, when **Guest name** and **Date from** are both ticked.
- Only changes made after you switch it on are sent. Switching to **Off** drops anything still waiting.
- A change that cannot be sent is tried again. After 5 failed tries it is dropped and the history says **Could not be sent**. A change still waiting after 3 days is dropped too, and the history says **Not sent**.
:::

::: if route:admin.sheet-setup.data.push.run "Send now"
## How to send now

When sending is on **Preview** or **On**, **Send now** sends what is waiting at once instead of at the next check. The card shows how many guests have changes waiting and the result of the last run.

A guest who was created while sending was off is not waiting. Send that guest with **Send** on the guest's row of the [Daily Sheet](doc:daily-sheet): the whole row goes to the sheet and replaces what the sheet holds for that room.
:::

::: if route:admin.sheet-setup.data.sync.index "The sync history"
## How to read the sync history

Click **History of every change** (or **What was sent** for the sending direction only). The history is kept for good.

**Recent runs** lists the last 20 runs: **When**, **Direction** (**From the sheet** or **To the sheet**), **How** (**Automatic**, **Sync now** or **Send now** with the person's name), **Result**, **What happened** and the number of **Changes**. Checks where the sheet had not changed are grouped into one row. Click the number of changes to see only that run.

The list below has one line per change:

| Column | What it shows |
|---|---|
| **When** | The date and time. |
| **What** | The kind of change, and whether it came from the sheet or went to the sheet. |
| **Room** | The room and building. The room is a link to its [history](doc:sheet-room-history). |
| **Guest** | The guest. Click the name to open the guest on the Daily Sheet. |
| **Field** | Which field changed, and the cell in the sheet. |
| **Before**, **After** | The old and the new value. |
| **Changed by** | For a change sent to the sheet: the staff member, **in the system**. For a change pulled from the sheet: who Google says last edited the sheet. |

The kinds of change you will meet:

| Kind | Meaning |
|---|---|
| **Guest added** | A new row in the sheet became a guest here. |
| **Changed** | A field of a guest changed. |
| **Matched an existing guest** | A row in the sheet was recognised as a guest already in the system. |
| **Checked out**, **Back in the room** | The sheet checked the guest out, or brought them back. |
| **Left the sheet after check-out** | The row disappeared after a check-out: normal. |
| **Removed without check-out** | The row disappeared with no check-out: a warning was raised on the Daily Sheet. |
| **Row came back** | A removed row is in the sheet again. |
| **Room added**, **Room blocked**, **Room unblocked**, **Company added** | The sheet added or changed a room or a company. |
| **Not applied** | A change in the sheet could not be applied. The line says why. |
| **Sent to the sheet** | A change made here was written to the sheet. |
| **Would be sent (preview)** | In **Preview** mode: what would have been written. |
| **Not sent**, **Could not be sent** | A change was not written. The line says why. |

Filter with **Search** (guest, room or note), **Direction**, **What**, **Building**, **From** and **To**, then **Filter**. **CSV** downloads every line that matches the filters, on all pages.
:::

## Who can do it

| Action | Permission on the Staffs form |
|---|---|
| Open the page and see the state of the sync | Excel Data → **View** |
| **Check the file**, **Load into the sheet** | **Load the Excel sheet** |
| **Remove loaded Excel data** | **Remove loaded Excel data** |
| **Sync now**, **Sync anyway**, **Send now** | **Sync the Google Sheet now** |
| The address, **Sync automatically**, **Test connection**, the sending mode and columns, **Test sending** | **Connect the Google Sheet** |
| **History of every change**, **What was sent**, the **CSV** | Excel Data → **History** |
| The sync icon on the Daily Sheet | Daily Sheet → **Use the Sync icon** |
| **Send** on a row of the Daily Sheet | Daily Sheet → **Send a guest to the Google Sheet** |

The super admin can always do all of this.

## Problems and fixes

### Why does it say "The file field must be a file of type: xlsx." or "This is not an Excel (.xlsx) file."?

The loader only reads .xlsx files. An older .xls file, a .csv or a Google Sheet link will not do. Open the file in Excel or Google Sheets and save or download it as .xlsx.

### Why does it say "Upload the file again first."?

The file you checked is no longer held, for example because you waited too long or signed in again. Choose the file and click **Check the file** once more.

### Why was a tab skipped?

The tab has no room table that the loader recognises. Check that the tab has the header row of the room table and room rows under it.

### Why were some guests skipped when loading?

A room that already has a guest in the same dates is skipped, so nobody is entered twice. The **Loaded** card lists what was skipped. A row with no date from is not loaded as a guest either: the summary names it when you check the file.

### Why does the summary list guests whose amount due differs?

For those rows the amount due written in the workbook is not days times rent, plus extras, minus paid. Usually a figure was typed over a formula. Correct the row in the workbook and check the file again, or load it and correct the guest afterwards.

### Why does it say "That is not a Google Sheets address."?

Paste the full link of the sheet from the browser's address bar. It starts with docs.google.com/spreadsheets.

### Why did the sync stop?

The message says how many guests "are no longer in the Google Sheet" and that this is more than 30% at once, so nothing was changed. Look at the sheet: was a tab cleared, renamed or replaced? If it was a mistake, repair the sheet and the next sync continues by itself. If it was on purpose, click **Sync anyway**.

### Why does a guest show a warning that the row was removed from the sheet?

The guest's row disappeared from the Google Sheet without check-out information, so the system kept the guest. Decide on the [Daily Sheet](doc:daily-sheet) what happened: check the guest out, or record that they moved rooms.

### Why does it say "Another sync is running. Try again in a minute."?

The automatic sync or sending is working at this moment. You see this after **Send** on a guest's row. Wait a minute and click again.

### Why is nothing sent to the sheet?

- Sending is **Off** or on **Preview**. Only **On** writes to the sheet.
- The field is not ticked under **Columns to send**.
- The guest was added before sending was switched on and has not been changed since. Use **Send** on the guest's row of the Daily Sheet.
- The history says **Not sent** with the reason, for example that the room's row in the sheet is taken by someone else.

### Why does it say Google will not let the account change the sheet?

The sheet is shared with the service account as **Viewer** only. Share it as **Editor** in Google Sheets. Reading the sheet works as a Viewer, writing needs an Editor.

### Why does it say the file is an Excel file stored in Google Drive?

The address points to an .xlsx file kept in Google Drive, not to a real Google Sheet, so it cannot be updated. Open it in Google Sheets, choose **File → Save as Google Sheets**, and paste the new address here.

### Why does it say "Choose the Google Sheet and set up the service account key first"?

Sending needs the same connection as the sync. Fill in the first card and make **Test connection** pass before you switch sending on.

### Why does it say "Switch on at least one column to send."?

Every box under **Columns to send** is unticked. Tick at least one, or choose **Off**.
