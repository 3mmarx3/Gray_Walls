-- Migration 003: Tracking & Pixel Management Infrastructure
CREATE TABLE IF NOT EXISTS `tracking_integrations` (
  `id` int UNSIGNED NOT NULL AUTO_INCREMENT,
  `integration_key` varchar(50) NOT NULL,
  `name` varchar(120) NOT NULL,
  `category` varchar(50) NOT NULL DEFAULT 'pixel',
  `tracking_id` varchar(180) DEFAULT '',
  `api_token` text,
  `extra_config` text,
  `is_enabled` tinyint(1) NOT NULL DEFAULT '0',
  `is_configured` tinyint(1) NOT NULL DEFAULT '0',
  `status` varchar(40) NOT NULL DEFAULT 'not_configured',
  `last_tested_at` timestamp NULL DEFAULT NULL,
  `last_test_result` text,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_integration_key` (`integration_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `tracking_settings` (
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text,
  `is_secret` tinyint(1) NOT NULL DEFAULT '0',
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `tracking_events` (
  `id` int UNSIGNED NOT NULL AUTO_INCREMENT,
  `event_name` varchar(80) NOT NULL,
  `event_category` varchar(60) NOT NULL DEFAULT 'ecommerce',
  `trigger_description` varchar(255) NOT NULL DEFAULT '',
  `destinations` varchar(255) NOT NULL DEFAULT 'gtm,ga4,meta,tiktok',
  `is_enabled` tinyint(1) NOT NULL DEFAULT '1',
  `last_triggered_at` timestamp NULL DEFAULT NULL,
  `trigger_count` int UNSIGNED NOT NULL DEFAULT '0',
  `diagnostic_status` varchar(40) NOT NULL DEFAULT 'ready',
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_event_name` (`event_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `tracking_events_log` (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `event_id` varchar(80) NOT NULL,
  `event_name` varchar(80) NOT NULL,
  `source` varchar(20) NOT NULL DEFAULT 'browser',
  `platform` varchar(40) NOT NULL DEFAULT 'datalayer',
  `page_url` varchar(500) DEFAULT NULL,
  `order_id` int UNSIGNED DEFAULT NULL,
  `order_number` varchar(60) DEFAULT NULL,
  `event_value` decimal(12,2) DEFAULT NULL,
  `currency` varchar(10) NOT NULL DEFAULT 'EGP',
  `payload_json` text,
  `delivery_status` varchar(30) NOT NULL DEFAULT 'recorded',
  `http_status` smallint UNSIGNED DEFAULT NULL,
  `error_message` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tel_event` (`event_name`, `created_at`),
  KEY `idx_tel_order` (`order_id`),
  KEY `idx_tel_status` (`delivery_status`, `created_at`),
  KEY `idx_tel_event_id` (`event_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `tracking_logs` (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `integration_key` varchar(50) NOT NULL DEFAULT 'system',
  `event_name` varchar(80) DEFAULT NULL,
  `error_type` varchar(80) NOT NULL DEFAULT 'diagnostic',
  `severity` varchar(20) NOT NULL DEFAULT 'info',
  `message` text NOT NULL,
  `diagnostic_json` text,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tlogs_int` (`integration_key`, `created_at`),
  KEY `idx_tlogs_sev` (`severity`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT IGNORE INTO `tracking_integrations` (`integration_key`, `name`, `category`, `is_enabled`, `is_configured`, `status`) VALUES
('gtm', 'Google Tag Manager', 'tag_manager', 0, 0, 'not_configured'),
('ga4', 'Google Analytics 4', 'analytics', 0, 0, 'not_configured'),
('meta', 'Meta Pixel & Conversions API', 'advertising', 0, 0, 'not_configured'),
('tiktok', 'TikTok Pixel & Events API', 'advertising', 0, 0, 'not_configured'),
('google_ads', 'Google Ads Conversion Tracking', 'advertising', 0, 0, 'not_configured'),
('pinterest', 'Pinterest Tag', 'advertising', 0, 0, 'not_configured'),
('custom_scripts', 'Custom Tracking Scripts', 'custom', 0, 0, 'not_configured'),
('gsc', 'Google Search Console', 'verification', 0, 0, 'not_configured'),
('server_side', 'Server-Side Tracking Engine', 'server', 0, 0, 'not_configured');

INSERT IGNORE INTO `tracking_events` (`event_name`, `event_category`, `trigger_description`, `destinations`, `is_enabled`) VALUES
('page_view', 'navigation', 'Dispatched on every public storefront page load', 'gtm,ga4,meta,tiktok,pinterest', 1),
('view_item_list', 'ecommerce', 'Dispatched on products, categories, and search listing pages', 'gtm,ga4,meta,tiktok', 1),
('select_item', 'ecommerce', 'Dispatched when a user clicks a product card', 'gtm,ga4', 1),
('view_item', 'ecommerce', 'Dispatched on product detail page view', 'gtm,ga4,meta,tiktok,pinterest', 1),
('search', 'engagement', 'Dispatched when a user executes a storefront search', 'gtm,ga4,meta,tiktok,pinterest', 1),
('add_to_cart', 'ecommerce', 'Dispatched when an item is added to the cart', 'gtm,ga4,meta,tiktok,pinterest', 1),
('remove_from_cart', 'ecommerce', 'Dispatched when an item is removed from the cart', 'gtm,ga4', 1),
('begin_checkout', 'ecommerce', 'Dispatched when a user opens the checkout page', 'gtm,ga4,meta,tiktok,pinterest', 1),
('add_payment_info', 'ecommerce', 'Dispatched when a user selects a payment method at checkout', 'gtm,ga4,meta,tiktok', 1),
('purchase', 'conversion', 'Dispatched ONLY after verified order confirmation on order receipt', 'gtm,ga4,meta,tiktok,google_ads,pinterest', 1),
('generate_lead', 'lead', 'Dispatched on customization request or contact form submission', 'gtm,ga4,meta,tiktok,google_ads,pinterest', 1),
('form_submit', 'lead', 'Dispatched on newsletter or inquiry form submission', 'gtm,ga4,meta,tiktok', 1),
('sign_up', 'account', 'Dispatched on successful customer registration', 'gtm,ga4,meta,tiktok', 1),
('login', 'account', 'Dispatched on successful customer login', 'gtm,ga4', 1),
('click_whatsapp', 'engagement', 'Dispatched when a user clicks a WhatsApp support or order link', 'gtm,ga4,meta,tiktok,google_ads', 1);
