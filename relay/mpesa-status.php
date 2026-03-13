<?php
/**
 * WikiHub — M-Pesa Payment Status
 * Hosted at: https://oauth.wpfoss.com/mpesa-status.php
 *
 * Polled by buy.php every 3 seconds to check if a payment has been confirmed.
 *
 * Request:  GET ?id=ws_CO_...
 * Response: { "ok": true,  "status": "pending"|"paid"|"failed"|"cancelled", "detail": "..." }
 *           { "ok": false, "status": "not_found" }
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: https://wpfoss.ke');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/db-config.php';

$id = trim($_GET['id'] ?? '');

if (!$id) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Missing id parameter']);
    exit;
}

$pdo  = dbConnect();
$stmt = $pdo->prepare('SELECT status, result_desc FROM mpesa_payments WHERE checkout_request_id = ?');
$stmt->execute([$id]);
$row  = $stmt->fetch();

if (!$row) {
    echo json_encode(['ok' => false, 'status' => 'not_found']);
    exit;
}

// Map 'processing' to 'pending' so buy.php keeps polling during atomic claim
$status = $row['status'] === 'processing' ? 'pending' : $row['status'];

echo json_encode([
    'ok'     => true,
    'status' => $status,
    'detail' => $row['result_desc'] ?? '',
]);
exit;
