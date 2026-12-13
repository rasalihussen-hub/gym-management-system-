<?php
define('PAGE_TITLE', 'My Attendance');
define('ACTIVE_PAGE', 'attendance');
require_once __DIR__ . '/../includes/member_header.php';

$att = $db->prepare("SELECT * FROM attendance WHERE member_id=? ORDER BY check_in DESC LIMIT 100");
$att->execute([$currentMember['id']]);
$records = $att->fetchAll();
?>

<div class="page-header">
  <div><h1>📋 My Attendance History</h1><p>Your last 100 gym check-ins</p></div>
</div>

<div class="card">
  <?php if (empty($records)): ?>
    <div class="empty-state"><div class="empty-icon">🏃</div><h3>No attendance records yet</h3></div>
  <?php else: ?>
    <div class="table-container">
      <table class="data-table">
        <thead><tr><th>#</th><th>Date</th><th>Check-In Time</th><th>Check-Out Time</th><th>Method</th></tr></thead>
        <tbody>
        <?php foreach ($records as $i => $a): ?>
          <tr>
            <td style="color:var(--text-muted);"><?= $i+1 ?></td>
            <td><?= formatDate($a['check_in']) ?></td>
            <td><?= date('H:i:s', strtotime($a['check_in'])) ?></td>
            <td><?= $a['check_out'] ? date('H:i:s', strtotime($a['check_out'])) : '—' ?></td>
            <td><span class="badge badge-info"><?= e($a['method']) ?></span></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
