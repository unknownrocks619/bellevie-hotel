---
title: Proformas, proposals and payments
group: CRM
order: 30
icon: bi-funnel
summary: Quoting a lead with a proforma, recording that the proposal was sent, taking payments and issuing the invoice when there is no room booking.
access: route:admin.leads.show
---

## What it is for

Once you know what the client wants, you put a price on it. On a lead this happens in four steps:

1. The **requirements**: the room, hall, meal and service lines with their rates.
2. A **proforma**: the priced offer made from those lines, with service charge and VAT.
3. The **proposal**: the record that the offer was sent by email or handed over on paper.
4. **Payments** and the **invoice**, for a lead that is paid without a room booking, such as a conference or a banquet.

All of it is on the lead's page, on the tabs **Quote and payments** and **Proposal**. Open a lead from **CRM → Leads & Enquiries**. See [One lead](doc:lead-page) for the rest of the page.

A lead that has a room booking is paid and invoiced on the booking, not here: see [One booking](doc:booking-page).

## The Quote and payments tab

![The Quote and payments tab with its four cards](shot:lead-money-quote)

1. **Requirements and rates**: the lines, their version, and whether they are locked. **Edit** changes them, **New requirement** starts a new version, **Generate proforma** prices them.
2. **Proformas**: every proforma of the lead. The newest is marked **Latest**. The icons on a proforma are print, send by email, generate the invoice (on the latest only) and delete.
3. **Payments**: the amount to pay, what has been **Paid** and the **Balance**, with every payment under it. The card appears once the lead has a proforma or a payment, and only while it has no booking.
4. **Invoice**: the invoice of the lead, or **Generate invoice** when there is none.

::: if route:admin.leads.quick-update "Edit the requirements and rates"
## How to change the requirements

1. On **Requirements and rates**, click **Edit**. On a lead without lines the button reads **Add**.
2. Add or change the lines: room, number of rooms, nights and rate per night; for a hall, a meal or a service the quantity, the days and the rate.
3. Click **Save**.

The **Estimated value** under the lines is every line's quantity times its nights or days times its rate, added together. It reads **(before tax)** unless a room's rate already includes VAT.

### Locked lines and versions

Once a proforma has been made from the lines, they are locked for staff (the card shows **Locked**): the proforma must keep matching what was quoted. A super admin can still change them.

To quote something different, click **New requirement**. The lines are copied into the next version (**Version 2**, **Version 3** …), which you can edit, and the lead moves to the negotiation stage if the hotel's status rules say so. The earlier versions stay readable under **Earlier versions**. Staff can make one proforma for each version; a super admin can make more.

Deleting the only proforma of the current version unlocks its lines again.
:::

::: if route:admin.leads.proformas.store "Generate a proforma"
## How to make a proforma

![The form that opens under the lines when you click Generate proforma](shot:lead-money-proforma)

1. Click **Generate proforma** on **Requirements and rates**, or **New proforma** on the **Proformas** card.
2. Check the **Issue date**. It starts on today and is required.
3. Check **Valid until**. It starts 7 days after the issue date and cannot be before it.
4. Choose the **Rate type** if one applies. The form suggests the one that fits the organization's type. A rate type with a percentage sets the discount to that share of the lines, and the **Discount** field is then filled in for you.
5. Without a rate type, type a **Discount** amount if you agreed one.
6. Check **Service charge %** and **VAT %**. The service charge and the terms start with the values from [Settings → Leads](doc:settings-leads), where the rate types are kept too. For a tax-exempt lead, VAT is 0 and cannot be changed.
7. Write **Notes to client** if you want a line on the proforma. **Terms and conditions** starts with the hotel's standard text.
8. To send it straight away, tick **Email it to … after creating**.
9. Click **Create and open**.

The proforma gets its number, such as **PI-2026-0002**, and opens as a printable page in a new tab. With the email box ticked, the email window opens instead with the PDF attached; nothing is sent until you click **Send email**. A lead that is still **New** or **Contacted** moves to the proforma stage if the hotel's status rules say so.

### How the proforma total is worked out

1. **Subtotal**: the lines added together. A room whose rate already includes VAT is shown without it, so the subtotal never contains VAT.
2. Minus the **Discount**.
3. Plus the **Service charge**: the percentage of the subtotal after discount.
4. Plus **VAT**: the percentage of the subtotal after discount plus the service charge. It is 0 for a tax-exempt lead.

The result is the **Total**, which is the amount to pay. The lead's **Estimated value** does not change: it stays the sum of the lines.
:::

::: if route:admin.leads.proformas.show "Open, print or email a proforma"
## How to print or send a proforma again

On the **Proformas** card, click the printer icon to open the printable page, or the envelope icon to open the email window with that proforma attached. The lead needs an email address for the envelope.
:::

::: if route:admin.leads.proformas.destroy "Delete a proforma"
## How to delete a proforma

Click the red bin on the proforma and confirm. Use it for a proforma made by mistake. The deletion is written to the lead's timeline.
:::

## The Proposal tab

![The Proposal tab with one email proposal recorded](shot:lead-money-proposal)

1. The summary: whether a proposal went out **By email** and by **Physical delivery**, how many times and when.
2. The two lists: **By email** and **Physical delivery**.
3. **Send proposal by email** opens the email window with the latest proforma attached.
4. **Record email proposal** (or **Record physical delivery** on the other list) writes down a proposal that was sent outside the system.
5. One record: who it was sent to, the rate type, what was offered, until when it is valid, and its status.

Recording the first proposal moves a lead that is still at an early stage to the proforma stage, and sets **Last contacted**.

::: if route:admin.leads.emails.store & route:admin.leads.proformas.show "Send the proposal by email"
## How to send the proposal from the system

1. Click **Send proposal by email**. The button needs a proforma and an email address on the lead.
2. Check the message and click **Send email**.

The email records itself on the **Proposal** tab with a **Recorded from the email** label, so you do not record it a second time.
:::

::: if route:admin.leads.proposals.store "Record a proposal that was sent or delivered"
## How to record an email proposal

1. On **By email**, click **Record email proposal**.
2. Under **Proposal**, choose the proforma that was sent, or **No proforma: attach files only**.
3. Choose the **Rate type offered** if there was one.
4. Enter the **Sent date**. It is required and cannot be in the future.
5. Check the **Recipients**. The list starts with the lead's contact. Each recipient needs a name and an email; the job title is optional. You can list up to 20.
6. Fill in **Room categories offered** and tick the **Included services**: **Breakfast**, **Wi-Fi**, **Airport pickup**, **Meeting hall**, **Catering**, **Restaurant**, **Laundry**, **Gym and wellness**, **Parking**. You can add your own.
7. Enter **Valid until**, not before the sent date.
8. Set the status: **Sent**, **Opened** or **Awaiting feedback**. You set it by hand from what the client tells you; the system does not track whether the email was read.
9. Under **Attachments**, **Keep a copy of the chosen proforma as a PDF with this record** is ticked already (it is offered to staff who may open proformas). Add up to 10 other files, PDF or photo, of up to 10 MB each.
10. Click **Save proposal record**.

## How to record a physical delivery

1. Click **Physical delivery**, then **Record physical delivery**.
2. Choose the **Proposal delivered** and the **Rate type offered**.
3. Enter **Drop-off date & time**, **Delivered by**, **Received by (full name)** and the **Receiver's job title**. All four are required.
4. Attach the **Proof of receipt**, for example a photo of the signed delivery slip. **Save delivery** stays grey until a file is attached.
5. Describe what was handed over under **Offer submitted: rates, options and commercial terms**.
6. Click **Save delivery**.

## How to change or delete a proposal record

- Click a status on an email record to change it.
- Click the pencil to edit the record.
- Click the bin to delete it. Its files are deleted with it. An email sent from the system stays on the **Activity** tab.
:::

::: if route:admin.leads.proposals.file "Open the files of a proposal"
The files attached to a proposal record open through a private link that works for 5 minutes. Click the file again if the link has run out.
:::

::: if route:admin.leads.payments.store "Record a payment on a lead"
## How to record a payment

![The Record payment window](shot:lead-money-payment)

1. On the **Payments** card, click **Record payment**.
2. Under **How was it paid?** click the method: **Cash**, **Cheque**, **Card**, **Virtual card**, **Bank transfer** or **Other**.
3. Type the **Amount**, or click **Full balance**. It cannot be more than the balance.
4. Check the **Payment date**. It cannot be in the future.
5. Fill in the details the method asks for:

| Method | Required details |
| --- | --- |
| **Cash** | **Voucher / receipt number**. A number can be used only once. |
| **Cheque** | **Cheque number**, **Bank name**, **Account owner**, **Cheque date**. |
| **Card** | **Bank**, **Authorisation code**. **Card last 4 digits** is optional. |
| **Virtual card** | **Transaction ID**, **Transaction date**, **Card holder name**. |
| **Bank transfer** | **Received into (our account)**, **Sender / account holder**, **Sender bank**, **Transfer reference**, **Transfer date**. |
| **Other** | **Reference** and **What was it?** |

6. Under **Proof of payment**, add the receipt, cheque, card slip or transfer slip: a PDF or a photo of up to 10 MB. The label says **Optional** or **Required**. It is required for staff who have "Require proof of payment".
7. Click **Record payment**.

The amount to pay is the invoice total once the lead has an invoice, and the latest proforma's total before that. **Balance** is that amount minus **Paid**. The pill on the card reads **Partial** while something is still owed and **Paid** when nothing is.
:::

::: if route:admin.leads.payments.proof "Open a payment proof"
Click **Proof** on a payment to open the file that was attached.
:::

::: if route:admin.leads.payments.edit "Correct a payment on a lead"
## How to correct a payment

1. On the **Payments** card, click the pencil (**Edit payment**) on the payment.
2. Change what is wrong on the **Edit payment** page.
3. Click **Save changes**. You are back on the lead with the message **Payment updated.**

The page is the same for every payment. This example is a payment on a booking:

![The Edit payment page](shot:booking-page-edit-payment)

1. **Method**: how the money was paid.
2. **Amount**.
3. **Paid on**: the day the money came in. It cannot be in the future.
4. The details of the method. They change when you change the **Method**.
5. The proof. Choose a file to add one, or to put another in its place. Leave it empty to keep what is there.
6. **Save changes**. **Cancel** beside it leaves the payment as it was.

What to know:

- The amount cannot be more than the balance plus what this payment already covers.
- If you must attach a proof to your payments, you are asked for one only when the payment has none.
- The lead's **Activity** tab notes the old and new amount, and [History](doc:history) keeps them with your name.
- On a lead that has an invoice, only a super admin can correct a payment.
:::

::: if route:admin.leads.payments.destroy "Remove a payment"
## How to remove a payment

Click the red bin on the payment and confirm. The payment is taken out of **Paid** but stays visible in [History](doc:history). On a lead that has an invoice, only a super admin can remove a payment.
:::

::: if route:admin.leads.invoices.store "Generate the invoice of a lead"
## How to generate the invoice

The invoice is built from the latest proforma: same lines, same discount, service charge and VAT.

1. On the **Invoice** card, click **Generate invoice**. On a confirmed lead the button is also in the header.
2. Check the **Invoice date**. It is required.
3. Add **Notes** to print on the invoice, and adjust the **Terms** if needed.
4. For a tax-exempt lead, tick **I have checked that the payment is made through the company's billing.**
5. To send it straight away, tick **Email the invoice to … after generating**.
6. Click **Generate invoice** at the bottom of the window and confirm.

The invoice gets its number and is listed on the **Invoice** card, and a PDF copy is stored privately. From this moment the lead's status is locked: an open lead can only be closed as **Confirmed** or **Lost**, and a closed lead keeps its status.

If you later create the room booking for an invoiced lead, the booking is made as a record that is already checked out, with the invoice attached and the lead's payments moved to it.
:::

::: if route:admin.leads.invoices.show "Open, download or email the invoice"
On the invoice row, the icons download the PDF, open the printable page and open the email window with the invoice attached.
:::

::: if route:admin.invoices.normalisee "Record the Normalisée number"
On the invoice row, **Record Normalisée number** stores the official number and its date. The lead needs at least one recorded payment first.
:::

::: if route:admin.invoices.lead-normalisee & route:admin.leads.invoices.store "Send to Normalisée before there is an invoice"
When the lead has no invoice of ours yet, **Send to Normalisée** on the **Invoice** card records the official number on its own. It also needs a recorded payment, and it locks the lead's status like an invoice.
:::

::: if route:admin.leads.invoices.destroy "Delete the invoice"
## How to delete the invoice

Click the red bin on the invoice and confirm. The invoice stays listed as deleted and its number is never used again (a Normalisée number that was recorded on its own can be used again). The lead's status is unlocked, and you can generate a new invoice.
:::

## Tax-exempt leads

A lead marked as exempt cannot get a proforma, be confirmed, be invoiced or take a payment until the hotel holds the exemption document. That is either a document on the lead in the **Tax exemption** category with its PDF uploaded, or the certificate of the company the lead is linked to. The alert at the top of the lead says what is missing. See [Documents and signing](doc:documents) and [Companies](doc:companies).

## Who can do it

| Action | Permission on the Staffs form |
| --- | --- |
| See the tabs | Leads & Enquiries → View |
| Edit the lines, start a new requirement | Leads & Enquiries → Edit |
| Make a proforma | Leads & Enquiries → Generate proformas, and Open / print proformas to see it |
| Print or email a proforma | Leads & Enquiries → Open / print proformas |
| Delete a proforma | Leads & Enquiries → Delete proformas |
| Send the proposal by email | Leads & Enquiries → Edit and Open / print proformas |
| Record, edit or delete a proposal record | Leads & Enquiries → Record service proposals |
| Open a proposal's files | Leads & Enquiries → Open proposal files |
| Record a payment | Leads & Enquiries → Record payments |
| Open a payment proof | Leads & Enquiries → Open payment proofs |
| Must attach a proof to every payment | Leads & Enquiries → Require proof of payment |
| Correct a payment | Leads & Enquiries → Edit payments (on an invoiced lead: super admin only) |
| Remove a payment | Leads & Enquiries → Delete payments |
| Generate the invoice | Leads & Enquiries → Generate invoices |
| Open, download or email the invoice | Leads & Enquiries → Open / download invoices (emailing also needs Edit) |
| Delete the invoice | Leads & Enquiries → Delete invoices |
| Record the Normalisée number | Invoices → Send to Normalisée (when there is no invoice of ours yet, also Leads & Enquiries → Generate invoices) |

## Problems and fixes

### Why does it say "Add at least one room / hall / food item to the lead before issuing a proforma."?

The lead has no lines. Click **Edit** (or **Add**) on **Requirements and rates**, add what the client asked for, save, and try again.

### Why can't I make a second proforma?

Each requirement version can have one proforma. Click **New requirement**, change the lines, then generate the new proforma. The earlier one stays on the **Proformas** card.

### Why is there no Payments card?

The card appears once the lead has a proforma. While the lead has a booking it is hidden: payments are recorded on the booking.

### Why does it say "That is more than the balance due"?

The amount is higher than what is still owed. Click **Full balance**, or type a smaller amount. If you see "The balance changed: reload the page.", a colleague recorded a payment in the meantime: reload and check the balance.

### Why can't I generate the invoice?

The message tells you which case applies:

- "Issue a proforma first: the invoice is built from the latest proforma."
- "This lead already has an invoice. Delete it to issue a new one."
- "This lead has a booking: issue the invoice from the booking after check-out."
- "This lead is lost. Reopen it to issue an invoice."
- A message that starts "This lead is VAT exempt": the exemption document is missing (see Tax-exempt leads above).

### Why is there no pencil on a payment?

You do not have **Edit payments** under **Leads & Enquiries**, or the lead has an invoice. On an invoiced lead only a super admin can correct a payment.

### Why can't I remove a payment?

The lead has an invoice: "This lead is invoiced: only a super admin can remove one of its payments." Ask a super admin, or delete the invoice first if it was made by mistake.

### Why is Save delivery grey?

A physical delivery needs its **Proof of receipt**. Attach the file and the button becomes active.

### Why is Send proposal by email grey?

Hold the mouse over it: either the lead has no proforma yet (generate one on **Quote and payments**), or you do not have "Open / print proformas". When the lead has no email address the button is not shown at all.
