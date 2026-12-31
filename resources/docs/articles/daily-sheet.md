---
title: Daily Sheet
group: Client Sheet
order: 10
icon: bi-grid-3x3-gap
summary: Who is in which room on a day, what each guest owes, and the starting point for everything you do for a guest.
access: route:admin.sheet.index
pages: admin.sheet.index
---

## What it is for

The Daily Sheet shows every room of the hotel for one day: who is in it, since when, what has been billed, what has been paid and what is still due. It opens on today. From here you check guests in and out, record payments, open a guest's panel and print the hand-over list.

You find it in the sidebar under **Client Sheet → Daily Sheet**.

This article explains the screen itself. The longer tasks have their own articles:

- [Check a guest in](doc:sheet-check-in): the **New check-in** form, field by field.
- [The guest panel](doc:sheet-guest-panel): everything that opens when you click a guest.
- [Payments](doc:sheet-payments): recording money on a row or with **Quick Pay**.
- [Check-out and room moves](doc:sheet-checkout-moves): a guest leaves or changes rooms.
- [Hand over](doc:sheet-hand-over): the lists printed for the next shift.
- [Room history](doc:sheet-room-history): everyone who has stayed in a room.

## The screen at a glance

![The top of the Daily Sheet with its buttons, counters, floor map and filters](shot:daily-sheet-overview)

1. **Today** tells you that you are looking at today. On any other day it reads **Looking back**. The line under the title gives the hotel name and the date in full.
2. The action buttons: **New check-in**, **Quick Pay**, **Hand over** and **Door cards**. You only see the ones you are allowed to use, and the first three only on today's sheet.
3. The date box with the **Previous day** and **Next day** arrows. See "How to look at another day".
4. **Display**: how the sheet looks for you. See "How to change how the sheet looks".
5. A warning card. It only appears when something needs sorting out. See "How to deal with the warning cards".
6. The counters for the whole hotel: **Rooms occupied**, **Check-in**, **Check-out**, **Billed**, **Paid** and **Still due**. See "How the counters at the top are worked out".
7. **Views**: your own saved sets of filters. See "How to save a view".
8. The **Floor map**: one small tile per room, coloured by what is happening in it.
9. The quick filters (chips), each with the number of rows it would show.

Below these come the building tabs, the search box and filters, and the table with one row per guest.

## How to look at another day

1. Click the **Previous day** or **Next day** arrow, or click the date box and pick a date. The sheet reloads by itself.
2. The pill beside the title changes to **Looking back** and a **Today** button appears next to the arrows. Click **Today** to return.

On another day the sheet shows that day as it was (or will be): the days, charges and payments are counted up to that day only. Your filters stay as they are when you change the date.

A day other than today is mainly for reading:

- **New check-in**, **Quick Pay** and **Hand over** are not shown. In place of **New check-in** you read **Check-ins: open today**.
- The status in the **Rooms status** column is a plain label, not a menu.
- Empty rooms have no **Check in** button.

You can still click a guest to open the panel. The panel's buttons and the cash icon on a row also work there, and they show the amounts of that day, so check which day you are on before you act.

## How the counters at the top are worked out

The counters always cover the whole hotel, every building, whatever you have filtered below.

::: if perm:sheet.kpi_rooms "The room counters (Rooms occupied, Check-in, Check-out)"
- **Rooms occupied**: the rooms that have a guest in them on that day, out of all rooms of the hotel (for example **14 / 24**). A room counts when its guest arrived that day and is checked in, is staying on, is due out that day but has not left yet, or is overdue. It does not count when the guest has already left, or is expected but has not arrived. A room counts once, even with two guests' rows on it. Blocked rooms are part of the total.
- The line under it is the number of **guests** (all the people in those rooms). With more than one building, a second line gives the rooms occupied in each building.
- **Check-in**: guests whose arrival date is that day and who have really arrived. Guests who are only expected are not counted. Clicking the card switches on the **Check-in** chip.
- **Check-out**: guests due out that day who have not left yet (not those whose row has been moved to CONTINUE), plus guests who checked out that day. Clicking the card switches on the **Check-out** chip.
:::

::: if perm:sheet.kpi_money "The money counters (Billed, Paid, Still due)"
- **Billed**: the **Total** of every guest on that day's sheet added up: room plus extras up to that day. Guests who left that day and guests who are expected are included.
- **Paid**: all payments of those guests dated up to that day.
- **Still due**: what the guests who owe money owe, added up. Guests who have paid too much do not reduce it: their amount is shown separately underneath as **+ … in credit**. Clicking the card switches on the **Due** chip.
:::

## How to read the floor map

![The floor map with one tile per room](shot:daily-sheet-floor-map)

1. The colour key.
2. Green, **In house**: a guest is staying in the room.
3. Amber, **Leaves today**: the guest's planned departure is that day and they have not left yet. The tile says **leaves**.
4. Red, **Problem**: **overdue** (the planned departure has passed and the guest is still in the room) or **no show** (a guest was expected on an earlier day and was never checked in).
5. Blue, **Arriving**: the arrival date is that day. **arrives** means the guest is already checked in; **expected** means they have not been checked in yet.
6. Striped grey, **Blocked**: the room is out of use. Plain grey is **Empty**.

More about the map:

- It shows every room of the building you chose (or of all buildings), floor by floor. A room whose guest has checked out that day is shown as empty.
- Hold the mouse over a tile to read the room, guest, company and what is wrong, if anything.
- Click a tile to jump to that room's row in the table; the row flashes. If the row is not in the table at that moment, the guest's panel opens instead.
- When you filter or search, the rooms that do not match fade. Clicking a faded tile that has a guest opens the guest's panel.
- You can hide the map under **Display**.

::: if perm:sheet.map_amounts "Amounts on the floor map"
A green tile also shows the amount the guest still owes, rounded (for example **$894**, or **$1.5k** for 1,500), and the tooltip gives the exact amount. Without this permission the tiles show only the room and its state.
:::

## How to find a room or a guest

![The quick filters, building tabs, search and the table](shot:daily-sheet-table)

1. The quick filters (chips).
2. The building tabs. They only appear when the hotel has more than one building. The number on a tab is the rooms occupied in that building. **All buildings** shows them together.
3. The search box and the **All companies**, **All floors** and **Any room type** lists.
4. The column headings. Click one to sort.
5. A floor heading. Click it to fold the floor away or open it again.
6. One guest is one row. Click anywhere on the row to open the guest's panel.
7. The room status of the guest.
8. The row buttons.
9. A blocked room, with the reason it is blocked.
10. The totals of the floor.

### The quick filters

Click a chip to show only those rows. Click it again, or click **All**, to switch it off. A chip that would show nothing is faded. The numbers follow the building, search, company, floor and room type you have chosen. A guest who has already checked out today is listed only under **Check-out** (or when you search), not under **Due** or **In credit**.

| Chip | What it shows |
|---|---|
| **All** | Every guest row, plus every room without a guest. |
| **Needs action** | Guests who need someone to do something: expected today and not checked in yet, not arrived, leaving today, or overdue. |
| **Due** | Guests who still owe money. |
| **Check-out** | Guests leaving today who are still in the room, and guests who have already checked out today. |
| **Check-in** | Guests who arrived today and guests who are expected today. |
| **Continue** | Guests who are staying on, including overdue guests. |
| **In credit** | Guests who have paid more than they were billed. |
| **Empty** | Rooms with no guest that are not blocked. |
| **Auto continued** | Only on today's sheet, and only if the hotel has switched this on (see "Problems and fixes"): guests due out today whom the sheet moved to CONTINUE by itself after the check-out time. |

### Search and the lists

- **Search**: start typing and the sheet filters by itself. It looks in the room number, the room type, the guest's name, the names of the other people in the room, the company and the facture numbers. Type **individual** to find guests without a company, **empty** for empty rooms and **blocked** for blocked rooms. While you search, guests who checked out that day and empty rooms are listed too.
- **All companies**: pick one company, or **Individuals** for guests without a company.
- **All floors**: one floor only. It appears when there is more than one floor.
- **Any room type**: rooms with one room type. It appears when room types have been set up under Buildings & Rooms.
- **Clear** appears as soon as something is filtered and shows everything again.

If nothing fits, the table says **Nothing matches** with a **Show everything** button.

### Sorting

Click a column heading once to sort from low to high, again for high to low, and a third time to remove the sorting. A yellow bar above the table says how the sheet is sorted and has a **Clear sort** button. Rooms without a guest always come last. Normally each floor is sorted on its own; to sort all floors as one list, switch on **Merge floors when sorting** under **Display**.

## How to read the table

Each guest has one row. A room can have two rows on the same day. The row has a light tint in the colour of its room status and a coloured edge on the left in the colour of its company.

| Column | What it shows |
|---|---|
| **Room** | The room number. If you may see History, it is a link to the room's history. With Door cards live, on today's sheet, a small key chip under it shows when the guest's key card was made, or **no card**. |
| **Guest** | The guest's name, and **· 2 guests** when more than one person is in the room. **with …** lists the other people. A small arrows icon means the guest was moved from another room; a speech-bubble icon means there is a note. Hold the mouse over either to read it. |
| **Company** | The company that pays, or **Individual**. |
| **Stay** | The arrival date, an arrow, then the day you are looking at (or the check-out date once the guest has left), and the number of days, for example **4 d**. |
| **Rent** | The rate for one night. |
| **Total** | Room plus extras up to that day. Room is the number of days times the rent. |
| **Extras** | Restaurant, laundry and other charges added together. |
| **Paid** | The payments dated up to that day. |
| **Due** | **Total** minus **Paid**. Red: money is still owed. Green **$0.00**: fully paid. Blue with a minus sign: the guest has paid too much (a credit). |
| **Rooms status** | Where the guest stands: see "How to change a room's status". A short line under it says what is wrong, for example **Should have left 25 Dec · 1 d ago** or **Expected 24 Dec, not arrived**. |

How the days are counted: while a guest is in the house, the arrival day and the day you are looking at both count, so 23/12 to 26/12 is 4 days. Once a guest has checked out, the check-out day is not counted, with a minimum of 1 day.

Under each floor, the totals row gives **Rooms occupied**, **Pax** (people) and the sums of **Total**, **Extras**, **Paid** and **Due** for the rows shown. The last line of the table gives **… stays shown · … rooms occupied · Pax …** and the sums of **Total**, **Paid** and **Due** for everything shown. In these sums **Due** only adds up what is owed; credits are not taken off.

At the very bottom, click **Movement since …** to open a small table for the cash-up. It compares the day (**Total**) with the day before (**Opening**) and shows the **Difference** for Room, Resto, Laundry, Other, Paid and Amount due, for the whole hotel. Here **Amount due** does take credits off.

### The row buttons

- **Open** (three dots): opens the guest's panel, the same as clicking the row. See [The guest panel](doc:sheet-guest-panel).

::: if route:admin.sheet.payments.store "Record a payment from a row"
- **Record a payment** (the cash icon): opens the payment form for that guest. The icon is only on rows where something is still due, or where one of the guest's invoices is still waiting for money. See [Payments](doc:sheet-payments).
:::

::: if route:admin.sheet.stays.send-to-sheet "Send a guest to the Google Sheet"
- **Send** (the cloud icon): writes this guest's whole row to the hotel's Google Sheet now, replacing what the sheet shows for that room. You are asked to confirm first. The icon is only there while sending to the Google Sheet is set to Preview or On. In Preview nothing is written.
:::

::: if route:admin.sheet.stays.store "Check in from an empty room"
- **Check in**: on the row of an empty room, on today's sheet. It opens the check-in form for that room. Blocked rooms do not have it. Empty rooms are only listed when you switch on **Show empty rooms** under **Display**, click the **Empty** chip, or search.
:::

## The buttons at the top

::: if route:admin.sheet.stays.store "New check-in"
**New check-in** opens the check-in form with a map of the free rooms, so you can pick any room. It is only on today's sheet. See [Check a guest in](doc:sheet-check-in).
:::

::: if route:admin.sheet.payments.store "Quick Pay"
**Quick Pay** lets you record a payment by picking the room that is paying, without looking for the row first. It is only on today's sheet. See [Payments](doc:sheet-payments).
:::

::: if route:admin.sheet.handover.list "Hand over"
**Hand over** opens the lists to print for the next shift, with your name and a signature line. It is only on today's sheet. See [Hand over](doc:sheet-hand-over).
:::

::: if route:admin.sheet.door-cards.index "Door cards"
**Door cards** opens the page that compares the key cards of the door-lock program with the guests on the sheet. An amber number on the button is the number of warnings waiting there. The small pill on the button is the connection to the front-desk PC that reads the cards: **Live**, **Connected**, **Waiting**, **Offline** or **Error**. It appears once a reader is connected; until Door cards is switched live, only the people who set it up see it. Hold the mouse over it for the details. The download button beside it is only for the people who set Door cards up.
:::

::: if route:admin.sheet.sync "The Sync icon"
When the hotel's Google Sheet is connected, a small round icon with two arrows sits beside the **Today** pill. Hold the mouse over it to read when the Google Sheet was last read. Click it to read the Google Sheet again right now. The icon turns amber when the last sync failed; the hover text gives the reason, and a click tries again.
:::

When the Google Sheet is connected, the line under the title can also say who last edited the Google Sheet and when. The open page checks every few seconds whether a sync has changed something and updates the rows by itself, with a short message such as **Updated from the Google Sheet: 2 rooms**. It waits while you have a guest panel, a form or a status menu open.

::: if route:admin.sheet.stays.status "Change a room's status"
## How to change a room's status

![The Room status menu opened on a guest who leaves today](shot:daily-sheet-room-status)

1. The status of the guest. On today's sheet, click it to open the menu.
2. The **Room status** menu. The status the guest has now is ticked. A greyed status cannot be chosen, and the small line under it says why.

What each status does:

| Status | What happens when you pick it |
|---|---|
| **CHECKIN** | The expected guest has arrived and is now in the house. |
| **CONTINUE** | The guest is staying on. On a guest due out today, the row says CONTINUE for today only: the planned departure does not move, so the row shows OVERDUE tomorrow unless you change the date on the guest. On a guest who has checked out, it undoes the check-out. |
| **CHECKOUT** | The guest leaves today and the stay is closed. If money is still due, you are asked to confirm first and the amount is shown. |
| **LATE CHECKOUT** | The same as CHECKOUT, marked as a late check-out. The room is freed and nothing extra is charged. |
| Any other status | A status your hotel has added. It is a label only: it does not move the guest. |

When nobody has picked a status, the sheet works it out from the dates: **CHECKIN** on a guest who arrives today, **CHECKOUT** on a guest due out today, **OVERDUE** when the planned departure has passed, **NOT ARRIVED** when an expected guest was never checked in, and **CONTINUE** for everyone else. **OVERDUE** and **NOT ARRIVED** cannot be picked from the menu. A guest showing **CHECKOUT** because they are due out today has not left yet: pick **CHECKOUT** to check them out.

A room without a guest shows **EMPTY**, or **BLOCK** when it is blocked. On today's sheet, if you may check guests in, clicking **EMPTY** offers **Check in a guest**. Rooms are blocked and unblocked under Buildings & Rooms. [Engineering](doc:engineering) can block a room too, when a reported problem means it cannot be sold: the reason then starts with **Engineering:**, and the room is freed when the job is finished or cancelled.

The names and colours of the statuses are set under **Settings → Statuses**, so your hotel's words may differ from the ones above.

More on leaving and moving: [Check-out and room moves](doc:sheet-checkout-moves).
:::

## How to save a view

A view is a set of filters with a name, for example one company's guests who still owe money. Only you see your views.

1. Set the building, chip, search, lists and sorting the way you want them.
2. In the **Views** line, click **Save this view**. The button appears as soon as something is filtered or sorted.
3. Type a **Name** (up to 40 characters) and click **Save view**. The line under the name box says what is being saved. A name you have already used replaces the older view.

After that:

- Click a view's name to open it. The date is not part of a view: it opens on the day you are looking at.
- While a view is open, any filter or sorting you change is kept in that view automatically. **Save as new view** makes a copy under another name.
- **Everything** is the sheet without a view. It also remembers the filters you last used with it.
- Click the **×** beside a view's name to delete it. You are asked to confirm.
- You can keep up to 20 views.

## How to change how the sheet looks

![The Display menu](shot:daily-sheet-display)

Click **Display**. The switches are saved for you as you change them and follow you to every device.

1. **Floor map**: show or hide the floor map.
2. **Compact rows**: lower rows, so more fit on the screen. The small second lines are hidden: the planned departure (**plans …**) in the **Stay** column, the facture numbers under the guest, and the words **paid** or **credit** under **Due**. Switch it off to see them.
3. **Show resto, laundry and other separately**: three columns in place of **Extras**.
4. **Show empty rooms**: list the rooms without a guest in the table too. Blocked rooms are listed with it off too.
5. **Merge floors when sorting**: when you sort by a column, all floors become one list, without floor headings or floor totals. With **Compact rows** off, each room says which floor it is on. Off: each floor is sorted on its own.
6. **Expand floors** and **Collapse floors**: open or fold away all floors at once. Which floors are folded is remembered on the computer you are using, not on your account.

## How to deal with the warning cards

::: if perm:sheet.sync_warnings "Rows removed from the Google Sheet"
An amber card, **… rows were removed from the Google Sheet without check-out information**, lists guests whose row disappeared from the hotel's Google Sheet although nobody checked them out. Here they are still in their room. For each guest, do one of these:

- **Moved**: the guest changed rooms. Pick the room they are in now. You need the permission to move guests.
- **Merge into …**: shown when the sheet has the same guest in another room and you may move guests. It joins the two records into the one in that room. If the two rooms show different amounts, the card tells you to open the guest and use **Move** instead.
- **Open guest**: opens the guest's panel, for example to check them out if they have left.
- **Dealt with**: closes the warning. The guest stays in the room until you check them out. You need the permission to change room statuses.

Putting the row back in the Google Sheet also settles it. The card lists up to 8 guests at a time.
:::

::: if super "Guests in more than one room"
A blue card, **… guests are in more than one room**, lists guests who are on the sheet twice with the same name, company and arrival date. Click the room that is the final one. If the rooms show different amounts, first pick in the **Amounts differ…** list whether it is the same money or extra money to add together. The other room becomes empty and its charges, payments, factures, notes and people are carried over. Only the super admin sees this card.
:::

## Who can do it

Permissions are ticked per person under **System → Staffs**, in the **Daily Sheet** row. The super admin can do everything. A new permission is not given to anyone until it is ticked.

| Action | Permission on the Staffs form |
|---|---|
| Open the Daily Sheet, change the day, filter, sort, save views, use **Display**, open a guest | Daily Sheet → **View** |
| **New check-in**, **Check in** on an empty room | Daily Sheet → **Create** |
| Use the **Rooms status** menu | **Change room status** |
| **Record a payment** on a row, **Quick Pay** | **Record payments** |
| **Hand over** | **Print the hand-over list** |
| **Door cards** button and the key chips under room numbers | **See Door cards** |
| Download the Door cards reader | **Set up Door cards** |
| The Sync icon | **Use the Sync icon** |
| **Send** on a row | **Send a guest to the Google Sheet** |
| **Rooms occupied**, **Check-in**, **Check-out** counters | **See the room counts** |
| **Billed**, **Paid**, **Still due** counters | **See billed, paid and due** |
| Amounts on the floor map | **See amounts on the floor map** |
| The amber removed-rows card | **See removed-row warnings** |
| **Moved** and **Merge into …** on that card | **Move a guest to another room** |
| **Dealt with** on that card | **Change room status** |
| Room number as a link to the room's history | Daily Sheet → **History** |
| The blue "more than one room" card | Super admin only |

## Problems and fixes

### Why is a room shown as occupied?

A room counts as occupied while a guest on it is checked in and has not been checked out, whatever the dates say. An overdue guest still occupies the room. If the guest has really left, check them out: see [Check-out and room moves](doc:sheet-checkout-moves). A guest who is only expected does not make the room occupied, but the room still has their row and a blue tile on the map.

### Why is a guest who left today not in the list?

Once a guest is checked out, the room is shown as empty and the guest leaves the normal list. Click the **Check-out** chip, or search for the guest, to see the row again.

### Why can't I see the empty rooms?

**Show empty rooms** under **Display** is off. Switch it on, click the **Empty** chip, or search for the room number. This is also why clicking an empty room on the floor map sometimes does nothing: its row is not in the table.

### Why is the New check-in, Quick Pay or Hand over button missing?

Either you are not looking at today (click **Today**), or you do not have the permission: see "Who can do it".

### Why is there no payment icon on a row?

The cash icon only appears when the guest still owes something or one of their invoices is still waiting for money. A guest who has paid in full or is in credit has no icon, unless an invoice is still waiting. To take a payment in advance, open the guest's panel. Without the **Record payments** permission the icon is never shown.

### Why can't I click the room status?

The menu only opens on today's sheet and only with the **Change room status** permission. **BLOCK** is never a menu.

### Why is a status greyed out in the menu?

The line under the greyed status says why:

- **Already checked in**: CHECKIN is only for a guest who is expected.
- **Not arrived yet**: an expected guest must be checked in before CONTINUE, CHECKOUT or LATE CHECKOUT.
- **Planned departure … has passed: change the date on the guest**: CONTINUE cannot keep an overdue guest. Open the guest and change the planned departure.
- **Already left**: a label cannot be put on a guest who has checked out.

### Why does a guest show OVERDUE again although I picked CONTINUE yesterday?

CONTINUE on a guest who is due out today only covers that day. It never moves the planned departure. The next day the date has passed, so the row is OVERDUE. Open the guest and change the planned departure to keep them.

### Why did a guest who was leaving today change to CONTINUE by itself?

If the hotel has switched on **Daily Sheet: show guests who are still in after check-out time as CONTINUE** under **Settings → Pricing → Stay times**, a guest who is due out today and still in the house after the check-out time plus the hotel's grace time is shown as CONTINUE, with the note **Was due out … · still in house**. The open page shows the message **Past check-out time: … rooms** when this happens. The **Auto continued** chip lists these guests. Nothing is changed on the guest: tomorrow the row is OVERDUE unless the date is changed.

### Why does the Check-in counter show a smaller number than the Check-in chip?

The counter only counts guests who have really arrived today. The chip also lists guests who are expected today and not checked in yet. The counter is also for the whole hotel, while the chip follows the building and filters you chose.

### Why do the totals under the table differ from the counters at the top?

The counters are for the whole hotel. The floor totals and the last line of the table only add up the rows shown, so they follow the building tab, the chips and the other filters. **Still due** and the **Due** totals never subtract credits.

### Why is a guest not OVERDUE when I look at a past day?

OVERDUE and the automatic CONTINUE are only worked out on today's sheet. On another day such a guest shows CONTINUE.

### Why are some rooms faded on the floor map?

They do not match the filters or the search. Click **Clear**, or the **All** chip, to bring them back.

### Why did my filters stay after I came back to the page?

The sheet remembers the filters you last used, for **Everything** and for each view. Click **Clear** to remove them.

### Why does a floor show only its heading and totals?

The floor is folded. Click the floor heading, or **Display → Expand floors**.

### Why can't I save another view?

You already have 20 views. Delete one with its **×** first.
