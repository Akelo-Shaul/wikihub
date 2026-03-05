<?php
// Copyright (c) 2026 WP-FOSS (hello@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.

namespace App\Controllers;

use App\Database;
use App\Middleware\AuthMiddleware;
use App\Services\EmailService;
use App\Helpers\ActivityLogHelper;

class OrganizationController
{
    public function listPublic(): void
    {
        AuthMiddleware::authenticate();
        $db   = Database::getConnection();
        $stmt = $db->query("SELECT id, name FROM organizations WHERE status = 'verified' ORDER BY name");
        jsonResponse(array_map(
            fn($o) => ['id' => (int) $o['id'], 'name' => $o['name']],
            $stmt->fetchAll()
        ));
    }

    public function reject(int $id): void
    {
        $admin = AuthMiddleware::requireSuperAdmin();
        $body  = getBody();
        $reason = trim($body['reason'] ?? '');

        if (!$reason) { jsonError('Rejection reason is required', 400); }

        $db   = Database::getConnection();
        $stmt = $db->prepare('SELECT id, name FROM organizations WHERE id = ?');
        $stmt->execute([$id]);
        $org = $stmt->fetch();
        if (!$org) { jsonError('Organization not found', 404); }

        $db->prepare(
            "UPDATE organizations SET status = 'rejected', is_verified = 0,
             rejection_reason = ?, rejected_by = ?, rejected_at = NOW() WHERE id = ?"
        )->execute([$reason, (int) $admin['id'], $id]);

        // Get the org founder/admin email
        $emailStmt = $db->prepare(
            'SELECT u.email FROM users u
             JOIN user_roles r ON r.user_id = u.id
             WHERE u.organization_id = ? AND r.role = "ROLE_ADMIN"
             LIMIT 1'
        );
        $emailStmt->execute([$id]);
        $adminRow = $emailStmt->fetch();

        if ($adminRow && $adminRow['email']) {
            try {
                (new EmailService())->sendOrgRejectionEmail($adminRow['email'], $org['name'], $reason);
            } catch (\Throwable $e) {
                error_log('Org rejection email failed: ' . $e->getMessage());
            }
        }

        ActivityLogHelper::log($db, (int) $admin['id'], $admin['username'], null,
            'org_rejected', 'organization', $id, ['reason' => $reason]);

        jsonResponse(['message' => 'Organization rejected']);
    }

    public function index(): void
    {
        AuthMiddleware::authenticate();

        $db   = Database::getConnection();
        $stmt = $db->query('SELECT * FROM organizations ORDER BY id');

        jsonResponse(array_map([$this, 'format'], $stmt->fetchAll()));
    }

    public function show(int $id): void
    {
        AuthMiddleware::authenticate();

        $db   = Database::getConnection();
        $stmt = $db->prepare('SELECT * FROM organizations WHERE id = ?');
        $stmt->execute([$id]);
        $org = $stmt->fetch();

        if (!$org) {
            jsonError('Organization not found', 404);
        }

        jsonResponse($this->format($org));
    }

    public function create(): void
    {
        // Allow anyone to request creation, or require minimal auth? 
        // User said: "if they are an admin who wish to create a new organisation"
        // But if they don't have an org yet, they might not be an admin.
        // Let's allow authenticated users to create orgs that are unverified by default.
        $user = AuthMiddleware::authenticate();

        $body = getBody();
        $name = trim($body['name'] ?? '');

        if (!$name) {
            jsonError('Organization name is required', 400);
        }

        $db   = Database::getConnection();
        $stmt = $db->prepare('SELECT id FROM organizations WHERE name = ?');
        $stmt->execute([$name]);
        if ($stmt->fetch()) {
            jsonError('An organization with that name already exists', 400);
        }

        // is_verified is 0 by default (from migration)
        $stmt = $db->prepare(
            'INSERT INTO organizations (name, logo_url, description, details, is_verified) VALUES (?, ?, ?, ?, 0)'
        );
        $stmt->execute([
            $name,
            $body['logoUrl']     ?? null,
            $body['description'] ?? null,
            $body['details']     ?? null,
        ]);
        $newId = (int) $db->lastInsertId();

        // Optionally associate user with this org as admin
        $stmt = $db->prepare('UPDATE users SET organization_id = ? WHERE id = ?');
        $stmt->execute([$newId, $user['id']]);

        // Ensure user has admin role for this org
        $stmt = $db->prepare('INSERT IGNORE INTO user_roles (user_id, role) VALUES (?, "ROLE_ADMIN")');
        $stmt->execute([$user['id']]);

        $stmt = $db->prepare('SELECT * FROM organizations WHERE id = ?');
        $stmt->execute([$newId]);

        jsonResponse($this->format($stmt->fetch()), 201);
    }

    public function update(int $id): void
    {
        AuthMiddleware::requireAdmin();

        $db   = Database::getConnection();
        $stmt = $db->prepare('SELECT * FROM organizations WHERE id = ?');
        $stmt->execute([$id]);
        $org = $stmt->fetch();

        if (!$org) {
            jsonError('Organization not found', 404);
        }

        $body = getBody();
        $name = trim($body['name'] ?? $org['name']);

        $stmt = $db->prepare(
            'UPDATE organizations SET name = ?, logo_url = ?, description = ?, details = ? WHERE id = ?'
        );
        $stmt->execute([
            $name,
            array_key_exists('logoUrl',     $body) ? $body['logoUrl']     : $org['logo_url'],
            array_key_exists('description', $body) ? $body['description'] : $org['description'],
            array_key_exists('details',     $body) ? $body['details']     : $org['details'],
            $id,
        ]);

        $stmt = $db->prepare('SELECT * FROM organizations WHERE id = ?');
        $stmt->execute([$id]);

        jsonResponse($this->format($stmt->fetch()));
    }

    public function delete(int $id): void
    {
        AuthMiddleware::requireAdmin();

        $db   = Database::getConnection();
        $stmt = $db->prepare('DELETE FROM organizations WHERE id = ?');
        $stmt->execute([$id]);

        if ($stmt->rowCount() === 0) {
            jsonError('Organization not found', 404);
        }

        jsonResponse(['message' => 'Organization deleted successfully!']);
    }

    public function updateName(int $id): void
    {
        AuthMiddleware::requireAdmin();

        $body = getBody();
        $name = trim($body['name'] ?? '');

        if (!$name) {
            jsonError('Name is required', 400);
        }

        $db   = Database::getConnection();
        $stmt = $db->prepare('SELECT id FROM organizations WHERE id = ?');
        $stmt->execute([$id]);
        if (!$stmt->fetch()) {
            jsonError('Organization not found', 404);
        }

        $stmt = $db->prepare('SELECT id FROM organizations WHERE name = ? AND id != ?');
        $stmt->execute([$name, $id]);
        if ($stmt->fetch()) {
            jsonError('An organization with that name already exists', 400);
        }

        $stmt = $db->prepare('UPDATE organizations SET name = ? WHERE id = ?');
        $stmt->execute([$name, $id]);

        $stmt = $db->prepare('SELECT * FROM organizations WHERE id = ?');
        $stmt->execute([$id]);

        jsonResponse($this->format($stmt->fetch()));
    }

    private function format(array $o): array
    {
        return [
            'id'          => (int) $o['id'],
            'name'        => $o['name'],
            'logoUrl'     => $o['logo_url'],
            'description' => $o['description'],
            'details'     => $o['details'],
        ];
    }
}
