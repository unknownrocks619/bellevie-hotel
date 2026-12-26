---
title: Blog categories
group: Content
order: 20
icon: bi-tags
summary: The topics that blog posts are sorted into.
access: route:admin.blog-categories.index
pages: admin.blog-categories.*
---

## What it is for

A blog category is a topic such as hotel news or food. Every post of the [Blog](doc:blog) can be put into one category.

You find it in the sidebar under **Content → Blog Categories**.

On the website each category has its own page that lists its published posts, with the category's description at the top. The blog page offers one button per active category. At present those buttons only highlight the choice and the blog page still lists every post; a category's own page shows only its posts.

## The list of categories

![The list of blog categories with one row marked](shot:blog-categories-list)

1. **New Category** opens an empty form.
2. **Posts**: how many posts are in the category, drafts included.
3. **Status**: **Active** or **Inactive**.
4. **Edit** opens the form. The eye opens the category's page on the website in a new tab. **Delete** removes the category.

::: if route:admin.blog-categories.store | route:admin.blog-categories.update "Add or change a category"
## How to add or change a category

1. Click **New Category**, or **Edit** on a row.
2. Fill in the form and click **Create Category** or **Update Category**.

![The category form](shot:blog-categories-form)

1. **Name**: required, at most 100 characters. Two categories cannot have the same name.
2. **Slug**: the last part of the category's web address. You cannot type here: it is always made from the name.
3. **Description**: shown at the top of the category's page on the website.
4. **Active**: meant to stop offering the category as a button on the blog page of the website. At present switching it off is not saved, and the category stays **Active**.
5. **Update Category** saves. **Cancel** goes back without saving.

Renaming a category changes its slug, and with it the address of its page. Links to the old address stop working.
:::

::: if route:admin.blog-categories.destroy "Delete a category"
## How to delete a category

1. Click **Delete** on the row and confirm **Delete this category?**.

A category that still has posts cannot be deleted. Move its posts to another category first: open each post in [Blog](doc:blog), choose another **Category** and save.
:::

## Who can do it

Permissions are ticked per person under **System → Staffs**, in the **Blog Categories** row. The super admin can do everything.

| Action | Permission on the Staffs form |
|---|---|
| Open the list | Blog Categories → **View** |
| **New Category** | Blog Categories → **Create** |
| **Edit** | Blog Categories → **Edit** |
| **Delete** | Blog Categories → **Delete** |

## Problems and fixes

### Why can't I delete a category?

You get the message **Cannot delete category with posts. Reassign posts first.** The category still has posts, drafts included. Give each of them another category, then delete.

### Why can't I type in the Slug box?

The slug of a category always follows its name. Change the **Name** to change the slug.

### Why does a name get refused?

Another category already has this name. Choose a different one.
