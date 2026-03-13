<?php
/**
 * WikiHub — M-Pesa STK Push Initiator
 * Hosted at: https://oauth.wpfoss.com/mpesa-stk.php
 *
 * Called via AJAX from wikihub/buy.php.
 * Obtains a Daraja OAuth token, initiates an STK push to the customer's phone,
 * and saves a pending record to the mpesa_payments table.
 *
 * Request:  POST JSON { "phone": "07XXXXXXXX", "email": "user@example.com" }
 * Response: { "ok": true,  "checkout_request_id": "ws_CO_..." }
 *           { "ok": false, "error": "Human-readable error message" }
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: https://wpfoss.ke');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

require_once __DIR__ . '/payments-config.php';
require_once __DIR__ . '/db-config.php';

$body  = json_decode(file_get_contents('php://input'), true) ?? [];
$phone = trim($body['phone'] ?? '');
$email = trim($body['email'] ?? '');

// ── Normalise phone to 254XXXXXXXXX ──────────────────────────────────────────
$phone = preg_replace('/\D/', '', $phone);
if (str_starts_with($phone, '0'))   $phone = '254' . substr($phone, 1);
if (str_starts_with($phone, '+'))   $phone = ltrim($phone, '+');

if (!$phone || !$email) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Phone number and email are required.']);
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Please enter a valid email address.']);
    exit;
}

if (!preg_match('/^2547\d{8}$/', $phone)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Enter a valid Safaricom number (07XXXXXXXX).']);
    exit;
}

// ── Rate limiting: max 3 STK pushes per phone per 10 minutes ─────────────────
try {
    $pdo = dbConnect();
    $rlStmt = $pdo->prepare(
        "SELECT COUNT(*) FROM mpesa_payments WHERE phone = ? AND created_at >= NOW() - INTERVAL 10 MINUTE"
    );
    $rlStmt->execute([$phone]);
    if ((int) $rlStmt->fetchColumn() >= 3) {
        http_response_code(429);
        echo json_encode(['ok' => false, 'error' => 'Too many payment requests. Please wait 10 minutes before trying again.']);
        exit;
    }
} catch (PDOException) {
    // If rate limit check fails, proceed — don't block legitimate payments
}

// ── Get Daraja OAuth token ────────────────────────────────────────────────────
$token = getDarajaToken();
if (!$token) {
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'M-Pesa service is temporarily unavailable. Please try again or pay with card.']);
    exit;
}

// ── Build STK push request ────────────────────────────────────────────────────
$timestamp = date('YmdHis');
$password  = base64_encode(MPESA_SHORTCODE . MPESA_PASSKEY . $timestamp);

$stkPayload = [
    'BusinessShortCode' => MPESA_SHORTCODE,
    'Password'          => $password,
    'Timestamp'         => $timestamp,
    'TransactionType'   => 'CustomerPayBillOnline',
    'Amount'            => MPESA_AMOUNT,
    'PartyA'            => $phone,
    'PartyB'            => MPESA_SHORTCODE,
    'PhoneNumber'       => $phone,
    'CallBackURL'       => MPESA_CALLBACK_URL,
    'AccountReference'  => 'WikiHub',
    'TransactionDesc'   => 'WikiHub License Purchase',
];

$baseUrl = MPESA_ENV === 'live'
    ? 'https://api.safaricom.co.ke'
    : 'https://sandbox.safaricom.co.ke';

$ch = curl_init($baseUrl . '/mpesa/stkpush/v1/processrequest');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => json_encode($stkPayload),
    CURLOPT_HTTPHEADER     => [
        'Content-Type: application/json',
        'Authorization: Bearer ' . $token,
    ],
    CURLOPT_TIMEOUT => 30,
]);
$res  = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$result = json_decode($res, true) ?? [];

if ($code !== 200 || empty($result['CheckoutRequestID'])) {
    $errMsg = $result['errorMessage'] ?? ($result['ResponseDescription'] ?? 'STK push failed. Please try again.');
    echo json_encode(['ok' => false, 'error' => $errMsg]);
    exit;
}

// ── Save pending payment to DB ────────────────────────────────────────────────
try {
    if (!isset($pdo)) $pdo = dbConnect();
    $pdo->prepare(
        'INSERT INTO mpesa_payments (checkout_request_id, merchant_request_id, email, phone, amount)
         VALUES (?, ?, ?, ?, ?)'
    )->execute([
        $result['CheckoutRequestID'],
        $result['MerchantRequestID'] ?? '',
        $email,
        $phone,
        MPESA_AMOUNT,
    ]);
} catch (PDOException $e) {
    echo json_encode(['ok' => false, 'error' => 'Database error. Please try again.']);
    exit;
}

echo json_encode([
    'ok'                   => true,
    'checkout_request_id'  => $result['CheckoutRequestID'],
]);
exit;

// ─────────────────────────────────────────────────────────────────────────────

function getDarajaToken(): string
{
    $baseUrl = MPESA_ENV === 'live'
        ? 'https://api.safaricom.co.ke'
        : 'https://sandbox.safaricom.co.ke';

    $ch = curl_init($baseUrl . '/oauth/v1/generate?grant_type=client_credentials');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_USERPWD        => MPESA_CONSUMER_KEY . ':' . MPESA_CONSUMER_SECRET,
        CURLOPT_TIMEOUT        => 15,
    ]);
    $res = curl_exec($ch);
    curl_close($ch);

    $data = json_decode($res, true) ?? [];
    return $data['access_token'] ?? '';
}
