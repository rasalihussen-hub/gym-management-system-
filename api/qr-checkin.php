<?php
/**
 * API: QR Code Check-in Validation & Recording
 * Validates every QR scan on the PHP backend.
 */
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

if (!isAdmin()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'status' => 'unauthorized', 'message' => 'Admin login required.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

$input    = json_decode(file_get_contents('php://input'), true) ?: $_POST;
$qrData   = trim($input['qr_code'] ?? '');
$override = !empty($input['allow_duplicate']);

if ($qrData === '') {
    echo json_encode(['success' => false, 'status' => 'invalid', 'message' => 'Empty QR code data.']);
    exit;
}

$db = getDB();

// Ensure expired subscriptions are up to date before validating entry
updateExpiredSubscriptions();

// Lookup by exact qr_code token OR member_id (if admin typed member ID)
$stmt = $db->prepare("SELECT * FROM members WHERE qr_code = ? OR member_id = ? LIMIT 1");
$stmt->execute([$qrData, $qrData]);
$member = $stmt->fetch();

if (!$member) {
    logActivity($_SESSION['user_id'], 'qr_scan_invalid', "Unrecognized QR scan: $qrData");
    echo json_encode([
        'success' => false,
        'status'  => 'not_found',
        'message' => 'Invalid QR code. No matching gym member found.'
    ]);
    exit;
}

if ($member['status'] === 'suspended' || $member['status'] === 'inactive') {
    echo json_encode([
        'success' => false,
        'status'  => 'blocked',
        'message' => "Access Denied: {$member['full_name']}'s account is {$member['status']}.",
        'member'  => [
            'id'        => $member['id'],
            'member_id' => $member['member_id'],
            'full_name' => $member['full_name'],
            'status'    => $member['status'],
        ]
    ]);
    exit;
}

$activeSub = getActiveSub((int)$member['id']);

if (!$activeSub) {
    // Reject expired memberships for normal gym entry
    logActivity($_SESSION['user_id'], 'qr_scan_expired', "Rejected expired member {$member['member_id']}");
    echo json_encode([
        'success' => false,
        'status'  => 'expired',
        'message' => "Membership Expired! {$member['full_name']} does not have an active subscription.",
        'member'  => [
            'id'        => $member['id'],
            'member_id' => $member['member_id'],
            'full_name' => $member['full_name'],
            'status'    => 'expired',
            'phone'     => $member['phone'],
        ]
    ]);
    exit;
}

// Check duplicate check-in today
$maxCheckins = (int)getSetting('max_daily_checkin', '1');
$cntStmt = $db->prepare("SELECT COUNT(*) AS cnt, MAX(check_in) AS last_in FROM attendance WHERE member_id = ? AND DATE(check_in) = CURDATE()");
$cntStmt->execute([$member['id']]);
$todayInfo = $cntStmt->fetch();

if ((int)$todayInfo['cnt'] >= $maxCheckins && !$override) {
    echo json_encode([
        'success'      => false,
        'status'       => 'duplicate',
        'can_override' => true,
        'message'      => "Already Checked In Today at " . date('H:i', strtotime($todayInfo['last_in'])) . ". Allow another entry?",
        'member'       => [
            'id'        => $member['id'],
            'member_id' => $member['member_id'],
            'full_name' => $member['full_name'],
            'status'    => $member['status'],
            'plan_name' => $activeSub['plan_name'],
            'end_date'  => $activeSub['end_date'],
            'days_left' => daysRemaining($activeSub['end_date']),
        ]
    ]);
    exit;
}

// Record check-in
$db->prepare("INSERT INTO attendance (member_id, check_in, method, recorded_by) VALUES (?, NOW(), 'qr_scan', ?)")
   ->execute([$member['id'], $_SESSION['user_id']]);

$daysLeft = daysRemaining($activeSub['end_date']);
logActivity($_SESSION['user_id'], 'qr_checkin', "QR check-in: {$member['member_id']} ({$member['full_name']})");

echo json_encode([
    'success' => true,
    'status'  => 'checked_in',
    'message' => "Welcome, {$member['full_name']}! Check-in recorded.",
    'member'  => [
        'id'         => $member['id'],
        'member_id'  => $member['member_id'],
        'full_name'  => $member['full_name'],
        'status'     => 'active',
        'plan_name'  => $activeSub['plan_name'],
        'end_date'   => formatDate($activeSub['end_date']),
        'days_left'  => $daysLeft,
        'check_time' => date('H:i:s'),
    ]
]);
