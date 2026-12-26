---
title: Pages
group: Content
order: 30
icon: bi-file-earmark
summary: The extra pages of the website, such as About us, house rules or the privacy policy.
access: route:admin.pages.index
pages: admin.pages.*
---

## What it is for

A page is a simple page of the website with a title and a text: an "About us" page, the house rules, a privacy policy. Here you write these pages, hide them and remove them.

You find it in the sidebar under **Content → Pages**.

The home page and the contact page are not in this list. They are built in the [Page builder](doc:page-builder).

## Where a page appears on the website

- Every **active** page has its own address, which ends with the page's **Slug**.
- Every active page is listed at the bottom of the website, in the footer, under **Information**. The order follows **Sort Order**, lowest number first.
- An inactive page is not in the footer, and opening its address gives "page not found".

To put a page into the top navigation of the website, add a link to it in [Menus](doc:menus).

## The list of pages

![The list of pages with one row marked](shot:pages-list)

1. **New Page** opens an empty form.
2. **Slug**: the last part of the page's web address.
3. **Active**: **Active** pages are on the website, **Inactive** pages are hidden.
4. **Sort**: the position in the footer. The lowest number comes first.
5. The row buttons: **Edit** opens the form. **Builder** opens the page in the block builder (a tick on the button means the page already uses it). The eye opens the page on the website in a new tab, for active pages only. **Delete** removes the page.

::: if route:admin.pages.store | route:admin.pages.update "Add or change a page"
## How to add or change a page

1. Click **New Page**, or **Edit** on a row.
2. Fill in the form and click **Create Page** or **Update Page**.

![The page form with its fields marked](shot:pages-form)

1. Two tabs: **Page Details** and **SEO**. The **SEO** tab works the same on every form. See "How to fill in the SEO tab" in [Blog](doc:blog).
2. **Title**: the heading of the page.
3. **Slug**: the last part of the web address. It is filled in from the title while you type and may not be left empty. Accented letters are left out while it fills in, so check it. Spaces and special characters are cleaned up when you save.
4. **Content (Rich Text)**: the text of the page, required. The toolbar gives headings, bold, italic, lists and links.
5. **Sort Order**: lower number = appears first in the footer.
6. **Active (visible on website)**: untick to hide the page from visitors.
7. **Update Page** (or **Create Page**) saves. **Cancel** goes back without saving.
8. **Preview** opens the page on the website in a new tab. It is there when you change an existing page.

The form also has **Meta Title** and **Meta Description**. They are saved with the page, but the website does not use them. To set what search engines show, fill in the **SEO** tab.

The **Show in navigation** tick is kept with the page but does not change where the page is listed: every active page is in the footer.

Changing the **Slug** of a page changes its address. Links to the old address stop working, including links you made in [Menus](doc:menus). Typing in **Title** of an existing page also rewrites the slug: to correct a title without changing the address, change the title first and then type the old slug back.
:::

::: if route:admin.builder.savePage "Build a page from blocks"
## How to build a page from blocks

For a page that needs more than text (pictures side by side, a gallery, a call-to-action band), click **Builder** on its row. The page opens in the block builder, which is explained in [Page builder](doc:page-builder).

Once a page has been saved in the builder, the website shows its blocks and no longer the **Content** text of the form. There is no switch to go back. The title, slug, **Active** tick and **SEO** tab of the form keep working.
:::

::: if route:admin.pages.destroy "Delete a page"
## How to delete a page

1. Click **Delete** on the row and confirm **Delete this page?**.

The page and its SEO details are removed for good. A link to it in [Menus](doc:menus) is not removed with it: delete that link yourself. To hide a page for a while, untick **Active** instead.
:::

## Who can do it

Permissions are ticked per person under **System → Staffs**, in the **Pages** row. The super admin can do everything.

| Action | Permission on the Staffs form |
|---|---|
| Open the list, open a page in the builder to look | Pages → **View** |
| **New Page** | Pages → **Create** |
| **Edit**, and **Save** in the builder of a page | Pages → **Edit** |
| **Delete** | Pages → **Delete** |

## Problems and fixes

### Why does my page give "page not found"?

The page is **Inactive**, or its **Slug** was changed and you are using the old address. Open the page, tick **Active (visible on website)**, and check the slug.

### Why does the website not show the text I typed in Content?

The page was saved in the builder. From then on the website shows the builder blocks. Click **Builder** on the row and change the text there.

### Why does saving a page end in an error page?

Another page probably has the same slug. Two pages cannot share an address. Go back and type a different **Slug**.

### Why is there no eye button on a row?

The eye is only shown for active pages, because an inactive page cannot be opened on the website.

### Why is a page I do not want in the footer listed there?

Every active page is listed under **Information**. The **Show in navigation** tick does not change this. The only way to take a page out of the footer is to make it inactive, which also hides the page itself.
