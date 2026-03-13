<?php
/**
 * WikiHub — M-Pesa Payment Callback
 * Hosted at: https://oauth.wpfoss.com/mpesa-callback.php
 *
 * Safaricom Daraja posts the payment result here after the customer enters their PIN.
 * On ResultCode 0 (success): issues a license and sends the email.
 * On any other ResultCode: marks the payment as failed or cancelled.
 *
 * This endpoint must be publicly accessible (no auth).
 * Always returns HTTP 200 with { "ResultCode": 0 } so Daraja does not retry.
 */

require_once __DIR__ . '/payments-config.php';
require_once __DIR__ . '/db-config.php';
require_once __DIR__ . '/license-helpers.php';

// Always respond 200 to Daraja so it doesn't keep retrying
http_response_code(200);
header('Content-Type: application/json');

// ── Verify callback secret to reject spoofed requests ────────────────────────
if (!hash_equals(MPESA_CALLBACK_SECRET, (string) ($_GET['secret'] ?? ''))) {
    echo json_encode(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
    exit;
}

$body  = json_decode(file_get_contents('php://input'), true) ?? [];
$stkCb = $body['Body']['stkCallback'] ?? [];

$checkoutRequestId = $stkCb['CheckoutRequestID'] ?? '';
$merchantRequestId = $stkCb['MerchantRequestID']  ?? '';
$resultCode        = isset($stkCb['ResultCode']) ? (int) $stkCb['ResultCode'] : -1;
$resultDesc        = $stkCb['ResultDesc']         ?? '';

if (!$checkoutRequestId) {
    echo json_encode(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
    exit;
}

$pdo = dbConnect();

// ── Atomic claim: only process once, prevent race conditions ──────────────────
$claimStmt = $pdo->prepare(
    "UPDATE mpesa_payments SET status = 'processing' WHERE checkout_request_id = ? AND status = 'pending'"
);
$claimStmt->execute([$checkoutRequestId]);
if ($claimStmt->rowCount() === 0) {
    // Already processed or not found
    echo json_encode(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
    exit;
}

$stmt = $pdo->prepare('SELECT * FROM mpesa_payments WHERE checkout_request_id = ?');
$stmt->execute([$checkoutRequestId]);
$payment = $stmt->fetch();

// ── Payment failed or cancelled ───────────────────────────────────────────────
if ($resultCode !== 0) {
    $status = ($resultCode === 1032) ? 'cancelled' : 'failed';
    $pdo->prepare(
        "UPDATE mpesa_payments SET status = ?, result_code = ?, result_desc = ?, updated_at = NOW()
         WHERE checkout_request_id = ?"
    )->execute([$status, (string) $resultCode, $resultDesc, $checkoutRequestId]);

    echo json_encode(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
    exit;
}

// ── Payment succeeded ─────────────────────────────────────────────────────────
// Extract M-Pesa receipt number from callback metadata
$receipt = '';
foreach ($stkCb['CallbackMetadata']['Item'] ?? [] as $item) {
    if (($item['Name'] ?? '') === 'MpesaReceiptNumber') {
        $receipt = (string) ($item['Value'] ?? '');
        break;
    }
}

// ── SaaS payments: just mark paid — BillingController activates the org ──────
if (($payment['source'] ?? 'self_hosted') === 'saas') {
    $pdo->prepare(
        'UPDATE mpesa_payments SET status = "paid", result_code = "0", result_desc = ?,
         mpesa_receipt = ?, updated_at = NOW()
         WHERE checkout_request_id = ?'
    )->execute([$resultDesc, $receipt, $checkoutRequestId]);

    echo json_encode(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
    exit;
}

// ── Self-hosted payments: create license ──────────────────────────────────────
$licenseResult = createLicense($payment['email']);

if (!$licenseResult['ok']) {
    // Mark as failed — Brian must manually issue the license
    $pdo->prepare(
        'UPDATE mpesa_payments SET status = "failed", result_code = "999",
         result_desc = ?, mpesa_receipt = ?, updated_at = NOW()
         WHERE checkout_request_id = ?'
    )->execute(['License creation error: ' . $licenseResult['error'], $receipt, $checkoutRequestId]);

    alertAdmin(
        'WikiHub: M-Pesa license creation FAILED for ' . $payment['email'],
        'CheckoutRequestID: ' . $checkoutRequestId . "\n"
        . 'M-Pesa Receipt: '  . $receipt             . "\n"
        . 'Phone: '           . $payment['phone']    . "\n"
        . 'Amount: KES '      . $payment['amount']   . "\n\n"
        . 'Error: ' . $licenseResult['error']         . "\n\n"
        . 'Manual action needed — issue license via license-admin.php and email the customer.'
    );

    echo json_encode(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
    exit;
}

// Update payment record as paid
$pdo->prepare(
    'UPDATE mpesa_payments SET status = "paid", result_code = "0", result_desc = ?,
     mpesa_receipt = ?, license_key = ?, updated_at = NOW()
     WHERE checkout_request_id = ?'
)->execute([$resultDesc, $receipt, $licenseResult['key'], $checkoutRequestId]);

// Send license email to customer
$sent = sendLicenseEmail($payment['email'], $licenseResult['key'], $licenseResult['token']);

if (!$sent) {
    alertAdmin(
        'WikiHub: M-Pesa license email FAILED for ' . $payment['email'],
        'License was created and payment confirmed, but the email could not be sent.' . "\n\n"
        . 'License Key: '   . $licenseResult['key']   . "\n"
        . 'License Token: ' . $licenseResult['token'] . "\n"
        . 'M-Pesa Receipt: ' . $receipt               . "\n"
        . 'Phone: '         . $payment['phone']       . "\n\n"
        . 'Send the credentials manually via license-admin.php.'
    );
}

echo json_encode(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
exit;
