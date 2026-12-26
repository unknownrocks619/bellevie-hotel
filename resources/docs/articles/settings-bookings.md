---
title: Settings: Bookings
group: Settings
order: 70
icon: bi-calendar-x
summary: The list of reasons staff choose from when they mark a booking as a no-show.
access: settings:bookings
---

## What it is for

**Bookings** holds the **No-show reasons**: the list staff pick from when a guest with a booking does not arrive and the booking is marked as a no-show. A fixed list keeps the reasons the same from one person to the next, so they can be compared later.

You find it under **System → Settings → Bookings**. How the Settings page and its save bar work is explained in [Settings: General](doc:settings-general).

![The Bookings section with the no-show reasons](shot:settings-bookings)

1. **Add reason** adds an empty line.
2. One reason. Click in it to change the wording.
3. The **×** removes the reason.

## What the list changes

When someone marks a booking as a no-show (see [One booking](doc:booking-page)), the dialog shows these reasons, in the order they have here, and one must be chosen. The chosen reason is kept on the booking.

Who may type a reason of their own (**Other**) in that dialog:

- The super admin always can.
- Everyone else can only when this list is empty. As long as there is at least one reason here, staff must pick one of them.

::: if route:admin.settings.update "Add, change or remove a no-show reason"
## How to add a reason

1. Open **System → Settings → Bookings**.
2. Click **Add reason**. An empty line appears at the bottom.
3. Type the reason, for example **Guest did not arrive**. It can be up to 255 characters.
4. Click **Save settings**.

## How to change a reason

1. Click in the line and change the wording.
2. Click **Save settings**.

Bookings already marked as a no-show keep the wording they were marked with.

## How to remove a reason

1. Click the **×** beside it. The line disappears at once, but nothing is removed until you save.
2. Click **Save settings**.

The reason is no longer offered. Bookings that already carry it keep it. If you clicked **×** by mistake, click **Discard changes** before saving.
:::

## Who can do it

| Action | Permission on the Staffs form |
|---|---|
| See the Bookings section | Settings → **View** and Settings sections → **Bookings** |
| Add, change and remove reasons | Settings → **Edit** as well |
| Type a reason of their own on a no-show while the list has reasons | Super admin only |

## Problems and fixes

### Why did a reason I added disappear after saving?

An empty line is dropped when you save. So is a reason that is written the same as another one; capital letters make no difference.

### Why can staff not choose "Other" on a no-show?

The text on this screen says they can, but once the list has at least one reason, only the super admin may type a reason of their own. Add the missing reason to the list.

### Why can I not add another reason?

The list holds at most 30 reasons.

### Can I change the order?

The reasons are offered in the order of this list, and new ones go to the bottom. There is no way to drag them. To reorder, retype the lines in the order you want and save.
