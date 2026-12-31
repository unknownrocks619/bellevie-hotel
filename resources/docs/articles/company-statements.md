---
title: Company statements
group: Client Sheet
order: 80
icon: bi-journal-check
summary: What each company owes for its guests, one statement per company, and how to record, correct, print and export what they pay.
access: route:admin.sheet.companies.index
pages: admin.sheet.companies.*
---

## What it is for

Many guests are paid for by a company. Company statements adds up all the guests of each company: what was billed, what the company has paid and what it still owes. From a company's statement you record a payment that covers several guests at once, print the statement to send to the company, and see how old the debt is.

You find it in the sidebar under **Client Sheet → Company Statements**.

Only guests who have a company and who are in the house or have left are counted. A guest who is only reserved, or whose stay was cancelled, is not on a statement.

## The list of companies

![The list of companies with what each one owes](shot:company-statements-list)

1. The counters for the companies in the list (all of them when no tab or filter is set). See "How the figures are worked out".
2. **How old is what is owed**: the debt split by how long ago the guest left. Next to it, **Who owes the most** lists the five largest debts, and **Payments received, last 6 months** shows the company payments month by month.
3. The status tabs: **All**, **With a balance**, **Overdue**, **Guests in house**, **In credit** and **Settled**, each with its number of companies.
4. The filters: **Search** (company or contact name), **Invoicing** (**All types**, **Individual**, **Collated**, **Collated + individual**), **Building** and **As of**. Click **Apply**, or **Clear** to start again.
5. The columns. Click a column title to sort. The list opens with the largest **Outstanding** first.
6. **Statement** opens the company's own page.
7. **Export CSV** downloads the list.

| Column | What it shows |
|---|---|
| **Company** | The name, with the invoicing type and the contact person underneath. |
| **In house** | How many of its guests are in the hotel now. |
| **Stays** | How many stays are counted. |
| **Billed** | Room and extras of those stays. |
| **Paid** | What has been paid, with a bar and the percentage of **Billed**. |
| **Outstanding** | What is still owed. **+… credit** means the company has paid too much, **Settled** means nothing is owed. A red line underneath gives the overdue part. |
| **Oldest unpaid** | The arrival date of the earliest unpaid stay, then how long ago the longest-gone unpaid guest checked out (**in house** when none has left). |
| **Last payment** | The date of the last payment. |

The list shows 25 companies per page.

## One company's statement

![The statement of one company](shot:company-statements-company)

1. **Record payment**: see "How to record a company payment".
2. **Generate invoice**: makes one invoice for several stays. See [Invoices](doc:invoices).
3. The counters for this company: **Billed** (split into room and extras), **Paid**, **Outstanding** (with what is due so far), **Overdue**, **In house now** and **Last payment**.
4. **Invoices to …**: the invoices already made for this company, with the period, total, paid and balance. The last 30 are listed. Only staff who may open invoices see this list.
5. **Stays** and **Payments** switch the lower half between the list of stays and the list of payments received.
6. The status tabs for stays: **Unsettled** (the one it opens on: stays that owe money or are in credit, and guests still in the house), **Unpaid**, **Paid**, **Invoiced**, **Not invoiced**, **Overdue**, **In house**, **In credit** and **All stays**.
7. **Print** prints the statement. **Printed** lists the statements printed before.
8. The columns of the stay list.
9. The totals: the whole list, then **In house** and **Checked out** on their own.

The three cards in the middle show the **Company** details (contact, email, phone, tax number, address, invoicing type, how much of the contract is used, and, for staff who may edit companies, a link to **Open company record**), the age of the debt, and **Payments received, last 12 months**.

Under the tabs you can filter the stays: **Search** (guest, room or facture), **Building**, **Stays in** with its **Days** box, **Arrived from** and **Arrived to**.

**Stays in** works in two ways:

- **By length of stay.** Pick **At least**, **At most** or **Exactly**. The **Days** box beside it opens (it is grey for the other choices): type a number of days, then press Enter or click **Apply**. Nothing is filtered until you have typed a number. The day of arrival and the day of departure both count: 4 November to 3 December is 30 days. A guest still in the house counts only the days already spent, so a later planned departure does not add to them. Each row shows the whole stay. The **Days** column counts nights once a departure date is known (checked out or planned), so that 30-day stay shows 29 there.
- **By month.** Pick **This month** or **Last month** to see the stays of that month, counted for that month only.

**Any time** leaves the filter off.

| Column | What it shows |
|---|---|
| **Guest** | The guest's name. **In house** marks a guest still in the hotel. **Invoiced · number** marks a stay on an invoice, **Part invoiced** one that is only partly on an invoice. |
| **Room** | The room and the building's short code. |
| **From**, **To** | Arrival and check-out. **planned** under the date means the guest has not left yet. |
| **Days** | The days of the stay. **… so far** gives the days up to today for a guest still in the house. |
| **Rate** | The rate for one night. |
| **Billed** | Room plus extras, with **incl. … extras** when there are any. |
| **Paid** | What has been paid on this stay. |
| **Due** | What is still owed. **… so far** is the part owed up to today. The colour tells where the guest is: green for a guest in the house, red for a guest who has checked out, also when nothing is owed. |
| **Factures** | The facture numbers of the stay. |

The list shows 40 stays per page. The **stays shown** line adds up every stay that matches the tab and filters, also those on other pages. Under it, **In house** and **Checked out** give **Billed**, **Paid** and **Due** for each of the two groups.

## How the figures are worked out

- A guest who has left is counted from arrival to check-out.
- A guest still in the house is counted **to the planned departure** (to today when that date has passed or none is set). That is why **Outstanding** can be higher than what the guest owes today. The smaller **due so far** figure is what is owed up to today.
- **Billed** is the days times the rate, plus restaurant, laundry and other charges. **Due** is **Billed** minus **Paid**.
- **Overdue** is money owed for guests who left more than 30 days ago.
- The age groups (**0–30 days**, **31–60 days**, **61–90 days**, **Over 90 days**) are counted from the day the guest left. Guests still in the house are shown as **In house** and are not late yet.
- When you pick **This month**, **Last month** or **Arrived to**, a note explains that **From**, **To**, **Days** and **Billed** count only that period, while **Paid** and **Due** stay each stay's real balance.

::: if route:admin.sheet.companies.payments.store "Record a company payment"
## How to record a company payment

One payment from a company usually covers several guests. You record it once and spread it over the stays.

![The Record payment dialog for a company](shot:company-statements-payment)

1. **How was it paid?** Pick **Cash**, **Cheque**, **Card**, **Virtual card**, **Bank transfer** or **Other**. The details asked at the bottom of the dialog change with the method.
2. **Full balance** fills in everything the company owes up to today. With a **Building**, **Stays in** or **Arrived** filter set, only the stays inside the filter are counted and listed.
3. **Against invoice**: pick an invoice if the payment settles that invoice. Leave **Not against an invoice** for a general payment.
4. **Oldest first** spreads the amount over the stays again, starting with the oldest.
5. The check line. It must say **Adds up** before you can save.

Step by step:

1. Open the company's statement and click **Record payment**. The button is there when the company owes something.
2. Pick how it was paid.
3. Type the **Amount** and check the **Payment date**. The date cannot be in the future.
4. If the payment is for one invoice, choose it under **Against invoice**. The amount and the stays are filled in for you.
5. Look at **Which stays does it settle?** The amount is spread over the oldest stays first. Change any **Apply** amount if the company paid differently.
6. Fill in the details of the method:
   - **Cash**: the **Voucher / receipt number**. It is required and must not have been used before.
   - **Cheque**: cheque number, bank name, account owner and cheque date.
   - **Card**: bank, authorisation code and, if you wish, the last 4 digits of the card.
   - **Virtual card**: transaction ID, transaction date and card holder name.
   - **Bank transfer**: which of our accounts received it, the sender, the sender's bank, the transfer reference and the transfer date.
   - **Other**: a reference and what the payment was.
7. Attach the **Proof of payment** if you have one: a PDF or a photo of up to 10 MB.
8. Click **Record payment**.

A message confirms the amount and the number of stays it was spread over. The payment appears on each guest it covers and on the **Payments** tab.

To pay only some stays, tick them in the list first. A bar appears with the number of stays selected and what they owe. Click **Record payment for selected**.

The rules the dialog checks:

- The amounts under **Apply** must add up to the amount received.
- Without an invoice, a stay cannot take more than it owes up to today, and the whole payment cannot be more than the balance due.
- A payment against an invoice can only go to the stays of that invoice, and not for more than the invoice still asks, for each stay and in all.
:::

::: if route:admin.sheet.companies.payments.proof "Open a proof of payment"
## How to open a proof of payment

On the **Payments** tab, click the paperclip on a payment to open the PDF or photo that was attached.
:::

::: if route:admin.sheet.companies.payments.edit "Correct a company payment"
## How to correct a company payment

1. Open the company's statement and click the **Payments** tab.
2. Click the pencil (**Edit payment**) on the payment. The same pencil is on the payment in the guest panel of a stay it covers.
3. Change what is wrong on the **Edit payment** page.
4. Click **Save changes**. You are back on the **Payments** tab with the message **Payment updated.**

![The Edit payment page of a company payment](shot:company-statements-edit-payment)

1. **Method**, **Amount** and **Paid on**. Below them are the details of the method and the proof, as when the payment was recorded.
2. One line per stay: the stays this payment covers come first, then the company's other stays that still owe.
3. **Most it can take**: what that stay can get from this payment.
4. **Amount**: the part of the payment for that stay. Empty means nothing.
5. The check line. Both figures must be the same. It is red when they are not.
6. **Save changes**.

To move money from one stay to another, lower one amount and raise the other. When you change the payment's **Amount**, change the stay amounts too: they do not follow by themselves.

What to know:

- The stay amounts must add up to the payment.
- A stay cannot take more than **Most it can take**. For a payment against an invoice, only the stays of that invoice can take money.
- A stay that money was refunded to from this payment cannot get less than the refund, and the payment cannot go below all its refunds together.
- A refund is not edited. Remove it and record it again.
- **History** keeps your name, the old and new amount of the payment, and a changed date or reference. When money moves between stays, it also says what each of those stays had and has now.
- If the payment was counted in a closed shift and you change its amount or method, the page of that shift says so: see [Shift close](doc:shift-close).
- If you must attach a proof to your payments, you are asked for one only when the payment has none.
:::

::: if route:admin.sheet.companies.payments.destroy "Delete a company payment"
## How to delete a company payment

1. Open the company's statement and click the **Payments** tab.
2. Click the bin on the payment.
3. Confirm. The amount is taken back off every stay it covered, so those stays owe that money again.

A payment that was partly refunded to a guest cannot be deleted until the refund is removed.
:::

::: if route:admin.sheet.companies.print "Print a statement"
## How to print a statement

1. Open the company's statement.
2. Choose the status tab and the filters, so that the list shows the stays you want on paper.
3. Click **Print**.

The print holds every stay that matches the filters, not only the page you see. It is recorded first (who printed, when, the filters and the totals) and then opens in a new tab, ready to print or to save as a PDF.

To find an earlier print, click **Printed**. The **Printed statements** list shows the last 30 with **When**, **Printed by**, **Filters**, **Stays**, **Billed**, **Paid** and **Due**. Click **Open** to see one exactly as it was printed. Printing it again is noted as **printed again**.
:::

::: if route:admin.sheet.companies.csv "Export to CSV"
## How to export to a spreadsheet

- On the list of companies, click **Export CSV** to download the list.
- On a company's statement, click **CSV** to download its stays with guest, room, building, dates, days, rate, room total, restaurant, laundry, other, billed, paid, due, status, days since check-out and factures.

Both files follow the filters you have set and open in Excel.
:::

::: if history:sheet_companies "The History tab"
## How to see who changed what

Click the **History** tab on a company's statement. It lists what was done on this company's statement, for example payments recorded or deleted and statements printed, with who did it and when.
:::

## Who can do it

| Action | Permission on the Staffs form |
|---|---|
| Open the list and a company's statement, filter and sort | Company Statements → **View** |
| **Record payment**, **Record payment for selected**, open a proof | **Record company payments** |
| Correct a payment (the pencil) | **Edit company payments** |
| Delete a payment | **Delete company payments** |
| **Print**, **Printed** | **Print statements** |
| **Export CSV**, **CSV** | **Export to CSV** |
| **Generate invoice** | Invoices → **Generate collated invoices**. See [Invoices](doc:invoices). |

Some staff are set up so that they must attach a proof to every payment. For them **Proof of payment** is marked **Required**. The super admin can always do all of this.

## Problems and fixes

### Why is a guest not on the company's statement?

- The guest has no company, or another company, on the Daily Sheet. Open the guest and correct the company: see [The guest panel](doc:sheet-guest-panel).
- The guest is only reserved and has not checked in, or the stay was cancelled. Those are not counted.
- The statement opens on **Unsettled**. A stay that is fully paid is under **Paid** or **All stays**.

### Why is Outstanding higher than what the guests owe today?

Guests still in the house are counted to their planned departure. The line **… due so far** under **Outstanding** is what is owed up to today.

### Why is there no Record payment button?

Either the company owes nothing up to today, or you do not have the **Record company payments** permission.

### Why can't I save the payment?

- The check line does not say **Adds up**: it says how much is **not yet applied** or **too much**. Change the **Apply** amounts or click **Oldest first**.
- **"… only owes …"**: one stay was given more than it owes up to today. Lower its **Apply** amount.
- **"That is more than the balance due"**: the amount is higher than everything the company owes, or than what the chosen invoice still asks.
- The voucher number of a cash payment was already used. Check the number.
- The payment date is in the future.

::: if route:admin.sheet.companies.payments.edit "Correct a company payment"
### Why can't I save a correction?

- **"The amounts for the stays (…) must add up to the payment (…)."** Change the stay amounts, or the payment's **Amount**.
- **"… only owes … of this payment."** That stay was given more than **Most it can take**.
- **"… of this payment was refunded: it can't go below that."** Money was paid back from this payment. Type at least that amount.
:::

### Why does it say "Part of this payment was refunded to a guest. Remove the refund first."?

Money from this payment was given back to a guest. Remove that refund on the guest first (see [Payments, refunds and Quick Pay](doc:sheet-payments)), then delete the payment.

### Why does it say "There is nothing to print: no stay matches the filters."?

The list is empty with the tab and filters you chose. Pick another tab, for example **All stays**, or click **Clear**.

### Why is there no Generate invoice button?

The button is only shown for a company whose invoicing type collates stays into one invoice, when the list has a stay still to invoice, and to staff who may collate invoices. The invoicing type is set on the company record: see [Companies](doc:companies).

### Why does a company not appear in the list at all?

A company is listed once at least one of its guests has checked in on the Daily Sheet. A company with no guests yet has no statement.
