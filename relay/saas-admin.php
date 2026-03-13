<?php
/**
 * WikiHub Relay — SaaS Payments Admin
 *
 * Access: https://oauth.wpfoss.com/saas-admin.php
 * Protected by session auth (admin-login.php).
 * Shows combined M-Pesa + Stripe SaaS payments.
 */

require_once __DIR__ . '/auth-check.php';
require_once __DIR__ . '/payments-config.php';

$page    = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 30;
$offset  = ($page - 1) * $perPage;

$filterStatus = $_GET['status'] ?? '';
$filterMethod = $_GET['method'] ?? '';
$validStatuses = ['pending', 'processing', 'paid', 'failed', 'cancelled'];

if (!in_array($filterStatus, $validStatuses, true)) $filterStatus = '';
if (!in_array($filterMethod, ['mpesa', 'stripe'], true))   $filterMethod = '';

// ── Check if source column exists (for older relay installs) ──────────────────
$hasSourceCol = false;
try {
    $pdo->query("SELECT source FROM mpesa_payments LIMIT 0");
    $hasSourceCol = true;
} catch (PDOException) {}

// ── Fetch M-Pesa SaaS payments ────────────────────────────────────────────────
$mpesaRows = [];
if ($filterMethod !== 'stripe') {
    try {
        $whereClause = $hasSourceCol ? 'WHERE source = "saas"' : 'WHERE 1=1';
        $params = [];
        if ($filterStatus) {
            $whereClause .= ' AND status = ?';
            $params[] = $filterStatus;
        }
        $stmt = $pdo->prepare(
            'SELECT id, created_at, email, phone, amount, org_id, status,
                    "mpesa" AS method, COALESCE(mpesa_receipt, "") AS ref
             FROM mpesa_payments ' . $whereClause . ' ORDER BY created_at DESC'
        );
        $stmt->execute($params);
        $mpesaRows = $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log('saas-admin mpesa query: ' . $e->getMessage());
    }
}

// ── Fetch Stripe SaaS payments ────────────────────────────────────────────────
$stripeRows = [];
if ($filterMethod !== 'mpesa') {
    // Stripe payments are always 'paid' status — skip if filtering for other statuses
    if (!$filterStatus || $filterStatus === 'paid') {
        try {
            $stmt = $pdo->query(
                'SELECT id, created_at, email, "" AS phone, amount, org_id,
                        "paid" AS status, "stripe" AS method, session_id AS ref
                 FROM saas_stripe_payments ORDER BY created_at DESC'
            );
            $stripeRows = $stmt->fetchAll();
        } catch (PDOException) {
            // Table may not exist on older relay installs — silently ignore
        }
    }
}

// ── Merge, sort by date, paginate ─────────────────────────────────────────────
$all = array_merge($mpesaRows, $stripeRows);
usort($all, fn($a, $b) => strcmp($b['created_at'], $a['created_at']));

$total      = count($all);
$totalPages = max(1, (int) ceil($total / $perPage));
$payments   = array_slice($all, $offset, $perPage);

// ── Stats ─────────────────────────────────────────────────────────────────────
$paidMpesa  = count(array_filter($mpesaRows, fn($r) => $r['status'] === 'paid'));
$paidStripe = count($stripeRows);
$paidCount  = $paidMpesa + $paidStripe;
$paidAmount = array_sum(array_map(
    fn($r) => ($r['status'] === 'paid' ? (int) $r['amount'] : 0),
    array_merge($mpesaRows, $stripeRows)
));
$pendCount = count(array_filter($mpesaRows, fn($r) => in_array($r['status'], ['pending', 'processing'])));

function h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function buildUrl(array $params): string {
    $merged = array_filter(array_merge($_GET, $params), fn($v) => $v !== '');
    unset($merged['page']);
    return 'saas-admin.php' . ($merged ? '?' . http_build_query($merged) : '');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>WikiHub — SaaS Payments</title>
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: system-ui, -apple-system, sans-serif; background: #f3f4f6; min-height: 100vh; }
    .wrap { max-width: 1100px; margin: 0 auto; padding: 1.5rem 1rem; }
    h1 { font-size: 1.5rem; font-weight: 800; color: #111; }

    /* ── Two-level nav ─────────────────────────────────────────────────────── */
    .nav-bar { background: #fff; border-bottom: 1px solid #e5e7eb;
               padding: 0 1rem; display: flex; align-items: stretch;
               justify-content: space-between; position: sticky; top: 0; z-index: 50; }
    .nav-sections { display: flex; align-items: stretch; }
    .nav-section-tab { display: flex; align-items: center; padding: .65rem 1rem;
                       font-size: .82rem; font-weight: 600; color: #6b7280;
                       text-decoration: none; border-bottom: 2px solid transparent; white-space: nowrap; }
    .nav-section-tab:hover { color: #111; background: #f9fafb; }
    .nav-section-tab.active { color: #4f46e5; border-bottom-color: #4f46e5; }
    .nav-divider { width: 1px; background: #e5e7eb; margin: .4rem 0; }
    .nav-right { display: flex; align-items: center; gap: .1rem; }
    .nav-right a { font-size: .79rem; color: #6b7280; text-decoration: none;
                   padding: .65rem .7rem; border-bottom: 2px solid transparent; }
    .nav-right a:hover { color: #111; background: #f9fafb; }
    .nav-right a.active { color: #4f46e5; border-bottom-color: #4f46e5; }
    .nav-sub-bar { background: #f9fafb; border-bottom: 1px solid #e5e7eb;
                   padding: 0 1rem; display: flex; align-items: stretch; }
    .nav-sub-bar a { font-size: .79rem; color: #6b7280; text-decoration: none;
                     padding: .4rem .85rem; border-bottom: 2px solid transparent;
                     display: flex; align-items: center; }
    .nav-sub-bar a:hover { color: #374151; }
    .nav-sub-bar a.active { color: #4f46e5; border-bottom-color: #4f46e5; font-weight: 600; }
    .avatar-wrap { position: relative; display: flex; align-items: center; padding: .5rem 0; }
    .avatar-btn { width: 28px; height: 28px; border-radius: 50%; background: #4f46e5; color: #fff;
                  border: none; cursor: pointer; font-size: .65rem; font-weight: 800;
                  display: inline-flex; align-items: center; justify-content: center; }
    .avatar-menu { display: none; position: absolute; right: 0; top: calc(100% + 6px);
                   background: #fff; border: 1px solid #e5e7eb; border-radius: 10px;
                   padding: 1rem; box-shadow: 0 4px 20px rgba(0,0,0,.1);
                   min-width: 140px; text-align: center; z-index: 100; }
    .avatar-menu-name { font-size: .82rem; font-weight: 600; color: #111; margin-bottom: .75rem; }
    .avatar-menu-logout { display: block; font-size: .79rem; color: #dc2626; background: #fef2f2;
                          border: 1px solid #fecaca; border-radius: 6px; padding: .3rem .6rem;
                          text-decoration: none; }

    /* ── Page content ─────────────────────────────────────────────────────── */
    .page-header { display: flex; justify-content: space-between; align-items: flex-start;
                   margin-bottom: 1.25rem; flex-wrap: wrap; gap: .75rem; }
    .filter-group { display: flex; flex-direction: column; gap: .4rem; }
    .filter-label { font-size: .7rem; font-weight: 700; color: #9ca3af;
                    text-transform: uppercase; letter-spacing: .05em; }
    .filter-bar { display: flex; gap: .4rem; flex-wrap: wrap; align-items: center; }
    .filter-bar a { font-size: .79rem; padding: .28rem .65rem; border: 1px solid #d1d5db;
                    border-radius: 6px; color: #374151; text-decoration: none; background: #fff; }
    .filter-bar a:hover { background: #f3f4f6; }
    .filter-bar a.active { background: #4f46e5; color: #fff; border-color: #4f46e5; }
    .filter-bar a.mpesa-active  { background: #0f766e; color: #fff; border-color: #0f766e; }
    .filter-bar a.stripe-active { background: #6d28d9; color: #fff; border-color: #6d28d9; }
    .card { background: #fff; border: 1px solid #e5e7eb; border-radius: 10px;
            padding: 1.25rem 1.5rem; margin-bottom: 1.25rem; overflow-x: auto; }
    table { width: 100%; border-collapse: collapse; min-width: 700px; }
    th, td { text-align: left; padding: .55rem .75rem; font-size: .81rem; }
    th { color: #6b7280; font-size: .7rem; font-weight: 700; text-transform: uppercase;
         letter-spacing: .05em; border-bottom: 2px solid #f3f4f6; white-space: nowrap; }
    td { border-bottom: 1px solid #f3f4f6; vertical-align: middle; }
    tr:last-child td { border-bottom: none; }
    .badge { display: inline-block; padding: .1rem .45rem; border-radius: 4px;
             font-size: .67rem; font-weight: 700; }
    .badge-paid       { background: #d1fae5; color: #065f46; }
    .badge-pending    { background: #fef9c3; color: #854d0e; }
    .badge-processing { background: #dbeafe; color: #1e40af; }
    .badge-failed     { background: #fee2e2; color: #991b1b; }
    .badge-cancelled  { background: #f3f4f6; color: #6b7280; }
    .badge-mpesa  { background: #ccfbf1; color: #0f766e; }
    .badge-stripe { background: #ede9fe; color: #5b21b6; }
    .empty { color: #9ca3af; font-style: italic; padding: 1.5rem .75rem; }
    .pager { display: flex; gap: .4rem; justify-content: flex-end; margin-top: 1rem; flex-wrap: wrap; }
    .pager a, .pager span { font-size: .8rem; padding: .3rem .65rem; border: 1px solid #e5e7eb;
                             border-radius: 5px; text-decoration: none; color: #374151; }
    .pager a:hover { background: #f3f4f6; }
    .pager .current { background: #4f46e5; color: #fff; border-color: #4f46e5; }
    .pager .disabled { color: #d1d5db; }
    .stat-row { display: flex; gap: 1rem; flex-wrap: wrap; margin-bottom: 1.25rem; }
    .stat { background: #fff; border: 1px solid #e5e7eb; border-radius: 8px;
            padding: .75rem 1rem; flex: 1; min-width: 120px; }
    .stat-label { font-size: .72rem; color: #6b7280; text-transform: uppercase;
                  letter-spacing: .05em; font-weight: 600; }
    .stat-val { font-size: 1.4rem; font-weight: 800; color: #111; margin-top: .2rem; }
    .stat-sub { font-size: .72rem; color: #9ca3af; margin-top: .15rem; }
  </style>
</head>
<body>

<!-- ── Two-level nav ─────────────────────────────────────────────────────── -->
<nav class="nav-bar">
  <div class="nav-sections">
    <a href="license-admin.php" class="nav-section-tab">Self-Hosted</a>
    <div class="nav-divider"></div>
    <a href="saas-admin.php" class="nav-section-tab active">SaaS</a>
  </div>
  <div class="nav-right">
    <a href="audit-log.php">Audit Log</a>
    <a href="admins.php">Manage Admins</a>
    <div class="avatar-wrap">
      <?php $initials = strtoupper(substr($currentAdmin['username'], 0, 2)); ?>
      <button class="avatar-btn" id="avatar-btn" onclick="toggleAvatar()" type="button"><?= h($initials) ?></button>
      <div class="avatar-menu" id="avatar-menu">
        <div class="avatar-menu-name"><?= h($currentAdmin['username']) ?></div>
        <a href="logout.php" class="avatar-menu-logout">Logout</a>
      </div>
    </div>
  </div>
</nav>
<nav class="nav-sub-bar">
  <a href="saas-admin.php" class="active">Payments</a>
</nav>

<div class="wrap">
  <div class="page-header">
    <h1>SaaS — Payments</h1>
    <div style="display:flex;gap:1rem;flex-wrap:wrap;">
      <div class="filter-group">
        <div class="filter-label">Method</div>
        <div class="filter-bar">
          <?php $mUrl = buildUrl(['method' => '']); ?>
          <a href="<?= h($mUrl) ?>" class="<?= !$filterMethod ? 'active' : '' ?>">All</a>
          <?php $mUrl = buildUrl(['method' => 'mpesa']); ?>
          <a href="<?= h($mUrl) ?>" class="<?= $filterMethod === 'mpesa' ? 'mpesa-active' : '' ?>">M-Pesa</a>
          <?php $mUrl = buildUrl(['method' => 'stripe']); ?>
          <a href="<?= h($mUrl) ?>" class="<?= $filterMethod === 'stripe' ? 'stripe-active' : '' ?>">Stripe</a>
        </div>
      </div>
      <div class="filter-group">
        <div class="filter-label">Status</div>
        <div class="filter-bar">
          <?php $sUrl = buildUrl(['status' => '']); ?>
          <a href="<?= h($sUrl) ?>" class="<?= !$filterStatus ? 'active' : '' ?>">All</a>
          <?php foreach ($validStatuses as $s): ?>
            <?php $sUrl = buildUrl(['status' => $s]); ?>
            <a href="<?= h($sUrl) ?>" class="<?= $filterStatus === $s ? 'active' : '' ?>"><?= ucfirst($s) ?></a>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>

  <div class="stat-row">
    <div class="stat">
      <div class="stat-label">Confirmed Paid</div>
      <div class="stat-val"><?= $paidCount ?></div>
      <div class="stat-sub">M-Pesa: <?= $paidMpesa ?> &nbsp;·&nbsp; Stripe: <?= $paidStripe ?></div>
    </div>
    <div class="stat">
      <div class="stat-label">Revenue (KES)</div>
      <div class="stat-val"><?= number_format($paidAmount) ?></div>
    </div>
    <div class="stat">
      <div class="stat-label">M-Pesa Pending</div>
      <div class="stat-val"><?= $pendCount ?></div>
    </div>
    <div class="stat">
      <div class="stat-label">Total Records</div>
      <div class="stat-val"><?= $total ?></div>
    </div>
  </div>

  <div class="card">
    <table>
      <tr>
        <th>Date</th>
        <th>Email</th>
        <th>Method</th>
        <th>Amount (KES)</th>
        <th>Org ID</th>
        <th>Status</th>
        <th>Reference</th>
      </tr>
      <?php if (empty($payments)): ?>
      <tr><td colspan="7" class="empty">No payments found.</td></tr>
      <?php else: ?>
      <?php foreach ($payments as $p): ?>
      <tr>
        <td style="color:#6b7280;white-space:nowrap"><?= h(substr($p['created_at'], 0, 16)) ?></td>
        <td><?= h($p['email'] ?: '—') ?></td>
        <td><span class="badge badge-<?= h($p['method']) ?>"><?= $p['method'] === 'mpesa' ? 'M-Pesa' : 'Stripe' ?></span></td>
        <td style="font-weight:600"><?= number_format((int) $p['amount']) ?></td>
        <td style="color:#6b7280"><?= $p['org_id'] ? (int) $p['org_id'] : '—' ?></td>
        <td><span class="badge badge-<?= h($p['status']) ?>"><?= ucfirst(h($p['status'])) ?></span></td>
        <td style="font-family:monospace;font-size:.76rem;color:#6b7280">
          <?= $p['ref'] ? h(mb_strimwidth($p['ref'], 0, 32, '…')) : '—' ?>
        </td>
      </tr>
      <?php endforeach; ?>
      <?php endif; ?>
    </table>
    <?php if ($totalPages > 1): ?>
    <div class="pager">
      <?php if ($page > 1): ?>
        <a href="<?= h(buildUrl([]) . '&page=' . ($page - 1)) ?>">‹ Prev</a>
      <?php else: ?>
        <span class="disabled">‹ Prev</span>
      <?php endif; ?>
      <span class="current"><?= $page ?> / <?= $totalPages ?></span>
      <?php if ($page < $totalPages): ?>
        <a href="<?= h(buildUrl([]) . '&page=' . ($page + 1)) ?>">Next ›</a>
      <?php else: ?>
        <span class="disabled">Next ›</span>
      <?php endif; ?>
    </div>
    <?php endif; ?>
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
</script>
</body>
</html>
