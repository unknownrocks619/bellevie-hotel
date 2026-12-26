---
title: Device approvals
group: System
order: 70
icon: bi-pc-display
summary: Approve or reject a colleague's new computer, phone or browser before they can sign in with a username.
access: super
pages: admin.device-approvals.*
---

## What it is for

Colleagues who sign in with a **username** can only use computers, phones and browsers that a super admin has approved. The first time they sign in from a new one, they wait on a page that says their login is being approved, and a request appears here.

On this page you look at each request, decide whether it really is your colleague, and **Approve** it or **Reject & block** it.

You find it in the sidebar under **System → Device approvals**. Only a super admin can open it. Accounts that sign in with an email address never come here.

You are told about a waiting request in three places: a red number on **Device approvals** in the sidebar, a line **Device waiting for login approval** in the Dashboard's **Needs attention** list, and this page itself.

## The screen at a glance

![The Device approvals page with one request waiting](shot:device-approvals-waiting)

1. **Checks for new requests every 10 seconds**: the page refreshes itself. You can leave it open.
2. One request: who is waiting, and when the request runs out.
3. What is known about the computer. See "How to check a request".
4. **Approve**, with an optional name for the computer on its left.
5. **Reject & block**, with an optional reason on its left.
6. **Recent decisions**: the last 15 approvals, rejections and revocations, with who decided and when.

When nobody is waiting you read **No device is waiting for approval.**

## How to check a request

Before approving, make sure the request comes from your colleague and from where you expect. The safest check is to ask them, in person or by phone: "Are you signing in right now, on which computer?"

The card helps you compare:

- **Person**: the name, username and job title of the account.
- **Asked**: the date and time of the request. **asked N times** means this browser has asked before, for example after a request ran out.
- **Public IP**: the internet address the request came from, as seen by the hotel's server. Requests from inside the hotel normally share the same address.
- **Browser**: the browser and system, for example Chrome on Android, and whether it is a phone.
- **User agent**: the full technical name the browser sends.
- **Reported by the browser**: timezone, screen size, pixel ratio, platform, language, processor cores, memory and internal address. These come from the browser itself and can be faked, so treat them as hints. The name of the computer is never available to a web page.
- **Same browser**: shown when this very browser is already approved for another person, which is normal on a shared desk computer.
- **Their devices**: how many computers this person already has approved.

Be careful when the request arrives at an odd hour, from an address or a country you do not expect, or when your colleague says they are not signing in.

## How to approve a computer

1. Optionally type a name in **Name this computer**, for example "Front desk PC 2". It helps you recognise the computer later on the Staffs page. Up to 100 characters.
2. Click **Approve**.

You read that the person can sign in from this device now. Their waiting page moves on by itself and they are signed in: they gave their 6-digit code before the page opened.

The approval is kept in that browser for about two years. It covers that one browser only: another browser on the same computer needs its own approval.

## How to reject a computer

Reject only when you believe the request does not come from your colleague. Rejecting blocks the whole account, on every computer.

1. Optionally type a **Reason**, up to 250 characters. It is shown on the person's account.
2. Click **Reject & block**.
3. Confirm the question **Reject this device? … will be blocked until you unblock them.**

You read **Rejected. … is blocked until you unblock them on the Staffs page.** The person sees **Your account is blocked** and cannot sign in anywhere.

Afterwards, open the account under **System → Staffs**. Give it a new password and a new 6-digit code if someone else may know them, then unblock it. See [Staff and permissions](doc:staff).

If you simply do not know the request, and it is not urgent, you can also leave it: it runs out by itself and nothing is blocked.

## Requests that ran out

A request stays open for 30 minutes. After that it moves to the list **Ran out in the last day**, for your information, and the colleague's page reads **The request ran out** with a button **Ask again**. Pressing it makes a new request, which appears among the waiting ones like any other (the oldest is listed first).

A person can have at most 5 requests waiting at the same time.

## How to take a computer away again

This is done on the person's account, not here: open **System → Staffs**, edit the person, and use the red cross beside the computer or **Revoke all** on the **Sign-in code and devices** card. A revoked computer shows in **Recent decisions** as **Revoked**.

## Who can do it

| Action | Who |
|---|---|
| Open **Device approvals**, approve, reject | Super admin only |
| Revoke a computer, unblock an account, renew a code | Super admin only, under **System → Staffs** |
| Ask for approval | Anyone with a username account, by signing in |

## Problems and fixes

### Why is nothing waiting although my colleague says they are?

Their request ran out after 30 minutes, or they have not got past the password and their 6-digit code yet. Ask them to click **Ask again** or to sign in again, and watch the page: it checks every 10 seconds. Also check that their account uses a username: email accounts are never listed here.

### Why does my colleague keep having to ask again on the same computer?

The approval is stored in the browser. It is lost when the browser's cookies are cleared, in a private window, or when they use another browser. Ask them to use the same normal browser window each time.

### Why can't I approve a request in "Ran out in the last day"?

That list is for information only. Ask the colleague to click **Ask again**; the new request appears among the waiting ones with its **Approve** button.

### I rejected by mistake. How do I undo it?

Open **System → Staffs**, edit the person and click **Unblock** on the **Sign-in code and devices** card. Then ask them to sign in again and approve the new request.

### Why does it say "Same browser"?

That browser is already approved for another username. On a desk computer shared by several colleagues this is expected: each of them still needs their own approval on it.

### Why was the person asked for approval although I approved them last week?

Either the browser lost its approval (see above), or the computer was revoked on the Staffs page. Check **Recent decisions**.

### Why is the red number in the sidebar still there?

It counts the requests still waiting. It goes when each one is approved, rejected or has run out, and refreshes by itself about every half minute.
