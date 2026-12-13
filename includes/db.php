<?php
/**
 * Database Connection – PDO
 * Gym Management System – Adama, Ethiopia
 */

define('DB_HOST', 'localhost');
define('DB_PORT', '3306');
define('DB_NAME', 'gym_management');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

define('APP_TIMEZONE', 'Africa/Addis_Ababa');
define('APP_CURRENCY', 'ETB');
define('APP_VERSION', '1.0.0');

// Set timezone
date_default_timezone_set(APP_TIMEZONE);

function getDB(): PDO {
    static $pdo = null;
    if ($pdo !== null) return $pdo;

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        DB_HOST, DB_PORT, DB_NAME, DB_CHARSET
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone='+03:00'",
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    } catch (PDOException $e) {
        // Show a friendly error – never expose credentials
        die(json_encode([
            'success' => false,
            'message' => 'Database connection failed. Please check your XAMPP MySQL service.',
            'error'   => $e->getMessage()
        ]));
    }
    return $pdo;
}
