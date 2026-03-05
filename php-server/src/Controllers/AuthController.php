<?php
// Copyright (c) 2026 WP-FOSS (hello@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.

namespace App\Controllers;

use App\Database;
use App\Services\DriveService;
use App\Helpers\TotpHelper;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;

class AuthController
{
    // Account lockout: 5 failures within a 15-minute window triggers a lockout.
    // The lockout window slides from the most recent failure.
    private const RATE_MAX_ATTEMPTS = 5;
    private const RATE_WINDOW_SECS  = 15 * 60; // 15 minutes

    public function signin(): void
    {
        $body       = getBody();
        $identifier = trim($body['username'] ?? '');   // accepts username OR email
        $password   = $body['password'] ?? '';

        if (!$identifier || !$password) {
            jsonError('Username/email and password are required', 400);
        }

        $db = Database::getConnection();
        $ip = $this->clientIp();

        try {
            $this->enforceLoginRateLimit($db, $identifier, $ip);
        } catch (\PDOException $e) {
            // login_attempts table may not exist yet — degrade gracefully
            error_log('Rate-limit check skipped: ' . $e->getMessage());
        }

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
            try { $this->recordFailedAttempt($db, $identifier, $ip); } catch (\PDOException $e) { error_log('recordFailedAttempt skipped: ' . $e->getMessage()); }
            jsonError('Bad credentials', 401);
        }

        try { $this->clearFailedAttempts($db, $identifier); } catch (\PDOException $e) { error_log('clearFailedAttempts skipped: ' . $e->getMessage()); }

        if (!(bool) $user['verified']) {
            jsonError(
                'Your account is pending admin verification. Please contact an administrator.',
                403
            );
        }

        $roles = $user['roles_str'] ? explode(',', $user['roles_str']) : ['ROLE_USER'];

        // If 2FA is enabled, return a pending token instead of the full session
        if ((bool) ($user['totp_enabled'] ?? false)) {
            $pendingToken = $this->generatePendingToken($user['username']);
            jsonResponse(['requiresTwoFactor' => true, 'pendingToken' => $pendingToken]);
            return;
        }

        // Load organisation
        $org = null;
        if ($user['organization_id']) {
            $orgStmt = $db->prepare('SELECT * FROM organizations WHERE id = ?');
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
            'driveConnectedEmail'   => $user['drive_connected_email'] ?? null,
            'forcePasswordChange'   => (bool) ($user['force_password_change'] ?? false),
            'createdAt'             => $user['created_at'] ?? null,
        ]);
    }

    // GET /api/auth/setup-status — returns whether first-run setup is needed
    public function setupStatus(): void
    {
        $db    = Database::getConnection();
        $count = (int) $db->query('SELECT COUNT(*) FROM users')->fetchColumn();
        jsonResponse([
            'needsSetup'       => $count === 0,
            'googleConfigured' => !empty($_ENV['GOOGLE_CLIENT_ID']),
        ]);
    }

    public function signup(): void
    {
        $db = Database::getConnection();

        // Only allow signup if no users exist (first-run owner setup)
        $count = (int) $db->query('SELECT COUNT(*) FROM users')->fetchColumn();
        if ($count > 0) {
            jsonError('This installation is already set up. Contact your administrator for an invite.', 403);
        }

        $body       = getBody();
        $username   = trim($body['username'] ?? '');
        $email      = trim($body['email']    ?? '');
        $password   = $body['password']      ?? '';
        $newOrgName = trim($body['newOrgName'] ?? '');

        if (strlen($username) < 3 || strlen($username) > 20) {
            jsonError('Username must be between 3 and 20 characters', 400);
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            jsonError('Invalid email address', 400);
        }
        $hasGoogleToken = !empty($body['googleIdToken']) || !empty($body['googleAccessToken']);
        if (!$hasGoogleToken && (strlen($password) < 6 || strlen($password) > 40)) {
            jsonError('Password must be between 6 and 40 characters', 400);
        }
        if (strlen($newOrgName) < 1) {
            jsonError('Organisation name is required', 400);
        }

        $stmt = $db->prepare('SELECT id FROM organizations WHERE name = ?');
        $stmt->execute([$newOrgName]);
        if ($stmt->fetch()) {
            jsonError('An organisation with that name already exists', 400);
        }
        // Create org as verified (single-org installation — no approval needed)
        $stmt = $db->prepare(
            'INSERT INTO organizations (name, logo_url, description, details, is_verified) VALUES (?, NULL, NULL, NULL, 1)'
        );
        $stmt->execute([$newOrgName]);
        $orgId = (int) $db->lastInsertId();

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

        // If signing up via Google, verify the token and extract google_id
        $googleId = null;
        if ($hasGoogleToken) {
            $googleAccessToken = $body['googleAccessToken'] ?? null;
            $googleIdToken     = $body['googleIdToken']     ?? null;
            $payload = $googleAccessToken
                ? $this->verifyGoogleAccessToken($googleAccessToken)
                : $this->verifyGoogleIdToken($googleIdToken);
            if (isset($payload['sub'])) {
                $googleId = $payload['sub'];
            }
        }

        $hashed = $password
            ? password_hash($password, PASSWORD_BCRYPT)
            : password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT);

        // First-time owner is always verified immediately
        $stmt = $db->prepare(
            'INSERT INTO users (username, email, password, organization_id, verified, google_id) VALUES (?, ?, ?, ?, 1, ?)'
        );
        $stmt->execute([$username, $email, $hashed, $orgId, $googleId]);
        $userId = (int) $db->lastInsertId();

        // Owner gets all three base roles
        $stmt = $db->prepare('INSERT INTO user_roles (user_id, role) VALUES (?, ?)');
        $stmt->execute([$userId, 'ROLE_USER']);
        $stmt->execute([$userId, 'ROLE_ADMIN']);
        $stmt->execute([$userId, 'ROLE_OWNER']);

        jsonResponse(['message' => 'Owner account created successfully!', 'verified' => true], 200);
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
        $body        = getBody();
        $idToken     = trim($body['idToken']     ?? '');
        $accessToken = trim($body['accessToken'] ?? '');
        if (!$idToken && !$accessToken) { jsonError('Token required', 400); }

        $payload = $accessToken
            ? $this->verifyGoogleAccessToken($accessToken)
            : $this->verifyGoogleIdToken($idToken);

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

        // If 2FA is enabled, return a pending token — same as password login
        if ((bool) ($user['totp_enabled'] ?? false)) {
            $pendingToken = $this->generatePendingToken($user['username']);
            jsonResponse(['status' => 'pending_2fa', 'requiresTwoFactor' => true, 'pendingToken' => $pendingToken]);
            return;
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
            'driveConnectedEmail'   => $user['drive_connected_email'] ?? null,
            'createdAt'             => $user['created_at'] ?? null,
        ]);
    }

    public function googleUnlink(): void
    {
        $user = \App\Middleware\AuthMiddleware::authenticate();
        $db   = Database::getConnection();

        $db->prepare(
            'UPDATE users SET google_id = NULL, google_refresh_token = NULL, drive_connected_email = NULL WHERE id = ?'
        )->execute([$user['id']]);

        jsonResponse(['message' => 'Google Drive disconnected successfully']);
    }

    // ── 2FA (TOTP) ────────────────────────────────────────────────────────────

    // POST /api/auth/2fa/verify — complete login when 2FA is enabled
    public function verifyTwoFactor(): void
    {
        $body  = getBody();
        $token = trim($body['pendingToken'] ?? '');
        $code  = trim($body['code']         ?? '');

        if (!$token || !$code) {
            jsonError('Pending token and code are required', 400);
        }

        try {
            $secret  = $_ENV['JWT_SECRET'] ?? '';
            $decoded = JWT::decode($token, new Key($secret, 'HS256'));
        } catch (\Exception $e) {
            jsonError('Invalid or expired 2FA token. Please sign in again.', 401);
        }

        if (($decoded->type ?? '') !== '2fa_pending') {
            jsonError('Invalid token type', 401);
        }

        $db   = Database::getConnection();
        $stmt = $db->prepare(
            'SELECT u.*, GROUP_CONCAT(r.role) AS roles_str
             FROM users u
             LEFT JOIN user_roles r ON u.id = r.user_id
             WHERE u.username = ? GROUP BY u.id'
        );
        $stmt->execute([$decoded->sub]);
        $user = $stmt->fetch();

        if (!$user) { jsonError('User not found', 401); }

        if (!TotpHelper::verify($user['totp_secret'] ?? '', $code)) {
            jsonError('Invalid verification code', 401);
        }

        $roles = $user['roles_str'] ? explode(',', $user['roles_str']) : ['ROLE_USER'];
        $org   = null;
        if ($user['organization_id']) {
            $orgStmt = $db->prepare('SELECT * FROM organizations WHERE id = ?');
            $orgStmt->execute([$user['organization_id']]);
            $org = $orgStmt->fetch();
        }

        jsonResponse([
            'token'               => $this->generateToken($user['username']),
            'type'                => 'Bearer',
            'id'                  => (int) $user['id'],
            'username'            => $user['username'],
            'email'               => $user['email'],
            'roles'               => $roles,
            'organizationId'      => $org ? (int) $org['id'] : null,
            'organizationName'    => $org ? $org['name']      : null,
            'orgVerified'         => $org ? (bool) ($org['is_verified'] ?? false) : false,
            'driveConnectedEmail' => $user['drive_connected_email'] ?? null,
            'forcePasswordChange' => (bool) ($user['force_password_change'] ?? false),
            'createdAt'           => $user['created_at'] ?? null,
        ]);
    }

    // GET /api/auth/2fa/status — is 2FA enabled for the current user?
    public function getTwoFactorStatus(): void
    {
        $user = \App\Middleware\AuthMiddleware::authenticate();
        $db   = Database::getConnection();
        $stmt = $db->prepare('SELECT totp_enabled FROM users WHERE id = ?');
        $stmt->execute([$user['id']]);
        $row  = $stmt->fetch();
        jsonResponse(['enabled' => (bool) ($row['totp_enabled'] ?? false)]);
    }

    // POST /api/auth/2fa/setup — generate a secret and return QR URI
    public function setupTwoFactor(): void
    {
        $user   = \App\Middleware\AuthMiddleware::authenticate();
        $secret = TotpHelper::generateSecret();
        $issuer = $_ENV['APP_NAME'] ?? 'WikiHub';
        $qrUri  = TotpHelper::getQrUri($secret, $user['email'], $issuer);

        // Store the (unconfirmed) secret so enable can verify it
        $db = Database::getConnection();
        $db->prepare('UPDATE users SET totp_secret = ? WHERE id = ?')->execute([$secret, $user['id']]);

        jsonResponse(['secret' => $secret, 'qrUri' => $qrUri]);
    }

    // POST /api/auth/2fa/enable — verify a TOTP code and mark 2FA active
    public function enableTwoFactor(): void
    {
        $user = \App\Middleware\AuthMiddleware::authenticate();
        $body = getBody();
        $code = trim($body['code'] ?? '');

        $db   = Database::getConnection();
        $stmt = $db->prepare('SELECT totp_secret FROM users WHERE id = ?');
        $stmt->execute([$user['id']]);
        $row = $stmt->fetch();

        if (empty($row['totp_secret'])) {
            jsonError('2FA not set up. Call /api/auth/2fa/setup first.', 400);
        }
        if (!TotpHelper::verify($row['totp_secret'], $code)) {
            jsonError('Invalid verification code', 401);
        }

        $db->prepare('UPDATE users SET totp_enabled = 1 WHERE id = ?')->execute([$user['id']]);
        jsonResponse(['message' => '2FA enabled successfully']);
    }

    // POST /api/auth/2fa/disable — verify current code and disable 2FA
    public function disableTwoFactor(): void
    {
        $user = \App\Middleware\AuthMiddleware::authenticate();
        $body = getBody();
        $code = trim($body['code'] ?? '');

        $db   = Database::getConnection();
        $stmt = $db->prepare('SELECT totp_secret, totp_enabled FROM users WHERE id = ?');
        $stmt->execute([$user['id']]);
        $row = $stmt->fetch();

        if (!(bool) ($row['totp_enabled'] ?? false)) {
            jsonError('2FA is not currently enabled', 400);
        }
        if (!TotpHelper::verify($row['totp_secret'] ?? '', $code)) {
            jsonError('Invalid verification code', 401);
        }

        $db->prepare('UPDATE users SET totp_enabled = 0, totp_secret = NULL WHERE id = ?')->execute([$user['id']]);
        jsonResponse(['message' => '2FA disabled successfully']);
    }

    // POST /api/auth/google/connect-drive — exchange auth-code for refresh token
    // Handles email mismatch: returns status=email_mismatch on first call,
    // stores credentials on second call with confirm=true.
    public function connectDrive(): void
    {
        // Drive connection restricted to the owner
        $user = \App\Middleware\AuthMiddleware::requireOwner();
        $body = getBody();
        $code = trim($body['code'] ?? '');

        if (!$code) { jsonError('Authorization code required', 400); }

        $drive  = new DriveService();
        $tokens = $drive->exchangeCode($code);

        if (!empty($tokens['error'])) {
            $detail = $tokens['error_description'] ?? $tokens['error'];
            jsonError('Google authorization failed: ' . $detail, 401);
        }

        if (empty($tokens['refresh_token'])) {
            jsonError('Failed to obtain refresh token. If you previously connected, disconnect first then try again.', 500);
        }

        $refreshToken = $drive->encrypt($tokens['refresh_token']);

        // Resolve identity
        $googleId    = null;
        $googleEmail = null;

        if (isset($tokens['id_token'])) {
            $payload     = $this->verifyGoogleIdToken($tokens['id_token']);
            $googleId    = $payload['sub']   ?? null;
            $googleEmail = $payload['email'] ?? null;
        } elseif (isset($tokens['access_token'])) {
            $info        = $this->verifyGoogleAccessToken($tokens['access_token']);
            $googleId    = $info['sub']   ?? null;
            $googleEmail = $info['email'] ?? null;
        }

        if (!$googleEmail) { jsonError('Could not retrieve Google account email', 500); }

        // Check if this Google account is linked to another user
        if ($googleId) {
            $db   = Database::getConnection();
            $stmt = $db->prepare('SELECT id FROM users WHERE google_id = ? AND id != ?');
            $stmt->execute([$googleId, $user['id']]);
            if ($stmt->fetch()) { jsonError('This Google account is already linked to another user', 409); }
        }

        $db           = Database::getConnection();
        $emailMatches = strtolower($user['email']) === strtolower($googleEmail);
        $confirmed    = !empty($body['confirm']);

        if (!$emailMatches && !$confirmed) {
            jsonResponse([
                'status'         => 'email_mismatch',
                'connectedEmail' => $googleEmail,
                'dmsEmail'       => $user['email'],
            ]);
            return;
        }

        $stmt = $db->prepare(
            'UPDATE users SET google_refresh_token = ?, drive_connected_email = ?, google_id = COALESCE(google_id, ?) WHERE id = ?'
        );
        $stmt->execute([$refreshToken, $googleEmail, $googleId, $user['id']]);

        jsonResponse(['status' => 'ok', 'connectedEmail' => $googleEmail, 'emailMatches' => $emailMatches]);
    }

    // POST /api/auth/google/disconnect-drive — clear Drive credentials only (keep google_id)
    public function disconnectDrive(): void
    {
        $user = \App\Middleware\AuthMiddleware::authenticate();
        $db   = Database::getConnection();
        $db->prepare('UPDATE users SET google_refresh_token = NULL, drive_connected_email = NULL WHERE id = ?')
           ->execute([$user['id']]);
        jsonResponse(['status' => 'ok']);
    }

    // GET /api/auth/google/drive-status — return current Drive connection state
    public function getDriveStatus(): void
    {
        $user = \App\Middleware\AuthMiddleware::authenticate();
        jsonResponse([
            'connected' => !empty($user['google_refresh_token']),
            'email'     => $user['drive_connected_email'] ?? null,
        ]);
    }

    public function googleLink(): void
    {
        $user    = \App\Middleware\AuthMiddleware::authenticate();
        $body    = getBody();
        $idToken = trim($body['idToken'] ?? '');
        $code    = trim($body['code']    ?? '');

        if (!$idToken && !$code) { jsonError('ID token or Authorization code required', 400); }

        $googleId     = null;
        $googleEmail  = null;
        $refreshToken = null;

        if ($code) {
            $drive  = new DriveService();
            $tokens = $drive->exchangeCode($code);

            // Surface exchange errors clearly
            if (!empty($tokens['error'])) {
                $detail = $tokens['error_description'] ?? $tokens['error'];
                jsonError('Google authorization failed: ' . $detail . '. Ensure "postmessage" is listed in Authorized redirect URIs in Google Cloud Console.', 401);
            }

            if (isset($tokens['refresh_token'])) {
                $refreshToken = $drive->encrypt($tokens['refresh_token']);
            }

            // Prefer id_token from the exchange for identity verification
            if (isset($tokens['id_token'])) {
                $idToken = $tokens['id_token'];
            } elseif (isset($tokens['access_token'])) {
                // Fallback: fetch identity via userinfo endpoint
                $infoRes = @file_get_contents(
                    'https://www.googleapis.com/oauth2/v3/userinfo?access_token=' . urlencode($tokens['access_token'])
                );
                $info = json_decode($infoRes ?: '{}', true);
                if (!empty($info['sub'])) {
                    $googleId    = $info['sub'];
                    $googleEmail = $info['email'] ?? null;
                }
            }
        }

        // If we don't yet have googleId, verify via tokeninfo
        if (!$googleId) {
            if (!$idToken) { jsonError('Could not verify Google account identity. Please try again.', 401); }
            $url      = 'https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($idToken);
            $response = @file_get_contents($url);
            $payload  = json_decode($response ?: '{}', true);
            if (!isset($payload['sub'])) { jsonError('Invalid Google token', 401); }
            $googleId    = $payload['sub'];
            $googleEmail = $payload['email'] ?? null;
        }

        $db = Database::getConnection();

        $stmt = $db->prepare('SELECT id FROM users WHERE google_id = ? AND id != ?');
        $stmt->execute([$googleId, $user['id']]);
        if ($stmt->fetch()) { jsonError('This Google account is already linked to another user', 409); }

        $stmt = $db->prepare('UPDATE users SET google_id = ?, google_refresh_token = ?, drive_connected_email = ? WHERE id = ?');
        $stmt->execute([$googleId, $refreshToken, $googleEmail, $user['id']]);

        jsonResponse(['message' => 'Google account linked successfully', 'email' => $googleEmail]);
    }

    // ── Rate limiting ─────────────────────────────────────────────────────────

    private function clientIp(): string
    {
        $forwarded = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
        if ($forwarded) {
            return trim(explode(',', $forwarded)[0]);
        }
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }

    private function enforceLoginRateLimit(\PDO $db, string $identifier, string $ip): void
    {
        $cutoff = date('Y-m-d H:i:s', time() - self::RATE_WINDOW_SECS);

        // Prune expired rows to keep the table small
        $db->prepare('DELETE FROM login_attempts WHERE attempted_at < ?')
           ->execute([$cutoff]);

        // Count failures for this identifier within the current window
        $stmt = $db->prepare(
            'SELECT COUNT(*) FROM login_attempts
             WHERE identifier = ? AND attempted_at >= ?'
        );
        $stmt->execute([strtolower($identifier), $cutoff]);

        if ((int) $stmt->fetchColumn() >= self::RATE_MAX_ATTEMPTS) {
            // Tell the user how long until the oldest failure ages out
            $stmt = $db->prepare(
                'SELECT MAX(attempted_at) FROM login_attempts WHERE identifier = ?'
            );
            $stmt->execute([strtolower($identifier)]);

            $unlockAt = strtotime($stmt->fetchColumn()) + self::RATE_WINDOW_SECS;
            $waitMins = (int) ceil(max(1, $unlockAt - time()) / 60);

            jsonError(
                'Too many failed login attempts. Please try again in '
                    . $waitMins . ' minute' . ($waitMins === 1 ? '' : 's') . '.',
                429
            );
        }
    }

    private function recordFailedAttempt(\PDO $db, string $identifier, string $ip): void
    {
        $db->prepare('INSERT INTO login_attempts (identifier, ip_address) VALUES (?, ?)')
           ->execute([strtolower($identifier), $ip]);
    }

    private function clearFailedAttempts(\PDO $db, string $identifier): void
    {
        $db->prepare('DELETE FROM login_attempts WHERE identifier = ?')
           ->execute([strtolower($identifier)]);
    }

    // ─────────────────────────────────────────────────────────────────────────

    private function verifyGoogleIdToken(string $idToken): array
    {
        $url     = 'https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($idToken);
        $payload = $this->curlGet($url);
        if (!isset($payload['sub'])) { jsonError('Invalid Google token', 401); }
        if (($payload['email_verified'] ?? 'false') !== 'true') {
            jsonError('Google account email not verified', 400);
        }
        return $payload;
    }

    private function verifyGoogleAccessToken(string $accessToken): array
    {
        $url     = 'https://www.googleapis.com/oauth2/v3/userinfo?access_token=' . urlencode($accessToken);
        $payload = $this->curlGet($url);
        if (!isset($payload['sub'])) { jsonError('Invalid Google token', 401); }
        $verified = $payload['email_verified'] ?? false;
        if ($verified !== true && $verified !== 'true') {
            jsonError('Google account email not verified', 400);
        }
        return $payload;
    }

    private function curlGet(string $url): array
    {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($response === false || $httpCode >= 500) {
            jsonError('Could not reach Google servers. Please try again.', 502);
        }
        return json_decode($response ?: '{}', true) ?? [];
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

    private function generatePendingToken(string $username): string
    {
        $payload = [
            'sub'  => $username,
            'type' => '2fa_pending',
            'iat'  => time(),
            'exp'  => time() + 300, // 5 minutes
        ];
        return JWT::encode($payload, $_ENV['JWT_SECRET'] ?? '', 'HS256');
    }
}
