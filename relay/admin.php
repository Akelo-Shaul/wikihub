<?php
/**
 * WikiHub OAuth Admin Dashboard
 *
 * Access: https://oauth.wpfoss.com/admin.php
 * Protected by PHP-level Basic Auth reading credentials from .htpasswd.
 * (browser shows a native username/password prompt — no custom login page needed)
 */

// ── PHP-level Basic Auth ──────────────────────────────────────────────────────
// Works regardless of Apache AllowOverride / .htaccess configuration.
$htpasswdPath = __DIR__ . '/.htpasswd';
if (!file_exists($htpasswdPath)) {
    header('HTTP/1.1 503 Service Unavailable');
    exit('Admin access is not configured. Upload .htpasswd to the relay directory.');
}

$authUser = $_SERVER['PHP_AUTH_USER'] ?? '';
$authPass = $_SERVER['PHP_AUTH_PW'] ?? '';
$authorized = false;

foreach (file($htpasswdPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    if ($line === '' || $line[0] === '#') continue;
    [$htUser, $htHash] = array_pad(explode(':', $line, 2), 2, '');
    if ($htUser === $authUser && password_verify($authPass, $htHash)) {
        $authorized = true;
        break;
    }
}

if (!$authorized) {
    header('WWW-Authenticate: Basic realm="WikiHub OAuth Admin"');
    header('HTTP/1.1 401 Unauthorized');
    exit;
}
// ─────────────────────────────────────────────────────────────────────────────

// domains.json lives one level above public_html — not accessible via HTTP
define('DOMAINS_FILE', dirname(__DIR__) . '/domains.json');

$domains = file_exists(DOMAINS_FILE)
    ? (json_decode(file_get_contents(DOMAINS_FILE), true) ?? [])
    : [];

// Handle approve / unapprove POST action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'], $_POST['index'])) {
    $i = (int) $_POST['index'];
    if (array_key_exists($i, $domains)) {
        $domains[$i]['approved'] = $_POST['action'] === 'approve';
        file_put_contents(DOMAINS_FILE, json_encode($domains, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }
    header('Location: admin.php');
    exit;
}

$pending  = array_filter($domains, fn($d) => !$d['approved']);
$approved = array_filter($domains, fn($d) =>  $d['approved']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>WikiHub — Google Admin</title>
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: system-ui, -apple-system, sans-serif; background: #f3f4f6;
           min-height: 100vh; padding: 2rem 1rem; }
    .wrap { max-width: 820px; margin: 0 auto; }
    h1 { font-size: 1.5rem; font-weight: 800; color: #111; }
    .page-header { display:flex; justify-content:space-between; align-items:center; margin-bottom:1rem; flex-wrap:wrap; gap:.75rem; }
    .nav { display:flex; gap:.5rem; flex-wrap:wrap; }
    .nav a { font-size:.82rem; color:#6366f1; text-decoration:none; padding:.3rem .75rem;
             border:1px solid #c7d2fe; border-radius:6px; background:#eef2ff; }
    .nav a:hover { background:#e0e7ff; }
    .nav a.active { background:#6366f1; color:#fff; border-color:#6366f1; pointer-events:none; }
    h2 { font-size: .85rem; font-weight: 700; color: #6b7280; text-transform: uppercase;
         letter-spacing: .06em; margin: 1.5rem 0 .75rem; }
    .info { background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 8px;
            padding: .75rem 1rem; font-size: .82rem; color: #1e40af; margin: 1rem 0; }
    .info a { color: #2563eb; }
    table { width: 100%; border-collapse: collapse; background: #fff;
            border-radius: 8px; overflow: hidden; border: 1px solid #e5e7eb; }
    th, td { text-align: left; padding: .6rem .9rem; font-size: .85rem; }
    th { background: #f9fafb; color: #6b7280; font-size: .75rem; font-weight: 700;
         text-transform: uppercase; letter-spacing: .05em; border-bottom: 1px solid #e5e7eb; }
    td { border-bottom: 1px solid #f3f4f6; }
    tr:last-child td { border-bottom: none; }
    .badge { display: inline-block; padding: .15rem .55rem; border-radius: 4px;
             font-size: .72rem; font-weight: 700; }
    .pending  { background: #fef3c7; color: #92400e; }
    .approved { background: #d1fae5; color: #065f46; }
    .empty { color: #9ca3af; font-style: italic; padding: 1rem .9rem; }
    button { padding: .3rem .75rem; border: none; border-radius: 5px;
             cursor: pointer; font-size: .78rem; font-weight: 600; }
    .btn-approve   { background: #16a34a; color: #fff; }
    .btn-unapprove { background: #e5e7eb; color: #374151; }
    .btn-approve:hover   { background: #15803d; }
    .btn-unapprove:hover { background: #d1d5db; }
    .count { font-size: .75rem; color: #9ca3af; margin-left: .4rem; font-weight: 400; }
  </style>
</head>
<body>
<div class="wrap">
  <div class="page-header">
    <h1>WikiHub — Google Admin</h1>
    <nav class="nav">
      <a href="license-admin.php">Licenses</a>
      <a href="rollout-admin.php">Rollout</a>
      <a href="admin.php" class="active">Google Admin</a>
    </nav>
  </div>

  <div class="info">
    Domains marked <strong>Pending</strong> need to be added to
    <strong>Authorized JavaScript Origins</strong> in
    <a href="https://console.cloud.google.com/apis/credentials" target="_blank">Google Cloud Console</a>
    before Drive authentication will work for that install.
    After adding, click <strong>Mark Approved</strong> to track completion.
  </div>

  <h2>Pending <span class="count">(<?= count($pending) ?>)</span></h2>
  <table>
    <tr><th>Domain</th><th>Registered</th><th>Status</th><th>Action</th></tr>
    <?php if ($pending): ?>
      <?php foreach ($pending as $i => $d): ?>
      <tr>
        <td><?= htmlspecialchars($d['domain'], ENT_QUOTES) ?></td>
        <td><?= htmlspecialchars(substr($d['registered_at'], 0, 10)) ?></td>
        <td><span class="badge pending">Pending</span></td>
        <td>
          <form method="post" style="display:inline">
            <input type="hidden" name="index" value="<?= $i ?>">
            <button name="action" value="approve" class="btn-approve">Mark Approved</button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
    <?php else: ?>
      <tr><td colspan="4" class="empty">No pending domains — all caught up!</td></tr>
    <?php endif; ?>
  </table>

  <h2>Approved <span class="count">(<?= count($approved) ?>)</span></h2>
  <table>
    <tr><th>Domain</th><th>Registered</th><th>Status</th><th>Action</th></tr>
    <?php if ($approved): ?>
      <?php foreach ($approved as $i => $d): ?>
      <tr>
        <td><?= htmlspecialchars($d['domain'], ENT_QUOTES) ?></td>
        <td><?= htmlspecialchars(substr($d['registered_at'], 0, 10)) ?></td>
        <td><span class="badge approved">Approved</span></td>
        <td>
          <form method="post" style="display:inline">
            <input type="hidden" name="index" value="<?= $i ?>">
            <button name="action" value="unapprove" class="btn-unapprove">Unapprove</button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
    <?php else: ?>
      <tr><td colspan="4" class="empty">No approved domains yet.</td></tr>
    <?php endif; ?>
  </table>

</div>
</body>
</html>
