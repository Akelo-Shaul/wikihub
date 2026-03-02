<?php
/**
 * WikiHub Domain Registration
 * Called automatically by install.php after a successful WikiHub installation.
 * Stores the domain in domains.json and emails the relay admin.
 *
 * POST /register.php  { "domain": "https://wiki.example.com" }
 */

define('NOTIFY_EMAIL', 'brian@wpfoss.com');
// domains.json lives one level above public_html — not accessible via HTTP
define('DOMAINS_FILE', dirname(__DIR__) . '/domains.json');
define('ZEPTOMAIL_KEY', 'wSsVR611+Bf4W6h6n2Wscb1qkQkBVl7yQUQriVOk7HT9TPnEp8c8wRHOBFX0GqRMRWc8RjBBrbwvmB8I1DANitktwgkDWiiF9mqRe1U4J3x17qnvhDzKWmhZlRuNLYoPwgRinGZnEsEl+g==');

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }

$body   = json_decode(file_get_contents('php://input'), true) ?? [];
$domain = trim($body['domain'] ?? '');

if (!$domain || !filter_var($domain, FILTER_VALIDATE_URL)) {
    http_response_code(400);
    echo json_encode(['error' => 'A valid domain URL is required.']);
    exit;
}

// Load existing domains
$domains = [];
if (file_exists(DOMAINS_FILE)) {
    $domains = json_decode(file_get_contents(DOMAINS_FILE), true) ?? [];
}

// Skip duplicate registrations
$alreadyExists = array_filter($domains, fn($d) => $d['domain'] === $domain);
if (!$alreadyExists) {
    $domains[] = [
        'domain'        => $domain,
        'registered_at' => date('c'),
        'approved'      => false,
    ];
    file_put_contents(DOMAINS_FILE, json_encode($domains, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    // Notify via ZeptoMail
    $payload = json_encode([
        'from'     => ['address' => 'noreply@wpfoss.com', 'name' => 'WikiHub Relay'],
        'to'       => [['email_address' => ['address' => NOTIFY_EMAIL]]],
        'subject'  => 'New WikiHub Install: ' . $domain,
        'htmlbody' => '<p>A new WikiHub installation has registered with the relay:</p>' .
                      '<p><strong>' . htmlspecialchars($domain, ENT_QUOTES) . '</strong></p>' .
                      '<p>Add this domain to <strong>Authorized JavaScript Origins</strong> in ' .
                      '<a href="https://console.cloud.google.com/apis/credentials">Google Cloud Console</a>, ' .
                      'then mark it as approved at ' .
                      '<a href="https://oauth.wpfoss.com/admin.php">oauth.wpfoss.com/admin.php</a>.</p>',
    ]);

    $ch = curl_init('https://api.zeptomail.com/v1.1/email');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Zoho-enczapikey ' . ZEPTOMAIL_KEY,
        ],
        CURLOPT_TIMEOUT        => 10,
    ]);
    curl_exec($ch);
    curl_close($ch);
}

echo json_encode(['ok' => true]);
