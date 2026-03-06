<?php
session_start();
/**
 * WikiHub Rollout Admin
 *
 * Access: https://oauth.wpfoss.com/rollout-admin.php
 * Protected by Basic Auth (same .htpasswd as license-admin.php).
 *
 * Features:
 *  - View current default and early access channel versions
 *  - Set default version
 *  - Set early access version
 *  - Add / remove early access license keys
 *  - "Roll out to everyone" — sets default = latest GitHub release
 */

define('ROLLOUT_FILE',       __DIR__ . '/rollout.json');
define('CACHE_FILE',         __DIR__ . '/version-cache.json');
define('GITHUB_REPO',        'Akelo-Shaul/wikihub-releases');
define('KEYGEN_ACCOUNT_ID',  '5fab1a1d-d97d-4ab6-a32c-8cedfdf831ff');
define('KEYGEN_PRODUCT_TOKEN','prod-3b39d9a7fcbf2f19de4c7bcbce51a3510d4d06103f5902812f99dba797e357bfv3');

// ── Basic Auth ────────────────────────────────────────────────────────────────
$htpasswd = __DIR__ . '/.htpasswd';
if (file_exists($htpasswd)) {
    $user = $_SERVER['PHP_AUTH_USER'] ?? '';
    $pass = $_SERVER['PHP_AUTH_PW']   ?? '';
    $lines = file($htpasswd, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $ok = false;
    foreach ($lines as $line) {
        [$u, $hash] = explode(':', $line, 2) + ['', ''];
        if ($u === $user && password_verify($pass, $hash)) { $ok = true; break; }
    }
    if (!$ok) {
        header('WWW-Authenticate: Basic realm="WikiHub Admin"');
        header('HTTP/1.0 401 Unauthorized');
        exit('Unauthorized');
    }
}

// ── Helpers ───────────────────────────────────────────────────────────────────
function loadRollout(): array
{
    if (file_exists(ROLLOUT_FILE)) {
        $data = json_decode(file_get_contents(ROLLOUT_FILE), true);
        if (is_array($data)) return $data;
    }
    return ['channels' => ['default' => '1.0.0', 'early_access' => '1.0.0'], 'early_access_keys' => []];
}

function saveRollout(array $data): void
{
    file_put_contents(ROLLOUT_FILE, json_encode($data, JSON_PRETTY_PRINT));
}

function getLatestGitHubRelease(): ?string
{
    // Check cache first (1hr)
    if (file_exists(CACHE_FILE)) {
        $cache = json_decode(file_get_contents(CACHE_FILE), true) ?? [];
        if (isset($cache['fetched_at']) && (time() - $cache['fetched_at']) < 3600) {
            return $cache['tag'] ?? null;
        }
    }

    $ch = curl_init('https://api.github.com/repos/' . GITHUB_REPO . '/releases/latest');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => [
            'Accept: application/vnd.github+json',
            'User-Agent: WikiHub-Relay/1.0',
        ],
        CURLOPT_TIMEOUT => 10,
    ]);
    $res  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($code === 404) return 'NONE';   // repo exists but no releases published yet
    if ($code !== 200 || !$res) return null;

    $release = json_decode($res, true) ?? [];
    return ltrim($release['tag_name'] ?? '', 'v') ?: null;
}

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function keygenGet(string $path): array
{
    $ch = curl_init('https://api.keygen.sh/v1/accounts/' . KEYGEN_ACCOUNT_ID . $path);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => [
            'Accept: application/vnd.api+json',
            'Authorization: Bearer ' . KEYGEN_PRODUCT_TOKEN,
        ],
        CURLOPT_TIMEOUT => 10,
    ]);
    $res  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'body' => json_decode($res ?: '{}', true) ?? []];
}

// Search Keygen licenses by metadata.email, return array of {key, id, email, status}
function searchLicensesByEmail(string $email): array
{
    $result = keygenGet('/licenses?limit=100');
    $found  = [];
    foreach ($result['body']['data'] ?? [] as $lic) {
        $meta = $lic['attributes']['metadata'] ?? [];
        if (strtolower($meta['email'] ?? '') === strtolower($email)) {
            $found[] = [
                'id'     => $lic['id'],
                'key'    => $lic['attributes']['key']    ?? '',
                'email'  => $meta['email']               ?? '',
                'domain' => $meta['domain']              ?? '',
                'status' => $lic['attributes']['status'] ?? 'unknown',
            ];
        }
    }
    return $found;
}

// Build email map for all licenses (id => email) — used to annotate early access list
function buildEmailMap(): array
{
    $result = keygenGet('/licenses?limit=100');
    $map    = [];
    foreach ($result['body']['data'] ?? [] as $lic) {
        $key   = $lic['attributes']['key']                ?? '';
        $email = $lic['attributes']['metadata']['email'] ?? '';
        if ($key) $map[$key] = $email;
    }
    return $map;
}

// ── JSON endpoint for AJAX email search ──────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'search_json') {
    $email    = trim($_GET['email'] ?? '');
    $rollout  = loadRollout();
    $earlyKeys = $rollout['early_access_keys'] ?? [];
    $results  = $email ? searchLicensesByEmail($email) : [];
    header('Content-Type: application/json');
    echo json_encode(['results' => $results, 'earlyKeys' => $earlyKeys]);
    exit;
}

// ── Process POST actions ──────────────────────────────────────────────────────
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action  = $_POST['action']  ?? '';
    $rollout = loadRollout();

    if ($action === 'set_default') {
        $v = trim($_POST['version'] ?? '');
        if ($v) {
            $rollout['channels']['default'] = $v;
            saveRollout($rollout);
            $_SESSION['flash'] = ['type' => 'success', 'msg' => "Default channel set to v{$v}."];
        }

    } elseif ($action === 'set_early_access') {
        $v = trim($_POST['version'] ?? '');
        if ($v) {
            $rollout['channels']['early_access'] = $v;
            saveRollout($rollout);
            $_SESSION['flash'] = ['type' => 'success', 'msg' => "Early access channel set to v{$v}."];
        }

    } elseif ($action === 'rollout_everyone') {
        $latest = getLatestGitHubRelease();
        if ($latest) {
            $rollout['channels']['default'] = $latest;
            saveRollout($rollout);
            $_SESSION['flash'] = ['type' => 'success', 'msg' => "Rolled out v{$latest} to everyone (default channel updated)."];
        } else {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Could not fetch latest release from GitHub. Try again.'];
        }

    } elseif ($action === 'add_early_key') {
        $key = trim($_POST['key'] ?? '');
        if ($key) {
            $keys = $rollout['early_access_keys'] ?? [];
            if (!in_array($key, $keys, true)) {
                $keys[] = $key;
                $rollout['early_access_keys'] = array_values($keys);
                saveRollout($rollout);
                $_SESSION['flash'] = ['type' => 'success', 'msg' => "Key added to early access."];
            } else {
                $_SESSION['flash'] = ['type' => 'info', 'msg' => "Key is already in early access."];
            }
        }

    } elseif ($action === 'remove_early_key') {
        $key = trim($_POST['key'] ?? '');
        if ($key) {
            $keys = array_values(array_filter(
                $rollout['early_access_keys'] ?? [],
                fn($k) => $k !== $key
            ));
            $rollout['early_access_keys'] = $keys;
            saveRollout($rollout);
            $_SESSION['flash'] = ['type' => 'success', 'msg' => "Key removed from early access."];
        }
    }

    header('Location: rollout-admin.php');
    exit;
}

// ── Load current state ────────────────────────────────────────────────────────
$rollout       = loadRollout();
$defaultVer    = $rollout['channels']['default']      ?? '1.0.0';
$earlyVer      = $rollout['channels']['early_access'] ?? '1.0.0';
$earlyKeys     = $rollout['early_access_keys']         ?? [];
$latestRelease = getLatestGitHubRelease();

// Annotate early access keys with emails
$emailMap      = !empty($earlyKeys) ? buildEmailMap() : [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>WikiHub — Rollout Admin</title>
<style>
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: system-ui, -apple-system, sans-serif; background: #f3f4f6;
       min-height: 100vh; padding: 2rem 1rem; color: #111; }
.wrap { max-width: 760px; margin: 0 auto; }
h1 { font-size: 1.4rem; font-weight: 800; }
.sub { color: #6b7280; font-size: .85rem; margin-bottom: 1.5rem; }
.page-header { display:flex; justify-content:space-between; align-items:center; margin-bottom:.2rem; flex-wrap:wrap; gap:.75rem; }
.nav { display:flex; gap:.5rem; flex-wrap:wrap; }
.nav a { font-size:.82rem; color:#6366f1; text-decoration:none; padding:.3rem .75rem;
         border:1px solid #c7d2fe; border-radius:6px; background:#eef2ff; }
.nav a:hover { background:#e0e7ff; }
.nav a.active { background:#6366f1; color:#fff; border-color:#6366f1; pointer-events:none; }
.card { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px;
        padding: 1.5rem; margin-bottom: 1.5rem; }
.card h2 { font-size: 1rem; font-weight: 700; margin-bottom: 1rem; }
.row { display: flex; gap: .75rem; align-items: flex-end; margin-bottom: .75rem; flex-wrap: wrap; }
label { font-size: .75rem; font-weight: 700; color: #6b7280; text-transform: uppercase;
        letter-spacing: .04em; display: block; margin-bottom: .3rem; }
input[type=text] { border: 1px solid #d1d5db; border-radius: 7px; padding: .45rem .75rem;
                   font-size: .88rem; color: #111; outline: none; }
input[type=text]:focus { border-color: #6366f1; box-shadow: 0 0 0 2px #e0e7ff; }
.btn { padding: .45rem 1.1rem; border: none; border-radius: 7px; font-size: .85rem;
       font-weight: 700; cursor: pointer; }
.btn-primary  { background: #6366f1; color: #fff; }
.btn-primary:hover  { background: #4f46e5; }
.btn-danger   { background: #ef4444; color: #fff; }
.btn-danger:hover   { background: #dc2626; }
.btn-success  { background: #16a34a; color: #fff; font-size: .95rem; padding: .6rem 1.5rem; width: 100%; }
.btn-success:hover  { background: #15803d; }
.badge { display: inline-block; padding: .2rem .55rem; border-radius: 99px; font-size: .72rem;
         font-weight: 700; letter-spacing: .04em; }
.badge-green  { background: #dcfce7; color: #15803d; }
.badge-purple { background: #ede9fe; color: #6d28d9; }
.badge-gray   { background: #f3f4f6; color: #6b7280; }
.version-display { font-family: monospace; font-size: 1rem; font-weight: 700;
                   color: #111; margin-bottom: .15rem; }
.hint { font-size: .78rem; color: #6b7280; margin-top: .25rem; }
.flash-success { background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 8px;
                 padding: .75rem 1rem; color: #166534; font-size: .85rem; margin-bottom: 1rem; }
.flash-error   { background: #fef2f2; border: 1px solid #fecaca; border-radius: 8px;
                 padding: .75rem 1rem; color: #b91c1c; font-size: .85rem; margin-bottom: 1rem; }
.flash-info    { background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 8px;
                 padding: .75rem 1rem; color: #1d4ed8; font-size: .85rem; margin-bottom: 1rem; }
.keys-list { list-style: none; }
.keys-list li { display: flex; justify-content: space-between; align-items: center;
                padding: .5rem .75rem; border: 1px solid #e5e7eb; border-radius: 7px;
                margin-bottom: .4rem; font-family: monospace; font-size: .8rem; background: #fafafa; }
.keys-list li:empty { display: none; }
.empty-hint { color: #9ca3af; font-size: .82rem; font-style: italic; }
.rollout-box { background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 10px; padding: 1.25rem; }
.rollout-box p { font-size: .85rem; color: #15803d; margin-bottom: 1rem; }
.rollout-box .latest { font-family: monospace; font-weight: 700; }
.warn-box { background: #fff7ed; border: 1px solid #fed7aa; border-radius: 8px;
            padding: .75rem 1rem; color: #9a3412; font-size: .82rem; margin-bottom: 1rem; }
</style>
</head>
<body>
<div class="wrap">
  <div class="page-header">
    <h1>WikiHub — Rollout Admin</h1>
    <nav class="nav">
      <a href="license-admin.php">Licenses</a>
      <a href="rollout-admin.php" class="active">Rollout</a>
      <a href="admin.php">Google Admin</a>
    </nav>
  </div>
  <p class="sub">Manage which version each install receives on its next update check.</p>

  <?php if ($flash): ?>
  <div class="flash-<?= h($flash['type']) ?>"><?= h($flash['msg']) ?></div>
  <?php endif; ?>

  <!-- ── Current State ──────────────────────────────────────────────── -->
  <div class="card">
    <h2>Current Channel Versions</h2>
    <div style="display:flex;gap:2rem;flex-wrap:wrap;">
      <div>
        <div style="margin-bottom:.2rem"><span class="badge badge-green">Default</span></div>
        <div class="version-display">v<?= h($defaultVer) ?></div>
        <div class="hint">All licensed installs receive this version.</div>
      </div>
      <div>
        <div style="margin-bottom:.2rem"><span class="badge badge-purple">Early Access</span></div>
        <div class="version-display">v<?= h($earlyVer) ?></div>
        <div class="hint">Keys in the early access list receive this version.</div>
      </div>
      <div>
        <div style="margin-bottom:.2rem"><span class="badge badge-gray">GitHub Latest</span></div>
        <div class="version-display"><?= $latestRelease ? 'v' . h($latestRelease) : '<span style="color:#9ca3af;font-size:.85rem">unavailable</span>' ?></div>
        <div class="hint">Most recent published release.</div>
      </div>
    </div>
  </div>

  <!-- ── Set Default Channel ───────────────────────────────────────── -->
  <div class="card">
    <h2>Set Default Channel</h2>
    <form method="post">
      <input type="hidden" name="action" value="set_default">
      <div class="row">
        <div>
          <label for="def-ver">Version</label>
          <input type="text" id="def-ver" name="version" value="<?= h($defaultVer) ?>"
                 placeholder="e.g. 1.1.0" style="width:160px">
        </div>
        <button type="submit" class="btn btn-primary">Update Default</button>
      </div>
      <div class="hint">All installs not in the early access list will receive this version.</div>
    </form>
  </div>

  <!-- ── Set Early Access Channel ─────────────────────────────────── -->
  <div class="card">
    <h2>Set Early Access Channel</h2>
    <form method="post">
      <input type="hidden" name="action" value="set_early_access">
      <div class="row">
        <div>
          <label for="ea-ver">Version</label>
          <input type="text" id="ea-ver" name="version" value="<?= h($earlyVer) ?>"
                 placeholder="e.g. 1.2.0-beta" style="width:160px">
        </div>
        <button type="submit" class="btn btn-primary">Update Early Access</button>
      </div>
      <div class="hint">Only installs with a key in the early access list will receive this version.</div>
    </form>
  </div>

  <!-- ── Early Access Keys ─────────────────────────────────────────── -->
  <div class="card">
    <h2>Early Access License Keys</h2>

    <?php if (empty($earlyKeys)): ?>
      <p class="empty-hint">No keys in early access. Add a license key below.</p>
    <?php else: ?>
      <ul class="keys-list">
        <?php foreach ($earlyKeys as $k): ?>
        <li>
          <span>
            <span style="font-family:monospace"><?= h($k) ?></span>
            <?php if (!empty($emailMap[$k])): ?>
              <span style="font-family:sans-serif;font-size:.72rem;color:#6b7280;margin-left:.5rem">
                — <?= h($emailMap[$k]) ?>
              </span>
            <?php endif; ?>
          </span>
          <form method="post" style="margin:0">
            <input type="hidden" name="action" value="remove_early_key">
            <input type="hidden" name="key" value="<?= h($k) ?>">
            <button type="submit" class="btn btn-danger" style="padding:.25rem .7rem;font-size:.75rem"
                    onclick="return confirm('Remove this key from early access?')">Remove</button>
          </form>
        </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <!-- Find by email (AJAX) -->
    <div style="margin-top:1.25rem;padding-top:1.25rem;border-top:1px solid #e5e7eb">
      <p style="font-size:.8rem;font-weight:700;color:#6b7280;text-transform:uppercase;letter-spacing:.04em;margin-bottom:.6rem">
        Find License by Email
      </p>
      <div class="row">
        <div>
          <label for="srch-email">Customer Email</label>
          <input type="text" id="srch-email"
                 placeholder="customer@example.com" style="width:260px">
        </div>
        <button type="button" class="btn btn-primary" onclick="searchByEmail()">Search</button>
        <a href="#" id="srch-clear"
           style="font-size:.8rem;color:#6b7280;align-self:flex-end;padding:.45rem 0;line-height:1;display:none"
           onclick="clearSearch();return false">Clear</a>
      </div>
      <div id="srch-results"></div>
    </div>

    <!-- Add by key directly -->
    <div style="margin-top:1.25rem;padding-top:1.25rem;border-top:1px solid #e5e7eb">
      <p style="font-size:.8rem;font-weight:700;color:#6b7280;text-transform:uppercase;letter-spacing:.04em;margin-bottom:.6rem">
        Add by License Key
      </p>
      <form method="post">
        <input type="hidden" name="action" value="add_early_key">
        <div class="row">
          <div>
            <label for="ea-key">License Key</label>
            <input type="text" id="ea-key" name="key" placeholder="C1B6DE-39A6E3-..." style="width:280px">
          </div>
          <button type="submit" class="btn btn-primary">Add to Early Access</button>
        </div>
      </form>
    </div>
  </div>

  <!-- ── Roll Out to Everyone ───────────────────────────────────────── -->
  <div class="card">
    <h2>Roll Out to Everyone</h2>
    <div class="rollout-box">
      <?php if ($latestRelease && $latestRelease !== 'NONE'): ?>
      <p>This will set the <strong>default channel</strong> to
         <span class="latest">v<?= h($latestRelease) ?></span> —
         the latest release on GitHub. All installs will receive the update
         on their next version check (within 1 hour).</p>
      <?php if ($latestRelease === $defaultVer): ?>
      <div class="warn-box">Default channel is already at v<?= h($latestRelease) ?>. No change needed.</div>
      <?php else: ?>
      <form method="post" onsubmit="return confirm('Set default channel to v<?= h($latestRelease) ?> for all installs?')">
        <input type="hidden" name="action" value="rollout_everyone">
        <button type="submit" class="btn btn-success">Roll Out v<?= h($latestRelease) ?> to Everyone</button>
      </form>
      <?php endif; ?>
      <?php elseif ($latestRelease === 'NONE'): ?>
      <p style="color:#92400e">No releases have been published yet on <strong>wikihub-releases</strong>.<br>
         Push a version tag from the source repo to create the first release:</p>
      <pre style="background:#fef3c7;border:1px solid #fde68a;border-radius:6px;padding:.75rem 1rem;
                  font-size:.82rem;margin-top:.6rem;color:#78350f;overflow-x:auto">git tag v1.0.0
git push --tags</pre>
      <p style="font-size:.78rem;color:#92400e;margin-top:.5rem">
        GitHub Actions will build and publish the release automatically.
        This section will show the rollout button once the first release exists.
      </p>
      <?php else: ?>
      <p style="color:#9a3412">Could not fetch latest release from GitHub. Check your connection.</p>
      <?php endif; ?>
    </div>
  </div>

</div>
<script>
function searchByEmail() {
  var email = document.getElementById('srch-email').value.trim();
  var out   = document.getElementById('srch-results');
  if (!email) { out.innerHTML = ''; return; }

  out.innerHTML = '<p style="font-size:.82rem;color:#9ca3af;margin-top:.75rem">Searching…</p>';
  document.getElementById('srch-clear').style.display = 'inline';

  fetch('rollout-admin.php?action=search_json&email=' + encodeURIComponent(email))
    .then(function(r) { return r.json(); })
    .then(function(data) {
      var results   = data.results   || [];
      var earlyKeys = data.earlyKeys || [];

      if (results.length === 0) {
        out.innerHTML = '<p style="font-size:.82rem;color:#9ca3af;margin-top:.75rem;font-style:italic">'
          + 'No license found for \u201c' + escHtml(email) + '\u201d.</p>';
        return;
      }

      var html = '';
      results.forEach(function(r) {
        var inEA = earlyKeys.indexOf(r.key) !== -1;
        var color = r.status.toLowerCase() === 'active' ? '#15803d' : '#b91c1c';
        var action = inEA
          ? '<span style="font-size:.78rem;color:#15803d;font-weight:700">Already in early access</span>'
          : '<form method="post" style="margin:0">'
              + '<input type="hidden" name="action" value="add_early_key">'
              + '<input type="hidden" name="key" value="' + escHtml(r.key) + '">'
              + '<button type="submit" class="btn btn-primary" style="font-size:.8rem;padding:.3rem .8rem">'
              + 'Add to Early Access</button></form>';

        html += '<div style="display:flex;align-items:center;justify-content:space-between;'
          + 'margin-top:.75rem;padding:.6rem .75rem;background:#f9fafb;'
          + 'border:1px solid #e5e7eb;border-radius:7px;gap:1rem;flex-wrap:wrap">'
          + '<div>'
          + '<div style="font-family:monospace;font-size:.82rem">' + escHtml(r.key) + '</div>'
          + '<div style="font-size:.75rem;color:#6b7280;margin-top:.15rem">'
          + escHtml(r.email)
          + (r.domain ? ' &bull; ' + escHtml(r.domain) : '')
          + ' &bull; <span style="color:' + color + '">'
          + escHtml(r.status.charAt(0).toUpperCase() + r.status.slice(1).toLowerCase())
          + '</span></div></div>'
          + action + '</div>';
      });
      out.innerHTML = html;
    })
    .catch(function() {
      out.innerHTML = '<p style="font-size:.82rem;color:#b91c1c;margin-top:.75rem">Search failed. Try again.</p>';
    });
}

function clearSearch() {
  document.getElementById('srch-email').value = '';
  document.getElementById('srch-results').innerHTML = '';
  document.getElementById('srch-clear').style.display = 'none';
}

function escHtml(s) {
  return String(s)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

document.getElementById('srch-email').addEventListener('keydown', function(e) {
  if (e.key === 'Enter') { e.preventDefault(); searchByEmail(); }
});
</script>
</body>
</html>
