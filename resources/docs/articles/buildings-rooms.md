---
title: Buildings and rooms
group: Client Sheet
order: 120
icon: bi-building
summary: Set up the buildings, floors and rooms that the Daily Sheet lists, tag rooms with their room type, and block a room that cannot be sold.
access: route:admin.sheet-setup.buildings.index
pages: admin.sheet-setup.buildings.*, admin.sheet-setup.floors.*, admin.sheet-setup.rooms.*
---

## What it is for

The [Daily Sheet](doc:daily-sheet) lists rooms. Those rooms are set up here: the hotel has buildings, each building has floors, and each floor has rooms. Here you add a new building, generate its floors and rooms in one go, give a room its usual rate and its room type, and block a room that is under repair.

You find it in the sidebar under **Client Sheet → Buildings & Rooms**.

These are the physical rooms the front desk works with. The room types shown on the website, with photos and prices, are a different list: see [Rooms](doc:rooms).

## The list of buildings

![The buildings of the hotel](shot:buildings-rooms-list)

1. **Add building** adds a new building.
2. One card per building, with its short code, the number of floors and rooms, and how many rooms are blocked. Click the card to open the building.
3. One pill per floor: the floor number (**G** for the ground floor) and its number of rooms.

A building that is switched off carries an **Off** pill. A building without floors says **No floors yet**.

## One building

![A building with its overview and one floor open](shot:buildings-rooms-building)

1. **Generate floors** adds floors.
2. **Edit** changes the building's name, code, address and notes, and switches it on or off.
3. **Delete** removes the building.
4. The counters: **Floors**, **Rooms**, **Blocked** (rooms not for sale) and **Tags in use**.
5. **Show rooms tagged**: click a tag to see only the rooms with that tag. **Show all** undoes it.
6. **Overview**: every room of every floor at a glance. Grey is free, green has a guest in or booked, striped is blocked. Click a floor or a room to jump to it. **Expand all** and **Collapse all** open and close every floor.
7. **Add rooms** adds rooms to that floor.
8. The pencil renames the floor. The bin next to it deletes the floor.
9. A room. It shows the number, a small person when a guest is in it or booked into it, its tags and its usual rate. Click it to edit it.
10. A blocked room, with the reason.

Click a floor's name to open or close it.

::: if route:admin.sheet-setup.buildings.store "Add a building"
## How to add a building

1. On the list of buildings, click **Add building**.
2. Type the **Building name**. It is required, at most 120 characters, and no other building may have the same name.
3. Type a **Short code** of up to 20 characters, for example "MB". It is shown wherever space is short, such as in front of room numbers.
4. Add the **Address / location** if you wish.
5. Click **Add building**.

The new building opens. It has no floors yet: generate them next.
:::

::: if route:admin.sheet-setup.floors.generate "Generate floors and add rooms"
## How to generate floors

1. Open the building and click **Generate floors**.
2. Type the **Starting floor number**. 0 is the ground floor. Numbers from -3 to 200 are allowed, so basements are possible.
3. Type the **Number of floors**, from 1 to 60.
4. The line underneath shows what you will get, for example "Floor 1 to Floor 3".
5. Click **Generate**.

Floors that already exist are left alone, so you can safely add a floor on top later.

## How to add rooms

1. Open the building and click **Add rooms** on the floor.
2. Type the **First number**, for example 101, and **How many** (1 to 100). The rooms are numbered upwards from the first number: 101, 102, 103 and so on.
3. Add a **Prefix** of up to 10 characters if the rooms carry letters, for example "G" for G11, G12.
4. If all these rooms are of the same type, pick it under **Room type for these rooms**. You can change it room by room afterwards.
5. Type the **Usual rate per night** if they share one.
6. Click **Add rooms**.

A room number that already exists in the building is skipped, and the message tells you how many were skipped.
:::

::: if route:admin.sheet-setup.rooms.update "Edit, tag and block rooms"
## How to edit a room

Click the room on its floor.

![The dialog of one room](shot:buildings-rooms-room)

1. **Room number**: up to 30 characters. Two rooms of one building cannot have the same number.
2. **Usual rate per night**: the normal price of the room. The check-in form suggests it, and the room's history shows it.
3. **Room type**: pick one or more from the hotel's rooms list. These are the room's tags.
4. **Room is**: **Available** or **Blocked**.
5. **Reason**: appears when the room is blocked, for example "Under repair". If you leave it empty, the room just says **Blocked**.
6. **Notes**: a short note about the room, up to 255 characters.
7. **Delete room**: only if you may delete.
8. **History** opens the [room's history](doc:sheet-room-history).

Click **Save** when you are done.

## How to block a room

Block a room that cannot be sold: under repair, used by the house, used for storage.

1. Click the room.
2. Under **Room is**, choose **Blocked**.
3. Type the **Reason**.
4. Click **Save**.

A blocked room is striped on the Daily Sheet, cannot take a check-in, and is left off the housekeeping list while it is empty. To put it back on sale, choose **Available** and save.

[Engineering](doc:engineering) can block a room too, when somebody reports a problem and ticks that the room cannot be sold. The reason starts with **Engineering:** and the room is freed by itself when the job is finished or cancelled.

## How to tag several rooms at once

1. Open the floors you need.
2. Move the mouse over a room and tick the small box at its top right. Tick the others.
3. A dark bar appears at the bottom with the number selected.
4. Pick a room type in the list.
5. Click **Add to these rooms** to tag them, or **Remove** to take that tag off them.

The tags come from the hotel's rooms list (see [Rooms](doc:rooms)), so they are always spelled the same way. Older tags that were once typed by hand are still shown on rooms. In the list they are marked **(older tag, can only be removed)**.

The tags appear on the Daily Sheet as the room type filter.
:::

::: if route:admin.sheet-setup.buildings.update "Edit a building or switch it off"
## How to edit a building or switch it off

1. Open the building and click **Edit**.
2. Change the **Building name**, **Short code**, **Address / location** or **Notes**.
3. To hide the building from the Daily Sheet without deleting anything, switch **In use** off.
4. Click **Save**.

A building that is switched off keeps all its floors, rooms and guest records. Guests who are still in its rooms, or booked into them, are no longer listed on the Daily Sheet either, so check them out or move them first. Switch **In use** on again to bring the building back.
:::

::: if route:admin.sheet-setup.floors.update "Rename a floor"
## How to rename a floor

1. Click the pencil on the floor.
2. Type the **Name**, up to 80 characters, for example "Mezzanine".
3. Click **Save**.

Leave the name empty to go back to the standard name: "Ground floor" or "Floor 2".
:::

::: if route:admin.sheet-setup.rooms.destroy "Delete rooms, floors and buildings"
## How to delete a room, a floor or a building

Deleting is only possible for things that were never used.

- **A room**: click the room, then **Delete room**, and confirm. Opening the room also needs the permission to edit. A room with any guest record, a booking included, cannot be deleted. Block it instead.
- **A floor**: click the bin on the floor and confirm. Its empty rooms go with it. A floor with a room that has guest records cannot be deleted.
- **A building**: open it, click **Delete** and confirm. All its floors and rooms go with it, and this cannot be undone. A building with guest records cannot be deleted. Switch it off instead.
- A room, floor or building with [Engineering](doc:engineering) machines in it cannot be deleted either. Move the machines first, under **Engineering → Machines**.
:::

::: if history:sheet_setup "The History tab"
## How to see who changed what

Open a building and click the **History** tab. It lists what was done to the building itself, with who did it and when: its details were added or edited, floors were generated, several rooms were tagged at once.

Changes to a single floor or room (renamed, rooms added, edited, blocked, deleted) are not on that tab. Find them under **System → History**, with **Section** set to **Buildings & Rooms**.
:::

## Who can do it

| Action | Permission on the Staffs form |
|---|---|
| See the buildings, floors and rooms | Buildings & Rooms → **View** |
| **Add building**, **Generate floors**, **Add rooms** | Buildings & Rooms → **Create** |
| **Edit** a building, rename a floor, edit, block and tag rooms | Buildings & Rooms → **Edit** |
| Delete a room, a floor or a building | Buildings & Rooms → **Delete** (a room also needs **Edit**) |
| The **History** tab | Buildings & Rooms → **History** |
| **History** in a room's dialog | Daily Sheet → **History** |

The super admin can always do all of this.

## Problems and fixes

### Why does it say "Room … has a guest in it and cannot be blocked."?

A guest is checked in or booked into the room. Check the guest out (or cancel the booking) or move them to another room first: see [Check-out, moves and merges](doc:sheet-checkout-moves).

### Why does it say a room "has guest records, so it cannot be deleted"?

Someone has stayed in the room, and their history must be kept. Block the room instead. The same goes for a floor ("This floor has rooms with guest records") and a building ("Switch it off instead").

### Why does it say that a room "has machines in it, so it cannot be deleted"?

Engineering keeps machines in that room. Move them to another room or place under **Engineering → Machines**, then delete. The same goes for a floor and a building.

### Why does it say "This building already has a room with that number."?

Room numbers must be different within one building. Two buildings may both have a room 101.

### Why does it say "Those room numbers already exist in this building." or "Those floors already exist."?

Everything you asked for is there already, so nothing was added. Check the first number or the starting floor.

### Why were fewer rooms added than I asked for?

Numbers that already exist in the building are skipped. The message says how many.

### Why can't I type my own tag?

Tags are picked from the hotel's rooms list so that everyone uses the same words. If a room type is missing from the list, add it under [Rooms](doc:rooms) first. The message "Tags must be picked from the hotel's rooms list." means a tag was sent that is not on that list.

### Why is a building missing from the Daily Sheet?

It is switched off. Open it here, click **Edit** and switch **In use** on.

### Why is a room missing from the Daily Sheet?

The Daily Sheet hides empty rooms unless **Show empty rooms** is on under **Display**. See [Daily Sheet](doc:daily-sheet). If the room really does not exist, add it here with **Add rooms**.

### Why is there no small box to tick on a room?

Ticking rooms is for tagging, which needs Buildings & Rooms → **Edit**.
