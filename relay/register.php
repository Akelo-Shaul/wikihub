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
define('ZEPTOMAIL_KEY', 'wSsVR61y+R+iX/x+yjX+cu9pzFtUA1P2E04s0VGn4n75SPjK98c8xEXKUAGvSPNNRWJvFTcVorp4yx9UhDtb3IwpzA5WDyiF9mqRe1U4J3x17qnvhDzJX25VkROOKokMxgxonmhoFMxu');

// Keep running even if install.php closes the connection early (3s curl timeout)
ignore_user_abort(true);
set_time_limit(30);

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
    $written = file_put_contents(DOMAINS_FILE, json_encode($domains, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    if ($written === false) {
        error_log('register.php: failed to write ' . DOMAINS_FILE);
    }

    // Notify via ZeptoMail
    $payload = json_encode([
        'from'     => ['address' => 'noreply@wpfoss.com', 'name' => 'WikiHub'],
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
