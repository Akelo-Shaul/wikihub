# WikiHub Relay — Admin Guide

All relay admin pages live at `https://oauth.wpfoss.com/` and are protected by
Basic Auth (the same username + password for all of them).

Each page has a **navigation bar in the top-right** of the header. Click any link to jump
between pages without retyping the URL. The active page is highlighted in solid indigo.

---

## Pages at a Glance

| URL | Purpose |
|---|---|
| `/license-admin.php` | Issue, suspend, reactivate, revoke licenses. Manage machines. |
| `/rollout-admin.php` | Control which version each install receives. Early access management. |
| `/admin.php` | Google OAuth credentials management. |
| `/validate-license.php` | Public API — validates a license key + token (called by installs). |
| `/version.php` | Public API — returns current/latest version info (called by installs). |
| `/register.php` | Public API — logs new installs (called by install.php). |

---

## license-admin.php

### Issue New License

1. Enter **customer email** (required) and optional domain/note
2. Click **Issue License**
3. The page calls Keygen to create the license and a per-license token
4. An email is sent to the customer automatically with their key + token
5. The key and token are shown **once** on screen — copy them as backup
6. These credentials are what the customer enters in the WikiHub installer

**Duplicate domain check:** if a domain is entered and an active license already
exists for that domain, the form is blocked with an error.

### Issued Licenses Table

Shows all licenses from Keygen with:
- License key (masked)
- Customer email + domain note
- Created date
- Status badge: Active / Suspended / Expired / Revoked

**Actions per license:**

| Status | Available Actions |
|---|---|
| Active | Suspend, Revoke |
| Suspended | Reactivate, Revoke |
| Expired / Revoked | None |

All suspend/reactivate/revoke actions automatically email the customer.

### Manage Machines

Shows every activated server (machine) per license.

**Deactivate** — removes the machine binding. Use this when:
- A customer is moving to a new server
- A customer's old server is decommissioned
- You need to force re-registration

**Send Migration Email** — emails the customer `reregister.php` with
step-by-step instructions for re-binding their license to a new server.

**Typical server migration flow:**
1. Click **Deactivate** on the old machine
2. Click **Send Migration Email** to the customer
3. Customer uploads `reregister.php` to their new server and opens it
4. License auto-registers the new server's fingerprint

---

## rollout-admin.php

Controls which version number WikiHub installs see when they check for updates.

### Current Channel Versions

Three version indicators:
- **Default** — what all standard licenses receive
- **Early Access** — what licenses in the early access list receive
- **GitHub Latest** — the most recent release published on GitHub

### Set Default Channel

Enter a version number (e.g. `1.1.0`) and click **Update Default**.
All non-early-access installs will see this version on their next check (within 1 hour).

### Set Early Access Channel

Same as above but only affects licenses in the early access list.
Useful for beta testing with willing customers before full rollout.

### Early Access License Keys

Lists all keys currently in early access, with the customer email shown alongside each key (looked up from Keygen automatically).

**Find License by Email** — search for a customer's license key by their email address:
1. Type the customer email
2. Click **Search**
3. Found licenses are shown with status — click **Add to Early Access** directly

**Add by License Key** — paste a key directly if you already know it.

**Remove** — removes a key from early access. That install reverts to the default channel on its next version check.

### Roll Out to Everyone

One-click button that sets the **default channel** to the latest GitHub release.
Shows a warning if the default is already at the latest version.

**Typical rollout sequence:**
```
1. Publish release: git tag v1.1.0 && git push --tags
2. GitHub Actions builds and publishes to wikihub-releases
3. In rollout-admin: set Early Access to 1.1.0, add 1-2 test customer keys
4. Wait 1-3 days for feedback
5. Click "Roll Out v1.1.0 to Everyone"
6. All installs see the update on their next check
```

---

## admin.php

Manages which WikiHub domains are authorized to use the shared Google OAuth credentials.

When a customer installs WikiHub, their domain is automatically registered via `register.php`.
That domain must then be added to **Authorized JavaScript Origins** in Google Cloud Console
before Google Sign-In and Drive authentication will work for that install.

**Workflow:**

1. A customer installs WikiHub at `https://wiki.theirdomain.com`
2. Their domain appears as **Pending** in the admin table
3. Go to [Google Cloud Console → Credentials](https://console.cloud.google.com/apis/credentials), edit the relay OAuth client
4. Add `https://wiki.theirdomain.com` under **Authorized JavaScript Origins**
5. Click Save (propagates within 5 minutes)
6. Return to `admin.php` → click **Mark Approved** on that domain row

The **Approved** / **Pending** column tracks which domains have been processed so nothing gets missed.

---

## validate-license.php (Public API)

Called automatically by WikiHub installs — not used directly by Brian.

**Endpoint:** `POST /validate-license.php`
**Body:** `{ key, token, fingerprint }`
**Returns:** `{ valid: bool, detail: string }`

Internally:
1. Validates key + token against Keygen with fingerprint scope
2. If "fingerprint not activated" → auto-registers the machine
3. Re-validates after activation

---

## version.php (Public API)

Called by WikiHub installs to check for updates — not used directly by Brian.

**Endpoint:** `GET /version.php?current=1.0.0&key=LICENSE_KEY`
**Returns:** `{ current, latest, hasUpdate, releaseNotes, publishedAt, assets }`

Internally:
1. Reads `rollout.json` to determine the channel for this license key
2. Checks `version-cache.json` (1hr cache) before hitting GitHub API
3. Returns the version the rollout config says this install should see

---

## Files on the Server

| File | Location | Notes |
|---|---|---|
| All PHP files | `public_html/` | Deployed from `deploy-relay.zip` |
| `.htpasswd` | `public_html/` | Admin credentials — never in ZIP, create manually |
| `rollout.json` | `public_html/` | Blocked from HTTP via `.htaccess`, writable by PHP |
| `version-cache.json` | `public_html/` | Auto-created by `version.php`, no action needed |
| `domains.json` | `~/websites/sGwZF5UX1/` or similar | Auto-created by `register.php` |

---

## Credentials Reference

| Credential | Where Used | Where Stored |
|---|---|---|
| Basic Auth password | All admin pages | `.htpasswd` in `public_html/` |
| `KEYGEN_PRODUCT_TOKEN` | license-admin.php, license-create.php, rollout-admin.php | Hardcoded in PHP files |
| `ZEPTOMAIL_KEY` | license-admin.php (emails) | Hardcoded in PHP files |
| Google OAuth secrets | admin.php / relay.php | Hardcoded in relay.php |
