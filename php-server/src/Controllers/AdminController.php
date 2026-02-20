<?php

namespace App\Controllers;

use App\Database;
use App\Middleware\AuthMiddleware;

class AdminController
{
    public function getUsers(): void
    {
        AuthMiddleware::requireAdmin();

        $db   = Database::getConnection();
        $stmt = $db->query(
            'SELECT u.id, u.username, u.email, u.verified, u.organization_id,
                    o.name AS org_name, o.logo_url, o.description, o.details,
                    GROUP_CONCAT(r.role) AS roles_str
             FROM users u
             LEFT JOIN organizations o ON u.organization_id = o.id
             LEFT JOIN user_roles r ON u.id = r.user_id
             GROUP BY u.id, u.username, u.email, u.verified,
                      u.organization_id, o.name, o.logo_url, o.description, o.details
             ORDER BY u.id'
        );
        $users = $stmt->fetchAll();

        jsonResponse(array_map([$this, 'formatUser'], $users));
    }

    public function createUser(): void
    {
        $admin = AuthMiddleware::requireAdmin();

        $body     = getBody();
        $username = trim($body['username'] ?? '');
        $email    = trim($body['email']    ?? '');
        $password = $body['password']      ?? '';
        $roles    = $body['roles']         ?? ['ROLE_USER'];

        if (!$username || !$email || !$password) {
            jsonError('Username, email, and password are required', 400);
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

        $hashed = password_hash($password, PASSWORD_BCRYPT);
        $orgId  = $admin['organization_id'] ?? null;

        $stmt = $db->prepare(
            'INSERT INTO users (username, email, password, verified, organization_id) VALUES (?, ?, ?, 1, ?)'
        );
        $stmt->execute([$username, $email, $hashed, $orgId]);
        $userId = (int) $db->lastInsertId();

        foreach ($roles as $role) {
            $stmt = $db->prepare('INSERT INTO user_roles (user_id, role) VALUES (?, ?)');
            $stmt->execute([$userId, $role]);
        }

        jsonResponse(['message' => 'User created successfully!'], 201);
    }

    public function verifyUser(int $id): void
    {
        AuthMiddleware::requireAdmin();

        $db   = Database::getConnection();
        $stmt = $db->prepare('UPDATE users SET verified = 1 WHERE id = ?');
        $stmt->execute([$id]);

        if ($stmt->rowCount() === 0) {
            jsonError('User not found', 404);
        }

        jsonResponse(['message' => 'User verified successfully!']);
    }

    public function updateRole(int $id): void
    {
        AuthMiddleware::requireAdmin();

        $body  = getBody();
        $roles = $body['roles'] ?? [];

        if (empty($roles)) {
            jsonError('At least one role is required', 400);
        }

        $db   = Database::getConnection();
        $stmt = $db->prepare('SELECT id FROM users WHERE id = ?');
        $stmt->execute([$id]);
        if (!$stmt->fetch()) {
            jsonError('User not found', 404);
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
        AuthMiddleware::requireAdmin();

        $db   = Database::getConnection();
        $stmt = $db->prepare('DELETE FROM users WHERE id = ?');
        $stmt->execute([$id]);

        if ($stmt->rowCount() === 0) {
            jsonError('User not found', 404);
        }

        jsonResponse(['message' => 'User deleted successfully!']);
    }

    public function resetUserPassword(int $id): void
    {
        AuthMiddleware::requireAdmin();

        $body        = getBody();
        $newPassword = $body['newPassword'] ?? '';

        if (strlen($newPassword) < 6 || strlen($newPassword) > 40) {
            jsonError('Password must be between 6 and 40 characters', 400);
        }

        $db   = Database::getConnection();
        $stmt = $db->prepare('SELECT id FROM users WHERE id = ?');
        $stmt->execute([$id]);
        if (!$stmt->fetch()) {
            jsonError('User not found', 404);
        }

        $hashed = password_hash($newPassword, PASSWORD_BCRYPT);
        $stmt   = $db->prepare('UPDATE users SET password = ? WHERE id = ?');
        $stmt->execute([$hashed, $id]);

        jsonResponse(['message' => 'Password updated successfully.']);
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
            ];
        }

        return [
            'id'           => (int) $u['id'],
            'username'     => $u['username'],
            'email'        => $u['email'],
            'verified'     => (bool) $u['verified'],
            'roles'        => $u['roles_str'] ? explode(',', $u['roles_str']) : ['ROLE_USER'],
            'organization' => $org,
        ];
    }
}
