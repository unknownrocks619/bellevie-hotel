---
title: Settings: Email / SMTP
group: Settings
order: 110
icon: bi-envelope
summary: Where booking enquiries go, the copy of every email, and the mailboxes the system sends from.
access: settings:email
---

## What it is for

**Email / SMTP** decides three things about the emails the system sends:

- which address receives the booking requests made on the website,
- which addresses get a copy of every email,
- which mailboxes (sending accounts) the emails are sent from.

You find it under **System → Settings → Email / SMTP**. How the Settings page and its save bar work is explained in [Settings: General](doc:settings-general).

![The Email / SMTP section before any sending account is added](shot:settings-email)

1. **Booking enquiry email**.
2. **CC every outgoing email**.
3. The shortcut to **Email design**, if you may open it. See [Email design](doc:email-design).
4. **Add account** adds a sending account.
5. The list of sending accounts. The picture shows it empty.

The two fields at the top are saved with the save bar. The sending accounts save on their own, straight away.

## What each setting changes

### Booking enquiry email

When a guest sends a booking request from the website, the request is emailed to this address. If it is empty, the request goes to the hotel's **Email** from [Settings: General](doc:settings-general).

Lead alerts also fall back to this address when **Lead alert email** in [Settings: Leads & Analytics](doc:settings-leads) is empty.

### CC every outgoing email

Every email the system sends is copied to the addresses in this field: booking confirmations, emails sent from a lead, alerts, review requests, invoices, documents for signature and so on. Use it for a mailbox that must keep a record of everything.

- Separate several addresses with commas.
- Leave it empty to turn the copy off.
- An address that is already a recipient of an email is not added a second time.
- The field can hold up to 500 characters.

When sending an email from a booking, a lead or an invoice, a super admin can change the copy list for that one email. Everyone else always sends with the list set here.

One exception: for a document sent for online signature, the email with the signing link and the email with the 6-digit code go to the signer only. They are never copied, because the two together are enough to sign. What was sent can still be read on the document's page, with the link and code hidden.

### Sending accounts (SMTP)

A sending account is one mailbox of the hotel, for example the reservations mailbox or the sales mailbox, with the details the system needs to send through it.

- The **Default** account sends the system's own emails: booking confirmations, alerts and anything sent by someone who has no account of their own.
- Each staff member can be given their own account on the Staffs form (see [Staff and permissions](doc:staff)). The emails they send then leave from that mailbox.
- A super admin can choose any active account when sending an email.
- With no account at all, emails use the mail settings of the server, and the list says **No accounts yet**.

Each account in the list shows:

| Part | What it shows |
|---|---|
| The name | The account's name, with **Default** on the default account and **Off** on an account that is switched off. Under it, how many staff use it, or **No staff yet**. |
| **Sends as** | The name and address the recipient sees as the sender. |
| **Server** | The mail server and port, the encryption and the username. |
| A green line **Copies to …** | The account saves a copy of each email in the mailbox's Sent folder, and when it last did. |
| A red line **Sent copy failed — …** | The last copy could not be saved, with the reason. |

::: if route:admin.settings.update "Change the enquiry address or the copy of every email"
## How to change the enquiry address or the copy

1. Open **System → Settings → Email / SMTP**.
2. Type the address in **Booking enquiry email**, or the addresses in **CC every outgoing email**.
3. Click **Save settings**.
:::

::: if route:admin.settings.mail-accounts.store "Add a sending account"
## How to add a sending account

You need the details of the mailbox from whoever provides the hotel's email: the server names, the ports, the username and the password.

![The Add mail account form with the Sent folder part open](shot:settings-email-account)

1. **Account name**: your own name for the account, for example **Reservations**.
2. **From email**: the address the emails are sent from.
3. **SMTP host**, with **Port** and **Encryption** beside it.
4. **Username**, with **Password** beside it.
5. **Save a copy in the mailbox's Sent folder**.
6. The fields that appear when that switch is on.
7. **Default account**.

Steps:

1. Click **Add account**.
2. Fill in the form. The fields are explained in the table below.
3. If copies of sent emails should appear in the mailbox, switch on **Save a copy in the mailbox's Sent folder** (see below).
4. Click **Save account**. The message **Mail account "…" added.** appears.
5. Click **Test** on the new account to check that it works.

The first account you add becomes the default by itself.

The fields of the form:

| Field | What to enter |
|---|---|
| **Account name** (needed) | A short name staff will recognise, up to 100 characters. |
| **From name** | The sender name the recipient sees. If empty, the default account's sender name or the hotel's name is used. |
| **From email** (needed) | The address of the mailbox. |
| **Replies go to** | Another address for replies. If empty, replies go to the from email. |
| **SMTP host** (needed) | The name of the outgoing mail server. |
| **Port** (needed) | The server's port, from 1 to 65535. |
| **Encryption** | **TLS (port 587)**, **SSL (port 465)** or **None**. Choosing TLS or SSL changes the port to match if it still had the other standard value. |
| **Username** and **Password** | The sign-in of the mailbox. |
| **Active** | Off: the account is kept but not used. |
| **Default account (system emails, staff without their own)** | Makes this the default account. The account that was the default before stops being it. |

### Saving a copy in the Sent folder

Sending an email through an account only delivers it. It does not put a copy in the mailbox, so the email would not show under Sent in webmail or on a phone. With **Save a copy in the mailbox's Sent folder** on, the system also places a copy in the mailbox's Sent folder, using the same username and password.

| Field | What to enter |
|---|---|
| **IMAP host** | The incoming mail server. Leave it empty if it is the same as the SMTP host. |
| **IMAP port** and **Encryption** | **SSL (port 993)**, **STARTTLS (port 143)** or **None (port 143)**. The port follows your choice. |
| **Sent folder** | The name of the Sent folder. Leave it empty and the system finds it by itself. |
:::

::: if route:admin.settings.mail-accounts.test "Send a test email"
## How to test a sending account

1. Click **Test** on the account.
2. In **Send the test to**, type the address that should receive the test. **Me** fills in your own address, and the address you used last time is offered too. Any address works; an outside mailbox is a good check that the email arrives and is not treated as spam.
3. Click **Send test**.

What you can get back:

- **Test email sent to … from "…".** The account works. With the Sent copy on, the message adds **A copy was saved in the "…" folder.**
- **Test email failed: …** The email could not be sent. The text after the colon is the answer of the mail server.
- **… But the copy could not be saved in the Sent folder: …** The email was sent, but the Sent copy did not work.
:::

::: if route:admin.settings.mail-accounts.update "Change a sending account"
## How to change a sending account

1. Click the pencil on the account.
2. Change the fields. Leave **Password** empty to keep the saved password; the form says **Leave blank to keep the saved password.**
3. Click **Save account**.

To make another account the default, open it, switch on **Default account** and save. To stop using an account without removing it, switch off **Active**: staff who had it send from the default account until it is switched on again.
:::

::: if route:admin.settings.mail-accounts.destroy "Remove a sending account"
## How to remove a sending account

1. Click the bin on the account.
2. Confirm the question **Remove the … account?**

Staff who used the account send from the default account from then on. If you remove the default account, the oldest remaining active account becomes the default. Emails already sent are not affected.
:::

## Who can do it

| Action | Permission on the Staffs form |
|---|---|
| See the Email / SMTP section and the list of accounts | Settings → **View** and Settings sections → **Email / SMTP** |
| Change the two fields, add, change, test and remove accounts | Settings → **Edit** as well |
| The **Email design** shortcut | The permission to open Email design |
| Give a staff member their own account | On the Staffs form |

## Problems and fixes

### Why is an address in "CC every outgoing email" refused?

The message names the address, for example **"records@hotel" is not a valid email address.** Correct it, and separate several addresses with commas.

### Why does the test fail?

The text after **Test email failed:** comes from the mail server. The usual causes:

- The **Username** or **Password** is wrong.
- The **Port** and **Encryption** do not belong together. TLS normally uses 587 and SSL 465.
- The **SMTP host** is misspelled.
- The mailbox only allows sending from its own address, and **From email** is a different one.

### Why are sent emails not in the mailbox's Sent folder?

**Save a copy in the mailbox's Sent folder** is off for that account, or the copy fails. A red line **Sent copy failed — …** under the account gives the reason; hold the mouse over it to read it in full. Check the **IMAP host**, port and encryption, type the exact name of the folder in **Sent folder**, and use **Test** again.

### Why do a colleague's emails leave from the wrong mailbox?

They have no account of their own on the Staffs form, or their account is switched off, so the default account is used.

### Why is an account greyed with "Off"?

**Active** is switched off on it. It is not used until you switch it on again.

### Why are there no Add, Test, pencil or bin buttons?

You may see the section but you do not have Settings → **Edit**.

### Why did my change to an account not wait for Save settings?

Accounts save on their own, as soon as you click **Save account**. The save bar is only for the two fields at the top. Saving, testing or removing an account reloads the page, so save any other change you made in Settings first.
