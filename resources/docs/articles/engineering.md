---
title: Engineering
group: Engineering
order: 10
icon: bi-tools
summary: Report what is broken, repair it, and keep the history, parts and warranty of every machine.
access: route:admin.engineering.work.index | route:admin.engineering.report.create
pages: admin.engineering.*
---

## What it is for

Engineering keeps one record for every machine the hotel looks after: an air conditioner in a room, a water filter in the kitchen, the router at reception. You use it to:

- tell Engineering that something is broken, with photos;
- see what is still to be done, and what is due for a regular check;
- write down what was repaired, which part was used and what it cost;
- know when a warranty still covers a repair, before you pay for a new part.

It is in the sidebar under **Engineering**: **Work list**, **Machines**, **Needs details** and **Engineering setup**. You only see the pages you may use. If you may only report problems, you see one entry, **Report a problem**.

| Word | What it means |
|---|---|
| **Machine** | One thing the hotel looks after, usually in a room or a named place. Its history stays with it when it is moved. |
| **Part** | Something fitted inside a machine, such as a fan motor. |
| **Piece** | One unit bought for Engineering that is still in stock. |
| **Job** | One reported problem, or one regular check. |

::: if route:admin.engineering.report.create "Report a problem"
## How to report a problem

Open **Report a problem**. The quickest way is the button at the top of every screen, beside **Help**:

![The Report a problem button beside Help at the top of the Daily Sheet](shot:engineering-report-button)

1. **Report a problem**. It opens the form in a window over the page you are on, so what you were doing is not lost. On a narrower window the button shows the tools picture only.

![The Report a problem window open over the Daily Sheet](shot:engineering-report-popup)

1. The form, the same as the one described below.
2. The cross closes the window without sending, and so does **Cancel**.

When you press **Send to Engineering** the window closes and **Problem reported. Sent to Engineering.** shows. You stay on the page you were on.

The other ways in:

- the sidebar entry **Report a problem** (when you may only report);
- the gold **Report a problem** button on the **Work list** and on **Machines**;
- **Report a problem** on a machine's page, which fills in the room and the machine for you;
- **Report a problem** at the top of the [guest panel](doc:sheet-guest-panel) on the Daily Sheet, which fills in the room.

The buttons open the same window over the page; the sidebar entry opens the form as a page. On the **Work list**, **Machines** and a machine's page, the page is loaded again after you send, so the new job shows.

![The Report a problem form filled in, with two photos added](shot:engineering-report)

1. The sidebar entry somebody sees who may only report problems, such as the front desk.
2. **Room or place**: click it and type a room number or the name of a place to search. The list starts with what is not a room: **Somewhere else…** to type a new place, then the places used before. The rooms follow, by building.
3. **Machine**: the machines in that room or place, then the machines with no room or place set, marked **no place set**. Choose **Something not listed** when the thing is not there.
4. **Kind of problem**: pick one from the list.
5. **What is wrong?**: what you see or what the guest said. You must fill it in when the kind is **Other**.
6. **Who noticed it?**: **A guest told the front desk** or **Staff**.
7. **Photos**: drag them onto the box, or press **choose files**. You can add several, several times over. Press the cross on a picture to take it off. Photos are optional: JPG, PNG, WebP or HEIC, up to 10 MB each, 10 at a time.
8. **The room cannot be sold until this is fixed**: only shown when you chose a room.
9. **Send to Engineering**.

The message **Sent to Engineering.** tells you it worked. The job is now on the Work list. If the hotel has set an email address for new problems, it is emailed there too.

### What the "cannot be sold" box does

If you tick it, the room is blocked on the [Daily Sheet](doc:daily-sheet) with the reason **Engineering:** followed by the kind of problem. It is freed by itself when the job is finished or cancelled, and no other Engineering job still needs it.

The room is **not** blocked, and you are told why, when:

- a guest is staying in it, or has it reserved on the Daily Sheet;
- it is already blocked for another reason. That block is left as it is, and Engineering never removes it.

The problem is reported in both cases.
:::

::: if route:admin.engineering.work.index "The work list"
## The work list

![The Work list with open problems, checks that are due and a warranty ending soon](shot:engineering-work)

1. Four figures. **Problems open**, and how many rooms cannot be sold. **Regular checks due**, and how many are overdue. **Warranties ending** in the coming days. **Details needed**: new purchases waiting for details. If you have **Edit**, click it to open them.
2. **All**, **Problems** or **Regular checks**: what the list shows.
3. One reported problem: where, which machine, what, who reported it and how long ago. Click the row to open the machine. When no machine is named, the row opens the **Finish the job** form.
4. **Finish** writes down the repair. The red cross next to it cancels the report.
5. A regular check that is due, with **Done**. **Overdue** is in red.
6. **Warranties ending soon**: machines and parts whose warranty runs out soon, with the supplier. Have them looked at while the supplier still has to repair them.
7. **Report a problem**.

Open problems are listed first, the newest at the top. Then the checks, the most overdue first.

The **Warning** column says:

- **Same problem as** a date: the same kind of problem was repaired on this machine before. Point at it, or press **Finish**, to read whether a warranty still covers it. The kind **Other** never counts.
- **Warranty ends in** so many days: the machine is still covered, but not for long.

A check shows on the list a few days before it is due. The number of days is set in **Engineering setup**, like the warranty warning.
:::

::: if route:admin.engineering.jobs.finish "Finish a job"
## How to finish a job

Press **Finish** on the Work list or on the machine's page.

![The Finish the job form with a warning about an earlier repair](shot:engineering-finish)

1. The warning. It says when the same problem was repaired before, which part was fitted, until when it is under warranty and which supplier to ask. Read it before you buy anything.
2. **Reported**: where, which machine, the problem, who reported it and their photos.
3. **What was done?** You must fill it in.
4. **Photos** of the finished work, if you want.
5. **Part used**: **None**, a piece from Engineering stock, or **Something else…**.
6. **Cost** of the repair. Only shown with **See costs**.
7. **Done by**: your name is filled in. Change it if somebody else did the work.
8. **Paid by**: **The hotel** or **Supplier, under warranty**.
9. **Save to history**.
10. **Cancel the report**, if there is nothing to repair.

The parts:

- **A piece from stock** is taken out of stock when you save, and is listed in the machine's **Parts fitted** with its own warranty. Only pieces whose details are filled in are listed. The line under the box says how many are still waiting.
- **Something else…** is for a part that was not in stock. Type **Part**, and if you know them **Serial number** and **Warranty (months)**.

After saving, a room blocked for this job is freed.

Without **See costs** there is no **Cost** box, and the job is saved with no cost.
:::

::: if route:admin.engineering.jobs.cancel "Cancel a report"
## How to cancel a report

1. Press the red cross on the Work list, **Cancel report** in the machine's history, or **Cancel the report** on the Finish form.
2. Say **Why is it cancelled?**, for example reported twice.
3. Press **Cancel the report**. **Keep it** closes the box without changing anything.

The report stays in the history, marked **cancelled**. A room it blocked is freed.
:::

::: if route:admin.engineering.machines.index "The machines"
## The machines

![The Machines list with the status of each machine](shot:engineering-machines)

1. Search by room, machine or serial number. Make, model and the name of a place also work.
2. **In rooms and places**, **Still in stock** (pieces not yet used) or **Retired**. Press **Filter**. **Clear** goes back.
3. One machine: where it is, its name and serial number, make and model, warranty and next check. Click the row to open it.
4. Its status (see the table below).
5. **Add a machine**.
6. **Report a problem**.

| Status | What it means |
|---|---|
| **Problem open** | A reported problem is not finished yet. |
| **Check overdue** | The day of the regular check has passed. |
| **Check due** | The regular check is due within the next days. |
| **Working** | Nothing is waiting. |
| **In stock** | A piece that has not been used yet. |
| **Needs details** | A piece in stock that still lacks make, serial number or warranty. |
| **Retired** | No longer in use. |

**Warranty until** shows a date, **Ended**, **None** (there is no warranty) or a dash (not known).
:::

::: if route:admin.engineering.machines.show "A machine's page"
## A machine's page

![The page of an air conditioner with its history, part fitted and regular check](shot:engineering-machine)

1. Warnings: the same problem as before, or a warranty about to end.
2. **About this machine**: where it is, type, make and model, serial number, where and when it was bought, warranty. With **See costs** you also see the price.
3. **Edit** changes these details.
4. **Move** puts it in another room or place, or gives it one for the first time.
5. **History**: everything done to it, open problems first, then the newest. Photos are marked **reported** or **after**.
6. **Finish** (or **Cancel report**) for an open problem.
7. **Parts fitted**, with the serial number, the day it was fitted and its warranty. **Undo fitting** takes back a part recorded by mistake.
8. **Regular check**.
9. **Retire**.
10. **Report a problem** on this machine.

Click a part to open its own page. The **History** tab at the top, next to the machine's name, shows who changed what; it needs the **History** tick.

When the machine was bought through purchasing and you may see bills, the bill is linked under **Bill**. This also needs **See costs**.
:::

::: if route:admin.engineering.machines.create "Add a machine"
## How to add a machine

Use this for machines the hotel already has. Things you buy come in through purchasing (see below).

Press **Add a machine** on the Machines page.

![The Add a machine form](shot:engineering-add-machine)

1. **Room or place (optional)**: where it is. Click it and type to search. Leave it on **No room or place** for equipment that is not in one place, or when you do not know yet. It then shows as **No place set**, can be chosen on a report from any room, and can be given a place later with **Move**.
2. **Type**, such as Air conditioner or Water filter. You must fill it in.
3. **Serial number**, or tick **No serial number**.
4. **Price**. Only shown with **See costs**.
5. **Warranty (months)**: 0 means none. Leave it empty if you do not know. **Warranty starts**: empty means the day it was bought.
6. **Check every**: for machines that must be looked at without anyone reporting. Choose 1, 3, 6 or 12 months. **Next check**: leave it empty to start counting from today.
7. **Add the machine**.
:::

::: if route:admin.engineering.machines.update "Change a machine and its regular check"
## How to change a machine or its regular check

- To change the details, press **Edit** on the machine's page, change the boxes and press **Save**.
- To set or change the regular check, choose **Check every** and **Next check** in the **Regular check** box and press **Save**. Every machine in use can have one, with or without a place; a piece still in stock cannot.
:::

::: if route:admin.engineering.machines.check "Mark a regular check as done"
## How to mark a regular check as done

Press **Done** on the Work list, or **Mark as done** on the machine's page.

![The Regular check done form for a water filter machine](shot:engineering-check-done)

1. **What was done?** You can leave it empty.
2. **Photos**, if you want.
3. **Cost**. Only shown with **See costs**.
4. **Done by**.
5. **Paid by**.
6. **Save to history**.

The next check is counted from the day you save, not from the day it was due. A check done late moves the next one later.
:::

::: if route:admin.engineering.machines.move "Move a machine or put a piece into use"
## How to move a machine

1. On the machine's page press **Move**.
2. Choose **Move it to**: a room, a place, or **Somewhere else…**.
3. Press **Move**. Its history and parts go with it.

A part fitted in a machine moves with that machine. You cannot move it on its own.

## How to put a piece from stock into use

On the piece's page press **Put into use**. The button shows once its details are filled in.

![The Put into use box](shot:engineering-put-into-use)

1. **Where does it go?** Choose a machine (the piece becomes a part of it), a room or a place.
2. One is taken out of Engineering stock.
3. **Put into use**.

You can also pick the piece under **Part used** when you finish a job.

## How to undo a fitting recorded by mistake

Press **Undo fitting** next to the part, or on the piece's page, and confirm.

- A piece from stock goes back into Engineering stock, with its details.
- A part typed by hand is removed. It was never in stock.

The repair stays in the history. You cannot undo the fitting of a piece that has parts in it, or that was moved, reported or checked since it was put into use.
:::

::: if route:admin.engineering.machines.retire "Retire a machine"
## How to retire a machine

1. On the machine's page press **Retire**.
2. Add a **Note** if you like, for example broken beyond repair.
3. Press **Retire**.

It leaves the lists for good. Its history is kept, and you find it under **Retired** on the Machines page.

A machine with an open job cannot be retired: finish or cancel the job first. A piece still in stock is not retired either; take it out with a **Wastage** entry in [Stock entries](doc:stock-entries).
:::

## Things bought for Engineering

Parts and machines you buy are received like any other goods, into the **Engineering** stock location. For an item with **Keep a warranty record for each piece** ticked (see [Items](doc:inventory-items)), every unit gets its own record.

Make, model and warranty can be typed on the purchase order, when it is approved, or after delivery (see [Purchase orders](doc:purchase-orders)). Serial numbers are filled in after delivery. A piece cannot be used until it has its make, its warranty and a serial number (or **No serial number**).

::: if route:admin.engineering.details.index "Needs details"
## Needs details

![The Needs details list](shot:engineering-details-list)

1. One line per item and delivery: how many pieces, the stock entry that brought them, the supplier and what is already filled.
2. What is still **Missing**.
3. **Fill in** opens the form.

![The details form for three televisions](shot:engineering-details-form)

1. **Make**.
2. **Model**.
3. **Warranty (months, 0 for none)**.
4. **Warranty starts**: the day of delivery unless you change it.
5. The serial number, one box for each piece.
6. **No serial number**, if the piece has none.
7. **Later** goes back without saving.
8. **Save**.

You can save what you have now and add the rest later. The pieces stay on the list until everything is in.
:::

::: if route:admin.engineering.setup.index "Engineering setup"
## Engineering setup

![Engineering setup with the kinds of problem and the warning days](shot:engineering-setup)

1. **Kinds of problem**: the list people choose from when they report. One per line. Keep at least one.
2. **Warranty ending (days before)**: how early a warranty is warned about, 0 to 365. It starts at 30.
3. **Regular check due (days before)**: how early a check shows on the list, 0 to 90. It starts at 7.
4. **Email each new problem to**: the address of whoever is responsible for repairs. Leave it empty to send nothing. It starts empty.
5. **Save**.

The email says where the problem is, which machine, what is wrong, who reported it and when, and how many photos there are, with a button that opens the Work list. It shows no costs. It goes out through the hotel's usual email account, and you can see what it looks like under **System → Email Design**. A regular check falling due sends nothing. If the email cannot be sent, the problem is still saved.
:::

## Stock, rooms and suppliers

- A stock count or a bar sheet changes the quantity in stock, not the list of pieces.
- Taking a piece out of Engineering with an issue, a transfer or a wastage entry removes the newest unused pieces from the list.
- You cannot reverse the delivery of a piece that is in use, and a **Fitted in a room** stock entry cannot be reversed.
- A room, floor or building with machines in it cannot be deleted. Move the machines first.

## Who can do it

Permissions are ticked on the [Staffs](doc:staff) form, in the **Engineering** group. Nobody has any of them until ticked; a super admin always does.

![The Engineering row of the permissions on the Staffs form](shot:engineering-permissions)

1. **View**, **Create**, **Edit**, **Delete** and **History**.
2. **Report a problem**: this tick works on its own. It puts the **Report a problem** button at the top of every screen, does not open the work list or the machines and shows no costs. It is the one for the front desk.
3. **See costs**.
4. **Engineering setup**.

| To | You need |
|---|---|
| Report a problem | **Report a problem** |
| See the Work list, the machines, their history and photos | **View** |
| Add a machine | **Create** |
| Change a machine, move it, put a piece into use, undo a fitting | **Edit** |
| Finish a job, mark a regular check as done | **Edit** |
| Fill in details under **Needs details** | **Edit** |
| Retire a machine, cancel a report | **Delete** |
| See prices and repair costs, type the cost of a repair, see bills (bills also need the right to open purchase attachments) | **See costs** |
| Change the kinds of problem, the warning days and the email address | **Engineering setup** |

## Problems and fixes

### Why did no email arrive about a new problem?

Check the address in **Engineering setup**, and look in the junk or spam folder. Only new reports are emailed, not regular checks. If it still does not arrive, the hotel's email account needs checking by whoever looks after the settings.

### Why could a photo not be uploaded?

The message names the photo. That photo and the ones after it were not saved; the report or the repair itself was. Photos must be JPG, PNG, WebP or HEIC, up to 10 MB each.

### Why was the room not blocked?

A guest is staying in it or has it reserved, or it was already blocked for another reason. The message after sending says which. Block it later from [Buildings & Rooms](doc:buildings-rooms) if you need to.

### Why is a piece not in the "Part used" list?

Its details are not complete. Fill them in under **Needs details**. A piece that has been used already is not listed either.

### Why is there no "Done" button for a machine?

It has no regular check. Choose **Check every** in the **Regular check** box of its page.

### Why does it say the check was already saved?

Somebody else saved it, or you pressed the button twice. The history shows the check.

### Why can I not undo a fitting?

The piece was moved, reported or checked since it was put into use, or parts were fitted in it.

### Why does the number of pieces differ from the stock count?

A count changes the quantity only. It cannot know which piece is missing. Retire a piece that is gone once it has been put into use; for a piece still in stock use a **Wastage** entry.
