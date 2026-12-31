# Engineering: machines, repairs and warranties

Date: 2026-12-30. The owner asked for this to be built without a further approval round, after seeing a clickable mockup.

## Why

The hotel fixes things rather than replacing them: a motor in an A/C, a part in a PC. A part comes with a warranty. Staff need to see what was last repaired on a machine and where, notice when the same fault comes back while something is still under warranty, be warned before a warranty ends, and check some machines on a schedule.

## Goals

1. One record per machine, with its own history. A machine lives in a room (`cs_rooms`) or a named place (Reception, Roof), and keeps its history when moved.
2. Staff report problems; a guest reports to the front desk, who enters it.
3. Regular checks (a water filter every few months) appear on the work list without anyone reporting.
4. Warnings: same fault again, and warranty about to end.
5. Items bought for Engineering need their details (make, serial, warranty). They can be filled on the purchase order, at approval, or after delivery. Receiving is never blocked; a piece without details cannot be put into use.
6. Several photos on a report and on finishing a job, by drag and drop.

## Not in this build

Monthly charges (internet line), QR codes for guests, email or push notifications, a scheduled job (everything due is worked out when a page is opened), stock counts reconciling individual pieces.

## Approaches

- **Own Engineering module linked to rooms, purchases and stock (chosen).** New tables, small hooks in inventory.
- Each machine as a stock item. Rejected: inventory counts quantities, not individual pieces.
- Equipment list on the room. Rejected: routers and pumps are not in rooms, and machines move.

## Data

`eng_assets` (every physical thing, machine or part):
`id, item_id?, location_id? (inv_locations, where an unused piece is stocked), document_id? (stock entry that brought it in), parent_id? (machine a part is fitted in), room_id? (cs_rooms), place?, type, make?, model?, serial?, no_serial, supplier_id?, bought_on?, price?, currency?, warranty_months? (0 = none), warranty_starts_on?, warranty_ends_on?, check_every_months?, next_check_on?, details_done_at?, retired_at?, retired_note?, created_by?, timestamps`.

State is derived: retired, else fitted (has `parent_id`), else installed (has `room_id` or `place`), else in stock.
`warranty_ends_on` = start + months, without month overflow. In warranty while `ends_on >= today` (hotel date).

`eng_jobs`: `id, asset_id?, room_id?, place?, kind (problem|check|move), fault?, details?, noticed_by (guest|staff)?, reported_by?, reported_at, status (open|done|cancelled), done_note?, done_by_name?, done_at?, cost?, paid_by (hotel|supplier)?, part_id?, blocked_room, cancel_reason?, timestamps`.

`eng_job_photos`: `id, job_id, stage (report|finish), public_id, resource_type, format, original_name, bytes, uploaded_by, timestamps`. Private Cloudinary assets, the same way as supplier receipts. JPG, PNG, WebP, HEIC; up to 10 per upload, 10 MB each.

Inventory: `inv_items.keeps_record` (boolean, only for base unit `pcs`); `inv_purchase_order_lines.eng_make, eng_model, eng_warranty_months`; location type `engineering` (a migration adds one "Engineering" location if there is none); entry type `fitted` (prefix FIT, "Fitted in a room").

## Rules

**Pieces.** When a posted entry brings a `keeps_record` item into an engineering location from outside engineering, one `eng_assets` row is made per unit. Make, model and warranty months come from the purchase order line; supplier, date and price from the goods-received entry; the warranty starts on the receive date. This covers goods bought for Engineering (handed over automatically on receipt), direct receipt into an engineering location, issue, transfer and opening stock.

**Stock leaving.** An entry that takes such items out of engineering (return, transfer back, wastage) removes the same number of unused pieces, newest first. Reversing the entry that made pieces removes them, and is refused if any of them is installed or fitted.

**Putting a piece into use** (into a room or place, or into a machine) needs its details done and posts a `fitted` entry of 1 from its engineering location, so stock goes down. A fitting recorded by mistake can be undone ("Undo fitting", Edit): that entry is reversed and the piece is back in stock with its details (a part typed by hand is just removed from the machine), unless it has been retired, moved, reported or checked since, or has parts in it.

**Details.** Done when make, warranty months (0 allowed) and either a serial number or "no serial number" are saved. "Needs details" lists pieces that are not done, grouped by entry and item. After someone posts an issue or transfer into engineering by hand, they are taken to that list (or told how many need details, if they cannot open Engineering).

**Report a problem.** Room or place; a machine there, or "Something not listed"; kind of fault (from a list); what is wrong; guest told the front desk, or staff noticed; photos; optionally "the room cannot be sold until this is fixed". A room with a guest staying is not blocked (the report is saved and the person is told). A blocked room gets `status = blocked`, reason `Engineering: <fault>`.

**Finish a job.** What was done (required), photos, part used (none, a piece from stock, or "something else" typed with its warranty), cost, done by, paid by hotel or supplier under warranty. A room the job blocked is freed when no other open job blocks it and the reason still starts with `Engineering:`. A report can also be cancelled with a reason, with the same freeing.

**Regular checks.** A machine may be checked every 1, 3, 6 or 12 months. It is on the work list when `next_check_on <= today + 7 days`. Marking it done saves a `check` job and sets the next date from the day it was done.

**Warnings.**
- Same fault: an earlier finished job on the machine has the same fault (not "Other"): "Same problem as 12 Apr 2026". If the part fitted then is in warranty, say so and name the supplier. If the machine itself is in warranty, say that.
- Ending soon: installed or fitted things whose warranty ends within 30 days.

**Move** changes the room or place and writes a `move` job. **Retire** hides a machine from lists and keeps its history.

## Screens

Sidebar group **Engineering**: Work list, Machines, Needs details, Engineering setup. Machine page: details, warnings, parts fitted, regular check, history with photo thumbnails. A "Report a problem" button also sits in the Daily Sheet room panel. Setup holds the fault list and the two notice periods (30 and 7 days). The item form gets "Keep a warranty record for each piece"; the purchase order form and page get make, model and warranty months under such lines, editable while the order is open. Every page uses the shared admin page header and has Help.

## Permissions

New group **Engineering**, module `engineering`: View, Create (add a machine), Edit (finish, move, details, checks), Delete (retire, cancel). Extras: `report` (report a problem only, for the front desk), `see_costs` (prices and repair costs), `setup`. Nobody has any of it until ticked; a super admin always does.

## Help guide

A new Engineering article with screenshots from the demo data, updates to the inventory and staff articles, and a short note in `AGENTS.md`, in the same piece of work.
