---
title: Daily Sheet report
group: Report and Analytics
order: 40
icon: bi-clipboard-data
summary: A list of Daily Sheet guests for any dates, company and status, with what was billed, paid and is still due, optional charts, and a download.
access: route:admin.analytics.daily-sheet
pages: admin.analytics.daily-sheet
---

## What it is for

The Daily Sheet shows one day. This report looks at the same guests over any stretch of time, up to two years: who stayed, for which company, in which room, how many days, at what rate, what was billed, what was paid and what is still owed. You can narrow it down with many filters, add charts, and download the list.

Typical uses: everything a company's guests were billed last month, the guests who left with a balance, the stays that are not invoiced yet, the takings by payment method for a week.

You find it in the sidebar under **Report and Analytics → Daily Sheet Report**. Nobody has this page until a super admin ticks it for them.

The report only reads. To change a stay, a charge or a payment, go to the [Daily Sheet](doc:daily-sheet).

## The screen at a glance

The page opens with the filters only. Nothing is listed until you click **Generate report**.

![The filters of the Daily Sheet report](shot:daily-sheet-report-filters)

1. **From** and **To**: the dates of the report. They start on the first of this month and today.
2. **The dates mean**: which guests the dates select. See "What the dates mean".
3. **Guests of**: everyone, individuals, or one or more companies.
4. **Stay**: where the stay stands. With none ticked, the report takes the guests **In house** and **Checked out**.
5. **Balance**: whether money is owed.
6. **Display insights**: adds the charts and breakdowns above the list.
7. **Generate report**. **Clear**, beside it, puts every filter back to its starting value.

The report never remembers your filters: each time you open the page it starts fresh.

## How to run a report

1. Set **From** and **To**. Both are required.
2. Choose what the dates mean, and any other filter you need. Each one is explained below.
3. Switch **Display insights** on if you want the charts.
4. Click **Generate report**.

The results appear under the filters. Change a filter and click **Generate report** again to refresh them.

### What the dates mean

| Choice | Who is listed | How days and billed are counted |
|---|---|---|
| **All** | Anyone who stayed in, arrived in or checked out in the period | Only the days and charges inside the period, up to today |
| **Stayed in the period** | Guests who spent at least one billed day in the period. Also bookings and cancelled stays due to arrive in it, when those are ticked under **Stay** | Only the days and charges inside the period, up to today |
| **Arrived in the period** | Guests whose arrival date is in the period | The whole stay, even the part after the period |
| **Checked out in the period** | Guests who checked out in the period | The whole stay, even the part before the period |

**Paid** and **Due** are never cut to the period: they are always the stay's balance as it stands today. The grey line above the list reminds you which rule is in use.

Example: a guest stayed from 20 November to 10 December. A report for December with **Stayed in the period** counts the December days only. With **Checked out in the period** it counts the whole stay.

### The other filters

- **Guests of**: leave it empty for everyone. Pick **Individual guests (no company)**, **Every company**, or one or more companies by name.
- **Stay**: **Reserved** (expected, not arrived), **In house**, **Checked out**, **Cancelled**. Tick several if needed.
- **Rooms status** and **Payment status**: the coloured words of the Daily Sheet. A guest who has left keeps the word of the day they left.
- **Building**: one or more buildings.
- **Balance**: **With a balance due** (still owes), **Settled** (owes nothing) or **In credit** (paid more than was billed).
- **Invoiced**: **Not invoiced**, **Part invoiced** or **Invoiced**.
- **Extras**: stays **With any extras**, **With restaurant**, **With laundry**, **With other charges**, or with **No extras**.
- **Paid by**: stays that received at least one payment by that method.
- **Room tag**: rooms carrying one of the chosen tags.
- **Daily rate from** and **Daily rate to**: a lowest and a highest rate.
- **Search**: part of a guest's name, a room, a facture number or a company.

Filters add up: a stay must pass all of them to be listed.

## How to read the list

![The list of stays of a report](shot:daily-sheet-report-list)

1. The number of stays and guests found, and under it the dates and how days and billed were counted.
2. **Download CSV**. See "How to download the report".
3. The column headings. Click one to sort by it; click again to reverse.
4. One stay.
5. **Status**: the stay's Rooms status and Payment status.

| Column | What it shows |
|---|---|
| **Guest** | The guest's name. Click it to open the guest's panel on the Daily Sheet, if you may. |
| **Company** | The company, or **Individual**. Click a company to open its statement, if you may. |
| **Room** | The building and room. |
| **Stay** | The arrival and departure dates. Unless the guest has checked out, the line under them says where the stay stands, such as **In house**. |
| **Days** | The days billed, inside the period or for the whole stay, as explained above. |
| **Rate** | The daily rate. |
| **Room** (the amount) | Days × rate. |
| **Extras** | Restaurant, laundry and other charges together. Hold the mouse over the amount to read the three apart. |
| **Billed** | Room plus extras. |
| **Paid** | Everything paid for the stay up to today. |
| **Due** | What the stay still owes today. A figure with a minus sign is a credit: the guest paid more than was billed. |

The last line gives the totals of all the stays found, not only of the page you are on. When some guests are in credit, the total due is shown after that credit. The list shows 100 stays to a page.

## How to read the insights

With **Display insights** on, this part comes above the list. It always covers exactly the stays in the list.

![The insights of a report: six figures and two charts](shot:daily-sheet-report-results)

1. The six figures:
   - **Billed**: room and extras of the listed stays, with the number of stays and guests.
   - **Paid**: what those stays have paid, for the whole stays and not only these dates.
   - **Still due**: what they still owe, also for the whole stays. When some are in credit, the amount held in credit is added on the same card.
   - **Days billed**: all the days billed, with the average per stay.
   - **Average daily rate**: the room charge divided by the days billed.
   - **Occupancy**: the room-days used by these guests out of all the room-days of the period, for the active buildings or the ones you filtered. It is only shown when the dates mean **All** or **Stayed in the period**. Remember it is the occupancy **by the guests in this report**: filter on one company and it shows that company's share of the hotel.
2. **Billed per day**: room in one colour, extras in another, on the day each was charged. For a period longer than 45 days the bars are weeks; longer than 200 days, months.
3. **Rooms occupied**: how many rooms these guests held, over the same days.

**Show these two charts as a table** gives the same numbers in rows.

Below the charts, seven breakdowns:

- **What was billed**: room, restaurant, laundry and other.
- **Who it was billed to**: individual guests and each company, the eight largest first and the rest together.
- **Money received**: the payments received **between the two dates** for these stays, by method. It is the one figure that follows the payment dates.
- **Billed by building**.
- **Still due by age**: **In house** for guests still staying, then **0–30**, **31–60**, **61–90** and **Over 90 days** since the guest left.
- **Payment status** and **Rooms status**: how many stays carry each word.

::: if route:admin.analytics.daily-sheet.csv "Download the report (CSV)"
## How to download the report

1. Run the report with the filters you want.
2. Click **Download CSV** above the list.

The file holds every stay of the report, not only the page on screen, and opens in Excel. Its name contains the two dates. It has more columns than the screen: **Guest**, **Also in the room**, **Company**, **Building**, **Room**, **Arrival**, **Checked out**, **Planned departure**, **Stay**, **Days**, **Rate**, **Room charge**, **Restaurant**, **Laundry**, **Other**, **Extras**, **Billed**, **Paid**, **Due**, **Rooms status**, **Payment status** and **Factures**.

The file contains guests' names and amounts. Keep it as carefully as the admin itself.
:::

## Who can do it

| Action | Permission on the Staffs form |
|---|---|
| Open the report, filter, see the list and the insights | Daily Sheet report → **View** |
| **Download CSV** | Daily Sheet report → **Download CSV** |
| Open a guest's panel from the list | Daily Sheet → **View** |
| Open a company's statement from the list | Company Statements → **View** |

The report shows amounts to anyone who can open it, even to someone who does not see the money counters on the Daily Sheet. Give it with that in mind.

## Problems and fixes

### Why is the page empty when I open it?

The report waits for you. Choose the dates and click **Generate report**. It never reopens your last report.

### Why does it say "No stay matches these filters."?

The filters together leave nothing. The usual causes: **Stay** has only **Reserved** or **Cancelled** ticked, a company is chosen that had no guest in those dates, or **Search** still holds a word. Click **Clear** and add the filters back one at a time.

### Why does it say "A report covers at most two years."?

**From** and **To** are more than two years apart. Run two reports.

### Why does it say "The end date is before the start date."?

**To** is earlier than **From**. Swap them.

### Why is Billed lower than the guest's total on the Daily Sheet?

With **All** or **Stayed in the period**, only the days and charges inside your dates are counted. Choose **Arrived in the period** or **Checked out in the period**, or widen the dates, to get whole stays.

### Why is Due larger than Billed minus Paid on a line?

**Billed** may be cut to your dates, but **Paid** and **Due** always cover the whole stay. A guest who arrived before your first date can owe for days that are outside the report.

### Why does Paid in the list differ from "Money received"?

**Paid** is everything the listed stays have paid up to today. **Money received** only counts the payments dated between **From** and **To**.

### Why is a guest who is expected next week missing?

By default the report lists guests **In house** and **Checked out**. Tick **Reserved** under **Stay**.

### Why is there no Occupancy figure?

It is only worked out when the dates mean **All** or **Stayed in the period**. For arrivals or check-outs it would make no sense.

### Why does Occupancy look too low?

It counts only the guests in the report. Any filter on company, status or balance lowers it. For the hotel's occupancy, remove those filters.

### Why are the days after today not counted?

Days and charges are counted up to today. A report that runs into the future lists the stays, but bills nothing for days that have not happened.

### Why is there no Download CSV button?

It needs its own permission, **Download CSV**, and it only appears once a report has listed at least one stay.

### Why can't I click a guest's name?

The link needs **View** on the Daily Sheet. Without it the name is plain text.
