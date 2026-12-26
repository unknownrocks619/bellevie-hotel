---
title: Hand over lists
group: Client Sheet
order: 60
icon: bi-printer
summary: Print the Restaurant list and the Housekeeping room status for the next shift, and find the lists printed before.
access: route:admin.sheet.handover.list
pages: admin.sheet.handover.*
---

## What it is for

**Hand over** prints two lists from today's Daily Sheet:

- **Restaurant**: the guests in the house, room by room, with the number of people in each room. The restaurant and the next shift use it to know who is staying.
- **Housekeeping**: every room of the hotel with one word, **CLIENT**, **CHECK OUT** or **EMPTY**, so housekeeping knows which rooms to clean.

Every list you print is recorded first: who printed it, when, and exactly what was on it. You can open it again later.

You find it on the [Daily Sheet](doc:daily-sheet): the **Hand over** button at the top. The button is only there on today's sheet. It is not shown when you look at another day.

## The Restaurant list

![The Hand over dialog on the Restaurant list](shot:sheet-hand-over-restaurant)

1. The switch between the two lists. The dialog opens on **Restaurant**.
2. The buildings. **All buildings** lists every building one after the other. Click one building to list only that building. The number on each chip is the number of guests listed.
3. **Select all** and **Deselect all** tick or untick every guest shown at once. The text beside them says how many are ticked, for example **16 of 16 selected**.
4. **Everything on the Daily Sheet** adds the guests who are normally left off the list. See "Who is on the Restaurant list".
5. The columns of the list. The tick box in the header ticks or unticks every guest of that building.
6. **TOTAL OCCUPIED ROOMS**: the rooms and people of this building, counting only the ticked guests who are in the house.
7. **NOT IN THE HOUSE**: ticked guests who are on the list but not in a room right now, for example guests arriving today.
8. **Past hand-overs** shows the lists printed before.
9. The print button. It says how many guests will be printed, for example **Print 16 guests**.

### Who is on the Restaurant list

When the dialog opens, the list holds:

- every guest who is in the house now, and
- every reserved guest who is due to arrive today.

Tick **Everything on the Daily Sheet** to add two more groups: bookings whose arrival date has passed and who have not checked in, and guests who checked out today. A guest who has checked out carries a **Checked out** tag.

### What the columns mean

| Column | What it shows |
|---|---|
| **R.NO.** | The room number. |
| **CLIENT NAME** | Everyone in the room, joined in one line. |
| **OCC** | **1** when the guest is in the house, **0** when they are not (arriving today, not arrived, checked out). |
| **NO. OF PAX** | The number of people in the room. It is the largest of: the pax typed on the stay, or the main guest plus the other people named on the stay. It is never less than 1. |
| **DATE FROM** | The arrival date. |

A guest you untick is struck through and is not printed or counted.

When you list several buildings, a **GRAND TOTAL OCCUPIED ROOMS** row at the very end adds the buildings together.

## The Housekeeping list

![The Hand over dialog on the Housekeeping list](shot:sheet-hand-over-housekeeping)

1. **Housekeeping** switches to the room status list.
2. The buildings. Here the number on each chip is the number of rooms with a client.
3. **OCCUPANCY**: the number of **CLIENT** rooms in the building.
4. How many rooms are **Being checked out** and how many are **Empty**.
5. A **CHECK OUT** room is shaded blue so it stands out on paper.
6. **Print room status** prints the list.

There is nothing to tick on this list: it always shows every room. The floors of a building stand side by side, three to a row.

| Status | When a room gets it |
|---|---|
| **CLIENT** | A guest is in the room and is staying on. |
| **CHECK OUT** | The guest checked out today, is due to leave today, or should already have left (overdue). A guest due today whom the Daily Sheet shows as **Continue** (set by hand, or by itself after the check-out time where the hotel has that switched on) counts as staying on: the room says **CLIENT**. |
| **EMPTY** | Nobody is in the room. A room whose booked guest has not arrived yet is also **EMPTY**. |

A blocked room with nobody in it is left off the list and is not counted.

## How to print a hand-over

1. Open today's [Daily Sheet](doc:daily-sheet) and click **Hand over**.
2. Choose **Restaurant** or **Housekeeping**.
3. Choose **All buildings** or one building.
4. On the Restaurant list, untick the guests you do not want printed.
5. Click **Print N guests** or **Print room status**.
6. The list is recorded, and your browser's print window opens. Choose the printer, or save it as a PDF.

After printing, a line under the list says **Recorded in History.** If the print window did not open, click **Print window not open? Open the page.** next to it. The page opens in a new tab with a **Print / save as PDF** button.

The printed page carries the title, the date, **Printed By** with your name, and empty **Verified By** and **Signature** lines for the person who takes over. A Housekeeping print covering several buildings puts each building on its own page.

## How to find a list printed before

1. Click **Hand over**, then **Past hand-overs**.
2. The last 30 lists appear under the list: **When**, **Printed by**, **List**, **Building** and **Totals**.
3. Click **View** on a line to open that list exactly as it was printed.
4. Click **Print / save as PDF** to print it again.

A list printed again keeps the name of the person who printed it first. The reprint is noted in History with the name of the person who reprinted it.

## Who can do it

| Action | Permission on the Staffs form |
|---|---|
| See the **Hand over** button, look at both lists, print them, open and reprint past hand-overs | Daily Sheet → **Print the hand-over list** |

The Daily Sheet itself needs Daily Sheet → **View**. The super admin can always do this.

## Problems and fixes

### Why is there no Hand over button?

Either you are looking at another day (the button is only on today's sheet: click **Today**), or you do not have the **Print the hand-over list** permission. Ask the super admin.

### Why can't I click the print button on the Restaurant list?

The button is grey when no guest is ticked. Tick at least one, or click **Select all**. If you see **Tick at least one guest to print.**, the guests you ticked have left the list since the window was opened, for example they were checked out. Close the window and open it again.

### Why does it say "Nobody to list"?

No guest is in the house and nobody is due today in the building you picked. Tick **Everything on the Daily Sheet** to list late arrivals and guests who checked out today, or pick **All buildings**.

### Why is a guest missing from the Restaurant list?

The list only holds guests in the house and guests due to arrive today. A booking whose arrival date has passed, and a guest who checked out today, only appear when you tick **Everything on the Daily Sheet**. If a guest who is really in the hotel is still missing, they have not been checked in on the Daily Sheet: see [Checking a guest in](doc:sheet-check-in).

### Why does a room show 0 under OCC?

The guest is on the list but not in the house: arriving today, not arrived, or checked out. Their people are counted in the **NOT IN THE HOUSE** row, not in **TOTAL OCCUPIED ROOMS**.

### Why is a room missing from the Housekeeping list?

The room is blocked and empty. Blocked rooms are left off. To put it back on sale, see [Buildings and rooms](doc:buildings-rooms).

### Why does it say "No rooms to list"?

The building has no rooms yet, or all of them are blocked and empty. Rooms are added under [Buildings and rooms](doc:buildings-rooms).

### Why does it say the hand-over was not recorded or printed?

**The hand-over could not be recorded, so it was not printed.** and **Could not reach the server, so the hand-over was not recorded or printed.** both mean nothing was saved. Check your internet connection and click the print button again. A list is never printed without being recorded.

### Why did the print window not open?

Your browser may have blocked it. Click **Print window not open? Open the page.** under the list, then **Print / save as PDF** on the page that opens.
