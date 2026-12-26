---
title: Settings: Security
group: Settings
order: 120
icon: bi-shield-lock
summary: reCAPTCHA against bots, two-factor sign-in for the admin panel, and the copy and screenshot protection of guest data.
access: settings:security
---

## What it is for

**Security** has three protections:

- **Google reCAPTCHA** keeps automated programs (bots) out of the website's forms and the admin sign-in.
- **Two-factor sign-in** asks everyone for a code from their phone as well as their password.
- **Protect guest data in the admin panel** stops staff from copying, printing or taking screenshots of admin pages.

You find it under **System → Settings → Security**. How the Settings page and its save bar work is explained in [Settings: General](doc:settings-general).

![The Security section, with the reCAPTCHA key fields shown](shot:settings-security)

1. **Google reCAPTCHA**: the switch and the two keys. The key fields only appear while the switch is on.
2. **Ask for a code from an authenticator app**: the two-factor switch. The pill at the top of the card says **Off**, or **On** with how many people have set it up.
3. **Remember a device for**: the number of days.
4. **Block copying**.
5. **Blur the page**.

## What each setting changes

### Enable Google reCAPTCHA

When it is on, these forms show Google's **I'm not a robot** box, and cannot be sent until it is ticked:

- the booking form of the website,
- the contact form of the website,
- the conference enquiry form of the website,
- the sign-in page of the admin panel.

It only works when the switch is on and both keys are filled in. With the switch on and a key missing, the forms behave as if it were off.

- **Site key (public key)** and **Secret key (client secret)** come from Google. Open the **Google reCAPTCHA Admin Console** (the link under the fields), register the hotel's website, and choose **reCAPTCHA v2** with the **"I'm not a robot" Checkbox**. Google then shows the two keys.

### Ask for a code from an authenticator app

When it is on, signing in to the admin panel needs the password and a 6-digit code from an authenticator app on the person's phone, such as Google Authenticator or Microsoft Authenticator. It applies to everyone who signs in with an email address, super admins included.

- When you save with the switch on, everyone who is signed in, you included, is asked for a code on their next admin page. Those who have not set up an app yet first scan a QR code with their phone. People who are not signed in are asked the next time they sign in.
- The card then shows how many active users have set the app up, for example **On · 3 of 8 set up**. The total also counts username accounts, which never set up the app. The other email accounts are asked at their next admin page.
- If someone loses their phone, they can sign in with one of the recovery codes they were given at set-up, or a super admin resets their two-factor sign-in on the person's Staffs form. After a reset the person sets it up again at their next sign-in.
- When you switch it off, nobody is asked for a code any more.

People who sign in with a username do not use the authenticator app. They have their own 6-digit code and approved devices: see [Device approvals](doc:device-approvals).

How signing in with a code works for each person is described in [Signing in and your account](doc:signing-in).

### Remember a device for

When someone enters a code, they can tick **Remember this device**. That browser then skips the code for this many days.

- The number can be from 0 to 90. It is 15 until someone changes it.
- **0** means the code is asked at every sign-in, and the tick box is not offered.
- A remembered device is forgotten early when the person changes their password, or clicks **Forget remembered devices** under **My Account**.

### Block copying

Applies to staff only, never to super admins. When it is on:

- Text on admin pages cannot be selected or copied, and the right-click menu is off.
- Admin pages cannot be printed, the stock count sheet included. The separate print pages, such as proformas, invoices, company statements, hand-over and housekeeping lists and purchase orders, can still be printed.
- Typing, selecting and pasting inside form fields still work.

Staff who have the permission **Copy, print & screenshot** are not blocked.

### Blur the page

Applies to staff only, never to super admins. When it is on, an admin page turns blurred:

- when a screenshot shortcut starts (Cmd+Shift on a Mac, the Windows key, Alt, PrintScreen). It stays blurred until the person clicks the page;
- when the tab or the window is not the active one, until the person comes back to it;
- while the browser's developer tools are open. The shortcuts that open them are blocked too.

It cannot catch everything: a plain PrintScreen key, a screen recorder or a phone camera cannot be noticed by a website.

Staff who have **Copy, print & screenshot** are not affected.

Both switches are on until someone turns them off.

::: if route:admin.settings.update "Change the security settings"
## How to switch reCAPTCHA on

1. Get the two keys from Google as described above.
2. Open **System → Settings → Security** and click the **Enable Google reCAPTCHA** switch. The key fields appear.
3. Paste the **Site key** and the **Secret key**.
4. Click **Save settings**.
5. Before you sign out, check that it works: open the admin sign-in page in another browser or a private window. The **I'm not a robot** box must appear and let you sign in. If it does not, come back to your signed-in window and switch reCAPTCHA off or correct the keys.

To switch it off, click the switch again and save. The keys stay saved for next time.

## How to switch two-factor sign-in on

1. Have your own phone with an authenticator app ready: you will be asked first.
2. Tell your colleagues beforehand, so that they have an app installed.
3. Click the **Ask for a code from an authenticator app** switch.
4. Set **Remember a device for** to the number of days you want.
5. Click **Save settings**. Your next admin page asks you to scan the QR code, or only for a code if you have set the app up before.

To switch it off, click the switch again and save.

## How to change the copy and screenshot protection

1. Click **Block copying** or **Blur the page** to switch each on or off.
2. Click **Save settings**.

To free one person from both, do not switch them off for everyone: tick **Copy, print & screenshot** for that person on the Staffs form. See [Staff and permissions](doc:staff).
:::

## Who can do it

| Action | Permission on the Staffs form |
|---|---|
| See the Security section | Settings → **View** and Settings sections → **Security** |
| Change and save it | Settings → **Edit** as well |
| Reset a person's two-factor sign-in | Super admin, on the person's Staffs form |
| Copy, print and take screenshots while the protection is on | **Copy, print & screenshot**, in the Guests row |

## Problems and fixes

### Why can nobody sign in since reCAPTCHA was switched on?

The keys are wrong, or they belong to another website or another type of reCAPTCHA. The sign-in page then answers **Please verify that you are not a robot.** to everyone. Someone who is still signed in must open Security and switch reCAPTCHA off or correct the keys. This is why you test in a second browser before signing out. If nobody is signed in any more, the person who looks after the server has to switch it off.

### Why does the "I'm not a robot" box not appear?

The switch is on but one of the keys is empty, so reCAPTCHA is not active. Fill in both keys and save.

### Why can't I see the key fields?

They only appear while **Enable Google reCAPTCHA** is switched on.

### Why was I asked to scan a QR code straight after saving?

Two-factor sign-in applies to you too, from your next page. Scan the code with your authenticator app and type the 6-digit code it shows.

### A colleague has lost their phone. How do they sign in?

With one of the recovery codes they were given when they set the app up. Without one, a super admin opens the person on the Staffs page and clicks **Reset two-factor**. At the next sign-in the person scans a new QR code with the new phone.

### Why is a colleague asked for a code every time?

**Remember a device for** is 0, or the person does not tick **Remember this device**, or they use a private window, which forgets it when closed. Changing the password also ends it.

### Why can't a staff member copy text or print a page?

**Block copying** is on. Give that person **Copy, print & screenshot** on the Staffs form if they need it for their work.

### Why does the page go blurred?

**Blur the page** is on and the person pressed a key that can start a screenshot, moved to another tab or window, or opened the developer tools. Click the page, or come back to the tab, to see it again.

### Why is a super admin never blocked or blurred?

The protection is for staff. Super admins are always left out.
