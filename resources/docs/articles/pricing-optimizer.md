---
title: Pricing optimizer
group: Rooms
order: 50
icon: bi-graph-up-arrow
summary: A suggested price per night for each room, worked out from how well it is booked for the next 30 days.
access: route:admin.pricing.index
pages: admin.pricing.*
---

## What it is for

The Pricing optimizer looks at the bookings of each room and suggests whether to raise the price per night, lower it or leave it. You decide: nothing changes until you click a button on a room's card.

It only works with the rooms under **Rooms → Rooms** and with the bookings under **Reservations**. Guests on the Daily Sheet are not counted.

You find it in the sidebar under **Rooms → Pricing Optimizer**.

## The screen at a glance

![The Pricing Optimizer with its figures and the card of one room](shot:pricing-optimizer-overview)

1. **Refresh** works the suggestions out again. **Last refreshed** is the moment the page was loaded.
2. The figures: **Total Rooms** (the rooms that are switched on), **Raise Price** and **Lower Price** (how many rooms have that suggestion) and **Avg Occupancy** (the average 30-day occupancy of the rooms that are not being monitored).
3. One card per room, with the reason for the suggestion in a sentence.
4. **30-day occupancy**: green from 60%, amber from 30%, red below.
5. **Current Rate**, **Recommended Rate** and the **Price Change** in percent.
6. **Bookings (30d)**, **Next 7 Days** and **Cancel Rate**.
7. **Apply Recommendation**, or **Rate is Optimal** when nothing should change.
8. The smaller step: 5% in the same direction.

Rooms that are switched off have no card.

## How the figures on a card are worked out

- **30-day occupancy**: the nights of the next 30 days on which the room is booked, divided by 30. Bookings that are pending, confirmed or checked in count; cancelled, no-show and checked-out bookings do not.
- **Bookings (30d)**: the number of those bookings that touch the next 30 days.
- **Next 7 Days**: the bookings arriving from today to seven days from now.
- **Cancel Rate**: of all the room's bookings arriving in the last 30 days or later, the share that is cancelled. It turns red above 20%.

A booking counts for the room named on it as its main room. On a booking with several people in several rooms, that is the room of the primary contact.

## How the suggestion is chosen

The first line that fits is used:

| Situation | Suggestion |
|---|---|
| Occupancy 95% or more | Raise by 20% |
| Occupancy 80% or more | Raise by 12% |
| Occupancy 60% or more | Raise by 5% |
| Occupancy below 40%, but 2 or more bookings arrive in the next 7 days | Raise by 8% |
| Occupancy 35% or more | Keep the price: **Rate is Optimal** |
| Occupancy below 15% and a cancel rate above 30% | Lower by 15% |
| Occupancy below 15% | Lower by 10% |
| Anything else (15% up to 35%) | Lower by 5% |

The **Recommended Rate** is the current rate changed by that percentage. The cards show whole amounts; the exact amount, with cents, is what gets saved.

::: if route:admin.pricing.apply "Apply a suggested price"
## How to apply a suggestion

1. On the room's card, click **Apply Recommendation**. To move more carefully, click **Apply smaller 5% increase instead** or **Apply smaller 5% discount instead**.
2. **Apply Recommendation** asks you to confirm and shows the old and the new price. The smaller 5% step is applied at once, without a question.
3. The room's **Price per Night** is changed, and you read a message with the old and the new price.

What a new price changes:

- The website shows it straight away, and new bookings of the room start with it.
- Bookings that already exist keep their own rate.

After a change the room is monitored for 14 days (next section).
:::

## What the monitoring period is

After you apply a price, the room's card turns blue and reads **Monitoring Performance**. For 14 days the room gets no new suggestion, so that the effect of the change can show before the price is moved again. A notice at the top of the page says how many rooms are being monitored.

The card shows the **Previous Rate**, the **New Rate**, the change in percent, the days remaining, the date the price was changed and the date new suggestions return.

::: if route:admin.pricing.reset "Undo a price change or end the monitoring early"
On a monitored room you have two buttons:

- **Reset to $…**: puts the previous price back and ends the monitoring. You are asked to confirm.
- **Analyse Now**: keeps the new price, ends the monitoring and gives a fresh suggestion at once. You are asked to confirm.

**Reset** goes back to the price the room had before the last change made on this page. If you applied two changes in a row using **Analyse Now** in between, only the latest one can be undone here.
:::

A price typed on the room's own form (see [Rooms](doc:rooms)) does not start a monitoring period. But if you type one there while the room is being monitored, **Reset** replaces it with the older price.

## Who can do it

Permissions are ticked per person under **System → Staffs**, in the **Pricing Optimizer** row. The super admin can do everything.

| Action | Permission on the Staffs form |
|---|---|
| Open the page and read the suggestions | Pricing Optimizer → **View** |
| **Apply Recommendation**, the 5% steps, **Reset** and **Analyse Now** | Pricing Optimizer → **Edit** |

Without **Edit** you see the cards but not their buttons.

## Problems and fixes

### Why is a room missing?

Only rooms that are switched on are analysed. Check the **Active** switch under **Rooms → Rooms**.

### Why does a card have no button?

Either the suggestion is to keep the price (**Rate is Optimal**), or you do not have Pricing Optimizer → **Edit**.

### Why does a room show Monitoring Performance and no suggestion?

Its price was changed on this page less than 14 days ago. Wait, or click **Analyse Now**.

### Why does the occupancy look too low?

It only counts bookings under **Reservations**, for the next 30 days, in the room named as the booking's main room. Guests who are only on the Daily Sheet are not counted, and neither are people of a group booking who sleep in a different room than the primary contact.

### Why is the suggested amount a few cents different after I applied it?

The cards round to whole amounts. The price that is saved keeps its cents, for example 80 raised by 12% is saved as 89.60.

### Why did an existing booking not get the new price?

A booking keeps the rate it was made with. Change the rate on the booking itself if it should follow: see [One booking](doc:booking-page).
