<?php
/**
 * Admin Sidebar + Header include
 * Usage: include this at the top of every admin page
 *
 * Required before including:
 *   define('PAGE_TITLE', 'Dashboard');   // shown in <title> and header
 *   define('ACTIVE_PAGE', 'dashboard');  // matches nav-link active state
 */

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/functions.php';
requireAdmin();

// Run expiration checks + notification generation once per session per hour
if (empty($_SESSION['last_expiry_check']) || (time() - $_SESSION['last_expiry_check']) > 3600) {
    updateExpiredSubscriptions();
    generateExpirationNotifications();
    $_SESSION['last_expiry_check'] = time();
}

$gymName  = getSetting('gym_name',   'Adama Fitness Center');
$gymLogo  = getSetting('gym_logo',   '');
$unread   = (int)getDB()->query("SELECT COUNT(*) FROM notifications WHERE is_read=0")->fetchColumn();

$pageTitle  = defined('PAGE_TITLE')  ? PAGE_TITLE  : 'Admin Panel';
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
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js" defer></script>
</head>
<body>
<div class="app-wrapper">

<!-- Sidebar Overlay (mobile) -->
<div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>

<!-- ===================== SIDEBAR ===================== -->
<aside class="sidebar" id="sidebar">
  <div class="sidebar-brand">
    <div class="brand-icon">
      <?php if ($gymLogo): ?>
        <img src="<?= APP_ROOT ?>/uploads/logos/<?= e($gymLogo) ?>" alt="Logo" style="width:38px;height:38px;object-fit:contain;border-radius:6px;">
      <?php else: ?>
        🏋️
      <?php endif; ?>
    </div>
    <div class="brand-text">
      <h3><?= e($gymName) ?></h3>
      <small><?= e(t('app_subtitle')) ?></small>
    </div>
  </div>

  <nav class="sidebar-nav">
    <div class="nav-section-label"><?= e(t('nav_main')) ?></div>
    <a href="<?= APP_ROOT ?>/admin/dashboard.php" class="nav-link <?= $activePage==='dashboard'?'active':'' ?>">
      <span class="nav-icon">📊</span> <?= e(t('dashboard')) ?>
    </a>

    <div class="nav-section-label"><?= e(t('nav_members')) ?></div>
    <a href="<?= APP_ROOT ?>/admin/members.php" class="nav-link <?= $activePage==='members'?'active':'' ?>">
      <span class="nav-icon">👥</span> <?= e(t('members')) ?>
    </a>
    <a href="<?= APP_ROOT ?>/admin/attendance.php" class="nav-link <?= $activePage==='attendance'?'active':'' ?>">
      <span class="nav-icon">📋</span> <?= e(t('attendance')) ?>
    </a>
    <a href="<?= APP_ROOT ?>/admin/qr-scanner.php" class="nav-link <?= $activePage==='qr_scanner'?'active':'' ?>">
      <span class="nav-icon">📷</span> <?= e(t('qr_scanner')) ?>
    </a>

    <div class="nav-section-label"><?= e(t('nav_finance')) ?></div>
    <a href="<?= APP_ROOT ?>/admin/subscriptions.php" class="nav-link <?= $activePage==='subscriptions'?'active':'' ?>">
      <span class="nav-icon">🔖</span> <?= e(t('subscriptions')) ?>
    </a>
    <a href="<?= APP_ROOT ?>/admin/payments.php" class="nav-link <?= $activePage==='payments'?'active':'' ?>">
      <span class="nav-icon">💳</span> <?= e(t('payments')) ?>
    </a>
    <a href="<?= APP_ROOT ?>/admin/receipts.php" class="nav-link <?= $activePage==='receipts'?'active':'' ?>">
      <span class="nav-icon">🧾</span> <?= e(t('receipts')) ?>
    </a>

    <div class="nav-section-label"><?= e(t('nav_analytics')) ?></div>
    <a href="<?= APP_ROOT ?>/admin/analytics.php" class="nav-link <?= $activePage==='analytics'?'active':'' ?>">
      <span class="nav-icon">📈</span> <?= e(t('analytics')) ?>
    </a>
    <a href="<?= APP_ROOT ?>/admin/reports.php" class="nav-link <?= $activePage==='reports'?'active':'' ?>">
      <span class="nav-icon">📄</span> <?= e(t('reports')) ?>
    </a>

    <div class="nav-section-label"><?= e(t('nav_system')) ?></div>
    <a href="<?= APP_ROOT ?>/admin/notifications.php" class="nav-link <?= $activePage==='notifications'?'active':'' ?>">
      <span class="nav-icon">🔔</span> <?= e(t('notifications')) ?>
      <?php if ($unread > 0): ?>
        <span class="nav-badge"><?= $unread ?></span>
      <?php endif; ?>
    </a>
    <a href="<?= APP_ROOT ?>/admin/settings.php" class="nav-link <?= $activePage==='settings'?'active':'' ?>">
      <span class="nav-icon">⚙️</span> <?= e(t('settings')) ?>
    </a>
  </nav>

  <div class="sidebar-footer">
    <div class="sidebar-user">
      <div class="avatar"><?= strtoupper(substr($_SESSION['user_name'] ?? 'A', 0, 1)) ?></div>
      <div class="user-info">
        <strong><?= e($_SESSION['user_name'] ?? '') ?></strong>
        <small><?= e($_SESSION['user_role'] ?? '') ?></small>
      </div>
    </div>
    <a href="<?= APP_ROOT ?>/logout.php" class="btn btn-secondary btn-sm btn-block">
      🚪 <?= e(t('logout')) ?>
    </a>
  </div>
</aside>

<!-- ===================== MAIN CONTENT ===================== -->
<div class="main-content">

  <!-- Top Header -->
  <header class="top-header">
    <button class="sidebar-toggle" onclick="toggleSidebar()" aria-label="Toggle Menu">☰</button>
    <div class="header-title"><?= e($pageTitle) ?></div>
    <div class="header-actions">
      <div class="lang-switch" title="Language / ቋንቋ">
        <a href="<?= e(langUrl('en')) ?>" class="<?= currentLang()==='en'?'active':'' ?>">EN</a>
        <a href="<?= e(langUrl('am')) ?>" class="<?= currentLang()==='am'?'active':'' ?>">አማ</a>
      </div>
      <button type="button" id="themeToggleBtn" class="header-btn" onclick="toggleTheme()" title="Toggle Bright/Dark Mode">☀️</button>
      <a href="<?= APP_ROOT ?>/admin/notifications.php" class="header-btn" title="<?= e(t('notifications')) ?>">
        🔔
        <?php if ($unread > 0): ?>
          <span class="notif-dot"></span>
        <?php endif; ?>
      </a>
      <a href="<?= APP_ROOT ?>/admin/settings.php" class="header-btn" title="<?= e(t('settings')) ?>">⚙️</a>
    </div>
  </header>

  <!-- Flash Messages -->
  <div style="padding: 0 24px; margin-top: 12px;">
    <?= flashMessage() ?>
  </div>

  <!-- Page Content -->
  <div class="page-content">
