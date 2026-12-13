<?php
/**
 * API: Manual Attendance Check-in / Check-out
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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input    = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $memberId = (int)($input['member_id'] ?? 0);
    $override = !empty($input['allow_duplicate']);
    $notes    = trim($input['notes'] ?? '');

    if (!$memberId) {
        echo json_encode(['success' => false, 'message' => 'Member ID is required.']);
        exit;
    }

    updateExpiredSubscriptions();

    $stmt = $db->prepare("SELECT * FROM members WHERE id = ?");
    $stmt->execute([$memberId]);
    $member = $stmt->fetch();

    if (!$member) {
        echo json_encode(['success' => false, 'message' => 'Member not found.']);
        exit;
    }

    $activeSub = getActiveSub($memberId);
    if (!$activeSub && !$override) {
        echo json_encode([
            'success' => false,
            'status'  => 'expired',
            'message' => "{$member['full_name']} has no active subscription (Status: {$member['status']})."
        ]);
        exit;
    }

    // Check duplicate check-in today
    $dupStmt = $db->prepare("SELECT id, check_in FROM attendance WHERE member_id = ? AND DATE(check_in) = CURDATE() ORDER BY check_in DESC LIMIT 1");
    $dupStmt->execute([$memberId]);
    $existing = $dupStmt->fetch();

    $maxCheckins = (int)getSetting('max_daily_checkin', '1');
    $cntStmt = $db->prepare("SELECT COUNT(*) FROM attendance WHERE member_id = ? AND DATE(check_in) = CURDATE()");
    $cntStmt->execute([$memberId]);
    $todayCount = (int)$cntStmt->fetchColumn();

    if ($todayCount >= $maxCheckins && !$override) {
        echo json_encode([
            'success'       => false,
            'status'        => 'duplicate',
            'can_override'  => true,
            'message'       => "{$member['full_name']} already checked in today at " . date('H:i', strtotime($existing['check_in'])) . "."
        ]);
        exit;
    }

    $db->prepare("INSERT INTO attendance (member_id, check_in, method, notes, recorded_by) VALUES (?, NOW(), 'manual', ?, ?)")
       ->execute([$memberId, $notes ?: null, $_SESSION['user_id']]);

    logActivity($_SESSION['user_id'], 'manual_checkin', "Manual check-in for {$member['member_id']} ({$member['full_name']})");

    echo json_encode([
        'success' => true,
        'status'  => 'checked_in',
        'message' => "Check-in recorded for {$member['full_name']} ({$member['member_id']}).",
        'member'  => [
            'id'        => $member['id'],
            'member_id' => $member['member_id'],
            'full_name' => $member['full_name'],
            'plan'      => $activeSub['plan_name'] ?? 'Override',
            'end_date'  => $activeSub['end_date'] ?? null,
        ]
    ]);
    exit;
}

// GET today's attendance
$rows = $db->query(
    "SELECT a.*, m.full_name, m.member_id AS member_code
     FROM attendance a
     JOIN members m ON m.id = a.member_id
     WHERE DATE(a.check_in) = CURDATE()
     ORDER BY a.check_in DESC"
)->fetchAll();
echo json_encode(['success' => true, 'attendance' => $rows]);
