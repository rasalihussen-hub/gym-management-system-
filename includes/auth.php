<?php
/**
 * Authentication & Session helpers
 */

require_once __DIR__ . '/db.php';

// Buffer output so POST handlers after header.php can safely redirect
if (!ob_get_level()) {
    ob_start();
}

// Start session securely
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 86400,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/lang.php';

// ----------------------------------------------------------------
// Session helpers
// ----------------------------------------------------------------
function isLoggedIn(): bool {
    return !empty($_SESSION['user_id']);
}

function isAdmin(): bool {
    return isLoggedIn() && in_array($_SESSION['user_role'] ?? '', ['super_admin', 'admin', 'receptionist'], true);
}

function isSuperAdmin(): bool {
    return isLoggedIn() && $_SESSION['user_role'] === 'super_admin';
}

function isMemberLoggedIn(): bool {
    return !empty($_SESSION['member_id']);
}

function requireAdmin(): void {
    if (!isAdmin()) {
        header('Location: ' . APP_ROOT . '/login.php?error=unauthorized');
        exit;
    }
}

function requireSuperAdmin(): void {
    if (!isSuperAdmin()) {
        header('Location: ' . APP_ROOT . '/admin/dashboard.php?error=permission_denied');
        exit;
    }
}

function requireMember(): void {
    if (!isMemberLoggedIn()) {
        header('Location: ' . APP_ROOT . '/login.php?error=unauthorized');
        exit;
    }
}

function requireLogin(): void {
    if (!isLoggedIn() && !isMemberLoggedIn()) {
        header('Location: ' . APP_ROOT . '/login.php');
        exit;
    }
}

// ----------------------------------------------------------------
// Login / Logout
// ----------------------------------------------------------------
function loginAdmin(array $user): void {
    session_regenerate_id(true);
    $_SESSION['user_id']       = $user['id'];
    $_SESSION['user_username'] = $user['username'];
    $_SESSION['user_name']     = $user['full_name'];
    $_SESSION['user_role']     = $user['role'];
    $_SESSION['user_email']    = $user['email'] ?? '';
    $_SESSION['login_time']    = time();

    // Update last login
    $db = getDB();
    $db->prepare("UPDATE users SET last_login = NOW() WHERE id = ?")
       ->execute([$user['id']]);
}

function loginMember(array $member): void {
    session_regenerate_id(true);
    $_SESSION['member_id']     = $member['id'];
    $_SESSION['member_code']   = $member['member_id'];
    $_SESSION['member_name']   = $member['full_name'];
    $_SESSION['login_time']    = time();
}

function logout(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

// ----------------------------------------------------------------
// App root (auto-detect)
// ----------------------------------------------------------------
if (!defined('APP_ROOT')) {
    $script = str_replace('\\', '/', __DIR__);
    $docroot = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
    $appDir = str_replace('\\', '/', dirname($script));
    $rel = ($docroot !== '' && stripos($appDir, $docroot) === 0)
        ? substr($appDir, strlen($docroot))
        : '/gym-management';
    define('APP_ROOT', rtrim($rel, '/'));
}
