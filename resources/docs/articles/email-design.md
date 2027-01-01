---
title: Email design
group: System
order: 30
icon: bi-palette
summary: The logo and footer line of the emails, with previews of what the system sends.
access: route:admin.email-design.index
pages: admin.email-design.*
---

## What it is for

The emails the system sends carry the hotel's logo, gold accents and the hotel's contact details in the footer. Booking emails, document emails and staff alerts have a dark blue header; replies to leads and invoice emails have a white header with the logo on a dark blue patch. Here you choose the logo and a footer line, and you can look at the emails with sample data before a guest ever sees them.

You find it in the sidebar under **System → Email Design**.

The wording of the emails is changed under [Email templates](doc:email-templates). The hotel's name, address, phone and email in the footer come from [General settings](doc:settings-general).

## The screen

![Email Design with the brand card on the left and the preview on the right](shot:email-design-page)

1. **Email logo**: the logo in the header of every email.
2. **Footer line (optional)**: one extra line in the footer of booking and document emails.
3. **Save** stores the logo and the footer line.
4. **Desktop** and **Phone** switch the preview between a wide screen and a phone.
5. The emails you can preview. Click one to see it.
6. The preview. It uses sample data, not a real guest.

Below the brand card, **What you can change where** lists which part of an email is set on which screen.

::: if route:admin.email-design.update "Change the logo and the footer line"
## How to change the logo

1. Under **Email logo**, click **Upload New** or **Media Library** and choose the logo. The buttons work as on every form: see "How to choose a picture" in [Blog](doc:blog).
2. Click **Save**. The message **Email design saved. Every email now uses it.** appears.

Choose the right file:

- Use a light version of the logo (white or gold) on a transparent background. It sits on the dark blue header.
- Use a PNG or JPG file. Do not use SVG: most email programs do not show it.

Without an email logo, the emails use the logo of the website if that is a picture. Otherwise the hotel's name is written in letters in its place.

To go back to that, tick **Remove the email logo** and click **Save**. The tick is there once a logo has been set.

## How to change the footer line

1. Type the text into **Footer line (optional)**, for example "Free airport pickup for every stay". At most 200 characters.
2. Click **Save**.

The line is shown under the contact details in booking emails and document emails. Replies to leads and invoice emails do not show it. Empty the box and save to take it away.
:::

## How to preview an email

1. Click one of the emails above the preview: **Booking confirmation**, **Thank you & review**, **No-show apology**, **Reply to an enquiry**, **Lead alert**, **Website booking enquiry**, **Problem reported**, **Document signing link**, **Document signing code**, **Document by email (PDF)** or **Signed document copy**. The line under each name says who receives it and when.
2. Click **Phone** to check how it reads on a phone, and **Desktop** to go back.

The preview shows the saved logo and footer line, and for booking and document emails the saved wording of the template. **Reply to an enquiry**, **Lead alert**, **Website booking enquiry** and **Problem reported** show a fixed sample text. Invoice emails have no preview here. Nothing is sent to anyone.

## Who can do it

Permissions are ticked per person under **System → Staffs**, in the **Email Design** row. The super admin can do everything.

| Action | Permission on the Staffs form |
|---|---|
| Open the page and look at the previews | Email Design → **View** |
| Change the logo and the footer line, **Save** | Email Design → **Edit** |

With **View** only, you see in place of the form whether a picture logo or the hotel's name is used, and the footer line.

## Problems and fixes

### Why does the logo not show in the emails?

The file is probably an SVG, which most email programs do not show. Upload the logo as PNG or JPG. Some email programs also hide all pictures until the reader allows them: that cannot be changed from here.

### Why is the logo hard to see?

A dark logo disappears on the dark blue header. Use a white or gold version with a transparent background.

### Why does the preview still show the old logo or wording?

The preview shows what is saved. Click **Save** first, and reload the page. For the wording, save the template under [Email templates](doc:email-templates).

### Why is there no form, only a summary?

You may look at the email design but not change it. Changing needs Email Design → **Edit**.

### Why is the wrong address or phone number in the footer?

The contact details are not set here. Correct them under [General settings](doc:settings-general).
