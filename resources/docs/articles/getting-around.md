---
title: Finding your way around
group: Getting started
order: 20
icon: bi-signpost-2
summary: The sidebar and its search, the badges, the bar at the top, Back, help, remembered filters, phones, and why a page can blur or say "Permission denied".
access: any
pages: admin.section
---

## What it is for

Every page of the admin has the same frame: a dark menu on the left (the sidebar), a bar at the top, and a row with **Back** and the page's place in the admin. This article explains that frame, so you can find any page quickly.

You only ever see the pages you are allowed to open. Two people can therefore have very different menus.

## The screen at a glance

![An admin page with the sidebar, the top bar and the Back row](shot:getting-around-screen)

1. **Search menu**: type a few letters to find a page. See "How to find a page with the search".
2. **Dashboard**: the overview page, if you may see it.
3. The group you are in, open, with its pages. The page you are on is highlighted.
4. Another group, closed. The number is the total of what is waiting inside it. See "What the numbers in the menu mean".
5. The button that hides and shows the sidebar.
6. The pages of the section you are in, as links across the top. They are shown when you can open at least two of them. On a narrow screen this row slides sideways.
7. **Back**. See "Back and the path beside it".
8. The path: where this page sits. The underlined parts are links.
9. Your name and role, the **My Account** button and the **Logout** button. See [Signing in and your account](doc:signing-in).

At the very top of the sidebar, beside the hotel name, are two small buttons: **Help & docs** (the book) opens these help pages, and **View Website** (the globe) opens the public website in a new tab.

## The sidebar and its groups

The menu is split into groups, always in this order: **Rooms**, **Reservations**, **Client Sheet**, **Report and Analytics**, **CRM**, **Content**, **Inventory**, **Engineering** and **System**. A group you can open nothing in is left out.

- Click a group's name to open or close it. The browser remembers what you left open.
- The group of the page you are on is always open.
- Staff see every group open at first. A super admin, who has many more pages, sees only the current group open.
- Hold the mouse over a menu line to read a short description of the page.

## How to find a page with the search

1. Click **Search menu**, or press **/** on the keyboard. **Ctrl + K** (**Cmd + K** on a Mac) does the same.
2. Type part of the page's name, of its description or of its group. The menu shrinks to the lines that match.
3. Press the down and up arrows to move, and **Enter** to open the highlighted page.
4. Press **Esc** to empty the box and get the full menu back.

When nothing fits you read **Nothing in the menu matches.** The search only looks through the menu: it does not find guests, bookings or rooms.

## What the numbers in the menu mean

A number on a menu line says that something is waiting on that page. The same numbers, added up, are shown on the closed group. Hold the mouse over a number to read what it counts.

| Menu line | The number counts |
|---|---|
| **Guest Reviews** | Reviews awaiting approval |
| **All Bookings** | Pending bookings |
| **Invoices** | Collated invoices that are overdue |
| **Leads & Enquiries** | Leads that need follow-up |
| **Amount Changes** (super admin) | Amount changes to review |
| **Lead Report** (super admin) | Invoices that differ from their proforma |
| **Staffs** (super admin) | Blocked usernames |
| **Device approvals** (super admin) | Computers waiting for approval. This one refreshes by itself every half minute |

The **Inventory** lines have numbers of their own, explained in the Inventory articles.

## Section pages

Each group has a page of its own that lists its pages as cards. You reach it by clicking the group's name in the path beside **Back**, for example **System**.

![The System section page with one card per page](shot:getting-around-section)

1. The path. On a section page it holds the group's name only.
2. A card: the icon, the page's name and one line about what it is for. Click it to open the page.
3. A number on a card is the same as the number in the menu.

Only the pages you may open get a card.

## Back and the path beside it

**Back** does not simply undo your last click. It goes one level up:

- from a form or a record to its list;
- from a list to the section page;
- from a page inside a record (for example a booking's invoice) to that record;
- from a page with nothing above it to your start page.

Hold the mouse over **Back** to read where it leads. The path beside it shows the same levels, and each underlined part is a link.

Your browser's own back arrow still works and returns to the page you were on before.

## Getting help on a page

Most pages have a **Help** button at the top right of the row with **Back**. It opens the help article about that page in a new tab, so a form you are filling in is not lost.

::: if route:admin.engineering.report.create "Report a problem"
Beside **Help** is **Report a problem**, for something broken in the hotel. It is on every screen and opens in a window over the page, which closes when you have sent the report: see [Engineering](doc:engineering). On a narrower window it shows the tools picture only.
:::

The **Help & docs** button (the book at the top of the sidebar) opens the list of all articles. You only see the articles, parts and pictures of what you are allowed to use. A part you are not allowed to use shows as a locked line with the name of the permission it needs.

## Tabs on a record: Record and History

Pages of one record (a booking, a lead, a room and so on) show two tabs under the title when you may read that section's history: one with the record's name or number, and **History**. **History** lists every change made to that record only. See [History](doc:history).

## Filters the admin remembers for you

List pages remember, for your account, the filters and the tab you last used. When you come back through the sidebar or the top bar, the list opens as you left it. It also follows you to another computer.

- To get the full list back, click **Clear** (or empty the filters and click **Filter**).
- The search text and the page number are not remembered.
- **History**, **Door cards** and the **Daily Sheet report** never remember anything: they always open empty.

## Messages after you click

- A green message at the corner of the screen confirms that something was saved. It goes away by itself.
- A pop-up titled **Please check** lists what stopped a save, for example a required field that is empty. Close it, correct the field marked in red and save again.

## How to hide the menu

Click the button at the top left of the top bar (number 5 on the first picture). The sidebar disappears and the page uses the full width. Click it again to bring the menu back. The browser remembers your choice.

## On a phone or a small tablet

On a screen narrower than a small tablet held upright, the sidebar is hidden to begin with. Tap the same button to slide it in over the page, and tap a page to open it. The top bar's links slide sideways with your finger. Wide tables can be slid sideways too.

## Why you may not be able to copy, print or take a screenshot

To protect guests' details, the hotel can stop staff from taking information out of the admin. It is switched on or off for the whole hotel under **Settings → Security**. It never applies to super admins, and it does not apply to staff who were given the permission **Copy, print & screenshot**.

When it is on for you:

- You cannot select or copy text, right-click or drag text outside form fields. You read **Copying is turned off for your account.** Typing, pasting and copying inside the fields of a form still work.
- **Ctrl + P** does not print: you read **Printing is turned off for your account.** Pages with their own print button, such as proformas, invoices, company statements and the hand over lists, can still be printed.
- Saving the page and "select all" are switched off.
- The page blurs when a screenshot shortcut is started (the Windows key, the Print Screen key, **Alt** outside a field, **Cmd + Shift** on a Mac). You read **Hidden while a screenshot shortcut is used.** Click the page to see it again.
- The page blurs while you are in another tab or window (**Hidden while this page is in the background.**). It comes back when you return, or click it.
- The page stays blurred while the browser's developer tools are open (**Close the developer tools to see this page.**).
- If something changed the page from inside the browser, for example an extension, you read **This page was changed in the browser.** Click to reload it.

If your work needs copying or printing, ask a super admin for the **Copy, print & screenshot** permission.

## The "Permission denied" page

When you open a page or press a button you are not allowed to use, this page is shown and nothing is changed.

![The Permission denied page](shot:getting-around-denied)

1. **Required:** names exactly what is missing: a permission and its section (for example "Edit — Rooms"), or **Super Admin access** for the pages only a super admin may open.
2. **Go back** returns to the page you came from.
3. **My start page** opens your start page.

Tell a super admin what the **Required:** line says. They tick it for you under **System → Staffs**. You do not need to sign out: the change works from your next click.

On a lead that belongs to a colleague, the line reads **See all leads** and names the person the lead is assigned to. Without that permission you only open your own leads and unassigned ones.

## Who can do it

| Action | Who |
|---|---|
| Use the sidebar, the search, **Back**, section pages, **Help** and **Help & docs** | Everyone |
| See a page in the menu | Whoever has **View** on that page's row of the Staffs form |
| See the **History** tab on a record | **History** on that section's row |
| Select, copy, print and take screenshots while the protection is on | **Copy, print & screenshot** (in the **Guests** row), or a super admin |
| Switch the protection on or off for the hotel | **Edit** on **Settings** together with the **Security** section, or a super admin |

## Problems and fixes

### Why is a page missing from my menu?

You do not have **View** on it. The menu only lists what you may open, and a group with nothing in it is left out. Ask a super admin.

### Why does the search find nothing?

It only searches the menu you can see. A page you are not allowed to open is not found, and neither are guests or bookings: use the search box of the page itself for those.

### Why did the list open with filters I did not choose today?

List pages remember your last filters. Click **Clear** to see everything.

### Why did the page go blurry?

The copy and screenshot protection is on for your account and a screenshot key was pressed, you went to another window, or the developer tools are open. Click the page, come back to the tab, or close the developer tools.

### Why can't I select or copy a guest's name?

Copying is switched off for your account. You can still copy inside form fields. If you need more, ask a super admin for **Copy, print & screenshot**.

### Why does Back not take me to the page I was on before?

**Back** goes one level up (form to list, list to section), not to your previous page. Hold the mouse over it to see where it leads, or use the browser's back arrow.

### Why is there no Help button on this page?

The button is shown when an article exists for the page and you are allowed to read it. Open **Help & docs** at the top of the sidebar to look through all the articles you can read.

### Why has the menu disappeared?

It was hidden with the button at the top left, and the browser remembered it. Click the button again. On a phone the menu is always hidden until you tap that button.

### Why do I see "Permission denied" on a page I used yesterday?

A super admin changed your permissions. The **Required:** line says what is missing now.
