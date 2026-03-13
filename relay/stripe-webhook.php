<?php
/**
 * WikiHub Stripe Webhook
 * Hosted at: https://oauth.wpfoss.com/stripe-webhook.php
 *
 * Listens for: checkout.session.completed, charge.refunded
 *
 * On successful payment:
 *   1. Idempotency check — skip if session already processed
 *   2. Write pending purchase record to purchases.json
 *   3. Create license in MySQL
 *   4. Send license email to customer via ZeptoMail
 *   5. Mark purchase as complete
 *   6. On any failure: mark as failed, alert admin
 */

require_once __DIR__ . '/payments-config.php';
require_once __DIR__ . '/db-config.php';
require_once __DIR__ . '/license-helpers.php';

$payload   = file_get_contents('php://input');
$sigHeader = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';

if (!verifyStripeSignature($payload, $sigHeader, STRIPE_WEBHOOK_SECRET)) {
    http_response_code(400);
    exit('Invalid signature');
}

$event = json_decode($payload, true) ?? [];
$type  = $event['type'] ?? '';

if ($type === 'checkout.session.completed') {
    handleCheckoutComplete($event['data']['object'] ?? []);
} elseif ($type === 'charge.refunded') {
    handleRefund($event['data']['object'] ?? []);
}

http_response_code(200);
echo json_encode(['received' => true]);
exit;

// ─────────────────────────────────────────────────────────────────────────────
// Event handlers
// ─────────────────────────────────────────────────────────────────────────────

function handleCheckoutComplete(array $session): void
{
    $sessionId     = $session['id']             ?? '';
    $paymentIntent = $session['payment_intent'] ?? '';
    $email         = $session['customer_email'] ?? ($session['metadata']['email'] ?? '');

    if (!$sessionId || !$email) {
        alertAdmin('Webhook: missing session_id or email', json_encode($session));
        return;
    }

    // ── Idempotency: skip if already processed ────────────────────────────────
    $purchases = loadPurchases();
    foreach ($purchases as $p) {
        if (($p['stripe_session_id'] ?? '') === $sessionId && ($p['status'] ?? '') === 'complete') {
            return;
        }
    }

    // ── Write pending record ──────────────────────────────────────────────────
    $record = [
        'stripe_session_id'     => $sessionId,
        'stripe_payment_intent' => $paymentIntent,
        'email'                 => $email,
        'license_key'           => '',
        'license_token'         => '',
        'status'                => 'pending',
        'created_at'            => date('c'),
        'completed_at'          => null,
        'resend_count'          => 0,
        'last_resend_at'        => null,
    ];
    $purchases[] = $record;
    savePurchases($purchases);

    // ── Create license in MySQL ───────────────────────────────────────────────
    $licenseResult = createLicense($email);

    if (!$licenseResult['ok']) {
        updatePurchaseStatus($sessionId, 'failed', []);
        alertAdmin(
            'WikiHub: License creation FAILED for ' . $email,
            'Stripe session: ' . $sessionId . "\n\nError: " . $licenseResult['error'] .
            "\n\nManual action needed — create license via license-admin.php and email the customer."
        );
        return;
    }

    updatePurchaseStatus($sessionId, 'complete', [
        'license_key'   => $licenseResult['key'],
        'license_token' => $licenseResult['token'],
        'completed_at'  => date('c'),
    ]);

    $sent = sendLicenseEmail($email, $licenseResult['key'], $licenseResult['token']);

    if (!$sent) {
        alertAdmin(
            'WikiHub: License email FAILED for ' . $email,
            'License key: ' . $licenseResult['key'] . "\nToken: " . $licenseResult['token'] .
            "\n\nThe license was created but the email could not be sent. " .
            "Use license-admin.php to send the credentials manually."
        );
    }
}

function handleRefund(array $charge): void
{
    $paymentIntent = $charge['payment_intent'] ?? '';
    if (!$paymentIntent) return;

    $purchases = loadPurchases();
    $found     = false;

    foreach ($purchases as &$p) {
        if (($p['stripe_payment_intent'] ?? '') === $paymentIntent && ($p['status'] ?? '') !== 'refunded') {
            if (!empty($p['license_key'])) {
                revokeLicense($p['license_key']);
            }
            $p['status']      = 'refunded';
            $p['refunded_at'] = date('c');
            $found = true;
            break;
        }
    }
    unset($p);

    if ($found) savePurchases($purchases);
}

// ─────────────────────────────────────────────────────────────────────────────
// Stripe signature verification
// ─────────────────────────────────────────────────────────────────────────────

function verifyStripeSignature(string $payload, string $sigHeader, string $secret): bool
{
    $parts = [];
    foreach (explode(',', $sigHeader) as $part) {
        [$k, $v] = array_pad(explode('=', $part, 2), 2, '');
        $parts[$k][] = $v;
    }

    $timestamp  = $parts['t'][0]  ?? '';
    $signatures = $parts['v1']    ?? [];

    if (!$timestamp || empty($signatures)) return false;
    if (abs(time() - (int) $timestamp) > 300) return false;

    $expected = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);

    foreach ($signatures as $sig) {
        if (hash_equals($expected, $sig)) return true;
    }

    return false;
}

// ─────────────────────────────────────────────────────────────────────────────
// purchases.json helpers
// ─────────────────────────────────────────────────────────────────────────────

function loadPurchases(): array
{
    if (!file_exists(PURCHASES_FILE)) return [];
    $data = json_decode(file_get_contents(PURCHASES_FILE), true);
    return is_array($data) ? $data : [];
}

function savePurchases(array $purchases): void
{
    $fp = fopen(PURCHASES_FILE, 'c+');
    if (!$fp) return;
    flock($fp, LOCK_EX);
    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($purchases, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    flock($fp, LOCK_UN);
    fclose($fp);
}

function updatePurchaseStatus(string $sessionId, string $status, array $extra): void
{
    $purchases = loadPurchases();
    foreach ($purchases as &$p) {
        if (($p['stripe_session_id'] ?? '') === $sessionId) {
            $p['status'] = $status;
            foreach ($extra as $k => $v) $p[$k] = $v;
            break;
        }
    }
    unset($p);
    savePurchases($purchases);
}
