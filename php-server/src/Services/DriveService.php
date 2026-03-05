<?php
// Copyright (c) 2026 WP-FOSS (hello@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.

namespace App\Services;

use App\Database;
use Exception;

class DriveService
{
    private ?string $accessToken = null;
    private ?int $userId = null;

    public function __construct(?int $userId = null)
    {
        $this->userId = $userId;

        if ($userId) {
            $this->accessToken = $this->refreshAccessToken($userId);
        }
    }

    /**
     * Refreshes the access token using the stored refresh token for a user.
     */
    public function refreshAccessToken(int $userId): ?string
    {
        $db = Database::getConnection();
        $stmt = $db->prepare('SELECT google_refresh_token FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $user = $stmt->fetch();

        if (!$user || !$user['google_refresh_token']) {
            return null;
        }

        $refreshToken = $this->decrypt($user['google_refresh_token']);
        $data = $this->callRelay('refresh', ['refresh_token' => $refreshToken]);

        if (isset($data['access_token'])) {
            return $data['access_token'];
        }

        return null;
    }

    /**
     * Exchanges an authorization code for an access token and refresh token.
     */
    public function exchangeCode(string $code): array
    {
        return $this->callRelay('exchange', ['code' => $code]);
    }

    private function callRelay(string $action, array $body): array
    {
        $url = ($_ENV['OAUTH_PROXY_URL'] ?? '') . '?action=' . $action;
        if (!$url || $url === '?action=' . $action) {
            return ['error' => 'oauth_proxy_not_configured', 'error_description' => 'OAUTH_PROXY_URL is not set in .env'];
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($body),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_TIMEOUT        => 15,
        ]);
        $res = curl_exec($ch);
        curl_close($ch);
        return json_decode($res ?: '{}', true) ?? ['error' => 'relay_invalid_response'];
    }

    /**
     * Creates a folder in Google Drive.
     */
    public function createFolder(string $name, ?string $parentId = null): array
    {
        $metadata = [
            'name'     => $name,
            'mimeType' => 'application/vnd.google-apps.folder',
        ];

        if ($parentId) {
            $metadata['parents'] = [$parentId];
        }

        return $this->apiCall('POST', 'https://www.googleapis.com/drive/v3/files', $metadata);
    }

    /**
     * Creates a shortcut in Google Drive.
     */
    public function createShortcut(string $name, string $targetId, string $parentId): array
    {
        $metadata = [
            'name'            => $name,
            'mimeType'        => 'application/vnd.google-apps.shortcut',
            'parents'         => [$parentId],
            'shortcutDetails' => ['targetId' => $targetId]
        ];

        return $this->apiCall('POST', 'https://www.googleapis.com/drive/v3/files', $metadata);
    }

    /**
     * Creates a simple text file in Google Drive.
     */
    public function createTextFile(string $name, string $content, string $parentId): array
    {
        $boundary = '-------314159265358979323846';
        $delimiter = "\r\n--" . $boundary . "\r\n";
        $close_delimiter = "\r\n--" . $boundary . "--";

        $metadata = json_encode([
            'name'    => $name . '.txt',
            'parents' => [$parentId]
        ]);

        $data = $delimiter . "Content-Type: application/json; charset=UTF-8\r\n\r\n" . $metadata .
                $delimiter . "Content-Type: text/plain\r\n\r\n" . $content .
                $close_delimiter;

        return $this->apiCall(
            'POST', 
            'https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart', 
            $data, 
            ['Content-Type: multipart/related; boundary=' . $boundary]
        );
    }

    /**
     * Lists contents of a folder.
     */
    public function listContents(string $folderId): array
    {
        $q = "'" . $folderId . "' in parents and trashed = false";
        $url = 'https://www.googleapis.com/drive/v3/files?q=' . urlencode($q) . '&fields=files(id,name,mimeType,shortcutDetails)';
        return $this->apiCall('GET', $url);
    }

    /**
     * Sets permissions for a file/folder.
     */
    public function setPermission(string $fileId, string $email, string $role): array
    {
        $data = [
            'role'         => $role, // 'writer' or 'reader'
            'type'         => 'user',
            'emailAddress' => $email,
        ];

        return $this->apiCall('POST', "https://www.googleapis.com/drive/v3/files/{$fileId}/permissions", $data);
    }

    /**
     * General helper for Drive API calls.
     */
    private function apiCall(string $method, string $url, mixed $data = null, array $headers = []): array
    {
        if (!$this->accessToken) {
            throw new Exception(
                'Google account not connected. Please connect your Google account to enable Drive import and mirroring ' .
                '(click "Connect Google" in the dashboard header, or use the button below).'
            );
        }

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);

        $allHeaders = array_merge([
            'Authorization: Bearer ' . $this->accessToken,
            'Accept: application/json',
        ], $headers);

        if ($data) {
            if (is_array($data) && !in_array('Content-Type: application/json', $allHeaders)) {
                $data = json_encode($data);
                $allHeaders[] = 'Content-Type: application/json';
            }
            curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
        }

        curl_setopt($ch, CURLOPT_HTTPHEADER, $allHeaders);
        $response = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $result = json_decode($response, true) ?? [];
        if ($status >= 400) {
            throw new Exception($result['error']['message'] ?? 'API call failed with status ' . $status);
        }

        return $result;
    }

    /**
     * Simple AES-256-CBC encryption for refresh tokens.
     */
    public function encrypt(string $data): string
    {
        $key = $_ENV['ENCRYPTION_KEY'] ?? 'wikihub-default-key-32chars-long!!!';
        $iv = openssl_random_pseudo_bytes(openssl_cipher_iv_length('aes-256-cbc'));
        $encrypted = openssl_encrypt($data, 'aes-256-cbc', $key, 0, $iv);
        return base64_encode($iv . $encrypted);
    }

    /**
     * Simple AES-256-CBC decryption for refresh tokens.
     */
    public function decrypt(string $data): string
    {
        $key = $_ENV['ENCRYPTION_KEY'] ?? 'wikihub-default-key-32chars-long!!!';
        $data = base64_decode($data);
        $iv_len = openssl_cipher_iv_length('aes-256-cbc');
        $iv = substr($data, 0, $iv_len);
        $encrypted = substr($data, $iv_len);
        return openssl_decrypt($encrypted, 'aes-256-cbc', $key, 0, $iv);
    }
}
