<?php
/**
 * WikiHub SaaS — M-Pesa STK Push for Workspace Upgrades
 * Hosted at: https://oauth.wpfoss.com/saas-mpesa-stk.php
 *
 * Called by BillingController::mpesaStkPush() with:
 * {
 *   "phone":      "254712345678",
 *   "amount":     5000,          (KES, integer — NOT ×100 like Stripe)
 *   "org_id":     123,
 *   "payment_id": 456            (payments table row already created by BillingController)
 * }
 *
 * Response: { "CheckoutRequestID": "ws_CO_...", "MerchantRequestID": "..." }
 *           { "error": "Human-readable error" }
 */

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

require_once __DIR__ . '/payments-config.php';
require_once __DIR__ . '/db-config.php';

$body      = json_decode(file_get_contents('php://input'), true) ?? [];
$phone     = trim($body['phone']      ?? '');
$amount    = (int) ($body['amount']   ?? 0);
$orgId     = (int) ($body['org_id']   ?? 0);
$paymentId = (int) ($body['payment_id'] ?? 0);
$email     = trim($body['email']      ?? '');

// ── Validate ──────────────────────────────────────────────────────────────────
if (!$phone || !$amount || !$orgId) {
    http_response_code(400);
    echo json_encode(['error' => 'phone, amount and org_id are required']);
    exit;
}
if (!preg_match('/^2547\d{8}$/', $phone)) {
    http_response_code(400);
    echo json_encode(['error' => 'Enter a valid Safaricom number (07XXXXXXXX)']);
    exit;
}

// ── Get Daraja OAuth token ────────────────────────────────────────────────────
$token = getDarajaToken();
if (!$token) {
    http_response_code(503);
    echo json_encode(['error' => 'M-Pesa service is temporarily unavailable. Please try card payment.']);
    exit;
}

// ── Build STK push ────────────────────────────────────────────────────────────
$timestamp = date('YmdHis');
$password  = base64_encode(MPESA_SHORTCODE . MPESA_PASSKEY . $timestamp);

$callbackUrl = rtrim(MPESA_CALLBACK_URL, '&') . '&source=saas&org_id=' . $orgId . '&payment_id=' . $paymentId;

$stkPayload = [
    'BusinessShortCode' => MPESA_SHORTCODE,
    'Password'          => $password,
    'Timestamp'         => $timestamp,
    'TransactionType'   => 'CustomerPayBillOnline',
    'Amount'            => $amount,
    'PartyA'            => $phone,
    'PartyB'            => MPESA_SHORTCODE,
    'PhoneNumber'       => $phone,
    'CallBackURL'       => $callbackUrl,
    'AccountReference'  => 'WikiHub-' . $orgId,
    'TransactionDesc'   => 'WikiHub workspace upgrade',
];

$baseUrl = MPESA_ENV === 'live'
    ? 'https://api.safaricom.co.ke'
    : 'https://sandbox.safaricom.co.ke';

$ch = curl_init($baseUrl . '/mpesa/stkpush/v1/processrequest');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => json_encode($stkPayload),
    CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Authorization: Bearer ' . $token],
    CURLOPT_TIMEOUT        => 30,
    CURLOPT_SSL_VERIFYPEER => true,
]);
$res  = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$result = json_decode($res, true) ?? [];

if ($code !== 200 || empty($result['CheckoutRequestID'])) {
    $errMsg = $result['errorMessage'] ?? ($result['ResponseDescription'] ?? 'STK push failed. Please try again.');
    http_response_code(502);
    echo json_encode(['error' => $errMsg]);
    exit;
}

// ── Store in relay DB so the callback and status polling can find it ──────────
try {
    $pdo = dbConnect();
    $pdo->prepare(
        'INSERT INTO mpesa_payments
         (checkout_request_id, merchant_request_id, email, phone, amount, source, org_id)
         VALUES (?, ?, ?, ?, ?, "saas", ?)'
    )->execute([
        $result['CheckoutRequestID'],
        $result['MerchantRequestID'] ?? '',
        $email,
        $phone,
        $amount,
        $orgId,
    ]);
} catch (\PDOException $e) {
    // Non-fatal — log only; BillingController can still poll via checkoutRequestId
    error_log('saas-mpesa-stk: DB insert failed: ' . $e->getMessage());
}

echo json_encode([
    'CheckoutRequestID'  => $result['CheckoutRequestID'],
    'MerchantRequestID'  => $result['MerchantRequestID'] ?? '',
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
