---
title: Visitor sessions
group: Report and Analytics
order: 20
icon: bi-person-lines-fill
summary: Every visit to the website, one line each: where it came from, which pages were read, and whether it ended in an enquiry or a booking.
access: route:admin.analytics.sessions
pages: admin.analytics.sessions, admin.analytics.sessions.*
---

## What it is for

Where the [Traffic overview](doc:traffic-overview) gives totals, this page lists the visits one by one. A visit is called a session: one person reading one or more pages of the public website. Use it to see what a visitor read before sending an enquiry, or to look at the visits behind a figure of the overview.

You find it in the sidebar under **Report and Analytics → Visitor Sessions**.

It is a report: nothing can be changed here. Visitors are not named. A visit only becomes a person when it ends in an enquiry or a booking, and then the link leads to that lead or booking.

## The screen at a glance

![The list of visitor sessions](shot:visitor-sessions-list)

1. The period: **Today**, **7D**, **30D**, **90D**, **12M**, or two dates and **Apply**. It works as on the Traffic overview.
2. The filters. See "How to find visits".
3. The columns. See the table below.
4. One visit. Click the row to see its pages.

The line under the title gives the number of visits found. The newest visit is on top, 30 to a page.

| Column | What it shows |
|---|---|
| **Started** | The date and time of the first page, and how long ago. |
| **Visitor** | **New** for a first visit from that browser, **Returning** otherwise. |
| **Source** | The channel (Direct, Organic Search, Social and so on) and, under it, the website it came from or the campaign. |
| **Journey** | The first page of the visit and, under the arrow, the last one. |
| **Pages** | How many pages were opened. |
| **Time** | How long the visit lasted. |
| **Device** | The browser and the system, with an icon for computer, phone or tablet. |
| **Outcome** | A link to the lead or the booking the visit led to. A dash when it led to neither. |

## How to find visits

Fill in one or more filters and click **Filter**.

- The search box looks in the first page of the visit (not the later ones), the website the visit came from, the campaign and the internet address (IP).
- **All sources**: one channel.
- **All devices**: **Desktop**, **Mobile** or **Tablet**.
- **Converted only**: only the visits that ended in an enquiry or a booking.

When you arrive from **Top pages** on the Traffic overview, a chip **Visited** with the page's address is shown: the list holds the visits that included that page. Click the cross on the chip to remove it.

The page remembers your period and filters for next time, but not what you typed in the search box.

## How to read one visit

Click a row. The page is titled **Session on** with the date and time; the line under it says whether the visitor was new or returning, the channel, the number of pages and the length.

![One visit with its page journey](shot:visitor-sessions-one)

1. **Page journey**: the pages in the order they were opened, each with the time it was opened. The bar and the figure after it show how long the visitor stayed on that page, measured until they opened the next one. The last page usually has no time, because nothing tells the website when the reader finally leaves; it is then marked **exit page**. Click a page's address to open that page of the website in a new tab.
2. **Converted**: shown when the visit led to something, with a link to the lead or the booking.
3. **Details**: the **Source**, the **Referrer** (the page that linked to the website), the campaign tags when the link had any, the **Device**, the browser's **Language** and the **IP address**.
4. **Previous visits**: up to 20 other visits from the same browser, newest first (later ones too), with their date, channel and number of pages, and the word **lead** when that visit ended in an enquiry. Click a date to open that visit.

Reading a journey tells you what the guest cared about. Someone who read the conference page and two room pages before writing is asking about an event with rooms, even when the message is short.

## Who can do it

| Action | Permission on the Staffs form |
|---|---|
| Open the list and a visit | Visitor Sessions → **View** |
| Follow the link to a lead | Leads & Enquiries → **View** (and **See all leads** for a colleague's lead) |
| Follow the link to a booking | Bookings & Calendar → **View** |

## Problems and fixes

### Why is the list empty?

No visit matches the period and the filters. Choose a longer period, switch **Converted only** off and empty the search box. If it stays empty for every period, counting may be switched off in Settings; see [Traffic overview](doc:traffic-overview).

### Why does the list open with filters I did not set today?

This page remembers your last period and filters. Remove them and click **Filter**.

### Why do I get "Permission denied" when I click an outcome?

The visit is yours to read, but the lead or booking behind it needs its own permission. A lead assigned to a colleague also needs **See all leads**.

### Why does a visit show only one page and a few seconds?

The visitor opened one page and left. Time is measured from one page to the next, so the last page of a visit, and a visit of a single page, have little or no time to show.

### Why can't I see who the visitor is?

Visits are anonymous. Only a visit that ended in an enquiry or a booking is linked to a person, through the **Outcome** link.

### Why is the same person listed several times?

Every visit is a line. A visit ends after 30 minutes without activity, so someone who comes back in the afternoon makes a second line. **Previous visits** on a visit's page puts them together.

### Why is a visit I made myself not in the list?

Visits from a browser that is signed in to the admin are not counted.
