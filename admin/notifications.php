<?php
define('PAGE_TITLE', 'Notifications');
define('ACTIVE_PAGE', 'notifications');
require_once __DIR__ . '/../includes/header.php';

$db = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = $_POST['act'] ?? '';

    if ($act === 'mark_read') {
        $id = (int)($_POST['id'] ?? 0);
        $db->prepare("UPDATE notifications SET is_read=1 WHERE id=?")->execute([$id]);
        redirect('notifications.php', 'success', 'Notification marked as read.');
    }
    if ($act === 'mark_all_read') {
        $db->exec("UPDATE notifications SET is_read=1 WHERE is_read=0");
        redirect('notifications.php', 'success', 'All notifications marked as read.');
    }
    if ($act === 'refresh_checks') {
        updateExpiredSubscriptions();
        generateExpirationNotifications();
        redirect('notifications.php', 'success', 'Expiration checks & notifications updated.');
    }
}

$filter = $_GET['filter'] ?? '';
$where  = $filter === 'unread' ? 'WHERE is_read=0' : '';
$notifications = $db->query("SELECT * FROM notifications $where ORDER BY created_at DESC LIMIT 100")->fetchAll();
$unreadCount   = (int)$db->query("SELECT COUNT(*) FROM notifications WHERE is_read=0")->fetchColumn();

$icons = [
    'subscription_expiring_7'     => '⚠️',
    'subscription_expiring_3'     => '🔥',
    'subscription_expiring_today' => '🚨',
    'subscription_expired'        => '❌',
    'payment_received'            => '💳',
    'member_registered'           => '👤',
    'daily_summary'               => '📊',
    'system'                      => '⚙️',
];
?>

<div class="page-header">
  <div>
    <h1>🔔 Notifications</h1>
    <p><?= $unreadCount ?> unread notification(s)</p>
  </div>
  <div style="display:flex;gap:10px;flex-wrap:wrap;">
    <form method="POST" style="display:inline;">
      <?= csrf_field() ?>
      <input type="hidden" name="act" value="refresh_checks">
      <button class="btn btn-info">🔄 Run Expiration Check</button>
    </form>
    <?php if ($unreadCount > 0): ?>
    <form method="POST" style="display:inline;">
      <?= csrf_field() ?>
      <input type="hidden" name="act" value="mark_all_read">
      <button class="btn btn-secondary">✅ Mark All Read</button>
    </form>
    <?php endif; ?>
  </div>
</div>

<div class="filter-bar">
  <a href="notifications.php" class="btn <?= $filter===''?'btn-primary':'btn-secondary' ?> btn-sm">All</a>
  <a href="notifications.php?filter=unread" class="btn <?= $filter==='unread'?'btn-primary':'btn-secondary' ?> btn-sm">Unread (<?= $unreadCount ?>)</a>
</div>

<div class="card">
  <?php if (empty($notifications)): ?>
    <div class="empty-state">
      <div class="empty-icon">🔔</div>
      <h3>No notifications</h3>
      <p>You're all caught up!</p>
    </div>
  <?php else: ?>
    <?php foreach ($notifications as $n): ?>
    <div class="notif-item <?= !$n['is_read']?'unread':'' ?>">
      <div class="notif-icon <?= strpos($n['type'],'expired')!==false?'expired':(strpos($n['type'],'expiring')!==false?'expiring':(strpos($n['type'],'payment')!==false?'payment':'member')) ?>">
        <?= $icons[$n['type']] ?? '🔔' ?>
      </div>
      <div class="notif-content">
        <div class="notif-title"><?= e($n['title']) ?></div>
        <div class="notif-msg"><?= e($n['message']) ?></div>
        <div class="notif-time"><?= formatDateTime($n['created_at']) ?></div>
      </div>
      <div style="display:flex;gap:6px;align-items:center;">
        <?php if ($n['member_id']): ?>
          <a href="members.php?action=view&id=<?= $n['member_id'] ?>" class="btn btn-secondary btn-sm">👤</a>
        <?php endif; ?>
        <?php if (!$n['is_read']): ?>
          <form method="POST" style="display:inline;">
            <?= csrf_field() ?>
            <input type="hidden" name="act" value="mark_read">
            <input type="hidden" name="id" value="<?= $n['id'] ?>">
            <button class="btn btn-primary btn-sm" title="Mark Read">✓</button>
          </form>
        <?php endif; ?>
      </div>
    </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
