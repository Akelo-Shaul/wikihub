<?php
// Copyright (c) 2026 WP-FOSS (hello@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.

define('BASE_PATH', is_file(__DIR__ . '/src/helpers.php') ? __DIR__ : dirname(__DIR__));
require BASE_PATH . '/vendor/autoload.php';
loadEnv(BASE_PATH . '/.env');

use App\Controllers\AuthController;
use App\Controllers\AdminController;
use App\Controllers\CategoryController;
use App\Controllers\LinkController;
use App\Controllers\OrganizationController;
use App\Controllers\PasswordResetController;
use App\Controllers\WikiHubController;
use App\Controllers\WebhookController;
use App\Controllers\FeedbackController;
use App\Controllers\UserController;
use App\Controllers\NotificationsController;
use App\Controllers\AnnouncementsController;
use App\Controllers\RolesController;
use App\Controllers\SystemController;

// ── CORS ─────────────────────────────────────────────────────────────────────
$allowedOrigin = $_ENV['CORS_ORIGIN'] ?? 'http://localhost:3000';
header("Access-Control-Allow-Origin: {$allowedOrigin}");
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, PATCH, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Credentials: true');
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// ── Daily license check ───────────────────────────────────────────────────────
// Skipped for dev installs (no WPFOSS_LICENSE_KEY in .env).
// Uses a 24-hour cache in the `settings` table to avoid hitting the relay on
// every request. After 4 consecutive daily failures (≥4 days) the API returns
// 402 until the license is valid again.
(function () {
    $key         = $_ENV['WPFOSS_LICENSE_KEY']         ?? '';
    $token       = $_ENV['WPFOSS_LICENSE_TOKEN']       ?? '';
    $fingerprint = $_ENV['WPFOSS_LICENSE_FINGERPRINT'] ?? '';

    if (!$key || !$token || !$fingerprint) {
        return; // dev/local install — skip
    }

    try {
        $db = \App\Database::getConnection();

        // Read cached state
        $row = $db->query(
            "SELECT `value` FROM settings WHERE `key` = 'license_last_checked'"
        )->fetch(\PDO::FETCH_ASSOC);

        $lastChecked = $row ? (int)$row['value'] : 0;

        if ((time() - $lastChecked) < 86400) {
            // Within 24h window — just check cached fail count
            $fcRow     = $db->query(
                "SELECT `value` FROM settings WHERE `key` = 'license_fail_count'"
            )->fetch(\PDO::FETCH_ASSOC);
            $failCount = $fcRow ? (int)$fcRow['value'] : 0;
            if ($failCount >= 4) {
                http_response_code(402);
                echo json_encode(['error' => 'License validation failed. Please contact support@wpfoss.com.']);
                exit;
            }
            return;
        }

        // Perform live check
        $ch = curl_init('https://oauth.wpfoss.com/validate-license.php');
        curl_setopt_array($ch, [
            \CURLOPT_RETURNTRANSFER => true,
            \CURLOPT_POST           => true,
            \CURLOPT_POSTFIELDS     => json_encode([
                'key'         => $key,
                'token'       => $token,
                'fingerprint' => $fingerprint,
            ]),
            \CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            \CURLOPT_TIMEOUT    => 10,
        ]);
        $res     = curl_exec($ch);
        $curlErr = curl_errno($ch);
        curl_close($ch);

        $valid = false;
        if (!$curlErr) {
            $data  = json_decode($res ?: '{}', true) ?? [];
            $valid = $data['valid'] ?? false;
        }

        $now = time();

        if ($valid) {
            $db->prepare(
                "INSERT INTO settings (`key`, `value`) VALUES ('license_last_checked', ?)
                 ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)"
            )->execute([$now]);
            $db->prepare(
                "INSERT INTO settings (`key`, `value`) VALUES ('license_fail_count', '0')
                 ON DUPLICATE KEY UPDATE `value` = '0'"
            )->execute([]);
        } else {
            $db->prepare(
                "INSERT INTO settings (`key`, `value`) VALUES ('license_last_checked', ?)
                 ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)"
            )->execute([$now]);

            $fcRow     = $db->query(
                "SELECT `value` FROM settings WHERE `key` = 'license_fail_count'"
            )->fetch(\PDO::FETCH_ASSOC);
            $failCount = $fcRow ? (int)$fcRow['value'] + 1 : 1;

            $db->prepare(
                "INSERT INTO settings (`key`, `value`) VALUES ('license_fail_count', ?)
                 ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)"
            )->execute([$failCount]);

            if ($failCount >= 4) {
                http_response_code(402);
                echo json_encode(['error' => 'License validation failed. Please contact support@wpfoss.com.']);
                exit;
            }
        }
    } catch (\Throwable $e) {
        // DB error during license check — do not block the app
    }
})();

// ── Router helpers ────────────────────────────────────────────────────────────
function routeMatch(string $pattern, string $path, array &$params = []): bool
{
    $patternParts = explode('/', trim($pattern, '/'));
    $pathParts    = explode('/', trim($path, '/'));

    if (count($patternParts) !== count($pathParts)) {
        return false;
    }

    $params = [];
    foreach ($patternParts as $i => $part) {
        if (str_starts_with($part, '{') && str_ends_with($part, '}')) {
            $params[trim($part, '{}')] = $pathParts[$i];
        } elseif ($part !== $pathParts[$i]) {
            return false;
        }
    }
    return true;
}

// ── Request info ──────────────────────────────────────────────────────────────
$method = $_SERVER['REQUEST_METHOD'];
$uri    = parse_url($_GET['_url'] ?? $_SERVER['PATH_INFO'] ?? $_SERVER['REDIRECT_URL'] ?? $_SERVER['REQUEST_URI'], PHP_URL_PATH);

$path = preg_replace('#^/api#', '', $uri);
$path = '/' . trim($path, '/');

$params = [];

// ── Auth routes ───────────────────────────────────────────────────────────────
if ($method === 'GET' && $path === '/auth/setup-status') {
    (new AuthController())->setupStatus();

} elseif ($method === 'POST' && $path === '/auth/signin') {
    (new AuthController())->signin();

} elseif ($method === 'POST' && $path === '/auth/2fa/verify') {
    (new AuthController())->verifyTwoFactor();

} elseif ($method === 'GET' && $path === '/auth/2fa/status') {
    (new AuthController())->getTwoFactorStatus();

} elseif ($method === 'POST' && $path === '/auth/2fa/setup') {
    (new AuthController())->setupTwoFactor();

} elseif ($method === 'POST' && $path === '/auth/2fa/enable') {
    (new AuthController())->enableTwoFactor();

} elseif ($method === 'POST' && $path === '/auth/2fa/disable') {
    (new AuthController())->disableTwoFactor();

} elseif ($method === 'POST' && $path === '/auth/google/signin') {
    (new AuthController())->googleSignin();

} elseif ($method === 'POST' && $path === '/auth/google/link') {
    (new AuthController())->googleLink();

} elseif ($method === 'DELETE' && $path === '/auth/google/link') {
    (new AuthController())->googleUnlink();

} elseif ($method === 'POST' && $path === '/auth/google/connect-drive') {
    (new AuthController())->connectDrive();

} elseif ($method === 'POST' && $path === '/auth/google/disconnect-drive') {
    (new AuthController())->disconnectDrive();

} elseif ($method === 'GET' && $path === '/auth/google/drive-status') {
    (new AuthController())->getDriveStatus();

} elseif ($method === 'POST' && $path === '/auth/signup') {
    (new AuthController())->signup();

} elseif ($method === 'POST' && $path === '/auth/signout') {
    (new AuthController())->signout();

} elseif ($method === 'POST' && $path === '/auth/forgot-password') {
    (new PasswordResetController())->forgotPassword();

} elseif ($method === 'POST' && $path === '/auth/reset-password') {
    (new PasswordResetController())->resetPassword();

// ── User settings routes ──────────────────────────────────────────────────────
} elseif ($method === 'GET' && $path === '/users/me') {
    (new UserController())->profile();

} elseif ($method === 'PUT' && $path === '/users/me/password') {
    (new UserController())->changePassword();

} elseif ($method === 'PUT' && $path === '/users/me/email') {
    (new UserController())->changeEmail();

// ── Custom roles routes ───────────────────────────────────────────────────────
} elseif ($method === 'GET' && $path === '/roles') {
    (new RolesController())->index();

} elseif ($method === 'POST' && $path === '/roles') {
    (new RolesController())->create();

} elseif ($method === 'DELETE' && routeMatch('/roles/{id}', $path, $params)) {
    (new RolesController())->delete((int) $params['id']);

// ── Admin routes ──────────────────────────────────────────────────────────────
} elseif ($method === 'GET' && $path === '/users/org-emails') {
    (new AdminController())->getOrgMemberEmails();

} elseif ($method === 'GET' && $path === '/users/org-members') {
    (new AdminController())->getOrgMembers();

} elseif ($method === 'GET' && $path === '/admin/users') {
    (new AdminController())->getUsers();

} elseif ($method === 'POST' && $path === '/admin/users') {
    (new AdminController())->createUser();

} elseif ($method === 'PUT' && routeMatch('/admin/users/{id}/verify', $path, $params)) {
    (new AdminController())->verifyUser((int) $params['id']);

} elseif ($method === 'PUT' && routeMatch('/admin/users/{id}/role', $path, $params)) {
    (new AdminController())->updateRole((int) $params['id']);

} elseif ($method === 'DELETE' && routeMatch('/admin/users/{id}', $path, $params)) {
    (new AdminController())->deleteUser((int) $params['id']);

} elseif ($method === 'POST' && routeMatch('/admin/users/{id}/reset-password', $path, $params)) {
    (new AdminController())->resetUserPassword((int) $params['id']);

} elseif ($method === 'PUT' && routeMatch('/admin/users/{id}/resend-invite', $path, $params)) {
    (new AdminController())->resendInvite((int) $params['id']);

} elseif ($method === 'GET' && $path === '/admin/users/pending/count') {
    (new AdminController())->getPendingCount();

} elseif ($method === 'POST' && $path === '/admin/users/bulk') {
    (new AdminController())->bulkUserAction();

} elseif ($method === 'POST' && $path === '/admin/transfer-admin') {
    (new AdminController())->transferAdmin((int) (getBody()['targetUserId'] ?? 0));

} elseif ($method === 'GET' && routeMatch('/admin/organizations/{id}/stats', $path, $params)) {
    (new AdminController())->getOrgStats((int) $params['id']);

} elseif ($method === 'GET' && $path === '/admin/links/duplicates') {
    (new AdminController())->getDuplicateLinks();

// ── Owner Google OAuth routes ─────────────────────────────────────────────────
} elseif ($method === 'GET' && $path === '/owner/google-oauth') {
    (new AdminController())->getGoogleOAuth();

} elseif ($method === 'PUT' && $path === '/owner/google-oauth') {
    (new AdminController())->saveGoogleOAuth();

} elseif ($method === 'DELETE' && $path === '/owner/google-oauth') {
    (new AdminController())->removeGoogleOAuth();

// ── Owner announcements routes ────────────────────────────────────────────────
} elseif ($method === 'POST' && $path === '/owner/announcements') {
    (new AnnouncementsController())->create();

} elseif ($method === 'GET' && $path === '/owner/announcements') {
    (new AnnouncementsController())->list();

// ── Organization routes ───────────────────────────────────────────────────────
} elseif ($method === 'GET' && $path === '/organizations') {
    (new OrganizationController())->index();

} elseif ($method === 'PATCH' && routeMatch('/organizations/{id}/name', $path, $params)) {
    (new OrganizationController())->updateName((int) $params['id']);

} elseif ($method === 'GET' && routeMatch('/organizations/{id}/drive-folder', $path, $params)) {
    (new AdminController())->getOrgDriveFolder((int) $params['id']);

} elseif ($method === 'PUT' && routeMatch('/organizations/{id}/drive-folder', $path, $params)) {
    (new AdminController())->saveOrgDriveFolder((int) $params['id']);

} elseif ($method === 'GET' && routeMatch('/organizations/{id}', $path, $params)) {
    (new OrganizationController())->show((int) $params['id']);

} elseif ($method === 'PUT' && routeMatch('/organizations/{id}', $path, $params)) {
    (new OrganizationController())->update((int) $params['id']);

// ── Category routes ────────────────────────────────────────────────────────────
} elseif ($method === 'GET' && $path === '/categories/available') {
    (new CategoryController())->available();

} elseif ($method === 'GET' && $path === '/categories/dashboard') {
    (new CategoryController())->dashboard();

} elseif ($method === 'POST' && $path === '/categories') {
    (new CategoryController())->create();

} elseif ($method === 'PUT' && $path === '/categories/dashboard') {
    (new CategoryController())->updateDashboardOrder();

} elseif ($method === 'GET' && $path === '/categories/export') {
    (new CategoryController())->exportCategories();

} elseif ($method === 'POST' && $path === '/categories/import/check') {
    (new CategoryController())->checkImportConflicts();

} elseif ($method === 'POST' && $path === '/categories/import') {
    (new CategoryController())->importCategories();

} elseif ($method === 'POST' && $path === '/categories/import/undo') {
    (new CategoryController())->undoImport();

} elseif ($method === 'POST' && $path === '/categories/bulk') {
    (new CategoryController())->bulkAction();

} elseif ($method === 'POST' && routeMatch('/categories/{id}/add', $path, $params)) {
    (new CategoryController())->addToUser((int) $params['id']);

} elseif ($method === 'DELETE' && routeMatch('/categories/{id}/remove', $path, $params)) {
    (new CategoryController())->removeFromUser((int) $params['id']);

} elseif ($method === 'GET' && routeMatch('/categories/{id}/access', $path, $params)) {
    (new CategoryController())->getAccess((int) $params['id']);

} elseif ($method === 'PUT' && routeMatch('/categories/{id}/access', $path, $params)) {
    (new CategoryController())->setAccess((int) $params['id']);

} elseif ($method === 'PUT' && routeMatch('/categories/{id}', $path, $params)) {
    (new CategoryController())->rename((int) $params['id']);

} elseif ($method === 'DELETE' && routeMatch('/categories/{id}', $path, $params)) {
    (new CategoryController())->delete((int) $params['id']);

// ── Link routes ────────────────────────────────────────────────────────────────
} elseif ($method === 'PUT' && routeMatch('/links/category/{categoryId}/order', $path, $params)) {
    (new LinkController())->updateOrder((int) $params['categoryId']);

} elseif ($method === 'POST' && routeMatch('/links/category/{categoryId}', $path, $params)) {
    (new LinkController())->create((int) $params['categoryId']);

} elseif ($method === 'GET' && $path === '/links/archived') {
    (new LinkController())->getArchived();

} elseif ($method === 'POST' && routeMatch('/links/{id}/archive', $path, $params)) {
    (new LinkController())->archive((int) $params['id']);

} elseif ($method === 'POST' && routeMatch('/links/{id}/restore', $path, $params)) {
    (new LinkController())->restore((int) $params['id']);

} elseif ($method === 'PUT' && routeMatch('/links/{id}/move', $path, $params)) {
    (new LinkController())->move((int) $params['id']);

} elseif ($method === 'POST' && routeMatch('/links/{id}/duplicate', $path, $params)) {
    (new LinkController())->duplicate((int) $params['id']);

} elseif ($method === 'PUT' && routeMatch('/links/{id}', $path, $params)) {
    (new LinkController())->update((int) $params['id']);

} elseif ($method === 'DELETE' && routeMatch('/links/{id}', $path, $params)) {
    (new LinkController())->delete((int) $params['id']);

// ── WikiHub routes ────────────────────────────────────────────────────────────
} elseif ($method === 'POST' && $path === '/wikihub/setup') {
    (new WikiHubController())->setup();

} elseif ($method === 'POST' && routeMatch('/wikihub/sync/category/{id}', $path, $params)) {
    (new WikiHubController())->syncCategory((int) $params['id']);

} elseif ($method === 'POST' && routeMatch('/wikihub/sync/link/{id}', $path, $params)) {
    (new WikiHubController())->syncLink((int) $params['id']);

} elseif ($method === 'GET' && $path === '/wikihub/discrepancies') {
    (new WikiHubController())->checkDiscrepancies();

} elseif ($method === 'POST' && $path === '/wikihub/import') {
    (new WikiHubController())->importFromDrive();

} elseif ($method === 'POST' && $path === '/wikihub/apps-script/ping') {
    (new WikiHubController())->appsScriptPing();

} elseif ($method === 'POST' && $path === '/wikihub/read-for-import') {
    (new WikiHubController())->readForImport();

} elseif ($method === 'POST' && $path === '/webhooks/drive') {
    (new WebhookController())->handleDriveChange();

// ── Notifications routes ──────────────────────────────────────────────────────
} elseif ($method === 'GET' && $path === '/notifications') {
    (new NotificationsController())->index();

} elseif ($method === 'PUT' && $path === '/notifications/read-all') {
    (new NotificationsController())->markAllRead();

} elseif ($method === 'PUT' && routeMatch('/notifications/{id}/read', $path, $params)) {
    (new NotificationsController())->markRead((int) $params['id']);

} elseif ($method === 'POST' && routeMatch('/announcements/{id}/dismiss', $path, $params)) {
    (new AnnouncementsController())->dismiss((int) $params['id']);

// ── System / update routes ────────────────────────────────────────────────────
} elseif ($method === 'GET' && $path === '/system/version') {
    (new SystemController())->versionInfo();

} elseif ($method === 'POST' && $path === '/system/update') {
    (new SystemController())->applyUpdate();

// ── Feedback routes ───────────────────────────────────────────────────────────
} elseif ($method === 'POST' && $path === '/feedback') {
    (new FeedbackController())->submit();

} elseif ($method === 'GET' && $path === '/feedback') {
    (new FeedbackController())->list();

// ── Legal pages ───────────────────────────────────────────────────────────────
} elseif ($method === 'GET' && $path === '/eula') {
    // Remove the JSON content-type set at the top and serve HTML
    header_remove('Content-Type');
    header('Content-Type: text/html; charset=UTF-8');
    include __DIR__ . '/eula.php';
    exit;

// ── 404 ───────────────────────────────────────────────────────────────────────
} else {
    jsonError('Route not found', 404);
}
