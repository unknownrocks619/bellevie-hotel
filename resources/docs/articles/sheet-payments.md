---
title: Payments, refunds and Quick Pay
group: Client Sheet
order: 40
icon: bi-cash-coin
summary: Record money from a guest, attach the proof, share one payment between rooms, pay money back, and correct or remove a payment entered by mistake.
access: route:admin.sheet.payments.store | route:admin.sheet.refunds.store | route:admin.sheet.payments.split | route:admin.sheet.payments.destroy | route:admin.sheet.payments.edit
---

## What it is for

Every amount a guest pays is recorded as a payment on their stay. A payment lowers what the guest still owes at once, on the row, in [the guest panel](doc:sheet-guest-panel) and in the totals at the top of the [Daily Sheet](doc:daily-sheet). The same payment is counted in Transactions and when the shift and the day are closed.

This article covers the money of one guest:

- recording a payment, with its details and its proof;
- **Quick Pay**, to record a payment by picking the room;
- sharing one payment between several rooms;
- paying money back (a refund);
- correcting a payment that was typed wrong;
- removing a payment or a refund that was entered by mistake.

A payment from a company for several of its guests is recorded on the company's statement instead: see [Company statements](doc:company-statements).

A payment that was typed wrong can be corrected by staff who have **Edit payments**. Without it, the way to correct one is to remove it and record it again, which needs **Delete payments**. A refund is never edited: remove it and record it again.

::: if route:admin.sheet.payments.store "Record a payment"
## How to record a payment

Open the **Record payment** form in one of these ways:

- the cash icon on the guest's row of the sheet;
- **Record payment** in the bottom bar of the guest panel, or beside the **Payments** heading on its **Bill** tab;
- **Quick Pay** at the top of today's sheet (see below).

![The Record payment form](shot:sheet-payments-record)

1. The top line names who pays: the guest, the room and what is due now.
2. **Payment method**: **Cash**, **Cheque**, **Card**, **Virtual card**, **Bank transfer** or **Other**.
3. **Amount**: what you received. **Full balance** fills in exactly what is due.
4. **Payment date**: the day the money came in. It starts on today and cannot be in the future.
5. **Share with other rooms** (only if you may split payments): for money that partly belongs to another room. See "How to share a payment between rooms".
6. The details of the method you chose. They change with the method: see the table below.
7. The proof: drop a file in the box or click it to choose one.
8. The line at the bottom tells you what this payment does: **Pays what is due in full**, or how much it **leaves due**.
9. **Record payment** saves.

Steps:

1. Open the form and check the name and room in the top line.
2. Choose the **Payment method**.
3. Type the **Amount**, or click **Full balance**.
4. Check the **Payment date**.
5. Fill in the details of the method.
6. Attach the proof if you have it, or if it is required for you.
7. Click **Record payment**. The message reads **Payment recorded.**

Things to know:

- A guest may pay **less** than what is due (a part payment) or **more** (paying ahead). Money paid ahead shows as **In credit** until the room charge catches up.
- You can take a payment from a guest who is only expected, and from a guest who has already checked out and left owing.
- A new payment takes the **REFUND** label off the guest's row, if it had one.
- The payment is dated on the **Payment date** you give. The sheet of an earlier day does not count a payment dated after it.

### The details of each method

| Method | What you fill in |
|---|---|
| **Cash** | **Voucher / receipt number**: required. Each number can be used once in the whole system. |
| **Cheque** | **Cheque number**, **Bank name**, **Account owner** and **Cheque date**. |
| **Card** | The **Bank** (from the list set under **Settings → Payments**), the **Authorisation code** and, if you wish, the **Card last 4 digits**. |
| **Virtual card** | **Transaction ID**, **Transaction date** and **Card holder name**. |
| **Bank transfer** | **Received into (our account)**, **Sender / account holder**, **Sender bank**, **Transfer reference** and **Transfer date**. |
| **Other** | **Reference** and **What was it?** |

The form marks the fields that are required. A date in these details (a cheque date, for example) may lie up to 60 days ahead, for a post-dated cheque.

### The proof

The proof is a photo or scan of the receipt, the cheque, the card slip or the transfer advice.

- Accepted files: PDF, JPG, PNG, WebP or HEIC, up to 10 MB.
- The box says **Optional** or **Required**. It is required only for staff who have **Require proof of payment** ticked on their account. For them every payment needs a proof, whatever the method. A Super Admin is never forced.
- After saving, a paperclip on the payment line in the guest panel opens the proof.

### Paying against an invoice

When the guest has an invoice that still waits for money, the form shows **Against invoice**.

- Leave it on **Not against an invoice** for a general payment.
- Pick an invoice to settle it: the amount is filled in with what the invoice still asks, and you cannot pay more than that against it. The message then reads **Payment recorded against invoice …**.

A payment against an invoice cannot be shared with other rooms.

## How to use Quick Pay

**Quick Pay** is for the moment a guest comes to the desk to pay and you only know the room number. It is on today's sheet only.

![Quick Pay with a room chosen](shot:sheet-payments-quick-pay)

1. The top line. It says **Quick Pay** until you choose a guest, then it names the guest, the room and what is due.
2. The buildings. Click one to see only its rooms.
3. **Find a room or a guest**: type a room number or a name.
4. The rooms that owe something, laid out by floor like the floor map. If you may see amounts on the floor map, each room shows what it owes.
5. The guest of the room you clicked, with **Total**, **Paid** and **Due**.
6. The rest is the normal payment form.

Steps:

1. Click **Quick Pay**.
2. Click the room. If the room has one guest who owes, that guest is chosen at once. If there are several, click the right one.
3. Fill in the payment as described above and click **Record payment**.

Quick Pay only lists rooms where a guest who is in the house, or expected, still owes something today. When there are none it says **Nobody owes anything right now.** A guest who has paid in full, or who has already checked out, is not in the list: open that guest's panel and use **Record payment** there.
:::

::: if route:admin.sheet.payments.split "Share a payment between rooms"
## How to share a payment between rooms

Sometimes one guest pays for more than one room with a single payment: a colleague's room, or a family in two rooms. You record it **once**, with one voucher and one proof, and say which part belongs to which room. Each room's bill then shows its own part. In Transactions and in the shift and day close it stays one payment, counted once.

### While you record the payment

1. In the **Record payment** form, type the full **Amount** first.
2. Click **Share with other rooms**.
3. Pick the other room and type the amount that belongs to it. **Add a room** gives one more line. A room that owes something shows **owes …** beside its name.
4. Read the line under it: it says how much the paying room keeps and how much the other rooms take.
5. Finish the form and click **Record payment**.

The rooms offered are those of guests who are in the house or expected. The parts together cannot be more than the payment.

### After the payment is saved

![The Split a payment window](shot:sheet-payments-split)

1. The payment: its amount, method, reference and date.
2. **Who holds it**: the room you opened it from keeps the rest; each other room has its own amount and a **×** to take it off.
3. **Give a part to another room…**: search by room number or guest name to add a room.
4. The line that sums it up, or says what is wrong.
5. **Save split**.

Steps:

1. Open the guest panel of one of the rooms and go to the **Bill** tab.
2. On the payment line, click the share icon (**Share this payment with other rooms**).
3. Add a room, change an amount, or take a room off with **×**.
4. Click **Save split**. The message lists the new parts.

To put everything back on one room, take the other rooms off and save.

On each room's **Bill** tab the payment line then reads **share of …, with room …**, so everyone can see it is one payment.

Which payments can be shared:

- Only payments of a guest that were recorded in this system.
- Not a company payment, not a payment that came from the Google Sheet, not a payment against an invoice, and not a refund.
- A room's part cannot go below what was already paid back to that room from this payment. The **×** of such a room is greyed out.
:::

::: if route:admin.sheet.refunds.store "Refund a guest"
## How to pay money back (a refund)

A refund records that the hotel gave money back to the guest: they left early, paid twice, or moved to a cheaper room. The refund lowers **Paid** on the guest's bill, so the balance is right again.

Open the form from the guest panel: **Refund…** under the balance on **The bill**, or **Refund** beside the **Payments** heading. The buttons are there once the guest has at least one payment.

![The refund form with one payment chosen](shot:sheet-payments-refund)

1. The guest's payments, each with what was **Paid**, what was **Already refunded** and what **Can be paid back**.
2. The total of the payments you ticked.
3. **Refund amount**. **All of it** fills in everything the ticked payments can give back.
4. **Paid back by**: how the money goes back.
5. **Refund date**: today or earlier.
6. The details of that method, for example the voucher number for cash.
7. **Reason for the refund**: required.
8. **Name of the person who received it** and their **Signature** on the screen. **Clear** wipes the signature.
9. **Proof**: a file, for example the signed receipt.
10. **Record refund** saves.

Steps:

1. Tick the payment (or payments) the money is paid back from. The amount and the method are filled in from what you ticked. You can also tick none and type any amount. The app then does not compare it with what the guest paid, so check the figure.
2. Check the **Refund amount**. With payments ticked it cannot be more than they can still give back.
3. Choose **Paid back by** and fill in the details of that method.
4. Check the **Refund date**.
5. Type the **Reason for the refund** (at least 3 characters).
6. Check the name of the person who receives the money. It starts as the guest's name.
7. Let that person sign on the screen with a finger or the mouse, **or** attach the signed receipt as the **Proof**. One of the two is required.
8. Click **Record refund**. The message reads **Refund of … recorded for …**.

What happens then:

- The refund appears in **Payments** as a purple **Refund** line with a minus amount, the reason, who received it and the signature.
- **Paid** goes down by the refund, so what is due goes up by the same amount (or the credit goes down).
- The guest's payment status becomes **REFUND**. It stays until the next payment is recorded for the guest.
- The refund is counted as money out in Transactions and the day close on the refund date. A shift close counts it in the shift during which you record it.
:::

::: if route:admin.sheet.payments.edit "Correct a payment"
## How to correct a payment

1. Open the guest panel and go to the **Bill** tab.
2. Click the pencil (**Edit this payment**) on the payment line. A refund has no pencil.
3. Change what is wrong on the **Edit payment** page.
4. Click **Save changes**. The message reads **Payment updated.** To leave without changing anything, click **Cancel**.

The page is the same for every payment. This example is a payment on a booking:

![The Edit payment page](shot:booking-page-edit-payment)

1. **Method**: how the money was paid.
2. **Amount**.
3. **Paid on**: the day the money came in. It cannot be in the future.
4. The details of the method. They change when you change the **Method**.
5. The proof. Choose a file to add one, or to put another in its place. Leave it empty to keep what is there.
6. **Save changes**. **Cancel** beside it leaves the payment as it was.

What to know:

- A guest payment has no upper limit, because paying ahead is allowed. A payment against an invoice cannot be more than the invoice still asks, counting this payment.
- The amount cannot go below what was already paid back from this payment.
- A payment shared between rooms also shows **How much of it goes to each stay**. The amounts must add up to the payment. Give a room 0 to take it out. To add a room, use the share icon, not this page.
- A new voucher number is checked like the first one: a number that was already used is refused.
- If you must attach a proof to your payments, you are asked for one only when the payment has none.
- A payment that came from the Google Sheet without details can be corrected without filling them in, unless you change its **Method**.
- If the payment was counted in a closed shift and you change its amount or method, the page of that shift says so. The figures of the close stay as they were: see [Shift close](doc:shift-close).
- The guest's **History** tab notes who edited the payment and its old and new amount. On a shared payment, each other room whose part changed gets its own note.
- The pencil on a company payment needs **Edit company payments** and opens the company's page: see [Company statements](doc:company-statements).
:::

::: if route:admin.sheet.payments.destroy "Remove a payment or a refund"
## How to remove a payment or a refund

Use this only for something that was recorded by mistake. Money that was really given back to a guest is a refund, not a removal.

1. Open the guest panel and go to the **Bill** tab.
2. Click the **×** at the end of the payment line.
3. Read the question and confirm. The message reads **Payment removed.**

What it does to the money:

- **A payment**: the amount is no longer counted as paid. The guest owes it again.
- **A payment shared between rooms**: it is removed from every room it was shared with. The question names those rooms and their parts.
- **A company payment**: it is removed for the whole company, from all the stays it covered. The question says so.
- **A refund**: the question reads **Remove this refund? The money counts as paid again.** The **REFUND** label comes off the row.
- A payment that money was paid back from cannot be removed while its refund exists. Remove the refund first.

If the payment was already counted in a closed shift, the figures of that close stay as they were. The page of that shift then shows a notice that a payment was removed since it closed: see [Shift close](doc:shift-close).

The removal is kept in the guest's **History** tab with your name.
:::

## Who can do it

Permissions are ticked per person under **System → Staffs**, in the **Daily Sheet** row.

| Action | Permission on the Staffs form |
|---|---|
| **Record payment**, **Quick Pay**, open a proof | **Record payments** |
| Being obliged to attach a proof to every payment | **Require proof of payment** |
| **Share with other rooms**, the share icon on a payment line | **Split payments between rooms** |
| **Refund…** / **Refund** | **Refund payments** |
| The pencil on a payment line: correct a payment | **Edit payments** |
| The pencil on a company payment | Company Statements → **Edit company payments** |
| Remove a payment or a refund | **Delete payments** |
| See what each room owes inside Quick Pay | **See amounts on the floor map** |

**Edit payments**, **Refund payments** and **Split payments between rooms** are not part of **Record payments**: each is ticked separately. Nobody has **Edit payments** until it is ticked. A Super Admin always has it.

## Problems and fixes

### Why is there no pencil on a payment?

Either the line is a refund, or you do not have **Edit payments** (for a company payment: **Edit company payments**).

::: if route:admin.sheet.payments.edit "Correct a payment"
### Why can't I save a correction?

- **"… of this payment was refunded: it can't go below that."** Money was paid back from this payment. Type at least that amount.
- **"The amounts for the stays (…) must add up to the payment (…)."** Change the room amounts until the line under the table shows the same figure twice.
- **"… only owes … of this payment."** The payment settles an invoice and that room cannot take more. Lower the amount.
:::

### Why does it say "Voucher number … is already used"?

A cash voucher number can be used once in the whole system: on the Client Sheet and on bookings. The message says where it was used. Check the number on the receipt. If the other payment is the mistake, that one has to be removed first.

### Why is the proof Required for me and not for my colleague?

**Require proof of payment** is ticked on your account. A Super Admin can change it under **System → Staffs**.

### Why was my proof refused?

The file must be a PDF, JPG, PNG, WebP or HEIC of at most 10 MB. A photo from a phone that is too large can be sent again at a lower quality, or as a PDF scan.

### Why can't I pick tomorrow as the payment date?

A payment cannot be dated in the future. Record it on the day the money really comes in. Only the dates inside the method details (a cheque date, for example) may be up to 60 days ahead.

### Why is there no cash icon on the guest's row?

The icon is only on rows where something is still due, or where an invoice still waits for money. To take a payment ahead, open the guest and click **Record payment** in the panel.

### Why is the room not in Quick Pay?

Quick Pay lists only guests who are in the house or expected and who owe something today. A guest who has paid, is in credit, or has checked out is not listed. Open that guest's panel instead.

### Why is the Quick Pay button missing?

It is on today's sheet only. On another day click **Today** first. Without **Record payments** you never see it.

### Why does it say "That invoice asks nothing more of this guest."?

The invoice you picked under **Against invoice** was paid in the meantime. Choose **Not against an invoice** or another invoice.

### Why does it say "The rooms take … but the payment is …"?

The amounts you gave to the other rooms are together more than the payment itself (the message can also read **The shares add up to more than the payment**). Lower them, or raise the amount of the payment.

### Why does it say "One of those rooms is no longer on the sheet."?

A room you shared with was removed from the sheet, or merged into another row, while your form was open. Open the form again and pick the rooms anew.

### Why is there no share icon on a payment?

You do not have **Split payments between rooms**, or the payment is one that cannot be shared: a company payment, a payment from the Google Sheet, a payment against an invoice, or a refund.

### Why can't I take a room off a shared payment?

Part of that room's share was already paid back to it. The amount for that room cannot go below what was refunded. Remove the refund first if it was a mistake.

### Why is there no Refund button?

You do not have **Refund payments**, or the guest has no payment yet.

### Why does the refund say "That is more than the chosen payments can give back"?

The amount is higher than what is left on the payments you ticked, after earlier refunds. Lower the amount, tick another payment as well, or untick all of them to type a free amount.

### Why does it say "Everything on the chosen payments has already been refunded."?

The payments you ticked were paid back in full before. In the form such a payment shows **Nothing left** and cannot be ticked. Check the **Payments** list for an earlier refund.

### Why does the refund ask for a signature?

A refund needs evidence that the guest got the money: either the signature on the screen, or a file under **Proof** (the signed receipt). Give one of the two.

### Why can't I remove a payment: "Part of this payment was refunded. Remove the refund first."?

Money was paid back from this payment. Remove the purple refund line first, then the payment.

### Why does the row still say REFUND?

The label stays until the next payment is recorded for the guest or the refund is removed.

### Why did the amount due go up after a refund?

A refund lowers **Paid**. If the bill itself did not go down (a shorter stay, a lower rate, a removed charge), the guest owes that money again. Correct the stay first when the refund is for a shorter stay or a cheaper rate: see [The guest panel](doc:sheet-guest-panel).
