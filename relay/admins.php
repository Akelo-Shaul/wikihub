<?php
/**
 * WikiHub Relay — Admin Account Management
 *
 * Access: https://oauth.wpfoss.com/admins.php
 * Protected by session auth (admin-login.php).
 */

require_once __DIR__ . '/auth-check.php';

$flash = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_admin') {
        $newUser  = trim($_POST['new_username'] ?? '');
        $newEmail = trim($_POST['new_email']    ?? '');
        $newPass  = $_POST['new_password']      ?? '';

        if (!$newUser || !$newEmail || strlen($newPass) < 8 || !filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
            $flash = 'error:All fields required. Password min 8 chars. Valid email required.';
        } else {
            try {
                $hash = password_hash($newPass, PASSWORD_BCRYPT);
                $pdo->prepare('INSERT INTO admins (username, email, password_hash) VALUES (?, ?, ?)')->execute([$newUser, $newEmail, $hash]);
                auditLog($pdo, $currentAdmin['id'], $currentAdmin['username'], 'add_admin', 'admin', $newUser, $newEmail);
                $flash = 'success:Admin account created for ' . htmlspecialchars($newUser, ENT_QUOTES) . '.';
            } catch (PDOException) {
                $flash = 'error:Username already exists.';
            }
        }
        header('Location: admins.php' . ($flash ? '?flash=' . urlencode($flash) : ''));
        exit;
    }

    if ($action === 'toggle_admin') {
        $toggleId = (int) ($_POST['admin_id'] ?? 0);
        $enable   = (int) ($_POST['enable']   ?? 0);
        if ($toggleId && $toggleId !== $currentAdmin['id']) {
            $pdo->prepare('UPDATE admins SET is_active = ? WHERE id = ?')->execute([$enable, $toggleId]);
            $row = $pdo->prepare('SELECT username, email FROM admins WHERE id = ?');
            $row->execute([$toggleId]);
            $a = $row->fetch();
            auditLog($pdo, $currentAdmin['id'], $currentAdmin['username'],
                $enable ? 'enable_admin' : 'disable_admin', 'admin', $a['username'] ?? '', $a['email'] ?? '');
            $flash = 'success:Admin ' . ($enable ? 'enabled' : 'disabled') . '.';
        } else {
            $flash = 'error:You cannot disable your own account.';
        }
        header('Location: admins.php' . ($flash ? '?flash=' . urlencode($flash) : ''));
        exit;
    }

    if ($action === 'reset_password') {
        $adminId  = (int) ($_POST['admin_id'] ?? 0);
        $newPass  = $_POST['new_password'] ?? '';
        if ($adminId && strlen($newPass) >= 8) {
            $hash = password_hash($newPass, PASSWORD_BCRYPT);
            $pdo->prepare('UPDATE admins SET password_hash = ? WHERE id = ?')->execute([$hash, $adminId]);
            $row = $pdo->prepare('SELECT username, email FROM admins WHERE id = ?');
            $row->execute([$adminId]);
            $a = $row->fetch();
            auditLog($pdo, $currentAdmin['id'], $currentAdmin['username'], 'reset_password', 'admin', $a['username'] ?? '', $a['email'] ?? '');
            $flash = 'success:Password updated for ' . htmlspecialchars($a['username'] ?? '', ENT_QUOTES) . '.';
        } else {
            $flash = 'error:Password must be at least 8 characters.';
        }
        header('Location: admins.php' . ($flash ? '?flash=' . urlencode($flash) : ''));
        exit;
    }
}

$admins = $pdo->query('SELECT id, username, email, is_active, created_at, last_login_at FROM admins ORDER BY id')->fetchAll();

if (!$flash && isset($_GET['flash'])) $flash = $_GET['flash'];
[$flashType, $flashMsg] = array_pad(explode(':', $flash, 2), 2, '');

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>WikiHub — Manage Admins</title>
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: system-ui, -apple-system, sans-serif; background: #f3f4f6; min-height: 100vh; }
    .wrap { max-width: 820px; margin: 0 auto; padding: 1.5rem 1rem; }
    h1 { font-size: 1.5rem; font-weight: 800; color: #111; margin-bottom: 1.5rem; }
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
    .avatar-wrap { position:relative; display:flex; align-items:center; padding:.5rem 0; }
    .avatar-btn { width:28px; height:28px; border-radius:50%; background:#4f46e5; color:#fff; border:none; cursor:pointer; font-size:.65rem; font-weight:800; display:inline-flex; align-items:center; justify-content:center; }
    .avatar-menu { display:none; position:absolute; right:0; top:calc(100% + 6px); background:#fff; border:1px solid #e5e7eb; border-radius:10px; padding:1rem; box-shadow:0 4px 20px rgba(0,0,0,.1); min-width:140px; text-align:center; z-index:100; }
    .avatar-menu-avatar { width:40px; height:40px; border-radius:50%; background:#4f46e5; color:#fff; font-size:.85rem; font-weight:800; display:flex; align-items:center; justify-content:center; margin:0 auto .5rem; }
    .avatar-menu-name { font-size:.82rem; font-weight:600; color:#111; margin-bottom:.75rem; }
    .avatar-menu-logout { display:block; font-size:.79rem; color:#dc2626; background:#fef2f2; border:1px solid #fecaca; border-radius:6px; padding:.3rem .7rem; text-decoration:none; }
    .avatar-menu-logout:hover { background:#fee2e2; }
    h2 { font-size:.85rem; font-weight:700; color:#6b7280; text-transform:uppercase;
         letter-spacing:.06em; margin:1.5rem 0 .75rem; }
    .card { background:#fff; border:1px solid #e5e7eb; border-radius:10px;
            padding:1.25rem 1.5rem; margin-bottom:1.25rem; }
    .card h3 { font-size:.9rem; font-weight:700; color:#111; margin-bottom:1rem; }
    label { display:block; font-size:.8rem; font-weight:600; color:#374151; margin-bottom:.3rem; }
    input[type=email], input[type=text], input[type=password] {
      width:100%; padding:.45rem .75rem; border:1px solid #d1d5db;
      border-radius:6px; font-size:.88rem; color:#111; outline:none; }
    input:focus { border-color:#6366f1; box-shadow:0 0 0 3px rgba(99,102,241,.15); }
    .row { display:flex; gap:.75rem; flex-wrap:wrap; }
    .row label { flex:1; min-width:160px; margin-bottom:0; display:flex; flex-direction:column; gap:.3rem; }
    button { padding:.4rem .9rem; border:none; border-radius:6px; cursor:pointer;
             font-size:.82rem; font-weight:600; }
    .btn-primary { background:#4f46e5; color:#fff; }
    .btn-primary:hover { background:#4338ca; }
    .btn-success { background:#059669; color:#fff; }
    .btn-success:hover { background:#047857; }
    .btn-muted { background:#e5e7eb; color:#374151; }
    .btn-muted:hover { background:#d1d5db; }
    .btn-danger { background:#dc2626; color:#fff; }
    .btn-danger:hover { background:#b91c1c; }
    .btn-sm { padding:.25rem .6rem; font-size:.75rem; }
    .submit-row { margin-top:1rem; }
    .flash { padding:.65rem 1rem; border-radius:7px; margin-bottom:1rem; font-size:.85rem; }
    .flash.success { background:#d1fae5; color:#065f46; border:1px solid #6ee7b7; }
    .flash.error   { background:#fee2e2; color:#991b1b; border:1px solid #fca5a5; }
    table { width:100%; border-collapse:collapse; }
    th, td { text-align:left; padding:.6rem .9rem; font-size:.82rem; }
    th { color:#6b7280; font-size:.72rem; font-weight:700; text-transform:uppercase;
         letter-spacing:.05em; border-bottom:2px solid #f3f4f6; }
    td { border-bottom:1px solid #f3f4f6; vertical-align:middle; }
    tr:last-child td { border-bottom:none; }
    .badge-on  { display:inline-block; padding:.12rem .5rem; border-radius:4px; font-size:.68rem;
                 font-weight:700; background:#d1fae5; color:#065f46; }
    .badge-off { display:inline-block; padding:.12rem .5rem; border-radius:4px; font-size:.68rem;
                 font-weight:700; background:#fee2e2; color:#991b1b; }
    .you-tag { font-size:.72rem; color:#9ca3af; font-style:italic; }
    .actions { display:flex; gap:.4rem; flex-wrap:wrap; }
    /* inline reset-password form */
    .pw-row { display:flex; gap:.4rem; align-items:center; margin-top:.5rem; }
    .pw-row input { flex:1; min-width:120px; padding:.3rem .6rem; font-size:.8rem; }
    .pw-row button { white-space:nowrap; }
    .expand-btn { background:none; border:none; color:#6366f1; font-size:.78rem;
                  cursor:pointer; padding:0; font-weight:600; }
    .expand-btn:hover { text-decoration:underline; }
    .pw-form { display:none; }
  </style>
</head>
<body>
<?php $initials = strtoupper(substr($currentAdmin['username'], 0, 2)); ?>
<nav class="nav-bar">
  <div class="nav-sections">
    <a href="license-admin.php" class="nav-section-tab">Self-Hosted</a>
    <div class="nav-divider-v"></div>
    <a href="saas-admin.php" class="nav-section-tab">SaaS</a>
  </div>
  <div class="nav-right">
    <a href="audit-log.php">Audit Log</a>
    <a href="admins.php" class="active">Manage Admins</a>
    <div class="avatar-wrap">
      <button class="avatar-btn" id="avatar-btn" onclick="toggleAvatar()" type="button"><?= h($initials) ?></button>
      <div class="avatar-menu" id="avatar-menu">
        <div class="avatar-menu-avatar"><?= h($initials) ?></div>
        <div class="avatar-menu-name"><?= h($currentAdmin['username']) ?></div>
        <a href="logout.php" class="avatar-menu-logout">Logout</a>
      </div>
    </div>
  </div>
</nav>
<div class="wrap">
  <h1>WikiHub — Manage Admins</h1>

  <?php if ($flashMsg): ?>
  <div class="flash <?= $flashType === 'success' ? 'success' : 'error' ?>">
    <?= h($flashMsg) ?>
  </div>
  <?php endif; ?>

  <!-- ── Admin Accounts ──────────────────────────────────────────────── -->
  <div class="card">
    <h3>Admin Accounts <span style="font-size:.75rem;color:#9ca3af;font-weight:400">(<?= count($admins) ?>)</span></h3>
    <table>
      <tr>
        <th>Username</th>
        <th>Email</th>
        <th>Status</th>
        <th>Created</th>
        <th>Last Login</th>
        <th>Actions</th>
      </tr>
      <?php foreach ($admins as $a): ?>
      <?php $isSelf = (int) $a['id'] === $currentAdmin['id']; ?>
      <tr>
        <td>
          <strong><?= h($a['username']) ?></strong>
          <?php if ($isSelf): ?> <span class="you-tag">(you)</span><?php endif; ?>
        </td>
        <td style="color:#6b7280"><?= h($a['email']) ?></td>
        <td>
          <span class="<?= $a['is_active'] ? 'badge-on' : 'badge-off' ?>">
            <?= $a['is_active'] ? 'Active' : 'Disabled' ?>
          </span>
        </td>
        <td style="color:#6b7280"><?= h(substr($a['created_at'], 0, 10)) ?></td>
        <td style="color:#6b7280"><?= $a['last_login_at'] ? h(substr($a['last_login_at'], 0, 16)) : '—' ?></td>
        <td>
          <div class="actions">
            <?php if (!$isSelf): ?>
              <form method="post" style="margin:0">
                <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
                <input type="hidden" name="action"   value="toggle_admin">
                <input type="hidden" name="admin_id" value="<?= (int) $a['id'] ?>">
                <input type="hidden" name="enable"   value="<?= $a['is_active'] ? '0' : '1' ?>">
                <button type="submit"
                        class="<?= $a['is_active'] ? 'btn-muted' : 'btn-success' ?> btn-sm"
                        onclick="return confirm('<?= $a['is_active'] ? 'Disable' : 'Enable' ?> <?= h($a['username']) ?>?')">
                  <?= $a['is_active'] ? 'Disable' : 'Enable' ?>
                </button>
              </form>
            <?php endif; ?>
            <button class="expand-btn btn-sm" type="button"
                    onclick="togglePwForm(<?= (int) $a['id'] ?>)">
              Reset Password
            </button>
          </div>
          <div class="pw-form" id="pw-form-<?= (int) $a['id'] ?>">
            <form method="post">
              <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
              <input type="hidden" name="action"   value="reset_password">
              <input type="hidden" name="admin_id" value="<?= (int) $a['id'] ?>">
              <div class="pw-row">
                <input type="password" name="new_password" placeholder="New password (min 8)" autocomplete="new-password">
                <button type="submit" class="btn-primary btn-sm">Save</button>
                <button type="button" class="btn-muted btn-sm"
                        onclick="togglePwForm(<?= (int) $a['id'] ?>)">Cancel</button>
              </div>
            </form>
          </div>
        </td>
      </tr>
      <?php endforeach; ?>
    </table>
  </div>

  <!-- ── Add New Admin ───────────────────────────────────────────────── -->
  <div class="card">
    <h3>Add Admin Account</h3>
    <form method="post">
      <input type="hidden" name="csrf_token" value="<?= h($csrfToken) ?>">
      <input type="hidden" name="action" value="add_admin">
      <div style="display:flex;flex-direction:column;gap:.75rem;max-width:420px;">
        <label>
          Username *
          <input type="text" name="new_username" placeholder="brian"
                 value="<?= h($_POST['new_username'] ?? '') ?>">
        </label>
        <label>
          Email *
          <input type="email" name="new_email" placeholder="brian@wpfoss.com"
                 value="<?= h($_POST['new_email'] ?? '') ?>">
        </label>
        <label>
          Password * <span style="font-weight:400;color:#9ca3af">(min 8 chars)</span>
          <input type="password" name="new_password" autocomplete="new-password">
        </label>
      </div>
      <div class="submit-row">
        <button type="submit" class="btn-primary">Add Admin Account</button>
      </div>
    </form>
  </div>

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
function togglePwForm(id) {
    const el = document.getElementById('pw-form-' + id);
    el.style.display = el.style.display === 'block' ? 'none' : 'block';
}
</script>
</body>
</html>
