<?php
// Copyright (c) 2026 WP-FOSS (bryan@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.

namespace App\Controllers;

use App\Database;
use App\Middleware\AuthMiddleware;
use App\Helpers\ActivityLogHelper;

class AnnouncementsController
{
    public function create(): void
    {
        $admin = AuthMiddleware::requireOwner();
        $db    = Database::getConnection();
        $body  = getBody();

        $message    = trim($body['message']    ?? '');
        $targetType = $body['targetType']      ?? 'all';
        $targetId   = $body['targetId']        ?? null;
        $expiresAt  = $body['expiresAt']       ?? null;

        if (!$message) { jsonError('Message is required', 400); }
        if (!in_array($targetType, ['all', 'org', 'role'], true)) {
            jsonError('Invalid targetType', 400);
        }

        // Insert announcement
        $stmt = $db->prepare(
            'INSERT INTO platform_announcements (message, target_type, target_id, created_by, expires_at)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $message, $targetType,
            $targetId ? (string) $targetId : null,
            (int) $admin['id'],
            $expiresAt ?: null,
        ]);
        $announcementId = (int) $db->lastInsertId();

        // Bulk-insert notifications for targeted users
        $this->bulkInsertNotifications($db, $announcementId, $message, $targetType, $targetId);

        ActivityLogHelper::log($db, (int) $admin['id'], $admin['username'], null,
            'announcement_created', 'announcement', $announcementId);

        jsonResponse(['message' => 'Announcement created', 'id' => $announcementId], 201);
    }

    public function list(): void
    {
        AuthMiddleware::requireOwner();
        $db = Database::getConnection();

        $stmt = $db->query(
            'SELECT pa.*, u.username AS created_by_username
             FROM platform_announcements pa
             LEFT JOIN users u ON u.id = pa.created_by
             ORDER BY pa.created_at DESC
             LIMIT 100'
        );
        $rows = $stmt->fetchAll();

        jsonResponse(array_map(function ($a) {
            return [
                'id'                => (int) $a['id'],
                'message'           => $a['message'],
                'targetType'        => $a['target_type'],
                'targetId'          => $a['target_id'],
                'createdBy'         => (int) $a['created_by'],
                'createdByUsername' => $a['created_by_username'],
                'expiresAt'         => $a['expires_at'],
                'createdAt'         => $a['created_at'],
            ];
        }, $rows));
    }

    public function dismiss(int $id): void
    {
        $user = AuthMiddleware::authenticate();
        $db   = Database::getConnection();

        $db->prepare(
            'INSERT IGNORE INTO announcement_dismissals (announcement_id, user_id) VALUES (?, ?)'
        )->execute([$id, (int) $user['id']]);

        jsonResponse(['message' => 'Announcement dismissed']);
    }

    private function bulkInsertNotifications(\PDO $db, int $announcementId, string $message, string $targetType, $targetId): void
    {
        $notifMessage = $message;

        if ($targetType === 'all') {
            $db->prepare(
                "INSERT INTO notifications (user_id, type, message)
                 SELECT id, 'announcement', ? FROM users WHERE verified = 1"
            )->execute([$notifMessage]);
        } elseif ($targetType === 'org' && $targetId) {
            $db->prepare(
                "INSERT INTO notifications (user_id, type, message)
                 SELECT id, 'announcement', ? FROM users WHERE organization_id = ? AND verified = 1"
            )->execute([$notifMessage, (int) $targetId]);
        } elseif ($targetType === 'role' && $targetId) {
            $db->prepare(
                "INSERT INTO notifications (user_id, type, message)
                 SELECT DISTINCT u.id, 'announcement', ?
                 FROM users u JOIN user_roles r ON r.user_id = u.id
                 WHERE r.role = ? AND u.verified = 1"
            )->execute([$notifMessage, (string) $targetId]);
        }
    }
}
