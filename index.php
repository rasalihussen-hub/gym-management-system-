<?php
// Root index – redirect to login or dashboard
require_once __DIR__ . '/includes/auth.php';
if (isAdmin()) {
    header('Location: ' . APP_ROOT . '/admin/dashboard.php');
} elseif (isMemberLoggedIn()) {
    header('Location: ' . APP_ROOT . '/member/dashboard.php');
} else {
    header('Location: ' . APP_ROOT . '/login.php');
}
exit;
