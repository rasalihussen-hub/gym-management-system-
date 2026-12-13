<?php
/**
 * Member QR Code Card (accessible by Member OR Admin printing a member's QR)
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

$db = getDB();
$member = null;

if (isAdmin() && !empty($_GET['member_id'])) {
    $stmt = $db->prepare("SELECT * FROM members WHERE id=?");
    $stmt->execute([(int)$_GET['member_id']]);
    $member = $stmt->fetch();
} elseif (isMemberLoggedIn()) {
    $stmt = $db->prepare("SELECT * FROM members WHERE id=?");
    $stmt->execute([$_SESSION['member_id']]);
    $member = $stmt->fetch();
} else {
    header('Location: ' . APP_ROOT . '/login.php');
    exit;
}

if (!$member) die('Member not found.');
$gymName = getSetting('gym_name', 'Adama Fitness Center');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>QR Pass – <?= e($member['full_name']) ?></title>
<link rel="stylesheet" href="<?= APP_ROOT ?>/assets/css/style.css">
<link rel="stylesheet" href="<?= APP_ROOT ?>/assets/css/admin.css">
</head>
<body style="display:flex;align-items:center;justify-content:center;min-height:100vh;padding:20px;">

<div class="card text-center" style="max-width:360px;width:100%;">
  <h2 style="color:var(--accent);margin-bottom:4px;">🏋️ <?= e($gymName) ?></h2>
  <p class="text-muted" style="font-size:0.8rem;margin-bottom:16px;">Adama, Oromia, Ethiopia</p>

  <div class="qr-display" id="qrCardCanvas" style="margin:0 auto;"></div>

  <h3 style="margin-top:16px;"><?= e($member['full_name']) ?></h3>
  <div style="color:var(--accent);font-weight:700;margin:4px 0;"><?= e($member['member_id']) ?></div>
  <div class="mb-2"><?= statusBadge($member['status']) ?></div>

  <div class="no-print" style="display:flex;gap:10px;justify-content:center;margin-top:16px;">
    <button onclick="window.print()" class="btn btn-primary btn-sm">🖨️ Print Pass</button>
    <?php if (isMemberLoggedIn()): ?>
      <a href="dashboard.php" class="btn btn-secondary btn-sm">← Dashboard</a>
    <?php endif; ?>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
<script>
new QRCode(document.getElementById('qrCardCanvas'), {
  text: "<?= addslashes($member['qr_code'] ?? $member['member_id']) ?>",
  width: 210, height: 210, colorDark: "#000", colorLight: "#fff"
});
</script>
</body>
</html>
