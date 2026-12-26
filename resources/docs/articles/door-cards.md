---
title: Door cards
group: Client Sheet
order: 110
icon: bi-credit-card-2-front
summary: The key cards the door-lock program says are live, compared with the guests on the Daily Sheet, and how to set the connection up.
access: route:admin.sheet.door-cards.index
pages: admin.sheet.door-cards.*
---

## What it is for

The hotel's room doors open with key cards made in BTLock, the door-lock program on the front-desk PC. Door cards reads which cards BTLock says are live and compares them with the guests on the [Daily Sheet](doc:daily-sheet). It warns you when the two do not agree: a card that still opens a room after the guest has checked out, a guest in the house with no working card, a card that stops working before the guest leaves.

This page only looks. It never opens a door and never makes, changes or cancels a card. You still do that in BTLock.

You open it with the **Door cards** button at the top of the Daily Sheet. There is no sidebar entry.

Next to that button a small pill tells you how the connection is doing:

| Pill | What it means |
|---|---|
| **Live** | The reader on the front-desk PC has reported recently and Door cards is switched on. |
| **Connected** | The reader reports, but nobody has pressed **Go live** yet. |
| **Waiting** | The integration was started and the reader has not reported for the first time yet. |
| **Offline** | Nothing has been heard from the reader for a while. Is the front-desk PC on? The cards shown may be out of date. |
| **Error** | The reader is connected but cannot read BTLock. Open Door cards for the reason. |

Once Door cards is live, the button also carries the number of warnings, a key chip appears under room numbers on the Daily Sheet, and [the guest panel](doc:sheet-guest-panel) shows when a card was issued.

## The screen at a glance

![The Door cards page on the Needs attention tab](shot:door-cards-attention)

1. The state of the reader: **Reader is reporting**, **Waiting for the reader**, **No reader yet**, **Reader cannot read BTLock** or **Reader is silent**, with the time of the last report.
2. Four counters: findings **to check**, **notes, worth knowing**, **live cards**, and **doors** with how many are not bound to a room.
3. The tabs: **Needs attention**, **Live cards**, **Master cards** and **Set up**. You only see the tabs you are allowed to use.
4. One chip per kind of finding, with its count. Click a chip to see only that kind. **All** shows everything again.
5. One finding: the room, what is wrong, a coloured label, and a sentence with the card number and the dates.
6. The room and the guest's name are links. They open that guest on the Daily Sheet in a new tab.

**Refresh** at the top right reads the page again.

## How to read the findings

Findings come in two groups. **To check** are warnings: something is probably wrong. **Notes** are worth knowing but often have a good reason.

| Label | What it means | What to do |
|---|---|---|
| **Card valid past departure** | A guest's card works longer than the stay. The sentence says how much longer. | If the guest is extending, change the departure on the Daily Sheet. Otherwise shorten the card in BTLock. |
| **Card ends before the guest leaves** | The card stops on an earlier day than the planned departure, so the key will stop working too early. | Extend the card in BTLock, or correct the departure date. |
| **Card still valid after check-out** | The guest checked out and the card still opens the room. | Cancel the card in BTLock, or get it back. |
| **Live card, no guest in the room** | A card opens a room that has no guest on the sheet. | Check the guest in on the Daily Sheet, or cancel the card. |
| **Guest in the house, no live card** | A guest is checked in and no card opens the room. For a guest who arrived today this is only a note: the key may not have been made yet. | Make the card in BTLock. |
| **Several cards for one stay** | A guest has live cards made on different days. Cards made together, for example two keys for a couple, count as one. | Make sure the older cards are not still in someone's hands. A lost key is a good reason. |
| **Issued under a shared login** | Cards were made under a BTLock login that several people use, so nobody can tell who made them. | Give each person their own BTLock login. |
| **Door not matched to a room** | A BTLock door with live cards is not bound to a room, so its cards cannot be compared with a guest. | Match the door on the **Set up** tab. |

A card may run a little past the hotel's check-out time before it is flagged. That allowance is the **Grace after check-out** on the **Set up** tab.

## How to look at the live cards

Click the **Live cards** tab.

![The Live cards tab with one tile per room](shot:door-cards-live)

1. Doors that have live cards but belong to no room. **Match them** goes to the **Set up** tab.
2. **Grid** shows one tile per room. **Table** shows one line per card. Your choice is remembered.
3. Search by room, guest or card number.
4. The colour key.
5. A green tile: the cards match the guest.
6. An amber tile with a warning triangle: something to check. The small number is the number of live cards.
7. An hourglass: a card of this room ends within 24 hours.

| Tile colour | What it means |
|---|---|
| Green, **Matches** | The room's cards agree with the guest. |
| Amber, **Check** | The room has a finding. |
| Blue, **Card made ahead / no card yet** | A card was made for a guest who has not arrived, or the guest has no card yet. |
| Grey, **Empty / not started** | No guest and no card. |
| White, **No door matched** | No BTLock door is bound to this room. |

On a tile, an arrow before a name means the guest is arriving, and **left:** means the guest has checked out. A purple question mark means the door match has not been confirmed yet.

Click a room to see everything about it.

![The panel of one room with its cards](shot:door-cards-room)

1. The room you clicked.
2. **What the Daily Sheet says**: the guest, the dates and the number of people.
3. **BTLock door**: the door bound to this room and whether the match is confirmed.
4. **Cards**: each card with its type, from when to when it is valid, when it was issued and under which BTLock login.
5. **Result**: **Matches** or **Check**, with the reason in a sentence.
6. **Card history**: what happened to the cards of this room, newest first.

The arrows at the top of the panel go to the previous and next room.

In **Table** view the columns are **Room**, **Door**, **Card**, **Valid**, **Guest in the room** and **Issued by**. The table loads 40 cards at a time. Click **Show more** for the next ones.

All times are BTLock's own times, on the hotel clock.

::: if route:admin.sheet.door-cards.master "Master cards"
## How to check the master cards

A master card is a card that is not tied to one room: a master, staff, floor or emergency card. Because such a card opens many doors, the **Master cards** tab lists them all, including the ones that have ended or been switched off.

- The chips **Live**, **Ended**, **Disabled** and **All** choose which cards you see. You can also search.
- **Card**: the card number and its type.
- **Why it is here**: why the system treats it as a master card.
- **Doors**: its own door, how many doors it opens in all, and the other doors BTLock lists for it.
- **Valid**: from when to when. **no end time** means BTLock gave it no end.
- **Status**: **Live**, **Live · no end time**, **Ended** or **Disabled**.
- **Made by** and **Switched off by**: the BTLock logins.

**Recent changes to master cards** underneath lists the last 12 changes. Look here regularly: a live master card nobody recognises should be switched off in BTLock.
:::

::: if route:admin.sheet.door-cards.settings "Set up Door cards"
## How to set Door cards up

Setting up is done once, on the **Set up** tab, in four steps. Nothing from BTLock is shown to staff until the last step, **Go live**, is done.

![The Set up tab with the reader and the doors](shot:door-cards-setup)

1. **Download reader (zip)**: the small program for the front-desk PC.
2. **Revoke** cuts a reader off.
3. The name of a new reader.
4. **Make reader and token** creates it.
5. **BTLock doors and rooms**: which BTLock door belongs to which room.

### Step 1: the reader on the front-desk PC

The reader is a small program on the PC that runs BTLock. Every minute it reads BTLock's data, without changing it, and sends what it finds to this page.

1. Click **Download reader (zip)**. Extract the zip on the front-desk PC and follow the instructions inside it.
2. Under **Make a reader**, type a name for the PC, for example "Front desk PC", and click **Make reader and token**.
3. The token is shown. Click **Copy token** and type or paste it into the reader's setup screen, together with this site's address. Then click **I have copied it**. The token is not shown again: it stays on the page for 30 minutes at most.
4. Click **Start integration** on the reader's line. Until you do, the server refuses everything that reader sends.

The reader's line then shows **reporting** and the time of its last report.

**Revoke** stops a reader for good, for example when the PC is replaced. Make a new reader for the new PC.

### Step 2: BTLock doors and rooms

Once the reader has reported, every BTLock door is listed with its number of live cards. A door whose name is a room number is only **suggested** for that room. Nothing is bound until a person has checked it.

- If the suggestion is right, click **Confirm this match**. **Confirm all … suggested** confirms every suggestion at once: only use it after checking them.
- If it is wrong, or the door has no suggestion, choose the room under **Daily Sheet room** and click **Save**. Choosing it yourself counts as checking.
- A door that is not a guest room, for example a store room, stays **Not matched to a room**.

**Only doors without a room** and **Find a door** help in a long list. A checked door shows **confirmed** (or **set by hand** if you chose the room), with the date and who did it.

### Step 3: rules

| Field | What it does |
|---|---|
| **Grace after check-out (minutes)** | How long a card may run past the check-out time before it is flagged. From 0 to 720. BTLock's usual end time is a little later than the hotel's check-out time, so some grace avoids false warnings. |
| **Reader silent after (minutes)** | After how many minutes without a report the page says the reader is silent and the pill says **Offline**. From 2 to 1440. |
| **BTLock logins several people share** | Logins used by more than one person, separated by commas. Cards made under them are noted as **Issued under a shared login**. |

Click **Save rules**.

Under **Card types** you decide how each type of card BTLock uses is treated: **Automatic** (the system decides), **Master card** or **Room card**. Change this only when a type is sorted wrongly, then click **Save card types**.

### Step 4: go live

The checklist **Before Door cards goes live** must be complete:

- **A reader and its token are made**
- **Start integration was pressed**
- **The reader has sent BTLock's doors and cards**
- **Every suggested door match was checked**

Then click **Go live** and confirm. From that moment staff with the **See Door cards** permission see the warnings, the count on the Daily Sheet button and **Card issued** in a guest's panel.

**Take offline** hides all three again. The reader keeps reporting, so you can go live again at any time.
:::

::: if super "The Mockup (super admin)"
## How to check the matches before going live

**Mockup** at the top right shows, room by room, what Door cards would say if every suggested door match were confirmed. Use it before pressing **Go live** to check by eye that each door is bound to the right room. Looking at it changes nothing.
:::

## Who can do it

| Action | Permission on the Staffs form |
|---|---|
| The **Door cards** button, **Needs attention**, **Live cards**, the key chips on the Daily Sheet | **See Door cards** |
| The **Master cards** tab | **See master cards** |
| The **Set up** tab: reader, doors, rules, card types, **Go live**, **Take offline**, downloading the reader | **Set up Door cards** |
| **Mockup** | Super admin only |

**See master cards** and **Set up Door cards** only work together with **See Door cards**. Before **Go live**, the **Needs attention** and **Live cards** tabs show only the checklist, to everyone. Someone with both **See master cards** and **Set up Door cards** can already look at the **Master cards** tab.

## Problems and fixes

### Why does the pill say Offline, or the page "Reader is silent"?

The reader has not reported for longer than the **Reader silent after** time. Check that the front-desk PC is switched on and connected to the internet, and that the reader program is running. The cards shown are the last ones received and may be out of date.

### Why does it say "Reader cannot read BTLock"?

The reader reaches this site but cannot open BTLock's data on the PC. The banner gives the reason the reader sent. It usually needs someone at the front-desk PC: BTLock was moved or updated, or the reader's setup points to the wrong place.

### Why does a guest who is in the room show "No live card"?

BTLock has no working card for that room. Either the card was never made, or it ended. If the guest does have a working key, the card was made for another door: check on the **Live cards** tab which room the card is under, and check the door match on **Set up**.

### Why is a card flagged although the guest leaves at the right time?

BTLock ends cards at its own time, which can be later than the hotel's check-out time. Raise **Grace after check-out (minutes)** on the **Set up** tab so that small differences are not flagged.

### Why can't I press Go live?

**Go live** is only available when every line of the checklist has a tick. The line without a tick tells you what is missing, for example how many doors are still to check in step 2.

### Why are the cards of a door not compared with any guest?

The door is not bound to a room, or its match is only suggested. Confirm it under **BTLock doors and rooms** on the **Set up** tab.

### I lost the token before typing it into the reader. What now?

A token cannot be shown again. **Revoke** that reader, make a new one, and use the new token.

### Why do I not see the Door cards button on the Daily Sheet?

You need the **See Door cards** permission. With it the button is at the top of the Daily Sheet, whichever date you look at. The small pill beside it appears once a reader has been started, and until Door cards is live only the people who set it up see the pill.
