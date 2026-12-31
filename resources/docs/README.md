# Admin docs: how to add or update an article

The articles staff read at `/admin/docs` live in `articles/<name>.md`, their pictures in `screenshots/<id>.webp`.
`<name>` is the address (`/admin/docs/<name>`). Never put real guest, company or staff data in either.

## When a feature changes

1. Change the article about that screen in the same piece of work. To find it, open the screen and press **Help**, or look
   for the screen's route name in the `pages:` lines.
2. A new screen needs a new article, or a `pages:` entry in an existing one. A new button with its own permission goes in
   its own `::: if` block, so people without the permission see a locked line.
3. Retake the pictures from the made-up demo hotel, never the real database (`tools/docs-screenshots/README.md`):
   `node tools/docs-screenshots/demo.mjs reset`, then `... demo.mjs serve`, then in a second window
   `node tools/docs-screenshots/capture.mjs <shot file>`. Look at every picture: a moved button can leave a mark in the wrong place.
4. Run `tests/Feature/Admin/DocsTest.php`. It checks the gates, the links, the pictures and that every menu page has help.

## Front matter

```
---
title: Daily Sheet
group: Client Sheet
order: 10
icon: bi-grid-3x3-gap
summary: Who is in which room today, and everything you do for a guest.
access: route:admin.sheet.index
pages: admin.sheet.index, admin.sheet.stays.*
---
```

- `group`: `Getting started`, `Rooms`, `Reservations`, `Client Sheet`, `Report and Analytics`, `CRM`, `Content`, `Inventory`, `Engineering`, `System`, `Settings` (the order of the index).
- `order`: position inside the group.
- `access`: who sees the article at all (a gate, below). `any` = every signed-in user.
- `pages`: route names (`*` allowed) whose header help icon opens this article. Optional.
- One line per key, no quotes.

## Gates (the same checks as the admin itself)

| Gate | True when |
|---|---|
| `any` | signed in |
| `route:admin.sheet.payments.store` | `User::canRoute()` says the person may use that route (preferred: it is what the buttons use) |
| `perm:sheet.kpi_money` | `User::hasPermission()`, for ticks that have no route of their own |
| `super` | super admin |
| `history:sheet` | may read that module's History |
| `settings:pricing` | may open that section of Settings |
| `card:lead.view` | may do that on a Settings → Statuses card (`lead`, `room`, `payment`) |

`a | b` = either one, `a & b` = both.

## Parts only some people may see

```
::: if route:admin.sheet.refunds.store "Refund a payment"
## Refund a payment
…steps and pictures…
:::
```

The quoted label is required: someone without the permission sees only the label and the permission's name, not the text or
the pictures. Blocks may be nested. Put each action that has its own permission in its own block.

## Pictures and links

- `![What the picture shows](shot:sheet-overview)`: the picture `screenshots/sheet-overview.webp`. It is only served to
  someone who can see the article and the block it sits in. Every numbered red mark on the picture must be explained in a
  numbered list right under it, in the same order.
- `[Day Close](doc:day-close)`: a link to another article (plain text for someone who cannot see it).

## Shape of an article

1. `## What it is for` and where it sits in the menu (sidebar group → page).
2. The main screenshot and its numbered list.
3. One `## How to …` section per action (add, edit, delete and every other button), numbered steps, every field, filter and
   status explained, and how each figure is calculated.
4. `## Who can do it`: a table of action → permission as it is named on the Staffs form.
5. `## Problems and fixes`: `### Why …?` questions, each answered from the real rules in the code.

## Writing style

For hotel staff, not developers. Short sentences, "you", the exact words on the screen in **bold**. No route names, code,
table names or file names. Do not describe anything you have not confirmed in the code or on the demo screens.
