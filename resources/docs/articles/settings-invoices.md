---
title: Settings: Invoices
group: Settings
order: 60
icon: bi-receipt
summary: How invoice numbers are written and counted, and how to carry on from the numbers of an older system.
access: settings:invoices
---

## What it is for

**Invoices** decides how the number of a new invoice is written (for example **INV-2026-0036**) and how the count runs.

There is one series for every invoice of the hotel: invoices made from a booking, from a lead, for a guest on the Daily Sheet and for a company all take the next number of the same series. The rules that never change:

- A number is never used twice in the same year.
- A deleted invoice keeps its number. The number is not given to another invoice.
- Invoices that already exist are never renumbered when you change these settings.
- Proforma numbers and Normalisée numbers are not affected.

You find it under **System → Settings → Invoices**. How the Settings page and its save bar work is explained in [Settings: General](doc:settings-general). The invoices themselves are described in [Invoices](doc:invoices).

![The Invoices section](shot:settings-invoices)

1. **Prefix**: the letters at the start of the number.
2. **Numbering**: whether the count starts again each year.
3. **Include the year in the number**.
4. **Format**: the order of prefix, year and number.
5. **Digits in the number**: how many digits the count is written with.
6. **Last number used in the old system**.
7. The preview: **Next invoice** and the first invoice of next year, worked out from what you have chosen. It changes as you change the fields, before you save.

## What each setting changes

### Prefix

The letters every invoice number starts with, for example **INV**. Up to 12 characters: letters, numbers, dots, dashes and slashes, no spaces. It must start with a letter or a number. A dash, slash, dot or underscore at the end is removed when you save.

### Numbering

- **Start again at 1 each year**: the first invoice of each year is number 1.
- **Keep counting from year to year**: the count carries on. The first invoice of a new year takes the number after the last one ever used.

The year of an invoice is the year of its invoice date.

### Include the year in the number

- On: the year is part of the number, written as you choose under **Format**.
- Off: the number is only the prefix and the count, for example **INV-0036**. The **Format** list is hidden.

With the year off and **Start again at 1 each year**, next year starts with the same numbers as this year. The preview warns you: each number is then unique within its year only.

### Format

How the parts are put together. The list shows each choice with your own prefix, this year and the number 36:

| Choice | Looks like |
|---|---|
| Prefix, full year, number | **INV-2026-0036** |
| Prefix, short year, number | **INV-26-0036** |
| Prefix, number, short year | **INV-0036/26** |
| Prefix, number, full year | **INV-0036/2026** |
| With slashes | **INV/2026/0036** |

### Digits in the number

The count is filled up with zeros to 3, 4, 5 or 6 digits: **036**, **0036**, **00036** or **000036**. A count that needs more digits is written in full.

### Last number used in the old system

Use this once, when the hotel moves from another invoicing system and wants to carry on its numbers. Enter the last number the old system used: enter **35** and the next invoice is **36**.

- If a higher number has already been used here, the count carries on from that higher number.
- With **Start again at 1 each year**, the figure only applies to the year you enter it in. Next year starts at 1 again. The text under the field says which year a saved figure belongs to.
- With **Keep counting from year to year**, it applies from then on.

Leave it empty if the hotel starts from 1.

::: if route:admin.settings.update "Change how invoices are numbered"
## How to change the way invoice numbers are written

1. Open **System → Settings → Invoices**.
2. Change **Prefix**, **Include the year in the number**, **Format** or **Digits in the number**.
3. Look at **Next invoice** in the preview to check the result.
4. Click **Save settings**.

The next invoice made is written the new way. Invoices already made keep their numbers as they are. The count itself does not change: after **INV-2026-0009**, a new prefix **FAC** gives **FAC-2026-0010**.

## How to carry on from the numbers of the old system

1. Enter the last number the old system used in **Last number used in the old system**.
2. Check **Next invoice** in the preview.
3. Click **Save settings**.

## How to change between yearly and continuous numbering

1. Choose **Start again at 1 each year** or **Keep counting from year to year** under **Numbering**.
2. Check **First invoice of …** in the preview: it shows what the first invoice of next year will be.
3. Click **Save settings**.
:::

## Who can do it

| Action | Permission on the Staffs form |
|---|---|
| See the Invoices section | Settings → **View** and Settings sections → **Invoices** |
| Change and save it | Settings → **Edit** as well |

## Problems and fixes

### Why is the prefix refused?

The message is **The prefix can use letters, numbers, dots, dashes and slashes, with no spaces.** Remove the spaces and any other signs. The prefix cannot be empty or longer than 12 characters, and it cannot start with a dash, dot or slash.

### Why did the next invoice not take the number I expected after I entered the old system's last number?

- A higher number is already used here. The count never goes back, so the next invoice takes the number after the highest one.
- With yearly numbering, the figure only counts for the year it was entered in. The text under the field says **saved for** and the year.

### Why is a number missing from the list of invoices?

An invoice with that number was deleted. A deleted invoice keeps its number, so the series has a gap. This is intended.

### Why did the old invoices not change when I changed the format?

Invoices already made are never renumbered. Only new invoices use the new prefix and format.

### Why does the preview warn that next year starts with the same numbers?

**Include the year in the number** is off and the count starts again each year, so **INV-0001** will exist once in each year. Switch the year on, or choose **Keep counting from year to year**, if every number must be different.

### Can I make the count start lower again?

Not from this page. The next number is always one more than the highest number used (in the year, or ever, depending on **Numbering**). Lowering **Last number used in the old system** does not bring used numbers back.
