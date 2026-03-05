<?php
// Copyright (c) 2026 WP-FOSS (hello@wpfoss.com). WikiHub Source-Available License. See LICENSE in project root.

namespace App\Controllers;

use App\Database;
use App\Middleware\AuthMiddleware;
use App\Services\EmailService;

class FeedbackController
{
    private const ALLOWED_CATEGORIES = ['bug_report', 'feature_request', 'general'];

    public function submit(): void
    {
        $user = AuthMiddleware::authenticate();

        $body    = getBody();
        $category = trim($body['category'] ?? 'general');
        $message  = trim($body['message']  ?? '');

        if (!in_array($category, self::ALLOWED_CATEGORIES, true)) {
            jsonError('Invalid category', 400);
        }

        if (!$message) {
            jsonError('Message is required', 400);
        }

        if (mb_strlen($message) > 2000) {
            jsonError('Message must be 2000 characters or fewer', 400);
        }

        $db   = Database::getConnection();
        $stmt = $db->prepare(
            'INSERT INTO feedback (user_id, category, message) VALUES (?, ?, ?)'
        );
        $stmt->execute([$user['id'], $category, $message]);

        try {
            (new EmailService())->sendFeedbackNotification(
                $user['username'],
                $user['email'],
                $category,
                $message
            );
        } catch (\Exception $e) {
            // Email failure is non-fatal — feedback is already saved
        }

        jsonResponse(['message' => 'Thank you for your feedback!'], 201);
    }

    public function list(): void
    {
        AuthMiddleware::requireAdmin();

        $db   = Database::getConnection();
        $stmt = $db->query(
            'SELECT f.id, f.category, f.message, f.created_at, u.username, u.email
             FROM feedback f
             JOIN users u ON u.id = f.user_id
             ORDER BY f.created_at DESC
             LIMIT 200'
        );

        jsonResponse($stmt->fetchAll());
    }
}
