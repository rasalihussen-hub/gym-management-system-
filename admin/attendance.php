<?php
define('PAGE_TITLE', 'Attendance');
define('ACTIVE_PAGE', 'attendance');
require_once __DIR__ . '/../includes/header.php';

$db = getDB();

// Handle manual check-in POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = $_POST['act'] ?? '';

    if ($act === 'manual_checkin') {
        $memberId = (int)($_POST['member_db_id'] ?? 0);
        $override = !empty($_POST['allow_duplicate']);
        $notes    = trim($_POST['notes'] ?? '');

        if (!$memberId) redirect('attendance.php', 'danger', 'Please select a member.');

        updateExpiredSubscriptions();
        $activeSub = getActiveSub($memberId);

        $mStmt = $db->prepare("SELECT * FROM members WHERE id=?");
        $mStmt->execute([$memberId]);
        $member = $mStmt->fetch();

        if (!$member) redirect('attendance.php', 'danger', 'Member not found.');

        if (!$activeSub && !$override) {
            redirect('attendance.php', 'danger', "{$member['full_name']} has an expired/inactive subscription. Renew first or check 'Override'.");
        }

        $cntStmt = $db->prepare("SELECT COUNT(*) FROM attendance WHERE member_id=? AND DATE(check_in)=CURDATE()");
        $cntStmt->execute([$memberId]);
        if ((int)$cntStmt->fetchColumn() >= (int)getSetting('max_daily_checkin','1') && !$override) {
            redirect('attendance.php', 'warning', "{$member['full_name']} already checked in today.");
        }

        $db->prepare("INSERT INTO attendance (member_id,check_in,method,notes,recorded_by) VALUES (?,NOW(),'manual',?,?)")
           ->execute([$memberId, $notes ?: null, $_SESSION['user_id']]);

        logActivity($_SESSION['user_id'], 'manual_checkin', "Manual check-in for {$member['member_id']}");
        redirect('attendance.php', 'success', "Check-in recorded for {$member['full_name']}.");
    }

    if ($act === 'checkout') {
        $attId = (int)($_POST['att_id'] ?? 0);
        $db->prepare("UPDATE attendance SET check_out=NOW() WHERE id=? AND check_out IS NULL")->execute([$attId]);
        redirect('attendance.php', 'success', 'Check-out recorded.');
    }
}

// Filters
$search   = trim($_GET['search'] ?? '');
$dateFrom = $_GET['date_from'] ?? date('Y-m-d');
$dateTo   = $_GET['date_to']   ?? date('Y-m-d');
$method   = $_GET['method']    ?? '';
$page     = max(1, (int)($_GET['page'] ?? 1));
$perPage  = 25;

$where = ['1=1']; $params = [];
if ($search)   { $where[] = "(m.full_name LIKE ? OR m.member_id LIKE ?)"; $like="%$search%"; $params=array_merge($params,[$like,$like]); }
if ($dateFrom) { $where[] = "DATE(a.check_in) >= ?"; $params[] = $dateFrom; }
if ($dateTo)   { $where[] = "DATE(a.check_in) <= ?"; $params[] = $dateTo; }
if ($method)   { $where[] = "a.method = ?"; $params[] = $method; }
$ws = implode(' AND ', $where);

$cStmt = $db->prepare("SELECT COUNT(*) FROM attendance a JOIN members m ON m.id=a.member_id WHERE $ws");
$cStmt->execute($params);
$total = (int)$cStmt->fetchColumn();
$pg    = paginate($total, $perPage, $page);

$stmt = $db->prepare(
    "SELECT a.*, m.full_name, m.member_id AS member_code, m.status AS member_status, u.full_name AS recorded_by_name
     FROM attendance a
     JOIN members m ON m.id=a.member_id
     LEFT JOIN users u ON u.id=a.recorded_by
     WHERE $ws
     ORDER BY a.check_in DESC
     LIMIT {$pg['perPage']} OFFSET {$pg['offset']}"
);
$stmt->execute($params);
$records = $stmt->fetchAll();

// Stats
$todayTotal = (int)$db->query("SELECT COUNT(*) FROM attendance WHERE DATE(check_in)=CURDATE()")->fetchColumn();
$monthTotal = (int)$db->query("SELECT COUNT(*) FROM attendance WHERE YEAR(check_in)=YEAR(CURDATE()) AND MONTH(check_in)=MONTH(CURDATE())")->fetchColumn();

// Frequent visitors (this month)
$frequent = $db->query(
    "SELECT m.full_name, m.member_id AS member_code, COUNT(a.id) AS visits
     FROM attendance a JOIN members m ON m.id=a.member_id
     WHERE a.check_in >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
     GROUP BY a.member_id ORDER BY visits DESC LIMIT 5"
)->fetchAll();

// Active members who haven't visited in 14+ days
$inactiveVisitors = $db->query(
    "SELECT m.full_name, m.member_id AS member_code, m.phone, MAX(a.check_in) AS last_visit
     FROM members m
     LEFT JOIN attendance a ON a.member_id = m.id
     WHERE m.status = 'active'
     GROUP BY m.id
     HAVING last_visit IS NULL OR last_visit < DATE_SUB(CURDATE(), INTERVAL 14 DAY)
     LIMIT 5"
)->fetchAll();

$allMembers = $db->query("SELECT id, member_id, full_name, status FROM members ORDER BY full_name ASC")->fetchAll();
?>

<div class="page-header">
  <div>
    <h1>📋 Attendance Management</h1>
    <p>Today: <?= $todayTotal ?> check-ins &bull; This Month: <?= $monthTotal ?> check-ins</p>
  </div>
  <div style="display:flex;gap:10px;">
    <a href="qr-scanner.php" class="btn btn-info">📷 Open QR Scanner</a>
    <button onclick="openModal('manualCheckinModal')" class="btn btn-primary">➕ Manual Check-In</button>
  </div>
</div>

<!-- Filter bar -->
<div class="filter-bar">
  <form method="GET" class="filter-bar" style="flex:1;gap:10px;margin:0;flex-wrap:wrap;">
    <div class="search-box">
      <span class="search-icon">🔍</span>
      <input type="text" name="search" class="form-control" placeholder="Member name or ID…" value="<?= e($search) ?>">
    </div>
    <input type="date" name="date_from" class="form-control" style="max-width:150px;" value="<?= e($dateFrom) ?>">
    <input type="date" name="date_to"   class="form-control" style="max-width:150px;" value="<?= e($dateTo) ?>">
    <select name="method" class="form-control filter-select" onchange="this.form.submit()">
      <option value="">All Methods</option>
      <option value="qr_scan" <?= $method==='qr_scan'?'selected':''?>>QR Scan</option>
      <option value="manual"  <?= $method==='manual'?'selected':''?>>Manual</option>
    </select>
    <button type="submit" class="btn btn-primary">Filter</button>
    <a href="attendance.php?date_from=&date_to=" class="btn btn-secondary">All Time</a>
  </form>
  <a href="reports.php?type=attendance&date_from=<?= e($dateFrom) ?>&date_to=<?= e($dateTo) ?>" class="btn btn-secondary">📄 CSV</a>
</div>

<!-- Attendance Table -->
<div class="card mb-3">
  <?php if (empty($records)): ?>
    <div class="empty-state"><div class="empty-icon">📋</div><h3>No attendance records found</h3></div>
  <?php else: ?>
  <div class="table-container">
    <table class="data-table">
      <thead><tr><th>Member</th><th>Check-In</th><th>Check-Out</th><th>Method</th><th>Recorded By</th><th>Action</th></tr></thead>
      <tbody>
      <?php foreach ($records as $r): ?>
        <tr>
          <td>
            <div style="font-weight:600;"><?= e($r['full_name']) ?></div>
            <div style="font-size:0.72rem;color:var(--text-muted);"><?= e($r['member_code']) ?></div>
          </td>
          <td><?= formatDateTime($r['check_in']) ?></td>
          <td><?= $r['check_out'] ? formatDateTime($r['check_out']) : '<span class="text-muted">In gym</span>' ?></td>
          <td><span class="badge <?= $r['method']==='qr_scan'?'badge-primary':'badge-info' ?>"><?= e($r['method']) ?></span></td>
          <td style="font-size:0.8rem;"><?= e($r['recorded_by_name'] ?? 'System') ?></td>
          <td>
            <?php if (!$r['check_out']): ?>
              <form method="POST" style="display:inline;">
                <?= csrf_field() ?>
                <input type="hidden" name="act" value="checkout">
                <input type="hidden" name="att_id" value="<?= $r['id'] ?>">
                <button class="btn btn-secondary btn-sm">Check Out</button>
              </form>
            <?php else: ?>—<?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php $pUrl = 'attendance.php?'.http_build_query(array_filter(['search'=>$search,'date_from'=>$dateFrom,'date_to'=>$dateTo,'method'=>$method])); ?>
  <?= paginationLinks($pg, $pUrl) ?>
  <?php endif; ?>
</div>

<!-- Insights row -->
<div class="grid-2">
  <div class="card">
    <div class="card-header"><h2>🏆 Most Frequent Visitors (30 Days)</h2></div>
    <?php if (empty($frequent)): ?>
      <p class="text-muted">No attendance data yet.</p>
    <?php else: ?>
      <ul class="info-list">
        <?php foreach ($frequent as $f): ?>
        <li>
          <span class="label"><?= e($f['full_name']) ?> (<?= e($f['member_code']) ?>)</span>
          <span class="value badge badge-success"><?= $f['visits'] ?> visits</span>
        </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
  <div class="card">
    <div class="card-header"><h2>💤 Active Members Not Visited (14+ Days)</h2></div>
    <?php if (empty($inactiveVisitors)): ?>
      <p class="text-muted">All active members visited recently.</p>
    <?php else: ?>
      <ul class="info-list">
        <?php foreach ($inactiveVisitors as $iv): ?>
        <li>
          <span class="label"><?= e($iv['full_name']) ?> (<?= e($iv['phone']) ?>)</span>
          <span class="value text-muted"><?= $iv['last_visit'] ? formatDate($iv['last_visit']) : 'Never' ?></span>
        </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
</div>

<!-- Manual Check-in Modal -->
<div class="modal-overlay" id="manualCheckinModal">
  <div class="modal">
    <div class="modal-header">
      <h3>➕ Manual Member Check-In</h3>
      <button class="modal-close" onclick="closeModal('manualCheckinModal')">×</button>
    </div>
    <div class="modal-body">
      <form method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="act" value="manual_checkin">
        <div class="form-group">
          <label class="form-label">Select Member *</label>
          <select name="member_db_id" class="form-control" required>
            <option value="">— Select Member —</option>
            <?php foreach ($allMembers as $m): ?>
              <option value="<?= $m['id'] ?>"><?= e($m['full_name']) ?> (<?= e($m['member_id']) ?>) [<?= e($m['status']) ?>]</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label">Notes</label>
          <input type="text" name="notes" class="form-control" placeholder="Optional note…">
        </div>
        <div class="form-group">
          <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:0.85rem;">
            <input type="checkbox" name="allow_duplicate" value="1">
            Admin Override (allow duplicate check-in or expired entry)
          </label>
        </div>
        <div class="modal-footer" style="padding:0;border:none;">
          <button type="button" class="btn btn-secondary" onclick="closeModal('manualCheckinModal')">Cancel</button>
          <button type="submit" class="btn btn-primary">✅ Record Check-In</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php if (($_GET['action'] ?? '') === 'manual'): ?>
<script>document.addEventListener('DOMContentLoaded',()=>openModal('manualCheckinModal'));</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
