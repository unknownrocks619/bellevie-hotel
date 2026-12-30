# Restaurant report: paused on 30 December 2026

**Where it stands:** paused by the owner before the design. Nothing is built. This branch holds documents only, no
application code, and nothing here is an approved design.

**This repository is public**, so the hotel's figures, supplier names and room data are left out, and the mockup uses
made-up numbers. The full mockup and notes, with the real figures, are on the owner's PC in
`Documents\claude\restaurant-report`. The client's demo page is on that PC's Desktop (`belle-vie-books-demo.html`).

## The request
The client made a demo page showing how they want to see their restaurant and bar reports: a monthly profit and loss.
The owner wants the Bellevie admin to be able to show this.

## Done
- Read the demo and listed every section as already shown, recorded but not shown this way, or not recorded (table below).
- A clickable mockup of the agreed first version inside the admin layout:
  [`../mockups/restaurant-report-mockup.html`](../mockups/restaurant-report-mockup.html) (download it and open it in a browser).
- Decided by the owner:
  - Restaurant and bar only for now; expand later.
  - The first version shows only what the system records today. No new entry screens. Missing lines read "Not recorded yet".
  - A new page under Report and Analytics.
  - Any month or range of months, with a department filter that lists Inventory's departments.

## Pending, in order
1. **Decide:** do the restaurant charges loaded from the Excel sheet count in that month's sales?
   Recommended: no, show them on their own line, outside the total. They are each guest's running total at the time the
   workbook was loaded, all dated the load day (`SheetSeeder`). The Daily Sheet report and Day Close do count them, so
   the two would differ.
2. **Check:** the lead invoices with food lines dated 8 December 2026 are real, not test records.
3. Write the design doc and get the owner's approval.
4. Plan, then build. New permission is opt-in; the new screen needs its help article; tests run on `bellevie_claude_test`.

## Proposed for the design (not yet approved)
- A new page, not an extension of the Daily Sheet report or Inventory reports: neither holds all three sources.
- Departments are Inventory's active kitchen, bar, banquet and minibar ones. Housekeeping is left out, both the
  department and its item group. A purchase with no department shows under All departments only.
- No profit and no "% of sales" while sales and costs are incomplete.
- Bar closing sheet takings, when used, on their own line and not added to sales (room charges may already hold them).
- Conference food counted by invoice date.
- Print and CSV.

## Where the first version gets its figures
- Restaurant charged to rooms: `cs_charges`, kind `resto`.
- Conference food: food lines on lead invoices, by invoice date.
- Purchases and stock per department: Inventory. `app/Services/Inventory/DepartmentReport` already totals ordered,
  received, issued, used and on hand for each department.
- Sales cannot be split by department: a room charge only says restaurant, not kitchen or bar.

## The demo against the system

| Demo section / figure | State | Screen, or what staff would have to enter |
|---|---|---|
| Food sales | Recorded (part) | Restaurant charges on the Daily Sheet; food lines on lead invoices. Missing: walk-in cash and card. |
| Bar sales | Missing | The Restaurant charge does not split bar. The bar closing sheet gives expected takings if it is used. |
| Breakfast sales and guests | Missing | Guests served per day, in-house and outside, and the two rates. |
| Sales by payment type | Missing | Transactions lists methods for room, booking and lead payments only. |
| Room postings by room | Recorded | Daily Sheet and Daily Sheet report; not totalled by room. |
| Take-away partners and settlements | Missing | Partner on each sale; settlements received. |
| Purchases entry | Shown | Inventory → Stock Entries. No cash / on-account mark. |
| Food and bar purchases; other purchases | Shown | Inventory reports → Purchase history, Consumption & cost %. |
| Items purchased | Shown | Inventory reports → Items purchased. |
| Vendor invoices list | Shown | Inventory → Stock Entries. |
| Vendors: invoiced | Recorded | Supplier page, Spend card, one supplier at a time. |
| Vendors: paid, still owed, payments | Missing | Payments to suppliers and an opening balance per supplier. |
| Stock count, stock value | Shown | Inventory → Stock Counts; Inventory reports → Stock valuation. |
| Stock change; cost of food and drink | Recorded | Inventory reports → Consumption & cost %. |
| Salaries | Missing | Per person per month. |
| Expenses and tax; kitchen works | Missing | Date, type, amount, details. |
| Assets | Missing | Name, category, quantity, value, date, location, condition. |
| Day by day | Recorded (part) | Room charges per day, purchases by date. |
| Total sales and profit | Missing | Follow from the above. |

## Where the demo calculates differently from the system
1. Cost of food and drink: the demo takes purchases plus the change between two stock counts at typed values. The system
   uses opening + purchases − closing from the stock ledger at average cost.
2. Exchange rate: the demo uses its own rate, editable per record. The system uses the central bank rate of the bill date.
3. Still owed: the demo looks at one month only, so older unpaid bills drop off.
4. Credit notes: the demo's form cannot enter one. The system has purchase returns.
5. The same supplier bill entered twice: the demo refuses it; the system does not check.
6. Breakfast is counted as restaurant sales. If it is in the room price, a hotel-wide total would count that money twice.

## Later, when entry screens are wanted
Walk-in sales and payment type · breakfast per day · salaries · expenses and kitchen works · supplier payments with a
running balance · assets · take-away partners · the exchange rate actually paid on a bill · a cash / on-account mark on
purchases.
