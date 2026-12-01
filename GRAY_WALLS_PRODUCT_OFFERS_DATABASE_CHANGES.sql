CREATE TABLE IF NOT EXISTS `product_offers` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(180) NOT NULL,
  `description` TEXT NULL DEFAULT NULL,
  `scope_type` ENUM('all','single_product','selected_products','selected_categories') NOT NULL DEFAULT 'all',
  `discount_type` ENUM('percentage','fixed') NOT NULL DEFAULT 'percentage',
  `discount_value` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `min_area_m2` DECIMAL(8,2) NOT NULL DEFAULT 0.00,
  `max_discount_amount` DECIMAL(10,2) NULL DEFAULT NULL,
  `min_order_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `start_date` DATE NULL DEFAULT NULL,
  `end_date` DATE NULL DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `applied_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_po_active_dates` (`is_active`, `start_date`, `end_date`),
  KEY `idx_po_scope` (`scope_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `product_offer_products` (
  `offer_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`offer_id`, `product_id`),
  KEY `idx_pop_product` (`product_id`),
  CONSTRAINT `fk_pop_offer` FOREIGN KEY (`offer_id`) REFERENCES `product_offers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pop_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `product_offer_categories` (
  `offer_id` INT UNSIGNED NOT NULL,
  `category_id` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`offer_id`, `category_id`),
  KEY `idx_poc_category` (`category_id`),
  CONSTRAINT `fk_poc_offer` FOREIGN KEY (`offer_id`) REFERENCES `product_offers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_poc_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `orders`
  ADD COLUMN `offer_discount_total` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `install_total`;

ALTER TABLE `order_items`
  ADD COLUMN `original_subtotal` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `unit_price`,
  ADD COLUMN `offer_id` INT UNSIGNED NULL DEFAULT NULL AFTER `original_subtotal`,
  ADD COLUMN `offer_name` VARCHAR(180) NULL DEFAULT NULL AFTER `offer_id`,
  ADD COLUMN `offer_discount_type` VARCHAR(20) NULL DEFAULT NULL AFTER `offer_name`,
  ADD COLUMN `offer_discount_value` DECIMAL(10,2) NULL DEFAULT NULL AFTER `offer_discount_type`,
  ADD COLUMN `offer_discount_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `offer_discount_value`,
  ADD KEY `idx_oi_offer` (`offer_id`);
