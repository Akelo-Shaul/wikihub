# Local Development Setup

## Overview

The application has two backend options:
- **Spring Boot** (Java + PostgreSQL) — primary local dev server
- **PHP** (Laragon + MySQL) — mirrors the Hostinger production environment

---

## Option A: Spring Boot Backend (Primary Local Dev)

### Prerequisites
- Java 17+ (`java -version`)
- Maven 3.8+ (`mvn -version`)
- PostgreSQL 14+ (running on port 5432)
- Node.js 18+ and npm

### 1. Database Setup

Open pgAdmin or psql and create the database:
```sql
CREATE DATABASE wpfoss_db;
```

The schema is auto-managed by Hibernate (`spring.jpa.hibernate.ddl-auto=update`). Tables are created on first run.

### 2. Environment Variables

Create `server/.env` (or set system environment variables):
```
DB_USER=postgres
DB_PASSWORD=your_postgres_password
JWT_SECRET=your_long_random_secret_key_here
CORS_ORIGIN=http://localhost:3000
SMTP_HOST=smtp.gmail.com
SMTP_PORT=587
SMTP_USER=your_email@gmail.com
SMTP_PASS=your_app_password
SMTP_FROM=your_email@gmail.com
SMTP_FROM_NAME=Document Manager
APP_URL=http://localhost:3000
```

> For Gmail: enable 2FA and generate an App Password at myaccount.google.com/apppasswords

### 3. Run the Backend
```bash
cd server
mvn spring-boot:run
```
Server starts on **http://localhost:8081**

### 4. Run the Frontend
```bash
cd document-management
npm install
npm start
```
Frontend starts on **http://localhost:3000**

### 5. First Admin Account
1. Open http://localhost:3000 and sign up
2. Connect to PostgreSQL and run:
```sql
UPDATE users SET verified = true WHERE email = 'your@email.com';
INSERT INTO user_roles (user_id, role)
  SELECT id, 'ROLE_ADMIN' FROM users WHERE email = 'your@email.com';
```

---

## Option B: PHP Backend Locally with Laragon

Use this to replicate the Hostinger production environment for debugging.

### Prerequisites
- [Laragon](https://laragon.org/download/) (Full version — includes Apache, MySQL, PHP)
- PHP 8.1+ (select in Laragon menu)
- Composer (`composer -V`)
- Node.js 18+ and npm

### 1. Install Laragon
1. Download and install Laragon Full from laragon.org
2. Start Laragon
3. Click **Menu → PHP → 8.x** to ensure PHP 8.1+ is active

### 2. Place the PHP Server Files
Copy (or symlink) the `php-server/` folder into Laragon's web root:
```
C:\laragon\www\php-server\
```

### 3. Configure the Virtual Host Doc Root
Laragon automatically creates `http://php-server.test/` pointing to `C:\laragon\www\php-server\`.
Since the entry point is in `public/`, configure the doc root:

**Option 1 — Via Laragon UI:**
Menu → Apache → sites-enabled → add/edit the `php-server.test.conf`:
```apache
DocumentRoot "C:/laragon/www/php-server/public"
<Directory "C:/laragon/www/php-server/public">
    AllowOverride All
    Require all granted
</Directory>
```
Restart Apache in Laragon.

**Option 2 — PHP built-in server (quickest):**
```bash
cd C:\laragon\www\php-server
php -S localhost:8080 public/index.php
```
API available at **http://localhost:8080**

### 4. Install Dependencies
```bash
cd C:\laragon\www\php-server
composer install
```

### 5. Database Setup
Open **HeidiSQL** (bundled with Laragon) or use Laragon → Menu → HeidiSQL:
1. Connect to `127.0.0.1:3306` with user `root`, no password (Laragon default)
2. Create a new database: `wpfoss_db`
3. Select the database, click the **Query** tab
4. Paste and run the contents of `database/schema.sql`
5. Also run the `password_reset_tokens` table SQL:
```sql
CREATE TABLE IF NOT EXISTS password_reset_tokens (
    id         BIGINT       NOT NULL AUTO_INCREMENT,
    email      VARCHAR(255) NOT NULL,
    token      VARCHAR(64)  NOT NULL,
    created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_reset_token (token),
    KEY idx_reset_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

### 6. Configure Environment
Copy `.env.production` to `.env` in the `php-server/` folder:
```bash
cp php-server/.env.production php-server/.env
```
Edit `php-server/.env`:
```
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=wpfoss_db
DB_USER=root
DB_PASS=
JWT_SECRET=your_local_jwt_secret

SMTP_HOST=smtp.gmail.com
SMTP_PORT=587
SMTP_USER=your_email@gmail.com
SMTP_PASS=your_app_password
SMTP_FROM=your_email@gmail.com
SMTP_FROM_NAME=Document Manager

CORS_ORIGIN=http://localhost:3000
APP_URL=http://localhost:3000
```

### 7. Run the Frontend (pointing to PHP backend)
```bash
cd document-management
npm install
REACT_APP_API_URL=http://localhost:8080/index.php?_url= npm start
```
Or set it in `.env.local`:
```
REACT_APP_API_URL=http://localhost:8080/index.php?_url=
```

### 8. First Admin Account
1. Sign up at http://localhost:3000
2. In HeidiSQL, run:
```sql
UPDATE users SET verified = 1 WHERE email = 'your@email.com';
INSERT INTO user_roles (user_id, role)
  SELECT id, 'ROLE_ADMIN' FROM users WHERE email = 'your@email.com';
```

### 9. Test the API
```bash
curl -X POST http://localhost:8080/auth/signup \
  -H "Content-Type: application/json" \
  -d '{"username":"test","email":"test@test.com","password":"password123"}'
```

---

## Switching Between Backends

| Setting | Spring Boot | PHP (Laragon) |
|---|---|---|
| API Port | 8081 | 8080 |
| `.env.local` REACT_APP_API_URL | *(empty — uses relative)* | `http://localhost:8080/index.php?_url=` |
| Database | PostgreSQL | MySQL (Laragon) |

---

## Google OAuth — Sign in with Google + Export to Google

This section covers setting up Google OAuth for both authentication (Sign in with Google on the login/signup pages) and Google Workspace export (Sheets, Docs, Drive from the Export modal).

### What was implemented

1. **Sign in with Google** on the login page — users can authenticate via Google instead of a username/password.
2. **Continue with Google** on the signup page — pre-fills email and username from Google, hides the password field. The organization selection is still required.
3. **Account linking** — if a user signs up with a username/password but later clicks "Connect Google Account" in the Export modal, their `google_id` is stored in the database for future Google login.
4. **Export to Google** (Sheets, Docs, Drive) — accessible from the Export / Import modal after previewing JSON. Creates live files in the user's Google Drive and makes them shareable via link.

### Database migration (run once)

```sql
ALTER TABLE users ADD COLUMN google_id VARCHAR(255) NULL DEFAULT NULL;
ALTER TABLE users ADD UNIQUE INDEX idx_google_id (google_id);
```

Run this in HeidiSQL on your local `wpfoss_db` before starting the app.

---

### Step 1 — Create a Google Cloud Project

This step is done once and applies to both local and production.

1. Go to **https://console.cloud.google.com**
2. Click the project dropdown at the top → **New Project**
3. Name it **WP-FOSS DMS** → click **Create**
4. Wait a few seconds for the project to be created, then select it from the dropdown

> You do not need to start a free trial or add a payment method. Creating a project and enabling these APIs is free.

---

### Step 2 — Enable Required APIs

1. In the left sidebar: **APIs & Services → Library**
2. Search for and enable each of the following by clicking the API name → **Enable**:
   - **Google Sheets API** — needed for the "Export to Sheets" feature
   - **Google Drive API** — needed for file creation permissions (sharing links) and "Export to Drive"
   - **Google Docs API** — needed for the "Export to Docs" feature

You do not need to enable Google Identity separately — it is enabled by default for all projects.

---

### Step 3 — Configure the OAuth Consent Screen

Before creating credentials, Google requires you to configure what users see when they are prompted to authorize the app.

1. In the sidebar: **APIs & Services → OAuth consent screen**
2. **Audience** → select **External** (allows any Google account, not just your organization's)
3. Click **Create**
4. Fill in the required fields:
   - **App name**: `WP-FOSS DMS`
   - **User support email**: your Gmail address
   - **Developer contact email**: your Gmail address
5. Leave all other fields blank and click **Save and Continue** through all steps
6. On the **Test users** step, click **Add users** and add your own Gmail address as a test user
   - While the app is in "Testing" status, only listed test users can sign in with Google
   - This is fine for development and initial production use
7. Click **Save and Continue** → **Back to Dashboard**

> You do not need to submit for Google verification during development. The app stays in Testing mode and works fully for all listed test users.

---

### Step 4 — Create OAuth 2.0 Credentials

1. In the sidebar: **APIs & Services → Credentials**
2. Click **+ Create Credentials** → **OAuth 2.0 Client ID**
3. **Application type**: **Web application**
4. **Name**: `WP-FOSS DMS Web`
5. Under **Authorized JavaScript origins**, click **+ Add URI** for each:
   - `http://localhost:3000` ← for local development
   - `https://fundibora.ke` ← for production (add this now even if production is not deployed yet)
6. Leave **Authorized redirect URIs** empty (we use the popup flow, no redirects)
7. Click **Create**
8. A dialog appears with your **Client ID** and **Client Secret**
   - Copy the **Client ID** (format: `NNNNNN-xxxx.apps.googleusercontent.com`)
   - You do **not** need the Client Secret for this implementation (it is only needed for server-side flows)
   - Click **OK** to close the dialog

> The Client ID used in this project is:
> `879636280883-orrvnj8jn5lv2nf3n2e2kokkpuseq7o4.apps.googleusercontent.com`
> This was created with External audience, authorized origins for `localhost:3000` and `fundibora.ke`.

---

### Step 5 — Add the Client ID to the React App

The Client ID is already set in both env files. If you ever need to re-add it:

**`document-management/.env.local`** (local development):
```
REACT_APP_API_URL=http://localhost:8080
REACT_APP_GOOGLE_CLIENT_ID=879636280883-orrvnj8jn5lv2nf3n2e2kokkpuseq7o4.apps.googleusercontent.com
```

**`document-management/.env.production`** (production build):
```
REACT_APP_API_URL=https://fundibora.ke/api/index.php?_url=
REACT_APP_GOOGLE_CLIENT_ID=879636280883-orrvnj8jn5lv2nf3n2e2kokkpuseq7o4.apps.googleusercontent.com
```

The React app is wrapped with `GoogleOAuthProvider` in `src/index.js`, which reads `REACT_APP_GOOGLE_CLIENT_ID` automatically.

---

### Step 6 — How Google sign-in works (flow summary)

**Login page:**
1. User clicks the "Continue with Google" button
2. Google popup appears — user selects their account and grants permission
3. Google returns an **ID token** (a JWT containing the user's email, name, and Google ID)
4. The React app sends the ID token to `POST /api/auth/google/signin`
5. The PHP backend verifies the token by calling `https://oauth2.googleapis.com/tokeninfo?id_token=TOKEN`
6. If the Google ID already exists in the `users.google_id` column → log in, issue DMS JWT
7. If the email matches an existing user (no `google_id` set) → auto-link the account, then log in
8. If no match → return `status: "new"` and redirect to signup with email/username pre-filled

**Signup page:**
1. If arriving from a Google login redirect (step 8 above), the form is pre-filled and the password field is hidden
2. The user must still select an organization — this is required regardless of sign-up method
3. On submit, the Google ID token is included in the signup request so `google_id` is stored from the start

**Export to Google (from Export/Import modal):**
1. User previews JSON, then clicks **Connect Google Account** in the Google Export section
2. A Google popup appears requesting access to Drive, Sheets, and Docs (not the user's data — only the ability to create new files)
3. After authorization, an **access token** (not an ID token) is obtained — this is used to call Google's REST APIs directly from the browser
4. The user can then click Sheets / Docs / Drive to create the export in their Google account
5. After creation, the file is made shareable (anyone with link can view) and a link is shown

---

### Step 7 — Testing Google OAuth locally

1. Start the PHP backend: `php -S localhost:8080 public/index.php` (from `php-server/`)
2. Start the frontend: `npm start` (from `document-management/`)
3. Go to `http://localhost:3000` — the login page should show the "Continue with Google" button
4. Click it — Google popup appears. Sign in with the test user email you added in Step 3
5. If it's your first time, you'll be redirected to signup to select your organization
6. After selecting an org and submitting, the admin must verify the account before login

> **Common local issue:** If Google shows "This app is blocked", make sure your Gmail is listed as a test user in the OAuth consent screen (Step 3, sub-step 6).

---

## Google Apps Script Integration

The Google Apps Script provides a separate automation tool that connects directly to the DMS API to export and import categories from Google Sheets, Drive, and Docs without manual download/upload.

### What it does

- **`exportToSheets()`** — Fetches all categories from the DMS API and writes them to a Google Spreadsheet (one sheet tab per category, each row a link)
- **`importFromSheets()`** — Reads the spreadsheet and sends the data back to the DMS import API
- **`exportToDrive()`** — Downloads the DMS JSON export and saves it as a timestamped `.json` file to a shared Google Drive folder
- **`importFromDrive()`** — Reads the most recent `.json` file from the Drive folder and imports it into the DMS
- **`exportToDoc()`** — Creates a formatted Google Doc with each category as a heading and links as bullet points
- **`importFromDoc()`** — Parses a "DMS Categories" Doc and sends it back to the import API
- **`setupTeamFolder()`** — Creates a Google Drive folder called "WP-FOSS DMS Exports" and optionally shares it with colleague emails

The script **authenticates automatically** using credentials stored in Google Apps Script Properties — no copy-pasting of JWT tokens. It calls `POST /api/auth/signin` before each run to get a fresh token.

### Step-by-step setup

**1. Create the Apps Script project**
1. Go to **https://script.google.com** and sign in with your Google account
2. Click **New project** (top-left)
3. Click the project title (default: "Untitled project") and rename it to **WP-FOSS DMS**

**2. Paste the script**
1. Delete all existing content in the `Code.gs` editor
2. Paste the complete script from the previous session (see `SETUP-HOSTINGER.md` for the full code)
3. On line 14, change `API_URL` to match your environment:
   - For local testing: `'http://localhost:8080'`
   - For production: `'https://fundibora.ke'`

**3. Add credentials to Script Properties**
1. In the Apps Script editor: click the ⚙️ **Project Settings** icon (left sidebar)
2. Scroll down to **Script Properties** → click **Add script property**
3. Add two properties:
   - Property: `DMS_USERNAME` | Value: `dms-script` (or your admin username)
   - Property: `DMS_PASSWORD` | Value: the password for that account
4. Click **Save script properties**

These properties are stored encrypted by Google and are not visible to anyone who runs the sheet.

**4. First-time authorization**
1. In the editor, select `setupTeamFolder` from the function dropdown
2. Click ▶ **Run**
3. Google shows an authorization screen — click **Review permissions**
4. Select your Google account
5. Click **Allow** (grants access to Drive, Sheets, Docs)
6. The run completes and creates the "WP-FOSS DMS Exports" Drive folder

**5. Share the Drive folder (optional)**
If you want colleagues to access the exported files in Drive:
1. In `Code.gs`, find the `setupTeamFolder()` function
2. Add colleague emails to the `SHARE_EMAILS` array:
   ```javascript
   var SHARE_EMAILS = [
     'colleague@example.com',
   ];
   ```
3. Select `setupTeamFolder` and click ▶ Run again

**6. Running exports**
- Select a function from the dropdown (e.g. `exportToSheets`) and click ▶ Run
- Or open the "DMS Categories" spreadsheet — a **DMS** menu appears in the top menu bar (from `onOpen()`)

### Script Properties reference

| Property | Value | Purpose |
|---|---|---|
| `DMS_USERNAME` | admin username | Used to authenticate with the DMS API before each run |
| `DMS_PASSWORD` | admin password | Used alongside DMS_USERNAME for auto-login |

> If the admin account's password changes, update `DMS_PASSWORD` in Script Properties. The script will automatically get a new JWT on the next run.
