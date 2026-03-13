<?php
/**
 * WikiHub Purchase Page
 * Hosted at: https://oauth.wpfoss.com/buy.php
 *
 * Creates a Stripe Checkout session and redirects to Stripe's hosted payment page.
 * On success Stripe calls purchase-success.php; on cancel, purchase-cancel.php.
 */

require_once __DIR__ . '/payments-config.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');

    if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address.';
    } else {
        $base = ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http')
              . '://' . ($_SERVER['HTTP_HOST'] ?? 'oauth.wpfoss.com');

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
            $url     = $session['url'] ?? '';
            if ($url) {
                header('Location: ' . $url);
                exit;
            }
        }

        $stripeMsg = json_decode($res ?: '{}', true)['error']['message'] ?? '';
        $error     = 'Could not start checkout' . ($stripeMsg ? ': ' . $stripeMsg : '. Please try again.');
    }
}

$isTest = str_starts_with(STRIPE_SECRET_KEY, 'sk_test_');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Buy WikiHub</title>
<style>
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: system-ui, -apple-system, sans-serif; background: #f3f4f6;
       min-height: 100vh; display: flex; align-items: center; justify-content: center;
       padding: 2rem 1rem; }
.wrap { width: 100%; max-width: 460px; }
.logo { font-size: 1.5rem; font-weight: 900; color: #111; letter-spacing: -.02em; margin-bottom: .25rem; }
.tagline { color: #6b7280; font-size: .875rem; margin-bottom: 2rem; }
.card { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; padding: 2rem; }
.price-row { display: flex; align-items: baseline; gap: .5rem; margin-bottom: 1.5rem; }
.price { font-size: 2.5rem; font-weight: 900; color: #111; }
.price-note { font-size: .875rem; color: #6b7280; }
.features { list-style: none; margin-bottom: 1.75rem; display: flex; flex-direction: column; gap: .6rem; }
.features li { display: flex; align-items: center; gap: .6rem; font-size: .875rem; color: #374151; }
.features li::before { content: '✓'; color: #6366f1; font-weight: 700; flex-shrink: 0; }
label { display: block; font-size: .8rem; font-weight: 600; color: #374151; margin-bottom: .35rem; }
input[type=email] { width: 100%; padding: .65rem .85rem; border: 1px solid #d1d5db;
                    border-radius: 8px; font-size: .95rem; outline: none; }
input[type=email]:focus { border-color: #6366f1; box-shadow: 0 0 0 3px rgba(99,102,241,.12); }
.btn { width: 100%; margin-top: .85rem; padding: .85rem; background: #6366f1; color: #fff;
       border: none; border-radius: 10px; font-size: 1rem; font-weight: 700; cursor: pointer; }
.btn:hover { background: #4f46e5; }
.error { background: #fef2f2; border: 1px solid #fecaca; border-radius: 8px;
         padding: .75rem 1rem; font-size: .85rem; color: #b91c1c; margin-top: .85rem; }
.footer-links { margin-top: 1.25rem; text-align: center; font-size: .78rem; color: #9ca3af; }
.footer-links a { color: #6366f1; text-decoration: none; }
.test-badge { background: #fef9c3; border: 1px solid #fde047; border-radius: 6px;
              padding: .35rem .75rem; font-size: .75rem; font-weight: 700; color: #92400e;
              margin-bottom: 1.25rem; display: inline-block; }
.stripe-note { display: flex; align-items: center; gap: .4rem; margin-top: .75rem;
               font-size: .75rem; color: #9ca3af; justify-content: center; }
</style>
</head>
<body>
<div class="wrap">
  <div class="logo">WikiHub</div>
  <p class="tagline">Your team's link &amp; knowledge hub — self-hosted, yours forever.</p>

  <?php if ($isTest): ?>
  <div class="test-badge">⚠ TEST MODE — no real charges</div>
  <?php endif; ?>

  <div class="card">
    <div class="price-row">
      <span class="price"><?= htmlspecialchars(STRIPE_DISPLAY_PRICE, ENT_QUOTES) ?></span>
      <span class="price-note">one-time &middot; single site</span>
    </div>

    <ul class="features">
      <li>Unlimited users &amp; categories</li>
      <li>Google Drive WikiHub sync</li>
      <li>Two-factor authentication</li>
      <li>Lifetime updates included</li>
      <li>Self-hosted — your data, your server</li>
    </ul>

    <form method="post" id="buy-form">
      <div>
        <label for="email">Your email — license key will be sent here</label>
        <input type="email" id="email" name="email"
               placeholder="you@example.com"
               value="<?= htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES) ?>"
               required autofocus>
      </div>

      <?php if ($error): ?>
      <div class="error"><?= htmlspecialchars($error, ENT_QUOTES) ?></div>
      <?php endif; ?>

      <button type="submit" class="btn" id="buy-btn">
        Buy WikiHub &rarr;
      </button>
    </form>

    <div class="stripe-note">
      <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
      Secured by Stripe. We never see your card details.
    </div>
  </div>

  <div class="footer-links">
    Already purchased? <a href="resend.php">Resend my license key</a>
  </div>
</div>
<script>
document.getElementById('buy-form').addEventListener('submit', function() {
  var btn = document.getElementById('buy-btn');
  btn.disabled = true;
  btn.textContent = 'Redirecting to checkout…';
});
</script>
</body>
</html>
