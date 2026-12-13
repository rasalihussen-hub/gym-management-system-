<?php
/**
 * API: Payments Lookup
 */
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

if (!isAdmin()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$db       = getDB();
$memberId = (int)($_GET['member_id'] ?? 0);

if ($memberId > 0) {
    $stmt = $db->prepare(
        "SELECT p.*, sp.plan_name, r.receipt_number
         FROM payments p
         LEFT JOIN subscription_plans sp ON sp.id = p.plan_id
         LEFT JOIN receipts r ON r.payment_id = p.id
         WHERE p.member_id = ?
         ORDER BY p.payment_date DESC"
    );
    $stmt->execute([$memberId]);
    echo json_encode(['success' => true, 'payments' => $stmt->fetchAll()]);
    exit;
}

echo json_encode(['success' => true, 'payments' => []]);
