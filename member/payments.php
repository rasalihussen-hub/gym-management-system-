<?php
define('PAGE_TITLE', 'My Payments');
define('ACTIVE_PAGE', 'payments');
require_once __DIR__ . '/../includes/member_header.php';

$pays = $db->prepare(
    "SELECT p.*, sp.plan_name, r.receipt_number
     FROM payments p
     LEFT JOIN subscription_plans sp ON sp.id=p.plan_id
     LEFT JOIN receipts r ON r.payment_id=p.id
     WHERE p.member_id=? ORDER BY p.payment_date DESC"
);
$pays->execute([$currentMember['id']]);
$payments = $pays->fetchAll();
?>

<div class="page-header">
  <div><h1>💳 My Payment History</h1><p>All recorded membership payments</p></div>
</div>

<div class="card">
  <?php if (empty($payments)): ?>
    <div class="empty-state"><div class="empty-icon">💳</div><h3>No payments recorded</h3></div>
  <?php else: ?>
    <div class="table-container">
      <table class="data-table">
        <thead><tr><th>Transaction ID</th><th>Plan</th><th>Amount</th><th>Method</th><th>Date</th><th>Status</th><th>Receipt No.</th></tr></thead>
        <tbody>
        <?php foreach ($payments as $p): ?>
          <tr>
            <td style="font-size:0.78rem;color:var(--text-muted);"><?= e($p['transaction_id']) ?></td>
            <td><?= e($p['plan_name'] ?? '—') ?></td>
            <td style="color:var(--accent);font-weight:700;"><?= formatCurrency($p['amount']) ?></td>
            <td><?= methodIcon($p['payment_method']) ?></td>
            <td><?= formatDateTime($p['payment_date']) ?></td>
            <td><?= statusBadge($p['payment_status']) ?></td>
            <td><?= e($p['receipt_number'] ?? '—') ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
