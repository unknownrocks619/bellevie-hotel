---
title: Check-out, moves and merges
group: Client Sheet
order: 50
icon: bi-box-arrow-right
summary: Check a guest out (also late or back-dated), undo it, keep a guest longer, move a guest to another room, merge double records and remove a stay, and what each does to the bill.
access: route:admin.sheet.stays.status | route:admin.sheet.stays.move | route:admin.sheet.stays.destroy
---

## What it is for

This article covers everything that ends or changes a stay on the [Daily Sheet](doc:daily-sheet):

- checking a guest out, on time, late or back-dated;
- undoing a check-out;
- keeping a guest who was due to leave (**CONTINUE**);
- moving a guest to another room;
- merging two records of the same guest, and the forced merge of two different records;
- removing a stay that should not exist.

Each of these changes the bill in its own way. The table gives the short answer; the sections below give the details.

| Action | What it does to the money |
|---|---|
| Check-out | The check-out day is not charged, so the room line goes down by one day. Charges and payments stay. What is unpaid stays due on the guest. |
| Late check-out | The same as a check-out. Nothing extra is charged. |
| Back-dated check-out | The room is charged up to the earlier date only. |
| Undo check-out | The stay counts days again up to today. |
| **CONTINUE** | Nothing. It is a label. |
| Move to another room | Nothing. The days, the rate, the charges and the payments stay as they are. |
| Merge | The charges and payments of the record that ends are carried to the record that stays. Only amounts from the Google Sheet are recognised as the same money. |
| Remove a stay | Only possible while there is no money on it. |

::: if route:admin.sheet.stays.status "Check a guest out"
## How to check a guest out

![The check-out form of a guest who still owes money](shot:sheet-checkout-moves-check-out)

1. **Check-out date**. It starts on today. The **LATE CHECKOUT** badge beside it appears when the hotel's check-out time has passed.
2. **What happens when you confirm**: the nights that are charged, whether it is a late check-out, what is still due, and that the room becomes empty.
3. The button that confirms. It is red and reads **Check out with … unpaid** while money is due; otherwise it reads **Confirm check-out**.
4. The bottom bar of the panel, with what is due before the check-out.

Steps:

1. On the sheet, click the guest to open [the guest panel](doc:sheet-guest-panel).
2. Click **Check out…** in the bottom bar.
3. Read **What happens when you confirm**.
4. If money is still due, take it first: close the form and click **Record payment**. See [Payments](doc:sheet-payments). You may also check the guest out unpaid.
5. Click **Confirm check-out**, or **Check out with … unpaid**.

The message reads **… checked out.**, with **… is still due.** when the guest left owing.

You can also check out without the panel: click the guest's status in the **Rooms status** column and pick **CHECKOUT**. This always uses today's date. It asks you to confirm only when money is still due.

### What the check-out does

- The room is empty at once and can be given to the next guest, also on the same day.
- The stay is now counted in **nights**: the check-out day is not charged. A guest who arrived on 23/12 and leaves on 26/12 showed 4 days this morning and pays 3 nights. The form shows the change, for example **$480.00 → $360.00**. The minimum is one night.
- This is why the form can show less due than the bottom bar: the bar still counts today as a day.
- Charges and payments are not touched.
- What is unpaid stays on the guest. The bottom bar of their panel then reads **… left owing**, and you can still record a payment or add a late charge there.
- The guest stays on the sheet of the check-out day with the status **CHECKOUT** (or **LATE CHECKOUT**), and in the room's history.

### Late check-out

The hotel's check-out time is set under **Settings → Pricing → Stay times** (11:00 unless it was changed). When you check a guest out **today** after that time:

- the form shows the **LATE CHECKOUT** badge and the line **Recorded as a late check-out**;
- the row shows **LATE CHECKOUT** with the time the guest left.

It is a mark only. The room is freed in the same way and **nothing extra is charged**. If the hotel charges a fee for leaving late, add it yourself with **Add charge** before or after the check-out.

Picking **LATE CHECKOUT** in the **Rooms status** menu checks the guest out and marks it late, whatever the time.

### Back-dating a check-out

Use this when a guest left on an earlier day and nobody checked them out.

1. Open the check-out form.
2. Change the **Check-out date** to the day the guest really left. It cannot be before the arrival or after today.
3. The summary is worked out again for that date: the nights, the room amount and what is due.
4. Confirm.

A back-dated check-out is never marked late. The room is charged up to that date only, and the room counts as free from that date.

To correct the date of a check-out that was already saved, use the room's history page: see [Room history](doc:sheet-room-history).
:::

::: if route:admin.sheet.stays.status "Undo a check-out"
## How to undo a check-out

![The panel of a guest who has checked out](shot:sheet-checkout-moves-undo)

1. The chips show that the guest has left: **Left …** with the nights, the payment status and, here, **LATE CHECKOUT** with the time.
2. The stay line: **Leaves** gives the check-out date and time.
3. **Undo check-out**.

Steps:

1. Find the guest. On the day they left they are still on the sheet with the status **CHECKOUT**. On another day, go to that date with the date box, or use the room's history.
2. Open the guest and click **Undo check-out**.
3. Confirm **Put … back in the house?**

The message reads **… is back in the house.** The same happens when you pick **CONTINUE** in the **Rooms status** menu of a guest who has checked out.

What it does:

- The guest is in the house again, in the same room. The check-out date, the time and the late mark are cleared.
- The stay counts days up to today again, so the room amount goes up.
- Charges and payments are not touched.
- It is refused when another guest is in the room, has had it since this guest arrived (up to today), or has it for dates that overlap this stay's planned dates, and when the room is blocked. A guest who is only expected to arrive today, on or after this guest's planned departure, does not stop it: that is an ordinary change-over.
:::

::: if route:admin.sheet.stays.status "Keep a guest who was due to leave (CONTINUE)"
## How to keep a guest who was due to leave

A guest whose planned departure is today shows **CHECKOUT** on the sheet from the morning. If they stay on, there are two ways to say so.

**For today only**: click the status in the **Rooms status** column and pick **CONTINUE**. The row says **CONTINUE** for today and the panel shows **Due out today · marked CONTINUE**. The planned departure does **not** move. Tomorrow the row shows **OVERDUE**, unless the date is changed.

**For a longer stay**: open the guest, go to **Manage → Edit stay details**, and set **Planned departure** to the new date. You need Daily Sheet → **Edit** for this. It is also the only way to clear **OVERDUE** for a guest who is staying on: **CONTINUE** is refused on a guest whose planned departure has already passed.

Neither changes the bill by itself. The guest pays for every day they are in the house, whatever the planned departure says. The planned departure only decides until when the room is kept for them, and which total **The bill** shows for the whole stay.

Your hotel may have switched on that the sheet shows **CONTINUE** by itself for guests who are still in the house after the check-out time and its grace time: see [Daily Sheet](doc:daily-sheet), "Problems and fixes".
:::

::: if route:admin.sheet.stays.move "Move a guest to another room"
## How to move a guest to another room

A move puts the guest in another room and keeps the stay as it is: the same arrival, the same days, the same rate, the same charges and payments. Nothing is billed twice and the guest does not get a second record.

![The Move to another room form](shot:sheet-checkout-moves-move)

1. **Building**.
2. **Floor**.
3. **Room**: the rooms of that floor. A room the guest cannot go to (taken or blocked) is greyed out.
4. **Moved on**: the day of the move. It starts on today and cannot be before the arrival.
5. **Why is the guest moving?**: required.
6. **Move guest**.

Steps:

1. Open the guest and go to **Manage → Move to another room**. The **Move to another room** button inside **Edit stay details** opens the same form.
2. Choose the **Building**, the **Floor** and the **Room**.
3. Check the date under **Moved on**.
4. Type the reason, for example "Air conditioning fault".
5. Click **Move guest** and confirm.

The message reads **… moved from … to ….**

What it does:

- The guest is in the new room and the old room is free again.
- The move is kept under **Room moves** on the **Manage** tab, with the date, both rooms, the reason and your name. On the sheet a small arrows icon beside the name shows that the guest was moved.
- The **rate does not change**, even when the new room has another price. If the guest pays another price from now on, remember that the rate is one rate for the whole stay: changing it under **Edit stay details** recalculates every night.
- A guest who is expected can be moved too. A guest who has checked out cannot.

The **Moved** button on a warning card of the sheet opens the same kind of move: see [Daily Sheet](doc:daily-sheet).

### When the room is already held by the same guest

Sometimes the same guest is on the sheet twice: once in the old room and once in the new one. This happens when the hotel's Google Sheet had the guest typed into the new room as a new line.

When you pick such a room, a green notice says that the guest **is already in room …** (same name, company and arrival date). The move then becomes a **merge**:

- The record in the room you picked stays as the guest's record.
- The record you started from ends, and its room becomes empty.
- Its charges, payments, factures, notes and people are carried over. Whatever staff recorded here is all added together, so if the same charge or payment was typed on both records, remove the extra one afterwards. The same happens when the record you keep holds that money as an older amount read from the Google Sheet. Check the bill after every merge.

If both records have amounts that came from the Google Sheet and they differ, the notice lists them side by side and you must choose:

- **Same money, carried over.** The two records describe the same charges and payments. The amounts of the room that stays are used; anything it leaves empty is kept from the other.
- **Extra.** The amounts are different money. They are added together.

A record that is already on an invoice cannot be the one that ends. Delete that invoice first, then merge.
:::

::: if perm:sheet.move_keep "Move onto a room held by another guest (Force)"
### How to force a merge onto another guest's room

Normally a room that is held by a different guest cannot be picked. With this permission you can pick it, to clean up two records that are really one although the name, the company or the arrival date differ, for example a guest who was entered twice with a different spelling.

![The Force box in the move form](shot:sheet-checkout-moves-force)

1. **Room**: the occupied room, shown with the guest who holds it.
2. **Force**: tick it to go on. The red notice above it says why the two are not treated as the same guest.
3. **Which record's details do you want to keep?** Each choice shows the guest, the arrival date, the rate, the company, what is paid and what is due.
4. **Move guest**.

Steps:

1. Open the move form and pick the occupied room.
2. Read the red notice.
3. Tick **Force**.
4. Choose which record to keep:
   - **Keep room …'s record** (the one already in the room you picked): the record you started from is deleted and its room becomes empty.
   - **Keep room …'s record … and put it in room …** (the one you started from): it goes to the picked room, and the record that was there is deleted.
5. Type the reason and click **Move guest**.

What it does:

- The two records become **one**. The record you keep gives the name, the arrival date, the rate and the company.
- The other record is **deleted**. Its charges, payments, factures, notes and people are added to the one you keep.
- **It cannot be undone.**
- A record that is on an invoice cannot be the one that is deleted. That choice is greyed out: keep that record, or delete the invoice first.

Do not use Force to put a new guest in a room whose guest has left. Check the first guest out, then move or check in the other.
:::

::: if super "The card: guests in more than one room"
## How to merge double records from the sheet

When a guest is on today's sheet in more than one room with the same name, company and arrival date, a blue card appears above the table: **… guests are in more than one room**. Only a Super Admin sees it.

1. Find the guest on the card. The buttons after **Keep:** are the rooms, each with what is paid and due there.
2. If the line shows **Amounts differ…**, choose first: **Same money (use the final room's amounts)** or **Extra (add them together)**.
3. Click the room that is the **final** one and confirm.

The other rooms become empty. Their charges, payments, factures, notes and people are carried over to the final room. Charges and payments recorded here are all added together: only amounts from the Google Sheet are treated as the same money.
:::

::: if route:admin.sheet.stays.update & route:admin.sheet.stays.destroy "Remove a stay"
## How to remove a stay

Removing is for a stay that should never have been entered: a check-in in the wrong name, a test, or an expected guest who cancelled.

1. Open the guest and go to the **Manage** tab.
2. Click **Remove this stay** and confirm.

The message reads **Stay of … removed.** The room is free again.

A stay can only be removed while it has **no charges, no payments, no factures and no invoice**. This protects the money: a stay with money on it must stay visible.

- If the guest really stayed, check them out instead.
- If the stay is a mistake but has entries, remove those first (each removal is kept in History), then remove the stay.
:::

## Who can do it

Permissions are ticked per person under **System → Staffs**, in the **Daily Sheet** row.

| Action | Permission on the Staffs form |
|---|---|
| **Check out…**, **Undo check-out**, **CHECKOUT**, **LATE CHECKOUT** and **CONTINUE** in the **Rooms status** menu | **Change room status** |
| Change the planned departure | Daily Sheet → **Edit** |
| **Move to another room**, and the merge when the same guest is already in the room | **Move a guest to another room** |
| Tick **Force** and choose which record to keep | **Choose which record to keep when moving onto an occupied room** (with **Move a guest to another room**) |
| The blue "more than one room" card | Super Admin only |
| **Remove this stay** | Daily Sheet → **Edit** and **Delete** |
| Correct the dates of a guest who has left | **Edit checked-out guest details**, on the room's history page |

## Problems and fixes

### Why does the check-out form show less due than the bar at the bottom?

The bar counts today as a day, because the guest is still in the room. After check-out the check-out day is not charged, so one day comes off. The form shows what will really be due once you confirm.

### Why was a check-out marked LATE CHECKOUT?

It was done today after the hotel's check-out time, or someone picked **LATE CHECKOUT** in the **Rooms status** menu. The room is freed all the same and nothing extra is charged. If the guest really left earlier and you are only recording it late, this mark is expected: it gives the time the check-out was recorded.

### Why is there no Check out… button?

You do not have **Change room status**, or the guest is not in the house: an expected guest has **Guest has arrived** instead, and a guest who has left has **Undo check-out**.

### Why does it say "Only a guest who is in the house can be checked out."?

The guest is still only expected, or a colleague has already checked them out. Refresh the sheet and look at the status.

### Why can't I undo a check-out: "Room … has … in the house" or "Room … is taken by …"?

The room was given to another guest, possibly on the very day this guest left. Move that guest to another room first, or check this guest in again in a free room with **New check-in**. A blocked room is refused too, with the reason for the block.

### Why is CONTINUE greyed out: "Planned departure … has passed"?

**CONTINUE** never moves the planned departure, so it cannot help a guest who is already overdue. Open the guest, go to **Manage → Edit stay details** and set a new **Planned departure**.

### Why does a guest show OVERDUE although I picked CONTINUE yesterday?

**CONTINUE** on a guest who is due out today covers that day only. Change the **Planned departure** to keep them longer.

### Why are all the rooms in the move form greyed out?

No room on that floor is free. Choose another **Floor** or **Building**.

### Why can't I pick an occupied room in the move form?

A room held by a different guest can only be picked with the permission to choose which record to keep. If the guest in it has left, check them out first and the room is free.

### Why was the move refused: "Room … is taken by …, who is not treated as the same guest"?

The room has a guest whose name, company or arrival date differs from yours, so the system will not merge the two by itself. The message says which of the three differ. Pick a free room. If the two really are one guest, correct the difference under **Edit stay details** first, or ask a colleague who may use **Force**.

### Why does it say "Say why the guest is being moved."?

The reason is required. It is kept with the move so that everyone can see later why the guest changed rooms.

### Why does it say "The move date cannot be before the arrival date"?

**Moved on** is earlier than the day the guest arrived. Set it to the real day of the move.

### Why does it say "The two records show different amounts"?

The same guest is in both rooms and the two records carry different amounts from the Google Sheet. Choose **Same money, carried over** or **Extra** in the notice, then move again.

### Why can't I merge: "is already on an invoice"?

The record that would end is on an invoice, and an invoiced record cannot disappear. Delete that invoice first. With **Force** you can also keep that record and let the other one go.

### Why can't I remove a stay?

It has charges, payments, factures or an invoice. Remove those first, or check the guest out instead. Without both Daily Sheet → **Edit** and **Delete** the button is not shown at all.

### A guest was checked out on the wrong date. How do I correct it?

If it was today: click **Undo check-out**, then check out again with the right **Check-out date**. For an older check-out, correct the dates on the room's history page: see [Room history](doc:sheet-room-history). Once the guest is on an invoice the dates are locked there: delete the invoice first.
