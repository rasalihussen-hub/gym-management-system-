-- ============================================================
--  GYM MANAGEMENT SYSTEM – ADAMA, ETHIOPIA
--  Complete MySQL Database Schema
--  Timezone: Africa/Addis_Ababa (UTC+3)
--  Currency: Ethiopian Birr (ETB)
-- ============================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+03:00";

-- Drop and re-create database
DROP DATABASE IF EXISTS `gym_management`;
CREATE DATABASE `gym_management`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `gym_management`;

-- ============================================================
-- 1. USERS  (admin + receptionist accounts)
-- ============================================================
CREATE TABLE `users` (
  `id`           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `username`     VARCHAR(50)  NOT NULL UNIQUE,
  `password`     VARCHAR(255) NOT NULL,
  `full_name`    VARCHAR(100) NOT NULL,
  `email`        VARCHAR(150) UNIQUE,
  `phone`        VARCHAR(20),
  `role`         ENUM('super_admin','admin','receptionist') NOT NULL DEFAULT 'admin',
  `avatar`       VARCHAR(255) DEFAULT NULL,
  `is_active`    TINYINT(1)  NOT NULL DEFAULT 1,
  `last_login`   DATETIME    DEFAULT NULL,
  `created_at`   DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_role` (`role`),
  INDEX `idx_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 2. MEMBERS
-- ============================================================
CREATE TABLE `members` (
  `id`              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `member_id`       VARCHAR(20)  NOT NULL UNIQUE COMMENT 'e.g. GYM-00001',
  `full_name`       VARCHAR(100) NOT NULL,
  `gender`          ENUM('male','female','other') DEFAULT NULL,
  `phone`           VARCHAR(20)  NOT NULL,
  `password`        VARCHAR(255) DEFAULT NULL,
  `email`           VARCHAR(150) DEFAULT NULL,
  `address`         TEXT         DEFAULT NULL,
  `profile_picture` VARCHAR(255) DEFAULT NULL,
  `date_of_birth`   DATE         DEFAULT NULL,
  `emergency_contact` VARCHAR(100) DEFAULT NULL,
  `emergency_phone`   VARCHAR(20)  DEFAULT NULL,
  `notes`           TEXT         DEFAULT NULL,
  `status`          ENUM('active','expired','suspended','inactive') NOT NULL DEFAULT 'inactive',
  `qr_code`         VARCHAR(255) DEFAULT NULL COMMENT 'Path to QR code image',
  `registered_by`   INT UNSIGNED DEFAULT NULL,
  `registered_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`registered_by`) REFERENCES `users`(`id`) ON DELETE SET NULL,
  INDEX `idx_member_id`  (`member_id`),
  INDEX `idx_phone`      (`phone`),
  INDEX `idx_status`     (`status`),
  INDEX `idx_full_name`  (`full_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 3. SUBSCRIPTION PLANS
-- ============================================================
CREATE TABLE `subscription_plans` (
  `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `plan_name`   VARCHAR(100) NOT NULL,
  `plan_type`   ENUM('daily','monthly','annual') NOT NULL UNIQUE,
  `duration_days` INT UNSIGNED NOT NULL COMMENT '1, 30, 365',
  `price`       DECIMAL(10,2) NOT NULL,
  `description` TEXT DEFAULT NULL,
  `is_active`   TINYINT(1) NOT NULL DEFAULT 1,
  `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_plan_type` (`plan_type`),
  INDEX `idx_active`    (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 4. SUBSCRIPTIONS
-- ============================================================
CREATE TABLE `subscriptions` (
  `id`             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `member_id`      INT UNSIGNED NOT NULL,
  `plan_id`        INT UNSIGNED NOT NULL,
  `start_date`     DATE         NOT NULL,
  `end_date`       DATE         NOT NULL,
  `amount_paid`    DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `status`         ENUM('active','expired','cancelled','pending') NOT NULL DEFAULT 'pending',
  `renewed_from`   INT UNSIGNED DEFAULT NULL COMMENT 'Previous subscription ID if renewal',
  `notes`          TEXT DEFAULT NULL,
  `created_by`     INT UNSIGNED DEFAULT NULL,
  `created_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`member_id`)    REFERENCES `members`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`plan_id`)      REFERENCES `subscription_plans`(`id`) ON DELETE RESTRICT,
  FOREIGN KEY (`created_by`)   REFERENCES `users`(`id`) ON DELETE SET NULL,
  FOREIGN KEY (`renewed_from`) REFERENCES `subscriptions`(`id`) ON DELETE SET NULL,
  INDEX `idx_member`     (`member_id`),
  INDEX `idx_plan`       (`plan_id`),
  INDEX `idx_status`     (`status`),
  INDEX `idx_end_date`   (`end_date`),
  INDEX `idx_start_date` (`start_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 5. PAYMENTS
-- ============================================================
CREATE TABLE `payments` (
  `id`               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `transaction_id`   VARCHAR(50)  NOT NULL UNIQUE COMMENT 'e.g. TXN-20241125-00001',
  `member_id`        INT UNSIGNED NOT NULL,
  `subscription_id`  INT UNSIGNED DEFAULT NULL,
  `plan_id`          INT UNSIGNED DEFAULT NULL,
  `amount`           DECIMAL(10,2) NOT NULL,
  `payment_method`   ENUM('cash','telebirr','cbe_birr','bank_transfer','other') NOT NULL DEFAULT 'cash',
  `payment_status`   ENUM('confirmed','pending','cancelled','refunded') NOT NULL DEFAULT 'pending',
  `payment_date`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `reference_number` VARCHAR(100) DEFAULT NULL COMMENT 'Bank/Telebirr reference',
  `notes`            TEXT         DEFAULT NULL,
  `received_by`      INT UNSIGNED DEFAULT NULL,
  `created_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`member_id`)       REFERENCES `members`(`id`) ON DELETE RESTRICT,
  FOREIGN KEY (`subscription_id`) REFERENCES `subscriptions`(`id`) ON DELETE SET NULL,
  FOREIGN KEY (`plan_id`)         REFERENCES `subscription_plans`(`id`) ON DELETE SET NULL,
  FOREIGN KEY (`received_by`)     REFERENCES `users`(`id`) ON DELETE SET NULL,
  INDEX `idx_member`       (`member_id`),
  INDEX `idx_status`       (`payment_status`),
  INDEX `idx_payment_date` (`payment_date`),
  INDEX `idx_method`       (`payment_method`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 6. RECEIPTS
-- ============================================================
CREATE TABLE `receipts` (
  `id`             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `receipt_number` VARCHAR(50)  NOT NULL UNIQUE COMMENT 'e.g. RCP-20241125-00001',
  `payment_id`     INT UNSIGNED NOT NULL,
  `member_id`      INT UNSIGNED NOT NULL,
  `issued_by`      INT UNSIGNED DEFAULT NULL,
  `issued_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `notes`          TEXT         DEFAULT NULL,
  FOREIGN KEY (`payment_id`) REFERENCES `payments`(`id`) ON DELETE RESTRICT,
  FOREIGN KEY (`member_id`)  REFERENCES `members`(`id`) ON DELETE RESTRICT,
  FOREIGN KEY (`issued_by`)  REFERENCES `users`(`id`) ON DELETE SET NULL,
  INDEX `idx_payment`  (`payment_id`),
  INDEX `idx_member`   (`member_id`),
  INDEX `idx_issued_at`(`issued_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 7. ATTENDANCE
-- ============================================================
CREATE TABLE `attendance` (
  `id`           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `member_id`    INT UNSIGNED NOT NULL,
  `check_in`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `check_out`    DATETIME     DEFAULT NULL,
  `method`       ENUM('qr_scan','manual','admin') NOT NULL DEFAULT 'manual',
  `notes`        TEXT         DEFAULT NULL,
  `recorded_by`  INT UNSIGNED DEFAULT NULL,
  FOREIGN KEY (`member_id`)   REFERENCES `members`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`recorded_by`) REFERENCES `users`(`id`) ON DELETE SET NULL,
  INDEX `idx_member`   (`member_id`),
  INDEX `idx_check_in` (`check_in`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 8. NOTIFICATIONS
-- ============================================================
CREATE TABLE `notifications` (
  `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `type`        ENUM(
                  'member_registered',
                  'subscription_expiring_7',
                  'subscription_expiring_3',
                  'subscription_expiring_today',
                  'subscription_expired',
                  'payment_received',
                  'daily_summary',
                  'system'
                ) NOT NULL,
  `title`       VARCHAR(255) NOT NULL,
  `message`     TEXT         NOT NULL,
  `member_id`   INT UNSIGNED DEFAULT NULL,
  `reference_id`INT UNSIGNED DEFAULT NULL COMMENT 'Related record ID',
  `is_read`     TINYINT(1)  NOT NULL DEFAULT 0,
  `created_at`  DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`member_id`) REFERENCES `members`(`id`) ON DELETE SET NULL,
  INDEX `idx_is_read`   (`is_read`),
  INDEX `idx_type`      (`type`),
  INDEX `idx_created`   (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 9. GYM SETTINGS
-- ============================================================
CREATE TABLE `gym_settings` (
  `id`         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `setting_key`VARCHAR(100) NOT NULL UNIQUE,
  `setting_value` TEXT      DEFAULT NULL,
  `updated_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 10. ANNOUNCEMENTS
-- ============================================================
CREATE TABLE `announcements` (
  `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `title`       VARCHAR(255) NOT NULL,
  `content`     TEXT         NOT NULL,
  `target`      ENUM('all','members','admins') NOT NULL DEFAULT 'all',
  `is_active`   TINYINT(1)  NOT NULL DEFAULT 1,
  `created_by`  INT UNSIGNED DEFAULT NULL,
  `created_at`  DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `expires_at`  DATETIME    DEFAULT NULL,
  FOREIGN KEY (`created_by`) REFERENCES `users`(`id`) ON DELETE SET NULL,
  INDEX `idx_target`  (`target`),
  INDEX `idx_active`  (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 11. ACTIVITY LOGS
-- ============================================================
CREATE TABLE `activity_logs` (
  `id`          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `user_id`     INT UNSIGNED DEFAULT NULL,
  `action`      VARCHAR(100) NOT NULL,
  `description` TEXT         DEFAULT NULL,
  `ip_address`  VARCHAR(45)  DEFAULT NULL,
  `user_agent`  VARCHAR(500) DEFAULT NULL,
  `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL,
  INDEX `idx_user`    (`user_id`),
  INDEX `idx_action`  (`action`),
  INDEX `idx_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- SEED DATA
-- ============================================================

-- Default Admin (password: Admin@1234)
INSERT INTO `users` (`username`,`password`,`full_name`,`email`,`phone`,`role`) VALUES
('admin',
 '$2y$10$vwcyakD2XWr.HANg4QuBXOUgp2jeIspTXxzP13mfB2t9.d5AQvbi2',
 'System Administrator',
 'admin@adamagym.com',
 '+251912345678',
 'super_admin');

-- Subscription Plans
INSERT INTO `subscription_plans` (`plan_name`,`plan_type`,`duration_days`,`price`,`description`) VALUES
('Daily Pass',   'daily',   1,    50.00, 'Single day gym access'),
('Monthly Plan', 'monthly', 30,  600.00, 'Full month unlimited access'),
('Annual Plan',  'annual',  365, 6000.00,'Full year unlimited access – best value');

-- Gym Settings
INSERT INTO `gym_settings` (`setting_key`, `setting_value`) VALUES
('gym_name',           'Adama Fitness Center'),
('gym_tagline',        'Stronger Every Day'),
('gym_address',        'Adama (Nazret), Oromia, Ethiopia'),
('gym_phone',          '+251912345678'),
('gym_email',          'info@adamagym.com'),
('gym_logo',           ''),
('timezone',           'Africa/Addis_Ababa'),
('currency',           'ETB'),
('currency_symbol',    'ETB'),
('daily_price',        '50'),
('monthly_price',      '600'),
('annual_price',       '6000'),
('alert_days_7',       '1'),
('alert_days_3',       '1'),
('alert_days_today',   '1'),
('member_id_prefix',   'GYM-'),
('receipt_prefix',     'RCP-'),
('transaction_prefix', 'TXN-'),
('max_daily_checkin',  '1'),
('footer_text',        'Thank you for choosing Adama Fitness Center!'),
('established_year',   '2024');

-- ============================================================
-- STORED PROCEDURE: Update expired subscriptions
-- ============================================================
DELIMITER //
CREATE PROCEDURE `update_expired_subscriptions`()
BEGIN
    -- Mark subscriptions as expired
    UPDATE `subscriptions`
    SET `status` = 'expired'
    WHERE `status` = 'active'
      AND `end_date` < CURDATE();

    -- Update member status to expired where their active subscription ended
    UPDATE `members` m
    SET m.`status` = 'expired'
    WHERE m.`status` = 'active'
      AND NOT EXISTS (
          SELECT 1 FROM `subscriptions` s
          WHERE s.`member_id` = m.`id`
            AND s.`status` = 'active'
            AND s.`end_date` >= CURDATE()
      );
END //
DELIMITER ;

-- ============================================================
-- VIEW: Active members with subscription info
-- ============================================================
CREATE VIEW `v_active_members` AS
SELECT
    m.id,
    m.member_id,
    m.full_name,
    m.phone,
    m.email,
    m.status,
    s.start_date,
    s.end_date,
    DATEDIFF(s.end_date, CURDATE()) AS days_remaining,
    sp.plan_name,
    sp.plan_type
FROM members m
LEFT JOIN subscriptions s ON s.member_id = m.id
    AND s.status = 'active'
    AND s.end_date >= CURDATE()
LEFT JOIN subscription_plans sp ON sp.id = s.plan_id
WHERE m.status = 'active';

-- ============================================================
-- VIEW: Revenue summary
-- ============================================================
CREATE VIEW `v_revenue_summary` AS
SELECT
    DATE(payment_date) AS pay_date,
    SUM(amount)        AS daily_total,
    COUNT(*)           AS payment_count
FROM payments
WHERE payment_status = 'confirmed'
GROUP BY DATE(payment_date);
