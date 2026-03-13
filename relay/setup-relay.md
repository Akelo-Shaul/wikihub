# WikiHub OAuth Relay — Complete Setup Guide

The relay is a tiny PHP service hosted at `https://oauth.wpfoss.com` that holds your Google
OAuth credentials on behalf of all WikiHub installations. WikiHub instances never need their
own `client_secret` — they route token exchanges through this relay.

The relay also handles license management, payment processing (Stripe), software version
rollout, and a full admin portal protected by session-based login.

---

## Section 1 — Google Cloud Console

### 1.1 Create a project

1. Go to [console.cloud.google.com](https://console.cloud.google.com) and sign in with your Google account.
2. Click the project dropdown at the top → **New Project**.
3. Name it `WikiHub OAuth Relay` → **Create**.
4. Make sure this new project is selected in the dropdown before continuing.

### 1.2 Enable required APIs

1. Go to **APIs & Services → Library**.
2. Search **Google Drive API** → click it → **Enable**.
3. Search **People API** → click it → **Enable**.
   *(People API is used to fetch the user's email and profile on Google sign-in.)*

### 1.3 Configure the OAuth consent screen

1. Go to **APIs & Services → OAuth consent screen**.
2. User Type: **External** → **Create**.
3. Fill in the required fields:
   - App name: `WikiHub`
   - User support email: `brian@wpfoss.com`
   - Developer contact email: `brian@wpfoss.com`
4. Click **Save and Continue**.
5. On the **Scopes** page, click **Add or Remove Scopes** and add:
   - `https://www.googleapis.com/auth/drive.file`
   - `https://www.googleapis.com/auth/userinfo.email`
   - `https://www.googleapis.com/auth/userinfo.profile`
   - `openid`
6. Click **Update** → **Save and Continue**.
7. On the **Test users** page, add `brian@wpfoss.com` and any other accounts you will test with.
   *(While the app is in Testing mode, only these accounts can sign in with Google.)*
8. Click **Save and Continue** → **Back to Dashboard**.

> **Publishing:** Keep the app in **Testing** mode during development.
> When ready to allow any Google account, click **Publish App** → Submit for verification
> (required for Drive scope with external users).

### 1.4 Create OAuth 2.0 Client ID

1. Go to **APIs & Services → Credentials**.
2. Click **+ Create Credentials → OAuth 2.0 Client ID**.
3. Application type: **Web application**.
4. Name: `WikiHub Relay`.
5. **Authorized JavaScript origins** — add each domain where a WikiHub frontend is hosted:
   - `http://localhost:3000` ← local development
   - `https://fundibora.ke`  ← your own WikiHub install (add others as they onboard)
6. **Authorized redirect URIs** — leave **empty**.
   *(The popup auth-code flow uses `postmessage` internally — no redirect URI is needed.)*
7. Click **Create**.
8. A dialog shows your **Client ID** and **Client Secret**.
   - **Copy both immediately** — the Client Secret is only shown once and cannot be viewed again.
   - Save them somewhere safe (password manager recommended).

The credentials currently baked into `relay.php` are your Google OAuth Client ID and Client Secret.
They are stored as PHP `define()` constants (`CLIENT_ID` and `CLIENT_SECRET`) at the top of `relay.php`.

If you ever rotate these, update both constants in `relay.php` and re-upload it.

> **Important — inactive client auto-deletion:** Google automatically deletes OAuth clients
> that have had no token exchanges for **6 months** (policy since June 2025).
> Ensure at least one WikiHub install stays active to prevent this.

---

## Section 2 — Domain Setup on Hostinger

### 2.1 Point the domain

1. Purchase `oauth.wpfoss.com` (or confirm it's registered and pointing to Hostinger nameservers).
2. In Hostinger **hPanel → Domains → DNS Zone**, confirm the `@` / `A` record points to your
   Hostinger server IP (or use Hostinger's nameservers for automatic management).

### 2.2 Add the website to Hostinger

1. In hPanel, go to **Hosting → Manage** on your primary hosting account.
2. Click **Websites → Add Website**.
3. Enter `oauth.wpfoss.com` as the domain.
4. Hostinger creates a document root automatically (e.g., `public_html/oauth.wpfoss.com/` or
   a separate folder — check the path shown in hPanel).

### 2.3 Install SSL

1. Go to **Security → SSL/TLS**.
2. Find `oauth.wpfoss.com` in the list → click **Install** next to Let's Encrypt (free).
3. Wait 1–2 minutes for the certificate to activate.
4. Test: open `https://oauth.wpfoss.com` in your browser — you should see no SSL warning.

---

## Section 3 — Create the MySQL Database

The relay admin portal and license system require a MySQL database.

### 3.1 Create a database in Hostinger hPanel

1. In hPanel, go to **Databases → MySQL Databases**.
2. Click **Create a new MySQL database**.
3. Choose a database name, username, and strong password — note all three down.
4. Click **Create** — Hostinger creates both the DB and the DB user simultaneously.

Note your credentials (you'll need them in Section 4 and when running setup):

```
DB_HOST     = localhost
DB_NAME     = u123456_yourdb
DB_USER     = u123456_youruser
DB_PASS     = (your chosen password)
```

---

## Section 4 — Deploy Relay Files

Run `build.ps1` from the project root — it produces `deploy-relay.zip`. Extract that ZIP directly
into the `public_html/` folder of `oauth.wpfoss.com` via **Hostinger File Manager**.

The ZIP contains these files:

| File                        | Purpose                                                   | Access          |
|-----------------------------|-----------------------------------------------------------|-----------------|
| `relay.php`                 | Google OAuth token exchange proxy                         | Public          |
| `register.php`              | Logs new WikiHub installs, emails Brian                   | Public          |
| `validate-license.php`      | Validates license key + token + fingerprint               | Public          |
| `version.php`               | Returns version info per rollout channel                  | Public          |
| `relay-setup.php`           | One-time installer — creates DB tables + first admin      | Public (one-time) |
| `admin-login.php`           | Session login form for the admin portal                   | Public          |
| `auth-check.php`            | Shared session auth guard (included by all admin pages)   | Internal        |
| `logout.php`                | Destroys admin session                                    | Session         |
| `admin.php`                 | Manage Google OAuth authorized domains                    | Session         |
| `license-admin.php`         | Issue / suspend / reactivate / revoke / deactivate licenses | Session       |
| `license-create.php`        | Internal license creation helper (called by webhook)      | Session         |
| `license-helpers.php`       | Shared license + email functions (used by webhooks)       | Internal        |
| `rollout-admin.php`         | Manage release channels and early access list             | Session         |
| `audit-log.php`             | View full admin action history                            | Session         |
| `admins.php`                | Add / enable / disable / reset-password admin accounts    | Session         |
| `buy.php`                   | Purchase landing page (relay copy, not used)              | Public          |
| `create-checkout-session.php` | Stripe Checkout session creator                         | Public          |
| `stripe-webhook.php`        | Stripe payment webhook — auto-issues licenses             | Public (Stripe) |
| `mpesa-stk.php`             | M-Pesa STK Push initiator (called from wikihub/buy.php)  | Public (CORS)   |
| `mpesa-callback.php`        | M-Pesa payment callback from Daraja — issues license      | Public (Daraja) |
| `mpesa-status.php`          | M-Pesa payment status polling endpoint                    | Public (CORS)   |
| `purchase-success.php`      | Post-payment success page                                 | Public          |
| `purchase-cancel.php`       | Post-payment cancel page                                  | Public          |
| `payments-config.php`       | Stripe + M-Pesa keys + email config (edit on server, never commit) | Internal |
| `resend-api.php`            | Resend.com email helper                                   | Internal        |
| `resend.php`                | Resend license key by email                               | Public          |
| `.htaccess`                 | Blocks `db-config.php` and `payments-config.php` from HTTP | -              |

**Do NOT upload:**
- `setup-relay.md` / `RELAY_ADMIN_GUIDE.md` — documentation only
- `db-config.php` — created automatically by `relay-setup.php` on the server

**Create `rollout.json` manually on first deploy** via File Manager → New File in `public_html/`:
```json
{"channels":{"default":"1.0.0","early_access":"1.0.0"},"early_access_keys":[]}
```

**Edit `payments-config.php` on the server** — open the uploaded file in File Manager and fill in
your Stripe keys and email credentials before going live.

---

## Section 5 — First-Time Setup via relay-setup.php

`relay-setup.php` is a one-time web installer that:
- Creates all 5 required database tables (`admins`, `licenses`, `machines`, `audit_log`, `mpesa_payments`)
- Creates your first admin account
- Writes `db-config.php` on the server (never in the ZIP or git)
- Displays a confirmation then self-deletes

### Run the installer

1. Open `https://oauth.wpfoss.com/relay-setup.php` in your browser.
2. Fill in:
   - **DB Host** — `localhost` (usually)
   - **DB Name** — the database name from Section 3
   - **DB User** — the database username from Section 3
   - **DB Password** — the database password from Section 3
   - **Admin Username** — e.g. `brian`
   - **Admin Email** — `brian@wpfoss.com`
   - **Admin Password** — at least 8 characters (save it in your password manager)
3. Click **Run Setup**.
4. On success: "Setup complete! relay-setup.php has been deleted." is shown.
5. Navigate to `https://oauth.wpfoss.com/admin-login.php` and log in with the credentials you just set.

> **If you need to re-run setup** (e.g. after clearing the database): re-upload `relay-setup.php`
> from the ZIP and visit it again. It checks if tables already exist and skips creation safely.

> **To reset all data** (clear DB without dropping tables), run this in phpMyAdmin → SQL tab,
> with the **"Enable foreign key checks"** checkbox **unchecked**:
> ```sql
> SET FOREIGN_KEY_CHECKS = 0; TRUNCATE TABLE audit_log; TRUNCATE TABLE mpesa_payments; TRUNCATE TABLE machines; TRUNCATE TABLE licenses; TRUNCATE TABLE admins; SET FOREIGN_KEY_CHECKS = 1;
> ```
> Run it as a single line so the FK check disable applies to all statements.
> Then re-upload and re-run `relay-setup.php` to create your first admin.

---

## Section 6 — Admin Portal Overview

All admin pages share the same session login. Sign in at `https://oauth.wpfoss.com/admin-login.php`.

| Page | URL | Purpose |
|---|---|---|
| Google Admin  | `https://oauth.wpfoss.com/admin.php` | View and approve WikiHub domain registrations for Google OAuth |
| License Admin | `https://oauth.wpfoss.com/license-admin.php` | Issue, suspend, reactivate, revoke licenses. Deactivate machines. |
| Rollout Admin | `https://oauth.wpfoss.com/rollout-admin.php` | Set version channels. Add/remove early access keys. Roll out to everyone. |
| Audit Log     | `https://oauth.wpfoss.com/audit-log.php` | View paginated log of all admin actions with filter |
| Manage Admins | `https://oauth.wpfoss.com/admins.php` | Add admins, enable/disable accounts, reset passwords |

The navigation bar at the top of every page lets you switch between them without re-logging in.
Your avatar (initials) in the top-right opens a menu with your name and Logout.

See `RELAY_ADMIN_GUIDE.md` for detailed usage of each page.

---

## Section 7 — Test the Relay

Open PowerShell and run these tests (or use curl if installed):

**Test 1 — Relay is live** (expect `invalid_grant` error from Google, not a server error):
```powershell
Invoke-RestMethod -Uri "https://oauth.wpfoss.com/relay.php?action=exchange" `
  -Method POST -ContentType "application/json" `
  -Body '{"code":"invalid_test_code"}' | ConvertTo-Json
# Expected: { "error": "invalid_grant", "error_description": "Bad Request" }
```

**Test 2 — Register endpoint** (expect `{"ok":true}`):
```powershell
Invoke-RestMethod -Uri "https://oauth.wpfoss.com/register.php" `
  -Method POST -ContentType "application/json" `
  -Body '{"domain":"https://test.example.com"}' | ConvertTo-Json
# Expected: { "ok": true }
# Also check your email -- you should receive a registration notification.
```

**Test 3 — Admin login**:
```
Open in browser: https://oauth.wpfoss.com/admin-login.php
Enter the credentials you set in relay-setup.php.
You should reach the Google Admin dashboard showing test.example.com as Pending.
```

---

## Section 8 — Adding a New WikiHub Install

When someone installs WikiHub using your shared `client_id`, the installer automatically
calls `register.php`, which:
1. Saves their domain to `domains.json`
2. Sends you an email notification

**Your 30-second manual step:**
1. Log in to [Google Cloud Console → Credentials](https://console.cloud.google.com/apis/credentials)
2. Click the relay OAuth 2.0 Client ID to edit it
3. Under **Authorized JavaScript origins**, add the new domain (e.g., `https://wiki.newcorp.com`)
4. Click **Save** (takes up to 5 minutes to propagate)
5. Log in to `https://oauth.wpfoss.com/admin.php` → mark the domain as **Approved**

---

## Section 9 — Maintenance

| Task | When | How |
|------|------|-----|
| Rotate Google client secret | If compromised | Create new secret in Google Console, update `relay.php`, re-upload |
| Reset admin password | If forgotten | Log in as another admin → `admins.php` → Reset Password. Or: clear DB, re-run `relay-setup.php` |
| Add another admin | Anytime | `admins.php` → Add Admin Account |
| Keep OAuth client alive | Every 6 months | Google auto-deletes OAuth clients with no activity -- ensure one install stays active |
| Add new domains | Each new install | See Section 8 |
| View all registered installs | Anytime | `https://oauth.wpfoss.com/admin.php` |
| Issue a new license | Per new customer | `license-admin.php` → Issue New License |
| Revoke a license | If customer cancels | `license-admin.php` → find license → Revoke |
| Migrate a customer to new server | Customer server change | `license-admin.php` → Deactivate old machine → Send Migration Email |
| Roll out a new version | After publishing a release tag | `rollout-admin.php` → Set Early Access → wait → Roll Out to Everyone |
| View admin audit trail | Compliance / troubleshooting | `audit-log.php` → filter by action, admin, or email |
| Update Stripe to live | Before going live | See `payment-setup.md` Section 1.5 — update `payments-config.php` on server with live keys |
| Update M-Pesa to live | After Safaricom approves paybill | See `payment-setup.md` Section 2.6 — set `MPESA_ENV=live`, update shortcode + passkey in `payments-config.php` |
| View M-Pesa payment records | Troubleshooting / reconciliation | phpMyAdmin → `mpesa_payments` table; filter by status (pending/paid/failed/cancelled) |
| Update relay files | When relay code changes | Run `build.ps1`, extract `deploy-relay.zip` to `public_html/` -- `db-config.php`, `payments-config.php`, and `rollout.json` are preserved (not in ZIP) |
