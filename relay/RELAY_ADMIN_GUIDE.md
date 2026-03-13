# WikiHub Relay — Admin Guide

All relay admin pages live at `https://oauth.wpfoss.com/` and are protected by
**session-based login** (username + password stored in the MySQL `admins` table).

Sign in once at `/admin-login.php` — your session persists across all pages until you click **Logout**.
Each page has a **navigation bar** in the top-right header. The active page is highlighted in solid indigo.
Your avatar (initials circle) in the top-right opens a menu with your name and Logout.

---

## First-Time Setup

### Step 1 — Upload and extract deploy-relay.zip

Upload `deploy-relay.zip` to `public_html/` on oauth.wpfoss.com via Hostinger File Manager and extract.

### Step 2 — Create required files manually

These files are **not** in the ZIP and must be created/uploaded manually:

| File | How |
|---|---|
| `payments-config.php` | Copy your local file (with Stripe, M-Pesa, ZeptoMail credentials) — see `payment-setup.md` |
| `rollout.json` | Create with: `{"channels":{"default":"1.0.0","early_access":"1.0.0"},"early_access_keys":[]}` |

### Step 3 — Run relay-setup.php

Visit `https://oauth.wpfoss.com/relay-setup.php` in your browser.

- Fill in MySQL database credentials (from Hostinger hPanel → MySQL Databases)
- Set your first admin username, email, and password
- Click **Run Setup**

This creates the **5 database tables** (`admins`, `licenses`, `machines`, `audit_log`, `mpesa_payments`)
and writes `db-config.php` to the server.

After setup completes, click **Delete This Setup File** to remove `relay-setup.php`.

### Step 4 — Verify

Visit `https://oauth.wpfoss.com/admin-login.php` and sign in with the credentials you just created.
You should land on the **License Admin** dashboard.

---

## Pages at a Glance

### Admin pages (session auth required — login at /admin-login.php)

| URL | Purpose |
|---|---|
| `/license-admin.php` | Issue, suspend, reactivate, revoke licenses. Deactivate machines. |
| `/rollout-admin.php` | Control which version each install receives. Early access management. |
| `/admin.php` | Google OAuth domain management. |
| `/audit-log.php` | View all admin actions with timestamps, actor, and details. |
| `/admins.php` | Manage relay admin accounts (add, enable/disable, reset password). |

### Public API endpoints (called by WikiHub installs)

| URL | Purpose |
|---|---|
| `/validate-license.php` | Validates a license key + token + fingerprint (called by installs). |
| `/version.php` | Returns current/latest version info based on rollout channel. |
| `/register.php` | Logs new installs to `domains.json`, emails admin. |

### Payment endpoints

| URL | Access | Purpose |
|---|---|---|
| `/create-checkout-session.php` | Public (POST) | Receives email from wpfoss.ke/wikihub/buy.php, creates Stripe session, redirects to Stripe. |
| `/stripe-webhook.php` | Stripe (signed POST) | Processes Stripe payment events — issues licenses on `checkout.session.completed`. |
| `/mpesa-stk.php` | Public (CORS, POST) | Receives phone + email from buy.php, initiates Daraja STK push. |
| `/mpesa-callback.php` | Public (Daraja POST) | Receives M-Pesa payment result — issues license on ResultCode 0. |
| `/mpesa-status.php` | Public (CORS, GET) | Polled by buy.php every 3s to check M-Pesa payment status. |
| `/resend-api.php` | Public (CORS, POST) | JSON API for license email resend (called by wikihub/resend.php via JS fetch). |

---

## license-admin.php

### Issue New License

1. Enter **customer email** (required) and optional domain/note
2. Click **Issue License**
3. A license key and token are generated locally and saved to MySQL
4. An email is sent to the customer automatically with their key + token
5. The key and token are shown **once** on screen in the result box — copy them as backup
6. These credentials are what the customer enters in the WikiHub installer

**Duplicate domain check:** if a domain is entered and an active/suspended license already
exists for that domain, the form is blocked with an error.

### Issued Licenses Table

Shows all licenses from MySQL with:
- License key (masked to first 19 chars)
- Customer email + domain note
- Created date
- Status badge: Active / Suspended / Revoked

**Actions per license:**

| Status | Available Actions |
|---|---|
| Active | Suspend, Revoke |
| Suspended | Reactivate, Revoke |
| Revoked | None |

All suspend/reactivate/revoke actions automatically email the customer.

### Manage Machines

Shows every activated server (machine) per license, with fingerprint and hostname.

**Deactivate** — removes the machine binding from MySQL. Use this when:
- A customer is moving to a new server
- A customer's old server is decommissioned
- You need to force re-registration

**Send Migration Email** — emails the customer `reregister.php` with step-by-step instructions
for re-binding their license to a new server.

**Typical server migration flow:**
1. Click **Deactivate** on the old machine
2. Click **Send Migration Email** to the customer
3. Customer uploads `reregister.php` to their new server and opens it
4. License auto-registers the new server's fingerprint

---

## admins.php

Manages relay admin accounts — the accounts used to log into all admin pages.

- Lists all admins with status, last login, and creation date
- **Enable / Disable** — toggle account access (cannot disable your own account)
- **Reset Password** — inline form per row; updates bcrypt hash in MySQL
- **Add Admin Account** — creates a new admin with username, email, and password
- All changes are logged in the Audit Log

---

## rollout-admin.php

Controls which version number WikiHub installs see when they check for updates.
Rollout actions (set channel, add/remove early access key) are logged in the Audit Log.

### Current Channel Versions

Three version indicators:
- **Default** — what all standard licenses receive
- **Early Access** — what licenses in the early access list receive
- **GitHub Latest** — the most recent release published on GitHub

### Set Default / Early Access Channel

Enter a version number (e.g. `1.1.0`) and click the update button.
All relevant installs will see this version on their next check (within 1 hour).

### Early Access License Keys

Lists all keys currently in early access, with customer email shown alongside each key
(looked up from MySQL automatically).

**Find License by Email** — search by customer email, then click **Add to Early Access** directly.

**Add by License Key** — paste a key directly if you already know it.

**Remove** — reverts that install to the default channel on its next version check.

### Roll Out to Everyone

One-click button that sets the **default channel** to the latest GitHub release.
Shows a warning if the default is already at the latest version.

**Typical rollout sequence:**
```
1. Publish release: git tag v1.1.0 && git push --tags
2. GitHub Actions builds and publishes to wikihub-releases
3. In rollout-admin: set Early Access to 1.1.0, add 1-2 test customer keys
4. Wait 1-3 days for feedback
5. Click "Roll Out v1.1.0 to Everyone"
6. All installs see the update on their next check
```

---

## admin.php

Manages which WikiHub domains are authorized to use the shared Google OAuth credentials.

When a customer installs WikiHub, their domain is automatically registered via `register.php`.
That domain must then be added to **Authorized JavaScript Origins** in Google Cloud Console
before Google Sign-In and Drive authentication will work for that install.

**Workflow:**

1. A customer installs WikiHub at `https://wiki.theirdomain.com`
2. Their domain appears as **Pending** in the admin table
3. Go to [Google Cloud Console → Credentials](https://console.cloud.google.com/apis/credentials), edit the relay OAuth client
4. Add `https://wiki.theirdomain.com` under **Authorized JavaScript Origins**
5. Click Save (propagates within 5 minutes)
6. Return to `admin.php` → click **Mark Approved** on that domain row

---

## audit-log.php

Shows all admin actions in reverse chronological order — 50 per page.

Use the **Filter** box to search by action name, admin username, customer email, or license key.

**Logged actions include:**

| Action | Triggered by |
|---|---|
| `issue_license` | Issuing a new license |
| `revoke_license` | Revoking a license |
| `suspend_license` | Suspending a license |
| `reactivate_license` | Reactivating a suspended license |
| `deactivate_machine` | Removing a machine binding |
| `send_migration_email` | Sending server migration instructions |
| `add_admin` | Adding a new admin account |
| `enable_admin` / `disable_admin` | Toggling admin account status |
| `reset_password` | Resetting an admin password |
| `set_default_channel` | Updating the default rollout version |
| `set_early_access_channel` | Updating the early access version |
| `rollout_everyone` | One-click full rollout |
| `add_early_access_key` | Adding a key to early access |
| `remove_early_access_key` | Removing a key from early access |

---

## validate-license.php (Public API)

Called automatically by WikiHub installs — not used directly by Brian.

**Endpoint:** `POST /validate-license.php`
**Body:** `{ key, token, fingerprint }`
**Returns:** `{ valid: bool, detail: string }`

Internally:
1. Looks up license by key in MySQL
2. Verifies token with `hash_equals()`
3. Checks status is `active`
4. First activation: inserts machine fingerprint into `machines` table (max 1 per license)
5. Subsequent calls: confirms fingerprint is still registered

---

## version.php (Public API)

Called by WikiHub installs to check for updates — not used directly by Brian.

**Endpoint:** `GET /version.php?current=1.0.0&key=LICENSE_KEY`
**Returns:** `{ current, latest, hasUpdate, releaseNotes, publishedAt, assets }`

Internally:
1. Reads `rollout.json` to determine the channel for this license key
2. Checks `version-cache.json` (1hr cache) before hitting GitHub API
3. Returns the version the rollout config says this install should see

---

## Payment System

WikiHub licenses are sold at `https://wpfoss.ke/wikihub/`. Two payment methods are available.
The buy page (`wikihub/buy.php`) lets the customer choose between **Card / Stripe** and **M-Pesa**.

### Stripe purchase flow

```
Customer visits wpfoss.ke/wikihub/buy.php → selects Card/Stripe tab
        ↓ enters email → HTML form POST
oauth.wpfoss.com/create-checkout-session.php
        ↓ creates Stripe Checkout session, redirects customer
Stripe hosted checkout page — customer enters card details
        ↓ payment completed
wpfoss.ke/wikihub/purchase-success.php  (success)
OR
wpfoss.ke/wikihub/purchase-cancel.php   (cancelled)
        ↓ (async, from Stripe server)
oauth.wpfoss.com/stripe-webhook.php
        → generates license key + token, inserts into MySQL licenses table
        → records purchase in purchases.json
        → emails customer license key + token via ZeptoMail
```

### M-Pesa STK Push flow

```
Customer visits wpfoss.ke/wikihub/buy.php → selects M-Pesa tab
        ↓ enters phone (07XXXXXXXX) + email → clicks Pay
buy.php JS → AJAX POST → oauth.wpfoss.com/mpesa-stk.php
        → gets Daraja OAuth token
        → initiates STK push to customer's phone
        → saves pending row to MySQL mpesa_payments table
        → returns { ok: true, checkout_request_id: "ws_CO_..." }
buy.php JS → polls mpesa-status.php every 3 seconds
        ↓ customer's phone receives M-Pesa prompt → enters PIN
Safaricom Daraja → POST → oauth.wpfoss.com/mpesa-callback.php
        → ResultCode 0 (success): generates license key + token
        → inserts into MySQL licenses table
        → marks mpesa_payments row as paid
        → emails customer license key + token via ZeptoMail
        → returns { ResultCode: 0 } to Daraja (prevents retries)
buy.php JS poll → status = "paid" → redirects to purchase-success.php
```

**Payment timeout:** buy.php polls for 90 seconds (30 × 3s). If the customer doesn't respond
to the PIN prompt, the poll times out and an error is shown with a retry option.

**On failure:** ResultCode 1032 = customer cancelled; any other non-zero code = failed.
Both are recorded in `mpesa_payments` with the Daraja result description.

---

## Files on the Server

| File | Location | Notes |
|---|---|---|
| All PHP files | `public_html/` | Deployed from `deploy-relay.zip` |
| `db-config.php` | `public_html/` | Created by `relay-setup.php`; blocked from HTTP; **never in ZIP** |
| `payments-config.php` | `public_html/` | Upload manually; blocked from HTTP; **never in ZIP** |
| `license-helpers.php` | `public_html/` | Shared license + email functions used by stripe-webhook and mpesa-callback |
| `mpesa-stk.php` | `public_html/` | STK push initiator; CORS-restricted to wpfoss.ke |
| `mpesa-callback.php` | `public_html/` | Daraja callback receiver; must be publicly accessible |
| `mpesa-status.php` | `public_html/` | Payment status polling; CORS-restricted to wpfoss.ke |
| `rollout.json` | `public_html/` | Create manually (see setup); blocked from HTTP; writable by PHP |
| `version-cache.json` | `public_html/` | Auto-created by `version.php`; no action needed |
| `domains.json` | `~/websites/.../` | Auto-created by `register.php`; stored above public_html |
| `purchases.json` | `public_html/` | Auto-created by `stripe-webhook.php` (Stripe log); blocked from HTTP |

---

## Database Tables

| Table | Purpose |
|---|---|
| `admins` | Relay admin accounts (bcrypt passwords, active flag, last login) |
| `licenses` | All issued licenses (key, token, email, domain note, status) |
| `machines` | Activated server fingerprints per license (max 1 per license) |
| `audit_log` | Full log of every admin action |
| `mpesa_payments` | M-Pesa STK push records (checkout request ID, status, receipt, linked license key) |

---

## Credentials Reference

| Credential | Where Used | Where Stored |
|---|---|---|
| Admin username/password | All admin pages (session login) | MySQL `admins` table (bcrypt hashed) |
| MySQL credentials | db-config.php (created by relay-setup.php) | `db-config.php` on server |
| Google OAuth secrets | relay.php | Hardcoded in `relay.php` |
| `STRIPE_SECRET_KEY` | create-checkout-session.php, stripe-webhook.php | `payments-config.php` |
| `STRIPE_WEBHOOK_SECRET` | stripe-webhook.php | `payments-config.php` |
| `MPESA_CONSUMER_KEY/SECRET` | mpesa-stk.php (Daraja OAuth) | `payments-config.php` |
| `MPESA_SHORTCODE` / `MPESA_PASSKEY` | mpesa-stk.php (STK push) | `payments-config.php` |
| `PMT_ZEPTOMAIL_KEY` | license-helpers.php (email sending) | `payments-config.php` |
| `DOWNLOAD_URL` | license-helpers.php (purchase email) | `payments-config.php` |
