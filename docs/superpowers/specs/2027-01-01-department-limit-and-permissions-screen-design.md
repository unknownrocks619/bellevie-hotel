# Department limit in Inventory, and an easier permissions screen

Approved by the user on 2027-01-01 ("yes build from your recommended picks").

## The user's words

"when inventory access is given and department is assigned to staff only the stuff from his department should be
visible purchase created by for other department should not be visibile, also update the permission area it's bigger
now difficult to navigate. keep this in permission as well, and keep in mind staff can be assigned to multiple
department. for now"

"if staff is has a one department staff can only keep it in or PO for his department. if he has multiple than need to
select department."

## Decided with the user

- A tick, **Only their own departments** (`inventory_stock.own_departments`), in the permissions. Ticked = limited.
  Not ticked = sees every department, as before. Opt-in: nobody gets it until ticked. A super admin is never limited.
- A department is an active inventory location that is not a store. A person can have several.
- Ticked with no department: they see no inventory records, and the staff page will not save until one is chosen.
- A record belongs to the department it is **for**, not to whoever typed it.
- Bought for no department (kept in the Main Store): hidden.
- One order shared by two departments: each sees only its own lines and total, and cannot change or approve it.
- Item and supplier names stay visible to everyone.
- A limited person can draft an issue from the Main Store to their department, without seeing what the store holds.
- One department: it is filled in for them. Several: they must choose, on every order and entry.
- Permissions screen: layout **A**, the list of areas down the side (mockup shown in the session).

## Calls made while building (tell the user)

- See = any part of the record is theirs. Change = all of it is theirs.
- Issue or transfer: each end is a store or their department, and at least one end is theirs. So Kitchen to Banquet
  needs both departments.
- Shared order: they may receive their own lines; they may not close it short, print it or open its bills.
- The **Reorder list** and the **Usage forecast** report are about what the Main Store holds, so a limited person
  does not get them. Stock loses its Reorder at and Status columns for the same reason.
- Hotel-wide settings (locations, categories, outlet sales, rules, exchange rates) are unchanged. The Engineering
  module has its own permissions and is unchanged.

## How

- Table `inv_location_user` (user_id, location_id). `User::departments()`.
- One class decides everything: `App\Support\DepartmentLimit`. Controllers ask it; no global model scope, because
  document numbering and stock posting must still see every record.
- Record pages are guarded in `CheckPermission` from the route's bound record, so a new route is covered by default.
- Done means the server refuses: lists, record pages by address, reports, downloads, search, badges and counts,
  History. Not only hidden buttons.
