---
title: Settings: Leads & Analytics
group: Settings
order: 90
icon: bi-bar-chart-line
summary: Who receives lead alerts, what is printed on proformas, the rate types a proposal is offered at, and website visitor tracking.
access: settings:leads
---

## What it is for

**Leads & Analytics** holds the settings behind [Leads and enquiries](doc:leads): the address that receives lead alerts, the hotel details and standard texts of a proforma, the **Rate types** (the discounts a proposal can be offered at), and the two switches for counting website visitors.

You find it under **System → Settings → Leads & Analytics**. How the Settings page and its save bar work is explained in [Settings: General](doc:settings-general).

![The Leads & Analytics section](shot:settings-leads)

1. **Lead alert email**.
2. **Hotel PAN / VAT number**. The word after the slash is the hotel's own name for the tax.
3. **Default service charge (%)**.
4. **Bank details (printed on proforma)**.
5. **Default terms & conditions**.
6. **Website analytics**: the two tracking switches.

The **Rate types** card sits between the proforma fields and **Website analytics**. Only people with its own permission see it; it is described further down.

## What each setting changes

### Lead alert email

The address that receives the alerts about leads:

- A new enquiry has come in.
- A deal was confirmed, or lost.
- The daily follow-up reminder at 9:00 UTC (10:00 in Kinshasa), which lists the open enquiries whose follow-up is due or whose decision date has passed.

The person a lead is assigned to receives the alerts about that lead as well, and their own list of follow-ups.

If the field is empty, the alerts go to the **Booking enquiry email** from [Settings: Email / SMTP](doc:settings-email). If that is empty too, they go to the hotel's **Email** from [Settings: General](doc:settings-general).

### Hotel PAN / VAT number

The hotel's tax registration number, up to 50 characters. It is printed with the hotel's details at the top of proformas and invoices.

### Default service charge (%)

The service charge, in percent from 0 to 100, that is already filled in when you generate a proforma from a lead or an invoice from a booking. You can change it on each proforma or invoice. **0** means none.

The tax itself is not set here. Its rate and name come from [Settings: Pricing](doc:settings-pricing), and it is left out for clients who are tax exempt.

### Bank details (printed on proforma)

The text printed on proformas and invoices so the client knows where to pay, for example the bank, the account name and the account number on separate lines. Up to 2,000 characters.

This is only printed text. The bank accounts that staff choose from when they record a payment are a different list, under [Settings: Payments](doc:settings-payments).

### Default terms & conditions

The terms already filled in when you generate a proforma. You can change them on each proforma. Up to 5,000 characters.

Changing the service charge or the terms here does not change proformas that were already generated.

### Website analytics

- **Track visitor sessions and page views**: on, the website records each visit and the pages looked at. This feeds [Traffic overview](doc:traffic-overview), [Visitor sessions](doc:visitor-sessions) and the website journey shown on a lead. Off, nothing new is recorded; what was recorded before stays.
- **Skip visitors whose browser sends "Do Not Track"**: on, a visitor whose browser asks not to be tracked is not recorded.

::: if route:admin.settings.update "Change the alert address, proforma texts or analytics switches"
## How to change these settings

1. Open **System → Settings → Leads & Analytics**.
2. Change the fields or click the switches.
3. Click **Save settings**.
:::

::: if route:admin.settings.rate-types.update "Rate types"
## Rate types

A rate type is a named discount that a proposal can be offered at, for example a public rate with no discount or a corporate rate with 15% off.

![The Rate types card](shot:settings-leads-rate-types)

1. **Name** of the rate type.
2. **Discount** in percent.
3. **Suggested for**: the organization types this rate is proposed for.
4. **Delete**.
5. The line for a new rate type, with **Add rate type**.

What a rate type does (see [Proposals, proformas and payments](doc:lead-money)):

- When you generate a proforma from a lead, you can choose a rate type. Its discount is then worked out as that percentage of the proforma's lines.
- The **Proposal** tab of a lead records which rate was offered to the client.
- **Suggested for** picks the rate by itself: on a lead whose organization type is ticked there, that rate is already chosen. If two rate types list the same organization type, the one higher in this list is used. **Nobody in particular** means the rate is never chosen by itself.

A proforma or proposal that already used a rate type keeps its own copy of the name and percentage. Changing or deleting the rate type later never changes them.

This card does not use the save bar. Every change is saved as soon as you make it, and the row turns green for a moment.

### How to add a rate type

1. In the last line of the card, type the name, for example **Tour operator rate** (up to 80 characters).
2. Type the discount in percent, from 0 to 100. Decimals are allowed. Leave it empty for no discount.
3. Click **Add rate type**, or press Enter. The new rate appears at the bottom of the list.
4. To have it suggested, open its **Suggested for** list and tick the organization types.

### How to change a rate type

- **Name** or **Discount**: change the field, then click outside it or press Enter.
- **Suggested for**: click the list and tick or untick organization types. Each tick is saved at once. The button shows the first two types and how many more are ticked, for example **NGO, INGO +3**.

### How to delete a rate type

1. Click the bin at the end of its row.
2. Confirm the question **Delete the rate type "…"?**

The rate can no longer be chosen. Proformas and proposals that used it keep their copy.
:::

## Who can do it

| Action | Permission on the Staffs form |
|---|---|
| See the Leads & Analytics section | Settings → **View** and Settings sections → **Leads & Analytics** |
| Change the fields and switches | Settings → **Edit** as well |
| See, add, change and delete rate types | **Manage rate types**, together with Settings → **View** and the Leads & Analytics section. Settings → **Edit** is not needed. |

**Manage rate types** is not given to anyone until it is ticked. The super admin always has it.

## Problems and fixes

### Why is the Rate types card missing?

You do not have **Manage rate types**. Without it the card is not shown at all, although the rate types can still be chosen on a lead.

### Why is a rate type not saved?

A red message appears under the card:

- **There is already a rate type called "…".** Two rate types cannot have the same name; capital letters make no difference.
- **The discount cannot be more than 100%.**
- **The discount must be a number.**
- A name is needed, and it can be at most 80 characters.

### Why did the save bar not react when I changed a rate type?

Rate types save on their own. The save bar is only for the other fields of the page.

### Why does an old proforma still show the old discount?

A proforma keeps the name and percentage of the rate type as they were when it was generated.

### Why is the daily follow-up reminder not arriving?

- There may be nothing to remind about: the email is only sent when at least one open enquiry needs a follow-up.
- Check the address in **Lead alert email**, and the two addresses it falls back to.
- The reminder is sent by a timed job on the server at 9:00 UTC (10:00 in Kinshasa). If no reminder ever arrives, ask the person who looks after the server to check that the timed jobs are running.

### Why are alerts going to the wrong address?

**Lead alert email** is empty, so the alerts go to the **Booking enquiry email**, or to the hotel's general **Email**. Fill in the address you want.

### Why do the visitor reports show nothing new?

**Track visitor sessions and page views** is off. Switch it on and save. Visits made while it was off are not recorded afterwards.
