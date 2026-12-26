---
title: Settings: Statuses
group: Settings
order: 100
icon: bi-palette
summary: The names, colours and automatic moves of the lead stages, and the room and payment statuses of the Daily Sheet.
access: settings:statuses
---

## What it is for

**Statuses** is the one place where the hotel sets the names and colours of the stages used on its screens. It has three cards:

- **Lead status**: the stages a lead goes through on Leads & Enquiries, and what moves a lead from one stage to the next by itself.
- **Daily Sheet · Rooms status**: the statuses in the **Rooms status** column of the Daily Sheet.
- **Daily Sheet · Payment status**: the payment statuses of a guest on the Daily Sheet.

You find it under **System → Settings → Statuses**. You only see the cards that are ticked for you, and inside a card only the controls you are allowed to use.

This section does not use the save bar of the other Settings sections:

- **Lead status** saves each change as soon as you make it.
- The two **Daily Sheet** cards are saved together with their own **Save sheet statuses** button.

::: if card:lead.view "The Lead status card"
## Lead status

![The Lead status card](shot:settings-statuses-lead)

1. The grip. Drag it to move a status up or down.
2. **Colour** of the status.
3. **Name** of the status.
4. **Chance**: the likelihood of winning a lead at this stage, in percent.
5. **Trigger**: what moves a lead into this status by itself. Click it to see or set the details.
6. **Leads**: how many leads are at this status now. Spam and deleted leads are counted too.
7. **Delete**.
8. **Confirmed** and **Lost**, the two outcomes. They have a lock in place of the grip.
9. The line for a new status, with **Add status**.

**Looks like** shows the status as it will appear on the screens.

### Where lead statuses are used

- On [Leads and enquiries](doc:leads): the status of each lead in the list, the columns of the board and the status filter. The order here is the order there.
- On a lead ([One lead](doc:lead-page)): the progress bar and the **Change status to** menu.
- In the [Lead report](doc:lead-report).
- **Chance** is used for the weighted pipeline value on Leads & Enquiries: each open lead's estimated value is multiplied by the chance of its status. A lead worth 10,000 at a status with 25% counts as 2,500.

### Confirmed and Lost

**Confirmed** and **Lost** are the two ways a lead ends. You can rename and recolour them, but:

- They always stay last and cannot be dragged.
- They cannot be deleted, because bookings, invoices and the Lead Report depend on them.
- Their chance is fixed: **Confirmed** is always 100% and **Lost** always 0%.
- They have no trigger. A lead is always moved into them by hand, with the **Confirmed** and **Lost** buttons on the lead.

::: if card:lead.edit "Rename, recolour, reorder and set the chance of a lead status"
### How to rename or recolour a status, or change its chance

- **Name**: change the text (up to 40 characters), then click outside the field or press Enter.
- **Colour**: click the colour box and pick a colour.
- **Chance**: type a whole number from 0 to 100, then click outside the field.

Each change is saved at once and the message **Saved.** appears. The new name and colour show on every lead straight away. Leads keep their status: renaming does not move them.

If you empty the name, the old name comes back.

### How to change the order

Drag a status by its grip and drop it where you want it. The message **Order saved.** appears. Only the open statuses can be moved; **Confirmed** and **Lost** stay last.
:::

::: if card:lead.create "Add a lead status"
### How to add a status

1. In the line under the list, click the colour box and pick a colour.
2. Type the name, for example **Site visit**.
3. Click **Add status**, or press Enter.

The new status is added as the last open status, above **Confirmed**. It starts with a chance of 0% and no trigger.
:::

### The details and the trigger of a status

Click the **Trigger** button of a status to open its details.

![The details of the Contacted status with its trigger](shot:settings-statuses-trigger)

1. **Description**: one line shown under the name in the **Change status to** menu of a lead. Up to 160 characters.
2. **Optional step**: when ticked, the progress bar on a lead shows this status only once the lead has been at it. Use it for a stage many leads skip, such as a negotiation.
3. A step that is ticked: when it happens on a lead, the lead moves into this status by itself.
4. **Only for leads that are at**: limits the step to leads that are at the ticked statuses at that moment. Tick none to move a lead from any open status.
5. **Save**.

The steps a lead can react to:

| Step | When it happens |
|---|---|
| **A new enquiry comes in** | An enquiry arrives from the website forms or is entered by staff. New leads start in the status that has this step. |
| **The client is contacted** | A call, meeting, WhatsApp / SMS or email is logged on the lead, or an email is sent from it. |
| **A proforma is issued** | A proforma is generated from the lead's requirements. |
| **A service proposal is submitted** | A proposal is recorded on the lead's Proposal tab (sent by email or delivered by hand), or an email goes out with a proforma attached. |
| **The client asks for changes** | A new requirement version is started to amend a quote that was already sent. |

Rules of the triggers:

- A step moves leads into one status only. Ticking a step on one status takes it off the status that had it. The dialog tells you in amber where the step points now.
- **A new enquiry comes in** must always belong to one status, because new leads have to start somewhere. You cannot untick it; to move it, tick it on another status.
- A status with no step ticked shows **No trigger**: leads only get there by hand.
- Triggers only move open leads. A lead that is **Confirmed** or **Lost** is not moved, and neither is a lead that already has an invoice.
- When a trigger moves a lead, the move is written on the lead's timeline.

Without the permission to edit, the dialog opens for reading only and has no **Save** button.

::: if card:lead.edit "Set the description, optional step and trigger of a lead status"
### How to set the trigger of a status

1. Click the **Trigger** button of the status.
2. Tick the steps that should move a lead into this status.
3. For each ticked step (except **A new enquiry comes in**), tick under **Only for leads that are at** the statuses a lead must be at, or tick none for any open status.
4. If you want, change **Description** and **Optional step**.
5. Click **Save**. The **Trigger** button of every status shows the new situation in words.
:::

::: if card:lead.delete "Delete a lead status"
### How to delete a status

1. Click the bin at the end of the status's row.
2. If no lead is at the status, confirm the question **Delete the status "…"?**
3. If leads are at the status, a dialog opens. Choose under **Move those leads to** the status they go to, then click **Delete and move the leads**. Each moved lead gets a note on its timeline.

A trigger of another status that was limited to leads at the deleted status no longer names it. If that was the only status it named, the trigger now moves a lead from **any** open status, so check it.

Deleting cannot be undone. A status you add again later is a new status: the leads that were moved do not come back to it.
:::
:::

::: if card:room.view "The Daily Sheet · Rooms status card"
## Daily Sheet · Rooms status

These are the statuses of the **Rooms status** column on the [Daily Sheet](doc:daily-sheet). Staff pick one from the menu on a guest's row, and each row of the sheet is tinted with the colour of its room status.

![The Daily Sheet · Rooms status card](shot:settings-statuses-rooms)

1. **Colour** of the status.
2. **Name** of the status, up to 30 characters.
3. **Default**: the status marked here is the default.
4. **On**: a lock means the status is part of how the sheet works and is always on. A status the hotel added has a tick box here.
5. **Preview**: the status as it will look on the sheet.
6. **Save sheet statuses** saves this card and the payment card together.

The statuses the sheet comes with:

| Status | What it means |
|---|---|
| **CHECKIN** | The guest arrives today. |
| **CONTINUE** | The guest is staying on. |
| **CHECKOUT** | The guest leaves or left today. |
| **LATE CHECKOUT** | The guest left after the check-out time. It is still a check-out. The time is set in [Settings: Pricing](doc:settings-pricing). |
| **OVERDUE** | The guest should have left already. |
| **NOT ARRIVED** | The guest is booked but has not arrived. |
| **EMPTY** | A room with no guest. |
| **BLOCK** | A room that is out of use. |

You can rename and recolour these, but you cannot switch them off or delete them. Renaming changes only the word on the screen: **CHECKIN**, **CONTINUE** and **CHECKOUT** still check a guest in, undo a check-out and check a guest out.

**Default** is what a guest who is simply staying on shows when nothing else applies. It is **CONTINUE** unless you choose another status. **LATE CHECKOUT**, **EMPTY** and **BLOCK** cannot be the default.

A status the hotel adds itself is a **custom** status. It is only a label staff can put on a stay from the **Rooms status** menu: it does not check anyone in or out. The card shows how many stays carry it.

::: if card:room.edit "Rename, recolour, set the default or switch a room status on or off"
### How to change the room statuses

1. Change the **Name** or the **Colour** of any status. The **Preview** follows as you type.
2. To change the default, click the circle under **Default** on another status.
3. To stop using a custom status without deleting it, untick **On**. It is no longer offered in the menu and no longer shown on the stays that carry it. Tick it again to bring it back.
4. Click **Save sheet statuses**. The message **Statuses saved.** appears.

Nothing is saved until you click the button. Two room statuses cannot have the same name.
:::

::: if card:room.create "Add a room status"
### How to add a room status

1. In the **Add a room status** card at the bottom, pick a colour and type the name, for example **DEPOSIT PENDING** (up to 30 characters).
2. Click **Add status**.

The status is saved at once and can be picked on the Daily Sheet. Changes you had typed in the cards above without saving are lost, so save those first.
:::

::: if card:room.delete "Delete a custom room status"
### How to delete a custom room status

1. Click the bin at the end of its row. Only custom statuses have one.
2. Confirm the question **Delete the status "…"? Stays that carry it go back to their normal status.**

The stays that carried it show the status the sheet works out for them again.
:::
:::

::: if card:payment.view "The Daily Sheet · Payment status card"
## Daily Sheet · Payment status

These are the payment statuses of a guest on the Daily Sheet. The sheet has no payment status column any more: the status is shown in the guest's panel, and is worked out from what is owed (or is **REFUND** after a refund). The text on this screen still speaks of a **Status** column and of picking a status on a row, which the sheet no longer offers.

![The Daily Sheet · Payment status card](shot:settings-statuses-payment)

1. **DUE** is **Automatic**: the sheet shows it by itself whenever money is still owed. It has no trigger.
2. The **Trigger** of **PAID**: **Record payment**.
3. The **Trigger** of **REFUND**: **Refund**.

| Status | What it means |
|---|---|
| **DUE** | Money is still owed. |
| **PAID** | Nothing is owed. |
| **REFUND** | Money was paid back to the guest. |

Payments and refunds are made with the **Record payment** and **Refund** buttons in the guest's panel. See [Payments](doc:sheet-payments). Of the **Trigger** choices, only **Refund** still changes anything: when a refund is recorded, the guest is given the first switched-on status that has this trigger, until the next payment.

A status the hotel adds itself (for example **DEPOSIT PAID** or **CHEQUE PENDING**) is a custom status. At present the Daily Sheet gives no way to put it on a guest. The card shows how many guests carry it.

::: if card:payment.edit "Rename, recolour or set the trigger of a payment status"
### How to change the payment statuses

1. Change the **Name** (up to 30 characters) or the **Colour** of a status.
2. Choose its **Trigger**. **DUE** has none.
3. For a custom status, untick **On** to stop using it without deleting it.
4. Click **Save sheet statuses**. If you can see the Rooms status card, the button is at the top of that card; otherwise it is at the top of this one.

Two payment statuses cannot have the same name.
:::

::: if card:payment.create "Add a payment status"
### How to add a payment status

1. In the **Add a payment status** card, pick a colour and type the name.
2. Choose the **Trigger**, or leave **Trigger: none (a label)**.
3. Click **Add status**. It is saved at once.
:::

::: if card:payment.delete "Delete a custom payment status"
### How to delete a custom payment status

1. Click the bin at the end of its row. **DUE**, **PAID** and **REFUND** have none.
2. Confirm the question **Delete the status "…"? Guests that carry it go back to their normal status.**
:::
:::

## Who can do it

Permissions are ticked per person under **System → Staffs**, in the rows under **Settings**. The super admin can do everything.

| Action | Permission on the Staffs form |
|---|---|
| Open the Statuses section | Settings → **View**, Statuses → **View**, and **View** on at least one card |
| See a card | **View** on that card: **Lead status**, **Daily Sheet · Rooms status** or **Daily Sheet · Payment status** |
| Change anything on any card | Statuses → **Edit**, as well as the tick of the card below |
| Add a status | **Create** on the card |
| Rename, recolour, reorder, set the chance, the default, **On** and the triggers | **Edit** on the card |
| Delete a status | **Delete** on the card |

With **View** only, a card is shown with its fields greyed out.

## Problems and fixes

### Why is there no save bar on this page?

Statuses saves on its own. Lead statuses are saved as you change them; the Daily Sheet cards have the **Save sheet statuses** button.

### Why is a name refused?

The message is **There is already a status called "…".** Two lead statuses cannot have the same name, and neither can two room statuses or two payment statuses. Capital letters make no difference.

### Why can't I delete a lead status?

- **Confirmed** and **Lost** can never be deleted. Rename or recolour them.
- The status where new leads start cannot be deleted. The message is **New enquiries start in "…". Tick "A new enquiry comes in" on another status first, then delete this one.** Open the trigger of another status, tick that step there, save, and delete again.

### Why can't I untick "A new enquiry comes in"?

New leads must start in some status. Open the status they should start in and tick the step there: it is taken off the old status by itself.

### Why did a trigger disappear from another status?

A step can move leads into one status only. When you tick a step on one status, it is taken off the status that had it.

### Why did a lead not move although its status has a trigger?

- The trigger has **Only for leads that are at** ticked, and the lead was at another status when the step happened.
- The lead was already **Confirmed** or **Lost**, or it already has an invoice.
- The step that happened is not the one that is ticked. Compare with the table of steps above.

### Why does the Leads number not match the list of leads?

The number on this card also counts spam and deleted leads, because they keep a status too.

### Why can't I delete a room or payment status?

The statuses the sheet comes with are part of how it works. The message is **"…" is part of how the sheet works and can't be deleted. You can rename and recolour it.** Only custom statuses have a bin.

### Why does saving say "The default field is required."?

No room status is marked under **Default**, for example after the custom status that was the default was switched off. Click the circle on one of them and save again.

### Why were my changes in the Daily Sheet cards lost?

They are only saved by **Save sheet statuses**. Adding or deleting a status reloads the page, and so does leaving it; anything typed and not saved is gone.

### Why can't a colleague pick a payment status on the sheet?

The sheet no longer has a payment status column, so nobody picks one. A refund is made with the **Refund** button in the guest's panel, which needs the **Refund payments** permission.

### Why are the fields greyed out?

You have **View** on the card but not **Edit**, or Statuses → **Edit** is not ticked for you.
