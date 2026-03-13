<?php
/**
 * WikiHub OAuth Admin Dashboard
 *
 * Access: https://oauth.wpfoss.com/admin.php
 * Protected by session auth (admin-login.php).
 */

require_once __DIR__ . '/auth-check.php';

// domains.json lives one level above public_html — not accessible via HTTP
define('DOMAINS_FILE', dirname(__DIR__) . '/domains.json');

$domains = file_exists(DOMAINS_FILE)
    ? (json_decode(file_get_contents(DOMAINS_FILE), true) ?? [])
    : [];

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        // Manually add a domain
        $newDomain = trim($_POST['domain'] ?? '');
        if ($newDomain && filter_var($newDomain, FILTER_VALIDATE_URL)) {
            $already = array_filter($domains, fn($d) => $d['domain'] === $newDomain);
            if (!$already) {
                $domains[] = [
                    'domain'        => $newDomain,
                    'registered_at' => date('c'),
                    'approved'      => false,
                ];
                file_put_contents(DOMAINS_FILE, json_encode($domains, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            }
        }
    } elseif (isset($_POST['index'])) {
        $i = (int) $_POST['index'];
        if ($action === 'delete') {
            array_splice($domains, $i, 1);
            file_put_contents(DOMAINS_FILE, json_encode(array_values($domains), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } elseif (array_key_exists($i, $domains)) {
            $domains[$i]['approved'] = $action === 'approve';
            file_put_contents(DOMAINS_FILE, json_encode($domains, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        }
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
    body { font-family: system-ui, -apple-system, sans-serif; background: #f3f4f6; min-height: 100vh; }
    .wrap { max-width: 820px; margin: 0 auto; padding: 1.5rem 1rem; }
    h1 { font-size: 1.5rem; font-weight: 800; color: #111; }
    .nav-bar { background:#fff; border-bottom:1px solid #e5e7eb; padding:0 1rem; display:flex; align-items:stretch; justify-content:space-between; position:sticky; top:0; z-index:50; }
    .nav-sections { display:flex; align-items:stretch; }
    .nav-section-tab { display:flex; align-items:center; padding:.65rem 1rem; font-size:.82rem; font-weight:600; color:#6b7280; text-decoration:none; border-bottom:2px solid transparent; white-space:nowrap; }
    .nav-section-tab:hover { color:#111; background:#f9fafb; }
    .nav-section-tab.active { color:#4f46e5; border-bottom-color:#4f46e5; }
    .nav-divider-v { width:1px; background:#e5e7eb; margin:.4rem 0; }
    .nav-right { display:flex; align-items:center; gap:.1rem; }
    .nav-right a { font-size:.79rem; color:#6b7280; text-decoration:none; padding:.65rem .7rem; border-bottom:2px solid transparent; }
    .nav-right a:hover { color:#111; background:#f9fafb; }
    .nav-right a.active { color:#4f46e5; border-bottom-color:#4f46e5; }
    .nav-sub-bar { background:#f9fafb; border-bottom:1px solid #e5e7eb; padding:0 1rem; display:flex; align-items:stretch; }
    .nav-sub-bar a { font-size:.79rem; color:#6b7280; text-decoration:none; padding:.4rem .85rem; border-bottom:2px solid transparent; display:flex; align-items:center; }
    .nav-sub-bar a:hover { color:#374151; }
    .nav-sub-bar a.active { color:#4f46e5; border-bottom-color:#4f46e5; font-weight:600; }
    .avatar-wrap { position:relative; display:flex; align-items:center; padding:.5rem 0; }
    .avatar-btn { width:28px; height:28px; border-radius:50%; background:#4f46e5; color:#fff; border:none; cursor:pointer; font-size:.65rem; font-weight:800; display:inline-flex; align-items:center; justify-content:center; }
    .avatar-menu { display:none; position:absolute; right:0; top:calc(100% + 6px); background:#fff; border:1px solid #e5e7eb; border-radius:10px; padding:1rem; box-shadow:0 4px 20px rgba(0,0,0,.1); min-width:140px; text-align:center; z-index:100; }
    .avatar-menu-avatar { width:40px; height:40px; border-radius:50%; background:#4f46e5; color:#fff; font-size:.85rem; font-weight:800; display:flex; align-items:center; justify-content:center; margin:0 auto .5rem; }
    .avatar-menu-name { font-size:.82rem; font-weight:600; color:#111; margin-bottom:.75rem; }
    .avatar-menu-logout { display:block; font-size:.79rem; color:#dc2626; background:#fef2f2; border:1px solid #fecaca; border-radius:6px; padding:.3rem .7rem; text-decoration:none; }
    .avatar-menu-logout:hover { background:#fee2e2; }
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
    .admin-tag { font-size: .72rem; color: #9ca3af; }
    .btn-delete { background: #fee2e2; color: #dc2626; margin-left: .3rem; }
    .btn-delete:hover { background: #fecaca; }
    .add-form { display:flex; gap:.5rem; margin-bottom:1.25rem; }
    .add-form input { flex:1; padding:.4rem .75rem; border:1px solid #d1d5db; border-radius:6px; font-size:.85rem; }
    .add-form input:focus { outline:none; border-color:#6366f1; box-shadow:0 0 0 2px rgba(99,102,241,.15); }
    .btn-add { background:#4f46e5; color:#fff; white-space:nowrap; }
    .btn-add:hover { background:#4338ca; }
  </style>
</head>
<body>
<?php $initials = strtoupper(substr($currentAdmin['username'], 0, 2)); ?>
<nav class="nav-bar">
  <div class="nav-sections">
    <a href="license-admin.php" class="nav-section-tab active">Self-Hosted</a>
    <div class="nav-divider-v"></div>
    <a href="saas-admin.php" class="nav-section-tab">SaaS</a>
  </div>
  <div class="nav-right">
    <a href="audit-log.php">Audit Log</a>
    <a href="admins.php">Manage Admins</a>
    <div class="avatar-wrap">
      <button class="avatar-btn" id="avatar-btn" onclick="toggleAvatar()" type="button"><?= htmlspecialchars($initials, ENT_QUOTES) ?></button>
      <div class="avatar-menu" id="avatar-menu">
        <div class="avatar-menu-avatar"><?= htmlspecialchars($initials, ENT_QUOTES) ?></div>
        <div class="avatar-menu-name"><?= htmlspecialchars($currentAdmin['username'], ENT_QUOTES) ?></div>
        <a href="logout.php" class="avatar-menu-logout">Logout</a>
      </div>
    </div>
  </div>
</nav>
<nav class="nav-sub-bar">
  <a href="license-admin.php">Licenses</a>
  <a href="rollout-admin.php">Rollout</a>
  <a href="admin.php" class="active">Google Admin</a>
</nav>
<div class="wrap">

  <div class="info">
    Domains marked <strong>Pending</strong> need to be added to
    <strong>Authorized JavaScript Origins</strong> in
    <a href="https://console.cloud.google.com/apis/credentials" target="_blank">Google Cloud Console</a>
    before Drive authentication will work for that install.
    After adding, click <strong>Mark Approved</strong> to track completion.
  </div>

  <form method="post" class="add-form">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES) ?>">
    <input type="url" name="domain" placeholder="https://wiki.example.com" required>
    <button name="action" value="add" class="btn-add">+ Add Domain Manually</button>
  </form>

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
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES) ?>">
            <input type="hidden" name="index" value="<?= $i ?>">
            <button name="action" value="approve" class="btn-approve">Mark Approved</button>
            <button name="action" value="delete" class="btn-delete" onclick="return confirm('Remove this domain?')">Delete</button>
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
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES) ?>">
            <input type="hidden" name="index" value="<?= $i ?>">
            <button name="action" value="unapprove" class="btn-unapprove">Unapprove</button>
            <button name="action" value="delete" class="btn-delete" onclick="return confirm('Remove this domain?')">Delete</button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
    <?php else: ?>
      <tr><td colspan="4" class="empty">No approved domains yet.</td></tr>
    <?php endif; ?>
  </table>

</div>
<script>
function toggleAvatar() {
    const m = document.getElementById('avatar-menu');
    m.style.display = m.style.display === 'block' ? 'none' : 'block';
}
document.addEventListener('click', function(e) {
    const btn = document.getElementById('avatar-btn');
    const menu = document.getElementById('avatar-menu');
    if (btn && !btn.contains(e.target)) menu.style.display = 'none';
});
</script>
</body>
</html>
