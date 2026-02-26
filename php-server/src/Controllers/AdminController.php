<?php

namespace App\Controllers;

use App\Database;
use App\Middleware\AuthMiddleware;
use App\Services\EmailService;

class AdminController
{
    /**
     * List users: super admin sees all; org admin sees only users in their organization.
     */
    public function getUsers(): void
    {
        $user = AuthMiddleware::requireAdmin();
        $db   = Database::getConnection();

        $sql = 'SELECT u.id, u.username, u.email, u.verified, u.organization_id,
                    o.name AS org_name, o.logo_url, o.description, o.details, o.is_verified AS org_is_verified,
                    GROUP_CONCAT(r.role) AS roles_str
             FROM users u
             LEFT JOIN organizations o ON u.organization_id = o.id
             LEFT JOIN user_roles r ON u.id = r.user_id
             WHERE 1=1';
        $params = [];

        if (!in_array('ROLE_SUPER_ADMIN', $user['roles'])) {
            $sql .= ' AND u.organization_id = ?';
            $params[] = $user['organization_id'];
        }

        $sql .= ' GROUP BY u.id, u.username, u.email, u.verified,
                      u.organization_id, o.name, o.logo_url, o.description, o.details, o.is_verified
             ORDER BY o.name, u.username';

        $stmt = $params ? $db->prepare($sql) : $db->query($sql);
        if ($params) {
            $stmt->execute($params);
        }
        $users = $stmt->fetchAll();

        jsonResponse(array_map([$this, 'formatUser'], $users));
    }

    /**
     * Super admin only: list all organizations with their users (for dashboard).
     */
    public function getOrganizationsWithUsers(): void
    {
        AuthMiddleware::requireSuperAdmin();
        $db = Database::getConnection();

        $stmt = $db->query(
            'SELECT id, name, logo_url, description, is_verified, created_at FROM organizations ORDER BY name'
        );
        $orgs = $stmt->fetchAll();

        $usersStmt = $db->prepare(
            'SELECT u.id, u.username, u.email, u.verified, u.organization_id,
                    GROUP_CONCAT(r.role) AS roles_str
             FROM users u
             LEFT JOIN user_roles r ON u.id = r.user_id
             WHERE u.organization_id = ?
             GROUP BY u.id, u.username, u.email, u.verified, u.organization_id
             ORDER BY u.username'
        );

        $result = [];
        foreach ($orgs as $org) {
            $usersStmt->execute([$org['id']]);
            $users = $usersStmt->fetchAll();
            $result[] = [
                'id'          => (int) $org['id'],
                'name'        => $org['name'],
                'logoUrl'     => $org['logo_url'],
                'description' => $org['description'],
                'isVerified'  => (bool) ($org['is_verified'] ?? false),
                'createdAt'   => $org['created_at'],
                'users'       => array_map(function ($u) {
                    return [
                        'id'       => (int) $u['id'],
                        'username' => $u['username'],
                        'email'    => $u['email'],
                        'verified' => (bool) $u['verified'],
                        'roles'    => $u['roles_str'] ? explode(',', $u['roles_str']) : ['ROLE_USER'],
                    ];
                }, $users),
            ];
        }

        jsonResponse($result);
    }

    public function getPendingOrganizations(): void
    {
        AuthMiddleware::requireSuperAdmin();

        $db = Database::getConnection();
        $stmt = $db->query('SELECT * FROM organizations WHERE is_verified = 0 ORDER BY id DESC');
        jsonResponse($stmt->fetchAll());
    }

    public function verifyOrganization(int $id): void
    {
        AuthMiddleware::requireSuperAdmin();

        $db = Database::getConnection();
        $stmt = $db->prepare('UPDATE organizations SET is_verified = 1 WHERE id = ?');
        $stmt->execute([$id]);

        if ($stmt->rowCount() === 0) {
            jsonError('Organization not found or already verified', 404);
        }

        jsonResponse(['message' => 'Organization verified successfully!']);
    }

    public function promoteToSuperAdmin(int $id): void
    {
        AuthMiddleware::requireSuperAdmin();

        $db = Database::getConnection();
        $stmt = $db->prepare('INSERT INTO user_roles (user_id, role) VALUES (?, "ROLE_SUPER_ADMIN") ON DUPLICATE KEY UPDATE role = "ROLE_SUPER_ADMIN"');
        $stmt->execute([$id]);

        jsonResponse(['message' => 'User promoted to Super Admin successfully!']);
    }

    public function createUser(): void
    {
        $admin = AuthMiddleware::requireAdmin();

        $body     = getBody();
        $username = trim($body['username'] ?? '');
        $email    = trim($body['email']    ?? '');
        $roles    = $body['roles']         ?? ['ROLE_USER'];

        // Reject unknown role strings
        $allowedRoles = ['ROLE_USER', 'ROLE_ADMIN', 'ROLE_SUPER_ADMIN'];
        foreach ($roles as $role) {
            if (!in_array($role, $allowedRoles, true)) {
                jsonError("Unknown role: {$role}", 400);
            }
        }
        // Only super admins may grant ROLE_SUPER_ADMIN
        if (in_array('ROLE_SUPER_ADMIN', $roles, true) && !in_array('ROLE_SUPER_ADMIN', $admin['roles'], true)) {
            jsonError('Only super admins may grant the super admin role', 403);
        }

        if (!$username || !$email) {
            jsonError('Username and email are required', 400);
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            jsonError('Invalid email address', 400);
        }

        $db = Database::getConnection();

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

        // Random placeholder — user will set their own password via the invite link
        $placeholderHash = password_hash(bin2hex(random_bytes(24)), PASSWORD_BCRYPT);
        $orgId = $admin['organization_id'] ?? null;
        if (in_array('ROLE_SUPER_ADMIN', $admin['roles']) && isset($body['organizationId'])) {
            $orgId = $body['organizationId'] ? (int) $body['organizationId'] : null;
        }

        $stmt = $db->prepare(
            'INSERT INTO users (username, email, password, verified, organization_id) VALUES (?, ?, ?, 1, ?)'
        );
        $stmt->execute([$username, $email, $placeholderHash, $orgId]);
        $userId = (int) $db->lastInsertId();

        foreach ($roles as $role) {
            $stmt = $db->prepare('INSERT INTO user_roles (user_id, role) VALUES (?, ?)');
            $stmt->execute([$userId, $role]);
        }

        // Generate a 48-hour invite token reusing the password_reset_tokens table
        $db->prepare('DELETE FROM password_reset_tokens WHERE email = ?')->execute([$email]);
        $token     = bin2hex(random_bytes(32));
        $expiresAt = date('Y-m-d H:i:s', time() + 48 * 3600);
        $appUrl    = rtrim($_ENV['APP_URL'] ?? 'https://fundibora.ke', '/');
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
        }

        $response = ['message' => 'User created successfully!', 'emailSent' => $emailSent];
        if (!$emailSent) {
            $response['setupUrl'] = $setupUrl; // let admin share the link manually
        }
        jsonResponse($response, 201);
    }

    /**
     * Verify user. Super admin: also verifies the user's organization if set.
     * Org admin: may only verify users in their organization.
     */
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

        if (!in_array('ROLE_SUPER_ADMIN', $admin['roles'])) {
            if ((int) $target['organization_id'] !== (int) $admin['organization_id']) {
                jsonError('You can only verify users in your organization', 403);
            }
        }

        $db->prepare('UPDATE users SET verified = 1 WHERE id = ?')->execute([$id]);

        if (in_array('ROLE_SUPER_ADMIN', $admin['roles']) && $target['organization_id']) {
            $db->prepare('UPDATE organizations SET is_verified = 1 WHERE id = ?')
               ->execute([$target['organization_id']]);
        }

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

        // Reject unknown role strings
        $allowedRoles = ['ROLE_USER', 'ROLE_ADMIN', 'ROLE_SUPER_ADMIN'];
        foreach ($roles as $role) {
            if (!in_array($role, $allowedRoles, true)) {
                jsonError("Unknown role: {$role}", 400);
            }
        }
        // Only super admins may grant ROLE_SUPER_ADMIN
        if (in_array('ROLE_SUPER_ADMIN', $roles, true) && !in_array('ROLE_SUPER_ADMIN', $admin['roles'], true)) {
            jsonError('Only super admins may grant the super admin role', 403);
        }

        $db   = Database::getConnection();
        $stmt = $db->prepare('SELECT id, organization_id FROM users WHERE id = ?');
        $stmt->execute([$id]);
        $target = $stmt->fetch();
        if (!$target) {
            jsonError('User not found', 404);
        }

        if (!in_array('ROLE_SUPER_ADMIN', $admin['roles'])) {
            if ((int) $target['organization_id'] !== (int) $admin['organization_id']) {
                jsonError('You can only update roles for users in your organization', 403);
            }
        }

        $stmt = $db->prepare('DELETE FROM user_roles WHERE user_id = ?');
        $stmt->execute([$id]);
        foreach ($roles as $role) {
            $stmt = $db->prepare('INSERT INTO user_roles (user_id, role) VALUES (?, ?)');
            $stmt->execute([$id, $role]);
        }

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

        if (!in_array('ROLE_SUPER_ADMIN', $admin['roles'])) {
            if ((int) $target['organization_id'] !== (int) $admin['organization_id']) {
                jsonError('You can only delete users in your organization', 403);
            }
        }

        $stmt = $db->prepare('DELETE FROM users WHERE id = ?');
        $stmt->execute([$id]);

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

        if (!in_array('ROLE_SUPER_ADMIN', $admin['roles'])) {
            if ((int) $target['organization_id'] !== (int) $admin['organization_id']) {
                jsonError('You can only reset password for users in your organization', 403);
            }
        }

        if (empty($target['email'])) {
            jsonError('This user has no email address — cannot send a reset link', 400);
        }

        // Generate a 24-hour reset token
        $db->prepare('DELETE FROM password_reset_tokens WHERE email = ?')->execute([$target['email']]);
        $token     = bin2hex(random_bytes(32));
        $expiresAt = date('Y-m-d H:i:s', time() + 24 * 3600);
        $appUrl    = rtrim($_ENV['APP_URL'] ?? 'https://fundibora.ke', '/');
        $resetUrl  = "{$appUrl}/reset-password?token={$token}";

        $db->prepare(
            'INSERT INTO password_reset_tokens (email, token, expires_at) VALUES (?, ?, ?)'
        )->execute([$target['email'], $token, $expiresAt]);

        $emailSent = true;
        try {
            (new EmailService())->sendAdminPasswordReset($target['email'], $target['username'], $resetUrl);
        } catch (\Throwable $e) {
            error_log('Admin password reset email failed: ' . $e->getMessage());
            $emailSent = false;
        }

        $response = ['message' => 'Password reset link sent to ' . $target['email'], 'emailSent' => $emailSent];
        if (!$emailSent) {
            $response['resetUrl'] = $resetUrl; // let admin share the link manually
        }
        jsonResponse($response);
    }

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
            'id'           => (int) $u['id'],
            'username'     => $u['username'],
            'email'        => $u['email'],
            'verified'     => (bool) $u['verified'],
            'roles'        => $u['roles_str'] ? array_values(array_unique(explode(',', $u['roles_str']))) : ['ROLE_USER'],
            'organization' => $org,
        ];
    }
}
