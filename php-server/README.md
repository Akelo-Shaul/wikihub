# WikiHub PHP Server

PHP 8 REST API backend for WikiHub — a self-hosted single-org document management system.
Runs on Hostinger shared hosting (Apache, PHP 8, MySQL).

---

## Requirements

- PHP 8.1+
- MySQL 8+ (or MariaDB 10.4+)
- Composer

On Windows the easiest local stack is [Laragon](https://laragon.org/download) (Full edition) —
it includes Apache, MySQL 8, PHP 8.x, and HeidiSQL in a single installer.

---

## First-time setup (local development)

### 1. Install PHP dependencies

```bash
composer install
```

### 2. Set up the database

Create a MySQL database (e.g. `wpfoss_db`) and import the schema:

```bash
mysql -u root -p wpfoss_db < database/schema.sql
```

Or paste `database/schema.sql` into HeidiSQL / phpMyAdmin and run it.

### 3. Configure environment

The `.env` file is pre-configured for local development. Edit if your MySQL credentials differ:

```
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=wpfoss_db
DB_USER=root
DB_PASS=
JWT_SECRET=local_dev_secret_key_change_before_production
CORS_ORIGIN=http://localhost:3000

# SMTP (optional for local — needed for invite emails)
SMTP_HOST=smtp.gmail.com
SMTP_PORT=587
SMTP_USER=your@gmail.com
SMTP_PASS=your_app_password
SMTP_FROM=your@gmail.com
SMTP_FROM_NAME=WikiHub
```

### 4. Run the dev server

```bash
php -S localhost:8081 public/index.php
```

API is available at `http://localhost:8081`.

**On Windows with Laragon** (PHP not in PATH):
```powershell
& "C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe" -S localhost:8081 public/index.php
```

---

## Connecting the React frontend

In `document-management/.env.local`:

```
REACT_APP_API_URL=http://localhost:8081
```

Restart the React dev server after changing this file.

---

## First admin account (local dev only)

For production, use the **web installer** (`install.php`) which runs the schema, creates
the org and owner account, writes `.env`, then self-deletes.

For a quick local setup without the installer, create the first user manually:

```sql
INSERT INTO organizations (name) VALUES ('My Org');

INSERT INTO users (username, email, password_hash, verified, created_at)
VALUES ('admin', 'admin@example.com', '$2y$10$...bcrypt_hash...', 1, NOW());

INSERT INTO user_roles (user_id, role) VALUES (LAST_INSERT_ID(), 'ROLE_OWNER');

UPDATE users SET org_id = 1 WHERE username = 'admin';
```

> Generate a bcrypt hash locally:
> ```bash
> php -r "echo password_hash('yourpassword', PASSWORD_BCRYPT);"
> ```

---

## Architecture

| Pattern | Detail |
|---|---|
| Router | Flat `if/elseif` chain in `public/index.php` matching `$method + $path` |
| Auth | JWT (Firebase JWT library) — Bearer token in `Authorization` header |
| Password hashing | `password_hash()` / `password_verify()` (bcrypt) |
| Rate limiting | `login_attempts` table — 5 failures per 15-min window |
| 2FA | TOTP (RFC 6238) via `TotpHelper.php` — pure PHP, no library |
| Email | PHPMailer (SMTP) for app emails; ZeptoMail (relay) for license emails |
| Encryption | AES-256-CBC for Google refresh tokens (`openssl_encrypt`) |
| License check | Daily background call to relay `validate-license.php` — 3-day grace on failure, HTTP 402 on day 4 |

---

## Deploying to production (Hostinger)

The recommended production flow uses the **auto-update system** (GitHub Actions → ZIPs → in-app update).
For a manual deploy:

1. Run `build.ps1` from the project root to produce `deploy.zip`
2. Upload and extract `deploy.zip` into `public_html/` on the server
3. **Keep `api/.env`** — it is excluded from the ZIP automatically
4. Point the subdomain document root to `public_html/` (React SPA) with `api/index.php` as the PHP router

> For a fresh install: upload `install.php` to `public_html/api/`, open it in a browser,
> complete the setup wizard. It writes `.env`, runs the schema, creates org + owner, then self-deletes.

---

## API endpoints (current)

### Auth

| Method | Path | Auth | Description |
|---|---|---|---|
| GET | `/api/auth/setup-status` | Public | Returns `{setupRequired: true}` if no users exist |
| POST | `/api/auth/signin` | Public | Login — returns JWT (or `pendingToken` if 2FA enabled) |
| POST | `/api/auth/verify-totp` | Public | Exchange `pendingToken` + TOTP code for full JWT |
| POST | `/api/auth/signout` | JWT | Blacklist token |
| POST | `/api/auth/forgot-password` | Public | Send password reset email |
| POST | `/api/auth/reset-password` | Public | Apply password reset via token |
| POST | `/api/auth/google-signin` | Public | Verify Google ID token, issue DMS JWT |
| POST | `/api/auth/connect-drive` | JWT | Exchange Google auth code for Drive refresh token |
| POST | `/api/auth/disconnect-drive` | JWT | Remove stored Drive token |

### Admin — Users

| Method | Path | Auth | Description |
|---|---|---|---|
| GET | `/api/admin/users` | Admin | List all users |
| POST | `/api/admin/users` | Admin | Invite user — sends setup email, no password set by admin |
| PUT | `/api/admin/users/{id}/verify` | Admin | Verify a pending user |
| PUT | `/api/admin/users/{id}/role` | Admin | Change user role |
| PUT | `/api/admin/users/{id}/reset-password` | Admin | Send password reset email to user |
| DELETE | `/api/admin/users/{id}` | Admin | Delete user |

### Admin — Roles

| Method | Path | Auth | Description |
|---|---|---|---|
| GET | `/api/admin/roles` | Admin | List custom roles |
| POST | `/api/admin/roles` | Admin | Create custom role |
| DELETE | `/api/admin/roles/{name}` | Admin | Delete custom role |

### Admin — Announcements & Activity

| Method | Path | Auth | Description |
|---|---|---|---|
| GET | `/api/admin/activity-log` | Admin | Activity log (filterable) |
| GET | `/api/owner/announcements` | Owner | List announcements |
| POST | `/api/owner/announcements` | Owner | Post announcement |
| DELETE | `/api/owner/announcements/{id}` | Owner | Delete announcement |

### Organisation

| Method | Path | Auth | Description |
|---|---|---|---|
| GET | `/api/organizations` | JWT | Get current org details |
| PATCH | `/api/organizations/{id}/name` | Owner | Rename the org |

### Categories

| Method | Path | Auth | Description |
|---|---|---|---|
| GET | `/api/categories/dashboard` | JWT | Dashboard categories (visibility-filtered) |
| GET | `/api/categories/available` | JWT | Categories not on user's dashboard |
| POST | `/api/categories` | Admin | Create category |
| PUT | `/api/categories/{id}` | Admin | Update category |
| DELETE | `/api/categories/{id}` | Admin | Delete category |
| PUT | `/api/categories/dashboard` | JWT | Reorder dashboard |
| POST | `/api/categories/{id}/add` | JWT | Add category to dashboard |
| DELETE | `/api/categories/{id}/remove` | JWT | Remove from dashboard |
| PUT | `/api/categories/{id}/visibility` | Admin | Set visibility (public/restricted/draft) |
| GET | `/api/categories/{id}/access` | Admin | Get role access list |
| PUT | `/api/categories/{id}/access` | Admin | Set role access list |

### Links

| Method | Path | Auth | Description |
|---|---|---|---|
| POST | `/api/links/category/{id}` | Admin | Create link |
| PUT | `/api/links/{id}` | Admin | Update link |
| DELETE | `/api/links/{id}` | Admin | Delete link |
| PUT | `/api/links/category/{id}/order` | JWT | Reorder links in category |
| POST | `/api/links/{id}/move` | Admin | Move link to another category |
| POST | `/api/links/{id}/duplicate` | Admin | Duplicate link |

### Notifications

| Method | Path | Auth | Description |
|---|---|---|---|
| GET | `/api/notifications` | JWT | List unread notifications |
| PUT | `/api/notifications/{id}/read` | JWT | Mark notification as read |
| PUT | `/api/notifications/read-all` | JWT | Mark all as read |

### Announcements (user-facing)

| Method | Path | Auth | Description |
|---|---|---|---|
| GET | `/api/announcements` | JWT | Active announcements for this user |
| POST | `/api/announcements/{id}/dismiss` | JWT | Dismiss an announcement |

### System / Updates

| Method | Path | Auth | Description |
|---|---|---|---|
| GET | `/api/system/version` | Owner | Check for available updates via relay |
| POST | `/api/system/update` | Owner | Apply update package (`migrations`, `php`, or `react`) |

### Google Drive / WikiHub Sync

| Method | Path | Auth | Description |
|---|---|---|---|
| POST | `/api/wikihub/setup` | Owner | Create Drive root folder and bulk-sync all categories/links |
| POST | `/api/wikihub/sync-category` | Admin | Sync a single category to Drive |
| POST | `/api/wikihub/sync-link` | Admin | Sync a single link to Drive |
| GET | `/api/wikihub/discrepancies` | Admin | Audit Drive vs DB state |
| POST | `/api/webhooks/drive` | Apps Script | Receive Drive change notifications |

### License

| Method | Path | Auth | Description |
|---|---|---|---|
| POST | `/api/license/validate` | Public | Validate license from install wizard |

### Feedback

| Method | Path | Auth | Description |
|---|---|---|---|
| POST | `/api/feedback` | JWT | Submit feedback |

---

## Database tables

| Table | Purpose |
|---|---|
| `organizations` | Single org config (name, Drive folder ID, apps script URL) |
| `users` | Accounts — includes `google_id`, `google_refresh_token`, `totp_secret`, `totp_enabled` |
| `user_roles` | Roles per user (`ROLE_OWNER`, `ROLE_ADMIN`, or custom role name) |
| `custom_roles` | Org-defined role names |
| `categories` | Category titles and Drive folder mapping |
| `category_role_access` | Which roles can see restricted categories |
| `links` | Links per category with Drive item mapping |
| `jwt_blacklist` | Invalidated JWT tokens |
| `login_attempts` | Rate limiting for login |
| `password_reset_tokens` | Invite and reset tokens with `expires_at` |
| `activity_log` | Admin audit trail |
| `notifications` | Per-user in-app notifications |
| `platform_announcements` | Org-wide announcements |
| `announcement_dismissals` | Per-user dismissal tracking |
| `settings` | Key-value store — `license_last_checked`, `license_fail_count` |
| `schema_migrations` | Applied migration versions |
