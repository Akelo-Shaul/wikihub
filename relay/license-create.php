<?php
/**
 * WikiHub License Creator
 * Hosted at: https://oauth.wpfoss.com/license-create.php
 *
 * Protected by PHP-level Basic Auth (same .htpasswd as admin.php).
 * Called internally by license-admin.php — not called by customer installs.
 *
 * POST { "email": "customer@example.com", "domain": "https://wiki.example.com" }
 * → { "key": "XXXX-XXXX-...", "token": "key/..." }
 */

define('KEYGEN_ACCOUNT_ID',    '5fab1a1d-d97d-4ab6-a32c-8cedfdf831ff');
define('KEYGEN_PRODUCT_TOKEN', 'prod-3b39d9a7fcbf2f19de4c7bcbce51a3510d4d06103f5902812f99dba797e357bfv3');
define('KEYGEN_POLICY_ID',     '797cd8e3-79c3-48be-ba4e-fd844ae8f8ed');

// ── Basic Auth ─────────────────────────────────────────────────────────────────
$htpasswdPath = __DIR__ . '/.htpasswd';
if (!file_exists($htpasswdPath)) {
    header('HTTP/1.1 503 Service Unavailable');
    exit(json_encode(['error' => 'Admin access is not configured']));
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
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}
// ──────────────────────────────────────────────────────────────────────────────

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

$accountUrl = 'https://api.keygen.sh/v1/accounts/' . KEYGEN_ACCOUNT_ID;

// ── Step 1: Create the license ─────────────────────────────────────────────────
$licensePayload = json_encode([
    'data' => [
        'type'          => 'licenses',
        'attributes'    => [
            'name'     => $email . ($domain ? ' (' . $domain . ')' : ''),
            'metadata' => [
                'email'  => $email,
                'domain' => $domain,
            ],
        ],
        'relationships' => [
            'policy' => [
                'data' => ['type' => 'policies', 'id' => KEYGEN_POLICY_ID],
            ],
        ],
    ],
]);

$ch = curl_init($accountUrl . '/licenses');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => $licensePayload,
    CURLOPT_HTTPHEADER     => [
        'Content-Type: application/vnd.api+json',
        'Accept: application/vnd.api+json',
        'Authorization: Bearer ' . KEYGEN_PRODUCT_TOKEN,
    ],
    CURLOPT_TIMEOUT => 15,
]);

$res  = curl_exec($ch);
$err  = curl_errno($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($err || $code >= 400) {
    $detail = json_decode($res ?: '{}', true)['errors'][0]['detail'] ?? 'Failed to create license';
    http_response_code(502);
    echo json_encode(['error' => $detail]);
    exit;
}

$licenseData = json_decode($res, true);
$licenseId   = $licenseData['data']['id']                   ?? '';
$licenseKey  = $licenseData['data']['attributes']['key']    ?? '';

if (!$licenseId || !$licenseKey) {
    http_response_code(502);
    echo json_encode(['error' => 'Invalid license response from Keygen']);
    exit;
}

// ── Step 2: Create a per-license read-only token ────────────────────────────────
$tokenPayload = json_encode([
    'data' => [
        'type'          => 'tokens',
        'attributes'    => [
            'name' => 'License Token for ' . $email,
        ],
        'relationships' => [
            'bearer' => [
                'data' => ['type' => 'licenses', 'id' => $licenseId],
            ],
        ],
    ],
]);

$ch = curl_init($accountUrl . '/tokens');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => $tokenPayload,
    CURLOPT_HTTPHEADER     => [
        'Content-Type: application/vnd.api+json',
        'Accept: application/vnd.api+json',
        'Authorization: Bearer ' . KEYGEN_PRODUCT_TOKEN,
    ],
    CURLOPT_TIMEOUT => 15,
]);

$res  = curl_exec($ch);
$err  = curl_errno($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($err || $code >= 400) {
    $detail = json_decode($res ?: '{}', true)['errors'][0]['detail'] ?? 'Failed to create license token';
    http_response_code(502);
    echo json_encode(['error' => $detail]);
    exit;
}

$tokenData  = json_decode($res, true);
$tokenValue = $tokenData['data']['attributes']['token'] ?? '';

if (!$tokenValue) {
    http_response_code(502);
    echo json_encode(['error' => 'Invalid token response from Keygen']);
    exit;
}

echo json_encode([
    'key'        => $licenseKey,
    'token'      => $tokenValue,
    'license_id' => $licenseId,
]);
