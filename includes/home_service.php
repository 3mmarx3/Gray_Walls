<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/tracking/Tracking.php';

function gwLoadHomepageData(PDO $pdo): array
{
    $sectionsByKey = [];
    try {
        $rows = $pdo->query('SELECT * FROM homepage_sections WHERE is_deleted = 0 ORDER BY display_order ASC, id ASC')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            $sectionsByKey[(string)$r['section_key']] = $r;
        }
    } catch (Throwable $e) {
    }

    $secEnabled = static function (string $key) use ($sectionsByKey): bool {
        if (!isset($sectionsByKey[$key])) {
            return $key !== 'promo_banners';
        }
        return (int)$sectionsByKey[$key]['is_enabled'] === 1;
    };

    $secOrder = static function (string $key, int $default = 10) use ($sectionsByKey): int {
        return isset($sectionsByKey[$key]) ? (int)$sectionsByKey[$key]['display_order'] : $default;
    };

    $secVisClass = static function (string $key) use ($sectionsByKey): string {
        if (!isset($sectionsByKey[$key])) return '';
        $d = (int)($sectionsByKey[$key]['show_desktop'] ?? 1) === 1;
        $m = (int)($sectionsByKey[$key]['show_mobile'] ?? 1) === 1;
        if ($d && $m) return '';
        if ($d && !$m) return 'hidden md:block';
        if (!$d && $m) return 'block md:hidden';
        return 'hidden';
    };

    $banners = [];
    try {
        foreach ($pdo->query('SELECT * FROM home_banners WHERE is_active = 1')->fetchAll(PDO::FETCH_ASSOC) as $b) {
            $banners[(string)$b['banner_key']] = $b;
        }
    } catch (Throwable $e) {
    }

    $heroRow = $pdo->query('SELECT * FROM home_hero WHERE is_active = 1 ORDER BY id ASC LIMIT 1')->fetch(PDO::FETCH_ASSOC) ?: [];
    $heroSec = $sectionsByKey['hero'] ?? [];
    $mainAd = null;
    try {
        $mainAd = $pdo->query("SELECT * FROM advertisements WHERE ad_type = 'main_banner' AND is_active = 1 AND TRIM(COALESCE(title_en, '')) <> '' ORDER BY display_order ASC, id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (Throwable $e) {
    }

    $hero = [
        'pill_en'     => (string)($heroSec['eyebrow_en'] ?: ($heroRow['pill_en'] ?? '25% off selected designs')),
        'pill_ar'     => (string)($heroSec['eyebrow_ar'] ?: ($heroRow['pill_ar'] ?? 'خصم ٢٥٪ على تصاميم مختارة')),
        'title_en'    => (string)($heroRow['title_en'] ?? ($heroSec['title_en'] ?? 'Art on your wall,<br>made to measure.')),
        'title_ar'    => (string)($heroRow['title_ar'] ?? ($heroSec['title_ar'] ?? 'فن على جدارك،<br>على مقاسك.')),
        'subtitle_en' => (string)($heroSec['subtitle_en'] ?: ($heroRow['subtitle_en'] ?? '')),
        'subtitle_ar' => (string)($heroSec['subtitle_ar'] ?: ($heroRow['subtitle_ar'] ?? '')),
        'img_src'     => (string)($heroSec['image_path'] ?: ($mainAd['image_url'] ?? ($heroRow['img_src'] ?? '1618220179428-22790b461013'))),
        'video_src'   => (string)($heroRow['video_src'] ?? ''),
    ];

    $topCats = [];
    try {
        $topCats = $pdo->query('SELECT * FROM home_top_categories ORDER BY sort_order ASC, id ASC LIMIT 2')->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
    }
    if (!$topCats) {
        try {
            $topCats = $pdo->query("
                SELECT slug AS category_slug, name_en AS label_en, name_ar AS label_ar, COALESCE(image, '1448375240586-882707db888b') AS img_src, COALESCE(discount_pct, 0) AS discount_pct
                FROM categories
                WHERE COALESCE(is_active, 1) = 1 AND COALESCE(show_on_home, 1) = 1
                ORDER BY display_order ASC, id ASC
                LIMIT 2
            ")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }
    }

    $topSellers = $pdo->query('
        SELECT p.*, c.slug AS cat_slug,
               (SELECT pm.src FROM product_media pm WHERE pm.product_id = p.id AND pm.media_type = "img" ORDER BY pm.sort_order ASC, pm.id ASC LIMIT 1) AS main_img
        FROM products p
        JOIN categories c ON c.id = p.category_id
        WHERE p.is_active = 1
        ORDER BY COALESCE(p.is_featured, 0) DESC, p.discount_pct DESC, p.id ASC
        LIMIT 4
    ')->fetchAll(PDO::FETCH_ASSOC);

    $catProducts = $pdo->query('
        SELECT p.*, c.slug AS cat_slug, c.name_en AS cat_en, c.name_ar AS cat_ar,
               (SELECT pm.src FROM product_media pm WHERE pm.product_id = p.id AND pm.media_type = "img" ORDER BY pm.sort_order ASC, pm.id ASC LIMIT 1) AS main_img
        FROM products p
        JOIN categories c ON c.id = p.category_id
        WHERE p.is_active = 1
        ORDER BY p.id ASC
        LIMIT 8
    ')->fetchAll(PDO::FETCH_ASSOC);

    $allSwatches = [];
    foreach ($pdo->query('SELECT product_id, swatch_hex FROM product_colorways ORDER BY sort_order ASC, id ASC')->fetchAll(PDO::FETCH_ASSOC) as $sw) {
        $allSwatches[(int)$sw['product_id']][] = (string)$sw['swatch_hex'];
    }

    // Promo banners ONLY when explicitly enabled in homepage_sections AND configured in advertisements
    $promoAds = [];
    if ($secEnabled('promo_banners')) {
        try {
            $ads = $pdo->query("
                SELECT a.*, c.slug AS cat_slug, c.name_en AS cat_en, c.name_ar AS cat_ar
                FROM advertisements a
                LEFT JOIN categories c ON a.category_id = c.id
                WHERE a.ad_type IN ('category_banner', 'new_arrival_banner', 'promo_banner')
                  AND a.is_active = 1
                  AND TRIM(COALESCE(a.title_en, '')) <> ''
                ORDER BY a.display_order ASC, a.id DESC
            ")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($ads as $ad) {
                $promoAds[] = [
                    'badge_en'  => (string)($ad['cat_en'] ?: 'Featured Offer'),
                    'badge_ar'  => (string)($ad['cat_ar'] ?: 'عرض خاص'),
                    'title_en'  => (string)$ad['title_en'],
                    'title_ar'  => (string)($ad['title_ar'] ?: $ad['title_en']),
                    'desc_en'   => (string)($ad['sub_title_en'] ?? ''),
                    'desc_ar'   => (string)($ad['sub_title_ar'] ?: ($ad['sub_title_en'] ?? '')),
                    'img_src'   => (string)($ad['image_url'] ?: '1600210492486-724fe5c67fb0'),
                    'btn1_en'   => (string)($ad['btn_text_en'] ?: 'Explore'),
                    'btn1_ar'   => (string)($ad['btn_text_ar'] ?: 'استكشف'),
                    'btn1_href' => (string)($ad['redirect_url'] ?: (!empty($ad['cat_slug']) ? ('search.php?category=' . rawurlencode((string)$ad['cat_slug'])) : 'products.php')),
                    'btn2_en'   => null,
                    'btn2_ar'   => null,
                    'btn2_href' => null,
                ];
            }
        } catch (Throwable $e) {
        }
    }

    $reviews = $pdo->query('SELECT * FROM home_reviews WHERE COALESCE(is_active, 1) = 1 ORDER BY sort_order ASC, id ASC')->fetchAll(PDO::FETCH_ASSOC);
    $materialCards = $pdo->query('SELECT * FROM home_material_cards ORDER BY sort_order ASC, id ASC LIMIT 4')->fetchAll(PDO::FETCH_ASSOC);
    $beforeAfterList = $pdo->query("
        SELECT * FROM home_before_after
        WHERE COALESCE(is_active, 1) = 1
          AND TRIM(COALESCE(before_img, '')) <> ''
          AND TRIM(COALESCE(after_img, '')) <> ''
        ORDER BY sort_order ASC, id ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    $projectTiles = [];
    try {
        $projectTiles = $pdo->query("
            SELECT pr.*, pr.main_image AS img_src, p.slug AS prod_slug
            FROM projects pr
            LEFT JOIN products p ON p.id = pr.product_id
            WHERE pr.is_active = 1
              AND TRIM(COALESCE(pr.main_image, '')) <> ''
            ORDER BY pr.is_featured DESC, pr.display_order ASC, pr.id ASC
        ")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
    }

    $reelsList = [];
    try {
        $reelsList = $pdo->query("
            SELECT r.*, p.slug AS prod_slug
            FROM home_reels r
            LEFT JOIN products p ON p.id = r.product_id
            WHERE COALESCE(r.is_active, 1) = 1
              AND COALESCE(r.status, 'published') = 'published'
            ORDER BY r.sort_order ASC, r.id ASC
        ")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
    }

    $calcDesigns = $pdo->query('
        SELECT p.id, p.name_en, p.name_ar, p.detail_img,
               (SELECT pm.src FROM product_media pm WHERE pm.product_id = p.id AND pm.media_type = "img" ORDER BY pm.sort_order ASC, pm.id ASC LIMIT 1) AS main_img
        FROM products p
        WHERE p.is_active = 1
        ORDER BY p.id ASC
        LIMIT 6
    ')->fetchAll(PDO::FETCH_ASSOC);

    $calcMaterials = $pdo->query('SELECT id, name_en, name_ar, price_per_m2 FROM materials ORDER BY sort_order ASC, id ASC LIMIT 4')->fetchAll(PDO::FETCH_ASSOC);

    return [
        'sectionsByKey'   => $sectionsByKey,
        'secEnabled'      => $secEnabled,
        'secOrder'        => $secOrder,
        'secVisClass'     => $secVisClass,
        'banners'         => $banners,
        'hero'            => $hero,
        'topCats'         => $topCats,
        'topSellers'      => $topSellers,
        'catProducts'     => $catProducts,
        'allSwatches'     => $allSwatches,
        'promoAds'        => $promoAds,
        'reviews'         => $reviews,
        'materialCards'   => $materialCards,
        'beforeAfterList' => $beforeAfterList,
        'projectTiles'    => $projectTiles,
        'reelsList'       => $reelsList,
        'calcDesigns'     => $calcDesigns,
        'calcMaterials'   => $calcMaterials,
        'siteSettings'    => gwGetSiteSettings($pdo),
    ];
}
