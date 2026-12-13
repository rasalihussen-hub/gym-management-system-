<?php
/**
 * API: Member Subscriptions Lookup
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
        "SELECT s.id, s.start_date, s.end_date, s.status, s.amount_paid,
                sp.plan_name, sp.plan_type
         FROM subscriptions s
         JOIN subscription_plans sp ON sp.id = s.plan_id
         WHERE s.member_id = ?
         ORDER BY s.created_at DESC"
    );
    $stmt->execute([$memberId]);
    echo json_encode($stmt->fetchAll());
    exit;
}

echo json_encode([]);
