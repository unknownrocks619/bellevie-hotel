---
title: Menus
group: Content
order: 100
icon: bi-list
summary: The links in the navigation bar at the top of the website.
access: route:admin.menus.index
pages: admin.menus.*
---

## What it is for

Here you decide which links visitors see in the navigation bar at the top of the website, what they are called and in which order they come.

You find it in the sidebar under **Content → Menus**. The page is titled **Menu Management**.

This is about the website's navigation. The food menu of the restaurant is under [Restaurant](doc:restaurant).

## Where the links appear on the website

- The **Header Menu** is the navigation bar at the top of every page of the website. A **Book Now** button is always added at its end. It is not part of this list and cannot be removed here.
- The **Footer Menu** is kept here, but the footer of the website does not use it at present. The footer lists every active page from [Pages](doc:pages) under **Information**.
- The third location, **Sidebar**, is not shown anywhere on the website, and its links are not listed on this screen either.

## The menu screen

![Menu Management with the Header Menu and the Footer Menu](shot:menus-list)

1. **Add Item** adds a link to this menu.
2. The handle for dragging a link to another position.
3. The title of the link, with where it leads under it.
4. The pencil opens the link's form. The bin removes the link.
5. The **Footer Menu** card works in the same way.

A link whose **Active** tick is off carries an **Inactive** badge. The badge is a note for staff only: see "Why is an inactive link still on the website?" below.

::: if route:admin.menus.store "Add a link"
## How to add a link

1. Click **Add Item** on the menu you want.
2. Fill in the form and click **Create Menu Item**.

![The Add Menu Item form with its fields marked](shot:menus-form)

1. **Menu Location**: **Header Menu**, **Footer Menu** or **Sidebar**. It is already set to the menu whose **Add Item** you clicked. You cannot change it after the link has been created.
2. **Title**: the word visitors click, such as "Rooms" or "About Us".
3. **Link Type**: what the link leads to. See the list below.
4. The field that belongs to the chosen link type. It changes when you change **Link Type**.
5. **Active**: leave it ticked. It only marks a link in the list here, and on a new link unticking is not saved.
6. **Create Menu Item** saves. **Cancel** goes back without saving.

The link types:

- **Custom URL**: you type the address yourself. For a page of the hotel's own website, type the part after the site name, for example "/rooms" or "/restaurant". For another website, type the full address starting with "https://".
- **Page**: choose one of the [Pages](doc:pages).
- **Blog Post**: choose one post of the [Blog](doc:blog).
- **Blog Category**: choose one of the [Blog categories](doc:blog-categories).
- **All Rooms**: the list of rooms on the website.
- **Single Room**: choose one room.
- **Route Name**: a technical name used by the developer. Do not use it: at present a link saved with this type leads nowhere. It is the type the form starts on, so choose another one.

A new link is added at the end of its menu.

The form has an **SEO** tab, but it has no effect for a menu link. To set how a page or post looks in search engines, fill in the **SEO** tab of the page or post itself.

After adding a link, open the website and click it to make sure it leads where you want.
:::

::: if route:admin.menus.update "Change a link"
## How to change a link

1. Click the pencil on the link.
2. Change the **Title**, the **Link Type** and its field, or the **Active** tick.
3. Before you save, set where the link leads again. When the form opens it empties the address box, and it does not keep the chosen post, category or room: type the address again (**Custom URL**), or choose the post, category or room again. A chosen **Page** stays. If the form opens on **Route Name**, change **Link Type** to **Custom URL** and type the address.
4. Click **Update Menu Item**.
5. Open the website and click the link to check it.
:::

::: if route:admin.menus.reorder "Change the order"
## How to change the order

Drag a row by its handle to its new place. **✓ Order saved** appears. There is no save button. The navigation bar of the website follows this order from left to right.
:::

::: if route:admin.menus.destroy "Delete a link"
## How to delete a link

1. Click the bin on the link and confirm **Delete this item?**.

Only the link is removed. The page, post or room it led to is not touched.
:::

## Who can do it

Permissions are ticked per person under **System → Staffs**, in the **Menus** row. The super admin can do everything.

| Action | Permission on the Staffs form |
|---|---|
| Open Menu Management | Menus → **View** |
| **Add Item** | Menus → **Create** |
| The pencil, dragging into a new order | Menus → **Edit** |
| The bin | Menus → **Delete** |

## Problems and fixes

### Why do my Footer Menu links not show on the website?

The footer of the website does not use the **Footer Menu** at present. It lists the active pages from [Pages](doc:pages). To get a page into the footer, make the page active there.

### Why does a link lead nowhere?

Look at what the list shows under its title. If the address is empty, or the page or post it pointed to was deleted or its slug changed, open the link with the pencil and set it again. A link you save with **Route Name** does not work at present, even if the list shows an address: change it to **Custom URL** or **Page**.

### Why is an inactive link still on the website?

The navigation bar of the website shows every link of the **Header Menu**, also the ones marked **Inactive**. To take a link off the website, delete it. You can add it again later.

### Why can't I move a link from the header to the footer?

The **Menu Location** is fixed once the link exists. Delete the link and add it again in the other menu.

### Why can't I remove the Book Now button?

It is a fixed part of the website's navigation bar and not a menu item.

### Why did the order not change on the website?

Wait for **✓ Order saved** after dragging, then reload the website. If the message does not appear, you may lack Menus → **Edit**.
