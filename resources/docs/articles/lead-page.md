---
title: One lead
group: CRM
order: 20
icon: bi-funnel
summary: The page of a single lead: its status, owner and follow-up, logging calls and emails, confirming it, marking it lost and creating the booking.
access: route:admin.leads.show
pages: admin.leads.*
---

## What it is for

The lead's page holds everything about one enquiry: who asked, what they want, what was quoted, every call and email, and where the deal stands. You work a lead from here until it is **Confirmed** or **Lost**.

Open it from **CRM → Leads & Enquiries** by clicking a row or a card. See [Leads and enquiries](doc:leads) for the list.

## The screen at a glance

![The top of a lead's page: header buttons, facts, status strip, alert and tabs](shot:lead-page-overview)

1. **Change status** moves the lead to another stage, or closes it as Confirmed or Lost.
2. **More** holds **Edit full form**, **New proforma**, **Mark as spam** and **Delete lead**. The three round buttons before it are **Call**, **Email** and **WhatsApp**.
3. The facts: **Stay / event**, **Enquiry**, **Estimated value**, **Owner** and **Next follow-up**. On a closed lead the last one reads **Outcome**.
4. The status strip: the steps the lead has passed, the one it is on, and **Confirmed** and **Lost** at the end.
5. The alert. It tells you what needs doing: a follow-up that is due, a decision date coming up, a missing follow-up, or a missing tax-exemption document.
6. The tabs: **Overview**, **Quote and payments**, **Proposal**, **Documents**, **Activity**, and when there is something to show, **Stays and reviews** and **Website journey**.
7. **Their enquiry**: the enquiry in one sentence, with the client's first message.
8. **Pipeline**: priority, owner, follow-up, decision date, source and the dates of the lead.

Next to the name you see the status, the priority and, when the organization is one of the hotel's companies (and you may open company accounts), a tag that opens the company's account page. A dark **Invoiced** chip means the lead has an invoice and its status is locked.

**Estimated value** is the total of the latest proforma. Before a proforma exists it is the lines of the lead added together.

## The Overview tab

![The cards of the Overview tab](shot:lead-page-cards)

1. **Enquiry, payment and tax**: what they asked for, the source, the stay, the payment mode and whether they are tax exempt.
2. **Contact**: name, position, organization, phone, email and address.
3. **Log an activity**: where you write down a call, an email, a meeting or a note.
4. **Requirements and rates**: the room, hall, meal and service lines with their rates. See [Proformas, proposals and payments](doc:lead-money).
5. **Special requirements**: free text such as dietary needs or room wishes.
6. **What is next**: a checklist of four steps, **Contact the client**, **Send a proforma**, **Client confirms**, **Booking or invoice**. It ticks itself as the lead moves on.
7. **Conference / event**: people, days, dates, times, seating and equipment.

::: if route:admin.leads.quick-update "Change a card without opening the full form"
## How to change details on the page

1. Click **Edit** on the card, or click a value in it.
2. Change the fields.
3. Click **Save**. **Cancel** leaves the card as it was.

Most changes are written to the **Activity** tab as an **Updated** entry showing the old and the new value. Changes to the source, organization type, address, other phone and tax number are not listed.
:::

::: if route:admin.leads.activity "Log a call, an email, a meeting or a note"
## How to log an activity

1. In **Log an activity**, click the kind: **Note**, **Phone Call**, **Email**, **Meeting** or **WhatsApp**.
2. Write what was said and what was decided.
3. To add files, click **Attach files**. You can attach up to 10 files of up to 10 MB each: JPG, PNG, WebP, HEIC or PDF.
4. To plan the next contact, click **Tomorrow**, **3 days** or **1 week** (each sets 10:00), or pick a date and time.
5. Click **Log**.

The entry appears on the **Activity** tab. Every kind except **Note** also sets **Last contacted** to now, and moves a lead that is still **New** on to the next stage if the hotel's status rules say so.

The follow-up buttons are only there while the lead is open. Attached files are stored privately: a link to one works for 5 minutes, then you click again.
:::

::: if route:admin.leads.status "Change the status"
## How to change the status

1. Click **Change status** and choose the stage, or click a step in the status strip.
2. The page reloads with the new stage, and the change is written to the timeline.

### Mark a lead Lost

1. Click **Lost** at the end of the strip, or choose it under **Change status**.
2. Choose the reason: **Price too high**, **No availability**, **Chose a competitor**, **Event / trip cancelled**, **No response from client**, **Budget not approved** or **Other**. A reason is required. A note is optional.
3. Click **Mark lost**.

The lead is closed, its follow-up is cleared, and the lead inbox and the owner get a "Deal LOST" email.

### Mark a lead Confirmed

![The question asked when a lead with rooms is confirmed](shot:lead-page-confirm)

1. The question names the lead. For a lead with rooms it also says how many bookings will be created and for which rooms, and lets you correct **Check-in** and **Check-out** for rooms that have no dates of their own.
2. **Create … bookings & mark confirmed** creates the bookings and confirms the lead. **Confirmed without booking** only confirms it. **Cancel** changes nothing.

Steps:

1. Click **Confirmed** in the strip, or choose it under **Change status**.
2. Choose whether to create the booking too.
3. If you create the booking, the rooms are checked for availability first. If a room is not free, or something is missing, a list headed **Booking not created** explains why and ends with **The lead has not been changed.** Fix it and try again.

When the lead is confirmed it is closed, its follow-up is cleared, and the lead inbox and the owner get a "Deal CONFIRMED" email. If the lead has an email address, the contact is also added to [Guests](doc:guests).

A lead that did not ask for rooms and has no room line is confirmed with a simple yes or no. If you may not create bookings, the question tells you that none will be created.

### Reopen a closed lead

Click one of the open steps in the strip and confirm **Reopen this lead at “…”?** The lead becomes open again at that stage.
:::

::: if route:admin.leads.status & route:admin.bookings.store "Create the booking for a confirmed lead"
## How to create the booking later

On a confirmed lead with rooms and no booking yet, click **Create booking** in the header. The same availability check runs.

What the booking takes from the lead:

- One booking per room. A line for 3 rooms makes 3 bookings.
- The rate quoted on the lead, not the room's list price.
- The dates of the line, or the lead's dates when the line has none.
- Only the room lines become charges. Hall, meal and service lines and a proforma discount are written in the booking's internal notes, to be added on the invoice.

The bookings are created as confirmed (for a lead that is already invoiced: as checked out, with the invoice attached) and appear as chips under the facts. From then on, payments and the invoice are handled on the booking: see [One booking](doc:booking-page).
:::

::: if route:admin.leads.assign "Change the owner"
## How to change the owner

1. In the facts, click the name under **Owner**.
2. Under **Assign to**, click a staff member, or **Unassigned**.
:::

## How to take a lead nobody owns

When a lead has no owner and you do not have "Assign to staff", **Owner** shows **Take this lead**. Click it and the lead is yours. If a colleague was quicker you see "This lead is already assigned to …".

::: if route:admin.leads.emails.store "Email the client from the lead"
## How to send an email

1. Click the **Email** button in the header, or **Reply by email** on **Their enquiry**.
2. Check **From** and **To**. Pick a **Template** if one fits: it fills in the subject and the text.
3. Under **Attach PDF**, choose a proforma or the invoice if you want to send one.
4. Write or adjust the **Subject** and the message. The preview on the right shows the email as the client will get it.
5. When you reply to a message, **Include their message below my reply** is ticked. Untick it to leave their words out.
6. Under **Follow up**, choose **No change**, **In 2 days**, **In 4 days** or **In 1 week**.
7. Click **Send email**.

The email is saved on the **Activity** tab, where **View email** shows it again and **Follow up** starts the next one. Sending sets **Last contacted**. An email sent with a proforma attached also records itself on the **Proposal** tab.

Only a super admin can change **Cc**. Without "See emails & phone numbers" the **To** address is hidden and cannot be changed.
:::

## The other tabs

- **Quote and payments** and **Proposal**: see [Proformas, proposals and payments](doc:lead-money). A lead at the proforma stage opens on **Quote and payments**.
- **Documents**: contracts and certificates of this lead. See [Documents and signing](doc:documents).
- **Activity**: everything that happened, newest first. The first 8 entries are shown; **Show all … activities** opens the rest.
- **Stays and reviews**: the stays and reviews of this contact, when there are any.
- **Website journey**: for an enquiry sent from the website, the pages the visitor looked at before writing.

::: if history:leads "The History tab"
Next to the lead number at the top, **History** lists every change made to this lead, with who made it and when.
:::

::: if route:admin.leads.create-company & route:admin.companies.store "Turn the organization into a company"
## How to make the organization a company

When the organization of the lead is not yet one of the hotel's companies, a **Create company** button shows next to the organization on the **Contact** card. Click it. The company takes the name, type, tax number, address, contact, email and phone from the lead, and the lead is linked to it.

If two companies already answer to the name, you are told to pick the right one in the **Organization** field instead.
:::

## Who can do it

| Action | Permission on the Staffs form |
| --- | --- |
| Open a lead | Leads & Enquiries → View |
| Take an unassigned lead | Leads & Enquiries → View |
| Edit cards, log activities, change the status, send emails | Leads & Enquiries → Edit |
| Change the owner | Leads & Enquiries → Assign to staff |
| Create bookings from a lead | Leads & Enquiries → Edit and Bookings → Create |
| Create a company from a lead | Leads & Enquiries → Edit and Companies → Create |
| Delete the lead | Leads & Enquiries → Delete |
| Mark as spam | Super admin only |
| See the History tab | Leads & Enquiries → History |
| See the Documents tab | Documents → View |

## Problems and fixes

### Why does it say "Write what happened, or attach a file."?

You clicked **Log** with nothing but spaces in the text box and no file. Write a line or attach something.

### Why can't the booking be created?

The list under **Booking not created** gives the reason. The usual ones:

- "Add an email address to the lead: a booking needs one." Add the email on the **Contact** card.
- "Add the room to the lead's requirements first." The lead has no room line. Add one under **Requirements and rates**.
- A line has no room or room type chosen. Choose one on that line.
- A room "is not available" for the dates, with the booking that holds it. Choose other dates or another room.
- A line asks for the same single room several times. Choose a room type instead, or lower the number.
- "Payments were recorded on this lead." Remove them first, then create the booking and record them there.
- "This lead already has a booking." Open it from the chips under the facts.

### Why can't I confirm a tax-exempt lead?

The exemption document is missing. The alert at the top says so and offers **Upload it in Documents**. Add a document in the **Tax exemption** category with its PDF, or link the lead to a company that already has its certificate. See [Documents and signing](doc:documents) and [Companies](doc:companies).

### Why can I only choose Confirmed or Lost?

The lead has an invoice. While it is open, it can only be closed as **Confirmed** or **Lost**. Once it is closed the status is locked. Deleting the invoice unlocks it: see [Proformas, proposals and payments](doc:lead-money).

### Why is there no "Mark as spam"?

Only a super admin can mark a lead as spam. And the entry is not offered for a lead that was confirmed, has a booking, or has a proforma, an invoice or a payment.

### Why are the email and the phone number partly hidden?

You do not have "See emails & phone numbers". With Leads & Enquiries → Edit you can still send an email from the lead: it goes to the stored address.

### The follow-up alert will not go away. What do I do?

Log the contact you made and choose a new follow-up in the same step, or set a new **Next follow-up** on the **Pipeline** card. A closed lead has no follow-up.
