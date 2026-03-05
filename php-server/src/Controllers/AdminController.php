<?php
// Copyright (c) 2026 WP-FOSS (hello@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.

namespace App\Controllers;

use App\Database;
use App\Middleware\AuthMiddleware;
use App\Services\EmailService;
use App\Helpers\ActivityLogHelper;

class AdminController
{
    /**
     * List users in the admin's organisation.
     */
    public function getUsers(): void
    {
        $user = AuthMiddleware::requireAdmin();
        $db   = Database::getConnection();

        $stmt = $db->prepare(
            'SELECT u.id, u.username, u.email, u.verified, u.organization_id,
                    o.name AS org_name, o.logo_url, o.description, o.details, o.is_verified AS org_is_verified,
                    GROUP_CONCAT(r.role) AS roles_str,
                    (EXISTS(SELECT 1 FROM password_reset_tokens prt
                             WHERE prt.email = u.email
                               AND prt.expires_at IS NOT NULL
                               AND prt.expires_at > NOW())) AS has_invite_token
             FROM users u
             LEFT JOIN organizations o ON u.organization_id = o.id
             LEFT JOIN user_roles r ON u.id = r.user_id
             WHERE u.organization_id = ?
             GROUP BY u.id, u.username, u.email, u.verified,
                      u.organization_id, o.name, o.logo_url, o.description, o.details, o.is_verified
             ORDER BY u.username'
        );
        $stmt->execute([$user['organization_id']]);
        $users = $stmt->fetchAll();

        jsonResponse(array_map([$this, 'formatUser'], $users));
    }

    public function createUser(): void
    {
        $admin = AuthMiddleware::requireAdmin();
        $body  = getBody();
        $username   = trim($body['username'] ?? '');
        $email      = trim($body['email']    ?? '');
        $roles      = $body['roles']         ?? ['ROLE_USER'];
        $customRole = trim($body['customRole'] ?? ''); // optional department role

        // Validate built-in roles
        $allowedBuiltins = ['ROLE_USER', 'ROLE_ADMIN'];
        // Only owner may grant ROLE_OWNER
        if (in_array('ROLE_OWNER', $roles, true)) {
            jsonError('Cannot assign the Owner role via invite', 403);
        }
        foreach ($roles as $role) {
            if (!in_array($role, $allowedBuiltins, true)) {
                jsonError("Unknown role: {$role}", 400);
            }
        }

        if (!$username || !$email) {
            jsonError('Username and email are required', 400);
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            jsonError('Invalid email address', 400);
        }

        $db = Database::getConnection();

        // Validate custom role belongs to this org (if provided)
        if ($customRole !== '') {
            try {
                $stmt = $db->prepare('SELECT id FROM custom_roles WHERE name = ? AND org_id = ?');
                $stmt->execute([$customRole, $admin['organization_id']]);
                if (!$stmt->fetch()) {
                    jsonError("Custom role '{$customRole}' not found for this organisation", 400);
                }
            } catch (\PDOException $e) {
                // custom_roles table may not exist yet
            }
        }

        $stmt = $db->prepare('SELECT id FROM users WHERE username = ?');
        $stmt->execute([$username]);
        if ($stmt->fetch()) {
            jsonError('Username is already taken', 400);
        }

        $stmt = $db->prepare('SELECT id FROM users WHERE email = ?');
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            jsonError('Email is already in use', 400);
        }

        $placeholderHash = password_hash(bin2hex(random_bytes(24)), PASSWORD_BCRYPT);
        $orgId           = $admin['organization_id'] ?? null;

        $stmt = $db->prepare(
            'INSERT INTO users (username, email, password, verified, organization_id) VALUES (?, ?, ?, 1, ?)'
        );
        $stmt->execute([$username, $email, $placeholderHash, $orgId]);
        $userId = (int) $db->lastInsertId();

        foreach ($roles as $role) {
            $db->prepare('INSERT INTO user_roles (user_id, role) VALUES (?, ?)')->execute([$userId, $role]);
        }
        if ($customRole !== '') {
            $db->prepare('INSERT INTO user_roles (user_id, role) VALUES (?, ?)')->execute([$userId, $customRole]);
        }

        // Generate a 48-hour invite token
        $db->prepare('DELETE FROM password_reset_tokens WHERE email = ?')->execute([$email]);
        $token     = bin2hex(random_bytes(32));
        $expiresAt = date('Y-m-d H:i:s', time() + 48 * 3600);
        $appUrl    = rtrim($_ENV['APP_URL'] ?? '', '/');
        $setupUrl  = "{$appUrl}/reset-password?token={$token}";

        $db->prepare(
            'INSERT INTO password_reset_tokens (email, token, expires_at) VALUES (?, ?, ?)'
        )->execute([$email, $token, $expiresAt]);

        $emailSent = true;
        try {
            (new EmailService())->sendWelcomeEmail($email, $username, $setupUrl);
        } catch (\Throwable $e) {
            error_log('Welcome email failed: ' . $e->getMessage());
            $emailSent = false;
            if (($_ENV['APP_ENV'] ?? 'production') === 'local') {
                jsonError('Email sending failed: ' . $e->getMessage(), 500);
            }
        }

        $response = ['message' => 'User created successfully!', 'emailSent' => $emailSent];
        if (!$emailSent) {
            $response['setupUrl'] = $setupUrl;
        }
        jsonResponse($response, 201);
    }

    public function verifyUser(int $id): void
    {
        $admin = AuthMiddleware::requireAdmin();
        $db    = Database::getConnection();

        $stmt = $db->prepare('SELECT id, organization_id FROM users WHERE id = ?');
        $stmt->execute([$id]);
        $target = $stmt->fetch();
        if (!$target) {
            jsonError('User not found', 404);
        }

        if ((int) $target['organization_id'] !== (int) $admin['organization_id']) {
            jsonError('You can only verify users in your organisation', 403);
        }

        $db->prepare('UPDATE users SET verified = 1 WHERE id = ?')->execute([$id]);

        try {
            $db->prepare(
                "INSERT INTO notifications (user_id, type, message) VALUES (?, 'account_verified', ?)"
            )->execute([$id, 'Your account has been verified. You can now log in.']);
        } catch (\PDOException $e) { /* notifications table may not exist yet */ }

        ActivityLogHelper::log($db, (int) $admin['id'], $admin['username'], $admin['organization_id'] ?? null,
            'user_verified', 'user', $id);

        jsonResponse(['message' => 'User verified successfully!']);
    }

    public function updateRole(int $id): void
    {
        $admin = AuthMiddleware::requireAdmin();
        $body  = getBody();
        $roles = $body['roles'] ?? [];

        if (empty($roles)) {
            jsonError('At least one role is required', 400);
        }

        // ROLE_OWNER cannot be assigned via this endpoint
        if (in_array('ROLE_OWNER', $roles, true)) {
            jsonError('Cannot assign the Owner role', 403);
        }

        $db   = Database::getConnection();
        $stmt = $db->prepare('SELECT id, organization_id FROM users WHERE id = ?');
        $stmt->execute([$id]);
        $target = $stmt->fetch();
        if (!$target) {
            jsonError('User not found', 404);
        }

        if ((int) $target['organization_id'] !== (int) $admin['organization_id']) {
            jsonError('You can only update roles for users in your organisation', 403);
        }

        // Validate: built-in + custom roles allowed
        $allowedBuiltins = ['ROLE_USER', 'ROLE_ADMIN'];
        $customRoles     = [];
        try {
            $stmt2 = $db->prepare('SELECT name FROM custom_roles WHERE org_id = ?');
            $stmt2->execute([$admin['organization_id']]);
            $customRoles = array_column($stmt2->fetchAll(), 'name');
        } catch (\PDOException $e) { /* table may not exist yet */ }

        foreach ($roles as $role) {
            if (!in_array($role, $allowedBuiltins, true) && !in_array($role, $customRoles, true)) {
                jsonError("Unknown role: {$role}", 400);
            }
        }

        $db->prepare('DELETE FROM user_roles WHERE user_id = ?')->execute([$id]);
        foreach ($roles as $role) {
            $db->prepare('INSERT INTO user_roles (user_id, role) VALUES (?, ?)')->execute([$id, $role]);
        }

        ActivityLogHelper::log($db, (int) $admin['id'], $admin['username'], $admin['organization_id'] ?? null,
            'role_changed', 'user', $id, ['roles' => $roles]);

        jsonResponse(['message' => 'User roles updated successfully!']);
    }

    public function deleteUser(int $id): void
    {
        $admin = AuthMiddleware::requireAdmin();
        $db    = Database::getConnection();

        $stmt = $db->prepare('SELECT id, organization_id FROM users WHERE id = ?');
        $stmt->execute([$id]);
        $target = $stmt->fetch();
        if (!$target) {
            jsonError('User not found', 404);
        }

        if ((int) $target['organization_id'] !== (int) $admin['organization_id']) {
            jsonError('You can only delete users in your organisation', 403);
        }

        $db->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);

        ActivityLogHelper::log($db, (int) $admin['id'], $admin['username'], $admin['organization_id'] ?? null,
            'user_deleted', 'user', $id);

        jsonResponse(['message' => 'User deleted successfully!']);
    }

    public function resetUserPassword(int $id): void
    {
        $admin = AuthMiddleware::requireAdmin();
        $db    = Database::getConnection();

        $stmt = $db->prepare('SELECT id, email, username, organization_id FROM users WHERE id = ?');
        $stmt->execute([$id]);
        $target = $stmt->fetch();
        if (!$target) {
            jsonError('User not found', 404);
        }

        if ((int) $target['organization_id'] !== (int) $admin['organization_id']) {
            jsonError('You can only reset password for users in your organisation', 403);
        }

        if (empty($target['email'])) {
            jsonError('This user has no email address — cannot send a reset link', 400);
        }

        $db->prepare('DELETE FROM password_reset_tokens WHERE email = ?')->execute([$target['email']]);
        $token     = bin2hex(random_bytes(32));
        $expiresAt = date('Y-m-d H:i:s', time() + 24 * 3600);
        $appUrl    = rtrim($_ENV['APP_URL'] ?? '', '/');
        $resetUrl  = "{$appUrl}/reset-password?token={$token}";

        $db->prepare(
            'INSERT INTO password_reset_tokens (email, token, expires_at) VALUES (?, ?, ?)'
        )->execute([$target['email'], $token, $expiresAt]);

        $db->prepare('UPDATE users SET force_password_change = 1 WHERE id = ?')->execute([$id]);

        try {
            $db->prepare(
                "INSERT INTO notifications (user_id, type, message) VALUES (?, 'password_reset_by_admin', ?)"
            )->execute([$id, 'An administrator has reset your password. Please set a new password.']);
        } catch (\PDOException $e) { /* notifications table may not exist yet */ }

        $emailSent = true;
        try {
            (new EmailService())->sendPasswordChangedByAdminEmail($target['email'], $target['username'], $resetUrl);
        } catch (\Throwable $e) {
            error_log('Admin password reset email failed: ' . $e->getMessage());
            $emailSent = false;
        }

        $response = ['message' => 'Password reset link sent to ' . $target['email'], 'emailSent' => $emailSent];
        if (!$emailSent) {
            $response['resetUrl'] = $resetUrl;
        }
        jsonResponse($response);
    }

    // GET /api/users/org-members
    public function getOrgMembers(): void
    {
        $user = AuthMiddleware::authenticate();

        if (!$user['organization_id']) {
            jsonResponse(['members' => []]);
            return;
        }

        $db   = Database::getConnection();
        $stmt = $db->prepare(
            'SELECT u.email,
                    (EXISTS(SELECT 1 FROM user_roles r WHERE r.user_id = u.id AND r.role = ?)) AS is_admin
             FROM users u
             WHERE u.organization_id = ? AND u.verified = 1
             ORDER BY u.username'
        );
        $stmt->execute(['ROLE_ADMIN', $user['organization_id']]);

        jsonResponse([
            'members' => array_map(
                fn($r) => ['email' => $r['email'], 'isAdmin' => (bool) $r['is_admin']],
                $stmt->fetchAll()
            )
        ]);
    }

    // GET /api/users/org-emails
    public function getOrgMemberEmails(): void
    {
        $user = AuthMiddleware::authenticate();

        if (!$user['organization_id']) {
            jsonResponse(['emails' => []]);
            return;
        }

        $db   = Database::getConnection();
        $stmt = $db->prepare(
            'SELECT email FROM users WHERE organization_id = ? AND verified = 1 ORDER BY username'
        );
        $stmt->execute([$user['organization_id']]);
        $rows = $stmt->fetchAll();

        jsonResponse(['emails' => array_column($rows, 'email')]);
    }

    // GET /api/organizations/{id}/drive-folder
    public function getOrgDriveFolder(int $orgId): void
    {
        $user = AuthMiddleware::authenticate();
        if ((int) $user['organization_id'] !== $orgId) { jsonError('Forbidden', 403); }

        $db   = Database::getConnection();
        $stmt = $db->prepare(
            'SELECT drive_folder_id, drive_folder_url, apps_script_url FROM organizations WHERE id = ?'
        );
        $stmt->execute([$orgId]);
        $org = $stmt->fetch();

        jsonResponse([
            'folderId'      => $org['drive_folder_id']  ?? null,
            'folderUrl'     => $org['drive_folder_url']  ?? null,
            'appsScriptUrl' => $org['apps_script_url']   ?? null,
        ]);
    }

    // PUT /api/organizations/{id}/drive-folder — owner only
    public function saveOrgDriveFolder(int $orgId): void
    {
        $user = AuthMiddleware::requireOwner();
        if ((int) $user['organization_id'] !== $orgId) { jsonError('Forbidden', 403); }

        $body      = getBody();
        $folderId  = trim($body['folderId']  ?? '');
        $folderUrl = trim($body['folderUrl'] ?? '');

        $db = Database::getConnection();
        $db->prepare('UPDATE organizations SET drive_folder_id = ?, drive_folder_url = ? WHERE id = ?')
           ->execute([$folderId ?: null, $folderUrl ?: null, $orgId]);

        jsonResponse(['ok' => true]);
    }

    public function resendInvite(int $id): void
    {
        $admin = AuthMiddleware::requireAdmin();
        $db    = Database::getConnection();

        $stmt = $db->prepare('SELECT id, email, username, organization_id FROM users WHERE id = ?');
        $stmt->execute([$id]);
        $target = $stmt->fetch();
        if (!$target) { jsonError('User not found', 404); }

        if ((int) $target['organization_id'] !== (int) $admin['organization_id']) {
            jsonError('Forbidden', 403);
        }

        if (empty($target['email'])) {
            jsonError('This user has no email address', 400);
        }

        $db->prepare('DELETE FROM password_reset_tokens WHERE email = ?')->execute([$target['email']]);
        $token     = bin2hex(random_bytes(32));
        $expiresAt = date('Y-m-d H:i:s', time() + 48 * 3600);
        $appUrl    = rtrim($_ENV['APP_URL'] ?? '', '/');
        $setupUrl  = "{$appUrl}/reset-password?token={$token}";

        $db->prepare(
            'INSERT INTO password_reset_tokens (email, token, expires_at) VALUES (?, ?, ?)'
        )->execute([$target['email'], $token, $expiresAt]);

        $emailSent = true;
        try {
            (new EmailService())->sendResendInvite($target['email'], $target['username'], $setupUrl);
        } catch (\Throwable $e) {
            error_log('Resend invite email failed: ' . $e->getMessage());
            $emailSent = false;
        }

        $response = ['message' => 'Invite resent successfully', 'emailSent' => $emailSent];
        if (!$emailSent) {
            $response['setupUrl'] = $setupUrl;
        }
        jsonResponse($response);
    }

    public function getPendingCount(): void
    {
        $admin = AuthMiddleware::requireAdmin();
        $db    = Database::getConnection();

        $stmt = $db->prepare('SELECT COUNT(*) FROM users WHERE verified = 0 AND organization_id = ?');
        $stmt->execute([$admin['organization_id']]);
        jsonResponse(['count' => (int) $stmt->fetchColumn()]);
    }

    public function bulkUserAction(): void
    {
        $admin  = AuthMiddleware::requireAdmin();
        $body   = getBody();
        $action = $body['action'] ?? '';
        $ids    = array_map('intval', $body['ids'] ?? []);

        if (empty($ids)) { jsonError('No user IDs provided', 400); }
        if ($action !== 'verify') { jsonError('Unsupported action', 400); }

        $db           = Database::getConnection();
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $stmt = $db->prepare("UPDATE users SET verified = 1 WHERE id IN ({$placeholders}) AND organization_id = ?");
        $stmt->execute(array_merge($ids, [(int) $admin['organization_id']]));

        jsonResponse(['affected' => $stmt->rowCount()]);
    }

    public function getOrgStats(int $orgId): void
    {
        $user = AuthMiddleware::requireAdmin();
        if ((int) $user['organization_id'] !== $orgId) {
            jsonError('Forbidden', 403);
        }

        $db = Database::getConnection();

        $s = fn(string $q, array $p) => (function () use ($db, $q, $p) {
            $st = $db->prepare($q);
            $st->execute($p);
            return (int) $st->fetchColumn();
        })();

        $userCount  = $s('SELECT COUNT(*) FROM users WHERE organization_id = ?', [$orgId]);
        $adminCount = $s('SELECT COUNT(DISTINCT u.id) FROM users u JOIN user_roles r ON r.user_id = u.id WHERE u.organization_id = ? AND r.role IN ("ROLE_ADMIN","ROLE_OWNER")', [$orgId]);
        $catCount   = $s('SELECT COUNT(*) FROM categories WHERE organization_id = ?', [$orgId]);
        $linkCount  = $s('SELECT COUNT(*) FROM links l JOIN categories c ON c.id = l.category_id WHERE c.organization_id = ?', [$orgId]);

        $orgRow = $db->prepare('SELECT drive_folder_url FROM organizations WHERE id = ?');
        $orgRow->execute([$orgId]);
        $org = $orgRow->fetch();

        $driveStmt = $db->prepare('SELECT COUNT(*) FROM users WHERE organization_id = ? AND google_refresh_token IS NOT NULL');
        $driveStmt->execute([$orgId]);
        $driveConnected = (int) $driveStmt->fetchColumn() > 0;

        jsonResponse([
            'userCount'      => $userCount,
            'adminCount'     => $adminCount,
            'categoryCount'  => $catCount,
            'linkCount'      => $linkCount,
            'driveConnected' => $driveConnected,
            'orgFolderUrl'   => $org['drive_folder_url'] ?? null,
        ]);
    }

    public function transferAdmin(int $targetUserId): void
    {
        $admin = AuthMiddleware::requireAdmin();
        $db    = Database::getConnection();

        $stmt = $db->prepare('SELECT id, username, organization_id, verified FROM users WHERE id = ?');
        $stmt->execute([$targetUserId]);
        $target = $stmt->fetch();

        if (!$target) { jsonError('User not found', 404); }
        if ((int) $target['organization_id'] !== (int) $admin['organization_id']) {
            jsonError('Target user is not in your organisation', 403);
        }
        if (!(bool) $target['verified']) { jsonError('Target user is not verified', 400); }
        if ($targetUserId === (int) $admin['id']) { jsonError('Cannot transfer admin to yourself', 400); }

        $db->prepare('INSERT IGNORE INTO user_roles (user_id, role) VALUES (?, "ROLE_ADMIN")')->execute([$targetUserId]);
        $db->prepare('DELETE FROM user_roles WHERE user_id = ? AND role = "ROLE_ADMIN"')->execute([(int) $admin['id']]);

        ActivityLogHelper::log($db, (int) $admin['id'], $admin['username'], $admin['organization_id'] ?? null,
            'admin_transferred', 'user', $targetUserId);

        jsonResponse(['message' => 'Admin role transferred successfully']);
    }

    public function getDuplicateLinks(): void
    {
        $admin = AuthMiddleware::requireAdmin();
        $db    = Database::getConnection();

        $stmt = $db->prepare(
            'SELECT l.url, COUNT(*) AS cnt,
                    GROUP_CONCAT(l.id ORDER BY l.id SEPARATOR ",") AS ids,
                    GROUP_CONCAT(l.title ORDER BY l.id SEPARATOR "||") AS titles,
                    GROUP_CONCAT(l.category_id ORDER BY l.id SEPARATOR ",") AS cat_ids,
                    GROUP_CONCAT(c.title ORDER BY l.id SEPARATOR "||") AS cat_titles
             FROM links l
             JOIN categories c ON c.id = l.category_id
             WHERE c.organization_id = ?
             GROUP BY l.url
             HAVING COUNT(*) > 1
             ORDER BY cnt DESC'
        );
        $stmt->execute([$admin['organization_id']]);
        $rows = $stmt->fetchAll();

        $result = [];
        foreach ($rows as $row) {
            $ids       = explode(',', $row['ids']);
            $titles    = explode('||', $row['titles']);
            $catIds    = explode(',', $row['cat_ids']);
            $catTitles = explode('||', $row['cat_titles']);
            $links     = [];
            for ($i = 0; $i < count($ids); $i++) {
                $links[] = [
                    'id'            => (int) $ids[$i],
                    'title'         => $titles[$i] ?? '',
                    'categoryId'    => (int) $catIds[$i],
                    'categoryTitle' => $catTitles[$i] ?? '',
                ];
            }
            $result[] = ['url' => $row['url'], 'count' => (int) $row['cnt'], 'links' => $links];
        }

        jsonResponse($result);
    }

    // GET /api/owner/google-oauth
    public function getGoogleOAuth(): void
    {
        AuthMiddleware::requireOwner();
        jsonResponse([
            'clientId'   => $_ENV['GOOGLE_CLIENT_ID'] ?? '',
            'configured' => !empty($_ENV['OAUTH_PROXY_URL']) && !empty($_ENV['GOOGLE_CLIENT_ID']),
        ]);
    }

    // PUT /api/owner/google-oauth
    public function saveGoogleOAuth(): void
    {
        AuthMiddleware::requireOwner();
        $body = getBody();
        $id   = trim($body['clientId'] ?? '');

        if ($id === '') {
            jsonError('Client ID is required.', 422);
        }

        $envPath = dirname(__DIR__, 2) . '/.env';
        if (!file_exists($envPath)) {
            jsonError('.env file not found.', 500);
        }

        $lines   = file($envPath, FILE_IGNORE_NEW_LINES);
        $updated = false;
        foreach ($lines as &$line) {
            if (str_starts_with(trim($line), 'GOOGLE_CLIENT_ID=')) {
                $line    = "GOOGLE_CLIENT_ID={$id}";
                $updated = true;
            }
        }
        unset($line);
        if (!$updated) $lines[] = "GOOGLE_CLIENT_ID={$id}";

        file_put_contents($envPath, implode("\n", $lines) . "\n");

        $_ENV['GOOGLE_CLIENT_ID'] = $id;
        putenv("GOOGLE_CLIENT_ID={$id}");

        jsonResponse(['ok' => true]);
    }

    // DELETE /api/owner/google-oauth
    public function removeGoogleOAuth(): void
    {
        AuthMiddleware::requireOwner();

        $envPath = dirname(__DIR__, 2) . '/.env';
        if (!file_exists($envPath)) {
            jsonError('.env file not found.', 500);
        }

        $lines = file($envPath, FILE_IGNORE_NEW_LINES);
        $lines = array_values(array_filter($lines, fn($l) =>
            !str_starts_with(trim($l), 'GOOGLE_CLIENT_ID=')
        ));

        file_put_contents($envPath, implode("\n", $lines) . "\n");

        unset($_ENV['GOOGLE_CLIENT_ID']);
        putenv('GOOGLE_CLIENT_ID');

        jsonResponse(['ok' => true]);
    }

    private function formatUser(array $u): array
    {
        $org = null;
        if ($u['organization_id']) {
            $org = [
                'id'          => (int) $u['organization_id'],
                'name'        => $u['org_name'],
                'logoUrl'     => $u['logo_url'],
                'description' => $u['description'],
                'details'     => $u['details'],
                'isVerified'  => (bool) ($u['org_is_verified'] ?? false),
            ];
        }

        return [
            'id'             => (int) $u['id'],
            'username'       => $u['username'],
            'email'          => $u['email'],
            'verified'       => (bool) $u['verified'],
            'hasInviteToken' => (bool) ($u['has_invite_token'] ?? false),
            'roles'          => $u['roles_str'] ? array_values(array_unique(explode(',', $u['roles_str']))) : ['ROLE_USER'],
            'organization'   => $org,
        ];
    }
}
