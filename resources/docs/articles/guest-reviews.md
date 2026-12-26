---
title: Guest reviews
group: Rooms
order: 40
icon: bi-star
summary: Read the reviews guests leave after their stay, and publish, hide or delete them.
access: route:admin.reviews.index
pages: admin.reviews.*
---

## What it is for

After a stay, a guest can rate it from 1 to 5 stars and write a few words. This page collects those reviews. A new review is never shown on the website by itself: someone here has to publish it first. Published reviews appear under **Guest Reviews** on the page of the room the guest stayed in, with the room's average rating.

You find it in the sidebar under **Rooms → Guest Reviews**. The number beside the menu entry is the number of reviews awaiting approval.

## How a review reaches this page

Reviews come from bookings. Once a booking is checked out, the booking page offers three ways to ask the guest (see [One booking](doc:booking-page)):

- **Send thank-you & review email**: the email carries a button and a QR code.
- **Show review QR to guest**: a QR code on your screen that the guest scans at the desk.
- **Copy review link**: a link you can send any other way.

The guest opens the form, picks the stars, and can add a title and a comment. Each booking has one review. If the guest opens the link again and changes the review, it goes back to **Awaiting approval**, even if it was published before. The link stops working when the booking is cancelled or marked as a no-show.

## The screen at a glance

![The Guest Reviews page](shot:guest-reviews-list)

1. The figures for all reviews: **Average rating**, **Total reviews**, **Awaiting approval**, **Published**, and the **Rating breakdown** with the number of reviews for each star count. These always cover every review, whatever you filter below.
2. The filters.
3. The stars the guest gave.
4. The status of the review.
5. Who wrote it, their email, when, how they reached the form (**Email button**, **QR code in email**, **QR shown at front desk** or **Shared link**) and the booking reference. The reference opens the booking if you may see bookings.
6. The buttons for this review.

Between the stars and the last line you read the room, the review's title and its comment. A review without text says **No comment, rating only.** If the room has since been deleted, the room reads **Room removed**.

The newest review is on top, 20 on a page.

### The three statuses

| Status | What it means |
|---|---|
| **Awaiting approval** | New, or changed by the guest. Not on the website. |
| **Published** | Shown on the room's page and counted in the room's average there. |
| **Hidden** | Kept here but not on the website. |

## How to find a review

1. Type in the search box: part of the guest's name, the email, the booking reference, or words from the comment.
2. Or pick a status under **All statuses**, a room under **All rooms**, or a star count under **Any rating**.
3. Click **Filter**. **Clear** appears beside it and shows everything again.

::: if route:admin.reviews.status "Publish or hide a review"
## How to publish or hide a review

- Click **Publish** to put the review on the room's page. You read **Review published.**
- Click **Hide** to take it off the website, or to keep an unwanted review from ever appearing. You read **Review hidden.**

A published review has no **Publish** button and a hidden one has no **Hide** button. You can switch between the two as often as you like. The text of a review cannot be edited here.
:::

::: if route:admin.reviews.destroy "Delete a review"
## How to delete a review

1. Click the red bin on the review.
2. Confirm **Delete this review permanently?**

The review is gone for good. The guest can write a new one with the same link. If you only want it off the website, use **Hide** instead.
:::

## Who can do it

Permissions are ticked per person under **System → Staffs**, in the **Guest Reviews** row. The super admin can do everything.

| Action | Permission on the Staffs form |
|---|---|
| Open the page, search and filter | Guest Reviews → **View** |
| **Publish** and **Hide** | Guest Reviews → **Edit** |
| Delete | Guest Reviews → **Delete** |
| See the guest's full email address | Guests → **See emails & phone numbers** |
| Open the booking from its reference | Bookings & Calendar → **View** |

## Problems and fixes

### Why is a review not on the website?

Only **Published** reviews are shown. Click **Publish**. A room's page shows its 12 newest published reviews.

### Why did a published review go back to Awaiting approval?

The guest changed it. Every change by the guest needs to be published again.

### Why is the email address shown with dots?

You do not have the permission **See emails & phone numbers**. Search still finds the review if you type the whole email address.

### Why are there no reviews at all?

Reviews only arrive after you ask for them. On a checked-out booking, use **Show review QR to guest** or **Send thank-you & review email**.

### Why does the average here differ from the one on the room's page?

**Average rating** on this page counts every review of every room, whatever its status. A room's page only counts the published reviews of that room.
