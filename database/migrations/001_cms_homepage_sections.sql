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
