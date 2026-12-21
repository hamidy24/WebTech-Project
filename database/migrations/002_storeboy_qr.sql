-- =====================================================================
-- BRUTBOX & CO. — Migration 002 (UP): STOREBOY QR Inventory System
-- Non-destructive & idempotent: preserves all existing products,
-- variants, orders, users, and admin tables untouched.
-- Run via MySQL CLI / phpMyAdmin on brutbox_db.
-- =====================================================================

SET NAMES utf8mb4;

-- 1. Storeboy employee accounts (strictly read-only role, Admin-managed)
CREATE TABLE IF NOT EXISTS `storeboy_users` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `storeboy_code` VARCHAR(32) NOT NULL UNIQUE,
  `full_name` VARCHAR(120) NOT NULL,
  `pin_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('storeboy') NOT NULL DEFAULT 'storeboy',
  `status` ENUM('active','disabled') NOT NULL DEFAULT 'active',
  `token_version` INT UNSIGNED NOT NULL DEFAULT 1,
  `failed_attempts` INT UNSIGNED NOT NULL DEFAULT 0,
  `locked_until` DATETIME NULL,
  `last_login_at` DATETIME NULL,
  `created_by` VARCHAR(80) NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX `idx_sb_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Variant-level QR codes mapped 1:1 to active variants (history preserved on revoke)
CREATE TABLE IF NOT EXISTS `product_qr_codes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `variant_id` BIGINT UNSIGNED NOT NULL,
  `qr_identifier` VARCHAR(40) NOT NULL UNIQUE,
  `status` ENUM('active','revoked') NOT NULL DEFAULT 'active',
  `created_by` VARCHAR(80) NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `revoked_at` DATETIME NULL,
  CONSTRAINT `fk_pqr_variant` FOREIGN KEY (`variant_id`) REFERENCES `product_variants`(`id`) ON DELETE CASCADE,
  INDEX `idx_pqr_variant_status` (`variant_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Storeboy scan & lookup audit log
CREATE TABLE IF NOT EXISTS `storeboy_scan_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `storeboy_id` BIGINT UNSIGNED NOT NULL,
  `qr_code_id` BIGINT UNSIGNED NULL,
  `variant_id` BIGINT UNSIGNED NULL,
  `lookup_code` VARCHAR(64) NOT NULL,
  `lookup_method` ENUM('manual','camera') NOT NULL DEFAULT 'manual',
  `outcome` ENUM('found','out_of_stock','revoked','inactive','not_found','rate_limited') NOT NULL,
  `ip_address` VARCHAR(45) NOT NULL DEFAULT '',
  `scanned_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_sbl_storeboy` FOREIGN KEY (`storeboy_id`) REFERENCES `storeboy_users`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sbl_qr` FOREIGN KEY (`qr_code_id`) REFERENCES `product_qr_codes`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_sbl_variant` FOREIGN KEY (`variant_id`) REFERENCES `product_variants`(`id`) ON DELETE SET NULL,
  INDEX `idx_sbl_sb_date` (`storeboy_id`, `scanned_at`),
  INDEX `idx_sbl_var_date` (`variant_id`, `scanned_at`),
  INDEX `idx_sbl_date` (`scanned_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
