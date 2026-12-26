---
title: Documents and signing
group: CRM
order: 50
icon: bi-file-earmark-text
summary: Contracts and agreements as PDFs: uploading them, sending them for an online signature, recording paper signatures, and what the signer sees.
access: route:admin.documents.index
pages: admin.documents.*
---

## What it is for

**Documents** keeps the hotel's contracts, agreements and certificates as PDF files and gets them signed. A document can be:

- signed **online**: the client receives a link and a 6-digit code, and signs on their phone or computer,
- signed **on paper**: you email or print the PDF, and upload the signed copy when it comes back,
- simply **filed**: a paper that needs no signature, such as a tax exemption certificate, is marked as completed.

Once a document is signed it is locked: nobody can change it.

You find it in the sidebar under **CRM → Documents**. Documents of one lead are also on the **Documents** tab of the lead's page.

## The screen at a glance

![The Documents list with its filters](shot:documents-list)

1. **New document** starts a new one.
2. The filters: search by title, **category**, **status**, originals or copies, the lead, and (for super admins) who created it.
3. The title opens the document. A **Copy** label marks a document that was copied onto a lead from an original.
4. The status.
5. The lead the document belongs to, when there is one.

There are 25 documents on a page, newest first.

| Status | Meaning |
| --- | --- |
| **Draft** | Not sent yet, or sent and then called back. |
| **Awaiting signature** | Sent by link or by email; nothing has come back yet. |
| **Link expired** | A signing link was sent and ran out before the client signed. |
| **Signed** | Signed online or on paper. Locked. |
| **Completed** | Filed without a signature. |
| **Cancelled** | Withdrawn by the hotel. Any link sent for it has stopped working. |

## A document's page

![A document's page: actions, the PDF, signature boxes and the Get it signed card](shot:documents-page)

1. The actions for the whole document: **Mark as completed**, **Cancel document** (or **Reopen**) and **Delete**.
2. The **PDF** card: the current version, and the upload field for a new one.
3. **Signature boxes**: the pages of the PDF, where you mark the places to sign.
4. **Get it signed**: the three ways to get a signature.

Further down, **Sent** lists every time the document was sent, **Details** holds the signer's name, email, company and title, and **Timeline** shows everything that happened to the document. Under the title you see the category, the lead, and the company when the document is filed against one.

::: if route:admin.documents.create "Add a document"
## How to add a document

1. Click **New document**.
2. Type a **Title**, for example "Conference hall hire contract – March". It is required, up to 150 characters.
3. Add a **Short description** if it helps to recognise the document in the list.
4. Choose the **Category**. It is required. The categories come from [Settings → Documents](doc:settings-documents); **Tax exemption** is always offered.
5. To tie the document to a lead, search for it under **Lead** by number, name or organization. The signer's name, company and email are then filled in from the lead. You can only choose leads you are allowed to see.
6. Click **Add document**.

The document's page opens. Next you upload the PDF.

On a lead's page you can do the same from the **Documents** tab with **New document**: the lead is already chosen.
:::

::: if route:admin.documents.versions.store "Upload the PDF and mark where to sign"
## How to upload the PDF

1. On the **PDF** card, choose the file. It must be a PDF of up to 20 MB.
2. Click **Upload PDF**.

To replace the file later, choose the new one and click **Upload new version**. The new version takes over: a signing link that was already sent stops working, the document goes back to **Draft**, and it has to be sent again. The signature boxes are copied from the previous version; check that they still sit in the right place.

## How to mark where the signature goes

1. On **Signature boxes**, click **Add box**.
2. Click on the page where the signature belongs.
3. Drag the box to move it. Drag its corner to resize it. Leave room: the signer's name, title, company and the date are printed inside the box, under the signature.
4. Add a box in every place that needs a signature. A document can have up to 20.
5. Click **Save boxes**.

A signing link can only be sent when at least one box is saved. Emailing the PDF to be signed on paper needs no box.
:::

::: if route:admin.documents.update "Edit the details and the signer"
## How to edit the details

1. On the **Details** card, click **Edit**.
2. Change the **Title**, **Short description**, **Category** or **Lead** (the lead cannot be changed on a copy, or on an original that has copies), and under **Signer** the **Name**, **Email**, **Company** and **Title / position**.
3. Click **Save**.

The signer's details fill in the email and the signing page. The signer can still correct them when signing.
:::

::: if route:admin.documents.send "Send a document for signature"
## How to send a signing link

![The Send signing link window with the email preview](shot:documents-send)

1. **To**: the signer's email address.
2. **Message**: the text of the email. Keep **[sign_button]** in it: that is where the **Review and sign** button goes.
3. **1 · Link email** and **2 · Code email** switch the preview between the two emails.
4. **Send link and code** sends both.

Steps:

1. On **Get it signed**, click **Send signing link**. The button is grey until a signature box is saved.
2. Check **To**, the **Subject** and the **Message**.
3. Click **Send link and code**.

Two emails go out: the first with the link, the second with a 6-digit code. The link works for the number of days set in [Settings → Documents](doc:settings-documents), 14 unless the hotel changed it. The document becomes **Awaiting signature**.

Sending again replaces the earlier link and code: only the newest ones work.

The link and the code go to the signer only: the addresses under **CC every outgoing email** in [Settings → Email](doc:settings-email) do not receive these two emails. The hotel's own copies never show the code: it is hidden in the preview, in the copy kept on the document's page and in the mailbox's sent folder, and only a super admin can reveal it there.

On the **Sent** card you can follow the link: **Not opened yet** or **Opened** with the time, **Code not entered** or **Code entered**, and a count of wrong codes.

## How to email the PDF for a paper signature

1. On **Get it signed**, click **Email the PDF**.
2. Check **To**, the **Subject** and the **Message**.
3. Click **Send email**.

The current PDF is attached. The client prints it, signs it and sends it back. When it arrives, use **Record signed copy**.

## How to cancel a link that was sent

On the **Sent** card, click **Cancel** on the request and confirm. The link stops working at once. If nothing else is waiting, the document goes back to **Draft**.
:::

::: if route:admin.documents.record "Record a copy signed on paper"
## How to record a signed copy

1. On **Get it signed**, click **Record signed copy**. To print the document for a signature at the desk, use **Open the PDF to print** first.
2. Under **Signed copy**, choose the scan or photo: PDF, JPG or PNG, up to 20 MB.
3. Under **How was it signed?** choose **Returned by email** or **Signed at the office**.
4. Fill in **Signer's name**, **Company name**, **Title / position** and **Date signed**. All are required.
5. Click **Record as signed**.

The document becomes **Signed** and is locked. Any signing link that was still open stops working.
:::

::: if route:admin.documents.status "Complete, cancel or reopen a document"
## How to file a document that needs no signature

1. Upload the PDF.
2. Click **Mark as completed** and confirm.

The document becomes **Completed**. A signing link that was already sent stops working. This is how a tax exemption certificate is filed.

## How to cancel or reopen a document

- **Cancel document** withdraws it. Any signing link sent for it stops working, and the signer who opens the link reads that the hotel has withdrawn the document.
- **Reopen** brings a cancelled or completed document back to **Draft**, so that it can be changed or sent again.

Neither is possible on a signed document.
:::

::: if route:admin.documents.signed "Download the signed copy"
## How to get the signed copy

On a signed document, the green **Signed** card at the top shows who signed, their title and company, the date and how it was signed. Click **Signed PDF** to download it (for a paper copy uploaded as a picture the button reads **Signed copy (JPG)** or **(PNG)**). For a copy signed online, the PDF is the original with the signature, name, title, company and date printed in every box. For a paper copy it is the file that was uploaded.
:::

## Documents on a lead

On a lead's page, the **Documents** tab lists the lead's documents with their status.

::: if route:admin.documents.attach "Add an existing document to a lead"
**Add existing** lets you search the hotel's original documents by title, for example a standard conference contract. The lead gets its own copy as a fresh draft, with the signer taken from the lead. Sending, signing or completing that copy does not touch the original or the copies on other leads.

A copy follows its original while it is still a draft: when the original gets a new PDF or new signature boxes, the copy takes them. A copy that is waiting for a signature, signed, completed or cancelled is left alone, and a copy given its own file or boxes no longer follows. The page of an unsigned copy that was left behind says so and offers **Use the newer file** or **Use the original again**.
:::

::: if route:admin.documents.detach "Remove a document from a lead"
The **×** on a document removes it from the lead. For a copy, the copy is deleted and the original is kept. A signed copy can only be removed by a super admin.
:::

## What the signer sees

The signer needs no account. They work through three steps on their phone or computer.

1. **The code.** The link opens a page with the document's title and the text **Enter your 6-digit code**. The code is in the second email. After 5 wrong codes the link is locked and the hotel must send a new one.
2. **The document.** The PDF is shown with the places to sign highlighted and marked **Sign here**. The signer taps a box and adds a signature under **Draw** (with a finger, a pen or the mouse) or **Type** (their name in a handwriting style), then clicks **Use this signature**. One signature fills every box. **Next box** jumps from one box to the next.
3. **Their details.** Under **Your details** they check **Full name**, **Company name**, **Title / position** and **Date**, tick **I agree that this electronic signature is my signature on this document.** and click **Sign the document**.

The page then reads **Signed. Thank you.** and offers **Download your signed copy**. The signed PDF is also emailed to them. At the hotel, the document becomes **Signed**, and the lead's timeline notes who signed.

When a link cannot be used, the signer reads why:

| What the signer reads | Why |
| --- | --- |
| "This link has expired. Please ask the hotel to send you a new one." | The link ran past its last day. |
| "A newer link was sent for this document. Please use the link in the most recent email from the hotel." | The document was sent again. |
| "This document was changed. Please ask the hotel for a new link." | A new PDF version was uploaded after sending. |
| "This link was locked after too many wrong codes. Please ask the hotel to send it again." | 5 wrong codes were entered. |
| "The hotel has withdrawn this document." | The document or the link was cancelled. |
| "This document has already been signed" | It was signed online or a paper copy was recorded. |

In every case except the last, the fix is the same: check the document and click **Send signing link** again (a cancelled or completed document has to be reopened first).

::: if route:admin.documents.destroy "Delete a document"
## How to delete a document

On the document's page, click **Delete** and confirm. Any signing link stops working. The document leaves the list, but nothing is destroyed: its files, emails and signature are kept and a super admin can bring it back.

A signed document can only be deleted by a super admin.
:::

::: if super "Super admin: deleted documents, codes and the signing record"
- The **Deleted** tab above the list shows deleted documents with who deleted them and when. **Restore** brings one back. A document that was waiting for a signature returns as a draft.
- On the **Sent** card, **Show code** reveals the 6-digit code of an active link, for a signer who cannot find the email.
- On a document signed online, **Signing record** opens a separate PDF with who signed, when, from which address, the code check and the file fingerprints.
- **Earlier versions** of the PDF can be opened. Other staff can only open the current one.
:::

## Who can do it

| Action | Permission on the Staffs form |
| --- | --- |
| Open the list and a document, read sent emails | Documents → View |
| Add a document | Documents → Create |
| Edit details, upload a PDF, place signature boxes, complete, cancel, reopen | Documents → Edit |
| Send a signing link or the PDF, cancel a link | Documents → Send for signature |
| Record a copy signed on paper | Documents → Record signed copies |
| Download the signed copy | Documents → Download signed PDFs |
| Add an existing document to a lead | Documents → Attach to leads |
| Remove a document from a lead | Documents → Remove from leads |
| Delete a document | Documents → Delete |
| Restore, show a code, open the signing record or an earlier version, delete a signed document | Super admin only |

## Problems and fixes

### Why is Send signing link grey?

No signature box is saved: "Mark at least one signature box first." Add a box, click **Save boxes**, and the button becomes active.

### Why does the upload say "This PDF can't be used"?

The file is password-protected or damaged. Remove the password, or open the file and print it to PDF again, then upload that copy.

### The client says the link does not work. What do I do?

Open the document and look at the **Sent** card. It shows whether the link is expired, locked after wrong codes, replaced or cancelled. Click **Send signing link** to send a fresh link and code.

### The client cannot find the code. What do I do?

The code arrives in a second email, a moment after the link. Ask them to check their spam folder. If it is not there, send the link again: a new code goes with it. A super admin can also read the code out with **Show code**.

### Why does it say "This document is signed and can't be changed."?

Signed documents are locked. If the contract changes, add a new document for the new text.

### Why does it say "This document is marked completed. Reopen it before sending it for signing."?

A completed document is filed as done. Click **Reopen**, then send it.

### Why can't I add this document to a lead?

Only originals can be added: "Only documents that are not on a lead can be added to another lead." A document that already belongs to a lead, or is itself a copy, is not offered. The same original also cannot be added twice to the same lead.

### I uploaded a new PDF and the client's link stopped working. Why?

The client must sign exactly the version they were sent. A new version cancels the old link on purpose. Send the link again.
