-- Migration 004: Manageable Promotional Announcement Bar with Scheduling
CREATE TABLE IF NOT EXISTS `announcements` (
  `id` int UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` varchar(180) DEFAULT NULL,
  `text_en` varchar(500) NOT NULL,
  `text_ar` varchar(500) NOT NULL DEFAULT '',
  `cta_label_en` varchar(100) DEFAULT NULL,
  `cta_label_ar` varchar(100) DEFAULT NULL,
  `cta_url` varchar(255) DEFAULT NULL,
  `promo_code` varchar(60) DEFAULT NULL,
  `bg_color` varchar(20) NOT NULL DEFAULT '#765338',
  `text_color` varchar(20) NOT NULL DEFAULT '#F4F0E9',
  `priority` int NOT NULL DEFAULT '10',
  `start_at` datetime DEFAULT NULL,
  `end_at` datetime DEFAULT NULL,
  `timezone` varchar(64) NOT NULL DEFAULT 'Africa/Cairo',
  `status` enum('active','draft') NOT NULL DEFAULT 'active',
  `is_enabled` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_announcements_active` (`is_enabled`, `status`, `priority`),
  KEY `idx_announcements_schedule` (`start_at`, `end_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
