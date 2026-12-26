---
title: Settings: Documents
group: Settings
order: 80
icon: bi-file-earmark-text
summary: How long a signing link works and the categories a document can be filed under.
access: settings:documents
---

## What it is for

**Documents** holds two settings for the contracts and agreements the hotel sends for signature (see [Documents and signing](doc:documents)): how many days a signing link works, and the list of categories.

You find it under **System → Settings → Documents**. How the Settings page and its save bar work is explained in [Settings: General](doc:settings-general).

![The Documents section](shot:settings-documents)

1. **Links last for**: the number of days.
2. **Add category** adds an empty line.
3. The categories. Click in one to change its wording; the **×** removes it.

## What each setting changes

### Links last for

When a document is sent for signature, the signer receives two emails: one with a link and one with a 6-digit code. The link stops working after this many days, counted from the moment it is sent. The form staff send it from says how many days the link will work.

After that, staff send the document again, which sends a new link and a new code.

The number can be from 1 to 90. It is 14 until someone changes it.

A change only counts for links sent from then on. A link that is already on its way keeps the last day it was sent with.

### Categories

Staff pick one of these categories when they add a document, on the Documents page and on a lead's Documents tab. The Documents list can be filtered by category.

- **Tax exemption** is always offered, even if it is not in this list, because leads need it for tax exemption papers.
- If you remove every category, the four standard ones are offered: **Conference contract**, **Event agreement**, **Supplier agreement** and **Other**.

::: if route:admin.settings.update "Change the link time or the categories"
## How to change how long signing links work

1. Open **System → Settings → Documents**.
2. Type the number of days in **Links last for**.
3. Click **Save settings**.

## How to add a category

1. Click **Add category**. An empty line appears at the bottom.
2. Type the name, for example **Conference contract**. It can be up to 120 characters.
3. Click **Save settings**.

## How to rename a category

1. Click in the line and change the name.
2. Click **Save settings**.

Documents already filed under the old name keep the old name. They are not moved to the new one. The old name stays in the filter of the Documents list for as long as a document uses it.

## How to remove a category

1. Click the **×** beside it. The line disappears at once, but nothing is removed until you save.
2. Click **Save settings**.

The category is no longer offered for new documents. Documents that already have it keep it.
:::

## Who can do it

| Action | Permission on the Staffs form |
|---|---|
| See the Documents section | Settings → **View** and Settings sections → **Documents** |
| Change and save it | Settings → **Edit** as well |

## Problems and fixes

### Why is the number of days refused?

The messages are **Signing links must last at least 1 day.** and **Signing links can last at most 90 days.** Enter a whole number from 1 to 90.

### Why does a link I sent last week still end on the old date?

The last day is fixed when the link is sent. Send the document again to give the signer a link with the new time.

### Why is "Tax exemption" offered although I removed it?

It is always added to the list staff choose from. It cannot be switched off.

### Why did the four standard categories come back?

The list was saved empty. With no category of your own, the standard ones are used.

### Why did a category I added disappear after saving?

An empty line is dropped when you save, and so is a name that repeats another one; capital letters make no difference. The list holds at most 30 categories.
