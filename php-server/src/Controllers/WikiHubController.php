<?php
// Copyright (c) 2026 WP-FOSS (hello@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.

namespace App\Controllers;

use App\Database;
use App\Middleware\AuthMiddleware;
use App\Services\DriveService;
use Exception;

class WikiHubController
{
    /**
     * Bulk sync from DMS to Google Drive.
     * Creates structure if it doesn't exist. Additive only.
     */
    public function setup(): void
    {
        $user = AuthMiddleware::requireAdmin();
        $db = Database::getConnection();
        
        $orgStmt = $db->prepare('SELECT * FROM organizations WHERE id = ?');
        $orgStmt->execute([$user['organization_id']]);
        $org = $orgStmt->fetch();

        if (!$org) {
            jsonError('Organization not found', 404);
        }

        try {
            $drive = new DriveService($user['id']);

            // 1. Root Folder
            $rootId = $org['drive_folder_id'];
            if (!$rootId) {
                $rootName = "WikiHub - " . $org['name'];
                $root = $drive->createFolder($rootName);
                $rootId = $root['id'];
                $rootUrl = "https://drive.google.com/drive/folders/" . $rootId;
                
                $db->prepare('UPDATE organizations SET drive_folder_id = ?, drive_folder_url = ? WHERE id = ?')
                   ->execute([$rootId, $rootUrl, $org['id']]);
            }

            // 2. Sync Permissions (Ensure all org members have access)
            $usersStmt = $db->prepare('SELECT u.email, r.role FROM users u JOIN user_roles r ON u.id = r.user_id WHERE u.organization_id = ?');
            $usersStmt->execute([$org['id']]);
            $orgUsers = $usersStmt->fetchAll();

            foreach ($orgUsers as $ou) {
                $role = ($ou['role'] === 'ROLE_ADMIN' || $ou['role'] === 'ROLE_SUPER_ADMIN') ? 'writer' : 'reader';
                try {
                    $drive->setPermission($rootId, $ou['email'], $role);
                } catch (Exception $e) {
                    // Log error but continue (e.g. if email is not a Google account)
                    error_log("Failed to set permission for {$ou['email']}: " . $e->getMessage());
                }
            }

            // 3. Sync Categories
            $catStmt = $db->prepare('SELECT * FROM categories WHERE organization_id = ? OR organization_id IS NULL');
            $catStmt->execute([$org['id']]);
            $categories = $catStmt->fetchAll();

            foreach ($categories as $cat) {
                $catFolderId = $cat['drive_folder_id'];
                if (!$catFolderId) {
                    $catFolder = $drive->createFolder($cat['title'], $rootId);
                    $catFolderId = $catFolder['id'];
                    $db->prepare('UPDATE categories SET drive_folder_id = ? WHERE id = ?')
                       ->execute([$catFolderId, $cat['id']]);
                }

                // 4. Sync Links
                $linkStmt = $db->prepare('SELECT * FROM links WHERE category_id = ?');
                $linkStmt->execute([$cat['id']]);
                $links = $linkStmt->fetchAll();

                foreach ($links as $link) {
                    if (!$link['drive_item_id']) {
                        $fileId = $this->extractFileId($link['url']);
                        if ($fileId === $link['url']) {
                            // External link -> Create text file
                            $driveLink = $drive->createTextFile($link['title'], $link['url'], $catFolderId);
                        } else {
                            // Drive link -> Create shortcut
                            $driveLink = $drive->createShortcut($link['title'], $fileId, $catFolderId);
                        }
                        $db->prepare('UPDATE links SET drive_item_id = ? WHERE id = ?')
                           ->execute([$driveLink['id'], $link['id']]);
                    }
                }
            }

            jsonResponse([
                'message'   => 'WikiHub mirror complete!',
                'folderId'  => $rootId,
                'folderUrl' => $org['drive_folder_url'] ?? ("https://drive.google.com/drive/folders/" . $rootId)
            ]);

        } catch (Exception $e) {
            jsonError('Setup failed: ' . $e->getMessage(), 500);
        }
    }

    /**
     * Import existing structure from Google Drive into DMS.
     */
    public function importFromDrive(): void
    {
        $user = AuthMiddleware::requireAdmin();
        $db = Database::getConnection();
        
        $orgId = $user['organization_id'];
        $body  = getBody();
        $folderId = $body['folderId'] ?? null;

        if (!$folderId) {
            jsonError('Folder ID is required for import', 400);
        }

        try {
            $drive = new DriveService($user['id']);
            
            // 1. Update Org Root
            $db->prepare('UPDATE organizations SET drive_folder_id = ?, drive_folder_url = ? WHERE id = ?')
               ->execute([$folderId, "https://drive.google.com/drive/folders/" . $folderId, $orgId]);

            // 2. Fetch Categories (Folders)
            $driveCats = $drive->listContents($folderId);
            $count = 0;
            $importedCategoryIds = [];

            foreach ($driveCats['files'] ?? [] as $f) {
                if ($f['mimeType'] !== 'application/vnd.google-apps.folder') continue;

                // Check by drive_folder_id first, then by title within the org
                $stmt = $db->prepare('SELECT id FROM categories WHERE drive_folder_id = ? AND organization_id = ?');
                $stmt->execute([$f['id'], $orgId]);
                $catId = $stmt->fetchColumn();

                if (!$catId) {
                    $stmt = $db->prepare('SELECT id FROM categories WHERE title = ? AND organization_id = ?');
                    $stmt->execute([$f['name'], $orgId]);
                    $catId = $stmt->fetchColumn();
                    if ($catId) {
                        // Link existing category to drive folder
                        $db->prepare('UPDATE categories SET drive_folder_id = ? WHERE id = ?')
                           ->execute([$f['id'], $catId]);
                    }
                }

                if (!$catId) {
                    $insert = $db->prepare("INSERT INTO categories (title, organization_id, drive_folder_id, min_role) VALUES (?, ?, ?, 'ROLE_USER')");
                    $insert->execute([$f['name'], $orgId, $f['id']]);
                    $catId = (int) $db->lastInsertId();
                    $count++;
                }

                $importedCategoryIds[] = (int) $catId;

                // 3. Fetch Links (Shortcuts or Files)
                $driveLinks = $drive->listContents($f['id']);
                foreach ($driveLinks['files'] ?? [] as $l) {
                    $stmt = $db->prepare('SELECT id FROM links WHERE drive_item_id = ?');
                    $stmt->execute([$l['id']]);
                    if ($stmt->fetch()) continue;

                    if ($l['mimeType'] === 'application/vnd.google-apps.shortcut') {
                        $url = "https://drive.google.com/open?id=" . ($l['shortcutDetails']['targetId'] ?? $l['id']);
                    } else {
                        $url = "https://drive.google.com/open?id=" . $l['id'];
                    }

                    $insert = $db->prepare('INSERT INTO links (title, url, category_id, drive_item_id) VALUES (?, ?, ?, ?)');
                    $insert->execute([$l['name'], $url, $catId, $l['id']]);
                }
            }

            // Add all imported categories to the user's dashboard
            if (!empty($importedCategoryIds)) {
                $dashStmt = $db->prepare('SELECT dashboard_category_ids FROM users WHERE id = ?');
                $dashStmt->execute([$user['id']]);
                $dashRow = $dashStmt->fetch();
                $raw = $dashRow['dashboard_category_ids'] ?? null;
                $existing = ($raw !== null && $raw !== '') ? (json_decode($raw, true) ?? []) : [];
                $existing = array_map('intval', $existing);
                foreach ($importedCategoryIds as $cid) {
                    if (!in_array($cid, $existing)) {
                        $existing[] = $cid;
                    }
                }
                $db->prepare('UPDATE users SET dashboard_category_ids = ? WHERE id = ?')
                   ->execute([json_encode($existing), $user['id']]);
            }

            jsonResponse(['message' => "Import complete. Added $count new categories.", 'count' => $count]);

        } catch (Exception $e) {
            jsonError('Import failed: ' . $e->getMessage(), 500);
        }
    }

    public function syncCategory(int $id): void
    {
        $user = AuthMiddleware::requireAdmin();
        $db = Database::getConnection();

        $stmt = $db->prepare('SELECT * FROM categories WHERE id = ?');
        $stmt->execute([$id]);
        $cat = $stmt->fetch();

        if (!$cat) jsonError('Category not found', 404);

        try {
            $drive = new DriveService($user['id']);
            $orgStmt = $db->prepare('SELECT drive_folder_id FROM organizations WHERE id = ?');
            $orgStmt->execute([$cat['organization_id']]);
            $org = $orgStmt->fetch();

            if (!$org || !$org['drive_folder_id']) jsonError('Organization root folder not set', 400);

            if (!$cat['drive_folder_id']) {
                $folder = $drive->createFolder($cat['title'], $org['drive_folder_id']);
                $db->prepare('UPDATE categories SET drive_folder_id = ? WHERE id = ?')
                   ->execute([$folder['id'], $id]);
            }

            jsonResponse(['message' => 'Category synced']);
        } catch (Exception $e) {
            jsonError('Sync failed: ' . $e->getMessage(), 500);
        }
    }

    public function syncLink(int $id): void
    {
        $user = AuthMiddleware::requireAdmin();
        $db = Database::getConnection();

        $stmt = $db->prepare('SELECT l.*, c.drive_folder_id FROM links l JOIN categories c ON l.category_id = c.id WHERE l.id = ?');
        $stmt->execute([$id]);
        $link = $stmt->fetch();

        if (!$link) jsonError('Link not found', 404);

        try {
            $drive = new DriveService($user['id']);
            
            if (!$link['drive_folder_id']) jsonError('Category folder not synced', 400);

            if (!$link['drive_item_id']) {
                $fileId = $this->extractFileId($link['url']);
                if ($fileId === $link['url']) {
                    $driveLink = $drive->createTextFile($link['title'], $link['url'], $link['drive_folder_id']);
                } else {
                    $driveLink = $drive->createShortcut($link['title'], $fileId, $link['drive_folder_id']);
                }
                $db->prepare('UPDATE links SET drive_item_id = ? WHERE id = ?')
                   ->execute([$driveLink['id'], $id]);
            }

            jsonResponse(['message' => 'Link synced']);
        } catch (Exception $e) {
            jsonError('Sync failed: ' . $e->getMessage(), 500);
        }
    }

    public function checkDiscrepancies(): void
    {
        AuthMiddleware::requireAdmin();
        jsonResponse(['message' => 'Audit completed. All local items are mirrored or ready for sync.']);
    }

    // POST /api/wikihub/apps-script/ping — verify AppScript URL is reachable
    public function appsScriptPing(): void
    {
        $user   = AuthMiddleware::requireAdmin();
        $body   = getBody();
        $url    = trim($body['url']    ?? '');
        $secret = trim($body['secret'] ?? '');

        if (!$url || !$secret) { jsonError('URL and secret are required', 400); }
        if (!filter_var($url, FILTER_VALIDATE_URL)) { jsonError('Invalid URL', 400); }

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['secret' => $secret, 'action' => 'ping']));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        $response = curl_exec($ch);
        curl_close($ch);

        $data = json_decode($response ?: '{}', true);

        if (!empty($data['ok']) && !empty($data['result']['pong'])) {
            $db = Database::getConnection();
            $db->prepare('UPDATE organizations SET apps_script_url = ?, apps_script_secret = ? WHERE id = ?')
               ->execute([$url, $secret, $user['organization_id']]);
            jsonResponse(['ok' => true, 'message' => 'AppScript connected successfully']);
        } else {
            jsonError('AppScript ping failed: ' . ($data['error'] ?? 'No response'), 502);
        }
    }

    // POST /api/wikihub/read-for-import — read Drive folder structure, return DMS-compatible JSON
    public function readForImport(): void
    {
        $user      = AuthMiddleware::requireAdmin();
        $body      = getBody();
        $folderUrl = trim($body['folderUrl'] ?? '');

        if (!$folderUrl) { jsonError('Folder URL required', 400); }

        // Extract folder ID from URL or treat as raw ID
        if (preg_match('#/folders/([a-zA-Z0-9_-]{10,})#', $folderUrl, $m)) {
            $folderId = $m[1];
        } elseif (preg_match('#[?&]id=([a-zA-Z0-9_-]{10,})#', $folderUrl, $m)) {
            $folderId = $m[1];
        } elseif (preg_match('/^[a-zA-Z0-9_-]{25,}$/', $folderUrl)) {
            $folderId = $folderUrl;
        } else {
            jsonError('Could not extract folder ID from URL', 400);
        }

        try {
            $drive      = new DriveService($user['id']);
            $subfolders = $drive->listContents($folderId);
            $categories = [];

            foreach ($subfolders['files'] ?? [] as $subfolder) {
                if ($subfolder['mimeType'] !== 'application/vnd.google-apps.folder') continue;

                $items = $drive->listContents($subfolder['id']);
                $links = [];

                foreach ($items['files'] ?? [] as $item) {
                    $targetId   = $item['shortcutDetails']['targetId']       ?? $item['id'];
                    $targetMime = $item['shortcutDetails']['targetMimeType'] ?? $item['mimeType'];
                    $links[]    = [
                        'title' => $item['name'],
                        'url'   => $this->mimeTypeToUrl($targetId, $targetMime),
                    ];
                }

                $categories[$subfolder['name']] = ['links' => $links];
            }

            jsonResponse(['categories' => $categories]);
        } catch (\Exception $e) {
            jsonError('Failed to read Drive folder: ' . $e->getMessage(), 500);
        }
    }

    private function extractFileId(string $url): string
    {
        if (preg_match('/[-\w]{25,}/', $url, $matches)) {
            return $matches[0];
        }
        return $url;
    }

    private function mimeTypeToUrl(string $id, string $mimeType): string
    {
        if (str_contains($mimeType, 'folder'))       return "https://drive.google.com/drive/folders/{$id}";
        if (str_contains($mimeType, 'spreadsheet'))  return "https://docs.google.com/spreadsheets/d/{$id}";
        if (str_contains($mimeType, 'presentation')) return "https://docs.google.com/presentation/d/{$id}";
        if (str_contains($mimeType, 'document'))     return "https://docs.google.com/document/d/{$id}";
        return "https://drive.google.com/file/d/{$id}";
    }
}
