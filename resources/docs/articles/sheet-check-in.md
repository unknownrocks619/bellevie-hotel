---
title: Checking a guest in
group: Client Sheet
order: 20
icon: bi-box-arrow-in-right
summary: Put a guest in a room: the check-in form field by field, guests who are expected later, and marking that they have arrived.
access: route:admin.sheet.stays.store | route:admin.sheet.stays.status
---

## What it is for

Checking a guest in puts them in a room on the [Daily Sheet](doc:daily-sheet). From that moment the room is theirs, the room charge starts counting and you can add charges and payments to them.

There are three situations:

- The guest is at the desk now: you fill in the check-in form and leave **Has arrived** chosen.
- The guest comes later (later today or on another date): you fill in the same form and choose **Expected later**. The room is kept for them and nothing is billed before their arrival date.
- A guest who was expected is now at the desk: you open them and click **Guest has arrived**.

You do all of this on **Client Sheet → Daily Sheet**, on today's sheet.

::: if route:admin.sheet.stays.store "Check a new guest in"
## How to check a guest in

You can start in two ways. Both open the same form, **Check in a guest**.

- **New check-in**, at the top of today's sheet. The form opens with a map of the free rooms, so you choose the room in the form.
- **Check in** on the row of an empty room, or a click on its **EMPTY** status and then **Check in a guest**. The room is already chosen: its number is written under the title of the form. **Check in a guest** on the history page of an empty room does the same.

![The check-in form opened with New check-in](shot:sheet-check-in-form)

1. **Arrival**: the day the guest arrives. It starts on today. Required.
2. **Planned departure**: the day the guest plans to leave. You may leave it empty if you do not know yet: the room is then kept for an open-ended stay. It cannot be before the arrival.
3. **Room**: the map of rooms that are free for these dates. Click a room to choose it. See "How to choose the room" below. This part is only there when you started with **New check-in**.
4. **Title** and **Guest name**: the name is required (up to 160 characters). It is saved with capital first letters. If you type a title in front of the name (Mr, Mrs, Dr and so on), it moves to the **Title** box by itself.
5. **Email** and **Phone**: both optional. As soon as you fill one in, the system checks whether this guest is already known. See "How to use a guest who is already known". Under them, **Special requests** is optional (up to 500 characters), for example a late arrival or extra pillows.
6. **Company**: the company that pays, or **Individual (no company)**. Companies are added under **System → Companies**.
7. **Guests**: how many people are in the room, from 1 to 20. Required.
8. **Rate / night**: the price of one night. Required; 0 is allowed. It is filled in with the standard rate of the room. When you pick a company, it changes to the rate last used for a guest of that company, unless you have already typed a rate yourself. With **New check-in**, choose the room first: picking a room afterwards puts the room's standard rate back.
9. **Other people in this room**: click **Add person** for each other person whose name you know. Give the **Title**, **Name** and, if you have them, the email and phone. The red **×** takes the line away again. **Guests** goes up by itself so that it is never lower than the number of names. You can add up to 19 other people.
10. **Has arrived** or **Expected later**. See "How to enter a guest who comes later".
11. **Check in** saves. Just above it, **Notes** is optional (up to 500 characters): a remark for your colleagues, shown as a speech-bubble icon on the guest's row.

After saving you are back on the sheet and a message confirms it, for example **Nadia Example checked in to room 202.** The guest (and each other person you named) is also added to the guest list under CRM, unless you chose a guest who was already there.

## How to choose the room

- The map only shows rooms that are free for the dates you gave. The line above it says how many, for example **8 free of 24**. The small number under a room is its standard rate.
- Change **Arrival** or **Planned departure** and the map is worked out again. If the room you had chosen is no longer free, the form says **The room you picked is not free for these dates any more. Pick another.**
- **Show all rooms, even taken or blocked** adds the other rooms in grey, marked **taken** or **blocked**. You cannot choose them. Hold the mouse over one to read why, for example who has it and until when.
- **Search room number** narrows the map as you type. When only one room is left, pressing Enter chooses it.
- Under the map you read which room is chosen, for example **Room 202 chosen for these dates.**

When is a room free? A room has one guest at a time. It is taken from a guest's arrival until their planned departure, or until their real check-out once they have left. The day a guest leaves, the room is free again for the next one, so a new guest can arrive on the same day. A guest without a planned departure keeps the room with no end date. An overdue guest does not keep it: after their planned departure the room can be offered as free although they are still in it, so look at the sheet first. A blocked room is never free.

## How to use a guest who is already known

![The form opened from an empty room, with the notice about a known guest](shot:sheet-check-in-existing-guest)

1. The room, when you started from an empty room.
2. The **Email** (or **Phone**) you typed.
3. The notice **A guest with this email already exists in the system**, with the guest's name, where they came from and their contact details.

What to do:

- Click **Yes, use this guest** to use the known guest. Their title and name are copied into the form, and a green line confirms it. Their email and phone are filled in too if you are allowed to see guests' contact details.
- When the match is on the **phone** only, you also get **No, keep what I typed**: the form then stays as you typed it and a new guest is made.
- When the match is on the **email**, there is no such button: an email can belong to one guest only. Use the known guest, or change the email.

A phone number is compared on its digits (the last nine), so spaces, **+** and dashes do not matter. It is only checked once it has at least seven digits.

The details in this form belong to this stay. Changing them later in the guest's panel does not change the guest list, and changing the guest list does not change the stay.

## How to enter a guest who comes later

1. Fill in the form as above, with the real **Arrival** date.
2. Choose **Expected later** and click **Check in**. The message reads **… expected in room …**.

What happens then:

- The room is kept for the guest for those dates, so nobody else can be checked in over them.
- The guest appears on the sheet from the arrival date on. A guest expected on a later date is not on today's sheet: go to that date with the date box to see them.
- On the arrival day the row shows the status **CHECKIN**, and the room is blue on the floor map (**expected**).
- Nothing is billed before the arrival date. From that date the sheet counts the room charge even while the guest is not marked as arrived: it is in the row's **Total** and **Due** and in the **Billed** counter, and it grows each day until you mark the arrival or remove the stay. You can take a payment in advance: see [Payments](doc:sheet-payments).
- If the arrival day passes and nobody marks the arrival, the row turns to **NOT ARRIVED** with the note **Expected …, not arrived**, and the room is red on the floor map (**no show**).
:::

::: if route:admin.sheet.stays.status "Mark that an expected guest has arrived"
## How to mark that an expected guest has arrived

![The panel of a guest who is expected today](shot:sheet-check-in-expected)

1. The chip says **Arriving today**. For a guest who should have come on an earlier day it is red and gives the day they were expected.
2. The dates and the rate that were entered. **Stay** shows a dash with **billing starts on arrival**.
3. **Guest has arrived**.

Steps:

1. On today's sheet, click the guest's row to open the panel.
2. Check the dates, the rate and the number of guests.
3. Click **Guest has arrived**. The message reads **… checked in.**

You can do the same without opening the panel: click the status in the **Rooms status** column and pick **CHECKIN**.

The arrival date is not changed when you do this. If the guest arrives a day later than planned, the room is still counted from the date that was entered. To bill from the real day, open **Manage → Edit stay details** and change **Arrival**: see [The guest panel](doc:sheet-guest-panel).

If the guest never comes, remove the stay so the room is free again: see [Check-out, moves and merges](doc:sheet-checkout-moves).
:::

## Who can do it

Permissions are ticked per person under **System → Staffs**, in the **Daily Sheet** row.

| Action | Permission on the Staffs form |
|---|---|
| **New check-in**, **Check in** on an empty room, **Expected later** | Daily Sheet → **Create** |
| **Guest has arrived**, **CHECKIN** in the **Rooms status** menu | **Change room status** |
| Change the arrival date, the rate or the people afterwards | Daily Sheet → **Edit** |

## Problems and fixes

### Why is the New check-in button missing?

It is only on today's sheet. On another day you read **Check-ins: open today** in its place: click **Today**. If it is missing on today's sheet too, you do not have the Daily Sheet → **Create** permission.

### Why is the room I want not on the map?

The map only shows rooms that are free for the dates in the form. Switch on **Show all rooms, even taken or blocked** and hold the mouse over the room to read the reason: **Taken by …** with the dates, or **Blocked** with the reason. If the guest in it has really left, check them out first. If the dates are the problem, change **Arrival** or **Planned departure**.

### Why does the form say "Pick a room first."?

You started with **New check-in** and clicked **Check in** before choosing a room on the map.

### Why was the check-in refused with "Room … is taken by …"?

Another guest has that room for dates that overlap yours. The message gives the name and the dates. This also happens when a colleague checked someone into the room while your form was open, or when a guest is expected in that room before your guest's planned departure. Choose another room, or shorten the stay.

### Why was it refused with "Room … is blocked"?

The room is out of use. The message gives the reason. Rooms are unblocked under Buildings & Rooms.

### Why does it say "A guest with this email already exists"?

The email you typed belongs to a guest who is already in the guest list, and you did not click **Yes, use this guest**. Click it, or change the email, or leave the email empty.

### Why does it say "Type the name of each person you added."?

One of the lines under **Other people in this room** has an email or a phone but no name. Type the name, or remove the line with the red **×**.

### Why did the number in Guests change by itself?

It follows the names: the main guest plus every person you add. It is never lower than that. You can make it higher when more people are in the room than you have names for.

### Why did the rate change when I picked a company?

The form fills in the rate that was last used for a guest of that company. It only does this while you have not typed a rate yourself. Check the rate before you save.

### Why is a guest who arrived late billed from the day they were expected?

**Guest has arrived** does not move the arrival date. Open the guest, go to **Manage → Edit stay details** and set **Arrival** to the real day.

### I checked in the wrong guest or the wrong room. What now?

- Wrong room: move the guest. See [Check-out, moves and merges](doc:sheet-checkout-moves).
- Wrong name, dates, rate or company: correct them under **Manage → Edit stay details** in [the guest panel](doc:sheet-guest-panel).
- The check-in should not exist at all: remove the stay, which is possible as long as nothing has been charged or paid on it. See [Check-out, moves and merges](doc:sheet-checkout-moves).
