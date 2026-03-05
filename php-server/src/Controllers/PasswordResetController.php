<?php
// Copyright (c) 2026 WP-FOSS (hello@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.

namespace App\Controllers;

use App\Database;
use App\Services\EmailService;

class PasswordResetController
{
    private function cleanup(\PDO $db): void
    {
        // Handles both: classic tokens (no expires_at, expire after 10 min) and
        // long-lived tokens (invite/admin-reset with explicit expires_at)
        $db->exec(
            "DELETE FROM password_reset_tokens
             WHERE (expires_at IS NULL     AND created_at < NOW() - INTERVAL 10 MINUTE)
                OR (expires_at IS NOT NULL AND expires_at  < NOW())"
        );
    }

    public function forgotPassword(): void
    {
        $body  = getBody();
        $email = trim($body['email'] ?? '');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            jsonError('Invalid email address', 400);
        }

        $db = Database::getConnection();

        // Cleanup expired tokens
        $this->cleanup($db);

        // Remove any existing token for this email (one token per email)
        $stmt = $db->prepare('DELETE FROM password_reset_tokens WHERE email = ?');
        $stmt->execute([$email]);

        // Check if user exists (but don't reveal this to the caller)
        $stmt = $db->prepare('SELECT id FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user) {
            // Generate a cryptographically secure 64-char hex token
            $token    = bin2hex(random_bytes(32));
            $appUrl   = rtrim($_ENV['APP_URL'] ?? 'https://fundibora.ke', '/');
            $resetUrl = "{$appUrl}/reset-password?token={$token}";

            $stmt = $db->prepare(
                'INSERT INTO password_reset_tokens (email, token) VALUES (?, ?)'
            );
            $stmt->execute([$email, $token]);

            try {
                $emailService = new EmailService();
                $emailService->sendPasswordReset($email, $resetUrl);
            } catch (\Throwable $e) {
                error_log('Password reset email failed: ' . $e->getMessage());
                // Expose SMTP errors during local development so they are visible in the browser
                if (($_ENV['APP_ENV'] ?? 'production') === 'local') {
                    jsonError('Email sending failed: ' . $e->getMessage(), 500);
                }
            }
        }

        // Always return a generic response — never reveal whether the email exists
        jsonResponse(['message' => 'If that email is registered, a reset link has been sent.']);
    }

    public function resetPassword(): void
    {
        $body        = getBody();
        $token       = trim($body['token']       ?? '');
        $newPassword = $body['newPassword']       ?? '';

        if (!$token) {
            jsonError('Reset token is required', 400);
        }
        if (strlen($newPassword) < 6 || strlen($newPassword) > 40) {
            jsonError('Password must be between 6 and 40 characters', 400);
        }

        $db = Database::getConnection();

        // Cleanup expired tokens first
        $this->cleanup($db);

        // Find a valid (non-expired) token — works for both classic 10-min tokens
        // and long-lived invite/admin-reset tokens that carry an explicit expires_at
        $stmt = $db->prepare(
            'SELECT * FROM password_reset_tokens
             WHERE token = ?
               AND ((expires_at IS NULL     AND created_at > NOW() - INTERVAL 10 MINUTE)
                 OR (expires_at IS NOT NULL AND expires_at  > NOW()))'
        );
        $stmt->execute([$token]);
        $row = $stmt->fetch();

        if (!$row) {
            jsonError('Invalid or expired reset link', 400);
        }

        // Find the user
        $stmt = $db->prepare('SELECT id FROM users WHERE email = ?');
        $stmt->execute([$row['email']]);
        $user = $stmt->fetch();

        if (!$user) {
            jsonError('User not found', 404);
        }

        // Update the password and clear force_password_change
        $hashed = password_hash($newPassword, PASSWORD_BCRYPT);
        $stmt   = $db->prepare('UPDATE users SET password = ?, force_password_change = 0 WHERE id = ?');
        $stmt->execute([$hashed, $user['id']]);

        // Delete the token immediately (single-use)
        $stmt = $db->prepare('DELETE FROM password_reset_tokens WHERE token = ?');
        $stmt->execute([$token]);

        jsonResponse(['message' => 'Password reset successfully.']);
    }
}
