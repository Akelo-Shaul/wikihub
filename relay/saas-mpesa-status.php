<?php
/**
 * WikiHub SaaS — M-Pesa Payment Status Polling
 * Hosted at: https://oauth.wpfoss.com/saas-mpesa-status.php
 *
 * Called by BillingController::mpesaStatus() with:
 * POST JSON { "checkoutRequestId": "ws_CO_..." }
 *
 * Response: { "status": "pending"|"paid"|"failed", "receipt": "QJN..." }
 *
 * Status is determined from the saas_mpesa_payments table, which is written
 * to by the M-Pesa callback (mpesa-callback.php with source=saas in query).
 */

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

require_once __DIR__ . '/db-config.php';

$body      = json_decode(file_get_contents('php://input'), true) ?? [];
$checkoutId = trim($body['checkoutRequestId'] ?? '');

if (!$checkoutId) {
    http_response_code(400);
    echo json_encode(['error' => 'checkoutRequestId is required']);
    exit;
}

try {
    $pdo  = dbConnect();

    // Filter by source='saas' only if that column exists (defensive for older installs)
    $cols = $pdo->query("SHOW COLUMNS FROM mpesa_payments LIKE 'source'")->fetchAll();
    $sourceFilter = count($cols) > 0 ? ' AND source = "saas"' : '';
    $stmt = $pdo->prepare(
        'SELECT status, mpesa_receipt AS receipt
         FROM mpesa_payments
         WHERE checkout_request_id = ?' . $sourceFilter . '
         LIMIT 1'
    );
    $stmt->execute([$checkoutId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (\PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Database error']);
    exit;
}

if (!$row) {
    // Not in DB yet — STK push still in transit
    echo json_encode(['status' => 'pending', 'receipt' => null]);
    exit;
}

// Map DB statuses to the three statuses BillingController understands
$statusMap = [
    'pending'    => 'pending',
    'processing' => 'pending',
    'paid'       => 'paid',
    'complete'   => 'paid',
    'failed'     => 'failed',
    'cancelled'  => 'failed',
];
$status  = $statusMap[$row['status'] ?? 'pending'] ?? 'pending';
$receipt = $row['receipt'] ?? null;

echo json_encode(['status' => $status, 'receipt' => $receipt]);
exit;
