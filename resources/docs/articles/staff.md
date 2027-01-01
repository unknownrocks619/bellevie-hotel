---
title: Staff and permissions
group: System
order: 60
icon: bi-person-badge
summary: Who can sign in and what each person may do: add, edit, deactivate and remove accounts, every permission tick explained, limiting someone to their own departments, passwords, username accounts and their codes.
access: super
pages: admin.staff.*
---

## What it is for

The **Staffs** page holds the accounts of everyone who signs in to the admin. Here you create an account for a new colleague, decide exactly what they may see and do, set a new password, switch an account off when someone leaves, and look after the username accounts (their 6-digit code and their approved computers).

You find it in the sidebar under **System → Staffs**. Only a super admin can open it.

There are two roles:

- **Staff**: sees only the menus and actions you tick for them.
- **Super Admin**: full access to everything, including this page. Nothing needs ticking.

## The screen at a glance

![The Staffs list](shot:staff-list)

1. **Add Staff** opens the form for a new account.
2. The search box (name, email or username) and the filter **All**, **Active** or **Deactivated**. The filter applies as soon as you pick it; for a search, click the magnifying glass.
3. **Access**: how many sections the person can open, with the first few named. A super admin reads **Full access to everything**.
4. **Status**: **Active**, **Deactivated** (cannot sign in) or **Blocked** (a username account stopped after a rejected computer).
5. **Actions**: the pencil (**Edit & permissions**), the pause or play button (**Deactivate** or **Activate**) and the bin (**Remove**). Your own line, marked **You**, only has the pencil.

The other columns: **Staff member** (name, then email or username and job title), **Role** and **Last login**. A deactivated account is shown faded.

## How to add a staff member

1. Click **Add Staff**.
2. On the **Account & sign-in** tab, fill in the **Account** card (see the picture and list below).
3. Open the **Role & permissions** tab and choose the **Role**: **Staff** or **Super Admin**.
4. For **Staff**, tick the **Permissions**. See "How to set permissions".
5. Click **Create Staff Account**. The button stays at the bottom of the screen on both tabs. If something is missing on the other tab, that tab opens and points at it.

You read that the person was added. Give them the password in a safe way, by voice rather than in writing; they can change it under **My Account**. For a username account, also read out their 6-digit code, which you find on their edit page.

![The Account card of the staff form](shot:staff-account)

1. **Sign in with**: **Email** (password, plus the authenticator app when two-factor sign-in is on) or **Username** (no email needed; a 6-digit code you tell them, and each new computer needs your approval). See "Username accounts". A super admin always signs in with an email.
2. **Email (login)**: the address they sign in with. Required, and no two accounts can share one. With **Username** chosen, this field becomes **Contact email (optional)** and a **Username** field appears above it: 3 to 30 letters, numbers, dots, dashes or underscores, unique, capitals do not matter.
3. **Send emails from**: the mail account used when this person emails a lead or a guest from the admin. **Default account** is the hotel's main one.
4. **Start page after login**: the page that opens when they sign in. **Automatic** means the Dashboard, or the first section they can open. Only sections they can view are offered, so tick the permissions first.
5. **Account active (can sign in)**: switch it off to create the account without letting the person in yet.

Also on the card: **Full name** (required), **Phone**, **Job title**, and on a new account **Password** and **Confirm password**. A password needs at least 8 characters, with letters and numbers. The magic-wand button beside the field (**Generate**) makes one for you and shows it so you can pass it on.

## How to set permissions

![The Role and permissions tab](shot:staff-permissions)

1. The two tabs: **Account & sign-in** and **Role & permissions**.
2. **Role**. Choosing **Super Admin** hides the permissions: a super admin has them all.
3. The search box: type a word, such as *refund*, and only the sections and ticks that mention it are shown, with the word marked.
4. **Show only what is ticked** hides every section with nothing ticked.
5. The shortcuts: **View only, everywhere** ticks View on every section, **Everything** ticks all, **Clear** unticks all.
6. The areas, one for each group of the menu. The number beside a name, such as **3 / 5**, is how many of its sections have something ticked. Click a name to see it.
7. One section is one page of the menu. Tick what the person may do there: **View** opens the list and the records, **Create** adds new ones, **Edit** changes them, **Delete** removes them, **History** shows who changed what. **Full** ticks the whole section.
8. **more options** opens the extra ticks of that section: actions that have a permission of their own, each with a line explaining it. The number already ticked is written on it.
9. **Save Changes** is always at the bottom, with how many sections have something ticked.

Rules the form applies for you:

- A section with nothing ticked is hidden from the person's menu.
- Ticking **Create**, **Edit**, **Delete** or an extra tick also ticks **View**. Unticking **View** clears the section, except **History**. Two extra ticks stand on their own: **Report a problem** in **Engineering** and **Only their own departments** in **Inventory** do not tick **View**, and unticking **View** leaves them.
- **History** stands alone: it lets someone read who changed what in that section, with or without access to the section itself.
- Not every section has all five ticks. A read-only page only has **View**.
- **Select all in …**, at the top of an area, ticks the whole area; click it again to untick.
- **View only, everywhere**, **Everything**, **Full** and **Select all** never switch on a tick that takes something away: **Require proof of payment** and **Only their own departments** stay as you left them. **Clear** unticks those too.
- A tick described as "not given to anyone until ticked" is never switched on by itself, not even when new features arrive.
- Changes work from the person's next click. They do not need to sign out.

### General

| Row | What the ticks allow |
|---|---|
| **Dashboard** | **View**: the overview page. Each block on it also needs the permission of its own section (money needs Transactions, and so on). |

### Rooms

| Row | What the ticks allow |
|---|---|
| **Rooms** | View, Create, Edit, Delete the rooms sold on the website. |
| **Room Types** | View, Create, Edit, Delete the room types. |
| **Amenities** | View, Create, Edit, Delete the amenities. |
| **Pricing Optimizer** | **View** and **Edit**. |
| **Guest Reviews** | View, Edit and Delete guests' reviews. |

### Reservations

| Row | What the ticks allow |
|---|---|
| **Bookings & Calendar** | View, Create, Edit, Delete website bookings. |
| **Transactions** | **View**: every payment recorded in the system, in one read-only list. Also opens the Money part of the Dashboard. |
| **Invoices** | **View** every invoice and its insights; **Delete** an invoice. |

Extra ticks of **Bookings & Calendar**:

- **See booking figures**: arrivals, in-house, pending and revenue figures at the top of the bookings list.
- **Export CSV**: download the bookings list, with guests' contact details.
- **Cancel bookings**: mark a booking Cancelled. Without it, staff can still mark a no-show with a reason.
- **Change stay dates**, **Change a person's room**, **Change room price**: each change is reported to the super admin.
- **Mark stays tax exempt**: take the tax off a stay billed to a company that has its exemption certificate on file.
- **Generate invoices**, **Open / print invoices**, **Delete invoices**: issue the invoice after check-out (the booking is then locked), open it, or delete it (which unlocks the booking).
- **Record payments**, **Open payment proofs**, **Delete payments**, **Mark refunded**.
- **Edit payments**: correct a recorded payment (amount, date, method, details, proof). On an invoiced booking only a super admin can. Not given to anyone until ticked.
- **Require proof of payment**: when ticked, this person must attach a receipt, cheque or transfer slip to every payment they record on a booking. Not ticked, the proof is optional for them.

Extra tick of **Transactions**: **Export CSV**.

Extra ticks of **Invoices**: **Open / download collated and guest invoices**, **Invoice daily-sheet guests**, **Generate collated invoices**, **Send to Normalisée** (record the official number), **Amend Normalisée numbers** (change one already recorded), **Export CSV**, **Email invoices**.

### Client Sheet

| Row | What the ticks allow |
|---|---|
| **Daily Sheet** | **View** the sheet; **Create** = check a new guest into a room; **Edit** = change a stay's details; **Delete** = remove a stay. **History** also opens Room history and the Google Sheet changes shown on a guest and a room. |
| **Company Statements** | **View** what each company owes and its statement. |
| **Buildings & Rooms** | View, Create, Edit, Delete buildings, floors, rooms and room tags of the Daily Sheet. |
| **Day Close** | **View** the night audit; **Create** = close a day by hand; **Edit** = note, re-take or reopen a day; **Delete** = delete a close. |
| **Shift Close** | **View** = what is waiting and your own closes; **Create** = close your shift; **Delete** = undo the latest close. |
| **Sheet Statuses** | Only **History**: who may read the changes made to the room and payment statuses. The statuses themselves are under Settings. |
| **Excel Data** | **View** the page for the Excel workbook and the Google Sheet. **History** also opens the Google Sheet history. |

Extra ticks of **Daily Sheet**:

- **Change room status**: for a guest already on the sheet, check in, check out, undo a check-out and set a status.
- **Add and remove charges** (restaurant, laundry, other) and **Add and remove factures** (official receipt numbers).
- **Record payments**, **Delete payments**, **Require proof of payment** (as for bookings, for payments on the Daily Sheet).
- **Edit payments**: correct a recorded guest payment. Refunds are not edited. Not given to anyone until ticked.
- **Refund payments**: pay money back to a guest. Without it there is no **Refund** button in the guest panel.
- **Split payments between rooms**: share one payment between several rooms.
- **Move a guest to another room**, and **Choose which record to keep when moving onto an occupied room**: the second one lets them move onto a room held by a different guest, whose record is then deleted for good. Give it with care.
- **Download room history (CSV)**.
- **See the room counts**, **See billed, paid and due**, **See amounts on the floor map**: the counters at the top of the sheet and the amounts on the map.
- **Use the Sync icon** and **Send a guest to the Google Sheet**.
- **Change or remove a guest's company**: without it staff can only add a company to a guest who has none.
- **Edit checked-out guest details**: correct the dates, days and total of a guest who has left.
- **Print the hand-over list**.
- **See Door cards**, **Set up Door cards**, **See master cards**: the last two need the first.
- **See removed-row warnings**: the amber warning about rows removed from the Google Sheet.

Extra ticks of **Company Statements**: **Record company payments**, **Delete company payments**, **Export to CSV**, **Print statements**, and **Edit company payments** (correct a payment and how it is spread over the stays; not given to anyone until ticked).

Extra ticks of **Day Close**: **See insights and trends**, **Sign off a day**, **Change the automatic close**, **Export to CSV**.

Extra ticks of **Shift Close**: **See every shift and day totals** (without it a person sees only their own closes) and **Change the shifts**.

Extra ticks of **Excel Data**: **Load the Excel sheet**, **Remove loaded Excel data**, **Sync the Google Sheet now**, **Connect the Google Sheet**.

### Report and Analytics

| Row | What the ticks allow |
|---|---|
| **Traffic Overview** | **View** the website traffic report. |
| **Visitor Sessions** | **View** the list of visits and each visit's pages. |
| **Lead Report** | **View** the report on leads. |
| **Daily Sheet report** | **View** the report on Daily Sheet guests. Not given to anyone until ticked. Extra tick: **Download CSV**. |
| **Inventory reports** | **View** the reports on purchases, price changes, use, wastage and stock value. Extra tick: **Export reports**. |
| **Bulk upload** | **View** the page; **Create** to import a file. Importing also needs the rights to add what is in the file. |

### CRM

| Row | What the ticks allow |
|---|---|
| **Leads & Enquiries** | View, Create, Edit, Delete leads. |
| **Guests** | View, Edit, Delete guest records. |
| **Documents** | View, Create, Edit, Delete contracts and agreements sent for signature. |

Extra ticks of **Leads & Enquiries**:

- **See all leads**: without it, staff only see leads assigned to them and unassigned leads.
- **Assign to staff**: change who a lead belongs to. Anyone can still take an unassigned lead.
- **Generate proformas**, **Open / print proformas**, **Delete proformas**.
- **Generate invoices**, **Open / download invoices**, **Delete invoices**.
- **Record payments**, **Open payment proofs**, **Delete payments**, **Require proof of payment**.
- **Edit payments**: correct a payment recorded on a lead. On an invoiced lead only a super admin can. Not given to anyone until ticked.
- **Record service proposals** and **Open proposal files**: not given to anyone until ticked.

Extra ticks of **Guests**. They act on the whole admin, not only on the Guests page:

- **Copy, print & screenshot**: lifts the copy and screenshot protection for this person. See [Finding your way around](doc:getting-around).
- **See emails & phone numbers**: without it, guests' and clients' emails and phone numbers are masked everywhere, and the call and email links are hidden.

Ticking either of these also ticks **View** on **Guests**.

Extra ticks of **Documents**: **Send for signature**, **Record signed copies**, **Download signed PDFs**, **Attach to leads**, **Remove from leads**.

### Content

Each row has View, Create, Edit and Delete for one part of the public website: **Blog**, **Blog Categories**, **Pages**, **Gallery**, **Testimonials**, **FAQ**, **Events & Conferences**, **Restaurant** and **Menus**. **Conference Hall & Inquiries** has View, Edit and Delete.

### Inventory

The box at the top of **Inventory**, **Only their own departments**, is explained under "How to limit someone to their own departments" below.

| Row | What the ticks allow |
|---|---|
| **Stock on hand & entries** | **View** balances and item cards. Extra ticks: **See costs** (cost, stock value and cost % everywhere in Inventory, exports included) and **Post below zero** (post entries even when a location does not have enough stock; this one tick a super admin does not have automatically either). |
| **Stock entries** | **View** the list of entries. The **New: …** ticks choose what the **New entry** button offers; each one also needs a tick on another row, named in its line. |
| **Items** | View, Create, Edit, Delete items. Extra tick: **Edit units**. |
| **Purchase orders & suppliers** | View, Create, Edit, Delete purchase orders, goods received, returns, suppliers and the reorder list. Extra ticks: **Approve purchase orders**, **Receive goods**, **Direct purchase**, **Merge suppliers**, and four **Supplier insight** ticks (spend, delivery, price changes, recent orders). |
| **Issues & transfers** | View, Create, Edit, Delete. Extra tick: **Post issues**; without it they stay drafts for the store to post. |
| **Wastage & complimentary** | View, Create, Edit, Delete. Extra ticks: **Post wastage** (up to the approval limit) and **Approve wastage** (above it). |
| **Counts & bar sheets** | View, Create, Edit, Delete. Extra ticks: **Post counts** and **See expected quantities**; without the second, count sheets do not show what the system expects. |
| **Inventory setup** | **View** and **Edit** locations, categories, outlet sales, rules, currencies and opening stock. |

### Engineering

| Row | What the ticks allow |
|---|---|
| **Engineering** | **View** the work list, the machines, their history and photos; **Create** adds a machine; **Edit** finishes jobs, moves machines, fills in details and marks regular checks; **Delete** retires a machine or cancels a report. Extra ticks: **Report a problem** (only sends problems to Engineering, from a button at the top of every screen; for the front desk), **See costs** (what machines, parts and repairs cost) and **Engineering setup**. See [Engineering](doc:engineering). |

### System

| Row | What the ticks allow |
|---|---|
| **Page Builder (Home & Contact)** | **View** and **Edit** the home and contact pages. |
| **Email Templates** | **View** and **Edit** the texts of the emails the hotel sends. |
| **Email Design** | **View** and **Edit** the logo and footer of every email. |
| **Settings** | **View** opens the Settings page; **Edit** saves the sections they can open. Extra tick: **Manage rate types**. |
| **Settings sections** | One tick per section of Settings: **General**, **Appearance**, **Social Media**, **Pricing**, **Payments**, **Invoices**, **Bookings**, **Documents**, **Leads & Analytics**, **Email / SMTP**, **Security**. With none ticked, Settings opens on a page saying nothing is switched on for them. |
| **Statuses** | The Statuses section of Settings: **View** opens it, **Edit** is needed for any change in its cards. |
| **Lead status**, **Daily Sheet · Rooms status**, **Daily Sheet · Payment status** | One row per card of Statuses: **View** shows the card, **Create** adds a status, **Edit** renames, recolours and reorders, **Delete** removes one. |
| **Companies** | View, Create, Edit, Delete client companies. Extra tick: **Set client financial status**. |

The rows under **Settings** depend on each other: ticking a lower row ticks what it needs above it, and unticking an upper row clears what hangs under it.

**History** itself has no row. It appears in the menu of anyone who has the **History** tick on at least one row. **Staffs**, **Device approvals** and **Amount Changes** have no row either: they are for super admins only.

## How to limit someone to their own departments

Use this when, for example, the person who orders for the Kitchen should not see what the Bar bought.

![Only their own departments, at the top of Inventory](shot:staff-departments)

1. **Only their own departments**: switch it on.
2. The departments: click each one the person works for. They can have several. These are the places under **Inventory → Setup** that are not stores.
3. The line under them. With the switch on and no department chosen, the account cannot be saved.

Tick what they may do in **Inventory** as usual, then click **Save Changes**. The switch decides **whose** records they work with, not **what** they may do.

With the switch on, in Inventory this person:

- sees only the records of their departments: stock on hand, item cards, purchase orders, goods received, issues, transfers, wastage, counts, bar sheets, reports and downloads, the numbers on the menu and the Dashboard, and History. A direct link to anything else answers **Permission denied**.
- can order or enter stock only for their departments. With one department it is filled in for them; with several they must choose, line by line on a purchase order.
- on an issue or a transfer can pick the store or their own departments, and at least one end must be one of theirs. They can draft an issue from the store without seeing what the store holds.
- on an order or entry that also has another department's items, sees only their own lines and total. They can receive their own lines, but cannot change, approve, print or cancel it, and do not see its history or its bills.
- does not see what was bought for no department and stays in the store, the **Reorder** list, or the **Usage forecast**, because those reckon with the whole store.

Names of items and suppliers are the same for everyone. Hotel-wide settings and Engineering are not affected. With the switch off, they see every department. A super admin is never limited.

## How to edit an account

1. On the list, click the pencil on the person's line. The page opens on **Role & permissions**.
2. Change the **Role** or the **Permissions** there, or open **Account & sign-in** to change the account itself.
3. Click **Save Changes**. You read that the account and permissions were updated.

Switching **Sign in with** changes how the person gets in:

- From **Email** to **Username**: a new 6-digit code is made and their authenticator app is taken off the account.
- From **Username** to **Email**: the code, the approved computers and any block are removed. An email address becomes required.

On your own account you cannot change the role or switch **Account active** off.

## How to set a new password for someone

1. Open the person's edit page, then the **Account & sign-in** tab.
2. In the **Reset Password** card, type the **New password** twice, or click the magic-wand button (**Generate**).
3. Save the card. You read that the password was reset.
4. Give the person the new password in a safe way.

The old password stops working at once and the person's "remember me" sign-ins are ended: they sign in again with the new password. There is no way to see someone's current password.

## How to reset someone's two-factor sign-in

When a colleague with an email account has lost their phone and their recovery codes:

1. Open their edit page, then the **Account & sign-in** tab.
2. In the **Two-factor sign-in** card, click **Reset two-factor**.

At their next sign-in they set up the authenticator app again and receive new recovery codes. The card reads **Not set up yet** until they have done so.

## How to deactivate or reactivate an account

Deactivate when someone leaves or is away for long. The account, its history and its leads are kept.

1. On the list, click the pause button on the person's line. You read that the person has been deactivated and can no longer sign in.
2. To let them in again, click the play button on the same line.

A person who is signed in when you deactivate them is signed out at their next click.

## How to remove an account

1. On the list, click the bin on the person's line.
2. Confirm the question **Remove …? Their leads will become unassigned.**

The account is gone and cannot sign in. Their leads stay, with nobody assigned. What they did stays in [History](doc:history) under their name. If you are not sure, deactivate instead: it can be undone.

## Username accounts

A username account suits colleagues who have no email address or who share a desk computer. It is protected by three things: the password, a 6-digit code only you can see, and your approval of each computer.

The **Account & sign-in** tab of such an account has an extra card:

![The Sign-in code and devices card](shot:staff-username)

1. The 6-digit code, hidden, with the date it was set.
2. **Show code** shows it for you to read out. Each time someone looks, it is written in History.
3. **Make a new code**: the old code stops working at once. The approved computers stay approved.
4. **Revoke all** takes every computer off the account.
5. One computer: its name, browser, address and when it was last seen. A computer still waiting for approval is marked **Waiting**; an approved one has a red cross to revoke it alone.

How to work with it:

- **Give the code**: click **Show code** and read it out. Do not send it in writing. The person types it at every sign-in.
- **Approve a new computer**: do this on [Device approvals](doc:device-approvals). Here you only see the result.
- **Revoke a computer** (lost, sold, or a colleague's private phone): click its red cross. If the person is signed in on it, they are sent back to the code page, and the computer must be approved again.
- **Unblock**: when you rejected a computer, the account is blocked and a red notice on this card gives the reason. Click **Unblock** followed by the username. Change the password and make a new code first if you suspect someone else knows them.

A username account never uses the authenticator app, and the **Reset Password** card works the same as for the others.

## Who can do it

| Action | Who |
|---|---|
| Open **Staffs**, add, edit, deactivate and remove accounts | Super admin only |
| Set permissions, limit someone to their own departments, reset a password, reset two-factor sign-in | Super admin only |
| See or renew a 6-digit code, revoke a computer, unblock an account | Super admin only |
| Change your own name, email and password | Everyone, under **My Account** |

## Problems and fixes

### Why can't I delete or deactivate my own account?

You read **You cannot delete your own account.** or **You cannot remove your own super admin access or deactivate yourself.** This stops a super admin from locking themselves out. Another super admin has to do it.

### Why does it say "There must always be at least one active super admin." or "You cannot delete the last active super admin."?

You tried to remove, deactivate or change the role of the last super admin who can still sign in. Make another account a super admin first. Removing a **deactivated** super admin is also refused while only one super admin is active: change its role to **Staff**, save, then remove it.

### Why is the Username option greyed out?

The role is **Super Admin**. Super admins sign in with an email address.

### Why is a page greyed out in the Start page list?

The list only offers sections the person can view. Tick **View** on that row first. If you later untick it, the start page goes back to **Automatic**.

### Why does a colleague not see a page I ticked?

Check that **View** is ticked on the row, that you clicked **Save Changes**, and that you edited the right person. For Settings, also tick the section under **Settings sections**. The change works at their next click.

### Why does a colleague see a section but no button to add or change?

They have **View** only. Tick **Create**, **Edit** or the extra tick that names the action. When they try an action they lack, the **Permission denied** page names the tick that is missing.

### Why does it say "Choose at least one department for "Only their own departments"."?

**Only their own departments** is switched on and no department is chosen. Choose one, or switch it off.

### Why does a colleague see no stock or orders in Inventory?

If **Only their own departments** is on, check that the right departments are chosen: a department with nothing in it yet shows nothing. A department switched off in Inventory setup reads **(off)** here.

### Why can a colleague not copy text or print?

The copy and screenshot protection is on for staff. Tick **Copy, print & screenshot** in the **Guests** row for those who need it.

### Why does a colleague see dots in place of emails and phone numbers?

They do not have **See emails & phone numbers** in the **Guests** row.

### Why does it say the email or username has already been taken?

Another account, possibly a deactivated one, uses it. Find it with the filter **All** and the search box.

### Why does the password get refused?

It needs at least 8 characters with both letters and numbers, and the two fields must match.

### Why is an account shown as Blocked?

It is a username account, and a computer asking to sign in as that person was rejected. Open the account and unblock it on the **Sign-in code and devices** card.

### A colleague says their code is refused. What now?

Read the code out again from **Show code**. After 5 wrong tries they are signed out and have to sign in again; after 10 wrong tries within 15 minutes the account must wait out the rest of that time. **Make a new code** ends that wait: give them the new code.

### Why does the list say "No permissions"?

The account has the role **Staff** and nothing ticked. That person can sign in but only reaches **My Account**, not the Dashboard, whatever the list says. Open the account and tick what they need.
