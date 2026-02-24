<?php

namespace App\Controllers;

use App\Database;
use App\Services\DriveService;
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
            $orgStmt = $db->prepare('SELECT id, name, is_verified FROM organizations WHERE id = ?');
            $orgStmt->execute([$user['organization_id']]);
            $org = $orgStmt->fetch();
        }

        $token = $this->generateToken($user['username']);

        jsonResponse([
            'token'                 => $token,
            'type'                  => 'Bearer',
            'id'                    => (int) $user['id'],
            'username'              => $user['username'],
            'email'                 => $user['email'],
            'roles'                 => $roles,
            'organizationId'        => $org ? (int) $org['id']  : null,
            'organizationName'      => $org ? $org['name']       : null,
            'orgVerified'           => $org ? (bool) ($org['is_verified'] ?? false) : false,
            'driveConnectedEmail'   => $user['drive_connected_email'] ?? null
        ]);
    }

    public function signup(): void
    {
        $body         = getBody();
        $username     = trim($body['username'] ?? '');
        $email        = trim($body['email']    ?? '');
        $password     = $body['password']      ?? '';
        $orgId        = isset($body['organizationId']) ? (int) $body['organizationId'] : null;
        $createNewOrg = !empty($body['createNewOrg']);
        $newOrgName   = trim($body['newOrgName'] ?? '');

        if (strlen($username) < 3 || strlen($username) > 20) {
            jsonError('Username must be between 3 and 20 characters', 400);
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            jsonError('Invalid email address', 400);
        }
        $hasGoogleToken = !empty($body['googleIdToken']);
        if (!$hasGoogleToken && (strlen($password) < 6 || strlen($password) > 40)) {
            jsonError('Password must be between 6 and 40 characters', 400);
        }

        $db = Database::getConnection();

        if ($createNewOrg) {
            if (strlen($newOrgName) < 1) {
                jsonError('Organization name is required when creating a new organization', 400);
            }
            $stmt = $db->prepare('SELECT id FROM organizations WHERE name = ?');
            $stmt->execute([$newOrgName]);
            if ($stmt->fetch()) {
                jsonError('An organization with that name already exists', 400);
            }
            $stmt = $db->prepare(
                'INSERT INTO organizations (name, logo_url, description, details, is_verified) VALUES (?, NULL, NULL, NULL, 0)'
            );
            $stmt->execute([$newOrgName]);
            $orgId = (int) $db->lastInsertId();
        } elseif ($orgId) {
            $stmt = $db->prepare('SELECT id FROM organizations WHERE id = ?');
            $stmt->execute([$orgId]);
            if (!$stmt->fetch()) {
                jsonError('Organization not found', 400);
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

        // If signing up via Google, verify the ID token and extract google_id
        $googleId = null;
        if ($hasGoogleToken) {
            $url     = 'https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($body['googleIdToken']);
            $payload = json_decode(@file_get_contents($url) ?: '{}', true);
            if (isset($payload['sub']) && ($payload['email_verified'] ?? '') === 'true') {
                $googleId = $payload['sub'];
            }
        }

        $hashed = $password
            ? password_hash($password, PASSWORD_BCRYPT)
            : password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT);

        $stmt = $db->prepare(
            'INSERT INTO users (username, email, password, organization_id, verified, google_id) VALUES (?, ?, ?, ?, 0, ?)'
        );
        $stmt->execute([$username, $email, $hashed, $orgId, $googleId]);
        $userId = (int) $db->lastInsertId();

        // Creating a new org → register as admin; joining existing org → register as user
        if ($createNewOrg && $orgId) {
            $stmt = $db->prepare('INSERT INTO user_roles (user_id, role) VALUES (?, ?)');
            $stmt->execute([$userId, 'ROLE_USER']);
            $stmt->execute([$userId, 'ROLE_ADMIN']);
        } else {
            $stmt = $db->prepare('INSERT INTO user_roles (user_id, role) VALUES (?, ?)');
            $stmt->execute([$userId, 'ROLE_USER']);
        }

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

    public function googleSignin(): void
    {
        $body    = getBody();
        $idToken = trim($body['idToken'] ?? '');
        if (!$idToken) { jsonError('ID token required', 400); }

        $url      = 'https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($idToken);
        $response = @file_get_contents($url);
        if ($response === false) { jsonError('Failed to verify Google token', 502); }
        $payload = json_decode($response, true);
        if (!isset($payload['sub'])) { jsonError('Invalid Google token', 401); }
        if (($payload['email_verified'] ?? 'false') !== 'true') {
            jsonError('Google account email not verified', 400);
        }

        $googleId = $payload['sub'];
        $email    = $payload['email'];
        $db       = Database::getConnection();

        // 1. Look up by google_id
        $stmt = $db->prepare(
            'SELECT u.*, GROUP_CONCAT(r.role) AS roles_str
             FROM users u
             LEFT JOIN user_roles r ON u.id = r.user_id
             WHERE u.google_id = ? GROUP BY u.id'
        );
        $stmt->execute([$googleId]);
        $user = $stmt->fetch();

        // 2. Fall back to email match — auto-link
        if (!$user) {
            $stmt = $db->prepare(
                'SELECT u.*, GROUP_CONCAT(r.role) AS roles_str
                 FROM users u
                 LEFT JOIN user_roles r ON u.id = r.user_id
                 WHERE u.email = ? GROUP BY u.id'
            );
            $stmt->execute([$email]);
            $user = $stmt->fetch();
            if ($user) {
                $db->prepare('UPDATE users SET google_id = ? WHERE id = ?')
                   ->execute([$googleId, $user['id']]);
            }
        }

        // 3. Not found — tell frontend to go to signup pre-filled
        if (!$user) {
            $suggested = preg_replace('/[^a-zA-Z0-9_]/', '', strtolower(explode('@', $email)[0]));
            $suggested = substr($suggested, 0, 20) ?: 'user';
            jsonResponse(['status' => 'new', 'email' => $email, 'suggestedUsername' => $suggested]);
            return;
        }

        if (!(bool) $user['verified']) {
            jsonError('Your account is pending admin verification. Please contact an administrator.', 403);
        }

        $roles = $user['roles_str'] ? explode(',', $user['roles_str']) : ['ROLE_USER'];
        $org   = null;
        if ($user['organization_id']) {
            $orgStmt = $db->prepare('SELECT id, name, is_verified FROM organizations WHERE id = ?');
            $orgStmt->execute([$user['organization_id']]);
            $org = $orgStmt->fetch();
        }

        jsonResponse([
            'status'                => 'ok',
            'token'                 => $this->generateToken($user['username']),
            'type'                  => 'Bearer',
            'id'                    => (int) $user['id'],
            'username'              => $user['username'],
            'email'                 => $user['email'],
            'roles'                 => $roles,
            'organizationId'        => $org ? (int) $org['id']  : null,
            'organizationName'      => $org ? $org['name']       : null,
            'orgVerified'           => $org ? (bool) ($org['is_verified'] ?? false) : false,
            'driveConnectedEmail'   => $user['drive_connected_email'] ?? null
        ]);
    }

    public function googleLink(): void
    {
        $user    = \App\Middleware\AuthMiddleware::authenticate();
        $body    = getBody();
        $idToken = trim($body['idToken'] ?? '');
        $code    = trim($body['code'] ?? '');

        if (!$idToken && !$code) { jsonError('ID token or Authorization code required', 400); }

        $refreshToken = null;
        if ($code) {
            $drive = new DriveService();
            $tokens = $drive->exchangeCode($code);
            if (isset($tokens['refresh_token'])) {
                $refreshToken = $drive->encrypt($tokens['refresh_token']);
            }
            if (isset($tokens['id_token'])) {
                $idToken = $tokens['id_token'];
            }
        }

        $url      = 'https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($idToken);
        $response = @file_get_contents($url);
        $payload  = json_decode($response ?: '{}', true);
        if (!isset($payload['sub'])) { jsonError('Invalid Google token', 401); }

        $googleId = $payload['sub'];
        $db       = Database::getConnection();

        $stmt = $db->prepare('SELECT id FROM users WHERE google_id = ? AND id != ?');
        $stmt->execute([$googleId, $user['id']]);
        if ($stmt->fetch()) { jsonError('This Google account is already linked to another user', 409); }

        $stmt = $db->prepare('UPDATE users SET google_id = ?, google_refresh_token = ?, drive_connected_email = ? WHERE id = ?');
        $stmt->execute([$googleId, $refreshToken, $payload['email'] ?? null, $user['id']]);

        jsonResponse(['message' => 'Google account linked successfully', 'email' => $payload['email'] ?? null]);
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
