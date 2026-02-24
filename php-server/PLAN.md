# WikiHub Drive Integration — Full Implementation Plan

## Architecture Overview

```mermaid
graph TD
    subgraph "DMS (WikiHub)"
    RF[React Frontend] -- write --> CC[CategoryController]
    GC[GoogleContext] -- code --> AC[AuthController]
    EIM[ExportImportModal]
    WHC[WikiHubController]
    end

    subgraph "External Integration"
    WHC -- Phase 1 --> DA[Direct Drive API REST]
    WHC -- Phase 2 --> AS[AppScript Web App]
    AS -- Script --> DA
    end

    DA --> WD["WikiHub — OrgName (Root)"]
    WD --> CAT["📁 Category Folder"]
    CAT --> L1["📁 Link Shortcut"]
    CAT --> L2["📄 Link Text File"]
```

### Core Principles
*   **Single Source of Truth**: DMS is the source of truth; Drive is a live, write-only mirror.
*   **One WikiHub Folder**: A persistent `WikiHub — {OrgName}` folder per organization.
*   **Permissions**: Admins have `writer` access; regular users have `reader` access.
*   **Persistence**: Refresh tokens are stored encrypted in the DB to avoid 1-hour expiry.
*   **Write-Only**: DMS adds to Drive but never deletes or renames existing content.

---

## Part A: Google Cloud Project Setup

### Step 1: Create the Project
1.  Open [console.cloud.google.com](https://console.cloud.google.com).
2.  Click the project selector dropdown (top bar) → **New Project**.
3.  Project Name: `WikiHub DMS`.
4.  Click **Create** and select the project after it's ready.

### Step 2: Enable APIs
1.  **APIs & Services** → **Library**.
2.  Search `Google Drive API` → **Enable**.
3.  (Sheets and Docs are specifically excluded from this integration).

### Step 3: OAuth Consent Screen (Branding)
1.  **APIs & Services** → **OAuth consent screen** (or **Branding** in newer UI).
2.  User Type: **External** → **Create**.
3.  **App information**:
    *   App Name: `WikiHub DMS`
    *   User support email: (your email)
    *   Developer contact info: (your email)
4.  **Data Access (Scopes)**: Add these scopes:
    *   `.../auth/drive` (Restricted)
    *   `openid` (Non-sensitive)
    *   `.../auth/userinfo.email` (Non-sensitive)
5.  **Test Users**: Add your email and any admin test emails.

### Step 4: OAuth 2.0 Credentials
1.  **APIs & Services** → **Credentials** → **Create Credentials** → **OAuth 2.0 Client ID**.
2.  Application type: **Web application**.
3.  **Authorized JavaScript origins**: `http://localhost:3000`, `https://your-production-domain.com`.
    > [!IMPORTANT]
    > **Required for `postmessage` flow**: The domains where your React app runs *must* be listed here. This implicitly allows the `postmessage` flow used by `@react-oauth/google`.
4.  **Authorized redirect URIs**: `http://localhost:3000`, `https://your-production-domain.com`.
    > [!NOTE]
    > **Do NOT add `postmessage` here**: In the latest Google Cloud Console, adding `postmessage` manually to the Redirect URIs list will cause an "Invalid Redirect" scheme error. Google now handles this implicitly via the Authorized JavaScript Origins.
5.  **Save Client ID and Client Secret.**

### Step 5: Store Credentials
*   **Frontend (`.env.local`)**: `REACT_APP_GOOGLE_CLIENT_ID=...`
*   **Backend (`.env`)**: 
    *   `GOOGLE_CLIENT_ID=...`
    *   `GOOGLE_CLIENT_SECRET=...`
    *   Ensure `.env` is in `.gitignore`.

---

## Part B: Google Apps Script (Phase 2)

### Step 1: Create the Script
1.  Go to [script.google.com](https://script.google.com) → **New project**.
2.  Rename to `WikiHub DMS Sync`.

### Step 2: Code.gs — Use the New Script
The canonical WikiHub Apps Script lives in this repo:

**`php-server/scripts/WikiHub-DMS-Sync.gs`**

1.  Open that file and copy its full contents.
2.  In your Apps Script project, replace the entire contents of `Code.gs` with the pasted code.

**What the script does (Drive-only, no Sheets/Docs):**

| Part | Purpose |
|------|--------|
| **doPost** | Web App entry. PHP sends `{ secret, action, ...params }`. Validates `DMS_SECRET`, then runs the action. |
| **Actions** | `ping`, `findOrCreateRootFolder`, `createFolder`, `findOrCreateFolder`, `createShortcut`, `createTextFile`, `listContents`, `setPermissions`, `deleteFile`. |
| **Root folder** | `WikiHub - {OrgName}` (ASCII hyphen to match PHP). Creates in Drive root if not present. |
| **Links** | Drive links → shortcut; other URLs → `.txt` file. Write-only (no delete/rename from DMS). |
| **pollDriveChanges** | Optional time-based trigger. Lists Drive changes under the WikiHub root; new category folders → `new_category_candidate`, new items in category folders → `new_link_candidate`. POSTs to your webhook URL. |
| **runSetup()** | One-time: set `WEBHOOK_URL`, `DMS_SECRET`, and optionally `WIKIHUB_FOLDER_ID` in Script Properties. Edit the values inside `runSetup()` then run it from the editor. |

**Script Properties used:**

| Property | Set by | Purpose |
|----------|--------|--------|
| `DMS_SECRET` | `runSetup` | Must match `APPS_SCRIPT_SECRET` in PHP `.env`. |
| `WEBHOOK_URL` | `runSetup` | Full URL to `POST /api/webhooks/drive` (e.g. `https://fundibora.ke/api/webhooks/drive`). |
| `WIKIHUB_FOLDER_ID` | Optional; after first setup | Root folder ID for polling; script can set it when root is created. |

### Step 3: Deployment
1.  **Deploy** → **New deployment** → **Web app**.
2.  Execute as: **Me**.
3.  Who has access: **Anyone**.
4.  Copy the **Web App URL**.

### Step 4: Configuration (How to Run Functions)
1.  **Edit `runSetup()`**: In `Code.gs`, find the function `runSetup()` at the bottom. Replace the placeholder values:
    *   First argument: your webhook URL (e.g. `https://fundibora.ke/api/webhooks/drive`).
    *   Second argument: a strong random secret (e.g. 32+ chars). This must match `APPS_SCRIPT_SECRET` in your PHP `.env`.
    *   Third argument: leave `''` for now (optional: set `WIKIHUB_FOLDER_ID` after first setup).
2.  **Run**: In the Apps Script editor, select `runSetup` from the function dropdown and click **Run**.
3.  **Authorize**: If prompted, click **Review Permissions** → your account → **Advanced** → **Go to WikiHub DMS Sync (unsafe)** → **Allow**.
4.  **Verify**: Select `checkProperties` and click **Run**. Check the Execution log: `WEBHOOK_URL` and `DMS_SECRET` (masked) should be set.
5.  **Add to PHP**: In `php-server/.env`, set `APPS_SCRIPT_SECRET` to the same value you used in `runSetup()`.
6.  **Optional — Polling**: To push Drive changes into DMS, select `setupPollingTrigger` and click **Run** once. This creates a 5-minute time-based trigger that calls `pollDriveChanges` and POSTs new categories/links to your webhook.

> [!WARNING]
> **Check your Execution Log**: If `WEBHOOK_URL` is empty after `checkProperties`, the script cannot notify your server. Ensure you edited `runSetup()` with your real webhook URL before running it.

---

## Part C: Database Migrations

```sql
-- Users table: Google Auth & Refresh Token
ALTER TABLE users
  ADD COLUMN google_id             VARCHAR(255) NULL DEFAULT NULL,
  ADD COLUMN google_refresh_token  TEXT         NULL DEFAULT NULL,
  ADD COLUMN drive_connected_email VARCHAR(255) NULL DEFAULT NULL;
ALTER TABLE users ADD UNIQUE INDEX idx_google_id (google_id);

-- Categories: Description & Drive Mapping
ALTER TABLE categories
  ADD COLUMN description     TEXT         NULL DEFAULT NULL,
  ADD COLUMN drive_folder_id VARCHAR(255) NULL DEFAULT NULL;

-- Links: Description & Drive Mapping
ALTER TABLE links
  ADD COLUMN description   TEXT         NULL DEFAULT NULL,
  ADD COLUMN drive_item_id VARCHAR(255) NULL DEFAULT NULL;

-- Organizations: Root Drive Mapping
ALTER TABLE organizations
  ADD COLUMN drive_folder_id    VARCHAR(255) NULL DEFAULT NULL,
  ADD COLUMN drive_folder_url   VARCHAR(512) NULL DEFAULT NULL,
  ADD COLUMN apps_script_url    VARCHAR(512) NULL DEFAULT NULL,
  ADD COLUMN apps_script_secret VARCHAR(255) NULL DEFAULT NULL;
```

---

## Part D: PHP Backend Changes

### D1: Configuration
*   Update `config.php` to include constants for Google Client ID, Secret, and AppScript Secret.

### D2: AuthController Implementation
*   `googleSignin()`: Verify ID token and link/login.
*   `connectDrive()`: Exchange auth code for refresh token; store encrypted.
*   `disconnectDrive()`: Remove tokens from DB.

### D3: DriveService (New Service)
*   Handle OAuth refresh logic.
*   `createFolder()`, `createShortcut()`, `createTextFile()`, `listContents()`.

### D4: WikiHubController (New Controller)
*   `setup()`: Initial bulk sync of all categories/links.
*   `syncCategory()` / `syncLink()`: Background sync for new items.
*   `discrepancies()`: Audit Drive vs DB state.

### D5: WebhookController (Phase 2)
*   `driveEvent()`: Listen for AppScript notifications to auto-import items.

---

## Part E: React Frontend Changes

### E1: GoogleContext
*   Manage Drive connection state, mismatch warnings, and OAuth flows.
*   Scope: `https://www.googleapis.com/auth/drive openid email`.

### E2: API Layer updates
*   Add endpoints for `wikiHubApi` (setup, sync, discrepancies, import).

### E3: UI Components
*   **InfoTooltip**: New component to show descriptions on hover.
*   **ExportImportModal**: Updated panel to show WikiHub status and sync buttons.
*   **Sync Pending Banner**: Dashboard alert if Drive is out of sync.

---

## Part F: Verification Checklist

- [ ] **Google Setup**: API enabled, Scopes configured, Credentials saved.
- [ ] **DB Migrations**: Run SQL script and verify all columns exist.
- [ ] **Auth Flow**: Connect Google account, handle email mismatch, confirm refresh token storage.
- [ ] **WikiHub Setup**: First-time export creates root folder and structure.
- [ ] **Real-time Sync**: Adding a category/link in DMS creates it in Drive.
- [ ] **User Access**: Non-admin users can view Drive but not edit structure.
- [ ] **Discrepancy Check**: System correctly detects when Drive contents don't match DB.
- [ ] **Phase 2 - Webhooks**: Adding a folder in Drive notifies the DMS webhook.

---

## Part G: Resolved Decisions

| Decision | Resolution |
| :--- | :--- |
| **Token Strategy** | Auth-code flow → Refresh token encrypted in DB. |
| **Email Mismatch** | Allowed with mandatory confirmation dialog. |
| **Ownership** | First admin owns the root folder; others are editors. |
| **Sheets/Docs** | **Removed** — Focus only on Files/Folders/Shortcuts. |
| **Deletion** | Write-only; DMS never deletes from Google Drive. |
| **Non-Drive Links** | Saved as `.txt` files containing the URL. |

---

## Part H: Drive Import / Export — Gaps and Notes

### Export (DMS → Drive)

*   **Setup / Sync**: `WikiHubController::setup()` creates the root folder if missing, then syncs categories and links. It is **additive only**: existing Drive items are not modified or deleted. Re-running setup updates the org’s Drive with any new categories/links. This matches “update existing drive or create new one”.
*   **Gap**: If an admin has not linked Google (no refresh token), setup fails with “No access token available”. The UI could show a clearer message and prompt “Connect Google” before “Sync with Drive”.

### Import (Drive → DMS)

*   **Flow**: Admin passes a root `folderId`. The backend sets the org’s `drive_folder_id`, lists subfolders as categories, and for each category lists items. Shortcuts → link with URL `https://drive.google.com/open?id={targetId}`. Other files (e.g. `.txt`) → link with URL `https://drive.google.com/open?id={fileId}` (the Drive file itself).
*   **Gap — `.txt` link files**: When a link in DMS is an external URL (not a Drive file), export writes a `.txt` file whose **content** is that URL. On import, the code does **not** read the `.txt` file content; it only uses the file’s Drive ID as the link URL. So imported “external” links become “open this Drive file” instead of “open the original URL”. To fix: on import, if the item is a non-shortcut file (e.g. `text/plain`), fetch file content via Drive API and use that as the link URL when it looks like a URL.

### Summary

| Area | Status | Note |
|------|--------|------|
| Export: create new root | OK | Setup creates `WikiHub - {OrgName}`. |
| Export: update existing | OK | Additive; new categories/links only. |
| Import: folder → categories | OK | Subfolders become categories. |
| Import: shortcuts → links | OK | Shortcut target ID used as Drive URL. |
| Import: `.txt` (external URL) | **Gap** | Content not read; link becomes Drive file URL. |
| No Google linked | **UX** | Clearer error / “Connect Google” prompt. |

