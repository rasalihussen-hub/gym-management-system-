<?php
define('PAGE_TITLE', 'Settings');
define('ACTIVE_PAGE', 'settings');
require_once __DIR__ . '/../includes/header.php';

$db = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = $_POST['act'] ?? '';

    if ($act === 'save_gym') {
        $keys = ['gym_name','gym_tagline','gym_address','gym_phone','gym_email','footer_text','max_daily_checkin'];
        foreach ($keys as $k) {
            if (isset($_POST[$k])) setSetting($k, trim($_POST[$k]));
        }
        if (!empty($_FILES['gym_logo']['name'])) {
            $logo = handleImageUpload($_FILES['gym_logo'], dirname(__DIR__) . '/uploads/logos/', 'logo');
            if ($logo) setSetting('gym_logo', $logo);
        }
        logActivity($_SESSION['user_id'], 'settings_updated', 'Updated gym settings');
        redirect('settings.php', 'success', 'Gym settings saved.');
    }

    if ($act === 'save_plans') {
        foreach ($_POST['prices'] ?? [] as $planId => $price) {
            $db->prepare("UPDATE subscription_plans SET price=? WHERE id=?")->execute([(float)$price, (int)$planId]);
        }
        logActivity($_SESSION['user_id'], 'plans_updated', 'Updated subscription plan prices');
        redirect('settings.php', 'success', 'Subscription prices updated.');
    }

    if ($act === 'change_password') {
        $newUsername = trim($_POST['username'] ?? '');
        $curr        = $_POST['current_password'] ?? '';
        $new         = $_POST['new_password'] ?? '';
        $conf        = $_POST['confirm_password'] ?? '';

        $uStmt = $db->prepare("SELECT username, password FROM users WHERE id=?");
        $uStmt->execute([$_SESSION['user_id']]);
        $user = $uStmt->fetch();

        if (!$user || !password_verify($curr, $user['password'])) {
            redirect('settings.php', 'danger', 'Current password is incorrect.');
        }

        if ($newUsername === '' || strlen($newUsername) < 3) {
            redirect('settings.php', 'danger', 'Username must be at least 3 characters.');
        }

        if ($newUsername !== $user['username']) {
            $dupStmt = $db->prepare("SELECT id FROM users WHERE username=? AND id!=?");
            $dupStmt->execute([$newUsername, $_SESSION['user_id']]);
            if ($dupStmt->fetch()) {
                redirect('settings.php', 'danger', 'That username is already taken.');
            }
        }

        if ($new !== '' && (strlen($new) < 6 || $new !== $conf)) {
            redirect('settings.php', 'danger', 'New passwords must match and be at least 6 characters.');
        }

        if ($new !== '') {
            $db->prepare("UPDATE users SET username=?, password=? WHERE id=?")
               ->execute([$newUsername, password_hash($new, PASSWORD_DEFAULT), $_SESSION['user_id']]);
        } else {
            $db->prepare("UPDATE users SET username=? WHERE id=?")
               ->execute([$newUsername, $_SESSION['user_id']]);
        }

        $_SESSION['user_username'] = $newUsername;
        logActivity($_SESSION['user_id'], 'credentials_changed', 'Updated own login username/password');
        redirect('settings.php', 'success', 'Login credentials updated successfully.');
    }

    if ($act === 'add_announcement') {
        $title   = trim($_POST['title'] ?? '');
        $content = trim($_POST['content'] ?? '');
        if ($title && $content) {
            $db->prepare("INSERT INTO announcements (title,content,target,created_by) VALUES (?,?,'all',?)")
               ->execute([$title, $content, $_SESSION['user_id']]);
            redirect('settings.php', 'success', 'Announcement published.');
        }
    }

    if ($act === 'add_staff' && isSuperAdmin()) {
        $uname = trim($_POST['username'] ?? '');
        $fname = trim($_POST['full_name'] ?? '');
        $pwd   = $_POST['password'] ?? '';
        $role  = in_array($_POST['role'] ?? '', ['admin','receptionist'], true) ? $_POST['role'] : 'receptionist';
        if ($uname && $fname && strlen($pwd) >= 6) {
            $db->prepare("INSERT INTO users (username,password,full_name,role) VALUES (?,?,?,?)")
               ->execute([$uname, password_hash($pwd, PASSWORD_DEFAULT), $fname, $role]);
            redirect('settings.php', 'success', "Staff account '$uname' created.");
        } else {
            redirect('settings.php', 'danger', 'Invalid staff details (password min 6 chars).');
        }
    }
}

$settings      = getAllSettings();
$plans         = $db->query("SELECT * FROM subscription_plans ORDER BY duration_days ASC")->fetchAll();
$announcements = $db->query("SELECT * FROM announcements ORDER BY created_at DESC LIMIT 10")->fetchAll();
$staff         = $db->query("SELECT id, username, full_name, role, is_active, last_login FROM users ORDER BY id ASC")->fetchAll();
?>

<div class="page-header">
  <div><h1>⚙️ System Settings</h1><p>Configure gym profile, pricing, announcements, and security</p></div>
</div>

<div class="grid-2">
  <!-- Gym Info -->
  <div class="settings-section">
    <div class="settings-section-header"><h3>🏋️ Gym Profile</h3></div>
    <div class="settings-section-body">
      <form method="POST" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="act" value="save_gym">
        <div class="form-group">
          <label class="form-label">Gym Name</label>
          <input type="text" name="gym_name" class="form-control" value="<?= e($settings['gym_name'] ?? 'Adama Fitness Center') ?>" required>
        </div>
        <div class="form-group">
          <label class="form-label">Address</label>
          <input type="text" name="gym_address" class="form-control" value="<?= e($settings['gym_address'] ?? 'Adama, Oromia, Ethiopia') ?>">
        </div>
        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Phone</label>
            <input type="text" name="gym_phone" class="form-control" value="<?= e($settings['gym_phone'] ?? '') ?>">
          </div>
          <div class="form-group">
            <label class="form-label">Email</label>
            <input type="email" name="gym_email" class="form-control" value="<?= e($settings['gym_email'] ?? '') ?>">
          </div>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Max Daily Check-Ins</label>
            <input type="number" name="max_daily_checkin" class="form-control" min="1" max="10" value="<?= e($settings['max_daily_checkin'] ?? '1') ?>">
          </div>
          <div class="form-group">
            <label class="form-label">Gym Logo</label>
            <input type="file" name="gym_logo" class="form-control" accept="image/*">
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">Receipt Footer Message</label>
          <input type="text" name="footer_text" class="form-control" value="<?= e($settings['footer_text'] ?? '') ?>">
        </div>
        <button type="submit" class="btn btn-primary">💾 Save Gym Settings</button>
      </form>
    </div>
  </div>

  <!-- Subscription Pricing -->
  <div>
    <div class="settings-section">
      <div class="settings-section-header"><h3>💰 Subscription Pricing (ETB)</h3></div>
      <div class="settings-section-body">
        <form method="POST">
          <?= csrf_field() ?>
          <input type="hidden" name="act" value="save_plans">
          <?php foreach ($plans as $p): ?>
          <div class="form-group">
            <label class="form-label"><?= e($p['plan_name']) ?> (<?= $p['duration_days'] ?> days)</label>
            <input type="number" step="0.01" name="prices[<?= $p['id'] ?>]" class="form-control" value="<?= e($p['price']) ?>" required>
          </div>
          <?php endforeach; ?>
          <button type="submit" class="btn btn-primary">💾 Update Prices</button>
        </form>
      </div>
    </div>

    <!-- Change Username & Password -->
    <div class="settings-section">
      <div class="settings-section-header"><h3>🔒 Change My Username &amp; Password</h3></div>
      <div class="settings-section-body">
        <form method="POST">
          <?= csrf_field() ?>
          <input type="hidden" name="act" value="change_password">
          <div class="form-row">
            <div class="form-group">
              <label class="form-label">Login Username</label>
              <input type="text" name="username" class="form-control" minlength="3" value="<?= e($_SESSION['user_username'] ?? '') ?>" required>
            </div>
            <div class="form-group">
              <label class="form-label">Current Password *</label>
              <input type="password" name="current_password" class="form-control" required>
            </div>
          </div>
          <div class="form-row">
            <div class="form-group">
              <label class="form-label">New Password <small class="text-muted">(leave blank to keep current)</small></label>
              <input type="password" name="new_password" class="form-control" minlength="6">
            </div>
            <div class="form-group">
              <label class="form-label">Confirm New Password</label>
              <input type="password" name="confirm_password" class="form-control" minlength="6">
            </div>
          </div>
          <button type="submit" class="btn btn-warning">🔑 Update Login Credentials</button>
        </form>
      </div>
    </div>
  </div>
</div>

<!-- Announcements & Staff -->
<div class="grid-2">
  <div class="settings-section">
    <div class="settings-section-header"><h3>📢 Gym Announcements (Visible to Members)</h3></div>
    <div class="settings-section-body">
      <form method="POST" class="mb-2">
        <?= csrf_field() ?>
        <input type="hidden" name="act" value="add_announcement">
        <div class="form-group">
          <input type="text" name="title" class="form-control" placeholder="Announcement title…" required>
        </div>
        <div class="form-group">
          <textarea name="content" class="form-control" placeholder="Announcement message…" required></textarea>
        </div>
        <button type="submit" class="btn btn-primary btn-sm">📢 Publish</button>
      </form>
      <div class="divider"></div>
      <?php foreach ($announcements as $a): ?>
        <div style="padding:8px 0;border-bottom:1px solid var(--border);">
          <strong><?= e($a['title']) ?></strong>
          <div style="font-size:0.82rem;color:var(--text-secondary);"><?= e($a['content']) ?></div>
          <small class="text-muted"><?= formatDateTime($a['created_at']) ?></small>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <?php if (isSuperAdmin()): ?>
  <div class="settings-section">
    <div class="settings-section-header"><h3>🛡️ Staff Accounts</h3></div>
    <div class="settings-section-body">
      <form method="POST" class="mb-2">
        <?= csrf_field() ?>
        <input type="hidden" name="act" value="add_staff">
        <div class="form-row">
          <div class="form-group"><input type="text" name="username" class="form-control" placeholder="Username" required></div>
          <div class="form-group"><input type="text" name="full_name" class="form-control" placeholder="Full Name" required></div>
        </div>
        <div class="form-row">
          <div class="form-group"><input type="password" name="password" class="form-control" placeholder="Password (min 6)" required></div>
          <div class="form-group">
            <select name="role" class="form-control">
              <option value="receptionist">Receptionist</option>
              <option value="admin">Admin</option>
            </select>
          </div>
        </div>
        <button type="submit" class="btn btn-success btn-sm">➕ Add Staff</button>
      </form>
      <div class="table-container">
        <table class="data-table">
          <thead><tr><th>Username</th><th>Name</th><th>Role</th><th>Last Login</th></tr></thead>
          <tbody>
          <?php foreach ($staff as $st): ?>
            <tr>
              <td><?= e($st['username']) ?></td>
              <td><?= e($st['full_name']) ?></td>
              <td><span class="badge badge-primary"><?= e($st['role']) ?></span></td>
              <td style="font-size:0.78rem;"><?= $st['last_login'] ? formatDateTime($st['last_login']) : 'Never' ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
