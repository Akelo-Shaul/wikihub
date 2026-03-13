# WikiHub — Build History & Project Documentation

**WikiHub** is a self-hosted document management system (DMS) built for single organisations.
It provides drag-and-drop link/category management, Google Drive sync, role-based access control,
two-factor authentication, and a built-in licensing and auto-update system.

**Production:** `https://your-domain.com`
**Relay / License server:** `https://your-relay-domain.com`
**Source repo (private):** `YourOrg/wikihub`
**Distribution repo (public):** `YourOrg/wikihub-releases`

---

## Table of Contents

1. [Tech Stack](#1-tech-stack)
2. [Repository Structure](#2-repository-structure)
3. [Phase 1 — Foundation: React + PHP + Laragon](#3-phase-1--foundation-react--php--laragon)
4. [Phase 2 — Multi-Tenant SaaS (Spring Boot pivot)](#4-phase-2--multi-tenant-saas-spring-boot-pivot)
5. [Phase 3 — Google OAuth & Drive Integration](#5-phase-3--google-oauth--drive-integration)
6. [Phase 4 — Platform Expansion](#6-phase-4--platform-expansion)
7. [Phase 5 — Single-Org Architecture Pivot](#7-phase-5--single-org-architecture-pivot)
8. [Phase 6 — WikiHub Drive Sync (Google Apps Script)](#8-phase-6--wikihub-drive-sync-google-apps-script)
9. [Phase 7 — Licensing System (Keygen.sh + Relay)](#9-phase-7--licensing-system-keygensh--relay)
10. [Phase 8 — Versioning, Auto-Update & Distribution](#10-phase-8--versioning-auto-update--distribution)
11. [Phase 9 — Obfuscation & Build Pipeline](#11-phase-9--obfuscation--build-pipeline)
12. [Phase 10 — Payment System (Stripe)](#12-phase-10--payment-system-stripe)
13. [External Tools & Services](#13-external-tools--services)
14. [Deployment (Hostinger)](#14-deployment-hostinger)
15. [Current Architecture Diagram](#15-current-architecture-diagram)

---

## 1. Tech Stack

| Layer | Technology |
|---|---|
| Frontend | React 18 (CRA), Tailwind CSS, DnD Kit (drag-and-drop) |
| Backend | PHP 8, no framework, PDO/MySQL |
| Auth | JWT (Firebase JWT library), bcrypt passwords, TOTP 2FA |
| Email | PHPMailer (SMTP) + ZeptoMail (relay transactional email) |
| Database | MySQL (Hostinger) / MariaDB (local Laragon) |
| License | Keygen.sh SaaS (per-license tokens, machine fingerprinting) |
| Hosting | Hostinger shared hosting (hPanel, Apache, PHP 8) |
| CI/CD | GitHub Actions — auto-publish releases to `wikihub-releases` on tag push |
| Code protection | Yakpro-PO (PHP obfuscator) |
| Local dev | Laragon (Apache + MySQL + PHP 8 on Windows) |

---

## 2. Repository Structure

```
Application/
├── document-management/      # React 18 frontend
│   ├── public/               # index.html, .htaccess (SPA routing)
│   └── src/
│       ├── context/          # AuthContext, CategoryContext, GoogleContext, etc.
│       ├── pages/            # Dashboard, LoginPage, SettingsPage, UserManagement, etc.
│       ├── components/       # CategoryCard, LinkItem, UpdateModal, ExportImportModal, etc.
│       └── services/api.js   # All API calls (authApi, categoryApi, systemApi, etc.)
│
├── php-server/               # PHP 8 backend
│   ├── public/               # index.php (flat router), install.php, reregister.php
│   ├── src/
│   │   ├── Controllers/      # AuthController, CategoryController, SystemController, etc.
│   │   ├── Services/         # EmailService, DriveService
│   │   ├── Helpers/          # ActivityLogHelper, TotpHelper
│   │   └── Middleware/       # AuthMiddleware (JWT validation)
│   └── database/
│       ├── schema.sql        # Full schema (fresh installs)
│       └── migrations/       # vX.X.X.sql per-version migrations
│
├── relay/                    # PHP files deployed to oauth.wpfoss.com
│   ├── validate-license.php  # Public — proxies license validation to Keygen
│   ├── license-create.php    # Admin — creates licenses in Keygen
│   ├── license-admin.php     # Admin UI — issue, suspend, revoke, manage machines
│   ├── rollout-admin.php     # Admin UI — manage rollout channels and early access
│   ├── version.php           # Public — returns version info with channel support
│   ├── register.php          # Public — logs new installs
│   ├── relay.php             # Google OAuth relay
│   ├── admin.php             # Google credentials admin
│   ├── create-checkout-session.php  # Payment — creates Stripe checkout session
│   ├── stripe-webhook.php    # Payment — Stripe signed webhook, issues licenses
│   ├── resend-api.php        # Payment — JSON API for license email resend
│   ├── payments-config.php   # Payment — Stripe + Keygen + ZeptoMail credentials
│   ├── logout.php            # Clears browser Basic Auth credentials
│   └── .htaccess             # Blocks JSON data files from HTTP access
│
├── wikihub/                  # PHP pages deployed to wpfoss.ke/wikihub/
│   ├── index.php             # WikiHub product landing page
│   ├── buy.php               # Purchase form (posts to create-checkout-session.php)
│   ├── purchase-success.php  # Post-payment thank-you page
│   ├── purchase-cancel.php   # Stripe cancel redirect page
│   └── resend.php            # License email resend form
│
├── .github/workflows/
│   └── release.yml           # GitHub Actions: tag -> build -> publish to wikihub-releases
├── build.ps1                 # Windows build script: React + PHP + obfuscation -> ZIPs
├── CLIENT_SETUP_GUIDE.md     # Full owner setup guide: purchase → install → usage
├── OWNER_GUIDE.md            # Owner/Admin guide for WikiHub application features
├── USER_GUIDE.md             # Regular user guide
├── OAUTH_ADMIN_GUIDE.md      # Relay admin guide (Brian — oauth.wpfoss.com)
└── CHANGELOG.md              # Version history
```

---

## 3. Phase 1 — Foundation: React + PHP + Laragon

### What was built

The project started as a link/category document management tool. The first version had:

- **React 18 frontend** bootstrapped with Create React App, styled with Tailwind CSS
- **PHP 8 backend** — a completely framework-free flat router in `index.php` using a chain of `if/elseif` blocks matching `$method` + `$path`
- **MySQL database** with tables for `organizations`, `users`, `user_roles`, `categories`, `links`, `jwt_blacklist`, `login_attempts`, `password_reset_tokens`
- **JWT authentication** using the Firebase JWT library (encode/decode only — no Google SDK on server)
- **Rate limiting** — `login_attempts` table, 5 failures per 15-minute window, PHP calculates the cutoff timestamp directly (MySQL `INTERVAL` cannot be parameterized in PDO)
- **Password reset** — `password_reset_tokens` table, PHPMailer sends reset emails via Gmail SMTP with a 16-character App Password

### Local development with Laragon

[Laragon](https://laragon.org) was used throughout development as the local PHP + MySQL + Apache environment on Windows.

**Setup steps performed:**
1. Installed **Laragon Full** from laragon.org — includes Apache, MySQL 8, PHP 8.x, HeidiSQL
2. Selected PHP 8.1+ from Laragon menu (`Menu -> PHP -> 8.x`)
3. Placed `php-server/` in `C:\laragon\www\` — Laragon auto-creates `http://php-server.test/`
4. Configured Apache virtual host `DocumentRoot` to point to `php-server/public/` so `index.php` is the router entry point
5. Created `wpfoss_db` database in **HeidiSQL** (bundled with Laragon, connects to `127.0.0.1:3306`)
6. Ran `php-server/database/schema.sql` in HeidiSQL SQL tab to create all tables
7. Ran `composer install` in `php-server/` to install PHPMailer and Firebase JWT into `vendor/`
8. Ran React frontend with `npm start` from `document-management/`, with `REACT_APP_API_URL` in `.env.local` pointing to `http://localhost:8080`

**Key early decisions:**
- PHP chosen over Spring Boot for Hostinger shared hosting compatibility — shared hosts do not provide a JVM
- Flat `if/elseif` router instead of a framework — avoids Composer framework dependencies on the production server in early iterations
- `DB_HOST=localhost` not `127.0.0.1` — Hostinger MySQL uses a Unix socket; `127.0.0.1` causes `Access denied for user`

### SMTP email (Gmail App Password)

Gmail SMTP was configured for password reset emails:
1. Enabled 2FA on the Gmail account
2. Generated a 16-character App Password at `myaccount.google.com/apppasswords`
3. Stored in `.env` as `SMTP_PASS` — must have no spaces

---

## 4. Phase 2 — Multi-Tenant SaaS (Spring Boot pivot)

### What was attempted

Before committing to PHP for production, a **Spring Boot + PostgreSQL** backend was prototyped for a multi-tenant SaaS model:

- Java 17 + Maven
- Hibernate JPA with auto DDL on startup
- PostgreSQL 14 on port 5432
- REST API on port 8081

### Why it was abandoned

Hostinger shared hosting does not support JVM applications. Spring Boot requires a dedicated server or VPS. PHP was confirmed as the permanent backend.

### Multi-tenant design (later pivoted away from)

The early design had:
- Multiple organisations signing up independently
- A **Super Admin** role (`ROLE_SUPER_ADMIN`) with a platform-level dashboard
- Organisations starting in `pending` status until a super admin verified them
- A `VerifyOrganizationsPage` with pending and rejected tabs
- Organisation-level data isolation across all queries

This entire concept was replaced by the single-org self-hosted architecture in Phase 5.

---

## 5. Phase 3 — Google OAuth & Drive Integration

### External setup — Google Cloud Console

All steps performed manually at [console.cloud.google.com](https://console.cloud.google.com):

1. **Created project**: `WP-FOSS DMS`
2. **Enabled APIs** (APIs & Services -> Library):
   - Google Sheets API
   - Google Drive API
   - Google Docs API
3. **OAuth Consent Screen** (APIs & Services -> OAuth consent screen):
   - User type: External
   - App name: `WP-FOSS DMS`
   - Support email + developer contact: admin email address
   - Status: Testing (manually add Gmail test users here — without this, Google shows "Access blocked")
   - Scopes used at runtime: `openid`, `email`, `drive.file`, `spreadsheets`, `documents`
4. **Created OAuth 2.0 Client ID** (APIs & Services -> Credentials -> Create Credentials):
   - Type: Web application
   - Authorized JavaScript origins: `http://localhost:3000` and `https://your-domain.com`
   - Authorized redirect URIs: none (popup / postmessage flow — no redirects needed)
   - **Client ID**: `<YOUR_GOOGLE_CLIENT_ID>.apps.googleusercontent.com`

> The Client ID is baked into the React build at compile time via `REACT_APP_GOOGLE_CLIENT_ID` in `.env.production`.
> No Google SDK is installed on the PHP server — ID token verification is a single HTTP GET to
> `https://oauth2.googleapis.com/tokeninfo?id_token=TOKEN` (Google's free public endpoint).

### npm package installed

```bash
npm install @react-oauth/google
```

Provides `<GoogleOAuthProvider>`, `<GoogleLogin>` (returns ID token), and `useGoogleLogin` hook (returns access token).

### Google Sign-In / Sign-Up

- `<GoogleOAuthProvider clientId={...}>` wraps the entire app in `index.js`
- Login page shows "Continue with Google" button using `<GoogleLogin>`
- PHP `AuthController::googleSignin()` — verifies ID token, looks up user by `google_id` then by email (auto-linking), issues DMS JWT
- New Google user: returns `{ status: "new" }` → frontend redirects to signup with email pre-filled
- `users.google_id` column added (VARCHAR 255, UNIQUE index)

### Export to Google (browser-side, no server involvement)

Uses `useGoogleLogin` hook which returns an OAuth access token for calling Google REST APIs directly from the browser:

- **Export to Sheets**: creates spreadsheet via `POST https://sheets.googleapis.com/v4/spreadsheets`, one tab per category with `[Title, URL]` rows
- **Export to Docs**: creates document via `POST https://docs.googleapis.com/v1/documents`, HEADING_1 per category with bullet-point links
- **Export to Drive**: multipart upload of the DMS JSON export via `POST https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart`
- **Org-restricted sharing**: after creation, `drive.file` write permission granted per verified org member email — not `type: "anyone"`

### Import from Google

User pastes a Google Sheets, Docs, or Drive URL:
- **Sheets**: extract sheet ID, fetch tab names, fetch row values per tab, build DMS `{ categories: {...} }` format
- **Drive**: fetch file content via `GET .../files/{id}?alt=media`, parse as DMS JSON
- **Docs**: fetch document structure via `GET https://docs.googleapis.com/v1/documents/{id}`, parse HEADING paragraphs as categories and bullet lines as links

### Google Apps Script (optional automation tool)

A separate Apps Script project connects directly to the DMS API for automated export/import without manual download/upload.

**Setup performed:**
1. Opened [script.google.com](https://script.google.com) -> New Project -> renamed `WP-FOSS DMS`
2. Pasted complete `Code.gs` script (functions: `exportToSheets`, `importFromSheets`, `exportToDrive`, `importFromDrive`, `exportToDoc`, `importFromDoc`, `setupTeamFolder`)
3. Stored credentials in **Script Properties** (Project Settings -> Script Properties):
   - `DMS_USERNAME` — service account username (`dms-script`)
   - `DMS_PASSWORD` — service account password
4. First-time authorization: ran `setupTeamFolder()`, clicked through Google's permission prompt
5. Script auto-calls `POST /api/auth/signin` before every run to get a fresh JWT — no copy-pasting tokens needed

---

## 6. Phase 4 — Platform Expansion

A large batch of features added across database, backend, and frontend to support org management, access control, notifications, and activity logging.

### Database additions
- `force_password_change` column on `users`
- `status` enum on `organizations` (`pending/verified/rejected/suspended`)
- `visibility` enum on `categories` (`public/restricted/draft`)
- `category_user_access` table — per-user restricted category grants
- `activity_log` table — immutable admin audit trail
- `notifications` table — in-app per-user notifications
- `platform_announcements` and `announcement_dismissals` tables

### Backend additions
- `ActivityLogHelper` — writes to `activity_log` on all significant admin actions
- `EmailService` — 4 new email templates (org verified, rejected, suspended, announcement)
- `AdminController` — 10+ new methods: bulk verify, manage announcements, activity log, org status changes
- `OrganizationController::reject()` — sends rejection email with typed reason
- `AuthController` — suspension check at login (suspended org = 403 before JWT is issued)
- `CategoryController` — visibility filter, `setAccess()`, `getAccess()` for restricted categories
- `LinkController` — move (between categories) and duplicate operations
- `NotificationsController` and `AnnouncementsController`

### Frontend additions
- `NotificationsContext` — polls `GET /api/notifications` every 30 seconds
- `SuperAdminDashboard` — 4-tab dashboard: Stats, Organisations, Activity, Announcements
- `UserManagement` — invited badge, bulk verify, resend invite, role management
- `VerifyOrganizationsPage` — pending and rejected tabs
- Dashboard bell icon + notification panel + announcement banners
- Force-password-change modal (intercepts first login after admin reset)
- `CategoryCard` — draft badge, visibility toggle, restrict access button
- `LinkItem` — move and duplicate modals
- `ManageCategoryAccessModal` and `DuplicateLinksModal`

### Admin password security overhaul
- `createUser()` no longer accepts a password — generates random placeholder, sends 48-hour invite email
- `resetUserPassword()` no longer accepts a new password — sends 24-hour reset email to the user directly
- Both reuse `password_reset_tokens` table with `expires_at` column
- If email fails, response includes `setupUrl`/`resetUrl` so admin can copy and share a manual link

---

## 7. Phase 5 — Single-Org Architecture Pivot

The project pivoted from a multi-tenant SaaS to a **self-hosted single-org product**. A customer buys WikiHub, deploys it on their own server, and it serves their organisation only.

### Role restructure

- `ROLE_SUPER_ADMIN` removed — replaced by `ROLE_OWNER`
- Owner = full admin + exclusive Google Drive connect access
- **Custom roles** added (`custom_roles` table, org-scoped) — admins can create department/team roles (e.g. "Marketing", "Engineering")
- Category access now controlled by role (`category_role_access`) instead of per-user grants

### Two-factor authentication (TOTP)

- `TotpHelper.php` — pure PHP HMAC-SHA1 implementation, no external library
- `users.totp_secret` and `users.totp_enabled` columns added
- Login flow: if TOTP enabled, returns `pendingToken` (short-lived JWT) → frontend shows 6-digit prompt → second request exchanges `pendingToken` + TOTP code for full JWT
- QR code generated client-side using `otpauth://` URI passed to `api.qrserver.com` — no secret sent to a third party
- Compatible with Google Authenticator, Authy, and any RFC 6238 app

### First-run setup wizard

- `GET /api/auth/setup-status` endpoint — returns `{ setupRequired: true }` if no users exist
- `SignupPage` shows full setup wizard if no users, shows "Invite Only" once setup is complete
- No manual SQL needed for first admin — the wizard creates org + owner in one step

### Routes removed / redirected

- `/superadmin` and `/superadmin/announcements` redirect to `/dashboard`
- `VerifyOrganizationsPage` redirects to `/dashboard`
- Announcements endpoint moved to `/owner/announcements`
- `isSuperAdmin` in `AuthContext` replaced by `isOwner`

### Web installer (`install.php`)

- Self-contained PHP page that collects DB credentials, JWT secret, org name, and owner account
- Runs `schema.sql`, creates org + owner, writes `api/.env`, then **self-deletes**
- Replaces all the manual SQL bootstrap steps from earlier phases
- Records `1.0.0` in `schema_migrations` so the baseline migration is never re-applied

---

## 8. Phase 6 — WikiHub Drive Sync (Google Apps Script)

A persistent **Drive mirror** was implemented so every category becomes a Drive folder and every link becomes a shortcut or `.txt` file. The Drive structure mirrors the DMS in real time.

### Google Apps Script — setup performed manually

1. Opened [script.google.com](https://script.google.com) -> New Project -> `WikiHub DMS Sync`
2. Pasted the canonical `WikiHub-DMS-Sync.gs` script from `php-server/scripts/`
3. Deployed as **Web App**: Execute as Me, access Anyone — copied the Web App URL
4. Ran `runSetup()` with:
   - `WEBHOOK_URL` = `https://your-domain.com/api/webhooks/drive`
   - `DMS_SECRET` = strong random secret (must match `APPS_SCRIPT_SECRET` in PHP `.env`)
5. First-time authorization: clicked "Review permissions" -> Allow (Drive, Sheets, Docs)
6. Ran `setupPollingTrigger()` to create a 5-minute time-based trigger for Drive -> DMS webhook notifications

### What the Apps Script does

| Action | Result in Drive |
|---|---|
| `findOrCreateRootFolder` | Creates `WikiHub - OrgName` in Drive root if not present |
| `createFolder` | Creates a category subfolder inside the root |
| `createShortcut` | Drive links become Drive shortcuts |
| `createTextFile` | External URLs become `.txt` files containing the URL |
| `setPermissions` | Admins get `writer`, regular users get `reader` on the root folder |
| `pollDriveChanges` | Detects new Drive items and POSTs webhook events to PHP |

### PHP backend additions

- `DriveService` — exchanges auth code for refresh token (stored AES-256-CBC encrypted in `users.google_refresh_token`), refreshes tokens automatically before Drive API calls
- `WikiHubController::setup()` — initial bulk sync: creates root folder, syncs all categories and links (additive only — never deletes from Drive)
- `WikiHubController::syncCategory()` / `syncLink()` — called on every create/update to keep Drive current
- `WebhookController::driveEvent()` — receives Apps Script notifications, creates new DMS categories/links from Drive folder additions

---

## 9. Phase 7 — Licensing System (Keygen.sh + Relay)

WikiHub became a paid product. Each installation requires a license key issued by Brian.

### Keygen.sh account setup — performed manually

1. Signed up at [keygen.sh](https://keygen.sh) with `your@email.com` — selected **Dev tier** (free, up to 100 licenses)
2. In dashboard: **Products -> New Product** — named it `WP-FOSS` — copied **Product ID**
3. **Policies -> New Policy** — `WP-FOSS Standard`:
   - Max Machines: `1`
   - Floating: `false`
   - Strict: `true`
   - Require Fingerprint Scope: `true`
   - Copied **Policy ID**
4. **Settings -> Account** — copied **Account ID**
5. **Tokens -> New Token** — type: Product Token — copied token (**shown once only, saved to password manager**)

### Relay server — `your-relay-domain.com`

The relay sits between customer installations and Keygen. It holds the admin Keygen token (customers never see it) and proxies all validation.

Deployed to Hostinger shared hosting at `your-relay-domain.com` (`public_html/`).

**Files and their access level:**

| File | Access | Purpose |
|---|---|---|
| `validate-license.php` | Public | Validates key + token + fingerprint, auto-activates new machine |
| `license-create.php` | Basic Auth | Creates license + per-license token in Keygen, emails customer |
| `license-admin.php` | Basic Auth | Dashboard: issue, suspend, reactivate, revoke, manage machines |
| `rollout-admin.php` | Basic Auth | Release channel management: default / early access, AJAX email search |
| `version.php` | Public (GET) | Returns version info based on rollout channel for this license key |
| `register.php` | Public (POST) | Logs new installs to `domains.json`, emails admin |
| `relay.php` | Public (POST) | Google OAuth relay (exchanges auth codes for tokens) |
| `admin.php` | Basic Auth | Google OAuth credential management |

**Basic Auth** is PHP-level — reads `.htpasswd` directly with `password_verify()`. This works on Hostinger shared hosting where Apache `AuthUserFile` cannot be configured.

**Data files stored in `public_html/` (HTTP access blocked via `.htaccess`):**

| File | Created by | Purpose |
|---|---|---|
| `.htpasswd` | Manually on server | Admin credentials (never in git or ZIP) |
| `rollout.json` | Manually on first deploy | Channel version config |
| `version-cache.json` | Auto by `version.php` | 1-hour GitHub API cache |
| `domains.json` | Auto by `register.php` | Install log |

> **Hostinger SSH restriction**: Write access is restricted to `public_html/` only.
> Files cannot be written to parent directories. This is why `rollout.json` and
> `version-cache.json` are stored inside `public_html/` (not above it) and protected
> by `.htaccess` `FilesMatch` rules instead.

### Credentials pattern

All relay credentials are hardcoded as PHP `define()` constants (same pattern as Google Client Secret in `relay.php`):

```
KEYGEN_ACCOUNT_ID      -- your Keygen account UUID
KEYGEN_PRODUCT_TOKEN   -- admin-level token (NEVER shipped to customers)
KEYGEN_POLICY_ID       -- the WP-FOSS Standard policy UUID
ZEPTOMAIL_KEY          -- API key for transactional email
```

### Machine fingerprint

```php
$fingerprint = md5($_SERVER['HTTP_HOST'] . $_SERVER['SERVER_ADDR']);
```

Ties the license to a specific server + domain. Same server + domain = same fingerprint = always passes. New server or new domain = new fingerprint = fails until the old machine is deactivated and re-registered.

### License validation flow (automated, daily)

1. Customer server POSTs `{ key, token, fingerprint }` to `validate-license.php`
2. Relay calls Keygen: `POST /licenses/actions/validate-key` with fingerprint scope
3. If Keygen returns "fingerprint not activated" → relay calls `POST /machines` to register it, re-validates
4. Returns `{ valid: bool, detail: string }` — the first call from a new install auto-activates the machine

### Daily background check in `index.php`

Added at the top of every PHP request:
- Reads `WPFOSS_LICENSE_KEY`, `WPFOSS_LICENSE_TOKEN`, `WPFOSS_LICENSE_FINGERPRINT` from `.env`
- If no key set → skip (dev installs work without a license)
- Reads `license_last_checked` from `settings` DB table
- If last check < 24h ago → use cached result (no external call)
- If 24h passed → POST to relay, update `license_last_checked`
- On failure: increments `license_fail_count` in `settings`
- After 4 consecutive failed days → all API routes return **HTTP 402**
- Frontend intercepts 402: clears auth tokens, redirects to `/?license_suspended=1`, shows red banner

**Grace period:** 3 days of failed validation continue to work. Day 4 blocks the API.

### Install wizard — license gate added

Two steps inserted before the existing setup form:

- **Step 0A — Legal acceptance**: 3 required checkboxes (Terms of Service, Privacy Policy, Source-Available License) — JavaScript blocks the next step until all are checked
- **Step 0B — License validation**: customer enters License Key + License Token → PHP POSTs to relay with server fingerprint → on success, PHP session stores validated credentials → setup form is revealed

On install completion, `.env` is written with:
```
WPFOSS_LICENSE_KEY=C1B6DE-...
WPFOSS_LICENSE_TOKEN=key/...
WPFOSS_LICENSE_FINGERPRINT=abc123...
```

### ZeptoMail — relay transactional email

All relay-generated emails (license issued, suspended, reactivated, revoked, migration instructions) use the ZeptoMail API:
- Direct `curl` POST to `https://api.zeptomail.com/v1.1/email` with Bearer token
- No SMTP library needed on the relay server
- `ZEPTOMAIL_KEY` stored as a PHP constant in `license-admin.php`

### Server migration flow

1. Admin clicks **Deactivate** on the old machine in `license-admin.php`
2. Admin clicks **Send Migration Email** — customer receives `reregister.php` with step-by-step instructions
3. Customer uploads `reregister.php` to new server, opens it in browser
4. Script POSTs the new fingerprint to `validate-license.php` which auto-activates the new machine
5. License is now bound to the new server

---

## 10. Phase 8 — Versioning, Auto-Update & Distribution

### Two GitHub repositories setup

| Repo | Visibility | Purpose |
|---|---|---|
| `YourOrg/wikihub` | Private | All source code |
| `YourOrg/wikihub-releases` | Public | What customers download — ZIPs and SQL files |

**RELEASES_PAT setup (one-time, performed manually):**
1. GitHub -> Settings -> Developer Settings -> Personal Access Tokens -> Fine-grained tokens
2. Created token scoped to `YourOrg/wikihub-releases` with `Contents: Read and Write`
3. Copied token value
4. Went to `YourOrg/wikihub` -> Settings -> Secrets and variables -> Actions
5. Created secret named `RELEASES_PAT` with the token value

> The automatic `GITHUB_TOKEN` only has access to the repo the workflow runs in.
> `RELEASES_PAT` is what allows writing to the separate public releases repo.

### GitHub Actions — `release.yml`

Triggered on any tag matching `v*.*.*` pushed to the private repo:

```bash
git tag v1.1.0
git push --tags
```

The workflow automatically:
1. Runs `composer install --no-dev` -> builds `php-server.zip`
2. Runs `npm run build` -> builds `react-build.zip`
3. Copies `php-server/database/migrations/v1.1.0.sql` as `migrations.sql`
4. Extracts the `## [1.1.0]` section from `CHANGELOG.md` as release notes
5. Creates a GitHub Release on `YourOrg/wikihub-releases` with all three assets attached
6. Creates a source-only release on the private repo

**Asset names are fixed** — `version.php` on the relay parses these exact names:
- `php-server.zip`
- `react-build.zip`
- `migrations.sql`

### Rollout channels — `rollout.json`

Controls which version each customer install sees on its next update check.
Managed via `rollout-admin.php`. Stored in `public_html/` on the relay, HTTP access blocked via `.htaccess`.

```json
{
  "channels": {
    "default": "1.0.0",
    "early_access": "1.1.0"
  },
  "early_access_keys": [
    "C1B6DE-39A6E3-..."
  ]
}
```

**Typical rollout sequence:**
```
Day 1: git tag v1.1.0 && git push --tags   (GitHub Actions builds and publishes)
Day 1: In rollout-admin: set Early Access -> 1.1.0, add 1-2 test customer keys
Day 3: No issues reported -> click "Roll Out v1.1.0 to Everyone"
Day 3: All installs see the update on their next check (within 1 hour due to version-cache)
```

### In-app update system

Owner sees a green banner on Dashboard or visits **Settings -> Application**.

1. Frontend calls `GET /api/system/version` -> `SystemController::versionInfo()` proxies to `version.php` on relay
2. `version.php` reads `rollout.json` for this license key's channel, checks `version-cache.json` (1-hour GitHub API cache), returns `{ current, latest, hasUpdate, releaseNotes, publishedAt, assets }`
3. Owner clicks "View & Update" -> `UpdateModal` opens with release notes and package list
4. Modal applies packages in order: `migrations` -> `php` -> `react`
5. Each step POSTs to `POST /api/system/update` with `{ asset: "migrations"|"php"|"react" }`
6. `SystemController::applyUpdate()` downloads the ZIP/SQL from GitHub releases and applies it:
   - `php`: extracts over `api/` directory, skipping `.env` and `.htaccess`
   - `react`: extracts over `public_html/`, skipping `.htaccess`
   - `migrations`: checks `schema_migrations` table first, runs SQL if not yet applied, records version

### Database migrations

- Each version with schema changes has `php-server/database/migrations/vX.X.X.sql`
- SQL must be idempotent (`IF NOT EXISTS`, `ON DUPLICATE KEY UPDATE`, etc.)
- `schema_migrations` table tracks applied versions — `applyMigrations()` checks before running
- `install.php` inserts `1.0.0` into `schema_migrations` at setup — baseline is never re-applied

---

## 11. Phase 9 — Obfuscation & Build Pipeline

### Yakpro-PO (PHP Obfuscation)

To protect source code shipped to customers, PHP source is obfuscated before packaging.

**One-time local setup:**
1. Cloned [Yakpro-PO](https://github.com/pk-fr/yakpro-po) into `C:\Tools\yakpro-po\`
2. PHP must be on PATH or Laragon's PHP is auto-detected by `build.ps1` at `C:\laragon\bin\php\*\php.exe`

**How obfuscation runs in `build.ps1`:**
1. PHP source is staged to `_build_tmp/api/src/`
2. Yakpro-PO runs: `php C:\Tools\yakpro-po\yakpro-po.php src/ -o src_obfuscated/`
3. Output lands at `src_obfuscated/yakpro-po/obfuscated/`
4. If output exists, the original `src/` is replaced with the obfuscated version
5. ZIP is created from the obfuscated staging directory
6. If Yakpro-PO or PHP is not found, build continues with plain source and prints a warning

### `build.ps1` — unified Windows build script

Run from the project root in PowerShell:
```powershell
.\build.ps1
```

Produces:

| Output | Contents | Deploy to |
|---|---|---|
| `deploy.zip` | React build + PHP backend (obfuscated src) + vendor | `public_html/` on customer server |
| `deploy-relay.zip` | All relay PHP files flat (incl. payment files) | `public_html/` on `oauth.wpfoss.com` |
| `deploy-wikihub.zip` | All wikihub/ purchase pages | `public_html/wikihub/` on `wpfoss.ke` |

**Why `.NET ZipArchive` instead of `Compress-Archive`:**
Windows `Compress-Archive` writes ZIP entries using backslash paths (`vendor\phpmailer\phpmailer\SMTP.php`). When extracted on Linux, these become literal flat filenames instead of a directory tree, which breaks PHP's Composer autoloader entirely. The script uses `.NET ZipArchive` directly and forces forward-slash paths in all entry names.

**Files excluded from ZIPs:**
- `.env` files (customer creates via `install.php`)
- `relay/rollout.json` (live data file — manually created on relay server)
- Build artifacts (`deploy.zip`, `deploy-relay.zip`)

---

## 12. Phase 10 — Payment System (Stripe)

WikiHub became available for self-service purchase via a Stripe-powered checkout flow at `https://wpfoss.ke/wikihub/`.

### Architecture decision — two-domain separation

The purchase flow is split to keep secrets off the customer-facing site:

| Domain | Role | Secrets |
|---|---|---|
| `wpfoss.ke/wikihub/` | Customer-facing UI — landing page, buy form, success/cancel/resend pages | None |
| `oauth.wpfoss.com/` | All backend logic — Stripe API, Keygen, ZeptoMail | Stripe keys, Keygen token, ZeptoMail key |

### Purchase flow

```
Customer visits wpfoss.ke/wikihub/
      ↓
buy.php — email input form (HTML POST, no JS required)
      ↓ POST
oauth.wpfoss.com/create-checkout-session.php
      ↓ Stripe API creates session, redirect to Stripe
Stripe hosted checkout page
      ↓ payment complete
wpfoss.ke/wikihub/purchase-success.php
                                   ↓ (async, Stripe → relay)
                    stripe-webhook.php (signed, validated)
                          → Keygen: create license + token
                          → purchases.json: append record
                          → ZeptoMail: email customer key + token
                          → ZeptoMail: notify brian@wpfoss.com
```

### Files added

| File | Purpose |
|---|---|
| `relay/payments-config.php` | Central config: Stripe keys, Keygen IDs, ZeptoMail key, pricing |
| `relay/create-checkout-session.php` | Creates Stripe Checkout Session with `price_data` (no Price ID needed) |
| `relay/stripe-webhook.php` | Validates Stripe signature, handles `checkout.session.completed`, issues license |
| `relay/resend-api.php` | JSON endpoint for license email resend; CORS-restricted to `wpfoss.ke` |
| `relay/logout.php` | Returns 401 to clear browser Basic Auth credentials |
| `wikihub/index.php` | Product landing page with pricing and CTA |
| `wikihub/buy.php` | Email form that posts to `create-checkout-session.php` |
| `wikihub/purchase-success.php` | Post-payment confirmation with 4-step onboarding instructions |
| `wikihub/purchase-cancel.php` | Stripe cancel redirect page |
| `wikihub/resend.php` | Fetch-based form that calls `resend-api.php` |

### Currency note — KES in Stripe

KES (Kenyan Shilling) is **not a zero-decimal currency**. Stripe uses 100 subdivisions:
- KES 100 = `10000` units in the Stripe API (same pattern as USD cents)
- Stripe minimum: approximately KES 65 to meet the $0.50 USD floor
- Config: `STRIPE_AMOUNT = 10000` for KES 100 test price

### Stripe account setup performed

1. Created Stripe account at [stripe.com](https://stripe.com)
2. Created test product with `price_data` inline (no static Price ID — price passed per session)
3. Created webhook endpoint: `https://oauth.wpfoss.com/stripe-webhook.php`
   - Event: `checkout.session.completed`
4. Copied webhook signing secret → `STRIPE_WEBHOOK_SECRET` in `payments-config.php`
5. Test mode active (`sk_test_...`) — ready to switch to live keys when Stripe account verified

### Build pipeline additions

`build.ps1` now produces three ZIPs:

| Output | Contents | Deploy to |
|---|---|---|
| `deploy.zip` | React build + PHP backend (obfuscated) + vendor | `public_html/` on customer server |
| `deploy-relay.zip` | All relay PHP files (incl. payment files) | `public_html/` on `oauth.wpfoss.com` |
| `deploy-wikihub.zip` | All wikihub/ PHP pages | `public_html/wikihub/` on `wpfoss.ke` |

---

## 13. External Tools & Services

### Laragon (Local Development)

- **Download**: [laragon.org](https://laragon.org) (Full version)
- **Purpose**: Windows-native local dev stack — Apache, MySQL 8, PHP 8.x, HeidiSQL, all bundled
- **PHP detection by build.ps1**: `C:\laragon\bin\php\*\php.exe` (auto-detected when PHP not on PATH)
- **HeidiSQL**: bundled database GUI, connects to `127.0.0.1:3306`, user `root`, no password (Laragon default)
- **Virtual host**: Laragon auto-creates `http://appname.test/` for any folder in `C:\laragon\www\`

### Yakpro-PO (PHP Obfuscator)

- **GitHub**: [github.com/pk-fr/yakpro-po](https://github.com/pk-fr/yakpro-po)
- **Install location**: `C:\Tools\yakpro-po\yakpro-po.php`
- **Usage**: `php yakpro-po.php <source_dir> -o <output_dir>`
- **Invoked by**: Step 3.5 in `build.ps1` — runs after PHP staging, before ZIP creation

### Google Cloud Console

- **URL**: [console.cloud.google.com](https://console.cloud.google.com)
- **Project**: `WP-FOSS DMS`
- **Client ID**: `<YOUR_GOOGLE_CLIENT_ID>.apps.googleusercontent.com`
- **Enabled APIs**: Google Sheets API, Google Drive API, Google Docs API
- **Consent screen status**: External, Testing mode — add Gmail test users at APIs & Services -> Audience -> Test users
- **Authorized origins**: `http://localhost:3000`, `https://your-domain.com`
- **When to return**: adding a new customer domain, moving to Production status (Publish App button), rotating the Client ID

### Keygen.sh (License Management SaaS)

- **URL**: [keygen.sh](https://keygen.sh)
- **Account**: `your@email.com` (Dev tier — up to 100 licenses, free)
- **Product**: `WP-FOSS`
- **Policy**: `WP-FOSS Standard` (1 machine, strict, fingerprint required)
- **Admin dashboard for licenses**: `https://your-relay-domain.com/license-admin.php` (Basic Auth)
- **Admin dashboard for rollout**: `https://your-relay-domain.com/rollout-admin.php` (Basic Auth)

### ZeptoMail (Relay Transactional Email)

- **URL**: [zeptomail.com](https://zeptomail.com)
- **Purpose**: All emails triggered by relay actions — license issued, suspended, revoked, migration
- **Integration**: Direct `curl` POST to `https://api.zeptomail.com/v1.1/email` with Bearer token
- **Key stored**: `ZEPTOMAIL_KEY` constant hardcoded in `license-admin.php`

### Stripe (Payments)

- **URL**: [dashboard.stripe.com](https://dashboard.stripe.com)
- **Purpose**: Self-service WikiHub purchase checkout
- **Integration**: `price_data` inline per session (no static Price ID) — `create-checkout-session.php` + `stripe-webhook.php`
- **Currency**: KES — passes amount × 100 (KES 100 = `10000` units)
- **Webhook**: `checkout.session.completed` → triggers license issuance
- **Test mode active**: switch to live by updating `payments-config.php` (see `relay/STRIPE_IMPLEMENTATION.md`)

### Hostinger (Web Hosting)

- **Panel**: [hpanel.hostinger.com](https://hpanel.hostinger.com)
- **Customer install**: `your-domain.com` — Shared hosting, Apache, PHP 8, MySQL
- **Relay server**: `your-relay-domain.com` — Shared hosting, Apache, PHP 8
- **File Manager**: browser-based, used for uploading ZIPs and extracting them
- **SSH restriction**: write access restricted to `public_html/` only — cannot create files in parent directories
- **Critical**: `DB_HOST=localhost` not `127.0.0.1` — Hostinger MySQL is socket-based; `127.0.0.1` causes `Access denied`

### GitHub

- **Private source**: `YourOrg/wikihub`
- **Public distribution**: `YourOrg/wikihub-releases`
- **`RELEASES_PAT` secret**: fine-grained PAT with `Contents: Read and Write` on `wikihub-releases`, stored in `wikihub` repo secrets
- **Releases**: tagged automatically by GitHub Actions on `v*.*.*` push — three assets per release

---

## 14. Deployment (Hostinger)

### Customer server — `your-domain.com`

```
public_html/
├── index.html          # React SPA shell
├── .htaccess           # SPA routing (serves index.html for all routes except /api)
├── static/             # Compiled React JS/CSS bundles
│   ├── css/
│   └── js/
├── api/
│   ├── index.php       # PHP router — all API requests
│   ├── install.php     # Web installer (self-deletes after successful setup)
│   ├── reregister.php  # License re-binding (uploaded manually when server migrates)
│   ├── .htaccess       # Blocks src/, vendor/, .env, composer files from HTTP
│   ├── .env            # Secrets: DB, JWT, SMTP, license key/token/fingerprint
│   ├── src/            # PHP controllers, services, helpers, middleware
│   └── vendor/         # Composer: PHPMailer, Firebase JWT
└── database/
    └── schema.sql      # Reference copy
```

### Relay server — `oauth.wpfoss.com`

```
public_html/
├── relay.php
├── admin.php
├── validate-license.php
├── license-create.php
├── license-admin.php
├── rollout-admin.php
├── version.php
├── register.php
├── create-checkout-session.php
├── stripe-webhook.php
├── resend-api.php
├── payments-config.php
├── logout.php
├── .htaccess               # Blocks rollout.json, version-cache.json, domains.json, purchases.json from HTTP
├── .htpasswd               # Admin credentials (never in git or any ZIP)
├── rollout.json            # Channel config (created manually on first deploy)
├── purchases.json          # Auto-created by stripe-webhook.php on first payment
└── version-cache.json      # Auto-created by version.php
```

### WikiHub purchase pages — `wpfoss.ke/wikihub/`

```
public_html/wikihub/
├── index.php               # Product landing page
├── buy.php                 # Purchase email form
├── purchase-success.php    # Post-payment thank-you page
├── purchase-cancel.php     # Stripe cancel redirect
└── resend.php              # License email resend
```

### First deploy of relay — manual steps

After uploading and extracting `deploy-relay.zip`:

```bash
# Generate bcrypt hash locally:
php -r "echo password_hash('your-admin-password', PASSWORD_BCRYPT) . PHP_EOL;"

# In Hostinger File Manager, create .htpasswd in public_html/:
# Contents: admin:$2y$10$...the_hash_above...

# Create rollout.json in public_html/:
# Contents:
{"channels":{"default":"1.0.0","early_access":"1.0.0"},"early_access_keys":[]}
```

### Redeployment checklist

**Customer server — PHP backend changed:**
- [ ] Run `build.ps1` to produce `deploy.zip`
- [ ] Delete old `api/src/` and `api/vendor/` from Hostinger — keep `api/.env`
- [ ] Upload and extract `deploy.zip` into `public_html/`

**Customer server — React frontend changed:**
- [ ] Run `build.ps1` (npm build is included)
- [ ] Delete old `static/`, `index.html`, `manifest.json`, `robots.txt` from `public_html/` — keep `.htaccess`
- [ ] Upload and extract the React portion

**Relay server changed:**
- [ ] Run `build.ps1` to produce `deploy-relay.zip`
- [ ] Upload and extract `deploy-relay.zip` to `public_html/` on `your-relay-domain.com`
- [ ] Verify `.htpasswd` and `rollout.json` are still present (they are not in the ZIP)

---

## 15. Current Architecture Diagram

```
Customer browser
       |
       v
https://your-domain.com
       |
       +-- index.html (React SPA)
       |       |
       |       +-- GET  /api/system/version  ──────────────────────+
       |       +-- POST /api/system/update                          |
       |       +-- All other requests -> api/index.php (PHP router) |
       |                                                             |
       v                                                             v
api/index.php                                    your-relay-domain.com/version.php
       |                                                      |
       +-- AuthController   (login, 2FA, Google)              +-- rollout.json
       +-- CategoryController (CRUD, visibility)              +-- version-cache.json (1hr)
       +-- LinkController   (CRUD, move, duplicate)           +-- GitHub Releases API
       +-- SystemController (version check, update)
       +-- WikiHubController (Drive sync setup)   your-relay-domain.com/validate-license.php
       +-- NotificationsController                                   |
       +-- AnnouncementsController                                   v
       |                                                      api.keygen.sh
       v                                                      (license validation)
MySQL database
       |
       +-- organizations, users, user_roles, custom_roles
       +-- categories, category_role_access, links
       +-- jwt_blacklist, login_attempts, password_reset_tokens
       +-- activity_log, notifications, platform_announcements, announcement_dismissals
       +-- settings  (license_last_checked, license_fail_count)
       +-- schema_migrations  (applied update versions)

Google Apps Script (wikihub-dms-sync) <--> DriveService (PHP) <--> Google Drive API
                                               |
                                               v
                                       WebhookController  <-  Drive change events

Customer browser (purchase)
       |
       v
wpfoss.ke/wikihub/buy.php
       | HTML form POST
       v
oauth.wpfoss.com/create-checkout-session.php  ──> Stripe API (create session)
                                                          |
                                                          v
                                                   Stripe Checkout
                                                          |
                                               +----------+----------+
                                               |                     |
                                               v                     v
                             wpfoss.ke/wikihub/         oauth.wpfoss.com/stripe-webhook.php
                             purchase-success.php              |
                                                               +-> Keygen (create license)
                                                               +-> ZeptoMail (email customer)
                                                               +-> purchases.json (log)

         Brian's browser
                |
                v
  oauth.wpfoss.com/license-admin.php   (Basic Auth)
  oauth.wpfoss.com/rollout-admin.php   (Basic Auth)
  oauth.wpfoss.com/admin.php           (Basic Auth)
                |
                +---> api.keygen.sh  (create, suspend, revoke, manage machines)
                +---> api.zeptomail.com  (transactional emails to customers)
                +---> console.cloud.google.com  (add authorized JavaScript origins)

GitHub (Akelo-Shaul/wikihub)
       |  git tag v1.x.x && git push --tags
       v
GitHub Actions (release.yml)
       |
       +-- composer install --no-dev  -> php-server.zip
       +-- npm run build              -> react-build.zip
       +-- migrations/vX.X.X.sql     -> migrations.sql
       +-- CHANGELOG.md excerpt       -> release notes
       |
       v
Akelo-Shaul/wikihub-releases  (public)
       |
       v
SystemController::applyUpdate()  (downloads and applies on customer request)
```

---

## Version History

| Version | Date | Description |
|---|---|---|
| v1.0.0 | 2026-01-01 | Initial WikiHub release — DMS, Google Drive sync, roles, 2FA, single-org, licensing, web installer |
| v1.1.0 | 2026-03-06 | Auto-update system, category auto-numbering, rollout channels, machine management, AJAX email search, relay admin navigation |
| v1.2.0 | 2026-03-09 | Stripe payment system — self-service purchase at wpfoss.ke/wikihub/, automated license issuance, license email resend, relay admin logout, build pipeline for 3 ZIPs |

---

*Built by Akelo Shaul — WP-FOSS / WikiHub*
