<?php
define('PAGE_TITLE', 'Payments');
define('ACTIVE_PAGE', 'payments');
require_once __DIR__ . '/../includes/header.php';

$db     = getDB();
$action = $_GET['action'] ?? '';

// ---------------------------------------------------------------- POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = $_POST['act'] ?? '';

    if ($act === 'record') {
        $memberId  = (int)($_POST['member_db_id'] ?? 0);
        $planId    = (int)($_POST['plan_id'] ?? 0);
        $subId     = (int)($_POST['sub_id'] ?? 0) ?: null;
        $amount    = (float)($_POST['amount'] ?? 0);
        $method    = $_POST['payment_method'] ?? 'cash';
        $pStatus   = $_POST['payment_status'] ?? 'pending';
        $payDate   = $_POST['payment_date'] ?? date('Y-m-d H:i:s');
        $ref       = trim($_POST['reference_number'] ?? '');
        $notes     = trim($_POST['notes'] ?? '');

        if (!$memberId || $amount <= 0) redirect('payments.php', 'danger', 'Member and amount are required.');

        $txnId = generateTransactionId();
        $db->beginTransaction();
        try {
            $db->prepare(
                "INSERT INTO payments (transaction_id,member_id,subscription_id,plan_id,amount,payment_method,
                  payment_status,payment_date,reference_number,notes,received_by)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?)"
            )->execute([$txnId,$memberId,$subId,$planId ?: null,$amount,$method,$pStatus,$payDate,$ref ?: null,$notes ?: null,$_SESSION['user_id']]);
            $payId = (int)$db->lastInsertId();

            // If confirmed, generate receipt
            if ($pStatus === 'confirmed') {
                $rcpNum = generateReceiptNumber();
                $db->prepare(
                    "INSERT INTO receipts (receipt_number,payment_id,member_id,issued_by) VALUES (?,?,?,?)"
                )->execute([$rcpNum,$payId,$memberId,$_SESSION['user_id']]);

                // If subscription given, link it
                if ($subId) {
                    $db->prepare("UPDATE subscriptions SET amount_paid=?, status='active' WHERE id=?")->execute([$amount,$subId]);
                    $db->prepare("UPDATE members SET status='active' WHERE id=?")->execute([$memberId]);
                }

                // Notification
                $memberRow = $db->prepare("SELECT full_name FROM members WHERE id=?")->execute([$memberId]) ? null : null;
                $mStmt = $db->prepare("SELECT full_name FROM members WHERE id=?"); $mStmt->execute([$memberId]);
                $mRow  = $mStmt->fetch();
                $db->prepare(
                    "INSERT INTO notifications (type,title,message,member_id) VALUES ('payment_received',?,?,?)"
                )->execute(["Payment Confirmed – ETB ".number_format($amount,2), "{$mRow['full_name']}: ETB ".number_format($amount,2)." received via ".strtoupper($method).".", $memberId]);
            }

            $db->commit();
            logActivity($_SESSION['user_id'], 'payment_recorded', "Payment $txnId ETB $amount for member $memberId");
            redirect("payments.php?action=view&id=$payId", 'success', "Payment recorded! Transaction: $txnId");
        } catch (Throwable $e) {
            $db->rollBack();
            redirect('payments.php', 'danger', 'Error: ' . $e->getMessage());
        }
    }

    if ($act === 'confirm') {
        $id = (int)($_POST['payment_id'] ?? 0);
        $db->beginTransaction();
        try {
            $db->prepare("UPDATE payments SET payment_status='confirmed' WHERE id=?")->execute([$id]);
            // Create receipt if not exists
            $exists = $db->prepare("SELECT id FROM receipts WHERE payment_id=?")->execute([$id]) ? null : null;
            $eStmt  = $db->prepare("SELECT id FROM receipts WHERE payment_id=?"); $eStmt->execute([$id]);
            if (!$eStmt->fetch()) {
                $pRow = $db->prepare("SELECT * FROM payments WHERE id=?")->execute([$id]) ? null : null;
                $pStmt = $db->prepare("SELECT * FROM payments WHERE id=?"); $pStmt->execute([$id]);
                $pRow  = $pStmt->fetch();
                $rcpNum = generateReceiptNumber();
                $db->prepare("INSERT INTO receipts (receipt_number,payment_id,member_id,issued_by) VALUES (?,?,?,?)")
                   ->execute([$rcpNum,$id,$pRow['member_id'],$_SESSION['user_id']]);
                if ($pRow['subscription_id']) {
                    $db->prepare("UPDATE subscriptions SET status='active',amount_paid=? WHERE id=?")->execute([$pRow['amount'],$pRow['subscription_id']]);
                    $db->prepare("UPDATE members SET status='active' WHERE id=?")->execute([$pRow['member_id']]);
                }
            }
            $db->commit();
            logActivity($_SESSION['user_id'], 'payment_confirmed', "Payment $id confirmed");
            redirect("payments.php?action=view&id=$id", 'success', 'Payment confirmed and receipt generated.');
        } catch (Throwable $e) {
            $db->rollBack();
            redirect('payments.php', 'danger', 'Error: ' . $e->getMessage());
        }
    }
}

// ---------------------------------------------------------------- Single view
if ($action === 'view') {
    $id   = (int)($_GET['id'] ?? 0);
    $stmt = $db->prepare(
        "SELECT p.*, m.full_name, m.member_id AS member_code, m.phone, m.id AS member_db_id,
                sp.plan_name, sp.plan_type,
                u.full_name AS received_by_name,
                r.receipt_number, r.id AS receipt_id,
                s.start_date, s.end_date
         FROM payments p
         JOIN members m ON m.id=p.member_id
         LEFT JOIN subscription_plans sp ON sp.id=p.plan_id
         LEFT JOIN users u ON u.id=p.received_by
         LEFT JOIN receipts r ON r.payment_id=p.id
         LEFT JOIN subscriptions s ON s.id=p.subscription_id
         WHERE p.id=?"
    );
    $stmt->execute([$id]);
    $pay = $stmt->fetch();
    if (!$pay) redirect('payments.php', 'danger', 'Payment not found.');
    ?>

<div class="page-header">
  <div><h1>💳 Payment Detail</h1></div>
  <div style="display:flex;gap:10px;">
    <a href="payments.php" class="btn btn-secondary">← Back</a>
    <?php if ($pay['payment_status']==='pending'): ?>
      <form method="POST" style="display:inline;">
        <?= csrf_field() ?>
        <input type="hidden" name="act" value="confirm">
        <input type="hidden" name="payment_id" value="<?= $pay['id'] ?>">
        <button class="btn btn-success">✅ Confirm Payment</button>
      </form>
    <?php endif; ?>
    <?php if ($pay['receipt_number']): ?>
      <a href="receipts.php?payment_id=<?= $pay['id'] ?>" class="btn btn-warning">🧾 View Receipt</a>
    <?php endif; ?>
  </div>
</div>

<div class="grid-2">
  <div class="card">
    <div class="card-header"><h2>Payment Information</h2></div>
    <ul class="info-list">
      <li><span class="label">Transaction ID</span><span class="value"><?= e($pay['transaction_id']) ?></span></li>
      <li><span class="label">Member</span><span class="value"><?= e($pay['full_name']) ?> (<?= e($pay['member_code']) ?>)</span></li>
      <li><span class="label">Plan</span><span class="value"><?= $pay['plan_name'] ? planBadge($pay['plan_type']).' '.e($pay['plan_name']) : '—' ?></span></li>
      <li><span class="label">Amount</span><span class="value" style="font-size:1.2rem;color:var(--accent);font-weight:700;"><?= formatCurrency($pay['amount']) ?></span></li>
      <li><span class="label">Payment Method</span><span class="value"><?= methodIcon($pay['payment_method']) ?></span></li>
      <li><span class="label">Status</span><span class="value"><?= statusBadge($pay['payment_status']) ?></span></li>
      <li><span class="label">Date</span><span class="value"><?= formatDateTime($pay['payment_date']) ?></span></li>
      <li><span class="label">Reference No.</span><span class="value"><?= e($pay['reference_number'] ?: '—') ?></span></li>
      <li><span class="label">Received By</span><span class="value"><?= e($pay['received_by_name'] ?? '—') ?></span></li>
      <?php if ($pay['notes']): ?><li><span class="label">Notes</span><span class="value"><?= e($pay['notes']) ?></span></li><?php endif; ?>
    </ul>
  </div>
  <div class="card">
    <div class="card-header"><h2>Subscription Info</h2></div>
    <?php if ($pay['start_date']): ?>
    <ul class="info-list">
      <li><span class="label">Start Date</span><span class="value"><?= formatDate($pay['start_date']) ?></span></li>
      <li><span class="label">End Date</span><span class="value"><?= formatDate($pay['end_date']) ?></span></li>
    </ul>
    <?php else: ?><div class="empty-state"><div class="empty-icon">🔖</div><h3>No subscription linked</h3></div><?php endif; ?>
    <?php if ($pay['receipt_number']): ?>
      <div style="margin-top:16px;text-align:center;">
        <div style="font-size:0.8rem;color:var(--text-muted);margin-bottom:8px;">Receipt: <?= e($pay['receipt_number']) ?></div>
        <a href="receipts.php?payment_id=<?= $pay['id'] ?>" class="btn btn-warning btn-lg">🧾 Open & Print Receipt</a>
      </div>
    <?php endif; ?>
  </div>
</div>

    <?php require_once __DIR__ . '/../includes/footer.php'; exit; }

// ---------------------------------------------------------------- ADD form
if ($action === 'add') {
    $memberPreId = (int)($_GET['member_id'] ?? 0);
    $subPreId    = (int)($_GET['sub_id'] ?? 0);
    $members = $db->query("SELECT id,member_id,full_name,phone FROM members WHERE status!='inactive' ORDER BY full_name ASC")->fetchAll();
    $plans   = $db->query("SELECT * FROM subscription_plans WHERE is_active=1 ORDER BY duration_days ASC")->fetchAll();
    ?>

<div class="page-header">
  <div><h1>💳 Record Payment</h1></div>
  <a href="payments.php" class="btn btn-secondary">← Back</a>
</div>

<div class="card" style="max-width:640px;">
  <form method="POST">
    <?= csrf_field() ?>
    <input type="hidden" name="act" value="record">

    <div class="form-group">
      <label class="form-label">Member *</label>
      <select name="member_db_id" class="form-control" required onchange="loadMemberSubs(this)">
        <option value="">— Select Member —</option>
        <?php foreach ($members as $m): ?>
          <option value="<?= $m['id'] ?>" <?= $m['id']==$memberPreId?'selected':'' ?>>
            <?= e($m['full_name']) ?> (<?= e($m['member_id']) ?>)
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-group">
      <label class="form-label">Subscription Plan *</label>
      <select name="plan_id" class="form-control" required onchange="updateAmountFromPlan(this)">
        <option value="">— Select Plan —</option>
        <?php foreach ($plans as $p): ?>
          <option value="<?= $p['id'] ?>" data-price="<?= $p['price'] ?>">
            <?= e($p['plan_name']) ?> – ETB <?= number_format($p['price'],2) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-group">
      <label class="form-label">Link to Subscription (optional)</label>
      <select name="sub_id" class="form-control" id="subSelect">
        <option value="">— None / New —</option>
      </select>
    </div>

    <div class="form-row">
      <div class="form-group">
        <label class="form-label">Amount (ETB) *</label>
        <input type="number" name="amount" class="form-control" step="0.01" min="0" id="amountInput" required placeholder="0.00">
      </div>
      <div class="form-group">
        <label class="form-label">Payment Date *</label>
        <input type="datetime-local" name="payment_date" class="form-control" value="<?= date('Y-m-d\TH:i') ?>" required>
      </div>
    </div>

    <div class="form-row">
      <div class="form-group">
        <label class="form-label">Payment Method *</label>
        <select name="payment_method" class="form-control" required>
          <option value="cash">💵 Cash</option>
          <option value="telebirr">📱 Telebirr</option>
          <option value="cbe_birr">🏦 CBE Birr</option>
          <option value="bank_transfer">🏛️ Bank Transfer</option>
          <option value="other">💳 Other</option>
        </select>
      </div>
      <div class="form-group">
        <label class="form-label">Payment Status *</label>
        <select name="payment_status" class="form-control" required>
          <option value="confirmed">✅ Confirmed – Money Received</option>
          <option value="pending">⏳ Pending – Awaiting Confirmation</option>
        </select>
      </div>
    </div>

    <div class="form-group">
      <label class="form-label">Reference / Transaction No.</label>
      <input type="text" name="reference_number" class="form-control" placeholder="Telebirr/Bank reference number">
      <div class="form-hint">Required for Telebirr/CBE Birr/Bank transfers</div>
    </div>

    <div class="form-group">
      <label class="form-label">Notes</label>
      <textarea name="notes" class="form-control" placeholder="Any additional notes…"></textarea>
    </div>

    <div class="alert alert-warning">
      ⚠️ <strong>Important:</strong> Only mark as "Confirmed" after you have physically received the money or verified the bank/Telebirr transaction.
    </div>

    <div style="display:flex;gap:10px;">
      <a href="payments.php" class="btn btn-secondary">Cancel</a>
      <button type="submit" class="btn btn-primary">💾 Record Payment</button>
    </div>
  </form>
</div>

<script>
function updateAmountFromPlan(sel) {
  var opt = sel.options[sel.selectedIndex];
  if (opt.dataset.price) {
    document.getElementById('amountInput').value = parseFloat(opt.dataset.price).toFixed(2);
  }
}

function loadMemberSubs(sel) {
  var memberId = sel.value;
  if (!memberId) return;
  fetch('<?= APP_ROOT ?>/api/subscriptions.php?member_id=' + memberId)
    .then(r => r.json())
    .then(data => {
      var subSel = document.getElementById('subSelect');
      subSel.innerHTML = '<option value="">— None / New —</option>';
      data.forEach(s => {
        var opt = document.createElement('option');
        opt.value = s.id;
        opt.textContent = s.plan_name + ' – Expires: ' + s.end_date + ' (' + s.status + ')';
        subSel.appendChild(opt);
      });
    });
}

document.addEventListener('DOMContentLoaded', function() {
  var preSub = <?= $subPreId ?>;
  if (preSub) { document.getElementById('subSelect').value = preSub; }
  if (<?= $memberPreId ?>) { loadMemberSubs({value: <?= $memberPreId ?>}); }
});
</script>

    <?php require_once __DIR__ . '/../includes/footer.php'; exit; }

// ---------------------------------------------------------------- LIST
$methodFilter = $_GET['method'] ?? '';
$statusFilter = $_GET['status'] ?? '';
$dateFrom     = $_GET['date_from'] ?? '';
$dateTo       = $_GET['date_to']   ?? '';
$search       = trim($_GET['search'] ?? '');
$page         = max(1,(int)($_GET['page']??1));
$perPage      = 20;

$where = ['1=1']; $params = [];
if ($search) { $where[]="(m.full_name LIKE ? OR m.member_id LIKE ? OR p.transaction_id LIKE ?)"; $like="%$search%"; $params=array_merge($params,[$like,$like,$like]); }
if ($statusFilter) { $where[]="p.payment_status=?"; $params[]=$statusFilter; }
if ($methodFilter) { $where[]="p.payment_method=?"; $params[]=$methodFilter; }
if ($dateFrom)     { $where[]="DATE(p.payment_date)>=?"; $params[]=$dateFrom; }
if ($dateTo)       { $where[]="DATE(p.payment_date)<=?"; $params[]=$dateTo; }
$ws = implode(' AND ',$where);

$cStmt = $db->prepare("SELECT COUNT(*), COALESCE(SUM(CASE WHEN p.payment_status='confirmed' THEN p.amount ELSE 0 END),0) FROM payments p JOIN members m ON m.id=p.member_id WHERE $ws");
$cStmt->execute($params);
[$total, $totalAmount] = $cStmt->fetch(PDO::FETCH_NUM);
$pg = paginate((int)$total, $perPage, $page);

$stmt = $db->prepare(
    "SELECT p.*, m.full_name, m.member_id AS member_code, sp.plan_name, r.receipt_number
     FROM payments p
     JOIN members m ON m.id=p.member_id
     LEFT JOIN subscription_plans sp ON sp.id=p.plan_id
     LEFT JOIN receipts r ON r.payment_id=p.id
     WHERE $ws ORDER BY p.payment_date DESC LIMIT {$pg['perPage']} OFFSET {$pg['offset']}"
);
$stmt->execute($params);
$payments = $stmt->fetchAll();
?>

<div class="page-header">
  <div>
    <h1>💳 Payments</h1>
    <p><?= number_format((int)$total) ?> records &bull; Total confirmed: <?= formatCurrency((float)$totalAmount) ?></p>
  </div>
  <a href="payments.php?action=add" class="btn btn-primary">➕ Record Payment</a>
</div>

<div class="filter-bar">
  <form method="GET" class="filter-bar" style="flex:1;gap:10px;margin:0;flex-wrap:wrap;">
    <div class="search-box">
      <span class="search-icon">🔍</span>
      <input type="text" name="search" class="form-control" placeholder="Name, ID or TXN…" value="<?= e($search) ?>">
    </div>
    <select name="status" class="form-control filter-select" onchange="this.form.submit()">
      <option value="">All Statuses</option>
      <option value="confirmed" <?= $statusFilter==='confirmed'?'selected':''?>>Confirmed</option>
      <option value="pending"   <?= $statusFilter==='pending'?'selected':''?>>Pending</option>
      <option value="cancelled" <?= $statusFilter==='cancelled'?'selected':''?>>Cancelled</option>
    </select>
    <select name="method" class="form-control filter-select" onchange="this.form.submit()">
      <option value="">All Methods</option>
      <option value="cash"          <?= $methodFilter==='cash'?'selected':''?>>Cash</option>
      <option value="telebirr"      <?= $methodFilter==='telebirr'?'selected':''?>>Telebirr</option>
      <option value="cbe_birr"      <?= $methodFilter==='cbe_birr'?'selected':''?>>CBE Birr</option>
      <option value="bank_transfer" <?= $methodFilter==='bank_transfer'?'selected':''?>>Bank Transfer</option>
    </select>
    <input type="date" name="date_from" class="form-control" style="max-width:150px;" value="<?= e($dateFrom) ?>" placeholder="From">
    <input type="date" name="date_to"   class="form-control" style="max-width:150px;" value="<?= e($dateTo) ?>"   placeholder="To">
    <button type="submit" class="btn btn-primary">Filter</button>
    <a href="payments.php" class="btn btn-secondary">✕</a>
  </form>
  <a href="reports.php?type=payments&<?= http_build_query(array_filter(['status'=>$statusFilter,'method'=>$methodFilter,'date_from'=>$dateFrom,'date_to'=>$dateTo])) ?>" class="btn btn-secondary">📄 CSV</a>
</div>

<div class="card">
  <?php if (empty($payments)): ?>
    <div class="empty-state"><div class="empty-icon">💳</div><h3>No payments found</h3></div>
  <?php else: ?>
  <div class="table-container">
    <table class="data-table">
      <thead>
        <tr><th>Transaction</th><th>Member</th><th>Plan</th><th>Amount</th><th>Method</th><th>Date</th><th>Status</th><th>Actions</th></tr>
      </thead>
      <tbody>
      <?php foreach ($payments as $p): ?>
        <tr>
          <td style="font-size:0.75rem;color:var(--text-muted);"><?= e($p['transaction_id']) ?></td>
          <td>
            <div style="font-weight:600;"><?= e($p['full_name']) ?></div>
            <div style="font-size:0.72rem;color:var(--text-muted);"><?= e($p['member_code']) ?></div>
          </td>
          <td><?= e($p['plan_name'] ?? '—') ?></td>
          <td style="font-weight:700;color:var(--accent);"><?= formatCurrency($p['amount']) ?></td>
          <td style="font-size:0.8rem;"><?= methodIcon($p['payment_method']) ?></td>
          <td style="font-size:0.78rem;"><?= formatDateTime($p['payment_date']) ?></td>
          <td><?= statusBadge($p['payment_status']) ?></td>
          <td>
            <div style="display:flex;gap:5px;">
              <a href="payments.php?action=view&id=<?= $p['id'] ?>" class="btn btn-secondary btn-sm">👁</a>
              <?php if ($p['receipt_number']): ?>
                <a href="receipts.php?payment_id=<?= $p['id'] ?>" class="btn btn-warning btn-sm">🧾</a>
              <?php endif; ?>
              <?php if ($p['payment_status']==='pending'): ?>
                <form method="POST" style="display:inline;">
                  <?= csrf_field() ?>
                  <input type="hidden" name="act" value="confirm">
                  <input type="hidden" name="payment_id" value="<?= $p['id'] ?>">
                  <button class="btn btn-success btn-sm" title="Confirm">✅</button>
                </form>
              <?php endif; ?>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php $pUrl = 'payments.php?'.http_build_query(array_filter(['search'=>$search,'status'=>$statusFilter,'method'=>$methodFilter,'date_from'=>$dateFrom,'date_to'=>$dateTo])); ?>
  <?= paginationLinks($pg, $pUrl) ?>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
