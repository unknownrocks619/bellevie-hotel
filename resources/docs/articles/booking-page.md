---
title: One booking
group: Reservations
order: 20
icon: bi-calendar-check
summary: The page of a single booking - status, people, rooms and dates, payments, the invoice, emails and history.
access: route:admin.bookings.show
pages: admin.bookings.*
---

## What it is for

Every booking has its own page. You reach it by clicking a booking in [Bookings and calendar](doc:bookings). The page follows the stay from start to end:

**Confirmed → Checked in → Checked out → Invoiced → Paid**

You set the first three steps. The last two follow by themselves: **Invoiced** when an invoice is made, **Paid** as payments are recorded.

## The screen at a glance

![The booking page on its Overview tab](shot:booking-page-overview)

1. The status of the booking. A small lock next to it means the booking has an invoice and is locked.
2. The buttons: the envelope emails the guest, **More** holds **Call**, **WhatsApp** and **Delete booking**, and **Change status** opens the list of statuses. When the guest has checked out, a **Generate invoice** button appears here too.
3. The summary: the dates and nights, the rooms and guests, who the stay is billed to, and when and where it was booked (Website or Front desk).
4. The progress strip. A gold tick means the step is done. You can click **Confirmed**, **Checked in** or **Checked out** to set that status.
5. The tabs of the page.
6. A red banner that only super admins see: someone changed an amount on this booking. See [Amount changes](doc:amount-changes).
7. **Total**, **Paid**, **Balance** and **Nights**.
8. The **Stay** card: each person with their dates, room and check-in button.
9. The **Payment** card: what the booking costs, what was paid, and **Record payment**.
10. **Primary contact**: the person the emails go to.
11. **Billing**: the company that pays, its invoice type and the tax exemption.
12. **Guest review**: the review the guest left, once everyone has checked out.

Further down the Overview tab are the **Invoice and Normalisée** card and the **Notes and requests** card.

A coloured notice tells you what needs attention: **Arriving today**, **The guest has not arrived** (**Nobody has arrived** when there are several people; with a **Mark as no-show** button), **Leaving today**, **Check-out is overdue**, or simply which night of the stay it is.

### The tabs

| Tab | What is on it |
|---|---|
| **Overview** | The most used parts of the other tabs on one page. |
| **Stay and guests** | Check-in and check-out per person, the guests' details, rooms, dates and rates. |
| **Payment and invoice** | The lines of the bill, every payment, the refund mark and the invoice. |
| **Emails** | The emails you can send and every email already sent. |
| **History** | What happened on the booking, newest first. |

::: if route:admin.bookings.status "Change the status of a booking"
## How to change the status

1. Click **Change status**.
2. Pick the new status:
   - **Pending**: waiting to be confirmed.
   - **Confirmed**: the booking is secured.
   - **Checked in**: the guest is in the hotel.
   - **Checked out**: the stay is finished and ready to invoice.

You can also click the step on the progress strip.

What happens:

- The status you set on the booking moves everyone on it. **Checked in** checks in every person, **Checked out** checks out every person. Going back to **Pending** or **Confirmed** clears the check-ins.
- When you set **Confirmed**, the confirmation email opens so you can check it and send it. Close it if you do not want to send it.
- When you set **Checked out**, a **Stay complete** box offers the next steps: show the review QR code, send the thank-you email, copy the review link, generate the invoice, or **Not now**.
- **Invoiced** and **Paid** are not in the list. They follow by themselves.

On a booking with several people you normally do not use this menu for arrivals. Check each person in when they arrive: see "How to check people in and out".
:::

::: if route:admin.bookings.no-show "Mark a no-show"
## How to mark a no-show

Use this when the guest did not come.

1. Click **Change status**, then **No-show** under **If it fell through**. Once the arrival day has passed, the red notice **The guest has not arrived** also has a **Mark as no-show** button.
2. Pick the reason from the list. The reasons are set up in [Settings → Bookings](doc:settings-bookings).
3. Add a note for staff if you want. It is added to the staff notes of the booking.
4. **Send an apology email to the guest** is already ticked when the booking has an email address. Check the address, subject and message, or untick it if you do not want to send it.
5. Click **Mark no-show & send email**, or **Mark as no-show** when no email is being sent.

A no-show frees the room for other bookings.
:::

::: if perm:bookings.cancel & route:admin.bookings.status "Cancel a booking"
## How to cancel a booking

Click **Change status**, then **Cancelled** under **If it fell through**. The room is free again. The booking stays in the list on the **Cancelled** tab.

To bring a cancelled booking or a no-show back, change its status to **Pending** or **Confirmed**. The system first checks that every person's room is still free for their nights. If another booking has taken one since, the status does not change and a message names that booking: change the room or the dates on this booking first, then set the status again.
:::

## Stay and guests

![The Stay and guests tab](shot:booking-page-stay)

1. **Check in all** or **Check out all**, **Add person**, and the number of people.
2. **Check in** or **Check out** for one person, with what that person's stay costs.
3. The person's dates. Click a date to change it.
4. The person's room, with **Change room** and **View room**.
5. **Guests**: each person's contact details and past stays, with **Profile**, the envelope, **Edit**, **Make primary** and **Remove**.
6. **Rooms and rates**: one line per person with room, dates, nights and nightly rate. The pencil changes them.

::: if route:admin.bookings.people.check-in "Check people in and out"
### How to check people in and out

- Click **Check in** next to a person when they arrive, and **Check out** when they leave.
- **Check in all** and **Check out all** do it for everyone at once. **Check out all** also counts in the people who were never checked in.

The booking follows its people: it becomes **Checked in** as soon as one person is in, and **Checked out** when everyone is out.

The booking must be confirmed first: a pending booking has no check-in buttons.
:::

::: if route:admin.bookings.people.store "Add, edit and remove people"
### How to add a person

1. Click **Add person**.
2. Fill in the name and contact details, the room and the dates. The rate is the room's price unless you type another one.
3. Save.

The room must be free for those dates. The total of the booking is worked out again.

### How to edit or remove a person

- **Edit** changes the person's name and contact details.
- **Make primary** makes that person the primary contact: the emails then go to them. The person needs an email address first.
- **Remove** takes the person off the booking. A booking needs at least one person, and you cannot remove the primary contact: make someone else primary first.
:::

::: if route:admin.bookings.dates "Change the dates of a stay"
### How to change the dates

1. Click the **Check-in** or **Check-out** date of the person.
2. Pick the new date.

It is saved straight away. The room must be free for the new nights, and the total is worked out again at the person's nightly rate. If you move the check-in past the check-out, the check-out moves too and the number of nights stays the same.

On a booking with several people, change each person's dates on their own line.
:::

::: if route:admin.bookings.people.room "Move a person to another room"
### How to change the room

1. Click **Change room**, or the pencil on the person's line under **Rooms and rates**.
2. Pick the new room and save with the tick.

The new room must be free for the person's dates. The rate changes to the price of the new room, unless you type a rate yourself.
:::

::: if route:admin.bookings.price "Change the nightly rate"
### How to change the rate

1. Click the pencil on the person's line under **Rooms and rates**.
2. Type the new **Rate / night**. The line shows the new amount while you type.
3. Save with the tick, or press Enter. Esc cancels.
:::

The super admin is told about every change that affects the money (the room, the rate or the number of nights), with the old and the new values and your name. Moving the dates without changing the number of nights or the amount is not reported.

## Payment and invoice

![The Payment and invoice tab of a booking that is invoiced](shot:booking-page-payment)

1. The payment status and the **Record payment** button.
2. The lines of the bill: the nights and rate of each person, any discount, the tax, and the **Total**. Under them the bar shows the amount due (or the invoiced amount), what is paid and the balance.
3. One payment: how it was paid, its reference, the date and who recorded it. The **Proof** button (when a file is attached) opens the proof, the pencil corrects the payment and the bin removes it. You only see the buttons you may use.
4. **Mark refunded**, for money given back to the guest.
5. The invoice of the booking, with its number, type, amount and Normalisée number.
6. **Email invoice**, **Open / print** and **Delete**.
7. **Amend** changes the Normalisée number.

The payment status follows the payments by itself: **Unpaid** with no payment, **Partial** when part is paid, **Paid** when the balance is zero.

::: if route:admin.bookings.payments.store "Record a payment"
### How to record a payment

![The Record payment box](shot:booking-page-record-payment)

1. Choose how it was paid.
2. Type the **Amount**. **Full balance** fills in everything that is still due. You cannot record more than the balance.
3. Set the **Payment date**. It cannot be in the future.
4. Fill in the details for that method. They are all needed, except the last four digits of a card.
5. Add the proof: a photo or PDF of the receipt, cheque, card slip or transfer slip, up to 10 MB.
6. Click **Record payment**.

| Method | What you fill in |
|---|---|
| **Cash** | The voucher or receipt number you gave the guest. A number can be used only once. |
| **Cheque** | Cheque number, bank name, account owner and cheque date. |
| **Card** | The bank (from the list in [Settings → Payments](doc:settings-payments)), the authorisation code and, if you have them, the last four digits. |
| **Virtual card** | Transaction ID, transaction date and card holder name. |
| **Bank transfer** | Which of our accounts received it, the sender, the sender's bank, the transfer reference and the transfer date. |
| **Other** | A reference and what it was. |

The proof is **Optional** for most staff. If your account has **Require proof of payment**, the box says **Required** and the payment is not saved without a file.

You cannot record a payment on a booking that is marked refunded.
:::

::: if route:admin.bookings.payments.proof "Open a payment proof"
### How to open a proof

Click **Proof** on the payment's line. The file opens in a new tab. Proofs are stored privately: only staff with this permission can open them.
:::

::: if route:admin.bookings.payments.edit "Correct a payment"
### How to correct a payment

1. Click the pencil (**Edit payment**) on the payment's line.
2. Change what is wrong on the **Edit payment** page.
3. Click **Save changes**. You are back on the booking with the message **Payment updated.**

![The Edit payment page of a booking payment](shot:booking-page-edit-payment)

1. **Method**: how the money was paid.
2. **Amount**.
3. **Paid on**: the day the money came in. It cannot be in the future.
4. The details of the method. They change when you change the **Method**.
5. The proof. Choose a file to add one, or to put another in its place. Leave it empty to keep what is there.
6. **Save changes**. **Cancel** beside it leaves the payment as it was.

What to know:

- The amount cannot be more than the balance due plus what this payment already covers.
- If you must attach a proof to your payments, you are asked for one only when the payment has none.
- The payment status follows the new amount by itself.
- The booking's **History** tab keeps the old and new values with your name. Who first recorded the payment does not change.
- On a booking that has an invoice, only a super admin can correct a payment.
:::

::: if route:admin.bookings.payments.destroy "Remove a payment"
### How to remove a payment

Click the bin on the payment's line and confirm. The amount is taken off what was paid and the payment status follows. The removed payment stays visible in History.

On a booking that has an invoice, only a super admin can remove a payment.
:::

::: if route:admin.bookings.payment "Mark a booking refunded"
### How to mark a refund

When the money was given back to the guest, click **Mark refunded**. The payment status becomes **Refunded**. This is only a mark: it does not move any money and does not remove the payments. **Clear refund** takes the mark off again.
:::

::: if route:admin.bookings.invoice.store "Generate the invoice"
### How to generate the invoice

The guest must be checked out first.

1. Click **Generate invoice**.
2. Check the **Issue date**.
3. Add extra lines if the guest had other costs, each with a type, description, quantity, days and rate.
4. Check the discount, the service charge and the tax.
5. Add **Notes to guest** and **Terms** if needed.
6. To email it next, tick **Email it to the guest after generating**: the email opens with the PDF attached, and nothing is sent until you press send.
7. Click **Generate invoice**.

The invoice gets the next invoice number and the booking is **locked**: dates, rooms, people, rates and status can no longer be changed. You can still record payments, send emails and use the review links.

How a stay is invoiced depends on the invoice type of its company, shown on the **Billing** card:

- **Individual invoices** (and guests without a company): each stay gets its own invoice here.
- **Collated only**: the company gets one invoice for many stays. You cannot generate an invoice here; click **Add to queue** instead. The collated invoice is made from [Invoices](doc:invoices).
- **Collated and individual**: you can do either, or both.

**Remove from queue** takes a stay out of the queue again.

For a tax-exempt stay you must tick that you have checked that the payment is made through the company's billing. The exemption applies only then.
:::

::: if route:admin.bookings.invoice.show "Open or print the invoice"
### How to open or print the invoice

Click **Open / print** on the invoice's line. The invoice opens on its own page, ready to print or save as PDF.
:::

::: if route:admin.invoices.email-composer "Email the invoice"
### How to email the invoice

Click **Email invoice**, check the address, the subject and the message, and send. The invoice is attached as a PDF.
:::

::: if route:admin.invoices.booking-normalisee "Send to Normalisée"
### How to record the Normalisée number

The Normalisée invoice is the official tax invoice. You make it on the tax office's site and write its number down here.

1. Make sure the guest is checked out and at least one payment is recorded. Without a payment the page refuses.
2. Click **Send to Normalisée**. The first time, the tax office's site opens in a new tab; after that the button reads **Normalisée entry**.
3. Type the Normalisée invoice number and its date. When the booking has no invoice of ours yet, also check **Total on it**.
4. Save.

A number can be on one invoice only. If the booking has no invoice of ours yet, the number is saved as a Normalisée-only invoice, and this also locks the booking.
:::

::: if perm:invoices.normalisee_amend & route:admin.invoices.booking-normalisee "Change a Normalisée number"
### How to change a Normalisée number

Click **Amend** next to the number, correct the number or its date, and save.
:::

::: if route:admin.bookings.invoice.destroy "Delete the invoice"
### How to delete the invoice

Click **Delete** on the invoice's line and confirm. The booking is unlocked and can be changed again. The super admin is told. A collated invoice is deleted from [Invoices](doc:invoices), not from here.
:::

::: if route:admin.bookings.company "Change who pays"
## How to change the company

On the **Billing** card, click **Add company** or **Change company**, search for the company and save. Only active companies can be picked. The invoice type of the new company then decides how the stay is invoiced.

If the stay was in a company's queue for a collated invoice, changing the company takes it out of the queue. If the stay is marked tax exempt, remove the exemption first.
:::

::: if route:admin.bookings.tax-exempt "Mark a stay tax exempt"
## How to mark a stay tax exempt

On the **Billing** card, click **Mark exempt**. It works only when the company is marked exempt in [Companies](doc:companies) and its certificate is on file; otherwise the card says what is missing. The tax is taken off the booking. **Remove** puts it back.
:::

::: if route:admin.bookings.notes "Edit the notes"
## How to edit the notes

On the **Notes and requests** card, click the pencil. **Special requests** are the guest's wishes. **Staff notes** are for staff only; the guest never sees them. Save when you are done.
:::

::: if route:admin.bookings.send-confirmation-email "Send emails to the guest"
## How to send emails

The **Emails** tab lists what you can send:

- **Booking confirmation**: the dates, room and amount. Send it when the booking is confirmed, or again after a change.
- **Thank-you & review**: after check-out, with the link to leave a review.

Each one opens first, so you can check the address and the text, and then you send it. When the booking has several people, each other person with an email address also has a button of their own, which sends them the booking confirmation.
:::

## Emails sent and review tools

On the **Emails** tab, **Emails sent** lists every email with the date and who sent it. **View** shows exactly what the guest received.

After check-out the same tab has the review tools: **Show review QR to guest** puts a large QR code on the screen for the guest to scan, **Copy review link** copies the link so you can paste it into a message, and **Manage review** (for staff who may see [Guest reviews](doc:guest-reviews)) opens the review once it is written.

::: if route:admin.bookings.destroy "Delete a booking"
## How to delete a booking

Click **More**, then **Delete booking**, and confirm. The booking is removed for good and the super admin is told. A booking with an invoice cannot be deleted: delete the invoice first. Nor can a booking with a payment recorded on it: you get a message with the amount. Remove the payments first (that needs **Delete payments**), or cancel the booking instead.

Delete only bookings made by mistake. For everything else use **Cancelled** or **No-show**, so the booking stays in the records.
:::

## History

The **History** tab on the page lists the key moments, newest first: when the booking was made, check-out (and each person's check-in and check-out when there are several), cancellation or no-show, payments recorded and removed, invoices, the thank-you email and the review.

::: if history:bookings "The full change log"
The **History** tab at the very top of the page, next to **Record**, opens the full change log: every field that was changed, the old and the new value, who did it and when.
:::

## Who can do it

The names are the ticks under **Bookings & Calendar** on the Staffs form, unless another module is named.

| Action | Permission |
|---|---|
| Open the booking page | View |
| Change the status, mark a no-show | Edit |
| Cancel a booking | Cancel bookings, with Edit |
| Check people in and out | Edit |
| Add, edit and remove people, change the company, edit notes, send emails | Edit |
| Change dates | Change stay dates |
| Move a person to another room | Change a person's room |
| Change the nightly rate | Change room price |
| Mark a stay tax exempt | Mark stays tax exempt |
| Record a payment | Record payments |
| Have to attach a proof to every payment | Require proof of payment |
| Open a proof | Open payment proofs |
| Correct a payment | Edit payments (on an invoiced booking: super admin only) |
| Remove a payment | Delete payments (on an invoiced booking: super admin only) |
| Mark or clear a refund | Mark refunded |
| Generate the invoice, add to or remove from the queue | Generate invoices |
| Open or print the invoice | Open / print invoices |
| Delete the invoice | Delete invoices |
| Record the Normalisée number | Send to Normalisée (under Invoices) |
| Change a Normalisée number | Amend Normalisée numbers, with Send to Normalisée (under Invoices) |
| Email the invoice | Email invoices (under Invoices) |
| Delete the booking | Delete |
| See the amount-changes banner | Super admin |

## Problems and fixes

### Why can't I change anything on this booking?

It has an invoice. The page says **Booking locked** and names the invoice. An invoiced booking cannot be changed, so that the invoice always matches the stay. If something really is wrong, someone who may delete invoices deletes the invoice (a collated one from [Invoices](doc:invoices)), you correct the booking, and a new invoice is generated.

### Why does it say the room is not available?

Another booking has that room for at least one of the nights. The message names the booking and its dates. Pick another room, or check the [calendar](doc:bookings) for a free one.

### Why can't I record a payment?

- The amount is more than the balance: the page says so and shows the balance.
- The booking is marked refunded: clear the refund first.
- The voucher number was already used on another cash payment.
- Your account must attach a proof and no file was added.
- A tax-exempt stay has a problem with the company's exemption: the message says what to fix in Companies.

### Why is there no Generate invoice button?

The guest is not checked out yet, the booking already has an invoice, or the company is billed by collated invoice only. In the last case use **Add to queue**.

### Why can't I send the stay to Normalisée?

A payment must be recorded first, and the guest must be checked out. A company billed by collated invoice only, or a stay already on a collated invoice, gets the number on that invoice in [Invoices](doc:invoices).

### Why can't I remove this person?

A booking needs at least one person, and the primary contact cannot be removed. Click **Make primary** on another person first.

### Why can't I check a person in?

The booking is still pending, so there are no check-in buttons: confirm it first. Once the stay is complete, invoiced, cancelled or a no-show, nobody can be checked in any more.

### Why is Cancelled missing from the status list?

You do not have **Cancel bookings**. You can still mark a no-show with a reason, or ask someone who may cancel.

### Why did the total change?

Someone changed the dates, the room, the rate, the people or the tax exemption. The full change log (the **History** tab at the top of the page, if your account has it) shows who and when. The super admin gets a notice when the amount changes.
