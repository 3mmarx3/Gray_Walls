-- Gray Walls — Consolidated New Database Changes Only (Non-Destructive)
-- Generated: 2026-11-29

-- ============================================================
-- Source: 001_cms_homepage_sections.sql
-- ============================================================
-- Migration 001: Homepage Sections & Site CMS Tables
CREATE TABLE IF NOT EXISTS `schema_migrations` (
  `id` int UNSIGNED NOT NULL AUTO_INCREMENT,
  `migration` varchar(150) NOT NULL,
  `executed_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_migration` (`migration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `homepage_sections` (
  `id` int UNSIGNED NOT NULL AUTO_INCREMENT,
  `section_key` varchar(60) NOT NULL,
  `title_en` varchar(255) NOT NULL DEFAULT '',
  `title_ar` varchar(255) NOT NULL DEFAULT '',
  `eyebrow_en` varchar(160) DEFAULT NULL,
  `eyebrow_ar` varchar(160) DEFAULT NULL,
  `subtitle_en` text,
  `subtitle_ar` text,
  `image_path` varchar(255) DEFAULT NULL,
  `bg_color` varchar(40) DEFAULT NULL,
  `cta_text_en` varchar(120) DEFAULT NULL,
  `cta_text_ar` varchar(120) DEFAULT NULL,
  `cta_url` varchar(255) DEFAULT NULL,
  `settings_json` text,
  `display_order` int NOT NULL DEFAULT '0',
  `is_enabled` tinyint(1) NOT NULL DEFAULT '1',
  `show_desktop` tinyint(1) NOT NULL DEFAULT '1',
  `show_mobile` tinyint(1) NOT NULL DEFAULT '1',
  `is_deleted` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_section_key` (`section_key`),
  KEY `idx_sections_order` (`is_deleted`, `is_enabled`, `display_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT IGNORE INTO `homepage_sections`
(`section_key`, `title_en`, `title_ar`, `eyebrow_en`, `eyebrow_ar`, `subtitle_en`, `subtitle_ar`, `cta_text_en`, `cta_text_ar`, `cta_url`, `display_order`, `is_enabled`, `show_desktop`, `show_mobile`) VALUES
('hero', 'Art on your wall, made to measure.', 'فن على جدارك، على مقاسك.', 'Custom 3D Wallpapers', 'ورق حائط ثلاثي الأبعاد', 'Choose from our collections or upload your own artwork. Printed to the centimetre on the material you select.', 'اختار من مجموعاتنا أو ارفع تصميمك، ونطبعه بالسنتيمتر على الخامة اللي تناسبك.', 'Design your wall', 'صمّم جدارك', 'pages/customize.php', 1, 1, 1, 1),
('top_categories', 'Top Categories', 'أشهر الأقسام', 'Collections', 'المجموعات', 'Curated wallpaper categories tailored for every interior.', 'تصنيفات مختارة بعناية لكل مساحة داخلية.', 'All categories', 'كل التصنيفات', 'pages/categories.php', 2, 1, 1, 1),
('top_sellers', 'Top Sellers', 'الأكثر مبيعًا', 'Featured Wallpapers', 'تصاميم مميزة', 'Our most requested wall murals printed to your exact dimensions.', 'أكثر الجداريات طلبًا والمطبوعة حسب مقاس جدارك.', 'Show all', 'عرض الكل', 'pages/products.php', 3, 1, 1, 1),
('promo_banners', 'Promotional Banners', 'العروض والبنرات', 'Featured Offers', 'عروض خاصة', 'Administrator-configured promotional banners.', 'عروض وبنرات ترويجية مفعلة من لوحة التحكم.', 'Explore', 'استكشف', 'pages/products.php', 4, 0, 1, 1),
('catalog_browse', 'Browse by Category', 'تصفح حسب القسم', 'New Arrivals & Catalog', 'وصل حديثًا والكتالوج', 'Filter our latest designs by category.', 'تصفح أحدث التصاميم حسب التصنيف.', 'View all designs', 'عرض كل التصاميم', 'pages/products.php', 5, 1, 1, 1),
('reviews', 'What Our Clients Say', 'آراء عملائنا', 'Testimonials', 'تقييمات حقيقية', 'Verified reviews from homes, offices, and hospitality spaces.', 'آراء حقيقية من منازل ومكاتب وفنادق عملائنا.', NULL, NULL, NULL, 6, 1, 1, 1),
('wall_calculator', 'Wall Size & Price Studio', 'حاسبة مقاس وسعر الجدار', 'Interactive Studio', 'استوديو المقاسات', 'Preview your design, adjust wall dimensions, and get an instant price estimate.', 'عاين التصميم وعدّل مقاسات الجدار واحصل على تقدير فوري للتكلفة.', 'Customize This Wall', 'اطلب تخصيص الجدار', 'pages/customize.php', 7, 1, 1, 1),
('materials', 'Our Products & Materials', 'خاماتنا ومنتجاتنا', 'Materials', 'الخامات', 'Certified European substrates tailored to your room.', 'خامات أوروبية معتمدة تناسب كل غرفة.', 'Explore Products', 'تصفح المنتجات', 'pages/products.php', 8, 1, 1, 1),
('before_after', 'Drag to see the difference', 'اسحب وشوف الفرق', 'Before & After', 'قبل وبعد', 'Real transformations showing how a custom mural redefines a room.', 'تحولات حقيقية توضح كيف يغيّر ورق الحائط شكل المساحة.', NULL, NULL, NULL, 9, 1, 1, 1),
('projects', 'Real walls, real spaces', 'جدران حقيقية، عملاء حقيقيين', 'Projects', 'أعمالنا', 'Photos and videos from our clients'' homes and commercial spaces.', 'صور وفيديوهات من بيوت ومشاريع عملائنا.', 'Design your wall', 'صمّم جدارك', 'pages/customize.php', 10, 1, 1, 1),
('reels', '@graywalls', '@graywalls', 'Follow us on Instagram', 'تابعنا على انستجرام', 'Installation videos and client walls. Swipe left or right to watch.', 'فيديوهات التركيب وجدران عملائنا. اسحب يمين وشمال وشوف.', 'Follow', 'تابعنا', 'https://instagram.com/graywalls', 11, 1, 1, 1),
('customization_cta', 'Have a Custom Wall Idea?', 'عندك فكرة تصميم خاص لجدارك؟', 'Bespoke Customization', 'تخصيص حسب الطلب', 'Share your wall dimensions, room type, and inspiration. Our design studio prepares a tailored proof before printing.', 'شاركنا مقاسات الجدار ونوع الغرفة وصورة مرجعية، وسيقوم فريق التصميم بتجهيز معاينة مخصصة قبل الطباعة.', 'Request Custom Wallpaper', 'اطلب تصميم مخصص', 'pages/customize.php', 12, 1, 1, 1);

-- ============================================================
-- Source: 002_cms_entities.sql
-- ============================================================
-- Migration 002: Projects, Customization Requests, Contact Messages, Media Library, Activity Logs
CREATE TABLE IF NOT EXISTS `projects` (
  `id` int UNSIGNED NOT NULL AUTO_INCREMENT,
  `title_en` varchar(200) NOT NULL,
  `title_ar` varchar(200) NOT NULL DEFAULT '',
  `handle_label` varchar(120) NOT NULL DEFAULT '@graywalls',
  `description_en` text,
  `description_ar` text,
  `category_id` int UNSIGNED DEFAULT NULL,
  `room_type` varchar(60) NOT NULL DEFAULT 'Living Room',
  `location` varchar(160) DEFAULT NULL,
  `product_id` int UNSIGNED DEFAULT NULL,
  `main_image` varchar(255) NOT NULL,
  `gallery_images` text,
  `video_src` varchar(255) DEFAULT NULL,
  `layout_slot` varchar(40) NOT NULL DEFAULT 'sub_1',
  `is_featured` tinyint(1) NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `display_order` int NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_projects_active` (`is_active`, `display_order`),
  KEY `idx_projects_cat` (`category_id`),
  KEY `idx_projects_prod` (`product_id`),
  CONSTRAINT `fk_projects_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_projects_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `customization_requests` (
  `id` int UNSIGNED NOT NULL AUTO_INCREMENT,
  `request_code` varchar(40) NOT NULL,
  `product_id` int UNSIGNED DEFAULT NULL,
  `product_name` varchar(200) DEFAULT NULL,
  `selected_image` varchar(255) DEFAULT NULL,
  `customer_name` varchar(160) NOT NULL,
  `email` varchar(160) NOT NULL,
  `phone` varchar(40) NOT NULL,
  `room_type` varchar(80) NOT NULL DEFAULT 'Living Room',
  `wall_width` decimal(8,2) NOT NULL DEFAULT '0.00',
  `wall_height` decimal(8,2) NOT NULL DEFAULT '0.00',
  `measurement_unit` varchar(10) NOT NULL DEFAULT 'cm',
  `preferred_design` varchar(255) DEFAULT NULL,
  `description` text NOT NULL,
  `reference_image` varchar(255) DEFAULT NULL,
  `additional_info` text,
  `status` varchar(30) NOT NULL DEFAULT 'new',
  `admin_notes` text,
  `submission_hash` varchar(64) DEFAULT NULL,
  `ip_address` varchar(64) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_request_code` (`request_code`),
  KEY `idx_custom_status` (`status`, `created_at`),
  KEY `idx_custom_product` (`product_id`),
  KEY `idx_custom_hash` (`submission_hash`),
  CONSTRAINT `fk_custom_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `contact_messages` (
  `id` int UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` varchar(160) NOT NULL,
  `email` varchar(160) NOT NULL,
  `phone` varchar(40) DEFAULT NULL,
  `subject` varchar(200) DEFAULT NULL,
  `message` text NOT NULL,
  `status` varchar(30) NOT NULL DEFAULT 'new',
  `admin_notes` text,
  `ip_address` varchar(64) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_contact_status` (`status`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `media_library` (
  `id` int UNSIGNED NOT NULL AUTO_INCREMENT,
  `file_name` varchar(255) NOT NULL,
  `original_name` varchar(255) NOT NULL DEFAULT '',
  `file_path` varchar(255) NOT NULL,
  `thumb_path` varchar(255) DEFAULT NULL,
  `media_type` enum('image','video') NOT NULL DEFAULT 'image',
  `mime_type` varchar(100) NOT NULL DEFAULT '',
  `file_size` bigint UNSIGNED NOT NULL DEFAULT '0',
  `width` int UNSIGNED DEFAULT NULL,
  `height` int UNSIGNED DEFAULT NULL,
  `alt_text` varchar(255) DEFAULT NULL,
  `folder` varchar(80) NOT NULL DEFAULT 'media',
  `uploaded_by` int UNSIGNED DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_media_path` (`file_path`),
  KEY `idx_media_type` (`media_type`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS `admin_activity_logs` (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `admin_id` int UNSIGNED DEFAULT NULL,
  `admin_name` varchar(160) DEFAULT NULL,
  `action` varchar(120) NOT NULL,
  `entity_type` varchar(80) DEFAULT NULL,
  `entity_id` varchar(60) DEFAULT NULL,
  `details` text,
  `ip_address` varchar(64) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_activity_created` (`created_at`),
  KEY `idx_activity_admin` (`admin_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- ============================================================
-- Source: 003_tracking_and_pixels.sql
-- ============================================================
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

-- ============================================================
-- Source: 004_announcements.sql
-- ============================================================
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

