<?php
/**
 * WikiHub OAuth Relay
 * Hosted at: https://oauth.wpfoss.com/relay.php
 *
 * Stateless passthrough — holds the shared client_secret so WikiHub installs
 * don't need their own Google Cloud credentials.
 *
 * POST ?action=exchange  { "code": "..." }           → tokens from Google
 * POST ?action=refresh   { "refresh_token": "..." }  → new access_token
 */

define('CLIENT_ID',     '579306323990-q3s5klr7tqenr4r9s1k4mu7b6j5amot2.apps.googleusercontent.com');
define('CLIENT_SECRET', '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');

header('Content-Type: application/json');

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
header('Access-Control-Allow-Origin: ' . ($origin ?: '*'));
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'POST required']);
    exit;
}

$action = $_GET['action'] ?? '';
$body   = json_decode(file_get_contents('php://input'), true) ?? [];

function callGoogle(array $params): array
{
    $ch = curl_init('https://oauth2.googleapis.com/token');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query($params),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_TIMEOUT        => 15,
    ]);
    $res = curl_exec($ch);
    $err = curl_errno($ch);
    curl_close($ch);
    if ($err) {
        return ['error' => 'relay_curl_error', 'error_description' => curl_strerror($err)];
    }
    return json_decode($res ?: '{}', true) ?? ['error' => 'invalid_json'];
}

if ($action === 'exchange') {
    $code = trim($body['code'] ?? '');
    if (!$code) {
        http_response_code(400);
        echo json_encode(['error' => 'code required']);
        exit;
    }
    echo json_encode(callGoogle([
        'code'          => $code,
        'client_id'     => CLIENT_ID,
        'client_secret' => CLIENT_SECRET,
        'redirect_uri'  => 'postmessage',
        'grant_type'    => 'authorization_code',
    ]));

} elseif ($action === 'refresh') {
    $token = trim($body['refresh_token'] ?? '');
    if (!$token) {
        http_response_code(400);
        echo json_encode(['error' => 'refresh_token required']);
        exit;
    }
    echo json_encode(callGoogle([
        'client_id'     => CLIENT_ID,
        'client_secret' => CLIENT_SECRET,
        'refresh_token' => $token,
        'grant_type'    => 'refresh_token',
    ]));

} else {
    http_response_code(404);
    echo json_encode(['error' => 'unknown action — use ?action=exchange or ?action=refresh']);
}
