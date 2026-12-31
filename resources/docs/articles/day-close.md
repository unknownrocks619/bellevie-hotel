---
title: Day close
group: Client Sheet
order: 100
icon: bi-moon-stars
summary: The night audit. Each day is frozen when it ends, checked against the day before, and kept for the Insights charts.
access: route:admin.sheet-audit.index
pages: admin.sheet-audit.*
---

## What it is for

Day close is the hotel's night audit. When a day is closed (by itself if the automatic close is on, otherwise by hand), the system takes a picture of the Daily Sheet: the guests, what was billed that day, what was collected and what is still owed. That picture is frozen. If someone edits an old guest next week, the closed day still shows what was true that night, and it can tell you what has changed since.

Each close also checks the day: does the closing balance follow from the day before, did everyone due to leave really leave, is any room double-booked. Things that need a look are called **checks to review**.

Closing a day never stops anyone from working. Staff can still edit guests of a closed day.

You find it in the sidebar under **Client Sheet → Day Close**.

## The screen at a glance

![The Day close page with the automatic close, the last two weeks and the list of closed days](shot:day-close-list)

1. **Close a day** closes a day by hand.
2. **Insights** opens the charts. **Export CSV** next to it downloads the list of closes.
3. The automatic close: whether the system closes each day by itself, and at what time.
4. **Last two weeks**: one tile per day. Green is closed, amber is closed with checks to review, red is reopened or not closed, grey is still open. The pill on the right says **Up to date** or how many days are **not closed**.
5. The figures of the latest closed day: **Rooms sold**, **Average rate**, **Billed**, **Collected**, **Closing balance** and **Checks to review**.
6. The filters for the list: **From**, **To**, **Status** (**All**, **Closed**, **Reopened**), **Closed** (**Any way**, **Automatic**, **Automatic (catch-up)**, **By hand**) and **Only days with checks to review**.
7. One closed day. Click it to open it.

| Column | What it shows |
|---|---|
| **Day** | The business date. |
| **Status** | **Closed**, **Signed off** (someone has reviewed it) or **Reopened**. |
| **Rooms sold** | Rooms sold out of all rooms, and the percentage. |
| **Billed** | What was billed that day: rooms and extras. |
| **Collected** | Payments dated that day, minus refunds. |
| **Opening**, **Closing** | What guests owed at the start and at the end of the day, less what guests had paid too much. |
| **Matches** | A green tick when the closing balance follows from the day before, a red cross when it does not, a dash when the day before was not closed (as for the very first close). |
| **Checks** | **Clean**, or how many checks there are **to review**. |
| **Closed** | When it was closed, by whom, and whether it was automatic or by hand. |

The list shows 31 days per page.

::: if route:admin.sheet-audit.store "Close a day by hand"
## How to close a day by hand

1. Click **Close a day**.
2. Choose the **Business date**. It cannot be after today.
3. Click **Close the day**.

The day opens with the message that everything checks out, or with the number of checks to review.

You can also click a red **not closed** tile in **Last two weeks** and confirm: that day is closed at once from the data as it is now.

Close the days in order. Each close takes its opening balance from the close of the day before.
:::

::: if route:admin.sheet-audit.schedule "Change the automatic close"
## How to set up the automatic close

![The Automatic close dialog](shot:day-close-schedule)

1. In the automatic close card, click **Set it up** (or **Change** when it is already on).
2. Switch on **Close the day by itself**.
3. Choose the **Close time**. It starts at 03:00.
4. Check the **Hotel time zone**.
5. Click **Save**.

How the time is read:

- A time before 12:00, for example 03:00, closes the day that has just ended. At 03:00 on the 26th the 25th is closed.
- A time of 12:00 or later closes the same day. At 23:30 on the 25th the 25th is closed.

If the server was off at the close time, the missed days are closed in order as soon as it is back, up to 31 days. The earlier ones are marked **Automatic (catch-up)**. The same happens when you switch the automatic close on after a gap: the days since the last close are closed.

The card then reads **Automatic close is on · every day at …** with the time of the next close. If a close failed, a red line gives the reason.

The hotel time zone set here is also the clock used for the hand-over lists and the door cards.
:::

## How to read a closed day

Click a day in the list.

![One closed day with its figures, the roll-forward and the checks](shot:day-close-day)

1. **Guests CSV** downloads the guests of that day. **Open sheet** next to it opens the Daily Sheet on that date, and the arrow goes to the previous or next close.
2. **Sign off** marks the day as reviewed.
3. **Reopen** marks the day as open again.
4. **Re-take** replaces the frozen figures with the data as it is now.
5. The figures of the day. See the table below.
6. **Roll-forward from the day before**: opening balance plus billed today minus collected today gives the expected closing balance. The green bar says **Matches** when the real closing balance is the same. Otherwise it says how much higher or lower the real balance is.
7. **Revenue of the day**: room, restaurant, laundry and other.
8. **Checks**: what the audit found. See "What the checks mean".
9. **By building**: rooms sold, guests, room revenue, extras, collected and balance for each building.
10. **Money received**: the collections by payment method.
11. **Collected by shift**: what each shift handed over. You need the **See every shift and day totals** permission of [Shift close](doc:shift-close) to see it.

The line under the title says when the day was closed, by whom, how (automatic or by hand) and the revision number. The revision goes up each time the day is re-taken.

| Figure | How it is worked out |
|---|---|
| **Rooms sold** | Rooms whose guest was billed a new day that day, out of all rooms. Underneath: the percentage and the number of guests. |
| **Average rate** | Room revenue divided by rooms sold. **RevPAR** underneath is room revenue divided by all rooms, sold or not. |
| **Billed** | Rooms and extras billed that day. Underneath: how many guests arrived (**in**) and left (**out**). |
| **Collected** | Payments dated that day, minus refunds, and the percentage of **Billed**. |
| **Still owed** | What all guests owed at the end of the day. Underneath: how much guests had paid too much (**in credit**). |
| **Checks to review** | The number of checks that need a look. |

When the balance does not match, a table **Changed after the day before closed** lists the guests whose figures were edited after the previous close. That is usually the explanation.

### What the checks mean

| Check | It is fine when | It needs a look when |
|---|---|---|
| **One guest per room** | No room has two guests at the same time. | A room has more than one guest recorded for the night. |
| **Departures on time** | Everybody due to leave has left. | A guest is past the planned departure and still in the house. |
| **Arrivals** | Every expected guest has arrived. | A reserved guest has not arrived. |
| **Guests who left** | Everybody who left that day has settled. | A guest left that day and still owes money. The amount still to collect is shown. |
| **Balances in credit** | Nobody has paid more than billed. | Guests have paid more than they were billed. |
| **Rates and guest counts** | Every guest in a room has a rate and a head count. | A rate or the number of people is missing. |
| **Payments received** | Everything received that day is on guests. | The payments entered that day add up to more or less than what is on the guests: part of a payment is not spread over a guest. |
| **Matches the previous close** | Opening balance plus billed minus collected equals the closing balance. | It does not, because earlier days were changed after they closed. It also needs a look when the day before was never closed: the opening balance then comes from live data and cannot be compared. |
| **Google Sheet in step** | The Google Sheet and the system agree. Only shown when a Google Sheet is connected. | The last sync failed, a row removed from the sheet still needs attention, or changes are still waiting to be sent to the sheet. |

Click **Show** under a check to see the guests concerned.

### Guests that day

Further down, **Guests that day** lists the guests as they were at the close: those billed for that day, arrivals, guests not arrived or overdue, and anyone owing money or in credit. A guest who left that day fully paid up is not in the list.

![The Guests that day list of a closed day](shot:day-close-guests)

1. The quick filters: **All**, **In house**, **Arrivals**, **Departures**, **Owing**, **In credit** and **Needs attention**.
2. Search by room, guest or company.
3. More filters: **Building**, **Floor**, **Company**, **Status**, **Days** and **Due**.
4. Click a column title to sort. The columns are **Room**, **Floor**, **Guest**, **Company**, **Status**, **Days**, **Rate**, **Room**, **Extras**, **Total**, **Paid**, **Due** and **Billed that day**.
5. The status the guest had that day: **Check-in**, **Continue**, **Leaving**, **Overdue**, **Check-out**, **Left earlier**, **Not arrived** or **Not due yet**.

The last line adds up the guests shown.

### More about this day

At the bottom of the page:

- **History**: every time the day was closed, re-taken, reopened or signed off, or its note changed, with who and when.
- **Note**: a free note about the day.
- **Compare with live data**: click **Compare now** to see what has changed since the close. It says **Nothing has changed.** or lists the figures and guests that differ.

::: if route:admin.sheet-audit.review "Sign off a day"
## How to sign off a day

When you have looked at the checks and are satisfied, click **Sign off**. The day shows **Signed off** with your name and the time. The button is not there on a day that is already signed off or that is reopened.

Signing off is a mark only. It does not lock anything. If the day is re-taken or reopened later, the sign-off is cleared and the day must be signed off again.
:::

::: if route:admin.sheet-audit.retake "Note, re-take and reopen a day"
## How to correct a closed day

A closed day does not change by itself. If guests of that day were corrected afterwards and you want the close to show the corrected figures:

1. Open the day and click **Compare now** under **More about this day** to see what is different.
2. Click **Re-take**.
3. Type the **Reason** (3 to 250 characters) and confirm.

The figures are replaced by the data as it is now, the revision number goes up, and any sign-off is cleared. The reason is kept in the day's history.

**Reopen** is different: it marks the day as open again without changing its figures, for example while corrections are still being made. Give a reason in the same way. The day turns red in **Last two weeks**. When the corrections are done, click **Close again**.

To add or change the note of a day, click **Add** or **Edit** on **Note** under **More about this day**. A note can be up to 2000 characters.
:::

::: if route:admin.sheet-audit.destroy "Delete a close"
## How to delete a close

Open the day, click the red bin at the top right and confirm.

The frozen figures of that day are removed for good, and the day shows as **not closed** again. If the next day is closed or re-taken afterwards, its opening balance comes from the live data. If the automatic close is on and you delete the latest close, the system closes that day again by itself within a few minutes. Delete a close only when it was made by mistake. To correct figures, use **Re-take** instead.
:::

::: if route:admin.sheet-audit.insights "Insights"
## How to use Insights

**Insights** turns the closed days into charts.

![The Insights page of Day close](shot:day-close-insights)

1. The period: **7 days**, **30 days** (the one it opens on), **90 days**, **This month**, **Last month**, **12 months**, or your own **From** and **To** with **Show**.
2. The figures for the period: **Occupancy**, **Average rate (ADR)**, **RevPAR**, **Billed** (with the average per day), **Collected** (with the percentage of billed) and **Still owed** (with the change over the period).
3. **Occupancy by day**: rooms sold divided by all rooms. Next to it, **Revenue by day** splits room, restaurant, laundry and other.
4. **What guests owe**: the closing balance of each day. Next to it, **Billed and collected** compares the two per day.
5. **How clean the closes were**: days with checks to review, days where the balance did not match, days signed off and days closed by the system.
6. **Best days**: the days with the biggest billing and the fullest days.
7. **Export CSV** downloads the figures of the period, one line per day.

The middle row shows **How guests paid** by payment method, the **Buildings** side by side, and the **Busiest weekdays**.

Insights is built from the frozen figures of each day, so it does not move when old guests are edited. A day that was never closed is missing from the charts. If the period has no closed day, the page says **No closed day in this period**.
:::

::: if route:admin.sheet-audit.export "Export to CSV"
## How to export

- **Export CSV** on the Day close page downloads the list of closes. It follows the **From** and **To** dates.
- **Guests CSV** on a closed day downloads the guests of that day.
:::

## Who can do it

| Action | Permission on the Staffs form |
|---|---|
| Open the page and a closed day, **Compare now** | Day Close → **View** |
| **Close a day**, close a day from **Last two weeks** | Day Close → **Create** |
| **Re-take**, **Reopen**, **Close again**, the note | Day Close → **Edit** |
| Delete a close | Day Close → **Delete** |
| **Sign off** | **Sign off a day** |
| **Set it up** / **Change** on the automatic close | **Change the automatic close** |
| **Insights** | **See insights and trends** |
| **Export CSV**, **Guests CSV** | **Export to CSV** |
| **Collected by shift** on a closed day | Shift Close → **See every shift and day totals** |
| **Open sheet** | Daily Sheet → **View** |

The super admin can always do all of this.

## Problems and fixes

### Why does it say a day "is already closed"?

That date has a close. Open it from the list. To renew its figures use **Re-take**, not **Close a day**.

### Why does it say "A day that has not started yet cannot be closed."?

The **Business date** is in the future. Choose today or an earlier date.

### Why does the balance not match?

The closing balance should be the opening balance plus what was billed minus what was collected. It differs when a guest of an earlier day was changed after that day was closed: a rate corrected, a payment added with an old date or corrected, a stay deleted. The table **Changed after the day before closed** names the guests. If the changes are right, **Re-take** the earlier day and then this one, so both days agree again.

### Why is there a dash under Matches?

The day before was not closed, so there is nothing to compare with. This is always so for the first close.

### Why are some days grey in "Last two weeks" although they are in the past?

Grey means **Still open**: no close is expected for that day yet. That is today (until its close time has passed) and every day before the very first close. Red means a close is missing.

### Why did the automatic close not run?

- **Automatic close is off**: switch it on under **Set it up**.
- The card shows **The last automatic close failed** with the reason. Close the day by hand and tell the super admin.
- The server was off at the close time. The missed days are closed in order when it is back.

### Why is the day closed under the wrong date?

Check the **Close time** and the **Hotel time zone**. A time before 12:00 closes the day before, a time from 12:00 closes the same day.

### Why does "Collected" differ from the shift totals?

**Collected** goes by the date of each payment. **Collected by shift** goes by when each shift was handed over. A payment recorded after midnight in the night shift counts on a different day in the two. Payments from the Google Sheet count in **Collected** but are in no shift.

### Why did the sign-off disappear?

The day was re-taken or reopened after it was signed off. Look under **History** at the bottom of the day to see who did it and why, then sign off again.

### Why is a day missing from Insights?

Insights only knows closed days. Close the missing day: see "How to close a day by hand".
