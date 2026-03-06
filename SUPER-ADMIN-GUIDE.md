# WikiHub — Owner Guide

> **Who is this guide for?**
> The Owner is the first account created during the WikiHub setup wizard.
> The Owner has all admin permissions plus exclusive access to Google Drive connection
> and org-level settings that regular admins cannot change.

---

## Table of Contents

1. [Owner vs Admin — What's Different](#1-owner-vs-admin--whats-different)
2. [User Management](#2-user-management)
3. [Custom Roles](#3-custom-roles)
4. [Category Access Control](#4-category-access-control)
5. [Announcements](#5-announcements)
6. [Two-Factor Authentication (2FA)](#6-two-factor-authentication-2fa)
7. [Google Drive Connection](#7-google-drive-connection)
8. [Application Settings & Updates](#8-application-settings--updates)

---

## 1. Owner vs Admin — What's Different

| Permission | Admin | Owner |
|---|---|---|
| Manage users (invite, verify, reset password) | Yes | Yes |
| Create / edit / delete categories and links | Yes | Yes |
| Manage custom roles | Yes | Yes |
| Post announcements | Yes | Yes |
| Connect Google Drive | No | **Yes (exclusive)** |
| Apply application updates | No | **Yes (exclusive)** |
| Change org name | No | **Yes (exclusive)** |
| Transfer owner role | No | **Yes (exclusive)** |

> There is only one Owner per installation. The owner role is set at install time and
> can be transferred to another admin via **Settings → Organisation → Transfer Ownership**.

---

## 2. User Management

WikiHub uses an invite-only model — users cannot self-register.

### Inviting a new user

1. Go to **Settings → User Management**.
2. Click **Invite User**.
3. Fill in:
   - **Email** (required) — the invite link is sent here
   - **Username** (required)
   - **Role** — Owner, Admin, or any custom role
4. Click **Send Invite**.

The user receives an email with a setup link valid for **48 hours**. They click it, set their password, and are immediately active.

> If email delivery fails, the response shows a fallback **Setup URL** you can copy and send manually.

---

### Verifying a user

By default, new users are marked **pending** after accepting their invite. An admin must verify them before they can sign in.

1. In **User Management**, find the user in the **Pending** tab.
2. Click **Verify**.

Or use **Bulk Verify** to approve multiple users at once.

---

### Resetting a user's password

Admins and owners can trigger a password reset for any user:

1. In **User Management**, find the user.
2. Click **Reset Password**.

The user receives a reset link valid for **24 hours**. The admin never sees or sets the new password — it goes directly to the user.

> If email fails, a fallback **Reset URL** is shown for manual sharing.

---

### Deleting a user

1. In **User Management**, find the user.
2. Click **Delete**.

Deleting removes the account. Content (categories and links) created by that user remains.

---

## 3. Custom Roles

Instead of fixed roles, WikiHub supports custom roles scoped to your organisation (e.g. "Marketing", "Engineering", "Legal").

### Creating a role

1. Go to **Settings → User Management → Roles** tab (or use the role dropdown when inviting a user).
2. Click **+ New Role**, enter a name, click **Create**.

### Assigning a role

Roles are assigned during invite or can be changed later via **Edit** on any user row.

### Deleting a role

Roles can be deleted from the role list. Users previously assigned that role keep their `user_roles` entry until manually changed.

> Custom roles control category access — see Section 4.

---

## 4. Category Access Control

Categories can have one of three visibility states:

| Visibility | Who can see it |
|---|---|
| **Public** | All verified users |
| **Restricted** | Only roles explicitly granted access |
| **Draft** | Only admins and the owner |

### Restricting a category

1. On the Dashboard, click the visibility badge on a category card (or `...` → **Restrict Access**).
2. In the **Manage Access** modal, select which roles can view this category.
3. Click **Save**.

Users without a matching role will not see the category on their dashboard.

---

## 5. Announcements

### Posting an announcement

1. Go to **Settings → Announcements**.
2. Fill in:
   - **Message** — what you want to say
   - **Expires at** — optional; the banner auto-hides after this date
3. Click **Post Announcement**.

All users see the announcement as a **blue banner** on their dashboard until they dismiss it.

---

## 6. Two-Factor Authentication (2FA)

2FA is per-user and self-managed. Each user configures it in **Settings → Security**.

### Enabling 2FA

1. Go to **Settings → Security → Two-Factor Authentication**.
2. Click **Set Up 2FA**.
3. Scan the QR code with Google Authenticator, Authy, or any TOTP app.
4. Enter the 6-digit code from the app to confirm.
5. 2FA is now active — every login requires the code after the password.

### Disabling 2FA

1. **Settings → Security → Two-Factor Authentication → Disable 2FA**.
2. Confirm with your current TOTP code.

> Admins cannot force-enable or disable 2FA for other users — each user owns their own setting.

---

## 7. Google Drive Connection

**Only the Owner** can connect Google Drive. Once connected, the owner can sync all categories and links to a `WikiHub - OrgName` folder in Google Drive.

### Connecting Drive

1. Go to **Settings → Drive Integration**.
2. Click **Connect Google Account**.
3. Sign in with the Google account that will own the Drive folder.
4. Grant the requested Drive permissions.

The owner's refresh token is stored **AES-256-CBC encrypted** in the database — it persists across sessions without needing re-authentication.

### Setting up the Drive structure (first time)

1. After connecting, click **Set Up WikiHub Drive**.
2. The system creates `WikiHub - OrgName` in the connected Drive account.
3. All existing categories become subfolders.
4. Links become Drive shortcuts (for Drive URLs) or `.txt` files (for external URLs).

### Ongoing sync

After initial setup, every new category or link is automatically mirrored to Drive.

> Drive is **write-only** — WikiHub never deletes or renames existing Drive items.
> Deletions in WikiHub do not propagate to Drive.

---

## 8. Application Settings & Updates

**Only the Owner** can apply WikiHub updates.

### How updates work

- Updates are checked automatically every hour via the relay server.
- When a new version is available, a **green update banner** appears on the Dashboard.
- Or check manually: **Settings → Application → Check for Updates**.

### Applying an update

1. Click **View & Update** on the banner (or via Settings).
2. Review the release notes in the **Update** modal.
3. Click **Update Now**.

Packages are applied in order:
1. **Migrations** — database schema changes (idempotent, safe to re-run)
2. **PHP** — backend files (`.env` is preserved)
3. **React** — frontend files (`.htaccess` is preserved)

The page reloads automatically after completion.

> Your install checks the rollout channel assigned to your license. You may be on the
> stable **Default** channel or the **Early Access** channel for preview releases.

### Changing the org name

**Settings → Organisation → Organisation Name** → enter the new name → **Save**.

---

## Common Activity Log Codes

Significant actions are recorded in the activity log (**Settings → Activity**):

| Code | Meaning |
|---|---|
| `user_invited` | An admin invited a new user |
| `user_verified` | An admin verified a pending user |
| `user_deleted` | A user account was deleted |
| `role_changed` | A user's role was changed |
| `password_reset` | A password reset link was sent |
| `category_created` | A category was created |
| `category_deleted` | A category was deleted |
| `link_moved` | A link was moved between categories |
| `announcement_created` | An announcement was posted |

---

## Need Help?

- **Found a bug?** Use **Feedback** in Settings to report it.
- **License or billing issues?** Contact your WikiHub provider.
- **Server / hosting issues?** Contact your system administrator.

---

*WikiHub — Owner Guide — updated v1.1.0 (2026-03-06)*
