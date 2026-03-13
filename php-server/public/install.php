<?php
/**
 * WikiHub — Web Installer
 *
 * Place this file in php-server/public/ and open it in your browser once.
 * It will create the .env file, run all SQL migrations, and create the
 * first owner account.  The file self-deletes on success.
 *
 * SECURITY: Delete this file immediately if you need to abandon the install.
 */

session_start();

define('ENV_PATH',    __DIR__ . '/.env');
define('SCHEMA_PATH', dirname(__DIR__) . '/database/schema.sql');
define('BASE_PATH',   dirname(__DIR__));
define('RELAY_URL',   'https://oauth.wpfoss.com');

// ── Helpers ───────────────────────────────────────────────────────────────────

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function randHex(int $bytes = 32): string
{
    return bin2hex(random_bytes($bytes));
}

// ── Already installed guard ───────────────────────────────────────────────────

function detectInstalled(): bool
{
    if (!file_exists(ENV_PATH)) {
        return false;
    }
    $lines = @file(ENV_PATH, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!$lines) {
        return false;
    }
    $env = [];
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        if (str_contains($line, '=')) {
            [$k, $v] = explode('=', $line, 2);
            $env[trim($k)] = trim($v);
        }
    }
    if (empty($env['DB_NAME']) || empty($env['DB_USER'])) {
        return false;
    }
    try {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $env['DB_HOST'] ?? 'localhost',
            $env['DB_PORT'] ?? '3306',
            $env['DB_NAME']
        );
        $pdo   = new PDO($dsn, $env['DB_USER'] ?? '', $env['DB_PASS'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $count = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        return $count > 0;
    } catch (Exception $e) {
        return false;
    }
}

if (detectInstalled()) {
    header('Location: /');
    exit;
}

// ── Step 0B — License validation (AJAX-style POST) ────────────────────────────

$licenseError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'validate_license') {
    $licKey         = trim($_POST['license_key']   ?? '');
    $licToken       = trim($_POST['license_token'] ?? '');
    $fingerprint    = md5(($_SERVER['HTTP_HOST'] ?? '') . ($_SERVER['SERVER_ADDR'] ?? ''));

    if (!$licKey || !$licToken) {
        $licenseError = 'Both License Key and License Token are required.';
    } else {
        $ch = curl_init(RELAY_URL . '/validate-license.php');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode([
                'key'         => $licKey,
                'token'       => $licToken,
                'fingerprint' => $fingerprint,
                'domain'      => $post['app_url'] ?? '',
            ]),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_TIMEOUT    => 15,
        ]);
        $res    = curl_exec($ch);
        $curlErr = curl_errno($ch);
        curl_close($ch);

        if ($curlErr) {
            $licenseError = 'Could not reach the license server. Please check your internet connection and try again.';
        } else {
            $data = json_decode($res ?: '{}', true) ?? [];
            if ($data['valid'] ?? false) {
                $_SESSION['license_valid']       = true;
                $_SESSION['license_key']         = $licKey;
                $_SESSION['license_token']       = $licToken;
                $_SESSION['license_fingerprint'] = $fingerprint;
            } else {
                $licenseError = $data['detail'] ?? 'License validation failed. Please check your key and token.';
            }
        }
    }
}

// ── Process install form ───────────────────────────────────────────────────────

$errors   = [];
$success  = false;
$setupUrl = null;

$post = [
    'db_host'          => trim($_POST['db_host']          ?? 'localhost'),
    'db_port'          => trim($_POST['db_port']          ?? '3306'),
    'db_name'          => trim($_POST['db_name']          ?? ''),
    'db_user'          => trim($_POST['db_user']          ?? ''),
    'db_pass'          => trim($_POST['db_pass']          ?? ''),
    'jwt_secret'       => randHex(32),  // Auto-generated server-side
    'app_url'          => rtrim(trim($_POST['app_url']    ?? ''), '/'),
    'org_name'         => trim($_POST['org_name']         ?? ''),
    'owner_username'   => trim($_POST['owner_username']   ?? ''),
    'owner_email'      => trim($_POST['owner_email']      ?? ''),
    'owner_password'   => trim($_POST['owner_password']   ?? ''),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'install') {

    // Block install if license not validated
    if (empty($_SESSION['license_valid'])) {
        $errors[] = 'License must be validated before installing.';
    }

    // Validate
    if (empty($post['db_name']))          $errors[] = 'Database name is required.';
    if (empty($post['db_user']))          $errors[] = 'Database user is required.';
    if (empty($post['app_url']))          $errors[] = 'App URL (frontend) is required.';
    if (empty($post['org_name']))         $errors[] = 'Organisation name is required.';
    if (empty($post['owner_username']))   $errors[] = 'Owner username is required.';
    if (strlen($post['owner_username']) > 20) $errors[] = 'Username must be 20 characters or fewer.';
    if (empty($post['owner_email']) || !filter_var($post['owner_email'], FILTER_VALIDATE_EMAIL))
        $errors[] = 'A valid owner email is required.';
    if (empty($post['owner_password']))   $errors[] = 'Owner password is required.';
    if (strlen($post['owner_password']) < 8) $errors[] = 'Password must be at least 8 characters.';

    if (empty($errors)) {
        // ── Step 1: test DB connection with a friendly error ───────────────
        $pdo = null;
        try {
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                $post['db_host'], $post['db_port'], $post['db_name']
            );
            $pdo = new PDO($dsn, $post['db_user'], $post['db_pass'], [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
        } catch (PDOException $e) {
            $code = isset($e->errorInfo[1]) ? (int)$e->errorInfo[1] : 0;
            switch ($code) {
                case 1045: case 1044:
                    $errors[] = 'Database access denied — check your username and password.';
                    break;
                case 1049:
                    $errors[] = 'Database "' . h($post['db_name']) . '" does not exist. Create it in MySQL first, then re-run the installer.';
                    break;
                case 2002: case 2003: case 2005:
                    $errors[] = 'Cannot connect to MySQL at ' . h($post['db_host']) . ':' . h($post['db_port']) . ' — is the server running?';
                    break;
                default:
                    $errors[] = 'Database connection failed: ' . $e->getMessage();
            }
        }
    }

    if (empty($errors) && $pdo) {
        try {

            // ── Run schema (skip if tables already exist) ──────────────────
            $orgTableExists = (int) $pdo->query(
                "SELECT COUNT(*) FROM information_schema.tables
                 WHERE table_schema = DATABASE() AND table_name = 'organizations'"
            )->fetchColumn();

            if ($orgTableExists === 0) {
                if (!file_exists(SCHEMA_PATH)) {
                    throw new RuntimeException('Schema file not found at: ' . SCHEMA_PATH);
                }
                $sql = file_get_contents(SCHEMA_PATH);
                if ($sql === false) {
                    throw new RuntimeException('Could not read schema file at: ' . SCHEMA_PATH);
                }

                // Strip /* ... */ block comments (multiline) then -- line comments
                $sql = preg_replace('/\/\*.*?\*\//s', '', $sql);
                $sql = preg_replace('/--[^\n]*/', '', $sql);

                $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
                foreach (explode(';', $sql) as $stmt) {
                    $stmt = trim($stmt);
                    if ($stmt === '') continue;
                    try {
                        $pdo->exec($stmt);
                    } catch (PDOException $e) {
                        $mysqlCode = isset($e->errorInfo[1]) ? (int)$e->errorInfo[1] : 0;
                        if (!in_array($mysqlCode, [1050, 1060, 1061, 1091], true)) {
                            throw $e;
                        }
                    }
                }
                $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

                $created = (int) $pdo->query(
                    "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()"
                )->fetchColumn();
                if ($created < 5) {
                    throw new RuntimeException(
                        'Schema execution created only ' . $created . ' table(s). ' .
                        'Try running php-server/database/schema.sql manually in MySQL Workbench, ' .
                        'then run the installer again.'
                    );
                }
            }

            // ── Create organisation ────────────────────────────────────────
            $pdo->prepare(
                "INSERT INTO organizations (name, status, is_verified) VALUES (?, 'verified', 1)"
            )->execute([$post['org_name']]);
            $orgId = (int) $pdo->lastInsertId();

            // ── Create owner user ──────────────────────────────────────────
            $hash = password_hash($post['owner_password'], PASSWORD_BCRYPT);
            $pdo->prepare(
                "INSERT INTO users (username, email, password, verified, organization_id)
                 VALUES (?, ?, ?, 1, ?)"
            )->execute([$post['owner_username'], $post['owner_email'], $hash, $orgId]);
            $userId = (int) $pdo->lastInsertId();

            // ── Assign roles ───────────────────────────────────────────────
            $roleStmt = $pdo->prepare("INSERT INTO user_roles (user_id, role) VALUES (?, ?)");
            $roleStmt->execute([$userId, 'ROLE_USER']);
            $roleStmt->execute([$userId, 'ROLE_ADMIN']);
            $roleStmt->execute([$userId, 'ROLE_OWNER']);

            // ── Seed default categories ────────────────────────────────────
            $defaultCategories = [
                '01. Operations',
                '02. Clients',
                '03. Marketing',
                '04. Finance',
                '05. HR & Admin',
                '06. Templates & Assets',
                '07. Compliance & Legal',
            ];
            $catStmt = $pdo->prepare(
                "INSERT INTO categories (title, organization_id, min_role, visibility) VALUES (?, ?, 'ROLE_USER', 'public')"
            );
            $catIds = [];
            foreach ($defaultCategories as $catTitle) {
                $catStmt->execute([$catTitle, $orgId]);
                $catIds[] = (int) $pdo->lastInsertId();
            }
            $pdo->prepare("UPDATE users SET dashboard_category_ids = ? WHERE id = ?")
                ->execute([json_encode($catIds), $userId]);

            // ── Write .env ─────────────────────────────────────────────────
            $appEnv = str_contains($post['app_url'], 'localhost') ? 'local' : 'production';
            $env  = "DB_HOST={$post['db_host']}\n";
            $env .= "DB_PORT={$post['db_port']}\n";
            $env .= "DB_NAME={$post['db_name']}\n";
            $env .= "DB_USER={$post['db_user']}\n";
            $env .= "DB_PASS={$post['db_pass']}\n";
            $env .= "\n";
            $env .= "JWT_SECRET={$post['jwt_secret']}\n";
            $env .= "\n";
            $env .= "CORS_ORIGIN={$post['app_url']}\n";
            $env .= "\n";
            $env .= "SMTP_HOST=smtp.zeptomail.com\n";
            $env .= "SMTP_USER=emailapikey\n";
            $env .= "SMTP_PASS=wSsVR61y+R+iX/x+yjX+cu9pzFtUA1P2E04s0VGn4n75SPjK98c8xEXKUAGvSPNNRWJvFTcVorp4yx9UhDtb3IwpzA5WDyiF9mqRe1U4J3x17qnvhDzJX25VkROOKokMxgxonmhoFMxu\n";
            $env .= "SMTP_PORT=587\n";
            $env .= "SMTP_FROM=noreply@wpfoss.com\n";
            $env .= "SMTP_FROM_NAME={$post['org_name']}\n";
            $env .= "\n";
            $env .= "GOOGLE_CLIENT_ID=579306323990-q3s5klr7tqenr4r9s1k4mu7b6j5amot2.apps.googleusercontent.com\n";
            $env .= "OAUTH_PROXY_URL=https://oauth.wpfoss.com/relay.php\n";
            $env .= "\n";
            $env .= "APP_URL={$post['app_url']}\n";
            $env .= "APP_ENV={$appEnv}\n";
            $env .= "\n";
            $env .= "WPFOSS_LICENSE_KEY={$_SESSION['license_key']}\n";
            $env .= "WPFOSS_LICENSE_TOKEN={$_SESSION['license_token']}\n";
            $env .= "WPFOSS_LICENSE_FINGERPRINT={$_SESSION['license_fingerprint']}\n";

            file_put_contents(ENV_PATH, $env);

            $success = true;
            session_destroy();
            @unlink(__FILE__); // self-delete

            // Notify relay of new installation (fire-and-forget, ignore failures)
            if ($post['app_url']) {
                $ch = curl_init(RELAY_URL . '/register.php');
                curl_setopt_array($ch, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_POST           => true,
                    CURLOPT_POSTFIELDS     => json_encode(['domain' => $post['app_url']]),
                    CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
                    CURLOPT_TIMEOUT        => 3,
                ]);
                @curl_exec($ch);
                curl_close($ch);
            }

        } catch (Exception $e) {
            $errors[] = $e->getMessage();
        }
    }
}

$licenseValid = !empty($_SESSION['license_valid']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>WikiHub Installer</title>
<style>
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: system-ui, -apple-system, sans-serif; background: #f3f4f6;
       min-height: 100vh; padding: 2rem 1rem; }
.wrap { max-width: 560px; margin: 0 auto; }
h1 { font-size: 1.6rem; font-weight: 800; color: #111; }
.tagline { color: #6b7280; margin-top: .25rem; margin-bottom: 2rem; font-size: .9rem; }
.card { background: #fff; border-radius: 12px; border: 1px solid #e5e7eb;
        padding: 1.75rem; margin-bottom: 1.25rem; }
.card-title { font-size: .7rem; font-weight: 700; color: #9ca3af;
              text-transform: uppercase; letter-spacing: .08em; margin-bottom: 1rem; }
.row { margin-bottom: 1rem; }
.row:last-child { margin-bottom: 0; }
label { display: block; font-size: .8rem; font-weight: 600; color: #374151; margin-bottom: .35rem; }
input[type=text], input[type=email], input[type=password], input[type=url], input[type=number] {
    width: 100%; padding: .55rem .75rem; border: 1px solid #d1d5db; border-radius: 8px;
    font-size: .9rem; outline: none; background: #fff; }
input:focus { border-color: #6366f1; box-shadow: 0 0 0 3px rgba(99,102,241,.12); }
.hint { font-size: .75rem; color: #9ca3af; margin-top: .3rem; }
.cols2 { display: grid; grid-template-columns: 1fr 1fr; gap: .75rem; }
.cols3 { display: grid; grid-template-columns: 2fr 1fr; gap: .75rem; }
.errors { background: #fef2f2; border: 1px solid #fecaca; border-radius: 8px;
          padding: 1rem; margin-bottom: 1.25rem; }
.errors p { color: #b91c1c; font-size: .85rem; margin-bottom: .25rem; }
.errors p:last-child { margin-bottom: 0; }
.submit-btn { width: 100%; padding: .8rem; background: #6366f1; color: #fff;
              border: none; border-radius: 10px; font-size: 1rem; font-weight: 700;
              cursor: pointer; margin-top: .5rem; }
.submit-btn:hover { background: #4f46e5; }
.submit-btn:disabled { background: #a5b4fc; cursor: not-allowed; }
.success-card { background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 12px;
                padding: 2rem; text-align: center; }
.success-card h2 { color: #166534; font-size: 1.3rem; margin-bottom: .5rem; }
.success-card p { color: #15803d; font-size: .9rem; }
.success-card a { display: inline-block; margin-top: 1.25rem; padding: .7rem 2rem;
                  background: #16a34a; color: #fff; border-radius: 8px;
                  text-decoration: none; font-weight: 700; }
.note { background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 8px;
        padding: .75rem 1rem; font-size: .8rem; color: #1e40af; margin-bottom: 1rem; }
/* ── Legal checkboxes ── */
.check-row { display: flex; align-items: flex-start; gap: .6rem; margin-bottom: .75rem;
             font-size: .85rem; color: #374151; }
.check-row:last-child { margin-bottom: 0; }
.check-row input[type=checkbox] { width: 1rem; height: 1rem; flex-shrink: 0;
                                   margin-top: .15rem; accent-color: #6366f1; }
.check-row a { color: #6366f1; }
/* ── License validation ── */
.license-error { background: #fef2f2; border: 1px solid #fecaca; border-radius: 8px;
                 padding: .75rem 1rem; font-size: .82rem; color: #b91c1c; margin-top: .75rem; }
.license-ok { background: #f0fdf4; border: 1px solid #86efac; border-radius: 8px;
              padding: .75rem 1rem; font-size: .82rem; color: #166534; display: flex;
              align-items: center; gap: .5rem; }
.step-badge { display: inline-block; background: #e0e7ff; color: #4338ca;
              font-size: .65rem; font-weight: 800; text-transform: uppercase;
              letter-spacing: .08em; padding: .15rem .5rem; border-radius: 4px;
              margin-right: .4rem; }
</style>
</head>
<body>
<div class="wrap">
  <h1>WikiHub</h1>
  <p class="tagline">One-time installer — creates your database, .env, and owner account.</p>

<?php if ($success): ?>
  <div class="success-card">
    <h2>Installation Complete</h2>
    <p>Database initialised, .env written, and owner account created.<br>
       This installer has been deleted for security.</p>
    <a href="<?= h($post['app_url']) ?>">Open WikiHub &rarr;</a>
  </div>

<?php elseif (!$licenseValid): ?>

  <!-- ══ Step 0A — Legal Agreements ════════════════════════════════════════ -->
  <div class="card" id="legal-card">
    <div class="card-title"><span class="step-badge">Step 1 of 3</span> Legal Agreements</div>
    <div class="check-row">
      <input type="checkbox" id="agree-tos" onchange="updateLicenseBtn()">
      <label for="agree-tos" style="margin:0">
        I agree to the <a href="<?= h(rtrim(((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? ''), '/')) ?>/terms" target="_blank">Terms of Service</a>
      </label>
    </div>
    <div class="check-row">
      <input type="checkbox" id="agree-pp" onchange="updateLicenseBtn()">
      <label for="agree-pp" style="margin:0">
        I agree to the <a href="<?= h(rtrim(((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? ''), '/')) ?>/privacy" target="_blank">Privacy Policy</a>
      </label>
    </div>
    <div class="check-row">
      <input type="checkbox" id="agree-lic" onchange="updateLicenseBtn()">
      <label for="agree-lic" style="margin:0">
        I agree to the <a href="<?= h(rtrim(((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? ''), '/')) ?>/eula" target="_blank">WikiHub End User License Agreement</a>
      </label>
    </div>
  </div>

  <!-- ══ Step 0B — License Validation ══════════════════════════════════════ -->
  <div class="card" id="license-card" style="opacity:.45;pointer-events:none">
    <div class="card-title"><span class="step-badge">Step 2 of 3</span> License Key</div>
    <p class="hint" style="margin-bottom:.75rem;font-size:.82rem;color:#374151">
      Enter the License Key and License Token emailed to you after purchase.
    </p>
    <form method="post" id="license-form">
      <input type="hidden" name="action" value="validate_license">
      <div class="row">
        <label>License Key</label>
        <input type="text" name="license_key" placeholder="XXXXXX-XXXXXX-XXXXXX-XXXXXX-XXXXXX-XXXXXX"
               autocomplete="off" spellcheck="false"
               value="<?= h($_POST['license_key'] ?? '') ?>">
      </div>
      <div class="row">
        <label>License Token</label>
        <input type="text" name="license_token" placeholder="key/..."
               autocomplete="off" spellcheck="false"
               value="<?= h($_POST['license_token'] ?? '') ?>">
        <p class="hint">The token is a long string starting with <code>key/</code></p>
      </div>
      <?php if ($licenseError): ?>
      <div class="license-error"><?= h($licenseError) ?></div>
      <?php endif; ?>
      <button type="submit" class="submit-btn" id="validate-btn" disabled>Validate License</button>
    </form>
  </div>

  <script>
  function updateLicenseBtn() {
    const allChecked = ['agree-tos','agree-pp','agree-lic'].every(id => document.getElementById(id).checked);
    const card = document.getElementById('license-card');
    const btn  = document.getElementById('validate-btn');
    card.style.opacity      = allChecked ? '1'    : '.45';
    card.style.pointerEvents = allChecked ? 'auto' : 'none';
    btn.disabled = !allChecked;
  }
  // If coming back after a validation error, keep checkboxes checked
  <?php if ($licenseError): ?>
  ['agree-tos','agree-pp','agree-lic'].forEach(id => { document.getElementById(id).checked = true; });
  updateLicenseBtn();
  <?php endif; ?>
  </script>

<?php else: ?>

  <!-- ══ Step 3 — Setup ════════════════════════════════════════════════════ -->

  <?php if ($errors): ?>
    <div class="errors">
      <?php foreach ($errors as $err): ?>
        <p>&#9888; <?= h($err) ?></p>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <div class="license-ok">
    <span>&#10003;</span>
    <span>License validated &mdash; complete setup below.</span>
  </div>
  <br>

  <div class="note">
    Email is pre-configured
  </div>

  <form method="post">
    <input type="hidden" name="action" value="install">

    <!-- ── Database ─────────────────────────────────────────────────────── -->
    <div class="card">
      <div class="card-title"><span class="step-badge">Step 3 of 3</span> Setup</div>
      <div class="card-title">Database</div>
      <div class="cols3 row">
        <div>
          <label>Host</label>
          <input type="text" name="db_host" value="<?= h($post['db_host']) ?>" placeholder="localhost">
        </div>
        <div>
          <label>Port</label>
          <input type="number" name="db_port" value="<?= h($post['db_port']) ?>" placeholder="3306">
        </div>
      </div>
      <div class="row">
        <label>Database Name</label>
        <input type="text" name="db_name" value="<?= h($post['db_name']) ?>" placeholder="wikihub_db">
      </div>
      <div class="cols2 row">
        <div>
          <label>DB User</label>
          <input type="text" name="db_user" value="<?= h($post['db_user']) ?>" placeholder="wikihub">
        </div>
        <div>
          <label>DB Password</label>
          <input type="password" name="db_pass" value="<?= h($post['db_pass']) ?>" placeholder="&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;">
        </div>
      </div>
    </div>

    <!-- ── Security ─────────────────────────────────────────────────────── -->
    <div class="card">
      <div class="card-title">Security</div>
      <div class="row">
        <label>App URL <span style="font-weight:400;color:#9ca3af">(your frontend / React URL)</span></label>
        <input type="url" name="app_url"
               value="<?= h($post['app_url'] ?: ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? '')) ?>"
               placeholder="https://yourdomain.com">
        <p class="hint">Used for CORS &mdash; must match where your React app is served from.</p>
      </div>
    </div>

    <!-- ── Organisation & Owner ──────────────────────────────────────────── -->
    <div class="card">
      <div class="card-title">Organisation &amp; Owner Account</div>
      <div class="row">
        <label>Organisation Name</label>
        <input type="text" name="org_name" value="<?= h($post['org_name']) ?>" placeholder="Acme Corp">
      </div>
      <div class="cols2 row">
        <div>
          <label>Owner Username</label>
          <input type="text" name="owner_username" value="<?= h($post['owner_username']) ?>"
                 placeholder="admin" maxlength="20">
        </div>
        <div>
          <label>Owner Email</label>
          <input type="email" name="owner_email" value="<?= h($post['owner_email']) ?>"
                 placeholder="admin@example.com">
        </div>
      </div>
      <div class="row">
        <label>Owner Password <span style="font-weight:400;color:#9ca3af">(min 8 characters)</span></label>
        <input type="password" name="owner_password" placeholder="&bull;&bull;&bull;&bull;&bull;&bull;&bull;&bull;">
      </div>
    </div>

    <button type="submit" class="submit-btn">Install WikiHub</button>
  </form>

<?php endif; ?>
</div>

</body>
</html>
