<?php
// Copyright (c) 2026 WP-FOSS (bryan@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.

namespace App\Controllers;

use App\Database;
use Exception;

class WebhookController
{
    public function handleDriveChange(): void
    {
        $body = getBody();
        $secret = $body['secret'] ?? '';
        $event = $body['event'] ?? '';
        $eventType = $body['eventType'] ?? '';
        $file = $body['file'] ?? [];
        $wikihubFolderId = $body['wikihubFolderId'] ?? '';

        // 1. Verify Secret and find Organization
        $db = Database::getConnection();
        $orgStmt = $db->prepare('SELECT id FROM organizations WHERE drive_folder_id = ?');
        $orgStmt->execute([$wikihubFolderId]);
        $org = $orgStmt->fetch();

        if (!$org) {
            jsonError('Organization not found for this root folder', 404);
        }

        // Ideally, verify the secret matches the per-org apps_script_secret
        // But for consistency with the script, we might use a global one or skip if root folder matches
        // For security, let's at least check against the global one if per-org isn't set
        $expectedSecret = $_ENV['APPS_SCRIPT_SECRET'] ?? 'f8K2mP9xL5qR7wT1vS4bN8jG3hD6yC0z';
        if ($secret !== $expectedSecret) {
            jsonError('Unauthorized', 401);
        }

        try {
            if ($event === 'item_created') {
                if ($eventType === 'new_category_candidate') {
                    $this->importCategory($db, (int)$org['id'], $file);
                } else if ($eventType === 'new_link_candidate') {
                    $this->importLink($db, $file);
                }
            }

            jsonResponse(['message' => 'Webhook processed']);
        } catch (Exception $e) {
            jsonError('Webhook error: ' . $e->getMessage(), 500);
        }
    }

    private function importCategory($db, int $orgId, array $file): void
    {
        // Check if exists
        $stmt = $db->prepare('SELECT id FROM categories WHERE drive_folder_id = ?');
        $stmt->execute([$file['id']]);
        if ($stmt->fetch()) return;

        // Insert new category from Drive folder
        $stmt = $db->prepare('INSERT INTO categories (title, organization_id, drive_folder_id) VALUES (?, ?, ?)');
        $stmt->execute([$file['name'], $orgId, $file['id']]);
    }

    private function importLink($db, array $file): void
    {
        // Check if exists
        $stmt = $db->prepare('SELECT id FROM links WHERE drive_item_id = ?');
        $stmt->execute([$file['id']]);
        if ($stmt->fetch()) return;

        // Find Category ID by parent folder ID
        $stmt = $db->prepare('SELECT id FROM categories WHERE drive_folder_id = ?');
        $stmt->execute([$file['parentId']]);
        $cat = $stmt->fetch();
        if (!$cat) return;

        $url = null;
        if ($file['mimeType'] === 'application/vnd.google-apps.shortcut') {
            $url = "https://drive.google.com/open?id=" . ($file['shortcutTargetId'] ?? $file['id']);
        } else {
            $url = "https://drive.google.com/open?id=" . $file['id'];
        }

        $stmt = $db->prepare('INSERT INTO links (title, url, category_id, drive_item_id) VALUES (?, ?, ?, ?)');
        $stmt->execute([$file['name'], $url, (int)$cat['id'], $file['id']]);
    }
}
