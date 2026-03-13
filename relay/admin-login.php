<?php
/**
 * WikiHub Relay — Admin Login
 * Access: https://oauth.wpfoss.com/admin-login.php
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Already logged in — go straight to dashboard
if (!empty($_SESSION['admin_id'])) {
    header('Location: license-admin.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';          // no trim — hash was created without trim

    if ($username && $password) {
        $cfgFile = __DIR__ . '/db-config.php';
        if (!file_exists($cfgFile)) {
            $error = 'Server not configured. Run relay-setup.php first.';
        } else {
            require_once $cfgFile;
            try {
                $pdo = dbConnect();
                $ip  = $_SERVER['REMOTE_ADDR'] ?? '';

                // ── Brute-force protection ────────────────────────────────────
                try {
                    $lockStmt = $pdo->prepare(
                        "SELECT COUNT(*) FROM login_attempts
                         WHERE username = ? AND attempted_at >= NOW() - INTERVAL 15 MINUTE"
                    );
                    $lockStmt->execute([$username]);
                    if ((int) $lockStmt->fetchColumn() >= 5) {
                        $error = 'Too many failed attempts. Try again in 15 minutes.';
                    }
                } catch (PDOException) {
                    // login_attempts table may not exist on old installs — fail open
                }

                if (!$error) {
                    $stmt = $pdo->prepare('SELECT id, username, password_hash, is_active FROM admins WHERE username = ? LIMIT 1');
                    $stmt->execute([$username]);
                    $admin = $stmt->fetch();

                    if ($admin && $admin['is_active'] && password_verify($password, $admin['password_hash'])) {
                        // Clear failed attempts on success
                        try {
                            $pdo->prepare('DELETE FROM login_attempts WHERE username = ?')->execute([$username]);
                        } catch (PDOException) {}

                        session_regenerate_id(true);
                        $_SESSION['admin_id']       = $admin['id'];
                        $_SESSION['admin_username'] = $admin['username'];

                        // Update last login timestamp
                        $pdo->prepare('UPDATE admins SET last_login_at = NOW() WHERE id = ?')
                            ->execute([$admin['id']]);

                        // Safe redirect — only allow known admin pages
                        $allowed  = ['license-admin.php', 'rollout-admin.php', 'admin.php', 'audit-log.php', 'admins.php'];
                        $redirect = $_GET['redirect'] ?? '';
                        if (!in_array($redirect, $allowed, true)) {
                            $redirect = 'license-admin.php';
                        }
                        header('Location: ' . $redirect);
                        exit;
                    } else {
                        $error = 'Invalid username or password.';
                        // Record failed attempt
                        try {
                            $pdo->prepare('INSERT INTO login_attempts (username, ip_address) VALUES (?, ?)')->execute([$username, $ip]);
                        } catch (PDOException) {}
                    }
                }
            } catch (PDOException $e) {
                $error = 'Database error. Check db-config.php.';
            }
        }
    } else {
        $error = 'Username and password are required.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>WikiHub — Admin Login</title>
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: system-ui, -apple-system, sans-serif; background: #f3f4f6;
           min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 1rem; }
    .card { background: #fff; border: 1px solid #e5e7eb; border-radius: 12px;
            padding: 2.5rem 2rem; width: 100%; max-width: 380px; }
    h1 { font-size: 1.3rem; font-weight: 800; color: #111; margin-bottom: .25rem; }
    .sub { font-size: .82rem; color: #6b7280; margin-bottom: 1.75rem; }
    label { display: block; font-size: .75rem; font-weight: 700; color: #374151;
            text-transform: uppercase; letter-spacing: .04em; margin-bottom: .3rem; }
    input[type=text], input[type=password] {
      width: 100%; padding: .55rem .85rem; border: 1px solid #d1d5db;
      border-radius: 7px; font-size: .95rem; outline: none; margin-bottom: 1rem; }
    input:focus { border-color: #6366f1; box-shadow: 0 0 0 3px rgba(99,102,241,.15); }
    .btn { width: 100%; padding: .65rem; background: #4f46e5; color: #fff; border: none;
           border-radius: 8px; font-size: .95rem; font-weight: 700; cursor: pointer; }
    .btn:hover { background: #4338ca; }
    .error { background: #fef2f2; border: 1px solid #fecaca; border-radius: 7px;
             padding: .65rem .85rem; font-size: .82rem; color: #b91c1c; margin-bottom: 1rem; }
    .setup-link { margin-top: 1.25rem; font-size: .78rem; color: #9ca3af; text-align: center; }
    .setup-link a { color: #6366f1; text-decoration: none; }
  </style>
</head>
<body>
<div class="card">
  <h1>WikiHub Admin</h1>
  <p class="sub">Sign in to the relay admin panel.</p>

  <?php if ($error): ?>
  <div class="error"><?= htmlspecialchars($error, ENT_QUOTES) ?></div>
  <?php endif; ?>

  <form method="post">
    <label for="username">Username</label>
    <input type="text" id="username" name="username" autofocus autocomplete="username"
           value="<?= htmlspecialchars($_POST['username'] ?? '', ENT_QUOTES) ?>">

    <label for="password">Password</label>
    <input type="password" id="password" name="password" autocomplete="current-password">

    <button type="submit" class="btn">Sign In</button>
  </form>

  <p class="setup-link">First time? Run <a href="relay-setup.php">relay-setup.php</a> to create your admin account.</p>
</div>
</body>
</html>
