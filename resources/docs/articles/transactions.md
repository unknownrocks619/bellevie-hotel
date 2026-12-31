---
title: Transactions
group: Reservations
order: 40
icon: bi-cash-coin
summary: Every payment recorded anywhere in the system in one list, with totals, filters and a spreadsheet download.
access: route:admin.transactions.index
pages: admin.transactions.*
---

## What it is for

**Transactions** shows every payment that staff recorded, wherever they recorded it: on a booking, on a lead, for a guest on the Daily Sheet or for a company on the Daily Sheet. Use it to check the day's takings, to find a payment by its reference, or to see which payments have no proof attached.

The screen only shows payments. You cannot add, change or remove one here. Each payment is recorded, and if needed corrected or removed, in the place it belongs to:

- a booking: [One booking](doc:booking-page)
- a lead: [Proposals, proformas and payments](doc:lead-money)
- the Daily Sheet: [Payments on the sheet](doc:sheet-payments)
- a company: [Company statements](doc:company-statements)

A payment that was removed is no longer in this list.

## The screen at a glance

![The Transactions screen](shot:transactions-list)

1. The figures for the payments in the list: **Received** (the sum), **Payments** (how many), **Average**, **Largest**, and **Without proof** (payments with no file attached).
2. Three small cards: the money **By method**, **Where it was recorded**, and **By month**. Click a line in the first two to show only those payments.
3. Quick buttons: **All**, **Bookings**, **Leads**, **Sheet guests** and **Sheet companies**.
4. **CSV** downloads the list.
5. The search box and the filters.
6. The column headings. Click one to sort by it; click again to turn the order round.
7. One payment.

The figures and the three cards always follow the filters. With no filter they cover every payment ever recorded; as soon as you filter, **Received** says **in the list below**.

### What a row shows

| Column | What it shows |
|---|---|
| **Date** | The day the money was received. |
| **Recorded on** | **Booking**, **Lead**, **Daily sheet · guest** or **Daily sheet · company**. A **Google Sheet** label means the payment came in through the Google Sheet. |
| **Who** | The guest, the lead's contact or the company. Under it the booking or lead reference, or the room (for a company payment, the number of stays it covers). When one payment covers several guests, their names follow after **for**. Click the name to go to where the payment was recorded. |
| **Company** | The company the payment belongs to, if any. |
| **Method** | Cash, Cheque, Card, Virtual card, Bank transfer or Other. A card shows its last four digits when they were typed. |
| **Reference** | The voucher, cheque, authorisation or transfer number, with the bank and account holder under it. |
| **Invoice** | The invoice the payment was recorded against, if any. |
| **Amount** | The amount received. A refund made on the Daily Sheet shows as a minus amount and lowers **Received**. |
| **Recorded by** | Who typed it in, and when. |

At the end of the row, a paperclip opens the proof if you may open proofs there. **no file** means nothing was attached.

The last line of the table gives the number of payments and their sum. The list shows 30 payments per page.

## How to find a payment

1. Type in **Search**: a reference, a name, a booking or lead reference, a company, a bank or an invoice number. Then click **Apply** or press Enter.
2. Or pick from the filters. The list reloads as soon as you choose:
   - **Method**: one way of paying.
   - **Received**: today, the last 7, 30 or 90 days, this month, last month or this year.
   - **From** and **To**: your own dates. They win over **Received**.
   - **Company**: one company.
   - **Min** and **Max**: amounts between two values. Click **Apply** after typing.
   - **Proof**: **Has a file** or **No file**.
   - **Invoice**: **Against an invoice**, or **Not against one (sheet)** for Daily Sheet payments that are not tied to an invoice.
   - **Recorded by**: one member of staff.
3. **Clear** removes every filter.

## How to check the day's takings

1. Set **Received** to **Today**.
2. Read **Received** at the top for the sum, and **By method** for cash, card and the others separately.
3. To see one person's entries, pick them under **Recorded by**.

For the cash count of a shift on the Daily Sheet, use [Shift close](doc:shift-close): it is made for that.

## How to find payments without proof

Set **Proof** to **No file**. The list then shows only payments with nothing attached, and **Without proof** at the top counts them.

::: if route:admin.transactions.csv "Download the list as a spreadsheet"
## How to download the list

1. Set the filters and the sorting the way you need them.
2. Click **CSV**.

The file holds every payment that matches, not just the page on screen: date, where it was recorded, reference of the booking, lead or room, who, company, method, payment reference, bank, account holder, invoice, amount, whether there is a proof, who recorded it and when.
:::

## Who can do it

The names are the ticks under **Transactions** on the Staffs form.

| Action | Permission |
|---|---|
| See the list, the figures and the filters | View |
| Download the list | Export CSV |
| Follow the link in **Who** | View on the screen it leads to (Bookings & Calendar, Leads, the Daily Sheet or Company Statements) |
| Open a proof | The proof permission of that screen, for example Open payment proofs under Bookings & Calendar |

## Problems and fixes

### Why is a payment missing?

- A filter or a quick button is still on (the screen reopens with the filters you used last). Click **Clear**.
- The dates: the list goes by the day the money was received, not the day it was typed in.
- The payment was removed. Removed payments are not listed here. For a booking, its History tab still shows that the payment was removed.
- Its booking was deleted before deleting a paid booking was blocked: the payments went with it. A booking with a payment can no longer be deleted.

### Why can't I click the name in Who?

You may not open the screen where the payment was recorded. The name is then shown as plain text.

### Why is there no paperclip?

Either no file was attached (**no file**), or you do not have the permission to open proofs on that screen.

### Why can't I correct or delete a payment here?

This screen only reads. Click the name in **Who** to go to the booking, lead, Daily Sheet guest or company, and correct the payment there. The pencil there is shown to staff who have **Edit payments** (for a company: **Edit company payments**).

### Why do the figures at the top change when I filter?

They always add up the payments in the list below. Click **Clear** to see the figures for everything.
