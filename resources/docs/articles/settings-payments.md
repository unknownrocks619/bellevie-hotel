---
title: Settings: Payments
group: Settings
order: 50
icon: bi-credit-card
summary: The hotel's bank accounts that staff pick when they record a payment, and the address of the Normalisée site.
access: settings:payments
---

## What it is for

**Payments** holds two things: the list of the hotel's bank accounts, which staff choose from when they record a card payment or a bank transfer, and the address of the official invoice site (Normalisée, DGI).

You find it under **System → Settings → Payments**. How the Settings page and its save bar work is explained in [Settings: General](doc:settings-general).

![The Payments section](shot:settings-payments)

1. **Add bank** adds an empty row.
2. One bank account: **Bank name**, **Account name**, **Account number** and **SWIFT**.
3. The **×** removes the row.
4. **Normalisée site address**.

## What each setting changes

### Banks

Every place where a payment is recorded uses this list: a booking, a lead, a guest on the Daily Sheet, **Quick Pay** and a company's statement. See [Payments](doc:sheet-payments).

- For a **Card** payment, staff must choose the **Bank** that processed it.
- For a **Bank transfer**, staff must choose **Received into (our account)**.
- The refund form on the Daily Sheet offers the same list.

In those lists an account is shown as its bank name and account number, for example **Demo Bank · DEMO-0001**. The account number is what lets staff tell two accounts at the same bank apart.

| Field | What to enter | Limit |
|---|---|---|
| **Bank name** (needed) | The name of the bank. | 120 characters |
| **Account name** | The name the account is held in. | 160 characters |
| **Account number** | The number of the account. | 60 characters |
| **SWIFT** | The bank's SWIFT code. | 20 characters |

You can keep up to 30 accounts.

The bank details printed on a proforma are a different setting: **Bank details (printed on proforma)** in [Settings: Leads & Analytics](doc:settings-leads).

### Normalisée site address

The address of the DGI site where the official (Normalisée) invoice is made. **Send to Normalisée** on a booking or a lead, the **Normalisée site** button on the Invoices page and the link on a company's statement all open this address in a new tab. Staff create the official invoice there and type its number back into the system. See [Invoices](doc:invoices).

::: if route:admin.settings.update "Add, change or remove a bank, or change the Normalisée address"
## How to add a bank account

1. Open **System → Settings → Payments**.
2. Click **Add bank**. An empty row appears at the bottom of the list.
3. Fill in **Bank name**, and the other three fields if you have them.
4. Click **Save settings**.

The account can be chosen in the payment forms straight away.

## How to change a bank account

1. Change the fields in its row.
2. Click **Save settings**.

Payments already recorded keep the bank name and account number they were saved with. They are not rewritten.

## How to remove a bank account

1. Click the **×** at the end of its row. The row disappears at once, but nothing is removed until you save.
2. Click **Save settings**.

The account can no longer be chosen for new payments. Payments already recorded with it keep it. If you clicked **×** by mistake, click **Discard changes** before saving.

## How to change the Normalisée site address

1. Type the full address, starting with **https://**.
2. Click **Save settings**.

If you empty the field and save, the address that was saved before is kept.
:::

## Who can do it

| Action | Permission on the Staffs form |
|---|---|
| See the Payments section | Settings → **View** and Settings sections → **Payments** |
| Add, change and remove banks, change the address | Settings → **Edit** as well |

## Problems and fixes

### Why does the payment form say "No banks set up yet"?

The list here is empty. A **Card** payment and a **Bank transfer** cannot be recorded until at least one bank account is added. Add the hotel's accounts and save.

### Why did a row I added disappear after saving?

A row without a **Bank name** is dropped when you save. So is a row that repeats the bank name and account number of another row.

### Why can I not add another bank?

The list holds at most 30 accounts. Remove one you no longer use.

### Why is a bank I removed still shown on an old payment?

A payment keeps the bank it was recorded with. Removing the account only takes it out of the lists for new payments. When that payment is corrected, its bank can still be kept.

### Why is the Normalisée address refused?

It must be a complete web address that starts with **https://** or **http://**, of at most 255 characters.
