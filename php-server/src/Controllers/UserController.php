<?php
// Copyright (c) 2026 WP-FOSS (bryan@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.

namespace App\Controllers;

use App\Database;
use App\Middleware\AuthMiddleware;

class UserController
{
    // GET /api/users/me — return current user profile
    public function profile(): void
    {
        $user = AuthMiddleware::authenticate();
        $db   = Database::getConnection();

        $org = null;
        if ($user['organization_id']) {
            $orgStmt = $db->prepare('SELECT id, name, is_verified FROM organizations WHERE id = ?');
            $orgStmt->execute([$user['organization_id']]);
            $org = $orgStmt->fetch();
        }

        jsonResponse([
            'id'                  => (int) $user['id'],
            'username'            => $user['username'],
            'email'               => $user['email'],
            'roles'               => $user['roles'],
            'organizationId'      => $org ? (int) $org['id'] : null,
            'organizationName'    => $org ? $org['name'] : null,
            'orgVerified'         => $org ? (bool) ($org['is_verified'] ?? false) : false,
            'createdAt'           => $user['created_at'] ?? null,
            'driveConnectedEmail' => $user['drive_connected_email'] ?? null,
        ]);
    }

    // PUT /api/users/me/password — change own password
    public function changePassword(): void
    {
        $user = AuthMiddleware::authenticate();
        $body = getBody();

        $currentPassword = $body['currentPassword'] ?? '';
        $newPassword     = $body['newPassword']     ?? '';

        if (!$currentPassword || !$newPassword) {
            jsonError('Current and new password are required', 400);
        }

        if (strlen($newPassword) < 6 || strlen($newPassword) > 40) {
            jsonError('New password must be between 6 and 40 characters', 400);
        }

        if (!password_verify($currentPassword, $user['password'])) {
            jsonError('Current password is incorrect', 401);
        }

        $db = Database::getConnection();
        $db->prepare('UPDATE users SET password = ? WHERE id = ?')
           ->execute([password_hash($newPassword, PASSWORD_BCRYPT), $user['id']]);

        jsonResponse(['message' => 'Password updated successfully']);
    }

    // PUT /api/users/me/email — change own email
    public function changeEmail(): void
    {
        $user  = AuthMiddleware::authenticate();
        $body  = getBody();
        $email = strtolower(trim($body['email'] ?? ''));

        if (!$email) {
            jsonError('Email is required', 400);
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            jsonError('Invalid email address', 400);
        }

        $db = Database::getConnection();

        // Check uniqueness — exclude self
        $stmt = $db->prepare('SELECT id FROM users WHERE email = ? AND id != ?');
        $stmt->execute([$email, $user['id']]);
        if ($stmt->fetch()) {
            jsonError('Email is already in use', 409);
        }

        $db->prepare('UPDATE users SET email = ? WHERE id = ?')
           ->execute([$email, $user['id']]);

        jsonResponse(['message' => 'Email updated successfully', 'email' => $email]);
    }
}
