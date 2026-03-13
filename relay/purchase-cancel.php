<?php
/**
 * WikiHub Purchase Cancel Page
 * Stripe redirects here when the user abandons checkout.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Purchase Cancelled — WikiHub</title>
<style>
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: system-ui, -apple-system, sans-serif; background: #f3f4f6;
       min-height: 100vh; display: flex; align-items: center; justify-content: center;
       padding: 2rem 1rem; }
.wrap { width: 100%; max-width: 420px; text-align: center; }
.icon { font-size: 2.5rem; margin-bottom: 1rem; }
.card { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; padding: 2.5rem 2rem; }
h1 { font-size: 1.3rem; font-weight: 800; color: #111; margin-bottom: .5rem; }
.sub { color: #6b7280; font-size: .875rem; line-height: 1.6; margin-bottom: 1.5rem; }
.btn { display: inline-block; padding: .75rem 2rem; background: #6366f1; color: #fff;
       border-radius: 8px; text-decoration: none; font-weight: 700; font-size: .95rem; }
.btn:hover { background: #4f46e5; }
.footer { font-size: .8rem; color: #9ca3af; margin-top: 1.25rem; }
.footer a { color: #6366f1; text-decoration: none; }
</style>
</head>
<body>
<div class="wrap">
  <div class="card">
    <div class="icon">↩</div>
    <h1>No worries — checkout was cancelled.</h1>
    <p class="sub">
      Your card was not charged.<br>
      Whenever you're ready, you can try again below.
    </p>
    <a href="buy.php" class="btn">Back to Purchase</a>
  </div>
  <div class="footer">
    Questions? <a href="mailto:hello@wpfoss.com">hello@wpfoss.com</a>
  </div>
</div>
</body>
</html>
