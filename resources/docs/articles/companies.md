---
title: Companies
group: System
order: 40
icon: bi-buildings
summary: The client companies that stays are billed to: their details, how they are invoiced, their tax exemption, and the account page that shows everything done with them.
access: route:admin.companies.index
pages: admin.companies.*
---

## What it is for

A company is a client organization that pays for its people's stays: a business, an NGO, an embassy, a ministry. **Companies** holds each one's legal details and billing contact, and decides how it is invoiced: stay by stay, or together in one collated invoice for a period.

Once a company exists, you can choose it on a booking, on a check-in and on a lead. Its account page then gathers everything done with that client in one place: leads, stays, invoices, payments and documents.

You find it in the sidebar under **System → Companies**.

Related screens:

- [Company statements](doc:company-statements): what each company owes on the Daily Sheet, and settling it.
- [Invoices](doc:invoices): the invoices themselves, and making a collated invoice.
- [Leads and enquiries](doc:leads): enquiries of a company.

## The screen at a glance

![The Companies list](shot:companies-list)

1. **New company** adds one. **Invoices** next to it opens the Invoices screen.
2. Alerts for companies whose collated invoice is **due** or **overdue**, with the number of stays waiting.
3. The tabs: **All**, **Individual**, **Collated** and **Collated + individual**, the three ways of invoicing.
4. The search box (name, legal name or tax number) and the filter **Active**, **Inactive** or **All**. The list opens on active companies only.
5. One company. Click the row or **Open** for its account page.
6. **Collation**: where the company's collated invoicing stands.

| Column | What it shows |
| --- | --- |
| **Company** | The name, and under it the legal name, tax number and city. A coloured label shows the financial status when it is not **Up to date**. |
| **Invoicing** | **Individual**, **Collated** or **Collated + individual**. **Inactive** marks a company that is switched off. |
| **Stays this month** | Bookings of the company with a check-in this month. |
| **Balance due** | What is still unpaid on the company's checked-out bookings. |
| **Collation** | **Up to date**, **Due** or **Overdue**, with the month collated up to and the day the invoice is due by. **Not collated** for a company invoiced stay by stay. |

The list is in alphabetical order, 25 companies on a page.

::: if route:admin.companies.create "Add a company"
## How to add a company

1. Click **New company**.
2. Type the **Name**. It is required and must not be used by another company.
3. Fill in what you have: **Legal name** (as it should be printed on invoices), **Organization type**, the tax number, **RCCM**, **ID Nat.**, **Address**, **City** and **Country**.
4. Under **Billing contact**, enter the **Contact person**, **Email** and **Phone**, and in **Notes** anything the accounts team should know, such as a purchase order number to quote.
5. Under **Invoicing**, choose how the company is invoiced (see the next section).
6. Click **Add company**.

The company's account page opens. Opening that page needs the permission to edit companies.

A company can also be created from a lead: see [Leads and enquiries](doc:leads) and [One lead](doc:lead-page).
:::

## The three ways of invoicing

| Choice | What happens after a stay is checked out |
| --- | --- |
| **Individual invoices** | Each stay is invoiced on its own. |
| **Collated only** | Stays go into a queue and are billed together, once for the period. |
| **Collated and individual** | Each stay can be invoiced on its own or queued, and the company also gets a collated invoice for the period. |

For the two collated choices, two more fields appear:

- **Collated invoice due by**: a day of the month from 1 to 28. With 5, November's collated invoice is due by 5 December. The company is shown as **Due** from the 1st of the month and **Overdue** after this day, as long as bookings checked out up to the end of last month are not collated yet. Daily Sheet stays do not count here. If you leave it empty, day 5 is used.
- **Last collated up to**: the last month already billed. Fill it in only for a company that was billed outside the system before; otherwise leave it empty. Once the company has a collated invoice, the system keeps this month up to date itself and only a super admin can correct it.

**Contractual amount** is the amount agreed in the company's contract. Leave it empty if there is none.

::: if route:admin.companies.edit "Open a company's account page"
## The account page

![A company's account page on the Overview tab](shot:companies-account)

1. **Edit details** opens the form. **New lead** next to it starts a lead with this company already filled in.
2. The figures: **Revenue this year**, **Balance due**, **Stays**, **Waiting** and **Last stay**.
3. The tabs: **Overview**, **Timeline**, **Leads** and **Details**.
4. **Where this client is**: the steps of the relationship, from the first contact to payments. A tick means done, a number means not done yet or still running, an exclamation mark means something is overdue. Click a step to see what is behind it.
5. The collation notice: up to date, due or overdue, with the last collated invoice.
6. **Account health**: the client's financial status.
7. The tax exemption certificate.
8. **Recent stays**: the latest bookings and Daily Sheet stays, each with what is still due or **Paid**.

Between them, **Insights** charts the revenue of the last six months by check-out month, **In the collation queue** lists the stays waiting for the collated invoice, and **Recent invoices** lists the latest invoices.

The labels under the name show whether the account is active, the financial status, the tax exemption, the organization type and the way of invoicing.

### How the figures are worked out

The account page counts both kinds of stay: bookings and Daily Sheet stays.

- **Revenue this year**: checked-out stays that left this year. For a booking, the invoiced amount, or the booking total when it has no invoice. For a Daily Sheet stay, its billed total.
- **Balance due**: what is still unpaid on checked-out bookings and on the company's Daily Sheet stays (guests still in the house included), with the number of stays not fully paid.
- **Stays**: stays with an arrival date in this month, and from 1 January on. Bookings still to come and cancelled ones are counted too.
- **Waiting**: stays in the collation queue, and next to it the checked-out bookings that are neither invoiced nor queued.
- **Last stay**: the most recent arrival that is not in the future. Cancelled bookings and no-shows are left out.

The **Balance due** in the companies list counts bookings only, so it can be lower than the figure on the account page.

### The Timeline tab

**Everything with this client**, newest first, grouped by month: leads, proformas, calls and emails, stays, invoices, payments and documents. Click a chip to see one kind only. A line opens its record when you are allowed to see it; kinds you may not see are left out altogether. The page shows the newest 120 lines, and at most 60 of each kind: use the chips to go further back in one kind.

### The Leads tab

Every lead linked to this company, with its enquiry, status, value, owner and next follow-up. You see the tab if you may open leads, and only the leads you are allowed to see. A lead is linked by picking the company in the lead's **Organization** field.
:::

::: if route:admin.companies.update "Edit a company"
## How to edit a company

![The Details tab: company, billing contact, invoicing and tax exemption](shot:companies-details)

1. **Company**: names, organization type, tax and registration numbers, address. The **Active** switch is at the top right.
2. **Billing contact**: who receives the invoices, and notes for the accounts team.
3. **Invoicing**: the way of invoicing, the contractual amount and the collation fields.
4. The tax exemption switch.
5. **Save company**.

Steps:

1. Open the company and click **Edit details**, or the **Details** tab.
2. Change the fields.
3. Click **Save company**.

The **Organization type** you set here is what new leads for this company start with.

### Switch a company off

Turn **Active** off and save. The company disappears from the pickers on bookings, check-ins and leads, and from the list unless you filter on **Inactive** or **All**. Its past stays and invoices are untouched. Turn it on again at any time.
:::

::: if route:admin.companies.financial-status & route:admin.companies.edit "Set the client financial status"
## How to set the financial status

1. On the **Overview** tab, find **Account health**.
2. Under **Client financial status**, choose **Up to date**, **Minor delay** or **Dispute / credit hold**.
3. Click **Save**.

The status is a label set by staff. It shows on the account page and, when it is not **Up to date**, next to the company's name in the list, so that colleagues see it before agreeing to more credit. It does not block anything by itself. When a collated invoice is overdue and the status is still **Up to date**, the card suggests **Minor delay**.
:::

## Tax exemption

Only a company can be exempt from tax, never a private guest. For its stays and leads to be invoiced without tax, two things are needed: the **Exempt** switch and the exemption certificate. A booking or a lead must then also be marked tax exempt itself (see [One booking](doc:booking-page)); Daily Sheet stays of such a company are invoiced without tax automatically.

::: if route:admin.companies.update "Mark a company as exempt"
1. On the **Details** tab, turn on **Exempt** in the tax exemption card.
2. Click **Save company**.

Legal name, tax number and address are optional, but they are printed on the invoice when filled in.
:::

::: if route:admin.companies.tax-document & route:admin.documents.store "Add the exemption certificate"
1. On the **Overview** tab, in the exemption certificate card, click **Add the certificate**. A document named "Tax exemption certificate" with the company's name is created in the **Tax exemption** category.
2. On the document's page that opens, upload the certificate as a PDF.
3. Click **Mark as completed**: a certificate needs no signature.

See [Documents and signing](doc:documents) for the document's page.
:::

The card then reads **In order**. Until the certificate has its PDF, it reads **Not yet usable** and says what is missing. A company that is not marked exempt reads **Not exempt**.

::: if route:admin.companies.destroy & route:admin.companies.edit "Delete a company"
## How to delete a company

1. Open the company and go to the **Details** tab.
2. At the bottom, click **Delete company** and confirm.

The company leaves the list and the pickers. Its invoices and the bookings list keep the company's name, but the page of a booking no longer shows it. Stays that were waiting in its collation queue go back to normal individual billing. The name becomes free for a new company.

For a client that simply stopped coming, switch **Active** off instead: the account page and its history stay available.
:::

## Who can do it

| Action | Permission on the Staffs form |
| --- | --- |
| See the list | Companies → View |
| Add a company | Companies → Create |
| Open the account page, edit, switch on or off, mark exempt | Companies → Edit |
| Set the financial status | Companies → Set client financial status, with Edit |
| Add the exemption certificate | Companies → Edit and Documents → Create |
| Delete a company | Companies → Delete, with Edit |
| See the Leads tab, start a lead from the account page | Leads & Enquiries → View, and Create for **New lead** |
| Use **Collate now** | Invoices → View and Generate collated invoices |

What the Timeline shows follows your other permissions: leads, bookings or the Daily Sheet, invoices, transactions and documents each appear only if you may open that screen.

## Problems and fixes

### Why does it say "A company with this name already exists."?

Another company has exactly this name. Search the list with the filter on **All**: it may be inactive. Use that one, or give the new company a different name.

### Why can't I open a company from the list?

The account page needs Companies → Edit. With View alone you see the list but no **Open** button.

### Why does the collation day refuse my number?

"Pick a day between 1 and 28 (every month has it)." Days 29 to 31 do not exist in every month.

### Why can't I change "Last collated up to"?

The company has a collated invoice, so the system keeps this month itself. A super admin can correct it. It also cannot be set later than the current month.

### Why is the company still charged tax although it is exempt?

Look at the exemption certificate card on the **Overview** tab. **Not yet usable** means the certificate is missing or has no PDF. Add it, upload the PDF, and try the invoice or proforma again. If the card reads **In order**, check that the booking or the lead itself is marked tax exempt.

### Why is a company missing when I try to choose it on a booking or a lead?

It is switched off. Open it from the list with the filter on **Inactive** and turn **Active** on.

### Why does the list show a smaller balance than the account page?

The list counts unpaid checked-out bookings only. The account page also counts the company's Daily Sheet stays. For the full picture of the Daily Sheet side, see [Company statements](doc:company-statements).

### Why does it say "This company already has its exemption certificate."?

A certificate with a PDF is already on file. Open it from the certificate card. To replace it, upload a new version of the PDF on the document's page.
