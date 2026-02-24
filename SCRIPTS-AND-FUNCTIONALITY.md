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
AuthProvider → CategoryProvider → BrowserRouter → Routes
```

This order matters: `CategoryProvider` depends on `AuthContext` (it watches `isAuthenticated` to decide when to fetch categories), so `AuthProvider` must be the outer wrapper.

**Routes defined:**

| Path | Component | Guard |
|------|-----------|-------|
| `/` | `LoginPage` | `PublicRoute` — redirects to `/dashboard` if already logged in |
| `/signup` | `SignupPage` | `PublicRoute` |
| `/forgot-password` | `ForgotPasswordPage` | `PublicRoute` |
| `/reset-password` | `ResetPasswordPage` | `PublicRoute` |
| `/dashboard` | `Dashboard` | `ProtectedRoute` — redirects to `/` if not logged in |
| `/admin/users` | `UserManagement` | `ProtectedRoute` |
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
| `signup()` | `POST /api/auth/signup` | Register new user (accepts optional `googleIdToken`) |
| `signin()` | `POST /api/auth/signin` | Login with username/password |
| `signout()` | `POST /api/auth/signout` | Invalidate session (server-side) |
| `forgotPassword()` | `POST /api/auth/forgot-password` | Send password reset email |
| `resetPassword()` | `POST /api/auth/reset-password` | Apply new password with reset token |
| `googleSignin()` | `POST /api/auth/google/signin` | Verify Google ID token, return DMS JWT |
| `googleLink()` | `POST /api/auth/google/link` | Link Google account to existing DMS user |

#### `categoryApi`
| Method | Endpoint | Purpose |
|--------|----------|---------|
| `getDashboard()` | `GET /api/categories/dashboard` | Fetch user's ordered dashboard categories with links |
| `createCategory()` | `POST /api/categories` | Create a new category |
| `reorderDashboard()` | `PUT /api/categories/dashboard` | Save drag-and-drop order |
| `renameCategory()` | `PUT /api/categories/{id}` | Rename a category |
| `removeFromDashboard()` | `DELETE /api/categories/{id}/remove` | Remove from user's dashboard (does not delete) |
| `deleteCategory()` | `DELETE /api/categories/{id}` | Permanently delete category and all its links |
| `getAvailable()` | `GET /api/categories/available` | Fetch org categories not yet on user's dashboard |
| `addToDashboard()` | `POST /api/categories/{id}/add` | Add an available category to dashboard |
| `exportCategories()` | `GET /api/categories/export?ids=...` | Export categories to JSON (all or by ID list) |
| `importCategories()` | `POST /api/categories/import` | Perform the actual import after conflict resolution |
| `checkImportConflicts()` | `POST /api/categories/import/check` | Pre-flight check for name conflicts before import |
| `bulkCategoryAction()` | `POST /api/categories/bulk` | Batch operations: archive, restore, delete |

#### `linkApi`
| Method | Endpoint | Purpose |
|--------|----------|---------|
| `createLink()` | `POST /api/links/category/{id}` | Add a link to a category |
| `updateLink()` | `PUT /api/links/{id}` | Edit a link's title and URL |
| `deleteLink()` | `DELETE /api/links/{id}` | Remove a link |
| `reorderLinks()` | `PUT /api/links/category/{id}/order` | Save drag-and-drop link order |

#### `organizationApi`
| Method | Endpoint | Purpose |
|--------|----------|---------|
| `listPublic()` | `GET /api/organizations/public` | Get all orgs for signup dropdown |
| `updateName()` | `PATCH /api/organizations/{id}/name` | Rename the organisation (admin only) |

#### `adminApi`
| Method | Endpoint | Purpose |
|--------|----------|---------|
| `getOrgMemberEmails()` | `GET /api/users/org-emails` | Get emails of all verified org members (for Google Drive permissions) |
| `getUsers()` | `GET /api/admin/users` | List all users (admin only) |
| `addUser()` | `POST /api/admin/users` | Create a user directly (admin only) |
| `verifyUser()` | `PUT /api/admin/users/{id}/verify` | Approve a pending user |
| `updateRole()` | `PUT /api/admin/users/{id}/role` | Change user role (admin/user) |
| `deleteUser()` | `DELETE /api/admin/users/{id}` | Remove a user |
| `resetUserPassword()` | `POST /api/admin/users/{id}/reset-password` | Admin resets a user's password |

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

**Actions exposed:**
- `login(username, password)` — calls `authApi.signin()`, stores token + user in localStorage, sets `user` state
- `loginWithGoogle(idToken)` — calls `authApi.googleSignin()`, handles both `status: "ok"` (store session) and `status: "new"` (returns the new-user payload for the caller to redirect to signup)
- `logout()` — calls `authApi.signout()`, clears localStorage, nulls `user` state
- `updateOrganizationName(name)` — updates the cached `organizationName` in both state and localStorage (used after admin renames the org)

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
- **Verify** pending users (newly registered users require admin approval before they can log in)
- **Change role** — toggle between `ROLE_USER` and `ROLE_ADMIN`
- **Reset password** — admin sets a new temporary password for a user
- **Delete user**
- **Add user** — admin creates a user directly without going through signup flow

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

## PHP Backend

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
| `POST` | `/auth/signup` | `AuthController::signup()` |
| `POST` | `/auth/signout` | `AuthController::signout()` |
| `POST` | `/auth/forgot-password` | `PasswordResetController::forgotPassword()` |
| `POST` | `/auth/reset-password` | `PasswordResetController::resetPassword()` |
| `GET` | `/users/org-emails` | `AdminController::getOrgMemberEmails()` |
| `GET` | `/admin/users` | `AdminController::getUsers()` |
| `POST` | `/admin/users` | `AdminController::createUser()` |
| `PUT` | `/admin/users/{id}/verify` | `AdminController::verifyUser()` |
| `PUT` | `/admin/users/{id}/role` | `AdminController::updateRole()` |
| `DELETE` | `/admin/users/{id}` | `AdminController::deleteUser()` |
| `POST` | `/admin/users/{id}/reset-password` | `AdminController::resetUserPassword()` |
| `GET` | `/organizations/public` | `OrganizationController::listPublic()` |
| `GET` | `/organizations` | `OrganizationController::index()` |
| `POST` | `/organizations` | `OrganizationController::create()` |
| `PATCH` | `/organizations/{id}/name` | `OrganizationController::updateName()` |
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
| `POST` | `/categories/bulk` | `CategoryController::bulkAction()` |
| `POST` | `/categories/{id}/add` | `CategoryController::addToUser()` |
| `DELETE` | `/categories/{id}/remove` | `CategoryController::removeFromUser()` |
| `PUT` | `/categories/{id}` | `CategoryController::rename()` |
| `DELETE` | `/categories/{id}` | `CategoryController::delete()` |
| `PUT` | `/links/category/{id}/order` | `LinkController::updateOrder()` |
| `POST` | `/links/category/{id}` | `LinkController::create()` |
| `PUT` | `/links/{id}` | `LinkController::update()` |
| `DELETE` | `/links/{id}` | `LinkController::delete()` |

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
- Validates username (3–20 chars, alphanumeric + underscore, unique), email (valid format, unique), password (min 8 chars)
- If `googleIdToken` is present: verifies it with `tokeninfo` and extracts `google_id`
- Hashes password with `password_hash(PASSWORD_DEFAULT)`
- Inserts user with `verified = 0` (pending admin approval)
- Inserts `ROLE_USER` into `user_roles`
- Assigns to organisation if `organizationId` provided

**`signout()`**
- Currently stateless (JWT-based) — returns success. Actual token invalidation is handled client-side by deleting the token from localStorage. A server-side blacklist can be added if needed.

**`googleSignin()`** — see GOOGLE-OAUTH-INTEGRATION.md §4.1

**`googleLink()`** — see GOOGLE-OAUTH-INTEGRATION.md §4.1

**`generateToken(username)`** (private)
- Creates a JWT with `{ sub: username, iat, exp: iat + 86400 }` (24-hour expiry)
- Signs with `HS256` and `JWT_SECRET`

---

### 26. `src/Controllers/AdminController.php` — Admin Operations

**Path:** `php-server/src/Controllers/AdminController.php`

All methods except `getOrgMemberEmails()` require `ROLE_ADMIN`.

**`getUsers()`** — returns all users with their org and roles

**`createUser()`** — admin creates a user directly; bypasses the signup verification requirement (sets `verified = 1`)

**`verifyUser(id)`** — sets `verified = 1` for a pending user; logs the approving admin

**`updateRole(id)`** — adds or removes `ROLE_ADMIN` from `user_roles`

**`deleteUser(id)`** — removes user and all associated rows (cascade)

**`resetUserPassword(id)`** — admin sets a new hashed password for any user

**`getOrgMemberEmails()`** — any authenticated user; returns emails of verified org members for Google Drive permission grants. See GOOGLE-OAUTH-INTEGRATION.md §4.2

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

## Data Flow Summary

```
Browser
  └─ React App (index.js → App.js)
       ├─ AuthContext — session, login, logout, Google auth
       ├─ CategoryContext — categories, links, optimistic updates
       └─ Pages / Components
            └─ api.js (fetch wrapper)
                 └─ PHP API (index.php router)
                      ├─ AuthMiddleware (JWT verification)
                      ├─ Database.php (PDO singleton)
                      └─ Controllers
                           ├─ AuthController
                           ├─ AdminController
                           ├─ CategoryController
                           ├─ LinkController
                           ├─ OrganizationController
                           └─ PasswordResetController
                                └─ EmailService (SMTP)
```

**Google API calls** (Export/Import) are made **directly from the browser** to Google's servers using the OAuth access token. The PHP backend is not involved in these calls — it only provides the list of org member emails for permission grants.
