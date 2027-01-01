---
title: The guest panel
group: Client Sheet
order: 30
icon: bi-layout-sidebar-inset-reverse
summary: Everything that opens when you click a guest on the Daily Sheet: the bill, the tabs, every button and every form.
access: route:admin.sheet.index
---

## What it is for

The guest panel is the page of one guest's stay. It slides in from the right when you click a guest on the [Daily Sheet](doc:daily-sheet). It shows who is in the room, the dates, the bill and what is still due, and it holds every action for that guest: charges, payments, the people in the room, invoices, changes to the stay, the room move and the check-out.

You open it in any of these ways:

- Click anywhere on the guest's row, or click **Open** (the three dots) at the end of the row.
- Click **Open guest** on a warning card.
- Click a faded room on the floor map.

Close it with the **×** at the top right or with the Esc key. When a small form is open above the bottom bar, Esc closes that form first.

Nothing in the panel makes you leave the sheet: when you save, the panel refreshes and a short message confirms what was done.

## The panel at a glance

![The guest panel of a guest who is in the house](shot:sheet-guest-panel-overview)

1. The room number and the guest's name. Above them: the building and the floor, followed by the links **Room history** and **Report a problem** when you may use them.
2. The chips: the company, where the guest stands, the room status, the payment status and the tags of the room.
3. The stay in one line: **Arrival**, **Leaves**, **Stay**, **Rate** and **Guests**.
4. **The bill**, with the balance in colour on the right.
5. The tabs: **Bill**, **Guests**, **Invoices**, **Manage** and **History**. You only see the tabs you may use.
6. On the **Bill** tab: the restaurant, laundry and other charges.
7. On the **Bill** tab: the payments. The pencil on a line corrects that payment; you only see it if you may edit payments.
8. The bar at the bottom: what is still to collect and the buttons of the moment.

An amber or red notice can sit between the chips and the stay line: see "How to read the notices".

::: if route:admin.engineering.report.create "Report a problem"
**Report a problem**, at the top of the panel, tells Engineering that something in this room is broken. The form opens in a window over the panel, with the room already chosen: see [Engineering](doc:engineering).
:::

## How to read the top of the panel

### The chips

| Chip | What it tells you |
|---|---|
| The company, or **Individual** | Who pays. The company has its own colour, the same as on the sheet. |
| **Arriving today** / **Arriving** with a date | The guest is expected and has not been checked in. |
| **NOT ARRIVED · expected …** (red) | The guest was expected on an earlier day and never checked in. |
| **In house · day 4** | The guest is staying. The number is the day of the stay, counting the arrival day as day 1. |
| **Check-out today · day 4** (amber) | The planned departure is today. |
| **Overdue to leave · day 7** (red) | The planned departure has passed and the guest is still in the room. |
| **Due out today · marked CONTINUE** or **Was due out … · still in house** | The guest was due out today and is staying on. Hold the mouse over it for the explanation. |
| **Left 26/12 · 3 nights** | The guest has checked out. |
| The room status, for example **CONTINUE** | What the **Rooms status** column of the sheet shows for this guest. |
| The payment status with a cash icon: **DUE**, **PAID**, **REFUND** | **DUE** while money is owed, **PAID** when nothing is owed, **REFUND** after money was paid back, until the next payment. It is not shown while nothing has been billed or paid. |
| **LATE CHECKOUT · 14:30** | The guest checked out after the hotel's check-out time, at that time. |
| A chip with a tag icon | A tag of the room, for example **Quiet side**. |

The names and colours of the statuses are set under **Settings → Statuses**, so your hotel's words may differ.

### The stay line

- **Arrival**: the arrival date, with **expected** or **checked in** under it.
- **Leaves**: the planned departure (**planned**), or **Open · no date set** when none was given. Once the guest has left: the check-out date and time, with **after 11:00** (your check-out time) when it was a late check-out.
- **Stay**: how long the stay is. See "How the bill is worked out".
- **Rate**: the price of one night.
- **Guests**: the number of people in the room. Under it **all named**, or in amber how many are **not named**.

### How to read the notices

- Amber, **It is …, after the … check-out time.** It appears on a guest in the house once the hotel's check-out time has passed today. If the guest leaves now, it is recorded as a late check-out. The room is freed all the same and nothing extra is charged.
- Red, **This guest's row was removed from the Google Sheet without check-out information**. Somebody removed the guest's row from the hotel's Google Sheet, but nobody checked them out here. The notice says when, and who last edited the Google Sheet. If the guest has left, click **Check out…** in the notice. More in [Daily Sheet](doc:daily-sheet), "How to deal with the warning cards".

## How the bill is worked out

The left side of **The bill** lists **Room**, **Restaurant**, **Laundry**, **Other**, then **Total billed** and **Paid**. The line at the top says for which day the figures are: **figures as of …**.

- **Room** is the number of days (or nights) times the rate. It is never typed: it follows the dates and the rate of the stay.
- **Restaurant**, **Laundry** and **Other** are the charges you added, with how many there are. A charge counts from its date.
- **Total billed** is the room plus the charges.
- **Paid** is every payment dated up to that day. A refund lowers it.

How the days are counted:

- While the guest is in the house, the arrival day and the day you are looking at both count: 23/12 to 26/12 is 4 days.
- Once the guest has checked out, the check-out day is not charged: 23/12 to 26/12 is 3 nights. The minimum is 1.
- A guest expected on a later day has no room charge yet. From the arrival date the room is counted even before they are marked as arrived, although the **Room** line still says **starts on arrival**.

For a guest who is in the house with a planned departure that is today or later, on today's sheet, the bill shows **the whole planned stay**: the nights up to the planned departure. The top line then adds **the whole stay, to …**, and **Stay** reads for example **5 nights · planned to 30/12/2026 · 2 days so far**. The charges and payments are still the ones up to today.

The bill shows the stay **so far** instead (up to the day you are looking at) when:

- no planned departure was given;
- the planned departure has passed (the guest is overdue);
- the guest was due out today and is staying on (**CONTINUE**);
- you opened the guest from the sheet of another day.

The coloured block on the right is the balance:

| Block | Meaning |
|---|---|
| Red, **Amount due** | **Total billed** minus **Paid**. Under it **Paid … of …** or **Nothing paid yet**, and a bar that fills as money comes in. When the bill shows the whole stay, a second line such as **$81.00 of it due so far** gives what is due for the days up to today. |
| Blue, **In credit** | The guest has paid more than the bill. |
| Green, **Settled** | **Paid in full**: nothing is owed. |
| Grey, **Balance $0.00** | **Nothing billed yet.** |

The bar at the bottom of the panel always speaks about the stay **so far**. That is why it can say **$81.00 still to collect** while **Amount due** shows the larger amount for the whole stay.

## The Bill tab

The number on the tab is the number of charges and payments together.

### Restaurant, laundry and other charges

Each charge is one line: the kind (**Resto**, **Laundry** or **Other**), the date, what it was for, who added it and when (or **From the Google Sheet**), and the amount. The heading gives the number of charges and their sum.

::: if route:admin.sheet.charges.store "Add or remove a charge"
#### How to add a charge

![The Add a charge form above the bottom bar](shot:sheet-guest-panel-charge)

1. **Type**: **Restaurant**, **Laundry** or **Other**.
2. **Amount**: required, more than zero.
3. **Date**: the day of the charge. It starts on today. Required.
4. **What for**: optional, up to 200 characters, for example "dinner for two".
5. **Add charge** saves.

Steps:

1. Click **Add charge** in the bottom bar, or **Add charge** beside the heading. The small **+** beside **Restaurant**, **Laundry** or **Other** on the bill opens the same form with that type already chosen.
2. Fill in the form and click **Add charge**. The message reads for example **Restaurant charge added.**

The charge is on the bill at once and raises **Total billed** and what is due. You can add a charge to a guest who has already checked out, for example a restaurant bill that came in late. For a guest who is only expected, **Add charge** is not in the bottom bar: use the one beside the heading, or the **+** on the bill.

#### How to remove a charge

1. Click the **×** at the end of the charge line.
2. Confirm **Remove this … charge?**

The charge is taken off the bill. There is no edit: to correct a charge, remove it and add it again. If the charge was already on an invoice, the **Invoices** tab warns that an invoiced charge has since been removed.
:::

### Payments

Each payment is one line: how it was paid, the date, the reference, who recorded it, and the amount in green. A refund is a purple line with a minus amount. The pencil on a payment line opens **Edit payment**, for staff who may correct payments. Recording, correcting, sharing, refunding and removing payments is explained in [Payments, refunds and Quick Pay](doc:sheet-payments).

## The Guests tab

![The Guests tab with the form to add a person](shot:sheet-guest-panel-guests)

1. The **Main guest**: the person the stay is in the name of, with the email and phone if they are known.
2. Another person in the room, with the pencil to edit and the **×** to remove.
3. The **Add a person** form.

The number on the tab is the number of people in the room. It is amber when not all of them have a name.

Under the list you may read one of these notes:

- **… people not named yet.** The stay says more people are in the room than there are names. This is normal for guests that came from the Google Sheet, which only gives a number.
- **… people are named but the stay says ….** There are more names than people. Remove whoever has left.

::: if route:admin.sheet.stays.update "Add, edit or remove a person in the room"
### How to add a person

1. Click **Add a person**.
2. Choose the **Title** and type the **Name** (required). **Email** and **Phone** are optional.
3. If the email or phone belongs to a guest who is already known, a notice offers **Yes, use this guest**. It works as on the check-in form: see [Checking a guest in](doc:sheet-check-in).
4. Click **Add to the room**.

The number of **Guests** of the stay goes up when it would otherwise be lower than the number of names. A room takes at most 20 people.

### How to edit a person

1. Click the pencil on the person's line. A small form opens under it.
2. Change the title, name, email or phone and click **Save**.

Only this stay changes. The guest list under CRM is not changed from here.

### How to remove a person

1. Click the **×** on the person's line.
2. Confirm **Remove … from this room?**

The number of **Guests** goes down by one, but never below the number of people who are still named.

The main guest cannot be removed here. To change the main guest's name or contact details, use **Manage → Edit stay details**.
:::

## The Invoices tab

This tab is there when you may see or make invoices, or work with factures. The number on it is the invoices and factures together.

::: if route:admin.invoices.index | route:admin.invoices.stay-store "Invoices of the guest"
### Invoices

Each invoice the guest is on is one line: the number, the date, **Paid**, **Part paid** or **Unpaid**, and the amount. An invoice of the company says so (**on …'s invoice**). The icons at the end open or print the invoice, download the PDF, email it, or delete it. You only see the icons you may use. Only the guest's own invoices can be deleted here, not the company's. An invoice that has payments recorded against it cannot be deleted until those payments are removed.

Under the list:

- **Not invoiced yet** with an amount **at sheet prices**: the room days and charges that are on no invoice yet.
- **Everything is invoiced.** when nothing is left.
- **Invoices can be made once the guest has checked in.** for a guest who is only expected.
- A warning line when something changed after invoicing, for example the rate, the number of days or a charge.

**New invoice** opens the form to bill what is not invoiced yet: tick the room days (with **Days up to**) and the charges that go on it, check the totals, and click **Generate invoice**. For a guest of a company that is billed with one invoice per period, **Add to company invoice** takes you to the company's statement instead. Invoices have their own article: see [Invoices](doc:invoices).
:::

::: if route:admin.sheet.factures.store "Add or remove a facture"
### Factures

A facture here is a reference number kept against the guest: the number of the official receipt, as the hotel's own sheet carries it. It is a note. It does not change the bill.

How to add one:

1. Click **Add a facture**.
2. Type the **Facture no.** (required, up to 60 characters).
3. **Amount** is optional. **Issued on** starts on today. **Note** is optional (up to 255 characters).
4. Click **Add facture**.

To remove one, click the **×** on its line and confirm **Remove facture …?**

The facture numbers are shown under the guest's name on the sheet (when **Compact rows** is off), and the search of the sheet finds them.
:::

## The Manage tab

![The Manage tab with Edit stay details opened](shot:sheet-guest-panel-manage)

1. **Edit stay details**: the name, contact details, company, number of guests, dates, rate and notes.
2. **Move to another room**.
3. **Door key card**.
4. **Send to Google Sheet**.
5. **Room moves**: every room change of this stay, with the date, the two rooms, the reason and who did it. It is only there when the guest has moved.
6. **Remove this stay**.

You only see the parts you may use. Click a heading with an arrow to open or close it.

::: if route:admin.sheet.stays.update "Edit stay details"
### How to edit the stay

1. Open **Manage** and click **Edit stay details**. The link **Manage → Edit stay details** under the charges on the **Bill** tab brings you here too.
2. Change what is needed:
   - **Title** and **Guest name** (required). The name is saved with capital first letters.
   - **Email**, **Phone** and **Special requests**: optional. A notice appears when the email or phone belongs to a guest who is already known.
   - **Company**: see below.
   - **Guests**: 1 to 20. It cannot be lower than the number of people named on the **Guests** tab.
   - **Arrival** (required) and **Planned departure** (optional, not before the arrival).
   - **Rate per night** (required).
   - **Notes**: up to 500 characters.
3. Click **Save changes**. The message reads **Stay saved.**

Things to know:

- Changing the **rate** or the **dates** recalculates the whole stay, from the first day. The rate is one rate for the whole stay: it cannot be different for some of the nights.
- To keep a guest longer, change **Planned departure**. This is also how you clear **OVERDUE**.
- The **Room** cannot be changed here. Use **Move to another room**, which keeps the reason.
- The dates are refused when the room is taken by another guest for those dates. The message names that guest.
- These details belong to this stay. The guest list under CRM is not changed.
- For a guest who has already left, the check-out date itself is corrected on the room's history page: see [Room history](doc:sheet-room-history).
:::

::: if perm:sheet.edit_company "Change or remove a guest's company"
### The company of a guest

Anyone who may edit a stay can give a company to a guest who has none. Changing the company, or setting it back to **Individual (no company)**, needs this extra permission. Without it the **Company** box is greyed out as soon as a company is set.
:::

::: if route:admin.sheet.stays.move "Move to another room"
### Move to another room

Opens the form to put the guest in another room. The stay continues: the days, charges and payments stay as they are. See [Check-out, moves and merges](doc:sheet-checkout-moves).
:::

::: if route:admin.sheet.stays.key-cards "Door key card"
### Door key card

This part is there once Door cards is live at your hotel. Click **Card issued** to see the newest key cards (up to 8) of this room that still work or were made from 3 days before the guest's arrival: the card number, whether it still works, the door, when it was issued and by which login of the door-lock program, from when to when it is valid, and when it was switched off. It only shows; nothing here changes a card. More in [Door cards](doc:door-cards).
:::

::: if route:admin.sheet.stays.send-to-sheet "Send a guest to the Google Sheet"
### Send to Google Sheet

**Send now** writes this guest's row to the hotel's Google Sheet right away and replaces what the Google Sheet shows for that room. You are asked to confirm. While sending is set to Preview, the button reads **Preview send** and only lists what would be written. While sending is switched off, the button is greyed out and the line beside it says why.
:::

::: if route:admin.sheet.stays.update & route:admin.sheet.stays.destroy "Remove this stay"
### Remove this stay

Deletes a stay that was entered by mistake. It is only possible while the stay has no charges, payments, factures or invoices. See [Check-out, moves and merges](doc:sheet-checkout-moves).
:::

::: if route:admin.sheet.rooms.history "The History tab and the Room history link"
## The History tab

**What happened on this stay** lists, newest first, what people did to this guest in the system and what the Google Sheet changed: the date and time, who did it, a label (**Added**, **Removed**, **Changed**, **Moved**, **Checked in**, **Checked out**, **Reopened**, **Status**, **Corrected**, **Sent**) and a sentence that says what. For a change to the stay, a small line gives the value before and after. The last 60 entries are shown.

**Open in History** under the list opens the same entries in the History page, if you may use it.

With this permission the room number and the words **Room history** at the top of the panel are links to everyone who has stayed in the room: see [Room history](doc:sheet-room-history).
:::

## The bar at the bottom

The bar is always in view. On the left it says where the money stands; on the right are the buttons for this moment.

| The guest is | The bar says | Buttons |
|---|---|---|
| Expected | **Arrives today** or **Expected …**, with the number of guests, the rate and any amount **paid ahead** | **Record payment**, **Guest has arrived** |
| In the house and owes money | **… still to collect** · **Collect it before check-out** | **Add charge**, **Record payment**, **Check out…** |
| In the house and has paid more | **In credit …** · **Paid more than the bill so far** | the same |
| In the house and has paid | **Paid in full** · **Ready to check out** | the same |
| Checked out | **… left owing**, **In credit …** or **Left and settled**, with the check-out date and time | **Add charge**, **Record payment**, **Undo check-out** |

Each button needs its permission, so you may see fewer. Where to read on:

- **Guest has arrived**: [Checking a guest in](doc:sheet-check-in).
- **Record payment**: [Payments, refunds and Quick Pay](doc:sheet-payments).
- **Check out…** and **Undo check-out**: [Check-out, moves and merges](doc:sheet-checkout-moves).

## Who can do it

Permissions are ticked per person under **System → Staffs**. Unless another row is named, they are in the **Daily Sheet** row.

| Action | Permission on the Staffs form |
|---|---|
| Open the panel and read the bill, the people and the payments | Daily Sheet → **View** |
| **Add charge**, remove a charge | **Add and remove charges** |
| **Record payment**, open a proof | **Record payments** |
| Correct a payment (the pencil) | **Edit payments**; for a company payment, Company Statements → **Edit company payments** |
| Remove a payment | **Delete payments** |
| **Refund** | **Refund payments** |
| Share a payment between rooms | **Split payments between rooms** |
| Add, edit or remove a person; **Edit stay details** | Daily Sheet → **Edit** |
| Change or clear a company that is already set | **Change or remove a guest's company** |
| **Add a facture**, remove a facture | **Add and remove factures** |
| See the invoices of the guest | Invoices → **View** |
| **New invoice** | Invoices → **Invoice daily-sheet guests** |
| **Move to another room** | **Move a guest to another room** |
| **Card issued** | **See Door cards** |
| **Send now** / **Preview send** | **Send a guest to the Google Sheet** |
| **Guest has arrived**, **Check out…**, **Undo check-out** | **Change room status** |
| **Remove this stay** | Daily Sheet → **Edit** and **Delete** |
| The **History** tab and the **Room history** link | Daily Sheet → **History** |
| The **Report a problem** link | **Report a problem** (row **Engineering**) |

## Problems and fixes

### Why does the bottom bar show a smaller amount than Amount due?

For a guest with a planned departure, **Amount due** is for the whole planned stay. The bar counts the stay so far, up to today. The line **… of it due so far** in the red block is the same figure as the bar.

### Why does the bill show fewer days after check-out?

While the guest is in the house, today counts as a day. Once they have left, the check-out day is not charged, so the room line goes from days to nights (for example from 4 days to 3 nights) and what is due goes down by one night.

### Why is a tab missing?

- **Invoices**: you may neither see invoices nor work with factures.
- **Manage**: you have none of its permissions and the guest has never moved rooms.
- **History**: you do not have Daily Sheet → **History**.

### Why can't I change the company?

A company is already set and you do not have **Change or remove a guest's company**. The line under the box says so. Anything else you change in the form is still saved.

### Why can't I lower the number of guests?

The message **… people are named on this stay. Remove one under "Guests in this room" first.** means there are more names than the number you typed. Remove a person on the **Guests** tab, then lower the number.

### Why were my new dates refused with "Room … is taken by …"?

Another guest has the room for dates that overlap the new ones. The message gives the name and the dates. Move one of the two guests to another room, or choose other dates.

### Why does it say "The arrival date cannot be after the check-out date."?

The guest has already left and the arrival you typed is later than the day they checked out.

### Why are the Email and Phone boxes empty although the guest has them?

You are not allowed to see guests' emails and phone numbers. The boxes then show the hidden value in grey with **(hidden, leave blank to keep)**. Leave them empty and the stored details are kept.

### Why did adding a person fail with "A guest with this email already exists"?

That email belongs to a guest in the guest list. Click **Yes, use this guest** in the notice, change the email, or leave it blank.

### Why is there no Add charge button?

You do not have **Add and remove charges**. For a guest who is only expected, the button is not in the bottom bar: use **Add charge** beside the heading on the **Bill** tab.

### Why is there no Card issued button?

Door cards is not live at your hotel yet, or you do not have **See Door cards**. If the button is there and it says **No BTLock door of this room has been confirmed yet**, the room has not been matched to a door: see [Door cards](doc:door-cards).

### Why is Send to Google Sheet greyed out?

Sending to the Google Sheet is switched off. It is switched on under **Client Sheet → Excel data**: see [Excel data and Google Sheet](doc:excel-data).

### Why can't I remove a stay?

The message **This stay has charges, payments, factures or an invoice.** means something is recorded on it. Remove those first, or check the guest out instead.
