<?php
define('PAGE_TITLE', 'QR Code Scanner');
define('ACTIVE_PAGE', 'qr_scanner');
require_once __DIR__ . '/../includes/header.php';

$db = getDB();
$recentScans = $db->query(
    "SELECT a.*, m.full_name, m.member_id AS member_code, m.status AS member_status
     FROM attendance a
     JOIN members m ON m.id = a.member_id
     WHERE DATE(a.check_in) = CURDATE()
     ORDER BY a.check_in DESC LIMIT 12"
)->fetchAll();
?>

<div class="page-header">
  <div>
    <h1>📷 QR Code Check-In Scanner</h1>
    <p>Scan member QR codes using your camera or enter a Member ID manually</p>
  </div>
  <a href="attendance.php" class="btn btn-secondary">📋 Attendance Log</a>
</div>

<div class="grid-2">
  <!-- Scanner Panel -->
  <div class="card">
    <div class="card-header">
      <h2>Camera Scanner</h2>
      <div style="display:flex;gap:8px;">
        <button id="startScanBtn" class="btn btn-primary btn-sm" onclick="startScanner()">▶ Start Camera</button>
        <button id="stopScanBtn" class="btn btn-secondary btn-sm hidden" onclick="stopScanner()">⏹ Stop</button>
      </div>
    </div>

    <div id="reader" style="min-height:260px;background:#111;display:flex;align-items:center;justify-content:center;color:var(--text-muted);">
      <span>Click "Start Camera" to begin scanning</span>
    </div>

    <div class="divider"></div>

    <!-- Manual / Barcode gun input -->
    <form onsubmit="handleManualScan(event)" style="display:flex;gap:10px;">
      <input type="text" id="manualQrInput" class="form-control" placeholder="Scan or type Member ID (e.g. GYM-00001)…" autocomplete="off">
      <button type="submit" class="btn btn-primary">Check In</button>
    </form>

    <!-- Scan Result -->
    <div id="scanResultContainer"></div>
  </div>

  <!-- Today's Recent Check-ins -->
  <div class="card">
    <div class="card-header">
      <h2>✅ Today's Check-Ins (<span id="todayCount"><?= count($recentScans) ?></span>)</h2>
    </div>
    <div class="table-container">
      <table class="data-table">
        <thead>
          <tr><th>Member</th><th>Time</th><th>Method</th></tr>
        </thead>
        <tbody id="recentScansBody">
        <?php if (empty($recentScans)): ?>
          <tr id="emptyScansRow"><td colspan="3" class="text-center text-muted">No check-ins recorded today yet.</td></tr>
        <?php else: ?>
          <?php foreach ($recentScans as $s): ?>
          <tr>
            <td>
              <div style="font-weight:600;"><?= e($s['full_name']) ?></div>
              <div style="font-size:0.72rem;color:var(--text-muted);"><?= e($s['member_code']) ?></div>
            </td>
            <td><?= date('H:i:s', strtotime($s['check_in'])) ?></td>
            <td><span class="badge <?= $s['method']==='qr_scan'?'badge-primary':'badge-info' ?>"><?= e($s['method']) ?></span></td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Lightweight html5-qrcode library -->
<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script>
let html5QrCode = null;
let scanCooldown = false;
let lastScannedCode = '';

function startScanner() {
  const readerEl = document.getElementById('reader');
  readerEl.innerHTML = '';
  html5QrCode = new Html5Qrcode("reader");

  html5QrCode.start(
    { facingMode: "environment" },
    { fps: 10, qrbox: { width: 240, height: 240 } },
    (decodedText) => {
      if (scanCooldown && decodedText === lastScannedCode) return;
      lastScannedCode = decodedText;
      scanCooldown = true;
      setTimeout(() => { scanCooldown = false; }, 3500);
      verifyQrCode(decodedText, false);
    },
    (err) => { /* ignore frame decode misses */ }
  ).then(() => {
    document.getElementById('startScanBtn').classList.add('hidden');
    document.getElementById('stopScanBtn').classList.remove('hidden');
  }).catch(err => {
    readerEl.innerHTML = `<div style="padding:20px;text-align:center;color:var(--danger);">Camera error: ${escapeHtml(String(err))}<br><small>Ensure HTTPS or localhost and camera permission is granted.</small></div>`;
  });
}

function stopScanner() {
  if (html5QrCode) {
    html5QrCode.stop().then(() => {
      document.getElementById('startScanBtn').classList.remove('hidden');
      document.getElementById('stopScanBtn').classList.add('hidden');
      document.getElementById('reader').innerHTML = '<span>Camera stopped</span>';
    });
  }
}

function handleManualScan(e) {
  e.preventDefault();
  const val = document.getElementById('manualQrInput').value.trim();
  if (!val) return;
  verifyQrCode(val, false);
  document.getElementById('manualQrInput').value = '';
}

function verifyQrCode(qrCode, allowDuplicate = false) {
  fetch('<?= APP_ROOT ?>/api/qr-checkin.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ qr_code: qrCode, allow_duplicate: allowDuplicate })
  })
  .then(r => r.json())
  .then(res => {
    renderScanResult(res, qrCode);
    if (res.success && res.member) {
      prependScanRow(res.member);
      showToast(res.message, 'success');
    } else if (res.status === 'expired' || res.status === 'blocked') {
      showToast(res.message, 'error');
    } else if (res.status === 'duplicate') {
      showToast(res.message, 'warning');
    } else {
      showToast(res.message, 'error');
    }
  })
  .catch(() => showToast('Network error verifying QR code.', 'error'));
}

function renderScanResult(res, qrCode) {
  const container = document.getElementById('scanResultContainer');
  const cls = res.success ? 'success' : (res.status === 'duplicate' ? 'warning' : 'error');
  const icon = res.success ? '✅' : (res.status === 'duplicate' ? '⚠️' : '❌');

  let extra = '';
  if (res.member) {
    extra += `<div style="margin-top:10px;font-size:0.9rem;">
      <strong>${escapeHtml(res.member.full_name)}</strong> (${escapeHtml(res.member.member_id)})<br>
      ${res.member.plan_name ? `Plan: <span class="text-accent">${escapeHtml(res.member.plan_name)}</span> &bull; Expires: ${escapeHtml(res.member.end_date || '')}` : ''}
      ${res.member.days_left !== undefined ? `<br>Days Remaining: <strong>${res.member.days_left}</strong>` : ''}
    </div>`;
  }

  if (res.status === 'expired' && res.member) {
    extra += `<div class="mt-2">
      <a href="subscriptions.php?action=add&member_id=${res.member.id}" class="btn btn-primary btn-sm">🔄 Renew Subscription</a>
    </div>`;
  }

  if (res.can_override) {
    extra += `<div class="mt-2">
      <button class="btn btn-warning btn-sm" onclick="verifyQrCode('${escapeHtml(qrCode)}', true)">Allow Duplicate Check-In</button>
    </div>`;
  }

  container.innerHTML = `
    <div class="scan-result ${cls}">
      <div style="font-size:2.2rem;">${icon}</div>
      <h3 style="margin:6px 0;">${escapeHtml(res.message)}</h3>
      ${extra}
    </div>
  `;
}

function prependScanRow(member) {
  const tbody = document.getElementById('recentScansBody');
  const empty = document.getElementById('emptyScansRow');
  if (empty) empty.remove();

  const tr = document.createElement('tr');
  tr.innerHTML = `
    <td>
      <div style="font-weight:600;">${escapeHtml(member.full_name)}</div>
      <div style="font-size:0.72rem;color:var(--text-muted);">${escapeHtml(member.member_id)}</div>
    </td>
    <td>${escapeHtml(member.check_time || '')}</td>
    <td><span class="badge badge-primary">qr_scan</span></td>
  `;
  tbody.prepend(tr);

  const cntEl = document.getElementById('todayCount');
  if (cntEl) cntEl.textContent = parseInt(cntEl.textContent || '0', 10) + 1;
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
