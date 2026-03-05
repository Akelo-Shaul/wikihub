<?php
// Copyright (c) 2026 WP-FOSS (hello@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.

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
        $isAdmin = in_array('ROLE_ADMIN', $user['roles']) || in_array('ROLE_OWNER', $user['roles']);

        $all = $this->getVisibleCategories($db, $isAdmin, $user['organization_id'] ?? null, (int) $user['id']);
        $raw = $user['dashboard_category_ids'] ?? null;

        // Default mode (never customised): every category is on the dashboard
        if ($raw === null || $raw === '') {
            jsonResponse([]);
        }

        // Custom mode: return everything NOT in the user's dashboard list
        $dashboardIds = $this->getDashboardIds($user);
        $available = array_filter($all, fn($c) => !in_array((int) $c['id'], $dashboardIds));

        jsonResponse(array_values(
            array_map(fn($c) => $this->formatCategory($c, $db, $user), $available)
        ));
    }

    public function dashboard(): void
    {
        $user    = AuthMiddleware::authenticate();
        $db      = Database::getConnection();
        $isAdmin = in_array('ROLE_ADMIN', $user['roles']) || in_array('ROLE_OWNER', $user['roles']);

        $all          = $this->getVisibleCategories($db, $isAdmin, $user['organization_id'] ?? null, (int) $user['id']);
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
        $desc  = trim($body['description'] ?? '');

        if (!$title) {
            jsonError('Title is required', 400);
        }

        $db         = Database::getConnection();
        $orgId      = $user['organization_id'] ?? null;
        $visibility = in_array($body['visibility'] ?? 'public', ['public','restricted','draft'], true)
            ? ($body['visibility'] ?? 'public') : 'public';
        $stmt = $db->prepare("INSERT INTO categories (title, description, organization_id, min_role, visibility) VALUES (?, ?, ?, 'ROLE_USER', ?)");
        $stmt->execute([$title, $desc ?: null, $orgId, $visibility]);
        $categoryId = (int) $db->lastInsertId();

        // Auto-add to creator's dashboard
        $this->addCategoryToUserDashboard($db, (int) $user['id'], $categoryId);

        // Notify only users who can see this category
        if ($orgId) {
            $msg = $user['username'] . ' created a new category: ' . $title;
            try {
                $notifStmt = $db->prepare(
                    "INSERT INTO notifications (user_id, type, message)
                     SELECT DISTINCT u.id, 'category_created', ?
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
                );
                $notifStmt->execute([$msg, $orgId, (int) $user['id'], $visibility, $categoryId]);
            } catch (\PDOException $e) { /* notifications table may not exist yet */ }
        }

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
        $desc  = array_key_exists('description', $body)
                     ? trim($body['description'])
                     : null;

        if (!$title) {
            jsonError('Title is required', 400);
        }

        $db = Database::getConnection();

        // Org admins may only rename their own org's categories
        if (!in_array('ROLE_OWNER', $user['roles'])) {
            $check = $db->prepare('SELECT organization_id FROM categories WHERE id = ?');
            $check->execute([$id]);
            $row = $check->fetch();
            if (!$row || $row['organization_id'] === null
                      || (int) $row['organization_id'] !== (int) $user['organization_id']) {
                jsonError('Category not found', 404);
            }
        }

        $visibilityRaw = $body['visibility'] ?? null;
        $visibility    = ($visibilityRaw !== null && in_array($visibilityRaw, ['public','restricted','draft'], true))
            ? $visibilityRaw : null;

        if ($desc !== null && $visibility !== null) {
            $stmt = $db->prepare('UPDATE categories SET title = ?, description = ?, visibility = ? WHERE id = ?');
            $stmt->execute([$title, $desc ?: null, $visibility, $id]);
        } elseif ($desc !== null) {
            $stmt = $db->prepare('UPDATE categories SET title = ?, description = ? WHERE id = ?');
            $stmt->execute([$title, $desc ?: null, $id]);
        } elseif ($visibility !== null) {
            $stmt = $db->prepare('UPDATE categories SET title = ?, visibility = ? WHERE id = ?');
            $stmt->execute([$title, $visibility, $id]);
        } else {
            $stmt = $db->prepare('UPDATE categories SET title = ? WHERE id = ?');
            $stmt->execute([$title, $id]);
        }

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
            $all     = $this->getVisibleCategories($db, $isAdmin, $user['organization_id'] ?? null);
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
            $all     = $this->getVisibleCategories($db, $isAdmin, $user['organization_id'] ?? null);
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
        $user = AuthMiddleware::requireAdmin();
        $db   = Database::getConnection();

        // Org admins may only delete their own org's categories
        if (!in_array('ROLE_OWNER', $user['roles'])) {
            $check = $db->prepare('SELECT organization_id FROM categories WHERE id = ?');
            $check->execute([$id]);
            $row = $check->fetch();
            if (!$row || $row['organization_id'] === null
                      || (int) $row['organization_id'] !== (int) $user['organization_id']) {
                jsonError('Category not found', 404);
            }
        }

        $stmt = $db->prepare('DELETE FROM categories WHERE id = ?');
        $stmt->execute([$id]);

        if ($stmt->rowCount() === 0) {
            jsonError('Category not found', 404);
        }

        jsonResponse(['message' => 'Category deleted!']);
    }

    public function exportCategories(): void
    {
        $user = AuthMiddleware::requireAdmin();
        $db   = Database::getConnection();

        $filterIds = [];
        $idsParam  = $_GET['ids'] ?? '';
        if ($idsParam !== '') {
            $filterIds = array_map('intval', explode(',', $idsParam));
        }

        $all          = $this->getVisibleCategories($db, true, $user['organization_id'] ?? null);
        $dashboardIds = $this->getDashboardIds($user);

        if (!empty($dashboardIds)) {
            $catMap   = array_column($all, null, 'id');
            $toExport = [];
            foreach ($dashboardIds as $id) {
                if (isset($catMap[$id])) {
                    $toExport[] = $catMap[$id];
                }
            }
        } else {
            $toExport = $all;
        }

        if (!empty($filterIds)) {
            $toExport = array_values(array_filter(
                $toExport,
                fn($c) => in_array((int) $c['id'], $filterIds)
            ));
        }

        $orgName = null;
        if ($user['organization_id']) {
            $stmt = $db->prepare('SELECT name FROM organizations WHERE id = ?');
            $stmt->execute([$user['organization_id']]);
            $org     = $stmt->fetch();
            $orgName = $org ? $org['name'] : null;
        }

        $categories = [];
        foreach ($toExport as $cat) {
            $categories[$cat['title']] = [
                'id'    => (int) $cat['id'],
                'links' => $this->getLinksForCategory($db, (int) $cat['id'], $user),
            ];
        }

        jsonResponse([
            'org_name'    => $orgName,
            'exported_at' => date('c'),
            'exported_by' => $user['username'],
            'categories'  => $categories,
        ]);
    }

    public function checkImportConflicts(): void
    {
        $user  = AuthMiddleware::requireAdmin();
        $db    = Database::getConnection();
        $body  = getBody();

        $incoming = $body['categories'] ?? [];
        if (!is_array($incoming) || empty($incoming)) {
            jsonError('No categories provided', 400);
        }

        $orgId     = $user['organization_id'] ?? null;
        $safe      = [];
        $conflicts = [];

        foreach ($incoming as $title => $catData) {
            $title = trim((string) $title);
            if (!$title) {
                continue;
            }

            $incomingLinks = is_array($catData['links'] ?? null) ? $catData['links'] : [];
            $existing      = $this->findCategoryByTitle($db, $title, $orgId);

            if ($existing) {
                $existingLinks = $this->getLinksForCategory($db, (int) $existing['id'], $user);
                $conflicts[]   = [
                    'title'         => $title,
                    'existingId'    => (int) $existing['id'],
                    'existingLinks' => $existingLinks,
                    'incomingLinks' => array_map(fn($l) => [
                        'title' => trim($l['title'] ?? ''),
                        'url'   => trim($l['url']   ?? ''),
                    ], $incomingLinks),
                ];
            } else {
                $safe[] = ['title' => $title, 'linkCount' => count($incomingLinks)];
            }
        }

        jsonResponse(['safe' => $safe, 'conflicts' => $conflicts]);
    }

    public function importCategories(): void
    {
        $user = AuthMiddleware::requireAdmin();
        $db   = Database::getConnection();

        $body        = getBody();
        $categories  = $body['categories']  ?? [];
        $resolutions = $body['resolutions'] ?? [];

        if (!is_array($categories) || empty($categories)) {
            jsonError('No categories to import', 400);
        }

        $orgId   = $user['organization_id'] ?? null;
        try {
        $created = 0;
        $skipped = 0;
        $merged  = 0;
        $renamed = 0;
        $details = [];

        // Undo tracking
        $undoCreatedIds  = [];   // category IDs to delete on undo
        $undoOverwritten = [];   // [categoryId, originalLinks] — restore on undo
        $undoMerged      = [];   // [categoryId, addedLinkIds] — remove on undo

        foreach ($categories as $title => $catData) {
            $title = trim((string) $title);
            if (!$title) {
                continue;
            }

            $links    = is_array($catData['links'] ?? null) ? $catData['links'] : [];
            $existing = $this->findCategoryByTitle($db, $title, $orgId);

            if ($existing) {
                $resolution = is_array($resolutions[$title] ?? null)
                    ? $resolutions[$title]
                    : ['action' => 'skip'];
                $action = $resolution['action'] ?? 'skip';

                if ($action === 'skip') {
                    $skipped++;
                    $details[] = ['title' => $title, 'resolution' => 'skipped'];
                    continue;
                }

                if ($action === 'merge') {
                    // Fetch existing link titles (lowercase) to skip duplicates
                    $exStmt = $db->prepare('SELECT LOWER(title) AS t FROM links WHERE category_id = ?');
                    $exStmt->execute([$existing['id']]);
                    $existingTitles = array_column($exStmt->fetchAll(), 't');

                    $addedLinkIds = [];
                    foreach ($links as $link) {
                        $lTitle = trim($link['title'] ?? '');
                        $lUrl   = trim($link['url']   ?? '');
                        if ($lTitle && $lUrl && !in_array(strtolower($lTitle), $existingTitles)) {
                            $stmt = $db->prepare('INSERT INTO links (title, url, category_id) VALUES (?, ?, ?)');
                            $stmt->execute([$lTitle, $lUrl, $existing['id']]);
                            $addedLinkIds[]   = (int) $db->lastInsertId();
                            $existingTitles[] = strtolower($lTitle); // prevent dupes within the same batch
                        }
                    }
                    $undoMerged[] = ['categoryId' => (int) $existing['id'], 'addedLinkIds' => $addedLinkIds];
                    $merged++;
                    $details[] = ['title' => $title, 'resolution' => 'merged'];
                    continue;
                }

                if ($action === 'overwrite') {
                    // Capture original links before deletion
                    $origStmt = $db->prepare('SELECT title, url FROM links WHERE category_id = ? ORDER BY id');
                    $origStmt->execute([$existing['id']]);
                    $originalLinks = $origStmt->fetchAll();
                    $undoOverwritten[] = ['categoryId' => (int) $existing['id'], 'originalLinks' => $originalLinks];

                    $stmt = $db->prepare('DELETE FROM links WHERE category_id = ?');
                    $stmt->execute([$existing['id']]);
                    foreach ($links as $link) {
                        $lTitle = trim($link['title'] ?? '');
                        $lUrl   = trim($link['url']   ?? '');
                        if ($lTitle && $lUrl) {
                            $stmt = $db->prepare('INSERT INTO links (title, url, category_id) VALUES (?, ?, ?)');
                            $stmt->execute([$lTitle, $lUrl, $existing['id']]);
                        }
                    }
                    $created++;
                    $details[] = ['title' => $title, 'resolution' => 'overwritten'];
                    continue;
                }

                if ($action === 'rename') {
                    $newTitle   = trim($resolution['newTitle'] ?? "$title (Imported)") ?: "$title (Imported)";
                    $finalTitle = $newTitle;
                    $suffix     = 2;
                    while ($this->findCategoryByTitle($db, $finalTitle, $orgId)) {
                        $finalTitle = "$newTitle $suffix";
                        $suffix++;
                    }
                    $stmt = $db->prepare("INSERT INTO categories (title, organization_id, min_role) VALUES (?, ?, 'ROLE_USER')");
                    $stmt->execute([$finalTitle, $orgId]);
                    $categoryId = (int) $db->lastInsertId();
                    $this->addCategoryToUserDashboard($db, (int) $user['id'], $categoryId);
                    $undoCreatedIds[] = $categoryId;
                    foreach ($links as $link) {
                        $lTitle = trim($link['title'] ?? '');
                        $lUrl   = trim($link['url']   ?? '');
                        if ($lTitle && $lUrl) {
                            $stmt = $db->prepare('INSERT INTO links (title, url, category_id) VALUES (?, ?, ?)');
                            $stmt->execute([$lTitle, $lUrl, $categoryId]);
                        }
                    }
                    $renamed++;
                    $details[] = ['title' => $title, 'resolution' => 'renamed', 'newTitle' => $finalTitle];
                    continue;
                }

                // Unknown action — treat as skip
                $skipped++;
                $details[] = ['title' => $title, 'resolution' => 'skipped'];
                continue;
            }

            // No conflict — create fresh
            $stmt = $db->prepare("INSERT INTO categories (title, organization_id, min_role) VALUES (?, ?, 'ROLE_USER')");
            $stmt->execute([$title, $orgId]);
            $categoryId = (int) $db->lastInsertId();
            $this->addCategoryToUserDashboard($db, (int) $user['id'], $categoryId);
            $undoCreatedIds[] = $categoryId;

            foreach ($links as $link) {
                $lTitle = trim($link['title'] ?? '');
                $lUrl   = trim($link['url']   ?? '');
                if ($lTitle && $lUrl) {
                    $stmt = $db->prepare('INSERT INTO links (title, url, category_id) VALUES (?, ?, ?)');
                    $stmt->execute([$lTitle, $lUrl, $categoryId]);
                }
            }

            $created++;
            $details[] = ['title' => $title, 'resolution' => 'created'];
        }

        jsonResponse([
                'created' => $created,
                'merged'  => $merged,
                'renamed' => $renamed,
                'skipped' => $skipped,
                'details' => $details,
                'undo'    => [
                    'userId'      => (int) $user['id'],
                    'createdIds'  => $undoCreatedIds,
                    'overwritten' => $undoOverwritten,
                    'merged'      => $undoMerged,
                ],
            ]);
        } catch (\Exception $e) {
            jsonError('Import failed: ' . $e->getMessage(), 500);
        }
    }

    public function undoImport(): void
    {
        $user = AuthMiddleware::requireAdmin();
        $body = getBody();
        $undo = $body['undo'] ?? null;

        if (!$undo) {
            jsonError('No undo data provided', 400);
        }

        $db     = Database::getConnection();
        $userId = (int) ($undo['userId'] ?? $user['id']);

        $db->beginTransaction();
        try {
            // 1. Delete newly created / renamed categories (links cascade via FK)
            foreach ($undo['createdIds'] ?? [] as $id) {
                $db->prepare('DELETE FROM categories WHERE id = ?')->execute([(int) $id]);
                $this->removeCategoryFromUserDashboard($db, $userId, (int) $id);
            }

            // 2. Restore overwritten categories to their original links
            foreach ($undo['overwritten'] ?? [] as $item) {
                $catId = (int) $item['categoryId'];
                $db->prepare('DELETE FROM links WHERE category_id = ?')->execute([$catId]);
                foreach ($item['originalLinks'] ?? [] as $link) {
                    $db->prepare('INSERT INTO links (title, url, category_id) VALUES (?, ?, ?)')
                       ->execute([trim($link['title']), trim($link['url']), $catId]);
                }
            }

            // 3. Remove links that were added during a merge
            foreach ($undo['merged'] ?? [] as $item) {
                foreach ($item['addedLinkIds'] ?? [] as $linkId) {
                    $db->prepare('DELETE FROM links WHERE id = ?')->execute([(int) $linkId]);
                }
            }

            $db->commit();
            jsonResponse(['message' => 'Import undone successfully']);
        } catch (\Exception $e) {
            $db->rollBack();
            jsonError('Failed to undo import: ' . $e->getMessage(), 500);
        }
    }

    public function bulkAction(): void
    {
        $user   = AuthMiddleware::requireAdmin();
        $db     = Database::getConnection();
        $body   = getBody();
        $action = $body['action'] ?? '';
        $ids    = array_map('intval', $body['ids'] ?? []);

        if (!in_array($action, ['delete', 'remove'], true)) {
            jsonError('Invalid action. Must be "delete" or "remove"', 400);
        }

        if (empty($ids)) {
            jsonError('No category IDs provided', 400);
        }

        if ($action === 'delete') {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            if (in_array('ROLE_OWNER', $user['roles'])) {
                $stmt = $db->prepare("DELETE FROM categories WHERE id IN ({$placeholders})");
                $stmt->execute($ids);
            } else {
                // Scope to admin's org — silently skips any IDs that don't belong to it
                $stmt = $db->prepare("DELETE FROM categories WHERE id IN ({$placeholders}) AND organization_id = ?");
                $stmt->execute(array_merge($ids, [$user['organization_id']]));
            }
            jsonResponse(['message' => 'Categories deleted!', 'deleted' => $stmt->rowCount()]);
        }

        // action === 'remove'
        $dashboardIds = $this->getDashboardIds($user);
        if (empty($dashboardIds)) {
            $all          = $this->getVisibleCategories($db, true, $user['organization_id'] ?? null);
            $dashboardIds = array_map(fn($c) => (int) $c['id'], $all);
        }

        $dashboardIds = array_values(
            array_filter($dashboardIds, fn($cid) => !in_array($cid, $ids))
        );

        $stmt = $db->prepare('SELECT dashboard_link_ids FROM users WHERE id = ?');
        $stmt->execute([$user['id']]);
        $row          = $stmt->fetch();
        $linkOrderMap = json_decode($row['dashboard_link_ids'] ?? '{}', true) ?? [];
        foreach ($ids as $id) {
            unset($linkOrderMap[(string) $id]);
        }

        $stmt = $db->prepare(
            'UPDATE users SET dashboard_category_ids = ?, dashboard_link_ids = ? WHERE id = ?'
        );
        $stmt->execute([json_encode($dashboardIds), json_encode($linkOrderMap), $user['id']]);

        jsonResponse(['message' => 'Categories removed from dashboard!', 'removed' => count($ids)]);
    }

    // ── Private helpers ────────────────────────────────────────────────────────

    private function getVisibleCategories(PDO $db, bool $isAdmin, ?int $orgId = null, ?int $userId = null): array
    {
        try {
            if ($orgId !== null) {
                $roleClause = $isAdmin ? '' : "AND min_role = 'ROLE_USER'";
                $adminInt   = $isAdmin ? '1' : '0';
                $visibilityClause = $userId !== null
                    ? "AND (
                        c.visibility = 'public'
                        OR (c.visibility = 'draft' AND {$adminInt} = 1)
                        OR (c.visibility = 'restricted' AND {$adminInt} = 1)
                        OR (c.visibility = 'restricted' AND EXISTS (
                            SELECT 1 FROM category_role_access cra
                            INNER JOIN user_roles ur ON ur.role = cra.role_name AND ur.user_id = {$userId}
                            WHERE cra.category_id = c.id
                        ))
                      )"
                    : "AND c.visibility != 'draft'";

                $stmt = $db->prepare(
                    "SELECT c.* FROM categories c
                     WHERE (c.organization_id = ? OR c.organization_id IS NULL)
                     {$roleClause}
                     {$visibilityClause}
                     ORDER BY c.id"
                );
                $stmt->execute([$orgId]);
            } else {
                if ($isAdmin) {
                    $stmt = $db->query('SELECT * FROM categories ORDER BY id');
                } else {
                    $stmt = $db->prepare("SELECT * FROM categories WHERE min_role = 'ROLE_USER' AND visibility != 'draft' ORDER BY id");
                    $stmt->execute();
                }
            }
            return $stmt->fetchAll();
        } catch (\PDOException $e) {
            // visibility column or category_user_access table may not exist yet — fall back to simple query
            error_log('getVisibleCategories fallback (run migrations): ' . $e->getMessage());
            if ($orgId !== null) {
                $stmt = $db->prepare(
                    "SELECT * FROM categories
                     WHERE (organization_id = ? OR organization_id IS NULL)
                     ORDER BY id"
                );
                $stmt->execute([$orgId]);
            } else {
                $stmt = $db->query('SELECT * FROM categories ORDER BY id');
            }
            return $stmt->fetchAll();
        }
    }

    public function setAccess(int $id): void
    {
        $user = AuthMiddleware::requireAdmin();
        $db   = Database::getConnection();
        $body = getBody();

        $visibility = $body['visibility'] ?? 'public';
        $roleNames  = array_values(array_filter(array_map('trim', $body['roleNames'] ?? []), 'strlen'));

        if (!in_array($visibility, ['public', 'restricted', 'draft'], true)) {
            jsonError('Invalid visibility value', 400);
        }

        $stmt = $db->prepare('SELECT id FROM categories WHERE id = ? AND organization_id = ?');
        $stmt->execute([$id, $user['organization_id']]);
        if (!$stmt->fetch()) { jsonError('Category not found', 404); }

        $db->prepare('UPDATE categories SET visibility = ? WHERE id = ?')->execute([$visibility, $id]);

        try {
            $db->prepare('DELETE FROM category_role_access WHERE category_id = ?')->execute([$id]);
            if ($visibility === 'restricted' && !empty($roleNames)) {
                $ins = $db->prepare('INSERT IGNORE INTO category_role_access (category_id, role_name) VALUES (?, ?)');
                foreach ($roleNames as $roleName) {
                    $ins->execute([$id, $roleName]);
                }
            }
        } catch (\PDOException $e) {
            error_log('category_role_access missing: ' . $e->getMessage());
        }

        jsonResponse(['message' => 'Category access updated']);
    }

    public function getAccess(int $id): void
    {
        $user = AuthMiddleware::requireAdmin();
        $db   = Database::getConnection();

        $stmt = $db->prepare('SELECT id, visibility FROM categories WHERE id = ? AND organization_id = ?');
        $stmt->execute([$id, $user['organization_id']]);
        $cat = $stmt->fetch();
        if (!$cat) { jsonError('Category not found', 404); }

        $grantedRoles = [];
        try {
            $grantedStmt = $db->prepare('SELECT role_name FROM category_role_access WHERE category_id = ?');
            $grantedStmt->execute([$id]);
            $grantedRoles = array_column($grantedStmt->fetchAll(), 'role_name');
        } catch (\PDOException $e) { /* table may not exist yet */ }

        jsonResponse([
            'visibility'   => $cat['visibility'] ?? 'public',
            'grantedRoles' => $grantedRoles,
        ]);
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
        $stmt = $db->prepare('SELECT * FROM links WHERE category_id = ? AND is_archived = 0 ORDER BY id');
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
            'id'          => (int) $l['id'],
            'title'       => $l['title'],
            'url'         => $l['url'],
            'description' => $l['description'] ?? null,
        ], $links);
    }

    private function formatCategory(array $cat, PDO $db, array $user): array
    {
        return [
            'id'          => (int) $cat['id'],
            'title'       => $cat['title'],
            'description' => $cat['description'] ?? null,
            'minRole'     => $cat['min_role'],
            'visibility'  => $cat['visibility'] ?? 'public',
            'links'       => $this->getLinksForCategory($db, (int) $cat['id'], $user),
        ];
    }

    private function findCategoryByTitle(PDO $db, string $title, ?int $orgId): array|false
    {
        if ($orgId !== null) {
            $stmt = $db->prepare(
                'SELECT * FROM categories WHERE title = ? AND (organization_id = ? OR organization_id IS NULL)'
            );
            $stmt->execute([$title, $orgId]);
        } else {
            $stmt = $db->prepare('SELECT * FROM categories WHERE title = ?');
            $stmt->execute([$title]);
        }
        return $stmt->fetch() ?: false;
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

    private function removeCategoryFromUserDashboard(PDO $db, int $userId, int $categoryId): void
    {
        $stmt = $db->prepare('SELECT dashboard_category_ids FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $row = $stmt->fetch();

        $raw    = $row['dashboard_category_ids'] ?? null;
        $catIds = ($raw !== null && $raw !== '') ? (json_decode($raw, true) ?? []) : [];
        $catIds = array_values(array_filter(array_map('intval', $catIds), fn($id) => $id !== $categoryId));

        $db->prepare('UPDATE users SET dashboard_category_ids = ? WHERE id = ?')
           ->execute([json_encode($catIds), $userId]);
    }
}
