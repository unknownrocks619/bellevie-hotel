---
title: Settings: Social Media
group: Settings
order: 30
icon: bi-share
summary: The Facebook, Instagram and X links shown on the website.
access: settings:social
---

## What it is for

**Social Media** holds the links to the hotel's pages on Facebook, Instagram and Twitter/X. The website shows a small icon for each link you fill in.

You find it under **System → Settings → Social Media**. How the Settings page and its save bar work is explained in [Settings: General](doc:settings-general).

![The Social Media section](shot:settings-social)

## What each link changes

| Field | Where the icon appears |
|---|---|
| **Facebook URL** | The footer of every website page and the contact page. |
| **Instagram URL** | The same places. |
| **Twitter/X URL** | The same places. |

A link you leave empty is hidden: the website shows no icon for it. The links are not used in emails or on printed documents.

::: if route:admin.settings.update "Change the social media links"
## How to add or change a link

1. Open **System → Settings → Social Media**.
2. Paste the full address of the hotel's page, starting with **https://**, for example **https://facebook.com/yourhotel**.
3. Click **Save settings**.

## How to remove a link

1. Empty the field.
2. Click **Save settings**. The icon disappears from the website.
:::

## Who can do it

| Action | Permission on the Staffs form |
|---|---|
| See the Social Media section | Settings → **View** and Settings sections → **Social Media** |
| Change and save it | Settings → **Edit** as well |

## Problems and fixes

### Why is my link refused?

Each field needs a complete web address that starts with **https://** or **http://**. A name such as **@yourhotel** or an address without **https://** is refused, and nothing in any section is saved until it is corrected.

### Why is an icon missing on the website?

Its field is empty. Fill it in and save.
