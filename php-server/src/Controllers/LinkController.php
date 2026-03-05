<?php
// Copyright (c) 2026 WP-FOSS (hello@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.

namespace App\Controllers;

use App\Database;
use App\Middleware\AuthMiddleware;

class LinkController
{
    public function create(int $categoryId): void
    {
        $user  = AuthMiddleware::requireAdmin();

        $body  = getBody();
        $title = trim($body['title'] ?? '');
        $url   = trim($body['url']   ?? '');
        $desc  = trim($body['description'] ?? '');

        if (!$title || !$url) {
            jsonError('Title and URL are required', 400);
        }

        $db   = Database::getConnection();
        $stmt = $db->prepare('SELECT id, organization_id, title, visibility FROM categories WHERE id = ?');
        $stmt->execute([$categoryId]);
        $cat = $stmt->fetch();
        if (!$cat) {
            jsonError('Category not found', 404);
        }
        if ($cat['organization_id'] === null
            || (int) $cat['organization_id'] !== (int) $user['organization_id']) {
            jsonError('Category not found', 404);
        }

        $stmt = $db->prepare('INSERT INTO links (title, url, category_id, description) VALUES (?, ?, ?, ?)');
        $stmt->execute([$title, $url, $categoryId, $desc ?: null]);
        $newId = (int) $db->lastInsertId();

        // Notify only users who can see this category
        $catTitle   = $cat['title']      ?? 'a category';
        $visibility = $cat['visibility'] ?? 'public';
        $msg        = $user['username'] . ' added "' . $title . '" to ' . $catTitle;
        try {
            $db->prepare(
                "INSERT INTO notifications (user_id, type, message)
                 SELECT DISTINCT u.id, 'link_added', ?
                 FROM users u
                 WHERE u.organization_id = ? AND u.verified = 1 AND u.id != ?
                   AND (
                       ? = 'public'
                       OR EXISTS (
                           SELECT 1 FROM category_role_access cra
                           JOIN user_roles ur ON ur.role = cra.role_name AND ur.user_id = u.id
                           WHERE cra.category_id = ?
                       )
                       OR EXISTS (
                           SELECT 1 FROM user_roles ur2
                           WHERE ur2.user_id = u.id AND ur2.role IN ('ROLE_ADMIN', 'ROLE_OWNER')
                       )
                   )"
            )->execute([$msg, $user['organization_id'], (int) $user['id'], $visibility, $categoryId]);
        } catch (\PDOException $e) { /* notifications table may not exist yet */ }

        $stmt = $db->prepare('SELECT * FROM links WHERE id = ?');
        $stmt->execute([$newId]);

        jsonResponse($this->format($stmt->fetch()), 201);
    }

    public function update(int $id): void
    {
        $user = AuthMiddleware::requireAdmin();

        $db   = Database::getConnection();
        $stmt = $db->prepare(
            'SELECT l.*, c.organization_id AS cat_org_id
             FROM links l JOIN categories c ON c.id = l.category_id
             WHERE l.id = ?'
        );
        $stmt->execute([$id]);
        $link = $stmt->fetch();

        if (!$link) {
            jsonError('Link not found', 404);
        }
        // Org admins may only update their own org's links
        if (!in_array('ROLE_OWNER', $user['roles'])) {
            if ($link['cat_org_id'] === null
                || (int) $link['cat_org_id'] !== (int) $user['organization_id']) {
                jsonError('Link not found', 404);
            }
        }

        $body  = getBody();
        $title = trim($body['title']       ?? $link['title']);
        $url   = trim($body['url']         ?? $link['url']);
        $desc  = array_key_exists('description', $body)
                     ? trim($body['description'])
                     : ($link['description'] ?? '');

        $stmt = $db->prepare('UPDATE links SET title = ?, url = ?, description = ? WHERE id = ?');
        $stmt->execute([$title, $url, $desc ?: null, $id]);

        $stmt = $db->prepare('SELECT * FROM links WHERE id = ?');
        $stmt->execute([$id]);

        jsonResponse($this->format($stmt->fetch()));
    }

    public function delete(int $id): void
    {
        $user = AuthMiddleware::requireAdmin();

        $db   = Database::getConnection();

        // Org admins may only delete their own org's links
        if (!in_array('ROLE_OWNER', $user['roles'])) {
            $check = $db->prepare(
                'SELECT c.organization_id
                 FROM links l JOIN categories c ON c.id = l.category_id
                 WHERE l.id = ?'
            );
            $check->execute([$id]);
            $row = $check->fetch();
            if (!$row || $row['organization_id'] === null
                      || (int) $row['organization_id'] !== (int) $user['organization_id']) {
                jsonError('Link not found', 404);
            }
        }

        $stmt = $db->prepare('DELETE FROM links WHERE id = ?');
        $stmt->execute([$id]);

        if ($stmt->rowCount() === 0) {
            jsonError('Link not found', 404);
        }

        jsonResponse(['message' => 'Link deleted successfully!']);
    }

    public function archive(int $id): void
    {
        $user = AuthMiddleware::authenticate();
        $db   = Database::getConnection();

        // Users may only archive links visible to their org (own org or global)
        $check = $db->prepare(
            'SELECT c.organization_id
             FROM links l JOIN categories c ON c.id = l.category_id
             WHERE l.id = ?'
        );
        $check->execute([$id]);
        $row = $check->fetch();
        if (!$row) { jsonError('Link not found', 404); }
        if ($row['organization_id'] !== null
            && (int) $row['organization_id'] !== (int) ($user['organization_id'] ?? -1)) {
            jsonError('Link not found', 404);
        }

        $stmt = $db->prepare('UPDATE links SET is_archived = 1 WHERE id = ?');
        $stmt->execute([$id]);
        if ($stmt->rowCount() === 0) { jsonError('Link not found', 404); }
        jsonResponse(['message' => 'Link archived']);
    }

    public function restore(int $id): void
    {
        $user = AuthMiddleware::authenticate();
        $db   = Database::getConnection();

        // Users may only restore links visible to their org (own org or global)
        $check = $db->prepare(
            'SELECT c.organization_id
             FROM links l JOIN categories c ON c.id = l.category_id
             WHERE l.id = ?'
        );
        $check->execute([$id]);
        $row = $check->fetch();
        if (!$row) { jsonError('Link not found', 404); }
        if ($row['organization_id'] !== null
            && (int) $row['organization_id'] !== (int) ($user['organization_id'] ?? -1)) {
            jsonError('Link not found', 404);
        }

        $stmt = $db->prepare('UPDATE links SET is_archived = 0 WHERE id = ?');
        $stmt->execute([$id]);
        if ($stmt->rowCount() === 0) { jsonError('Link not found', 404); }
        jsonResponse(['message' => 'Link restored']);
    }

    public function getArchived(): void
    {
        $user  = AuthMiddleware::authenticate();
        $db    = Database::getConnection();
        $orgId = $user['organization_id'] ?? null;

        if ($orgId) {
            $stmt = $db->prepare(
                'SELECT l.id, l.title, l.url, l.description, l.category_id,
                        c.title AS category_title
                 FROM links l
                 JOIN categories c ON c.id = l.category_id
                 WHERE l.is_archived = 1 AND c.organization_id = ?
                 ORDER BY c.title, l.title'
            );
            $stmt->execute([$orgId]);
        } else {
            $stmt = $db->prepare(
                'SELECT l.id, l.title, l.url, l.description, l.category_id,
                        c.title AS category_title
                 FROM links l
                 JOIN categories c ON c.id = l.category_id
                 WHERE l.is_archived = 1
                 ORDER BY c.title, l.title'
            );
            $stmt->execute();
        }

        $rows = $stmt->fetchAll();
        jsonResponse(array_map(fn($r) => [
            'id'            => (int) $r['id'],
            'title'         => $r['title'],
            'url'           => $r['url'],
            'description'   => $r['description'],
            'categoryId'    => (int) $r['category_id'],
            'categoryTitle' => $r['category_title'],
        ], $rows));
    }

    public function updateOrder(int $categoryId): void
    {
        $user    = AuthMiddleware::authenticate();
        $body    = getBody();
        $linkIds = $body['linkIds'] ?? [];

        if (!is_array($linkIds)) {
            jsonError('linkIds must be an array', 400);
        }

        $db   = Database::getConnection();
        $stmt = $db->prepare('SELECT dashboard_link_ids FROM users WHERE id = ?');
        $stmt->execute([$user['id']]);
        $row = $stmt->fetch();

        $linkOrderMap                       = json_decode($row['dashboard_link_ids'] ?? '{}', true) ?? [];
        $linkOrderMap[(string) $categoryId] = array_map('intval', $linkIds);

        $stmt = $db->prepare('UPDATE users SET dashboard_link_ids = ? WHERE id = ?');
        $stmt->execute([json_encode($linkOrderMap), $user['id']]);

        jsonResponse(['message' => 'Link order updated successfully!']);
    }

    public function move(int $id): void
    {
        $user = AuthMiddleware::authenticate();
        $db   = Database::getConnection();

        $body         = getBody();
        $toCategoryId = (int) ($body['toCategoryId'] ?? 0);
        if (!$toCategoryId) { jsonError('toCategoryId is required', 400); }

        // Verify link exists and belongs to user's org
        $linkStmt = $db->prepare(
            'SELECT l.*, c.organization_id AS cat_org_id
             FROM links l JOIN categories c ON c.id = l.category_id
             WHERE l.id = ?'
        );
        $linkStmt->execute([$id]);
        $link = $linkStmt->fetch();
        if (!$link) { jsonError('Link not found', 404); }

        if (!in_array('ROLE_OWNER', $user['roles'])) {
            if ((int) ($link['cat_org_id'] ?? -1) !== (int) $user['organization_id']) {
                jsonError('Link not found', 404);
            }
        }

        // Verify target category belongs to same org
        $catStmt = $db->prepare('SELECT id, organization_id FROM categories WHERE id = ?');
        $catStmt->execute([$toCategoryId]);
        $toCat = $catStmt->fetch();
        if (!$toCat) { jsonError('Target category not found', 404); }

        if (!in_array('ROLE_OWNER', $user['roles'])) {
            if ((int) ($toCat['organization_id'] ?? -1) !== (int) $user['organization_id']) {
                jsonError('Target category not found', 404);
            }
        }

        // Get max display_order in target category
        $maxOrder = $db->prepare('SELECT COALESCE(MAX(display_order), 0) + 1 FROM links WHERE category_id = ?');
        $maxOrder->execute([$toCategoryId]);
        $newOrder = (int) $maxOrder->fetchColumn();

        $db->prepare('UPDATE links SET category_id = ?, display_order = ? WHERE id = ?')
           ->execute([$toCategoryId, $newOrder, $id]);

        $stmt = $db->prepare('SELECT * FROM links WHERE id = ?');
        $stmt->execute([$id]);

        jsonResponse($this->format($stmt->fetch()));
    }

    public function duplicate(int $id): void
    {
        $user = AuthMiddleware::authenticate();
        $db   = Database::getConnection();

        $body          = getBody();
        $toCategoryIds = array_map('intval', $body['toCategoryIds'] ?? []);
        if (empty($toCategoryIds)) { jsonError('toCategoryIds is required', 400); }

        // Verify link exists and belongs to user's org
        $linkStmt = $db->prepare(
            'SELECT l.*, c.organization_id AS cat_org_id
             FROM links l JOIN categories c ON c.id = l.category_id
             WHERE l.id = ?'
        );
        $linkStmt->execute([$id]);
        $link = $linkStmt->fetch();
        if (!$link) { jsonError('Link not found', 404); }

        if (!in_array('ROLE_OWNER', $user['roles'])) {
            if ((int) ($link['cat_org_id'] ?? -1) !== (int) $user['organization_id']) {
                jsonError('Link not found', 404);
            }
        }

        $newLinks = [];
        $insertStmt = $db->prepare(
            'INSERT INTO links (title, url, description, category_id, display_order)
             SELECT title, url, description, ?, COALESCE((SELECT MAX(display_order) + 1 FROM links WHERE category_id = ?), 1)
             FROM links WHERE id = ?'
        );

        foreach ($toCategoryIds as $catId) {
            // Verify target category
            $catStmt = $db->prepare('SELECT id, organization_id FROM categories WHERE id = ?');
            $catStmt->execute([$catId]);
            $toCat = $catStmt->fetch();
            if (!$toCat) { continue; }

            if (!in_array('ROLE_OWNER', $user['roles'])) {
                if ((int) ($toCat['organization_id'] ?? -1) !== (int) $user['organization_id']) { continue; }
            }

            $insertStmt->execute([$catId, $catId, $id]);
            $newId = (int) $db->lastInsertId();

            $fetchStmt = $db->prepare('SELECT * FROM links WHERE id = ?');
            $fetchStmt->execute([$newId]);
            $newLink = $fetchStmt->fetch();
            if ($newLink) {
                $newLinks[] = array_merge($this->format($newLink), ['categoryId' => $catId]);
            }
        }

        jsonResponse($newLinks);
    }

    private function format(array $link): array
    {
        return [
            'id'          => (int) $link['id'],
            'title'       => $link['title'],
            'url'         => $link['url'],
            'description' => $link['description'] ?? null,
        ];
    }
}
