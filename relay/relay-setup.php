<?php
/**
 * WikiHub Relay — First-Run Setup
 * Access: https://oauth.wpfoss.com/relay-setup.php
 *
 * Run ONCE after uploading relay files to a fresh server.
 * Creates the 6 MySQL tables and the first admin account.
 * Writes db-config.php with the provided credentials.
 *
 * After completing setup, delete or rename this file — it has no auth protection.
 */

$dbConfigPath = __DIR__ . '/db-config.php';
$alreadySetup = file_exists($dbConfigPath);

$error   = '';
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['delete_self'])) {
    $dbHost    = trim($_POST['db_host']     ?? '');
    $dbName    = trim($_POST['db_name']     ?? '');
    $dbUser    = trim($_POST['db_user']     ?? '');
    $dbPass    = $_POST['db_pass']          ?? '';
    $adminUser = trim($_POST['admin_user']  ?? '');
    $adminEmail= trim($_POST['admin_email'] ?? '');
    $adminPass = $_POST['admin_pass']       ?? '';
    $adminPass2= $_POST['admin_pass2']      ?? '';

    if (!$dbHost || !$dbName || !$dbUser || !$adminUser || !$adminEmail || !$adminPass) {
        $error = 'All fields are required.';
    } elseif (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
        $error = 'Invalid admin email address.';
    } elseif (strlen($adminPass) < 8) {
        $error = 'Admin password must be at least 8 characters.';
    } elseif ($adminPass !== $adminPass2) {
        $error = 'Passwords do not match.';
    } else {
        $dsn = 'mysql:host=' . $dbHost . ';dbname=' . $dbName . ';charset=utf8mb4';
        try {
            $pdo = new PDO($dsn, $dbUser, $dbPass, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);

            // ── Create tables ────────────────────────────────────────────────
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS admins (
                    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    username       VARCHAR(64)  NOT NULL UNIQUE,
                    email          VARCHAR(255) NOT NULL,
                    password_hash  VARCHAR(255) NOT NULL,
                    is_active      TINYINT(1)   NOT NULL DEFAULT 1,
                    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    last_login_at  DATETIME     DEFAULT NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ");

            $pdo->exec("
                CREATE TABLE IF NOT EXISTS licenses (
                    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    license_key   VARCHAR(64)  NOT NULL UNIQUE,
                    license_token VARCHAR(128) NOT NULL,
                    email         VARCHAR(255) NOT NULL,
                    domain_note   VARCHAR(255) NOT NULL DEFAULT '',
                    status        ENUM('active','suspended','revoked') NOT NULL DEFAULT 'active',
                    created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_email  (email),
                    INDEX idx_status (status),
                    INDEX idx_key    (license_key)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ");

            $pdo->exec("
                CREATE TABLE IF NOT EXISTS machines (
                    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    license_id   INT UNSIGNED NOT NULL,
                    fingerprint  VARCHAR(64)  NOT NULL,
                    hostname     VARCHAR(255) NOT NULL DEFAULT '',
                    activated_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY uniq_license_fp (license_id, fingerprint),
                    FOREIGN KEY (license_id) REFERENCES licenses(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ");

            $pdo->exec("
                CREATE TABLE IF NOT EXISTS audit_log (
                    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    admin_id       INT UNSIGNED NOT NULL,
                    admin_username VARCHAR(64)  NOT NULL,
                    action         VARCHAR(64)  NOT NULL,
                    target_type    VARCHAR(32)  NOT NULL DEFAULT '',
                    target_id      VARCHAR(128) NOT NULL DEFAULT '',
                    target_email   VARCHAR(255) NOT NULL DEFAULT '',
                    notes          TEXT         DEFAULT NULL,
                    ip_address     VARCHAR(45)  NOT NULL DEFAULT '',
                    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_admin   (admin_id),
                    INDEX idx_action  (action),
                    INDEX idx_created (created_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ");

            $pdo->exec("
                CREATE TABLE IF NOT EXISTS login_attempts (
                    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    username     VARCHAR(64)  NOT NULL,
                    ip_address   VARCHAR(45)  NOT NULL DEFAULT '',
                    attempted_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_username_time (username, attempted_at),
                    INDEX idx_ip_time       (ip_address, attempted_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ");

            $pdo->exec("
                CREATE TABLE IF NOT EXISTS mpesa_payments (
                    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    checkout_request_id VARCHAR(100) NOT NULL UNIQUE,
                    merchant_request_id VARCHAR(100) NOT NULL DEFAULT '',
                    email               VARCHAR(255) NOT NULL DEFAULT '',
                    phone               VARCHAR(20)  NOT NULL,
                    amount              INT UNSIGNED NOT NULL DEFAULT 100,
                    source              ENUM('self_hosted','saas') NOT NULL DEFAULT 'self_hosted',
                    org_id              INT UNSIGNED DEFAULT NULL,
                    status              ENUM('pending','processing','paid','failed','cancelled') NOT NULL DEFAULT 'pending',
                    result_code         VARCHAR(10)  DEFAULT NULL,
                    result_desc         VARCHAR(255) DEFAULT NULL,
                    mpesa_receipt       VARCHAR(50)  DEFAULT NULL,
                    license_key         VARCHAR(64)  DEFAULT NULL,
                    created_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    INDEX idx_status    (status),
                    INDEX idx_source    (source),
                    INDEX idx_email     (email),
                    INDEX idx_created   (created_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ");
            // Auto-upgrade: add source/org_id columns for existing installs that lack them
            try { $pdo->exec("ALTER TABLE mpesa_payments ADD COLUMN source ENUM('self_hosted','saas') NOT NULL DEFAULT 'self_hosted' AFTER amount"); } catch (PDOException) {}
            try { $pdo->exec("ALTER TABLE mpesa_payments ADD COLUMN org_id INT UNSIGNED DEFAULT NULL AFTER source"); } catch (PDOException) {}
            try { $pdo->exec("ALTER TABLE mpesa_payments ADD INDEX idx_source (source)"); } catch (PDOException) {}

            // Stripe SaaS payments (written by saas-webhook.php on checkout.session.completed)
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS saas_stripe_payments (
                    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    session_id    VARCHAR(128) NOT NULL UNIQUE,
                    email         VARCHAR(255) NOT NULL DEFAULT '',
                    amount        INT UNSIGNED NOT NULL DEFAULT 0,
                    org_id        INT UNSIGNED DEFAULT NULL,
                    plan          VARCHAR(32)  NOT NULL DEFAULT 'cloud',
                    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_org_id  (org_id),
                    INDEX idx_email   (email),
                    INDEX idx_created (created_at)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
            ");

            // ── Create first admin account ───────────────────────────────────
            $hash = password_hash($adminPass, PASSWORD_BCRYPT);
            $stmt = $pdo->prepare(
                'INSERT INTO admins (username, email, password_hash) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE email = VALUES(email), password_hash = VALUES(password_hash)'
            );
            $stmt->execute([$adminUser, $adminEmail, $hash]);

            // ── Write db-config.php ──────────────────────────────────────────
            $dbPassEscaped  = addslashes($dbPass);
            $dbUserEscaped  = addslashes($dbUser);
            $dbNameEscaped  = addslashes($dbName);
            $dbHostEscaped  = addslashes($dbHost);

            $configContent = <<<PHP
<?php
// Auto-generated by relay-setup.php — do not edit manually.
// Never commit this file or include it in deploy-relay.zip.
define('DB_DSN',  'mysql:host={$dbHostEscaped};dbname={$dbNameEscaped};charset=utf8mb4');
define('DB_USER', '{$dbUserEscaped}');
define('DB_PASS', '{$dbPassEscaped}');

function dbConnect(): PDO
{
    static \$pdo = null;
    if (\$pdo === null) {
        \$pdo = new PDO(DB_DSN, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return \$pdo;
}
PHP;
            file_put_contents($dbConfigPath, $configContent);
            $success = true;

        } catch (PDOException $e) {
            $error = 'Database connection failed: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES);
        }
    }
}

// Self-delete after setup
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_self'])) {
    @unlink(__FILE__);
    header('Location: license-admin.php');
    exit;
}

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
  <title>WikiHub Relay — Setup</title>
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: system-ui, -apple-system, sans-serif; background: #f3f4f6;
           min-height: 100vh; display: flex; align-items: flex-start; justify-content: center;
           padding: 2rem 1rem; }
    .card { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px;
            padding: 2rem; width: 100%; max-width: 520px; }
    h1 { font-size: 1.3rem; font-weight: 800; color: #111; margin-bottom: .25rem; }
    .sub { font-size: .82rem; color: #6b7280; margin-bottom: 1.75rem; line-height: 1.5; }
    h2 { font-size: .75rem; font-weight: 700; color: #6b7280; text-transform: uppercase;
         letter-spacing: .06em; margin: 1.5rem 0 .75rem; border-top: 1px solid #f3f4f6; padding-top: 1rem; }
    label { display: block; font-size: .78rem; font-weight: 600; color: #374151; margin-bottom: .3rem; }
    input[type=text], input[type=email], input[type=password] {
      width: 100%; padding: .5rem .8rem; border: 1px solid #d1d5db;
      border-radius: 7px; font-size: .9rem; outline: none; margin-bottom: .9rem; }
    input:focus { border-color: #6366f1; box-shadow: 0 0 0 3px rgba(99,102,241,.15); }
    .btn { padding: .6rem 1.5rem; border: none; border-radius: 8px;
           font-size: .9rem; font-weight: 700; cursor: pointer; }
    .btn-primary { background: #4f46e5; color: #fff; width: 100%; }
    .btn-primary:hover { background: #4338ca; }
    .btn-danger { background: #dc2626; color: #fff; }
    .btn-danger:hover { background: #b91c1c; }
    .alert { border-radius: 8px; padding: .75rem 1rem; font-size: .82rem; margin-bottom: 1rem; }
    .alert-error   { background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; }
    .alert-success { background: #f0fdf4; border: 1px solid #bbf7d0; color: #166534; }
    .alert-warn    { background: #fff7ed; border: 1px solid #fed7aa; color: #9a3412; }
    .step { display: flex; gap: .5rem; align-items: flex-start; margin-bottom: .5rem;
            font-size: .85rem; color: #374151; line-height: 1.5; }
    .step-num { background: #4f46e5; color: #fff; border-radius: 50%; width: 20px; height: 20px;
                display: flex; align-items: center; justify-content: center;
                font-size: .7rem; font-weight: 700; flex-shrink: 0; margin-top: 2px; }
  </style>
</head>
<body>
<div class="card">
  <h1>WikiHub Relay — Setup</h1>
  <p class="sub">Run this once on a fresh deploy to create the database tables and first admin account.<br>
     <strong>Delete this file after setup.</strong></p>

  <?php if ($alreadySetup && !$success): ?>
  <div class="alert alert-warn">
    <strong>Already configured.</strong> db-config.php already exists on this server.
    Re-running setup will recreate tables (safe — uses IF NOT EXISTS) and update the first admin credentials.
  </div>
  <?php endif; ?>

  <?php if ($error): ?>
  <div class="alert alert-error"><?= h($error) ?></div>
  <?php endif; ?>

  <?php if ($success): ?>
  <div class="alert alert-success">
    <strong>Setup complete!</strong> Tables created, admin account saved, db-config.php written.
  </div>
  <div style="margin: 1rem 0;">
    <div class="step"><span class="step-num">1</span><span>Sign in at <a href="license-admin.php" style="color:#4f46e5">license-admin.php</a> with your new credentials.</span></div>
    <div class="step"><span class="step-num">2</span><span>Create <code>rollout.json</code> in <code>public_html/</code> with: <code>{"channels":{"default":"1.0.0","early_access":"1.0.0"},"early_access_keys":[]}</code></span></div>
    <div class="step"><span class="step-num">3</span><span>Ensure <code>payments-config.php</code> is uploaded with your Stripe and ZeptoMail credentials.</span></div>
    <div class="step"><span class="step-num">4</span><span>Delete this setup file.</span></div>
  </div>
  <form method="post">
    <input type="hidden" name="delete_self" value="1">
    <button type="submit" class="btn btn-danger"
            onclick="return confirm('Delete relay-setup.php now?')">
      Delete This Setup File
    </button>
  </form>

  <?php else: ?>

  <form method="post">
    <h2>MySQL Database</h2>
    <label for="db_host">Host</label>
    <input type="text" id="db_host" name="db_host"
           value="<?= h($_POST['db_host'] ?? 'localhost') ?>" placeholder="localhost">

    <label for="db_name">Database Name</label>
    <input type="text" id="db_name" name="db_name"
           value="<?= h($_POST['db_name'] ?? '') ?>" placeholder="wikihub_relay">

    <label for="db_user">Username</label>
    <input type="text" id="db_user" name="db_user"
           value="<?= h($_POST['db_user'] ?? '') ?>" placeholder="db_user">

    <label for="db_pass">Password</label>
    <input type="password" id="db_pass" name="db_pass" autocomplete="new-password">

    <h2>First Admin Account</h2>
    <label for="admin_user">Username</label>
    <input type="text" id="admin_user" name="admin_user"
           value="<?= h($_POST['admin_user'] ?? '') ?>" placeholder="brian">

    <label for="admin_email">Email</label>
    <input type="email" id="admin_email" name="admin_email"
           value="<?= h($_POST['admin_email'] ?? '') ?>" placeholder="brian@wpfoss.com">

    <label for="admin_pass">Password <span style="font-weight:400;color:#9ca3af">(min 8 chars)</span></label>
    <input type="password" id="admin_pass" name="admin_pass" autocomplete="new-password">

    <label for="admin_pass2">Confirm Password</label>
    <input type="password" id="admin_pass2" name="admin_pass2" autocomplete="new-password">

    <button type="submit" class="btn btn-primary">Run Setup</button>
  </form>
  <?php endif; ?>
</div>
</body>
</html>
