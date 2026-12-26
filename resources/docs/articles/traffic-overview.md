---
title: Traffic overview
group: Report and Analytics
order: 10
icon: bi-bar-chart-line
summary: How many people visit the hotel's website, where they come from, what they read and how many become an enquiry or a booking.
access: route:admin.analytics.index
pages: admin.analytics.index
---

## What it is for

The traffic overview counts the visits to the hotel's public website. It tells you how many people came, which channel brought them (a search engine, a social network, an advert, an email), which pages they read, at what time of day, and how many of them sent an enquiry or made a booking.

You find it in the sidebar under **Report and Analytics → Traffic Overview**. The page is titled **Website traffic**.

It is a report: nothing can be changed here. The figures are collected by the website itself, with no outside service.

## The screen at a glance

![The top of the traffic overview](shot:traffic-overview-top)

1. The tabs **Traffic**, **Sessions** and **Leads** switch between this page, [Visitor sessions](doc:visitor-sessions) and the [Lead report](doc:lead-report), keeping the same period. You only see the tabs of the reports you may open.
2. **online now**: the visits that were active in the last 5 minutes.
3. The period: **Today**, **7D**, **30D**, **90D**, **12M**, or two dates and **Apply**. See "How to choose the period".
4. The six main figures. See "What the six figures mean".
5. **Trend**: a line with one point per day. Click **Sessions**, **Visitors**, **Page views** or **Leads** to change what it draws. Hold the mouse over the line to read a day's exact value.
6. **Traffic sources**: where the visits came from. See "How to read Traffic sources".

## How to choose the period

- Click **Today**, **7D** (7 days), **30D**, **90D** or **12M** (12 months). The page opens on **30D**.
- For other dates, fill in the two date boxes and click **Apply**.

The line under the title repeats the period. Every figure on the page covers that period, and each main figure is compared with the period of the same length just before it. The page remembers the period you last used.

## What the six figures mean

A few words first:

- A **session** is one visit: one person reading one or more pages. A visit ends after 30 minutes without activity; coming back later starts a new one. Arriving through a new advert or campaign link also starts a new one.
- A **visitor** is one browser. The same person on a phone and on a computer counts as two.

| Figure | What it counts |
|---|---|
| **Sessions** | The visits in the period. |
| **Visitors** | The different browsers that visited. **new** beside it is how many came for the first time. |
| **Page views** | The pages opened in all visits. Beside it, the average number of pages **/ session**. |
| **Avg. session** | The average length of a visit, from its first page to its last page. A visit of one page counts as zero. |
| **Bounce rate** | The share of visits that opened one page only and left (**1-page visits**). Lower is better. |
| **Conversions** | The visits that led to an enquiry or a booking. Beside it, the **rate**: conversions out of all sessions. |

Under each figure, a small pill compares it with the previous period: an arrow up or down and a percentage. **new** means there was nothing to compare with. For the bounce rate a fall is the good direction. The small line at the bottom of each card is the figure day by day.

## How to read Traffic sources

Each visit is put into one channel when it starts:

| Channel | The visit came from |
|---|---|
| **Direct** | Nowhere that can be told: the address was typed, saved as a favourite, or opened from an app that does not say. |
| **Organic Search** | A search engine's normal results. |
| **Social** | A social network, or a link shared on one. |
| **Referral** | A link on another website. |
| **Email** | A link in an email or newsletter, or a webmail site. |
| **Campaign** | A link tagged for a campaign (a "UTM" link) that is not email, social or paid. |
| **Paid Ads** | A paid advert. |

For each channel you read the number of visits, its share of all visits, its bounce rate and its conversions. Click a channel to open [Visitor sessions](doc:visitor-sessions) filtered on it.

**Sessions by source**, below, draws the same channels day by day, so you can see when one of them rose or fell.

## The rest of the page

**Audience** shows new against returning visitors, the devices (desktop, mobile, tablet) and the six most used browsers.

![The lower part of the traffic overview: hours, weekdays and pages](shot:traffic-overview-pages)

1. **When visitors arrive**: visits by hour of the day, by the server's clock. The darkest bar is the busiest hour. Use it to know when enquiries are most likely.
2. **By weekday**: visits per day of the week, the busiest day in dark.
3. **Top pages**: the 15 most opened pages, with the number of views and the average time spent on each. Click a page to see the visits that included it.
4. **Landing pages**: the 10 pages on which most visits started, with the visits, the bounce rate and the conversions of each. A landing page with a high bounce rate is one that sends people away.

Further down:

- **Referring websites**: the 10 other websites that sent the most visits.
- **Campaigns**: the 10 tagged links that brought the most visits, with their conversions. It stays empty until the hotel uses tagged links in its adverts and newsletters.
- **Leads by source**: the enquiries received in the period by where they came from, with a link **Lead report →**. Without **See all leads**, this box and the **Leads** line of **Trend** count your own and unassigned enquiries only.

## What is counted and what is not

- Only pages of the public website, opened by a real person, are counted.
- The admin is never counted, and neither is anyone who is signed in to the admin on that browser. Your own checks of the website do not inflate the figures while you are signed in.
- Search engine robots and other automatic programs are left out.
- A returning visitor is recognised by a small cookie in their browser. Someone who clears their cookies counts as new.
- Counting can be switched off in **Settings → Leads & Analytics** (**Track visitor sessions and page views**). The same place has **Skip visitors whose browser sends "Do Not Track"**. While counting is off, nothing is recorded and those days stay empty for good.

## Who can do it

| Action | Permission on the Staffs form |
|---|---|
| Open the traffic overview | Traffic Overview → **View** |
| Open a channel or a page as a list of visits | Visitor Sessions → **View** |
| Open the Lead report from the tab or the link | Lead Report → **View** |
| See the visitor figures on the Dashboard | Traffic Overview → **View** |
| Switch counting on or off | **Edit** on **Settings** together with the **Leads & Analytics** section |

## Problems and fixes

### Why does the page say "No visits recorded in this period yet"?

Nobody visited the public website in the period, or counting is switched off in Settings. Try a longer period. Remember that your own visits are not counted while you are signed in to the admin.

### Why are my own visits not counted?

Staff signed in to the admin are left out on purpose. To test, open the website in a private window where you are not signed in.

### Why is Visitors lower than Sessions?

One visitor can come several times. Each visit is a session.

### Why did one person count as two visitors?

A visitor is a browser. Another device, another browser, a private window or cleared cookies each make a new visitor.

### Why is so much traffic "Direct"?

Direct means the visit carried no information about where it came from. Typed addresses, favourites, many phone apps and some messaging apps all arrive this way. Tagged links in your own adverts, posts and newsletters make those visits show under the right channel.

### Why do these figures differ from another statistics tool?

Each tool has its own rules for robots, for when a visit ends and for who is left out. Compare trends over time inside one tool, not the totals of two tools.

### Why does the comparison show "new"?

The period before had no visits at all, so there is nothing to work a percentage from.

### Why is the Campaigns box empty?

No visit in the period arrived through a tagged link.

### Why do the hours look shifted?

**When visitors arrive** uses the server's clock, which may differ from the time on your wall.
