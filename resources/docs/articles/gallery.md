---
title: Gallery
group: Content
order: 40
icon: bi-image
summary: The hotel's photo collection: add pictures, sort them into categories, put them in order and remove them.
access: route:admin.gallery.index
pages: admin.gallery.*
---

## What it is for

The gallery is the collection of photos the website shows of the hotel: rooms, garden, restaurant and so on. Each picture has a title, a category and a position.

You find it in the sidebar under **Content → Gallery**.

## Where the pictures appear on the website

The website has no separate gallery page. The pictures are shown wherever a **Gallery** block has been placed in the [Page builder](doc:page-builder), for example on the home page. The block shows the **active** pictures in the order you set here. In the block's settings you choose how many pictures it shows and, if you wish, one category only.

## The gallery screen

![The gallery with its buttons, filters and picture cards](shot:gallery-list)

1. **Upload Images** adds new pictures from your computer.
2. **Select from Library** adds pictures that were already uploaded elsewhere in the admin.
3. **All Categories**: show the pictures of one category only.
4. **Search title…**: looks in the title and the description.
5. A picture card with its title and category. Click a card to select it.
6. The handle for dragging a picture to another position.
7. The pencil opens **Edit Gallery Item**. The bin removes the picture from the gallery.

The screen shows 24 pictures per page, and the number of pictures found is shown beside the filters.

::: if route:admin.gallery.import "Add pictures"
## How to upload new pictures

1. Click **Upload Images**. The upload window opens. Choose one or several files.
2. When the upload is done, close the upload window. The **Save Uploaded Images** window opens.
3. Type a **Category** (required). Categories you used before are suggested as you type. A new name makes a new category.
4. Type a **Title** if you want one. If you leave it empty, each picture gets its file name as its title.
5. Click **Save to Gallery**. A message tells you how many pictures were added.

All pictures of one upload get the same category and title. Change them one by one afterwards with the pencil.

## How to add a picture that is already in the library

1. Click **Select from Library**. The **Cloudinary Library** window shows every picture stored for the site. Pictures with a green mark are already in the gallery.
2. Click a picture. Use **Load More** at the bottom to see older ones.
3. In **Add to Gallery**, type the **Category** (required) and, if you wish, a **Title**. Confirm.

A picture that is already in the gallery is skipped, so nothing is added twice.
:::

::: if route:admin.gallery.update "Change a picture's details"
## How to change the title, category or visibility

1. Click the pencil on the card.
2. Change the details and click **Save Changes**.

![The Edit Gallery Item window](shot:gallery-edit)

1. **Title**: the name of the picture.
2. **Description**: a note about the picture. The search box also looks here.
3. **Category**: required. Type an existing category or a new one.
4. **Active**: meant to hide the picture on the website. At present switching it off is not saved. To take a picture off the website, remove it from the gallery; you can add it again later.
5. **Save Changes** saves and closes the window.

You cannot swap the picture itself here. Remove the item and add the new picture.
:::

::: if route:admin.gallery.reorder "Change the order"
## How to change the order

1. Make sure **All Categories** is chosen, the search box is empty and you are on the first page. Dragging is not blocked elsewhere, but it then numbers only the pictures you see and mixes up the order of the whole gallery.
2. Take a card by its handle and drag it to its new place.
3. **✓ Order saved** appears. There is no save button.

The website shows the pictures in this order.
:::

::: if route:admin.gallery.destroy | route:admin.gallery.bulkDestroy "Remove pictures"
## How to remove pictures

One picture: click the bin on its card and confirm **Remove this image from gallery?**.

Several pictures at once:

1. Click each card you want to remove. The number selected is shown at the top.
2. Click **Delete Selected** and confirm.

Removing takes the picture out of the gallery only. The file stays in the media library, so it stays in place wherever else it is used and you can add it to the gallery again later.
:::

## Who can do it

Permissions are ticked per person under **System → Staffs**, in the **Gallery** row. The super admin can do everything.

| Action | Permission on the Staffs form |
|---|---|
| Open the gallery, filter, search, look into the library | Gallery → **View** |
| **Upload Images**, **Select from Library** | Gallery → **Create** |
| The pencil, dragging into a new order | Gallery → **Edit** |
| The bin, **Delete Selected** | Gallery → **Delete** |

**Upload Images**, **Select from Library** and the pencil are shown to everyone who can open the gallery; without the permission the action is refused when you try it. The bin and **Delete Selected** are only shown with **Delete**, and dragging only works with **Edit**.

## Problems and fixes

### Why can't I drag the pictures?

Dragging needs Gallery → **Edit**, and you must take the card by its handle.

### Why did the order of the pictures get mixed up?

Someone dragged while a category or a search was chosen, or on a later page. Choose **All Categories**, empty the search box and drag the pictures on the first page back into place.

### Why is a picture not on the website?

Check these in order: the page has a **Gallery** block; the block's category, if one is set, is the picture's category; and the block's number of pictures is high enough to reach this picture's position.

### Why was a picture not added?

It is already in the gallery. A picture can be in the gallery only once.

### Why is there no link to a gallery page that works?

The website has no page of its own for the gallery. A menu link to such an address leads nowhere. Show the pictures with a **Gallery** block on a page instead, and link to that page.
