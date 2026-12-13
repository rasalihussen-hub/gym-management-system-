<?php
define('PAGE_TITLE', 'Business Analytics');
define('ACTIVE_PAGE', 'analytics');
require_once __DIR__ . '/../includes/header.php';

$db       = getDB();
$dateFrom = $_GET['date_from'] ?? date('Y-01-01');
$dateTo   = $_GET['date_to']   ?? date('Y-m-d');

// Summary KPIs
$revStmt = $db->prepare("SELECT COALESCE(SUM(amount),0) FROM payments WHERE payment_status='confirmed' AND DATE(payment_date) BETWEEN ? AND ?");
$revStmt->execute([$dateFrom, $dateTo]);
$periodRevenue = (float)$revStmt->fetchColumn();

$newMembersStmt = $db->prepare("SELECT COUNT(*) FROM members WHERE DATE(registered_at) BETWEEN ? AND ?");
$newMembersStmt->execute([$dateFrom, $dateTo]);
$newMembers = (int)$newMembersStmt->fetchColumn();

$renewalsStmt = $db->prepare("SELECT COUNT(*) FROM subscriptions WHERE renewed_from IS NOT NULL AND DATE(created_at) BETWEEN ? AND ?");
$renewalsStmt->execute([$dateFrom, $dateTo]);
$renewals = (int)$renewalsStmt->fetchColumn();

$attStmt = $db->prepare("SELECT COUNT(*) FROM attendance WHERE DATE(check_in) BETWEEN ? AND ?");
$attStmt->execute([$dateFrom, $dateTo]);
$totalCheckins = (int)$attStmt->fetchColumn();

// Revenue by subscription type
$revByPlan = $db->prepare(
    "SELECT COALESCE(sp.plan_name,'Other') AS label, SUM(p.amount) AS total
     FROM payments p LEFT JOIN subscription_plans sp ON sp.id=p.plan_id
     WHERE p.payment_status='confirmed' AND DATE(p.payment_date) BETWEEN ? AND ?
     GROUP BY sp.id"
);
$revByPlan->execute([$dateFrom, $dateTo]);
$revByPlanData = $revByPlan->fetchAll();

// Revenue by payment method
$revByMethod = $db->prepare(
    "SELECT payment_method, SUM(amount) AS total
     FROM payments WHERE payment_status='confirmed' AND DATE(payment_date) BETWEEN ? AND ?
     GROUP BY payment_method"
);
$revByMethod->execute([$dateFrom, $dateTo]);
$revByMethodData = $revByMethod->fetchAll();

// Monthly revenue trend
$monthlyTrend = $db->prepare(
    "SELECT DATE_FORMAT(payment_date,'%Y-%m') AS mkey, DATE_FORMAT(payment_date,'%b %Y') AS mlabel, SUM(amount) AS total
     FROM payments WHERE payment_status='confirmed' AND DATE(payment_date) BETWEEN ? AND ?
     GROUP BY mkey ORDER BY mkey ASC"
);
$monthlyTrend->execute([$dateFrom, $dateTo]);
$monthlyTrendData = $monthlyTrend->fetchAll();

// Member growth trend
$memberGrowth = $db->prepare(
    "SELECT DATE_FORMAT(registered_at,'%Y-%m') AS mkey, DATE_FORMAT(registered_at,'%b %Y') AS mlabel, COUNT(*) AS cnt
     FROM members WHERE DATE(registered_at) BETWEEN ? AND ?
     GROUP BY mkey ORDER BY mkey ASC"
);
$memberGrowth->execute([$dateFrom, $dateTo]);
$memberGrowthData = $memberGrowth->fetchAll();

// Retention rate (active vs total non-inactive)
$totalEligible = (int)$db->query("SELECT COUNT(*) FROM members WHERE status IN ('active','expired')")->fetchColumn();
$activeCount   = (int)$db->query("SELECT COUNT(*) FROM members WHERE status='active'")->fetchColumn();
$retentionRate = $totalEligible > 0 ? round(($activeCount / $totalEligible) * 100, 1) : 0;
?>

<div class="page-header">
  <div>
    <h1>📈 Business Analytics</h1>
    <p>Real-time financial and membership insights from MySQL</p>
  </div>
  <div style="display:flex;gap:10px;">
    <button onclick="window.print()" class="btn btn-secondary no-print">🖨️ Print</button>
    <a href="reports.php" class="btn btn-primary no-print">📄 Export Reports</a>
  </div>
</div>

<!-- Date Filter -->
<div class="filter-bar no-print">
  <form method="GET" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
    <label style="font-size:0.85rem;color:var(--text-secondary);">From:</label>
    <input type="date" name="date_from" class="form-control" style="max-width:160px;" value="<?= e($dateFrom) ?>">
    <label style="font-size:0.85rem;color:var(--text-secondary);">To:</label>
    <input type="date" name="date_to" class="form-control" style="max-width:160px;" value="<?= e($dateTo) ?>">
    <button type="submit" class="btn btn-primary">Apply Filter</button>
  </form>
</div>

<!-- KPIs -->
<div class="stats-grid">
  <div class="stat-card revenue-card">
    <div class="stat-icon orange">💰</div>
    <div class="stat-info">
      <div class="stat-value" style="font-size:1.2rem;"><?= formatCurrency($periodRevenue) ?></div>
      <div class="stat-label">Period Revenue</div>
    </div>
  </div>
  <div class="stat-card">
    <div class="stat-icon green">👥</div>
    <div class="stat-info">
      <div class="stat-value"><?= $newMembers ?></div>
      <div class="stat-label">New Members</div>
    </div>
  </div>
  <div class="stat-card">
    <div class="stat-icon blue">🔄</div>
    <div class="stat-info">
      <div class="stat-value"><?= $renewals ?></div>
      <div class="stat-label">Renewals</div>
    </div>
  </div>
  <div class="stat-card">
    <div class="stat-icon purple">📊</div>
    <div class="stat-info">
      <div class="stat-value"><?= $retentionRate ?>%</div>
      <div class="stat-label">Active Retention</div>
      <div class="stat-sub"><?= $activeCount ?> / <?= $totalEligible ?> members</div>
    </div>
  </div>
  <div class="stat-card">
    <div class="stat-icon yellow">🏃</div>
    <div class="stat-info">
      <div class="stat-value"><?= $totalCheckins ?></div>
      <div class="stat-label">Total Check-Ins</div>
    </div>
  </div>
</div>

<!-- Charts -->
<div class="charts-grid">
  <div class="card">
    <div class="card-header"><h2>💰 Revenue Trend (ETB)</h2></div>
    <div class="chart-container"><canvas id="revTrendChart"></canvas></div>
  </div>
  <div class="card">
    <div class="card-header"><h2>👥 Member Growth</h2></div>
    <div class="chart-container"><canvas id="growthChart"></canvas></div>
  </div>
  <div class="card">
    <div class="card-header"><h2>🔖 Revenue by Plan</h2></div>
    <div class="chart-container"><canvas id="planRevChart"></canvas></div>
  </div>
  <div class="card">
    <div class="card-header"><h2>💳 Revenue by Payment Method</h2></div>
    <div class="chart-container"><canvas id="methodRevChart"></canvas></div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
  const cOpts = { responsive: true, maintainAspectRatio: false };

  new Chart(document.getElementById('revTrendChart'), {
    type: 'line',
    data: {
      labels: <?= json_encode(array_column($monthlyTrendData, 'mlabel')) ?>,
      datasets: [{
        label: 'Revenue (ETB)',
        data: <?= json_encode(array_map(fn($r)=>(float)$r['total'], $monthlyTrendData)) ?>,
        borderColor: '#ff6b00', backgroundColor: 'rgba(255,107,0,0.15)', fill: true, tension: 0.35
      }]
    },
    options: { ...cOpts, scales: { x:{ticks:{color:'#a0a0a0'}}, y:{ticks:{color:'#a0a0a0'},beginAtZero:true} } }
  });

  new Chart(document.getElementById('growthChart'), {
    type: 'bar',
    data: {
      labels: <?= json_encode(array_column($memberGrowthData, 'mlabel')) ?>,
      datasets: [{
        label: 'New Members',
        data: <?= json_encode(array_map(fn($r)=>(int)$r['cnt'], $memberGrowthData)) ?>,
        backgroundColor: '#28a745', borderRadius: 6
      }]
    },
    options: { ...cOpts, scales: { x:{ticks:{color:'#a0a0a0'}}, y:{ticks:{color:'#a0a0a0'},beginAtZero:true} } }
  });

  new Chart(document.getElementById('planRevChart'), {
    type: 'doughnut',
    data: {
      labels: <?= json_encode(array_column($revByPlanData, 'label')) ?>,
      datasets: [{
        data: <?= json_encode(array_map(fn($r)=>(float)$r['total'], $revByPlanData)) ?>,
        backgroundColor: ['#17a2b8','#ff6b00','#28a745','#9b59b6'], borderColor: '#222'
      }]
    },
    options: { ...cOpts, plugins: { legend: { position:'bottom', labels:{color:'#a0a0a0'} } } }
  });

  new Chart(document.getElementById('methodRevChart'), {
    type: 'pie',
    data: {
      labels: <?= json_encode(array_map(fn($r)=>strtoupper(str_replace('_',' ',$r['payment_method'])), $revByMethodData)) ?>,
      datasets: [{
        data: <?= json_encode(array_map(fn($r)=>(float)$r['total'], $revByMethodData)) ?>,
        backgroundColor: ['#28a745','#17a2b8','#ff6b00','#ffc107','#9b59b6'], borderColor: '#222'
      }]
    },
    options: { ...cOpts, plugins: { legend: { position:'bottom', labels:{color:'#a0a0a0'} } } }
  });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
