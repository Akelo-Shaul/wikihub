# WikiHub OAuth Relay — Complete Setup Guide

The relay is a tiny PHP service hosted at `https://oauth.wpfoss.com` that holds your Google
OAuth credentials on behalf of all WikiHub installations. WikiHub instances never need their
own `client_secret` — they route token exchanges through this relay.

---

## Section 1 — Google Cloud Console

### 1.1 Create a project

1. Go to [console.cloud.google.com](https://console.cloud.google.com) and sign in with your Google account.
2. Click the project dropdown at the top → **New Project**.
3. Name it `WikiHub OAuth Relay` → **Create**.
4. Make sure this new project is selected in the dropdown before continuing.

### 1.2 Enable required APIs

1. Go to **APIs & Services → Library**.
2. Search **Google Drive API** → click it → **Enable**.
3. Search **People API** → click it → **Enable**.
   *(People API is used to fetch the user's email and profile on Google sign-in.)*

### 1.3 Configure the OAuth consent screen

1. Go to **APIs & Services → OAuth consent screen**.
2. User Type: **External** → **Create**.
3. Fill in the required fields:
   - App name: `WikiHub`
   - User support email: `brian@wpfoss.com`
   - Developer contact email: `brian@wpfoss.com`
4. Click **Save and Continue**.
5. On the **Scopes** page, click **Add or Remove Scopes** and add:
   - `https://www.googleapis.com/auth/drive.file`
   - `https://www.googleapis.com/auth/userinfo.email`
   - `https://www.googleapis.com/auth/userinfo.profile`
   - `openid`
6. Click **Update** → **Save and Continue**.
7. On the **Test users** page, add `brian@wpfoss.com` and any other accounts you will test with.
   *(While the app is in Testing mode, only these accounts can sign in with Google.)*
8. Click **Save and Continue** → **Back to Dashboard**.

> **Publishing:** Keep the app in **Testing** mode during development.
> When ready to allow any Google account, click **Publish App** → Submit for verification
> (required for Drive scope with external users).

### 1.4 Create OAuth 2.0 Client ID

1. Go to **APIs & Services → Credentials**.
2. Click **+ Create Credentials → OAuth 2.0 Client ID**.
3. Application type: **Web application**.
4. Name: `WikiHub Relay`.
5. **Authorized JavaScript origins** — add each domain where a WikiHub frontend is hosted:
   - `http://localhost:3000` ← local development
   - `https://fundibora.ke`  ← your own WikiHub install (add others as they onboard)
6. **Authorized redirect URIs** — leave **empty**.
   *(The popup auth-code flow uses `postmessage` internally — no redirect URI is needed.)*
7. Click **Create**.
8. A dialog shows your **Client ID** and **Client Secret**.
   - **Copy both immediately** — the Client Secret is only shown once and cannot be viewed again.
   - Save them somewhere safe (password manager recommended).

The credentials currently baked into `relay.php` are:
```
Client ID:     579306323990-q3s5klr7tqenr4r9s1k4mu7b6j5amot2.apps.googleusercontent.com
Client Secret: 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
```
If you ever rotate these, update the `CLIENT_ID` and `CLIENT_SECRET` constants in `relay.php`
and re-upload it.

> **Important — inactive client auto-deletion:** Google automatically deletes OAuth clients
> that have had no token exchanges for **6 months** (policy since June 2025).
> Ensure at least one WikiHub install stays active to prevent this.

---

## Section 2 — Domain Setup on Hostinger

### 2.1 Point the domain

1. Purchase `oauth.wpfoss.com` (or confirm it's registered and pointing to Hostinger nameservers).
2. In Hostinger **hPanel → Domains → DNS Zone**, confirm the `@` / `A` record points to your
   Hostinger server IP (or use Hostinger's nameservers for automatic management).

### 2.2 Add the website to Hostinger

1. In hPanel, go to **Hosting → Manage** on your primary hosting account.
2. Click **Websites → Add Website**.
3. Enter `oauth.wpfoss.com` as the domain.
4. Hostinger creates a document root automatically (e.g., `public_html/oauth.wpfoss.com/` or
   a separate folder — check the path shown in hPanel).

### 2.3 Install SSL

1. Go to **Security → SSL/TLS**.
2. Find `oauth.wpfoss.com` in the list → click **Install** next to Let's Encrypt (free).
3. Wait 1–2 minutes for the certificate to activate.
4. Test: open `https://oauth.wpfoss.com` in your browser — you should see no SSL warning.

---

## Section 3 — Generate the Admin Password

`admin.php` is protected by PHP-level Basic Authentication. When you visit it, your browser
shows a **native pop-up dialog** asking for a username and password. There is no custom login
page — it's built into the browser. The credentials are stored in a `.htpasswd` file uploaded
alongside the other relay files.

> **Note:** No Apache configuration is required. `admin.php` reads `.htpasswd` directly — it
> works regardless of the host's `AllowOverride` settings.

### Choosing your credentials
- **Username:** `bryan` (or any username you prefer)
- **Password:** choose a strong password now — write it down in your password manager

### Generating `.htpasswd` (Windows — no software needed)

**Option A — Online generator (easiest):**
1. Go to [bcrypt-generator.com](https://bcrypt-generator.com/)
2. Enter your password, cost factor `12` → click **Generate**
3. Copy the generated `$2y$12$...` hash
4. Create a plain text file named `.htpasswd` with exactly this content:
   ```
   bryan:$2y$12$PASTE_YOUR_HASH_HERE
   ```
5. Save the file — you'll upload it in Section 4.

**Option B — PowerShell (if PHP is installed locally):**
```powershell
php -r "echo 'bryan:' . password_hash('YourPasswordHere', PASSWORD_BCRYPT) . PHP_EOL;" > relay\.htpasswd
```

---

## Section 4 — Deploy Relay Files

Upload the following files from the `relay/` folder to the document root of `oauth.wpfoss.com`
via **Hostinger File Manager** or **FTP**:

| Local file      | Upload to (document root)  | Notes                                           |
|-----------------|---------------------------|-------------------------------------------------|
| `relay.php`     | `relay.php`               | Credentials already baked in                   |
| `register.php`  | `register.php`            | Auto-creates `domains.json` above public_html   |
| `admin.php`     | `admin.php`               | Reads `.htpasswd` directly for auth             |
| `.htaccess`     | `.htaccess`               | CORS headers only — no path config needed       |
| `.htpasswd`     | `.htpasswd`               | Generated in Section 3                          |

**Do NOT upload:**
- `setup-relay.md` — documentation only
- `domains.json` — auto-created one level above `public_html/` (not in web root)

---

## Section 6 — Test the Relay

Open PowerShell and run these tests (or use curl if installed):

**Test 1 — Relay is live** (expect `invalid_grant` error from Google, not a server error):
```powershell
Invoke-RestMethod -Uri "https://oauth.wpfoss.com/relay.php?action=exchange" `
  -Method POST -ContentType "application/json" `
  -Body '{"code":"invalid_test_code"}' | ConvertTo-Json
# Expected: { "error": "invalid_grant", "error_description": "Bad Request" }
```

**Test 2 — Register endpoint** (expect `{"ok":true}`):
```powershell
Invoke-RestMethod -Uri "https://oauth.wpfoss.com/register.php" `
  -Method POST -ContentType "application/json" `
  -Body '{"domain":"https://test.example.com"}' | ConvertTo-Json
# Expected: { "ok": true }
# Also check your email — you should receive a registration notification.
```

**Test 3 — Admin page** (expect browser password prompt):
```
Open in browser: https://oauth.wpfoss.com/admin.php
Enter username: bryan  |  password: (what you set in Section 3)
You should see the admin dashboard with the test.example.com domain listed as Pending.
```

---

## Section 7 — Adding a New WikiHub Install

When someone installs WikiHub using your shared `client_id`, the installer automatically
calls `register.php`, which:
1. Saves their domain to `domains.json`
2. Sends you an email notification

**Your 30-second manual step:**
1. Log in to [Google Cloud Console → Credentials](https://console.cloud.google.com/apis/credentials)
2. Click the relay OAuth 2.0 Client ID to edit it
3. Under **Authorized JavaScript origins**, add the new domain (e.g., `https://wiki.newcorp.com`)
4. Click **Save** (takes up to 5 minutes to propagate)
5. Log in to `https://oauth.wpfoss.com/admin.php` → mark the domain as **Approved**

---

## Section 8 — Maintenance

| Task | When | How |
|------|------|-----|
| Rotate client secret | If compromised | Create new secret in Google Console, update `relay.php`, re-upload |
| Reset admin password | If forgotten | Delete `.htpasswd` from server, generate new one, re-upload |
| Keep OAuth client alive | Every 6 months | Google auto-deletes clients with no activity — ensure one install stays active |
| Add new domains | Each new install | See Section 7 |
| View all registered installs | Anytime | Visit `https://oauth.wpfoss.com/admin.php` |
