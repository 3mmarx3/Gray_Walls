ALTER TABLE `coupons`
  ADD COLUMN `min_order_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `discount_type`;
