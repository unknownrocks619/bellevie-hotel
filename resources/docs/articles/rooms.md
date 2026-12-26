---
title: Rooms
group: Rooms
order: 10
icon: bi-door-closed
summary: The rooms the hotel sells on the website and in Bookings: add, edit, price, switch on or off and delete.
access: route:admin.rooms.index
pages: admin.rooms.*
---

## What it is for

A room here is something the hotel sells: it has a name, a price per night, pictures and a description. These rooms are shown on the website, are offered in the website's booking form, and are the rooms you pick when you make a booking under **Reservations**.

You find it in the sidebar under **Rooms → Rooms**.

These are not the rooms of the Daily Sheet. The Daily Sheet has its own list of buildings, floors and rooms: see [Buildings and rooms](doc:buildings-rooms).

## The list at a glance

![The Room Management list](shot:rooms-list)

1. **Add Room** opens the form for a new room.
2. The filter line. Type part of a room name or room number in **Search...**, or pick a room type under **All Types**, then click **Filter**.
3. The columns: **Image** (the featured image, or **No image**), **Name**, **Room #**, **Type**, **Floor**, **Bed**, **Capacity** (the room's **Max Adults**, shown as pax), **Price** (the price per night). Click a heading to sort the rows on the page.
4. The **Active** switch. Blue means the room is on the website and can be booked.
5. **Edit** and **Delete**.

The list shows 15 rooms on a page; use the page numbers under the table for the rest. The second **Search:** box, above the table on the right, only narrows the rows of the page you are looking at.

::: if route:admin.rooms.store "Add a room"
## How to add a room

![The Add New Room form](shot:rooms-form)

1. The two tabs: **Room Details** and **SEO**.
2. **Room Information**: name, number, type, bed, prices, size and capacity.
3. **Description**: the short text and the long text.
4. **Amenities**: what the room offers.
5. **Publish**: the switches and the **Create Room** button.
6. **Featured Image**: the main picture.
7. **Gallery Images**: the other pictures.

Steps:

1. Click **Add Room**.
2. Fill in **Room Information**:

| Field | What to enter |
|---|---|
| **Room Name** | Required. The name guests see, for example **Deluxe Lake View Room**. The room's website address is made from this name when the room is created. |
| **Room Number** | Required. No two rooms may have the same number. |
| **Room Type** | Required. Pick one of the [room types](doc:room-types). |
| **Bed Type** | Required. **King**, **Queen**, **Twin**, **Double** or **Single**. |
| **Price per Night** | Required, 0 or more. The rate a new booking of this room starts with. |
| **Weekend Price (Optional)** | Kept on the room for your reference. Bookings are always priced with **Price per Night**. |
| **Size (sq ft)** | A whole number. Shown on the website when filled in. |
| **Floor** | A whole number. Shown in the list. |
| **View Type** | For example **Garden**. Shown on the room's website page. |
| **Max Adults** | Required, at least 1. Shown on the website as the number of guests. |
| **Max Children** | Required, 0 or more. |

3. Under **Description**, type the **Short Description** (required) and, if you want, the **Full Content (Rich Text)** with headings, lists and links.
4. Under **Amenities**, tick what the room offers. The list comes from [Amenities](doc:amenities).
5. In **Publish**, set the switches:
   - **Active**: on means the room is shown on the website and can be picked for a booking. A new room is saved as active even if you switch this off here: switch it off in the list afterwards.
   - **Featured Room**: on means the room is among the featured rooms of the home page, which shows at most six.
   - **Show Price**: off hides the price on the website; guests read **Price on request** instead.
   - **Price includes VAT** (the word after "includes" is your hotel's tax name): on means the price per night already contains the tax. Proformas then show the amount without tax as the subtotal, add the tax, and arrive at this price. Off means the tax is added on top. A booking made on the website follows the same switch: with it on, the total is the room price times the nights; with it off, the tax is added on top.
6. Under **Featured Image**, click **Upload New** to send a picture from your computer, or **Media Library** to pick one that is already uploaded. Do the same under **Gallery Images**, where you may pick several.
7. Optional: open the **SEO** tab (see below).
8. Click **Create Room**. You return to the list with the message **Room created successfully**.

### The SEO tab

These fields decide how the room's page looks in Google and when it is shared. All are optional.

- **SEO Title**: up to 70 characters. Leave it empty to use the room name.
- **Meta Description**: the short text under the title in search results, up to 160 characters.
- **Meta Keywords / Tags**: words separated by commas.
- **Social / OG Image**: the picture shown when the page is shared, best at 1200 × 630.

The **Search Preview** box shows how the result will look.
:::

::: if route:admin.rooms.update "Edit a room"
## How to edit a room

1. In the list, click **Edit** on the room's row.
2. Change what you need. The form is the same as for a new room. A green tick on the **SEO** tab means SEO details are already saved for this room.
3. Click **Update Room**. You return to the list with the message **Room updated successfully**.

Good to know:

- Changing the name does not change the room's website address. The address keeps the name the room was created with.
- A new **Price per Night** only counts for bookings made from now on. Bookings that already exist keep their own rate.
- When a room already has SEO details and a social image, **Remove current SEO image** on the **SEO** tab takes that image away.
- Switching **Active** or **Featured Room** off on this form is not saved. To take a room off the website, use the switch in the list (next section). A featured room cannot be taken off the featured list; only switching the room off hides it there.
:::

::: if route:admin.rooms.toggle "Switch a room on or off"
## How to switch a room on or off

In the list, click the switch in the **Active** column. The page reloads with the message **Room status updated**.

A room that is switched off:

- is no longer shown on the website, and its page cannot be opened;
- is not offered when you make a new booking or move a person to another room;
- no longer appears in the [Pricing optimizer](doc:pricing-optimizer);
- keeps all its bookings. On the bookings calendar it is still listed, marked **inactive**, in the months where it has a stay.

Click the switch again to bring the room back.
:::

::: if route:admin.rooms.destroy "Delete a room"
## How to delete a room

1. In the list, click **Delete** on the room's row.
2. Confirm.

The room, its SEO details and its links to pictures and amenities are removed. The pictures themselves stay in the media library. This cannot be undone.

A room with a confirmed or checked-in booking cannot be deleted: you read **Cannot delete room with active bookings**. A room that was ever booked in any other state (pending, checked out, cancelled or no-show) usually cannot be deleted either: you get an error page, and its SEO details, amenity ticks and picture links are removed all the same. So if a room has been used at all, do not click **Delete**: switch it off instead.
:::

## Who can do it

Permissions are ticked per person under **System → Staffs**, in the **Rooms** row. The super admin can do everything.

| Action | Permission on the Staffs form |
|---|---|
| Open the list, search and filter | Rooms → **View** |
| **Add Room** | Rooms → **Create** |
| **Edit**, and the **Active** switch in the list | Rooms → **Edit** |
| **Delete** | Rooms → **Delete** |

## Problems and fixes

### Why does the form say the room number has already been taken?

Another room has that **Room Number**. Each room needs its own number.

### Why can't I save a room?

**Room Name**, **Room Number**, **Room Type**, **Bed Type**, **Price per Night**, **Short Description**, **Max Adults** and **Max Children** must all be filled in. **Size (sq ft)** and **Floor** must be whole numbers, and the **SEO Title** may not be longer than 70 characters. The field that is wrong is outlined in red. An error page on **Create Room** can mean that the name is already used by another room, or was its name when it was created: give the room a different name.

### Why is a room still on the website after I switched Active off on the Edit form?

The **Active** switch on the Edit form only switches a room on. To switch a room off, use the switch in the **Active** column of the list.

### Why can't I delete a room?

If you read **Cannot delete room with active bookings**, it has a booking that is confirmed or checked in. If you get an error page, older bookings still belong to it. In both cases switch the room off instead.

### Why is a room missing when I make a booking?

Only rooms that are switched on are offered. Check the **Active** column.

### Why does the website show "Price on request"?

**Show Price** is off for that room. Open the room and switch it on.

### Why did an old booking keep the old price?

A booking stores its own rate when it is made. A change to **Price per Night** does not touch bookings that already exist. The rate of one booking is changed on the booking itself: see [One booking](doc:booking-page).

### Why is the Active switch missing in the list?

The switch needs Rooms → **Edit**. Without it the column is empty.
