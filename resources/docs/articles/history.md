---
title: History
group: System
order: 50
icon: bi-clock-history
summary: The read-only record of who did what and when: how to search it, read an entry and see the changes made to one record.
access: history:*
pages: admin.history.*
---

## What it is for

History is the record of everything done in the admin: who added, changed or deleted something, when, from which address, and what the values were before and after. Use it to answer "who changed this?" and "what did it say before?".

You find it in the sidebar under **System → History**.

History is for reading only. Nothing can be edited, deleted or undone from it, by anyone. Entries are written by the admin itself at the moment something is saved.

You only see the history of the sections you were given the **History** tick for. A super admin sees all of them.

## The screen at a glance

![The History page with its filters and one entry opened](shot:history-list)

1. The filters. See "How to find an entry".
2. The action: **Created**, **Changed**, **Deleted**, **Exported**, **Login**, **Logout**, **Two-factor** or **Device access**.
3. The section the entry belongs to, for example **Bookings & Calendar**.
4. The details, opened: which record, and for each field the value **Before** and **After**.
5. When it happened (how long ago, then the date and time) and the internet address (IP) it was done from.

Each entry starts with the initials of the person, then one sentence saying who did what. The newest entry is on top, 30 entries to a page.

## How to find an entry

Fill in one or more filters and click **Filter**.

- **Search**: a word from the sentence, the name or number of a record (a booking reference, a guest, a room), or a person's name.
- **Section**: one section of the admin. The list only offers the sections whose history you may read.
- **User**: one person. **Everyone** is all of them.
- **Action**: one kind of action. **Any** is all of them.
- **From** and **To**: a first and a last day. Either can be left empty.

**Clear** empties the filters but keeps the chosen **Section**; pick **All sections** to see every section again. History does not remember your filters: it opens on the full list every time.

Typical searches:

- Who changed a booking's price: type the booking reference in **Search**.
- What one person did yesterday: pick the person under **User** and set **From** and **To** to yesterday.
- Everything deleted this month: **Action** = **Deleted**, **From** = the first of the month.

## How to read an entry

1. Read the sentence: **Demo Front Desk** changed the rate on a booking, for example.
2. Click the line under it, such as **1 field changed across 1 record**, to open the details. When an action touched several records you read **3 records affected**.
3. The details name each record and list its fields in a table: **Field**, **Before** (in red) and **After** (in green). A new record only has values after; a deleted one only has values before.
4. **View** beside a record's name opens that record in a new tab, when the record has a page of its own.

Things to know:

- Passwords and secret keys are never readable in History: they show as dots. The 6-digit sign-in codes and two-factor secrets are left out completely. An entry says that a password was changed, not what it is.
- When you are not allowed to see guests' emails and phone numbers, they are masked in History too.
- An entry keeps the name of the person as it was at that time, even if the account was removed since.

## The History of one record

Pages of one record have a **History** tab under the title, beside the tab with the record's name or number. It shows the same kind of list, limited to that record: every change made to this booking, this lead, this room and so on.

It is the quickest way when you already have the record open. The tab is shown when you have the **History** tick for that record's section.

## What is recorded

- Every save, delete, status change and import done in the admin.
- The download of the bookings list, which holds guests' contact details, as **Exported**.
- Each sign-in and sign-out, the two-factor steps, and the approval, rejection or removal of a computer for a username account.

Simply opening or reading a page is not recorded.

::: if super "Sections only a super admin can read"
A super admin also sees the sections that have no tick on the Staffs form: **Staffs**, **My Account**, **Login / Logout / Two-factor**, **Image Library** and **Other**. Sign-ins and sign-outs are found under **Action** = **Login** or **Logout**.
:::

## Who can do it

| Action | Permission on the Staffs form |
|---|---|
| See **History** in the menu and open it | **History** on at least one section |
| Read the entries of a section, and filter on it | **History** on that section's row |
| See the **History** tab on a record | **History** on that record's section |
| Read the history of Staffs, accounts and sign-ins | Super admin only |
| Change or delete an entry | Nobody |

The **History** tick stands apart from the others: someone can read a section's history without being able to open the section, and the other way round.

## Problems and fixes

### Why is History not in my menu?

You have no **History** tick on any section. If you open the page anyway you read **Permission denied**, with **Required: History permission on at least one section**. Ask a super admin.

### Why can't I find a section in the Section list?

The list only holds the sections you have the **History** tick for. Choosing another one by hand ends in **Permission denied**, naming that section.

### Why does an entry have no details to open?

Some actions have nothing to compare, for example a sign-in, a print or a download. The sentence is then the whole entry.

### Why is there no View link?

The link is only there for records that have a page of their own. If the record was deleted since, the link leads to a page that no longer exists.

### Why are emails and phone numbers shown with dots?

You do not have the permission **See emails & phone numbers**. History masks them the same way as the rest of the admin.

### Why does History open without the filters I used last time?

History never remembers filters, unlike the other lists, because its links often point at one record.

### Why is the list full of "Logged in" lines?

Sign-ins are recorded too. Set **Section** or **Action** (for example **Changed**) to leave them out.

### Why is the list empty?

You read **No history yet**. With filters set, nothing matches them: widen the dates or click **Clear**. With no filters, nothing has been recorded yet in the sections you may read; entries appear from the next change on.

### Can an entry be corrected or removed?

No. History cannot be changed from the admin. If a change was a mistake, correct the record itself: the correction becomes a new entry.
