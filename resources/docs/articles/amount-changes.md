---
title: Amount changes
group: Reservations
order: 50
icon: bi-broadcast-pin
summary: A watch list for super admins - every change to the money of a booking, with the old and new amounts and who made it.
access: super
pages: admin.amount-alerts.*
---

## What it is for

Staff can change the price of a booking after it was made: move it to another room, change the nightly rate, add a discount on the invoice, delete an invoice or delete the whole booking. Each of these changes what the hotel earns.

**Amount changes** writes every such change down by itself and shows it to super admins. You see what changed, from which amount to which amount, who did it and when. Nobody else sees this screen, and staff cannot switch it off.

The list is a watch list, not an approval step. The change has already happened when it appears here. If it was wrong, you correct it on the booking.

## The screen at a glance

![The Amount changes list](shot:amount-changes-list)

1. **To review** shows the changes nobody has looked at yet, with their number. **All** also shows the reviewed ones, greyed out.
2. **Mark all reviewed** ticks off everything in one go.
3. One change: what kind it is, the booking reference (click it to open the booking), the guest, each amount with its old and new value, and who made the change and when.
4. **Reviewed** ticks off this one change.

The number of changes still to review also shows as a red badge next to **Amount Changes** in the menu. The list shows 25 changes per page, newest first.

## What is written down

| Entry | When it appears |
|---|---|
| **Amount changed** | The room, the nightly rate, the subtotal, the tax, the discount or the total of a booking changed. Changes to one person's room or rate on a booking with several people are listed on the same entry. |
| **Discount added on invoice** | An invoice was generated with a bigger discount than the one agreed on the booking or on the lead's latest proforma. |
| **Invoice deleted** | The invoice of a booking was deleted. The entry shows its number and amount. Deleting a company's collated invoice is not listed. |
| **Booking deleted** | A booking was deleted for good. The entry keeps its reference, the guest's name and the total; the reference is no longer a link. |
| **Payment updated** | A change to the payment status of a booking. You may see this on older entries. |

A change of dates alone, with no change to the money, is not listed.

**By** names the member of staff. **Website / system** means nobody was signed in, for example a change that came from the website.

## How to review a change

1. Read the entry. Compare the old and the new amounts.
2. If you want to know more, click the booking reference. The booking's **History** tab shows everything that happened around it.
3. If the change is fine, click **Reviewed**.
4. If it is not, talk to the person named and correct the booking: see [One booking](doc:booking-page). The correction will show up here as a new entry.

**Reviewed** only means "I have seen this". It changes nothing on the booking. The entry moves from **To review** to **All**, with your name and the time.

## How to review from the booking page

When you open a booking that has changes to review, a red **Amount changes to review** banner sits at the top of its Overview tab and lists them. **Mark reviewed** there ticks off all the changes of that booking at once.

## How to mark everything reviewed

Click **Mark all reviewed** and confirm. Every change that was in the list at that moment is ticked off. Changes that come in afterwards stay under **To review**.

## Who can do it

| Action | Permission |
|---|---|
| See the screen, the menu entry and its badge | Super admin |
| Mark changes reviewed | Super admin |
| See the banner on the booking page | Super admin |

There is no tick for this on the Staffs form. It belongs to the super admin role only.

## Problems and fixes

### Why is the list empty?

**To review** shows only what is still open, so **Nothing to review.** is good news. Click **All** to see the changes that were already reviewed.

### Can I undo a "Reviewed"?

No. A reviewed entry stays reviewed. It remains visible under **All** with the name of the person who reviewed it.

### Can I reverse a change from here?

No. This screen only reports. Open the booking and set the room or rate back there, if the booking is not locked by an invoice. A discount on an invoice is corrected by deleting the invoice and generating it again.

### Why is a date change not in the list?

Only changes that touch the money are written down. If moving the dates changed the number of nights, the total changed too and the entry is there, with the new subtotal and total.

### Why is the booking reference not a link?

The booking was deleted. The entry keeps its reference and total so that the deletion stays visible.
