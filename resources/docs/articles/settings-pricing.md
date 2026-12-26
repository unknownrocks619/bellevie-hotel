---
title: Settings: Pricing
group: Settings
order: 40
icon: bi-cash-coin
summary: The currency, the tax rate and its name, the check-in and check-out times, and the automatic CONTINUE on the Daily Sheet.
access: settings:pricing
---

## What it is for

**Pricing** holds the hotel's currency, the tax that is added to prices, and the standard check-in and check-out times. One switch decides how the Daily Sheet treats guests who are still in the house after the check-out time.

You find it under **System → Settings → Pricing**. How the Settings page and its save bar work is explained in [Settings: General](doc:settings-general).

![The Pricing section](shot:settings-pricing)

1. **Currency and tax**: the currency, its symbol, the tax rate and the tax's name.
2. **Check-in time**.
3. **Check-out time**.
4. The switch **Daily Sheet: show guests who are still in after check-out time as CONTINUE**.

## What each setting changes

### Currency

The code of the hotel's currency, for example **USD**. Inventory uses it as the hotel's own currency: supplier prices in another currency are converted to it with the exchange rates set under [Inventory setup](doc:inventory-setup).

### Currency symbol

The sign written in front of amounts, for example **$**. It is used on the Daily Sheet, bookings, leads, invoices, proformas, company statements, reports, the dashboard, emails and printed documents.

Some screens show **$** whatever you type here: the website's booking pages and its restaurant and event prices, the New booking form, the Rooms list and forms, the Guests pages and the Pricing Optimizer.

Changing the symbol only changes the sign. No amount is converted.

### Tax rate (%)

The hotel's tax, in percent. It is used in these places:

- **Bookings made on the website**: for a room whose price already includes the tax, nothing is added and the total is the room price times the nights. For other rooms this percentage is added on top of the price.
- **Proformas**: it is the tax rate already filled in when you generate a proforma from a lead. You can change it on the proforma itself.
- **Invoices**: it is the tax rate offered when you generate an invoice for a booking that had no tax added at booking time.
- **Invoices for Daily Sheet stays** (guest or company): the rate set here on the day the invoice is made is used, or none for a company whose tax exemption is in order.
- **Rooms whose price already includes the tax** (the switch on the room's form, see [Rooms](doc:rooms)): this rate is used to work out how much of the price is tax, for example to take it off for a tax-exempt guest.

Changing the rate does not touch bookings, proformas or invoices that already exist. They keep the tax they were made with.

### Tax label

The name of the tax, up to 40 characters, for example **VAT** or **GST**. Leave it empty to use **VAT**. The name is used on proformas and invoices, on booking and lead pages, on the room and company forms, and in Inventory. The website's booking confirmation page shows no prices, and the invoice box on the Daily Sheet says **TVA**.

### Check-in time

The time from which guests can arrive. It is shown in the footer and on the contact page of the website, on the website's booking page and in booking emails. It changes nothing on the Daily Sheet.

### Check-out time

The time by which guests must leave. It is shown in the same places as the check-in time, and the Daily Sheet uses it:

- A guest checked out today after this time is marked as a late check-out. The message says so, for example **checked out (late check-out, after 11:00)**. Nothing extra is charged.
- It is the starting point of the automatic CONTINUE below.
- [Door cards](doc:door-cards) uses it to judge whether a key card should still be working.

### Daily Sheet: show guests who are still in after check-out time as CONTINUE

- **On**: a guest who is due out today and is still in the house after the check-out time plus the grace time shows **CONTINUE** on the [Daily Sheet](doc:daily-sheet) by itself, with the note **Was due out … · still in house**. The guest is listed under the **Auto continued** chip. Nothing about the stay is changed: the planned departure stays the same, so the guest shows **OVERDUE** the next day unless someone checks them out or changes the date.
- **Off**: such a guest keeps showing **CHECKOUT** until someone checks them out.

The grace time is shown in the text under the switch (90 minutes unless it was changed). It is set on the Door cards page, under **Set up**.

Sheets that are open on other computers pick the change up within a few seconds, so switch it on in a quiet hour.

::: if route:admin.settings.update "Change the currency, tax or stay times"
## How to change the currency, the tax or the times

1. Open **System → Settings → Pricing**.
2. Change the fields:
   - **Currency** and **Currency symbol**: type the code and the sign.
   - **Tax rate (%)**: a number from 0 upwards. Decimals are allowed, for example **16** or **7.5**.
   - **Tax label**: up to 40 characters, or empty for VAT.
   - **Check-in time** and **Check-out time**: pick the hour and minutes.
3. Click **Save settings**.

## How to switch the automatic CONTINUE on or off

1. Click the switch **Daily Sheet: show guests who are still in after check-out time as CONTINUE**.
2. Click **Save settings**.
:::

## Who can do it

| Action | Permission on the Staffs form |
|---|---|
| See the Pricing section | Settings → **View** and Settings sections → **Pricing** |
| Change and save it | Settings → **Edit** as well |
| Change the grace time | **Set up Door cards** and **See Door cards** (on the Door cards page, not here) |

## Problems and fixes

### Why did the amounts not change after I changed the currency?

The symbol is only a sign in front of the amount, and no amount already recorded is converted. The **Currency** code matters to Inventory, which converts supplier bills in other currencies into it.

### Why do old invoices still show the old tax?

A booking, proforma or invoice keeps the tax it was made with. The new rate is used for the ones you make from now on.

### Why did a guest change to CONTINUE by itself?

The switch is on, the guest was due out today, and the check-out time plus the grace time has passed. Check the guest out, or open the guest and change the planned departure. See [Daily Sheet](doc:daily-sheet).

### Why does a guest who was CONTINUE yesterday show OVERDUE today?

The automatic CONTINUE only covers the day itself. It never moves the planned departure, so the next day the date has passed.

### Why was a check-out marked as late?

It was done today after the **Check-out time** set here. Only the mark is added; no charge is made.

### Why does the website show the times in a different way?

The footer of the website writes the times with AM and PM, for example **2:00 PM** for 14:00. It is the same time.
