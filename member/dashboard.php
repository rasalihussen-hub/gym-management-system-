<?php
define('PAGE_TITLE', 'Member Dashboard');
define('ACTIVE_PAGE', 'dashboard');
require_once __DIR__ . '/../includes/member_header.php';

$memberId  = (int)$currentMember['id'];
$activeSub = getActiveSub($memberId);
$daysLeft  = $activeSub ? max(0, daysRemaining($activeSub['end_date'])) : 0;

$totalVisits = (int)$db->query("SELECT COUNT(*) FROM attendance WHERE member_id=$memberId")->fetchColumn();
$monthVisits = (int)$db->query("SELECT COUNT(*) FROM attendance WHERE member_id=$memberId AND YEAR(check_in)=YEAR(CURDATE()) AND MONTH(check_in)=MONTH(CURDATE())")->fetchColumn();

$announcements = $db->query(
    "SELECT * FROM announcements WHERE is_active=1 AND target IN ('all','members')
     AND (expires_at IS NULL OR expires_at >= NOW()) ORDER BY created_at DESC LIMIT 5"
)->fetchAll();

$recentAtt = $db->prepare("SELECT * FROM attendance WHERE member_id=? ORDER BY check_in DESC LIMIT 5");
$recentAtt->execute([$memberId]);
$recentAttendance = $recentAtt->fetchAll();
?>

<div class="page-header">
  <div>
    <h1><?= e(t('welcome')) ?>, <?= e($currentMember['full_name']) ?> 👋</h1>
    <p><?= e(t('member_id')) ?>: <strong class="text-accent"><?= e($currentMember['member_id']) ?></strong></p>
  </div>
  <a href="qr-code.php" class="btn btn-primary">📱 <?= e(t('show_checkin_qr')) ?></a>
</div>

<!-- Stats -->
<div class="stats-grid">
  <div class="stat-card">
    <div class="stat-icon <?= $activeSub ? 'green' : 'red' ?>">🔖</div>
    <div class="stat-info">
      <div class="stat-value" style="font-size:1.15rem;"><?= $activeSub ? e($activeSub['plan_name']) : 'No Active Plan' ?></div>
      <div class="stat-label"><?= e(t('membership_status')) ?></div>
      <div class="stat-sub"><?= statusBadge($currentMember['status']) ?></div>
    </div>
  </div>
  <div class="stat-card">
    <div class="stat-icon orange">⏳</div>
    <div class="stat-info">
      <div class="stat-value"><?= $daysLeft ?></div>
      <div class="stat-label"><?= e(t('days_remaining')) ?></div>
      <div class="stat-sub"><?= $activeSub ? 'Expires: ' . formatDate($activeSub['end_date']) : 'Please renew at reception' ?></div>
    </div>
  </div>
  <div class="stat-card">
    <div class="stat-icon blue">🏃</div>
    <div class="stat-info">
      <div class="stat-value"><?= $monthVisits ?></div>
      <div class="stat-label"><?= e(t('visits_this_month')) ?></div>
      <div class="stat-sub"><?= $totalVisits ?> total check-ins</div>
    </div>
  </div>
</div>

<div class="grid-2">
  <!-- QR Quick Card -->
  <div class="card text-center">
    <div class="card-header"><h2>📱 Quick Check-In QR Code</h2></div>
    <div class="qr-display" id="dashQr" style="margin:10px auto;"></div>
    <p class="text-muted mt-1" style="font-size:0.85rem;">Present this QR code at the gym entrance</p>
  </div>

  <!-- Announcements -->
  <div class="card">
    <div class="card-header"><h2>📢 Gym Announcements</h2></div>
    <?php if (empty($announcements)): ?>
      <div class="empty-state"><div class="empty-icon">📢</div><h3>No announcements right now</h3></div>
    <?php else: ?>
      <?php foreach ($announcements as $a): ?>
      <div style="padding:10px 0;border-bottom:1px solid var(--border);">
        <strong style="color:var(--accent);"><?= e($a['title']) ?></strong>
        <p style="font-size:0.85rem;color:var(--text-secondary);margin-top:4px;"><?= nl2br(e($a['content'])) ?></p>
        <small class="text-muted"><?= formatDate($a['created_at']) ?></small>
      </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>

<!-- Recent Attendance -->
<div class="card mt-2">
  <div class="card-header">
    <h2>📋 Recent Check-Ins</h2>
    <a href="attendance.php" class="btn btn-secondary btn-sm">View All</a>
  </div>
  <?php if (empty($recentAttendance)): ?>
    <p class="text-muted">No check-ins recorded yet.</p>
  <?php else: ?>
    <div class="table-container">
      <table class="data-table">
        <thead><tr><th>Check-In</th><th>Check-Out</th><th>Method</th></tr></thead>
        <tbody>
        <?php foreach ($recentAttendance as $ra): ?>
          <tr>
            <td><?= formatDateTime($ra['check_in']) ?></td>
            <td><?= $ra['check_out'] ? formatDateTime($ra['check_out']) : '—' ?></td>
            <td><span class="badge badge-info"><?= e($ra['method']) ?></span></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
  new QRCode(document.getElementById('dashQr'), {
    text: "<?= addslashes($currentMember['qr_code'] ?? $currentMember['member_id']) ?>",
    width: 170, height: 170, colorDark: "#000", colorLight: "#fff"
  });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
