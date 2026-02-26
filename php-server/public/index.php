<?php

// Works both when public/ is the doc root (BASE_PATH = parent)
// and when everything is flat in one folder (BASE_PATH = __DIR__)
define('BASE_PATH', is_file(__DIR__ . '/src/helpers.php') ? __DIR__ : dirname(__DIR__));

// Autoloader loads helpers.php via the 'files' entry in composer.json
require BASE_PATH . '/vendor/autoload.php';

// loadEnv() is now available from helpers.php loaded above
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

// Normalise: strip /api prefix so paths start with /auth, /admin, etc.
$path = preg_replace('#^/api#', '', $uri);
$path = '/' . trim($path, '/');

$params = [];

// ── Auth routes ───────────────────────────────────────────────────────────────
if ($method === 'POST' && $path === '/auth/signin') {
    (new AuthController())->signin();

} elseif ($method === 'POST' && $path === '/auth/google/signin') {
    (new AuthController())->googleSignin();

} elseif ($method === 'POST' && $path === '/auth/google/link') {
    (new AuthController())->googleLink();

} elseif ($method === 'DELETE' && $path === '/auth/google/link') {
    (new AuthController())->googleUnlink();

} elseif ($method === 'POST' && $path === '/auth/signup') {
    (new AuthController())->signup();

} elseif ($method === 'POST' && $path === '/auth/signout') {
    (new AuthController())->signout();

} elseif ($method === 'POST' && $path === '/auth/forgot-password') {
    (new PasswordResetController())->forgotPassword();

} elseif ($method === 'POST' && $path === '/auth/reset-password') {
    (new PasswordResetController())->resetPassword();

// ── Admin routes ──────────────────────────────────────────────────────────────
} elseif ($method === 'GET' && $path === '/users/org-emails') {
    (new AdminController())->getOrgMemberEmails();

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

} elseif ($method === 'GET' && $path === '/admin/organizations-with-users') {
    (new AdminController())->getOrganizationsWithUsers();

} elseif ($method === 'GET' && $path === '/admin/pending-organizations') {
    (new AdminController())->getPendingOrganizations();

} elseif ($method === 'POST' && routeMatch('/admin/verify-organization/{id}', $path, $params)) {
    (new AdminController())->verifyOrganization((int) $params['id']);

} elseif ($method === 'POST' && routeMatch('/admin/promote-superadmin/{id}', $path, $params)) {
    (new AdminController())->promoteToSuperAdmin((int) $params['id']);

// ── Organization routes ───────────────────────────────────────────────────────
} elseif ($method === 'GET' && $path === '/organizations/public') {
    (new OrganizationController())->listPublic();

} elseif ($method === 'GET' && $path === '/organizations') {
    (new OrganizationController())->index();

} elseif ($method === 'POST' && $path === '/organizations') {
    (new OrganizationController())->create();

} elseif ($method === 'PATCH' && routeMatch('/organizations/{id}/name', $path, $params)) {
    (new OrganizationController())->updateName((int) $params['id']);

} elseif ($method === 'GET' && routeMatch('/organizations/{id}', $path, $params)) {
    (new OrganizationController())->show((int) $params['id']);

} elseif ($method === 'PUT' && routeMatch('/organizations/{id}', $path, $params)) {
    (new OrganizationController())->update((int) $params['id']);

} elseif ($method === 'DELETE' && routeMatch('/organizations/{id}', $path, $params)) {
    (new OrganizationController())->delete((int) $params['id']);

// ── Category routes (specific patterns first) ─────────────────────────────────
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

} elseif ($method === 'PUT' && routeMatch('/categories/{id}', $path, $params)) {
    (new CategoryController())->rename((int) $params['id']);

} elseif ($method === 'DELETE' && routeMatch('/categories/{id}', $path, $params)) {
    (new CategoryController())->delete((int) $params['id']);

// ── Link routes (specific patterns first) ─────────────────────────────────────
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

} elseif ($method === 'POST' && $path === '/webhooks/drive') {
    (new WebhookController())->handleDriveChange();

// ── Feedback routes ───────────────────────────────────────────────────────────
} elseif ($method === 'POST' && $path === '/feedback') {
    (new FeedbackController())->submit();

} elseif ($method === 'GET' && $path === '/feedback') {
    (new FeedbackController())->list();

// ── 404 ───────────────────────────────────────────────────────────────────────
} else {
    jsonError('Route not found', 404);
}
