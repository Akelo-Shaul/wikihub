<?php

namespace App\Controllers;

use App\Database;
use App\Middleware\AuthMiddleware;
use PDO;

class CategoryController
{
    // ── Public endpoints ───────────────────────────────────────────────────────

    public function available(): void
    {
        $user    = AuthMiddleware::authenticate();
        $db      = Database::getConnection();
        $isAdmin = in_array('ROLE_ADMIN', $user['roles']);

        $all          = $this->getVisibleCategories($db, $isAdmin);
        $dashboardIds = $this->getDashboardIds($user);

        // If dashboard is empty (default mode): show all on dashboard, nothing available
        if (empty($dashboardIds)) {
            jsonResponse([]);
        }

        $available = array_filter($all, fn($c) => !in_array((int) $c['id'], $dashboardIds));

        jsonResponse(array_values(
            array_map(fn($c) => $this->formatCategory($c, $db, $user), $available)
        ));
    }

    public function dashboard(): void
    {
        $user    = AuthMiddleware::authenticate();
        $db      = Database::getConnection();
        $isAdmin = in_array('ROLE_ADMIN', $user['roles']);

        $all          = $this->getVisibleCategories($db, $isAdmin);
        $dashboardIds = $this->getDashboardIds($user);

        if (empty($dashboardIds)) {
            // Default mode: show everything in natural order
            jsonResponse(array_map(fn($c) => $this->formatCategory($c, $db, $user), $all));
            return;
        }

        // Custom mode: show only the saved IDs in saved order
        $catMap = array_column($all, null, 'id');
        $result = [];
        foreach ($dashboardIds as $id) {
            if (isset($catMap[$id])) {
                $result[] = $this->formatCategory($catMap[$id], $db, $user);
            }
        }

        jsonResponse($result);
    }

    public function create(): void
    {
        $user  = AuthMiddleware::requireAdmin();
        $body  = getBody();
        $title = trim($body['title'] ?? '');

        if (!$title) {
            jsonError('Title is required', 400);
        }

        $db   = Database::getConnection();
        $stmt = $db->prepare("INSERT INTO categories (title, min_role) VALUES (?, 'ROLE_USER')");
        $stmt->execute([$title]);
        $categoryId = (int) $db->lastInsertId();

        // Auto-add to creator's dashboard
        $this->addCategoryToUserDashboard($db, (int) $user['id'], $categoryId);

        $stmt = $db->prepare('SELECT * FROM categories WHERE id = ?');
        $stmt->execute([$categoryId]);
        $cat = $stmt->fetch();

        jsonResponse($this->formatCategory($cat, $db, $user), 201);
    }

    public function rename(int $id): void
    {
        $user  = AuthMiddleware::requireAdmin();
        $body  = getBody();
        $title = trim($body['title'] ?? '');

        if (!$title) {
            jsonError('Title is required', 400);
        }

        $db   = Database::getConnection();
        $stmt = $db->prepare('UPDATE categories SET title = ? WHERE id = ?');
        $stmt->execute([$title, $id]);

        if ($stmt->rowCount() === 0) {
            // Check if category exists
            $check = $db->prepare('SELECT id FROM categories WHERE id = ?');
            $check->execute([$id]);
            if (!$check->fetch()) {
                jsonError('Category not found', 404);
            }
        }

        $stmt = $db->prepare('SELECT * FROM categories WHERE id = ?');
        $stmt->execute([$id]);
        $cat = $stmt->fetch();

        jsonResponse($this->formatCategory($cat, $db, $user));
    }

    public function updateDashboardOrder(): void
    {
        $user        = AuthMiddleware::authenticate();
        $body        = getBody();
        $categoryIds = $body['categoryIds'] ?? [];

        if (!is_array($categoryIds)) {
            jsonError('categoryIds must be an array', 400);
        }

        $db   = Database::getConnection();
        $stmt = $db->prepare('UPDATE users SET dashboard_category_ids = ? WHERE id = ?');
        $stmt->execute([json_encode(array_map('intval', $categoryIds)), $user['id']]);

        jsonResponse(['message' => 'Dashboard order updated!']);
    }

    public function addToUser(int $id): void
    {
        $user = AuthMiddleware::authenticate();
        $db   = Database::getConnection();

        $stmt = $db->prepare('SELECT id FROM categories WHERE id = ?');
        $stmt->execute([$id]);
        if (!$stmt->fetch()) {
            jsonError('Category not found', 404);
        }

        // If user is currently in default mode (empty dashboardIds), we need to
        // transition them to custom mode with all current visible categories first,
        // then add the requested one.
        $dashboardIds = $this->getDashboardIds($user);
        if (empty($dashboardIds)) {
            $isAdmin = in_array('ROLE_ADMIN', $user['roles']);
            $all     = $this->getVisibleCategories($db, $isAdmin);
            foreach ($all as $cat) {
                $dashboardIds[] = (int) $cat['id'];
            }
        }

        if (!in_array($id, $dashboardIds)) {
            $dashboardIds[] = $id;
        }

        $stmt = $db->prepare('UPDATE users SET dashboard_category_ids = ? WHERE id = ?');
        $stmt->execute([json_encode($dashboardIds), $user['id']]);

        jsonResponse(['message' => 'Category added to dashboard!']);
    }

    public function removeFromUser(int $id): void
    {
        $user = AuthMiddleware::authenticate();
        $db   = Database::getConnection();

        // If in default mode, transition to custom mode first
        $dashboardIds = $this->getDashboardIds($user);
        if (empty($dashboardIds)) {
            $isAdmin = in_array('ROLE_ADMIN', $user['roles']);
            $all     = $this->getVisibleCategories($db, $isAdmin);
            $dashboardIds = array_map(fn($c) => (int) $c['id'], $all);
        }

        $dashboardIds = array_values(array_filter($dashboardIds, fn($cid) => $cid !== $id));

        // Also remove from link order map
        $stmt = $db->prepare('SELECT dashboard_link_ids FROM users WHERE id = ?');
        $stmt->execute([$user['id']]);
        $row = $stmt->fetch();

        $linkOrderMap = json_decode($row['dashboard_link_ids'] ?? '{}', true) ?? [];
        unset($linkOrderMap[(string) $id]);

        $stmt = $db->prepare(
            'UPDATE users SET dashboard_category_ids = ?, dashboard_link_ids = ? WHERE id = ?'
        );
        $stmt->execute([json_encode($dashboardIds), json_encode($linkOrderMap), $user['id']]);

        jsonResponse(['message' => 'Category removed from dashboard!']);
    }

    public function delete(int $id): void
    {
        AuthMiddleware::requireAdmin();

        $db   = Database::getConnection();
        $stmt = $db->prepare('DELETE FROM categories WHERE id = ?');
        $stmt->execute([$id]);

        if ($stmt->rowCount() === 0) {
            jsonError('Category not found', 404);
        }

        jsonResponse(['message' => 'Category deleted!']);
    }

    // ── Private helpers ────────────────────────────────────────────────────────

    private function getVisibleCategories(PDO $db, bool $isAdmin): array
    {
        if ($isAdmin) {
            $stmt = $db->query('SELECT * FROM categories ORDER BY id');
        } else {
            $stmt = $db->prepare("SELECT * FROM categories WHERE min_role = 'ROLE_USER' ORDER BY id");
            $stmt->execute();
        }
        return $stmt->fetchAll();
    }

    private function getDashboardIds(array $user): array
    {
        $raw = $user['dashboard_category_ids'] ?? null;
        if ($raw === null || $raw === '') {
            return [];
        }
        $ids = json_decode($raw, true) ?? [];
        return array_map('intval', $ids);
    }

    private function getLinksForCategory(PDO $db, int $categoryId, array $user): array
    {
        $stmt = $db->prepare('SELECT * FROM links WHERE category_id = ? ORDER BY id');
        $stmt->execute([$categoryId]);
        $links = $stmt->fetchAll();

        $linkOrderMap = json_decode($user['dashboard_link_ids'] ?? '{}', true) ?? [];
        $orderedIds   = $linkOrderMap[(string) $categoryId] ?? [];

        if (!empty($orderedIds)) {
            $linkMap = array_column($links, null, 'id');
            $ordered = [];
            foreach ($orderedIds as $lid) {
                if (isset($linkMap[$lid])) {
                    $ordered[] = $linkMap[$lid];
                }
            }
            // Append any links not yet in the saved order
            foreach ($links as $link) {
                if (!in_array((int) $link['id'], $orderedIds)) {
                    $ordered[] = $link;
                }
            }
            $links = $ordered;
        }

        return array_map(fn($l) => [
            'id'    => (int) $l['id'],
            'title' => $l['title'],
            'url'   => $l['url'],
        ], $links);
    }

    private function formatCategory(array $cat, PDO $db, array $user): array
    {
        return [
            'id'      => (int) $cat['id'],
            'title'   => $cat['title'],
            'minRole' => $cat['min_role'],
            'links'   => $this->getLinksForCategory($db, (int) $cat['id'], $user),
        ];
    }

    private function addCategoryToUserDashboard(PDO $db, int $userId, int $categoryId): void
    {
        $stmt = $db->prepare('SELECT dashboard_category_ids FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $row = $stmt->fetch();

        $raw    = $row['dashboard_category_ids'] ?? null;
        $catIds = ($raw !== null && $raw !== '') ? (json_decode($raw, true) ?? []) : [];
        $catIds = array_map('intval', $catIds);

        if (!in_array($categoryId, $catIds)) {
            $catIds[] = $categoryId;
        }

        $stmt = $db->prepare('UPDATE users SET dashboard_category_ids = ? WHERE id = ?');
        $stmt->execute([json_encode($catIds), $userId]);
    }
}
