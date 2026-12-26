---
title: Dashboard
group: Getting started
order: 30
icon: bi-speedometer2
summary: The overview page: what needs attention, who is in the house today, the money, the website and the leads, each figure explained.
access: route:admin.dashboard
pages: admin.dashboard
---

## What it is for

The Dashboard is the overview of the hotel on one page: what is wrong or waiting, how full the hotel is right now, what was collected and what is still owed, and how the website and the enquiries are doing.

You find it at the top of the sidebar: **Dashboard**. For most people it is also the page that opens after signing in.

Nothing can be changed on the Dashboard. Every line and figure is a way in: click it and you land on the page where the work is done.

The Dashboard only shows the blocks of the sections you may open. Someone at the front desk sees the rooms and their own to-do list; someone in accounts sees the money. A block you cannot see is simply not there.

## The screen at a glance

![The top of the Dashboard with the greeting, the period buttons and the Needs attention list](shot:dashboard-overview)

1. The greeting (morning, afternoon or evening by the hotel's clock) with today's date and the time the figures were worked out. Reload the page to refresh them.
2. The period buttons: **Today**, **7 days**, **30 days** and **This month**. See "How to choose the period".
3. **Needs attention**, with the count of **urgent**, **to check** and **to do** lines.
4. One line of the list: how many, what it is, a detail, and on the right the page that opens when you click it.

Below come four parts: **Right now**, **Money**, **Sales and traffic** and **Operations**.

## How to choose the period

Click **Today**, **7 days**, **30 days** or **This month**. The page opens on **This month**.

- The period changes the **Money** and the **Sales and traffic** parts. Their headings repeat the period.
- **Needs attention**, **Right now** and **Operations** always show the situation at this moment.
- The buttons are only shown when you can see the Money or the Sales part.

Under the main figures a small line compares the period with the one before it:

- **Today** is compared with yesterday.
- **7 days** and **30 days** are compared with the 7 or 30 days before them.
- **This month** is compared with the same days of last month, for example "vs 1–26 Nov".

An arrow pointing up means more than before, an arrow pointing down means less. **No earlier figure to compare** means the earlier period had nothing.

## Needs attention

The list holds everything that is wrong or waiting, the worst first. A line is only shown when its count is above zero and when you may open the page it leads to. When nothing is waiting you read **Nothing needs attention right now.**

Click a line to open the page, already filtered where possible.

| Line | What it means | Opens |
|---|---|---|
| **Guest should have left** (urgent) | A guest on the Daily Sheet is still in the house after the planned departure date. The detail gives the oldest date | Daily Sheet |
| **Arrival not checked in** | A guest was expected before today and was never checked in | Daily Sheet |
| **Row removed from the Google Sheet** | A guest's row was removed from the Google Sheet without a check-out. Only for people who may see the removed-row warnings | Daily Sheet |
| **Website booking past check-out** (urgent) | A website booking is still marked checked in after its check-out date | Bookings |
| **Website arrival overdue** | A confirmed website booking whose check-in date has passed. Check the guest in or mark a no-show | Bookings |
| **Google Sheet sync is stopped** or **is failing** (urgent) | The reading of the Google Sheet no longer works. The detail says when it last worked | Excel Data |
| **Changes are not reaching the Google Sheet** | Sending to the Google Sheet is failing | Excel Data |
| **Day not closed** | One or more days were not closed in Day Close | Day Close |
| **Day close is failing** (urgent) | The automatic close met an error; the detail shows it | Day Close |
| **Company overdue for a collated invoice** (urgent) | A company is past its collation day and has not been invoiced | Invoices |
| **Company ready for a collated invoice** (to do) | Last month is not invoiced yet for that company | Invoices |
| **Paid invoice without a Normalisée number** | An invoice has received money but its official number is not recorded yet | Invoices |
| **Balance older than 30 days** | Money owed for more than 30 days, with the total | Company Statements |
| **Lead needs follow-up** | An open lead whose follow-up date has come, or whose expected decision date has passed. The detail gives the value waiting | Leads |
| **Item with stock-loss signals** | Items the loss report flagged in the last 30 days. They are signals to check, not proof | Inventory reports |
| **Item needs reordering** (to do) | Items at or below their reorder level | Reorder list |
| **Mailbox not saving sent emails** | A mail account cannot put a copy in its Sent folder | Settings |

::: if super "Lines only a super admin sees"
| Line | What it means | Opens |
|---|---|---|
| **Booking amount changed** (urgent) | A colleague changed dates, a room or a price on a booking; it waits for your review | Amount Changes |
| **Invoice differs from its proforma** | A lead was invoiced for another amount than was quoted. See [Lead report](doc:lead-report) | Lead Report |
| **Device waiting for login approval** | A colleague with a username account is waiting to get in. See [Device approvals](doc:device-approvals) | Device approvals |
| **Blocked staff account** (to do) | A username account is blocked. See [Staff and permissions](doc:staff) | Staffs |
:::

## Right now

This part is about today and does not change with the period buttons.

::: if perm:sheet.kpi_rooms | route:admin.bookings.index "Right now: occupancy, arrivals and departures"
![The Right now part of the Dashboard](shot:dashboard-right-now)

1. **Occupancy by building**: for each building of the Daily Sheet, the rooms occupied out of the rooms that can be let, and the percentage. Blocked rooms are left out of both numbers. The line under the bars gives the rooms blocked and the rooms empty. When you also work with website bookings, a second line gives how many of those are in house, arriving and leaving today.
2. The four counters:
   - **In house**: the stays in the house at this moment, and under it the number of people.
   - **Occupancy**: occupied rooms as a percentage of the rooms that can be let. The line under it compares with the same day one week ago, in percentage points: **+5 pts on last week** means the hotel is 5 points fuller than a week ago.
   - **Arrivals today**: guests arriving today, split into **checked in** and **to come**.
   - **Departures today**: guests leaving today, split into **gone** and **still in**.

The building bars and the four counters come from the Daily Sheet and need the permission **See the room counts**. Someone who only has Bookings sees three counters in their place: **Website bookings in house**, **Arriving today** and **Leaving today**.
:::

## Money

::: if route:admin.transactions.index "Money: collected, billed and owed"
![The Money part of the Dashboard](shot:dashboard-money)

1. The four totals:
   - **Collected**: all payments recorded in the period, from Daily Sheet guests and companies, website bookings and leads. Click it to open **Transactions** for the same dates.
   - **Billed**: what was charged in the period. It adds the nights and charges of the Daily Sheet, the website bookings by their check-in date, and the invoices raised directly on a lead.
   - **Still owed (all time)**: everything unpaid today, whatever the period. The line under it gives the part owed by guests who are still staying.
   - **Owed over 30 days**: the part of the money owed that is older than 30 days, with the number of balances.
2. **Collected per day**: one bar per day, coloured by where the money came from: **Client Sheet**, **Website bookings**, **Leads and events**. With **Today** selected the chart shows the last 7 days. **Show as table** gives the same figures as numbers.
3. **By source** and **By payment method**: the collected money of the period split two ways.
4. **Who owes the most**: the five largest balances. A company's stays are added into one line. **Oldest** is the age in days of the oldest unpaid amount, or **Staying** when the guest is still in the house. Click a name to open the statement, the guest, the booking or the lead.
5. **Age of money owed**: the money owed today, by age: **Still staying**, **0–30 days**, **31–60 days**, **61–90 days** and **Over 90 days**.
:::

## Sales and traffic

::: if route:admin.analytics.index | route:admin.leads.index "Sales and traffic: visitors, enquiries and the pipeline"
![The Sales and traffic part of the Dashboard](shot:dashboard-sales)

1. The four totals for the period: **Visitors** to the website, **Enquiries** received, enquiries **Confirmed**, and the **Open pipeline value**: the estimated value of all leads still open now, with their number.
2. **Website visitors per day**, **Where visits come from** (search engines, direct visits, social networks and so on) and the **Enquiry pipeline**: the open leads by stage, with their number and value. Click a stage to open the leads list on that stage.

The visitor figures need **Traffic Overview**; the enquiry figures need **Leads & Enquiries**. With only one of the two, you see only that half. Without the permission **See all leads**, the enquiry figures count your own leads and the unassigned ones only.

For more detail see [Traffic overview](doc:traffic-overview) and [Lead report](doc:lead-report).
:::

## Operations

- **My day** (staff only, not super admins): **Guests to check in** (expected today or earlier and not yet in), **Guests to check out** (in the house with a departure of today or earlier) and **My lead follow-ups due** (leads assigned to you that need follow-up). Each row opens the page where you do it.
- **Waiting on someone**: **Purchase orders to approve**, **Items at or below reorder level**, **Documents sent, not signed**, **Guest reviews to approve** and **Website bookings pending**. You see the rows of the pages you may open; the purchase orders row only if you may approve them. Click a number to open the list.
- **Latest activity**: the last six things done in the admin, with the time and the person. It only covers the sections whose history you may read, and is not shown when you may read none. **All history →** opens [History](doc:history).

## Who can do it

Permissions are ticked per person under **System → Staffs**. A super admin sees everything.

| What you see | Permission on the Staffs form |
|---|---|
| The Dashboard itself | Dashboard → **View** |
| Daily Sheet lines in **Needs attention**, the check-in and check-out rows of **My day** | Daily Sheet → **View** |
| The removed-row line | **See removed-row warnings** |
| **Occupancy by building** and the four **Right now** counters | **See the room counts** |
| Website booking lines and figures | Bookings & Calendar → **View** |
| The **Money** part | Transactions → **View** |
| Collated invoice and Normalisée lines | Invoices → **View** |
| **Balance older than 30 days** | Company Statements → **View** |
| **Visitors**, visitors per day, where visits come from | Traffic Overview → **View** |
| **Enquiries**, **Confirmed**, the pipeline, lead follow-ups | Leads & Enquiries → **View** |
| Sync lines | Excel Data → **View** |
| Day close lines | Day Close → **View** |
| Stock-loss line | Inventory reports → **View** |
| Reordering line and row | Purchase orders & suppliers → **View** |
| **Purchase orders to approve** | **Approve purchase orders** |
| **Documents sent, not signed** | Documents → **View** |
| **Guest reviews to approve** | Guest Reviews → **View** |
| **Latest activity** | **History** on at least one section |
| Amount changes, proforma differences, device approvals, blocked accounts | Super admin only |

## Problems and fixes

### Why is my Dashboard nearly empty?

Each block needs the permission of its own section. With **View** on the Dashboard alone you get the greeting and little else. Ask a super admin for the sections you work in.

### Why do I land on another page when I click Dashboard, or have no Dashboard at all?

The Dashboard has its own **View** tick. Without it the link is not in your menu, and the admin opens on your start page instead.

### Why are there no period buttons?

They only act on the Money and the Sales parts. When you can see neither, they are not shown.

### Why is Collected different from Billed?

**Billed** is what was charged in the period; **Collected** is what was paid in the period. A guest can pay later, or pay in advance, so the two rarely match.

### Why does Still owed not change when I change the period?

It is the total unpaid today, for all time. Only **Collected** and **Billed** follow the period.

### Why does a guest who is still in the hotel count as money owed?

A staying guest's bill grows every night and is usually paid at the end. That money is shown apart: the line under **Still owed** and the bar **Still staying**. It is not counted in **Owed over 30 days**.

### Why does the Occupancy percentage differ from rooms occupied ÷ all rooms?

Blocked rooms are left out. The percentage is the occupied rooms out of the rooms that can be let today.

### Why does a line in Needs attention not go away?

The list is worked out again each time the page loads. A line disappears when its cause is dealt with on the page it opens, for example when the guest is checked out or the day is closed. Reload the Dashboard afterwards.

### Why does Latest activity show mostly "Logged in"?

Sign-ins are recorded like every other action, and the box shows the last six entries only. Open **All history →** and filter by section or action to find a change.

### Why do the figures look old?

They are worked out when the page loads; the time is beside the date under the greeting. Reload the page.
