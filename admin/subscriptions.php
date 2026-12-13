<?php
define('PAGE_TITLE', 'Subscriptions');
define('ACTIVE_PAGE', 'subscriptions');
require_once __DIR__ . '/../includes/header.php';

$db     = getDB();
$action = $_GET['action'] ?? '';

// ---------------------------------------------------------------- POST handlers
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = $_POST['act'] ?? '';

    if ($act === 'add' || $act === 'renew') {
        $memberId  = (int)($_POST['member_db_id'] ?? 0);
        $planId    = (int)($_POST['plan_id'] ?? 0);
        $startDate = $_POST['start_date'] ?? date('Y-m-d');
        $notes     = trim($_POST['notes'] ?? '');
        $renewFrom = $act === 'renew' ? (int)($_POST['renew_from'] ?? 0) : null;

        if (!$memberId || !$planId) redirect('subscriptions.php', 'danger', 'Member and plan are required.');

        // Get plan
        $plan = $db->prepare("SELECT * FROM subscription_plans WHERE id=? AND is_active=1");
        $plan->execute([$planId]);
        $plan = $plan->fetch();
        if (!$plan) redirect('subscriptions.php', 'danger', 'Invalid subscription plan.');

        $endDate = calcEndDate($startDate, $plan['plan_type']);

        $db->beginTransaction();
        try {
            // If renewing, expire old
            if ($renewFrom) {
                $db->prepare("UPDATE subscriptions SET status='expired' WHERE id=?")->execute([$renewFrom]);
            }

            $stmt = $db->prepare(
                "INSERT INTO subscriptions (member_id,plan_id,start_date,end_date,amount_paid,status,renewed_from,notes,created_by)
                 VALUES (?,?,?,?,?,'active',?,?,?)"
            );
            $stmt->execute([$memberId, $planId, $startDate, $endDate, $plan['price'], $renewFrom, $notes ?: null, $_SESSION['user_id']]);
            $subId = (int)$db->lastInsertId();

            // Set member active
            $db->prepare("UPDATE members SET status='active' WHERE id=?")->execute([$memberId]);

            $db->commit();

            logActivity($_SESSION['user_id'], 'subscription_added', "Sub $subId for member $memberId plan {$plan['plan_name']}");
            redirect("subscriptions.php?action=view&id=$subId", 'success', "Subscription assigned! Expires: $endDate");
        } catch (Throwable $e) {
            $db->rollBack();
            redirect('subscriptions.php', 'danger', 'Failed to create subscription: ' . $e->getMessage());
        }
    }

    if ($act === 'cancel') {
        $id = (int)($_POST['sub_id'] ?? 0);
        $db->prepare("UPDATE subscriptions SET status='cancelled' WHERE id=?")->execute([$id]);
        // Recheck member status
        $sub = $db->prepare("SELECT member_id FROM subscriptions WHERE id=?")->execute([$id]) ? null : null;
        logActivity($_SESSION['user_id'], 'subscription_cancelled', "Subscription $id cancelled");
        redirect('subscriptions.php', 'success', 'Subscription cancelled.');
    }
}

// ---------------------------------------------------------------- Single view
if ($action === 'view') {
    $id  = (int)($_GET['id'] ?? 0);
    $stmt = $db->prepare(
        "SELECT s.*, sp.plan_name, sp.plan_type, sp.duration_days, sp.price AS plan_price,
                m.full_name, m.member_id AS member_code, m.phone, m.id AS member_db_id
         FROM subscriptions s
         JOIN subscription_plans sp ON sp.id = s.plan_id
         JOIN members m ON m.id = s.member_id
         WHERE s.id = ?"
    );
    $stmt->execute([$id]);
    $sub = $stmt->fetch();
    if (!$sub) redirect('subscriptions.php', 'danger', 'Subscription not found.');

    $payment = $db->prepare(
        "SELECT p.*, r.receipt_number FROM payments p
         LEFT JOIN receipts r ON r.payment_id = p.id
         WHERE p.subscription_id = ? LIMIT 1"
    );
    $payment->execute([$id]);
    $payment = $payment->fetch();
    ?>

<div class="page-header">
  <div><h1>🔖 Subscription Detail</h1></div>
  <div style="display:flex;gap:10px;">
    <a href="subscriptions.php" class="btn btn-secondary">← Back</a>
    <?php if ($sub['status'] === 'active'): ?>
      <a href="subscriptions.php?action=renew&sub_id=<?= $sub['id'] ?>" class="btn btn-primary">🔄 Renew</a>
    <?php endif; ?>
    <a href="members.php?action=view&id=<?= $sub['member_db_id'] ?>" class="btn btn-info">👤 Member Profile</a>
  </div>
</div>

<div class="grid-2">
  <div class="card">
    <div class="card-header"><h2>Subscription Info</h2></div>
    <ul class="info-list">
      <li><span class="label">Member</span><span class="value"><?= e($sub['full_name']) ?> (<?= e($sub['member_code']) ?>)</span></li>
      <li><span class="label">Plan</span><span class="value"><?= planBadge($sub['plan_type']) ?> <?= e($sub['plan_name']) ?></span></li>
      <li><span class="label">Status</span><span class="value"><?= statusBadge($sub['status']) ?></span></li>
      <li><span class="label">Start Date</span><span class="value"><?= formatDate($sub['start_date']) ?></span></li>
      <li><span class="label">End Date</span><span class="value"><?= formatDate($sub['end_date']) ?></span></li>
      <li><span class="label">Days Remaining</span>
        <span class="value">
          <?php $dr = daysRemaining($sub['end_date']); ?>
          <?php if ($sub['status'] === 'active'): ?>
            <span class="badge <?= $dr<=0?'badge-danger':($dr<=7?'badge-warning':'badge-success') ?>">
              <?= max(0,$dr) ?> days
            </span>
          <?php else: ?>—<?php endif; ?>
        </span>
      </li>
      <li><span class="label">Amount Paid</span><span class="value" style="color:var(--accent);"><?= formatCurrency($sub['amount_paid']) ?></span></li>
      <?php if ($sub['notes']): ?>
      <li><span class="label">Notes</span><span class="value"><?= e($sub['notes']) ?></span></li>
      <?php endif; ?>
    </ul>
  </div>
  <div class="card">
    <div class="card-header"><h2>Payment Info</h2></div>
    <?php if ($payment): ?>
    <ul class="info-list">
      <li><span class="label">Transaction ID</span><span class="value"><?= e($payment['transaction_id']) ?></span></li>
      <li><span class="label">Amount</span><span class="value"><?= formatCurrency($payment['amount']) ?></span></li>
      <li><span class="label">Method</span><span class="value"><?= methodIcon($payment['payment_method']) ?></span></li>
      <li><span class="label">Status</span><span class="value"><?= statusBadge($payment['payment_status']) ?></span></li>
      <li><span class="label">Date</span><span class="value"><?= formatDateTime($payment['payment_date']) ?></span></li>
      <?php if ($payment['receipt_number']): ?>
      <li><span class="label">Receipt</span>
          <span class="value"><a href="receipts.php?payment_id=<?= $payment['id'] ?>" class="btn btn-secondary btn-sm">🧾 <?= e($payment['receipt_number']) ?></a></span>
      </li>
      <?php endif; ?>
    </ul>
    <?php else: ?>
    <div class="empty-state">
      <div class="empty-icon">💳</div><h3>No payment recorded</h3>
      <a href="payments.php?action=add&member_id=<?= $sub['member_db_id'] ?>&sub_id=<?= $sub['id'] ?>" class="btn btn-primary">Record Payment</a>
    </div>
    <?php endif; ?>
  </div>
</div>

    <?php
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}

// ---------------------------------------------------------------- Renew form
if ($action === 'renew') {
    $subId = (int)($_GET['sub_id'] ?? 0);
    $sub   = $db->prepare(
        "SELECT s.*, sp.plan_name, sp.plan_type, m.full_name, m.member_id AS member_code, m.id AS member_db_id
         FROM subscriptions s
         JOIN subscription_plans sp ON sp.id=s.plan_id
         JOIN members m ON m.id=s.member_id
         WHERE s.id=?"
    );
    $sub->execute([$subId]);
    $sub = $sub->fetch();
    if (!$sub) redirect('subscriptions.php', 'danger', 'Subscription not found.');

    $plans = $db->query("SELECT * FROM subscription_plans WHERE is_active=1 ORDER BY duration_days ASC")->fetchAll();
    ?>

<div class="page-header">
  <div><h1>🔄 Renew Subscription</h1><p>For <?= e($sub['full_name']) ?> (<?= e($sub['member_code']) ?>)</p></div>
  <a href="subscriptions.php" class="btn btn-secondary">← Back</a>
</div>

<div class="card" style="max-width:600px;">
  <form method="POST">
    <?= csrf_field() ?>
    <input type="hidden" name="act" value="renew">
    <input type="hidden" name="member_db_id" value="<?= $sub['member_db_id'] ?>">
    <input type="hidden" name="renew_from" value="<?= $sub['id'] ?>">
    <div class="form-group">
      <label class="form-label">Subscription Plan</label>
      <select name="plan_id" class="form-control" required onchange="updatePlanInfo(this)">
        <?php foreach ($plans as $p): ?>
          <option value="<?= $p['id'] ?>" data-price="<?= $p['price'] ?>" <?= $p['plan_type']===$sub['plan_type']?'selected':'' ?>>
            <?= e($p['plan_name']) ?> – ETB <?= number_format($p['price'],2) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group">
      <label class="form-label">Start Date</label>
      <input type="date" name="start_date" class="form-control" value="<?= date('Y-m-d') ?>" required onchange="updateEndDate()">
    </div>
    <div class="form-group">
      <label class="form-label">Amount (ETB)</label>
      <div id="renewPrice" style="font-size:1.3rem;font-weight:700;color:var(--accent);padding:10px 0;">ETB 0.00</div>
    </div>
    <div class="form-group">
      <label class="form-label">Notes</label>
      <textarea name="notes" class="form-control" placeholder="Renewal notes…"></textarea>
    </div>
    <div style="display:flex;gap:10px;">
      <a href="subscriptions.php" class="btn btn-secondary">Cancel</a>
      <button type="submit" class="btn btn-primary">🔄 Confirm Renewal</button>
    </div>
  </form>
</div>
<script>
function updatePlanInfo(sel) {
  var opt = sel.options[sel.selectedIndex];
  document.getElementById('renewPrice').textContent = 'ETB ' + parseFloat(opt.dataset.price).toFixed(2);
}
document.addEventListener('DOMContentLoaded', () => {
  var sel = document.querySelector('[name=plan_id]');
  if (sel) updatePlanInfo(sel);
});
</script>

    <?php require_once __DIR__ . '/../includes/footer.php'; exit; }

// ---------------------------------------------------------------- Add form
if ($action === 'add') {
    $memberPreId = (int)($_GET['member_id'] ?? 0);
    $members = $db->query("SELECT id, member_id, full_name, phone FROM members ORDER BY full_name ASC")->fetchAll();
    $plans   = $db->query("SELECT * FROM subscription_plans WHERE is_active=1 ORDER BY duration_days ASC")->fetchAll();
    ?>

<div class="page-header">
  <div><h1>➕ Assign Subscription</h1></div>
  <a href="subscriptions.php" class="btn btn-secondary">← Back</a>
</div>

<div class="card" style="max-width:600px;">
  <form method="POST">
    <?= csrf_field() ?>
    <input type="hidden" name="act" value="add">
    <div class="form-group">
      <label class="form-label">Member *</label>
      <select name="member_db_id" class="form-control" required>
        <option value="">— Select Member —</option>
        <?php foreach ($members as $m): ?>
          <option value="<?= $m['id'] ?>" <?= $m['id']==$memberPreId?'selected':''?>>
            <?= e($m['full_name']) ?> (<?= e($m['member_id']) ?>) – <?= e($m['phone']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group">
      <label class="form-label">Subscription Plan *</label>
      <select name="plan_id" class="form-control" required onchange="updatePriceDisplay(this)">
        <option value="">— Select Plan —</option>
        <?php foreach ($plans as $p): ?>
          <option value="<?= $p['id'] ?>" data-price="<?= $p['price'] ?>" data-days="<?= $p['duration_days'] ?>" data-type="<?= $p['plan_type'] ?>">
            <?= e($p['plan_name']) ?> – ETB <?= number_format($p['price'],2) ?> (<?= $p['duration_days'] ?> days)
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group">
      <label class="form-label">Start Date *</label>
      <input type="date" name="start_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
    </div>
    <div class="form-group">
      <label class="form-label">Price (ETB)</label>
      <div id="priceDisplay" style="font-size:1.3rem;font-weight:700;color:var(--accent);padding:10px 0;">
        Select a plan above
      </div>
    </div>
    <div class="form-group">
      <label class="form-label">Notes</label>
      <textarea name="notes" class="form-control" placeholder="Optional notes…"></textarea>
    </div>
    <div style="display:flex;gap:10px;">
      <a href="subscriptions.php" class="btn btn-secondary">Cancel</a>
      <button type="submit" class="btn btn-primary">✅ Assign Subscription</button>
    </div>
  </form>
</div>
<script>
function updatePriceDisplay(sel) {
  var opt = sel.options[sel.selectedIndex];
  if (!opt.value) { document.getElementById('priceDisplay').textContent = 'Select a plan above'; return; }
  document.getElementById('priceDisplay').textContent = 'ETB ' + parseFloat(opt.dataset.price).toFixed(2);
}
</script>

    <?php require_once __DIR__ . '/../includes/footer.php'; exit; }

// ---------------------------------------------------------------- LIST
$statusFilter = $_GET['status'] ?? '';
$planFilter   = $_GET['plan']   ?? '';
$search       = trim($_GET['search'] ?? '');
$page         = max(1,(int)($_GET['page']??1));
$perPage      = 20;

$where = ['1=1']; $params = [];
if ($search) { $where[] = "(m.full_name LIKE ? OR m.member_id LIKE ?)"; $like="%$search%"; $params=array_merge($params,[$like,$like]); }
if ($statusFilter) { $where[] = "s.status=?"; $params[]=$statusFilter; }
if ($planFilter)   { $where[] = "sp.plan_type=?"; $params[]=$planFilter; }
$ws = implode(' AND ', $where);

$total = (int)$db->prepare("SELECT COUNT(*) FROM subscriptions s JOIN members m ON m.id=s.member_id JOIN subscription_plans sp ON sp.id=s.plan_id WHERE $ws")->execute($params) ?
         $db->prepare("SELECT COUNT(*) FROM subscriptions s JOIN members m ON m.id=s.member_id JOIN subscription_plans sp ON sp.id=s.plan_id WHERE $ws") : null;
$cStmt = $db->prepare("SELECT COUNT(*) FROM subscriptions s JOIN members m ON m.id=s.member_id JOIN subscription_plans sp ON sp.id=s.plan_id WHERE $ws");
$cStmt->execute($params);
$total = (int)$cStmt->fetchColumn();
$pg    = paginate($total, $perPage, $page);

$stmt = $db->prepare(
    "SELECT s.*, sp.plan_name, sp.plan_type, m.full_name, m.member_id AS member_code, m.id AS member_db_id,
            DATEDIFF(s.end_date, CURDATE()) AS days_left
     FROM subscriptions s
     JOIN members m ON m.id=s.member_id
     JOIN subscription_plans sp ON sp.id=s.plan_id
     WHERE $ws
     ORDER BY s.created_at DESC
     LIMIT {$pg['perPage']} OFFSET {$pg['offset']}"
);
$stmt->execute($params);
$subs = $stmt->fetchAll();
?>

<div class="page-header">
  <div><h1>🔖 Subscriptions</h1><p><?= number_format($total) ?> total</p></div>
  <a href="subscriptions.php?action=add" class="btn btn-primary">➕ Assign Subscription</a>
</div>

<div class="filter-bar">
  <form method="GET" class="filter-bar" style="flex:1;gap:12px;margin:0;">
    <div class="search-box">
      <span class="search-icon">🔍</span>
      <input type="text" name="search" class="form-control" placeholder="Member name or ID…" value="<?= e($search) ?>">
    </div>
    <select name="status" class="form-control filter-select" onchange="this.form.submit()">
      <option value="">All Statuses</option>
      <option value="active"    <?= $statusFilter==='active'?'selected':''?>>Active</option>
      <option value="expired"   <?= $statusFilter==='expired'?'selected':''?>>Expired</option>
      <option value="cancelled" <?= $statusFilter==='cancelled'?'selected':''?>>Cancelled</option>
      <option value="pending"   <?= $statusFilter==='pending'?'selected':''?>>Pending</option>
    </select>
    <select name="plan" class="form-control filter-select" onchange="this.form.submit()">
      <option value="">All Plans</option>
      <option value="daily"   <?= $planFilter==='daily'?'selected':''?>>Daily</option>
      <option value="monthly" <?= $planFilter==='monthly'?'selected':''?>>Monthly</option>
      <option value="annual"  <?= $planFilter==='annual'?'selected':''?>>Annual</option>
    </select>
    <button type="submit" class="btn btn-primary">Search</button>
    <?php if ($search||$statusFilter||$planFilter): ?>
      <a href="subscriptions.php" class="btn btn-secondary">✕ Clear</a>
    <?php endif; ?>
  </form>
</div>

<div class="card">
  <?php if (empty($subs)): ?>
    <div class="empty-state"><div class="empty-icon">🔖</div><h3>No subscriptions found</h3></div>
  <?php else: ?>
  <div class="table-container">
    <table class="data-table">
      <thead>
        <tr><th>Member</th><th>Plan</th><th>Start</th><th>End</th><th>Days Left</th><th>Amount</th><th>Status</th><th>Actions</th></tr>
      </thead>
      <tbody>
      <?php foreach ($subs as $s): ?>
        <tr>
          <td>
            <div style="font-weight:600;"><?= e($s['full_name']) ?></div>
            <div style="font-size:0.72rem;color:var(--text-muted);"><?= e($s['member_code']) ?></div>
          </td>
          <td><?= planBadge($s['plan_type']) ?></td>
          <td style="font-size:0.8rem;"><?= formatDate($s['start_date']) ?></td>
          <td style="font-size:0.8rem;"><?= formatDate($s['end_date']) ?></td>
          <td>
            <?php $dl=(int)$s['days_left']; ?>
            <?php if ($s['status']==='active'): ?>
              <span class="badge <?= $dl<=0?'badge-danger':($dl<=7?'badge-warning':'badge-success') ?>">
                <?= $dl<=0?'Today':$dl.'d' ?>
              </span>
            <?php else: ?>—<?php endif; ?>
          </td>
          <td style="color:var(--accent);font-weight:600;"><?= formatCurrency($s['amount_paid']) ?></td>
          <td><?= statusBadge($s['status']) ?></td>
          <td>
            <div style="display:flex;gap:5px;">
              <a href="subscriptions.php?action=view&id=<?= $s['id'] ?>" class="btn btn-secondary btn-sm">👁</a>
              <?php if ($s['status']==='active'): ?>
                <a href="subscriptions.php?action=renew&sub_id=<?= $s['id'] ?>" class="btn btn-primary btn-sm">🔄</a>
              <?php endif; ?>
              <?php if ($s['status']==='expired'): ?>
                <a href="subscriptions.php?action=renew&sub_id=<?= $s['id'] ?>" class="btn btn-warning btn-sm">➕</a>
              <?php endif; ?>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php $pUrl = 'subscriptions.php?'.http_build_query(array_filter(['search'=>$search,'status'=>$statusFilter,'plan'=>$planFilter])); ?>
  <?= paginationLinks($pg, $pUrl) ?>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
