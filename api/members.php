<?php
/**
 * API: Members Search & Lookup
 */
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

if (!isAdmin()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$db = getDB();
$q  = trim($_GET['q'] ?? '');
$id = (int)($_GET['id'] ?? 0);

if ($id > 0) {
    $stmt = $db->prepare(
        "SELECT m.*, s.id AS active_sub_id, s.end_date, sp.plan_name, sp.plan_type
         FROM members m
         LEFT JOIN subscriptions s ON s.member_id = m.id AND s.status='active' AND s.end_date >= CURDATE()
         LEFT JOIN subscription_plans sp ON sp.id = s.plan_id
         WHERE m.id = ?"
    );
    $stmt->execute([$id]);
    $member = $stmt->fetch();
    echo json_encode(['success' => (bool)$member, 'member' => $member]);
    exit;
}

if ($q !== '') {
    $like = "%$q%";
    $stmt = $db->prepare(
        "SELECT id, member_id, full_name, phone, status
         FROM members
         WHERE full_name LIKE ? OR phone LIKE ? OR member_id LIKE ?
         ORDER BY full_name ASC LIMIT 20"
    );
    $stmt->execute([$like, $like, $like]);
    echo json_encode($stmt->fetchAll());
    exit;
}

$stmt = $db->query("SELECT id, member_id, full_name, phone, status FROM members ORDER BY registered_at DESC LIMIT 50");
echo json_encode($stmt->fetchAll());
