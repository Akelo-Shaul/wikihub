<?php
/**
 * WikiHub Purchase Success Page
 * Stripe redirects here after a successful payment.
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Purchase Successful — WikiHub</title>
<style>
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: system-ui, -apple-system, sans-serif; background: #f3f4f6;
       min-height: 100vh; display: flex; align-items: center; justify-content: center;
       padding: 2rem 1rem; }
.wrap { width: 100%; max-width: 460px; text-align: center; }
.icon { font-size: 3rem; margin-bottom: 1rem; }
.card { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; padding: 2.5rem 2rem; }
h1 { font-size: 1.5rem; font-weight: 900; color: #111; margin-bottom: .5rem; }
.sub { color: #6b7280; font-size: .9rem; line-height: 1.6; margin-bottom: 1.75rem; }
.steps { text-align: left; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px;
         padding: 1.25rem; margin-bottom: 1.5rem; }
.steps h2 { font-size: .75rem; font-weight: 700; color: #64748b; text-transform: uppercase;
            letter-spacing: .06em; margin-bottom: .75rem; }
.steps ol { padding-left: 1.25rem; color: #374151; font-size: .875rem; line-height: 1.9; }
.steps ol li strong { color: #111; }
.footer { font-size: .8rem; color: #9ca3af; margin-top: 1.25rem; }
.footer a { color: #6366f1; text-decoration: none; }
</style>
</head>
<body>
<div class="wrap">
  <div class="card">
    <div class="icon">🎉</div>
    <h1>Payment Successful!</h1>
    <p class="sub">
      Your WikiHub license key is on its way.<br>
      Check your inbox — it should arrive within a minute.<br>
      <em style="font-size:.8rem">(Check your spam folder if you don't see it.)</em>
    </p>

    <div class="steps">
      <h2>What to do next</h2>
      <ol>
        <li>Open the email from <strong>WikiHub</strong></li>
        <li>Copy your <strong>License Key</strong> and <strong>License Token</strong></li>
        <li>Download WikiHub and upload it to your server</li>
        <li>Open <strong>/install.php</strong> and enter your credentials</li>
      </ol>
    </div>
  </div>

  <div class="footer">
    Didn't receive an email?
    <a href="resend.php">Resend my license key</a>
    &nbsp;&middot;&nbsp;
    <a href="mailto:hello@wpfoss.com">Contact support</a>
  </div>
</div>
</body>
</html>
