<?php
/**
 * Member Portal Header & Sidebar
 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/functions.php';
requireMember();

updateExpiredSubscriptions();

$db      = getDB();
$gymName = getSetting('gym_name', 'Adama Fitness Center');
$gymLogo = getSetting('gym_logo', '');

$stmt = $db->prepare("SELECT * FROM members WHERE id = ?");
$stmt->execute([$_SESSION['member_id']]);
$currentMember = $stmt->fetch();

if (!$currentMember || $currentMember['status'] === 'inactive') {
    logout();
    header('Location: ' . APP_ROOT . '/login.php?error=account_inactive');
    exit;
}

$pageTitle  = defined('PAGE_TITLE')  ? PAGE_TITLE  : 'Member Portal';
$activePage = defined('ACTIVE_PAGE') ? ACTIVE_PAGE : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($pageTitle) ?> – <?= e($gymName) ?></title>
<link rel="stylesheet" href="<?= APP_ROOT ?>/assets/css/style.css?v=2.1">
<link rel="stylesheet" href="<?= APP_ROOT ?>/assets/css/admin.css?v=2.1">
<script>document.documentElement.setAttribute('data-theme', localStorage.getItem('gym_theme') || 'dark');</script>
</head>
<body>
<div class="app-wrapper">
<div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

<aside class="sidebar" id="sidebar">
  <div class="sidebar-brand">
    <div class="brand-icon">
      <?php if ($gymLogo): ?>
        <img src="<?= APP_ROOT ?>/uploads/logos/<?= e($gymLogo) ?>" alt="Logo" style="width:38px;height:38px;object-fit:contain;border-radius:6px;">
      <?php else: ?>🏋️<?php endif; ?>
    </div>
    <div class="brand-text">
      <h3><?= e($gymName) ?></h3>
      <small><?= e(t('member_portal')) ?></small>
    </div>
  </div>

  <nav class="sidebar-nav">
    <div class="nav-section-label"><?= e(t('my_account')) ?></div>
    <a href="<?= APP_ROOT ?>/member/dashboard.php" class="nav-link <?= $activePage==='dashboard'?'active':'' ?>">
      <span class="nav-icon">🏠</span> <?= e(t('dashboard')) ?>
    </a>
    <a href="<?= APP_ROOT ?>/member/qr-code.php" class="nav-link <?= $activePage==='qr'?'active':'' ?>">
      <span class="nav-icon">📱</span> <?= e(t('my_qr_code')) ?>
    </a>
    <a href="<?= APP_ROOT ?>/member/profile.php" class="nav-link <?= $activePage==='profile'?'active':'' ?>">
      <span class="nav-icon">👤</span> <?= e(t('my_profile')) ?>
    </a>
    <div class="nav-section-label"><?= e(t('activity')) ?></div>
    <a href="<?= APP_ROOT ?>/member/subscription.php" class="nav-link <?= $activePage==='subscription'?'active':'' ?>">
      <span class="nav-icon">🔖</span> <?= e(t('subscriptions')) ?>
    </a>
    <a href="<?= APP_ROOT ?>/member/payments.php" class="nav-link <?= $activePage==='payments'?'active':'' ?>">
      <span class="nav-icon">💳</span> <?= e(t('payment_history')) ?>
    </a>
    <a href="<?= APP_ROOT ?>/member/attendance.php" class="nav-link <?= $activePage==='attendance'?'active':'' ?>">
      <span class="nav-icon">📋</span> <?= e(t('attendance')) ?>
    </a>
  </nav>

  <div class="sidebar-footer">
    <div class="sidebar-user">
      <div class="avatar"><?= strtoupper(substr($currentMember['full_name'], 0, 1)) ?></div>
      <div class="user-info">
        <strong><?= e($currentMember['full_name']) ?></strong>
        <small><?= e($currentMember['member_id']) ?></small>
      </div>
    </div>
    <a href="<?= APP_ROOT ?>/logout.php" class="btn btn-secondary btn-sm btn-block">🚪 <?= e(t('logout')) ?></a>
  </div>
</aside>

<div class="main-content">
  <header class="top-header">
    <button class="sidebar-toggle" onclick="toggleSidebar()" aria-label="Toggle Menu">☰</button>
    <div class="header-title"><?= e($pageTitle) ?></div>
    <div class="header-actions">
      <div class="lang-switch" title="Language / ቋንቋ">
        <a href="<?= e(langUrl('en')) ?>" class="<?= currentLang()==='en'?'active':'' ?>">EN</a>
        <a href="<?= e(langUrl('am')) ?>" class="<?= currentLang()==='am'?'active':'' ?>">አማ</a>
      </div>
      <button type="button" id="themeToggleBtn" class="header-btn" onclick="toggleTheme()" title="Toggle Bright/Dark Mode">☀️</button>
      <?= statusBadge($currentMember['status']) ?>
    </div>
  </header>

  <div style="padding: 0 24px; margin-top: 12px;"><?= flashMessage() ?></div>
  <div class="page-content">
