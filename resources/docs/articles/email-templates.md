---
title: Email templates
group: System
order: 20
icon: bi-envelope-paper
summary: The subject and wording of the emails the system sends to guests, clients and signers.
access: route:admin.email-templates.index
pages: admin.email-templates.*
---

## What it is for

The system sends emails by itself or at the click of a button: a booking confirmation, a thank-you after the stay, an invoice, a link to sign a document. Each of these emails has a template: a subject and a text with placeholders that are filled in for each person. Here you change that wording.

You find it in the sidebar under **System → Email Templates**.

Only the words are set here. The logo, the colours and the footer of the emails are set under [Email design](doc:email-design).

## The list of templates

![The list of email templates](shot:email-templates-list)

1. **Email design & previews** opens [Email design](doc:email-design), where you can see how the emails look.
2. The name of the template says when the email is sent.
3. Its subject line. Words in square brackets are placeholders.
4. **Edit** opens the template.

The templates are fixed: you cannot add or delete one. They are:

| Template | Sent |
|---|---|
| **Booking Confirmation** | to the guest of a booking, as the confirmation |
| **Booking Complete (Thank You & Review)** | to the guest after the stay, with the invitation to rate it |
| **Booking No-Show (Apology)** | to the guest of a booking marked as a no-show |
| **Invoice: Send to guest**, **Invoice: Send to company**, **Invoice: Daily-sheet guest** | with an invoice |
| **Lead: Reply to enquiry**, **Lead: Follow-up on quote**, **Lead: Send proforma**, **Lead: Send invoice** | to a client from a lead |
| **Document: Signing link**, **Document: Signing code**, **Document: PDF to sign (attachment)**, **Document: Signed copy** | to the person who signs a document |

::: if route:admin.email-templates.update "Change a template"
## How to change a template

1. Click **Edit** on the template.
2. Change the **Subject** and the **Body**.
3. Click **Save Template**. **Cancel** goes back without saving.

![The template form with the list of shortcodes](shot:email-templates-edit)

1. **Subject**: the subject line of the email, required, at most 255 characters.
2. **Body**: the text of the email, required. Write only the message. The header, the footer and the styling are added from [Email design](doc:email-design). A booking confirmation also gets the card with the details of the stay added under your text by itself.
3. **Save Template** stores the wording. The next email of this kind uses it.
4. **Available Shortcodes**: the placeholders you can use, each with what it stands for.

## How to use shortcodes

A shortcode is a word in square brackets, such as [first_name]. When the email is sent, it is replaced by the real value: the guest's first name.

1. Click into the **Subject** or the **Body**, at the place where the value should go.
2. Click the shortcode in the list on the right. It is put in at your cursor.

Keep the brackets and the spelling exactly as they are. A shortcode with a typing mistake is sent as plain text.

Each shortcode only works in the kind of email it belongs to. The booking reference can be filled in for a booking email, but not for an email about a lead. The main ones:

| For | Shortcodes |
|---|---|
| Bookings | [booking_reference], [first_name], [last_name], [booking_date], [check_out_date], [total_guest], [room_name] |
| The review invitation | [review_link] (the plain address), [review_button] (a button), [review_qr] (a code to scan) |
| Leads | [contact_name], [organization], [lead_reference], [stay_dates] |
| Proformas sent from a lead | [document_number], [document_total], [valid_until] |
| Invoices | [document_number], [document_total], [balance_due]; to a company or a Daily Sheet guest also [company_name], [invoice_period], and in the Daily-sheet guest template [guest_name] (not in the list on the right: type it) |
| Signing documents | [signer_name], [signer_company], [document_title], [sign_link], [sign_button], [sign_code], [link_expiry_date] |
| Everywhere | [hotel_name], [user] (the name of the staff member who is signed in) |
:::

## Who can do it

Permissions are ticked per person under **System → Staffs**, in the **Email Templates** row. The super admin can do everything.

| Action | Permission on the Staffs form |
|---|---|
| Open the list of templates | Email Templates → **View** |
| **Edit** (open a template) and **Save Template** | Email Templates → **Edit** |

## Problems and fixes

### Why did a guest receive a word in square brackets?

The shortcode was misspelled, or it does not belong to this kind of email. Open the template, delete the word and put it in again by clicking it in **Available Shortcodes**. Use only shortcodes that fit the email: see the table above.

### Why can't I add a new template?

Each template belongs to one fixed moment at which the system sends an email. There is nothing a new template could be attached to.

### Why can't I change the logo or the colours here?

A template is the wording only. The look is set once for all emails under [Email design](doc:email-design).

### Why did clicking a shortcode put it in the wrong place?

A shortcode goes into the field you clicked last, at the cursor. Click into the **Subject** or the **Body** first.

### Why is the email not sent at all?

That is not a matter of the template. Sending is set up under [Email settings](doc:settings-email).
