---
title: Settings: Appearance
group: Settings
order: 20
icon: bi-palette
summary: The hotel's logo, the brand colour and whether prices show on the home page's featured rooms.
access: settings:appearance
---

## What it is for

**Appearance** decides how the hotel looks: the logo, the brand colour, and whether the featured rooms on the home page show a price.

You find it under **System → Settings → Appearance**. How the Settings page and its save bar work is explained in [Settings: General](doc:settings-general).

![The Appearance section](shot:settings-appearance)

1. **Logo type**: **Text logo** or **Image logo**.
2. **Logo image**: the picture used as the logo, with **Upload New** and **Media Library**.
3. **Primary colour**: the brand colour.
4. **Show price on featured room cards**.

## What each setting changes

### Logo type

- **Text logo**: the top of the website shows the hotel's name as text. The name comes from **Hotel name** in [Settings: General](doc:settings-general).
- **Image logo**: the top of the website shows the logo image. If no image has been chosen yet, the name is shown as text.

### Logo image

The picture of the logo. It is used in three places:

- The top of every website page, when **Logo type** is **Image logo**.
- The top of printed proformas, invoices, company statements and purchase orders. These print the logo whenever an image has been saved here, whatever the logo type is.
- Emails, but only when **Logo type** is **Image logo** and no separate email logo has been set under [Email design](doc:email-design). An email logo set there always wins.

### Primary colour

The hotel's brand colour. It colours the buttons, links and accents of the website, and the gold accents of this admin panel (for example the line beside the open page in the sidebar). The default is gold, **#C9A227**.

It does not change the colours of emails or printed documents.

The website's fonts cannot be changed here.

### Show price on featured room cards

The home page of the website has a featured rooms section.

- On: each featured room shows its price.
- Off: only the room's name and details are shown.

The prices on the Rooms pages of the website are not affected.

::: if route:admin.settings.update "Change the logo, colour or featured room prices"
## How to change the logo

1. Open **System → Settings → Appearance**.
2. Under **Logo image**, click **Upload New** to pick a picture from your computer, or **Media Library** to choose one that is already uploaded.
3. Click **Image logo** under **Logo type**, so that the website uses the picture.
4. Click **Save settings**.

To go back to the hotel's name as text, click **Text logo** and save. The picture stays saved and is still printed on proformas and invoices.

You cannot remove a saved logo here: leaving **Logo image** empty keeps the one that was saved before. To replace it, choose another picture.

## How to change the brand colour

1. Click the colour box under **Primary colour** and pick a colour. The code beside it changes as you pick. You cannot type in the code box itself.
2. Click **Save settings**.

To return to the original gold, pick the colour **#C9A227**.

## How to show or hide prices on the featured rooms

1. Click the **Show price on featured room cards** switch.
2. Click **Save settings**.
:::

## Who can do it

| Action | Permission on the Staffs form |
|---|---|
| See the Appearance section | Settings → **View** and Settings sections → **Appearance** |
| Change and save it | Settings → **Edit** as well |

## Problems and fixes

### Why does the website still show the name as text after I uploaded a logo?

**Logo type** is still **Text logo**. Click **Image logo** and save.

### Why do emails show a different logo, or no logo?

Emails use the logo set under [Email design](doc:email-design) first. Only when none is set there, and **Logo type** is **Image logo**, do they use this logo. With **Text logo** and no email logo, emails show the hotel's name in letters.

### Why is the logo still printed on invoices after I switched to Text logo?

Printed proformas and invoices use the saved logo image whatever the logo type is.

### Why can't I type a colour code?

The code box only shows the colour. Click the colour box beside it and pick the colour there; most browsers let you type a code inside that picker.
