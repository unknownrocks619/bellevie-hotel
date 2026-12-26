# Shift close (Day / Night) and a compact admin menu

Approved 2026-12-25: a payment belongs to the shift whose handover picks it up.

## Intent
A supervisor separates what the day staff and the night staff collected. The admin menu is too long to scan.

## Approaches to "which shift does money belong to"
- **Handover (chosen):** "Close my shift" takes every payment and refund not taken by an earlier shift close. Each lands in exactly one; late closing and back-dating lose nothing.
- Fixed hours: automatic, but a late handover splits wrongly.
- Shift set on the staff account: breaks as soon as someone covers.

## Shift close
- Daily Sheet money only, typed into the app (not what the Google Sheet brought in, not booking or lead payments).
- Shifts: `Day, Night` (setting `sheet_shifts`, editable). A night belongs to the date it started on. One close per date and shift.
- Nothing recorded before this feature was installed (`sheet_shift_since`) is ever swept up.
- Snapshot, frozen: payments and refunds, totals by method and by person, charges added, check-ins entered, check-outs, rooms in use with rate and balance.
- A later removal or change of a counted payment is shown as a difference; the snapshot never changes.
- Only the newest close can be undone (its money goes back to "open").
- Supervisor: per date, each shift and the total; the whole-day close shows them too. The whole-day close itself is unchanged.
- Permissions, module `sheet_shifts`, all opt-in: View (open amount + own closes), Create (close), Delete (undo), extras `all` (every shift and day totals), `setup` (edit shifts).
- Weakness accepted: money the incoming person records before the outgoing one closes goes to the outgoing shift.

## Menu
- One list (`App\Support\AdminNav::menu`) built from the header bar's lists, so they cannot drift.
- Collapsible groups: the current one open, opened ones remembered; a closed group shows its badge count.
- Search box ("/" focuses, Enter opens, Esc clears) over only the links the user may open.
- Compact rows; account and logout pinned at the bottom.
