<?php
define('PAGE_TITLE', 'Members');
define('ACTIVE_PAGE', 'members');

require_once __DIR__ . '/../includes/header.php';

$db  = getDB();
$action = $_GET['action'] ?? '';

// ---------------------------------------------------------------- HANDLE FORMS
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = $_POST['act'] ?? '';

    if ($act === 'add' || $act === 'edit') {
        $full_name = trim($_POST['full_name'] ?? '');
        $phone     = trim($_POST['phone']     ?? '');
        $email     = trim($_POST['email']     ?? '');
        $gender    = $_POST['gender']         ?? null;
        $address   = trim($_POST['address']   ?? '');
        $dob       = $_POST['date_of_birth']  ?? null;
        $emg_name  = trim($_POST['emergency_contact'] ?? '');
        $emg_phone = trim($_POST['emergency_phone']   ?? '');
        $notes     = trim($_POST['notes']             ?? '');

        if (empty($full_name) || empty($phone)) {
            redirect('members.php', 'danger', 'Full name and phone number are required.');
        }

        // Profile picture upload
        $picName = null;
        $photoWarning = '';
        if (!empty($_FILES['profile_picture']['name'])) {
            $uploadDir = dirname(__DIR__) . '/uploads/profiles/';
            $picName   = handleImageUpload($_FILES['profile_picture'], $uploadDir, 'profile');
            if (!$picName) {
                $photoWarning = ' (Photo skipped: invalid or oversized image file.)';
            }
        }

        if ($act === 'add') {
            $memberId = generateMemberId();
            $stmt = $db->prepare(
                "INSERT INTO members (member_id,full_name,gender,phone,email,address,
                  date_of_birth,emergency_contact,emergency_phone,notes,profile_picture,
                  status,registered_by)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,'inactive',?)"
            );
            $stmt->execute([
                $memberId, $full_name, $gender ?: null, $phone,
                $email ?: null, $address, $dob ?: null,
                $emg_name ?: null, $emg_phone ?: null, $notes ?: null,
                $picName, $_SESSION['user_id']
            ]);
            $newId = (int)$db->lastInsertId();

            // Generate QR code token
            $qrToken = 'GYM_QR_' . $memberId . '_' . bin2hex(random_bytes(8));
            $db->prepare("UPDATE members SET qr_code = ? WHERE id = ?")->execute([$qrToken, $newId]);

            // Notification
            $db->prepare("INSERT INTO notifications (type,title,message,member_id) VALUES ('member_registered',?,?,?)")
               ->execute(["New Member Registered", "$full_name has been registered as $memberId.", $newId]);

            logActivity($_SESSION['user_id'], 'member_added', "Added member $memberId – $full_name");
            redirect('members.php?action=view&id=' . $newId, 'success', "Member $memberId registered successfully!" . $photoWarning);

        } else { // edit
            $id = (int)($_POST['member_db_id'] ?? 0);
            if (!$id) redirect('members.php', 'danger', 'Invalid member.');

            $existing = $db->prepare("SELECT * FROM members WHERE id=?")->execute([$id]) ? null : null;
            $existing = $db->prepare("SELECT * FROM members WHERE id=?")->execute([$id]) && null;
            // re-fetch cleanly
            $eStmt = $db->prepare("SELECT profile_picture FROM members WHERE id=?");
            $eStmt->execute([$id]);
            $eRow = $eStmt->fetch();

            $finalPic = $picName ?? ($eRow['profile_picture'] ?? null);

            $stmt = $db->prepare(
                "UPDATE members SET full_name=?,gender=?,phone=?,email=?,address=?,
                  date_of_birth=?,emergency_contact=?,emergency_phone=?,notes=?,
                  profile_picture=? WHERE id=?"
            );
            $stmt->execute([
                $full_name, $gender ?: null, $phone, $email ?: null, $address,
                $dob ?: null, $emg_name ?: null, $emg_phone ?: null, $notes ?: null,
                $finalPic, $id
            ]);

            logActivity($_SESSION['user_id'], 'member_edited', "Edited member ID $id");
            redirect('members.php?action=view&id=' . $id, 'success', 'Member updated successfully!');
        }
    }

    if ($act === 'toggle_status') {
        $id     = (int)($_POST['member_id'] ?? 0);
        $status = $_POST['new_status'] ?? 'inactive';
        $allowed = ['active','expired','suspended','inactive'];
        if (!in_array($status, $allowed)) redirect('members.php', 'danger', 'Invalid status.');
        $db->prepare("UPDATE members SET status=? WHERE id=?")->execute([$status, $id]);
        logActivity($_SESSION['user_id'], 'member_status_change', "Member $id status → $status");
        redirect('members.php', 'success', 'Member status updated.');
    }

    if ($act === 'delete') {
        if (!isSuperAdmin()) redirect('members.php', 'danger', 'Permission denied.');
        $id = (int)($_POST['member_id'] ?? 0);
        $db->prepare("DELETE FROM members WHERE id=?")->execute([$id]);
        logActivity($_SESSION['user_id'], 'member_deleted', "Deleted member ID $id");
        redirect('members.php', 'success', 'Member deleted.');
    }
}

// ---------------------------------------------------------------- VIEW single member
if ($action === 'view') {
    $id = (int)($_GET['id'] ?? 0);
    $member = null;
    if ($id) {
        $stmt = $db->prepare(
            "SELECT m.*, u.full_name AS registered_by_name
             FROM members m
             LEFT JOIN users u ON u.id = m.registered_by
             WHERE m.id = ?"
        );
        $stmt->execute([$id]);
        $member = $stmt->fetch();
    }
    if (!$member) redirect('members.php', 'danger', 'Member not found.');

    // Subscriptions
    $subs = $db->prepare(
        "SELECT s.*, sp.plan_name, sp.plan_type
         FROM subscriptions s JOIN subscription_plans sp ON sp.id = s.plan_id
         WHERE s.member_id = ? ORDER BY s.created_at DESC"
    );
    $subs->execute([$id]);
    $subscriptions = $subs->fetchAll();

    // Payments
    $pays = $db->prepare(
        "SELECT p.*, sp.plan_name FROM payments p
         LEFT JOIN subscription_plans sp ON sp.id = p.plan_id
         WHERE p.member_id = ? ORDER BY p.payment_date DESC"
    );
    $pays->execute([$id]);
    $payments = $pays->fetchAll();

    // Attendance
    $att = $db->prepare(
        "SELECT * FROM attendance WHERE member_id=? ORDER BY check_in DESC LIMIT 30"
    );
    $att->execute([$id]);
    $attendance = $att->fetchAll();

    $activeSub = getActiveSub($id);
    ?>

<div class="page-header">
  <div>
    <h1>👤 Member Profile</h1>
    <p>Detailed information for <?= e($member['full_name']) ?></p>
  </div>
  <div style="display:flex;gap:10px;">
    <a href="members.php" class="btn btn-secondary">← Back</a>
    <button onclick="openModal('editModal')" class="btn btn-primary">✏️ Edit</button>
    <?php if ($activeSub): ?>
      <a href="subscriptions.php?action=renew&sub_id=<?= $activeSub['id'] ?>" class="btn btn-success">🔄 Renew</a>
    <?php else: ?>
      <a href="subscriptions.php?action=add&member_id=<?= $member['id'] ?>" class="btn btn-warning">➕ Add Subscription</a>
    <?php endif; ?>
  </div>
</div>

<div class="grid-2">
  <!-- Profile card -->
  <div class="card">
    <div class="card-header"><h2>Personal Information</h2></div>
    <div style="text-align:center;padding:20px 0 10px;">
      <div class="profile-avatar" style="margin:0 auto 14px;">
        <?php if ($member['profile_picture']): ?>
          <img src="<?= APP_ROOT ?>/uploads/profiles/<?= e($member['profile_picture']) ?>" alt="Profile">
        <?php else: ?>
          <?= strtoupper(substr($member['full_name'],0,1)) ?>
        <?php endif; ?>
      </div>
      <h2 style="font-size:1.2rem;"><?= e($member['full_name']) ?></h2>
      <div style="color:var(--accent);font-size:0.85rem;margin:4px 0;"><?= e($member['member_id']) ?></div>
      <?= statusBadge($member['status']) ?>
    </div>
    <ul class="info-list mt-2">
      <li><span class="label">Phone</span><span class="value"><?= e($member['phone']) ?></span></li>
      <li><span class="label">Email</span><span class="value"><?= e($member['email'] ?: '—') ?></span></li>
      <li><span class="label">Gender</span><span class="value"><?= e($member['gender'] ?: '—') ?></span></li>
      <li><span class="label">Address</span><span class="value"><?= e($member['address'] ?: '—') ?></span></li>
      <li><span class="label">Date of Birth</span><span class="value"><?= $member['date_of_birth'] ? formatDate($member['date_of_birth']) : '—' ?></span></li>
      <li><span class="label">Emergency Contact</span><span class="value"><?= e($member['emergency_contact'] ?: '—') ?></span></li>
      <li><span class="label">Emergency Phone</span><span class="value"><?= e($member['emergency_phone'] ?: '—') ?></span></li>
      <li><span class="label">Registered</span><span class="value"><?= formatDate($member['registered_at']) ?></span></li>
      <li><span class="label">By</span><span class="value"><?= e($member['registered_by_name'] ?? '—') ?></span></li>
    </ul>

    <!-- QR Code -->
    <?php if ($member['qr_code']): ?>
    <div class="text-center mt-2">
      <div class="qr-display" id="memberQrDiv"></div>
      <div style="font-size:0.75rem;color:var(--text-muted);margin-top:8px;">Member QR Code</div>
      <a href="<?= APP_ROOT ?>/member/qr-code.php?member_id=<?= $member['id'] ?>" target="_blank" class="btn btn-secondary btn-sm mt-1">🖨️ Print QR</a>
    </div>
    <?php endif; ?>

    <!-- Status actions -->
    <div class="mt-2" style="display:flex;gap:8px;flex-wrap:wrap;">
      <?php if ($member['status'] !== 'suspended'): ?>
      <form method="POST" style="display:inline;">
        <?= csrf_field() ?>
        <input type="hidden" name="act" value="toggle_status">
        <input type="hidden" name="member_id" value="<?= $member['id'] ?>">
        <input type="hidden" name="new_status" value="suspended">
        <button class="btn btn-warning btn-sm">⏸ Suspend</button>
      </form>
      <?php endif; ?>
      <?php if ($member['status'] === 'suspended'): ?>
      <form method="POST" style="display:inline;">
        <?= csrf_field() ?>
        <input type="hidden" name="act" value="toggle_status">
        <input type="hidden" name="member_id" value="<?= $member['id'] ?>">
        <input type="hidden" name="new_status" value="active">
        <button class="btn btn-success btn-sm">▶ Reactivate</button>
      </form>
      <?php endif; ?>
      <?php if (isSuperAdmin()): ?>
      <button onclick="confirmDelete(<?= $member['id'] ?>)" class="btn btn-danger btn-sm">🗑 Delete</button>
      <?php endif; ?>
    </div>
  </div>

  <!-- Subscription card -->
  <div>
    <?php if ($activeSub): ?>
    <div class="card mb-2" style="border-color:var(--success);">
      <div class="card-header"><h2>✅ Active Subscription</h2></div>
      <ul class="info-list">
        <li><span class="label">Plan</span><span class="value"><?= planBadge($activeSub['plan_type']) ?> <?= e($activeSub['plan_name']) ?></span></li>
        <li><span class="label">Start</span><span class="value"><?= formatDate($activeSub['start_date']) ?></span></li>
        <li><span class="label">Expires</span><span class="value"><?= formatDate($activeSub['end_date']) ?></span></li>
        <li><span class="label">Days Remaining</span>
          <span class="value">
            <?php $dr = daysRemaining($activeSub['end_date']); ?>
            <span class="badge <?= $dr<=3?'badge-danger':($dr<=7?'badge-warning':'badge-success') ?>">
              <?= $dr ?> days
            </span>
          </span>
        </li>
      </ul>
    </div>
    <?php else: ?>
    <div class="card mb-2" style="border-color:var(--danger);">
      <div style="text-align:center;padding:20px;">
        <div style="font-size:2rem;">❌</div>
        <h3 style="color:var(--danger);margin:8px 0;">No Active Subscription</h3>
        <a href="subscriptions.php?action=add&member_id=<?= $member['id'] ?>" class="btn btn-primary">Add Subscription</a>
      </div>
    </div>
    <?php endif; ?>

    <!-- Subscription history -->
    <div class="card">
      <div class="card-header"><h2>🔖 Subscription History</h2></div>
      <?php if (empty($subscriptions)): ?>
        <div class="empty-state"><div class="empty-icon">📋</div><h3>No subscriptions</h3></div>
      <?php else: ?>
      <div class="table-container">
        <table class="data-table">
          <thead><tr><th>Plan</th><th>Start</th><th>End</th><th>Status</th><th>Amount</th></tr></thead>
          <tbody>
          <?php foreach ($subscriptions as $s): ?>
            <tr>
              <td><?= planBadge($s['plan_type']) ?></td>
              <td style="font-size:0.8rem;"><?= formatDate($s['start_date']) ?></td>
              <td style="font-size:0.8rem;"><?= formatDate($s['end_date']) ?></td>
              <td><?= statusBadge($s['status']) ?></td>
              <td style="color:var(--accent);font-weight:600;"><?= formatCurrency($s['amount_paid']) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Payment history -->
<div class="card mt-2">
  <div class="card-header"><h2>💳 Payment History</h2></div>
  <?php if (empty($payments)): ?>
    <div class="empty-state"><div class="empty-icon">💳</div><h3>No payments</h3></div>
  <?php else: ?>
  <div class="table-container">
    <table class="data-table">
      <thead><tr><th>Transaction ID</th><th>Plan</th><th>Amount</th><th>Method</th><th>Date</th><th>Status</th><th>Receipt</th></tr></thead>
      <tbody>
      <?php foreach ($payments as $p): ?>
        <tr>
          <td style="font-size:0.78rem;color:var(--text-muted);"><?= e($p['transaction_id']) ?></td>
          <td><?= e($p['plan_name'] ?? '—') ?></td>
          <td style="font-weight:600;color:var(--accent);"><?= formatCurrency($p['amount']) ?></td>
          <td style="font-size:0.8rem;"><?= methodIcon($p['payment_method']) ?></td>
          <td style="font-size:0.8rem;"><?= formatDateTime($p['payment_date']) ?></td>
          <td><?= statusBadge($p['payment_status']) ?></td>
          <td>
            <?php if ($p['payment_status'] === 'confirmed'): ?>
              <a href="receipts.php?payment_id=<?= $p['id'] ?>" class="btn btn-secondary btn-sm">🧾</a>
            <?php else: ?>—<?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<!-- Attendance history -->
<div class="card mt-2">
  <div class="card-header"><h2>📋 Attendance History (last 30)</h2></div>
  <?php if (empty($attendance)): ?>
    <div class="empty-state"><div class="empty-icon">🏃</div><h3>No attendance records</h3></div>
  <?php else: ?>
  <div class="table-container">
    <table class="data-table">
      <thead><tr><th>#</th><th>Check-in</th><th>Check-out</th><th>Method</th></tr></thead>
      <tbody>
      <?php foreach ($attendance as $i => $a): ?>
        <tr>
          <td style="color:var(--text-muted);"><?= $i+1 ?></td>
          <td><?= formatDateTime($a['check_in']) ?></td>
          <td><?= $a['check_out'] ? formatDateTime($a['check_out']) : '—' ?></td>
          <td><span class="badge badge-info"><?= e($a['method']) ?></span></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<!-- QR Generation -->
<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
<script>
var qrDiv = document.getElementById('memberQrDiv');
if (qrDiv) {
  new QRCode(qrDiv, {
    text: "<?= addslashes($member['qr_code'] ?? '') ?>",
    width: 160, height: 160,
    colorDark: "#000", colorLight: "#fff"
  });
}

function confirmDelete(id) {
  if (confirm('⚠️ Permanently delete this member? This cannot be undone.')) {
    var f = document.createElement('form');
    f.method = 'POST';
    f.innerHTML = `<?= csrf_field() ?>
      <input name="act" value="delete">
      <input name="member_id" value="${id}">`;
    document.body.appendChild(f);
    f.submit();
  }
}
</script>

    <?php
    // Edit modal
    ?>
<!-- Edit Modal -->
<div class="modal-overlay" id="editModal">
  <div class="modal modal-lg">
    <div class="modal-header">
      <h3>✏️ Edit Member</h3>
      <button class="modal-close" onclick="closeModal('editModal')">×</button>
    </div>
    <div class="modal-body">
      <form method="POST" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="act" value="edit">
        <input type="hidden" name="member_db_id" value="<?= $member['id'] ?>">
        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Full Name *</label>
            <input type="text" name="full_name" class="form-control" value="<?= e($member['full_name']) ?>" required>
          </div>
          <div class="form-group">
            <label class="form-label">Phone *</label>
            <input type="text" name="phone" class="form-control" value="<?= e($member['phone']) ?>" required>
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Email</label>
            <input type="email" name="email" class="form-control" value="<?= e($member['email'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label class="form-label">Gender</label>
            <select name="gender" class="form-control">
              <option value="">— Select —</option>
              <option value="male"   <?= $member['gender']==='male'?'selected':''?>>Male</option>
              <option value="female" <?= $member['gender']==='female'?'selected':''?>>Female</option>
              <option value="other"  <?= $member['gender']==='other'?'selected':''?>>Other</option>
            </select>
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">Address</label>
          <input type="text" name="address" class="form-control" value="<?= e($member['address'] ?? '') ?>">
        </div>
        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Date of Birth</label>
            <input type="date" name="date_of_birth" class="form-control" value="<?= e($member['date_of_birth'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label class="form-label">Profile Picture</label>
            <input type="file" name="profile_picture" class="form-control" accept="image/*">
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Emergency Contact</label>
            <input type="text" name="emergency_contact" class="form-control" value="<?= e($member['emergency_contact'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label class="form-label">Emergency Phone</label>
            <input type="text" name="emergency_phone" class="form-control" value="<?= e($member['emergency_phone'] ?? '') ?>">
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">Notes</label>
          <textarea name="notes" class="form-control"><?= e($member['notes'] ?? '') ?></textarea>
        </div>
        <div class="modal-footer" style="padding:0;border:none;margin-top:16px;">
          <button type="button" class="btn btn-secondary" onclick="closeModal('editModal')">Cancel</button>
          <button type="submit" class="btn btn-primary">💾 Save Changes</button>
        </div>
      </form>
    </div>
  </div>
</div>

    <?php
    require_once __DIR__ . '/../includes/footer.php';
    exit;
}

// ---------------------------------------------------------------- MEMBERS LIST
$search    = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status'] ?? '';
$page      = max(1, (int)($_GET['page'] ?? 1));
$perPage   = 20;

$where  = ['1=1'];
$params = [];

if ($search !== '') {
    $where[]  = "(m.full_name LIKE ? OR m.phone LIKE ? OR m.member_id LIKE ?)";
    $like = "%$search%";
    $params = array_merge($params, [$like, $like, $like]);
}
if ($statusFilter !== '') {
    $where[] = "m.status = ?";
    $params[] = $statusFilter;
}

$whereStr  = implode(' AND ', $where);
$countStmt = $db->prepare("SELECT COUNT(*) FROM members m WHERE $whereStr");
$countStmt->execute($params);
$total     = (int)$countStmt->fetchColumn();
$pg        = paginate($total, $perPage, $page);

$stmt = $db->prepare(
    "SELECT m.*, sp.plan_type,
            s.end_date,
            DATEDIFF(s.end_date, CURDATE()) AS days_left
     FROM members m
     LEFT JOIN subscriptions s ON s.member_id = m.id AND s.status='active' AND s.end_date >= CURDATE()
     LEFT JOIN subscription_plans sp ON sp.id = s.plan_id
     WHERE $whereStr
     ORDER BY m.registered_at DESC
     LIMIT {$pg['perPage']} OFFSET {$pg['offset']}"
);
$stmt->execute($params);
$members = $stmt->fetchAll();

// ---- Add member form shown as modal if action=add
?>

<div class="page-header">
  <div>
    <h1>👥 Members</h1>
    <p><?= number_format($total) ?> total members</p>
  </div>
  <button onclick="openModal('addMemberModal')" class="btn btn-primary">➕ Register New Member</button>
</div>

<!-- Filter bar -->
<div class="filter-bar">
  <form method="GET" class="filter-bar" style="flex:1;gap:12px;margin:0;">
    <div class="search-box">
      <span class="search-icon">🔍</span>
      <input type="text" name="search" class="form-control" placeholder="Search by name, phone, ID…" value="<?= e($search) ?>">
    </div>
    <select name="status" class="form-control filter-select" onchange="this.form.submit()">
      <option value="">All Statuses</option>
      <option value="active"    <?= $statusFilter==='active'?'selected':''?>>Active</option>
      <option value="expired"   <?= $statusFilter==='expired'?'selected':''?>>Expired</option>
      <option value="suspended" <?= $statusFilter==='suspended'?'selected':''?>>Suspended</option>
      <option value="inactive"  <?= $statusFilter==='inactive'?'selected':''?>>Inactive</option>
    </select>
    <button type="submit" class="btn btn-primary">Search</button>
    <?php if ($search || $statusFilter): ?>
      <a href="members.php" class="btn btn-secondary">✕ Clear</a>
    <?php endif; ?>
  </form>
  <a href="reports.php?type=members" class="btn btn-secondary">📄 Export CSV</a>
</div>

<!-- Members table -->
<div class="card">
  <?php if (empty($members)): ?>
    <div class="empty-state">
      <div class="empty-icon">👥</div>
      <h3>No members found</h3>
      <p>Try a different search or register a new member.</p>
      <button onclick="openModal('addMemberModal')" class="btn btn-primary mt-1">➕ Register Member</button>
    </div>
  <?php else: ?>
  <div class="table-container">
    <table class="data-table">
      <thead>
        <tr>
          <th>Member</th>
          <th>ID</th>
          <th>Phone</th>
          <th>Status</th>
          <th>Plan</th>
          <th>Expires</th>
          <th>Days Left</th>
          <th>Joined</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($members as $m): ?>
        <tr>
          <td>
            <div style="display:flex;gap:10px;align-items:center;">
              <div class="td-avatar">
                <?php if ($m['profile_picture']): ?>
                  <img src="<?= APP_ROOT ?>/uploads/profiles/<?= e($m['profile_picture']) ?>" alt="" style="width:36px;height:36px;object-fit:cover;border-radius:50%;">
                <?php else: ?>
                  <?= strtoupper(substr($m['full_name'],0,1)) ?>
                <?php endif; ?>
              </div>
              <div>
                <div style="font-weight:600;font-size:0.875rem;"><?= e($m['full_name']) ?></div>
                <div style="font-size:0.72rem;color:var(--text-muted);"><?= e($m['gender'] ?: '') ?></div>
              </div>
            </div>
          </td>
          <td style="font-size:0.78rem;color:var(--accent);font-weight:600;"><?= e($m['member_id']) ?></td>
          <td><?= e($m['phone']) ?></td>
          <td><?= statusBadge($m['status']) ?></td>
          <td><?= $m['plan_type'] ? planBadge($m['plan_type']) : '—' ?></td>
          <td style="font-size:0.8rem;"><?= $m['end_date'] ? formatDate($m['end_date']) : '—' ?></td>
          <td>
            <?php if ($m['end_date']): ?>
              <?php $dl = (int)$m['days_left']; ?>
              <span class="badge <?= $dl<=0?'badge-danger':($dl<=3?'badge-warning':($dl<=7?'badge-info':'badge-success')) ?>">
                <?= $dl<=0 ? 'Expired' : $dl . 'd' ?>
              </span>
            <?php else: ?>—<?php endif; ?>
          </td>
          <td style="font-size:0.78rem;color:var(--text-muted);"><?= formatDate($m['registered_at']) ?></td>
          <td>
            <div style="display:flex;gap:6px;">
              <a href="members.php?action=view&id=<?= $m['id'] ?>" class="btn btn-secondary btn-sm" title="View">👁</a>
              <a href="subscriptions.php?action=add&member_id=<?= $m['id'] ?>" class="btn btn-warning btn-sm" title="Subscription">🔖</a>
              <a href="payments.php?action=add&member_id=<?= $m['id'] ?>" class="btn btn-success btn-sm" title="Payment">💳</a>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php $pUrl = 'members.php?' . http_build_query(array_filter(['search'=>$search,'status'=>$statusFilter])); ?>
  <?= paginationLinks($pg, $pUrl) ?>
  <?php endif; ?>
</div>

<!-- ===== ADD MEMBER MODAL ===== -->
<div class="modal-overlay" id="addMemberModal" <?= $action==='add'?'style="opacity:1;visibility:visible;"':'' ?>>
  <div class="modal modal-lg">
    <div class="modal-header">
      <h3>➕ Register New Member</h3>
      <button class="modal-close" onclick="closeModal('addMemberModal')">×</button>
    </div>
    <div class="modal-body">
      <form method="POST" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="act" value="add">

        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Full Name *</label>
            <input type="text" name="full_name" class="form-control" placeholder="Abebe Bekele" required>
          </div>
          <div class="form-group">
            <label class="form-label">Phone Number *</label>
            <input type="text" name="phone" class="form-control" placeholder="+251912345678" required>
            <div class="form-hint">Used as member login password</div>
          </div>
        </div>

        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Email</label>
            <input type="email" name="email" class="form-control" placeholder="email@example.com">
          </div>
          <div class="form-group">
            <label class="form-label">Gender</label>
            <select name="gender" class="form-control">
              <option value="">— Select —</option>
              <option value="male">Male</option>
              <option value="female">Female</option>
              <option value="other">Other</option>
            </select>
          </div>
        </div>

        <div class="form-group">
          <label class="form-label">Address</label>
          <input type="text" name="address" class="form-control" placeholder="Adama, Oromia, Ethiopia">
        </div>

        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Date of Birth</label>
            <input type="date" name="date_of_birth" class="form-control">
          </div>
          <div class="form-group">
            <label class="form-label">Profile Picture</label>
            <input type="file" name="profile_picture" class="form-control" accept="image/*">
          </div>
        </div>

        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Emergency Contact Name</label>
            <input type="text" name="emergency_contact" class="form-control">
          </div>
          <div class="form-group">
            <label class="form-label">Emergency Phone</label>
            <input type="text" name="emergency_phone" class="form-control">
          </div>
        </div>

        <div class="form-group">
          <label class="form-label">Notes</label>
          <textarea name="notes" class="form-control" placeholder="Any additional notes…"></textarea>
        </div>

        <div class="modal-footer" style="padding:0;border:none;margin-top:16px;">
          <button type="button" class="btn btn-secondary" onclick="closeModal('addMemberModal')">Cancel</button>
          <button type="submit" class="btn btn-primary">✅ Register Member</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php if ($action === 'add'): ?>
<script>document.addEventListener('DOMContentLoaded',()=>openModal('addMemberModal'));</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
