<?php

namespace App\Middleware;

use App\Database;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Firebase\JWT\ExpiredException;

class AuthMiddleware
{
    /**
     * Validates JWT, checks blacklist, and returns the authenticated user row.
     */
    public static function authenticate(): array
    {
        $token = self::extractToken();
        if (!$token) {
            jsonError('No authentication token provided', 401);
        }

        try {
            $secret  = $_ENV['JWT_SECRET'] ?? '';
            $decoded = JWT::decode($token, new Key($secret, 'HS256'));
        } catch (ExpiredException $e) {
            jsonError('Token has expired', 401);
        } catch (\Exception $e) {
            jsonError('Invalid authentication token', 401);
        }

        $db = Database::getConnection();

        // Check blacklist by token hash
        $stmt = $db->prepare('SELECT id FROM jwt_blacklist WHERE token_hash = ?');
        $stmt->execute([hash('sha256', $token)]);
        if ($stmt->fetch()) {
            jsonError('Token has been revoked', 401);
        }

        // Load the full user with roles
        $stmt = $db->prepare(
            'SELECT u.*, GROUP_CONCAT(r.role) AS roles_str
             FROM users u
             LEFT JOIN user_roles r ON u.id = r.user_id
             WHERE u.username = ?
             GROUP BY u.id'
        );
        $stmt->execute([$decoded->sub]);
        $user = $stmt->fetch();

        if (!$user) {
            jsonError('User not found', 401);
        }

        $user['roles']  = $user['roles_str'] ? explode(',', $user['roles_str']) : ['ROLE_USER'];
        $user['_token'] = $token;

        return $user;
    }

    /**
     * Enforces ROLE_ADMIN.
     */
    public static function requireAdmin(): array
    {
        $user = self::authenticate();
        if (!in_array('ROLE_ADMIN', $user['roles']) && !in_array('ROLE_SUPER_ADMIN', $user['roles'])) {
            jsonError('Access denied: admin role required', 403);
        }
        return $user;
    }

    /**
     * Enforces ROLE_SUPER_ADMIN.
     */
    public static function requireSuperAdmin(): array
    {
        $user = self::authenticate();
        if (!in_array('ROLE_SUPER_ADMIN', $user['roles'])) {
            jsonError('Access denied: super admin role required', 403);
        }
        return $user;
    }

    private static function extractToken(): ?string
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if (preg_match('/^Bearer\s+(.+)$/i', $header, $m)) {
            return $m[1];
        }
        return null;
    }
}
