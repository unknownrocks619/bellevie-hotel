---
title: Shift close
group: Client Sheet
order: 90
icon: bi-people
summary: Close your shift when you hand over, so the money you recorded is frozen under your name, and look up what each shift collected.
access: route:admin.sheet-shifts.index
pages: admin.sheet-shifts.*
---

## What it is for

At the end of a shift the front desk hands over to the next person. **Close my shift** freezes everything recorded on the Daily Sheet and the company statements since the last close: the payments and refunds, the charges added, the check-ins and check-outs, and a picture of the rooms as they are at that moment. The next person starts from zero. Payments recorded on bookings or leads are not part of a shift.

A closed shift never changes afterwards. If someone later deletes one of its payments, or changes its amount or method, the close keeps its figures and tells you that something changed. Correcting only the date, the reference or the proof is not flagged.

You find it in the sidebar under **Client Sheet → Shift Close**.

## The screen at a glance

![The Shift close page with the payments waiting, the totals by day and the list of closes](shot:shift-close-list)

1. **Close my shift** closes the shift.
2. **Shifts** sets the names of the shifts.
3. **Waiting to be closed**: the money recorded since the last close, which is in no shift yet.
4. **By day**: what each shift collected on each date.
5. **Shift closes**: every close, newest first. Click a line to open it.

### Waiting to be closed

The line at the top right says since when the payments have been waiting. The tiles show:

- **Net**: money received minus refunds, with the number of payments.
- **Collected**: money received, with the refunds underneath.
- One tile per payment method, for example **Cash** or **Card**.

The table lists each payment: **Recorded** (when it was typed in), **Room**, **Guest / company**, **Method**, **Reference**, **Recorded by** and **Amount**. A refund is a negative amount.

Every payment typed in on the Daily Sheet or a company statement that is not in a close yet waits here, whoever recorded it. Payments that came in from the Google Sheet belong to no shift and are not listed. Payments recorded on bookings or leads are not listed either.

::: if perm:sheet_shifts.all "By day and everyone's closes"
### By day

One line per date, for the last 31 dates that have a close. Each shift has its own column with the net amount and the name of the person who closed it, or **not closed**. **Total** adds the shifts of the day, and **By method** splits the day by payment method.

With this permission the list at the bottom is called **Shift closes** and holds everybody's closes. Without it the list is called **My closes** and holds only your own.
:::

### The list of closes

| Column | What it shows |
|---|---|
| **Date** | The business date of the shift. |
| **Shift** | The shift's name. |
| **Closed by** | Who closed it. |
| **Closed** | When it was closed. |
| **Payments** | The number of payments and refunds in it. |
| **Net** | Money received minus refunds. |
| **Rooms occupied** | Rooms with a guest out of all rooms, at the moment of the close. |

The list shows 30 closes per page.

::: if route:admin.sheet-shifts.store "Close my shift"
## How to close your shift

![The Close my shift dialog](shot:shift-close-dialog)

1. **Business date**: the date the shift belongs to. It cannot be after today.
2. **Shift**: which shift you are closing.
3. **Note (optional)**: anything the next person or the manager should know, up to 500 characters.
4. **Close the shift** freezes it.

Step by step:

1. Make sure every payment of your shift is recorded on the Daily Sheet.
2. Open **Shift Close** and check **Waiting to be closed** against your cash drawer and your card slips.
3. Click **Close my shift**.
4. Check the **Business date** and the **Shift**. The system suggests them: normally the shift after the last one closed. Correct them if they are wrong.
5. Read the line under the note: it says how many payments are frozen and the net amount.
6. Add a note if needed and click **Close the shift**.

The close opens so you can check it. **Waiting to be closed** is now empty.

A night shift counts under the date it started on. If you close the night shift at 07:00 on the 26th, the business date is the 25th.
:::

## How to read a closed shift

Click a line in the list of closes.

![One closed shift with its totals, payments and rooms](shot:shift-close-one)

1. The totals: **Net collected**, **Received**, **Refunded**, **Charges added**, **Rooms occupied** (with the number of guests) and **Check-ins · check-outs**.
2. **By method**: the net amount per payment method.
3. **By person**: who recorded the payments, how many each, and the amount.
4. **Payments**: every payment and refund in the shift.
5. **Rooms at handover**: each occupied room as it was when the shift closed, with guest, company, pax, rate, total, paid and due.

Between them, **Charges added** lists the restaurant, laundry and other charges, **Check-outs** lists the guests checked out during the shift, and **Check-ins entered** lists the guests entered on the sheet during the shift. An expected guest who was entered before the last close is not listed there when they check in.

The line under the title says who closed the shift and which period it covers. A note typed at the close is shown there too.

If a yellow warning says that payments **have been removed or changed since this shift closed**, someone changed or deleted a payment afterwards. The figures on the page stay as they were at the close. Look at the guest concerned to see what changed.

Without the **See every shift and day totals** permission you can only open your own closes.

::: if route:admin.sheet-shifts.destroy "Undo a close"
## How to undo a close

Use this when a shift was closed by mistake, for example under the wrong date or too early.

1. Open the close.
2. Click **Undo close** and confirm.

Its payments go back to **Waiting to be closed** and the frozen figures are removed. Only the latest close can be undone. To undo an older one, undo the newer ones first.
:::

::: if route:admin.sheet-shifts.setup "Change the shifts"
## How to change the shift names

1. Click **Shifts**.
2. Type the shift names in the order they happen, separated by commas, for example **Morning, Afternoon, Night**.
3. Save.

You can have between one and six shifts. A name can be up to 40 characters. A new hotel starts with **Day, Night**. Renaming a shift does not rename the closes already made: under **By day** they have no column of their own any more, but they still count in **Total**.
:::

## Who can do it

| Action | Permission on the Staffs form |
|---|---|
| Open the page, see what is waiting, open your own closes | Shift Close → **View** |
| **Close my shift** | Shift Close → **Create** |
| **Undo close** | Shift Close → **Delete** |
| See **By day**, everyone's closes, and the shifts on a closed day | **See every shift and day totals** |
| **Shifts** | **Change the shifts** |

The super admin can always do all of this.

## Problems and fixes

### Why does it say the shift "is already closed"?

That shift of that date has a close already. You probably need the next shift, or today's date. Change **Shift** or **Business date** in the dialog.

### Why does it say "A day that has not started yet cannot be closed."?

The **Business date** is in the future. Choose today or an earlier date.

### Why does it say "That shift does not exist."?

The shift names were changed while your dialog was open. Reload the page and try again.

### Why is a payment I recorded not under "Waiting to be closed"?

- It is already in a close: a colleague closed a shift after you recorded it. Look in the list of closes.
- It came from the Google Sheet. Those payments belong to no shift.
- It was recorded on a booking or a lead. Shift close only counts the Daily Sheet and company statements.

### Why does my close not match the cash in the drawer?

A close holds every Daily Sheet and company payment recorded since the last close, by anyone, not only yours. Look at **By person** on the close to see who recorded what. If the previous shift was never closed, its payments are in your close too. Money taken on a booking or a lead is not in the close at all.

### Why does it say "Only the latest shift close can be undone."?

A newer close exists. Undo that one first, then this one.

### Why can't I open a colleague's close?

You only see your own closes unless you have the **See every shift and day totals** permission.

### Why does the day total here differ from "Collected" on Day close?

Shift close goes by when the shift was handed over. Day close goes by the date of each payment. A payment recorded late in the night shift, or back-dated, falls on different days in the two reports. Payments from the Google Sheet count on Day close but are in no shift. See [Day close](doc:day-close).

### Why does it say "Give between one and six shift names, separated by commas."?

The box holds no name (only commas), or more than six names. Type one to six names with a comma between them.
