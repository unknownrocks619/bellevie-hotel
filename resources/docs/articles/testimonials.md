---
title: Testimonials
group: Content
order: 50
icon: bi-chat-quote
summary: Guest quotes that you type in yourself to show on the website.
access: route:admin.testimonials.index
pages: admin.testimonials.*
---

## What it is for

A testimonial is a short quote from a guest with a name and a star rating, typed in by the hotel. Use it for kind words from a guest book, an email or a review site.

You find it in the sidebar under **Content → Testimonials**.

Ratings that guests send in themselves after their stay are a different thing. They are under [Guest reviews](doc:guest-reviews).

## Where testimonials appear on the website

Testimonials are shown wherever a **Testimonials** block has been placed in the [Page builder](doc:page-builder), usually on the home page. The block shows **active** testimonials, as many as its **Total to Load** setting says. It does not look at the **Featured** tick.

If the home page has never been built in the page builder, the website shows a standard home page instead. That page has no testimonials on it.

## The list of testimonials

![The list of testimonials with one row marked](shot:testimonials-list)

1. **Add Testimonial** opens an empty form.
2. **Rating**: the stars given, from one to five.
3. **Featured**: a star badge when **Featured Testimonial** is ticked.
4. **Active**: **Inactive** testimonials are not on the website.
5. **Edit** opens the form. **Delete** removes the testimonial.

::: if route:admin.testimonials.store | route:admin.testimonials.update "Add or change a testimonial"
## How to add or change a testimonial

1. Click **Add Testimonial**, or **Edit** on a row.
2. Fill in the form and click **Create Testimonial** or **Update Testimonial**.

![The testimonial form with its fields marked](shot:testimonials-form)

1. **Guest Name**: required.
2. **Guest Title**: a short line about the guest, such as "Business traveller". **Guest Country** is the field after it.
3. **Testimonial Content**: the quote, required.
4. **Rating**: **1** to **5 Stars**, required.
5. **Guest Avatar**: a small photo of the guest. **Upload New** and **Media Library** work as on every form: see "How to choose a picture" in [Blog](doc:blog).
6. **Featured Testimonial**: a mark shown in the list, for your own use. The website does not use it at present.
7. **Active**: untick to keep the testimonial off the website.

After **Create Testimonial** you get an empty form again, and after **Update Testimonial** you stay on the form. In both cases a message says it was saved, so do not click the button a second time.

Only publish words a guest really said, and use a guest's name and photo only with their agreement.
:::

::: if route:admin.testimonials.destroy "Delete a testimonial"
## How to delete a testimonial

1. Click **Delete** on the row and confirm **Delete this testimonial?**.

It is removed for good. To take it off the website and keep it, untick **Active** instead.
:::

## Who can do it

Permissions are ticked per person under **System → Staffs**, in the **Testimonials** row. The super admin can do everything.

| Action | Permission on the Staffs form |
|---|---|
| Open the list | Testimonials → **View** |
| **Add Testimonial** | Testimonials → **Create** |
| **Edit** | Testimonials → **Edit** |
| **Delete** | Testimonials → **Delete** |

## Problems and fixes

### Why is a testimonial not on the website?

It is **Inactive**, or no page has a **Testimonials** block, or the block shows fewer testimonials than there are. Raise **Total to Load** in the block's settings in the [Page builder](doc:page-builder), or make older testimonials inactive.

### Why can't I choose which testimonials come first?

The form has no field for the order. To control exactly which quotes are shown, keep only those active.

### Why is the photo still there after I clicked the red × and saved?

The × only empties the field on the screen. The saved photo is kept when no new one is sent. Choose another photo to replace it.
