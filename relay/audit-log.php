<?php
/**
 * WikiHub Relay — Audit Log Viewer
 *
 * Access: https://oauth.wpfoss.com/audit-log.php
 * Protected by session auth (admin-login.php).
 */

require_once __DIR__ . '/auth-check.php';

$page    = max(1, (int) ($_GET['page']   ?? 1));
$perPage = 50;
$offset  = ($page - 1) * $perPage;

$filter = trim($_GET['filter'] ?? '');

$countSql  = 'SELECT COUNT(*) FROM audit_log';
$selectSql = 'SELECT id, admin_username, action, target_type, target_id, target_email, notes, ip_address, created_at FROM audit_log';

if ($filter) {
    $where     = ' WHERE action LIKE ? OR admin_username LIKE ? OR target_email LIKE ? OR target_id LIKE ?';
    $params    = array_fill(0, 4, '%' . $filter . '%');
    $total     = (int) $pdo->prepare($countSql . $where)->execute($params) ? $pdo->prepare($countSql . $where)->execute($params) : 0;
    $countStmt = $pdo->prepare($countSql . $where);
    $countStmt->execute($params);
    $total  = (int) $countStmt->fetchColumn();
    $stmt   = $pdo->prepare($selectSql . $where . ' ORDER BY created_at DESC LIMIT ' . $perPage . ' OFFSET ' . $offset);
    $stmt->execute($params);
} else {
    $countStmt = $pdo->query($countSql);
    $total     = (int) $countStmt->fetchColumn();
    $stmt      = $pdo->query($selectSql . ' ORDER BY created_at DESC LIMIT ' . $perPage . ' OFFSET ' . $offset);
}

$entries  = $stmt->fetchAll();
$pages    = max(1, (int) ceil($total / $perPage));

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$actionLabels = [
    'issue_license'          => 'Issue License',
    'revoke_license'         => 'Revoke License',
    'suspend_license'        => 'Suspend License',
    'reactivate_license'     => 'Reactivate License',
    'deactivate_machine'     => 'Deactivate Machine',
    'send_migration_email'   => 'Send Migration Email',
    'add_admin'              => 'Add Admin',
    'enable_admin'           => 'Enable Admin',
    'disable_admin'          => 'Disable Admin',
    'set_default_channel'    => 'Set Default Channel',
    'set_early_access_channel' => 'Set Early Access Channel',
    'rollout_everyone'       => 'Rollout to Everyone',
    'add_early_access_key'   => 'Add Early Access Key',
    'remove_early_access_key' => 'Remove Early Access Key',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>WikiHub — Audit Log</title>
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: system-ui, -apple-system, sans-serif; background: #f3f4f6; min-height: 100vh; }
    .wrap { max-width: 1100px; margin: 0 auto; padding: 1.5rem 1rem; }
    h1 { font-size: 1.5rem; font-weight: 800; color: #111; margin-bottom: 1rem; }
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
    .toolbar { display:flex; gap:.75rem; align-items:center; margin-bottom:1rem; flex-wrap:wrap; }
    .toolbar input { padding:.45rem .75rem; border:1px solid #d1d5db; border-radius:6px;
                     font-size:.88rem; outline:none; width:260px; }
    .toolbar input:focus { border-color:#6366f1; box-shadow:0 0 0 3px rgba(99,102,241,.15); }
    .toolbar button { padding:.45rem .9rem; background:#6366f1; color:#fff; border:none;
                      border-radius:6px; font-size:.82rem; font-weight:600; cursor:pointer; }
    .toolbar button:hover { background:#4f46e5; }
    .count-info { font-size:.82rem; color:#6b7280; }
    table { width:100%; border-collapse:collapse; background:#fff;
            border-radius:8px; overflow:hidden; border:1px solid #e5e7eb; }
    th, td { text-align:left; padding:.55rem .85rem; font-size:.82rem; }
    th { background:#f9fafb; color:#6b7280; font-size:.72rem; font-weight:700;
         text-transform:uppercase; letter-spacing:.05em; border-bottom:1px solid #e5e7eb; }
    td { border-bottom:1px solid #f3f4f6; vertical-align:top; }
    tr:last-child td { border-bottom:none; }
    .action-badge { display:inline-block; padding:.12rem .5rem; border-radius:4px;
                    font-size:.7rem; font-weight:700; background:#ede9fe; color:#5b21b6; white-space:nowrap; }
    .action-badge.danger  { background:#fee2e2; color:#991b1b; }
    .action-badge.warn    { background:#fef3c7; color:#92400e; }
    .action-badge.success { background:#d1fae5; color:#065f46; }
    .action-badge.neutral { background:#f3f4f6; color:#6b7280; }
    .mono { font-family:monospace; font-size:.78rem; }
    .empty { color:#9ca3af; font-style:italic; padding:1rem .85rem; }
    .pager { display:flex; gap:.5rem; margin-top:1rem; align-items:center; flex-wrap:wrap; }
    .pager a { font-size:.82rem; color:#6366f1; text-decoration:none; padding:.3rem .75rem;
               border:1px solid #c7d2fe; border-radius:6px; background:#eef2ff; }
    .pager a:hover { background:#e0e7ff; }
    .pager .current { font-size:.82rem; padding:.3rem .75rem; background:#6366f1;
                      color:#fff; border-radius:6px; border:1px solid #6366f1; }
    .pager .disabled { font-size:.82rem; padding:.3rem .75rem; color:#d1d5db;
                       border:1px solid #e5e7eb; border-radius:6px; cursor:default; }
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
    <a href="audit-log.php" class="active">Audit Log</a>
    <a href="admins.php">Manage Admins</a>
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
  <h1>WikiHub — Audit Log</h1>

  <form method="get" class="toolbar">
    <input type="text" name="filter" value="<?= h($filter) ?>"
           placeholder="Filter by action, admin, email…">
    <button type="submit">Filter</button>
    <?php if ($filter): ?>
      <a href="audit-log.php" style="font-size:.82rem;color:#6b7280">Clear</a>
    <?php endif; ?>
    <span class="count-info"><?= number_format($total) ?> entries</span>
  </form>

  <table>
    <tr>
      <th>Time</th>
      <th>Admin</th>
      <th>Action</th>
      <th>Target</th>
      <th>Notes</th>
      <th>IP</th>
    </tr>
    <?php if ($entries): ?>
      <?php foreach ($entries as $e): ?>
        <?php
          $action = $e['action'];
          $label  = $actionLabels[$action] ?? $action;
          $badgeCls = match(true) {
              in_array($action, ['revoke_license', 'disable_admin'])           => 'danger',
              in_array($action, ['suspend_license', 'deactivate_machine'])     => 'warn',
              in_array($action, ['issue_license', 'reactivate_license', 'enable_admin', 'add_admin']) => 'success',
              in_array($action, ['set_default_channel', 'set_early_access_channel', 'rollout_everyone', 'add_early_access_key', 'remove_early_access_key']) => 'neutral',
              default => '',
          };
        ?>
        <tr>
          <td style="white-space:nowrap;color:#6b7280"><?= h(substr($e['created_at'], 0, 16)) ?></td>
          <td><?= h($e['admin_username']) ?></td>
          <td><span class="action-badge <?= $badgeCls ?>"><?= h($label) ?></span></td>
          <td>
            <?php if ($e['target_email']): ?><div><?= h($e['target_email']) ?></div><?php endif; ?>
            <?php if ($e['target_id']): ?><div class="mono"><?= h(mb_strimwidth($e['target_id'], 0, 40, '…')) ?></div><?php endif; ?>
            <?php if ($e['target_type'] && !$e['target_email'] && !$e['target_id']): ?><span style="color:#9ca3af">—</span><?php endif; ?>
          </td>
          <td style="color:#6b7280;font-size:.78rem"><?= $e['notes'] ? h($e['notes']) : '' ?></td>
          <td class="mono" style="color:#9ca3af"><?= h($e['ip_address']) ?></td>
        </tr>
      <?php endforeach; ?>
    <?php else: ?>
      <tr><td colspan="6" class="empty">No entries<?= $filter ? ' matching "' . h($filter) . '"' : '' ?>.</td></tr>
    <?php endif; ?>
  </table>

  <?php if ($pages > 1): ?>
  <div class="pager">
    <?php if ($page > 1): ?>
      <a href="?page=<?= $page - 1 ?><?= $filter ? '&filter=' . urlencode($filter) : '' ?>">← Prev</a>
    <?php else: ?>
      <span class="disabled">← Prev</span>
    <?php endif; ?>

    <?php for ($p = max(1, $page - 3); $p <= min($pages, $page + 3); $p++): ?>
      <?php if ($p === $page): ?>
        <span class="current"><?= $p ?></span>
      <?php else: ?>
        <a href="?page=<?= $p ?><?= $filter ? '&filter=' . urlencode($filter) : '' ?>"><?= $p ?></a>
      <?php endif; ?>
    <?php endfor; ?>

    <?php if ($page < $pages): ?>
      <a href="?page=<?= $page + 1 ?><?= $filter ? '&filter=' . urlencode($filter) : '' ?>">Next →</a>
    <?php else: ?>
      <span class="disabled">Next →</span>
    <?php endif; ?>
  </div>
  <?php endif; ?>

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
