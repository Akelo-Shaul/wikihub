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

define('ENV_PATH',    __DIR__ . '/.env');
define('SCHEMA_PATH', dirname(__DIR__) . '/database/schema.sql');
define('BASE_PATH',   dirname(__DIR__));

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

// ── Process form ──────────────────────────────────────────────────────────────

$errors   = [];
$success  = false;
$setupUrl = null;

$post = [
    'db_host'          => trim($_POST['db_host']          ?? 'localhost'),
    'db_port'          => trim($_POST['db_port']          ?? '3306'),
    'db_name'          => trim($_POST['db_name']          ?? ''),
    'db_user'          => trim($_POST['db_user']          ?? ''),
    'db_pass'          => trim($_POST['db_pass']          ?? ''),
    'jwt_secret'       => trim($_POST['jwt_secret']       ?? ''),
    'app_url'          => rtrim(trim($_POST['app_url']    ?? ''), '/'),
    'org_name'         => trim($_POST['org_name']         ?? ''),
    'owner_username'   => trim($_POST['owner_username']   ?? ''),
    'owner_email'      => trim($_POST['owner_email']      ?? ''),
    'owner_password'   => trim($_POST['owner_password']   ?? ''),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate
    if (empty($post['db_name']))          $errors[] = 'Database name is required.';
    if (empty($post['db_user']))          $errors[] = 'Database user is required.';
    if (empty($post['jwt_secret']))       $errors[] = 'JWT secret is required.';
    if (strlen($post['jwt_secret']) < 32) $errors[] = 'JWT secret must be at least 32 characters.';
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

                // Strip -- line comments BEFORE splitting on ';'
                // Some comments in schema.sql contain semicolons which would
                // break explode(';', ...) and corrupt the CREATE TABLE statements.
                $sql = preg_replace('/--[^\n]*/', '', $sql);

                $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
                foreach (explode(';', $sql) as $stmt) {
                    $stmt = trim($stmt);
                    if ($stmt === '') continue;
                    try {
                        $pdo->exec($stmt);
                    } catch (PDOException $e) {
                        // $e->getCode() returns the SQLSTATE string (e.g. "42S21"),
                        // not the MySQL integer code. Use errorInfo[1] for that.
                        $mysqlCode = isset($e->errorInfo[1]) ? (int)$e->errorInfo[1] : 0;
                        // Silently ignore benign "already exists" errors:
                        //   1050 = table already exists
                        //   1060 = duplicate column name
                        //   1061 = duplicate key name
                        //   1091 = key/column doesn't exist (DROP IF EXISTS on missing item)
                        if (!in_array($mysqlCode, [1050, 1060, 1061, 1091], true)) {
                            throw $e;
                        }
                    }
                }
                $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

                // Verify schema ran — at least the core tables must exist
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

            file_put_contents(ENV_PATH, $env);

            $success = true;
            @unlink(__FILE__); // self-delete

            // Notify relay of new installation (fire-and-forget, ignore failures)
            if ($post['app_url']) {
                $ch = curl_init('https://oauth.wpfoss.com/register.php');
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
.jwt-wrap { display: flex; gap: .4rem; align-items: center; }
.jwt-input-wrap { position: relative; flex: 1; }
.jwt-input-wrap input { width: 100%; font-size: .8rem; font-family: monospace; padding-right: 2.4rem; }
.copy-btn { position: absolute; right: .5rem; top: 50%; transform: translateY(-50%);
            background: none; border: none; cursor: pointer; padding: .2rem;
            color: #9ca3af; opacity: 0; transition: opacity .15s; display: flex; align-items: center; }
.jwt-input-wrap:hover .copy-btn,
.copy-btn.copied { opacity: 1; }
.copy-btn:hover { color: #6366f1; }
.copy-btn.copied { color: #16a34a; }
.btn-sm { padding: .45rem .85rem; border: 1px solid #d1d5db; background: #f9fafb;
          border-radius: 7px; font-size: .8rem; font-weight: 600; cursor: pointer; white-space: nowrap; }
.btn-sm:hover { background: #f3f4f6; }
.errors { background: #fef2f2; border: 1px solid #fecaca; border-radius: 8px;
          padding: 1rem; margin-bottom: 1.25rem; }
.errors p { color: #b91c1c; font-size: .85rem; margin-bottom: .25rem; }
.errors p:last-child { margin-bottom: 0; }
.submit-btn { width: 100%; padding: .8rem; background: #6366f1; color: #fff;
              border: none; border-radius: 10px; font-size: 1rem; font-weight: 700;
              cursor: pointer; margin-top: .5rem; }
.submit-btn:hover { background: #4f46e5; }
.success-card { background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 12px;
                padding: 2rem; text-align: center; }
.success-card h2 { color: #166534; font-size: 1.3rem; margin-bottom: .5rem; }
.success-card p { color: #15803d; font-size: .9rem; }
.success-card a { display: inline-block; margin-top: 1.25rem; padding: .7rem 2rem;
                  background: #16a34a; color: #fff; border-radius: 8px;
                  text-decoration: none; font-weight: 700; }
.note { background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 8px;
        padding: .75rem 1rem; font-size: .8rem; color: #1e40af; margin-bottom: 1rem; }
.card-title-row { display: flex; align-items: center; gap: .6rem; margin-bottom: 1rem; }
.card-title-row .card-title { margin-bottom: 0; }
.howto-btn { font-size: .7rem; font-weight: 600; color: #6366f1; background: #eef2ff;
             border: 1px solid #c7d2fe; border-radius: 5px; padding: .2rem .55rem;
             cursor: pointer; text-transform: none; letter-spacing: 0; }
.howto-btn:hover { background: #e0e7ff; }
.howto-guide { display: none; background: #f8fafc; border: 1px solid #e2e8f0;
               border-radius: 8px; padding: 1rem 1.1rem; margin-bottom: 1rem; font-size: .8rem; }
.howto-guide.open { display: block; }
.howto-guide ol { padding-left: 1.2rem; color: #374151; line-height: 1.9; }
.howto-guide ol li { margin-bottom: .1rem; }
.howto-guide code { background: #e2e8f0; border-radius: 3px; padding: .1rem .3rem;
                    font-size: .78rem; font-family: monospace; color: #1e293b; }
.howto-guide a { color: #6366f1; }
.howto-guide .step-note { color: #6b7280; margin-top: .6rem; font-style: italic; }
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

<?php else: ?>

  <?php if ($errors): ?>
    <div class="errors">
      <?php foreach ($errors as $err): ?>
        <p>&#9888; <?= h($err) ?></p>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <div class="note">
    Email is pre-configured 
  </div>

  <form method="post">

    <!-- ── Database ─────────────────────────────────────────────────────── -->
    <div class="card">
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
        <label>JWT Secret</label>
        <div class="jwt-wrap">
          <div class="jwt-input-wrap">
            <input type="text" name="jwt_secret" id="jwt_secret"
                   value="<?= h($post['jwt_secret']) ?>"
                   placeholder="Min 32 characters &mdash; keep this private"
                   autocomplete="off">
            <button type="button" class="copy-btn" id="copyBtn"
                    onclick="copyJwt()" title="Copy to clipboard">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none"
                   stroke="currentColor" stroke-width="2"
                   stroke-linecap="round" stroke-linejoin="round">
                <rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect>
                <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path>
              </svg>
            </button>
          </div>
          <button type="button" class="btn-sm" onclick="generateJwt()">Autogenerate</button>
        </div>
        <p class="hint">Save this value &mdash; losing it forces all users to re-login (no data loss).</p>
      </div>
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

<script>
function generateJwt() {
  const arr = new Uint8Array(48);
  crypto.getRandomValues(arr);
  document.getElementById('jwt_secret').value =
    Array.from(arr).map(b => b.toString(16).padStart(2,'0')).join('');
}

function copyJwt() {
  const val = document.getElementById('jwt_secret').value;
  if (!val) return;
  navigator.clipboard.writeText(val).then(() => {
    const btn = document.getElementById('copyBtn');
    btn.classList.add('copied');
    setTimeout(() => btn.classList.remove('copied'), 1500);
  });
}

</script>
</body>
</html>
