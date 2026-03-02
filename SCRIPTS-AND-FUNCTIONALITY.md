# Scripts and Functionality Reference

**Project:** WP-FOSS Document Management System
**Stack:** React 18 (frontend) · PHP 8 (backend API) · MySQL/MariaDB (database)

This document covers every script file in the project — what it is, what it does, and how it fits into the overall platform.

---

## Table of Contents

### React Frontend (`document-management/src/`)
1. [index.js — App Entry Point](#1-indexjs--app-entry-point)
2. [App.js — Router and Providers](#2-appjs--router-and-providers)
3. [services/api.js — API Layer](#3-servicesapijs--api-layer)
4. [context/AuthContext.js — Authentication State](#4-contextauthcontextjs--authentication-state)
5. [context/CategoryContext.js — Category State](#5-contextcategorycontextjs--category-state)
6. [pages/LoginPage.js — Login](#6-pagesloginpagejs--login)
7. [pages/SignupPage.js — Signup](#7-pagessignuppagejs--signup)
8. [pages/Dashboard.js — Main Dashboard](#8-pagesdashboardjs--main-dashboard)
9. [pages/UserManagement.js — Admin User Panel](#9-pagesusermanagementjs--admin-user-panel)
10. [pages/ForgotPasswordPage.js — Password Reset Request](#10-pagesforgotpasswordpagejs--password-reset-request)
11. [pages/ResetPasswordPage.js — Password Reset Form](#11-pagesresetpasswordpagejs--password-reset-form)
12. [components/Modal.js — Base Modal](#12-componentsmodaljs--base-modal)
13. [components/CategoryCard.js — Category Card](#13-componentscategorycardjs--category-card)
14. [components/CategoryCardOverlay.js — Drag Overlay](#14-componentscategorycardoverlayjs--drag-overlay)
15. [components/LinkItem.js — Link Row](#15-componentslinkitemjs--link-row)
16. [components/ArchiveModal.js — Archive/Restore Modal](#16-componentsarchivemodaljs--archiverestore-modal)
17. [components/ExportImportModal.js — Export/Import Modal](#17-componentsexportimportmodaljs--exportimport-modal)
18. [components/ProtectedRoute.js — Auth Guard](#18-componentsprotectedroutejs--auth-guard)
19. [components/PublicRoute.js — Public Guard](#19-componentspublicroutejs--public-guard)
20. [data/store.js — Local Data Store](#20-datastorejs--local-data-store)
32. [context/ToastContext.js — Toast Notifications](#32-contexttoastcontextjs--toast-notifications)
33. [context/WikiHubContext.js — WikiHub Drive State](#33-contextwikihubcontextjs--wikihub-drive-state)
34. [context/GoogleContext.js — Google Drive Connection](#34-contextgooglecontextjs--google-drive-connection)
35. [pages/SettingsPage.js — Account Settings](#35-pagessettingspagejs--account-settings)
36. [pages/VerifyOrganizationsPage.js — Org Verification](#36-pagesverifyorganizationspagejs--org-verification)
37. [components/InfoTooltip.js — Info Tooltip](#37-componentsinfotooltipjs--info-tooltip)
38. [components/FeedbackModal.js — Feedback Modal](#38-componentsfeedbackmodaljs--feedback-modal)

### PHP Backend (`php-server/`)
21. [public/index.php — Router / Entry Point](#21-publicindexphp--router--entry-point)
22. [src/Database.php — Database Connection](#22-srcdatabasephp--database-connection)
23. [src/helpers.php — Global Helpers](#23-srchelpersphp--global-helpers)
24. [src/Middleware/AuthMiddleware.php — JWT Guard](#24-srcmiddlewareauthmiddlewarephp--jwt-guard)
25. [src/Controllers/AuthController.php — Authentication](#25-srccontrollersauthcontrollerphp--authentication)
26. [src/Controllers/AdminController.php — Admin Operations](#26-srccontrollersadmincontrollerphp--admin-operations)
27. [src/Controllers/CategoryController.php — Categories](#27-srccontrollerscategorycontrollerphp--categories)
28. [src/Controllers/LinkController.php — Links](#28-srccontrollerslinkcontrollerphp--links)
29. [src/Controllers/OrganizationController.php — Organizations](#29-srccontrollersorganizationcontrollerphp--organizations)
30. [src/Controllers/PasswordResetController.php — Password Reset](#30-srccontrollerspasswordresetcontrollerphp--password-reset)
31. [src/Services/EmailService.php — Email Sending](#31-srcservicesemailservicephp--email-sending)
39. [src/Controllers/UserController.php — User Self-Service](#39-srccontrollersusercontrollerphp--user-self-service)
40. [src/Controllers/WikiHubController.php — WikiHub Drive Operations](#40-srccontrollerswikihubcontrollerphp--wikihub-drive-operations)
41. [src/Controllers/WebhookController.php — Drive Webhooks](#41-srccontrollerswebhookcontrollerphp--drive-webhooks)
42. [src/Controllers/FeedbackController.php — Feedback](#42-srccontrollersfeedbackcontrollerphp--feedback)
43. [src/Services/DriveService.php — Google Drive API](#43-srcservicesdriveservicephp--google-drive-api)

---

## React Frontend

---

### 1. `index.js` — App Entry Point

**Path:** `document-management/src/index.js`

The root render file. It mounts the React application into the `#root` DOM element.

**Responsibilities:**
- Creates the React root via `ReactDOM.createRoot`
- Wraps the entire app in `<GoogleOAuthProvider>` — passes `REACT_APP_GOOGLE_CLIENT_ID` from env so all components can use Google sign-in/OAuth hooks
- Renders `<App />` inside `React.StrictMode`

**Why `GoogleOAuthProvider` must be here:** The provider loads the Google Identity Services JavaScript library once at the top level. Any component lower in the tree that uses `GoogleLogin` or `useGoogleLogin` needs this provider to exist above it.

---

### 2. `App.js` — Router and Providers

**Path:** `document-management/src/App.js`

Defines the application's routing structure and wraps the tree with context providers.

**Provider order (outside → inside):**
```
AuthProvider → ToastProvider → CategoryProvider → WikiHubProvider → GoogleProvider → BrowserRouter → Routes
```

`AuthProvider` is outermost because all other providers depend on auth state. `ToastProvider` wraps `CategoryProvider` so CRUD failures can show toasts. `WikiHubProvider` and `GoogleProvider` extend Drive-connection functionality. `BrowserRouter` must wrap `Routes`.

**Routes defined:**

| Path | Component | Guard |
|------|-----------|-------|
| `/` | `LoginPage` | `PublicRoute` — redirects to `/dashboard` if already logged in |
| `/signup` | `SignupPage` | `PublicRoute` |
| `/forgot-password` | `ForgotPasswordPage` | `PublicRoute` |
| `/reset-password` | `ResetPasswordPage` | `PublicRoute` |
| `/dashboard` | `Dashboard` | `ProtectedRoute` — redirects to `/` if not logged in |
| `/settings` | `SettingsPage` | `ProtectedRoute` |
| `/admin/users` | `UserManagement` | `ProtectedRoute` |
| `/admin/verify-orgs` | `VerifyOrganizationsPage` | `ProtectedRoute` |
| `*` (catch-all) | — | Redirects to `/` |

---

### 3. `services/api.js` — API Layer

**Path:** `document-management/src/services/api.js`

Centralises all HTTP calls to the PHP backend. All components import from this file instead of calling `fetch` directly.

**Core `request()` function:**
- Attaches `Authorization: Bearer {token}` header automatically if `dms_token` exists in localStorage
- On network error: if the user has a token and the request is not an auth endpoint, clears the session and forces redirect to `/` (handles expired backend sessions)
- On HTTP 401/403: clears session and redirects to `/`
- Returns parsed JSON or `null` for empty responses

**Exported API objects:**

#### `authApi`
| Method | Endpoint | Purpose |
|--------|----------|---------|
| `signup()` | `POST /api/auth/signup` | Register new user + new org (accepts optional `googleIdToken`/`googleAccessToken`) |
| `signin()` | `POST /api/auth/signin` | Login with username/password |
| `signout()` | `POST /api/auth/signout` | Blacklist JWT server-side and clear local session |
| `forgotPassword()` | `POST /api/auth/forgot-password` | Send password reset email |
| `resetPassword()` | `POST /api/auth/reset-password` | Apply new password with reset token |
| `googleSignin()` | `POST /api/auth/google/signin` | Sign in via Google access token; returns DMS JWT or `status:"new"` for unregistered accounts |
| `googleLink()` | `POST /api/auth/google/link` | Link Google account (via auth-code exchange) to existing DMS user; stores encrypted refresh token |
| `googleUnlink()` | `DELETE /api/auth/google/link` | Unlink Google account and clear Drive credentials |
| `connectDrive()` | `POST /api/auth/google/connect-drive` | Exchange auth-code for refresh token; handles email mismatch with `confirm` flag |
| `disconnectDrive()` | `POST /api/auth/google/disconnect-drive` | Clear Drive credentials only (preserves `google_id`) |
| `getDriveStatus()` | `GET /api/auth/google/drive-status` | Return `{ connected, email }` for current Drive connection |

#### `userApi`
| Method | Endpoint | Purpose |
|--------|----------|---------|
| `getProfile()` | `GET /api/users/me` | Return current user's full profile |
| `changePassword()` | `PUT /api/users/me/password` | Update own password (requires current password) |
| `changeEmail()` | `PUT /api/users/me/email` | Update own email (uniqueness checked) |

#### `wikiHubApi`
| Method | Endpoint | Purpose |
|--------|----------|---------|
| `setup()` | `POST /api/wikihub/setup` | Bulk sync DMS → Drive: creates root folder, category subfolders, link shortcuts/text files, sets permissions |
| `syncCategory()` | `POST /api/wikihub/sync/category/{id}` | Create Drive subfolder for one category (called after add) |
| `syncLink()` | `POST /api/wikihub/sync/link/{id}` | Create Drive shortcut or text file for one link (called after add) |
| `importFromDrive()` | `POST /api/wikihub/import` | Bulk import from Drive folder by folder ID |
| `readForImport()` | `POST /api/wikihub/read-for-import` | Read Drive folder by URL; return DMS-compatible JSON for the import pipeline |
| `getDiscrepancies()` | `GET /api/wikihub/discrepancies` | Compare DMS vs Drive folder contents |
| `pingAppsScript()` | `POST /api/wikihub/apps-script/ping` | Verify AppScript Web App URL is reachable; saves URL + secret if successful |

#### `categoryApi`
| Method | Endpoint | Purpose |
|--------|----------|---------|
| `getDashboard()` | `GET /api/categories/dashboard` | Fetch user's ordered dashboard categories with links |
| `createCategory()` | `POST /api/categories` | Create a new category (accepts optional `description`) |
| `reorderDashboard()` | `PUT /api/categories/dashboard` | Save drag-and-drop order |
| `renameCategory()` | `PUT /api/categories/{id}` | Rename a category (accepts optional `description`) |
| `removeFromDashboard()` | `DELETE /api/categories/{id}/remove` | Remove from user's dashboard (does not delete) |
| `deleteCategory()` | `DELETE /api/categories/{id}` | Permanently delete category and all its links |
| `getAvailable()` | `GET /api/categories/available` | Fetch org categories not yet on user's dashboard |
| `addToDashboard()` | `POST /api/categories/{id}/add` | Add an available category to dashboard |
| `exportCategories()` | `GET /api/categories/export?ids=...` | Export categories to JSON (all or by ID list) |
| `importCategories()` | `POST /api/categories/import` | Perform the actual import after conflict resolution |
| `checkImportConflicts()` | `POST /api/categories/import/check` | Pre-flight check for name conflicts before import |
| `undoImport()` | `POST /api/categories/import/undo` | Undo the last import batch |
| `bulkCategoryAction()` | `POST /api/categories/bulk` | Batch operations: archive, restore, delete |

#### `linkApi`
| Method | Endpoint | Purpose |
|--------|----------|---------|
| `createLink()` | `POST /api/links/category/{id}` | Add a link to a category (accepts optional `description`) |
| `updateLink()` | `PUT /api/links/{id}` | Edit a link's title, URL, and optional description |
| `deleteLink()` | `DELETE /api/links/{id}` | Remove a link |
| `reorderLinks()` | `PUT /api/links/category/{id}/order` | Save drag-and-drop link order |
| `archiveLink()` | `POST /api/links/{id}/archive` | Archive a link |
| `restoreLink()` | `POST /api/links/{id}/restore` | Restore an archived link |
| `getArchivedLinks()` | `GET /api/links/archived` | Get all archived links for the org |

#### `organizationApi`
| Method | Endpoint | Purpose |
|--------|----------|---------|
| `create()` | `POST /api/organizations` | Create a new org (pending verification) |
| `updateName()` | `PATCH /api/organizations/{id}/name` | Rename the organisation (admin only) |

#### `adminApi`
| Method | Endpoint | Purpose |
|--------|----------|---------|
| `getOrgMemberEmails()` | `GET /api/users/org-emails` | Get emails of all verified org members |
| `getOrgMembers()` | `GET /api/users/org-members` | Get members with `isAdmin` flag (for Drive permissions) |
| `getOrgDriveFolder()` | `GET /api/organizations/{id}/drive-folder` | Get org Drive folder IDs and AppScript URL |
| `saveOrgDriveFolder()` | `PUT /api/organizations/{id}/drive-folder` | Update org Drive folder info (admin only) |
| `getUsers()` | `GET /api/admin/users` | List all users (admin only) |
| `addUser()` | `POST /api/admin/users` | Create user; sends 48h invite email (no plaintext password) |
| `verifyUser()` | `PUT /api/admin/users/{id}/verify` | Approve a pending user |
| `updateRole()` | `PUT /api/admin/users/{id}/role` | Change user role (admin/user) |
| `deleteUser()` | `DELETE /api/admin/users/{id}` | Remove a user |
| `resetUserPassword()` | `POST /api/admin/users/{id}/reset-password` | Send 24h password reset email (no plaintext password) |
| `getOrganizationsWithUsers()` | `GET /api/admin/organizations-with-users` | Super admin: all orgs with user lists |
| `getPendingOrganizations()` | `GET /api/admin/pending-organizations` | Super admin: unverified orgs |
| `verifyOrganization()` | `POST /api/admin/verify-organization/{id}` | Super admin: approve an org |
| `promoteToSuperAdmin()` | `POST /api/admin/promote-superadmin/{id}` | Super admin: promote a user |

#### `feedbackApi`
| Method | Endpoint | Purpose |
|--------|----------|---------|
| `submit()` | `POST /api/feedback` | Submit user feedback (category + message) |
| `list()` | `GET /api/feedback` | List feedback (admin only) |

---

### 4. `context/AuthContext.js` — Authentication State

**Path:** `document-management/src/context/AuthContext.js`

Provides authentication state and actions to the entire app via React Context.

**State managed:**
- `user` — the logged-in user object (`{ id, username, email, roles, organizationId, organizationName }`) or `null`
- `loading` — `true` while restoring session from localStorage on mount
- `authError` — last authentication error message

**Computed values exposed:**
- `isAuthenticated` — `user !== null`
- `isAdmin` — `user.roles.includes("ROLE_ADMIN")`

**Session persistence:**
On mount, reads `dms_token` and `dms_user` from `localStorage`. If both exist and `dms_user` is valid JSON, restores the session without making a network call. This allows page refreshes without requiring re-login.

**User object shape:**
```js
{ id, username, email, roles, organizationId, organizationName, orgVerified, driveConnectedEmail }
```

**Actions exposed:**
- `login(username, password)` — calls `authApi.signin()`, stores token + user in localStorage, sets `user` state
- `loginWithGoogle(accessToken)` — calls `authApi.googleSignin()`, handles `status: "ok"` (store session) and `status: "new"` (return payload for signup redirect)
- `logout()` — calls `authApi.signout()` (server-side JWT blacklist), clears localStorage, nulls `user` state
- `updateOrganizationName(name)` — updates cached `organizationName` in state and localStorage
- `updateDriveEmail(email)` — updates cached `driveConnectedEmail` in state and localStorage (called after Drive connect/disconnect)
- `updateEmail(email)` — updates cached `email` in state and localStorage (called after `userApi.changeEmail()`)

---

### 5. `context/CategoryContext.js` — Category State

**Path:** `document-management/src/context/CategoryContext.js`

Manages all category and link data for the dashboard. All mutations are optimistic — the UI updates immediately before the server confirms.

**State managed:**
- `categories` — array of the user's dashboard categories, each with a `links` array
- `availableCategories` — org categories not yet on the user's dashboard
- `catLoading` / `catError` — fetch status

**Temp ID system:**
New categories and links are given negative integer IDs (`-1`, `-2`, ...) immediately on creation. The component renders them instantly. When the server responds with a real ID, the temp ID is replaced. This gives instant feedback without waiting for the network.

**Actions exposed:**

| Action | Optimistic update | Server call |
|--------|------------------|-------------|
| `addCategory(title)` | Inserts with temp ID | `categoryApi.createCategory()` → replaces temp ID |
| `reorderCategories(ids)` | Reorders in state | `categoryApi.reorderDashboard()` → reverts on failure |
| `reorderLinks(categoryId, ids)` | Reorders links in state | `linkApi.reorderLinks()` → reverts on failure |
| `addLink(categoryId, title, url)` | Inserts with temp ID | `linkApi.createLink()` → replaces temp ID |
| `updateLink(...)` | Updates in state | `linkApi.updateLink()` → reverts on failure |
| `deleteLink(...)` | Removes from state | `linkApi.deleteLink()` → reverts on failure |
| `renameCategory(...)` | Updates name in state | `categoryApi.renameCategory()` → reverts on failure |
| `removeFromDashboard(...)` | Removes from state | `categoryApi.removeFromDashboard()` |
| `deleteCategory(...)` | Removes from state | `categoryApi.deleteCategory()` |
| `bulkRemoveFromDashboard(ids)` | Removes all matching | `categoryApi.bulkCategoryAction("remove", ids)` |
| `bulkDeletePermanently(ids)` | Removes all matching | `categoryApi.bulkCategoryAction("delete", ids)` |
| `importCategories(data, resolutions)` | — | `categoryApi.importCategories()` → triggers `fetchDashboard()` |
| `fetchDashboard()` | — | `categoryApi.getDashboard()` → replaces entire categories array |
| `fetchAvailable()` | — | `categoryApi.getAvailable()` |
| `resetData()` | Clears all state | — |

**Auto-fetch:** Watches `isAuthenticated` — fetches dashboard automatically when the user logs in, and clears data on logout.

---

### 6. `pages/LoginPage.js` — Login

**Path:** `document-management/src/pages/LoginPage.js`

The entry screen. Two authentication paths:

1. **Username/password form** — calls `AuthContext.login()`; on success navigates to `/dashboard`
2. **Google sign-in button** (`<GoogleLogin>` component from `@react-oauth/google`) — calls `AuthContext.loginWithGoogle(credential)`:
   - `status: "ok"` → navigates to `/dashboard`
   - `status: "new"` → navigates to `/signup` with `{ googleEmail, suggestedUsername, googleIdToken }` in router state

Links to `/forgot-password` and `/signup`.

---

### 7. `pages/SignupPage.js` — Signup

**Path:** `document-management/src/pages/SignupPage.js`

Handles two scenarios:

**Scenario A — Standard signup:**
- Username, email, password fields
- Organisation selection dropdown (fetched from `organizationApi.listPublic()`)
- Optional `<GoogleLogin>` button to associate the new account with Google immediately

**Scenario B — Google-redirected signup:**
When `location.state` contains `{ googleEmail, suggestedUsername, googleIdToken }` (set by LoginPage when a Google account has no matching DMS user):
- Email and username fields are pre-filled from state
- `isGoogleFlow` flag is set to `true`, showing a "Signing up via Google" indicator
- The `googleIdToken` is included in the `authApi.signup()` call so the backend stores `google_id` atomically with the new user row

**On submit:** Calls `authApi.signup()` → on success navigates to `/` (login page). Account requires admin verification before login is possible.

---

### 8. `pages/Dashboard.js` — Main Dashboard

**Path:** `document-management/src/pages/Dashboard.js`

The primary screen of the application. Renders the user's category cards with drag-and-drop ordering.

**Major features:**

#### Toolbar
- **Search** — filters displayed categories by name and link title/URL in real time (client-side)
- **Export / Import dropdown** — quick access to export dashboard categories, export archived categories, or open the import tab
- **Add Category** — inline form to create a new category
- **Archive** button — opens `ArchiveModal` showing archived/available categories
- **Refresh** — calls `fetchDashboard()`
- **Organisation name** (admin only) — inline edit with save/cancel
- **Admin shield icon** — navigates to `/admin/users`
- **Logout**

#### Select-All Checkbox
When categories are selected (long-press or checkbox click), a toolbar appears with bulk actions: **Remove from Dashboard** and **Delete Permanently**.

#### Drag and Drop
Built on `@dnd-kit/core`. `DndContext` wraps all category cards with `SortableContext`. On drag end, `arrayMove` reorders the local array and `reorderCategories()` persists the order to the server. A `DragOverlay` (`CategoryCardOverlay`) renders a floating ghost of the dragged card.

#### Category Cards
Each `CategoryCard` renders a category's title, its links, and inline controls for renaming, adding links, and removing/deleting.

#### Export/Import Modal
`ExportImportModal` is mounted always but `isOpen` controls visibility. The toolbar dropdown sets `exportInitialTab` to `"export"` or `"import"` and provides `exportInitialIds` for filtered exports before opening the modal.

---

### 9. `pages/UserManagement.js` — Admin User Panel

**Path:** `document-management/src/pages/UserManagement.js`

Accessible only to admins (`/admin/users`). Manages all users in the system.

**Features:**
- Lists all users from `adminApi.getUsers()`
- **Verify** pending users (newly registered users require admin approval before login)
- **Change role** — toggle between `ROLE_USER` and `ROLE_ADMIN`
- **Reset password** — sends 24h email to the user with a reset link; no plaintext password shown to admin
- **Delete user**
- **Add user** — admin creates a user directly; sends 48h invite email with a setup link; if email fails, a copy-button fallback shows the setup URL in a modal

---

### 10. `pages/ForgotPasswordPage.js` — Password Reset Request

**Path:** `document-management/src/pages/ForgotPasswordPage.js`

Single email input form. Calls `authApi.forgotPassword(email)`. The backend generates a reset token, stores it with an expiry, and sends an email via `EmailService`. The UI shows a success message regardless of whether the email exists (prevents user enumeration).

---

### 11. `pages/ResetPasswordPage.js` — Password Reset Form

**Path:** `document-management/src/pages/ResetPasswordPage.js`

Reads the `?token=...` query parameter from the URL (injected by the reset email link). Presents a new password + confirm password form. Calls `authApi.resetPassword(token, newPassword)`. On success navigates to login.

---

### 12. `components/Modal.js` — Base Modal

**Path:** `document-management/src/components/Modal.js`

A reusable modal shell used by `ArchiveModal` and `ExportImportModal`. Renders a dark overlay and a centred white card. Handles:
- Keyboard `Escape` to close
- Click-outside-to-close (via overlay click)
- Focus trap (accessibility)
- `isOpen` / `onClose` props

---

### 13. `components/CategoryCard.js` — Category Card

**Path:** `document-management/src/components/CategoryCard.js`

Renders a single category in the dashboard grid. Uses `@dnd-kit/sortable` (`useSortable` hook) to participate in drag-and-drop.

**Features:**
- Category title with inline rename (click pencil icon → edit input → Enter/Escape)
- Link list (`LinkItem` per link) with drag-and-drop reordering within the card
- "Add link" inline form (title + URL)
- Selection checkbox (for bulk operations)
- Expand/collapse toggle
- Remove from dashboard / delete category buttons
- Drag handle on the card header

---

### 14. `components/CategoryCardOverlay.js` — Drag Overlay

**Path:** `document-management/src/components/CategoryCardOverlay.js`

A simplified read-only version of `CategoryCard` used as the floating ghost during drag-and-drop. Rendered by `DragOverlay` in `Dashboard.js`. Matches the visual style of `CategoryCard` but without interactive elements.

---

### 15. `components/LinkItem.js` — Link Row

**Path:** `document-management/src/components/LinkItem.js`

Renders a single link inside a category card. Uses `useSortable` for drag-and-drop reordering within a category.

**Features:**
- Clickable link that opens the URL in a new tab
- Inline edit mode (pencil icon → title and URL inputs → save/cancel)
- Delete button
- Drag handle

---

### 16. `components/ArchiveModal.js` — Archive/Restore Modal

**Path:** `document-management/src/components/ArchiveModal.js`

Modal for managing archived and available categories.

**Two tabs:**
- **Available** — org categories not on the user's dashboard; "Add to Dashboard" button per entry
- **Archived** — categories removed from dashboard; "Restore" (re-add) and "Delete Permanently" per entry; also accepts bulk selection + bulk delete

---

### 17. `components/ExportImportModal.js` — Export/Import Modal

**Path:** `document-management/src/components/ExportImportModal.js`

The most complex component. Two tabs: **Export** and **Import**.

**Props:**
- `isOpen` / `onClose`
- `initialSelectedIds` — pre-selects specific categories for export
- `initialTab` — `"export"` or `"import"` — which tab opens first

#### Export Tab

**JSON export:**
- "Preview JSON" button fetches `categoryApi.exportCategories()` and displays formatted JSON
- "Copy JSON" copies to clipboard
- "Download JSON" saves as `.json` file

**Google export** (requires Google OAuth access token):
- "Connect Google" button triggers `useGoogleLogin` popup; requesting Drive, Sheets, Docs, openid, email scopes
- Once connected, shows the connected email address
- Three export buttons: **Sheets**, **Docs**, **Drive (JSON)**
- Each runs entirely client-side — creates the file via Google APIs, then calls `setOrgPermissions()` to share it with all verified org members as editors
- Result card shows file name, Open/Download buttons, copy link, and share status

#### Import Tab

**Import from Google:**
- Three buttons: **From Sheets**, **From Docs**, **From Drive**
- Clicking a button opens an inline URL input; user pastes the Google URL
- Sheets: reads tab names as categories, rows as links
- Docs: parses HEADING_1 paragraphs as categories, bullet lines as links
- Drive: downloads the raw JSON file using the Drive files API
- On success, the fetched data is placed into the import text area and the standard pipeline continues

**Standard import pipeline:**
1. **Input** — paste JSON, upload a `.json` file, or use Google import to populate the textarea
2. **Conflict check** — `categoryApi.checkImportConflicts()` compares incoming category names against existing ones
3. **Review** — if conflicts exist, user chooses per category: Skip, Overwrite, or Rename (with custom name input)
4. **Import** — `categoryApi.importCategories()` sends data + resolution map; on success shows a summary (added/updated/skipped counts) and refreshes the dashboard

---

### 18. `components/ProtectedRoute.js` — Auth Guard

**Path:** `document-management/src/components/ProtectedRoute.js`

Wraps routes that require authentication. Reads `isAuthenticated` and `loading` from `AuthContext`:
- While `loading` is true (session restore in progress): renders nothing (avoids flash redirect)
- If not authenticated: redirects to `/`
- If authenticated: renders `children`

---

### 19. `components/PublicRoute.js` — Public Guard

**Path:** `document-management/src/components/PublicRoute.js`

Wraps public routes (login, signup, etc.). If already authenticated, redirects to `/dashboard`. Prevents logged-in users from navigating back to the login page.

---

### 20. `data/store.js` — Local Data Store

**Path:** `document-management/src/data/store.js`

A lightweight in-memory store used for any client-side data that doesn't need a context (e.g., transient UI state between renders). Consulted as a fallback for data that may not yet be in context.

---

### 32. `context/ToastContext.js` — Toast Notifications

**Path:** `document-management/src/context/ToastContext.js`

Provides a global toast notification system rendered in the bottom-right corner of the screen. All components can trigger toasts without managing local state.

**State managed:**
- `toasts` — array of `{ id, message, type }` objects currently visible
- `timers` (ref) — map of `id → timeout handle` for scheduled auto-dismiss

**Behaviour:**
- At most 5 toasts are visible simultaneously; the oldest is dropped when a 6th arrives
- Default duration: 5 000 ms
- Types: `"error"` (red + alert icon), `"success"` (green + check icon), `"info"` (dark gray + info icon)

**`addToast(message, type = "error", duration = 5000)`:**
Assigns an incrementing module-level ID, appends the toast object, and schedules `setTimeout` to auto-dismiss.

**`dismiss(id)`:**
Clears the timer and removes the toast immediately. Called by the `×` button on each `ToastItem`.

**`ToastItem` component (internal):**
Renders one toast card: type icon, message text, and a dismiss button. Uses `role="alert"` for accessibility.

**`useToast()` hook:**
Returns `{ addToast }`. Throws if called outside `ToastProvider`.

---

### 33. `context/WikiHubContext.js` — WikiHub Drive State

**Path:** `document-management/src/context/WikiHubContext.js`

Provides convenience methods for Drive-linked operations. Used by `SettingsPage` (to link a Google account) and `Dashboard` (to trigger bulk sync). Distinct from `GoogleContext` — this context wraps specific WikiHub operations; `GoogleContext` manages the Drive connection state and email mismatch flow.

**State managed:**
- `syncing` — `true` while `wikiHubApi.setup()` is in flight
- `error` — last error message from any operation

**Actions exposed:**
- `linkGoogle(authCode)` — exchanges an auth code via `authApi.googleLink(null, authCode)` to store a refresh token; returns the connected email string on success, or `false` on failure
- `setupDrive()` — calls `wikiHubApi.setup()` (admin only); manages `syncing` state; returns `true`/`false`
- `syncCategory(categoryId)` — calls `wikiHubApi.syncCategory()` silently; errors are logged to the console but not propagated to the caller; returns `true`/`false`

**`useWikiHub()` hook:**
Throws if called outside `WikiHubProvider`.

---

### 34. `context/GoogleContext.js` — Google Drive Connection

**Path:** `document-management/src/context/GoogleContext.js`

Manages the global Google Drive connection state shared across `Dashboard.js` (sync-pending banner and email mismatch dialog) and `ExportImportModal` (WikiHub Drive panel).

**State managed:**
- `driveConnected` — whether the current user has a connected Drive account
- `driveEmail` — the connected Google email (may differ from the DMS account email)
- `driveLoading` — `true` while a connect or disconnect call is in flight
- `driveError` — last Drive connection error message
- `pendingMismatch` — `{ connectedEmail, dmsEmail, code }` when the chosen Google account differs from the DMS email; `null` otherwise
- `orgFolderId` / `orgFolderUrl` — the org's WikiHub Drive folder (fetched via `adminApi.getOrgDriveFolder()` whenever the logged-in user changes)
- `driveSyncPending` — `true` when a background `syncCategory`/`syncLink` call failed; used to display the amber "out of sync" banner in Dashboard

**Actions exposed:**
- `triggerDriveConnect` — result of `useGoogleLogin` (auth-code flow, `prompt:"consent"`); on success sends the code to `authApi.connectDrive()`; sets `pendingMismatch` if the Google email differs from the DMS email
- `confirmMismatch()` — resends the connect call with `confirm: true` to bypass the mismatch check
- `disconnectDrive()` — calls `authApi.disconnectDrive()`, clears local state
- `updateOrgFolder(id, url)` — called externally (e.g. from `ExportImportModal` after WikiHub setup) to update the folder state without a network round-trip

**Initialisation:**
On `user` change, reads `user.driveConnectedEmail` directly from the auth token (no extra network call needed), and fetches the org folder via `adminApi.getOrgDriveFolder()`.

**`useGoogle()` hook:**
Throws if called outside `GoogleProvider`.

---

### 35. `pages/SettingsPage.js` — Account Settings

**Path:** `document-management/src/pages/SettingsPage.js`

Protected route at `/settings`. A self-contained settings screen with a header bar containing a back arrow that navigates to `/dashboard`.

**Four card sections:**

| Section | Content |
|---------|---------|
| **Account Info** | Read-only display: username, email, organisation name, role(s). All values sourced directly from `AuthContext.user`. |
| **Change Password** | Current, new, and confirm-new inputs. Eye-toggle buttons for current and new password fields. Client-side mismatch detection: confirm field turns red and shows inline message if it doesn't match the new password. Submit disabled while mismatched. Calls `userApi.changePassword(currentPw, newPw)`. |
| **Change Email** | Single email input; current email shown as context above the form. On success calls `userApi.changeEmail(newEmail)` then `AuthContext.updateEmail()` to update the cached session immediately. |
| **Google Account** | If `user.driveConnectedEmail` is set: shows a user avatar initial, connected email, and **Change** / **Disconnect** buttons. "Change" re-triggers `useGoogleLogin` to connect a different account. "Disconnect" calls `authApi.googleUnlink()` then `AuthContext.updateDriveEmail(null)`. If not connected: shows a "Connect Google Drive" button that triggers the same `useGoogleLogin` flow. |

All form submissions display outcomes as toasts via `useToast()`.

---

### 36. `pages/VerifyOrganizationsPage.js` — Org Verification

**Path:** `document-management/src/pages/VerifyOrganizationsPage.js`

Protected route at `/admin/verify-orgs`. Super admin only — uses `isSuperAdmin` from `AuthContext`; redirects immediately to `/dashboard` if false.

**Behaviour:**
- Loads pending organisations via `adminApi.getPendingOrganizations()` on mount
- Displays each org as a card: optional logo (falls back to a shield icon), org name, and description excerpt
- **Verify** button — shows a browser `window.confirm()` dialog, then calls `adminApi.verifyOrganization(id)`; on success removes the card from the list without a full reload; a loading spinner is shown on the button while processing
- Empty state card displayed when no pending organisations remain
- Full-screen loading spinner during the initial fetch; error message shown if fetch fails

---

### 37. `components/InfoTooltip.js` — Info Tooltip

**Path:** `document-management/src/components/InfoTooltip.js`

A hover tooltip for displaying optional descriptions alongside category and link titles. Returns `null` if no description is provided — renders nothing and takes no space.

**Props:** `content` or `text` (aliases; the component reads `content || text`)

**Behaviour:**
- Renders an `FiInfo` icon (light gray, darkens on hover via `transition-colors`)
- On `mouseEnter`: measures the icon wrapper's distance from the top of the viewport; if the element is near the top (< 80 px), the tooltip appears *below*; otherwise *above*
- Tooltip card: 56-unit wide, dark gray (`bg-gray-800`), white text, with a rotated-square caret pointing toward the icon
- `pointer-events-none` prevents the tooltip itself from triggering mouse events

**Usage locations:** Beside category titles in `CategoryCard.js` and link titles in `LinkItem.js`.

---

### 38. `components/FeedbackModal.js` — Feedback Modal

**Path:** `document-management/src/components/FeedbackModal.js`

Wraps the base `Modal` component. Provides an in-app form for users to submit feedback.

**`CategorySelect` sub-component (internal):**
A custom dropdown that avoids native `<select>` styling limitations. Listens for outside clicks via `document.addEventListener("mousedown", ...)` on mount and removes the listener on unmount. Highlights the selected option with a blue background.

**Three feedback categories:** Bug Report (`bug_report`), Feature Request (`feature_request`), General Feedback (`general`)

**Form behaviour:**
- Textarea with `maxLength={2000}` and a live character counter displayed below right
- Submit calls `feedbackApi.submit(category, message.trim())`
- **Success state**: replaces the form with a checkmark, "Thank you!" heading, and a Close button
- **Error state**: displays the error message inline above the action buttons
- Closing the modal via Cancel button or the success Close button resets all form state (category, message, success, error)

---

## PHP Backend

---

---

### 21. `public/index.php` — Router / Entry Point

**Path:** `php-server/public/index.php`

The single entry point for all API requests. This is the file the web server (Apache/Nginx) points to.

**Responsibilities:**
1. **Autoload** — loads Composer's autoloader, which includes all classes and the `helpers.php` file
2. **Environment** — calls `loadEnv()` to read `.env` into `$_ENV`
3. **CORS headers** — sets `Access-Control-Allow-Origin` to the value of `CORS_ORIGIN` from env; handles `OPTIONS` preflight requests
4. **Routing** — a long `if/elseif/else` chain matches `$method` and `$path` to controller methods

**`routeMatch()` helper:**
Compares a pattern like `/admin/users/{id}` against the actual path, extracting named segments into `$params`. This is a minimal custom router — no framework dependency.

**Path normalisation:**
Strips the `/api` prefix so route patterns start with `/auth`, `/admin`, `/categories`, etc.

**All routes defined:**

| Method | Path | Controller method |
|--------|------|------------------|
| `POST` | `/auth/signin` | `AuthController::signin()` |
| `POST` | `/auth/google/signin` | `AuthController::googleSignin()` |
| `POST` | `/auth/google/link` | `AuthController::googleLink()` |
| `DELETE` | `/auth/google/link` | `AuthController::googleUnlink()` |
| `POST` | `/auth/google/connect-drive` | `AuthController::connectDrive()` |
| `POST` | `/auth/google/disconnect-drive` | `AuthController::disconnectDrive()` |
| `GET` | `/auth/google/drive-status` | `AuthController::getDriveStatus()` |
| `POST` | `/auth/signup` | `AuthController::signup()` |
| `POST` | `/auth/signout` | `AuthController::signout()` |
| `POST` | `/auth/forgot-password` | `PasswordResetController::forgotPassword()` |
| `POST` | `/auth/reset-password` | `PasswordResetController::resetPassword()` |
| `GET` | `/users/me` | `UserController::profile()` |
| `PUT` | `/users/me/password` | `UserController::changePassword()` |
| `PUT` | `/users/me/email` | `UserController::changeEmail()` |
| `GET` | `/users/org-emails` | `AdminController::getOrgMemberEmails()` |
| `GET` | `/users/org-members` | `AdminController::getOrgMembers()` |
| `GET` | `/admin/users` | `AdminController::getUsers()` |
| `POST` | `/admin/users` | `AdminController::createUser()` |
| `PUT` | `/admin/users/{id}/verify` | `AdminController::verifyUser()` |
| `PUT` | `/admin/users/{id}/role` | `AdminController::updateRole()` |
| `DELETE` | `/admin/users/{id}` | `AdminController::deleteUser()` |
| `POST` | `/admin/users/{id}/reset-password` | `AdminController::resetUserPassword()` |
| `GET` | `/admin/organizations-with-users` | `AdminController::getOrganizationsWithUsers()` |
| `GET` | `/admin/pending-organizations` | `AdminController::getPendingOrganizations()` |
| `POST` | `/admin/verify-organization/{id}` | `AdminController::verifyOrganization()` |
| `POST` | `/admin/promote-superadmin/{id}` | `AdminController::promoteToSuperAdmin()` |
| `GET` | `/organizations/public` | `OrganizationController::listPublic()` |
| `GET` | `/organizations` | `OrganizationController::index()` |
| `POST` | `/organizations` | `OrganizationController::create()` |
| `PATCH` | `/organizations/{id}/name` | `OrganizationController::updateName()` |
| `GET` | `/organizations/{id}/drive-folder` | `AdminController::getOrgDriveFolder()` |
| `PUT` | `/organizations/{id}/drive-folder` | `AdminController::saveOrgDriveFolder()` |
| `GET` | `/organizations/{id}` | `OrganizationController::show()` |
| `PUT` | `/organizations/{id}` | `OrganizationController::update()` |
| `DELETE` | `/organizations/{id}` | `OrganizationController::delete()` |
| `GET` | `/categories/available` | `CategoryController::available()` |
| `GET` | `/categories/dashboard` | `CategoryController::dashboard()` |
| `POST` | `/categories` | `CategoryController::create()` |
| `PUT` | `/categories/dashboard` | `CategoryController::updateDashboardOrder()` |
| `GET` | `/categories/export` | `CategoryController::exportCategories()` |
| `POST` | `/categories/import/check` | `CategoryController::checkImportConflicts()` |
| `POST` | `/categories/import` | `CategoryController::importCategories()` |
| `POST` | `/categories/import/undo` | `CategoryController::undoImport()` |
| `POST` | `/categories/bulk` | `CategoryController::bulkAction()` |
| `POST` | `/categories/{id}/add` | `CategoryController::addToUser()` |
| `DELETE` | `/categories/{id}/remove` | `CategoryController::removeFromUser()` |
| `PUT` | `/categories/{id}` | `CategoryController::rename()` |
| `DELETE` | `/categories/{id}` | `CategoryController::delete()` |
| `PUT` | `/links/category/{id}/order` | `LinkController::updateOrder()` |
| `POST` | `/links/category/{id}` | `LinkController::create()` |
| `GET` | `/links/archived` | `LinkController::getArchived()` |
| `POST` | `/links/{id}/archive` | `LinkController::archive()` |
| `POST` | `/links/{id}/restore` | `LinkController::restore()` |
| `PUT` | `/links/{id}` | `LinkController::update()` |
| `DELETE` | `/links/{id}` | `LinkController::delete()` |
| `POST` | `/wikihub/setup` | `WikiHubController::setup()` |
| `POST` | `/wikihub/sync/category/{id}` | `WikiHubController::syncCategory()` |
| `POST` | `/wikihub/sync/link/{id}` | `WikiHubController::syncLink()` |
| `GET` | `/wikihub/discrepancies` | `WikiHubController::checkDiscrepancies()` |
| `POST` | `/wikihub/import` | `WikiHubController::importFromDrive()` |
| `POST` | `/wikihub/apps-script/ping` | `WikiHubController::appsScriptPing()` |
| `POST` | `/wikihub/read-for-import` | `WikiHubController::readForImport()` |
| `POST` | `/webhooks/drive` | `WebhookController::handleDriveChange()` |
| `POST` | `/feedback` | `FeedbackController::submit()` |
| `GET` | `/feedback` | `FeedbackController::list()` |

---

### 22. `src/Database.php` — Database Connection

**Path:** `php-server/src/Database.php`

Singleton PDO connection manager.

- `getConnection()` — returns the single shared `PDO` instance; creates it on first call using `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS` from `$_ENV`
- Sets `PDO::ATTR_ERRMODE` to `EXCEPTION` — all DB errors throw exceptions instead of silently returning false
- Sets `PDO::ATTR_DEFAULT_FETCH_MODE` to `ASSOC` — all `fetch()` calls return associative arrays by default

---

### 23. `src/helpers.php` — Global Helpers

**Path:** `php-server/src/helpers.php`

Globally-available utility functions loaded by Composer's `files` autoload directive.

| Function | Purpose |
|----------|---------|
| `loadEnv(path)` | Reads a `.env` file line by line and sets each `KEY=VALUE` pair into `$_ENV` and `putenv()` |
| `jsonResponse(data, status=200)` | Sets HTTP status code and outputs `json_encode($data)`, then exits |
| `jsonError(message, status=400)` | Calls `jsonResponse(['message' => $message], $status)` |
| `getBody()` | Decodes the raw request body as JSON and returns it as an array |

---

### 24. `src/Middleware/AuthMiddleware.php` — JWT Guard

**Path:** `php-server/src/Middleware/AuthMiddleware.php`

Two static methods used by controllers to enforce authentication.

**`authenticate()`:**
- Reads `Authorization: Bearer {token}` header
- Decodes the JWT using `JWT_SECRET` from env (Firebase JWT library)
- Looks up the user in the database by username (`sub` claim)
- Returns the user row array on success
- Calls `jsonError('Unauthorized', 401)` and exits on any failure

**`requireAdmin()`:**
- Calls `authenticate()` to get the user
- Checks the `user_roles` table for `ROLE_ADMIN`
- Calls `jsonError('Forbidden', 403)` if not an admin
- Returns the user row on success

---

### 25. `src/Controllers/AuthController.php` — Authentication

**Path:** `php-server/src/Controllers/AuthController.php`

Handles all authentication flows.

**`signin()`**
- Accepts `username` or `email` as identifier (checked against both columns)
- Verifies password with `password_verify()`
- Checks `verified = 1` (admin must approve account before login)
- Returns DMS JWT + user object

**`signup()`**
- Validates username (3–20 chars, unique), email (valid format, unique), password (6–40 chars)
- If `googleIdToken`/`googleAccessToken` present: verifies via Google tokeninfo, extracts `google_id`; sets `verified = 1` (founding admin)
- Always creates a new organisation (no org selection dropdown); org starts unverified
- Inserts `ROLE_USER` + `ROLE_ADMIN` for the founding org user
- Hashes password with `PASSWORD_BCRYPT`

**`signout()`**
- Decodes the bearer token, hashes it, inserts into `jwt_blacklist` with the token's `exp` timestamp
- Future requests using this token are rejected (even if not yet expired)
- Purges expired blacklist rows on each signout

**`googleSignin()`**
- Accepts `accessToken` (from `useGoogleLogin` implicit flow) or `idToken`
- Looks up user by `google_id`, falls back to email match (auto-links on first Google login)
- Returns `status:"new"` with suggested username when no matching DMS user found

**`googleLink()`**
- Accepts either `idToken` or `code` (auth-code flow)
- If code: calls `DriveService::exchangeCode()` to get tokens, stores encrypted `refresh_token`
- Stores `google_id` and `drive_connected_email` on the user row

**`googleUnlink()`** — clears `google_id`, `google_refresh_token`, `drive_connected_email`

**`connectDrive()`** — auth-code exchange with email mismatch handling; returns `status:"email_mismatch"` on first call if emails differ; `confirm=true` in body bypasses check

**`disconnectDrive()`** — clears `google_refresh_token` and `drive_connected_email` only (preserves `google_id`)

**`getDriveStatus()`** — returns `{ connected: bool, email: string|null }` from current user row

**`generateToken(username)`** (private)
- Creates a JWT with `{ sub: username, iat, exp: iat + 86400 }` (24-hour expiry)
- Signs with `HS256` and `JWT_SECRET`

---

### 26. `src/Controllers/AdminController.php` — Admin Operations

**Path:** `php-server/src/Controllers/AdminController.php`

All methods except `getOrgMemberEmails()` require `ROLE_ADMIN`.

**`getUsers()`** — returns all users with their org and roles

**`createUser()`** — admin creates a user with a random placeholder password; sends a 48-hour invite email with a setup URL. No plaintext password is ever returned or stored. If email fails, response includes `setupUrl` for manual sharing.

**`verifyUser(id)`** — sets `verified = 1`; if called by super admin, also verifies the user's org

**`updateRole(id)`** — adds or removes `ROLE_ADMIN` from `user_roles`

**`deleteUser(id)`** — removes user and all associated rows

**`resetUserPassword(id)`** — sends a 24-hour password reset email. No plaintext password is ever transmitted. If email fails, response includes `resetUrl` for manual sharing.

**`getOrgMemberEmails()`** — any authenticated user; returns emails of verified org members

**`getOrgMembers()`** — any authenticated user; returns `[{ email, isAdmin }]` for Drive permission grants

**`getOrgDriveFolder(orgId)`** — any authenticated member of the org; returns `{ folderId, folderUrl, appsScriptUrl }`

**`saveOrgDriveFolder(orgId)`** — admin only; updates `drive_folder_id` and `drive_folder_url` for the org

**`getOrganizationsWithUsers()`** / **`getPendingOrganizations()`** / **`verifyOrganization()`** / **`promoteToSuperAdmin()`** — super admin only operations

---

### 27. `src/Controllers/CategoryController.php` — Categories

**Path:** `php-server/src/Controllers/CategoryController.php`

Manages the full category lifecycle.

**`dashboard()`** — returns the authenticated user's dashboard categories in saved order, each with their links in saved order

**`available()`** — returns org categories not yet assigned to the user's dashboard

**`create()`** — creates a category, assigns it to the user's org, adds it to their dashboard at the end

**`addToUser(id)`** — adds an existing category to the user's dashboard

**`removeFromUser(id)`** — removes a category from the user's dashboard (category persists in the org, becomes "available" or "archived")

**`rename(id)`** — updates the category title; scoped to the user's org

**`delete(id)`** — permanently deletes a category and all its links; scoped to the user's org

**`updateDashboardOrder()`** — accepts an ordered array of category IDs and updates the `display_order` column for each

**`exportCategories()`** — exports categories (optionally filtered by `?ids=`) to a JSON structure:
```json
{
  "org_name": "...",
  "exported_at": "ISO timestamp",
  "exported_by": "username",
  "categories": {
    "Category Name": { "id": 1, "links": [{ "id": 1, "title": "...", "url": "..." }] }
  }
}
```

**`checkImportConflicts()`** — compares incoming category names against existing ones in the org; returns `{ safe: [...], conflicts: [...] }`

**`importCategories()`** — applies the import using the conflict resolution map from the frontend:
- `skip` — do nothing for this category
- `overwrite` — replace existing category's links
- `rename` — import as a new category with the user-specified name
- `add` — import as a new category (safe, no conflict)

**`bulkAction()`** — accepts `{ action, ids }`:
- `"remove"` — removes all specified categories from the user's dashboard
- `"delete"` — permanently deletes all specified categories
- `"archive"` / `"restore"` — toggle archived status

---

### 28. `src/Controllers/LinkController.php` — Links

**Path:** `php-server/src/Controllers/LinkController.php`

**`create(categoryId)`** — inserts a link into a category; validates URL format; sets display order to end of list

**`update(id)`** — updates a link's title and URL

**`delete(id)`** — removes a link

**`updateOrder(categoryId)`** — accepts an ordered array of link IDs and updates `display_order` for each; used by drag-and-drop within a category card

---

### 29. `src/Controllers/OrganizationController.php` — Organizations

**Path:** `php-server/src/Controllers/OrganizationController.php`

**`listPublic()`** — returns all organisations (id + name only); used by signup page dropdown; no auth required

**`index()`** — returns full org list (authenticated)

**`create()`** — creates a new organisation

**`show(id)`** — returns a single org's details

**`update(id)`** — updates org details (name, logo, description)

**`delete(id)`** — deletes an org (admin only)

**`updateName(id)`** — PATCH endpoint specifically for renaming; used by the Dashboard inline org-name editor

---

### 30. `src/Controllers/PasswordResetController.php` — Password Reset

**Path:** `php-server/src/Controllers/PasswordResetController.php`

Implements the two-step password reset flow.

**`forgotPassword()`**
1. Looks up user by email (returns generic success even if not found)
2. Generates a cryptographically random token (`bin2hex(random_bytes(32))`)
3. Stores the token in `password_reset_tokens` table with a 1-hour expiry
4. Calls `EmailService::sendPasswordResetEmail()` with the reset link

**`resetPassword()`**
1. Looks up the token in `password_reset_tokens`
2. Verifies it has not expired
3. Validates the new password (min 8 chars)
4. Updates `users.password` with a new `password_hash()`
5. Deletes the used token

---

### 31. `src/Services/EmailService.php` — Email Sending

**Path:** `php-server/src/Services/EmailService.php`

Handles transactional email delivery using PHPMailer or a configured SMTP provider.

**`sendPasswordResetEmail(email, resetUrl)`**
- Builds an HTML email with the password reset link
- Sends via SMTP using `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM` from `.env`
- Used exclusively by `PasswordResetController::forgotPassword()`

---

### 39. `src/Controllers/UserController.php` — User Self-Service

**Path:** `php-server/src/Controllers/UserController.php`

Self-service account management for any authenticated user. No admin role required.

**`profile()`** — `GET /api/users/me`
Returns the full user profile: `id`, `username`, `email`, `roles`, `organizationId`, `organizationName`, `orgVerified`, `createdAt`, `driveConnectedEmail`. Fetches organisation details from the `organizations` table if `organization_id` is set; fields are `null` when the user has no org.

**`changePassword()`** — `PUT /api/users/me/password`
- Requires `currentPassword` and `newPassword` in the request body
- Verifies the current password with `password_verify()` — returns 401 if incorrect
- Validates the new password is 6–40 characters — returns 400 if out of range
- Stores the new password as `password_hash($newPassword, PASSWORD_BCRYPT)`

**`changeEmail()`** — `PUT /api/users/me/email`
- Lowercases and trims the input email
- Validates format via `filter_var(FILTER_VALIDATE_EMAIL)` — returns 400 on invalid format
- Checks uniqueness across all users excluding self — returns 409 on conflict
- Updates `users.email`; returns `{ message, email }` with the new email so the frontend can update its cached session

---

### 40. `src/Controllers/WikiHubController.php` — WikiHub Drive Operations

**Path:** `php-server/src/Controllers/WikiHubController.php`

All methods require `AuthMiddleware::requireAdmin()`. Orchestrates the bidirectional sync between DMS data and Google Drive using `DriveService`.

**`setup()`** — `POST /api/wikihub/setup`
Bulk DMS → Drive sync. Additive only — never deletes or renames Drive content:
1. Creates a `WikiHub - {OrgName}` root folder if `organizations.drive_folder_id` is not yet set; stores the new folder ID and URL in the DB
2. Grants Drive permissions to all org users: admins and super admins receive `writer`; regular users receive `reader`
3. For each org category: creates a subfolder under the root if `categories.drive_folder_id` is not yet set
4. For each link: extracts a Drive file ID from the URL (regex on 25+ char alphanumeric IDs); creates a shortcut if a Drive ID is found, or a `.txt` file if not. Skips links already tracked in `links.drive_item_id`

**`importFromDrive()`** — `POST /api/wikihub/import`
Reverse sync (Drive → DMS). Accepts `folderId` in the request body:
1. Updates `organizations.drive_folder_id` to the provided folder
2. Each subfolder becomes a DMS category (matched first by `drive_folder_id`, then by title, or created new)
3. Each item inside a subfolder becomes a link with a `drive.google.com/open?id=...` URL; shortcuts resolve to their target ID
4. All imported category IDs are appended to the admin's `dashboard_category_ids`

**`syncCategory(id)`** — `POST /api/wikihub/sync/category/{id}`
Creates a Drive subfolder for a single category if not yet tracked. Requires the org root folder to exist first (returns 400 otherwise).

**`syncLink(id)`** — `POST /api/wikihub/sync/link/{id}`
Creates a Drive shortcut or text file for a single link if not yet tracked. Requires the link's parent category to have a Drive folder already.

**`checkDiscrepancies()`** — `GET /api/wikihub/discrepancies`
Currently a stub — returns a success message. Detailed Drive ↔ DMS comparison not yet implemented.

**`appsScriptPing()`** — `POST /api/wikihub/apps-script/ping`
Validates the URL format, then uses curl to POST `{ action: "ping", secret }` to the given AppScript Web App URL. On a valid pong response (`ok: true, result.pong: true`), saves the URL and secret to `organizations.apps_script_url` and `organizations.apps_script_secret`.

**`readForImport()`** — `POST /api/wikihub/read-for-import`
Extracts a Drive folder ID from a URL (supports `/folders/{id}`, `?id={id}`, or a raw 25+ character ID string), then reads the two-level structure (subfolder → items) and returns it as `{ categories: { "Name": { links: [{title, url}] } } }` for the frontend import pipeline.

**Private helpers:**
- `extractFileId(url)` — extracts a Drive file ID using a 25+ character alphanumeric regex; returns the original string if no ID is found (signals "use as external URL")
- `mimeTypeToUrl(id, mimeType)` — converts a Drive MIME type string to its appropriate Google URL (Docs, Sheets, Slides, folder, or generic file)

---

### 41. `src/Controllers/WebhookController.php` — Drive Webhooks

**Path:** `php-server/src/Controllers/WebhookController.php`

Receives Drive change notifications from the Google Apps Script polling trigger (Phase 2 integration). No JWT authentication — security relies entirely on a shared secret in the request body.

**`handleDriveChange()`** — `POST /api/webhooks/drive`
1. Reads `secret`, `event`, `eventType`, `file`, and `wikihubFolderId` from the body
2. Looks up the organisation by `wikihubFolderId` (matched against `organizations.drive_folder_id`) — returns 404 if not found
3. Validates the shared secret against the `APPS_SCRIPT_SECRET` env var — returns 401 on mismatch
4. For `event: "item_created"`:
   - `eventType: "new_category_candidate"` → `importCategory()`: inserts a new category row if no category with the same `drive_folder_id` exists yet
   - `eventType: "new_link_candidate"` → `importLink()`: looks up the parent category by `file.parentId` (matched against `categories.drive_folder_id`); inserts a link if not already tracked in `links.drive_item_id`; shortcut links use `drive.google.com/open?id=` pointing to the shortcut target

---

### 42. `src/Controllers/FeedbackController.php` — Feedback

**Path:** `php-server/src/Controllers/FeedbackController.php`

**`submit()`** — `POST /api/feedback` (any authenticated user)
- Validates `category` is one of `bug_report`, `feature_request`, `general` (whitelist check)
- Validates `message` is non-empty and ≤ 2 000 characters
- Inserts into the `feedback` table with `user_id`, `category`, `message`
- Returns HTTP 201 on success

**`list()`** — `GET /api/feedback` (admin only via `requireAdmin()`)
- Joins `feedback` with `users` to include `username` and `email` per entry
- Returns the last 200 entries ordered by `created_at DESC`

---

### 43. `src/Services/DriveService.php` — Google Drive API

**Path:** `php-server/src/Services/DriveService.php`

A service class that makes all Google Drive REST API calls on behalf of a DMS user. Controllers that need Drive access instantiate this class with the user's ID — it automatically decrypts the stored refresh token and exchanges it for a fresh access token on construction.

**Constructor (`__construct(?int $userId)`):**
Reads `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET` from env. If `$userId` is provided, immediately calls `refreshAccessToken()` to obtain a working access token for subsequent API calls.

**`refreshAccessToken(userId)`:**
- Fetches `google_refresh_token` from the `users` table
- Decrypts it with `decrypt()`
- POSTs to `https://oauth2.googleapis.com/token` with `grant_type: refresh_token`
- Returns the fresh `access_token` string, or `null` if the token is missing or the exchange fails

**`exchangeCode(code)`:**
- POSTs to the Google token endpoint with `grant_type: authorization_code` and `redirect_uri: postmessage`
- Returns the raw token response array (contains `access_token`, `refresh_token`, `id_token`, etc.)
- Called by `AuthController::connectDrive()` and `AuthController::googleLink()` to persist the refresh token

**`createFolder(name, parentId?)`:** Creates a Drive folder at the root or inside a parent. Returns the Drive API file object including `id`.

**`createShortcut(name, targetId, parentId)`:** Creates `application/vnd.google-apps.shortcut` pointing to `targetId` inside `parentId`. Used for links whose URLs resolve to a Drive file ID.

**`createTextFile(name, content, parentId)`:** Uploads a `.txt` file via multipart upload (`uploadType=multipart`). File name is `{name}.txt`. Used for non-Drive-URL links (stores the URL as the file content).

**`listContents(folderId)`:** Queries Drive for non-trashed items directly inside a folder. Returns `{ files: [{ id, name, mimeType, shortcutDetails }] }`.

**`setPermission(fileId, email, role)`:** Creates a user-type permission on a file or folder. Role is `"writer"` (admins/super admins) or `"reader"` (regular users). `sendNotificationEmail` is not sent.

**`encrypt(data)` / `decrypt(data)`:**
- AES-256-CBC; key is `ENCRYPTION_KEY` from env (falls back to a hardcoded default — always set this in production)
- `encrypt()` generates a fresh random IV via `openssl_random_pseudo_bytes()`, prepends it to the ciphertext, and base64-encodes the combined string
- `decrypt()` base64-decodes, extracts the IV prefix, then decrypts — handles the variable IV length correctly via `openssl_cipher_iv_length()`

**`apiCall(method, url, data, headers)` (private):**
- Throws `Exception` if `$this->accessToken` is null (Drive not connected for this user)
- Uses curl with `CURLOPT_RETURNTRANSFER`; automatically sets `Authorization: Bearer` and `Accept: application/json` headers
- If `$data` is an array: JSON-encodes it and adds `Content-Type: application/json`
- Throws on HTTP ≥ 400 with the Drive API error message extracted from the response body

---

## Data Flow Summary

```
Browser
  └─ React App (index.js → App.js)
       ├─ AuthContext — session, login, logout, Google sign-in
       ├─ ToastContext — global toast notifications
       ├─ CategoryContext — categories, links, optimistic updates
       ├─ WikiHubContext — Drive connect/sync convenience methods
       ├─ GoogleContext — Drive connection state, mismatch dialog, sync-pending banner
       └─ Pages / Components
            ├─ Dashboard — category grid, Drive sync banner, email mismatch dialog
            ├─ SettingsPage — password, email, Drive account settings
            ├─ VerifyOrganizationsPage — pending org approval (super admin)
            ├─ ExportImportModal — export/import + WikiHub Drive panel
            ├─ FeedbackModal — in-app feedback form
            ├─ InfoTooltip — hover description tooltip (categories + links)
            └─ api.js (fetch wrapper with auth headers + session handling)
                 └─ PHP API (index.php router)
                      ├─ AuthMiddleware (JWT + blacklist verification)
                      ├─ Database.php (PDO singleton)
                      ├─ EmailService (PHPMailer / SMTP)
                      └─ Controllers
                           ├─ AuthController — auth, Google OAuth, Drive connect/disconnect
                           ├─ UserController — self-service password + email
                           ├─ AdminController — user/org management, Drive folder
                           ├─ CategoryController — category CRUD, import/export
                           ├─ LinkController — link CRUD, archive/restore
                           ├─ OrganizationController — org management
                           ├─ PasswordResetController — forgot/reset password
                           │    └─ EmailService
                           ├─ WikiHubController — DMS→Drive bulk sync + per-item sync
                           │    └─ DriveService — Google Drive REST API
                           │         (folders, shortcuts, text files, permissions)
                           ├─ WebhookController — Drive→DMS change notifications
                           └─ FeedbackController — user feedback storage + admin listing

Google Drive API  ◄──── DriveService (all Drive calls are server-side via PHP)
AppScript Web App ────► WebhookController  POST /api/webhooks/drive
```

**Note on Google API calls:** All Google Drive operations (creating folders, shortcuts, text files, setting permissions) are made **server-side by PHP** via `DriveService`. The browser is only involved in the OAuth popup (to obtain a one-time auth code), which it immediately sends to the PHP backend. The PHP backend exchanges the code for tokens, stores the encrypted refresh token, and uses it for all subsequent Drive calls — the frontend never holds a Drive access token.
