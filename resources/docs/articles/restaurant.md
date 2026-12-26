---
title: Restaurant
group: Content
order: 80
icon: bi-egg-fried
summary: The restaurant page of the website and its menu: sections, dishes, prices and photos.
access: route:admin.restaurant.edit
pages: admin.restaurant.*
---

## What it is for

This section looks after the restaurant page of the website. It has three parts:

- **Restaurant Page**: the heading, the text, the opening hours and the main picture.
- **Menu Categories**: the sections of the menu, such as starters or drinks.
- **Menu Items**: the dishes and drinks, each inside one category.

You find it in the sidebar under **Content → Restaurant**. The two other parts open with the buttons at the top of the page.

This menu is for showing on the website only. It is not connected to what guests are charged, nor to the stock of the store.

## What visitors see on the website

The restaurant page of the website shows, from top to bottom:

- a dark banner with the **Hero Title** and **Hero Subtitle**;
- the **Intro Title**, the **Description** and the **Opening Hours**;
- **Featured Menu** ("Chef's Selection"): up to six active dishes that have **Featured** ticked, even when their category is inactive;
- the menu: each active category with its active dishes, in your order. A category without any active dish is left out.

A price is shown only when the dish has a price and **Show price on menu** is ticked. Dietary tags are shown as small labels on the dish.

## The Restaurant Page

![The Restaurant Page form with its buttons and fields marked](shot:restaurant-page)

1. **Menu Categories** opens the sections of the menu.
2. **Menu Items** opens the dishes and drinks.
3. **View Page** opens the restaurant page of the website in a new tab.
4. **Hero Title**: the large heading on the picture, required. **Hero Subtitle** is the line under it.
5. **Intro Title**: the heading shown above the description.
6. **Opening Hours**: one line per entry, for example "Mon–Fri: 7am – 11pm".
7. **Hero Image**: a picture kept with the page. The website does not show it at present.
8. **Meta Title**: the title of the page in the browser tab and in search engines. Leave it empty to use the **Hero Title**. **Meta Description** (at most 500 characters) is saved, but the website does not use it at present.
9. **Active**: untick to hide the whole restaurant page from visitors. The page itself cannot be deleted.

The **Description** between them is the main text, with headings, bold, lists and links.

::: if route:admin.restaurant.update "Change the restaurant page"
## How to change the restaurant page

1. Change the fields you need.
2. Click **Save Changes** at the bottom.
:::

## How to work with menu categories

Click **Menu Categories** on the Restaurant Page.

![The list of menu categories](shot:restaurant-categories)

1. **New Category** opens an empty form.
2. The handle for dragging a category to another position.
3. **Items**: how many dishes the category holds.
4. **Edit** opens the form. **Del** removes the category.

::: if route:admin.restaurant.categories.store | route:admin.restaurant.categories.update "Add or change a menu category"
### Add or change a category

1. Click **New Category**, or **Edit** on a row.
2. Fill in **Name**. **Slug** can stay empty: it is made from the name. **Description** is a line about the section. **Sort Order** is its position, lowest first. Untick **Active** to hide the category and its dishes from the menu. A dish of it that is ticked **Featured** stays in the featured selection, so untick that too.
3. Save.

When you change a category, the form has a second tab, **Menu Items**, which lists its dishes and has an **Add Menu Item** button.
:::

::: if route:admin.restaurant.categories.reorder "Put the categories in order"
### Change the order of the categories

Drag a row by its handle to its new place. The order is saved as soon as you let go, and the website follows it.
:::

::: if route:admin.restaurant.categories.destroy "Delete a menu category"
### Delete a category

Click **Del** and confirm **Delete this category and all its menu items?**.

This really deletes every dish in the category as well. To keep the dishes, first move them to another category (open each one and change its **Category**), or just make the category inactive.
:::

## How to work with menu items

Click **Menu Items** on the Restaurant Page.

![The list of menu items, grouped by category](shot:restaurant-menu-items)

1. **New Menu Item** opens an empty form.
2. **All Categories**: show one category only. **Search…** beside it looks for a dish.
3. The heading of a category with the number of its items.
4. The handle for dragging a dish to another position inside its category.
5. The name of the dish. A star means **Featured**. The price is on the right, or a dash when there is none. A **Price hidden** badge means the price is not shown to visitors.
6. **Active** or **Inactive**: shows whether the dish is on the website. Clicking it switches the dish on or off at once.
7. **Edit** opens the form. **Del** removes the dish.

::: if route:admin.restaurant.menu-items.store | route:admin.restaurant.menu-items.update "Add or change a menu item"
### Add or change a dish

1. Click **New Menu Item**, or **Edit** on a dish.
2. Fill in the form and click **Create Item**, or **Save Changes** when you change one.

![The menu item form with its fields marked](shot:restaurant-item-form)

1. **Name**: the name of the dish or drink.
2. **Category**: required. The section of the menu it belongs to.
3. **Price**: leave it empty for a dish sold at market price. No price is then shown. A price is shown with a **$** sign, whatever currency the hotel uses.
4. **Show price on menu**: untick to hide the price from visitors while keeping it here.
5. **Dietary Tags**: words such as "Vegan, Gluten-Free", separated by commas. Each becomes a small label on the website.
6. **Dish Photo**: a picture of the dish. See "How to choose a picture" in [Blog](doc:blog).
7. **Featured**: tick to show the dish in **Chef's Featured Selection** at the top of the menu.
8. **Active**: untick to take the dish off the website.

The form also has **Slug** (leave it empty), **Description** (a line about the dish) and **Sort Order** (its position in the category, lowest first).
:::

::: if route:admin.restaurant.menu-items.toggle-status "Switch a dish on or off"
### Take a dish off the menu for a while

In the list, click the **Active** button of the dish. It turns to **Inactive** and the dish is off the website at once. Click again to bring it back. Use this when something is sold out or out of season.
:::

::: if route:admin.restaurant.menu-items.reorder "Put the dishes in order"
### Change the order of the dishes

Clear the search box first: with a search on, only the dishes shown are renumbered and the order gets mixed up. Then drag a dish by its handle to a new place inside its category. To move a dish to another category, open it with **Edit** and change **Category**.
:::

::: if route:admin.restaurant.menu-items.destroy "Delete a menu item"
### Delete a dish

Click **Del** on the dish and confirm **Delete this menu item?**. It is removed for good.
:::

## Who can do it

Permissions are ticked per person under **System → Staffs**, in the **Restaurant** row. The super admin can do everything.

| Action | Permission on the Staffs form |
|---|---|
| Open the Restaurant Page, the categories and the menu items | Restaurant → **View** |
| **New Category**, **New Menu Item** | Restaurant → **Create** |
| **Save Changes** on the Restaurant Page, **Edit**, dragging into a new order, the **Active** / **Inactive** button | Restaurant → **Edit** |
| **Del** on a category or a dish | Restaurant → **Delete** |

## Problems and fixes

### Why is a dish not on the website?

Check these in order: the dish is **Active**; its category is **Active**; and the restaurant page itself is **Active**.

### Why is a whole section missing from the menu?

The category is inactive, or none of its dishes is active. A category with nothing to show is left out.

### Why is no price shown for a dish?

Either **Price** is empty, or **Show price on menu** is unticked. In the list such a dish shows a dash or the **Price hidden** badge.

### Why is a featured dish not in Chef's Featured Selection?

The selection shows at most six dishes. Untick **Featured** on others to make room. The dish must also be active.

### Why does the restaurant page give "page not found"?

**Active** is unticked on the Restaurant Page. Tick it and click **Save Changes**.

### Why did dishes disappear after I deleted a category?

Deleting a category deletes its dishes with it. The confirmation says so. They cannot be brought back and have to be typed in again.

### Why can't I drag a dish into another category?

Dragging only changes the order inside one category. Change the **Category** on the dish's form.
