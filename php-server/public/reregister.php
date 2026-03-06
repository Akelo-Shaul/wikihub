<?php
/**
 * WikiHub — License Re-Registration
 *
 * Use this script ONLY after moving WikiHub to a new server or domain.
 * It reads your existing LICENSE_KEY and LICENSE_TOKEN from .env,
 * generates the new server fingerprint, validates with the licensing
 * relay, and updates WPFOSS_LICENSE_FINGERPRINT in your .env file.
 *
 * PREREQUISITES:
 *   1. Brian (hello@wpfoss.com) must deactivate your old machine first.
 *      Contact him before running this script.
 *   2. Your .env file must already exist with valid LICENSE_KEY and
 *      LICENSE_TOKEN values from your original installation.
 *
 * USAGE:
 *   1. Upload this file to php-server/public/ on your NEW server
 *   2. Open https://yourdomain.com/reregister.php in your browser
 *      (e.g. https://fundibora.ke/reregister.php)
 *   3. The script validates, updates .env, then self-deletes
 *
 * SECURITY: This file self-deletes on success. Delete it manually if
 * you need to abandon the process.
 */

define('ENV_PATH',   __DIR__ . '/.env');
define('RELAY_URL',  'https://oauth.wpfoss.com');

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// ── Read .env ─────────────────────────────────────────────────────────────────
if (!file_exists(ENV_PATH)) {
    die('<p style="font-family:sans-serif;color:red">No .env file found. This script must be run on a server that already has WikiHub installed.</p>');
}

$envLines = file(ENV_PATH, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
$env = [];
foreach ($envLines as $line) {
    $line = trim($line);
    if ($line === '' || str_starts_with($line, '#')) continue;
    if (str_contains($line, '=')) {
        [$k, $v] = explode('=', $line, 2);
        $env[trim($k)] = trim($v);
    }
}

$licKey   = $env['WPFOSS_LICENSE_KEY']   ?? '';
$licToken = $env['WPFOSS_LICENSE_TOKEN'] ?? '';

if (!$licKey || !$licToken) {
    die('<p style="font-family:sans-serif;color:red">WPFOSS_LICENSE_KEY or WPFOSS_LICENSE_TOKEN not found in .env. Ensure this is a valid WikiHub installation.</p>');
}

// ── Generate new fingerprint ───────────────────────────────────────────────────
$newFingerprint = md5(($_SERVER['HTTP_HOST'] ?? '') . ($_SERVER['SERVER_ADDR'] ?? ''));

$error   = '';
$success = false;

// ── Process ───────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['confirm'] ?? '') === '1') {

    // Call relay to validate (auto-activates new machine)
    $ch = curl_init(RELAY_URL . '/validate-license.php');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode([
            'key'         => $licKey,
            'token'       => $licToken,
            'fingerprint' => $newFingerprint,
        ]),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_TIMEOUT    => 20,
    ]);
    $res     = curl_exec($ch);
    $curlErr = curl_errno($ch);
    curl_close($ch);

    if ($curlErr) {
        $error = 'Could not reach the license server. Check your internet connection.';
    } else {
        $data  = json_decode($res ?: '{}', true) ?? [];
        $valid = $data['valid'] ?? false;

        if (!$valid) {
            $detail = $data['detail'] ?? 'Validation failed';
            if (str_contains(strtolower($detail), 'already activated') || str_contains(strtolower($detail), 'fingerprint')) {
                $error = 'License is still bound to the old server. Brian must deactivate the old machine first. Contact hello@wpfoss.com.';
            } else {
                $error = 'License validation failed: ' . $detail;
            }
        } else {
            // Update WPFOSS_LICENSE_FINGERPRINT in .env
            $newEnvLines = [];
            $replaced    = false;
            foreach ($envLines as $line) {
                if (str_starts_with(trim($line), 'WPFOSS_LICENSE_FINGERPRINT=')) {
                    $newEnvLines[] = 'WPFOSS_LICENSE_FINGERPRINT=' . $newFingerprint;
                    $replaced = true;
                } else {
                    $newEnvLines[] = $line;
                }
            }
            if (!$replaced) {
                $newEnvLines[] = 'WPFOSS_LICENSE_FINGERPRINT=' . $newFingerprint;
            }

            if (file_put_contents(ENV_PATH, implode("\n", $newEnvLines) . "\n") === false) {
                $error = 'License validated but could not write to .env — check file permissions.';
            } else {
                $success = true;
                @unlink(__FILE__); // self-delete
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>WikiHub — License Re-Registration</title>
<style>
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: system-ui, -apple-system, sans-serif; background: #f3f4f6;
       min-height: 100vh; display: flex; align-items: center; justify-content: center;
       padding: 2rem 1rem; }
.card { background: #fff; border-radius: 12px; border: 1px solid #e5e7eb;
        padding: 2rem; max-width: 480px; width: 100%; }
h1 { font-size: 1.3rem; font-weight: 800; color: #111; margin-bottom: .4rem; }
.sub { color: #6b7280; font-size: .85rem; margin-bottom: 1.5rem; }
.field { margin-bottom: 1rem; }
.label { font-size: .72rem; font-weight: 700; color: #6b7280; text-transform: uppercase;
         letter-spacing: .06em; margin-bottom: .3rem; }
.val { font-family: monospace; font-size: .82rem; background: #f9fafb;
       border: 1px solid #e5e7eb; border-radius: 6px; padding: .5rem .75rem;
       word-break: break-all; color: #111; }
.info { background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 8px;
        padding: .75rem 1rem; font-size: .82rem; color: #1e40af; margin-bottom: 1.5rem; }
.error { background: #fef2f2; border: 1px solid #fecaca; border-radius: 8px;
         padding: .75rem 1rem; font-size: .82rem; color: #b91c1c; margin-bottom: 1rem; }
.success-box { background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 8px;
               padding: 1.5rem; text-align: center; }
.success-box h2 { color: #166534; font-size: 1.1rem; margin-bottom: .5rem; }
.success-box p { color: #15803d; font-size: .85rem; }
.success-box a { display: inline-block; margin-top: 1rem; padding: .55rem 1.5rem;
                 background: #16a34a; color: #fff; border-radius: 7px;
                 text-decoration: none; font-weight: 700; font-size: .9rem; }
button { width: 100%; padding: .75rem; background: #6366f1; color: #fff;
         border: none; border-radius: 8px; font-size: .95rem; font-weight: 700;
         cursor: pointer; margin-top: .5rem; }
button:hover { background: #4f46e5; }
</style>
</head>
<body>
<div class="card">

<?php if ($success): ?>
  <div class="success-box">
    <h2>&#10003; License Re-Registered</h2>
    <p>Your license is now bound to this server.<br>
       This script has been deleted for security.</p>
    <a href="/">Open WikiHub &rarr;</a>
  </div>

<?php else: ?>
  <h1>WikiHub</h1>
  <p class="sub">License Re-Registration — new server binding</p>

  <div class="info">
    &#9432; This script re-binds your existing license to this server's fingerprint.
    Brian must deactivate your old machine before proceeding.
    Not sure? Email <strong>hello@wpfoss.com</strong> first.
  </div>

  <?php if ($error): ?>
  <div class="error">&#9888; <?= h($error) ?></div>
  <?php endif; ?>

  <div class="field">
    <div class="label">License Key (from .env)</div>
    <div class="val"><?= h(substr($licKey, 0, 20)) ?>…</div>
  </div>

  <div class="field">
    <div class="label">New Server Fingerprint</div>
    <div class="val"><?= h($newFingerprint) ?></div>
  </div>

  <form method="post">
    <input type="hidden" name="confirm" value="1">
    <button type="submit">Re-Register License to This Server</button>
  </form>

<?php endif; ?>
</div>
</body>
</html>
