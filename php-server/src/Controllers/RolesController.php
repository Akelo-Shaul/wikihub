<?php
// Copyright (c) 2026 WP-FOSS (bryan@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.

namespace App\Controllers;

use App\Database;
use App\Middleware\AuthMiddleware;

class RolesController
{
    // GET /api/roles — list all custom roles for this org
    public function index(): void
    {
        $user = AuthMiddleware::requireAdmin();
        $db   = Database::getConnection();

        try {
            $stmt = $db->prepare('SELECT id, name FROM custom_roles WHERE org_id = ? ORDER BY name');
            $stmt->execute([$user['organization_id']]);
            jsonResponse($stmt->fetchAll());
        } catch (\PDOException $e) {
            // Table may not exist yet before migrations
            error_log('custom_roles table missing: ' . $e->getMessage());
            jsonResponse([]);
        }
    }

    // POST /api/roles — create a custom role
    public function create(): void
    {
        $user = AuthMiddleware::requireAdmin();
        $body = getBody();
        $name = trim($body['name'] ?? '');

        if (!$name) {
            jsonError('Role name is required', 400);
        }
        if (strlen($name) > 40) {
            jsonError('Role name too long (max 40 characters)', 400);
        }
        // Prevent shadowing built-in roles
        $forbidden = ['ROLE_ADMIN', 'ROLE_USER', 'ROLE_OWNER', 'ADMIN', 'USER', 'OWNER'];
        if (in_array(strtoupper($name), $forbidden, true)) {
            jsonError('Cannot use that name — it conflicts with a built-in role', 400);
        }

        $db = Database::getConnection();
        try {
            $stmt = $db->prepare('INSERT INTO custom_roles (name, org_id, created_by) VALUES (?, ?, ?)');
            $stmt->execute([$name, $user['organization_id'], $user['id']]);
            jsonResponse(['id' => (int) $db->lastInsertId(), 'name' => $name], 201);
        } catch (\PDOException $e) {
            if ($e->getCode() === '23000') {
                jsonError('A role with that name already exists', 409);
            }
            throw $e;
        }
    }

    // DELETE /api/roles/{id} — delete a custom role
    public function delete(int $id): void
    {
        $user = AuthMiddleware::requireAdmin();
        $db   = Database::getConnection();

        $stmt = $db->prepare('SELECT id FROM custom_roles WHERE id = ? AND org_id = ?');
        $stmt->execute([$id, $user['organization_id']]);
        if (!$stmt->fetch()) {
            jsonError('Role not found', 404);
        }

        // Also remove this role from all users and category access
        $stmt = $db->prepare('SELECT name FROM custom_roles WHERE id = ?');
        $stmt->execute([$id]);
        $row  = $stmt->fetch();
        $name = $row['name'];

        $db->prepare('DELETE FROM user_roles WHERE role = ?')->execute([$name]);
        try {
            $db->prepare('DELETE FROM category_role_access WHERE role_name = ?')->execute([$name]);
        } catch (\PDOException $e) {
            // table may not exist yet
        }
        $db->prepare('DELETE FROM custom_roles WHERE id = ?')->execute([$id]);

        jsonResponse(['message' => 'Role deleted']);
    }
}
