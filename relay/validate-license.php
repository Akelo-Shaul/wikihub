<?php
/**
 * WikiHub License Validation Proxy
 * Hosted at: https://oauth.wpfoss.com/validate-license.php
 *
 * Public endpoint — no auth required.
 * WikiHub installs POST here to validate a license key using the customer's
 * own per-license token. The admin KEYGEN_PRODUCT_TOKEN never leaves this server.
 *
 * On the first call for a new install: activates the machine fingerprint in
 * Keygen, then validates. On subsequent calls: validates the existing machine.
 *
 * POST { "key": "XXXX-XXXX-...", "token": "key/...", "fingerprint": "md5hash" }
 * → { "valid": true/false, "detail": "..." }
 */

define('KEYGEN_ACCOUNT_ID', '5fab1a1d-d97d-4ab6-a32c-8cedfdf831ff');

header('Content-Type: application/json');

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
header('Access-Control-Allow-Origin: ' . ($origin ?: '*'));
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

if (!$key || !$token || !$fingerprint) {
    http_response_code(400);
    echo json_encode(['valid' => false, 'detail' => 'key, token, and fingerprint are required']);
    exit;
}

$accountUrl  = 'https://api.keygen.sh/v1/accounts/' . KEYGEN_ACCOUNT_ID;
$validateUrl = $accountUrl . '/licenses/' . urlencode($key) . '/actions/validate';

function keygenCall(string $method, string $url, string $token, ?array $payload = null): array
{
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/vnd.api+json',
            'Accept: application/vnd.api+json',
            'Authorization: Bearer ' . $token,
        ],
        CURLOPT_TIMEOUT => 15,
    ];
    if ($payload !== null) {
        $opts[CURLOPT_POSTFIELDS] = json_encode($payload);
    }
    curl_setopt_array($ch, $opts);
    $res      = curl_exec($ch);
    $curlErr  = curl_errno($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [
        'err'      => $curlErr,
        'httpCode' => $httpCode,
        'body'     => json_decode($res ?: '{}', true) ?? [],
    ];
}

// ── Step 1: Validate with fingerprint scope ────────────────────────────────────
$r = keygenCall('POST', $validateUrl, $token, [
    'meta' => ['scope' => ['fingerprint' => $fingerprint]],
]);

if ($r['err']) {
    http_response_code(502);
    echo json_encode(['valid' => false, 'detail' => 'License server unreachable']);
    exit;
}

$meta   = $r['body']['meta'] ?? [];
$valid  = ($meta['valid'] ?? false) === true;
$detail = $meta['detail'] ?? '';
$licId  = $r['body']['data']['id'] ?? '';

// ── Step 2: Auto-activate machine on first install ─────────────────────────────
// "not activated" in the detail means no machine exists yet for this fingerprint.
if (!$valid && $licId && str_contains(strtolower($detail), 'not activated')) {

    $act = keygenCall('POST', $accountUrl . '/machines', $token, [
        'data' => [
            'type'          => 'machines',
            'attributes'    => ['fingerprint' => $fingerprint],
            'relationships' => [
                'license' => ['data' => ['type' => 'licenses', 'id' => $licId]],
            ],
        ],
    ]);

    $actErrCode = $act['body']['errors'][0]['code'] ?? '';

    // 201 = activated for the first time
    // 422 + MACHINE_ALREADY_ACTIVATED = already done (race condition / retry) — both OK
    if ($act['err'] || ($act['httpCode'] >= 400 && $actErrCode !== 'MACHINE_ALREADY_ACTIVATED')) {
        $errDetail = $act['body']['errors'][0]['detail'] ?? 'Failed to activate machine';
        echo json_encode(['valid' => false, 'detail' => $errDetail]);
        exit;
    }

    // ── Step 3: Re-validate after activation ──────────────────────────────────
    $r = keygenCall('POST', $validateUrl, $token, [
        'meta' => ['scope' => ['fingerprint' => $fingerprint]],
    ]);

    if ($r['err']) {
        http_response_code(502);
        echo json_encode(['valid' => false, 'detail' => 'License server unreachable']);
        exit;
    }

    $meta   = $r['body']['meta'] ?? [];
    $valid  = ($meta['valid'] ?? false) === true;
    $detail = $meta['detail'] ?? '';
}

$detail = $detail ?: ($valid ? 'License is valid' : 'License validation failed');
echo json_encode(['valid' => $valid, 'detail' => $detail]);
