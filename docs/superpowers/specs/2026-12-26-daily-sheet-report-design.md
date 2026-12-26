# Analytics → Daily Sheet report

Asked for: a new page under Analytics that opens with only filters (date from / to, a multi-company picker that also covers
individual guests, the Daily Sheet's statuses and whatever else the data supports) and a "Display insights" tick that adds
charts to the report list.

## Approaches

1. **One server-rendered page, filters in the address (chosen).** A generated report is a plain GET, so it can be reloaded,
   bookmarked and printed, and follows the same pattern as the other Analytics pages. The work is done by one service that
   reuses `CompanyStatements::rows()`, `Stay::figuresWithin()` and `SheetService`'s status rules.
2. Filters that fetch JSON and draw the table in the browser: quicker to re-filter, but a second place where figures and
   status words would be assembled. Not needed at this size.
3. SQL aggregates for the figures: faster on very large data, but it would copy the money rules of `Stay` into SQL. Rejected.

## Rules (the builder's calls)

- **Nothing is shown until Generate** (`?run=1`). The filters are not remembered between visits: the page must open empty.
- **Date range** (both required, at most 2 years) with a choice of what it means: *All* (default: any of the next three),
  *Stayed in the period* (in the house on at least one billed day), *Arrived in the period*, *Checked out in the period*.
  Days and billed are cut to the dates on *All* and *Stayed*.
- **Money:** Billed (room + extras) and nights are counted **inside the period**, up to today. **Paid** and **Due** are the
  stay's real balance today and are never cut, exactly as a company statement does. A guest still in the house is counted
  so far, as on the Daily Sheet (not to the planned departure).
- **Guests of:** one multi-select holding "Individual guests (no company)", "Every company" and each company. Nothing picked
  = everyone. Picks add up.
- **Statuses:** Stay (reserved, in house, checked out, cancelled; default in house and checked out), Rooms status and Payment status
  as the Daily Sheet words them today (a guest who has left shows their check-out day's status). EMPTY and BLOCK describe
  rooms, not guests, and are not offered.
- **Other filters:** balance, invoiced, extras, payment method, building, room tag, rate from / to, search (guest, room,
  facture, company).
- **Insights** (only when ticked): headline figures, billed and rooms occupied per day (per week / month for long periods),
  what was billed (room / restaurant / laundry / other), top companies, payment and rooms status split, money received in the
  period by method, by building, balance by age.
- **Permission:** its own module `analytics_sheet` ("Daily Sheet report", View). Opt-in: nobody has it until ticked; a super
  admin always does. Links to a guest, a room or a company statement only show to people who may open those.

## Added after the first look (same day)

- 100 stays a page.
- Download CSV of every filtered stay, behind its own opt-in extra `analytics_sheet.export`.
- The table's column names stay under the page header while scrolling.
- The blank choice of Invoiced and Extras reads "All".

## Not included

Print of the report.
