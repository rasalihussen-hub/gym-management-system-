<?php
define('PAGE_TITLE', 'Dashboard');
define('ACTIVE_PAGE', 'dashboard');

require_once __DIR__ . '/../includes/header.php';

$stats = getDashboardStats();
$db    = getDB();

// Recent members
$recentMembers = $db->query(
    "SELECT m.*, sp.plan_type, s.end_date
     FROM members m
     LEFT JOIN subscriptions s ON s.member_id = m.id AND s.status = 'active'
     LEFT JOIN subscription_plans sp ON sp.id = s.plan_id
     ORDER BY m.registered_at DESC LIMIT 8"
)->fetchAll();

// Recent payments
$recentPayments = $db->query(
    "SELECT p.*, m.full_name, m.member_id AS member_code, sp.plan_name
     FROM payments p
     JOIN members m ON m.id = p.member_id
     LEFT JOIN subscription_plans sp ON sp.id = p.plan_id
     ORDER BY p.payment_date DESC LIMIT 8"
)->fetchAll();

// Monthly revenue – last 12 months
$monthlyRevenue = $db->query(
    "SELECT DATE_FORMAT(payment_date,'%Y-%m') AS month_key,
            DATE_FORMAT(payment_date,'%b %Y') AS month_label,
            SUM(amount) AS total
     FROM payments
     WHERE payment_status='confirmed'
       AND payment_date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
     GROUP BY month_key
     ORDER BY month_key ASC"
)->fetchAll();

// Subscription distribution
$subDist = $db->query(
    "SELECT sp.plan_type, COUNT(s.id) AS cnt
     FROM subscriptions s
     JOIN subscription_plans sp ON sp.id = s.plan_id
     WHERE s.status = 'active'
     GROUP BY sp.plan_type"
)->fetchAll();

$subLabels = array_column($subDist, 'plan_type');
$subCounts = array_column($subDist, 'cnt');

// Daily attendance – last 14 days
$attendData = $db->query(
    "SELECT DATE(check_in) AS day, COUNT(*) AS cnt
     FROM attendance
     WHERE check_in >= DATE_SUB(CURDATE(), INTERVAL 14 DAY)
     GROUP BY DATE(check_in)
     ORDER BY day ASC"
)->fetchAll();

// Expiring soon list
$expiringList = $db->query(
    "SELECT m.full_name, m.member_id AS member_code, m.phone,
            s.end_date, DATEDIFF(s.end_date, CURDATE()) AS days_left,
            sp.plan_name
     FROM subscriptions s
     JOIN members m ON m.id = s.member_id
     JOIN subscription_plans sp ON sp.id = s.plan_id
     WHERE s.status = 'active'
       AND s.end_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)
     ORDER BY s.end_date ASC LIMIT 10"
)->fetchAll();

// Unread notifications
$notifications = $db->query(
    "SELECT * FROM notifications WHERE is_read=0 ORDER BY created_at DESC LIMIT 6"
)->fetchAll();
?>

<!-- ===== EXPIRY ALERTS ===== -->
<?php if ($stats['expiring_today'] > 0): ?>
<div class="expiry-strip">
  🚨 <strong><?= $stats['expiring_today'] ?> membership(s)</strong> expire today! &nbsp;
  <a href="subscriptions.php?filter=expiring_today" style="color:var(--warning);font-weight:700;">View →</a>
</div>
<?php endif; ?>

<!-- ===== STATS GRID ===== -->
<div class="stats-grid">
  <div class="stat-card">
    <div class="stat-icon orange">👥</div>
    <div class="stat-info">
      <div class="stat-value"><?= number_format($stats['total_members']) ?></div>
      <div class="stat-label"><?= e(t('total_members')) ?></div>
      <div class="stat-sub"><?= $stats['active_members'] ?> active</div>
    </div>
  </div>
  <div class="stat-card">
    <div class="stat-icon green">✅</div>
    <div class="stat-info">
      <div class="stat-value"><?= number_format($stats['active_members']) ?></div>
      <div class="stat-label"><?= e(t('active_members')) ?></div>
      <div class="stat-sub">With valid subscription</div>
    </div>
  </div>
  <div class="stat-card">
    <div class="stat-icon red">⏰</div>
    <div class="stat-info">
      <div class="stat-value"><?= number_format($stats['expired_members']) ?></div>
      <div class="stat-label"><?= e(t('expired_members')) ?></div>
      <div class="stat-sub">Need renewal</div>
    </div>
  </div>
  <div class="stat-card">
    <div class="stat-icon yellow">⚠️</div>
    <div class="stat-info">
      <div class="stat-value"><?= number_format($stats['expiring_7']) ?></div>
      <div class="stat-label"><?= e(t('expiring_7_days')) ?></div>
      <div class="stat-sub"><?= $stats['expiring_3'] ?> within 3 days</div>
    </div>
  </div>
  <div class="stat-card">
    <div class="stat-icon blue">🏃</div>
    <div class="stat-info">
      <div class="stat-value"><?= number_format($stats['today_attendance']) ?></div>
      <div class="stat-label"><?= e(t('todays_attendance')) ?></div>
      <div class="stat-sub"><?= date('d M Y') ?></div>
    </div>
  </div>
  <div class="stat-card revenue-card">
    <div class="stat-icon orange">💰</div>
    <div class="stat-info">
      <div class="stat-value" style="font-size:1.2rem;"><?= formatCurrency($stats['daily_revenue']) ?></div>
      <div class="stat-label"><?= e(t('todays_revenue')) ?></div>
      <div class="stat-sub"><?= formatCurrency($stats['monthly_revenue']) ?> this month</div>
    </div>
  </div>
  <div class="stat-card revenue-card">
    <div class="stat-icon green">📅</div>
    <div class="stat-info">
      <div class="stat-value" style="font-size:1.2rem;"><?= formatCurrency($stats['monthly_revenue']) ?></div>
      <div class="stat-label"><?= e(t('monthly_revenue')) ?></div>
      <div class="stat-sub"><?= date('F Y') ?></div>
    </div>
  </div>
  <div class="stat-card revenue-card">
    <div class="stat-icon purple">📊</div>
    <div class="stat-info">
      <div class="stat-value" style="font-size:1.2rem;"><?= formatCurrency($stats['annual_revenue']) ?></div>
      <div class="stat-label"><?= e(t('annual_revenue')) ?></div>
      <div class="stat-sub"><?= date('Y') ?></div>
    </div>
  </div>
</div>

<!-- ===== QUICK ACTIONS ===== -->
<div class="quick-actions">
  <a href="members.php?action=add" class="btn btn-primary">➕ <?= e(t('new_member')) ?></a>
  <a href="subscriptions.php?action=add" class="btn btn-success">🔖 <?= e(t('new_subscription')) ?></a>
  <a href="payments.php?action=add" class="btn btn-warning">💳 <?= e(t('record_payment')) ?></a>
  <a href="qr-scanner.php" class="btn btn-info">📷 <?= e(t('qr_scanner')) ?></a>
  <a href="attendance.php?action=manual" class="btn btn-secondary">📋 <?= e(t('manual_checkin')) ?></a>
</div>

<!-- ===== CHARTS ROW ===== -->
<div class="charts-grid mb-3">
  <div class="card">
    <div class="card-header">
      <h2>📈 Monthly Revenue (ETB)</h2>
    </div>
    <div class="chart-container">
      <canvas id="revenueChart"></canvas>
    </div>
  </div>
  <div class="card">
    <div class="card-header">
      <h2>🔖 Active Subscriptions</h2>
    </div>
    <div class="chart-container">
      <canvas id="subChart"></canvas>
    </div>
  </div>
</div>

<div class="charts-grid mb-3">
  <div class="card">
    <div class="card-header">
      <h2>🏃 Attendance (Last 14 Days)</h2>
    </div>
    <div class="chart-container">
      <canvas id="attendChart"></canvas>
    </div>
  </div>
  <div class="card">
    <div class="card-header">
      <h2>⚠️ Expiring Soon</h2>
    </div>
    <?php if (empty($expiringList)): ?>
      <div class="empty-state">
        <div class="empty-icon">✅</div>
        <h3>No memberships expiring soon</h3>
        <p>All members have valid subscriptions.</p>
      </div>
    <?php else: ?>
    <div class="table-container">
      <table class="data-table">
        <thead><tr><th>Member</th><th>Plan</th><th>Expires</th><th>Days Left</th></tr></thead>
        <tbody>
        <?php foreach ($expiringList as $row): ?>
          <tr>
            <td>
              <div style="font-weight:600;"><?= e($row['full_name']) ?></div>
              <div style="font-size:0.75rem;color:var(--text-muted);"><?= e($row['member_code']) ?></div>
            </td>
            <td><?= planBadge($row['plan_name']) ?></td>
            <td><?= formatDate($row['end_date']) ?></td>
            <td>
              <?php $dl = (int)$row['days_left']; ?>
              <span class="badge <?= $dl<=0?'badge-danger':($dl<=3?'badge-warning':'badge-info') ?>">
                <?= $dl <= 0 ? 'Today' : $dl . 'd' ?>
              </span>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>
</div>

<!-- ===== RECENT MEMBERS + PAYMENTS ===== -->
<div class="grid-2 mb-3">
  <div class="card">
    <div class="card-header">
      <h2>👥 Recent Members</h2>
      <a href="members.php" class="btn btn-secondary btn-sm">View All</a>
    </div>
    <?php if (empty($recentMembers)): ?>
      <div class="empty-state"><div class="empty-icon">👤</div><h3>No members yet</h3></div>
    <?php else: ?>
    <div class="table-container">
      <table class="data-table">
        <thead><tr><th>Member</th><th>Status</th><th>Plan</th><th>Joined</th></tr></thead>
        <tbody>
        <?php foreach ($recentMembers as $m): ?>
          <tr>
            <td>
              <div style="display:flex;gap:10px;align-items:center;">
                <div class="td-avatar"><?= strtoupper(substr($m['full_name'],0,1)) ?></div>
                <div>
                  <div style="font-weight:600;font-size:0.875rem;"><?= e($m['full_name']) ?></div>
                  <div style="font-size:0.72rem;color:var(--text-muted);"><?= e($m['member_id']) ?></div>
                </div>
              </div>
            </td>
            <td><?= statusBadge($m['status']) ?></td>
            <td><?= $m['plan_type'] ? planBadge($m['plan_type']) : '—' ?></td>
            <td style="font-size:0.8rem;color:var(--text-muted);"><?= formatDate($m['registered_at']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

  <div class="card">
    <div class="card-header">
      <h2>💳 Recent Payments</h2>
      <a href="payments.php" class="btn btn-secondary btn-sm">View All</a>
    </div>
    <?php if (empty($recentPayments)): ?>
      <div class="empty-state"><div class="empty-icon">💳</div><h3>No payments yet</h3></div>
    <?php else: ?>
    <div class="table-container">
      <table class="data-table">
        <thead><tr><th>Member</th><th>Amount</th><th>Method</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($recentPayments as $p): ?>
          <tr>
            <td>
              <div style="font-weight:600;font-size:0.875rem;"><?= e($p['full_name']) ?></div>
              <div style="font-size:0.72rem;color:var(--text-muted);"><?= formatDate($p['payment_date'],'d M') ?></div>
            </td>
            <td style="font-weight:600;color:var(--accent);"><?= formatCurrency($p['amount']) ?></td>
            <td style="font-size:0.8rem;"><?= methodIcon($p['payment_method']) ?></td>
            <td><?= statusBadge($p['payment_status']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>
</div>

<!-- ===== NOTIFICATIONS ===== -->
<?php if (!empty($notifications)): ?>
<div class="card mb-3">
  <div class="card-header">
    <h2>🔔 Recent Notifications</h2>
    <a href="notifications.php" class="btn btn-secondary btn-sm">View All</a>
  </div>
  <?php foreach ($notifications as $n): ?>
    <?php
      $icons = [
        'subscription_expiring_7'     => '⚠️',
        'subscription_expiring_3'     => '🔥',
        'subscription_expiring_today' => '🚨',
        'subscription_expired'        => '❌',
        'payment_received'            => '💳',
        'member_registered'           => '👤',
        'daily_summary'               => '📊',
      ];
      $icon = $icons[$n['type']] ?? '🔔';
    ?>
    <div class="notif-item unread">
      <div class="notif-icon expiring"><?= $icon ?></div>
      <div class="notif-content">
        <div class="notif-title"><?= e($n['title']) ?></div>
        <div class="notif-msg"><?= e($n['message']) ?></div>
        <div class="notif-time"><?= formatDateTime($n['created_at']) ?></div>
      </div>
    </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- ===== CHART JS DATA ===== -->
<script>
const CHART_DEFAULTS = {
  color: '#a0a0a0',
  grid:  'rgba(255,255,255,0.05)',
  bg:    '#222222',
};

// Revenue Chart
(function(){
  const labels = <?= json_encode(array_column($monthlyRevenue, 'month_label')) ?>;
  const data   = <?= json_encode(array_map(fn($r)=>(float)$r['total'], $monthlyRevenue)) ?>;
  const ctx    = document.getElementById('revenueChart');
  if (!ctx) return;
  new Chart(ctx, {
    type: 'bar',
    data: {
      labels,
      datasets: [{
        label: 'Revenue (ETB)',
        data,
        backgroundColor: 'rgba(255,107,0,0.7)',
        borderColor: '#ff6b00',
        borderWidth: 1,
        borderRadius: 6,
      }]
    },
    options: {
      responsive: true, maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: {
        x: { ticks: { color: CHART_DEFAULTS.color }, grid: { color: CHART_DEFAULTS.grid } },
        y: { ticks: { color: CHART_DEFAULTS.color }, grid: { color: CHART_DEFAULTS.grid },
             beginAtZero: true }
      }
    }
  });
})();

// Subscription doughnut
(function(){
  const labels = <?= json_encode($subLabels) ?>;
  const data   = <?= json_encode($subCounts) ?>;
  const ctx    = document.getElementById('subChart');
  if (!ctx) return;
  new Chart(ctx, {
    type: 'doughnut',
    data: {
      labels: labels.map(l => l.charAt(0).toUpperCase() + l.slice(1)),
      datasets: [{
        data,
        backgroundColor: ['#17a2b8','#ff6b00','#28a745'],
        borderColor: '#222',
        borderWidth: 2,
      }]
    },
    options: {
      responsive: true, maintainAspectRatio: false,
      plugins: {
        legend: { position: 'bottom', labels: { color: '#a0a0a0', padding: 16 } }
      }
    }
  });
})();

// Attendance Chart
(function(){
  const labels = <?= json_encode(array_map(fn($r)=>date('d M', strtotime($r['day'])), $attendData)) ?>;
  const data   = <?= json_encode(array_map(fn($r)=>(int)$r['cnt'], $attendData)) ?>;
  const ctx    = document.getElementById('attendChart');
  if (!ctx) return;
  new Chart(ctx, {
    type: 'line',
    data: {
      labels,
      datasets: [{
        label: 'Check-ins',
        data,
        borderColor: '#17a2b8',
        backgroundColor: 'rgba(23,162,184,0.1)',
        fill: true,
        tension: 0.4,
        pointBackgroundColor: '#17a2b8',
      }]
    },
    options: {
      responsive: true, maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: {
        x: { ticks: { color: '#a0a0a0' }, grid: { color: 'rgba(255,255,255,0.05)' } },
        y: { ticks: { color: '#a0a0a0' }, grid: { color: 'rgba(255,255,255,0.05)' }, beginAtZero: true }
      }
    }
  });
})();
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
