---
title: Bookings and calendar
group: Reservations
order: 10
icon: bi-calendar-check
summary: Every room booking as a list or as a calendar, how to find one, and how to take a new booking by phone or at the desk.
access: route:admin.bookings.index
pages: admin.bookings.index, admin.bookings.open, admin.bookings.calendar, admin.bookings.create
---

## What it is for

**All Bookings** holds every room booking: the ones guests make on the website and the ones staff enter for a guest who called, wrote or walked in. You can look at them in two ways:

- **List**: one row per booking, with tabs, a search box and filters. Best for finding one booking or working through today's arrivals.
- **Calendar**: one row per room and one column per night. Best for seeing which room is free.

The menu remembers which of the two you used last and opens it again next time.

Everything you do to one booking (change its status, record a payment, make the invoice) happens on its own page: see [One booking](doc:booking-page).

## The list at a glance

![The bookings list with its figures, tabs, filters and rows](shot:bookings-list)

1. **List** and **Calendar** switch between the two views.
2. **Export CSV** downloads the bookings you are looking at as a spreadsheet.
3. **New booking** opens the form for a booking you take yourself.
4. The figures at the top (only with **See booking figures**). They are explained below.
5. The tabs. Each one shows a part of the bookings, with how many there are.
6. The search box and the filters.
7. One booking. Click anywhere on the row to open it.
8. The three dots open a small menu for that booking.

### What a row shows

| Column | What it shows |
|---|---|
| **Guest** | The name of the primary contact, the booking reference and the email address. **+1**, **+2** … after the name means there are other people on the booking. A small lock after the name means the booking has its own invoice and can no longer be changed. |
| **Company** | The company the stay is billed to, or a dash. |
| **Room** | The room, its number and the number of guests. |
| **Stay** | Check-in and check-out, the number of nights and a hint such as **Arrives today**, **Leaves today**, **In house** or **In 3 days**. |
| **Total** | The total of the booking and, under it, whether it is **Unpaid**, **Partial**, **Paid** or **Refunded**. |
| **Status** | Where the booking stands: **Pending**, **Confirmed**, **Checked in**, **Checked out / Complete**, **Cancelled** or **No show**. |
| **Booked** | The day the booking was made, and **Website** or **Front desk**. |

Pending bookings come first, then confirmed ones, then guests in the house, then all the others. Within each group the newest booking is on top. The list shows 25 bookings per page.

### The tabs

| Tab | What it shows |
|---|---|
| **All** | Every booking. |
| **Upcoming** | Pending and confirmed bookings that arrive today or later. |
| **Arriving today** | Pending, confirmed and checked-in bookings with check-in today. |
| **In house** | Guests who are checked in now. |
| **Pending** | Bookings that wait to be confirmed. |
| **Completed** | Guests who have checked out. |
| **Cancelled** | Cancelled bookings and no-shows. |

::: if perm:bookings.stats "The figures at the top of the list"
## How the figures are worked out

- **Arriving today**: pending, confirmed and checked-in bookings with check-in today, and under it the guests still in the house who are due to leave today.
- **In house**: bookings that are checked in now.
- **Pending**: bookings that wait to be confirmed.
- **Revenue this month**: the totals of the confirmed, checked-in and checked-out bookings that arrive this month, compared with last month, and the number of confirmed nights.
- **Payment to collect**: the totals of the confirmed and in-house bookings that are not marked **Paid** or **Refunded**. A booking that is partly paid still counts with its full total.
:::

## The figures on the calendar

They are for the month on screen and follow the room type and status filters. Pending bookings are counted unless you untick them; cancelled bookings and no-shows never are.

- **Occupancy**: the share of the month's room nights that are sold.
- **Room nights**: nights sold out of nights available (active rooms × days of the month). Each person counts, so two people sharing a room count twice.
- **Arrivals** and **Departures**: the people checking in and out in that month.

::: if perm:bookings.stats "Room revenue on the calendar"
**Room revenue** is the money for those nights, with the average per night under it.
:::

## How to find a booking

1. Type in the search box. It looks in the booking reference, the guest's name, the names of the other people on the booking, the email address and the phone number. Without **See emails & phone numbers**, type the whole email address, or a phone number of at least 8 digits.
2. Narrow the list with the filters: **Any status**, **Any room**, **Any company**, **Any source** (Website or Front desk) and **Any payment** (Paid, Partial, Unpaid, Refunded).
3. Use the two date boxes to see who is staying in a period: the list then shows every booking whose stay touches those days.
4. Click a tab to combine it with your filters.

The list updates by itself. To see everything again, clear the search box and set the filters back.

## The row menu

The three dots at the end of a row open:

- **Open**: the booking page.
- **Call**: starts a call to the guest's phone number, if there is one and you may see phone numbers.

::: if route:admin.bookings.send-confirmation-email "Send an email from the row menu"
**Email confirmation** opens the confirmation email so you can check it and send it. **Thank-you & review** appears once the guest has checked out: it is the thank-you email with the link to leave a review.
:::

::: if route:admin.bookings.destroy "Delete a booking"
**Delete** removes the booking for good, after you confirm. It is not offered when the booking has its own invoice: delete the invoice first on the booking page. For a booking on a company's collated invoice the deletion is refused with a message that names the invoice. It is also refused while a payment is recorded on the booking: remove the payments first on the [booking page](doc:booking-page), or cancel the booking instead. The super admin is told about every deleted booking.

Delete only bookings made by mistake. For a guest who cancels or does not come, change the status instead, so the booking stays in the records.
:::

::: if route:admin.bookings.export "Export CSV"
## How to export the list

1. Set the tab, the search and the filters so the list shows what you need.
2. Click **Export CSV**.

The file holds one line per booking: reference, guest, company, email, phone, room, check-in, check-out, nights, adults, children, total, status, payment status, source and the day it was booked. If you may not see emails and phone numbers, they are hidden in the file too.
:::

## The calendar

![The calendar with its figures, month buttons, filters and stay bars](shot:bookings-calendar)

1. The figures for the month on screen.
2. The month. The arrows go one month back or forward, **Today** comes back to this month, and a click on the month's name lets you pick any month. On the keyboard, the left and right arrow keys change the month and **T** goes to today.
3. **Rooms** shows one row per room. **Month** shows an ordinary month page.
4. The filters: one room type, and which statuses to show. Pending, Confirmed, Checked in and Checked out are shown to begin with; click **Cancelled** or **No show** to add them.
5. One stay. The bar runs from check-in to check-out and has the colour of its status.
6. One room, with its number and type. The rooms are grouped by room type.

What you can do:

- Click a bar to open a panel with the guest, the dates, the amounts and the buttons **Open booking**, **Email** and **Call**.
- In **Month** view, click a day to see its **Arrivals**, **Departures** and who is **Staying over**.
- A red **Double-booked** warning under a room's name means two bookings have that room for the same night. Open both and move one of them to another room.
- The row at the bottom shows how many rooms are taken each night.

::: if route:admin.bookings.store "Start a booking from the calendar"
In **Rooms** view, click an empty night of a room to open the new booking form with that room and date already filled in. This works for today and later, on rooms that are switched on. In **Month** view, click a day (today or later) and then **New booking from this day**.
:::

::: if route:admin.bookings.store "Take a new booking"
## How to take a new booking

![The new booking form](shot:bookings-create)

1. **Room & Dates**: pick the **Room**, the **Check-in Date** and the **Check-out Date**, and the number of **Adults** and **Children**. **Rate/Night** fills itself in with the room's price.
2. **Guest Information**: first name, last name, email and phone of the primary contact. All four are needed. The emails go to this person, and the invoice is made out to them or to the company.
3. **Add a person** adds another guest to the same booking. Each person has their own contact details, room and dates (a first name, the room and the dates are needed). It stays one booking with one invoice.
4. **Company**: search for the company if the stay is billed to one. Leave it empty for a private guest. The switch for a tax-exempt stay is explained below.
5. **Booking Status**: **Confirmed** is filled in. Choose **Pending** if the guest still has to confirm, or **Checked In** if the guest is standing in front of you. **Special Requests** are the guest's wishes; **Internal Notes** are for staff only.
6. Click **Create Booking**.
7. **Booking Summary** shows the lines and the estimated total before taxes while you fill in the form.

The booking gets a reference that starts with BLV- and opens on its own page. Its source is **Front desk**.

Good to know:

- The room must be free for all the nights. If it is not, the form says which booking has it and for which dates. A pending booking also holds the room; a cancelled booking, a no-show or a checked-out stay does not. The check-out day is free again for the next guest.
- You do not record money on this form. Record the payment on the booking page after you have created the booking.
- No email is sent by itself. Send the confirmation from the booking page.
:::

::: if route:admin.bookings.tax-exempt "Mark a stay tax exempt"
### The tax-exempt switch

Switch it on only for a company that is marked exempt in [Companies](doc:companies), with its legal details complete and its exemption certificate on file. The form refuses the switch otherwise and says what is missing. An exempt stay carries no tax.
:::

## Who can do it

The names are the ticks under **Bookings & Calendar** on the Staffs form.

| Action | Permission |
|---|---|
| See the list and the calendar, open a booking | View |
| See the figures at the top of the list, and Room revenue on the calendar | See booking figures |
| Download the list | Export CSV |
| Take a new booking, also from the calendar | Create |
| Send emails from the row menu | Edit |
| Delete a booking | Delete |
| Switch on the tax exemption | Mark stays tax exempt |
| See email addresses and phone numbers | See emails & phone numbers (under Guests) |

## Problems and fixes

### Why can't I find a booking?

Look at the tab first: on **Upcoming** or **In house** you see only a part. Click **All**, clear the search box and the filters, then search by the reference or the family name. A deleted booking is gone from the list; a cancelled one is on the **Cancelled** tab.

### Why does the form say the room is not available?

Another booking has the room for at least one of the nights. The message names that booking and its dates. Pick another room or other dates, or open the other booking and move it. The calendar shows at a glance which rooms are free.

### Why is there no Delete in the row menu?

Either you do not have the **Delete** permission, or the booking has an invoice. A booking with an invoice is locked; the invoice has to be deleted first. If **Delete** is there but answers that payments are recorded, remove them first or cancel the booking.

### Why is a room missing from the Room list on the form?

Only rooms that are switched on can be booked. Ask someone who manages [Rooms](doc:rooms) to switch it on.

### Why are the figures at the top missing?

On the list they are shown only to staff with **See booking figures**. On the calendar only **Room revenue** needs it.

### Why are emails and phone numbers hidden?

You do not have **See emails & phone numbers**. Ask a super admin if you need them for your work.

### Why does a room show Double-booked on the calendar?

Two bookings, neither cancelled nor a no-show, share a night in that room. Open one of them and change its room or dates on the [booking page](doc:booking-page).
