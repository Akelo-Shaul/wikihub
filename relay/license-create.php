<?php
/**
 * WikiHub License Creator
 * Hosted at: https://oauth.wpfoss.com/license-create.php
 *
 * Protected by session auth (called internally by license-admin.php via curl with session cookie,
 * or directly from admin pages). Not called by customer installs.
 *
 * POST { "email": "customer@example.com", "domain": "https://wiki.example.com" }
 * → { "key": "XXXXXX-...", "token": "key/..." }
 */

require_once __DIR__ . '/auth-check.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'POST required']);
    exit;
}

$body   = json_decode(file_get_contents('php://input'), true) ?? [];
$email  = trim($body['email']  ?? '');
$domain = trim($body['domain'] ?? '');

if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['error' => 'Valid email is required']);
    exit;
}

// ── Generate license key: XXXXXX-XXXXXX-XXXXXX-XXXXXX-XXXXXX-XXXXXX ──────────
function generateLicenseKey(): string
{
    $parts = [];
    for ($i = 0; $i < 6; $i++) {
        $parts[] = strtoupper(bin2hex(random_bytes(3)));
    }
    return implode('-', $parts);
}

// ── Generate license token: key/<base64url> ───────────────────────────────────
function generateLicenseToken(): string
{
    $bytes = random_bytes(32);
    return 'key/' . rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
}

try {
    // ── Duplicate domain check ────────────────────────────────────────────────
    if ($domain) {
        $stmt = $pdo->prepare(
            "SELECT id FROM licenses WHERE domain_note = ? AND status NOT IN ('revoked') LIMIT 1"
        );
        $stmt->execute([$domain]);
        if ($stmt->fetch()) {
            http_response_code(409);
            echo json_encode(['error' => 'An active license already exists for domain ' . $domain . '. Revoke it first.']);
            exit;
        }
    }

    $key   = generateLicenseKey();
    $token = generateLicenseToken();

    $stmt = $pdo->prepare(
        'INSERT INTO licenses (license_key, license_token, email, domain_note) VALUES (?, ?, ?, ?)'
    );
    $stmt->execute([$key, $token, $email, $domain]);

    echo json_encode(['key' => $key, 'token' => $token]);

} catch (PDOException $e) {
    http_response_code(503);
    echo json_encode(['error' => 'Database error creating license']);
}
