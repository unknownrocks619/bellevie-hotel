---
title: Blog
group: Content
order: 10
icon: bi-file-text
summary: Write, publish and remove the news posts of the website. Also explains the picture chooser and the SEO tab used across Content.
access: route:admin.blog.index
pages: admin.blog.*
---

## What it is for

The blog is the news section of the hotel website. Each post has a title, a text, a category and a picture. Here you write posts, publish them and take them down.

You find it in the sidebar under **Content → Blog**.

Two parts of the post form are used on other screens as well: the picture chooser and the **SEO** tab. They are explained once, in this article.

## Where a post appears on the website

- The **Blog** page of the website lists every **Published** post, newest first, nine per page.
- Each published post has its own page. Its address ends with the post's **Slug**.
- Each category has its own page with the published posts of that category.
- At the bottom of a post, up to three other published posts of the same category are offered.

A **Draft** post is nowhere on the website. Opening its address gives "page not found".

## The list of posts

![The list of blog posts with the New Post button, the search box and one row marked](shot:blog-list)

1. **New Post** opens an empty post form.
2. **Search:** filters the posts on screen as you type. The list comes 15 posts at a time, newest first. Older posts are on the page numbers under the table, and the search does not look there. Click a column heading to sort the posts on screen.
3. The title of the post. The line under it is made from the title; the real web address is the **Slug** in the post form. Click the title to read the post inside the admin, without changing anything.
4. **Status**: **Draft** (not on the website), **Published** (on the website) or **Archived** (not on the website).
5. **Featured**: whether **Featured Post** is ticked on the post.
6. **Edit** opens the post form. **Delete** removes the post.

The **Published At** column shows when the post was published for the first time.

::: if route:admin.blog.store | route:admin.blog.update "The post form"
## The post form

The same form is used for a new post and for changing one.

![The post form with every field marked](shot:blog-form)

1. Two tabs: **Post Details** (the post itself) and **SEO** (how it looks in search engines, see below). When you change an existing post, a second row of tabs above may show **History** with every change made to this post.
2. **Title**: required.
3. **Slug**: the last part of the post's web address. It is filled in from the title while you type.
4. **Excerpt**: a short summary. It is shown on the blog list of the website and is used as the description for search engines when the **SEO** tab is empty.
5. **Content (Rich Text)**: the text of the post, required. The toolbar gives headings (**Normal**, **Heading 1** to **3**), bold, italic, underline, strike-through, numbered and bulleted lists, a link, a quote, a code block and a button that clears the formatting of the selected text.
6. **Category**: the topic of the post. The list comes from [Blog categories](doc:blog-categories).
7. **Status**: **Draft** or **Published**.
8. **Featured Image**: the picture of the post. See "How to choose a picture".
9. **Featured Post**: marks the post as featured, in the list here and with a **Featured** badge on the website's blog page.
10. **Update Post** (or **Create Post** on a new post) saves. **Cancel** goes back to the list without saving.
:::

::: if route:admin.blog.store "Write a new post"
## How to write a new post

1. Click **New Post**.
2. Type the **Title**. The **Slug** fills in by itself. On a new post the slug is always made from the title, whatever you type into the slug box.
3. Write the **Excerpt** and the **Content**.
4. Choose a **Category** and a **Featured Image**.
5. Leave **Status** on **Draft** while you are still working. Choose **Published** to put the post on the website straight away.
6. Click **Create Post**. You return to the list.
:::

::: if route:admin.blog.update "Change or publish a post"
## How to change a post

1. In the list, click **Edit** on the post.
2. Change what you need and click **Update Post**.

Be careful with the **Title** of a post that is already published: typing in **Title** rewrites the **Slug**, and the slug is the web address. A link that someone saved to the old address stops working. To correct a title without changing the address, change the title first and then type the old slug back into **Slug**.

## How to publish a post or take it down

1. Open the post with **Edit**.
2. Set **Status** to **Published** to put it on the website, or to **Draft** to take it down.
3. Click **Update Post**.

The publishing date is set the first time a post is published. Taking a post down and publishing it again keeps the first date, so its place in the order does not change.
:::

::: if route:admin.blog.destroy "Delete a post"
## How to delete a post

1. In the list, click **Delete** on the post.
2. Confirm **Delete this post?**.

The post and its SEO details are removed for good. Its picture stays in the media library. If you only want the post off the website, set it to **Draft** instead.
:::

## How to choose a picture

Every picture field in the admin works the same way: the **Featured Image** of a post, the **Guest Avatar** of a testimonial, the **Dish Photo** of a menu item and so on. Anyone who can open the form can use it.

The field shows the chosen picture as a small preview, or **No image selected**. Under it are two buttons:

- **Upload New** opens the upload window. You can take a file from your computer, give a web address or use the camera. The uploaded picture is chosen at once and is also kept in the media library for next time.
- **Media Library** opens every picture that has been uploaded before.

![The Media Library window with one picture selected](shot:blog-media-library)

1. **Search by filename…** narrows the pictures. The library shows 24 pictures per page.
2. Click a picture to select it. Click it again to unselect it. Most fields take one picture. A field such as the **Image Gallery** of the conference hall takes several.
3. The number of pictures you selected.
4. **Insert Selected** puts the picture into the form. **Cancel** closes the window without choosing.

The picture is only saved with the record when you save the form itself.

To use another picture, choose a new one in the same way. In a field that takes one picture, the new one replaces the old one; in a field that takes several, it is added to them.

## How to fill in the SEO tab

The **SEO** tab decides how the page looks in search engines such as Google and when someone shares its link. You find the same tab on blog posts, on [Pages](doc:pages), on the items of [Menus](doc:menus) and on [Rooms](doc:rooms). All its fields are optional.

![The SEO tab with its fields and the search preview](shot:blog-seo)

1. **SEO Title**: the title shown in search results, at most 70 characters. The counter beside it shows how many you have used. Leave it empty to use the title of the post or page.
2. **Meta Description**: the two lines of text under the title in search results. Aim for 160 characters or fewer. On a blog post the **Excerpt** is used when this is empty.
3. **Meta Keywords / Tags**: words that describe the page, separated by commas.
4. **Social / OG Image**: the picture shown when the link is shared on social media or in a chat. A wide picture of 1200 × 630 works best. On a blog post the **Featured Image** is used when this is empty.
5. **Search Preview** shows roughly how the result will look while you type.

The tab is saved together with the rest of the form. When a record has SEO details, a green tick shows on the **SEO** tab.

If you empty the three text fields and the record has no social picture, the old texts are kept. Leave at least one field filled to replace them.

The **Remove current SEO image** button under the picture does not remove it at present: it saves the form and keeps the picture. To change the social picture, choose another one.

## Who can do it

Permissions are ticked per person under **System → Staffs**, in the **Blog** row. The super admin can do everything.

| Action | Permission on the Staffs form |
|---|---|
| Open the list, search, read a post inside the admin | Blog → **View** |
| **New Post** | Blog → **Create** |
| **Edit**, publish, take down | Blog → **Edit** |
| **Delete** | Blog → **Delete** |
| Use **Upload New** and **Media Library** on a form | Everyone who can open the form |

## Problems and fixes

### Why is my post not on the website?

Its **Status** is **Draft** or **Archived**. Only **Published** posts are shown. Open the post, set **Status** to **Published** and click **Update Post**.

### Why did the address of a post change?

Someone typed in the **Title** while editing. That rewrites the **Slug**, which is the address. Type the old slug back into **Slug** and save.

### Why did the slug I typed on a new post not stay?

On a new post the slug is always made from the title. Save the post, open it again with **Edit** and type your slug there.

### Why did an Archived post become a Draft?

The **Status** list of the form only offers **Draft** and **Published**. When you open an archived post and save it, it is saved with the status the form shows, which is **Draft**. Neither status is on the website, so visitors see no difference.

### Why is the picture still there after I clicked the red × and saved?

The red × only empties the field on the screen. A post keeps the picture it had when no new one is sent. To change the picture, choose another one. The same is true for testimonials, events, the restaurant page and menu items.

### Why does Upload New say that Cloudinary is not configured?

The pictures are stored with an outside picture service, and its connection has not been set up for this site. Ask the person who set up the system. **Media Library** still works for pictures that were uploaded before.

### What does ticking Featured Post do?

The post carries a **Featured** badge in the list here and on the blog and category pages of the website. It does not move the post to the top.

### Why does saving a post end in an error page?

Another post probably has the same slug, for example because both have the same title. Two posts cannot share an address. Go back and change the title of the new post, or, on an existing post, change the **Slug**.
