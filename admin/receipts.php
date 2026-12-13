<?php
define('PAGE_TITLE', 'Receipts');
define('ACTIVE_PAGE', 'receipts');
require_once __DIR__ . '/../includes/header.php';

$db = getDB();

// Single receipt view/print
$paymentId = (int)($_GET['payment_id'] ?? 0);
if ($paymentId) {
    $stmt = $db->prepare(
        "SELECT p.*, m.full_name, m.member_id AS member_code, m.phone, m.email,
                sp.plan_name, sp.plan_type,
                r.receipt_number, r.issued_at,
                u.full_name AS issued_by_name,
                s.start_date, s.end_date,
                gs_name.setting_value AS gym_name,
                gs_addr.setting_value AS gym_address,
                gs_phone.setting_value AS gym_phone,
                gs_foot.setting_value AS footer_text
         FROM payments p
         JOIN members m ON m.id=p.member_id
         LEFT JOIN subscription_plans sp ON sp.id=p.plan_id
         LEFT JOIN receipts r ON r.payment_id=p.id
         LEFT JOIN users u ON u.id=r.issued_by
         LEFT JOIN subscriptions s ON s.id=p.subscription_id
         LEFT JOIN gym_settings gs_name  ON gs_name.setting_key='gym_name'
         LEFT JOIN gym_settings gs_addr  ON gs_addr.setting_key='gym_address'
         LEFT JOIN gym_settings gs_phone ON gs_phone.setting_key='gym_phone'
         LEFT JOIN gym_settings gs_foot  ON gs_foot.setting_key='footer_text'
         WHERE p.id=? AND p.payment_status='confirmed'"
    );
    $stmt->execute([$paymentId]);
    $r = $stmt->fetch();
    if (!$r) redirect('receipts.php', 'danger', 'Receipt not found or payment not confirmed.');
    ?>

<div class="page-header no-print">
  <div><h1>🧾 Receipt</h1></div>
  <div style="display:flex;gap:10px;">
    <a href="receipts.php" class="btn btn-secondary no-print">← Back</a>
    <button onclick="window.print()" class="btn btn-primary no-print">🖨️ Print / Save PDF</button>
  </div>
</div>

<div class="receipt-wrapper">
  <div class="receipt-header">
    <h2>🏋️ <?= e($r['gym_name'] ?? 'Adama Fitness Center') ?></h2>
    <p><?= e($r['gym_address'] ?? 'Adama, Oromia, Ethiopia') ?></p>
    <p>Tel: <?= e($r['gym_phone'] ?? '') ?></p>
  </div>

  <div class="receipt-body">
    <div style="text-align:center;margin-bottom:16px;">
      <div style="font-size:0.75rem;color:var(--text-muted);text-transform:uppercase;letter-spacing:1px;">Official Receipt</div>
      <div style="font-size:1.3rem;font-weight:800;color:var(--accent);"><?= e($r['receipt_number'] ?? 'RCP-XXXXXXXX') ?></div>
    </div>

    <div class="receipt-row">
      <span class="r-label">Member Name</span>
      <span class="r-value"><?= e($r['full_name']) ?></span>
    </div>
    <div class="receipt-row">
      <span class="r-label">Member ID</span>
      <span class="r-value"><?= e($r['member_code']) ?></span>
    </div>
    <div class="receipt-row">
      <span class="r-label">Phone</span>
      <span class="r-value"><?= e($r['phone']) ?></span>
    </div>
    <div class="receipt-row">
      <span class="r-label">Subscription Plan</span>
      <span class="r-value"><?= e($r['plan_name'] ?? '—') ?></span>
    </div>
    <div class="receipt-row">
      <span class="r-label">Transaction ID</span>
      <span class="r-value" style="font-size:0.78rem;"><?= e($r['transaction_id']) ?></span>
    </div>
    <div class="receipt-row">
      <span class="r-label">Payment Method</span>
      <span class="r-value"><?= methodIcon($r['payment_method']) ?></span>
    </div>
    <div class="receipt-row">
      <span class="r-label">Payment Date</span>
      <span class="r-value"><?= formatDateTime($r['payment_date']) ?></span>
    </div>
    <?php if ($r['start_date']): ?>
    <div class="receipt-row">
      <span class="r-label">Subscription Start</span>
      <span class="r-value"><?= formatDate($r['start_date']) ?></span>
    </div>
    <div class="receipt-row">
      <span class="r-label">Subscription End</span>
      <span class="r-value"><?= formatDate($r['end_date']) ?></span>
    </div>
    <?php endif; ?>
    <div class="receipt-row">
      <span class="r-label">Issued By</span>
      <span class="r-value"><?= e($r['issued_by_name'] ?? '—') ?></span>
    </div>
    <div class="receipt-row">
      <span class="r-label">Issued On</span>
      <span class="r-value"><?= $r['issued_at'] ? formatDateTime($r['issued_at']) : '—' ?></span>
    </div>

    <div class="receipt-total">
      <span>Total Paid</span>
      <span style="color:var(--accent);"><?= formatCurrency($r['amount']) ?></span>
    </div>
  </div>

  <div class="receipt-footer">
    <?= e($r['footer_text'] ?? 'Thank you for choosing Adama Fitness Center!') ?><br>
    <small>Keep this receipt for your records.</small>
  </div>
</div>

<style>
@media print {
  .no-print, .sidebar, .top-header, #toast-container { display: none !important; }
  .main-content { margin-left: 0 !important; }
  body { background: #fff !important; color: #000 !important; }
  .receipt-wrapper { max-width: 100%; border: 1px solid #ccc; }
  .receipt-header { background: #333 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  .receipt-header, .receipt-body, .receipt-footer { color: #000; }
  .receipt-row .r-label, .receipt-row .r-value { color: #000; }
  .page-content { padding: 0; }
}
</style>

    <?php require_once __DIR__ . '/../includes/footer.php'; exit; }

// ---------------------------------------------------------------- LIST
$search   = trim($_GET['search'] ?? '');
$page     = max(1,(int)($_GET['page']??1));
$perPage  = 20;

$where = ['1=1']; $params = [];
if ($search) { $where[]="(m.full_name LIKE ? OR m.member_id LIKE ? OR r.receipt_number LIKE ?)"; $like="%$search%"; $params=array_merge($params,[$like,$like,$like]); }
$ws = implode(' AND ',$where);

$cStmt = $db->prepare("SELECT COUNT(*) FROM receipts r JOIN members m ON m.id=r.member_id WHERE $ws");
$cStmt->execute($params);
$total = (int)$cStmt->fetchColumn();
$pg    = paginate($total,$perPage,$page);

$stmt = $db->prepare(
    "SELECT r.*, m.full_name, m.member_id AS member_code,
            p.amount, p.payment_method, p.payment_date, sp.plan_name
     FROM receipts r
     JOIN members m ON m.id=r.member_id
     JOIN payments p ON p.id=r.payment_id
     LEFT JOIN subscription_plans sp ON sp.id=p.plan_id
     WHERE $ws ORDER BY r.issued_at DESC LIMIT {$pg['perPage']} OFFSET {$pg['offset']}"
);
$stmt->execute($params);
$receipts = $stmt->fetchAll();
?>

<div class="page-header">
  <div><h1>🧾 Receipts</h1><p><?= number_format($total) ?> total</p></div>
</div>

<div class="filter-bar">
  <form method="GET" style="display:flex;gap:12px;flex:1;">
    <div class="search-box">
      <span class="search-icon">🔍</span>
      <input type="text" name="search" class="form-control" placeholder="Name, ID or Receipt No." value="<?= e($search) ?>">
    </div>
    <button type="submit" class="btn btn-primary">Search</button>
    <?php if ($search): ?><a href="receipts.php" class="btn btn-secondary">✕</a><?php endif; ?>
  </form>
</div>

<div class="card">
  <?php if (empty($receipts)): ?>
    <div class="empty-state"><div class="empty-icon">🧾</div><h3>No receipts found</h3></div>
  <?php else: ?>
  <div class="table-container">
    <table class="data-table">
      <thead><tr><th>Receipt No.</th><th>Member</th><th>Plan</th><th>Amount</th><th>Method</th><th>Date</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($receipts as $r): ?>
        <tr>
          <td style="font-weight:600;color:var(--accent);"><?= e($r['receipt_number']) ?></td>
          <td>
            <div style="font-weight:600;"><?= e($r['full_name']) ?></div>
            <div style="font-size:0.72rem;color:var(--text-muted);"><?= e($r['member_code']) ?></div>
          </td>
          <td><?= e($r['plan_name'] ?? '—') ?></td>
          <td style="font-weight:700;color:var(--accent);"><?= formatCurrency($r['amount']) ?></td>
          <td><?= methodIcon($r['payment_method']) ?></td>
          <td style="font-size:0.8rem;"><?= formatDateTime($r['issued_at']) ?></td>
          <td>
            <a href="receipts.php?payment_id=<?= $r['payment_id'] ?>" class="btn btn-warning btn-sm">🧾 View & Print</a>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php $pUrl = 'receipts.php?'.http_build_query(array_filter(['search'=>$search])); ?>
  <?= paginationLinks($pg, $pUrl) ?>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
