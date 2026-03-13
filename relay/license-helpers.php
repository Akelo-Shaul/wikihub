<?php
/**
 * WikiHub License Helpers
 * Shared by stripe-webhook.php and mpesa-callback.php
 *
 * Requires: payments-config.php and db-config.php to be loaded first.
 */

function createLicense(string $email): array
{
    $groups = [];
    for ($i = 0; $i < 6; $i++) {
        $groups[] = strtoupper(bin2hex(random_bytes(3)));
    }
    $key   = implode('-', $groups);
    $token = 'key/' . rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');

    try {
        $pdo  = dbConnect();
        $stmt = $pdo->prepare('INSERT INTO licenses (license_key, license_token, email, domain_note) VALUES (?, ?, ?, ?)');
        $stmt->execute([$key, $token, $email, '']);
        return ['ok' => true, 'key' => $key, 'token' => $token];
    } catch (PDOException $e) {
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

function revokeLicense(string $licenseKey): void
{
    try {
        $pdo  = dbConnect();
        $stmt = $pdo->prepare("UPDATE licenses SET status = 'revoked' WHERE license_key = ?");
        $stmt->execute([$licenseKey]);
    } catch (PDOException) {
        // Non-fatal
    }
}

function sendLicenseEmail(string $to, string $licenseKey, string $licenseToken): bool
{
    $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body style="font-family:system-ui,sans-serif;background:#f3f4f6;padding:2rem 1rem">'
        . '<div style="max-width:520px;margin:0 auto;background:#fff;border-radius:12px;border:1px solid #e5e7eb;padding:2rem">'
        . '<h1 style="font-size:1.4rem;font-weight:900;color:#111;margin-bottom:.25rem">WikiHub License</h1>'
        . '<p style="color:#6b7280;font-size:.875rem;margin-bottom:1.5rem">Thank you for your purchase! Here are your credentials for installation.</p>'
        . '<div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:1.25rem;margin-bottom:1rem">'
        . '<p style="font-size:.75rem;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:.06em;margin-bottom:.5rem">License Key</p>'
        . '<code style="font-size:1rem;font-weight:700;color:#1e293b;word-break:break-all">' . htmlspecialchars($licenseKey, ENT_QUOTES) . '</code>'
        . '</div>'
        . '<div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:1.25rem;margin-bottom:1.5rem">'
        . '<p style="font-size:.75rem;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:.06em;margin-bottom:.5rem">License Token</p>'
        . '<code style="font-size:.8rem;color:#1e293b;word-break:break-all">' . htmlspecialchars($licenseToken, ENT_QUOTES) . '</code>'
        . '<p style="font-size:.75rem;color:#94a3b8;margin-top:.5rem">This string starts with <strong>key/</strong> — copy it exactly.</p>'
        . '</div>'
        . '<h2 style="font-size:1rem;font-weight:700;color:#111;margin-bottom:.75rem">Installation Steps</h2>'
        . '<ol style="color:#374151;font-size:.875rem;padding-left:1.25rem;line-height:1.8">'
        . '<li>Download WikiHub from <a href="' . DOWNLOAD_URL . '" style="color:#6366f1">' . DOWNLOAD_URL . '</a></li>'
        . '<li>Upload and extract the zip to your web server\'s <code>public_html/</code></li>'
        . '<li>Open <strong>https://yourdomain.com/install.php</strong> in your browser</li>'
        . '<li>Agree to the legal terms</li>'
        . '<li>Enter your <strong>License Key</strong> and <strong>License Token</strong> above</li>'
        . '<li>Click <strong>Validate License</strong>, then complete the setup form</li>'
        . '</ol>'
        . '<div style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:8px;padding:.85rem 1rem;margin-top:1.5rem">'
        . '<p style="font-size:.8rem;color:#1e40af"><strong>Keep this email.</strong> Your license is tied to one server. '
        . 'Contact <a href="mailto:hello@wpfoss.com" style="color:#1e40af">hello@wpfoss.com</a> to transfer to a new server.</p>'
        . '</div>'
        . '<p style="font-size:.75rem;color:#9ca3af;margin-top:1.5rem;border-top:1px solid #f1f5f9;padding-top:1rem">'
        . 'WikiHub &mdash; wpfoss.com &mdash; <a href="mailto:hello@wpfoss.com" style="color:#9ca3af">hello@wpfoss.com</a>'
        . '</p>'
        . '</div></body></html>';

    $payload = json_encode([
        'from'     => ['address' => PMT_FROM_EMAIL, 'name' => PMT_FROM_NAME],
        'to'       => [['email_address' => ['address' => $to]]],
        'subject'  => 'Your WikiHub License Key',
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

function alertAdmin(string $subject, string $body): void
{
    $payload = json_encode([
        'from'     => ['address' => PMT_FROM_EMAIL, 'name' => PMT_FROM_NAME],
        'to'       => [['email_address' => ['address' => PMT_NOTIFY_EMAIL]]],
        'subject'  => $subject,
        'htmlbody' => '<pre style="font-family:monospace;font-size:.875rem">' . htmlspecialchars($body, ENT_QUOTES) . '</pre>',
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
        CURLOPT_TIMEOUT => 10,
    ]);
    curl_exec($ch);
    curl_close($ch);
}
