---
title: Room types
group: Rooms
order: 20
icon: bi-tag
summary: The kinds of rooms the hotel sells, such as Standard Room or Executive Suite.
access: route:admin.room-types.index
pages: admin.room-types.*
---

## What it is for

A room type is a kind of room, for example **Standard Room**, **Deluxe Room** or **Executive Suite**. Every [room](doc:rooms) belongs to one type. Room types are used:

- on the website, to let visitors filter the rooms by type;
- on the bookings calendar, to group the rooms and to filter by **All room types**;
- on a lead, when you write down which kind of room the client asks for.

You find it in the sidebar under **Rooms → Room Types**.

## The list at a glance

![The Room Types list](shot:room-types-list)

1. **Add Room Type** opens the form for a new type.
2. **Rooms Count**: how many rooms have this type.
3. **Active** or **Inactive**.
4. **Edit** and **Delete**.

The other columns are the **Name**, the **Slug** (the short form of the name used in website addresses, made automatically), **Max Adults** and **Max Children**.

::: if route:admin.room-types.store "Add a room type"
## How to add a room type

![The Add Room Type form](shot:room-types-form)

1. **Name**: required. No two room types may have the same name.
2. **Icon Class**: optional. The name of a Bootstrap icon, for example **bi-door-closed** or **bi-star**. The small box on the left shows the icon as you type.
3. **Description**: optional.
4. **Max Adults**: required, at least 1.
5. **Max Children**: required, 0 or more.
6. **Active**: ticked for a new type. Unticking it on this form is not saved: edit the type afterwards and untick it there.

Steps:

1. Click **Add Room Type**.
2. Fill in the fields above.
3. Click **Create Room Type**. You return to the list with the message **Room type created successfully.**

**Max Adults** and **Max Children** describe the type. What the website shows as the number of guests comes from each room's own **Max Adults** and **Max Children**.
:::

::: if route:admin.room-types.update "Edit a room type"
## How to edit a room type

1. In the list, click **Edit** on the type's row.
2. Change the fields and click **Update Room Type**.

Changing the **Name** also changes the **Slug**.

Untick **Active** to retire a type without deleting it. An inactive type:

- is no longer offered in the website's room type filter;
- is no longer offered in the list of room types on a lead's proposal;
- keeps its rooms. The rooms stay on the website and can still be booked.
:::

::: if route:admin.room-types.destroy "Delete a room type"
## How to delete a room type

1. In the list, click **Delete** on the type's row.
2. Confirm **Delete this room type?**

A type that still has rooms cannot be deleted: you read **Cannot delete room type that has rooms assigned to it.** First give those rooms another type (edit each room), or untick **Active** on the type instead.
:::

## Who can do it

Permissions are ticked per person under **System → Staffs**, in the **Room Types** row. The super admin can do everything.

| Action | Permission on the Staffs form |
|---|---|
| Open the list | Room Types → **View** |
| **Add Room Type** | Room Types → **Create** |
| **Edit** | Room Types → **Edit** |
| **Delete** | Room Types → **Delete** |

## Problems and fixes

### Why does the form say the name has already been taken?

Another room type has that name. Choose a different one.

### Why can't I delete a room type?

**Rooms Count** is not 0. Move its rooms to another type first, or make the type inactive.

### Why is a room type missing from the filter on the website?

The type is **Inactive**. Edit it and tick **Active**.

### Why is the icon box empty?

The text in **Icon Class** is not the name of a Bootstrap icon. Icon names start with **bi-**, for example **bi-house**.
