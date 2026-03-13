<?php
/**
 * WikiHub Relay — Shared Admin Auth Guard
 *
 * require_once this at the top of every admin page.
 * - Starts session if not started (with secure cookie params)
 * - Loads DB connection
 * - Redirects to admin-login.php if no valid session
 * - Re-validates admin is still active in DB
 * - Generates / exposes CSRF token ($csrfToken)
 * - Auto-verifies CSRF token on all POST requests
 * - Exposes $pdo (PDO) and $currentAdmin ['id', 'username'] to the including page
 * - Provides auditLog() helper for recording admin actions
 */

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'secure'   => true,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/db-config.php';

if (empty($_SESSION['admin_id'])) {
    header('Location: admin-login.php');
    exit;
}

$pdo = dbConnect();

// Re-validate admin is still active in the DB
$_chkStmt = $pdo->prepare('SELECT id, is_active FROM admins WHERE id = ? LIMIT 1');
$_chkStmt->execute([(int) $_SESSION['admin_id']]);
$_chkRow = $_chkStmt->fetch();
if (!$_chkRow || !$_chkRow['is_active']) {
    session_destroy();
    header('Location: admin-login.php');
    exit;
}

$currentAdmin = [
    'id'       => (int) $_SESSION['admin_id'],
    'username' => (string) ($_SESSION['admin_username'] ?? ''),
];

// CSRF protection
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        exit('Invalid CSRF token');
    }
}

function auditLog(
    PDO    $pdo,
    int    $adminId,
    string $adminUsername,
    string $action,
    string $targetType,
    string $targetId,
    string $targetEmail,
    string $notes = ''
): void {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $stmt = $pdo->prepare(
        'INSERT INTO audit_log
            (admin_id, admin_username, action, target_type, target_id, target_email, notes, ip_address)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$adminId, $adminUsername, $action, $targetType, $targetId, $targetEmail, $notes, $ip]);
}
