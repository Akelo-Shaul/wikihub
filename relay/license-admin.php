<?php
/**
 * WikiHub License Admin Dashboard
 *
 * Access: https://oauth.wpfoss.com/license-admin.php
 * Protected by session auth (admin-login.php).
 */

require_once __DIR__ . '/auth-check.php';
require_once __DIR__ . '/payments-config.php';

// ── License generation ────────────────────────────────────────────────────────
function generateLicenseKey(): string
{
    $groups = [];
    for ($i = 0; $i < 6; $i++) {
        $groups[] = strtoupper(bin2hex(random_bytes(3)));
    }
    return implode('-', $groups);
}

function generateLicenseToken(): string
{
    return 'key/' . rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
}

// ── Email helper ──────────────────────────────────────────────────────────────
function sendLicenseEmail(string $to, string $subject, string $htmlBody, string $plainBody): bool|string
{
    $payload = json_encode([
        'from'     => ['address' => PMT_FROM_EMAIL, 'name' => PMT_FROM_NAME],
        'to'       => [['email_address' => ['address' => $to, 'name' => 'WikiHub User']]],
        'subject'  => $subject,
        'htmlbody' => $htmlBody,
        'textbody' => $plainBody,
    ]);

    $ch = curl_init('https://api.zeptomail.com/v1.1/email');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Zoho-enczapikey ' . PMT_ZEPTOMAIL_KEY,
        ],
        CURLOPT_TIMEOUT => 10,
    ]);
    $res  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($code === 200 || $code === 201) return true;

    $data = $res ? json_decode($res, true) : [];
    return $data['error']['details'][0]['message']
        ?? $data['error']['message']
        ?? ($res ?: 'API unreachable');
}

$flash       = '';
$issuedKey   = '';
$issuedToken = '';
$issuedEmail = '';

// ── POST action handler ───────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_domain') {
        $licKey    = trim($_POST['license_key']  ?? '');
        $newDomain = trim($_POST['domain_note']  ?? '');
        if ($licKey) {
            $pdo->prepare('UPDATE licenses SET domain_note = ? WHERE license_key = ?')
                ->execute([$newDomain, $licKey]);
            $flash = 'success:Domain updated.';
        }
        header('Location: license-admin.php?flash=' . urlencode($flash));
        exit;
    }

    if ($action === 'issue') {
        $email  = trim($_POST['email']  ?? '');
        $domain = trim($_POST['domain'] ?? '');

        if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $flash = 'error:Valid email address is required.';
        } else {
            $dupFlash = '';
            if ($domain) {
                $stmt = $pdo->prepare("SELECT license_key FROM licenses WHERE domain_note = ? AND status IN ('active','suspended') LIMIT 1");
                $stmt->execute([$domain]);
                if ($stmt->fetchColumn()) {
                    $dupFlash = 'error:An active license already exists for domain ' . htmlspecialchars($domain, ENT_QUOTES) . '.';
                }
            }

            if ($dupFlash) {
                $flash = $dupFlash;
            } else {
                $key   = generateLicenseKey();
                $token = generateLicenseToken();

                $stmt = $pdo->prepare('INSERT INTO licenses (license_key, license_token, email, domain_note) VALUES (?, ?, ?, ?)');
                $stmt->execute([$key, $token, $email, $domain]);

                auditLog($pdo, $currentAdmin['id'], $currentAdmin['username'], 'issue_license', 'license', $key, $email, $domain ?: '');

                $html = "<div style=\"font-family:sans-serif;max-width:600px;margin:0 auto;line-height:1.6;color:#333\">
                           <h2 style=\"color:#111\">Your WikiHub License</h2>
                           <p>Your license has been issued. Keep these credentials safe — you'll need them during installation.</p>
                           <div style=\"background:#f4f4f5;padding:16px;border-radius:8px;margin:20px 0;border:1px solid #e4e4e7\">
                             <p style=\"margin:0 0 4px;font-weight:600;font-size:14px;color:#52525b\">License Key</p>
                             <code style=\"display:block;background:#fff;border:1px solid #d4d4d8;padding:10px 12px;border-radius:4px;font-size:15px;word-break:break-all\">{$key}</code>
                             <p style=\"margin:16px 0 4px;font-weight:600;font-size:14px;color:#52525b\">License Token</p>
                             <code style=\"display:block;background:#fff;border:1px solid #d4d4d8;padding:10px 12px;border-radius:4px;font-size:13px;word-break:break-all\">{$token}</code>
                           </div>
                           <p>Open install.php on your server and enter these when prompted, then click <strong>Validate License</strong>.</p>
                           <p style=\"font-size:.85rem;color:#6b7280\">Need help? Contact <a href=\"mailto:hello@wpfoss.com\">hello@wpfoss.com</a></p>
                         </div>";
                $plain = "Your WikiHub License\n\nLicense Key: {$key}\nLicense Token: {$token}\n\nEnter these during installation when prompted.";

                $_SESSION['issued_key']   = $key;
                $_SESSION['issued_token'] = $token;
                $_SESSION['issued_email'] = $email;

                $emailRes = sendLicenseEmail($email, 'Your WikiHub License', $html, $plain);
                $flash = $emailRes === true
                    ? 'success:License issued and emailed to ' . htmlspecialchars($email, ENT_QUOTES) . '.'
                    : 'success:License issued. Email failed: ' . htmlspecialchars($emailRes, ENT_QUOTES);
            }
        }
        header('Location: license-admin.php' . ($flash ? '?flash=' . urlencode($flash) : ''));
        exit;
    }

    if ($action === 'revoke') {
        $licKey   = $_POST['license_key']   ?? '';
        $licEmail = $_POST['license_email'] ?? '';
        if ($licKey) {
            $pdo->prepare("UPDATE licenses SET status = 'revoked' WHERE license_key = ?")->execute([$licKey]);
            auditLog($pdo, $currentAdmin['id'], $currentAdmin['username'], 'revoke_license', 'license', $licKey, $licEmail);
            $flash = 'success:License revoked.';
            if ($licEmail) {
                $html  = "<p>Hello,</p><p>Your WikiHub license has been permanently <b>revoked</b>. Contact hello@wpfoss.com if you believe this is an error.</p>";
                $plain = "Your WikiHub license has been permanently revoked. Contact hello@wpfoss.com if you believe this is an error.";
                $res   = sendLicenseEmail($licEmail, 'WikiHub License Revoked', $html, $plain);
                if ($res !== true) $flash .= ' (Email failed: ' . htmlspecialchars($res) . ')';
            }
        }
        header('Location: license-admin.php' . ($flash ? '?flash=' . urlencode($flash) : ''));
        exit;
    }

    if ($action === 'suspend') {
        $licKey   = $_POST['license_key']   ?? '';
        $licEmail = $_POST['license_email'] ?? '';
        if ($licKey) {
            $pdo->prepare("UPDATE licenses SET status = 'suspended' WHERE license_key = ?")->execute([$licKey]);
            auditLog($pdo, $currentAdmin['id'], $currentAdmin['username'], 'suspend_license', 'license', $licKey, $licEmail);
            $flash = 'success:License suspended.';
            if ($licEmail) {
                $html  = "<p>Hello,</p><p>Your WikiHub license has been <b>suspended</b>. Contact hello@wpfoss.com to restore access.</p>";
                $plain = "Your WikiHub license has been suspended. Contact hello@wpfoss.com to restore access.";
                $res   = sendLicenseEmail($licEmail, 'WikiHub License Suspended', $html, $plain);
                if ($res !== true) $flash .= ' (Email failed: ' . htmlspecialchars($res) . ')';
            }
        }
        header('Location: license-admin.php' . ($flash ? '?flash=' . urlencode($flash) : ''));
        exit;
    }

    if ($action === 'resume') {
        $licKey   = $_POST['license_key']   ?? '';
        $licEmail = $_POST['license_email'] ?? '';
        if ($licKey) {
            $pdo->prepare("UPDATE licenses SET status = 'active' WHERE license_key = ?")->execute([$licKey]);
            auditLog($pdo, $currentAdmin['id'], $currentAdmin['username'], 'reactivate_license', 'license', $licKey, $licEmail);
            $flash = 'success:License reactivated.';
            if ($licEmail) {
                $html  = "<p>Hello,</p><p>Your WikiHub license has been <b>reactivated</b>. You may now use the application normally.</p>";
                $plain = "Your WikiHub license has been reactivated.";
                $res   = sendLicenseEmail($licEmail, 'WikiHub License Reactivated', $html, $plain);
                if ($res !== true) $flash .= ' (Email failed: ' . htmlspecialchars($res) . ')';
            }
        }
        header('Location: license-admin.php' . ($flash ? '?flash=' . urlencode($flash) : ''));
        exit;
    }

    if ($action === 'deactivate_machine') {
        $machineId = (int) ($_POST['machine_id'] ?? 0);
        $licKey    = $_POST['license_key']   ?? '';
        $licEmail  = $_POST['license_email'] ?? '';
        if ($machineId) {
            $pdo->prepare('DELETE FROM machines WHERE id = ?')->execute([$machineId]);
            auditLog($pdo, $currentAdmin['id'], $currentAdmin['username'], 'deactivate_machine', 'machine', (string) $machineId, $licEmail, $licKey);
            $flash = 'success:Machine deactivated. Customer can now re-register on a new server.';
        }
        header('Location: license-admin.php' . ($flash ? '?flash=' . urlencode($flash) : ''));
        exit;
    }

    if ($action === 'send_reregister') {
        $licEmail = trim($_POST['license_email'] ?? '');
        $licKey   = trim($_POST['license_key']   ?? '');
        if ($licEmail && $licKey) {
            $reregisterUrl = 'https://github.com/Akelo-Shaul/wikihub-releases/releases/latest/download/reregister.php';
            $html  = "<div style=\"font-family:sans-serif;max-width:600px;margin:0 auto;line-height:1.6;color:#333\">
                        <p>Hi,</p>
                        <p>You've requested to move your WikiHub installation to a new server.</p>
                        <p><strong>Steps to re-register:</strong></p>
                        <ol>
                          <li>Download <a href=\"{$reregisterUrl}\">reregister.php</a></li>
                          <li>Upload to <code>php-server/public/</code> on your <strong>new server</strong></li>
                          <li>Open <code>https://your-new-domain.com/reregister.php</code> in your browser</li>
                          <li>Click <strong>Re-Register License to This Server</strong> — the script validates, updates your .env, and self-deletes</li>
                        </ol>
                        <p style=\"font-size:.85rem;color:#6b7280\">Your license key: <code>{$licKey}</code></p>
                      </div>";
            $plain = "WikiHub Server Migration\n\nDownload reregister.php: {$reregisterUrl}\n\nUpload to php-server/public/ on your new server and open in browser.\n\nYour license key: {$licKey}";
            auditLog($pdo, $currentAdmin['id'], $currentAdmin['username'], 'send_migration_email', 'license', $licKey, $licEmail);
            $res   = sendLicenseEmail($licEmail, 'WikiHub — Migrate to New Server', $html, $plain);
            $flash = $res === true
                ? 'success:Migration email sent to ' . htmlspecialchars($licEmail, ENT_QUOTES) . '.'
                : 'error:Email failed: ' . htmlspecialchars($res, ENT_QUOTES);
        }
        header('Location: license-admin.php' . ($flash ? '?flash=' . urlencode($flash) : ''));
        exit;
    }

}

// ── Load data ─────────────────────────────────────────────────────────────────
$rows = $pdo->query(
    'SELECT l.id, l.license_key, l.email, l.domain_note, l.status, l.created_at,
            m.id AS machine_id, m.fingerprint, m.hostname, m.activated_at
     FROM licenses l
     LEFT JOIN machines m ON m.license_id = l.id
     ORDER BY l.created_at DESC, l.id DESC'
)->fetchAll();

$licenseMap = [];
foreach ($rows as $row) {
    $k = $row['license_key'];
    if (!isset($licenseMap[$k])) {
        $licenseMap[$k] = [
            'id' => $row['id'], 'license_key' => $k,
            'email' => $row['email'], 'domain_note' => $row['domain_note'],
            'status' => $row['status'], 'created_at' => $row['created_at'],
            'machines' => [],
        ];
    }
    if ($row['machine_id']) {
        $licenseMap[$k]['machines'][] = [
            'id' => $row['machine_id'], 'fingerprint' => $row['fingerprint'],
            'hostname' => $row['hostname'], 'activated_at' => $row['activated_at'],
        ];
    }
}
$licenseList = array_values($licenseMap);

if (!$flash && isset($_GET['flash'])) $flash = $_GET['flash'];
if (!empty($_SESSION['issued_key'])) {
    $issuedKey   = $_SESSION['issued_key'];
    $issuedToken = $_SESSION['issued_token'];
    $issuedEmail = $_SESSION['issued_email'];
    unset($_SESSION['issued_key'], $_SESSION['issued_token'], $_SESSION['issued_email']);
}
[$flashType, $flashMsg] = array_pad(explode(':', $flash, 2), 2, '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>WikiHub — License Admin</title>
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: system-ui, -apple-system, sans-serif; background: #f3f4f6;
           min-height: 100vh; }
    .wrap { max-width: 900px; margin: 0 auto; padding: 1.5rem 1rem; }
    h1 { font-size: 1.5rem; font-weight: 800; color: #111; }
    .page-header { display:flex; justify-content:space-between; align-items:center; margin-bottom:1.5rem; flex-wrap:wrap; gap:.75rem; }
    /* ── Two-level nav ── */
    .nav-bar { background:#fff; border-bottom:1px solid #e5e7eb; padding:0 1rem;
               display:flex; align-items:stretch; justify-content:space-between;
               position:sticky; top:0; z-index:50; }
    .nav-sections { display:flex; align-items:stretch; }
    .nav-section-tab { display:flex; align-items:center; padding:.65rem 1rem; font-size:.82rem;
                       font-weight:600; color:#6b7280; text-decoration:none;
                       border-bottom:2px solid transparent; white-space:nowrap; }
    .nav-section-tab:hover { color:#111; background:#f9fafb; }
    .nav-section-tab.active { color:#4f46e5; border-bottom-color:#4f46e5; }
    .nav-divider-v { width:1px; background:#e5e7eb; margin:.4rem 0; }
    .nav-right { display:flex; align-items:center; gap:.1rem; }
    .nav-right a { font-size:.79rem; color:#6b7280; text-decoration:none;
                   padding:.65rem .7rem; border-bottom:2px solid transparent; }
    .nav-right a:hover { color:#111; background:#f9fafb; }
    .nav-right a.active { color:#4f46e5; border-bottom-color:#4f46e5; }
    .nav-sub-bar { background:#f9fafb; border-bottom:1px solid #e5e7eb;
                   padding:0 1rem; display:flex; align-items:stretch; }
    .nav-sub-bar a { font-size:.79rem; color:#6b7280; text-decoration:none;
                     padding:.4rem .85rem; border-bottom:2px solid transparent;
                     display:flex; align-items:center; }
    .nav-sub-bar a:hover { color:#374151; }
    .nav-sub-bar a.active { color:#4f46e5; border-bottom-color:#4f46e5; font-weight:600; }
    .avatar-wrap { position:relative; display:flex; align-items:center; padding:.5rem 0; }
    .avatar-btn { width:28px; height:28px; border-radius:50%; background:#4f46e5; color:#fff;
                  border:none; cursor:pointer; font-size:.65rem; font-weight:800;
                  display:inline-flex; align-items:center; justify-content:center; }
    .avatar-btn:hover { background:#4338ca; }
    .avatar-menu { display:none; position:absolute; right:0; top:calc(100% + 6px);
                   background:#fff; border:1px solid #e5e7eb; border-radius:10px;
                   padding:1rem; box-shadow:0 4px 20px rgba(0,0,0,.1);
                   min-width:140px; text-align:center; z-index:100; }
    .avatar-menu-name { font-size:.82rem; font-weight:600; color:#111; margin-bottom:.75rem; }
    .avatar-menu-logout { display:block; font-size:.79rem; color:#dc2626; background:#fef2f2;
                          border:1px solid #fecaca; border-radius:6px; padding:.3rem .6rem;
                          text-decoration:none; }
    .avatar-menu-logout:hover { background:#fee2e2; }
    h2 { font-size:.85rem; font-weight:700; color:#6b7280; text-transform:uppercase;
         letter-spacing:.06em; margin:1.5rem 0 .75rem; }
    .card { background:#fff; border:1px solid #e5e7eb; border-radius:10px;
            padding:1.25rem 1.5rem; margin-bottom:1.25rem; }
    label { display:block; font-size:.8rem; font-weight:600; color:#374151; margin-bottom:.3rem; }
    input[type=email], input[type=text], input[type=password] {
      width:100%; padding:.45rem .75rem; border:1px solid #d1d5db;
      border-radius:6px; font-size:.88rem; color:#111; outline:none; }
    input:focus { border-color:#6366f1; box-shadow:0 0 0 3px rgba(99,102,241,.15); }
    .row { display:flex; gap:.75rem; margin-top:.75rem; flex-wrap:wrap; }
    .row label { flex:1; min-width:180px; margin-bottom:0; display:flex; flex-direction:column; gap:.3rem; }
    button { padding:.4rem .9rem; border:none; border-radius:6px; cursor:pointer;
             font-size:.82rem; font-weight:600; }
    .btn-primary   { background:#4f46e5; color:#fff; }
    .btn-primary:hover { background:#4338ca; }
    .btn-warning   { background:#d97706; color:#fff; }
    .btn-warning:hover { background:#b45309; }
    .btn-success   { background:#059669; color:#fff; }
    .btn-success:hover { background:#047857; }
    .btn-danger    { background:#dc2626; color:#fff; }
    .btn-danger:hover  { background:#b91c1c; }
    .btn-muted     { background:#e5e7eb; color:#374151; }
    .btn-muted:hover   { background:#d1d5db; }
    .btn-sm { padding:.25rem .6rem; font-size:.75rem; }
    .submit-row { margin-top:1rem; }
    .flash { padding:.65rem 1rem; border-radius:7px; margin-bottom:1rem; font-size:.85rem; }
    .flash.success { background:#d1fae5; color:#065f46; border:1px solid #6ee7b7; }
    .flash.error   { background:#fee2e2; color:#991b1b; border:1px solid #fca5a5; }
    .result-box { background:#f0fdf4; border:1px solid #86efac; border-radius:8px;
                  padding:1rem 1.25rem; margin-top:1rem; }
    .result-box h3 { font-size:.82rem; font-weight:700; color:#166534; margin-bottom:.6rem; }
    .field { margin-bottom:.5rem; }
    .field-label { font-size:.72rem; color:#6b7280; font-weight:600; text-transform:uppercase; }
    .field-val { font-family:monospace; font-size:.85rem; background:#fff;
                 border:1px solid #d1d5db; border-radius:4px; padding:.25rem .5rem;
                 word-break:break-all; display:block; margin-top:.2rem; }
    .copy-btn { background:#e5e7eb; color:#374151; border:none; border-radius:4px;
                padding:.15rem .5rem; font-size:.7rem; cursor:pointer; margin-left:.4rem; }
    .copy-btn:hover { background:#d1d5db; }
    table { width:100%; border-collapse:collapse; background:#fff;
            border-radius:8px; overflow:hidden; border:1px solid #e5e7eb; }
    th, td { text-align:left; padding:.6rem .9rem; font-size:.82rem; }
    th { background:#f9fafb; color:#6b7280; font-size:.72rem; font-weight:700;
         text-transform:uppercase; letter-spacing:.05em; border-bottom:1px solid #e5e7eb; }
    td { border-bottom:1px solid #f3f4f6; }
    tr:last-child td { border-bottom:none; }
    .badge { display:inline-block; padding:.12rem .5rem; border-radius:4px; font-size:.68rem; font-weight:700; }
    .badge-active    { background:#d1fae5; color:#065f46; }
    .badge-suspended { background:#fef3c7; color:#92400e; }
    .badge-revoked   { background:#f3f4f6; color:#6b7280; }
    .badge-on  { background:#d1fae5; color:#065f46; }
    .badge-off { background:#fee2e2; color:#991b1b; }
    .key-mono { font-family:monospace; font-size:.8rem; }
    .empty { color:#9ca3af; font-style:italic; padding:1rem .9rem; }
    .count { font-size:.75rem; color:#9ca3af; margin-left:.4rem; font-weight:400; }
  </style>
</head>
<body>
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
      <?php $initials = strtoupper(substr($currentAdmin['username'], 0, 2)); ?>
      <button class="avatar-btn" id="avatar-btn" onclick="toggleAvatar()" type="button"><?= htmlspecialchars($initials, ENT_QUOTES) ?></button>
      <div class="avatar-menu" id="avatar-menu">
        <div class="avatar-menu-name"><?= htmlspecialchars($currentAdmin['username'], ENT_QUOTES) ?></div>
        <a href="logout.php" class="avatar-menu-logout">Logout</a>
      </div>
    </div>
  </div>
</nav>
<nav class="nav-sub-bar">
  <a href="license-admin.php" class="active">Licenses</a>
  <a href="rollout-admin.php">Rollout</a>
  <a href="admin.php">Google Admin</a>
</nav>
<div class="wrap">
  <div class="page-header">
    <h1>WikiHub — License Admin</h1>
  </div>

  <?php if ($flashMsg): ?>
  <div class="flash <?= $flashType === 'success' ? 'success' : 'error' ?>">
    <?= htmlspecialchars($flashMsg, ENT_QUOTES) ?>
  </div>
  <?php endif; ?>

  <!-- ── Issue License ──────────────────────────────────────────────────── -->
  <h2>Issue New License</h2>
  <div class="card">
    <form method="post">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES) ?>">
      <input type="hidden" name="action" value="issue">
      <div class="row">
        <label>
          Customer Email *
          <input type="email" name="email" placeholder="customer@example.com"
                 value="<?= htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES) ?>" required>
        </label>
        <label>
          Domain / Note (optional)
          <input type="text" name="domain" placeholder="https://wiki.example.com"
                 value="<?= htmlspecialchars($_POST['domain'] ?? '', ENT_QUOTES) ?>">
        </label>
      </div>
      <div class="submit-row">
        <button type="submit" class="btn-primary">Issue License</button>
      </div>
    </form>

    <?php if ($issuedKey): ?>
    <div class="result-box">
      <h3>License issued for <?= htmlspecialchars($issuedEmail, ENT_QUOTES) ?> — copy these for your records</h3>
      <div class="field">
        <div class="field-label">License Key</div>
        <code class="field-val" id="issued-key"><?= htmlspecialchars($issuedKey, ENT_QUOTES) ?></code>
        <button class="copy-btn" onclick="copyText('issued-key', this)">Copy</button>
      </div>
      <div class="field">
        <div class="field-label">License Token (shown once — save now)</div>
        <code class="field-val" id="issued-token"><?= htmlspecialchars($issuedToken, ENT_QUOTES) ?></code>
        <button class="copy-btn" onclick="copyText('issued-token', this)">Copy</button>
      </div>
    </div>
    <?php endif; ?>
  </div>

  <!-- ── Issued Licenses ────────────────────────────────────────────────── -->
  <h2>Issued Licenses <span class="count">(<?= count($licenseList) ?>)</span></h2>
  <table>
    <tr><th>License Key</th><th>Customer / Domain</th><th>Issued</th><th>Status</th><th>Action</th></tr>
    <?php if ($licenseList): ?>
      <?php foreach ($licenseList as $lic): ?>
        <?php
          $status   = $lic['status'];
          $badgeCls = match($status) {
              'active'    => 'badge-active',
              'suspended' => 'badge-suspended',
              default     => 'badge-revoked',
          };
          $shortKey = substr($lic['license_key'], 0, 19) . '…';
        ?>
        <tr>
          <td><span class="key-mono"><?= htmlspecialchars($shortKey, ENT_QUOTES) ?></span></td>
          <td>
            <?php if ($lic['email']): ?><div><?= htmlspecialchars($lic['email'], ENT_QUOTES) ?></div><?php endif; ?>
            <form method="post" style="margin-top:.25rem;display:flex;align-items:center;gap:.3rem">
              <input type="hidden" name="csrf_token"   value="<?= htmlspecialchars($csrfToken, ENT_QUOTES) ?>">
              <input type="hidden" name="action"       value="update_domain">
              <input type="hidden" name="license_key"  value="<?= htmlspecialchars($lic['license_key'], ENT_QUOTES) ?>">
              <input type="text"   name="domain_note"  value="<?= htmlspecialchars($lic['domain_note'] ?? '', ENT_QUOTES) ?>"
                     placeholder="https://wiki.example.com"
                     style="font-size:.75rem;padding:.2rem .4rem;border:1px solid #d1d5db;border-radius:4px;width:180px;color:#374151">
              <button type="submit" style="font-size:.7rem;padding:.2rem .5rem;background:#e0e7ff;color:#3730a3;border:none;border-radius:4px;cursor:pointer;font-weight:600">Save</button>
            </form>
          </td>
          <td><?= htmlspecialchars(substr($lic['created_at'], 0, 10), ENT_QUOTES) ?></td>
          <td><span class="badge <?= $badgeCls ?>"><?= ucfirst($status) ?></span></td>
          <td style="white-space:nowrap">
            <?php if ($status === 'active'): ?>
              <form method="post" onsubmit="return confirm('Suspend this license?')" style="display:inline-block;margin:0 .25rem 0 0">
                <input type="hidden" name="csrf_token"    value="<?= htmlspecialchars($csrfToken, ENT_QUOTES) ?>">
                <input type="hidden" name="action" value="suspend">
                <input type="hidden" name="license_key"   value="<?= htmlspecialchars($lic['license_key'], ENT_QUOTES) ?>">
                <input type="hidden" name="license_email" value="<?= htmlspecialchars($lic['email'], ENT_QUOTES) ?>">
                <button type="submit" class="btn-warning btn-sm">Suspend</button>
              </form>
              <form method="post" onsubmit="return confirm('Revoke permanently?')" style="display:inline-block;margin:0">
                <input type="hidden" name="csrf_token"    value="<?= htmlspecialchars($csrfToken, ENT_QUOTES) ?>">
                <input type="hidden" name="action" value="revoke">
                <input type="hidden" name="license_key"   value="<?= htmlspecialchars($lic['license_key'], ENT_QUOTES) ?>">
                <input type="hidden" name="license_email" value="<?= htmlspecialchars($lic['email'], ENT_QUOTES) ?>">
                <button type="submit" class="btn-danger btn-sm">Revoke</button>
              </form>
            <?php elseif ($status === 'suspended'): ?>
              <form method="post" onsubmit="return confirm('Reactivate this license?')" style="display:inline-block;margin:0 .25rem 0 0">
                <input type="hidden" name="csrf_token"    value="<?= htmlspecialchars($csrfToken, ENT_QUOTES) ?>">
                <input type="hidden" name="action" value="resume">
                <input type="hidden" name="license_key"   value="<?= htmlspecialchars($lic['license_key'], ENT_QUOTES) ?>">
                <input type="hidden" name="license_email" value="<?= htmlspecialchars($lic['email'], ENT_QUOTES) ?>">
                <button type="submit" class="btn-success btn-sm">Reactivate</button>
              </form>
              <form method="post" onsubmit="return confirm('Revoke permanently?')" style="display:inline-block;margin:0">
                <input type="hidden" name="csrf_token"    value="<?= htmlspecialchars($csrfToken, ENT_QUOTES) ?>">
                <input type="hidden" name="action" value="revoke">
                <input type="hidden" name="license_key"   value="<?= htmlspecialchars($lic['license_key'], ENT_QUOTES) ?>">
                <input type="hidden" name="license_email" value="<?= htmlspecialchars($lic['email'], ENT_QUOTES) ?>">
                <button type="submit" class="btn-danger btn-sm">Revoke</button>
              </form>
            <?php else: ?>
              <span style="color:#9ca3af;font-size:.75rem">—</span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    <?php else: ?>
      <tr><td colspan="5" class="empty">No licenses issued yet.</td></tr>
    <?php endif; ?>
  </table>

  <!-- ── Manage Machines ───────────────────────────────────────────────── -->
  <h2>Manage Machines</h2>
  <p style="font-size:.82rem;color:#6b7280;margin-bottom:.75rem">
    Deactivate a machine slot to allow the customer to re-register on a new server.
  </p>
  <?php
    $hasMachines = false;
    foreach ($licenseList as $lic) {
        if (!empty($lic['machines'])) { $hasMachines = true; break; }
    }
  ?>
  <?php foreach ($licenseList as $lic): ?>
    <?php if (empty($lic['machines'])) continue; ?>
    <div class="card" style="margin-bottom:.75rem">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.75rem;flex-wrap:wrap;gap:.5rem">
        <div>
          <span class="key-mono" style="font-size:.82rem"><?= htmlspecialchars(substr($lic['license_key'], 0, 19) . '…', ENT_QUOTES) ?></span>
          <?php if ($lic['email']): ?>
            <span style="color:#6b7280;font-size:.78rem;margin-left:.5rem"><?= htmlspecialchars($lic['email'], ENT_QUOTES) ?></span>
          <?php endif; ?>
        </div>
        <?php if ($lic['email']): ?>
        <form method="post" style="margin:0">
          <input type="hidden" name="csrf_token"    value="<?= htmlspecialchars($csrfToken, ENT_QUOTES) ?>">
          <input type="hidden" name="action"        value="send_reregister">
          <input type="hidden" name="license_email" value="<?= htmlspecialchars($lic['email'], ENT_QUOTES) ?>">
          <input type="hidden" name="license_key"   value="<?= htmlspecialchars($lic['license_key'], ENT_QUOTES) ?>">
          <button type="submit" class="btn-primary btn-sm"
                  onclick="return confirm('Send migration instructions to <?= htmlspecialchars($lic['email'], ENT_QUOTES) ?>?')">
            Send Migration Email
          </button>
        </form>
        <?php endif; ?>
      </div>
      <table style="font-size:.8rem">
        <tr><th>Fingerprint</th><th>Hostname</th><th>Activated</th><th>Action</th></tr>
        <?php foreach ($lic['machines'] as $m): ?>
        <tr>
          <td><code><?= htmlspecialchars($m['fingerprint'], ENT_QUOTES) ?></code></td>
          <td><?= htmlspecialchars($m['hostname'] ?: '—', ENT_QUOTES) ?></td>
          <td><?= htmlspecialchars(substr($m['activated_at'], 0, 10), ENT_QUOTES) ?></td>
          <td>
            <form method="post" style="margin:0"
                  onsubmit="return confirm('Deactivate this machine? The customer will need to re-register.')">
              <input type="hidden" name="csrf_token"    value="<?= htmlspecialchars($csrfToken, ENT_QUOTES) ?>">
              <input type="hidden" name="action"        value="deactivate_machine">
              <input type="hidden" name="machine_id"    value="<?= (int) $m['id'] ?>">
              <input type="hidden" name="license_key"   value="<?= htmlspecialchars($lic['license_key'], ENT_QUOTES) ?>">
              <input type="hidden" name="license_email" value="<?= htmlspecialchars($lic['email'], ENT_QUOTES) ?>">
              <button type="submit" class="btn-danger btn-sm">Deactivate</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </table>
    </div>
  <?php endforeach; ?>
  <?php if (!$hasMachines): ?>
  <p style="color:#9ca3af;font-style:italic;font-size:.82rem">No activated machines yet.</p>
  <?php endif; ?>


</div>

<script>
function copyText(id, btn) {
    navigator.clipboard.writeText(document.getElementById(id).textContent.trim()).then(() => {
        const orig = btn.textContent;
        btn.textContent = 'Copied!';
        setTimeout(() => btn.textContent = orig, 2000);
    });
}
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
