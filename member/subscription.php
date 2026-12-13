<?php
define('PAGE_TITLE', 'My Subscriptions');
define('ACTIVE_PAGE', 'subscription');
require_once __DIR__ . '/../includes/member_header.php';

$subs = $db->prepare(
    "SELECT s.*, sp.plan_name, sp.plan_type
     FROM subscriptions s JOIN subscription_plans sp ON sp.id=s.plan_id
     WHERE s.member_id=? ORDER BY s.created_at DESC"
);
$subs->execute([$currentMember['id']]);
$subscriptions = $subs->fetchAll();
$activeSub     = getActiveSub((int)$currentMember['id']);
?>

<div class="page-header">
  <div><h1>🔖 My Subscriptions</h1><p>Current plan and subscription history</p></div>
</div>

<?php if ($activeSub): ?>
<div class="card mb-3" style="border-color:var(--success);">
  <div class="card-header"><h2>✅ Current Active Plan</h2></div>
  <ul class="info-list">
    <li><span class="label">Plan</span><span class="value"><?= planBadge($activeSub['plan_type']) ?> <?= e($activeSub['plan_name']) ?></span></li>
    <li><span class="label">Start Date</span><span class="value"><?= formatDate($activeSub['start_date']) ?></span></li>
    <li><span class="label">Expiration Date</span><span class="value"><?= formatDate($activeSub['end_date']) ?></span></li>
    <li><span class="label">Days Remaining</span><span class="value"><span class="badge badge-success"><?= max(0, daysRemaining($activeSub['end_date'])) ?> days</span></span></li>
  </ul>
</div>
<?php else: ?>
<div class="alert alert-danger">❌ You currently have no active subscription. Please visit the front desk to renew.</div>
<?php endif; ?>

<div class="card">
  <div class="card-header"><h2>Subscription History</h2></div>
  <?php if (empty($subscriptions)): ?>
    <div class="empty-state"><div class="empty-icon">🔖</div><h3>No subscription records</h3></div>
  <?php else: ?>
    <div class="table-container">
      <table class="data-table">
        <thead><tr><th>Plan</th><th>Start Date</th><th>End Date</th><th>Amount</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($subscriptions as $s): ?>
          <tr>
            <td><?= planBadge($s['plan_type']) ?> <?= e($s['plan_name']) ?></td>
            <td><?= formatDate($s['start_date']) ?></td>
            <td><?= formatDate($s['end_date']) ?></td>
            <td style="color:var(--accent);font-weight:600;"><?= formatCurrency($s['amount_paid']) ?></td>
            <td><?= statusBadge($s['status']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
