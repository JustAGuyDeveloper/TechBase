-- ============================================================
-- БД проекта: учёт бытовой техники и контроль гарантийных сроков
-- Импорт: phpMyAdmin → вкладка «Импорт» → выбрать этот файл
-- ============================================================
SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS `appliance_warranty`
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE `appliance_warranty`;

-- 1. Пользователи (аутентификация и роли)
CREATE TABLE IF NOT EXISTS `users` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username`      VARCHAR(50)  NOT NULL,
  `email`         VARCHAR(100) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role`          ENUM('user','admin') NOT NULL DEFAULT 'user',
  `created_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_username` (`username`),
  UNIQUE KEY `uq_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Бытовая техника (владелец → users, каскадное удаление)
CREATE TABLE IF NOT EXISTS `appliances` (
  `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`           INT UNSIGNED NOT NULL,
  `brand`             VARCHAR(100) NOT NULL,
  `model`             VARCHAR(100) NOT NULL,
  `category`          VARCHAR(50)  NOT NULL,
  `purchase_date`     DATE NOT NULL,
  `warranty_months`   SMALLINT UNSIGNED NOT NULL DEFAULT 12,
  `warranty_end_date` DATE NOT NULL,
  `store`             VARCHAR(150) DEFAULT NULL,
  `created_at`        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_end` (`warranty_end_date`),
  CONSTRAINT `fk_appliances_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Электронные чеки (привязка к технике, каскадное удаление)
CREATE TABLE IF NOT EXISTS `receipts` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `appliance_id`  INT UNSIGNED NOT NULL,
  `file_path`     VARCHAR(255) NOT NULL,
  `original_name` VARCHAR(255) NOT NULL,
  `file_type`     VARCHAR(50)  NOT NULL,
  `file_size`     INT UNSIGNED NOT NULL,
  `uploaded_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_appliance` (`appliance_id`),
  CONSTRAINT `fk_receipts_appliance`
    FOREIGN KEY (`appliance_id`) REFERENCES `appliances` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Результаты распознавания чеков (OCR), 1:1 к receipts
CREATE TABLE IF NOT EXISTS `receipt_ocr` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `receipt_id`      INT UNSIGNED NOT NULL,
  `status`          ENUM('pending','done','failed','unsupported') NOT NULL DEFAULT 'pending',
  `raw_text`        MEDIUMTEXT,
  `brand`           VARCHAR(100) DEFAULT NULL,
  `model`           VARCHAR(150) DEFAULT NULL,
  `store`           VARCHAR(100) DEFAULT NULL,
  `warranty_months` SMALLINT UNSIGNED DEFAULT NULL,
  `engine`          VARCHAR(50)  DEFAULT NULL,
  `error`           VARCHAR(255) DEFAULT NULL,
  `processed_at`    DATETIME DEFAULT NULL,
  `created_at`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_receipt` (`receipt_id`),
  CONSTRAINT `fk_ocr_receipt`
    FOREIGN KEY (`receipt_id`) REFERENCES `receipts` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Статус гарантии — вычисляемое представление (VIEW)
CREATE OR REPLACE VIEW `warranty_status` AS
SELECT
  a.`id` AS `appliance_id`,
  CASE
    WHEN a.`warranty_end_date` < CURDATE() THEN 'истекла'
    WHEN DATEDIFF(a.`warranty_end_date`, CURDATE()) <= 30 THEN 'истекает'
    ELSE 'активна'
  END AS `status`,
  DATEDIFF(a.`warranty_end_date`, CURDATE()) AS `days_left`
FROM `appliances` a;

-- Администратор создаётся скриптом install.php (admin / admin123).
-- UPDATE users SET role='admin' WHERE username='ваш_логин';