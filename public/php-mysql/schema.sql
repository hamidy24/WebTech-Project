-- =====================================================================
-- BRUTBOX & CO. — MySQL 8 / MariaDB Relational Database Schema
-- Import via phpMyAdmin or: mysql -u root -p brutbox_db < schema.sql
-- =====================================================================

CREATE TABLE IF NOT EXISTS `categories` (
  `slug` VARCHAR(80) NOT NULL PRIMARY KEY,
  `name` VARCHAR(120) NOT NULL,
  `sizes_json` LONGTEXT NOT NULL,
  `image` TEXT NOT NULL,
  `description` TEXT NOT NULL,
  `is_custom` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` VARCHAR(40) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `custom_colors` (
  `name` VARCHAR(80) NOT NULL PRIMARY KEY,
  `hex` VARCHAR(16) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `products` (
  `id` VARCHAR(80) NOT NULL PRIMARY KEY,
  `name` VARCHAR(180) NOT NULL,
  `category` VARCHAR(80) NOT NULL,
  `category_name` VARCHAR(120) NOT NULL DEFAULT '',
  `description` TEXT NOT NULL,
  `price` INT NOT NULL,
  `original_price` INT NULL,
  `badge` VARCHAR(40) NULL,
  `colors_json` LONGTEXT NOT NULL,
  `colors_hex_json` LONGTEXT NOT NULL,
  `sizes_json` LONGTEXT NOT NULL,
  `specs_json` LONGTEXT NOT NULL,
  `stock_json` LONGTEXT NOT NULL,
  `collections_json` LONGTEXT NULL,
  `variants_json` LONGTEXT NULL,
  `tags_json` LONGTEXT NULL,
  `sku_prefix` VARCHAR(32) NOT NULL DEFAULT '',
  `cost_price` INT NULL,
  `image` LONGTEXT NOT NULL,
  `images_json` LONGTEXT NOT NULL,
  `color_images_json` LONGTEXT NOT NULL,
  `photo_count` INT NOT NULL DEFAULT 0,
  `rating` DECIMAL(3,1) NOT NULL DEFAULT 4.8,
  `review_count` INT NOT NULL DEFAULT 0,
  `hidden` TINYINT(1) NOT NULL DEFAULT 0,
  `source` VARCHAR(24) NOT NULL DEFAULT 'seed',
  `created_at` VARCHAR(40) NOT NULL,
  INDEX `idx_products_category` (`category`),
  INDEX `idx_products_hidden` (`hidden`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `size_groups` (
  `slug` VARCHAR(80) NOT NULL PRIMARY KEY,
  `name` VARCHAR(120) NOT NULL,
  `sizes_json` LONGTEXT NOT NULL,
  `unit` VARCHAR(40) NOT NULL DEFAULT 'Standard',
  `is_custom` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` VARCHAR(40) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `attribute_definitions` (
  `id` VARCHAR(80) NOT NULL PRIMARY KEY,
  `category_slug` VARCHAR(80) NOT NULL DEFAULT 'all',
  `label` VARCHAR(120) NOT NULL,
  `input_type` VARCHAR(24) NOT NULL DEFAULT 'text',
  `options_json` LONGTEXT NOT NULL,
  `placeholder` VARCHAR(180) NOT NULL DEFAULT '',
  `is_custom` TINYINT(1) NOT NULL DEFAULT 0,
  `sort_order` INT NOT NULL DEFAULT 0,
  INDEX `idx_attr_category` (`category_slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `collections` (
  `slug` VARCHAR(80) NOT NULL PRIMARY KEY,
  `name` VARCHAR(120) NOT NULL,
  `description` VARCHAR(255) NOT NULL DEFAULT '',
  `enabled` TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `product_drafts` (
  `id` VARCHAR(80) NOT NULL PRIMARY KEY,
  `name` VARCHAR(180) NOT NULL,
  `category` VARCHAR(80) NOT NULL DEFAULT '',
  `payload_json` LONGTEXT NOT NULL,
  `updated_at` VARCHAR(40) NOT NULL,
  `created_at` VARCHAR(40) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `users` (
  `id` VARCHAR(80) NOT NULL PRIMARY KEY,
  `name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(180) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `phone` VARCHAR(40) NOT NULL DEFAULT '',
  `addresses_json` LONGTEXT NOT NULL,
  `wishlist_json` LONGTEXT NOT NULL,
  `created_at` VARCHAR(40) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `orders` (
  `id` VARCHAR(80) NOT NULL PRIMARY KEY,
  `tracking` VARCHAR(40) NOT NULL UNIQUE,
  `user_id` VARCHAR(80) NULL,
  `customer` VARCHAR(120) NOT NULL,
  `email` VARCHAR(180) NOT NULL DEFAULT '',
  `phone` VARCHAR(40) NOT NULL,
  `district` VARCHAR(80) NOT NULL DEFAULT '',
  `address` TEXT NOT NULL,
  `method` VARCHAR(24) NOT NULL DEFAULT 'COD',
  `items_json` LONGTEXT NOT NULL,
  `totals_json` LONGTEXT NOT NULL,
  `total` INT NOT NULL,
  `status` VARCHAR(24) NOT NULL DEFAULT 'placed',
  `courier` VARCHAR(80) NULL,
  `events_json` LONGTEXT NOT NULL,
  `payment_status` VARCHAR(60) NOT NULL DEFAULT 'DEMO · NOT CHARGED',
  `source` VARCHAR(24) NOT NULL DEFAULT 'storefront',
  `created_at` VARCHAR(40) NOT NULL,
  INDEX `idx_orders_user` (`user_id`),
  INDEX `idx_orders_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `reviews` (
  `id` VARCHAR(80) NOT NULL PRIMARY KEY,
  `product_id` VARCHAR(80) NOT NULL,
  `author` VARCHAR(120) NOT NULL,
  `rating` TINYINT NOT NULL,
  `title` VARCHAR(180) NOT NULL,
  `body` TEXT NOT NULL,
  `status` VARCHAR(24) NOT NULL DEFAULT 'approved',
  `source` VARCHAR(24) NOT NULL DEFAULT 'seed',
  `created_at` VARCHAR(40) NOT NULL,
  INDEX `idx_reviews_product` (`product_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `coupons` (
  `code` VARCHAR(40) NOT NULL PRIMARY KEY,
  `type` VARCHAR(24) NOT NULL,
  `value` INT NOT NULL,
  `min_spend` INT NOT NULL DEFAULT 0,
  `enabled` TINYINT(1) NOT NULL DEFAULT 1,
  `description` VARCHAR(255) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `messages` (
  `id` VARCHAR(80) NOT NULL PRIMARY KEY,
  `name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(180) NOT NULL,
  `topic` VARCHAR(80) NOT NULL DEFAULT 'General',
  `message` TEXT NOT NULL,
  `status` VARCHAR(24) NOT NULL DEFAULT 'open',
  `created_at` VARCHAR(40) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `activity_log` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `type` VARCHAR(40) NOT NULL,
  `message` TEXT NOT NULL,
  `created_at` VARCHAR(40) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `admin_users` (
  `id` VARCHAR(80) NOT NULL PRIMARY KEY,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` VARCHAR(32) NOT NULL DEFAULT 'admin',
  `created_at` VARCHAR(40) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `admin_sessions` (
  `token_hash` VARCHAR(64) NOT NULL PRIMARY KEY,
  `admin_id` VARCHAR(80) NOT NULL,
  `started_at` BIGINT UNSIGNED NOT NULL,
  `last_seen` BIGINT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `user_sessions` (
  `token_hash` VARCHAR(64) NOT NULL PRIMARY KEY,
  `user_id` VARCHAR(80) NOT NULL,
  `created_at` BIGINT UNSIGNED NOT NULL,
  `expires_at` BIGINT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `meta` (
  `k` VARCHAR(80) NOT NULL PRIMARY KEY,
  `v` TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
