-- Migration 005: Persistent Customer Wishlists Table & Tracking Events
CREATE TABLE IF NOT EXISTS `wishlists` (
  `id` int UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` int UNSIGNED NOT NULL,
  `product_id` int UNSIGNED NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_wishlist_user_product` (`user_id`, `product_id`),
  KEY `idx_wishlist_user` (`user_id`),
  KEY `idx_wishlist_product` (`product_id`),
  CONSTRAINT `fk_wishlists_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_wishlists_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT IGNORE INTO `tracking_events` (`event_name`, `event_category`, `trigger_description`, `destinations`, `is_enabled`) VALUES
('add_to_wishlist', 'ecommerce', 'Dispatched when a customer saves a product to their wishlist', 'gtm,ga4,meta,tiktok,pinterest', 1),
('remove_from_wishlist', 'ecommerce', 'Dispatched when a customer removes a product from their wishlist', 'gtm,ga4', 1),
('view_wishlist', 'ecommerce', 'Dispatched when a customer opens their wishlist page', 'gtm,ga4', 1);
