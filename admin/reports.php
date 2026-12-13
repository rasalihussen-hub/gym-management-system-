<?php
/**
 * Reports & CSV Export
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
requireAdmin();

$db       = getDB();
$type     = $_GET['type'] ?? 'payments';
$export   = $_GET['export'] ?? '';
$dateFrom = $_GET['date_from'] ?? date('Y-m-01');
$dateTo   = $_GET['date_to']   ?? date('Y-m-d');

$headers = [];
$rows    = [];
$title   = 'Report';

switch ($type) {
    case 'members':
        $title   = 'All Members Report';
        $headers = ['Member ID','Full Name','Phone','Gender','Status','Registered At'];
        $rows    = $db->query("SELECT member_id, full_name, phone, COALESCE(gender,''), status, registered_at FROM members ORDER BY registered_at DESC")->fetchAll(PDO::FETCH_NUM);
        break;
    case 'active_members':
        $title   = 'Active Members Report';
        $headers = ['Member ID','Full Name','Phone','Plan','Start Date','End Date'];
        $rows    = $db->query(
            "SELECT m.member_id, m.full_name, m.phone, sp.plan_name, s.start_date, s.end_date
             FROM members m JOIN subscriptions s ON s.member_id=m.id AND s.status='active'
             JOIN subscription_plans sp ON sp.id=s.plan_id WHERE m.status='active' ORDER BY s.end_date ASC"
        )->fetchAll(PDO::FETCH_NUM);
        break;
    case 'expired_members':
        $title   = 'Expired Members Report';
        $headers = ['Member ID','Full Name','Phone','Status','Registered At'];
        $rows    = $db->query("SELECT member_id, full_name, phone, status, registered_at FROM members WHERE status='expired' ORDER BY updated_at DESC")->fetchAll(PDO::FETCH_NUM);
        break;
    case 'subscriptions':
        $title   = 'Subscription History Report';
        $headers = ['Member ID','Member Name','Plan','Start Date','End Date','Amount (ETB)','Status'];
        $stmt    = $db->prepare(
            "SELECT m.member_id, m.full_name, sp.plan_name, s.start_date, s.end_date, s.amount_paid, s.status
             FROM subscriptions s JOIN members m ON m.id=s.member_id JOIN subscription_plans sp ON sp.id=s.plan_id
             WHERE DATE(s.created_at) BETWEEN ? AND ? ORDER BY s.created_at DESC"
        );
        $stmt->execute([$dateFrom, $dateTo]);
        $rows = $stmt->fetchAll(PDO::FETCH_NUM);
        break;
    case 'attendance':
        $title   = 'Attendance History Report';
        $headers = ['Member ID','Member Name','Check-In','Check-Out','Method'];
        $stmt    = $db->prepare(
            "SELECT m.member_id, m.full_name, a.check_in, COALESCE(a.check_out,''), a.method
             FROM attendance a JOIN members m ON m.id=a.member_id
             WHERE DATE(a.check_in) BETWEEN ? AND ? ORDER BY a.check_in DESC"
        );
        $stmt->execute([$dateFrom, $dateTo]);
        $rows = $stmt->fetchAll(PDO::FETCH_NUM);
        break;
    case 'payments':
    default:
        $title   = 'Payment History Report';
        $headers = ['Transaction ID','Member ID','Member Name','Plan','Amount (ETB)','Method','Status','Date'];
        $stmt    = $db->prepare(
            "SELECT p.transaction_id, m.member_id, m.full_name, COALESCE(sp.plan_name,''), p.amount, p.payment_method, p.payment_status, p.payment_date
             FROM payments p JOIN members m ON m.id=p.member_id LEFT JOIN subscription_plans sp ON sp.id=p.plan_id
             WHERE DATE(p.payment_date) BETWEEN ? AND ? ORDER BY p.payment_date DESC"
        );
        $stmt->execute([$dateFrom, $dateTo]);
        $rows = $stmt->fetchAll(PDO::FETCH_NUM);
        break;
}

if ($export === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="gym_report_' . $type . '_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, $headers);
    foreach ($rows as $row) fputcsv($out, $row);
    fclose($out);
    exit;
}

define('PAGE_TITLE', 'Reports');
define('ACTIVE_PAGE', 'reports');
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header no-print">
  <div>
    <h1>📄 Reports & Exports</h1>
    <p><?= e($title) ?> (<?= count($rows) ?> rows)</p>
  </div>
  <div style="display:flex;gap:10px;">
    <a href="?type=<?= e($type) ?>&date_from=<?= e($dateFrom) ?>&date_to=<?= e($dateTo) ?>&export=csv" class="btn btn-success">⬇️ Export CSV</a>
    <button onclick="window.print()" class="btn btn-secondary">🖨️ Print</button>
  </div>
</div>

<div class="filter-bar no-print">
  <form method="GET" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
    <select name="type" class="form-control filter-select" onchange="this.form.submit()">
      <option value="payments"        <?= $type==='payments'?'selected':''?>>Payment History / Revenue</option>
      <option value="members"         <?= $type==='members'?'selected':''?>>All Members</option>
      <option value="active_members"  <?= $type==='active_members'?'selected':''?>>Active Members</option>
      <option value="expired_members" <?= $type==='expired_members'?'selected':''?>>Expired Members</option>
      <option value="subscriptions"   <?= $type==='subscriptions'?'selected':''?>>Subscription History</option>
      <option value="attendance"      <?= $type==='attendance'?'selected':''?>>Attendance History</option>
    </select>
    <input type="date" name="date_from" class="form-control" style="max-width:155px;" value="<?= e($dateFrom) ?>">
    <input type="date" name="date_to"   class="form-control" style="max-width:155px;" value="<?= e($dateTo) ?>">
    <button type="submit" class="btn btn-primary">Generate</button>
  </form>
</div>

<div class="card">
  <div class="card-header"><h2><?= e($title) ?></h2></div>
  <?php if (empty($rows)): ?>
    <div class="empty-state"><div class="empty-icon">📄</div><h3>No records for selected criteria</h3></div>
  <?php else: ?>
  <div class="table-container">
    <table class="data-table">
      <thead><tr><?php foreach ($headers as $h): ?><th><?= e($h) ?></th><?php endforeach; ?></tr></thead>
      <tbody>
        <?php foreach ($rows as $row): ?>
        <tr><?php foreach ($row as $cell): ?><td><?= e((string)$cell) ?></td><?php endforeach; ?></tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
