---
title: Lead report
group: Report and Analytics
order: 30
icon: bi-pie-chart
summary: How many enquiries came in, how many were confirmed or lost and why, what they are worth, who handled them, and the invoices that differ from their proforma.
access: route:admin.analytics.leads
pages: admin.analytics.leads
---

## What it is for

The Lead report measures the hotel's enquiries (leads): how many arrived in a period, how far they got, how many were confirmed or lost, how long that took, what they were worth, which channels bring the business that closes, and how each colleague is doing.

You find it in the sidebar under **Report and Analytics → Lead Report**. The page is titled **Leads & conversions**.

It is a report: the leads themselves are worked on under **CRM → Leads & Enquiries**.

Two things decide what the figures cover:

- **The period.** Every figure counts the leads **received** in the period you choose, wherever they stand today. A lead received in March and confirmed in May belongs to March.
- **Your access.** Without the permission **See all leads**, the report counts your own leads and the unassigned ones only.

## The screen at a glance

![The top of the Lead report](shot:lead-report-top)

1. The period: **Today**, **7D**, **30D**, **90D**, **12M**, or two dates and **Apply**. The page remembers the one you last used.
2. The seven main figures. See "What the figures mean".
3. **Leads received**: one bar per day, or per week when the period is longer than 45 days. Each bar is coloured by where those leads stand today: **Confirmed**, **Open** or **Lost**.
4. **Conversion funnel**: how far the leads got. See "How to read the funnel".

The tabs **Traffic**, **Sessions** and **Leads** above the figures switch to the [Traffic overview](doc:traffic-overview) and [Visitor sessions](doc:visitor-sessions) for the same period.

## What the figures mean

| Figure | How it is worked out |
|---|---|
| **Leads received** | The leads created in the period. Under it, how many are **still open**. |
| **Confirmed** | Those of them that are confirmed today. Under it, their total estimated value. |
| **Lost** | Those of them that are lost today. |
| **Confirmation rate** | Confirmed ÷ closed, where closed means confirmed plus lost. Open leads are left out, so the rate does not fall just because new leads have not been answered yet. |
| **Avg. deal** | The average estimated value of the confirmed leads. |
| **Days to close** | The average number of days between a lead's arrival and the day it was closed, confirmed or lost. |
| **Open pipeline** | The estimated value of the leads that are still open. |

The values come from the **estimated value** on each lead. A lead with no estimate adds nothing, so keep estimates up to date.

Leads marked as spam are never counted.

## How to read the funnel

The funnel lists the stages a lead passes through, from **New** to **Confirmed**. For each stage you read how many of the period's leads reached it and what share of all leads that is.

- A confirmed lead counts in every stage. For each stage after **New** the figure is the larger of two numbers: the leads standing at that stage or further on now, and the leads that were ever moved into it. A lost lead is therefore not always added to the stages it passed.
- The small line between two stages, such as **73% moved on**, is the share that went from the stage above to the next one. The lowest percentage shows where leads get stuck.

## The other boxes

- **Outcome by lead source**: for each source (email, phone, website, walk-in and so on), the leads confirmed, open and lost. It shows which channels bring deals that close, not just many enquiries.
- **Why we lose**: the reasons given when leads were marked lost, the most frequent first. It is only as good as the reason picked when closing a lead.
- **Website leads by channel**: for the leads that came through the website, the channel of the visit that led to them (search, social, advert and so on).
- **Confirmed revenue**: the estimated value of the leads confirmed in each of the last 12 months, by the date they were closed. This box does not follow the period.
- **By organization type** and **By enquiry type**: the leads split by who asked and by what they asked for. A lead asking for several things counts under each of them, so these bars can add up to more than the number of leads.
- **Team performance**: one line per colleague with **Leads**, **Open**, **Confirmed**, **Share of confirmed** and **Confirmed value**. Leads with nobody assigned have a line of their own.

::: if super "Proforma vs invoice: invoices that differ from what was quoted"
## Proforma vs invoice

This part, lower on the page, is for super admins only. It lists the deals that were invoiced differently from their proforma. It does not follow the period: an open difference stays until you deal with it. A red number on **Lead Report** in the sidebar, and a line on the Dashboard, tell you when one is waiting.

A difference is noted when all the bookings of a lead have been invoiced and the invoices do not match the lead's latest proforma, in total or in one of its parts.

![The Proforma vs invoice part of the Lead report](shot:lead-report-differences)

1. **Open differences** (waiting for you), and the totals **Invoiced above quote** and **Invoiced below quote**, which add up the open and the resolved ones. The chart under them compares the proforma and the invoiced amount for the latest 12 differences that were not rejected.
2. The table, open differences first, then the latest handled ones (25 lines at most): the **Lead**, the **Documents** (proforma and invoice numbers, with the date), the **Proforma** total, the **Invoiced** total, the **Difference**, **What differs** (each part that changed, quoted → invoiced) and the **Status**: **Open**, **Resolved** or **Rejected**. A handled line also shows the note, who decided and when. **Same total** means the totals agree but the parts do not.
3. **Resolve** and **Reject**, on open lines only.

### How to accept a difference

Use this when the difference is right, for example the guest added a dinner that was not quoted.

1. Click **Resolve**.
2. Type why the difference is fine. A reason is required.
3. Click **Mark resolved**.

The line becomes **Resolved**, with your note and name, and the reason is written on the lead's timeline. The invoice is left as it is.

### How to reject an invoice

Use this when the invoice is wrong and must be made again.

1. Click **Reject**.
2. Type why the invoice is rejected. A reason is required.
3. Click **Reject and delete invoice**.

The invoices of that difference are deleted and the booking is unlocked, so it can be corrected and invoiced again. The line becomes **Rejected**. This cannot be undone from here: the invoice has to be issued again.
:::

## Who can do it

| Action | Permission on the Staffs form |
|---|---|
| Open the Lead report | Lead Report → **View** |
| Have every colleague's leads in the figures | Leads & Enquiries → **See all leads** |
| See **Proforma vs invoice**, **Resolve**, **Reject** | Super admin only |

## Problems and fixes

### Why are my figures lower than my manager's?

Without **See all leads** the report only counts the leads assigned to you and the unassigned ones.

### Why does a lead confirmed this month not show in this month's figures?

The report counts leads by the day they were **received**. A lead received earlier belongs to that earlier period, even if it was confirmed today. Only **Confirmed revenue** goes by the closing date.

### Why is the Confirmation rate high although few leads are confirmed?

The rate only looks at leads that are closed. Three confirmed and one lost gives 75%, whatever the number still open.

### Why is Avg. deal or Open pipeline zero?

The leads have no estimated value. Fill it in on each lead.

### Why do the bars under "By enquiry type" add up to more than Leads received?

A lead asking for rooms and a conference hall counts once under each.

### Why is "Why we lose" empty or vague?

It shows the reasons picked when leads were marked lost. With no lost lead in the period, there is nothing to show.

### Why does the chart show weeks and not days?

Above 45 days the bars are grouped by week to stay readable.

### Why did a difference disappear by itself?

An open difference is checked again each time an invoice of one of that lead's bookings is issued or deleted. It is removed when it no longer applies: a booking of the lead is not invoiced any more, or the invoices now match the latest proforma.

### Why does it say "This difference was already handled."?

Someone resolved or rejected it while your page was open. Reload the page.
