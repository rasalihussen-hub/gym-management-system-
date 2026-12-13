<?php
require_once __DIR__ . '/includes/auth.php';
logout();
header('Location: ' . APP_ROOT . '/login.php?logged_out=1');
exit;
