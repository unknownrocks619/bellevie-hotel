---
title: Amenities
group: Rooms
order: 30
icon: bi-stars
summary: The things a room offers, such as Wi-Fi or a balcony, that you tick on each room.
access: route:admin.amenities.index
pages: admin.amenities.*
---

## What it is for

An amenity is something a room offers: Wi-Fi, air conditioning, a balcony. You keep the list here once, then tick the right ones on each [room](doc:rooms). The website shows a room's amenities, each with its icon, under **Room Amenities** on the room's page.

You find it in the sidebar under **Rooms → Amenities**.

## The list at a glance

![The Amenities list](shot:amenities-list)

1. **Add Amenity** opens the form for a new amenity.
2. The **Icon** shown beside the name.
3. **Active** or **Inactive**.
4. **Edit** and **Delete**.

::: if route:admin.amenities.store "Add an amenity"
## How to add an amenity

![The Add Amenity form](shot:amenities-form)

1. **Name**: required, for example **Free WiFi**. No two amenities may have the same name.
2. **Bootstrap Icon**: optional. The name of a Bootstrap icon, for example **bi-wifi**, **bi-tv** or **bi-cup-hot**. The small box on the left shows the icon as you type.
3. **Active**: ticked for a new amenity. Unticking it on this form is not saved: edit the amenity afterwards.

Steps:

1. Click **Add Amenity**.
2. Fill in the fields and click **Create Amenity**. You return to the list with the message **Amenity created successfully.**
3. Open each room that has this amenity and tick it under **Amenities**. A new amenity is not ticked on any room.
:::

::: if route:admin.amenities.update "Edit an amenity"
## How to edit an amenity

1. In the list, click **Edit** on the amenity's row.
2. Change the **Name**, the **Bootstrap Icon** or the **Active** tick and click **Update Amenity**.

A new name or icon shows at once on every room that has the amenity.

**Active** is a label in this list. An amenity that is ticked on a room is shown on the website whether it is active or not. To stop showing it on a room, untick it on that room. If it is the only amenity ticked there, unticking it is not saved.
:::

::: if route:admin.amenities.destroy "Delete an amenity"
## How to delete an amenity

1. In the list, click **Delete** on the amenity's row.
2. Confirm **Delete this amenity?**

The amenity is removed, and it is taken off every room that had it. This cannot be undone.
:::

## Who can do it

Permissions are ticked per person under **System → Staffs**, in the **Amenities** row. The super admin can do everything.

| Action | Permission on the Staffs form |
|---|---|
| Open the list | Amenities → **View** |
| **Add Amenity** | Amenities → **Create** |
| **Edit** | Amenities → **Edit** |
| **Delete** | Amenities → **Delete** |

Ticking amenities on a room is done on the room's form and needs Rooms → **Edit** (**Create** for a new room).

## Problems and fixes

### Why does the form say the name has already been taken?

Another amenity has that name.

### Why is there no icon beside an amenity?

**Bootstrap Icon** is empty or is not the name of a Bootstrap icon. Icon names start with **bi-**, for example **bi-wifi**.

### Why is a new amenity not on the website?

It has not been ticked on a room yet. Edit the room and tick it under **Amenities**.

### Why is an inactive amenity still on the website?

**Active** does not hide an amenity. Untick it on the room, or delete it.

### Why is an amenity still ticked after I removed it from a room?

It was the only one ticked, and saving a room with no amenity ticked leaves the old ticks. Tick the right one instead of it, or delete the amenity if no room should have it.
