<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/session.php';
header('Cache-Control: no-store, no-cache, must-revalidate, private');
header('Pragma: no-cache');

$dbCandidates = [
    __DIR__ . '/../config/db.php',
    __DIR__ . '/../../config/db.php',
    __DIR__ . '/../includes/config/db.php',
    __DIR__ . '/../../includes/config/db.php',
    __DIR__ . '/db.php',
];

$dbLoaded = false;
foreach ($dbCandidates as $dbFile) {
    if (is_file($dbFile)) {
        require_once $dbFile;
        $dbLoaded = true;
        break;
    }
}

if (!$dbLoaded || !isset($pdo)) {
    http_response_code(500);
    exit('Database configuration file not found.');
}

function e(?string $v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

$role = strtolower((string)($_SESSION['gw_user']['role'] ?? ''));
$isAdmin = !empty($_SESSION['gw_user']) && in_array($role, ['admin', 'super_admin'], true);
if (!$isAdmin) {
    header('Location: ../auth/login.php');
    exit;
}

if (empty($_SESSION['gw_csrf'])) {
    $_SESSION['gw_csrf'] = bin2hex(random_bytes(32));
}
$csrfToken = (string)$_SESSION['gw_csrf'];

const GW_NO_IMG = '../../assets/wall-art-hires.jpg';
const GW_POSITIONS = ['hero', 'middle', 'lookbook'];

$targetDir = __DIR__ . '/../../uploads/banners/';
if (!is_dir($targetDir)) {
    @mkdir($targetDir, 0755, true);
}

$pdo->exec("
    CREATE TABLE IF NOT EXISTS advertisements (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        ad_type VARCHAR(40) NOT NULL DEFAULT 'main_banner',
        media_type VARCHAR(20) NOT NULL DEFAULT 'image',
        target_page VARCHAR(50) NOT NULL DEFAULT 'home',
        title_en VARCHAR(255) DEFAULT NULL,
        title_ar VARCHAR(255) DEFAULT NULL,
        sub_title_en TEXT DEFAULT NULL,
        sub_title_ar TEXT DEFAULT NULL,
        btn_text_en VARCHAR(100) DEFAULT NULL,
        btn_text_ar VARCHAR(100) DEFAULT NULL,
        image_url VARCHAR(255) DEFAULT NULL,
        mobile_image_url VARCHAR(255) DEFAULT NULL,
        video_url VARCHAR(255) DEFAULT NULL,
        poster_url VARCHAR(255) DEFAULT NULL,
        redirect_url VARCHAR(255) DEFAULT NULL,
        category_id INT UNSIGNED DEFAULT NULL,
        product_id INT UNSIGNED DEFAULT NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        display_order INT NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        KEY idx_ad_type (ad_type),
        KEY idx_cat (category_id),
        KEY idx_target_page (target_page)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$adCols = $pdo->query("SHOW COLUMNS FROM advertisements")->fetchAll(PDO::FETCH_COLUMN);
$neededAdCols = [
    'ad_type'          => "VARCHAR(40) NOT NULL DEFAULT 'main_banner'",
    'media_type'       => "VARCHAR(20) NOT NULL DEFAULT 'image'",
    'target_page'      => "VARCHAR(50) NOT NULL DEFAULT 'home'",
    'title_en'         => "VARCHAR(255) DEFAULT NULL",
    'title_ar'         => "VARCHAR(255) DEFAULT NULL",
    'sub_title_en'     => "TEXT DEFAULT NULL",
    'sub_title_ar'     => "TEXT DEFAULT NULL",
    'btn_text_en'      => "VARCHAR(100) DEFAULT NULL",
    'btn_text_ar'      => "VARCHAR(100) DEFAULT NULL",
    'image_url'        => "VARCHAR(255) DEFAULT NULL",
    'mobile_image_url' => "VARCHAR(255) DEFAULT NULL",
    'video_url'        => "VARCHAR(255) DEFAULT NULL",
    'poster_url'       => "VARCHAR(255) DEFAULT NULL",
    'redirect_url'     => "VARCHAR(255) DEFAULT NULL",
    'category_id'      => "INT UNSIGNED DEFAULT NULL",
    'product_id'       => "INT UNSIGNED DEFAULT NULL",
    'is_active'        => "TINYINT(1) NOT NULL DEFAULT 1",
    'display_order'    => "INT NOT NULL DEFAULT 0",
];
foreach ($neededAdCols as $cName => $cDef) {
    if (!in_array($cName, $adCols, true)) {
        $pdo->exec("ALTER TABLE advertisements ADD COLUMN {$cName} {$cDef}");
    }
}

$catCols = $pdo->query("SHOW COLUMNS FROM categories")->fetchAll(PDO::FETCH_COLUMN);
$catParts = [];
if (in_array('name_en', $catCols, true)) $catParts[] = "NULLIF(c.name_en, '')";
if (in_array('name_ar', $catCols, true)) $catParts[] = "NULLIF(c.name_ar, '')";
if (in_array('name', $catCols, true))    $catParts[] = "NULLIF(c.name, '')";
if (in_array('slug', $catCols, true))    $catParts[] = "NULLIF(c.slug, '')";
$catParts[] = "'Category'";
$catExpr = 'COALESCE(' . implode(', ', $catParts) . ')';
$catSlugExpr = in_array('slug', $catCols, true) ? 'c.slug' : "''";

$categoriesList = $pdo->query("SELECT id, {$catSlugExpr} AS cat_slug, {$catExpr} AS cat_label FROM categories c ORDER BY c.id ASC")->fetchAll();
$catSlugById = [];
foreach ($categoriesList as $cRow) {
    $catSlugById[(int)$cRow['id']] = (string)($cRow['cat_slug'] ?? '');
}

$prodCols = $pdo->query("SHOW COLUMNS FROM products")->fetchAll(PDO::FETCH_COLUMN);
$prodParts = [];
if (in_array('name_en', $prodCols, true)) $prodParts[] = "NULLIF(p.name_en, '')";
if (in_array('name_ar', $prodCols, true)) $prodParts[] = "NULLIF(p.name_ar, '')";
if (in_array('name', $prodCols, true))    $prodParts[] = "NULLIF(p.name, '')";
if (in_array('slug', $prodCols, true))    $prodParts[] = "NULLIF(p.slug, '')";
$prodParts[] = "'Mural'";
$prodExpr = 'COALESCE(' . implode(', ', $prodParts) . ')';

$prodPriceExpr = in_array('base_price', $prodCols, true)
    ? "COALESCE(p.base_price, 0)"
    : "COALESCE(p.sale_price, p.regular_price, 0)";
$prodImgExpr = in_array('detail_img', $prodCols, true)
    ? "p.detail_img"
    : "''";

$productsList = $pdo->query("
    SELECT p.id, {$prodExpr} AS prod_label, {$prodPriceExpr} AS prod_price, {$prodImgExpr} AS prod_img
    FROM products p
    ORDER BY p.id DESC
    LIMIT 300
")->fetchAll();

function gwFixMedia(?string $path, bool $fallback = true): string {
    $p = trim((string)$path);
    if ($p === '') {
        return $fallback ? GW_NO_IMG : '';
    }
    if (preg_match('/^https?:\/\//i', $p) || strpos($p, '/') === 0) {
        return $p;
    }
    $p = ltrim($p, './');
    if (strpos($p, 'admin/') === 0) {
        return '../' . substr($p, 6);
    }
    if (strpos($p, 'uploads/') === 0 || strpos($p, 'assets/') === 0 || strpos($p, 'logo/') === 0) {
        return '../../' . $p;
    }
    return 'https://images.unsplash.com/photo-' . $p . '?auto=format&fit=crop&w=900&q=75';
}

function gwUploadBannerMedia(array $file, string $targetDir, string $prefix, bool $allowVideo): array {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'path' => null, 'error' => 'No file selected'];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'path' => null, 'error' => 'Upload error code ' . (int)$file['error']];
    }
    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'path' => null, 'error' => 'Invalid uploaded file'];
    }
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? (string)finfo_file($finfo, $tmp) : '';
    if ($finfo) {
        finfo_close($finfo);
    }
    $map = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];
    if ($allowVideo) {
        $map['video/mp4']       = 'mp4';
        $map['video/webm']      = 'webm';
        $map['video/quicktime'] = 'mov';
    }
    if (!isset($map[$mime])) {
        return ['ok' => false, 'path' => null, 'error' => 'Unsupported file format'];
    }
    $ext = $map[$mime];
    $fname = $prefix . bin2hex(random_bytes(6)) . '.' . $ext;
    $dest = rtrim($targetDir, '/') . '/' . $fname;
    if (move_uploaded_file($tmp, $dest)) {
        return ['ok' => true, 'path' => 'uploads/banners/' . $fname, 'error' => null];
    }
    return ['ok' => false, 'path' => null, 'error' => 'Failed to move file'];
}

function gwAdTypeFromPos(string $pos, ?int $catId, string $targetPage): string {
    if ($pos === 'lookbook') return 'new_arrival_banner';
    if ($pos === 'middle' || ($catId !== null && $catId > 0) || $targetPage === 'categories') {
        return 'category_banner';
    }
    return 'main_banner';
}

function gwPosFromAdType(string $type): string {
    if ($type === 'category_banner') return 'middle';
    if ($type === 'new_arrival_banner') return 'lookbook';
    return 'hero';
}

function gwCleanLink(?string $v, string $targetPage, ?int $catId, array $catSlugById): ?string {
    $s = trim((string)$v);
    if ($s !== '' && $s !== '#' && !preg_match('/^(javascript|data|vbscript):/i', $s)) {
        return $s;
    }
    if ($targetPage === 'categories') {
        $slug = ($catId && isset($catSlugById[$catId]) && $catSlugById[$catId] !== '') ? $catSlugById[$catId] : '';
        return $slug !== '' ? ('search.php?category=' . rawurlencode($slug)) : 'categories.php';
    }
    if ($targetPage === 'product') {
        return 'product.php';
    }
    if ($targetPage === 'search') {
        $slug = ($catId && isset($catSlugById[$catId]) && $catSlugById[$catId] !== '') ? $catSlugById[$catId] : '';
        return $slug !== '' ? ('search.php?category=' . rawurlencode($slug)) : 'search.php';
    }
    return 'index.php';
}

function gwAdsRedirect(string $pos): never {
    $p = in_array($pos, GW_POSITIONS, true) ? $pos : 'hero';
    header('Location: advertisements.php?tab=' . rawurlencode($p) . '#' . $p);
    exit;
}

$allowedPages = ['home', 'categories', 'product', 'search'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedToken)) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }

    if (isset($_POST['add_banner'])) {
        $pos = (string)($_POST['position'] ?? 'hero');
        if (!in_array($pos, GW_POSITIONS, true)) $pos = 'hero';
        $isLookbook = ($pos === 'lookbook');
        $mediaType = (!$isLookbook && (string)($_POST['media_type'] ?? 'image') === 'video') ? 'video' : 'image';

        $targetPage = (string)($_POST['target_page'] ?? ($pos === 'middle' ? 'categories' : 'home'));
        if (!in_array($targetPage, $allowedPages, true)) {
            $targetPage = 'home';
        }

        $titleEn = $isLookbook ? null : (trim((string)($_POST['title_en'] ?? '')) ?: null);
        $titleAr = $isLookbook ? null : (trim((string)($_POST['title_ar'] ?? '')) ?: $titleEn);
        if ($titleEn === null && $titleAr !== null) $titleEn = $titleAr;

        $subEn = $isLookbook ? null : (trim((string)($_POST['sub_title_en'] ?? '')) ?: null);
        $subAr = $isLookbook ? null : (trim((string)($_POST['sub_title_ar'] ?? '')) ?: $subEn);
        if ($subEn === null && $subAr !== null) $subEn = $subAr;

        $btnEn = $isLookbook ? null : (trim((string)($_POST['btn_text_en'] ?? '')) ?: null);
        $btnAr = $isLookbook ? null : (trim((string)($_POST['btn_text_ar'] ?? '')) ?: $btnEn);
        if ($btnEn === null && $btnAr !== null) $btnEn = $btnAr;

        $catId = (!$isLookbook && !empty($_POST['category_id'])) ? (int)$_POST['category_id'] : null;
        $linkUrl = $isLookbook ? null : gwCleanLink((string)($_POST['link_url'] ?? ''), $targetPage, $catId, $catSlugById);
        $prodId = ($isLookbook && !empty($_POST['product_id'])) ? (int)$_POST['product_id'] : null;
        $isActive = !empty($_POST['is_active']) ? 1 : 0;

        $pathDesktop = null;
        $pathMobile = null;
        $pathVideo = null;
        $pathPoster = null;

        if ($mediaType === 'video') {
            $upVid = !empty($_FILES['video_file']) ? gwUploadBannerMedia($_FILES['video_file'], $targetDir, 'bn_vid_', true) : ['ok' => false, 'path' => null, 'error' => 'Missing video'];
            $vidManual = trim((string)($_POST['video_url_input'] ?? ''));
            if ($upVid['ok']) {
                $pathVideo = $upVid['path'];
            } elseif ($vidManual !== '') {
                $pathVideo = $vidManual;
            } else {
                $_SESSION['gw_ads_error'] = 'Please select a video file or enter a video path.';
                gwAdsRedirect($pos);
            }

            if (!empty($_FILES['video_poster'])) {
                $upPost = gwUploadBannerMedia($_FILES['video_poster'], $targetDir, 'bn_post_', false);
                if ($upPost['ok']) {
                    $pathPoster = $upPost['path'];
                    $pathDesktop = $upPost['path'];
                }
            }
        } else {
            $upDesk = !empty($_FILES['desktop_image']) ? gwUploadBannerMedia($_FILES['desktop_image'], $targetDir, 'bn_desk_', false) : ['ok' => false, 'path' => null, 'error' => 'Missing image'];
            $imgManual = trim((string)($_POST['image_url_input'] ?? ''));
            if ($upDesk['ok']) {
                $pathDesktop = $upDesk['path'];
            } elseif ($imgManual !== '') {
                $pathDesktop = $imgManual;
            } else {
                $_SESSION['gw_ads_error'] = 'Please upload a desktop image or provide an image path.';
                gwAdsRedirect($pos);
            }

            if (!empty($_FILES['mobile_image'])) {
                $upMob = gwUploadBannerMedia($_FILES['mobile_image'], $targetDir, 'bn_mob_', false);
                if ($upMob['ok']) {
                    $pathMobile = $upMob['path'];
                }
            }
        }

        $adTypeFinal = gwAdTypeFromPos($pos, $catId, $targetPage);

        $stmt = $pdo->prepare("
            INSERT INTO advertisements (
                ad_type, media_type, target_page, title_en, title_ar, sub_title_en, sub_title_ar,
                btn_text_en, btn_text_ar, image_url, mobile_image_url, video_url, poster_url,
                redirect_url, category_id, product_id, is_active, display_order
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0)
        ");
        $stmt->execute([
            $adTypeFinal,
            $mediaType,
            $targetPage,
            $titleEn,
            $titleAr,
            $subEn,
            $subAr,
            $btnEn,
            $btnAr,
            $pathDesktop,
            $pathMobile,
            $pathVideo,
            $pathPoster,
            $linkUrl,
            $catId,
            $prodId,
            $isActive,
        ]);

        $_SESSION['gw_ads_success'] = 'Advertisement created successfully.';
        gwAdsRedirect(gwPosFromAdType($adTypeFinal));
    }

    if (isset($_POST['update_banner'])) {
        $id = (int)($_POST['banner_id'] ?? 0);
        $stCurr = $pdo->prepare("SELECT * FROM advertisements WHERE id = ? LIMIT 1");
        $stCurr->execute([$id]);
        $currAd = $stCurr->fetch();
        if (!$currAd) {
            $_SESSION['gw_ads_error'] = 'Advertisement not found.';
            gwAdsRedirect('hero');
        }

        $pos = gwPosFromAdType((string)($currAd['ad_type'] ?? 'main_banner'));
        $isLookbook = ($pos === 'lookbook');
        $mediaType = (!$isLookbook && (string)($_POST['media_type'] ?? 'image') === 'video') ? 'video' : 'image';

        $targetPage = (string)($_POST['target_page'] ?? (string)($currAd['target_page'] ?? 'home'));
        if (!in_array($targetPage, $allowedPages, true)) {
            $targetPage = 'home';
        }

        $titleEn = $isLookbook ? ($currAd['title_en'] ?? null) : (trim((string)($_POST['title_en'] ?? '')) ?: null);
        $titleAr = $isLookbook ? ($currAd['title_ar'] ?? null) : (trim((string)($_POST['title_ar'] ?? '')) ?: $titleEn);
        if ($titleEn === null && $titleAr !== null) $titleEn = $titleAr;

        $subEn = $isLookbook ? ($currAd['sub_title_en'] ?? null) : (trim((string)($_POST['sub_title_en'] ?? '')) ?: null);
        $subAr = $isLookbook ? ($currAd['sub_title_ar'] ?? null) : (trim((string)($_POST['sub_title_ar'] ?? '')) ?: $subEn);
        if ($subEn === null && $subAr !== null) $subEn = $subAr;

        $btnEn = $isLookbook ? ($currAd['btn_text_en'] ?? null) : (trim((string)($_POST['btn_text_en'] ?? '')) ?: null);
        $btnAr = $isLookbook ? ($currAd['btn_text_ar'] ?? null) : (trim((string)($_POST['btn_text_ar'] ?? '')) ?: $btnEn);
        if ($btnEn === null && $btnAr !== null) $btnEn = $btnAr;

        $catId = (!$isLookbook && !empty($_POST['category_id'])) ? (int)$_POST['category_id'] : null;
        $linkUrl = $isLookbook ? ($currAd['redirect_url'] ?? null) : gwCleanLink((string)($_POST['link_url'] ?? ''), $targetPage, $catId, $catSlugById);
        $prodId = $isLookbook
            ? (!empty($_POST['product_id']) ? (int)$_POST['product_id'] : null)
            : (!empty($currAd['product_id']) ? (int)$currAd['product_id'] : null);
        $isActive = !empty($_POST['is_active']) ? 1 : 0;

        $pathDesktop = (string)($currAd['image_url'] ?? '');
        $pathMobile = (string)($currAd['mobile_image_url'] ?? '');
        $pathVideo = (string)($currAd['video_url'] ?? '');
        $pathPoster = (string)($currAd['poster_url'] ?? '');

        if (!empty($_FILES['desktop_image'])) {
            $upDesk = gwUploadBannerMedia($_FILES['desktop_image'], $targetDir, 'bn_desk_', false);
            if ($upDesk['ok']) $pathDesktop = (string)$upDesk['path'];
        }
        $imgManual = trim((string)($_POST['image_url_input'] ?? ''));
        if ($imgManual !== '') $pathDesktop = $imgManual;

        if (!empty($_FILES['mobile_image'])) {
            $upMob = gwUploadBannerMedia($_FILES['mobile_image'], $targetDir, 'bn_mob_', false);
            if ($upMob['ok']) $pathMobile = (string)$upMob['path'];
        }

        if (!empty($_FILES['video_file'])) {
            $upVid = gwUploadBannerMedia($_FILES['video_file'], $targetDir, 'bn_vid_', true);
            if ($upVid['ok']) $pathVideo = (string)$upVid['path'];
        }
        $vidManual = trim((string)($_POST['video_url_input'] ?? ''));
        if ($vidManual !== '') $pathVideo = $vidManual;

        if (!empty($_FILES['video_poster'])) {
            $upPost = gwUploadBannerMedia($_FILES['video_poster'], $targetDir, 'bn_post_', false);
            if ($upPost['ok']) {
                $pathPoster = (string)$upPost['path'];
                $pathDesktop = (string)$upPost['path'];
            }
        }

        $adTypeFinal = gwAdTypeFromPos($pos, $catId, $targetPage);

        $upd = $pdo->prepare("
            UPDATE advertisements
            SET ad_type = ?, media_type = ?, target_page = ?, title_en = ?, title_ar = ?,
                sub_title_en = ?, sub_title_ar = ?, btn_text_en = ?, btn_text_ar = ?,
                image_url = ?, mobile_image_url = ?, video_url = ?, poster_url = ?,
                redirect_url = ?, category_id = ?, product_id = ?, is_active = ?
            WHERE id = ?
        ");
        $upd->execute([
            $adTypeFinal,
            $mediaType,
            $targetPage,
            $titleEn,
            $titleAr,
            $subEn,
            $subAr,
            $btnEn,
            $btnAr,
            $pathDesktop !== '' ? $pathDesktop : null,
            $pathMobile !== '' ? $pathMobile : null,
            $pathVideo !== '' ? $pathVideo : null,
            $pathPoster !== '' ? $pathPoster : null,
            $linkUrl,
            $catId,
            $prodId,
            $isActive,
            $id,
        ]);

        $_SESSION['gw_ads_success'] = 'Advertisement updated successfully.';
        gwAdsRedirect(gwPosFromAdType($adTypeFinal));
    }

    if (isset($_POST['toggle_active'])) {
        $id = (int)$_POST['toggle_active'];
        $stPos = $pdo->prepare("SELECT ad_type FROM advertisements WHERE id = ? LIMIT 1");
        $stPos->execute([$id]);
        $pos = gwPosFromAdType((string)($stPos->fetchColumn() ?: 'main_banner'));

        $pdo->prepare("UPDATE advertisements SET is_active = 1 - COALESCE(is_active, 1) WHERE id = ?")->execute([$id]);
        $_SESSION['gw_ads_success'] = 'Status updated successfully.';
        gwAdsRedirect($pos);
    }

    if (isset($_POST['delete_banner'])) {
        $id = (int)$_POST['delete_banner'];
        $stCurr = $pdo->prepare("SELECT * FROM advertisements WHERE id = ? LIMIT 1");
        $stCurr->execute([$id]);
        $currAd = $stCurr->fetch();
        $pos = 'hero';
        if ($currAd) {
            $pos = gwPosFromAdType((string)($currAd['ad_type'] ?? 'main_banner'));
            $pdo->prepare("DELETE FROM advertisements WHERE id = ?")->execute([$id]);
            foreach (['image_url', 'mobile_image_url', 'video_url', 'poster_url'] as $col) {
                $val = (string)($currAd[$col] ?? '');
                if ($val !== '' && strpos($val, 'uploads/banners/') === 0) {
                    $file = $targetDir . basename($val);
                    if (is_file($file)) @unlink($file);
                }
            }
            $_SESSION['gw_ads_success'] = 'Advertisement deleted successfully.';
        }
        gwAdsRedirect($pos);
    }
}

$rawAds = $pdo->query("
    SELECT a.*, {$catExpr} AS category_name, {$prodExpr} AS product_name
    FROM advertisements a
    LEFT JOIN categories c ON a.category_id = c.id
    LEFT JOIN products p ON a.product_id = p.id
    ORDER BY a.display_order ASC, a.id DESC
")->fetchAll();

$groups = ['hero' => [], 'middle' => [], 'lookbook' => []];
foreach ($rawAds as $row) {
    $pos = gwPosFromAdType((string)($row['ad_type'] ?? 'main_banner'));
    $mType = ((string)($row['media_type'] ?? 'image') === 'video') ? 'video' : 'image';
    $row['position'] = $pos;
    $row['media_type'] = $mType;
    $row['image_fixed'] = gwFixMedia((string)($row['image_url'] ?? ''), true);
    $row['mobile_fixed'] = gwFixMedia((string)($row['mobile_image_url'] ?? ''), false);
    $row['video_fixed'] = gwFixMedia((string)($row['video_url'] ?? ''), false);
    $row['poster_fixed'] = gwFixMedia((string)(($row['poster_url'] ?? '') ?: ($row['image_url'] ?? '')), true);
    $row['display_title'] = (string)(($row['title_en'] ?? '') ?: ($row['title_ar'] ?? ''));
    $row['display_sub'] = (string)(($row['sub_title_en'] ?? '') ?: ($row['sub_title_ar'] ?? ''));
    $row['display_btn'] = (string)(($row['btn_text_en'] ?? '') ?: ($row['btn_text_ar'] ?? ''));
    $row['is_active'] = (int)($row['is_active'] ?? 1);
    $groups[$pos][] = $row;
}

$activeTab = (string)($_GET['tab'] ?? 'hero');
if (!in_array($activeTab, GW_POSITIONS, true)) {
    $activeTab = 'hero';
}

$flashSuccess = (string)($_SESSION['gw_ads_success'] ?? '');
$flashError   = (string)($_SESSION['gw_ads_error'] ?? '');
unset($_SESSION['gw_ads_success'], $_SESSION['gw_ads_error']);

$sectionMeta = [
    'hero'     => ['Hero Banners', 'Main homepage top banners & sliders (choose target page, category, image or video).', 'bi-layout-text-window', 'Add Hero Banner'],
    'middle'   => ['Category Banners', 'Banners linked to a specific category or page (Home, Categories, Search).', 'bi-layout-split', 'Add Category Banner'],
    'lookbook' => ['Lookbook Banners', 'Featured lookbook banners linked to a specific mural or product.', 'bi-stars', 'Add Lookbook Banner'],
];

$pageLabels = [
    'home'       => 'Home Page',
    'categories' => 'Categories Page',
    'product'    => 'Product / Mural Page',
    'search'     => 'Search / Filter Page',
];

function gwRenderAdsTable(array $rows, string $pos, string $csrfToken, array $pageLabels): void {
    $isLookbook = ($pos === 'lookbook');
    ?>
    <div class="overflow-x-auto custom-scrollbar">
        <table class="w-full text-left border-collapse min-w-[760px]">
            <thead>
                <tr class="bg-[#fcfcfc] border-b border-gray-100 text-[10px] tracking-[1px] text-gray-500 uppercase">
                    <th class="py-4 px-6 font-bold">Media</th>
                    <?php if ($isLookbook): ?>
                        <th class="py-4 px-6 font-bold">Linked Product</th>
                    <?php else: ?>
                        <th class="py-4 px-6 font-bold">Content</th>
                        <th class="py-4 px-6 font-bold">Page & Category</th>
                    <?php endif; ?>
                    <th class="py-4 px-6 font-bold text-center">Status</th>
                    <th class="py-4 px-6 font-bold text-center">Actions</th>
                </tr>
            </thead>
            <tbody class="text-sm">
            <?php if (empty($rows)): ?>
                <tr>
                    <td colspan="<?= $isLookbook ? 4 : 5 ?>" class="py-14 text-center">
                        <i class="bi bi-images text-3xl text-gray-300"></i>
                        <p class="mt-2 font-bold text-gray-500 text-sm">No banners in this section yet.</p>
                    </td>
                </tr>
            <?php else: foreach ($rows as $row): ?>
                <?php
                    $adId = (int)$row['id'];
                    $tpKey = (string)($row['target_page'] ?? 'home');
                    $tpLabel = $pageLabels[$tpKey] ?? ucfirst($tpKey);
                    $jsPayload = json_encode([
                        'id'               => $adId,
                        'position'         => $row['position'],
                        'media_type'       => $row['media_type'],
                        'target_page'      => $tpKey,
                        'title_en'         => (string)($row['title_en'] ?? ''),
                        'title_ar'         => (string)($row['title_ar'] ?? ''),
                        'sub_title_en'     => (string)($row['sub_title_en'] ?? ''),
                        'sub_title_ar'     => (string)($row['sub_title_ar'] ?? ''),
                        'btn_text_en'      => (string)($row['btn_text_en'] ?? ''),
                        'btn_text_ar'      => (string)($row['btn_text_ar'] ?? ''),
                        'link_url'         => (string)($row['redirect_url'] ?? ''),
                        'category_id'      => (string)($row['category_id'] ?? ''),
                        'product_id'       => (string)($row['product_id'] ?? ''),
                        'image_url'        => (string)($row['image_url'] ?? ''),
                        'mobile_image_url' => (string)($row['mobile_image_url'] ?? ''),
                        'video_url'        => (string)($row['video_url'] ?? ''),
                        'poster_url'       => (string)($row['poster_url'] ?? ''),
                        'image_fixed'      => (string)$row['image_fixed'],
                        'mobile_fixed'     => (string)$row['mobile_fixed'],
                        'video_fixed'      => (string)$row['video_fixed'],
                        'poster_fixed'     => (string)$row['poster_fixed'],
                        'is_active'        => (int)$row['is_active'],
                    ], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG);
                ?>
                <tr class="border-b border-gray-50 hover:bg-[#f6f6f6] transition-colors">
                    <td class="py-4 px-6">
                        <div class="flex items-center gap-2">
                            <?php if ($row['media_type'] === 'video'): ?>
                                <button type="button"
                                        data-vid="<?= e((string)$row['video_fixed']) ?>"
                                        data-poster="<?= e((string)$row['poster_fixed']) ?>"
                                        onclick="openVideoPreview(this)"
                                        class="relative w-14 h-14 overflow-hidden border border-gray-200 bg-black flex-shrink-0 cursor-pointer">
                                    <img src="<?= e((string)$row['poster_fixed']) ?>" class="w-full h-full object-cover opacity-85" alt="" onerror="this.onerror=null;this.src='<?= GW_NO_IMG ?>'">
                                    <span class="absolute inset-0 flex items-center justify-center bg-black/30 text-white"><i class="bi bi-play-fill text-lg"></i></span>
                                </button>
                            <?php else: ?>
                                <img src="<?= e((string)$row['image_fixed']) ?>"
                                     data-src="<?= e((string)$row['image_fixed']) ?>"
                                     onclick="openImgPreview(this.dataset.src)"
                                     class="w-14 h-14 object-cover border border-gray-200 bg-gray-50 flex-shrink-0 cursor-pointer"
                                     alt="" onerror="this.onerror=null;this.src='<?= GW_NO_IMG ?>'">
                                <?php if ($row['mobile_fixed'] !== ''): ?>
                                    <img src="<?= e((string)$row['mobile_fixed']) ?>"
                                         data-src="<?= e((string)$row['mobile_fixed']) ?>"
                                         onclick="openImgPreview(this.dataset.src)"
                                         class="w-14 h-14 object-cover border border-gray-200 bg-gray-50 flex-shrink-0 cursor-pointer"
                                         alt="" onerror="this.onerror=null;this.src='<?= GW_NO_IMG ?>'">
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </td>

                    <?php if ($isLookbook): ?>
                        <td class="py-4 px-6">
                            <?php if (!empty($row['product_id']) && !empty($row['product_name'])): ?>
                                <div class="font-bold text-black"><?= e((string)$row['product_name']) ?></div>
                                <div class="text-xs text-gray-400 font-bold">ID #<?= (int)$row['product_id'] ?></div>
                            <?php else: ?>
                                <span class="text-xs text-gray-400 italic">No product linked</span>
                            <?php endif; ?>
                        </td>
                    <?php else: ?>
                        <td class="py-4 px-6">
                            <span class="inline-block px-2 py-0.5 text-[9px] font-black uppercase tracking-wider border border-gray-200 bg-[#fcfcfc] text-gray-600">
                                <?= e(strtoupper((string)$row['media_type'])) ?>
                            </span>
                            <?php if ($row['display_title'] !== ''): ?>
                                <div class="font-bold text-black mt-1"><?= e($row['display_title']) ?></div>
                            <?php endif; ?>
                            <?php if ($row['display_sub'] !== ''): ?>
                                <div class="text-xs text-gray-500 line-clamp-1 mt-0.5"><?= e($row['display_sub']) ?></div>
                            <?php endif; ?>
                            <?php if ($row['display_btn'] !== ''): ?>
                                <span class="inline-block mt-1 text-[10px] bg-gray-100 text-gray-700 px-2 py-0.5 font-bold">CTA: <?= e($row['display_btn']) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="py-4 px-6 text-gray-600 font-semibold text-xs">
                            <div class="font-black text-black">Page: <?= e($tpLabel) ?></div>
                            <?php if (!empty($row['category_name'])): ?>
                                <div class="text-xs font-bold text-amber-800 mt-0.5">Category: <?= e((string)$row['category_name']) ?></div>
                            <?php else: ?>
                                <div class="text-[11px] text-gray-400 mt-0.5">All Categories</div>
                            <?php endif; ?>
                            <?php if (!empty($row['redirect_url'])): ?>
                                <div class="text-blue-700 break-all max-w-[240px] mt-0.5"><?= e((string)$row['redirect_url']) ?></div>
                            <?php endif; ?>
                        </td>
                    <?php endif; ?>

                    <td class="py-4 px-6 text-center">
                        <form method="POST" action="advertisements.php" class="inline-block m-0 p-0">
                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                            <input type="hidden" name="toggle_active" value="<?= $adId ?>">
                            <button type="submit" class="px-2.5 py-1 text-[10px] font-black uppercase tracking-[1px] border cursor-pointer <?= $row['is_active'] ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-gray-100 text-gray-400 border-gray-200' ?>">
                                <?= $row['is_active'] ? 'Active' : 'Inactive' ?>
                            </button>
                        </form>
                    </td>

                    <td class="py-4 px-6 text-center">
                        <div class="flex items-center justify-center gap-2">
                            <button type="button"
                                    data-ad='<?= e($jsPayload) ?>'
                                    onclick="openEditAdFromBtn(this)"
                                    title="Edit"
                                    class="w-8 h-8 flex items-center justify-center border border-gray-200 text-gray-500 hover:border-black hover:text-black transition-all cursor-pointer">
                                <i class="bi bi-pencil text-xs"></i>
                            </button>
                            <form method="POST" action="advertisements.php" class="inline-block m-0 p-0" onsubmit="return confirm('Delete this banner?');">
                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                <input type="hidden" name="delete_banner" value="<?= $adId ?>">
                                <button type="submit" title="Delete" class="w-8 h-8 flex items-center justify-center border border-gray-200 text-gray-400 hover:border-red-500 hover:text-red-500 transition-all bg-transparent cursor-pointer">
                                    <i class="bi bi-trash text-xs"></i>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    <?php
}
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Advertisements — Gray Walls Admin</title>
    <link rel="icon" href="../../logo/gray-walls-G-charcoal.png">
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800;900&display=swap" rel="stylesheet">
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        display: ['Cairo', 'sans-serif'],
                        body: ['Cairo', 'sans-serif']
                    }
                }
            }
        };
    </script>
    <style>
        body { font-family: 'Cairo', sans-serif; }
        .font-display { font-family: 'Cairo', sans-serif; letter-spacing: 0; }
        .custom-scrollbar::-webkit-scrollbar { height: 5px; width: 5px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: #f5f3ef; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #d1d5db; }
        .field-label {
            display: block;
            margin-bottom: 6px;
            font-size: 0.7rem;
            font-weight: 800;
            color: #6b7280;
            text-transform: uppercase;
            letter-spacing: .1em;
        }
        .field-input {
            width: 100%;
            height: 44px;
            border: 1px solid #e5e7eb;
            background: #f9f9f9;
            padding: 0 1rem;
            font-size: 0.875rem;
            font-weight: 600;
            color: #111;
            outline: none;
            border-radius: 0;
            transition: border-color .15s, background .15s;
            font-family: 'Cairo', sans-serif;
        }
        .field-input:focus { border-color: #111; background: #fff; }
        .upload-box {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 6px;
            height: 100px;
            border: 1px dashed #d1d5db;
            background: #fcfcfc;
            cursor: pointer;
            transition: border-color .2s, background .2s;
            padding: 8px;
            text-align: center;
        }
        .upload-box:hover { border-color: #000; background: #f6f6f6; }
        .upload-box span { font-size: 0.72rem; font-weight: 700; color: #6b7280; }
        #adModal, #imgModal, #videoModal { display: none; }
        #adModal.open, #imgModal.open, #videoModal.open { display: flex; }
    </style>
</head>
<body class="bg-[#f5f3ef] text-black overflow-hidden flex h-screen">

<?php if (is_file(__DIR__ . '/../includes/aside.php')) { include __DIR__ . '/../includes/aside.php'; } ?>
<div id="sidebarOverlay" class="hidden fixed inset-0 bg-black/60 z-40 md:hidden"></div>

<main class="flex-1 flex flex-col h-full overflow-hidden">
<?php if (is_file(__DIR__ . '/../includes/header.php')) { include __DIR__ . '/../includes/header.php'; } ?>

    <div class="flex-1 overflow-y-auto p-6 md:p-10 custom-scrollbar">
        <div class="mb-8 flex flex-col md:flex-row md:items-end justify-between gap-4">
            <div>
                <h2 class="font-display text-4xl font-black text-black mb-1">Advertisements</h2>
                <p class="text-sm text-gray-500 font-bold">Select target page and category to manage Gray Walls banners and promotions</p>
            </div>
            <button type="button" onclick="openAddAdModal(currentAdsTab)"
                    class="inline-flex items-center gap-2 px-5 py-2.5 bg-black text-white text-[10px] tracking-[2px] font-bold uppercase hover:bg-gray-800 transition-colors self-start md:self-auto cursor-pointer">
                <i class="bi bi-plus-lg"></i> Add Banner
            </button>
        </div>

        <?php if ($flashSuccess !== ''): ?>
            <div class="mb-6 p-4 bg-emerald-50 border border-emerald-200 text-emerald-900 text-xs font-bold flex items-center justify-between">
                <span><?= e($flashSuccess) ?></span>
                <button type="button" onclick="this.parentElement.remove()" class="text-emerald-700 font-black cursor-pointer">×</button>
            </div>
        <?php endif; ?>

        <?php if ($flashError !== ''): ?>
            <div class="mb-6 p-4 bg-rose-50 border border-rose-200 text-rose-900 text-xs font-bold flex items-center justify-between">
                <span><?= e($flashError) ?></span>
                <button type="button" onclick="this.parentElement.remove()" class="text-rose-700 font-black cursor-pointer">×</button>
            </div>
        <?php endif; ?>

        <div class="flex gap-2 overflow-x-auto mb-8 border-b border-gray-200 custom-scrollbar" id="adsTabsBar">
            <?php foreach ($sectionMeta as $key => $meta): ?>
                <button type="button"
                        data-tab-key="<?= e($key) ?>"
                        onclick="switchAdsTab('<?= e($key) ?>')"
                        class="ads-tab-btn flex items-center gap-2 px-5 py-3 border-b-2 -mb-px text-xs font-black uppercase tracking-[1px] whitespace-nowrap cursor-pointer transition-colors <?= $activeTab === $key ? 'border-black text-black' : 'border-transparent text-gray-400 hover:text-black' ?>">
                    <i class="bi <?= e($meta[2]) ?>"></i>
                    <?= e($meta[0]) ?>
                    <span class="px-1.5 py-0.5 bg-gray-100 text-gray-600 text-[10px] font-bold"><?= count($groups[$key]) ?></span>
                </button>
            <?php endforeach; ?>
        </div>

        <?php foreach ($sectionMeta as $key => $meta): ?>
            <section id="sec-<?= e($key) ?>" class="ads-sec-panel bg-white border border-gray-100 mb-8 <?= $activeTab === $key ? '' : 'hidden' ?>">
                <div class="p-6 md:p-8 border-b border-gray-100 flex flex-col md:flex-row md:items-center justify-between gap-4">
                    <div>
                        <h3 class="font-display text-2xl font-black text-black"><?= e($meta[0]) ?></h3>
                        <p class="text-xs text-gray-500 font-bold mt-1"><?= e($meta[1]) ?></p>
                    </div>
                    <button type="button" onclick="openAddAdModal('<?= e($key) ?>')"
                            class="inline-flex items-center gap-2 px-5 py-2.5 bg-black text-white text-[10px] tracking-[2px] font-bold uppercase hover:bg-gray-800 transition-colors self-start md:self-auto cursor-pointer">
                        <i class="bi bi-plus-lg"></i> <?= e($meta[3]) ?>
                    </button>
                </div>
                <?php gwRenderAdsTable($groups[$key], $key, $csrfToken, $pageLabels); ?>
            </section>
        <?php endforeach; ?>
    </div>
</main>

<div id="adModal" class="fixed inset-0 z-[99999] items-center justify-center p-4 overflow-y-auto">
    <div class="fixed inset-0 bg-black/50" onclick="closeAdModal()"></div>
    <div class="relative w-full max-w-2xl bg-white p-6 md:p-8 z-10 max-h-[92vh] overflow-y-auto border border-gray-200">
        <div class="mb-6 flex items-center justify-between border-b border-gray-100 pb-4">
            <div>
                <p class="text-[10px] tracking-[2px] text-gray-400 font-bold uppercase mb-1" id="adModalMode">Add New</p>
                <h4 class="font-display text-2xl font-black text-black" id="adModalTitle">Hero Banner</h4>
            </div>
            <button type="button" onclick="closeAdModal()" class="w-8 h-8 flex items-center justify-center border border-gray-200 text-gray-500 hover:border-black hover:text-black cursor-pointer">
                <i class="bi bi-x-lg text-xs"></i>
            </button>
        </div>

        <form id="adForm" method="POST" action="advertisements.php" enctype="multipart/form-data" class="space-y-5">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="add_banner" id="flag_add" value="1">
            <input type="hidden" name="update_banner" id="flag_upd" value="" disabled>
            <input type="hidden" name="banner_id" id="ad_id" value="0">
            <input type="hidden" name="position" id="ad_position" value="hero">

            <div id="ad_non_lookbook_fields" class="space-y-4">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="field-label">Target Page</label>
                        <select name="target_page" id="ad_target_page" onchange="syncTargetPageLink()" class="field-input">
                            <?php foreach ($pageLabels as $pKey => $pTxt): ?>
                                <option value="<?= e($pKey) ?>"><?= e($pTxt) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="field-label">Category</label>
                        <select name="category_id" id="ad_category_id" onchange="syncTargetPageLink()" class="field-input">
                            <option value="">All Categories</option>
                            <?php foreach ($categoriesList as $cat): ?>
                                <option value="<?= (int)$cat['id'] ?>" data-slug="<?= e((string)($cat['cat_slug'] ?? '')) ?>"><?= e((string)$cat['cat_label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="field-label">Media Type</label>
                        <select name="media_type" id="ad_media_type" onchange="toggleAdMediaMode()" class="field-input">
                            <option value="image">Image</option>
                            <option value="video">Video (MP4 / WebM)</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="field-label">Title (English)</label>
                        <input type="text" name="title_en" id="ad_title_en" class="field-input" placeholder="e.g. Botanical Collection">
                    </div>
                    <div>
                        <label class="field-label">Title (Arabic)</label>
                        <input type="text" name="title_ar" id="ad_title_ar" class="field-input" placeholder="مثال: مجموعة النباتات">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="field-label">Subtitle (English)</label>
                        <input type="text" name="sub_title_en" id="ad_sub_en" class="field-input" placeholder="Short banner description">
                    </div>
                    <div>
                        <label class="field-label">Subtitle (Arabic)</label>
                        <input type="text" name="sub_title_ar" id="ad_sub_ar" class="field-input" placeholder="وصف مختصر للإعلان">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="field-label">Button Text (EN)</label>
                        <input type="text" name="btn_text_en" id="ad_btn_en" class="field-input" placeholder="Explore">
                    </div>
                    <div>
                        <label class="field-label">Button Text (AR)</label>
                        <input type="text" name="btn_text_ar" id="ad_btn_ar" class="field-input" placeholder="استكشف">
                    </div>
                    <div>
                        <label class="field-label">Target Link</label>
                        <input type="text" name="link_url" id="ad_link_url" class="field-input" placeholder="categories.php or search.php?category=...">
                    </div>
                </div>
            </div>

            <div id="ad_lookbook_fields" class="hidden">
                <label class="field-label">Linked Mural / Product</label>
                <select name="product_id" id="ad_product_id" class="field-input">
                    <option value="">Select product...</option>
                    <?php foreach ($productsList as $pr): ?>
                        <option value="<?= (int)$pr['id'] ?>"><?= e((string)$pr['prod_label']) ?> (#<?= (int)$pr['id'] ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div id="ad_image_inputs" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="field-label">Desktop Image</label>
                    <label class="upload-box">
                        <i class="bi bi-image text-base text-gray-500"></i>
                        <span id="ad_lbl_desk">Choose desktop image</span>
                        <input type="file" name="desktop_image" accept="image/*" class="hidden" onchange="showAdFileName(this, 'ad_lbl_desk')">
                    </label>
                    <input type="text" name="image_url_input" id="ad_img_url" class="field-input text-xs mt-2" placeholder="Or image path e.g. uploads/banners/hero.jpg">
                </div>
                <div>
                    <label class="field-label">Mobile Image (Optional)</label>
                    <label class="upload-box">
                        <i class="bi bi-phone text-base text-gray-500"></i>
                        <span id="ad_lbl_mob">Choose mobile image</span>
                        <input type="file" name="mobile_image" accept="image/*" class="hidden" onchange="showAdFileName(this, 'ad_lbl_mob')">
                    </label>
                </div>
            </div>

            <div id="ad_video_inputs" class="hidden grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="field-label">Video File (MP4 / WebM)</label>
                    <label class="upload-box">
                        <i class="bi bi-camera-video text-base text-gray-500"></i>
                        <span id="ad_lbl_vid">Choose video file</span>
                        <input type="file" name="video_file" accept="video/mp4,video/webm,video/quicktime" class="hidden" onchange="showAdFileName(this, 'ad_lbl_vid')">
                    </label>
                    <input type="text" name="video_url_input" id="ad_vid_url" class="field-input text-xs mt-2" placeholder="Or video path e.g. assets/videos/project-1.mp4">
                </div>
                <div>
                    <label class="field-label">Video Poster Image</label>
                    <label class="upload-box">
                        <i class="bi bi-image text-base text-gray-500"></i>
                        <span id="ad_lbl_post">Choose poster image</span>
                        <input type="file" name="video_poster" accept="image/*" class="hidden" onchange="showAdFileName(this, 'ad_lbl_post')">
                    </label>
                </div>
            </div>

            <div class="pt-1">
                <label class="inline-flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" name="is_active" id="ad_is_active" value="1" checked class="w-4 h-4 accent-black">
                    <span class="text-xs font-black text-black uppercase tracking-[1px]">Active Banner</span>
                </label>
            </div>

            <div class="flex items-center justify-end gap-3 pt-4 border-t border-gray-100">
                <button type="button" onclick="closeAdModal()" class="px-5 py-2.5 border border-gray-200 text-xs font-bold text-gray-600 uppercase hover:border-black hover:text-black cursor-pointer">Cancel</button>
                <button type="submit" class="px-6 py-2.5 bg-black text-white text-xs font-bold uppercase hover:bg-gray-800 cursor-pointer">Save Banner</button>
            </div>
        </form>
    </div>
</div>

<div id="imgModal" class="fixed inset-0 z-[999999] items-center justify-center p-4">
    <div class="fixed inset-0 bg-black/75" onclick="closeImgPreview()"></div>
    <div class="relative max-w-4xl w-full z-10">
        <img id="imgPreviewEl" src="" class="max-h-[85vh] w-full object-contain bg-black" alt="">
        <button type="button" onclick="closeImgPreview()" class="mt-3 px-4 py-2 bg-white text-black text-xs font-bold uppercase cursor-pointer">Close</button>
    </div>
</div>

<div id="videoModal" class="fixed inset-0 z-[999999] items-center justify-center p-4">
    <div class="fixed inset-0 bg-black/80" onclick="closeVideoPreview()"></div>
    <div class="relative max-w-4xl w-full bg-black p-3 z-10">
        <video id="videoPreviewEl" src="" poster="" controls playsinline autoplay muted class="w-full max-h-[80vh] object-contain bg-black"></video>
        <button type="button" onclick="closeVideoPreview()" class="mt-3 px-4 py-2 bg-white text-black text-xs font-bold uppercase cursor-pointer">Close</button>
    </div>
</div>

<script>
const sidebar  = document.getElementById('adminSidebar');
const overlay  = document.getElementById('sidebarOverlay');
const openBtn  = document.getElementById('mobileMenuBtn');
const closeBtn = document.getElementById('closeSidebarBtn');
function openSidebar()  { if (sidebar) { sidebar.classList.remove('hidden'); sidebar.classList.add('flex','fixed','inset-y-0','left-0','z-50'); } if (overlay) overlay.classList.remove('hidden'); document.body.classList.add('overflow-hidden'); }
function closeSidebar() { if (sidebar) { sidebar.classList.add('hidden'); sidebar.classList.remove('flex','fixed','inset-y-0','left-0','z-50'); } if (overlay) overlay.classList.add('hidden'); document.body.classList.remove('overflow-hidden'); }
if (openBtn) openBtn.addEventListener('click', openSidebar);
if (closeBtn) closeBtn.addEventListener('click', closeSidebar);
if (overlay) overlay.addEventListener('click', closeSidebar);

var currentAdsTab = <?= json_encode($activeTab) ?>;

function switchAdsTab(key) {
    currentAdsTab = key;
    document.querySelectorAll('.ads-tab-btn').forEach(function(btn) {
        var active = btn.getAttribute('data-tab-key') === key;
        btn.classList.toggle('border-black', active);
        btn.classList.toggle('text-black', active);
        btn.classList.toggle('border-transparent', !active);
        btn.classList.toggle('text-gray-400', !active);
    });
    document.querySelectorAll('.ads-sec-panel').forEach(function(sec) {
        sec.classList.toggle('hidden', sec.id !== ('sec-' + key));
    });
}

function showAdFileName(input, lblId) {
    if (!input.files || !input.files[0]) return;
    var lbl = document.getElementById(lblId);
    if (lbl) lbl.textContent = input.files[0].name;
}

function toggleAdMediaMode() {
    var mType = document.getElementById('ad_media_type').value;
    var isVid = (mType === 'video');
    document.getElementById('ad_image_inputs').classList.toggle('hidden', isVid);
    document.getElementById('ad_image_inputs').classList.toggle('grid', !isVid);
    document.getElementById('ad_video_inputs').classList.toggle('hidden', !isVid);
    document.getElementById('ad_video_inputs').classList.toggle('grid', isVid);
}

function syncTargetPageLink() {
    var pageSel = document.getElementById('ad_target_page');
    var catSel = document.getElementById('ad_category_id');
    var linkInp = document.getElementById('ad_link_url');
    if (!pageSel || !catSel || !linkInp) return;

    var pVal = pageSel.value;
    var opt = catSel.options[catSel.selectedIndex];
    var slug = opt ? (opt.getAttribute('data-slug') || '') : '';

    if (linkInp.dataset.manual !== '1') {
        if (pVal === 'categories' || pVal === 'search') {
            linkInp.value = slug ? ('search.php?category=' + encodeURIComponent(slug)) : 'categories.php';
        } else if (pVal === 'product') {
            linkInp.value = 'product.php';
        } else {
            linkInp.value = 'index.php';
        }
    }
}

document.getElementById('ad_link_url').addEventListener('input', function() {
    this.dataset.manual = this.value.trim() !== '' ? '1' : '';
});

function applyAdPositionUI(pos) {
    var isLookbook = (pos === 'lookbook');
    document.getElementById('ad_non_lookbook_fields').classList.toggle('hidden', isLookbook);
    document.getElementById('ad_lookbook_fields').classList.toggle('hidden', !isLookbook);
    if (isLookbook) {
        document.getElementById('ad_media_type').value = 'image';
    }
    toggleAdMediaMode();
}

function openAddAdModal(pos) {
    pos = pos || 'hero';
    document.getElementById('adModalMode').textContent = 'Add New';
    document.getElementById('adModalTitle').textContent = pos === 'middle' ? 'Category Banner' : (pos === 'lookbook' ? 'Lookbook Banner' : 'Hero Banner');
    document.getElementById('flag_add').disabled = false;
    document.getElementById('flag_upd').disabled = true;
    document.getElementById('ad_id').value = 0;
    document.getElementById('ad_position').value = pos;
    document.getElementById('ad_target_page').value = pos === 'middle' ? 'categories' : 'home';
    document.getElementById('ad_media_type').value = 'image';
    document.getElementById('ad_title_en').value = '';
    document.getElementById('ad_title_ar').value = '';
    document.getElementById('ad_sub_en').value = '';
    document.getElementById('ad_sub_ar').value = '';
    document.getElementById('ad_btn_en').value = '';
    document.getElementById('ad_btn_ar').value = '';
    document.getElementById('ad_category_id').value = '';
    document.getElementById('ad_product_id').value = '';
    document.getElementById('ad_img_url').value = '';
    document.getElementById('ad_vid_url').value = '';
    document.getElementById('ad_is_active').checked = true;
    document.getElementById('ad_lbl_desk').textContent = 'Choose desktop image';
    document.getElementById('ad_lbl_mob').textContent = 'Choose mobile image';
    document.getElementById('ad_lbl_vid').textContent = 'Choose video file';
    document.getElementById('ad_lbl_post').textContent = 'Choose poster image';
    var linkInp = document.getElementById('ad_link_url');
    linkInp.dataset.manual = '';
    linkInp.value = '';
    applyAdPositionUI(pos);
    syncTargetPageLink();
    document.getElementById('adModal').classList.add('open');
}

function openEditAdFromBtn(btn) {
    var ad = JSON.parse(btn.getAttribute('data-ad') || '{}');
    var pos = ad.position || 'hero';
    document.getElementById('adModalMode').textContent = 'Edit Banner #' + (ad.id || '');
    document.getElementById('adModalTitle').textContent = pos === 'middle' ? 'Category Banner' : (pos === 'lookbook' ? 'Lookbook Banner' : 'Hero Banner');
    document.getElementById('flag_add').disabled = true;
    document.getElementById('flag_upd').disabled = false;
    document.getElementById('ad_id').value = ad.id || 0;
    document.getElementById('ad_position').value = pos;
    document.getElementById('ad_target_page').value = ad.target_page || (pos === 'middle' ? 'categories' : 'home');
    document.getElementById('ad_media_type').value = (pos === 'lookbook') ? 'image' : (ad.media_type || 'image');
    document.getElementById('ad_title_en').value = ad.title_en || '';
    document.getElementById('ad_title_ar').value = ad.title_ar || '';
    document.getElementById('ad_sub_en').value = ad.sub_title_en || '';
    document.getElementById('ad_sub_ar').value = ad.sub_title_ar || '';
    document.getElementById('ad_btn_en').value = ad.btn_text_en || '';
    document.getElementById('ad_btn_ar').value = ad.btn_text_ar || '';
    var linkInp = document.getElementById('ad_link_url');
    linkInp.value = ad.link_url || '';
    linkInp.dataset.manual = (ad.link_url || '').trim() !== '' ? '1' : '';
    document.getElementById('ad_category_id').value = ad.category_id || '';
    document.getElementById('ad_product_id').value = ad.product_id || '';
    document.getElementById('ad_img_url').value = ad.image_url || '';
    document.getElementById('ad_vid_url').value = ad.video_url || '';
    document.getElementById('ad_is_active').checked = (parseInt(ad.is_active, 10) === 1);
    document.getElementById('ad_lbl_desk').textContent = 'Choose desktop image';
    document.getElementById('ad_lbl_mob').textContent = 'Choose mobile image';
    document.getElementById('ad_lbl_vid').textContent = 'Choose video file';
    document.getElementById('ad_lbl_post').textContent = 'Choose poster image';
    applyAdPositionUI(pos);
    document.getElementById('adModal').classList.add('open');
}

function closeAdModal() {
    document.getElementById('adModal').classList.remove('open');
}

function openImgPreview(src) {
    document.getElementById('imgPreviewEl').src = src;
    document.getElementById('imgModal').classList.add('open');
}

function closeImgPreview() {
    document.getElementById('imgModal').classList.remove('open');
}

function openVideoPreview(btn) {
    var el = document.getElementById('videoPreviewEl');
    el.src = btn.getAttribute('data-vid') || '';
    el.poster = btn.getAttribute('data-poster') || '';
    document.getElementById('videoModal').classList.add('open');
}

function closeVideoPreview() {
    var el = document.getElementById('videoPreviewEl');
    if (el) el.pause();
    document.getElementById('videoModal').classList.remove('open');
}
</script>
</body>
</html>