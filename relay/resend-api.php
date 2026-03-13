<?php
/**
 * WikiHub License Resend — JSON API
 * Hosted at: https://oauth.wpfoss.com/resend-api.php
 *
 * Called by wpfoss.ke/wikihub/resend.php via server-side curl.
 * Accepts POST: email
 * Returns: { "status": "sent"|"notfound"|"ratelimit"|"error", "message": "..." }
 */

require_once __DIR__ . '/payments-config.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed.']);
    exit;
}

$email = strtolower(trim($_POST['email'] ?? ''));

if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo json_encode(['status' => 'error', 'message' => 'Please enter a valid email address.']);
    exit;
}

$purchases = loadPurchases();
$match     = null;

foreach ($purchases as &$p) {
    if (strtolower($p['email'] ?? '') === $email && ($p['status'] ?? '') === 'complete') {
        $match = &$p;
        break;
    }
}

if (!$match) {
    echo json_encode(['status' => 'notfound', 'message' => 'No completed purchase found for that email address.']);
    unset($match);
    exit;
}

// ── Rate limit: max 3 resends per hour ────────────────────────────────────────
$resendCount  = (int) ($match['resend_count'] ?? 0);
$lastResendAt = $match['last_resend_at'] ?? null;
$hourAgo      = time() - 3600;
$recentResends = 0;

if ($lastResendAt) {
    $lastTs = strtotime($lastResendAt);
    if ($lastTs && $lastTs > $hourAgo) {
        $recentResends = $resendCount;
    }
}

if ($recentResends >= 3) {
    echo json_encode(['status' => 'ratelimit', 'message' => 'Too many resend requests. Please wait an hour and try again, or contact hello@wpfoss.com.']);
    unset($match);
    exit;
}

$sent = sendLicenseEmail($email, $match['license_key'], $match['license_token']);

if ($sent) {
    $match['resend_count']   = $recentResends + 1;
    $match['last_resend_at'] = date('c');
    savePurchases($purchases);
    echo json_encode(['status' => 'sent', 'message' => 'License email resent to ' . $email . '. Check your inbox (and spam folder).']);
} else {
    echo json_encode(['status' => 'error', 'message' => 'Could not send the email right now. Please contact hello@wpfoss.com.']);
}

unset($match);

// ── Helpers (copied from resend.php) ─────────────────────────────────────────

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
    curl_close($ch);
    return !curl_errno($ch) && $code < 300;
}
