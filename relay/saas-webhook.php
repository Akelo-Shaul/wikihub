<?php
/**
 * WikiHub SaaS — Stripe Webhook Handler
 * Hosted at: https://oauth.wpfoss.com/saas-webhook.php
 *
 * Called directly by Stripe on payment events AND proxied from
 * BillingController::stripeWebhook() with the raw body + Stripe-Signature header.
 *
 * Verifies the Stripe webhook signature, then returns a structured JSON
 * response that BillingController uses to activate the workspace.
 *
 * Event:    checkout.session.completed
 * Response: {
 *   "event":      "checkout.session.completed",
 *   "org_id":     123,
 *   "plan":       "cloud"|"self_hosted",
 *   "session_id": "cs_live_...",
 *   "amount":     5000
 * }
 */

header('Content-Type: application/json');

require_once __DIR__ . '/payments-config.php';

$payload   = file_get_contents('php://input');
$sigHeader = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';

// ── Signature verification ────────────────────────────────────────────────────
if (!verifyStripeSignature($payload, $sigHeader, STRIPE_WEBHOOK_SECRET_SAAS)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid webhook signature']);
    exit;
}

$event  = json_decode($payload, true) ?? [];
$type   = $event['type'] ?? '';
$object = $event['data']['object'] ?? [];

if ($type === 'checkout.session.completed') {
    $meta    = $object['metadata'] ?? [];
    $source  = $meta['source'] ?? '';

    // Only handle SaaS purchases — ignore self-hosted one-time buys
    if ($source !== 'saas') {
        http_response_code(200);
        echo json_encode(['received' => true, 'skipped' => 'not_saas']);
        exit;
    }

    $orgId     = (int) ($meta['org_id'] ?? 0);
    $plan      = $meta['plan'] ?? 'cloud';
    $sessionId = $object['id'] ?? '';
    // amount_total is in KES subunits (×100) — convert back to whole shillings
    $amount    = (int) round(($object['amount_total'] ?? 0) / 100);

    if (!$orgId || !$sessionId) {
        http_response_code(200);
        echo json_encode(['error' => 'Missing org_id or session_id in metadata']);
        exit;
    }

    // Store confirmed payment in relay DB for admin visibility
    require_once __DIR__ . '/db-config.php';
    try {
        $relayPdo = dbConnect();
        $relayPdo->prepare(
            'INSERT IGNORE INTO saas_stripe_payments (session_id, email, amount, org_id, plan)
             VALUES (?, ?, ?, ?, ?)'
        )->execute([
            $sessionId,
            $object['customer_email'] ?? '',
            $amount,
            $orgId,
            $plan,
        ]);
    } catch (\PDOException $e) {
        error_log('saas-webhook: relay DB insert failed: ' . $e->getMessage());
    }

    http_response_code(200);
    echo json_encode([
        'event'      => 'checkout.session.completed',
        'org_id'     => $orgId,
        'plan'       => $plan,
        'session_id' => $sessionId,
        'amount'     => $amount,
    ]);
    exit;
}

// Unknown event — acknowledge and ignore
http_response_code(200);
echo json_encode(['received' => true]);
exit;

// ─────────────────────────────────────────────────────────────────────────────

function verifyStripeSignature(string $payload, string $sigHeader, string $secret): bool
{
    $parts = [];
    foreach (explode(',', $sigHeader) as $part) {
        [$k, $v] = array_pad(explode('=', $part, 2), 2, '');
        $parts[$k][] = $v;
    }

    $timestamp  = $parts['t'][0] ?? '';
    $signatures = $parts['v1']   ?? [];

    if (!$timestamp || empty($signatures)) return false;
    if (abs(time() - (int) $timestamp) > 300) return false;

    $expected = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
    foreach ($signatures as $sig) {
        if (hash_equals($expected, $sig)) return true;
    }
    return false;
}
