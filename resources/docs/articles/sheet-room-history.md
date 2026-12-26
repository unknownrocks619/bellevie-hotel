---
title: Room history
group: Client Sheet
order: 70
icon: bi-clock-history
summary: Everyone who has stayed in one room, what each stay was billed and paid, and how to correct a guest who has already left.
access: route:admin.sheet.rooms.history
pages: admin.sheet.rooms.history
---

## What it is for

Room history is one page per room. It lists every guest who has stayed in that room, with the dates, the rate, what was billed, what was paid and what is still due. Use it to answer "who was in room 204 last month?", to see how well a room sells, and to correct the dates or the total of a guest who has already checked out.

There is no sidebar entry for it. You open it from a room:

- On the [Daily Sheet](doc:daily-sheet), click the room number in the **Room** column.
- In [the guest panel](doc:sheet-guest-panel), click the room number or **Room history**.
- Under [Buildings and rooms](doc:buildings-rooms), click a room and then **History**.

## The screen at a glance

![The history page of one room](shot:sheet-room-history-page)

1. The counters for this room. See "How the counters are worked out".
2. **Right now**: who is in the room today, or since when it has been empty.
3. The filters: search, company, status and dates.
4. The list of stays, newest first. Click **Guest**, **Company**, **Stay**, **Days**, **Total**, **Paid** or **Due** to sort by that column.
5. **Edit** corrects a guest who has already left. It is only on checked-out stays.
6. **CSV** downloads the list.

Under the title you see the building and floor, the room's tags and its usual rate. A **Blocked** pill shows when the room is blocked.

### Right now

- **In the room** names the guest who is in the room today, their company, the arrival date and the planned departure. Click the name to open that guest on the Daily Sheet.
- **Empty** tells you since which date, and who the last guest was. A room nobody has stayed in says **never used**.
- **Next** names the guest who is booked to arrive, when there is one.

::: if route:admin.sheet.stays.store "Check in a guest from this page"
When the room is empty and not blocked, **Check in a guest** opens the Daily Sheet with the check-in form for this room. See [Checking a guest in](doc:sheet-check-in).
:::

### The columns

| Column | What it shows |
|---|---|
| **Guest** | The guest's name, **with …** for the other people in the room, and the facture numbers. |
| **Company** | The company that pays, as a link to its [statement](doc:company-statements), or **Individual**. |
| **Pax** | The number of people. |
| **Stay** | Arrival date, an arrow, then the check-out date. A guest still in the house shows **plans** and the planned departure. |
| **Days** | The days billed so far. |
| **Rate** | The rate for one night. |
| **Total** | Room plus extras. When there are extras, a small line splits it: **room … + extras …**. |
| **Paid** | Everything paid on the stay. |
| **Due** | **Total** minus **Paid**. The word **credit** under the amount means the guest paid too much. |
| **Status** | **In house**, **Checked out**, **Reserved** or **Cancelled**. |

The list shows 25 stays per page. All figures are as of today.

## How the counters are worked out

- **Guests**: the number of different guests, with the number of stays and the month of the first one.
- **Days used**: the days of all the listed stays added together, with the average length of a stay.
- **Last 12 months**: on how many of the last 365 days the room was occupied, as a number and a percentage. This counter always looks at every stay. The filters do not change it.
- **Billed**, **Paid** and **Still due**: the totals of the stays in the list below.

All counters except **Last 12 months** follow the filters.

## How to find a stay

1. Type in **Search**. It looks in the guest's name, the other people in the room, the company and the facture number.
2. Or choose a **Company** (**Any**, **Individual**, or one company).
3. Or choose a **Status**: **All stays**, **In house**, **Checked out**, **Reserved** or **Cancelled**. **All stays** leaves cancelled stays out. Choose **Cancelled** to see them.
4. Or give **Stayed from** and **Stayed until** to see who was in the room between two dates.
5. Click **Filter**. **Clear** shows everything again.

::: if route:admin.sheet.rooms.history.csv "Download the list (CSV)"
## How to download the list

Click **CSV** at the top right. The file holds every stay that matches the filters, on all pages, and opens in Excel.
:::

::: if route:admin.sheet.stays.checkout-details "Correct a guest who has already left"
## How to correct a guest who has already left

Use this when a checked-out guest was recorded with the wrong dates or the wrong total. Guests who are still in the house are corrected with **Edit** in [the guest panel](doc:sheet-guest-panel) instead.

![The Edit checked-out guest dialog](shot:sheet-room-history-edit)

1. **Check-in**: the arrival date.
2. **Check-out**: the day the guest left. It cannot be after today or before the check-in.
3. **Days**: follows the two dates. If you change the days, the check-out date moves.
4. **Total**: the whole amount of the stay, room and extras. If you type a new total, the daily rate changes to fit.
5. **Daily rate that will be recorded** shows the rate that results, and **Extras already charged (not changed)** shows the extras, which this dialog never touches.
6. **Save changes** saves the correction.

To make the correction:

1. Open the room's history and find the stay. Its status must be **Checked out**.
2. Click **Edit** at the end of the row.
3. Change the dates, the days or the total.
4. Check **Daily rate that will be recorded**.
5. Click **Save changes**.

How the figures hang together:

- Days are counted the hotel way: the check-out day is not a day. 15/12 to 16/12 is 1 day. A stay is never less than 1 day.
- The room amount is days times the daily rate. The total is the room amount plus the extras.
- When you type a total, the daily rate becomes (total minus extras) divided by the days, rounded to cents. The saved total can therefore differ by a few cents from what you typed.

The change is kept in History with your name.
:::

::: if history:sheet "The History tab"
## How to see who changed what

Click the **History** tab under the title. It lists the changes made to this room and its stays: who made them and when.
:::

## Who can do it

| Action | Permission on the Staffs form |
|---|---|
| Open a room's history, filter and sort it | Daily Sheet → **History** |
| **CSV** | **Download room history (CSV)** |
| **Edit** on a checked-out stay | **Edit checked-out guest details** |
| **Check in a guest** | Daily Sheet → **Create** |

The super admin can always do all of this.

## Problems and fixes

### Why is the room number on the Daily Sheet not a link?

You do not have Daily Sheet → **History**. Ask the super admin.

### Why is there no Edit button on a stay?

**Edit** only appears on a stay that is **Checked out**, and only if you have the **Edit checked-out guest details** permission. A guest still in the house is changed from the Daily Sheet.

### Why does a stay say "Invoiced" with a lock?

The stay is on an invoice, so its dates and total are locked. If you try anyway you are told the guest "is on an invoice, so the dates and total are locked." Delete the invoice first, correct the stay, then make the invoice again. An invoice with money recorded on it may refuse to be deleted: the message says which payments to remove first. See [Invoices](doc:invoices).

### Why can't I save the new dates?

- The check-out date cannot be after today: the guest has already left.
- The check-out date cannot be before the check-in date.
- The room must be free on the new dates. If another guest was in the room on those days, choose other dates.

### Why does it say "The total cannot be lower than the extras already charged"?

The total includes the restaurant, laundry and other charges. You typed less than those extras alone. Type a total that covers them, or remove the wrong charge from the guest first.

### Why does it say "Only a guest who has already left can be corrected here."?

The guest was checked in again or is still in the house. Use **Edit** on the Daily Sheet for that guest.

### Why does "Last 12 months" not change when I filter?

It always counts every stay of the last 365 days, so you can compare rooms fairly. The other counters follow the filters.

### Why do I not see a cancelled booking?

**All stays** leaves cancelled stays out. Set **Status** to **Cancelled** and click **Filter**.
