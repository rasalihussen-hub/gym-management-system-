<?php
define('PAGE_TITLE', 'My Profile');
define('ACTIVE_PAGE', 'profile');
require_once __DIR__ . '/../includes/member_header.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $fullName         = trim($_POST['full_name'] ?? '');
        $phone            = trim($_POST['phone'] ?? '');
        $email            = trim($_POST['email'] ?? '');
        $gender           = $_POST['gender'] ?? '';
        $dateOfBirth      = trim($_POST['date_of_birth'] ?? '');
        $address          = trim($_POST['address'] ?? '');
        $emergencyContact = trim($_POST['emergency_contact'] ?? '');
        $emergencyPhone   = trim($_POST['emergency_phone'] ?? '');

        if ($fullName === '' || $phone === '') {
            redirect(APP_ROOT . '/member/profile.php', 'danger', 'Full name and phone number are required.');
        }

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            redirect(APP_ROOT . '/member/profile.php', 'danger', 'Please enter a valid email address.');
        }

        $allowedGenders = ['male', 'female', 'other'];
        $genderVal = in_array($gender, $allowedGenders, true) ? $gender : null;
        $dobVal    = $dateOfBirth !== '' ? $dateOfBirth : null;

        $profilePic = $currentMember['profile_picture'];
        if (!empty($_FILES['profile_picture']['name'])) {
            $uploadDir = dirname(__DIR__) . '/uploads/profiles/';
            $uploaded  = handleImageUpload($_FILES['profile_picture'], $uploadDir, 'profile');
            if ($uploaded === null) {
                redirect(APP_ROOT . '/member/profile.php', 'danger', 'Invalid profile image. Please upload a JPG, PNG, GIF, or WebP image under 5 MB.');
            }
            $profilePic = $uploaded;
        }

        $stmt = $db->prepare("
            UPDATE members
            SET full_name = ?, phone = ?, email = ?, gender = ?, date_of_birth = ?,
                address = ?, emergency_contact = ?, emergency_phone = ?, profile_picture = ?
            WHERE id = ?
        ");
        $stmt->execute([
            $fullName,
            $phone,
            $email !== '' ? $email : null,
            $genderVal,
            $dobVal,
            $address !== '' ? $address : null,
            $emergencyContact !== '' ? $emergencyContact : null,
            $emergencyPhone !== '' ? $emergencyPhone : null,
            $profilePic,
            $currentMember['id'],
        ]);

        $_SESSION['member_name'] = $fullName;
        redirect(APP_ROOT . '/member/profile.php', 'success', 'Profile updated successfully.');
    }

    if ($action === 'change_password') {
        $currentPwd = $_POST['current_password'] ?? '';
        $newPwd     = $_POST['new_password'] ?? '';
        $confirmPwd = $_POST['confirm_password'] ?? '';

        $hasCustomPwd = !empty($currentMember['password']);
        $validCurrent = $hasCustomPwd
            ? password_verify($currentPwd, $currentMember['password'])
            : ($currentPwd === $currentMember['phone']);

        if (!$validCurrent) {
            redirect(APP_ROOT . '/member/profile.php', 'danger', 'Current password is incorrect.');
        }
        if (strlen($newPwd) < 6) {
            redirect(APP_ROOT . '/member/profile.php', 'danger', 'New password must be at least 6 characters.');
        }
        if ($newPwd !== $confirmPwd) {
            redirect(APP_ROOT . '/member/profile.php', 'danger', 'New passwords do not match.');
        }

        $hash = password_hash($newPwd, PASSWORD_DEFAULT);
        $db->prepare("UPDATE members SET password = ? WHERE id = ?")
           ->execute([$hash, $currentMember['id']]);

        redirect(APP_ROOT . '/member/profile.php', 'success', 'Login password changed successfully.');
    }
}
?>

<div class="page-header">
  <div><h1>👤 My Profile</h1><p>View and update your personal membership details &amp; login password</p></div>
</div>

<div class="grid-2" style="align-items:start;">
  <!-- Profile Overview & Edit Form -->
  <div class="card">
    <div style="display:flex;gap:20px;align-items:center;margin-bottom:20px;">
      <div class="profile-avatar">
        <?php if ($currentMember['profile_picture']): ?>
          <img src="<?= APP_ROOT ?>/uploads/profiles/<?= e($currentMember['profile_picture']) ?>" alt="Profile">
        <?php else: ?>
          <?= strtoupper(substr($currentMember['full_name'], 0, 1)) ?>
        <?php endif; ?>
      </div>
      <div>
        <h2><?= e($currentMember['full_name']) ?></h2>
        <div class="text-accent fw-bold"><?= e($currentMember['member_id']) ?></div>
        <div class="mt-1"><?= statusBadge($currentMember['status']) ?> &bull; <small class="text-muted">Since <?= formatDate($currentMember['registered_at']) ?></small></div>
      </div>
    </div>

    <div class="divider"></div>
    <h3 style="margin-bottom:14px;">✏️ Edit Profile</h3>

    <form method="POST" action="" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="update_profile">

      <div class="form-row">
        <div class="form-group">
          <label class="form-label">Full Name *</label>
          <input type="text" name="full_name" class="form-control" value="<?= e($currentMember['full_name']) ?>" required>
        </div>
        <div class="form-group">
          <label class="form-label">Phone Number *</label>
          <input type="text" name="phone" class="form-control" value="<?= e($currentMember['phone']) ?>" required>
        </div>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label class="form-label">Email</label>
          <input type="email" name="email" class="form-control" value="<?= e($currentMember['email'] ?? '') ?>" placeholder="you@example.com">
        </div>
        <div class="form-group">
          <label class="form-label">Gender</label>
          <select name="gender" class="form-control">
            <option value="">— Select —</option>
            <option value="male" <?= ($currentMember['gender'] ?? '') === 'male' ? 'selected' : '' ?>>Male</option>
            <option value="female" <?= ($currentMember['gender'] ?? '') === 'female' ? 'selected' : '' ?>>Female</option>
            <option value="other" <?= ($currentMember['gender'] ?? '') === 'other' ? 'selected' : '' ?>>Other</option>
          </select>
        </div>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label class="form-label">Date of Birth</label>
          <input type="date" name="date_of_birth" class="form-control" value="<?= e($currentMember['date_of_birth'] ?? '') ?>">
        </div>
        <div class="form-group">
          <label class="form-label">Profile Photo</label>
          <input type="file" name="profile_picture" class="form-control" accept="image/*">
        </div>
      </div>

      <div class="form-group">
        <label class="form-label">Address</label>
        <input type="text" name="address" class="form-control" value="<?= e($currentMember['address'] ?? '') ?>" placeholder="City, Sub-city, Kebele">
      </div>

      <div class="form-row">
        <div class="form-group">
          <label class="form-label">Emergency Contact Name</label>
          <input type="text" name="emergency_contact" class="form-control" value="<?= e($currentMember['emergency_contact'] ?? '') ?>">
        </div>
        <div class="form-group">
          <label class="form-label">Emergency Phone</label>
          <input type="text" name="emergency_phone" class="form-control" value="<?= e($currentMember['emergency_phone'] ?? '') ?>">
        </div>
      </div>

      <button type="submit" class="btn btn-primary">💾 Save Profile Changes</button>
    </form>
  </div>

  <!-- Change Login Password -->
  <div class="card">
    <h3 style="margin-bottom:8px;">🔒 Change Login Password</h3>
    <p class="text-muted" style="font-size:0.85rem;margin-bottom:18px;">
      <?php if (empty($currentMember['password'])): ?>
        You are currently using your registered phone number as your default login password. Set a custom password below.
      <?php else: ?>
        Update your Member Portal login password.
      <?php endif; ?>
    </p>

    <form method="POST" action="">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="change_password">

      <div class="form-group">
        <label class="form-label">Current Password *</label>
        <input type="password" name="current_password" class="form-control" placeholder="<?= empty($currentMember['password']) ? 'Your registered phone number' : '••••••••' ?>" required>
      </div>

      <div class="form-group">
        <label class="form-label">New Password *</label>
        <input type="password" name="new_password" class="form-control" minlength="6" placeholder="At least 6 characters" required>
      </div>

      <div class="form-group">
        <label class="form-label">Confirm New Password *</label>
        <input type="password" name="confirm_password" class="form-control" minlength="6" placeholder="Re-enter new password" required>
      </div>

      <button type="submit" class="btn btn-primary">🔑 Update Password</button>
    </form>
  </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
