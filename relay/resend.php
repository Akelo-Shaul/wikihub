<?php
/**
 * WikiHub License Resend
 * Hosted at: https://oauth.wpfoss.com/resend.php
 *
 * Allows a customer to resend their license email if they lost it.
 * Rate-limited to 3 resends per email per hour.
 */

require_once __DIR__ . '/payments-config.php';

$status  = ''; // 'sent' | 'notfound' | 'ratelimit' | 'error'
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim($_POST['email'] ?? ''));

    if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $status  = 'error';
        $message = 'Please enter a valid email address.';
    } else {
        $purchases = loadPurchases();
        $match     = null;

        foreach ($purchases as &$p) {
            if (strtolower($p['email'] ?? '') === $email && ($p['status'] ?? '') === 'complete') {
                $match = &$p;
                break;
            }
        }

        if (!$match) {
            $status  = 'notfound';
            $message = 'No completed purchase found for that email address.';
        } else {
            // ── Rate limit: max 3 resends per hour ────────────────────────────
            $resendCount  = (int) ($match['resend_count'] ?? 0);
            $lastResendAt = $match['last_resend_at'] ?? null;
            $hourAgo      = time() - 3600;

            $recentResends = 0;
            if ($lastResendAt) {
                $lastTs = strtotime($lastResendAt);
                if ($lastTs && $lastTs > $hourAgo) {
                    $recentResends = $resendCount; // simplified: count resets after 1 hour
                }
            }

            if ($recentResends >= 3) {
                $status  = 'ratelimit';
                $message = 'Too many resend requests. Please wait an hour and try again, or contact hello@wpfoss.com.';
            } else {
                $sent = sendLicenseEmail($email, $match['license_key'], $match['license_token']);

                if ($sent) {
                    $match['resend_count']  = $recentResends + 1;
                    $match['last_resend_at'] = date('c');
                    savePurchases($purchases);

                    $status  = 'sent';
                    $message = 'License email resent to ' . htmlspecialchars($email, ENT_QUOTES) . '. Check your inbox (and spam folder).';
                } else {
                    $status  = 'error';
                    $message = 'Could not send the email right now. Please contact hello@wpfoss.com and we\'ll send it manually.';
                }
            }
        }
        unset($match);
    }
}

// ─────────────────────────────────────────────────────────────────────────────
// Shared helpers (duplicated from stripe-webhook.php for standalone use)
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

function sendLicenseEmail(string $to, string $licenseKey, string $licenseToken): bool
{
    $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body style="font-family:system-ui,sans-serif;background:#f3f4f6;padding:2rem 1rem">'
        . '<div style="max-width:520px;margin:0 auto;background:#fff;border-radius:12px;border:1px solid #e5e7eb;padding:2rem">'
        . '<h1 style="font-size:1.4rem;font-weight:900;color:#111;margin-bottom:.25rem">WikiHub License</h1>'
        . '<p style="color:#6b7280;font-size:.875rem;margin-bottom:1.5rem">Here are your WikiHub license credentials as requested.</p>'

        . '<div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:1.25rem;margin-bottom:1rem">'
        . '<p style="font-size:.75rem;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:.06em;margin-bottom:.5rem">License Key</p>'
        . '<code style="font-size:1rem;font-weight:700;color:#1e293b;word-break:break-all">' . htmlspecialchars($licenseKey, ENT_QUOTES) . '</code>'
        . '</div>'

        . '<div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:1.25rem;margin-bottom:1.5rem">'
        . '<p style="font-size:.75rem;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:.06em;margin-bottom:.5rem">License Token</p>'
        . '<code style="font-size:.8rem;color:#1e293b;word-break:break-all">' . htmlspecialchars($licenseToken, ENT_QUOTES) . '</code>'
        . '</div>'

        . '<p style="font-size:.8rem;color:#374151">Open <strong>https://yourdomain.com/install.php</strong> and enter these credentials in Step 2.</p>'
        . '<p style="font-size:.75rem;color:#9ca3af;margin-top:1.5rem;border-top:1px solid #f1f5f9;padding-top:1rem">'
        . 'WikiHub &mdash; <a href="mailto:hello@wpfoss.com" style="color:#9ca3af">hello@wpfoss.com</a></p>'
        . '</div></body></html>';

    $payload = json_encode([
        'from'     => ['address' => PMT_FROM_EMAIL, 'name' => PMT_FROM_NAME],
        'to'       => [['email_address' => ['address' => $to]]],
        'subject'  => 'Your WikiHub License Key (resent)',
        'htmlbody' => $html,
    ]);

    $ch = curl_init('https://api.zeptomail.com/v1.1/email');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Zoho-enczapikey ' . PMT_ZEPTOMAIL_KEY,
        ],
        CURLOPT_TIMEOUT => 15,
    ]);
    $res  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_errno($ch);
    curl_close($ch);
    return !$err && $code < 300;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Resend License — WikiHub</title>
<style>
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: system-ui, -apple-system, sans-serif; background: #f3f4f6;
       min-height: 100vh; display: flex; align-items: center; justify-content: center;
       padding: 2rem 1rem; }
.wrap { width: 100%; max-width: 420px; }
.logo { font-size: 1.4rem; font-weight: 900; color: #111; margin-bottom: .25rem; }
.tagline { color: #6b7280; font-size: .875rem; margin-bottom: 1.75rem; }
.card { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; padding: 2rem; }
h2 { font-size: 1rem; font-weight: 800; color: #111; margin-bottom: .4rem; }
.desc { color: #6b7280; font-size: .85rem; margin-bottom: 1.25rem; line-height: 1.5; }
label { display: block; font-size: .8rem; font-weight: 600; color: #374151; margin-bottom: .35rem; }
input[type=email] { width: 100%; padding: .65rem .85rem; border: 1px solid #d1d5db;
                    border-radius: 8px; font-size: .95rem; outline: none; }
input[type=email]:focus { border-color: #6366f1; box-shadow: 0 0 0 3px rgba(99,102,241,.12); }
.btn { width: 100%; margin-top: .85rem; padding: .8rem; background: #6366f1; color: #fff;
       border: none; border-radius: 10px; font-size: .95rem; font-weight: 700; cursor: pointer; }
.btn:hover { background: #4f46e5; }
.alert { border-radius: 8px; padding: .75rem 1rem; font-size: .85rem; margin-top: .85rem; }
.alert-sent     { background: #f0fdf4; border: 1px solid #86efac; color: #166534; }
.alert-error    { background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; }
.alert-notfound { background: #fef9c3; border: 1px solid #fde047; color: #92400e; }
.alert-ratelimit{ background: #fff7ed; border: 1px solid #fed7aa; color: #9a3412; }
.footer { font-size: .8rem; color: #9ca3af; margin-top: 1.25rem; text-align: center; }
.footer a { color: #6366f1; text-decoration: none; }
</style>
</head>
<body>
<div class="wrap">
  <div class="logo">WikiHub</div>
  <p class="tagline">License resend</p>

  <div class="card">
    <h2>Resend my license key</h2>
    <p class="desc">Enter the email address you used when purchasing WikiHub and we'll resend your license credentials.</p>

    <?php if ($status): ?>
    <div class="alert alert-<?= $status ?>">
      <?= htmlspecialchars($message, ENT_QUOTES) ?>
    </div>
    <?php endif; ?>

    <?php if ($status !== 'sent'): ?>
    <form method="post">
      <div>
        <label for="email">Purchase email address</label>
        <input type="email" id="email" name="email"
               placeholder="you@example.com"
               value="<?= htmlspecialchars($_POST['email'] ?? '', ENT_QUOTES) ?>"
               required autofocus>
      </div>
      <button type="submit" class="btn">Resend License Email</button>
    </form>
    <?php endif; ?>
  </div>

  <div class="footer">
    <a href="buy.php">Buy WikiHub</a>
    &nbsp;&middot;&nbsp;
    <a href="mailto:hello@wpfoss.com">Contact support</a>
  </div>
</div>
</body>
</html>
