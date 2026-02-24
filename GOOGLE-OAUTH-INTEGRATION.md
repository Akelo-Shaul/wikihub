# Google OAuth Integration — Export / Import Pipeline

**Project:** WP-FOSS Document Management System
**Date implemented:** 2026-02-20
**Scope:** Sign in / Sign up with Google · Account linking · Export to Google Sheets / Docs / Drive · Import from Google Sheets / Docs / Drive · Org-restricted permissions

---

## Table of Contents

1. [Overview](#1-overview)
2. [External Setup — Google Cloud Console](#2-external-setup--google-cloud-console)
3. [Database Changes](#3-database-changes)
4. [Backend — PHP Changes](#4-backend--php-changes)
5. [Frontend — React Changes](#5-frontend--react-changes)
6. [Google Sign In / Sign Up Flow](#6-google-sign-in--sign-up-flow)
7. [Account Linking Flow](#7-account-linking-flow)
8. [Export to Google — Detailed Flow](#8-export-to-google--detailed-flow)
9. [Org-Restricted Permissions](#9-org-restricted-permissions)
10. [Import from Google — Detailed Flow](#10-import-from-google--detailed-flow)
11. [Dashboard Toolbar — Quick Export / Import](#11-dashboard-toolbar--quick-export--import)
12. [Security Considerations](#12-security-considerations)
13. [Error States and Handling](#13-error-states-and-handling)
14. [Verification Checklist](#14-verification-checklist)

---

## 1. Overview

Three interconnected features were implemented on top of the existing DMS authentication and category system:

| Feature | What it does |
|---------|-------------|
| **Google Sign In / Sign Up** | Users can authenticate with Google instead of (or in addition to) username/password |
| **Account Linking** | Existing password users can connect their Google account; the link is stored in the database and used for silent auto-linking on subsequent logins |
| **Google Export / Import** | DMS category data can be pushed to Google Sheets, Docs, or Drive, and pulled back from those sources into the import pipeline |

All Google API calls for export/import are made **client-side** (browser) using an OAuth access token. The PHP backend is only involved in ID-token verification (for auth) and serving org member emails (for permissions). No Google client library is installed on the server.

---

## 2. External Setup — Google Cloud Console

These steps were performed manually in the Google Cloud Console before any code was written.

### 2.1 Create a Project

1. Go to [console.cloud.google.com](https://console.cloud.google.com)
2. Click **New Project**
3. Name it **WP-FOSS DMS** → Create

### 2.2 Enable APIs

Navigate to **APIs & Services → Library** and enable the following three APIs:

| API | Purpose |
|-----|---------|
| **Google Sheets API** | Create and read spreadsheets |
| **Google Drive API** | Upload files, set permissions, download by ID |
| **Google Docs API** | Create documents and read document body structure |

### 2.3 Create an OAuth 2.0 Client ID

1. **APIs & Services → Credentials → Create Credentials → OAuth 2.0 Client ID**
2. Application type: **Web application**
3. Add **Authorized JavaScript origins**:
   - `http://localhost:3000` (local development)
   - `https://fundibora.ke` (production domain)
4. Leave **Authorized redirect URIs** empty — the app uses the popup / implicit flow, not redirect-based OAuth
5. Click **Create** → copy the **Client ID** (format: `123456789-xxxx.apps.googleusercontent.com`)

### 2.4 OAuth Consent Screen

1. Go to **APIs & Services → OAuth consent screen** (may appear as **Audience** in the new UI)
2. Choose **External** as the user type
3. Fill in app name, support email, developer contact
4. **Scopes** — the following scopes are requested at runtime (no need to add them manually here for testing):
   - `openid`
   - `email`
   - `https://www.googleapis.com/auth/drive.file`
   - `https://www.googleapis.com/auth/spreadsheets`
   - `https://www.googleapis.com/auth/documents`
5. Save

### 2.5 Add Test Users (CRITICAL for development)

While the app is in **Testing** mode, Google restricts sign-in to explicitly listed email addresses.

**Location in new Google Cloud Console UI:**
- **APIs & Services → Audience** (sidebar item — not part of the "OAuth consent screen" form)
- Scroll to **Test users** section → **Add users**
- Add every Gmail address that will be used during development/testing (e.g. `yourname@gmail.com`)

Without this step, Google shows an **"Access blocked: This app's request is not valid"** error when the OAuth popup opens.

### 2.6 Add Client ID to Environment Files

Add to both `document-management/.env.local` and `document-management/.env.production`:

```
REACT_APP_GOOGLE_CLIENT_ID=YOUR_CLIENT_ID_HERE.apps.googleusercontent.com
```

---

## 3. Database Changes

Run once against the MySQL/MariaDB database (e.g. via HeidiSQL or phpMyAdmin):

```sql
ALTER TABLE users ADD COLUMN google_id VARCHAR(255) NULL DEFAULT NULL;
ALTER TABLE users ADD UNIQUE INDEX idx_google_id (google_id);
```

**What this does:**
- `google_id` stores Google's stable user subject identifier (`sub` claim from the ID token), e.g. `"108234567890123456789"`
- The `UNIQUE` index prevents two DMS accounts from linking to the same Google account
- `NULL` default means existing password-only users are unaffected until they link or sign up via Google

---

## 4. Backend — PHP Changes

### 4.1 `AuthController.php`

**File:** `php-server/src/Controllers/AuthController.php`

#### `googleSignin()` — `POST /api/auth/google/signin`

No authentication required. Accepts a Google ID token from the frontend.

**Flow:**
1. Receives `{ idToken: "..." }` in the request body
2. Makes a server-side HTTP call to `https://oauth2.googleapis.com/tokeninfo?id_token={token}` — Google's free public verification endpoint. No Google SDK or API key needed
3. Validates the response: checks that `sub` (subject) exists and `email_verified` is `"true"`
4. Extracts `google_id` (`sub`), `email`, and `name` from the payload
5. **Lookup order:**
   - First: look up by `google_id` — fastest path for returning users
   - Second: look up by `email` — handles the case where a user signed up with a password using the same email; automatically writes the `google_id` to their row (silent linking)
   - Third: user not found — returns `{ status: "new", email, suggestedUsername }` telling the frontend to redirect to signup pre-filled
6. If found and verified: returns a DMS JWT token + full user object (same shape as `signin()`)
7. If found but not verified by admin: returns HTTP 403

**Suggested username derivation** (for new users):
```php
$suggested = preg_replace('/[^a-zA-Z0-9_]/', '', strtolower(explode('@', $email)[0]));
$suggested = substr($suggested, 0, 20) ?: 'user';
```
Takes the part before `@`, strips non-alphanumeric characters, truncates to 20 chars.

#### `googleLink()` — `POST /api/auth/google/link`

Requires a valid DMS Bearer token. Links a Google account to an already-authenticated DMS user.

**Flow:**
1. Authenticates the DMS user via `AuthMiddleware::authenticate()`
2. Receives `{ idToken: "..." }` and verifies it with `tokeninfo`
3. Checks that the `google_id` is not already stored against a *different* DMS user (returns HTTP 409 if so)
4. Updates `users SET google_id = ? WHERE id = ?`
5. Returns `{ message: "Google account linked successfully" }`

#### `signup()` — updated to accept `googleIdToken`

The existing signup endpoint was extended to accept an optional `googleIdToken` field. When present:
1. The ID token is verified with `tokeninfo`
2. If valid, the `google_id` is extracted and included in the `INSERT` statement
3. This allows users who went through the Google → new → signup redirect to have their account immediately linked

The INSERT statement was changed from:
```sql
INSERT INTO users (username, email, password, organization_id, verified) VALUES (?, ?, ?, ?, 0)
```
to:
```sql
INSERT INTO users (username, email, password, organization_id, verified, google_id) VALUES (?, ?, ?, ?, 0, ?)
```

### 4.2 `AdminController.php`

**File:** `php-server/src/Controllers/AdminController.php`

#### `getOrgMemberEmails()` — `GET /api/users/org-emails`

Requires a valid DMS Bearer token (any verified user, not admin-only).

**Purpose:** Called during Google export to determine which org member emails should receive editor permissions on the created Google file.

**Flow:**
1. Authenticates the caller via `AuthMiddleware::authenticate()`
2. If the caller has no `organization_id`, returns `{ emails: [] }`
3. Queries all verified users in the same organization:
   ```sql
   SELECT email FROM users WHERE organization_id = ? AND verified = 1 ORDER BY username
   ```
4. Returns `{ emails: ["user1@example.com", "user2@example.com", ...] }`

### 4.3 `index.php` — New Routes

**File:** `php-server/public/index.php`

Three new route entries were added:

```
POST /api/auth/google/signin  → AuthController::googleSignin()
POST /api/auth/google/link    → AuthController::googleLink()
GET  /api/users/org-emails    → AdminController::getOrgMemberEmails()
```

---

## 5. Frontend — React Changes

### 5.1 Install Package

```bash
npm install @react-oauth/google
```

The `@react-oauth/google` package provides:
- `<GoogleOAuthProvider>` — context provider that loads the Google Identity Services script
- `<GoogleLogin>` — renders Google's own styled button and returns an ID token on success (used for sign in/sign up)
- `useGoogleLogin` hook — triggers a programmatic OAuth popup returning an access token (used for export/import)

### 5.2 `src/index.js` — Wrap App with Provider

```jsx
import { GoogleOAuthProvider } from "@react-oauth/google";

root.render(
  <React.StrictMode>
    <GoogleOAuthProvider clientId={process.env.REACT_APP_GOOGLE_CLIENT_ID}>
      <App />
    </GoogleOAuthProvider>
  </React.StrictMode>
);
```

The provider must wrap the entire app so that all `GoogleLogin` components and `useGoogleLogin` hooks have access to the Google client context.

### 5.3 `src/services/api.js` — New API Functions

Added to `authApi`:

```js
googleSignin(idToken) {
  return request("/api/auth/google/signin", {
    method: "POST",
    body: JSON.stringify({ idToken }),
  });
},
googleLink(idToken) {
  return request("/api/auth/google/link", {
    method: "POST",
    body: JSON.stringify({ idToken }),
  });
},
```

Updated `signup()` signature to accept `googleIdToken`:

```js
signup(username, email, password, organizationId, googleIdToken = null) {
  return request("/api/auth/signup", {
    method: "POST",
    body: JSON.stringify({ username, email, password, organizationId, googleIdToken }),
  });
},
```

Added to `adminApi`:

```js
getOrgMemberEmails() {
  return request("/api/users/org-emails");
},
```

---

## 6. Google Sign In / Sign Up Flow

### 6.1 Login Page (`LoginPage.js`)

The `<GoogleLogin>` component is rendered below the standard sign-in form with an "or" divider.

**On success** (`credential` is the Google ID token):

```
authApi.googleSignin(credential)
  → status: "ok"   → store DMS token, update auth context, navigate to Dashboard
  → status: "new"  → navigate("/signup", { state: { googleEmail, suggestedUsername, googleIdToken: credential } })
```

**On error:** Shows an inline error message.

### 6.2 Signup Page (`SignupPage.js`)

The signup page handles two scenarios:

**Scenario A — Direct Google signup** (user clicked Google button on signup page directly)
- `<GoogleLogin>` button is shown above the form
- On success: stores the ID token in local state as `googleIdToken`, pre-fills the email field

**Scenario B — Redirected from login** (Google login found no existing account)
- `location.state` contains `{ googleEmail, suggestedUsername, googleIdToken }`
- On mount, pre-fills `email` and `username` from state
- Password field is still shown (user can set one) but is not required if `isGoogleFlow` is true

**`isGoogleFlow` flag:**
```js
const isGoogleFlow = !!googleIdToken;
```
Used to show a "Signing up via Google" indicator and to make password optional.

**On submit:** Calls `authApi.signup(username, email, password, selectedOrgId, googleIdToken)` — the backend receives and stores the `google_id` atomically with the new user row.

---

## 7. Account Linking Flow

### Triggering points

Account linking occurs automatically in two places:

1. **Google login with email match** — `googleSignin()` on the backend detects an existing user with the same email and silently writes the `google_id` to their row before issuing the JWT.

2. **Google OAuth popup during export** — the `useGoogleLogin` hook in `ExportImportModal` requests `openid email` alongside the Drive/Sheets/Docs scopes. If the response contains an `id_token`:
   ```js
   if (res.id_token) {
     authApi.googleLink(res.id_token).catch(() => {});
   }
   ```
   This is fire-and-forget (`.catch(() => {})`) — export proceeds whether or not the link succeeds.

### Manual linking

A user can explicitly link their account at any point by calling `POST /api/auth/google/link` with a valid ID token. This is not yet exposed as a UI button (planned future feature) but the backend and API function are fully implemented.

---

## 8. Export to Google — Detailed Flow

**Component:** `document-management/src/components/ExportImportModal.js`
**Tab:** Export → "Export to Google" section

### 8.1 Google Authentication for Export

The export section uses `useGoogleLogin` (access token flow, not ID token flow). This is because the export needs to call Google's resource APIs (Drive, Sheets, Docs) directly from the browser, which requires an OAuth access token.

```js
const triggerGoogleLogin = useGoogleLogin({
  scope: "https://www.googleapis.com/auth/drive.file " +
         "https://www.googleapis.com/auth/spreadsheets " +
         "https://www.googleapis.com/auth/documents " +
         "openid email",
  onSuccess: async (res) => {
    setGoogleToken(res.access_token);
    // Fetch display email via userinfo endpoint
    const info = await fetch("https://www.googleapis.com/oauth2/v3/userinfo", {
      headers: { Authorization: `Bearer ${res.access_token}` }
    }).then(r => r.json());
    setGoogleEmail(info.email);
    // Best-effort account link (if id_token present in response)
    if (res.id_token) authApi.googleLink(res.id_token).catch(() => {});
  },
  onError: () => setGoogleError("Google sign-in failed. Please try again."),
});
```

**Scopes requested and why:**

| Scope | Reason |
|-------|--------|
| `drive.file` | Create and manage files this app creates (does not grant access to all Drive files) |
| `spreadsheets` | Create and write to Google Sheets |
| `documents` | Create and write to Google Docs |
| `openid email` | Allows extracting `id_token` for best-effort account linking |

### 8.2 `ensureExported()` Helper

The export section shows export buttons without requiring the user to click "Preview JSON" first. The `ensureExported()` helper fetches the export data on demand if not yet loaded:

```js
const ensureExported = async () => {
  if (exportJson) return exportJson;
  setExportLoading(true);
  const data = await categoryApi.exportCategories(initialSelectedIds || undefined);
  setExportJson(data);
  return data;
};
```

All three export handlers call `exportJson || await ensureExported()` at their start.

### 8.3 Export to Google Sheets

**Handler:** `handleGoogleSheets()`
**API calls:**

1. **Create spreadsheet** — `POST https://sheets.googleapis.com/v4/spreadsheets`
   Creates one sheet tab per category, named after the category (truncated to 100 chars to respect Sheets limits):
   ```json
   {
     "properties": { "title": "OrgName — Categories" },
     "sheets": [{ "properties": { "title": "Development Tools" } }, ...]
   }
   ```

2. **Fill data** — `POST .../values:batchUpdate`
   Writes `['Title', 'URL']` as the header row and one row per link for each category sheet:
   ```json
   {
     "valueInputOption": "RAW",
     "data": [{ "range": "'Development Tools'!A1", "values": [["Title","URL"],["GitHub","https://github.com"]] }]
   }
   ```

3. **Set org permissions** — see [Section 9](#9-org-restricted-permissions)

4. **Result:** Sets `googleResult` with `{ name, url: "https://docs.google.com/spreadsheets/d/{id}", downloadUrl: null, sharedWith }`

### 8.4 Export to Google Drive (JSON)

**Handler:** `handleGoogleDrive()`
**API calls:**

1. **Upload file** — `POST https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart`
   Uses multipart form data: metadata part (JSON) + file part (the DMS export JSON blob):
   ```
   --boundary
   Content-Type: application/json
   { "name": "dms-export-2026-02-20.json", "mimeType": "application/json" }
   --boundary
   Content-Type: application/json
   { ...DMS export data... }
   ```

2. **Set org permissions** — see [Section 9](#9-org-restricted-permissions)

3. **Result:** Sets `googleResult` with:
   ```js
   {
     name: "dms-export-2026-02-20.json",
     url: "https://drive.google.com/file/d/{id}/view",
     downloadUrl: "https://drive.google.com/uc?export=download&id={id}",
     sharedWith
   }
   ```
   The `downloadUrl` enables a "Download" button — clicking it downloads the JSON directly, no Google login needed for the downloader (the file permissions allow it).

### 8.5 Export to Google Docs

**Handler:** `handleGoogleDocs()`
**API calls:**

1. **Create document** — `POST https://docs.googleapis.com/v1/documents`
   ```json
   { "title": "OrgName — Categories" }
   ```

2. **Insert content** — `POST .../documents/{id}:batchUpdate`
   Builds a `requests` array using character index tracking (`idx`). For each category:
   - `insertText` at current index: category name + newline
   - `updateParagraphStyle` on that range: sets `namedStyleType: "HEADING_1"`
   - For each link: `insertText` with format `• Title  →  URL\n`

   The index tracking is forward-only (each insertion advances `idx` by the text length), which is required because the Docs API applies insertions sequentially from the same base document state.

3. **Set org permissions** — see [Section 9](#9-org-restricted-permissions)

4. **Result:** Sets `googleResult` with `{ name, url: "https://docs.google.com/document/d/{id}", downloadUrl: null, sharedWith }`

---

## 9. Org-Restricted Permissions

**Function:** `setOrgPermissions(token, fileId)`
**Replaces:** the previous `makeShareable()` which used `{ role: "reader", type: "anyone" }`

### Previous behaviour (removed)
```js
// Old — anyone on the internet with the link could view the file
{ role: "reader", type: "anyone" }
```

### New behaviour
```js
const setOrgPermissions = async (token, fileId) => {
  const { emails } = await adminApi.getOrgMemberEmails();  // DMS org members
  await Promise.allSettled(
    emails.map(email =>
      fetch(`https://www.googleapis.com/drive/v3/files/${fileId}/permissions`, {
        method: "POST",
        headers: { Authorization: `Bearer ${token}`, "Content-Type": "application/json" },
        body: JSON.stringify({
          role: "writer",
          type: "user",
          emailAddress: email,
          sendNotificationEmail: false,
        }),
      })
    )
  );
  return emails.length;
};
```

**Key details:**

| Property | Value | Reason |
|----------|-------|--------|
| `role` | `"writer"` | Members can edit the Sheet/Doc/Drive file — not just view |
| `type` | `"user"` | Per-user permission, not public |
| `sendNotificationEmail` | `false` | Prevents Google from emailing every org member on every export |
| `Promise.allSettled` | Used instead of `Promise.all` | A failure on one email does not abort all other permission grants |

**Result card text:**
- If members were shared with: *"Shared with 4 org members — editor access."*
- If org query fails or user has no org: *"Saved to your Google Drive. Share it manually if needed."*

**Who can access the exported file:**
- The exporter (Google account used for OAuth) — owner rights (full edit + delete)
- All verified org members — writer rights (edit, comment, no delete)
- Everyone else — no access (no public link)

---

## 10. Import from Google — Detailed Flow

**Component:** `document-management/src/components/ExportImportModal.js`
**Tab:** Import → "Import from Google" section

### 10.1 UI Pattern

Three buttons are shown directly: **From Sheets**, **From Docs**, **From Drive**. Clicking a button:
1. Toggles an inline URL input open below the buttons (clicking the same button again closes it)
2. If no Google token is available, triggers the OAuth popup first, then proceeds
3. User pastes the Google URL or bare file/doc/sheet ID
4. Presses Enter or clicks **Import**

The URL input supports:
- Enter key to submit
- Escape key to dismiss
- Auto-focus when opened
- Context-specific placeholder text

The **same `googleToken`** from the export section is reused — a single Google sign-in covers both export and import operations in a session.

### 10.2 Import from Google Sheets

**Handler:** `handleImportFromSheets(inputUrl)`

1. Extracts sheet ID from URL using regex `/\/spreadsheets\/d\/([a-zA-Z0-9-_]+)/` or treats input as bare ID
2. **Fetch metadata:** `GET https://sheets.googleapis.com/v4/spreadsheets/{id}?fields=sheets.properties.title` — gets list of tab names
3. **Fetch values per tab:** `GET .../spreadsheets/{id}/values/{tabName}` — gets all rows
4. **Row parsing:**
   - Skips header row if first cell is `"title"` (case-insensitive)
   - Maps each row to `{ title: row[0], url: row[1] }`
   - Filters to only rows where the URL starts with `"http"`
   - Tab names become category names
5. Converts to DMS import format: `{ categories: { "Tab Name": { links: [...] } } }`
6. Sets `importText` with the JSON string → the standard import pipeline (conflict check → review → import) takes over

### 10.3 Import from Google Drive

**Handler:** `handleImportFromDrive(inputUrl)`

1. Extracts file ID from URL using regex `/\/file\/d\/([a-zA-Z0-9-_]+)/` or treats input as bare ID
2. **Download file content:** `GET https://www.googleapis.com/drive/v3/files/{id}?alt=media` with Bearer token
3. Validates the response is parseable JSON (`JSON.parse(text)`)
4. Sets `importText` — passes directly to the existing import pipeline
5. Works only with files previously exported in DMS JSON format (or any JSON matching `{ categories: {...} }`)

### 10.4 Import from Google Docs

**Handler:** `handleImportFromDocs(inputUrl)`

1. Extracts doc ID from URL using regex `/\/document\/d\/([a-zA-Z0-9-_]+)/` or treats input as bare ID
2. **Fetch document structure:** `GET https://docs.googleapis.com/v1/documents/{id}` — returns the full document body as a structured JSON object
3. **Parse body elements:**
   - Iterates `doc.body.content` array
   - If a paragraph has `namedStyleType` starting with `"HEADING"` → creates a new category with that text as the name
   - If a paragraph is normal text and a category is active → attempts two parse patterns:
     - Arrow pattern: `• Title  →  https://url` (matches DMS export format)
     - Bare URL: any `https://...` found in the text line
4. Filters out categories with zero valid links
5. Converts to `{ categories: {...} }` and sets `importText`

---

## 11. Dashboard Toolbar — Quick Export / Import

**Component:** `document-management/src/pages/Dashboard.js`

A dropdown button was added to the main dashboard toolbar between the search bar and the "Add Category" button:

```
[ Export / Import ▾ ]
   ─── Export ───────────────
   ↓  Dashboard categories
   ⊟  Archived only
   ─── Import ───────────────
   ↑  Import JSON
```

**State added:**
```js
const [exportImportMenuOpen, setExportImportMenuOpen] = useState(false);
const [exportInitialTab, setExportInitialTab] = useState("export");
const exportImportMenuRef = useRef(null);
```

**Behaviour of each menu item:**

| Item | Action |
|------|--------|
| **Dashboard categories** | Opens modal on Export tab with no category filter (all dashboard categories) |
| **Archived only** | Fetches archived category IDs from `categories` state (those with `archived: true`), passes them as `initialSelectedIds` to the modal |
| **Import JSON** | Opens modal directly on the Import tab |

The `ExportImportModal` accepts an `initialTab` prop (`"export"` or `"import"`) which the `useEffect` on `isOpen` uses to set the active tab on each open, ensuring the modal always opens to the intended tab regardless of previous state.

The dropdown closes automatically when the user clicks anywhere outside it, using a `mousedown` event listener attached to `document` and referencing the dropdown's `ref`.

---

## 12. Security Considerations

| Concern | How it is handled |
|---------|------------------|
| **ID token verification** | Server-side via Google's `tokeninfo` endpoint — never trusted client-side |
| **JWT issued to users** | Standard DMS JWT with 24-hour expiry, signed with `JWT_SECRET` |
| **Google account collision** | `UNIQUE` index on `google_id` + explicit check in `googleLink()` with HTTP 409 response |
| **Drive file access** | Uses `drive.file` scope — the app can only access files it created, not the user's entire Drive |
| **Org-restricted sharing** | Files are shared per-user (not `type: "anyone"`) — only verified org members get access |
| **Email spam prevention** | `sendNotificationEmail: false` on all permission grants |
| **Token not stored server-side** | Google access token lives only in React state (`useState`) — cleared on modal close and page reload |
| **Unverified accounts blocked** | `googleSignin()` returns HTTP 403 if `verified = 0`, same as password login |

---

## 13. Error States and Handling

### Google OAuth popup errors
- Shown inline as `<p className="text-red-500 text-xs">` below the Connect button
- Common cause: email not added as test user on OAuth consent screen

### Export errors
- Network failure calling Google APIs → `setGoogleError(err.message)`
- Spreadsheet/doc creation failure → error message from Google's error response
- Displayed below the export buttons

### Import errors
- Invalid URL / can't extract ID → `setGoogleImportError("Could not extract ID...")`
- File not shared with user's Google account → Drive API returns 403/404 → shown as error
- Sheets with no valid URL rows → "No valid link data found in the spreadsheet"
- Docs with no recognisable link structure → "No valid categories found in the document"
- After loading, if JSON is malformed → standard import validation catches it: "Invalid JSON. Please check the content and try again."
- Missing `categories` key → `'JSON must have a "categories" object.'`

### Permission grant failures
- `Promise.allSettled` is used — individual email failures do not abort the export
- If `getOrgMemberEmails()` fails entirely, the file is saved without additional sharing (owner access only)

---

## 14. Verification Checklist

- [ ] "Continue with Google" on Login page → Google popup → lands on Dashboard
- [ ] "Continue with Google" on Signup page → email and username pre-filled → org selection still required
- [ ] Existing password user with matching email clicks Google login → auto-linked, logs in normally
- [ ] New Google user → redirected to Signup → account created → `google_id` stored in DB
- [ ] Export → Sheets → spreadsheet appears in Google Drive with correct tabs and data
- [ ] Export → Docs → document appears with HEADING_1 categories and bullet links
- [ ] Export → Drive → JSON file downloadable, appears in Drive
- [ ] After export → result card shows "Shared with N org members — editor access"
- [ ] Org member opens shared Sheets/Docs link → can edit
- [ ] Admin edits Sheets → pastes URL in Import → From Sheets → data loads into import pipeline
- [ ] Import from Drive → JSON file fetched → passes through conflict check
- [ ] Import from Docs → headings become categories, bullet lines become links
- [ ] Dashboard toolbar "Export / Import" button → all three menu items open the correct tab
- [ ] "Archived only" export includes only archived categories
- [ ] Google token is reused for import after export (no second popup)
