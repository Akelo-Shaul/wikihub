<?php
// Copyright (c) 2026 WP-FOSS (hello@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.

namespace App\Controllers;

use App\Version;

class SystemController
{
    /**
     * GET /api/system/version
     * Returns current install version + what the relay says is latest.
     * Owner-only.
     */
    public function versionInfo(): void
    {
        $this->requireOwner();

        $current = Version::CURRENT;

        // Ask the relay version endpoint (cached 1hr on relay side)
        $key = $_ENV['WPFOSS_LICENSE_KEY'] ?? '';
        $relayUrl = 'https://oauth.wpfoss.com/version.php?'
            . http_build_query(['current' => $current, 'key' => $key]);

        $ch = curl_init($relayUrl);
        curl_setopt_array($ch, [
            \CURLOPT_RETURNTRANSFER => true,
            \CURLOPT_TIMEOUT        => 10,
            \CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        ]);
        $res  = curl_exec($ch);
        $code = curl_getinfo($ch, \CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code === 200 && $res) {
            $data = json_decode($res, true) ?? [];
            echo json_encode($data);
        } else {
            // Relay unreachable — return local info only
            echo json_encode([
                'current'      => $current,
                'latest'       => $current,
                'hasUpdate'    => false,
                'releaseNotes' => '',
                'publishedAt'  => '',
                'assets'       => [],
                'relayError'   => true,
            ]);
        }
    }

    /**
     * POST /api/system/update
     * Downloads and applies a WikiHub update package.
     * Owner-only. Expects JSON body: { asset: "php" | "react" | "migrations" }
     *
     * For php and react: downloads the zip, extracts to appropriate directory.
     * For migrations: downloads the SQL file, executes it against the DB.
     */
    public function applyUpdate(): void
    {
        $this->requireOwner();

        $body  = json_decode(file_get_contents('php://input'), true) ?? [];
        $asset = $body['asset'] ?? '';

        if (!in_array($asset, ['php', 'react', 'migrations'], true)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid asset type. Expected php, react, or migrations.']);
            return;
        }

        // Re-fetch version info to get asset URLs
        $current = Version::CURRENT;
        $key     = $_ENV['WPFOSS_LICENSE_KEY'] ?? '';
        $relayUrl = 'https://oauth.wpfoss.com/version.php?'
            . http_build_query(['current' => $current, 'key' => $key]);

        $ch = curl_init($relayUrl);
        curl_setopt_array($ch, [
            \CURLOPT_RETURNTRANSFER => true,
            \CURLOPT_TIMEOUT        => 10,
        ]);
        $res  = curl_exec($ch);
        $code = curl_getinfo($ch, \CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code !== 200 || !$res) {
            http_response_code(502);
            echo json_encode(['error' => 'Could not reach version relay. Check your connection.']);
            return;
        }

        $versionData = json_decode($res, true) ?? [];
        $url = $versionData['assets'][$asset] ?? '';

        if (!$url) {
            http_response_code(404);
            echo json_encode(['error' => "No download URL found for asset '{$asset}'. The update may not include this package."]);
            return;
        }

        if (!$versionData['hasUpdate']) {
            http_response_code(200);
            echo json_encode(['message' => 'Already up to date.', 'upToDate' => true]);
            return;
        }

        // Download the asset to a temp file
        $tmpFile = sys_get_temp_dir() . '/wikihub_update_' . $asset . '_' . time();
        $fh = fopen($tmpFile, 'wb');
        if (!$fh) {
            http_response_code(500);
            echo json_encode(['error' => 'Could not create temp file for download.']);
            return;
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            \CURLOPT_FILE           => $fh,
            \CURLOPT_FOLLOWLOCATION => true,
            \CURLOPT_TIMEOUT        => 120,
            \CURLOPT_HTTPHEADER     => ['User-Agent: WikiHub-Updater/1.0'],
        ]);
        curl_exec($ch);
        $dlCode = curl_getinfo($ch, \CURLINFO_HTTP_CODE);
        $dlErr  = curl_errno($ch);
        curl_close($ch);
        fclose($fh);

        if ($dlErr || $dlCode !== 200) {
            @unlink($tmpFile);
            http_response_code(502);
            echo json_encode(['error' => "Failed to download update package (HTTP {$dlCode})."]);
            return;
        }

        $result = match ($asset) {
            'php'        => $this->applyPhpUpdate($tmpFile),
            'react'      => $this->applyReactUpdate($tmpFile),
            'migrations' => $this->applyMigrations($tmpFile, $versionData['latest']),
        };

        @unlink($tmpFile);

        if ($result['success']) {
            echo json_encode(['message' => $result['message'], 'version' => $versionData['latest']]);
        } else {
            http_response_code(500);
            echo json_encode(['error' => $result['message']]);
        }
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    private function requireOwner(): void
    {
        $auth = new AuthController();
        $user = $auth->requireAuth();
        if (!in_array('ROLE_OWNER', $user['roles'] ?? [], true)) {
            http_response_code(403);
            echo json_encode(['error' => 'Owner access required.']);
            exit;
        }
    }

    private function applyPhpUpdate(string $zipPath): array
    {
        $zip = new \ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return ['success' => false, 'message' => 'Could not open PHP update zip.'];
        }

        // Extract to a staging directory then swap
        $stagingDir = sys_get_temp_dir() . '/wikihub_php_staging_' . time();
        $zip->extractTo($stagingDir);
        $zip->close();

        // Target: parent of public/ (the php-server root)
        $targetDir = dirname(BASE_PATH);

        // Copy extracted files over, skipping .env and user data
        $skip = ['.env', 'public/.htaccess', 'public/install.php'];
        $this->copyDir($stagingDir, $targetDir, $skip);
        $this->rmDir($stagingDir);

        return ['success' => true, 'message' => 'PHP server updated successfully. Please reload.'];
    }

    private function applyReactUpdate(string $zipPath): array
    {
        $zip = new \ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return ['success' => false, 'message' => 'Could not open React update zip.'];
        }

        // React build goes into public/app/ (or the configured static dir)
        $reactDir = BASE_PATH . '/public/app';
        if (!is_dir($reactDir)) {
            $reactDir = BASE_PATH . '/public';
        }

        $stagingDir = sys_get_temp_dir() . '/wikihub_react_staging_' . time();
        $zip->extractTo($stagingDir);
        $zip->close();

        $this->copyDir($stagingDir, $reactDir, []);
        $this->rmDir($stagingDir);

        return ['success' => true, 'message' => 'React frontend updated successfully.'];
    }

    private function applyMigrations(string $sqlPath, string $newVersion): array
    {
        try {
            $db  = \App\Database::getConnection();
            $sql = file_get_contents($sqlPath);

            if (!$sql) {
                return ['success' => false, 'message' => 'Migration file is empty.'];
            }

            // Check if already applied
            $stmt = $db->prepare("SELECT version FROM schema_migrations WHERE version = ?");
            $stmt->execute([$newVersion]);
            if ($stmt->fetch()) {
                return ['success' => true, 'message' => "Migration {$newVersion} already applied."];
            }

            $db->exec($sql);

            $db->prepare(
                "INSERT IGNORE INTO schema_migrations (version) VALUES (?)"
            )->execute([$newVersion]);

            return ['success' => true, 'message' => "Database migrated to {$newVersion}."];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Migration failed: ' . $e->getMessage()];
        }
    }

    private function copyDir(string $src, string $dst, array $skip): void
    {
        if (!is_dir($dst)) mkdir($dst, 0755, true);

        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($items as $item) {
            $rel  = str_replace($src . DIRECTORY_SEPARATOR, '', $item->getRealPath());
            $relN = str_replace(DIRECTORY_SEPARATOR, '/', $rel);

            // Skip protected files
            foreach ($skip as $s) {
                if (str_starts_with($relN, $s) || $relN === $s) continue 2;
            }

            $target = $dst . DIRECTORY_SEPARATOR . $rel;
            if ($item->isDir()) {
                if (!is_dir($target)) mkdir($target, 0755, true);
            } else {
                copy($item->getRealPath(), $target);
            }
        }
    }

    private function rmDir(string $dir): void
    {
        if (!is_dir($dir)) return;
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getRealPath()) : unlink($item->getRealPath());
        }
        rmdir($dir);
    }
}
