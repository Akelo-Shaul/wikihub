<?php
/**
 * WikiHub License Validation
 * Hosted at: https://oauth.wpfoss.com/validate-license.php
 *
 * Public endpoint — no auth required.
 * WikiHub installs POST here every 24h to validate their license.
 *
 * On first call (install time): registers the machine fingerprint.
 * On subsequent calls: confirms the fingerprint is still registered and license is active.
 *
 * POST { "key": "XXXXXX-...", "token": "key/...", "fingerprint": "md5hash" }
 * → { "valid": true/false, "detail": "..." }
 */

require_once __DIR__ . '/db-config.php';

header('Content-Type: application/json');

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['valid' => false, 'detail' => 'POST required']);
    exit;
}

$body        = json_decode(file_get_contents('php://input'), true) ?? [];
$key         = trim($body['key']         ?? '');
$token       = trim($body['token']       ?? '');
$fingerprint = trim($body['fingerprint'] ?? '');
$domain      = trim($body['domain']      ?? '');

if (!$key || !$token || !$fingerprint) {
    http_response_code(400);
    echo json_encode(['valid' => false, 'detail' => 'key, token, and fingerprint are required']);
    exit;
}

try {
    $pdo = dbConnect();

    // ── Look up license ────────────────────────────────────────────────────────
    $stmt = $pdo->prepare(
        'SELECT id, license_token, status FROM licenses WHERE license_key = ? LIMIT 1'
    );
    $stmt->execute([$key]);
    $license = $stmt->fetch();

    if (!$license) {
        echo json_encode(['valid' => false, 'detail' => 'License key not found']);
        exit;
    }

    // ── Verify token ───────────────────────────────────────────────────────────
    if (!hash_equals($license['license_token'], $token)) {
        echo json_encode(['valid' => false, 'detail' => 'Invalid license token']);
        exit;
    }

    // ── Check status ───────────────────────────────────────────────────────────
    if ($license['status'] !== 'active') {
        $detail = match($license['status']) {
            'suspended' => 'License is suspended. Contact hello@wpfoss.com.',
            'revoked'   => 'License has been revoked.',
            default     => 'License is not active.',
        };
        echo json_encode(['valid' => false, 'detail' => $detail]);
        exit;
    }

    $licenseId = (int) $license['id'];

    // ── Check if this fingerprint is already registered ────────────────────────
    $stmt = $pdo->prepare(
        'SELECT id FROM machines WHERE license_id = ? AND fingerprint = ? LIMIT 1'
    );
    $stmt->execute([$licenseId, $fingerprint]);
    $machine = $stmt->fetch();

    if ($machine) {
        // Known machine — valid
        echo json_encode(['valid' => true, 'detail' => 'License is valid']);
        exit;
    }

    // ── First activation: check machine slot is available ─────────────────────
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM machines WHERE license_id = ?');
    $stmt->execute([$licenseId]);
    $machineCount = (int) $stmt->fetchColumn();

    if ($machineCount >= 1) {
        echo json_encode([
            'valid'  => false,
            'detail' => 'License is already activated on another server. Contact hello@wpfoss.com to transfer.',
        ]);
        exit;
    }

    // ── Register machine ───────────────────────────────────────────────────────
    // Prefer the domain sent by install.php; fall back to request host
    $hostname = $domain ?: ($_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? '');
    $stmt = $pdo->prepare(
        'INSERT INTO machines (license_id, fingerprint, hostname) VALUES (?, ?, ?)'
    );
    $stmt->execute([$licenseId, $fingerprint, $hostname]);

    // Auto-fill domain_note on the license if it was not set at issue time
    if ($domain) {
        $pdo->prepare(
            "UPDATE licenses SET domain_note = ? WHERE id = ? AND (domain_note IS NULL OR domain_note = '')"
        )->execute([$domain, $licenseId]);
    }

    echo json_encode(['valid' => true, 'detail' => 'License activated on this server']);

} catch (PDOException $e) {
    http_response_code(503);
    echo json_encode(['valid' => false, 'detail' => 'License server error. Try again later.']);
}
