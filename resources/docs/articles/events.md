---
title: Events
group: Content
order: 70
icon: bi-calendar-event
summary: Announce events and conferences held at the hotel on the website.
access: route:admin.events.index
pages: admin.events.*
---

## What it is for

Here you announce what is happening at the hotel: a gala dinner, a live music night, a training conference. Each entry is either an **Event** or a **Conference** and has a date, a place, a text and a picture.

You find it in the sidebar under **Content → Events & Conferences**.

This screen only announces. Requests to rent the conference hall arrive under [Conference hall](doc:conference-hall).

## Where events appear on the website

- The **Events** page of the website lists every **active** entry, the earliest date first, nine per page. Visitors can switch between all, events and conferences.
- Each active entry has its own page with the description and a details box: date and time, venue, organizer, capacity and price. Below it, up to three coming entries of the same type are offered.
- An **Events & Conferences** block in the [Page builder](doc:page-builder) shows entries on any page. The block can be set to coming entries only, featured entries only, or one type. "Coming" goes by the start date: an entry drops out the day after it starts, even if it runs for several days.

An inactive entry is nowhere on the website.

## The list

![The list of events and conferences with its buttons and one row marked](shot:events-list)

1. **New Event** opens the form with the type set to **Event**.
2. **New Conference** opens the same form with the type set to **Conference**.
3. **All**, **Events**, **Conferences**: show one type only.
4. **Search…** looks in the title, the venue and the organizer.
5. The title, with a star when the entry is featured, and its short summary under it.
6. **Status**: **Active** or **Inactive**.
7. **Edit** opens the form. **Del** removes the entry.

The list starts with the latest date and shows 15 entries per page.

::: if route:admin.events.store | route:admin.events.update "Add or change an event"
## How to add or change an event or conference

1. Click **New Event** or **New Conference**, or **Edit** on a row.
2. Fill in the form.
3. Click **Create**, or **Save Changes** when you change one. After **Save Changes** you stay on the form. The **View** link there opens the entry on the website.

![The event form with its fields marked](shot:events-form)

1. **Title**: required, at most 255 characters.
2. **Type**: **Event** or **Conference**.
3. **Slug**: the last part of the web address. On a new entry, leave it empty to have it made from the title; if that address is taken, a number is added to the end. On an existing entry an empty box keeps the current address. A slug you type that another entry already uses is refused.
4. **Short Summary**: one or two sentences, at most 500 characters. It is shown on the cards of the events list.
5. **Description**: the full text, with headings, bold, lists and links.
6. **Starts At**: date and time of the start. **Ends At (optional)** follows it and may not be before the start.
7. **Venue**: where it takes place. **Organizer** is the field after it.
8. **Capacity (optional)**: the number of places, at least 1.
9. **Price**: leave it empty and the website shows "Free / On request". A price is shown with a **$** sign, whatever currency the hotel uses.
10. **Button Text** and **Button URL**: a button on the entry's page, for example "Reserve a seat" with a web address. The button is shown only when both are filled in.
11. **Featured Image**: the picture of the entry. See "How to choose a picture" in [Blog](doc:blog).
12. **Featured**: tick to mark the entry with a star and to include it where a block shows featured entries only.

The form also has **Sort Order** and **Active**. Untick **Active** to keep the entry off the website.
:::

::: if route:admin.events.destroy "Delete an event"
## How to delete an event or conference

1. Click **Del** on the row and confirm.

The entry is removed for good. Past events do not have to be deleted: they stay on the events page as a record, and a block set to coming entries only stops showing them by itself.
:::

## Who can do it

Permissions are ticked per person under **System → Staffs**, in the **Events & Conferences** row. The super admin can do everything.

| Action | Permission on the Staffs form |
|---|---|
| Open the list, filter, search | Events & Conferences → **View** |
| **New Event**, **New Conference** | Events & Conferences → **Create** |
| **Edit** | Events & Conferences → **Edit** |
| **Del** | Events & Conferences → **Delete** |

## Problems and fixes

### Why is an event not on the website?

It is **Inactive**. On a page built with blocks there are more reasons: the block may be set to coming entries only (and the start date has passed), to featured entries only, or to the other type.

### Why is there no button on the event's page?

The button needs both **Button Text** and **Button URL**. With one of them empty it is left out.

### Why does the website say "Free / On request"?

The **Price** is empty. Type the price to show it.

### Why was the end date refused?

**Ends At** is earlier than **Starts At**. Correct one of them.

### Why does the address end with "-2"?

Another entry already has the same slug, so a number was added to keep the addresses apart.
