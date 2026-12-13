<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';

// Redirect if already logged in
if (isAdmin()) {
    header('Location: ' . APP_ROOT . '/admin/dashboard.php');
    exit;
}
if (isMemberLoggedIn()) {
    header('Location: ' . APP_ROOT . '/member/dashboard.php');
    exit;
}

$error  = '';
$tab    = $_POST['tab'] ?? 'admin';
$gymName = getSetting('gym_name', 'Adama Fitness Center');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $tab      = $_POST['tab'] ?? 'admin';

    if (empty($username) || empty($password)) {
        $error = 'Please enter username and password.';
    } else {
        $db = getDB();

        if ($tab === 'admin') {
            // Admin login
            $stmt = $db->prepare("SELECT * FROM users WHERE username = ? AND is_active = 1 LIMIT 1");
            $stmt->execute([$username]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password'])) {
                loginAdmin($user);
                logActivity((int)$user['id'], 'admin_login', 'Admin logged in from ' . ($_SERVER['REMOTE_ADDR'] ?? ''));
                header('Location: ' . APP_ROOT . '/admin/dashboard.php');
                exit;
            } else {
                $error = 'Invalid username or password.';
                logActivity(0, 'failed_login', "Failed admin login attempt for username: $username");
            }
        } else {
            // Member login by member_id or phone
            $stmt = $db->prepare(
                "SELECT * FROM members WHERE (member_id = ? OR phone = ?) AND status != 'inactive' LIMIT 1"
            );
            $stmt->execute([$username, $username]);
            $member = $stmt->fetch();

            // Members use their custom hashed password if set, otherwise their phone number
            $validMemberPwd = false;
            if ($member) {
                if (!empty($member['password'])) {
                    $validMemberPwd = password_verify($password, $member['password']);
                } else {
                    $validMemberPwd = ($password === $member['phone']);
                }
            }
            if ($validMemberPwd) {
                loginMember($member);
                header('Location: ' . APP_ROOT . '/member/dashboard.php');
                exit;
            } else {
                $error = 'Invalid member ID/phone or password.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e(t('sign_in')) ?> – <?= e($gymName) ?></title>
<link rel="stylesheet" href="<?= APP_ROOT ?>/assets/css/style.css?v=2.3">
<script>document.documentElement.setAttribute('data-theme', localStorage.getItem('gym_theme') || 'dark');</script>
</head>
<body>
<div style="position:fixed;top:16px;right:16px;display:flex;gap:10px;align-items:center;z-index:100;">
  <div class="lang-switch">
    <a href="<?= e(langUrl('en')) ?>" class="<?= currentLang()==='en'?'active':'' ?>">EN</a>
    <a href="<?= e(langUrl('am')) ?>" class="<?= currentLang()==='am'?'active':'' ?>">አማ</a>
  </div>
  <button type="button" id="themeToggleBtn" class="header-btn" onclick="toggleTheme()" title="Toggle Bright/Dark Mode">☀️</button>
</div>
<div class="login-page">
  <div class="login-box">
    <div class="login-logo">
      <div class="logo-icon" style="background:#ffffff;padding:6px;overflow:hidden;">
        <img src="<?= APP_ROOT ?>/assets/images/adama-logo.jpg" alt="<?= e($gymName) ?>" style="width:100%;height:100%;object-fit:contain;border-radius:10px;">
      </div>
      <h1><?= e($gymName) ?></h1>
      <p><?= e(t('adama_ethiopia')) ?> &bull; <?= e(t('app_subtitle')) ?></p>
    </div>

    <div class="login-card">
      <?php if ($error): ?>
        <div class="alert alert-danger">
          ⚠️ <?= e($error) ?>
          <button class="alert-close" onclick="this.parentElement.remove()">×</button>
        </div>
      <?php endif; ?>

      <!-- Tabs -->
      <div class="login-tabs">
        <div class="login-tab <?= $tab==='admin'?'active':'' ?>" onclick="switchTab('admin')"><?= e(t('admin_staff')) ?></div>
        <div class="login-tab <?= $tab==='member'?'active':'' ?>" onclick="switchTab('member')"><?= e(t('member_portal')) ?></div>
      </div>

      <form method="POST" action="">
        <?= csrf_field() ?>
        <input type="hidden" name="tab" id="tabInput" value="<?= e($tab) ?>">

        <div class="form-group">
          <label class="form-label" id="usernameLabel">
            <?= $tab==='member' ? e(t('member_id_or_phone')) : e(t('username')) ?>
          </label>
          <div class="input-group">
            <span class="input-icon">👤</span>
            <input
              type="text"
              name="username"
              class="form-control"
              placeholder="<?= $tab==='member' ? 'GYM-00001 / 09xxxxxxxx' : 'admin' ?>"
              id="usernameInput"
              value="<?= e($_POST['username'] ?? '') ?>"
              required
              autofocus
            >
          </div>
        </div>

        <div class="form-group">
          <label class="form-label"><?= e(t('password')) ?></label>
          <div class="input-group" style="position:relative;">
            <span class="input-icon">🔒</span>
            <input
              type="password"
              name="password"
              class="form-control"
              placeholder="••••••••"
              id="passwordInput"
              required
            >
            <button type="button" onclick="togglePwd()" style="position:absolute;right:12px;top:50%;transform:translateY(-50%);background:none;border:none;color:var(--text-muted);cursor:pointer;">👁</button>
          </div>
          <div class="form-hint" id="memberHint" style="<?= $tab==='member'?'':'display:none' ?>">
            <?= e(t('member_pwd_hint')) ?>
          </div>
        </div>

        <button type="submit" class="btn btn-primary btn-lg btn-block">
          🔐 <?= e(t('sign_in')) ?>
        </button>
      </form>

      <div class="divider"></div>
      <div class="text-center text-muted" style="font-size:0.8rem;">
        Gym Management System &bull; <br>
        <span style="font-size:0.7rem;">Powered by Ali hussen&bull; ethiopia/Adama</span>
      </div>
    </div>
  </div>
</div>

<script src="<?= APP_ROOT ?>/assets/js/main.js?v=2.1"></script>
<script>
function switchTab(tab) {
  document.getElementById('tabInput').value = tab;
  document.querySelectorAll('.login-tab').forEach((t, i) => {
    t.classList.toggle('active', (i === 0 && tab === 'admin') || (i === 1 && tab === 'member'));
  });
  const isAdmin = tab === 'admin';
  document.getElementById('usernameLabel').textContent = isAdmin ? <?= json_encode(t('username')) ?> : <?= json_encode(t('member_id_or_phone')) ?>;
  document.getElementById('usernameInput').placeholder = isAdmin ? 'admin' : 'GYM-00001 / 09xxxxxxxx';
  document.getElementById('memberHint').style.display   = isAdmin ? 'none' : 'block';
}

function togglePwd() {
  const inp = document.getElementById('passwordInput');
  inp.type = inp.type === 'password' ? 'text' : 'password';
}
</script>
</body>
</html>
