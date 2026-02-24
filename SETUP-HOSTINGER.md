# Hostinger Deployment Guide

## Overview

This guide covers deploying the WP-FOSS Document Management System to Hostinger shared hosting.

| Component | Location | URL |
|---|---|---|
| React frontend | `public_html/` | https://fundibora.ke |
| PHP API backend | `public_html/api/` | https://fundibora.ke/api/index.php?_url= |
| MySQL database | Hostinger hPanel | Managed via phpMyAdmin |

The React app is a Single Page Application (SPA) — all routes serve `index.html` and React Router handles navigation client-side. The PHP backend is a flat router: every API call goes through `index.php` with the route passed as `?_url=/route/path`.

---

## Prerequisites

Before starting, ensure you have:

- Hostinger shared hosting plan with **hPanel** access
- A MySQL database already created in hPanel → Databases → MySQL Databases
- phpMyAdmin access (via hPanel → Databases)
- **Node.js 18+** installed locally (for building the React app)
- **Composer** installed locally (for PHP dependencies — needed to build the `vendor/` folder)
- **PowerShell 5.1+** (comes with Windows 10/11, needed for the zip scripts)

---

## Step 1: Database Setup

The database must be set up before deploying the PHP backend, since the app connects on every request.

### 1a. Note Your Database Credentials

In **hPanel → Databases → MySQL Databases**, record:
- Database name (e.g. `u450487460_SXvvwRDF1_docsdb`)
- Username (e.g. `u450487460_SXvvwRDF1_wpfoss`)
- Password

You will need these for the `.env` file in Step 2.

### 1b. Run the Schema

1. Click **Enter phpMyAdmin** next to your database
2. Click the **SQL** tab
3. Paste the full contents of `php-server/database/schema.sql` and click **Go**

This creates all required tables: `users`, `organizations`, `categories`, `links`, `user_roles`, `jwt_blacklist`, and `password_reset_tokens`.

> **Note:** All tables use `CREATE TABLE IF NOT EXISTS`, so re-running the schema on an existing database is safe — it will not overwrite existing data or duplicate tables.

---

## Step 2: Prepare and Deploy the PHP Backend

### 2a. Install PHP Dependencies Locally

The `vendor/` folder must be built locally before zipping, since Hostinger shared hosting does not have Composer. Run from the project root:

```powershell
cd "C:\Users\Akelo\WP-FOSS\Application\php-server"
composer install --no-dev --optimize-autoloader
```

This installs PHPMailer (for password reset emails) and Firebase JWT (for authentication tokens) into `php-server/vendor/`.

> If `composer.json` has changed since the last build, run `composer install` again before zipping to update `vendor/`.

### 2b. Review the Production `.env`

The file `php-server/.env.production` is copied into the zip as `.env`. Confirm it has the correct values before creating the zip:

```
DB_HOST=localhost
DB_PORT=3306
DB_NAME=u450487460_SXvvwRDF1_docsdb
DB_USER=u450487460_SXvvwRDF1_wpfoss
DB_PASS=<your_db_password>

JWT_SECRET=wPf0ss_Fund1b0ra_JWT_K3y_2026_xYzAbCdEfGhIjKlMn

CORS_ORIGIN=https://fundibora.ke

SMTP_HOST=smtp.gmail.com
SMTP_PORT=587
SMTP_USER=testsshaul@gmail.com
SMTP_PASS=<gmail_app_password>
SMTP_FROM=testsshaul@gmail.com
SMTP_FROM_NAME=Document Manager

APP_URL=https://fundibora.ke
APP_ENV=production
```

> **`DB_HOST=localhost`** — Hostinger MySQL uses a Unix socket when connecting from the same server. Using `127.0.0.1` may be rejected with an `Access denied` error; `localhost` is the correct value.
>
> **`APP_ENV=production`** — Suppresses detailed PHP error messages from being returned in API responses, preventing internal details from being exposed. Only set this to `local` temporarily when debugging on the server.

### 2c. Create the PHP Deployment Zip

> **Why a custom zip script?** Windows PowerShell's built-in `Compress-Archive` writes zip entries using Windows backslash paths (e.g. `vendor\phpmailer\phpmailer\SMTP.php`). When extracted on Linux (Hostinger), these become literal flat filenames instead of a directory structure, which breaks PHP's autoloader entirely. The script below forces forward slashes in every zip entry name, making it Linux-compatible.
>
> The script also **flattens** `php-server/public/` to the root level, so `index.php` and `.htaccess` land directly in `public_html/api/` as required.

```powershell
$root = "C:\Users\Akelo\WP-FOSS\Application"
$tmp  = "$env:TEMP\wpfoss-api-stage"

# Create a clean staging folder
if (Test-Path $tmp) { Remove-Item $tmp -Recurse -Force }
New-Item -ItemType Directory -Path $tmp | Out-Null

# Copy public/ contents (index.php + .htaccess) to root of the zip
# Get-ChildItem -Force ensures hidden files like .htaccess are included
Get-ChildItem -Path "$root\php-server\public" -Force |
    Copy-Item -Destination $tmp -Recurse -Force

# Copy application source and dependencies
Copy-Item "$root\php-server\src"             $tmp -Recurse -Force
Copy-Item "$root\php-server\vendor"          $tmp -Recurse -Force
Copy-Item "$root\php-server\composer.json"   $tmp
Copy-Item "$root\php-server\composer.lock"   $tmp

# Copy .env.production as .env — the server reads .env automatically
Copy-Item "$root\php-server\.env.production" "$tmp\.env"

# Build zip with forward-slash paths (Linux-compatible)
Add-Type -AssemblyName System.IO.Compression
$apiZip = "$root\deploy-api.zip"
if (Test-Path $apiZip) { Remove-Item $apiZip }
$zipStream = [System.IO.File]::Open($apiZip, [System.IO.FileMode]::Create)
$archive   = New-Object System.IO.Compression.ZipArchive($zipStream, [System.IO.Compression.ZipArchiveMode]::Create)
Get-ChildItem -Path $tmp -Recurse -Force -File | ForEach-Object {
    $rel   = $_.FullName.Substring($tmp.Length + 1).Replace('\', '/')
    $entry = $archive.CreateEntry($rel, [System.IO.Compression.CompressionLevel]::Optimal)
    $es    = $entry.Open()
    $fs    = [System.IO.File]::OpenRead($_.FullName)
    $fs.CopyTo($es); $fs.Close(); $es.Close()
}
$archive.Dispose(); $zipStream.Close()

Remove-Item $tmp -Recurse -Force
Write-Host "deploy-api.zip ready"
```

### 2d. Upload and Extract the PHP Backend

1. Open **hPanel → File Manager**
2. Navigate to `public_html/`
3. Create a folder named `api/` if it does not exist
4. Enter the `api/` folder
5. Click **Upload** and select `deploy-api.zip`
6. Once uploaded, right-click `deploy-api.zip` → **Extract** — extract into the current `api/` directory, not into a subfolder
7. Delete `deploy-api.zip` after extraction

After extraction, `public_html/api/` should look like this:

```
public_html/api/
├── index.php           ← API entry point (all requests go through here)
├── .htaccess           ← Blocks direct browser access to src/ and vendor/
├── .env                ← Production secrets (DB, JWT, SMTP)
├── composer.json
├── composer.lock
├── src/
│   ├── Controllers/    ← AuthController, AdminController, CategoryController, etc.
│   ├── Middleware/     ← AuthMiddleware (JWT validation and role checking)
│   ├── Services/       ← EmailService (PHPMailer wrapper)
│   ├── Database.php    ← PDO connection singleton
│   └── helpers.php     ← jsonResponse, jsonError, getBody, loadEnv
└── vendor/
    ├── autoload.php    ← Composer autoloader entry point
    ├── firebase/       ← JWT encode/decode library
    └── phpmailer/      ← SMTP email library
```

> **If files extracted into a nested subfolder** (e.g. `api/php-server/`), select all files inside that subfolder and move them up one level directly into `api/`.

---

## Step 3: Configure `.htaccess` Files

Two `.htaccess` files are required — one for the API and one for the React SPA. Both should already be in place after extraction, but verify their contents are correct.

### API `.htaccess` — `public_html/api/.htaccess`

This file blocks direct browser access to sensitive directories (`src/`, `vendor/`) and sensitive files (`.env`, `composer.json`). It does **not** rewrite URLs — the React app calls the PHP backend directly using the `?_url=` query string format.

```apache
Options -MultiViews -Indexes

<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteRule ^(src|vendor|database)(/.*)?$ - [F,L]
</IfModule>

<FilesMatch "^(\.env|composer\.json|composer\.lock|composer\.phar)$">
    Order allow,deny
    Deny from all
</FilesMatch>
```

This file comes from `php-server/public/.htaccess` and is included in the zip automatically.

### SPA `.htaccess` — `public_html/.htaccess`

Without this, refreshing any page other than `/` (e.g. `/dashboard`) returns a 404 because Apache looks for a physical file at that path and finds none. This rule tells Apache to serve `index.html` for any URL that isn't a real file or directory, so React Router can handle the route client-side.

```apache
Options -MultiViews -Indexes

<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteBase /
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteRule ^ index.html [L]
</IfModule>

```

This file is automatically included in the React build from `document-management/public/.htaccess` and will be present after extracting the React zip.

---

## Step 4: Build and Deploy the React Frontend

### 4a. Build the React App

The React build must be done with the production API URL explicitly set. The `.env.local` file (which points to `localhost:8080` for local development) takes precedence over `.env.production` during builds, so you must override it with an environment variable in the **same PowerShell session** as the build command:

```powershell
cd "C:\Users\Akelo\WP-FOSS\Application\document-management"
$env:REACT_APP_API_URL = "https://fundibora.ke/api/index.php?_url="
npm run build
```

This compiles the app into `document-management/build/` with all API calls baked in pointing to the production server. The output is static HTML, CSS, and JS — no Node.js is needed on the server.

> **Important:** The `$env:REACT_APP_API_URL` variable only persists for the current PowerShell session. If you open a new terminal, you must set it again before running `npm run build`. If you forget and build without it, the deployed site will call `localhost:8080` and fail with CORS errors.

### 4b. Create the React Deployment Zip

```powershell
$root     = "C:\Users\Akelo\WP-FOSS\Application"
$buildDir = "$root\document-management\build"
$reactZip = "$root\deploy-react.zip"

Add-Type -AssemblyName System.IO.Compression
if (Test-Path $reactZip) { Remove-Item $reactZip }
$zipStream = [System.IO.File]::Open($reactZip, [System.IO.FileMode]::Create)
$archive   = New-Object System.IO.Compression.ZipArchive($zipStream, [System.IO.Compression.ZipArchiveMode]::Create)
Get-ChildItem -Path $buildDir -Recurse -Force -File | ForEach-Object {
    $rel   = $_.FullName.Substring($buildDir.Length + 1).Replace('\', '/')
    $entry = $archive.CreateEntry($rel, [System.IO.Compression.CompressionLevel]::Optimal)
    $es    = $entry.Open()
    $fs    = [System.IO.File]::OpenRead($_.FullName)
    $fs.CopyTo($es); $fs.Close(); $es.Close()
}
$archive.Dispose(); $zipStream.Close()
Write-Host "deploy-react.zip ready"
```

### 4c. Upload and Extract the React Frontend

1. In **File Manager**, navigate to `public_html/`
2. If redeploying, delete the old build files first: `static/`, `index.html`, `favicon.ico`, `robots.txt`, `manifest.json`, `logo192.png`, `logo512.png`, `asset-manifest.json` — **keep `.htaccess`**
3. Upload `deploy-react.zip` to `public_html/`
4. Right-click → **Extract** into `public_html/` (files must land directly in `public_html/`, not in a subfolder)
5. Delete the zip after extraction

After extraction, `public_html/` should contain:

```
public_html/
├── index.html          ← React app shell — all routes serve this file
├── .htaccess           ← SPA routing rules
├── static/
│   ├── css/            ← Compiled and minified stylesheets
│   └── js/             ← Compiled and minified JavaScript bundles
├── favicon.ico
├── manifest.json
└── robots.txt
```

> **Verify `static/` is a folder**, not flat files with backslash names like `static\css\main.css`. If you see flat files, the zip was built with `Compress-Archive` — re-run the custom zip script above.

---

## Step 5: Create the First Admin Account

The application has no seed admin user — the first admin must sign up through the app and then be promoted via SQL.

1. Visit **https://fundibora.ke** and sign up with your admin credentials
2. In **phpMyAdmin → SQL tab**, run the following (replace `your_username`):

```sql
-- Mark the account as verified (skips the email verification requirement)
UPDATE users SET verified = 1 WHERE username = 'your_username';

-- Grant admin role
INSERT IGNORE INTO user_roles (user_id, role)
  SELECT id, 'ROLE_ADMIN' FROM users WHERE username = 'your_username';

-- Ensure the base user role is also present
INSERT IGNORE INTO user_roles (user_id, role)
  SELECT id, 'ROLE_USER' FROM users WHERE username = 'your_username';
```

3. Sign in at **https://fundibora.ke** — you should now see the **User Management** option in the navigation menu

---

## Step 6: Link Admin to an Organization

If the admin belongs to an organization, create it and link it now. All users subsequently created by this admin through the User Management page will automatically be assigned to the same organization.

```sql
-- Create the organization
INSERT INTO organizations (name) VALUES ('Your Organization Name');

-- Link it to the admin user
UPDATE users
SET organization_id = LAST_INSERT_ID()
WHERE username = 'your_username';
```

Verify the link:

```sql
SELECT u.username, u.email, o.name AS organization
FROM users u
LEFT JOIN organizations o ON u.organization_id = o.id
WHERE u.username = 'your_username';
```

---

## Step 7: Verify the Deployment

Run these checks after deploying to confirm everything works before sharing the URL.

### 7a. Check Server File Structure

Create a temporary file named `test.php` in `public_html/api/` via File Manager:

```php
<?php
echo json_encode([
    'php_version'     => PHP_VERSION,
    'autoload_exists' => file_exists(__DIR__ . '/vendor/autoload.php'),
    'env_exists'      => file_exists(__DIR__ . '/.env'),
    'src_exists'      => file_exists(__DIR__ . '/src/Controllers/AuthController.php'),
    'htaccess_exists' => file_exists(__DIR__ . '/.htaccess'),
]);
```

Test it from PowerShell:

```powershell
Invoke-RestMethod -Uri "https://fundibora.ke/api/test.php"
```

Expected response — all values must be `True`:

```
php_version     : 8.x.x
autoload_exists : True
env_exists      : True
src_exists      : True
htaccess_exists : True
```

- If `autoload_exists` is `False` → vendor folder extracted with wrong paths. Re-run the zip script and re-upload.
- If `env_exists` is `False` → `.env` was not included in the zip. Check the zip script's copy step for `.env.production`.
- If `src_exists` is `False` → `src/` folder extracted incorrectly or is missing.

### 7b. Check Database Connection

Replace `test.php` contents with:

```php
<?php
require_once __DIR__ . '/vendor/autoload.php';
loadEnv(__DIR__ . '/.env');

try {
    $pdo = new PDO(
        "mysql:host={$_ENV['DB_HOST']};port={$_ENV['DB_PORT']};dbname={$_ENV['DB_NAME']};charset=utf8mb4",
        $_ENV['DB_USER'],
        $_ENV['DB_PASS'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    echo json_encode(['db' => 'connected', 'php' => PHP_VERSION]);
} catch (Exception $e) {
    echo json_encode(['db' => 'error', 'message' => $e->getMessage()]);
}
```

Test it:

```powershell
Invoke-RestMethod -Uri "https://fundibora.ke/api/test.php"
```

Expected: `db: connected`. If you see `Access denied`, the database credentials in `.env` are wrong — verify `DB_USER`, `DB_PASS`, and ensure `DB_HOST=localhost` (not `127.0.0.1`).

### 7c. Test a Live API Endpoint

Once the database connection passes, test an actual route to confirm routing, JWT, and the database are all working together:

```powershell
Invoke-RestMethod -Uri "https://fundibora.ke/api/index.php?_url=/auth/signin" -Method POST -ContentType "application/json" -Body '{"username":"your_username","password":"your_password"}'
```

A successful login returns a JSON object with `token`, `username`, `email`, `roles`, and `organizationName`. An invalid credential returns `{"message":"Invalid username or password"}` with a 401 status — this still confirms the API is routing and querying the database correctly.

### 7d. Delete the Test File

**Delete `test.php` from `public_html/api/` immediately after testing.** Leaving it accessible exposes internal PHP paths and environment variable keys publicly.

---

## Step 8: Configure Email (SMTP)

The password reset feature sends emails via SMTP. The current configuration uses Gmail with an App Password. To verify email works after deployment:

1. Visit **https://fundibora.ke** → click **Forgot Password**
2. Enter a registered email address
3. Check the inbox and spam folder for the reset link

If no email arrives:
- Confirm `SMTP_PASS` in `public_html/api/.env` is the 16-character App Password with no spaces (e.g. `dboemfcnwrcxvrkd`), not the regular Gmail account password
- Temporarily set `APP_ENV=local` in `public_html/api/.env` via File Manager, retry the forgot-password request, and the SMTP error details will appear in the response body. Set it back to `production` afterwards.

To switch to Hostinger's own email instead of Gmail:
1. In **hPanel → Email → Email Accounts**, create `noreply@fundibora.ke` and note the password
2. Update `public_html/api/.env`:

```
SMTP_HOST=smtp.hostinger.com
SMTP_PORT=587
SMTP_USER=noreply@fundibora.ke
SMTP_PASS=<hostinger_email_password>
SMTP_FROM=noreply@fundibora.ke
```

---

## Step 9: Google OAuth Setup for Production

Google OAuth is required for the "Sign in with Google" feature on the login/signup pages, and for the "Export to Google" (Sheets, Docs, Drive) feature in the Export/Import modal.

### 9a. Database migration

Run this once in **phpMyAdmin → SQL tab** before deploying the code changes:

```sql
ALTER TABLE users ADD COLUMN google_id VARCHAR(255) NULL DEFAULT NULL;
ALTER TABLE users ADD UNIQUE INDEX idx_google_id (google_id);
```

This adds a `google_id` column to the `users` table so Google-authenticated accounts can be stored and linked.

### 9b. Google Cloud Project (one-time setup)

The Google Cloud project is already created for this deployment:

- **Project name**: WP-FOSS DMS
- **Client ID**: `879636280883-orrvnj8jn5lv2nf3n2e2kokkpuseq7o4.apps.googleusercontent.com`
- **Authorized origins**: `http://localhost:3000`, `https://fundibora.ke`
- **Enabled APIs**: Google Sheets API, Google Drive API, Google Docs API
- **OAuth consent screen**: External audience, Testing mode
- **Test users**: Add any Gmail address that needs to use Google Sign-In before the app is moved to Production status

If you need to create a new project (e.g. for a different domain), follow the steps in `SETUP-LOCAL.md` under "Google OAuth — Step 1 through Step 4", then update both `.env` files with the new Client ID before building.

### 9c. Client ID in the React build

The Client ID is already embedded in the React build via `.env.production`:

```
REACT_APP_GOOGLE_CLIENT_ID=879636280883-orrvnj8jn5lv2nf3n2e2kokkpuseq7o4.apps.googleusercontent.com
```

This value is baked into the JavaScript bundle at build time. If the Client ID ever changes, rebuild the React app and redeploy.

### 9d. How Sign in with Google works on production

1. User visits `https://fundibora.ke` and sees the "Continue with Google" button
2. Clicking it opens a Google popup
3. After the user selects their account, Google returns an ID token to the browser
4. The browser sends the ID token to `POST https://fundibora.ke/api/index.php?_url=/auth/google/signin`
5. The PHP backend verifies the token by making an HTTP request to Google's tokeninfo endpoint
6. If verified, the user is logged in (or redirected to signup if they don't have an account yet)

No Google SDK is needed on the PHP server — verification is a single HTTP GET call.

### 9e. Moving the app to Production status (when ready to open to all users)

Currently the OAuth consent screen is in "Testing" mode, which means only manually added test users can sign in with Google. When you are ready to allow any Google account to sign in:

1. Go to **console.cloud.google.com** → select the WP-FOSS DMS project
2. **APIs & Services → OAuth consent screen**
3. Click **Publish App** → confirm
4. The app moves to Production status — any Google account can now sign in without being added as a test user

> If the app requests sensitive scopes (it does not in our case — Drive, Sheets, Docs are standard), Google may require a verification review. For the scopes used here (`drive.file`, `spreadsheets`, `documents`), no review is required.

---

## Step 10: Google Apps Script (Optional — Automated Export/Import)

The Google Apps Script is a separate automation tool that connects to the DMS API to export and import categories without manual download/upload. It is completely optional and runs independently of the deployed app.

### What it does

| Function | Description |
|---|---|
| `exportToSheets()` | Creates a Google Spreadsheet with all DMS categories (one tab per category) |
| `importFromSheets()` | Reads that spreadsheet and imports it into the DMS |
| `exportToDrive()` | Uploads the DMS JSON export as a timestamped file to a shared Drive folder |
| `importFromDrive()` | Reads the most recent JSON file from the Drive folder and imports it |
| `exportToDoc()` | Creates a formatted Google Doc with categories as headings and links as bullet points |
| `importFromDoc()` | Parses a "DMS Categories" Doc and sends it to the DMS import API |
| `setupTeamFolder()` | Creates the shared Drive folder and optionally shares it with colleagues |

### Setup steps

**1. Create the Apps Script project**
1. Go to **https://script.google.com** → sign in
2. Click **New project** → rename it to **WP-FOSS DMS**

**2. Paste the full script**
1. Delete all existing content in `Code.gs`
2. Paste the complete script (included below in this guide)
3. Change `API_URL` on line 14:
   - Production: `'https://fundibora.ke'`

**3. Store credentials in Script Properties**
1. Click ⚙️ **Project Settings** → scroll to **Script Properties** → **Add script property**
2. Add:
   - `DMS_USERNAME` = `dms-script` (the service account username)
   - `DMS_PASSWORD` = the service account's password
3. Click **Save script properties**

The script calls `POST /api/auth/signin` before every run to get a fresh JWT. The JWT is cached in memory for the duration of one script execution.

**4. First-time authorization**
1. Select `setupTeamFolder` from the function dropdown → click ▶ **Run**
2. Google prompts for authorization → click **Review permissions** → select your account → **Allow**
3. This grants the script access to Drive, Sheets, and Docs — it does so once only

**5. Run exports from the editor or the Sheet menu**
- In the editor: select any function from the dropdown → click ▶ Run
- Or open the "DMS Categories" spreadsheet → look for the **DMS** menu in the top bar

### Service account setup (dms-script user)

The script authenticates as a dedicated service account rather than the main admin. To create this account:

```sql
-- 1. Generate a bcrypt hash first (in terminal):
-- php -r "echo password_hash('YourScriptPassword', PASSWORD_BCRYPT) . PHP_EOL;"

-- 2. Create the service account (organization_id = NULL = sees all org categories)
INSERT INTO users (username, email, password, organization_id, verified)
VALUES ('dms-script', 'dms@internal.local', 'PASTE_60_CHAR_HASH_HERE', NULL, 1);
SET @script_id = LAST_INSERT_ID();

INSERT INTO user_roles (user_id, role) VALUES (@script_id, 'ROLE_ADMIN');
```

Then set `DMS_USERNAME = dms-script` and `DMS_PASSWORD = YourScriptPassword` in Script Properties.

### If the admin password changes

The Apps Script auto-logs in on every run. If the admin account password is changed:
1. Go to **script.google.com** → WP-FOSS DMS project → ⚙️ Project Settings → Script Properties
2. Update `DMS_PASSWORD` with the new password
3. The next run will use the new credentials automatically

---

## Redeployment Checklist

Use this whenever you push updates to the live server.

**PHP backend changed** (any file in `php-server/src/` or `php-server/public/`):
- [ ] Run `composer install` locally if `composer.json` was modified
- [ ] Re-run the PHP zip script to generate a new `deploy-api.zip`
- [ ] Delete old contents of `public_html/api/` — **keep `.env`** in place
- [ ] Upload and extract the new `deploy-api.zip`
- [ ] Confirm `.env` is still present after extraction

**React frontend changed** (any file in `document-management/src/`):
- [ ] Open a fresh PowerShell session
- [ ] Set `$env:REACT_APP_API_URL = "https://fundibora.ke/api/index.php?_url="`
- [ ] Run `npm run build` from `document-management/`
- [ ] Re-run the React zip script to generate a new `deploy-react.zip`
- [ ] Delete old build files from `public_html/` — **keep `.htaccess`**
- [ ] Upload and extract the new `deploy-react.zip`
- [ ] Hard-refresh the browser (Ctrl+Shift+R) to clear cached JS/CSS

**Database schema changed** (new table or column added):
- [ ] Run the new SQL in phpMyAdmin SQL tab

**Google OAuth Client ID changed:**
- [ ] Update `REACT_APP_GOOGLE_CLIENT_ID` in `document-management/.env.production`
- [ ] Rebuild and redeploy the React frontend
- [ ] Update the authorized JavaScript origins in the Google Cloud Console credentials

---

## Troubleshooting

| Symptom | Likely Cause | Fix |
|---|---|---|
| API returns 500 on all routes | `.env` missing or `DB_HOST` wrong | Confirm `public_html/api/.env` exists and contains `DB_HOST=localhost` |
| `Access denied for user...` in DB test | Wrong DB password or username | Reset DB user password in hPanel → Databases; update `.env` |
| `vendor\phpmailer\...` shows as flat filenames in File Manager | Zip built with `Compress-Archive` (backslash paths) | Re-run the custom PowerShell zip script; delete old files and re-upload |
| React app calls `localhost:8080` or `localhost:8081` | `$env:REACT_APP_API_URL` not set before build | Set env var in same session, rebuild, re-zip, re-upload |
| Page refresh returns 404 | `public_html/.htaccess` missing or incorrect | Verify SPA `.htaccess` content from Step 3 |
| Login works but dashboard shows no categories | User has no organization linked | Run the SQL from Step 6 |
| Password reset email not received | SMTP credentials wrong or App Password has spaces | Verify `SMTP_PASS` has no spaces; set `APP_ENV=local` to see the SMTP error |
| Forgot password link says "invalid or expired" | Token expired (10 min window) or already used | Request a new reset link |
| Signed-in user sees login page on back button | Browser cached the auth page before `PublicRoute` loaded | This is fixed — `PublicRoute` redirects authenticated users to `/dashboard` |
