---
title: Guests
group: CRM
order: 40
icon: bi-people
summary: The hotel's record of every guest: contact details, VIP status, past bookings and the notes staff keep about them.
access: route:admin.guests.index
pages: admin.guests.*
---

## What it is for

**Guests** is the hotel's address book of people who have booked, stayed or been confirmed as clients. Each guest has one record with their contact details, their VIP status, the bookings made in their name and the notes staff have written about them.

You find it in the sidebar under **CRM → Guests**.

You do not add guests here. A guest record is created by itself when:

- someone books on the website (source **Frontend**),
- a guest comes in through the Daily Sheet sync (source **Google Sheet**),
- staff enter a person somewhere else in the system, for example by confirming a lead that has an email address (source **Staff entry**).

## The screen at a glance

![The Guests list](shot:guests-list)

1. The reminder of where guests come from.
2. The search box and the **source** filter. The filter shows how many guests each source has.
3. One guest. A red **Blacklisted** label appears next to the name when the guest is blacklisted.
4. **View** opens the guest's record. **Edit** opens the form.

| Column | What it shows |
| --- | --- |
| **Name** | First and last name. |
| **Source** | **Frontend**, **Google Sheet** or **Staff entry**. It cannot be changed. |
| **Email**, **Phone** | The contact details. They are partly hidden unless you have "See emails & phone numbers". |
| **VIP Status** | **Regular**, **Silver**, **Gold** or **Platinum**. Staff set it by hand. |
| **Total Spent** | What the guest's checked-out bookings came to: the invoice total when the booking was invoiced, the booking total otherwise. Only bookings where this guest is the main contact count. |
| **Bookings** | This column always shows 0. Open the guest to see the booking history. |

The list is divided into pages of 20 guests, newest first. The table sorts each page by name and shows 15 rows at a time; the page buttons just under the table show the rest of the 20.

## How to find a guest

1. Type a name, an email or a phone number in **Search name or email...** and press Enter. This searches all guests.
2. Or choose a source in the filter next to it.

The second **Search** box, just above the table, only filters the 20 rows already on the page. Use the first one to search everywhere.

## The guest's record

![A guest's record with information, booking history, notes and actions](shot:guests-page)

1. **Guest Information**: name, email, source, phone, nationality, VIP status, total spent and date of birth.
2. **Booking History**: every booking in the guest's name, with room, dates, total and status. Click a reference to open the booking.
3. **Add Note**: write something the next colleague should know.
4. **Notes**: all notes, newest first, with who wrote each one and its type.
5. **Actions**: **Edit Guest** and **Delete Guest**.

::: if route:admin.guests.note "Add a note to a guest"
## How to add a note

1. Open the guest with **View**.
2. Under **Add Note**, choose the **Note Type**: **General**, **Booking**, **Complaint** or **Compliment**.
3. Write the note. It cannot be empty.
4. Click **Add Note**.

A note cannot be changed or removed afterwards, so write it the way you want it kept.
:::

::: if route:admin.guests.edit "Edit a guest"
## How to edit a guest

1. Click **Edit** in the list, or **Edit Guest** on the record.
2. Change **First Name**, **Last Name**, **Email**, **Phone**, **Nationality**, **Date of Birth** or **Address**. First and last name are required. **Date of Birth** opens empty even when a date is stored, and saving then clears it: type it again before you save.
3. Choose the **VIP Status**.
4. Tick **Blacklist this guest** to mark the guest. The record then shows **BLACKLISTED** and the list shows **Blacklisted** next to the name, as a warning for staff. It does not stop a booking by itself. The mark cannot be removed afterwards: saving the form with the box unticked leaves the guest blacklisted.
5. Click **Save Changes**.

The **Notes** box on this form is not saved. To write a note, use **Add Note** on the guest's record.

If you do not have "See emails & phone numbers", the **Email** and **Phone** fields are empty. Leave them empty to keep what is stored, or type a new value to replace it.
:::

::: if route:admin.guests.destroy "Delete a guest"
## How to delete a guest

1. Open the guest's record.
2. Under **Actions**, click **Delete Guest** and confirm **Delete this guest?**

The guest and all their notes are removed for good. Do this only for a record created by mistake, for example a duplicate with no bookings. A guest who has anything under **Booking History** cannot be deleted: you get an error page, the guest stays, and their notes are already gone.
:::

## Who can do it

| Action | Permission on the Staffs form |
| --- | --- |
| Open the list and a guest's record | Guests → View |
| Edit a guest, add a note | Guests → Edit |
| Delete a guest | Guests → Delete |
| See full emails and phone numbers | Guests → See emails & phone numbers |

"See emails & phone numbers" works across the whole system, not only on this screen: leads, bookings, the calendar, History and exports all hide emails and phone numbers from staff who do not have it.

## Problems and fixes

### Why is there no button to add a guest?

Guests are never typed in here. Make the booking or the Daily Sheet check-in, or confirm the lead, and the guest record is created from it. A booking or a lead needs the person's email address for that.

### Why are the email and the phone shown with dots?

You do not have "See emails & phone numbers". Search still finds the guest when you type the full email or number.

### Why does the search above the table find nothing?

That box only looks through the rows on the current page. Use **Search name or email...** at the top right, which searches every guest.

### Why is Total Spent 0 for a guest who stayed?

The figure only counts bookings that are checked out and where this guest is the main contact. A stay that is still running, one where the guest was an extra person on someone else's booking, or a stay on the Daily Sheet adds nothing.

### There are two records for the same person. What do I do?

Keep the one that has the bookings. Copy anything useful from the other one into a note, then delete the empty one.
