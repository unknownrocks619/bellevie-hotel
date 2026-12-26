---
title: Invoices
group: Reservations
order: 30
icon: bi-receipt
summary: Every invoice in one list, the stays that still need one, collated invoices for companies, and the official Normalisée numbers.
access: route:admin.invoices.index
pages: admin.invoices.*
---

## What it is for

**Invoices** lists every invoice the hotel has made, wherever it was made. It also shows what is still missing: stays that are checked out but not invoiced, invoices without an official Normalisée number, and companies whose monthly invoice is due.

Most invoices are not made here. This screen is where you check them, make the **collated invoice** of a company, and record **Normalisée numbers**.

### The kinds of invoice

| Label | What it is | Where it is made |
|---|---|---|
| **Internal** | Our own invoice for one booking. | On the booking page: see [One booking](doc:booking-page). |
| **Lead** | Our own invoice for a lead, for example an event or a group. | On the lead page: see [Proposals, proformas and payments](doc:lead-money). |
| **Guest stay** | An invoice for a guest on the Daily Sheet. | In the guest's panel: see [Payments on the sheet](doc:sheet-payments). |
| **Collated** | One invoice for many stays of one company over a period. | Here, with **Collate invoice**. |
| **Normalisée** | Only the official number was recorded; we did not make an invoice of our own. | On the booking or lead page, with **Send to Normalisée**. |

The **Normalisée invoice** is the official tax invoice. It is created on the tax office's site, not in this admin. Here you only write down the number it gave you, so that everyone can see which invoices have one.

## The screen at a glance

![The Invoices list](shot:invoices-list)

1. **Normalisée site** opens the tax office's site in a new tab. **Companies** next to it opens the list of companies.
2. **Collate invoice** makes one invoice for a company's stays.
3. The figures. Click one to see the list behind it.
4. A card for each company whose collated invoice is due or overdue.
5. The tabs.
6. The search box and the filters.
7. One invoice. Click the row to open it.
8. **Missing · add** means the invoice has no Normalisée number yet; click it to record one.
9. The three dots open the menu for that invoice.

### The figures

- **Invoiced this month**: the total of the invoices dated this month, how many there are, and the change against last month.
- **Missing Normalisée**: invoices without an official number.
- **Not invoiced**: stays that are checked out, have no invoice and are not in a queue.
- **Queued to collate**: stays that wait in a company's queue for the next collated invoice.
- **Balance due**: on invoiced stays, the invoiced amount minus the payments recorded, and on how many stays.

### The tabs

| Tab | What it shows |
|---|---|
| **All** | Every invoice. |
| **Internal** | Our own invoices for bookings and leads. |
| **Normalisée** | Every invoice that has a Normalisée number. |
| **Collated** | Collated invoices. |
| **Missing Normalisée** | Every invoice without a Normalisée number. |
| **Not invoiced** | Checked-out bookings that still need an invoice. |
| **Queued** | Checked-out bookings that wait in a company's queue. |

### What a row shows

| Column | What it shows |
|---|---|
| **Invoice** | Our invoice number and the kind of invoice. |
| **Normalisée** | The official number and its date, or **Missing**. |
| **Booking** | The booking reference, the lead reference, the room of a Daily Sheet guest, or for a collated invoice the number of stays and the period. |
| **Company / client** | Who the invoice is made out to. |
| **Payment type** | How it was paid, and **Paid** or the amount paid so far. A dash means no payment is recorded. |
| **Payment date** | The date of the last payment. |
| **Invoice date** | The date printed on the invoice. |
| **Created** | The day it was made and by whom. |
| **VAT** | The tax and its rate, or **Exempt**. |
| **Total** | The total of the invoice. |

The last line of the table adds up the invoices that match your filters: how many, the total before tax, the tax and the total.

## How to find an invoice

1. Type in the search box: an invoice number, a Normalisée number, a booking reference, a guest's name, a company, or a lead.
2. Narrow the list with **All types**, **Normalisée: any** (has a number or is missing one), **Any payment type** and **Any company**.
3. Use the two date boxes to see the invoices dated in a period.
4. **Clear** removes the filters.

Super admins also have a filter for who created the invoice, and a **Deleted** tick that shows the deleted invoices.

## How to open an invoice

Click the row, or **Open** in the menu.

- A collated invoice or a guest-stay invoice opens on its own page.
- Our own invoice for a booking or a lead opens the invoice itself, ready to print, with a link back to the booking or lead. It is deleted on the booking or lead page. Opening it needs the permission to open invoices under Bookings or under Leads.
- A Normalisée-only record opens the booking or lead page.

::: if route:admin.invoices.show "Open, print and download collated and guest invoices"
On the page of a collated or guest-stay invoice, **Print** sends it to the printer and **Download PDF** saves it as a file. **Download PDF** is also in the row menu.
:::

## Stays that are not invoiced yet

The **Not invoiced** tab lists the checked-out bookings without an invoice. The **Next step** column says what to do:

- **Generate invoice / Normalisée**: open the booking and make its invoice.
- **Add to queue**: the company is billed by collated invoice only. Open the booking and add the stay to the queue.
- **Invoice or queue**: the company allows both.

**Open** takes you to the invoice part of the booking page. You can filter both tabs by company.

The **Queued** tab lists the stays that wait for a collated invoice, with the day they were queued.

::: if route:admin.invoices.collate "Make a collated invoice"
## How to make a collated invoice

A collated invoice puts many stays of one company on a single invoice, usually once a month. It is for companies whose invoice type is **Collated only** or **Collated and individual**: see [Companies](doc:companies).

![The Collate invoice box after Show stays](shot:invoices-collate)

1. **Company**: only companies that are billed by collated invoice can be picked.
2. **From month** and **To month**: the period. A stay belongs to the month of its check-out.
3. **Show stays** lists the stays of that period.
4. What to include:
   - **Queued bookings only**: the bookings that staff added to the company's queue.
   - **All stays of the period**: every checked-out stay, also the ones that already have their own invoice. The invoice then works as a statement.
5. The stays. Untick the ones that should not be on this invoice. The list shows what each one costs and what was already paid.
6. The totals: stays, subtotal, tax, invoice total, what is already paid and what is left to pay.
7. **Generate invoice**.

The steps:

1. Click **Collate invoice**. If a company's card says its invoice is due, click **Collate now** on the card instead: the company and the period are filled in for you.
2. Pick the company and the months, choose what to include, and click **Show stays**.
3. Check the list and untick what does not belong.
4. Check the **Issue date**. Add **Notes** (for example the company's order number) and check the **Terms**.
5. Click **Generate invoice**.

The invoice gets the next invoice number and opens on its own page. Its stays are now locked, like a booking with its own invoice.

Good to know:

- Guests of the company on the [Daily Sheet](doc:daily-sheet) who have checked out are listed next to the bookings. Tick **Also list daily-sheet guests still in the house** to bill guests who are still staying, up to today.
- Switch on **Daily-sheet prices already include VAT** if the sheet's prices are with tax. If it is off, the tax is added on top.
- For tax-exempt stays you must tick that the payment is made through the company's billing.
- Tick **Email it to the company after generating** to open the email right after.
- You can type the **Normalisée number** at once, but only if one of the stays has a recorded payment. Otherwise leave it empty and add it later from the list.

### When is a collated invoice due?

A company's card appears from the 1st of the month, while bookings checked out up to the end of last month, since the last collation, are not on a collated invoice yet. It turns red and says **overdue** after the company's collation day, which is set on the company. While a collated invoice is overdue, a red badge next to **Invoices** in the menu counts the companies concerned.
:::

::: if route:admin.invoices.normalisee "Record a Normalisée number"
## How to record a Normalisée number

1. Create the official invoice on the Normalisée site. The **Normalisée site** button opens it.
2. Back in the list, click **Missing · add** on the invoice, or **Add Normalisée number** in its menu.
3. Type the **Normalisée invoice number** and the date of that invoice. The date cannot be in the future.
4. Click **Save**.

The rules:

- A payment must be recorded first. An invoice without any payment shows a plain **Missing** that you cannot click. For a collated invoice, a payment on one of its stays is enough.
- Each number can be used only once. If it is already on another invoice, the message names that invoice.
- The number may contain letters, digits, spaces, dashes, slashes and dots.
:::

::: if perm:invoices.normalisee_amend & route:admin.invoices.normalisee "Change a Normalisée number"
## How to change a Normalisée number

Open the menu of the invoice and click **Amend Normalisée number**. Correct the number or the date and save. Without this permission a number, once saved, cannot be changed.
:::

::: if route:admin.invoices.email-composer "Email an invoice"
## How to email an invoice

1. Open the menu of the invoice and click **Email invoice**.
2. Check who it goes to, the subject and the message. You can add other people in copy.
3. Send.

The invoice is attached as a PDF. A booking's invoice goes to the guest and a collated invoice goes to the company. A guest-stay invoice goes to the company when the stay has one, otherwise to the guest. Lead invoices are emailed from the lead page, and a Normalisée-only record has nothing to send.
:::

::: if route:admin.invoices.export "Export CSV"
## How to export the list

Set the tab and the filters, then click **Export CSV**. The file holds every invoice that matches them, not only the page on screen, with their Normalisée numbers, dates, who created them, the company or client, the payments and the amounts. The button is not shown on the **Not invoiced** and **Queued** tabs.
:::

::: if route:admin.invoices.destroy "Delete an invoice"
## How to delete an invoice

From this list you can delete collated invoices, guest-stay invoices and Normalisée-only records.

1. Open the menu of the invoice and click **Delete**.
2. Read the question and confirm.

What happens:

- **Collated**: its stays are unlocked. Stays that came from the queue go back to the queue.
- **Guest stay**: what it billed can be invoiced again.
- **Normalisée only**: the booking or lead is unlocked.

The number of a deleted invoice is never used again.

A collated or guest-stay invoice that has money paid on it cannot be deleted: remove those payments first, then delete the invoice. A payment on a website booking is removed on the booking page; the others are removed where the message says. A super admin is stopped only by a payment recorded against that invoice itself, and other money stays where it was. Deleting a Normalisée-only record does not check or remove payments.

Our own invoice for a booking or a lead is deleted on its booking or lead page, not here.
:::

::: if super "Change an invoice number"
## How to change an invoice number

Only a super admin can do this.

1. Open the menu of the invoice and click **Edit invoice number**.
2. Type the new number and click **Save number**.

The number must not be used by another invoice of the same year. If you write it in the hotel's current number format, the next invoice follows the highest number. The PDF copy is made again; copies that were already sent keep the old number.
:::

## Who can do it

The names are the ticks under **Invoices** on the Staffs form.

| Action | Permission |
|---|---|
| See the list, the figures and the tabs | View |
| Open, print and download collated and guest-stay invoices | Open / download collated and guest invoices |
| Open the invoice of a booking or a lead | Open / print invoices (under Bookings & Calendar), Open / download invoices (under Leads) |
| Make a collated invoice | Generate collated invoices |
| Record a Normalisée number | Send to Normalisée |
| Change a Normalisée number | Amend Normalisée numbers, with Send to Normalisée |
| Email an invoice | Email invoices |
| Download the list | Export CSV |
| Delete a collated, guest-stay or Normalisée-only invoice | Delete |
| Change an invoice number, see deleted invoices, filter by creator | Super admin |
| Make or delete the invoice of one booking | Generate invoices / Delete invoices (under Bookings & Calendar) |

## Problems and fixes

### Why can't I add a Normalisée number?

Either no payment is recorded for that invoice yet, or your account does not have **Send to Normalisée**. An invoice is sent to Normalisée only after a payment. Record the payment on the booking, the lead or the Daily Sheet first; the **Missing** label then becomes **Missing · add**.

### Why does it say the Normalisée number is already used?

The same number is on another invoice, and the message names it. Check which of the two is right. If the other one is wrong, someone with **Amend Normalisée numbers** must correct it.

### Why is a stay missing from the collate list?

- The guest is not checked out yet.
- The stay checked out outside the months you picked.
- You chose **Queued bookings only** and the booking was never added to the queue. The box tells you how many stays of the period were left out; switch to **All stays of the period** or queue them first.
- The stay is already on another collated invoice.
- It is a Daily Sheet guest with nothing left to bill.

### Why can't I pick the company in Collate invoice?

Its invoice type is **Individual invoices**, or the company is switched off. Change it in [Companies](doc:companies).

### Why can't I delete this invoice?

It is a collated or guest-stay invoice with money paid on it, or it is the own invoice of a booking or lead, which is deleted on that page. For payments, remove them first: on the booking page for a website booking, otherwise where the message says.

### Why is Generate invoice greyed out in the collate box?

Click **Show stays** first and leave at least one stay ticked. If some of the stays are tax exempt, also tick that the payment is made through the company's billing.

### Why is the company card still shown after I collated?

The card counts website bookings checked out up to the end of last month. It stays if you collated only an earlier period, or if the invoice held only Daily Sheet guests. Once bookings are collated up to the end of last month, the card goes away, even if you unticked some of them, so check the **Not invoiced** and **Queued** tabs for that company.
