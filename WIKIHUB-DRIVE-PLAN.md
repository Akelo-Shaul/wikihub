# WikiHub Drive Integration — Full Implementation Plan

> **Project:** WP-FOSS Document Management System (fundibora.ke)
> **Goal:** Add Google Drive sync so every DMS category becomes a folder in a persistent
> `WikiHub — {OrgName}` Drive folder; links become shortcuts or `.txt` files. Drive→DMS
> sync handled by an Apps Script polling trigger.
>
> **Scope:** Drive only. No Sheets. No Docs.
>
> **Auth strategy:** OAuth 2.0 auth-code flow (`prompt: "consent"`) → PHP exchanges code
> for refresh token → stored AES-256-CBC encrypted in DB → no 1-hour expiry.

---

## Quick-reference: what each part covers

| Part | What it covers |
|------|---------------|
| A | Google Cloud Project, APIs, OAuth Client, Data Access scopes |
| B | Apps Script (pollDriveChanges, findOrCreateFolder_, _init, etc.) |
| C | MySQL migrations (new columns + tables) |
| D | PHP backend (DriveService, WikiHubController, WebhookController, routes) |
| E | React frontend (GoogleContext, connect button, sync banner, import tab) |
| F | Verification checklist |
| G | Resolved design decisions |

---

## PART A — Google Cloud Project Setup

### Step 1 — Create or select the project

1. Open [console.cloud.google.com](https://console.cloud.google.com) and sign in with
   the Google account that will own the integration (use a dedicated service/admin account
   if possible, not a personal one).
2. Click the project dropdown at the top → **New Project**.
3. Fill in:
   - **Project name:** `WikiHub DMS`
   - **Organization:** leave as-is or pick yours
4. Click **Create**. Wait for the notification bell to confirm creation, then select the
   project from the dropdown.

---

### Step 2 — Enable the required APIs

1. In the left sidebar click **APIs & Services → Library**.
2. Search for and enable each of the following (click the tile → **Enable**):
   - **Google Drive API** — used by PHP backend and Apps Script to create folders,
     upload `.txt` files, create shortcuts, share with users, and list changes.
   - *(Do NOT enable Sheets API — it was removed from scope.)*
3. After enabling, confirm both APIs appear under **APIs & Services → Enabled APIs**.

> **Note:** Apps Script automatically has Drive access via `DriveApp`; you only need the
> Drive API enabled in the Cloud project so your OAuth token has the right scope when
> PHP calls the Drive REST API.

---

### Step 3 — Configure the OAuth Consent Screen (Google Auth Platform)

Google renamed "OAuth Consent Screen" to **Google Auth Platform**. The UI now has a
left-sidebar navigation instead of a multi-step wizard. The sections are:

```
Overview
Branding        ← app name, logo, homepage, privacy/ToS links
Audience        ← Internal vs External, test users
Clients         ← OAuth 2.0 client IDs and secrets
Data Access     ← scopes (was called "Scopes" in the old UI)
Verification Center
Settings
```

#### 3a — Branding

1. In the left sidebar click **Branding**.
2. Fill in:
   - **App name:** `WikiHub DMS`  *(shown on the Google sign-in consent screen)*
   - **User support email:** your admin email (e.g. `admin@fundibora.ke`)
   - **App logo:** optional — upload a 120×120px square PNG/JPG if you have one
   - **Application home page:** `https://fundibora.ke`
     > ⚠️ Do NOT enter `http://localhost:3000` here — Google rejects non-HTTPS and
     > localhost URLs in this field. Leave blank if you have no production URL yet.
   - **Application privacy policy link:** `https://fundibora.ke/privacy` (or leave blank
     for now — only required before going to production)
   - **Application terms of service link:** optional
3. Click **Save**.

#### 3b — Audience

1. Click **Audience** in the left sidebar.
2. Under **User type**, select **External**.
   > *Internal would restrict to your Google Workspace org only. External lets any Google
   > account connect, which is required for a multi-tenant SaaS.*
3. Click **Save**.
4. Scroll to **Test users** → click **+ Add users** → enter the email addresses of
   everyone who will test locally (e.g. your own Gmail). In Testing mode only these
   accounts can go through the OAuth flow.
   > ⚠️ You must add test users before testing locally. Without this, the consent screen
   > will show "Access blocked" for any account not on the list.
5. Click **Save**.

#### 3c — Clients (OAuth 2.0 Client ID)

This section manages your OAuth client credentials.

1. Click **Clients** in the left sidebar.
2. Click **+ Create Client**.
3. Fill in:
   - **Application type:** `Web application`
   - **Name:** `WikiHub DMS Web Client`
4. Under **Authorized JavaScript origins** click **+ Add URI** and add:
   - `http://localhost:3000`  *(local development)*
   - `https://fundibora.ke`  *(production)*
   > This is the origin that the `@react-oauth/google` library checks. If your origin is
   > not listed here you will see: `[GSI_LOGGER]: The given origin is not allowed for the
   > given client ID.`
5. Under **Authorized redirect URIs** click **+ Add URI** and add:
   - `http://localhost:3000`  *(required for dev)*
   - `https://fundibora.ke`  *(required for production)*
   - `postmessage`  *(special Google value — required for `useGoogleLogin` popup
     auth-code flow used by the Drive connect button)*
     > ⚠️ If you haven't added Drive scopes in Data Access yet, Google will show
     > "Invalid Redirect: You are using a sensitive scope. URI must use https://…" when
     > you add `postmessage`. This warning appears because the Drive scope is sensitive.
     > You can still click **Save** — `postmessage` is a recognised Google special value,
     > not a real URL. If the UI blocks saving, remove `postmessage` for now and re-add
     > it after completing Step 3d.
6. Click **Create**.
7. A dialog shows your **Client ID** and **Client Secret**. Copy both:
   - `Client ID` → goes into `GOOGLE_CLIENT_ID` in both `.env` files
   - `Client Secret` → goes into `GOOGLE_CLIENT_SECRET` in both `.env` files
   > Store the secret securely — never commit it to git.

#### 3d — Data Access (Scopes)

1. Click **Data Access** in the left sidebar.
   > In the old Google Auth Platform UI this was called "Scopes". The content is the same.
2. Click **+ Add or remove scopes**.
3. In the scope picker, search for and check each of the following:
   - `./auth/drive` — full Drive access (needed for folder creation, file upload,
     shortcut creation, user permissions, Changes API)
   - `./auth/userinfo.email` — read the connected Google account's email address
   - `./auth/userinfo.profile` — read name/profile (needed for existing Google sign-in)
   - `openid` — required for Google sign-in
4. Click **Update**.
5. The scopes appear in the summary table. Confirm you see:
   ```
   .../auth/drive
   .../auth/userinfo.email
   .../auth/userinfo.profile
   openid
   ```
6. Click **Save**.
   > ℹ️ The `.../auth/drive` scope is classified as **Sensitive**. This means:
   > - In Testing mode: only test users (added in 3b) can authorise.
   > - Before going to production: you must submit for verification (Verification Center).

#### 3e — Verification Center (production only — skip for now)

When ready to launch to real users (not just test accounts), click **Verification Center**
and follow the steps to verify your app. This is required to remove the "unverified app"
warning and the 100-user cap on external users. Not needed for local development.

#### 3f — Update .env files with Client ID and Secret

**`php-server/.env`** (local development):
```dotenv
GOOGLE_CLIENT_ID=your-client-id.apps.googleusercontent.com
GOOGLE_CLIENT_SECRET=GOCSPX-xxxxxxxxxxxxxxxxxxxxxxxx
```

**`php-server/.env.production`** (server):
```dotenv
GOOGLE_CLIENT_ID=your-client-id.apps.googleusercontent.com
GOOGLE_CLIENT_SECRET=GOCSPX-xxxxxxxxxxxxxxxxxxxxxxxx
```

**`document-management/.env.local`** (React dev):
```dotenv
REACT_APP_GOOGLE_CLIENT_ID=your-client-id.apps.googleusercontent.com
```

**`document-management/.env.production`** (React build):
```dotenv
REACT_APP_GOOGLE_CLIENT_ID=your-client-id.apps.googleusercontent.com
```

---

### Step 4 — Add the Drive API service account (optional — skip for v1)

For v1, all Drive operations run as the connected user (their own Drive). A service account
is only needed if you want a shared org-level Drive space. Skip for now.

---

## PART B — Apps Script (WikiHub-DMS-Sync)

The Apps Script lives in Google Drive (not in the codebase). It runs a time-based trigger
every 5 minutes, polls the Drive Changes API, detects new folders/files inside the WikiHub
folder, and POSTs events to the DMS webhook endpoint.

### Step 1 — Create the Apps Script project

1. Go to [script.google.com](https://script.google.com) → **New project**.
2. Click the project title ("Untitled project") → rename to `WikiHub-DMS-Sync`.
3. Delete the default `myFunction()` code and paste the full script from Step 3 below.
4. Click **Save** (Ctrl+S).

### Step 2 — Set up script properties via `_init()`

The script stores configuration in Script Properties (key-value pairs that persist between
runs). You set these once by running `_init()` from the editor.

Before running `_init()`:
- Have your DMS webhook URL ready: `https://fundibora.ke/api/webhooks/drive`
- Generate a 32-character random secret string (e.g. from [passwordsgenerator.net](https://passwordsgenerator.net)) — this must match `APPS_SCRIPT_SECRET` in your PHP `.env`.

To run `_init()`:
1. In the Apps Script editor, select function `_init` from the run dropdown.
2. Click **Run** (▶). Authorise when prompted.
3. Check **Executions** (left sidebar) to confirm it ran without errors.
4. Run `checkProperties()` to verify the stored values look correct.

### Step 3 — Full Apps Script code

```javascript
// ═══════════════════════════════════════════════════════════════
// WikiHub-DMS-Sync  —  Apps Script
// Polls Drive Changes API every 5 minutes and notifies the DMS
// webhook when new folders/files appear inside the WikiHub folder.
// ═══════════════════════════════════════════════════════════════

// ── One-time setup ──────────────────────────────────────────────

/**
 * Run once from the Apps Script editor to seed all script properties.
 * Edit the values below before running.
 */
function _init() {
  setScriptProperties(
    'https://your-dms-domain.com/api/webhooks/drive',   // DMS_WEBHOOK_URL
    'paste-a-long-random-secret-string-here-32chars',    // DMS_SECRET
    ''                                                   // WIKIHUB_FOLDER_ID (blank — set after first export)
  );
}

function setScriptProperties(webhookUrl, secret, wikihubFolderId) {
  const props = PropertiesService.getScriptProperties();
  props.setProperty('DMS_WEBHOOK_URL',    webhookUrl);
  props.setProperty('DMS_SECRET',         secret);
  props.setProperty('WIKIHUB_FOLDER_ID',  wikihubFolderId);
  Logger.log('Script properties set.');
}

/**
 * Called by PHP after the WikiHub root folder is first created on Drive.
 * Stores the folder ID so the polling trigger knows where to watch.
 */
function setWikiHubFolderId(folderId) {
  PropertiesService.getScriptProperties().setProperty('WIKIHUB_FOLDER_ID', folderId);
  Logger.log('WIKIHUB_FOLDER_ID set to: ' + folderId);
}

/** Log all stored properties for debugging. */
function checkProperties() {
  const props = PropertiesService.getScriptProperties().getProperties();
  Logger.log(JSON.stringify(props, null, 2));
}

// ── Trigger management ───────────────────────────────────────────

/**
 * Creates a time-based trigger that runs pollDriveChanges every 5 minutes.
 * Safe to call multiple times — removes any existing trigger first.
 */
function setupPollingTrigger() {
  removePollingTrigger();
  ScriptApp.newTrigger('pollDriveChanges')
    .timeBased()
    .everyMinutes(5)
    .create();
  Logger.log('Polling trigger created.');
}

/**
 * Removes the polling trigger (pauses Drive→DMS sync).
 * Call this if you want to temporarily stop polling without deleting the script.
 */
function removePollingTrigger() {
  const triggers = ScriptApp.getProjectTriggers();
  triggers.forEach(function(t) {
    if (t.getHandlerFunction() === 'pollDriveChanges') {
      ScriptApp.deleteTrigger(t);
      Logger.log('Removed existing pollDriveChanges trigger.');
    }
  });
}

// ── Drive helpers ────────────────────────────────────────────────

/**
 * Finds an existing folder by name inside a parent, or creates it if missing.
 * Used during re-sync to avoid creating duplicate category folders.
 *
 * @param {string} name     Folder name to find or create
 * @param {string} parentId Drive folder ID of the parent
 * @returns {{ id: string, url: string, created: boolean }}
 */
function findOrCreateFolder_(name, parentId) {
  const parent = DriveApp.getFolderById(parentId);
  const iterator = parent.getFoldersByName(name);
  if (iterator.hasNext()) {
    const folder = iterator.next();
    return { id: folder.getId(), url: folder.getUrl(), created: false };
  }
  const folder = parent.createFolder(name);
  return { id: folder.getId(), url: folder.getUrl(), created: true };
}

/**
 * Finds or creates the WikiHub root folder at the root of My Drive.
 * Verifies the folder is a direct child of Drive root (not nested under another folder).
 *
 * @param {string} orgName        Organization name for the folder title
 * @param {string} storedFolderId Previously stored folder ID (or empty string)
 * @returns {{ id: string, url: string, created: boolean }}
 */
function findOrCreateRootFolder_(orgName, storedFolderId) {
  const title = 'WikiHub \u2014 ' + orgName;  // "WikiHub — OrgName"

  // 1. Try to reuse the stored folder ID
  if (storedFolderId) {
    try {
      const folder = DriveApp.getFolderById(storedFolderId);
      // Verify it is still at root level
      const parents = folder.getParents();
      if (parents.hasNext()) {
        const parent = parents.next();
        if (parent.getId() === DriveApp.getRootFolder().getId()) {
          return { id: folder.getId(), url: folder.getUrl(), created: false };
        }
      }
    } catch (e) {
      Logger.log('Stored folder ID invalid: ' + e.message);
    }
  }

  // 2. Search root folder for an existing folder with the right name
  const iterator = DriveApp.getRootFolder().getFoldersByName(title);
  if (iterator.hasNext()) {
    const folder = iterator.next();
    return { id: folder.getId(), url: folder.getUrl(), created: false };
  }

  // 3. Create fresh
  const folder = DriveApp.getRootFolder().createFolder(title);
  return { id: folder.getId(), url: folder.getUrl(), created: true };
}

/**
 * Creates a Drive shortcut pointing to targetId inside parentId.
 * DriveApp has no native shortcut API, so we call Drive REST API directly.
 *
 * @param {string} name     Display name for the shortcut
 * @param {string} targetId Drive file/folder ID to point at
 * @param {string} parentId Folder ID where the shortcut will be placed
 * @returns {string} ID of the created shortcut file
 */
function createShortcut_(name, targetId, parentId) {
  const token = ScriptApp.getOAuthToken();
  const payload = {
    name:     name,
    mimeType: 'application/vnd.google-apps.shortcut',
    parents:  [parentId],
    shortcutDetails: { targetId: targetId }
  };
  const response = UrlFetchApp.fetch('https://www.googleapis.com/drive/v3/files', {
    method:      'POST',
    contentType: 'application/json',
    headers:     { Authorization: 'Bearer ' + token },
    payload:     JSON.stringify(payload),
    muteHttpExceptions: true
  });
  const result = JSON.parse(response.getContentText());
  if (result.error) throw new Error('createShortcut_ failed: ' + result.error.message);
  return result.id;
}

/**
 * Moves a file to trash (soft delete).
 * Used for cleanup when a DMS link is deleted and Drive write-back is enabled.
 *
 * @param {string} fileId Drive file ID to trash
 */
function deleteFile_(fileId) {
  DriveApp.getFileById(fileId).setTrashed(true);
}

/**
 * Lists the immediate children of a folder (files and folders).
 *
 * @param {string} folderId
 * @returns {Array<{ id: string, name: string, mimeType: string, parentId: string }>}
 */
function listContents_(folderId) {
  const token = ScriptApp.getOAuthToken();
  const url = 'https://www.googleapis.com/drive/v3/files'
    + '?q=' + encodeURIComponent("'" + folderId + "' in parents and trashed=false")
    + '&fields=files(id,name,mimeType,parents)'
    + '&pageSize=1000';
  const response = UrlFetchApp.fetch(url, {
    headers: { Authorization: 'Bearer ' + token },
    muteHttpExceptions: true
  });
  const result = JSON.parse(response.getContentText());
  if (result.error) throw new Error('listContents_ failed: ' + result.error.message);
  return (result.files || []).map(function(f) {
    return {
      id:       f.id,
      name:     f.name,
      mimeType: f.mimeType,
      parentId: (f.parents && f.parents[0]) || null
    };
  });
}

// ── Webhook / HTTP handler ────────────────────────────────────────

/**
 * Handles POST requests from the DMS PHP backend (e.g. ping test, setFolderId).
 * Deploy the script as a Web App (Execute as: Me, Access: Anyone) and set the
 * APPS_SCRIPT_URL in your PHP .env to the /exec URL.
 */
function doPost(e) {
  try {
    const props  = PropertiesService.getScriptProperties();
    const secret = props.getProperty('DMS_SECRET');
    const data   = JSON.parse(e.postData.contents);

    // Validate secret
    if (!data.secret || data.secret !== secret) {
      return ContentService
        .createTextOutput(JSON.stringify({ ok: false, error: 'Unauthorized' }))
        .setMimeType(ContentService.MimeType.JSON);
    }

    let result = {};
    switch (data.action) {
      case 'ping':
        result = { pong: true, timestamp: new Date().toISOString() };
        break;
      case 'setFolderId':
        setWikiHubFolderId(data.folderId);
        result = { stored: true };
        break;
      case 'setupTrigger':
        setupPollingTrigger();
        result = { triggerCreated: true };
        break;
      case 'removeTrigger':
        removePollingTrigger();
        result = { triggerRemoved: true };
        break;
      case 'checkProperties':
        result = props.getProperties();
        break;
      default:
        return ContentService
          .createTextOutput(JSON.stringify({ ok: false, error: 'Unknown action: ' + data.action }))
          .setMimeType(ContentService.MimeType.JSON);
    }

    return ContentService
      .createTextOutput(JSON.stringify({ ok: true, result: result }))
      .setMimeType(ContentService.MimeType.JSON);

  } catch (err) {
    return ContentService
      .createTextOutput(JSON.stringify({ ok: false, error: err.message }))
      .setMimeType(ContentService.MimeType.JSON);
  }
}

// ── Core polling function ─────────────────────────────────────────

/**
 * Runs every 5 minutes via time-based trigger.
 * Polls Drive Changes API for changes inside the WikiHub folder,
 * classifies them as new_category_candidate or new_link_candidate,
 * and POSTs each event to the DMS webhook.
 */
function pollDriveChanges() {
  const props          = PropertiesService.getScriptProperties();
  const webhookUrl     = props.getProperty('DMS_WEBHOOK_URL');
  const secret         = props.getProperty('DMS_SECRET');
  const wikihubFolderId = props.getProperty('WIKIHUB_FOLDER_ID');

  if (!wikihubFolderId) {
    Logger.log('WIKIHUB_FOLDER_ID not set — skipping poll.');
    return;
  }

  // Retrieve or initialise the Changes API page token
  let pageToken = props.getProperty('DRIVE_CHANGES_PAGE_TOKEN');
  if (!pageToken) {
    pageToken = getStartPageToken_();
    props.setProperty('DRIVE_CHANGES_PAGE_TOKEN', pageToken);
    Logger.log('Initialised page token: ' + pageToken);
    return;  // Nothing to process on first run; wait for next trigger
  }

  // Build a set of category folder IDs (direct children of the WikiHub root)
  // so we can classify: folder directly inside wikihub = new category,
  // file inside a category folder = new link
  let categoryFolderIds = [];
  try {
    const contents = listContents_(wikihubFolderId);
    categoryFolderIds = contents
      .filter(function(f) { return f.mimeType === 'application/vnd.google-apps.folder'; })
      .map(function(f)    { return f.id; });
  } catch (e) {
    Logger.log('Could not list WikiHub contents: ' + e.message);
  }

  const token = ScriptApp.getOAuthToken();
  let newPageToken = pageToken;
  let changeCount  = 0;

  // Paginate through all changes since last poll
  while (pageToken) {
    const url = 'https://www.googleapis.com/drive/v3/changes'
      + '?pageToken='  + encodeURIComponent(pageToken)
      + '&fields='     + encodeURIComponent('nextPageToken,newStartPageToken,changes(fileId,removed,file(id,name,mimeType,parents,trashed))')
      + '&pageSize=100'
      + '&includeItemsFromAllDrives=false'
      + '&supportsAllDrives=false';

    const response = UrlFetchApp.fetch(url, {
      headers: { Authorization: 'Bearer ' + token },
      muteHttpExceptions: true
    });
    const data = JSON.parse(response.getContentText());

    if (data.error) {
      Logger.log('Changes API error: ' + JSON.stringify(data.error));
      break;
    }

    (data.changes || []).forEach(function(change) {
      if (change.removed) return;
      const file = change.file;
      if (!file || file.trashed) return;

      const parentId = (file.parents && file.parents[0]) || null;
      if (!parentId) return;

      // Only care about changes inside the WikiHub folder tree
      const inWikiHub      = parentId === wikihubFolderId;
      const inCategoryFolder = categoryFolderIds.indexOf(parentId) !== -1;
      if (!inWikiHub && !inCategoryFolder) return;

      // Classify the event
      let eventType = null;
      if (inWikiHub && file.mimeType === 'application/vnd.google-apps.folder') {
        eventType = 'new_category_candidate';
      } else if (inCategoryFolder) {
        eventType = 'new_link_candidate';
      }
      if (!eventType) return;

      // POST to DMS webhook
      const payload = {
        secret:        secret,
        event:         eventType,
        fileId:        file.id,
        fileName:      file.name,
        mimeType:      file.mimeType,
        parentFolderId: parentId,
        wikihubFolderId: wikihubFolderId
      };

      try {
        const r = UrlFetchApp.fetch(webhookUrl, {
          method:             'POST',
          contentType:        'application/json',
          payload:            JSON.stringify(payload),
          muteHttpExceptions: true
        });
        Logger.log('Webhook response [' + eventType + ']: ' + r.getResponseCode() + ' ' + r.getContentText());
        changeCount++;
      } catch (err) {
        Logger.log('Webhook POST failed: ' + err.message);
      }
    });

    if (data.nextPageToken) {
      pageToken    = data.nextPageToken;
      newPageToken = pageToken;
    } else {
      newPageToken = data.newStartPageToken || newPageToken;
      pageToken    = null;
    }
  }

  // Persist the updated page token
  props.setProperty('DRIVE_CHANGES_PAGE_TOKEN', newPageToken);
  Logger.log('Poll complete. Changes posted: ' + changeCount);
}

/** Gets the current start page token for the Changes API. */
function getStartPageToken_() {
  const token    = ScriptApp.getOAuthToken();
  const response = UrlFetchApp.fetch(
    'https://www.googleapis.com/drive/v3/changes/startPageToken',
    { headers: { Authorization: 'Bearer ' + token }, muteHttpExceptions: true }
  );
  const data = JSON.parse(response.getContentText());
  if (data.error) throw new Error('getStartPageToken_ failed: ' + data.error.message);
  return data.startPageToken;
}
```

### Step 4 — Deploy as a Web App

1. In the Apps Script editor click **Deploy → New deployment**.
2. Click the gear icon ⚙ next to "Select type" → choose **Web app**.
3. Fill in:
   - **Description:** `WikiHub DMS Sync v1`
   - **Execute as:** `Me` (the Google account that owns the WikiHub folder)
   - **Who has access:** `Anyone`
     > The PHP backend authenticates via the `secret` field in the POST body, so
     > open access is safe. Do not choose "Anyone with Google account" — that
     > blocks unauthenticated requests from PHP.
4. Click **Deploy**. Authorise when prompted.
5. Copy the **Web app URL** (looks like `https://script.google.com/macros/s/xxx.../exec`).
6. Paste it into `php-server/.env`:
   ```dotenv
   APPS_SCRIPT_URL=https://script.google.com/macros/s/xxx.../exec
   APPS_SCRIPT_SECRET=the-32-char-secret-you-used-in-_init
   ```

### Step 5 — Verify with PHP ping test

Run this PHP snippet from the `php-server/` directory (or add it to a temp route):

```php
$url     = 'https://script.google.com/macros/s/xxx.../exec';
$secret  = 'the-32-char-secret-from-_init';
$payload = json_encode(['action' => 'ping', 'secret' => $secret]);

$result = file_get_contents($url, false, stream_context_create(['http' => [
    'method'  => 'POST',
    'header'  => "Content-Type: application/json\r\n",
    'content' => $payload,
    'ignore_errors' => true,
]]));

var_dump(json_decode($result, true));
// Expected: [ "ok" => true, "result" => [ "pong" => true, "timestamp" => "2026-..." ] ]
```

If you see `["ok" => false, "error" => "Unauthorized"]` your secret doesn't match.
If you see an HTML error page, the Web App deployment failed — re-deploy.

---

## PART C — Database Migrations

Run these SQL statements against both your local `wpfoss_db` and the production database
(`u450487460_SXvvwRDF1_docsdb`).

```sql
-- ── C-1: Add Drive connection columns to organizations ────────────────────────
ALTER TABLE organizations
  ADD COLUMN drive_connected_email    VARCHAR(255) NULL AFTER name,
  ADD COLUMN drive_access_token_enc   TEXT         NULL AFTER drive_connected_email,
  ADD COLUMN drive_refresh_token_enc  TEXT         NULL AFTER drive_access_token_enc,
  ADD COLUMN drive_token_expiry       BIGINT       NULL AFTER drive_refresh_token_enc,
  ADD COLUMN wikihub_folder_id        VARCHAR(255) NULL AFTER drive_token_expiry,
  ADD COLUMN wikihub_folder_url       VARCHAR(512) NULL AFTER wikihub_folder_id,
  ADD COLUMN apps_script_url          VARCHAR(512) NULL AFTER wikihub_folder_url,
  ADD COLUMN drive_setup_at           DATETIME     NULL AFTER apps_script_url;

-- ── C-2: Add Drive folder ID columns to categories ────────────────────────────
ALTER TABLE categories
  ADD COLUMN drive_folder_id  VARCHAR(255) NULL AFTER description,
  ADD COLUMN drive_folder_url VARCHAR(512) NULL AFTER drive_folder_id,
  ADD COLUMN drive_synced_at  DATETIME     NULL AFTER drive_folder_url;

-- ── C-3: Add Drive file ID columns to links ───────────────────────────────────
ALTER TABLE links
  ADD COLUMN drive_file_id   VARCHAR(255) NULL AFTER description,
  ADD COLUMN drive_file_url  VARCHAR(512) NULL AFTER drive_file_id,
  ADD COLUMN drive_synced_at DATETIME     NULL AFTER drive_file_url;

-- ── C-4: Webhook events log (Drive→DMS sync) ─────────────────────────────────
CREATE TABLE IF NOT EXISTS drive_webhook_events (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  organization_id INT UNSIGNED NOT NULL,
  event_type      ENUM('new_category_candidate','new_link_candidate') NOT NULL,
  file_id         VARCHAR(255) NOT NULL,
  file_name       VARCHAR(512) NOT NULL,
  mime_type       VARCHAR(255) NOT NULL,
  parent_folder_id VARCHAR(255) NOT NULL,
  status          ENUM('pending','processed','ignored','error') NOT NULL DEFAULT 'pending',
  processed_at    DATETIME NULL,
  error_message   TEXT NULL,
  received_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_org_status (organization_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── C-5: Verify columns added ─────────────────────────────────────────────────
SHOW COLUMNS FROM organizations;
SHOW COLUMNS FROM categories;
SHOW COLUMNS FROM links;
SHOW TABLES LIKE 'drive_webhook_events';
```

---

## PART D — PHP Backend

### D-1: DriveService.php

**Location:** `php-server/src/Services/DriveService.php`

Handles all Google Drive REST API calls. Stores the encrypted refresh token in the DB,
decrypts it on demand, and exchanges it for a fresh access token.

> **Encryption scheme:** AES-256-CBC. Key = first 32 chars of `GOOGLE_CLIENT_SECRET`
> (padded to 32 if shorter). IV = first 16 chars of key.

```php
<?php
namespace App\Services;

use App\Database;

class DriveService
{
    private string $clientId;
    private string $clientSecret;
    private string $orgId;
    private ?string $accessToken = null;

    public function __construct(string $orgId)
    {
        $this->clientId     = $_ENV['GOOGLE_CLIENT_ID'];
        $this->clientSecret = $_ENV['GOOGLE_CLIENT_SECRET'];
        $this->orgId        = $orgId;
    }

    // ── Token encryption / decryption ────────────────────────────────────────

    private function encryptionKey(): string
    {
        return substr(str_pad($this->clientSecret, 32, '0'), 0, 32);
    }

    private function encryptionIv(): string
    {
        return substr($this->encryptionKey(), 0, 16);
    }

    public function encryptToken(string $token): string
    {
        $encrypted = openssl_encrypt(
            $token,
            'AES-256-CBC',
            $this->encryptionKey(),
            0,
            $this->encryptionIv()
        );
        return base64_encode($encrypted);
    }

    public function decryptToken(string $encrypted): string
    {
        return openssl_decrypt(
            base64_decode($encrypted),
            'AES-256-CBC',
            $this->encryptionKey(),
            0,
            $this->encryptionIv()
        );
    }

    // ── Access token management ──────────────────────────────────────────────

    /**
     * Returns a valid access token. Exchanges refresh token if current one
     * is expired or missing. Caches in memory for the request lifetime.
     */
    public function getAccessToken(): string
    {
        if ($this->accessToken) return $this->accessToken;

        $db  = Database::getInstance()->getConnection();
        $row = $db->query(
            "SELECT drive_access_token_enc, drive_refresh_token_enc, drive_token_expiry
             FROM organizations WHERE id = {$this->orgId} LIMIT 1"
        )->fetch(\PDO::FETCH_ASSOC);

        if (!$row || !$row['drive_refresh_token_enc']) {
            throw new \RuntimeException('Drive not connected for this organisation.');
        }

        // Refresh if expired (with 60-second buffer)
        if (!$row['drive_access_token_enc'] || time() >= ((int)$row['drive_token_expiry'] - 60)) {
            $refreshToken = $this->decryptToken($row['drive_refresh_token_enc']);
            $tokens       = $this->exchangeRefreshToken($refreshToken);

            $encAccess = $this->encryptToken($tokens['access_token']);
            $expiry    = time() + (int)($tokens['expires_in'] ?? 3600);

            $stmt = $db->prepare(
                "UPDATE organizations
                 SET drive_access_token_enc = ?, drive_token_expiry = ?
                 WHERE id = ?"
            );
            $stmt->execute([$encAccess, $expiry, $this->orgId]);

            $this->accessToken = $tokens['access_token'];
        } else {
            $this->accessToken = $this->decryptToken($row['drive_access_token_enc']);
        }

        return $this->accessToken;
    }

    private function exchangeRefreshToken(string $refreshToken): array
    {
        $response = $this->httpPost('https://oauth2.googleapis.com/token', [
            'client_id'     => $this->clientId,
            'client_secret' => $this->clientSecret,
            'refresh_token' => $refreshToken,
            'grant_type'    => 'refresh_token',
        ], false);

        if (isset($response['error'])) {
            throw new \RuntimeException('Token refresh failed: ' . $response['error_description']);
        }
        return $response;
    }

    // ── Drive API calls ──────────────────────────────────────────────────────

    /**
     * Creates a folder inside the given parent.
     *
     * @return array{ id: string, webViewLink: string }
     */
    public function createFolder(string $name, string $parentId): array
    {
        return $this->driveRequest('POST', '/files', [
            'name'     => $name,
            'mimeType' => 'application/vnd.google-apps.folder',
            'parents'  => [$parentId],
        ], '?fields=id,webViewLink');
    }

    /**
     * Finds an existing folder by name inside parentId, or creates it.
     *
     * @return array{ id: string, webViewLink: string, created: bool }
     */
    public function findOrCreateFolder(string $name, string $parentId): array
    {
        $q = "name='" . addslashes($name) . "' and '"
           . $parentId . "' in parents and mimeType='application/vnd.google-apps.folder'"
           . " and trashed=false";
        $result = $this->driveRequest('GET', '/files', null,
            '?q=' . urlencode($q) . '&fields=files(id,webViewLink)&pageSize=1');

        if (!empty($result['files'])) {
            return [
                'id'          => $result['files'][0]['id'],
                'webViewLink' => $result['files'][0]['webViewLink'],
                'created'     => false,
            ];
        }
        $folder = $this->createFolder($name, $parentId);
        return array_merge($folder, ['created' => true]);
    }

    /**
     * Uploads a plain-text file containing a URL.
     * Used for non-Drive links (stored as link-title.txt).
     *
     * @return array{ id: string, webViewLink: string }
     */
    public function uploadTextFile(string $name, string $content, string $parentId): array
    {
        $token   = $this->getAccessToken();
        $boundary = 'boundary_' . uniqid();

        $body  = "--{$boundary}\r\n";
        $body .= "Content-Type: application/json; charset=UTF-8\r\n\r\n";
        $body .= json_encode([
            'name'    => $name . '.txt',
            'parents' => [$parentId],
        ]) . "\r\n";
        $body .= "--{$boundary}\r\n";
        $body .= "Content-Type: text/plain\r\n\r\n";
        $body .= $content . "\r\n";
        $body .= "--{$boundary}--";

        $ch = curl_init('https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart&fields=id,webViewLink');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $token,
                'Content-Type: multipart/related; boundary=' . $boundary,
            ],
        ]);
        $json   = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $result = json_decode($json, true);
        if ($status >= 400 || isset($result['error'])) {
            throw new \RuntimeException('uploadTextFile failed: ' . ($result['error']['message'] ?? $json));
        }
        return $result;
    }

    /**
     * Grants a user read or write access to a Drive file or folder.
     *
     * @param string $fileId     Drive file/folder ID
     * @param string $email      Google email address
     * @param string $role       'writer' (admin) or 'reader' (regular user)
     */
    public function shareWithUser(string $fileId, string $email, string $role = 'reader'): void
    {
        $this->driveRequest('POST', "/files/{$fileId}/permissions", [
            'type'  => 'user',
            'role'  => $role,
            'emailAddress' => $email,
        ], '?sendNotificationEmail=false');
    }

    /**
     * Returns metadata for a file/folder.
     */
    public function getFile(string $fileId): array
    {
        return $this->driveRequest('GET', "/files/{$fileId}", null,
            '?fields=id,name,mimeType,webViewLink,parents,trashed');
    }

    /**
     * Lists files/folders inside a folder.
     */
    public function listFolder(string $folderId): array
    {
        $q = "'" . $folderId . "' in parents and trashed=false";
        return $this->driveRequest('GET', '/files', null,
            '?q=' . urlencode($q) . '&fields=files(id,name,mimeType,webViewLink)&pageSize=1000');
    }

    // ── Internal HTTP helpers ────────────────────────────────────────────────

    private function driveRequest(string $method, string $path, ?array $body, string $query = ''): array
    {
        $token = $this->getAccessToken();
        $url   = 'https://www.googleapis.com/drive/v3' . $path . $query;
        return $this->httpRequest($method, $url, $body, [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
        ]);
    }

    private function httpRequest(string $method, string $url, ?array $body, array $headers): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => strtoupper($method),
            CURLOPT_HTTPHEADER     => $headers,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }
        $json   = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $result = json_decode($json, true) ?? [];
        if ($status >= 400) {
            throw new \RuntimeException('Drive API error ' . $status . ': '
                . ($result['error']['message'] ?? $json));
        }
        return $result;
    }

    private function httpPost(string $url, array $data, bool $json = true): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $json ? json_encode($data) : http_build_query($data),
            CURLOPT_HTTPHEADER     => $json
                ? ['Content-Type: application/json']
                : ['Content-Type: application/x-www-form-urlencoded'],
        ]);
        $result = json_decode(curl_exec($ch), true) ?? [];
        curl_close($ch);
        return $result;
    }
}
```

---

### D-2: AuthController additions (Google auth-code exchange for Drive)

In `php-server/src/Controllers/AuthController.php`, update the `googleLink` method to
also exchange the auth-code for refresh token and store it:

```php
public function googleLink(): void
{
    $data     = json_decode(file_get_contents('php://input'), true);
    $idToken  = $data['idToken'] ?? null;
    $authCode = $data['code']    ?? null;  // NEW: auth-code from Drive connect popup

    // ... existing idToken verification logic ...

    if ($authCode) {
        // Exchange auth-code for tokens
        $ch = curl_init('https://oauth2.googleapis.com/token');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query([
                'code'          => $authCode,
                'client_id'     => $_ENV['GOOGLE_CLIENT_ID'],
                'client_secret' => $_ENV['GOOGLE_CLIENT_SECRET'],
                'redirect_uri'  => 'postmessage',
                'grant_type'    => 'authorization_code',
            ]),
        ]);
        $tokens = json_decode(curl_exec($ch), true);
        curl_close($ch);

        if (isset($tokens['refresh_token'])) {
            $drive = new \App\Services\DriveService($user['organizationId']);
            $encRefresh = $drive->encryptToken($tokens['refresh_token']);
            $encAccess  = $drive->encryptToken($tokens['access_token']);
            $expiry     = time() + (int)($tokens['expires_in'] ?? 3600);

            $db = Database::getInstance()->getConnection();
            $stmt = $db->prepare(
                "UPDATE organizations
                 SET drive_connected_email   = ?,
                     drive_refresh_token_enc = ?,
                     drive_access_token_enc  = ?,
                     drive_token_expiry      = ?
                 WHERE id = ?"
            );
            $stmt->execute([
                $googleEmail,
                $encRefresh,
                $encAccess,
                $expiry,
                $user['organizationId'],
            ]);
        }
    }

    // ... return response ...
}
```

---

### D-3: WikiHubController.php

**Location:** `php-server/src/Controllers/WikiHubController.php`

Key methods:

| Method | Route | What it does |
|--------|-------|-------------|
| `setup()` | POST /api/wikihub/setup | Creates root WikiHub folder, all category subfolders, syncs all links, stores folder IDs in DB |
| `syncCategory($id)` | POST /api/wikihub/sync/category/:id | Creates/finds category folder on Drive |
| `syncLink($id)` | POST /api/wikihub/sync/link/:id | Creates shortcut or .txt file for a link |
| `importFromDrive($folderId)` | POST /api/wikihub/import | Reads a Drive folder, imports contents as categories/links |
| `getDiscrepancies()` | GET /api/wikihub/discrepancies | Compares DMS state vs Drive state, returns mismatches |
| `pingAppScript()` | POST /api/wikihub/ping | Sends ping to Apps Script to verify connectivity |

```php
<?php
namespace App\Controllers;

use App\Database;
use App\Services\DriveService;

class WikiHubController
{
    private function requireAuth(): array
    {
        // ... get JWT user from Authorization header, throw 401 if missing ...
        // Returns ['id'=>..., 'organizationId'=>..., 'roles'=>[...]]
    }

    private function requireAdmin(): array
    {
        $user = $this->requireAuth();
        if (!in_array('ROLE_ADMIN', $user['roles']) && !in_array('ROLE_SUPER_ADMIN', $user['roles'])) {
            http_response_code(403);
            echo json_encode(['message' => 'Admin access required.']);
            exit;
        }
        return $user;
    }

    public function setup(): void
    {
        $user   = $this->requireAdmin();
        $orgId  = $user['organizationId'];
        $db     = Database::getInstance()->getConnection();
        $drive  = new DriveService($orgId);

        // Get org name
        $org = $db->query("SELECT name FROM organizations WHERE id = {$orgId}")->fetch(\PDO::FETCH_ASSOC);
        if (!$org) { http_response_code(404); echo json_encode(['message' => 'Organisation not found.']); return; }

        // 1. Create or find root WikiHub folder
        $rootFolder = $this->findOrCreateRootFolderViaDrive($drive, $org['name'], $orgId, $db);

        // 2. Sync all categories
        $categories = $db->query("SELECT id, title FROM categories WHERE organization_id = {$orgId} AND deleted_at IS NULL")
                         ->fetchAll(\PDO::FETCH_ASSOC);
        $categoryFolderIds = [];
        foreach ($categories as $cat) {
            $folder = $drive->findOrCreateFolder($cat['title'], $rootFolder['id']);
            $stmt   = $db->prepare("UPDATE categories SET drive_folder_id=?, drive_folder_url=?, drive_synced_at=NOW() WHERE id=?");
            $stmt->execute([$folder['id'], $folder['webViewLink'], $cat['id']]);
            $categoryFolderIds[$cat['id']] = $folder['id'];
        }

        // 3. Sync all links
        $links = $db->query(
            "SELECT l.id, l.title, l.url, l.category_id
             FROM links l
             WHERE l.organization_id = {$orgId} AND l.deleted_at IS NULL"
        )->fetchAll(\PDO::FETCH_ASSOC);

        foreach ($links as $link) {
            $parentFolderId = $categoryFolderIds[$link['category_id']] ?? $rootFolder['id'];
            $this->syncLinkToDrive($drive, $db, $link, $parentFolderId);
        }

        // 4. Notify Apps Script of the folder ID (sets up polling)
        $this->notifyAppScript($orgId, $db, $rootFolder['id']);

        http_response_code(200);
        echo json_encode([
            'message'         => 'WikiHub Drive setup complete.',
            'wikihubFolderId' => $rootFolder['id'],
            'wikihubFolderUrl'=> $rootFolder['webViewLink'],
        ]);
    }

    private function findOrCreateRootFolderViaDrive(DriveService $drive, string $orgName, string $orgId, \PDO $db): array
    {
        // Check DB first for stored folder ID
        $row = $db->query("SELECT wikihub_folder_id, wikihub_folder_url FROM organizations WHERE id={$orgId}")->fetch(\PDO::FETCH_ASSOC);
        if (!empty($row['wikihub_folder_id'])) {
            try {
                $file = $drive->getFile($row['wikihub_folder_id']);
                if (!($file['trashed'] ?? false)) {
                    return ['id' => $file['id'], 'webViewLink' => $file['webViewLink']];
                }
            } catch (\Exception $e) { /* folder deleted — create fresh */ }
        }

        $folder = $drive->createFolder("WikiHub \u2014 {$orgName}", 'root');
        $stmt   = $db->prepare("UPDATE organizations SET wikihub_folder_id=?, wikihub_folder_url=?, drive_setup_at=NOW() WHERE id=?");
        $stmt->execute([$folder['id'], $folder['webViewLink'], $orgId]);
        return $folder;
    }

    private function syncLinkToDrive(DriveService $drive, \PDO $db, array $link, string $parentFolderId): void
    {
        // Check if already synced
        $existing = $db->query("SELECT drive_file_id FROM links WHERE id={$link['id']}")->fetch(\PDO::FETCH_ASSOC);
        if (!empty($existing['drive_file_id'])) return;

        // Upload as .txt file with URL as content
        $file = $drive->uploadTextFile($link['title'], $link['url'], $parentFolderId);
        $stmt = $db->prepare("UPDATE links SET drive_file_id=?, drive_file_url=?, drive_synced_at=NOW() WHERE id=?");
        $stmt->execute([$file['id'], $file['webViewLink'], $link['id']]);
    }

    public function syncCategory(int $id): void
    {
        $user   = $this->requireAdmin();
        $orgId  = $user['organizationId'];
        $db     = Database::getInstance()->getConnection();
        $drive  = new DriveService($orgId);

        $cat = $db->query("SELECT id, title FROM categories WHERE id={$id} AND organization_id={$orgId}")->fetch(\PDO::FETCH_ASSOC);
        if (!$cat) { http_response_code(404); echo json_encode(['message'=>'Category not found.']); return; }

        $org    = $db->query("SELECT wikihub_folder_id FROM organizations WHERE id={$orgId}")->fetch(\PDO::FETCH_ASSOC);
        if (empty($org['wikihub_folder_id'])) { http_response_code(400); echo json_encode(['message'=>'Run WikiHub setup first.']); return; }

        $folder = $drive->findOrCreateFolder($cat['title'], $org['wikihub_folder_id']);
        $stmt   = $db->prepare("UPDATE categories SET drive_folder_id=?, drive_folder_url=?, drive_synced_at=NOW() WHERE id=?");
        $stmt->execute([$folder['id'], $folder['webViewLink'], $id]);

        echo json_encode(['message'=>'Category synced.', 'folderId'=>$folder['id'], 'folderUrl'=>$folder['webViewLink']]);
    }

    public function syncLink(int $id): void
    {
        $user   = $this->requireAdmin();
        $orgId  = $user['organizationId'];
        $db     = Database::getInstance()->getConnection();
        $drive  = new DriveService($orgId);

        $link = $db->query("SELECT l.*, c.drive_folder_id FROM links l LEFT JOIN categories c ON l.category_id=c.id WHERE l.id={$id} AND l.organization_id={$orgId}")->fetch(\PDO::FETCH_ASSOC);
        if (!$link) { http_response_code(404); echo json_encode(['message'=>'Link not found.']); return; }

        $parentFolderId = $link['drive_folder_id'] ?: null;
        if (!$parentFolderId) {
            $org = $db->query("SELECT wikihub_folder_id FROM organizations WHERE id={$orgId}")->fetch(\PDO::FETCH_ASSOC);
            $parentFolderId = $org['wikihub_folder_id'] ?? null;
        }
        if (!$parentFolderId) { http_response_code(400); echo json_encode(['message'=>'No Drive folder to sync into. Run setup first.']); return; }

        $this->syncLinkToDrive($drive, $db, $link, $parentFolderId);
        echo json_encode(['message'=>'Link synced.']);
    }

    public function getDiscrepancies(): void
    {
        $user  = $this->requireAdmin();
        $orgId = $user['organizationId'];
        $db    = Database::getInstance()->getConnection();

        $unsynced_categories = $db->query(
            "SELECT id, title FROM categories WHERE organization_id={$orgId} AND deleted_at IS NULL AND drive_folder_id IS NULL"
        )->fetchAll(\PDO::FETCH_ASSOC);

        $unsynced_links = $db->query(
            "SELECT id, title FROM links WHERE organization_id={$orgId} AND deleted_at IS NULL AND drive_file_id IS NULL"
        )->fetchAll(\PDO::FETCH_ASSOC);

        echo json_encode([
            'unsyncedCategories' => $unsynced_categories,
            'unsyncedLinks'      => $unsynced_links,
        ]);
    }

    public function pingAppScript(): void
    {
        $user  = $this->requireAdmin();
        $orgId = $user['organizationId'];
        $db    = Database::getInstance()->getConnection();

        $appsScriptUrl = $_ENV['APPS_SCRIPT_URL']    ?? null;
        $secret        = $_ENV['APPS_SCRIPT_SECRET'] ?? null;

        if (!$appsScriptUrl) { http_response_code(400); echo json_encode(['message'=>'APPS_SCRIPT_URL not configured.']); return; }

        $payload = json_encode(['action'=>'ping', 'secret'=>$secret]);
        $result  = file_get_contents($appsScriptUrl, false, stream_context_create(['http'=>[
            'method'        => 'POST',
            'header'        => "Content-Type: application/json\r\n",
            'content'       => $payload,
            'ignore_errors' => true,
        ]]));

        $decoded = json_decode($result, true);
        echo json_encode(['ok' => ($decoded['ok'] ?? false), 'result' => $decoded]);
    }
}
```

---

### D-4: WebhookController.php

**Location:** `php-server/src/Controllers/WebhookController.php`

Receives Drive change events from the Apps Script polling trigger and creates
DMS categories/links from them.

```php
<?php
namespace App\Controllers;

use App\Database;

class WebhookController
{
    public function driveEvent(): void
    {
        $data   = json_decode(file_get_contents('php://input'), true);
        $secret = $_ENV['APPS_SCRIPT_SECRET'] ?? '';

        if (empty($data['secret']) || $data['secret'] !== $secret) {
            http_response_code(401);
            echo json_encode(['message'=>'Unauthorized']);
            return;
        }

        $db         = Database::getInstance()->getConnection();
        $wikihubId  = $data['wikihubFolderId'] ?? null;
        $fileId     = $data['fileId']          ?? null;
        $fileName   = $data['fileName']        ?? null;
        $mimeType   = $data['mimeType']        ?? null;
        $parentId   = $data['parentFolderId']  ?? null;
        $eventType  = $data['event']           ?? null;

        if (!$fileId || !$wikihubId || !$eventType) {
            http_response_code(400);
            echo json_encode(['message'=>'Missing required fields']);
            return;
        }

        // Find which organisation owns this wikihub folder
        $org = $db->query("SELECT id FROM organizations WHERE wikihub_folder_id=" . $db->quote($wikihubId))->fetch(\PDO::FETCH_ASSOC);
        if (!$org) { http_response_code(404); echo json_encode(['message'=>'Unknown wikihub folder']); return; }

        $orgId = $org['id'];

        // Log the event
        $stmt = $db->prepare(
            "INSERT INTO drive_webhook_events (organization_id, event_type, file_id, file_name, mime_type, parent_folder_id)
             VALUES (?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([$orgId, $eventType, $fileId, $fileName, $mimeType, $parentId]);
        $eventId = $db->lastInsertId();

        try {
            if ($eventType === 'new_category_candidate') {
                // Check for duplicate by drive_folder_id
                $exists = $db->query("SELECT id FROM categories WHERE drive_folder_id=" . $db->quote($fileId))->fetch();
                if (!$exists) {
                    $stmt = $db->prepare(
                        "INSERT INTO categories (organization_id, title, drive_folder_id, drive_synced_at, created_at)
                         VALUES (?, ?, ?, NOW(), NOW())"
                    );
                    $stmt->execute([$orgId, $fileName, $fileId]);
                }
            } elseif ($eventType === 'new_link_candidate') {
                // Find the category whose drive_folder_id matches parentId
                $cat = $db->query("SELECT id FROM categories WHERE drive_folder_id=" . $db->quote($parentId))->fetch(\PDO::FETCH_ASSOC);
                if ($cat) {
                    $exists = $db->query("SELECT id FROM links WHERE drive_file_id=" . $db->quote($fileId))->fetch();
                    if (!$exists) {
                        // For .txt files, read content as URL; for other types, use webViewLink
                        $url = 'https://drive.google.com/file/d/' . $fileId . '/view';
                        $stmt = $db->prepare(
                            "INSERT INTO links (organization_id, category_id, title, url, drive_file_id, drive_synced_at, created_at)
                             VALUES (?, ?, ?, ?, ?, NOW(), NOW())"
                        );
                        $stmt->execute([$orgId, $cat['id'], $fileName, $url, $fileId]);
                    }
                }
            }

            $db->query("UPDATE drive_webhook_events SET status='processed', processed_at=NOW() WHERE id={$eventId}");
            echo json_encode(['ok' => true]);
        } catch (\Exception $e) {
            $db->prepare("UPDATE drive_webhook_events SET status='error', error_message=? WHERE id=?")->execute([$e->getMessage(), $eventId]);
            http_response_code(500);
            echo json_encode(['ok'=>false, 'error'=>$e->getMessage()]);
        }
    }
}
```

---

### D-5: index.php route additions

Add these routes to `php-server/public/index.php`:

```php
// WikiHub Drive routes
['POST', '/api/wikihub/setup',              [WikiHubController::class, 'setup']],
['POST', '/api/wikihub/sync/category/{id}', [WikiHubController::class, 'syncCategory']],
['POST', '/api/wikihub/sync/link/{id}',     [WikiHubController::class, 'syncLink']],
['GET',  '/api/wikihub/discrepancies',      [WikiHubController::class, 'getDiscrepancies']],
['POST', '/api/wikihub/ping',               [WikiHubController::class, 'pingAppScript']],

// Drive webhook (called by Apps Script)
['POST', '/api/webhooks/drive',             [WebhookController::class, 'driveEvent']],
```

Also add to `index.php` at the top (use statement section):
```php
use App\Controllers\WikiHubController;
use App\Controllers\WebhookController;
```

---

## PART E — React Frontend

### E-1: GoogleContext.js

**Location:** `document-management/src/context/GoogleContext.js`

Manages the Drive connect state and exposes a `connectDrive()` function using
`useGoogleLogin` with `flow: 'auth-code'` and `prompt: 'consent'`.

```jsx
import React, { createContext, useContext, useState } from 'react';
import { useGoogleLogin } from '@react-oauth/google';
import { authApi } from '../services/api';
import { useAuth } from './AuthContext';

const GoogleContext = createContext(null);

export function GoogleProvider({ children }) {
  const { user, updateDriveEmail } = useAuth();
  const [driveConnecting, setDriveConnecting] = useState(false);
  const [driveError, setDriveError]           = useState(null);

  const connectDrive = useGoogleLogin({
    flow:   'auth-code',
    scope:  'https://www.googleapis.com/auth/drive https://www.googleapis.com/auth/userinfo.email',
    prompt: 'consent',   // Always shows consent screen → guarantees refresh_token
    onSuccess: async (codeResponse) => {
      setDriveConnecting(true);
      setDriveError(null);
      try {
        const result = await authApi.googleLink(null, codeResponse.code);
        if (result?.driveConnectedEmail) {
          updateDriveEmail(result.driveConnectedEmail);
        }
      } catch (err) {
        setDriveError(err.message);
      } finally {
        setDriveConnecting(false);
      }
    },
    onError: (err) => {
      setDriveError('Google sign-in failed: ' + (err.error_description || err.error || 'unknown error'));
    },
  });

  return (
    <GoogleContext.Provider value={{ connectDrive, driveConnecting, driveError }}>
      {children}
    </GoogleContext.Provider>
  );
}

export function useGoogle() {
  return useContext(GoogleContext);
}
```

### E-2: Drive connect button (in Settings or Dashboard)

```jsx
import { useGoogle } from '../context/GoogleContext';
import { useAuth }   from '../context/AuthContext';

function DriveConnectButton() {
  const { user }                        = useAuth();
  const { connectDrive, driveConnecting, driveError } = useGoogle();

  const isConnected = !!user?.driveConnectedEmail;

  return (
    <div className="drive-connect-section">
      {isConnected ? (
        <p className="text-green-600 text-sm">
          Connected as <strong>{user.driveConnectedEmail}</strong>
        </p>
      ) : (
        <button
          onClick={connectDrive}
          disabled={driveConnecting}
          className="btn btn-primary"
        >
          {driveConnecting ? 'Connecting…' : 'Connect Google Drive'}
        </button>
      )}
      {driveError && <p className="text-red-500 text-sm mt-1">{driveError}</p>}
    </div>
  );
}
```

> **Email mismatch dialog:** If `result.driveConnectedEmail !== user.email`, show a
> confirmation dialog before saving: "You are connecting Drive as different-email@gmail.com
> but your DMS account is user@example.com. Continue?" — this is expected and OK, just
> needs confirmation.

### E-3: Sync banner (driveSyncPending)

When a category or link create/rename operation triggers a Drive sync that fails in the
background, show an amber banner at the top of the dashboard:

```jsx
{driveSyncPending && (
  <div className="bg-amber-50 border border-amber-300 text-amber-800 px-4 py-2 rounded mb-4 text-sm">
    Drive sync is pending. Some items may not be reflected in Google Drive yet.
    <button onClick={retrySync} className="ml-2 underline">Retry</button>
  </div>
)}
```

### E-4: WikiHub Setup button (Admin-only, in Settings)

```jsx
import { wikiHubApi } from '../services/api';

function WikiHubSetupButton() {
  const [loading, setLoading] = useState(false);
  const [result,  setResult]  = useState(null);
  const [error,   setError]   = useState(null);

  const handleSetup = async () => {
    setLoading(true); setError(null); setResult(null);
    try {
      const r = await wikiHubApi.setup();
      setResult(r);
    } catch (e) {
      setError(e.message);
    } finally {
      setLoading(false);
    }
  };

  return (
    <div>
      <button onClick={handleSetup} disabled={loading} className="btn btn-primary">
        {loading ? 'Setting up…' : 'Export to Google Drive (WikiHub Setup)'}
      </button>
      {result && <p className="text-green-600 text-sm mt-1">Setup complete! <a href={result.wikihubFolderUrl} target="_blank" rel="noreferrer">Open folder</a></p>}
      {error  && <p className="text-red-500 text-sm mt-1">{error}</p>}
    </div>
  );
}
```

### E-5: App.js — Wrap with GoogleProvider

```jsx
// In App.js
import { GoogleOAuthProvider } from '@react-oauth/google';
import { GoogleProvider }      from './context/GoogleContext';

function App() {
  return (
    <GoogleOAuthProvider clientId={process.env.REACT_APP_GOOGLE_CLIENT_ID}>
      <AuthProvider>
        <GoogleProvider>
          {/* ... rest of app ... */}
        </GoogleProvider>
      </AuthProvider>
    </GoogleOAuthProvider>
  );
}
```

---

## PART F — Verification Checklist

Work through these in order. Each item should pass before moving to the next.

### F-1: Google Cloud / Auth Platform

- [ ] Drive API enabled in APIs & Services → Enabled APIs
- [ ] OAuth Client created with type "Web application"
- [ ] `http://localhost:3000` in Authorized JavaScript Origins
- [ ] `https://fundibora.ke` in Authorized JavaScript Origins
- [ ] `http://localhost:3000` in Authorized Redirect URIs
- [ ] `https://fundibora.ke` in Authorized Redirect URIs
- [ ] `postmessage` in Authorized Redirect URIs
- [ ] Branding: App name set, Application home page = `https://fundibora.ke` (not localhost)
- [ ] Audience: External, test users added
- [ ] Data Access: `drive`, `userinfo.email`, `userinfo.profile`, `openid` scopes added
- [ ] `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET` in php-server/.env

### F-2: Apps Script

- [ ] Script created and saved at script.google.com
- [ ] `_init()` run — DMS_WEBHOOK_URL and DMS_SECRET set in Script Properties
- [ ] `checkProperties()` confirms correct values
- [ ] Web App deployed (Execute as: Me, Access: Anyone)
- [ ] `APPS_SCRIPT_URL` and `APPS_SCRIPT_SECRET` added to php-server/.env
- [ ] PHP ping test returns `{ "ok": true, "result": { "pong": true } }`

### F-3: Database

- [ ] Migrations (Part C) run on local database
- [ ] Migrations run on production database
- [ ] `SHOW COLUMNS FROM organizations` shows `drive_refresh_token_enc`, `wikihub_folder_id`, etc.
- [ ] `SHOW TABLES LIKE 'drive_webhook_events'` returns a row

### F-4: PHP Backend

- [ ] PHP server starts: `php -S localhost:8000 public/index.php` (from php-server/ dir)
- [ ] `GET http://localhost:8000/api/organizations/public` returns JSON (not connection refused)
- [ ] WikiHub routes respond (401 when no token, not 404)
- [ ] `DriveService::encryptToken` / `decryptToken` round-trip works (quick unit test)

### F-5: React Frontend

- [ ] "Continue with Google" button renders (no `[GSI_LOGGER]` origin error)
- [ ] Login with username/password works (no ERR_CONNECTION_REFUSED)
- [ ] Google login flow completes → lands on dashboard
- [ ] Drive connect button appears for admins
- [ ] Clicking connect opens Google popup, selects account, returns to app
- [ ] WikiHub Setup button visible for admins, runs setup, shows folder URL

### F-6: End-to-end Drive sync

- [ ] Setup creates `WikiHub — {OrgName}` folder at root of connected Google Drive
- [ ] Each DMS category has a subfolder in the WikiHub folder
- [ ] Each DMS link has a .txt file in the category subfolder
- [ ] Apps Script polling trigger is active (check with `setupPollingTrigger()` in editor)
- [ ] Creating a folder manually in Drive → appears as pending category in DMS within 5 minutes

---

## PART G — Resolved Design Decisions

| Decision | Resolution |
|----------|-----------|
| Sheets integration | Removed. Drive only. |
| Auth flow | OAuth auth-code flow with `prompt: 'consent'` to guarantee refresh token |
| Token storage | Refresh token AES-256-CBC encrypted in `organizations.drive_refresh_token_enc` |
| Encryption key | First 32 chars of `GOOGLE_CLIENT_SECRET`, first 16 as IV |
| Drive folder name | `WikiHub — {OrgName}` (em-dash, not hyphen) |
| Links in Drive | Uploaded as `.txt` files containing the URL |
| Drive shortcuts | Not used for links (shortcuts require Drive link, links are plain URLs) |
| Write-only policy | DMS only adds to Drive, never deletes or renames Drive files |
| Role → Drive permission | Admin = `writer`, regular user = `reader` |
| `postmessage` redirect URI | Required for `useGoogleLogin` popup flow; special Google value, not a real URL |
| Email mismatch | `drive_connected_email` stored separately; confirmation dialog when it differs from `users.email` |
| Drive→DMS sync | Apps Script time-based trigger every 5 min, Changes API, `new_category_candidate` / `new_link_candidate` event types |
| Apps Script auth | Shared secret in POST body — not a real auth system but sufficient for internal use |
| Re-sync safety | `findOrCreateFolder_` / `DriveService::findOrCreateFolder` prevent duplicate folders |
