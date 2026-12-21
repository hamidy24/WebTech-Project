-- =====================================================================
-- BRUTBOX & CO. — Migration 002 (DOWN): Rollback STOREBOY QR Tables
-- Cleanly removes Storeboy QR tables without touching products,
-- variants, orders, customers, or admin tables.
-- =====================================================================

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `storeboy_scan_logs`;
DROP TABLE IF EXISTS `product_qr_codes`;
DROP TABLE IF EXISTS `storeboy_users`;

SET FOREIGN_KEY_CHECKS = 1;
