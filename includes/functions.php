<?php
/**
 * Global Helper Functions
 * Gym Management System
 */

require_once __DIR__ . '/db.php';

// ----------------------------------------------------------------
// Formatting helpers
// ----------------------------------------------------------------
function formatCurrency(float $amount): string {
    return 'ETB ' . number_format($amount, 2);
}

function formatDate(string $date, string $fmt = 'd M Y'): string {
    if (empty($date)) return '—';
    return date($fmt, strtotime($date));
}

function formatDateTime(string $dt, string $fmt = 'd M Y, H:i'): string {
    if (empty($dt)) return '—';
    return date($fmt, strtotime($dt));
}

function daysRemaining(string $endDate): int {
    $end  = new DateTime($endDate);
    $now  = new DateTime(date('Y-m-d'));
    $diff = $now->diff($end);
    return $diff->invert ? -$diff->days : $diff->days;
}

function statusBadge(string $status): string {
    $map = [
        'active'    => '<span class="badge badge-success">Active</span>',
        'expired'   => '<span class="badge badge-danger">Expired</span>',
        'suspended' => '<span class="badge badge-warning">Suspended</span>',
        'inactive'  => '<span class="badge badge-secondary">Inactive</span>',
        'pending'   => '<span class="badge badge-warning">Pending</span>',
        'confirmed' => '<span class="badge badge-success">Confirmed</span>',
        'cancelled' => '<span class="badge badge-danger">Cancelled</span>',
        'refunded'  => '<span class="badge badge-info">Refunded</span>',
    ];
    return $map[$status] ?? '<span class="badge badge-secondary">' . htmlspecialchars($status) . '</span>';
}

function planBadge(string $type): string {
    $map = [
        'daily'   => '<span class="badge badge-info">Daily</span>',
        'monthly' => '<span class="badge badge-primary">Monthly</span>',
        'annual'  => '<span class="badge badge-success">Annual</span>',
    ];
    return $map[$type] ?? '<span class="badge badge-secondary">' . htmlspecialchars($type) . '</span>';
}

function methodIcon(string $method): string {
    $map = [
        'cash'          => '💵 Cash',
        'telebirr'      => '📱 Telebirr',
        'cbe_birr'      => '🏦 CBE Birr',
        'bank_transfer' => '🏛️ Bank Transfer',
        'other'         => '💳 Other',
    ];
    return $map[$method] ?? $method;
}

function sanitize(string $val): string {
    return htmlspecialchars(trim($val), ENT_QUOTES, 'UTF-8');
}

function e(string $val): string {
    return htmlspecialchars($val, ENT_QUOTES, 'UTF-8');
}

// ----------------------------------------------------------------
// ID Generators
// ----------------------------------------------------------------
function generateMemberId(): string {
    $db  = getDB();
    $prefix = getSetting('member_id_prefix', 'GYM-');
    $stmt = $db->query("SELECT MAX(CAST(SUBSTRING(member_id, " . (strlen($prefix)+1) . ") AS UNSIGNED)) AS max_id FROM members");
    $row  = $stmt->fetch();
    $next = ($row['max_id'] ?? 0) + 1;
    return $prefix . str_pad($next, 5, '0', STR_PAD_LEFT);
}

function generateTransactionId(): string {
    $prefix = getSetting('transaction_prefix', 'TXN-');
    return $prefix . date('Ymd') . '-' . strtoupper(substr(uniqid(), -6));
}

function generateReceiptNumber(): string {
    $db     = getDB();
    $prefix = getSetting('receipt_prefix', 'RCP-');
    $stmt   = $db->query("SELECT COUNT(*) AS cnt FROM receipts");
    $cnt    = $stmt->fetch()['cnt'] ?? 0;
    return $prefix . date('Ymd') . '-' . str_pad($cnt + 1, 5, '0', STR_PAD_LEFT);
}

// ----------------------------------------------------------------
// Settings
// ----------------------------------------------------------------
function getSetting(string $key, string $default = ''): string {
    static $cache = [];
    if (isset($cache[$key])) return $cache[$key];
    $db   = getDB();
    $stmt = $db->prepare("SELECT setting_value FROM gym_settings WHERE setting_key = ?");
    $stmt->execute([$key]);
    $row  = $stmt->fetch();
    $cache[$key] = $row ? (string)$row['setting_value'] : $default;
    return $cache[$key];
}

function setSetting(string $key, string $value): void {
    $db = getDB();
    $db->prepare("INSERT INTO gym_settings (setting_key, setting_value) VALUES (?,?)
                  ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)")
       ->execute([$key, $value]);
}

function getAllSettings(): array {
    $db   = getDB();
    $stmt = $db->query("SELECT setting_key, setting_value FROM gym_settings");
    $rows = $stmt->fetchAll();
    $out  = [];
    foreach ($rows as $r) $out[$r['setting_key']] = $r['setting_value'];
    return $out;
}

// ----------------------------------------------------------------
// Subscription helpers
// ----------------------------------------------------------------
function calcEndDate(string $startDate, string $planType): string {
    $start = new DateTime($startDate);
    switch ($planType) {
        case 'daily':   $start->modify('+1 day');   break;
        case 'monthly': $start->modify('+30 days');  break;
        case 'annual':  $start->modify('+365 days'); break;
    }
    $start->modify('-1 day'); // end date inclusive
    return $start->format('Y-m-d');
}

function getActiveSub(int $memberId): ?array {
    $db   = getDB();
    $stmt = $db->prepare(
        "SELECT s.*, sp.plan_name, sp.plan_type, sp.duration_days
         FROM subscriptions s
         JOIN subscription_plans sp ON sp.id = s.plan_id
         WHERE s.member_id = ?
           AND s.status = 'active'
           AND s.end_date >= CURDATE()
         ORDER BY s.end_date DESC LIMIT 1"
    );
    $stmt->execute([$memberId]);
    return $stmt->fetch() ?: null;
}

function updateExpiredSubscriptions(): void {
    $db = getDB();
    $db->exec("CALL update_expired_subscriptions()");
}

// ----------------------------------------------------------------
// Dashboard stats
// ----------------------------------------------------------------
function getDashboardStats(): array {
    $db = getDB();

    $stats = [];

    // Members
    $stats['total_members']   = (int)$db->query("SELECT COUNT(*) FROM members")->fetchColumn();
    $stats['active_members']  = (int)$db->query("SELECT COUNT(*) FROM members WHERE status='active'")->fetchColumn();
    $stats['expired_members'] = (int)$db->query("SELECT COUNT(*) FROM members WHERE status='expired'")->fetchColumn();

    // Expiring soon
    $stats['expiring_7']  = (int)$db->query(
        "SELECT COUNT(DISTINCT member_id) FROM subscriptions
         WHERE status='active' AND end_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 7 DAY)"
    )->fetchColumn();

    $stats['expiring_3']  = (int)$db->query(
        "SELECT COUNT(DISTINCT member_id) FROM subscriptions
         WHERE status='active' AND end_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 3 DAY)"
    )->fetchColumn();

    $stats['expiring_today'] = (int)$db->query(
        "SELECT COUNT(DISTINCT member_id) FROM subscriptions
         WHERE status='active' AND end_date = CURDATE()"
    )->fetchColumn();

    // Attendance today
    $stats['today_attendance'] = (int)$db->query(
        "SELECT COUNT(*) FROM attendance WHERE DATE(check_in) = CURDATE()"
    )->fetchColumn();

    // Revenue
    $stats['daily_revenue']   = (float)$db->query(
        "SELECT COALESCE(SUM(amount),0) FROM payments WHERE payment_status='confirmed' AND DATE(payment_date)=CURDATE()"
    )->fetchColumn();

    $stats['monthly_revenue'] = (float)$db->query(
        "SELECT COALESCE(SUM(amount),0) FROM payments WHERE payment_status='confirmed'
         AND YEAR(payment_date)=YEAR(CURDATE()) AND MONTH(payment_date)=MONTH(CURDATE())"
    )->fetchColumn();

    $stats['annual_revenue']  = (float)$db->query(
        "SELECT COALESCE(SUM(amount),0) FROM payments WHERE payment_status='confirmed'
         AND YEAR(payment_date)=YEAR(CURDATE())"
    )->fetchColumn();

    $stats['total_payments']  = (int)$db->query(
        "SELECT COUNT(*) FROM payments WHERE payment_status='confirmed'"
    )->fetchColumn();

    // Notifications unread
    $stats['unread_notifications'] = (int)$db->query(
        "SELECT COUNT(*) FROM notifications WHERE is_read=0"
    )->fetchColumn();

    return $stats;
}

// ----------------------------------------------------------------
// Logging
// ----------------------------------------------------------------
function logActivity(int $userId = 0, string $action = '', string $description = ''): void {
    try {
        $db = getDB();
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500);
        $db->prepare(
            "INSERT INTO activity_logs (user_id,action,description,ip_address,user_agent) VALUES (?,?,?,?,?)"
        )->execute([$userId ?: null, $action, $description, $ip, $ua]);
    } catch (Throwable $e) { /* silent fail */ }
}

// ----------------------------------------------------------------
// Redirect with flash
// ----------------------------------------------------------------
function redirect(string $url, string $type = '', string $msg = ''): void {
    if ($type && $msg) {
        $_SESSION['flash_type'] = $type;
        $_SESSION['flash_msg']  = $msg;
    }
    if (!headers_sent()) {
        header('Location: ' . $url);
    } else {
        echo '<script>window.location.href=' . json_encode($url) . ';</script>';
    }
    exit;
}

function flashMessage(): string {
    if (empty($_SESSION['flash_msg'])) return '';
    $type = $_SESSION['flash_type'] ?? 'info';
    $msg  = $_SESSION['flash_msg'];
    unset($_SESSION['flash_type'], $_SESSION['flash_msg']);
    return '<div class="alert alert-' . e($type) . ' alert-dismissible">' . e($msg) .
           '<button class="alert-close" onclick="this.parentElement.remove()">×</button></div>';
}

// ----------------------------------------------------------------
// File Upload
// ----------------------------------------------------------------
function handleImageUpload(array $file, string $dir, string $prefix = 'img'): ?string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) return null;
    if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) return null;
    if (($file['size'] ?? 0) > 5 * 1024 * 1024) return null; // 5 MB max

    $allowed = ['image/jpeg', 'image/pjpeg', 'image/png', 'image/x-png', 'image/gif', 'image/webp', 'image/avif'];
    $mime = null;
    if (function_exists('finfo_open')) {
        $finfo = @finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $mime = @finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);
        }
    }
    if (!$mime) {
        $imgInfo = @getimagesize($file['tmp_name']);
        $mime = $imgInfo['mime'] ?? null;
    }
    if (!$mime || !in_array(strtolower($mime), $allowed, true)) return null;

    $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION) ?: 'jpg');
    $name = $prefix . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $dest = rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $name;

    if (!is_dir(dirname($dest))) mkdir(dirname($dest), 0755, true);
    if (!move_uploaded_file($file['tmp_name'], $dest)) return null;

    return $name;
}

// ----------------------------------------------------------------
// Notifications generator
// ----------------------------------------------------------------
function generateExpirationNotifications(): void {
    $db = getDB();

    // Avoid duplicates: check if a notification of same type+member was sent today
    $ranges = [
        ['type' => 'subscription_expiring_today', 'days' => 0],
        ['type' => 'subscription_expiring_3',     'days' => 3],
        ['type' => 'subscription_expiring_7',     'days' => 7],
    ];

    foreach ($ranges as $r) {
        $subs = $db->prepare(
            "SELECT s.id, s.member_id, s.end_date, m.full_name, sp.plan_name
             FROM subscriptions s
             JOIN members m ON m.id = s.member_id
             JOIN subscription_plans sp ON sp.id = s.plan_id
             WHERE s.status = 'active'
               AND DATEDIFF(s.end_date, CURDATE()) = ?
             "
        );
        $subs->execute([$r['days']]);
        foreach ($subs->fetchAll() as $sub) {
            // Check if notified today
            $exists = $db->prepare(
                "SELECT id FROM notifications
                 WHERE type = ? AND member_id = ?
                   AND DATE(created_at) = CURDATE()"
            );
            $exists->execute([$r['type'], $sub['member_id']]);
            if ($exists->fetch()) continue;

            $label   = $r['days'] === 0 ? 'today' : "in {$r['days']} day(s)";
            $title   = "Subscription Expiring " . ucfirst($label);
            $message = "{$sub['full_name']}'s {$sub['plan_name']} expires {$label} ({$sub['end_date']}).";
            $db->prepare(
                "INSERT INTO notifications (type,title,message,member_id,reference_id) VALUES (?,?,?,?,?)"
            )->execute([$r['type'], $title, $message, $sub['member_id'], $sub['id']]);
        }
    }

    // Expired notifications
    $expired = $db->query(
        "SELECT s.id, s.member_id, m.full_name, sp.plan_name, s.end_date
         FROM subscriptions s
         JOIN members m ON m.id = s.member_id
         JOIN subscription_plans sp ON sp.id = s.plan_id
         WHERE s.status = 'expired'
           AND DATE(s.end_date) = DATE_SUB(CURDATE(),INTERVAL 1 DAY)
        "
    );
    foreach ($expired->fetchAll() as $sub) {
        $exists = $db->prepare(
            "SELECT id FROM notifications WHERE type='subscription_expired' AND member_id=? AND DATE(created_at)=CURDATE()"
        );
        $exists->execute([$sub['member_id']]);
        if ($exists->fetch()) continue;
        $db->prepare(
            "INSERT INTO notifications (type,title,message,member_id,reference_id) VALUES (?,?,?,?,?)"
        )->execute([
            'subscription_expired',
            'Subscription Expired',
            "{$sub['full_name']}'s {$sub['plan_name']} expired on {$sub['end_date']}.",
            $sub['member_id'], $sub['id']
        ]);
    }
}

// ----------------------------------------------------------------
// Pagination helper
// ----------------------------------------------------------------
function paginate(int $total, int $perPage, int $page): array {
    $totalPages = max(1, (int)ceil($total / $perPage));
    $page       = max(1, min($page, $totalPages));
    $offset     = ($page - 1) * $perPage;
    return compact('total', 'perPage', 'page', 'totalPages', 'offset');
}

function paginationLinks(array $p, string $url): string {
    if ($p['totalPages'] <= 1) return '';
    $html = '<div class="pagination">';
    if ($p['page'] > 1) {
        $html .= '<a href="' . $url . '&page=' . ($p['page']-1) . '" class="page-btn">‹</a>';
    }
    for ($i = max(1, $p['page']-2); $i <= min($p['totalPages'], $p['page']+2); $i++) {
        $active = $i === $p['page'] ? ' active' : '';
        $html  .= '<a href="' . $url . '&page=' . $i . '" class="page-btn' . $active . '">' . $i . '</a>';
    }
    if ($p['page'] < $p['totalPages']) {
        $html .= '<a href="' . $url . '&page=' . ($p['page']+1) . '" class="page-btn">›</a>';
    }
    $html .= '</div>';
    return $html;
}
