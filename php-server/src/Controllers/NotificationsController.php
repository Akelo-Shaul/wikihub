<?php
// Copyright (c) 2026 WP-FOSS (bryan@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.

namespace App\Controllers;

use App\Database;
use App\Middleware\AuthMiddleware;

class NotificationsController
{
    public function index(): void
    {
        $user = AuthMiddleware::authenticate();
        $db   = Database::getConnection();
        $uid  = (int) $user['id'];

        $notifStmt = $db->prepare(
            'SELECT id, type, message, data, read_at, created_at
             FROM notifications
             WHERE user_id = ?
             ORDER BY created_at DESC
             LIMIT 20'
        );
        $notifStmt->execute([$uid]);
        $notifications = $notifStmt->fetchAll();

        $unreadCount = 0;
        foreach ($notifications as $n) {
            if ($n['read_at'] === null) {
                $unreadCount++;
            }
        }

        // Active announcements not yet dismissed by this user
        $annStmt = $db->prepare(
            'SELECT pa.id, pa.message, pa.target_type, pa.target_id, pa.expires_at, pa.created_at
             FROM platform_announcements pa
             WHERE (pa.expires_at IS NULL OR pa.expires_at > NOW())
               AND NOT EXISTS (
                   SELECT 1 FROM announcement_dismissals ad
                   WHERE ad.announcement_id = pa.id AND ad.user_id = ?
               )
             ORDER BY pa.created_at DESC'
        );
        $annStmt->execute([$uid]);
        $announcements = $annStmt->fetchAll();

        jsonResponse([
            'notifications' => array_map([$this, 'formatNotification'], $notifications),
            'announcements' => array_map([$this, 'formatAnnouncement'], $announcements),
            'unreadCount'   => $unreadCount,
        ]);
    }

    public function markRead(int $id): void
    {
        $user = AuthMiddleware::authenticate();
        $db   = Database::getConnection();

        $db->prepare(
            'UPDATE notifications SET read_at = NOW() WHERE id = ? AND user_id = ?'
        )->execute([$id, (int) $user['id']]);

        jsonResponse(['message' => 'Marked as read']);
    }

    public function markAllRead(): void
    {
        $user = AuthMiddleware::authenticate();
        $db   = Database::getConnection();

        $db->prepare(
            'UPDATE notifications SET read_at = NOW() WHERE user_id = ? AND read_at IS NULL'
        )->execute([(int) $user['id']]);

        jsonResponse(['message' => 'All notifications marked as read']);
    }

    private function formatNotification(array $n): array
    {
        return [
            'id'        => (int) $n['id'],
            'type'      => $n['type'],
            'message'   => $n['message'],
            'data'      => $n['data'] ? json_decode($n['data'], true) : null,
            'readAt'    => $n['read_at'],
            'createdAt' => $n['created_at'],
        ];
    }

    private function formatAnnouncement(array $a): array
    {
        return [
            'id'         => (int) $a['id'],
            'message'    => $a['message'],
            'targetType' => $a['target_type'],
            'targetId'   => $a['target_id'],
            'expiresAt'  => $a['expires_at'],
            'createdAt'  => $a['created_at'],
        ];
    }
}
