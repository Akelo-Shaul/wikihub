<?php
// Copyright (c) 2026 WP-FOSS (hello@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.

namespace App\Helpers;

class ActivityLogHelper
{
    public static function log(
        \PDO $db,
        ?int $actorId,
        ?string $actorUsername,
        ?int $orgId,
        string $action,
        ?string $targetType = null,
        ?int $targetId = null,
        array $details = []
    ): void {
        $db->prepare(
            'INSERT INTO activity_log
             (actor_id, actor_username, org_id, action, target_type, target_id, details)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $actorId, $actorUsername, $orgId, $action,
            $targetType, $targetId,
            $details ? json_encode($details) : null
        ]);
    }
}
