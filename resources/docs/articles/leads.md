---
title: Leads and enquiries
group: CRM
order: 10
icon: bi-funnel
summary: Every enquiry for rooms, conferences, events or catering, from the first contact to Confirmed or Lost, and how to add and find them.
access: route:admin.leads.index
pages: admin.leads.index, admin.leads.create, admin.leads.edit
---

## What it is for

A lead is one enquiry: a person or an organization asking for rooms, a conference hall, an event or catering. The **Leads & Enquiries** screen lists them all, shows which ones need a follow-up today, and lets you add a new one. A lead moves through stages (for example **New**, **Contacted**, **Proforma Sent**, **Negotiation**) until it ends as **Confirmed** or **Lost**.

You find it in the sidebar under **CRM → Leads & Enquiries**. The red number next to the menu entry is the count of leads that need a follow-up.

Enquiries sent from the website's contact and conference forms arrive here by themselves. Enquiries by phone, email or at the desk are added by hand with **New lead**.

This article covers the list, the board and the form. The rest is in:

- [One lead](doc:lead-page): the page of a single lead, its status, activities and tabs.
- [Proformas, proposals and payments](doc:lead-money): quoting, invoicing and taking money on a lead.
- [Documents and signing](doc:documents): contracts attached to a lead.

## The screen at a glance

![The Leads and Enquiries list with its counters, tabs, filters and rows](shot:leads-list)

1. **New lead** opens the form for an enquiry you received yourself.
2. The counters. Click one to filter the list. How each is worked out is explained below.
3. The tabs: **All**, **Open**, **My leads**, **Follow-up due**, **Conferences**, **Confirmed**, **Lost** and **Spam**, each with its count.
4. The search box and the filters **Stage**, **Source**, **Priority**, **Owner** and **Stay / event dates**.
5. **List** or **Board**: two ways to see the same leads.
6. One lead. Click the row to open it. The coloured bar at the left is the priority: **Hot**, **Warm** or **Cold**.
7. The three dots open the row menu: **Open**, **Call**, **Email**, **Edit**, **Mark as spam** or **Not spam**, and **Delete**. You only see the entries you are allowed to use.

Which leads you see depends on one permission. With "See all leads" you see every lead. Without it you see only the leads assigned to you and the leads that nobody owns yet, and every count on this screen is worked out from those leads only.

## How to read the list

| Column | What it shows |
| --- | --- |
| **Lead** | The contact's name, the organization (or the source when there is none), the lead number such as **LD-2026-0001**, and who created it. |
| **Enquiry** | What they are asking for, and under it the number of rooms and nights or people and days. |
| **Dates** | Check-in and check-out, or the conference start date. |
| **Value** | The estimated value: the room, hall, meal and service lines of the lead added together, before service charge and VAT (a room whose price already includes VAT is counted with it). |
| **Stage** | The current stage and a bar showing how far the lead is along the steps. A lock with **Invoiced** means an invoice exists and the stage is locked. |
| **Next step** | The most urgent thing: **Follow-up overdue**, **Decision overdue**, the date of the next follow-up, **No follow-up set**, or for closed leads **Booked**, **Confirmed** with its date, or the reason it was lost. |
| **Owner** | The staff member who looks after the lead. |

The list is sorted by next follow-up, the earliest first. Leads without a follow-up come last. There are 25 leads on a page.

## How the counters are worked out

- **Open leads**: leads that are neither Confirmed nor Lost, and not spam. **new this week** counts all leads recorded in the last 7 days, open or closed.
- **Needs follow-up**: open leads whose follow-up time has passed, or whose **Client will confirm by** date is before today.
- **Pipeline value**: the estimated value of all open leads added together. **weighted** multiplies each lead's value by the chance of winning that is set for its stage in [Settings → Statuses](doc:settings-statuses).
- **Confirmed this month**: how many leads were confirmed this month and their value. The percentage compares that value with last month.
- **Confirmation rate this month**: of the leads closed this month, the share that ended Confirmed rather than Lost.

Spam never counts in any of these.

## How to find a lead

1. Type in the search box and press Enter. It looks in the name, the organization, the lead number, the email and the phone number.
2. Or click a tab. **Follow-up due** is the list to work through each morning.
3. Narrow it down with the filters. **Stage** lets you tick several stages, then click **Apply**. **Stay / event dates** takes a **From** and a **To** date and compares them with the check-in date or the conference start date.
4. Click **Clear all** to remove the filters.

::: if perm:leads.view_all "Filter by owner"
The **Owner** filter lists every staff member and **Unassigned**. Without "See all leads" it only offers yourself and **Unassigned**.
:::

## How to use the board

![The board view with one column per stage](shot:leads-board)

1. Click **Board** to switch from the list. Click **List** to go back. The screen remembers your choice.
2. The bar shows the value of the open pipeline by stage, and the value already **Confirmed**.
3. One column per stage, with the number of leads and their value.
4. One card per lead: name, value, dates and the next follow-up. Click a card to open the lead. Inside a column, Hot leads come first, then Warm, then Cold.

The board shows up to 500 leads. The **Spam** tab has no board.

::: if route:admin.leads.status "Move a lead by dragging its card"
1. Drag the card to another column and drop it. The stage changes at once.
2. Dropping on **Lost** asks **Why was this lead lost?** Choose a reason and click **Mark Lost**.
3. Dropping on **Confirmed** opens the same question as on the lead's page: whether to create the room booking too. See [One lead](doc:lead-page).

A closed lead that has an invoice cannot be dragged.
:::

::: if route:admin.leads.create "Add a lead"
## How to add a lead

![The New Lead form with its sections and the side panel](shot:leads-form)

1. **Contact**: who is asking.
2. **Enquiry**: what they want and how they reached the hotel.
3. **Rooms and rates**: the lines that make up the estimated value and, later, the proforma.
4. **Payment and tax**: how they will pay and whether they are tax exempt.
5. **Notes**: saved as the first entry of the lead's timeline.
6. The side panel: stage, priority, owner, follow-up and the button that saves.

Steps:

1. Click **New lead**.
2. Type the **Full name**. It is required.
3. Fill in **Phone** or **Email**. At least one of the two is required.
4. In **Organization**, type the name. If the organization is already one of the hotel's companies, pick it from the list: the lead is then linked to that company and the **Organization type** is copied from it. **Add alternate phone or address** opens two more fields.
5. Under **What are they asking for?** tick everything that applies: **Rooms**, **Conference / Meeting**, **Event / Banquet**, **Restaurant / Catering**, **Other**. At least one is required.
6. Under **How did they reach us?** click the source, for example **Phone Call** or **Walk-in**.
7. For a room enquiry, enter **Check-in** and **Check-out**. Both are required and check-out must be after check-in. **Adults** and **Children** are optional.
8. For a hall, switch on **Needs a conference or meeting hall** and fill in **People**, **Days**, **Start date**, the times, **Seating** and **Equipment and setup**.
9. In **Rooms and rates**, choose the room, the number of **Rooms**, **Nights** and the **Rate / night**. **Add room** adds another line. **Different dates for this room** gives one line its own dates.
10. Under **Hall, meals and services**, click a quick button such as **Buffet Lunch** or **Conference Hall (Full Day)** to add a line, then set **Qty**, **Days** and **Rate**. **Custom** adds an empty line.
11. Choose the **Payment mode** if you know it.
12. In the side panel, set the **Priority**, check the **Next follow-up** (it starts at tomorrow 10:00) and, if the client gave a deadline, **Client will confirm by**.
13. Click **Create lead**.

The lead gets its number, the hotel's lead inbox and the owner receive a "New enquiry" email, and the lead's page opens.

What the form fills in for you: the source starts on **Phone Call**, **Rooms** is ticked, the priority is **Warm**, you are the owner, and **First contact date & time** is now. **First contact date & time** cannot be in the future.
:::

::: if route:admin.leads.create & route:admin.companies.store "Add the organization as a company at the same time"
When the organization you typed is not yet a company, tick **Also add … as a company** under the field. Saving the lead then also creates the company, with the name, type, tax number, address and contact from the lead. See [Companies](doc:companies).
:::

::: if route:admin.leads.assign "Choose the owner"
In the side panel, **Owner** lists the staff. Pick the person who should follow this enquiry. Without this permission you can only keep a new lead for yourself or leave it unassigned.
:::

### Tax-exempt organizations

Switch on the exemption switch in **Payment and tax** only for an organization, never for a private person: the form refuses it without an **Organization**. You can add the organization's tax number and say which exemption document they will provide. A tax-exempt lead cannot be saved straight into **Confirmed**: the exemption document has to be uploaded first. See [Proformas, proposals and payments](doc:lead-money).

::: if route:admin.leads.edit "Edit a lead"
## How to edit a lead

1. In the list, open the row menu and click **Edit**. On the lead's page, click **More → Edit full form**.
2. Change what you need. The form is the same as for a new lead, without the **Notes** section.
3. Click **Save changes**.

Most changes are written to the lead's timeline as one **Updated** entry. A change of stage gets its own entry, and changes to the source, organization type, address, alternate phone and tax number are not listed. Small changes are quicker on the lead's page, where each card has its own **Edit**.

If you set **Stage** to **Confirmed** and save, you are asked whether to create the room booking, the same as on the lead's page.

Once a proforma has been issued, the room, hall and service lines are locked for staff (a super admin can still change them). See "Why can't I change the rooms and rates?" below.
:::

::: if route:admin.leads.destroy "Delete a lead"
## How to delete a lead

1. In the list, open the row menu and click **Delete**. On the lead's page, click **More → Delete lead**.
2. Confirm.

The lead disappears from the list, the board, the counters and the reports. Use it for a lead entered by mistake. For an enquiry that did not work out, mark it **Lost** instead, so that it stays in the figures with its reason.
:::

## Spam

Junk enquiries from the website forms are filed under the **Spam** tab by themselves. Spam leads are left out of the pipeline, the counters, the reports and the reminder emails.

::: if super "Mark a lead as spam (super admin)"
Open the row menu and click **Mark as spam**, or use **More → Mark as spam** on the lead's page. The entry is not offered for a lead that was confirmed, has a booking, or has a proforma, an invoice or a payment.
:::

::: if route:admin.leads.spam.restore "Bring a lead back from spam"
On the **Spam** tab, open the row menu and click **Not spam**. The lead returns to the list. If it had no follow-up, one is set for 4 hours from now so that someone looks at it.
:::

::: if route:admin.leads.spam.purge "Empty the spam tab"
On the **Spam** tab, click **Delete all spam** and confirm. Check the tab first: a real enquiry filed there by mistake is deleted with the rest.
:::

## Reminder emails

Every morning (10:00 in Kinshasa) the hotel's lead inbox and each owner receive one email listing the open leads whose follow-up is due or whose decision date has passed. An email also goes out when a new enquiry is recorded and when a lead is confirmed or lost. The lead inbox is set in [Settings → Leads](doc:settings-leads).

## Who can do it

| Action | Permission on the Staffs form |
| --- | --- |
| Open the list and a lead | Leads & Enquiries → View |
| See leads that belong to other staff | Leads & Enquiries → See all leads |
| Add a lead | Leads & Enquiries → Create |
| Edit a lead, change its stage, bring it back from spam | Leads & Enquiries → Edit |
| Choose or change the owner | Leads & Enquiries → Assign to staff |
| Delete a lead, empty the spam tab | Leads & Enquiries → Delete |
| Mark a lead as spam | Super admin only |
| Add the organization as a company from the form | Companies → Create |
| See full emails and phone numbers | Guests → See emails & phone numbers |

Without "See emails & phone numbers", emails and phone numbers are shown partly hidden and the **Call** and **Email** shortcuts are missing. Search still finds a lead by its full email or number.

## Problems and fixes

### Why can't I see a lead my colleague is talking about?

Without "See all leads" you only see your own leads and unassigned ones. Ask the colleague to check the **Owner** of the lead, or ask a manager to give you "See all leads". Also check the **Spam** tab and whether a filter is still switched on: **Clear all** removes them.

### Why does the form say "Enter at least a phone number or an email."?

A lead needs a way to reach the person. Fill in **Phone** or **Email**.

### Why does the form say "Tick at least one thing the client is asking for."?

No card is ticked under **What are they asking for?** Tick at least one.

### Why does the form ask for a check-in date?

**Rooms** is ticked, and a room enquiry needs **Check-in** and **Check-out**. If the client did not ask for rooms, untick **Rooms**.

### Why does it say "Enter the organization: only companies can be tax exempt, not individuals."?

The exemption switch is on and **Organization** is empty. Type the organization, or switch the exemption off.

### Why can't I change the rooms and rates?

A proforma was issued from these lines, so they are locked. On the lead's page, click **New requirement** to start a new version of the lines, change that one, and issue a new proforma. See [Proformas, proposals and payments](doc:lead-money).

### Why can't I change the owner?

Changing the owner needs "Assign to staff". Without it you can only take a lead that nobody owns: open it and click **Take this lead**.

### Why is the stage locked with "Invoiced"?

The lead has an invoice. While the lead is still open it can only be marked **Confirmed** or **Lost**; once it is closed the stage cannot change. Deleting the invoice unlocks it. See [Proformas, proposals and payments](doc:lead-money).

### A real enquiry ended up in Spam. What now?

Open the **Spam** tab and use **Not spam** in its row menu. If you do not see that entry, ask someone with Leads & Enquiries → Edit.
