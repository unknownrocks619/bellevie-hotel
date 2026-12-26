---
title: Page builder and contact page
group: System
order: 10
icon: bi-grid-1x2
summary: Build the home page, the contact page and other pages of the website from ready-made blocks.
access: route:admin.builder.editHome | route:admin.builder.editContact | route:admin.builder.editPage
pages: admin.builder.*
---

## What it is for

The page builder puts a page of the website together from ready-made blocks: a large picture with a heading, a row of rooms, guest quotes, a photo gallery, a map and so on. You add blocks, put them in order and fill in each block's settings. No technical knowledge is needed.

The same builder is used in three places:

- **System → Page Builder** builds the **home page** of the website.
- **System → Contact Page** builds the **contact page**.
- **Content → Pages**, button **Builder** on a row, builds that page. See [Pages](doc:pages).

The builder fills the whole screen and has no sidebar. Use the arrow at the top left to leave it.

## The builder screen

![The page builder with the list of blocks, the page in the middle and the settings on the right](shot:page-builder-editor)

1. The back arrow leaves the builder. From the home page and the contact page it leads to the settings, from another page to that page's form.
2. **Preview** opens the page on the website in a new tab. It shows the last saved version.
3. **Save** stores the page and puts it on the website at once.
4. **Blocks**: every kind of block you can add. Click one to add it at the bottom of the page.
5. The page itself, as a pile of block cards from top to bottom. Each card shows a rough picture of the block, not its exact look on the website.
6. The buttons of a block: move up, move down, hide, duplicate and delete. On the far left of the card is a handle for dragging.
7. **Block Settings**: the settings of the block you clicked.

Beside the title, a short text shows the state of your work: **● Unsaved changes**, **Saving…** or **✓ Saved**.

::: if route:admin.builder.saveHome | route:admin.builder.saveContact | route:admin.builder.savePage "Change and save a page in the builder"
## How to add a block and fill it in

1. In **Blocks** on the left, click the kind of block you want. It is added at the bottom of the page and selected.
2. Fill in **Block Settings** on the right.
3. Move the block to its place (see below).
4. Click **Save**.

![A selected Testimonials block and its settings](shot:page-builder-settings)

1. The selected block has a coloured frame.
2. Its settings. Every kind of block has its own: texts, pictures, colours, how many items to show.

For a picture, click **Choose from Library** in the settings, click a picture and then **Use Image**.

Several blocks have a height setting for each screen size (phone, tablet, laptop, desktop), so the page also looks right on a phone.

## How to move, hide, copy or remove a block

- **Move**: click **Move Up** or **Move Down** on the card, or drag the card by its handle.
- **Hide**: click the eye. The block is not shown on the website and is put out of sight in the builder. A bar at the top of the page counts the hidden blocks: click it to see them, each with a **hidden** badge, and click a block's eye to show it again.
- **Copy**: click **Duplicate**. A copy with the same settings is placed in the page.
- **Remove**: click **Delete**. The block is removed from the page at once, without a question.

Nothing changes on the website until you click **Save**.

## How to save, and how to undo a mistake

Click **Save**, or press Ctrl+S. The text beside the title changes to **✓ Saved**.

The builder has no undo button. If you deleted a block by mistake and have not saved yet, reload the page in your browser: the builder opens again with the last saved version, and everything since then is lost.

The builder does not warn you when you leave with unsaved changes. Look for **● Unsaved changes** before you click the back arrow.

A page cannot be saved with no blocks at all.
:::

## The blocks

| Block | What it shows on the website |
|---|---|
| **Hero Banner** | A full-width picture with a heading, a line of text and buttons. Usually the first block. |
| **Hero Image Slider** | Several large pictures shown as a slider. |
| **About Section** | A picture beside a text, with a button. |
| **Split Content** | A picture and a text side by side. |
| **Why Choose Us** | A row of short strong points, each with an icon. |
| **Rooms Grid** | Cards of the active rooms. Settings: featured rooms only, cards per row, price and description. **Max Rows to Show** has no effect at present: every matching room is shown. |
| **Testimonials** | Guest quotes from [Testimonials](doc:testimonials), as a grid or a slider. |
| **Gallery** | Pictures from the [Gallery](doc:gallery). Settings: how many pictures, columns, and a category. Type the category exactly as it is written in the Gallery, or leave it blank for all. |
| **FAQ Section** | Questions from [FAQ](doc:faq). Settings: one category or all, how many. |
| **Events & Conferences** | Entries from [Events](doc:events). Settings: coming only, featured only, one type. |
| **Events & Conference Intro** | An introduction text for events and conferences. |
| **Text Block** | A free text. Headings, lists, links and new paragraphs need HTML codes: a new line alone does not show on the website. |
| **Call to Action** | A band with a heading and a button, on a colour, a picture or a video. |
| **Parallax Section** | A full-width band over a picture or a video, with up to three buttons. |
| **Video Block** | A video from YouTube or Cloudinary, whose address you paste, with a title. |
| **Embed / Map** | Something from another website, for example a Google map. You paste the embed code that the other website gives you. |
| **Contact Info** | The hotel's contact details. Leave **Show Contact Form** off: messages sent from that form do not arrive. For a form, use **Contact — Form**. |
| **Floating Button** | A button that stays fixed on the screen while the visitor scrolls. |
| **Divider** | A line, dots, an ornament, a wave or just empty space between two blocks. |
| **Columns (Row)** | One to four columns side by side, with other blocks inside them. |
| **Contact — Page Header**, **Contact — Form**, **Contact — Hotel Info**, **Contact — Quick Links** | The four parts of the contact page. See below. |

Blocks that show rooms, testimonials, gallery pictures, questions or events take them from their own sections. You do not type them again here: change them there and every page that shows them follows.

::: if route:admin.builder.editHome "The home page"
## The home page

Open **System → Page Builder**. The title reads **Home Page Builder**.

As long as the home page has never been saved in the builder, the website shows a standard home page that cannot be changed here. The first **Save** replaces it with your blocks.
:::

::: if route:admin.builder.editContact "The contact page"
## The contact page

Open **System → Contact Page**. The title reads **Contact Page Builder**. The first time, the page is filled with its four standard blocks:

- **Contact — Page Header**: the heading of the page.
- **Contact — Form**: the form visitors write to the hotel with. Each message that is sent becomes a lead under [Leads](doc:leads).
- **Contact — Hotel Info**: address, phone, email and times. These come from the settings. See [General settings](doc:settings-general).
- **Contact — Quick Links**: links to book a room, see the rooms and check availability.

You may add other blocks around them, for example an **Embed / Map** block with a map, move them, hide them, or place them inside a **Columns (Row)** block. But all four must stay on the page. If one is missing, **Save** is refused and the message names the missing blocks.
:::

## Who can do it

Permissions are ticked per person under **System → Staffs**. The super admin can do everything.

| Action | Permission on the Staffs form |
|---|---|
| Open the builder of the home page or the contact page | Page Builder (Home & Contact) → **View** |
| **Save** the home page or the contact page | Page Builder (Home & Contact) → **Edit** |
| Open the builder of a page from **Content → Pages** | Pages → **View** |
| **Save** a page from **Content → Pages** | Pages → **Edit** |

Someone with **View** only can open the builder and try things out, but **Save** is refused.

## Problems and fixes

### Why does Save fail on the contact page?

One of the four contact blocks was deleted. The message lists which, with slightly different names: **Contact Hero** is **Contact — Page Header**, **Contact Form** is **Contact — Form**, **Contact Info** is **Contact — Hotel Info** (not the block called **Contact Info**) and **Contact Quick Links** is **Contact — Quick Links**. Add it again from **Blocks** on the left, then save. If you do not want visitors to see a block, hide it with the eye instead of deleting it.

### Why does Save fail with an empty page?

A page needs at least one block.

### Why does Preview not show my changes?

**Preview** opens the website, and the website only has what was saved. Click **Save** first, then **Preview**. A page from **Content → Pages** that is not **Active** shows a not found page until you make it active.

### Why is a block missing on the website although it is in the builder?

It may be hidden: click the bar that counts the hidden blocks, click the eye on the block and save. Blocks that take their content from elsewhere can also be empty: a **FAQ Section** with no active question of its category, or an **Events & Conferences** block with nothing to show (it starts set to coming entries only), is left out.

### Why did my changes disappear?

The builder was left or reloaded before **Save**. It does not warn about unsaved changes.

### Why does a Gallery, Testimonials or FAQ block show too few items?

The block's own settings limit how many items it shows and, for **Gallery** and **FAQ Section**, from which category. Click the block and raise the number; for **Gallery** clear the category, for **FAQ Section** choose **all**. The items must also be active in their own section.

### Why does the website no longer show the text of a page from Content → Pages?

The page was saved in the builder. From then on the website shows the blocks. See [Pages](doc:pages).
