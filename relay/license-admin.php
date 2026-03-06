<?php
session_start();
/**
 * WikiHub License Admin Dashboard
 *
 * Access: https://oauth.wpfoss.com/license-admin.php
 * Protected by PHP-level Basic Auth (same .htpasswd as admin.php).
 *
 * Features:
 *  - Issue a new license (email + optional domain note)
 *  - View all issued licenses from Keygen
 *  - Revoke (expire) a license
 */

define('KEYGEN_ACCOUNT_ID',    '5fab1a1d-d97d-4ab6-a32c-8cedfdf831ff');
define('KEYGEN_PRODUCT_TOKEN', 'prod-3b39d9a7fcbf2f19de4c7bcbce51a3510d4d06103f5902812f99dba797e357bfv3');
define('KEYGEN_PRODUCT_ID',    '6f7ad7ee-2e45-4624-a40c-ead36bfe270f');

define('ZEPTOMAIL_KEY', 'wSsVR61y+R+iX/x+yjX+cu9pzFtUA1P2E04s0VGn4n75SPjK98c8xEXKUAGvSPNNRWJvFTcVorp4yx9UhDtb3IwpzA5WDyiF9mqRe1U4J3x17qnvhDzJX25VkROOKokMxgxonmhoFMxu');

function sendLicenseEmail(string $to, string $subject, string $htmlBody, string $plainBody): bool|string
{
    $payload = json_encode([
        'from'     => ['address' => 'noreply@wpfoss.com', 'name' => 'WikiHub'],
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
            'Authorization: Zoho-enczapikey ' . ZEPTOMAIL_KEY,
        ],
        CURLOPT_TIMEOUT        => 10,
    ]);
    $res  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($code === 200 || $code === 201) {
        return true;
    }

    if ($res) {
        $data = json_decode($res, true);
        if (isset($data['error']['details'][0]['message'])) {
            return $data['error']['details'][0]['message'];
        }
        if (isset($data['error']['message'])) {
            return $data['error']['message'];
        }
    }
    return $res ?: 'API unreachable';
}

// ── Basic Auth ─────────────────────────────────────────────────────────────────
$htpasswdPath = __DIR__ . '/.htpasswd';
if (!file_exists($htpasswdPath)) {
    header('HTTP/1.1 503 Service Unavailable');
    exit('Admin access is not configured. Upload .htpasswd to the relay directory.');
}

$authUser   = $_SERVER['PHP_AUTH_USER'] ?? '';
$authPass   = $_SERVER['PHP_AUTH_PW']   ?? '';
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
// ──────────────────────────────────────────────────────────────────────────────

$accountUrl = 'https://api.keygen.sh/v1/accounts/' . KEYGEN_ACCOUNT_ID;

function keygenRequest(string $method, string $url, ?array $payload = null): array
{
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/vnd.api+json',
            'Accept: application/vnd.api+json',
            'Authorization: Bearer ' . KEYGEN_PRODUCT_TOKEN,
        ],
        CURLOPT_TIMEOUT => 15,
    ];
    if ($payload !== null) {
        $opts[CURLOPT_POSTFIELDS] = json_encode($payload);
    }
    curl_setopt_array($ch, $opts);
    $res  = curl_exec($ch);
    $err  = curl_errno($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'err' => $err, 'body' => json_decode($res ?: '{}', true) ?? []];
}

$flash        = '';
$issuedKey    = '';
$issuedToken  = '';
$issuedEmail  = '';

// ── Handle POST actions (PRG — always redirect after POST) ────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'issue') {
        $email  = trim($_POST['email']  ?? '');
        $domain = trim($_POST['domain'] ?? '');

        if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $flash = 'error:Valid email address is required.';
        } else {
            // ── Check for an existing active license on this domain ─────────
            $dupFlash = '';
            if ($domain) {
                $existing = keygenRequest('GET', $accountUrl . '/licenses?limit=100');
                foreach ($existing['body']['data'] ?? [] as $lic) {
                    $licDomain = $lic['attributes']['metadata']['domain'] ?? '';
                    $licStatus = $lic['attributes']['status'] ?? '';
                    if ($licDomain === $domain && !in_array($licStatus, ['EXPIRED', 'REVOKED'], true)) {
                        $dupFlash = 'error:An active license already exists for domain ' . htmlspecialchars($domain, ENT_QUOTES) . '. Revoke or expire it first.';
                        break;
                    }
                }
            }

            if ($dupFlash) {
                $flash = $dupFlash;
            } else {
                // POST to license-create.php (reuse its logic via internal curl)
                $ch = curl_init('https://oauth.wpfoss.com/license-create.php');
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER  => true,
                    CURLOPT_POST            => true,
                    CURLOPT_POSTFIELDS      => json_encode(['email' => $email, 'domain' => $domain]),
                    CURLOPT_HTTPHEADER      => ['Content-Type: application/json'],
                    CURLOPT_USERPWD         => $authUser . ':' . $authPass,
                    CURLOPT_TIMEOUT         => 20,
                ]);
                $res  = curl_exec($ch);
                $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);

                $data = json_decode($res ?: '{}', true) ?? [];
                if ($code === 200 && isset($data['key'], $data['token'])) {
                    $issuedKey   = $data['key'];
                    $issuedToken = $data['token'];

                    // Dispatch Email
                    $subject = 'Your WikiHub License Info';
                    $html = "<div style=\"font-family: sans-serif; max-width: 600px; margin: 0 auto; line-height: 1.6; color: #333;\">
                               <p>Hi,</p>
                               <p>Your WikiHub license has been successfully issued. Please save the details below:</p>
                               <div style=\"background: #f4f4f5; padding: 16px; border-radius: 8px; margin: 20px 0; border: 1px solid #e4e4e7;\">
                                 <div style=\"margin-bottom: 12px;\">
                                   <p style=\"margin: 0 0 4px; font-weight: 600; font-size: 14px; color: #52525b;\">License Key</p>
                                   <code style=\"display: block; background: #fff; border: 1px solid #d4d4d8; padding: 10px 12px; border-radius: 4px; font-size: 16px; word-break: break-all; margin: 0;\">{$issuedKey}</code>
                                 </div>
                                 <div>
                                   <p style=\"margin: 0 0 4px; font-weight: 600; font-size: 14px; color: #52525b;\">License Token</p>
                                   <code style=\"display: block; background: #fff; border: 1px solid #d4d4d8; padding: 10px 12px; border-radius: 4px; font-size: 16px; word-break: break-all; margin: 0;\">{$issuedToken}</code>
                                 </div>
                               </div>
                               <p>Simply copy these values and paste them into your WikiHub Installer when prompted.</p>
                             </div>";
                    $plain = "Your WikiHub license has been issued.\n\nLicense Key: {$issuedKey}\nLicense Token: {$issuedToken}";

                    $emailRes = sendLicenseEmail($email, $subject, $html, $plain);

                    // Store issued details in session for one-time display after redirect
                    $_SESSION['issued_key']   = $issuedKey;
                    $_SESSION['issued_token'] = $issuedToken;
                    $_SESSION['issued_email'] = $email;
                    if ($emailRes !== true) {
                        $flash = 'success:License issued, but email failed: ' . htmlspecialchars($emailRes, ENT_QUOTES);
                    } else {
                        $flash = 'success:License issued successfully for ' . htmlspecialchars($email, ENT_QUOTES) . '.';
                    }
                } else {
                    $flash = 'error:' . htmlspecialchars($data['error'] ?? 'Failed to issue license', ENT_QUOTES);
                }
            }
        }
        // ── PRG: always redirect after issue POST ───────────────────────────
        header('Location: license-admin.php' . ($flash ? '?flash=' . urlencode($flash) : ''));
        exit;
    }

    if ($action === 'revoke') {
        $licenseId = $_POST['license_id'] ?? '';
        $licEmail  = $_POST['license_email'] ?? '';
        if ($licenseId) {
            $result = keygenRequest('DELETE', $accountUrl . '/licenses/' . urlencode($licenseId) . '/actions/revoke');
            if ($result['code'] === 200 || $result['code'] === 204) {
                $flash = 'success:License revoked.';
                if ($licEmail) {
                    $html = "<p>Hello,</p><p>Your WikiHub license has been permanently <b>revoked</b>. You no longer have access.</p>";
                    $plain = "Your WikiHub license has been permanently revoked. You no longer have access.";
                    $res = sendLicenseEmail($licEmail, 'WikiHub License Revoked', $html, $plain);
                    if ($res !== true) $flash .= ' (Email failed: ' . htmlspecialchars($res) . ')';
                }
            } else {
                $detail = $result['body']['errors'][0]['detail'] ?? 'Failed to revoke license';
                $flash  = 'error:' . htmlspecialchars($detail, ENT_QUOTES);
            }
        }
        header('Location: license-admin.php' . ($flash ? '?flash=' . urlencode($flash) : ''));
        exit;
    }

    if ($action === 'suspend') {
        $licenseId = $_POST['license_id'] ?? '';
        $licEmail  = $_POST['license_email'] ?? '';
        if ($licenseId) {
            $result = keygenRequest('POST', $accountUrl . '/licenses/' . urlencode($licenseId) . '/actions/suspend');
            if ($result['code'] === 200 || $result['code'] === 204) {
                $flash = 'success:License suspended.';
                if ($licEmail) {
                    $html = "<p>Hello,</p><p>Your WikiHub license has been <b>suspended</b>. Please contact the administrator at noreply@wpfoss.com immediately to restore access.</p>";
                    $plain = "Your WikiHub license has been suspended. Please contact the administrator at noreply@wpfoss.com immediately to restore access.";
                    $res = sendLicenseEmail($licEmail, 'WikiHub License Suspended', $html, $plain);
                    if ($res !== true) $flash .= ' (Email failed: ' . htmlspecialchars($res) . ')';
                }
            } else {
                $detail = $result['body']['errors'][0]['detail'] ?? 'Failed to suspend license';
                $flash  = 'error:' . htmlspecialchars($detail, ENT_QUOTES);
            }
        }
        header('Location: license-admin.php' . ($flash ? '?flash=' . urlencode($flash) : ''));
        exit;
    }

    if ($action === 'resume') {
        $licenseId = $_POST['license_id'] ?? '';
        $licEmail  = $_POST['license_email'] ?? '';
        if ($licenseId) {
            $result = keygenRequest('POST', $accountUrl . '/licenses/' . urlencode($licenseId) . '/actions/resume');
            if ($result['code'] === 200 || $result['code'] === 204) {
                $flash = 'success:License reactivated.';
                if ($licEmail) {
                    $html = "<p>Hello,</p><p>Your WikiHub license has been <b>reactivated</b>.</p>";
                    $plain = "Your WikiHub license has been reactivated.";
                    $res = sendLicenseEmail($licEmail, 'WikiHub License Reactivated', $html, $plain);
                    if ($res !== true) $flash .= ' (Email failed: ' . htmlspecialchars($res) . ')';
                }
            } else {
                $detail = $result['body']['errors'][0]['detail'] ?? 'Failed to reactivate license';
                $flash  = 'error:' . htmlspecialchars($detail, ENT_QUOTES);
            }
        }
        header('Location: license-admin.php' . ($flash ? '?flash=' . urlencode($flash) : ''));
        exit;
    }

    if ($action === 'deactivate_machine') {
        $machineId = $_POST['machine_id'] ?? '';
        if ($machineId) {
            $result = keygenRequest('DELETE', $accountUrl . '/machines/' . urlencode($machineId));
            if ($result['code'] === 200 || $result['code'] === 204) {
                $flash = 'success:Machine deactivated. Customer can now re-register on a new server.';
            } else {
                $detail = $result['body']['errors'][0]['detail'] ?? 'Failed to deactivate machine';
                $flash  = 'error:' . htmlspecialchars($detail, ENT_QUOTES);
            }
        }
        header('Location: license-admin.php' . ($flash ? '?flash=' . urlencode($flash) : ''));
        exit;
    }

    if ($action === 'send_reregister') {
        $licEmail  = trim($_POST['license_email'] ?? '');
        $licKey    = trim($_POST['license_key']   ?? '');
        if ($licEmail && $licKey) {
            $reregisterUrl = 'https://github.com/Akelo-Shaul/wikihub-releases/releases/latest/download/reregister.php';
            $html = "<div style=\"font-family:sans-serif;max-width:600px;margin:0 auto;line-height:1.6;color:#333\">
                       <p>Hi,</p>
                       <p>You've requested to move your WikiHub installation to a new server.</p>
                       <p><strong>Steps to re-register your license:</strong></p>
                       <ol style=\"margin:0 0 16px;padding-left:20px\">
                         <li>Download <a href=\"{$reregisterUrl}\">reregister.php</a> from the link below.</li>
                         <li>Upload it to the <code>php-server/public/</code> folder on your <strong>new server</strong>.</li>
                         <li>Open <code>https://your-new-domain.com/reregister.php</code> in your browser.</li>
                         <li>Click <strong>Re-Register License to This Server</strong>.</li>
                         <li>The script validates, updates your <code>.env</code>, and self-deletes.</li>
                       </ol>
                       <p><a href=\"{$reregisterUrl}\" style=\"background:#4f46e5;color:#fff;padding:10px 20px;border-radius:6px;text-decoration:none;font-weight:700\">Download reregister.php</a></p>
                       <p style=\"font-size:.85rem;color:#6b7280;margin-top:16px\">Your license key: <code>{$licKey}</code></p>
                     </div>";
            $plain = "WikiHub Server Migration\n\nDownload reregister.php here:\n{$reregisterUrl}\n\nUpload it to php-server/public/ on your new server and open it in your browser. The script will re-bind your license and self-delete.\n\nYour license key: {$licKey}";
            $res   = sendLicenseEmail($licEmail, 'WikiHub — Migrate to New Server', $html, $plain);
            $flash = $res === true
                ? 'success:Re-registration instructions sent to ' . htmlspecialchars($licEmail, ENT_QUOTES) . '.'
                : 'error:Email failed: ' . htmlspecialchars($res, ENT_QUOTES);
        }
        header('Location: license-admin.php' . ($flash ? '?flash=' . urlencode($flash) : ''));
        exit;
    }
}

// ── Fetch all licenses from Keygen ─────────────────────────────────────────────
$result   = keygenRequest('GET', $accountUrl . '/licenses?limit=100&include=policy');
$licenses = $result['body']['data'] ?? [];

// Parse flash from redirect
if (!$flash && isset($_GET['flash'])) {
    $flash = $_GET['flash'];
}

// Recover one-time issued details from session (set after PRG)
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
           min-height: 100vh; padding: 2rem 1rem; }
    .wrap { max-width: 900px; margin: 0 auto; }
    h1 { font-size: 1.5rem; font-weight: 800; color: #111; }
    .page-header { display:flex; justify-content:space-between; align-items:center; margin-bottom:1.5rem; flex-wrap:wrap; gap:.75rem; }
    .nav { display:flex; gap:.5rem; flex-wrap:wrap; }
    .nav a { font-size:.82rem; color:#6366f1; text-decoration:none; padding:.3rem .75rem;
             border:1px solid #c7d2fe; border-radius:6px; background:#eef2ff; }
    .nav a:hover { background:#e0e7ff; }
    .nav a.active { background:#6366f1; color:#fff; border-color:#6366f1; pointer-events:none; }
    h2 { font-size: .85rem; font-weight: 700; color: #6b7280; text-transform: uppercase;
         letter-spacing: .06em; margin: 1.5rem 0 .75rem; }
    .card { background: #fff; border: 1px solid #e5e7eb; border-radius: 10px;
            padding: 1.25rem 1.5rem; margin-bottom: 1.25rem; }
    label { display: block; font-size: .8rem; font-weight: 600; color: #374151;
            margin-bottom: .3rem; }
    input[type=email], input[type=text] {
      width: 100%; padding: .45rem .75rem; border: 1px solid #d1d5db;
      border-radius: 6px; font-size: .88rem; color: #111; outline: none; }
    input:focus { border-color: #6366f1; box-shadow: 0 0 0 3px rgba(99,102,241,.15); }
    .row { display: flex; gap: .75rem; margin-top: .75rem; }
    .row label { flex: 1; margin-bottom: 0; display: flex; flex-direction: column; gap: .3rem; }
    button { padding: .4rem .9rem; border: none; border-radius: 6px; cursor: pointer;
             font-size: .82rem; font-weight: 600; }
    .btn-primary { background: #4f46e5; color: #fff; }
    .btn-primary:hover { background: #4338ca; }
    .btn-warning { background: #d97706; color: #fff; }
    .btn-warning:hover { background: #b45309; }
    .btn-success { background: #059669; color: #fff; }
    .btn-success:hover { background: #047857; }
    .btn-danger  { background: #dc2626; color: #fff; }
    .btn-danger:hover  { background: #b91c1c; }
    .btn-sm { padding: .25rem .6rem; font-size: .75rem; }
    .submit-row { margin-top: 1rem; }
    .flash { padding: .65rem 1rem; border-radius: 7px; margin-bottom: 1rem; font-size: .85rem; }
    .flash.success { background: #d1fae5; color: #065f46; border: 1px solid #6ee7b7; }
    .flash.error   { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
    .result-box { background: #f0fdf4; border: 1px solid #86efac; border-radius: 8px;
                  padding: 1rem 1.25rem; margin-top: 1rem; }
    .result-box h3 { font-size: .82rem; font-weight: 700; color: #166534; margin-bottom: .6rem; }
    .result-box .field { margin-bottom: .5rem; }
    .result-box .field-label { font-size: .72rem; color: #6b7280; font-weight: 600; text-transform: uppercase; }
    .result-box .field-val { font-family: monospace; font-size: .85rem; background: #fff;
                              border: 1px solid #d1d5db; border-radius: 4px; padding: .25rem .5rem;
                              word-break: break-all; display: block; margin-top: .2rem; }
    .copy-btn { background: #e5e7eb; color: #374151; border: none; border-radius: 4px;
                padding: .15rem .5rem; font-size: .7rem; cursor: pointer; margin-left: .4rem; }
    .copy-btn:hover { background: #d1d5db; }
    table { width: 100%; border-collapse: collapse; background: #fff;
            border-radius: 8px; overflow: hidden; border: 1px solid #e5e7eb; }
    th, td { text-align: left; padding: .6rem .9rem; font-size: .82rem; }
    th { background: #f9fafb; color: #6b7280; font-size: .72rem; font-weight: 700;
         text-transform: uppercase; letter-spacing: .05em; border-bottom: 1px solid #e5e7eb; }
    td { border-bottom: 1px solid #f3f4f6; }
    tr:last-child td { border-bottom: none; }
    .badge { display: inline-block; padding: .12rem .5rem; border-radius: 4px;
             font-size: .68rem; font-weight: 700; }
    .badge-active  { background: #d1fae5; color: #065f46; }
    .badge-expired { background: #fee2e2; color: #991b1b; }
    .badge-suspended { background: #fef3c7; color: #92400e; }
    .badge-revoked { background: #f3f4f6; color: #6b7280; }
    .key-mono { font-family: monospace; font-size: .8rem; letter-spacing: .02em; }
    .empty { color: #9ca3af; font-style: italic; padding: 1rem .9rem; }
    .count { font-size: .75rem; color: #9ca3af; margin-left: .4rem; font-weight: 400; }
  </style>
</head>
<body>
<div class="wrap">
  <div class="page-header">
    <h1>WikiHub — License Admin</h1>
    <nav class="nav">
      <a href="license-admin.php" class="active">Licenses</a>
      <a href="rollout-admin.php">Rollout</a>
      <a href="admin.php">Google Admin</a>
    </nav>
  </div>

  <?php if ($flashMsg): ?>
  <div class="flash <?= $flashType === 'success' ? 'success' : 'error' ?>">
    <?= htmlspecialchars($flashMsg, ENT_QUOTES) ?>
  </div>
  <?php endif; ?>

  <!-- ── Issue License ───────────────────────────────────────────────────── -->
  <h2>Issue New License</h2>
  <div class="card">
    <form method="post">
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
      <h3>License issued for <?= htmlspecialchars($issuedEmail, ENT_QUOTES) ?> — copy these and email to customer</h3>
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

  <!-- ── Issued Licenses ─────────────────────────────────────────────────── -->
  <h2>Issued Licenses <span class="count">(<?= count($licenses) ?>)</span></h2>
  <table>
    <tr>
      <th>License Key</th>
      <th>Customer / Domain</th>
      <th>Created</th>
      <th>Status</th>
      <th>Action</th>
    </tr>
    <?php if ($licenses): ?>
      <?php foreach ($licenses as $lic): ?>
        <?php
          $attrs   = $lic['attributes'] ?? [];
          $meta    = $attrs['metadata']  ?? [];
          $licId   = $lic['id']          ?? '';
          $key     = $attrs['key']       ?? '';
          $name    = $attrs['name']      ?? '';
          $email   = $meta['email']      ?? '';
          $domain  = $meta['domain']     ?? '';
          $created = substr($attrs['created'] ?? '', 0, 10);
          $status  = $attrs['status']    ?? 'unknown';
          $badgeCls = match(strtolower($status)) {
              'active'    => 'badge-active',
              'expired'   => 'badge-expired',
              'suspended' => 'badge-suspended',
              default     => 'badge-revoked',
          };
        ?>
        <tr>
          <td><span class="key-mono"><?= htmlspecialchars(substr($key, 0, 19) . (strlen($key) > 19 ? '…' : ''), ENT_QUOTES) ?></span></td>
          <td>
            <?php if ($email): ?><div><?= htmlspecialchars($email, ENT_QUOTES) ?></div><?php endif; ?>
            <?php if ($domain): ?><div style="font-size:.75rem;color:#6b7280"><?= htmlspecialchars($domain, ENT_QUOTES) ?></div><?php endif; ?>
            <?php if (!$email && !$domain): ?><span style="color:#9ca3af">—</span><?php endif; ?>
          </td>
          <td><?= htmlspecialchars($created, ENT_QUOTES) ?></td>
          <td><span class="badge <?= $badgeCls ?>"><?= ucfirst(htmlspecialchars($status, ENT_QUOTES)) ?></span></td>
          <td style="white-space: nowrap;">
            <?php if (strtolower($status) === 'active'): ?>
            <form method="post" onsubmit="return confirm('Suspend this license? Users will see a suspended message.')" style="display: inline-block; margin: 0; padding-right: 0.25rem;">
              <input type="hidden" name="action"        value="suspend">
              <input type="hidden" name="license_id"    value="<?= htmlspecialchars($licId, ENT_QUOTES) ?>">
              <input type="hidden" name="license_email" value="<?= htmlspecialchars($email, ENT_QUOTES) ?>">
              <button type="submit" class="btn-warning btn-sm">Suspend</button>
            </form>
            <form method="post" onsubmit="return confirm('Revoke this license permanently?')" style="display: inline-block; margin: 0;">
              <input type="hidden" name="action"        value="revoke">
              <input type="hidden" name="license_id"    value="<?= htmlspecialchars($licId, ENT_QUOTES) ?>">
              <input type="hidden" name="license_email" value="<?= htmlspecialchars($email, ENT_QUOTES) ?>">
              <button type="submit" class="btn-danger btn-sm">Revoke</button>
            </form>
            <?php elseif (strtolower($status) === 'suspended'): ?>
            <form method="post" onsubmit="return confirm('Reactivate this license?')" style="display: inline-block; margin: 0; padding-right: 0.25rem;">
              <input type="hidden" name="action"        value="resume">
              <input type="hidden" name="license_id"    value="<?= htmlspecialchars($licId, ENT_QUOTES) ?>">
              <input type="hidden" name="license_email" value="<?= htmlspecialchars($email, ENT_QUOTES) ?>">
              <button type="submit" class="btn-success btn-sm">Reactivate</button>
            </form>
            <form method="post" onsubmit="return confirm('Revoke this license permanently?')" style="display: inline-block; margin: 0;">
              <input type="hidden" name="action"        value="revoke">
              <input type="hidden" name="license_id"    value="<?= htmlspecialchars($licId, ENT_QUOTES) ?>">
              <input type="hidden" name="license_email" value="<?= htmlspecialchars($email, ENT_QUOTES) ?>">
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

  <!-- ── Manage Machines ──────────────────────────────────────────────────── -->
  <h2>Manage Machines</h2>
  <p style="font-size:.82rem;color:#6b7280;margin-bottom:.75rem">
    Deactivate a machine to allow the customer to re-register on a new server.
    After deactivating, send them the re-registration email.
  </p>
  <?php
    // Load machines for all licenses in one request (100 limit)
    $machResult = keygenRequest('GET', $accountUrl . '/machines?limit=100');
    $machines   = $machResult['body']['data'] ?? [];

    // Index machines by license ID
    $machinesByLicense = [];
    foreach ($machines as $m) {
        $licRef = $m['relationships']['license']['data']['id'] ?? null;
        if ($licRef) $machinesByLicense[$licRef][] = $m;
    }

    // Build license lookup for email/key
    $licenseById = [];
    foreach ($licenses as $lic) {
        $licenseById[$lic['id']] = $lic;
    }
  ?>
  <?php foreach ($licenses as $lic): ?>
    <?php
      $licId   = $lic['id'] ?? '';
      $attrs   = $lic['attributes'] ?? [];
      $meta    = $attrs['metadata'] ?? [];
      $email   = $meta['email'] ?? '';
      $key     = $attrs['key']   ?? '';
      $status  = $attrs['status'] ?? 'unknown';
      $licMachines = $machinesByLicense[$licId] ?? [];
      if (empty($licMachines)) continue;
    ?>
    <div class="card" style="margin-bottom:.75rem">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.75rem">
        <div>
          <span class="key-mono" style="font-size:.82rem"><?= htmlspecialchars(substr($key, 0, 19) . '…', ENT_QUOTES) ?></span>
          <?php if ($email): ?>
            <span style="color:#6b7280;font-size:.78rem;margin-left:.5rem"><?= htmlspecialchars($email, ENT_QUOTES) ?></span>
          <?php endif; ?>
        </div>
        <?php if ($email && $key): ?>
        <form method="post" style="margin:0">
          <input type="hidden" name="action"        value="send_reregister">
          <input type="hidden" name="license_email" value="<?= htmlspecialchars($email, ENT_QUOTES) ?>">
          <input type="hidden" name="license_key"   value="<?= htmlspecialchars($key,   ENT_QUOTES) ?>">
          <button type="submit" class="btn-primary btn-sm"
                  onclick="return confirm('Send server migration instructions to <?= htmlspecialchars($email, ENT_QUOTES) ?>?')">
            Send Migration Email
          </button>
        </form>
        <?php endif; ?>
      </div>

      <table style="font-size:.8rem">
        <tr>
          <th>Fingerprint</th>
          <th>Hostname</th>
          <th>Activated</th>
          <th>Action</th>
        </tr>
        <?php foreach ($licMachines as $m): ?>
          <?php
            $mAttrs  = $m['attributes'] ?? [];
            $mId     = $m['id'] ?? '';
            $mFprint = $mAttrs['fingerprint'] ?? '—';
            $mHost   = $mAttrs['hostname']    ?? $mAttrs['name'] ?? '—';
            $mDate   = substr($mAttrs['created'] ?? '', 0, 10);
          ?>
          <tr>
            <td><code><?= htmlspecialchars($mFprint, ENT_QUOTES) ?></code></td>
            <td><?= htmlspecialchars($mHost, ENT_QUOTES) ?></td>
            <td><?= htmlspecialchars($mDate, ENT_QUOTES) ?></td>
            <td>
              <form method="post" style="margin:0"
                    onsubmit="return confirm('Deactivate this machine? The customer will need to re-register.')">
                <input type="hidden" name="action"     value="deactivate_machine">
                <input type="hidden" name="machine_id" value="<?= htmlspecialchars($mId, ENT_QUOTES) ?>">
                <button type="submit" class="btn-danger btn-sm">Deactivate</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </table>
    </div>
  <?php endforeach; ?>

  <?php if (empty($machines)): ?>
  <p style="color:#9ca3af;font-style:italic;font-size:.82rem">No activated machines yet.</p>
  <?php endif; ?>

</div>

<script>
function copyText(id, btn) {
    const el = document.getElementById(id);
    navigator.clipboard.writeText(el.textContent.trim()).then(() => {
        const orig = btn.textContent;
        btn.textContent = 'Copied!';
        setTimeout(() => btn.textContent = orig, 2000);
    });
}
</script>
</body>
</html>
