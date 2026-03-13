<?php
/**
 * WikiHub SaaS — Stripe Checkout Session Creator
 * Hosted at: https://oauth.wpfoss.com/saas-checkout.php
 *
 * Called by BillingController::stripeCheckout() on the SaaS app server.
 * Creates a Stripe Checkout session for a workspace upgrade and returns
 * the hosted payment URL.
 *
 * Request:  POST JSON {
 *   "plan":        "cloud"|"self_hosted",
 *   "org_id":      123,
 *   "email":       "owner@company.com",
 *   "success_url": "https://app.wpfoss.com/billing?paid=1",
 *   "cancel_url":  "https://app.wpfoss.com/billing?cancelled=1"
 * }
 * Response: { "url": "https://checkout.stripe.com/..." }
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

$body = json_decode(file_get_contents('php://input'), true) ?? [];

$plan       = $body['plan']        ?? 'cloud';
$orgId      = (int) ($body['org_id'] ?? 0);
$email      = trim($body['email']   ?? '');
$successUrl = $body['success_url']  ?? '';
$cancelUrl  = $body['cancel_url']   ?? '';

if (!$orgId || !$email || !$successUrl) {
    http_response_code(400);
    echo json_encode(['error' => 'org_id, email and success_url are required']);
    exit;
}

// ── SaaS pricing ──────────────────────────────────────────────────────────────
// KES amounts are multiplied by 100 for Stripe (like USD cents)
// NOTE: Test pricing — KES 100 for both plans. Update to live amounts before launch:
//   cloud:       500000 (KES 5,000 × 100)
//   self_hosted: 350000 (KES 3,500 × 100)
$plans = [
    'cloud'       => ['amount' => 10000, 'name' => 'WikiHub Cloud',       'display' => 'KES 100'],
    'self_hosted' => ['amount' => 10000, 'name' => 'WikiHub Self-Hosted', 'display' => 'KES 100'],
];
if (!isset($plans[$plan])) { $plan = 'cloud'; }
$planData = $plans[$plan];

// ── Create Stripe Checkout session ───────────────────────────────────────────
$payload = http_build_query([
    'mode'                                           => 'payment',
    'customer_email'                                 => $email,
    'line_items[0][quantity]'                        => '1',
    'line_items[0][price_data][currency]'            => 'kes',
    'line_items[0][price_data][unit_amount]'         => $planData['amount'],
    'line_items[0][price_data][product_data][name]'  => $planData['name'],
    'success_url'                                    => $successUrl,
    'cancel_url'                                     => $cancelUrl,
    'metadata[org_id]'                               => $orgId,
    'metadata[plan]'                                 => $plan,
    'metadata[source]'                               => 'saas',
    'payment_intent_data[metadata][org_id]'          => $orgId,
    'payment_intent_data[metadata][plan]'            => $plan,
    'payment_intent_data[metadata][source]'          => 'saas',
]);

$ch = curl_init('https://api.stripe.com/v1/checkout/sessions');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => $payload,
    CURLOPT_HTTPHEADER     => [
        'Authorization: Bearer ' . STRIPE_SECRET_KEY,
        'Content-Type: application/x-www-form-urlencoded',
    ],
    CURLOPT_TIMEOUT        => 15,
    CURLOPT_SSL_VERIFYPEER => true,
]);
$res  = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($code !== 200) {
    $stripeMsg = json_decode($res ?: '{}', true)['error']['message'] ?? 'Stripe API error';
    http_response_code(502);
    echo json_encode(['error' => $stripeMsg]);
    exit;
}

$session = json_decode($res, true) ?? [];
$url     = $session['url'] ?? '';

if (!$url) {
    http_response_code(502);
    echo json_encode(['error' => 'Stripe returned no checkout URL']);
    exit;
}

echo json_encode(['url' => $url]);
exit;
