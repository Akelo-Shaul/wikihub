# WP-FOSS Application — User & Admin Guide

> **Who is this guide for?**
> Everyone who uses this application — from brand-new members receiving their first invite, to
> organisation admins managing their team.  No technical background required.
>

---

## Table of Contents

### For All Users
1. [What Is This Application?](#1-what-is-this-application)
2. [Getting Your Account](#2-getting-your-account)
3. [Signing In](#3-signing-in)
4. [Your Dashboard](#4-your-dashboard)
5. [Working with Links](#5-working-with-links)
6. [Notifications & Announcements](#6-notifications--announcements)
7. [Your Profile & Settings](#7-your-profile--settings)
8. [Submitting Feedback](#8-submitting-feedback)

### For Admins
9. [Your Admin Responsibilities](#9-your-admin-responsibilities)
10. [Inviting & Managing Users](#10-inviting--managing-users)
11. [Creating & Managing Categories](#11-creating--managing-categories)
12. [Category Visibility — Public, Draft & Restricted](#12-category-visibility--public-draft--restricted)
13. [Organisation Settings](#13-organisation-settings)
14. [Link Hygiene — Finding Duplicates](#14-link-hygiene--finding-duplicates)
15. [Exporting & Importing Your Data](#15-exporting--importing-your-data)
16. [Syncing with Google Drive (WikiHub)](#16-syncing-with-google-drive-wikihub)

---

---

# FOR ALL USERS

---

## 1. What Is This Application?

Think of this application as your organisation's **shared bookmarks library**.

Instead of everyone saving links in their own browser — and then struggling to find that one useful resource — everything your organisation uses is stored in one place, neatly organised into folders called **Categories**.

- A **Category** is like a folder. Example: *"HR Resources"* or *"Client Portals"*.
- A **Link** is a URL stored inside a category. Example: *"Staff Leave Form → https://..."*.

Everyone in your organisation sees the same library, so when the admin adds a new link, it immediately appears for all members.

---

## 2. Getting Your Account

### If you were invited by an admin

1. Check your email inbox for a message with the subject **"Welcome to [Organisation Name]"** or **"Your invite has been resent"**.
2. Click the **"Set Up Your Account"** button inside the email.
3. You will land on a page asking you to choose a password.
   - Pick something memorable but secure (at least 8 characters, mix of letters and numbers is ideal).
4. Click **Save Password**.  Your account is now ready — you can sign in.

> **Didn't receive the email?**  Check your spam / junk folder.  If it's not there, ask your admin to resend the invite.

---

### If you are registering a new organisation

1. Open the application in your browser and click **Sign Up**.
2. Fill in:
   - **Username** — a short display name (no spaces).
   - **Email** — your work email address.
   - **Password** — choose a strong one.
   - **Organisation Name** — the name of your company or team.
3. Click **Create Account**.
4. Your registration is sent for review.  A super admin will verify your organisation — you will be notified when it is approved and you can log in.

---

## 3. Signing In

1. Open the application and click **Sign In**.
2. Enter your **email** and **password**, then click **Sign In**.

### Sign in with Google

If your organisation uses Google Workspace, you can sign in with your Google account instead:

1. Click **Continue with Google**.
2. Choose your Google account from the pop-up.
3. You are signed in automatically — no password needed.

> **Locked out?**  After 5 failed sign-in attempts your account is locked for 15 minutes.  Wait and try again, or use the **Forgot Password** link.

### Forgot your password?

1. On the sign-in page click **Forgot Password**.
2. Enter your email address and click **Send Reset Email**.
3. Check your inbox for a reset link and follow the instructions.

> Reset links expire after **10 minutes**.  If yours expired, just repeat the process to get a new one.

---

### If you are forced to change your password

Sometimes an admin resets your password on your behalf (for example, if you are locked out).  When this happens:

- After signing in you will see a pop-up asking you to set a new password.
- You **must** complete this before you can use the application.
- Type your new password, confirm it, and click **Update Password**.

---

## 4. Your Dashboard

After signing in you land on your **Dashboard** — the main screen of the application.

```
┌─────────────────────────────────────────────────────────────────┐
│  [Organisation Logo]  WP-FOSS          🔔  ⚙️  [Sign Out]      │
├─────────────────────────────────────────────────────────────────┤
│  [+ Add Category]  [Browse All]  [Archived Links]              │
├──────────────┬──────────────┬──────────────┬────────────────────┤
│  HR Forms    │  IT Tools    │  Client Hub  │  Finance Docs      │
│  ─────────── │  ─────────── │  ─────────── │  ─────────────     │
│  Leave Form  │  Help Desk   │  Portal A    │  Budget Sheet      │
│  Payslips    │  VPN Setup   │  Portal B    │  Expense Form      │
│  Policy Doc  │  Jira Board  │  Client CRM  │                    │
└──────────────┴──────────────┴──────────────┴────────────────────┘
```

### The category grid

Each coloured card on your dashboard is a **Category**.  Inside each card is a list of links belonging to that category.

- **Click a link** to open it in a new tab.
- **Hover over a link** to reveal action buttons (edit, archive, delete — depending on your role).

### Rearranging your dashboard

You can drag and drop categories to any order you prefer — just click and hold the category header, then drag it to a new position.  Your order is saved automatically.

### Collapsing categories (mobile)

On a phone or tablet, categories are collapsed by default to save space.  Tap the category header to expand or collapse it.

---

### Browsing categories not on your dashboard

Your dashboard only shows categories you have chosen to display.  There may be more categories in your organisation.

1. Click **Browse All** (or the grid/search icon in the toolbar).
2. You will see a list of all categories available to you.
3. Click **Add to Dashboard** on any category to pin it to your main view.

---

## 5. Working with Links

### Opening a link

Click the link title — it opens in a new browser tab.  Simple as that.

### Hover actions

When you hover your mouse over a link, small icons appear on the right:

| Icon | What it does |
|------|-------------|
| ↗ (arrow) | Opens the link in a new tab |
| 📦 Archive | Hides the link without deleting it (it can be restored later) |
| ✏️ Edit | Change the link's title, URL, or description *(admins only)* |
| ↔ Move | Move the link to a different category *(admins only)* |
| ⧉ Duplicate | Copy the link into one or more other categories *(admins only)* |
| 🗑 Delete | Permanently removes the link *(admins only)* |

### Archiving a link

Archiving is like putting a link in storage — it disappears from the main view but is **not** deleted.  This is useful for links that are temporarily not needed.

- To archive: hover over the link and click the **📦** icon.
- To view archived links: click **Archived Links** in the toolbar.
- To restore a link: open Archived Links, find it, and click **Restore**.

---

### Moving a link to another category *(admins)*

1. Hover over the link and click the **↔ Move** icon.
2. A pop-up appears. Select the destination category from the dropdown.
3. Click **Move**.

The link disappears from its current category and appears in the new one.

---

### Duplicating a link *(admins)*

Useful when the same resource belongs in multiple categories.

1. Hover over the link and click the **⧉ Duplicate** icon.
2. A pop-up appears with a checkbox list of all categories.
3. Tick each category you want a copy of the link to appear in.
4. Click **Duplicate to X categories**.

The original link stays where it is; copies are created in the selected categories.

---

## 6. Notifications & Announcements

### The notification bell 🔔

In the top-right corner of the screen you will see a **bell icon**.  If there is a red dot or number on it, you have unread notifications.

Click the bell to open the **Notifications Panel**:
- Each notification shows a short message (e.g., "Your account has been verified").
- Click a notification to mark it as read.
- Use **Mark all read** to clear all at once.

Notifications refresh automatically every 30 seconds — you do not need to reload the page.

---

### Announcement banners

If a super admin has sent a platform-wide message, you will see a **blue banner** at the top of your dashboard.

- Read the announcement.
- Click **×** on the right side of the banner to dismiss it.  Dismissed announcements will not appear again for you, even if other users can still see them.

---

## 7. Your Profile & Settings

Click the **⚙️ gear icon** in the top-right corner to open your Settings page.

### Change your password

1. Go to **Settings → Security**.
2. Enter your current password, then your new password, then confirm the new password.
3. Click **Update Password**.

### Connect Google Drive

Connecting your Google account lets the application automatically sync certain documents to your Google Drive.

1. Go to **Settings → Google Drive**.
2. Click **Connect Google Account** and follow the Google sign-in flow.
3. Once connected, your name or email will appear confirming the connection.

To disconnect, click **Disconnect** on the same page.

---

## 8. Submitting Feedback

Found a bug?  Have a feature idea?  Let the team know.

1. Look for the **Feedback** option in the settings menu or toolbar.
2. Choose a category: **Bug Report**, **Feature Request**, or **General**.
3. Type your message.
4. Click **Send Feedback**.

Your feedback goes directly to the platform administrators.

---

---

# FOR ADMINS

---

## 9. Your Admin Responsibilities

As an **Admin**, you manage your organisation's workspace.  Your extra powers include:

- Inviting new members to your organisation.
- Approving (verifying) new member accounts.
- Creating, editing, and deleting categories and links.
- Setting who can see which categories.
- Resetting user passwords.
- Transferring admin rights to another member.

Admins see an extra toolbar button — **Manage Users** (shield icon) — and have access to **Organisation Settings**.

> **Note:** There is only ever one Admin per organisation.  If you need to hand over admin duties, use the Transfer Admin feature described in [Section 13](#13-organisation-settings).

---

## 10. Inviting & Managing Users

### Opening User Management

Click the **🛡 Manage Users** button in the toolbar.  You will see a table of all members in your organisation.

---

### Inviting a new member

1. Click **Invite User** (top-right of the User Management page).
2. Fill in:
   - **Username** — their display name.
   - **Email** — their work email address.
3. Click **Send Invite**.

The system sends an email to the new member with a **48-hour link** for them to set their password.  Their row will show an **"Invited"** (purple) badge.

> **If the invite email expires or was missed**, find the user in the table, click the **🔁 Resend** button on their row, and a new invite email is sent.

---

### Understanding user status badges

| Badge colour | Meaning |
|-------------|---------|
| 🟣 Invited | Email sent, they haven't set their password yet |
| 🟡 Pending | They signed up themselves and are awaiting your approval |
| 🟢 Verified | Active account — they can sign in |

---

### Verifying a user (approving a sign-up)

When someone registers on your organisation's page themselves, their account starts as **Pending** — they cannot log in until you verify them.

**Verify one user:**
1. Find their row in the Users table.
2. Click the **Verify** button (green tick).

**Verify multiple users at once:**
1. Tick the checkbox on each row you want to verify.
2. A blue action bar appears at the top: **"Verify X selected"**.
3. Click it — all selected accounts are verified in one go.

---

### Resetting a user's password

If a member forgets their password and cannot use the "Forgot Password" flow:

1. Find them in the Users table.
2. Click the **⟳ Reset Password** button on their row.
3. The system sends them a **24-hour reset link** by email.
4. Their account is also flagged to require a new password on next login.

> You never see or set their password yourself — the member chooses their own new password through the link.  If the email fails, a manual link will be shown for you to copy and share.

---

### Changing a user's role

1. Find the user in the table.
2. Use the **Role** dropdown on their row to change between **User** and **Admin**.
3. Changes take effect immediately.

> Removing your own admin role is prevented — use **Transfer Admin** (in Organisation Settings) instead.

---

### Removing a user

1. Find the user in the table.
2. Click the **🗑 Delete** button on their row.
3. Confirm the deletion.

The user's account is permanently removed from your organisation.

---

## 11. Creating & Managing Categories

### Creating a new category

1. On your dashboard, click **+ Add Category**.
2. Enter a **Title** (required) and optionally a **Description**.
3. Click **Create**.

The new category appears on your dashboard immediately and is visible to all members (unless you change its visibility — see next section).

---

### Renaming or editing a category

1. Click the **⋮ (three-dot menu)** in the top-right corner of the category card.
2. Select **Rename**.
3. Update the title and/or description.
4. Click **Save**.

---

### Deleting a category

There are two ways to remove a category:

| Action | What it does |
|--------|-------------|
| **Archive** | Hides the category from your dashboard only. The category still exists for others. |
| **Delete Permanently** | Deletes the category AND all its links forever. Cannot be undone. |

Both options are in the **⋮ menu** of the category card.

> Always use **Archive** if you just want to declutter your view.  Use **Delete Permanently** only when the category and all its contents are truly no longer needed.

---

### Adding a link to a category

1. Click the **+ (plus icon)** in the top-right corner of the category card.
2. Fill in:
   - **Title** — a short, descriptive name.
   - **URL** — the full web address (must start with `https://`).
   - **Description** — optional extra detail shown as a tooltip.
3. Click **Add Link**.

---

## 12. Category Visibility — Public, Draft & Restricted

Every category has a **visibility setting** controlling who can see it.

| Visibility | Who can see it |
|-----------|----------------|
| **Public** | All members of your organisation |
| **Draft** | Admins only (useful for work-in-progress categories) |
| **Restricted** | Only members you have specifically granted access to |

### Changing a category's visibility

1. Click the **⋮ menu** on the category card.
2. Choose one of:
   - **Set as Draft** — hides the category from regular members.
   - **Set as Public** — makes it visible to everyone (appears when the category is currently Draft).
   - **Restrict Access…** — opens a panel to choose exactly which members can see it.

### Setting up restricted access

1. From the **⋮ menu**, choose **Restrict Access…**
2. A panel opens showing all verified members.
3. Tick the checkbox next to each member who should have access.
4. Click **Save Access**.

Only the ticked members (plus all admins) will be able to see this category.

---

## 13. Organisation Settings

Click the **⚙️ gear icon → Organisation Settings** (or click **Org Settings** in the toolbar if shown).

---

### Updating your organisation's name and description

1. In the **Organisation Info** section, update the **Name** and/or **Description**.
2. Click **Save Changes**.

The new name is reflected across the whole application immediately.

---

### Viewing statistics

The **Statistics** section shows a quick summary:

| Stat | What it means |
|------|--------------|
| Total Users | Number of accounts in your organisation |
| Admins | Number of users with admin role |
| Categories | Total categories created |
| Links | Total links stored |
| Drive Status | Whether Google Drive is connected |

---

### Transferring admin to another member

Your admin role can be passed to any other verified member of your organisation.

> **Important:** This action cannot be undone without a super admin.  Once transferred, you immediately lose admin access.

1. In the **Transfer Admin** section, choose the member from the dropdown.
2. Click **Transfer**.
3. A confirmation pop-up explains what will happen.
4. Click **Confirm Transfer**.

You are redirected to the regular dashboard as a standard user.

---

## 14. Link Hygiene — Finding Duplicates

Over time the same URL can end up saved in multiple categories.  The **Link Hygiene** tool finds these for you.

1. Go to **Organisation Settings → Link Hygiene**.
2. Click **Check for Duplicates**.
3. A panel opens listing every URL that appears more than once, showing which categories it appears in.
4. For each group, click **Remove Extras** to keep only one copy (the earliest one is kept automatically).

---

---

## 15. Exporting & Importing Your Data

Click **Export / Import** in the dashboard toolbar to open the data panel.

### Exporting your library

Exporting saves a copy of your entire link library as a JSON file you can keep as a backup or share with someone.

1. Click **Export / Import → Export** tab.
2. Optionally tick only the categories you want to include, or leave all ticked for a full export.
3. Click **Download JSON**.

The file is saved to your computer and can be re-imported later.

---

### Importing from a file

Use this to bulk-load a library — for example when migrating from another tool or restoring a backup.

1. Click **Export / Import → Import** tab.
2. Drag your JSON file onto the upload area, or click to browse for it.
3. The system checks for **conflicts** — categories that already exist in your library.

For each conflicting category you choose an action:

| Action | What happens |
|--------|-------------|
| **Skip** | Leave the existing category unchanged; ignore the imported one. |
| **Merge** | Keep existing links and add any new ones from the import. Duplicate link titles are skipped. |
| **Overwrite** | Replace all links in the existing category with the imported links. |
| **Rename** | Create a brand-new category with a slightly different name and import the links there. |

4. Click **Confirm Import**.  A summary shows how many categories were created, merged, overwritten, or renamed.
5. If something looks wrong, click **Undo Import** to reverse all changes instantly.

---

### Syncing with Google Drive (export only)

If your organisation has Google Drive connected, the Export tab also offers a **Save to Google Drive** button.  This uploads your current library as a file directly to your organisation's Drive folder — no download needed.

---

## 16. Syncing with Google Drive (WikiHub)

> **Requires:** Google Drive connected in Settings.  See [Section 7 — Connect Google Drive](#7-your-profile--settings).

The **Sync with Drive** button in the toolbar links your link library to a Google Doc in your organisation's Drive folder.  Once set up, the two stay in sync automatically.

### What it does

- Creates a Google Doc (or Google Spreadsheet) inside your organisation's Drive folder containing all your categories and links.
- When you add, rename, or delete links or categories in the app, a **sync** pushes those changes to the Drive document.
- Changes made in the Drive document can be pulled back into the app.

This is useful for organisations that prefer to review or share their link library as a readable document in Google Drive.

---

### First-time setup

1. Make sure your Google Drive is connected (Settings → Google Drive).
2. Your admin must have set an **Organisation Drive Folder** in Organisation Settings.
3. Click **Sync with Drive** in the toolbar.
4. If this is the first time, click **Set Up WikiHub**.  The app creates the linked document in your Drive folder.
5. Once set up, a confirmation message appears and the document URL is shown.

---

### Syncing after changes

After making changes to your library:

1. Click **Sync with Drive** in the toolbar.
2. Click **Sync Now** (or choose to sync a specific category).
3. The Drive document is updated within a few seconds.

> **Automatic syncing:** Category and link changes made inside the app are queued for sync automatically if your admin has set up a Google Apps Script webhook.  Ask your admin if you expect fully automatic syncing.

---

### Checking for discrepancies

If you suspect the Drive document is out of date with the app:

1. Click **Sync with Drive → Check Discrepancies**.
2. The app compares the live app data with the Drive document and lists any differences.
3. Click **Sync All** to bring the Drive document up to date.

---

## Need Help?

- **Locked out / can't sign in?** Contact your organisation admin, or if you are the admin, contact the platform super admin.
- **Found a bug?** Use the Feedback option in Settings to report it.

---

*Last updated: February 2026 — WP-FOSS v0.9*
