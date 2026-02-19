<?php

namespace App\Controllers;

use App\Database;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

class AuthController
{
    public function signin(): void
    {
        $body       = getBody();
        $identifier = trim($body['username'] ?? '');   // accepts username OR email
        $password   = $body['password'] ?? '';

        if (!$identifier || !$password) {
            jsonError('Username/email and password are required', 400);
        }

        $db   = Database::getConnection();
        $stmt = $db->prepare(
            'SELECT u.*, GROUP_CONCAT(r.role) AS roles_str
             FROM users u
             LEFT JOIN user_roles r ON u.id = r.user_id
             WHERE u.username = ? OR u.email = ?
             GROUP BY u.id'
        );
        $stmt->execute([$identifier, $identifier]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password'])) {
            jsonError('Bad credentials', 401);
        }

        if (!(bool) $user['verified']) {
            jsonError(
                'Your account is pending admin verification. Please contact an administrator.',
                403
            );
        }

        $roles = $user['roles_str'] ? explode(',', $user['roles_str']) : ['ROLE_USER'];

        // Load organisation
        $org = null;
        if ($user['organization_id']) {
            $orgStmt = $db->prepare('SELECT id, name FROM organizations WHERE id = ?');
            $orgStmt->execute([$user['organization_id']]);
            $org = $orgStmt->fetch();
        }

        $token = $this->generateToken($user['username']);

        jsonResponse([
            'token'            => $token,
            'type'             => 'Bearer',
            'id'               => (int) $user['id'],
            'username'         => $user['username'],
            'email'            => $user['email'],
            'roles'            => $roles,
            'organizationId'   => $org ? (int) $org['id']  : null,
            'organizationName' => $org ? $org['name']       : null,
        ]);
    }

    public function signup(): void
    {
        $body     = getBody();
        $username = trim($body['username'] ?? '');
        $email    = trim($body['email']    ?? '');
        $password = $body['password']      ?? '';

        if (strlen($username) < 3 || strlen($username) > 20) {
            jsonError('Username must be between 3 and 20 characters', 400);
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            jsonError('Invalid email address', 400);
        }
        if (strlen($password) < 6 || strlen($password) > 40) {
            jsonError('Password must be between 6 and 40 characters', 400);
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

        $stmt = $db->prepare(
            'INSERT INTO users (username, email, password, verified) VALUES (?, ?, ?, 0)'
        );
        $stmt->execute([$username, $email, $hashed]);
        $userId = (int) $db->lastInsertId();

        $stmt = $db->prepare('INSERT INTO user_roles (user_id, role) VALUES (?, ?)');
        $stmt->execute([$userId, 'ROLE_USER']);

        jsonResponse(['message' => 'User registered successfully!'], 200);
    }

    public function signout(): void
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if (!preg_match('/^Bearer\s+(.+)$/i', $header, $m)) {
            jsonError('No token provided', 400);
        }
        $token = $m[1];

        // Decode to get expiry (suppress exceptions – we still blacklist even if expired)
        $expiry = time() + 86400;
        try {
            $secret  = $_ENV['JWT_SECRET'] ?? '';
            $decoded = JWT::decode($token, new Key($secret, 'HS256'));
            $expiry  = $decoded->exp;
        } catch (\Exception $e) {
            // use the default expiry above
        }

        $db         = Database::getConnection();
        $tokenHash  = hash('sha256', $token);
        $expiryDate = date('Y-m-d H:i:s', $expiry);

        $stmt = $db->prepare('SELECT id FROM jwt_blacklist WHERE token_hash = ?');
        $stmt->execute([$tokenHash]);
        if (!$stmt->fetch()) {
            $stmt = $db->prepare(
                'INSERT INTO jwt_blacklist (token, token_hash, expiry_date) VALUES (?, ?, ?)'
            );
            $stmt->execute([$token, $tokenHash, $expiryDate]);
        }

        // Purge expired blacklist entries
        $db->exec('DELETE FROM jwt_blacklist WHERE expiry_date < NOW()');

        jsonResponse(['message' => 'User signed out successfully!']);
    }

    private function generateToken(string $username): string
    {
        $payload = [
            'sub' => $username,
            'iat' => time(),
            'exp' => time() + 86400,
        ];
        return JWT::encode($payload, $_ENV['JWT_SECRET'] ?? '', 'HS256');
    }
}
