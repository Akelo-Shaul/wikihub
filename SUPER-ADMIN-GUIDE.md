# WP-FOSS Application — Super Admin Guide

> **Who is this guide for?**
> Super admins are the platform-level administrators who oversee all organisations
> and users on the entire WP-FOSS instance.  This guide covers everything you need
> to manage the platform.

---

## Table of Contents

1. [The Super Admin Dashboard](#1-the-super-admin-dashboard)
2. [Verifying & Managing Organisations](#2-verifying--managing-organisations)
3. [Platform Announcements](#3-platform-announcements)
4. [Activity Log](#4-activity-log)

---

## 1. The Super Admin Dashboard

Super admins oversee the entire platform — all organisations, all users.

Access it by clicking **Super Admin** in the toolbar (only visible to super admins).

The dashboard has four tabs:

| Tab | What it shows |
|-----|--------------|
| **Stats** | Platform-wide numbers: organisations, users, content totals |
| **Organisations** | Every organisation registered on the platform |
| **Activity** | A log of all significant actions taken by admins |
| **Announcements** | Send messages to all users or specific groups |

---

## 2. Verifying & Managing Organisations

### The organisation lifecycle

When someone signs up and creates a new organisation, it starts in **Pending** status.  Super admins review and either **verify** or **reject** it.

```
Sign Up → Pending → Verified ✅  (organisation can use the platform)
                 → Rejected  ❌  (admin is notified with a reason)
                 → Suspended 🚫  (can be unsuspended later)
```

---

### Verifying an organisation

1. Open the **Super Admin Dashboard → Organisations tab** (or click **Verify Organisations** in the toolbar).
2. Find the organisation in the **Pending** tab.
3. Click **Verify** (green tick).

The organisation's admin can now sign in and invite their team.

---

### Rejecting an organisation

1. Find the organisation in the **Pending** tab.
2. Click **Reject** (red ×).
3. A text box appears — write a clear reason explaining why it is being rejected.
4. Click **Confirm Rejection**.

The organisation's admin receives an email with your reason.  They can contact support to appeal or reapply.

---

### Re-verifying a rejected organisation

If a previously rejected organisation resolves the issue:

1. Go to the **Rejected** tab.
2. Find the organisation.
3. Click **Re-verify**.

Their status changes to Verified and they can use the platform.

---

### Suspending an organisation

Suspension temporarily blocks all users of an organisation from signing in — without deleting their data.

1. In the **Organisations tab**, find the organisation.
2. Click **Suspend**.
3. All admins of that organisation receive an email notification.

To re-enable the organisation, click **Unsuspend** on the same row.

---

## 3. Platform Announcements

Send messages to all users, a specific organisation, or users with a specific role.

### Creating an announcement

1. Go to **Super Admin Dashboard → Announcements tab**.
2. Fill in:
   - **Message** — what you want to say.
   - **Target** — choose *All users*, *Organisation* (then pick the org), or *Role* (e.g., admin only).
   - **Expires at** — optional date after which the announcement is automatically hidden.
3. Click **Post Announcement**.

All targeted users will see the announcement as a **blue banner** on their dashboard until they dismiss it.

---

## 4. Activity Log

The **Activity tab** in the Super Admin Dashboard is a real-time audit trail of every significant action taken on the platform.

| Column | What it shows |
|--------|--------------|
| When | Date and time the action happened |
| Who | The username of the person who took the action |
| Organisation | Which organisation they belong to |
| Action | What was done (e.g., `org_verified`, `user_deleted`, `admin_transferred`) |
| Target | The item that was affected |

### Filtering the log

Use the **Action type** filter to narrow results.  For example, filter by `org_suspended` to see only suspension events.

---

## Common Action Codes

| Code | Meaning |
|------|---------|
| `user_verified` | An admin verified a pending user account |
| `user_deleted` | A user account was deleted |
| `role_changed` | A user's role was changed |
| `admin_transferred` | Admin role was transferred to another user |
| `org_verified` | A super admin verified an organisation |
| `org_rejected` | A super admin rejected an organisation |
| `org_suspended` | A super admin suspended an organisation |
| `org_unsuspended` | An organisation was re-enabled |
| `superadmin_promoted` | A user was promoted to super admin |
| `announcement_created` | A platform announcement was posted |

---

## Need Help?

- **For technical issues with the server**, contact your system administrator.
- **Found a bug?** Use the Feedback option in Settings to report it.

---

*Last updated: February 2026 — WP-FOSS v0.9*
