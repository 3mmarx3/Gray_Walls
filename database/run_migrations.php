<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';

function gwColumnExists(PDO $pdo, string $table, string $column): bool {
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?
    ");
    $stmt->execute([$table, $column]);
    return (int)$stmt->fetchColumn() > 0;
}

function gwAddColumnIfMissing(PDO $pdo, string $table, string $column, string $definition): bool {
    if (!gwColumnExists($pdo, $table, $column)) {
        $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
        return true;
    }
    return false;
}

$log = [];

// 1. Run SQL migration files
$sqlFiles = glob(__DIR__ . '/migrations/*.sql');
sort($sqlFiles);

foreach ($sqlFiles as $file) {
    $name = basename($file);
    $sql = file_get_contents($file);
    if ($sql === false) {
        throw new RuntimeException("Unable to read migration: {$name}");
    }
    $pdo->exec($sql);

    $chk = $pdo->prepare('INSERT IGNORE INTO schema_migrations (migration) VALUES (?)');
    $chk->execute([$name]);
    $log[] = "Executed SQL migration: {$name}";
}

// 2. Safe idempotent column additions to existing tables
$columnMigrations = [
    // home_reels enhancements
    ['home_reels', 'description_en', 'TEXT NULL AFTER `title_ar`'],
    ['home_reels', 'description_ar', 'TEXT NULL AFTER `description_en`'],
    ['home_reels', 'external_video_url', 'VARCHAR(500) NULL AFTER `video_src`'],
    ['home_reels', 'product_id', 'INT UNSIGNED NULL AFTER `external_video_url`'],
    ['home_reels', 'cta_text_en', 'VARCHAR(120) NULL DEFAULT "Shop this wallpaper" AFTER `product_id`'],
    ['home_reels', 'cta_text_ar', 'VARCHAR(120) NULL DEFAULT "تسوّق هذا الورق" AFTER `cta_text_en`'],
    ['home_reels', 'cta_url', 'VARCHAR(255) NULL AFTER `cta_text_ar`'],
    ['home_reels', 'is_active', 'TINYINT(1) NOT NULL DEFAULT 1 AFTER `sort_order`'],
    ['home_reels', 'status', "VARCHAR(20) NOT NULL DEFAULT 'published' AFTER `is_active`"],
    ['home_reels', 'created_at', 'TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP'],
    ['home_reels', 'updated_at', 'TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP'],

    // home_before_after enhancements
    ['home_before_after', 'description_en', 'TEXT NULL AFTER `caption_ar`'],
    ['home_before_after', 'description_ar', 'TEXT NULL AFTER `description_en`'],
    ['home_before_after', 'category_id', 'INT UNSIGNED NULL AFTER `description_ar`'],
    ['home_before_after', 'product_id', 'INT UNSIGNED NULL AFTER `category_id`'],
    ['home_before_after', 'project_info', 'VARCHAR(255) NULL AFTER `product_id`'],
    ['home_before_after', 'is_active', 'TINYINT(1) NOT NULL DEFAULT 1 AFTER `sort_order`'],
    ['home_before_after', 'created_at', 'TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP'],
    ['home_before_after', 'updated_at', 'TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP'],

    // categories enhancements
    ['categories', 'description_en', 'TEXT NULL AFTER `name_ar`'],
    ['categories', 'description_ar', 'TEXT NULL AFTER `description_en`'],
    ['categories', 'discount_pct', 'TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER `show_on_home`'],
    ['categories', 'is_active', 'TINYINT(1) NOT NULL DEFAULT 1 AFTER `show_on_home`'],
    ['categories', 'created_at', 'TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP'],
    ['categories', 'updated_at', 'TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP'],

    // products enhancements
    ['products', 'is_featured', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_new`'],
    ['products', 'sale_price', 'DECIMAL(10,2) NULL DEFAULT NULL AFTER `base_price`'],
    ['products', 'seo_title', 'VARCHAR(255) NULL DEFAULT NULL'],
    ['products', 'seo_description', 'TEXT NULL'],
    ['products', 'updated_at', 'TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP'],

    // home_reviews enhancements
    ['home_reviews', 'is_active', 'TINYINT(1) NOT NULL DEFAULT 1 AFTER `sort_order`'],
    ['home_reviews', 'rating', 'TINYINT UNSIGNED NOT NULL DEFAULT 5 AFTER `is_active`'],
];

$addedCols = [];
foreach ($columnMigrations as [$tbl, $col, $def]) {
    if (gwAddColumnIfMissing($pdo, $tbl, $col, $def)) {
        $addedCols[] = "{$tbl}.{$col}";
    }
}
$log[] = 'Added columns (' . count($addedCols) . '): ' . ($addedCols ? implode(', ', $addedCols) : 'none (already up to date)');

// 3. Migrate existing home_project_tiles into projects table if projects is currently empty
$projCount = (int)$pdo->query('SELECT COUNT(*) FROM projects')->fetchColumn();
if ($projCount === 0) {
    $tiles = $pdo->query('SELECT * FROM home_project_tiles ORDER BY sort_order ASC, id ASC')->fetchAll();
    $roomMap = [
        '@villa.newcairo' => ['Living Room', 'New Cairo Villa', 'فيلا القاهرة الجديدة', 'New Cairo'],
        '@botanical.home' => ['Living Room', 'Botanical Living Wall', 'جدار نباتي لغرفة المعيشة', 'Maadi'],
        '@bedroom.stories' => ['Bedroom', 'Calm Master Bedroom', 'غرفة نوم رئيسية هادئة', 'Sheikh Zayed'],
        '@office.zayed' => ['Office', 'Executive Office Feature Wall', 'جدار مكتب تنفيذي', 'Sheikh Zayed'],
        '@hotel.suite' => ['Hotel', 'Luxury Hotel Suite', 'جناح فندقي فاخر', 'Red Sea'],
    ];
    $insProj = $pdo->prepare('
        INSERT INTO projects (title_en, title_ar, handle_label, room_type, location, main_image, video_src, layout_slot, is_featured, is_active, display_order)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)
    ');
    foreach ($tiles as $idx => $t) {
        $h = (string)$t['handle_label'];
        $meta = $roomMap[$h] ?? ['Living Room', ucfirst(trim($h, '@')), $h, 'Cairo'];
        $insProj->execute([
            $meta[1],
            $meta[2],
            $h,
            $meta[0],
            $meta[3],
            (string)$t['img_src'],
            $t['video_src'] ?: null,
            (string)($t['layout_slot'] ?: 'sub_1'),
            $idx === 0 ? 1 : 0,
            (int)$t['sort_order'],
        ]);
    }
    $log[] = 'Migrated ' . count($tiles) . ' records from home_project_tiles into projects.';
}

// 4. Clean up test/placeholder advertisement record (id=1 with title 'e') without deleting schema
$updAd = $pdo->prepare("UPDATE advertisements SET is_active = 0 WHERE title_en = 'e' AND title_ar = 'e' AND sub_title_en = 'e'");
$updAd->execute();
if ($updAd->rowCount() > 0) {
    $log[] = 'Deactivated placeholder test record in advertisements (title="e").';
}

// 5. Ensure default site_settings keys exist (without overwriting existing values)
$defaultSettings = [
    'site_name' => 'Gray Walls',
    'site_tagline_en' => 'Art on your wall, made to measure.',
    'site_tagline_ar' => 'فن على جدارك، على مقاسك.',
    'contact_email' => 'hello@graywalls.com',
    'contact_phone' => '+20 100 000 0000',
    'whatsapp_number' => '201000000000',
    'business_hours_en' => 'Cairo · Daily 10am – 8pm',
    'business_hours_ar' => 'القاهرة · كل يوم ١٠ص – ٨م',
    'instagram_url' => 'https://instagram.com/graywalls',
    'facebook_url' => '',
    'tiktok_url' => '',
    'seo_default_title' => 'Gray Walls — Custom 3D Wallpaper & Wall Murals',
    'seo_default_description' => 'Art on your wall, made to measure. Premium custom 3D wall coverings printed to your exact size.',
    'footer_about_en' => 'Bespoke architectural wall murals printed to your exact centimetre on certified European materials.',
    'footer_about_ar' => 'جداريات معمارية مخصصة مطبوعة على مقاس جدارك بالسنتيمتر على خامات أوروبية معتمدة.',
];
$insSet = $pdo->prepare('INSERT IGNORE INTO site_settings (setting_key, setting_value) VALUES (?, ?)');
foreach ($defaultSettings as $k => $v) {
    $insSet->execute([$k, $v]);
}
$log[] = 'Ensured default site_settings keys exist.';

$pdo->prepare('INSERT IGNORE INTO schema_migrations (migration) VALUES (?)')->execute(['004_alter_existing_tables_and_seed']);

echo implode("\n", $log) . "\n";
