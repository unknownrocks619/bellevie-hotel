---
title: Settings: General
group: Settings
order: 10
icon: bi-building
summary: How the Settings page works, and the hotel's name, contact details and map.
access: settings:general
pages: admin.settings.index
---

## What it is for

**Settings** holds the hotel's own details and the rules the rest of the system follows. The **General** section is the hotel's profile: its name, tagline, description, contact details and the map. These are shown on the website, in every email and on printed proformas and invoices.

You find it in the sidebar under **System → Settings**. The page opens on the first section you are allowed to see.

This article also explains how the Settings page itself works, because every section is used the same way.

![The Settings page open on General](shot:settings-general-overview)

1. The menu of sections, grouped under **Hotel**, **Money**, **Operations** and **System**. You only see the sections that are ticked for you. On a narrow screen the menu becomes a row of buttons above the page.
2. **Hotel profile**: the name, tagline and description.
3. **Contact and address**.
4. **Map**: the Google map on the website's contact page.
5. The save bar. It stays at the bottom of the screen in every section except **Statuses**.

## How the Settings page works

- Click a section in the menu to open it. The address of the page changes with it, so you can bookmark a section or send its link to a colleague.
- You can change fields in several sections and save them all at once: **Save settings** saves every section you can open, not only the one you are looking at.
- **Statuses**, the **Sending accounts (SMTP)** list in **Email / SMTP** and the **Rate types** card in **Leads & Analytics** do not wait for the save bar. They save on their own, as described in their articles.

The other sections each have their own article:

- [Appearance](doc:settings-appearance), [Social Media](doc:settings-social)
- [Pricing](doc:settings-pricing), [Payments](doc:settings-payments), [Invoices](doc:settings-invoices)
- [Bookings](doc:settings-bookings), [Documents](doc:settings-documents), [Leads & Analytics](doc:settings-leads), [Statuses](doc:settings-statuses)
- [Email / SMTP](doc:settings-email), [Security](doc:settings-security)

::: if route:admin.settings.update "Save or discard changes in Settings"
## How to save your changes

1. Change the fields you need, in one section or in several.
2. As soon as you change something, the save bar reads **You have unsaved changes.** and its dot turns amber. A **Discard changes** button appears.
3. Click **Save settings**. The page reloads on the same section with the message **Settings saved successfully**.

To give up your changes, click **Discard changes**. The page reloads with the saved values.

If something is wrong, nothing is saved. The section with the problem gets a red dot in the menu, the page opens it, and the field shows the reason in red. Correct it and click **Save settings** again.

Nothing warns you if you leave the page with unsaved changes: they are lost.
:::

## The fields of General

### Hotel profile

| Field | What it is | Where it is used |
|---|---|---|
| **Hotel name** (needed) | The name of the hotel. | The title and footer of every website page, and the logo when the logo is text (see [Appearance](doc:settings-appearance)). The heading of emails, and their sender name when the sending account has none of its own. The line under the title of the Daily Sheet and on hand-over lists. The top of printed proformas, invoices, company statements and purchase orders. The name shown in the authenticator app for two-factor sign-in. |
| **Tagline** | One short line about the hotel. | The large heading at the top of the website's home page, and under the hotel name in the website footer. |
| **Description** | A few sentences about the hotel. | The description search engines show for a website page that has no description of its own. |

### Contact and address

| Field | What it is | Where it is used |
|---|---|---|
| **Email** (needed) | The hotel's general email address. | The website footer and contact page, the footer of emails, and the top of printed proformas and invoices. Booking enquiries and lead alerts are sent here when no other address is set for them in [Email / SMTP](doc:settings-email) and [Leads & Analytics](doc:settings-leads). |
| **Phone** | The hotel's phone number. | The website footer and contact page, the footer of emails, printed proformas and invoices. Emails sent from a lead use it when the person sending has no phone number of their own. |
| **Address** | Street and number. | The website footer and contact page. Together with **City** it is printed on proformas and invoices and in the footer of emails. |
| **City** | The city. | Next to the address in all those places. |
| **Country** | The country. | The website footer. It is also filled in as the country of a new company. |

### Map

**Google Maps embed code** is the map shown at the bottom of the website's contact page. To get the code:

1. Open Google Maps and find the hotel.
2. Click **Share**, then **Embed a map**, then **Copy HTML**.
3. Paste the whole code, starting with `<iframe`, into the box.

Leave the box empty to show no map. The size of the map is set by the website, whatever size the code asks for.

::: if route:admin.settings.update "Change the hotel's details"
## How to change the hotel's details

1. Open **System → Settings → General**.
2. Change the fields. **Hotel name** and **Email** cannot be left empty, and **Email** must be a real email address.
3. Click **Save settings**.

The new details are used straight away, on the website and in every email and document made from then on. A proforma or invoice printed again later shows the new name and address too, because they are read at the moment of printing.
:::

## Who can do it

Permissions are ticked per person under **System → Staffs**. The super admin can do everything. A section is not given to anyone until it is ticked.

| Action | Permission on the Staffs form |
|---|---|
| Open the Settings page | Settings → **View** |
| See the General section | Settings sections → **General** |
| **Save settings** and **Discard changes** | Settings → **Edit**. Only the sections ticked for the person are saved. |

## Problems and fixes

### Why does Settings say "Nothing to show yet"?

You may open Settings, but none of its sections is ticked for you. Ask an administrator to tick the sections you need under **Settings sections** on your Staffs form.

### Why is a section missing from the menu?

It is not ticked for you. Each section has its own tick under **Settings sections**. **Statuses** appears when you may see at least one of its cards.

### Why is there no save bar?

Either you do not have Settings → **Edit**, or you are in **Statuses**, which saves on its own. Without **Edit** you can still type in the fields, but nothing you type can be saved.

### Why did the page jump to another section when I saved?

A field in that section has a problem, for example an email address that is not valid. The section has a red dot in the menu and the field shows the reason. Nothing was saved in any section: correct the field and save again.

### Why does the browser point at Hotel name or Email when I save another section?

All sections are saved together, and those two fields cannot be empty. Fill them in and save again.

### Why did a colleague's change disappear after I saved?

**Save settings** saves every field of every section you can open, with the values your page showed. If a colleague saved a change after you opened the page, your save puts the older value back. Reload the page before you start changing things.

### Why does the map not show on the contact page?

The box needs the full embed code from Google Maps, starting with `<iframe`. A link to the map (starting with `https://`) does not work.
