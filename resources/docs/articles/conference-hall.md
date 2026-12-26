---
title: Conference hall
group: Content
order: 90
icon: bi-easel
summary: The conference hall page of the website, and the requests visitors send from it.
access: route:admin.conference.edit
pages: admin.conference.*, admin.conference-inquiries.*
---

## What it is for

This section has two parts:

- **Conference Hall Page**: the text and pictures of the conference hall page of the website.
- **Conference Inquiries**: the requests visitors send with the form on that page.

You find it in the sidebar under **Content → Conference Hall**. The inquiries open with the **View Inquiries** button.

## What visitors see on the website

The conference hall page shows a dark banner with the title, the description, a box with the capacity and the layout options, and the pictures of the **Image Gallery**. Below is a form. A visitor fills in name, email, phone, company, the date of the event, the number of guests and a message of at least ten characters, and sends it.

Every request that is sent does two things:

- it appears in **Conference Inquiries** with the status **New**;
- it creates a lead in [Leads](doc:leads), marked as coming from the website's conference form, so the sales follow-up happens there.

A message caught as spam is not listed here. It only goes to the **Spam** tab of the leads.

## The Conference Hall Page

![The Conference Hall Page form with its buttons and fields marked](shot:conference-hall-page)

1. **View Inquiries** opens the list of requests.
2. **View Page** opens the conference hall page of the website in a new tab.
3. **Hero Title**: the large heading on the picture, required. **Hero Subtitle** is the line under it.
4. **Capacity**: a short text such as "Up to 250 guests".
5. **Layout Options**: a short text such as "Theatre, Boardroom, U-Shape".
6. **Hero Image**: a picture kept with the page. The website does not show it at present.
7. **Image Gallery**: pictures of the hall. This field takes several pictures: select as many as you want in the **Media Library** window. See "How to choose a picture" in [Blog](doc:blog).
8. **Meta Title**: the title of the page in the browser tab and in search engines. Leave it empty to use the **Hero Title**. **Meta Description** is saved, but the website does not use it at present.
9. **Active**: untick to hide the page from visitors. The page itself cannot be deleted.

The **Description** is the main text, with headings, bold, lists and links.

::: if route:admin.conference.update "Change the conference hall page"
## How to change the conference hall page

1. Change the fields you need.
2. Click **Save Changes** at the bottom.
:::

## How to read the inquiries

Click **View Inquiries**.

![The list of conference inquiries](shot:conference-hall-inquiries)

1. **All**, **New**, **Contacted**, **Closed**: show the requests of one status.
2. **Search…** looks in the name, the email and the company.
3. The person who asked, with the email under the name.
4. **Status**: **New** (nobody has answered yet), **Contacted** (someone has been in touch) or **Closed** (finished, whatever the outcome).
5. **View** opens the request. **Del** removes it.

The other columns are the **Company**, the **Event Date** wished for, the number of **Guests** and the day the request was **Received**. The list shows 20 requests per page.

Click **View** to read one request.

![One inquiry with its details and the Manage card](shot:conference-hall-inquiry)

1. **Inquiry Details**: who asked, how to reach them, the date, the number of guests and, below, the message.
2. **Status**: where the request stands.
3. **Admin Notes**: notes for your colleagues. The visitor never sees them.
4. **Save** stores the status and the notes.

Email addresses and phone numbers are partly hidden unless you have the **See emails & phone numbers** permission.

::: if route:admin.conference-inquiries.update "Update an inquiry"
## How to follow up an inquiry

1. Open the request with **View**.
2. Contact the person, or continue in the lead that was created for this request under [Leads](doc:leads).
3. Set **Status** to **Contacted** and write what was agreed in **Admin Notes**.
4. Click **Save**.
5. When the matter is finished, set **Status** to **Closed** and save again.

The status here is only for this list. It does not change the lead, and the lead does not change it.
:::

::: if route:admin.conference-inquiries.destroy "Delete an inquiry"
## How to delete an inquiry

1. In the list, click **Del** on the row and confirm **Delete this inquiry?**.

The request is removed for good. The lead that was created from it stays.
:::

## Who can do it

Permissions are ticked per person under **System → Staffs**, in the **Conference Hall & Inquiries** row. This row has no **Create** tick, because inquiries are only created by visitors. The super admin can do everything.

| Action | Permission on the Staffs form |
|---|---|
| Open the Conference Hall Page, the list of inquiries and one inquiry | Conference Hall & Inquiries → **View** |
| **Save Changes** on the page, **Save** on an inquiry | Conference Hall & Inquiries → **Edit** |
| **Del** on an inquiry | Conference Hall & Inquiries → **Delete** |
| Read full email addresses and phone numbers | **See emails & phone numbers** |

## Problems and fixes

### Why is there no Save button on an inquiry?

You may read inquiries but not change them. Changing needs Conference Hall & Inquiries → **Edit**.

### Why are the email and phone shown with stars or dots?

Contact details are hidden from staff who do not have the **See emails & phone numbers** permission.

### Why did a request from the website not arrive here?

It was caught as spam. Look in the **Spam** tab of [Leads](doc:leads). The visitor may also have been stopped by the form: every field must be valid and the message needs at least ten characters.

### Why does the conference hall page give "page not found"?

**Active** is unticked on the Conference Hall Page. Tick it and click **Save Changes**.

### Why are the Image Gallery pictures still there after I removed them all?

Emptying the field and saving keeps the pictures that were saved before. Otherwise the pictures shown in the field when you save are the ones kept: newly chosen pictures are added to them, and the red × takes one away. To replace them all, add the new ones, remove the old ones and save.
