---
title: FAQ
group: Content
order: 60
icon: bi-question-circle
summary: The questions and answers shown to visitors on the website.
access: route:admin.faqs.index
pages: admin.faqs.*
---

## What it is for

FAQ stands for "frequently asked questions". Here you keep the questions guests ask again and again, each with its answer, so the website can answer them for you.

You find it in the sidebar under **Content → FAQ**. The page is titled **FAQ Management**.

## Where the questions appear on the website

Questions are shown wherever a **FAQ Section** block has been placed in the [Page builder](doc:page-builder). In the block's settings you choose one category or all of them, and the most questions it may show. The block shows **active** questions only, lowest **Sort Order** first. If no question fits, the block is left out of the page.

## The list of questions

![The list of questions with the category buttons and one row marked](shot:faq-list)

1. **New FAQ** opens an empty form.
2. The category buttons: **All**, **Booking**, **Hotel**, **Restaurant**, **Conference**, **Finance** and **General**. Click one to see only its questions.
3. **Search…** looks in the text of the questions.
4. The question, with the start of its answer under it.
5. **Order**: the position on the website. The lowest number comes first.
6. **Status**: **Active** or **Inactive**.
7. **Edit** opens the form. **Del** removes the question.

The list shows 20 questions per page.

::: if route:admin.faqs.store | route:admin.faqs.update "Add or change a question"
## How to add or change a question

1. Click **New FAQ**, or **Edit** on a row.
2. Fill in the form and click **Create FAQ**, or the save button when you change one.

![The question form with its fields marked](shot:faq-form)

1. **Question / Title**: required, at most 500 characters.
2. **Answer / Description**: required. It is shown as plain text, with your line breaks. Do not type HTML code, even though the hint under the box mentions it: the code would appear on the website as typed.
3. **Category**: required. Pick the one the question belongs to. The list of categories is fixed.
4. **Sort Order**: lower = appears first.
5. **Active**: switch it off to keep the question off the website. On a new question this is not saved at present: create it, then open it with **Edit**, switch **Active** off and save.
:::

::: if route:admin.faqs.destroy "Delete a question"
## How to delete a question

1. Click **Del** on the row and confirm **Delete this FAQ?**.

It is removed for good. To hide it and keep it, switch **Active** off instead.
:::

## Who can do it

Permissions are ticked per person under **System → Staffs**, in the **FAQ** row. The super admin can do everything.

| Action | Permission on the Staffs form |
|---|---|
| Open the list, filter, search | FAQ → **View** |
| **New FAQ** | FAQ → **Create** |
| **Edit** | FAQ → **Edit** |
| **Del** | FAQ → **Delete** |

## Problems and fixes

### Why is a question not on the website?

Check these in order: the question is **Active**; the page has a **FAQ Section** block; the block's category is the question's category, or all; and the block's largest number of questions is high enough to reach it.

### Why has the whole FAQ section gone from a page?

The block is left out when it has nothing to show: every question of its category is inactive or deleted.

### Why are the questions in the wrong order?

They follow **Sort Order**, lowest first. Give each question of a category its own number.
