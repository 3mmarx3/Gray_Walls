-- ============================================================================
-- GRAY WALLS — CUSTOM WALL DESIGN SYSTEM DATABASE CHANGES
-- Non-destructive additive schema migration for cart_items and order_items.
-- Preserves 100% of existing tables, columns, indexes, and records.
-- Target MySQL Version: MySQL 8.0+ (utf8mb4_unicode_ci)
-- ============================================================================

-- 1. Extend cart_items to persist full custom wall design metadata & previews
ALTER TABLE `cart_items`
  ADD COLUMN `is_custom_design` TINYINT(1) NOT NULL DEFAULT 0 AFTER `item_type`,
  ADD COLUMN `custom_design_code` VARCHAR(40) NULL DEFAULT NULL AFTER `is_custom_design`,
  ADD COLUMN `custom_design_name` VARCHAR(180) NULL DEFAULT NULL AFTER `custom_design_code`,
  ADD COLUMN `custom_image_path` VARCHAR(255) NULL DEFAULT NULL AFTER `custom_design_name`,
  ADD COLUMN `custom_config_json` TEXT NULL DEFAULT NULL AFTER `custom_image_path`,
  ADD KEY `idx_cart_custom_design` (`is_custom_design`, `custom_design_code`);

-- 2. Extend order_items to persist immutable custom wall design snapshots on orders
ALTER TABLE `order_items`
  ADD COLUMN `is_custom_design` TINYINT(1) NOT NULL DEFAULT 0 AFTER `item_type`,
  ADD COLUMN `custom_design_code` VARCHAR(40) NULL DEFAULT NULL AFTER `is_custom_design`,
  ADD COLUMN `custom_design_name` VARCHAR(180) NULL DEFAULT NULL AFTER `custom_design_code`,
  ADD COLUMN `custom_image_path` VARCHAR(255) NULL DEFAULT NULL AFTER `custom_design_name`,
  ADD COLUMN `safety_margin` TINYINT(1) NOT NULL DEFAULT 1 AFTER `panels`,
  ADD COLUMN `custom_config_json` TEXT NULL DEFAULT NULL AFTER `line_total`,
  ADD COLUMN `item_note` VARCHAR(255) NULL DEFAULT NULL AFTER `custom_config_json`,
  ADD KEY `idx_order_items_custom` (`order_id`, `is_custom_design`);
