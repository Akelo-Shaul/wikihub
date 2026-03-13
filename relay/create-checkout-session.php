<?php
/**
 * WikiHub Create Checkout Session
 * Hosted at: https://oauth.wpfoss.com/create-checkout-session.php
 *
 * Receives a form POST from wpfoss.ke/wikihub/buy.php, creates a Stripe
 * Checkout session, and redirects the browser to Stripe's hosted checkout.
 * On success Stripe calls stripe-webhook.php and redirects to wikihub/purchase-success.php.
 */

require_once __DIR__ . '/payments-config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: https://wpfoss.ke/wikihub/buy.php');
    exit;
}

$email = trim($_POST['email'] ?? '');

if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    header('Location: https://wpfoss.ke/wikihub/buy.php?error=' . urlencode('Please enter a valid email address.'));
    exit;
}

$base = 'https://wpfoss.ke/wikihub';

$payload = http_build_query([
    'mode'                                           => 'payment',
    'customer_email'                                 => $email,
    'line_items[0][quantity]'                        => '1',
    'line_items[0][price_data][currency]'            => STRIPE_CURRENCY,
    'line_items[0][price_data][unit_amount]'         => STRIPE_AMOUNT,
    'line_items[0][price_data][product_data][name]'  => 'WikiHub',
    'success_url'                                    => $base . '/purchase-success.php?session_id={CHECKOUT_SESSION_ID}',
    'cancel_url'                                     => $base . '/purchase-cancel.php',
    'metadata[email]'                                => $email,
    'payment_intent_data[metadata][email]'           => $email,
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
    CURLOPT_TIMEOUT => 15,
]);
$res  = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$err  = curl_errno($ch);
curl_close($ch);

if (!$err && $code === 200) {
    $session = json_decode($res, true) ?? [];
    $url = $session['url'] ?? '';
    if ($url) {
        header('Location: ' . $url);
        exit;
    }
}

$stripeMsg = json_decode($res ?: '{}', true)['error']['message'] ?? '';
$errMsg    = 'Could not start checkout' . ($stripeMsg ? ': ' . $stripeMsg : '. Please try again.');
header('Location: https://wpfoss.ke/wikihub/buy.php?error=' . urlencode($errMsg) . '&email=' . urlencode($email));
exit;
