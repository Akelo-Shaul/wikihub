<?php

namespace App\Controllers;

use App\Database;
use App\Middleware\AuthMiddleware;

class LinkController
{
    public function create(int $categoryId): void
    {
        AuthMiddleware::requireAdmin();

        $body  = getBody();
        $title = trim($body['title'] ?? '');
        $url   = trim($body['url']   ?? '');

        if (!$title || !$url) {
            jsonError('Title and URL are required', 400);
        }

        $db   = Database::getConnection();
        $stmt = $db->prepare('SELECT id FROM categories WHERE id = ?');
        $stmt->execute([$categoryId]);
        if (!$stmt->fetch()) {
            jsonError('Category not found', 404);
        }

        $stmt = $db->prepare('INSERT INTO links (title, url, category_id) VALUES (?, ?, ?)');
        $stmt->execute([$title, $url, $categoryId]);
        $newId = (int) $db->lastInsertId();

        $stmt = $db->prepare('SELECT * FROM links WHERE id = ?');
        $stmt->execute([$newId]);

        jsonResponse($this->format($stmt->fetch()), 201);
    }

    public function update(int $id): void
    {
        AuthMiddleware::requireAdmin();

        $db   = Database::getConnection();
        $stmt = $db->prepare('SELECT * FROM links WHERE id = ?');
        $stmt->execute([$id]);
        $link = $stmt->fetch();

        if (!$link) {
            jsonError('Link not found', 404);
        }

        $body  = getBody();
        $title = trim($body['title'] ?? $link['title']);
        $url   = trim($body['url']   ?? $link['url']);

        $stmt = $db->prepare('UPDATE links SET title = ?, url = ? WHERE id = ?');
        $stmt->execute([$title, $url, $id]);

        $stmt = $db->prepare('SELECT * FROM links WHERE id = ?');
        $stmt->execute([$id]);

        jsonResponse($this->format($stmt->fetch()));
    }

    public function delete(int $id): void
    {
        AuthMiddleware::requireAdmin();

        $db   = Database::getConnection();
        $stmt = $db->prepare('DELETE FROM links WHERE id = ?');
        $stmt->execute([$id]);

        if ($stmt->rowCount() === 0) {
            jsonError('Link not found', 404);
        }

        jsonResponse(['message' => 'Link deleted successfully!']);
    }

    public function archive(int $id): void
    {
        AuthMiddleware::authenticate();
        $db   = Database::getConnection();
        $stmt = $db->prepare('UPDATE links SET is_archived = 1 WHERE id = ?');
        $stmt->execute([$id]);
        if ($stmt->rowCount() === 0) { jsonError('Link not found', 404); }
        jsonResponse(['message' => 'Link archived']);
    }

    public function restore(int $id): void
    {
        AuthMiddleware::authenticate();
        $db   = Database::getConnection();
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

    private function format(array $link): array
    {
        return [
            'id'    => (int) $link['id'],
            'title' => $link['title'],
            'url'   => $link['url'],
        ];
    }
}
