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

function gwSlug(string $txt): string {
    $s = strtolower(trim($txt));
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    $s = trim((string)$s, '-');
    return $s !== '' ? $s : ('mural-' . time());
}

function gwUploadSingle(array $file, string $targetDir, string $prefix): ?string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return null;
    }
    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return null;
    }
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? (string)finfo_file($finfo, $tmp) : '';
    if ($finfo) {
        finfo_close($finfo);
    }
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
        'video/mp4'  => 'mp4',
        'video/webm' => 'webm',
        'video/quicktime' => 'mov',
    ];
    if (!isset($allowed[$mime])) {
        return null;
    }
    $ext = $allowed[$mime];
    $filename = $prefix . bin2hex(random_bytes(6)) . '.' . $ext;
    $dest = rtrim($targetDir, '/') . '/' . $filename;
    if (move_uploaded_file($tmp, $dest)) {
        return 'uploads/products/' . $filename;
    }
    return null;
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

$pdo->exec("
    CREATE TABLE IF NOT EXISTS product_media (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        product_id INT UNSIGNED NOT NULL,
        media_type VARCHAR(20) NOT NULL DEFAULT 'img',
        src VARCHAR(255) NOT NULL,
        poster VARCHAR(255) DEFAULT NULL,
        alt_en VARCHAR(255) DEFAULT NULL,
        alt_ar VARCHAR(255) DEFAULT NULL,
        sort_order INT NOT NULL DEFAULT 0,
        KEY (product_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$pdo->exec("
    CREATE TABLE IF NOT EXISTS product_colorways (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        product_id INT UNSIGNED NOT NULL,
        name_en VARCHAR(100) NOT NULL DEFAULT 'Default',
        name_ar VARCHAR(100) NOT NULL DEFAULT 'افتراضي',
        image_src VARCHAR(255) NOT NULL,
        swatch_hex VARCHAR(20) NOT NULL DEFAULT '#1E1E1C',
        sort_order INT NOT NULL DEFAULT 0,
        KEY (product_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$pdo->exec("
    CREATE TABLE IF NOT EXISTS product_specs (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        product_id INT UNSIGNED NOT NULL,
        label_en VARCHAR(150) NOT NULL,
        label_ar VARCHAR(150) NOT NULL,
        value_en VARCHAR(255) NOT NULL,
        value_ar VARCHAR(255) NOT NULL,
        sort_order INT NOT NULL DEFAULT 0,
        KEY (product_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$pdo->exec("
    CREATE TABLE IF NOT EXISTS product_reels (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        product_id INT UNSIGNED NOT NULL,
        title_en VARCHAR(255) NOT NULL DEFAULT '',
        title_ar VARCHAR(255) NOT NULL DEFAULT '',
        subtitle_en VARCHAR(255) DEFAULT '',
        subtitle_ar VARCHAR(255) DEFAULT '',
        tag_en VARCHAR(100) DEFAULT 'Installation',
        tag_ar VARCHAR(100) DEFAULT 'تركيب',
        duration VARCHAR(30) DEFAULT '0:35',
        poster_src VARCHAR(255) NOT NULL,
        video_src VARCHAR(255) NOT NULL,
        sort_order INT NOT NULL DEFAULT 0,
        KEY (product_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$pdo->exec("
    CREATE TABLE IF NOT EXISTS product_before_after (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        product_id INT UNSIGNED NOT NULL,
        title_en VARCHAR(255) NOT NULL DEFAULT '',
        title_ar VARCHAR(255) NOT NULL DEFAULT '',
        material_en VARCHAR(100) DEFAULT 'Non-woven',
        material_ar VARCHAR(100) DEFAULT 'نان وفن',
        before_src VARCHAR(255) NOT NULL,
        after_src VARCHAR(255) NOT NULL,
        sort_order INT NOT NULL DEFAULT 0,
        KEY (product_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$prodCols = $pdo->query("SHOW COLUMNS FROM products")->fetchAll(PDO::FETCH_COLUMN);
$neededCols = [
    'sku' => "VARCHAR(64) DEFAULT NULL",
    'short_desc_en' => "TEXT DEFAULT NULL",
    'short_desc_ar' => "TEXT DEFAULT NULL",
    'story_title_en' => "VARCHAR(255) DEFAULT NULL",
    'story_title_ar' => "VARCHAR(255) DEFAULT NULL",
    'story_desc_en' => "TEXT DEFAULT NULL",
    'story_desc_ar' => "TEXT DEFAULT NULL",
    'detail_img' => "VARCHAR(255) DEFAULT NULL",
    'alt_img' => "VARCHAR(255) DEFAULT NULL",
    'base_price' => "DECIMAL(10,2) NOT NULL DEFAULT 690.00",
    'old_price' => "DECIMAL(10,2) DEFAULT NULL",
    'discount_pct' => "INT NOT NULL DEFAULT 0",
    'is_active' => "TINYINT(1) NOT NULL DEFAULT 1"
];
foreach ($neededCols as $colName => $colDef) {
    if (!in_array($colName, $prodCols, true)) {
        $pdo->exec("ALTER TABLE products ADD COLUMN {$colName} {$colDef}");
    }
}

$uploadDir = __DIR__ . '/../../uploads/products/';
if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0755, true);
}

$errorMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_product'])) {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedToken)) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }

    $nameEn = trim((string)($_POST['name_en'] ?? ''));
    $nameAr = trim((string)($_POST['name_ar'] ?? ''));
    if ($nameEn === '' && $nameAr !== '') {
        $nameEn = $nameAr;
    }
    if ($nameAr === '' && $nameEn !== '') {
        $nameAr = $nameEn;
    }

    $sku = trim((string)($_POST['sku'] ?? ''));
    if ($sku === '') {
        $sku = 'GW-' . rand(1000, 9999);
    }

    $categoryId = (int)($_POST['category_id'] ?? 0);
    $basePrice = max(0.0, (float)($_POST['base_price'] ?? 690));
    $oldPriceRaw = trim((string)($_POST['old_price'] ?? ''));
    $oldPrice = ($oldPriceRaw !== '' && (float)$oldPriceRaw > 0) ? (float)$oldPriceRaw : null;
    $discountPct = max(0, min(95, (int)($_POST['discount_pct'] ?? 0)));
    $isActive = !empty($_POST['is_active']) ? 1 : 0;

    $shortDescEn = trim((string)($_POST['short_desc_en'] ?? ''));
    $shortDescAr = trim((string)($_POST['short_desc_ar'] ?? ''));
    if ($shortDescEn === '' && $shortDescAr !== '') $shortDescEn = $shortDescAr;
    if ($shortDescAr === '' && $shortDescEn !== '') $shortDescAr = $shortDescEn;

    $storyTitleEn = trim((string)($_POST['story_title_en'] ?? ''));
    $storyTitleAr = trim((string)($_POST['story_title_ar'] ?? ''));
    $storyDescEn = trim((string)($_POST['story_desc_en'] ?? ''));
    $storyDescAr = trim((string)($_POST['story_desc_ar'] ?? ''));

    $mainImgUploaded = !empty($_FILES['main_image']) ? gwUploadSingle($_FILES['main_image'], $uploadDir, 'main_') : null;
    $altImgUploaded = !empty($_FILES['alt_image']) ? gwUploadSingle($_FILES['alt_image'], $uploadDir, 'alt_') : null;

    if ($nameEn === '') {
        $errorMsg = 'Please enter mural name.';
    } else {
        if ($categoryId <= 0) {
            $catVal = $pdo->query("SELECT id FROM categories ORDER BY id ASC LIMIT 1")->fetchColumn();
            $categoryId = $catVal ? (int)$catVal : 1;
        }

        $slug = gwSlug($nameEn);
        $chkSlug = $pdo->prepare("SELECT COUNT(*) FROM products WHERE slug = ?");
        $chkSlug->execute([$slug]);
        if ((int)$chkSlug->fetchColumn() > 0) {
            $slug .= '-' . substr(bin2hex(random_bytes(2)), 0, 4);
        }

        $detailImg = $mainImgUploaded ?? '1448375240586-882707db888b';
        $altImg = $altImgUploaded ?? $detailImg;

        $pdo->beginTransaction();

        $stmtIns = $pdo->prepare("
            INSERT INTO products (
                slug, name_en, name_ar, sku, category_id, base_price, old_price, discount_pct,
                is_active, short_desc_en, short_desc_ar, story_title_en, story_title_ar,
                story_desc_en, story_desc_ar, detail_img, alt_img
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmtIns->execute([
            $slug, $nameEn, $nameAr, $sku, $categoryId, $basePrice, $oldPrice, $discountPct,
            $isActive, $shortDescEn, $shortDescAr, $storyTitleEn, $storyTitleAr,
            $storyDescEn, $storyDescAr, $detailImg, $altImg
        ]);
        $newPid = (int)$pdo->lastInsertId();

        $sortMed = 1;
        $stmtMed = $pdo->prepare("INSERT INTO product_media (product_id, media_type, src, poster, alt_en, alt_ar, sort_order) VALUES (?, 'img', ?, NULL, ?, ?, ?)");
        $stmtMed->execute([$newPid, $detailImg, $nameEn, $nameAr, $sortMed++]);

        if (!empty($_FILES['gallery']['name']) && is_array($_FILES['gallery']['name'])) {
            $gCount = count($_FILES['gallery']['name']);
            for ($k = 0; $k < $gCount; $k++) {
                if (isset($_FILES['gallery']['error'][$k]) && $_FILES['gallery']['error'][$k] === UPLOAD_ERR_OK) {
                    $itemFile = [
                        'name'     => $_FILES['gallery']['name'][$k],
                        'type'     => $_FILES['gallery']['type'][$k],
                        'tmp_name' => $_FILES['gallery']['tmp_name'][$k],
                        'error'    => $_FILES['gallery']['error'][$k],
                        'size'     => $_FILES['gallery']['size'][$k]
                    ];
                    $gUp = gwUploadSingle($itemFile, $uploadDir, 'gal_' . $newPid . '_');
                    if ($gUp !== null) {
                        $stmtMed->execute([$newPid, $gUp, $nameEn . ' view', $nameAr . ' زاوية', $sortMed++]);
                    }
                }
            }
        }

        $videoSrcInput = trim((string)($_POST['video_src'] ?? ''));
        $vidUpload = !empty($_FILES['video_file']) ? gwUploadSingle($_FILES['video_file'], $uploadDir, 'vid_' . $newPid . '_') : null;
        $finalVid = $vidUpload ?? ($videoSrcInput !== '' ? $videoSrcInput : null);
        if ($finalVid !== null) {
            $stmtVid = $pdo->prepare("INSERT INTO product_media (product_id, media_type, src, poster, alt_en, alt_ar, sort_order) VALUES (?, 'vid', ?, ?, ?, ?, ?)");
            $stmtVid->execute([$newPid, $finalVid, $detailImg, $nameEn . ' video', $nameAr . ' فيديو', $sortMed++]);
        }

        $colorsPost = $_POST['colorways'] ?? [];
        $stmtCw = $pdo->prepare("INSERT INTO product_colorways (product_id, name_en, name_ar, image_src, swatch_hex, sort_order) VALUES (?, ?, ?, ?, ?, ?)");
        $cwCount = 0;

        foreach ($colorsPost as $cIdx => $cwItem) {
            $cEn = trim((string)($cwItem['name_en'] ?? ''));
            $cAr = trim((string)($cwItem['name_ar'] ?? ''));
            if ($cEn === '' && $cAr === '') continue;
            if ($cEn === '') $cEn = $cAr;
            if ($cAr === '') $cAr = $cEn;

            $hex = trim((string)($cwItem['hex'] ?? '#1E1E1C'));
            if (!preg_match('/^#[0-9a-fA-F]{6}$/', $hex)) {
                $hex = '#1E1E1C';
            }

            $cwImg = null;
            if (!empty($_FILES['colorways']['name'][$cIdx]['image'])) {
                $cwFile = [
                    'name'     => $_FILES['colorways']['name'][$cIdx]['image'],
                    'type'     => $_FILES['colorways']['type'][$cIdx]['image'],
                    'tmp_name' => $_FILES['colorways']['tmp_name'][$cIdx]['image'],
                    'error'    => $_FILES['colorways']['error'][$cIdx]['image'],
                    'size'     => $_FILES['colorways']['size'][$cIdx]['image']
                ];
                $cwImg = gwUploadSingle($cwFile, $uploadDir, 'cw_' . $newPid . '_');
            }
            if ($cwImg === null) {
                $cwImg = $detailImg;
            }

            $stmtCw->execute([$newPid, $cEn, $cAr, $cwImg, $hex, ++$cwCount]);
        }

        if ($cwCount === 0) {
            $stmtCw->execute([$newPid, 'Default', 'افتراضي', $detailImg, '#1E1E1C', 1]);
        }

        $specsPost = $_POST['specs'] ?? [];
        $stmtSp = $pdo->prepare("INSERT INTO product_specs (product_id, label_en, label_ar, value_en, value_ar, sort_order) VALUES (?, ?, ?, ?, ?, ?)");
        $spCount = 0;

        foreach ($specsPost as $sItem) {
            $lEn = trim((string)($sItem['label_en'] ?? ''));
            $lAr = trim((string)($sItem['label_ar'] ?? ''));
            $vEn = trim((string)($sItem['value_en'] ?? ''));
            $vAr = trim((string)($sItem['value_ar'] ?? ''));
            if ($lEn === '' && $vEn === '' && $lAr === '' && $vAr === '') continue;
            if ($lEn === '') $lEn = $lAr;
            if ($lAr === '') $lAr = $lEn;
            if ($vEn === '') $vEn = $vAr;
            if ($vAr === '') $vAr = $vEn;

            $stmtSp->execute([$newPid, $lEn, $lAr, $vEn, $vAr, ++$spCount]);
        }

        if ($spCount === 0) {
            $defaultSpecs = [
                ['Print Technology', 'تقنية الطباعة', 'HP Latex Water-based Odourless', 'أحبار إتش بي لاتكس مائية بدون رائحة'],
                ['Substrate Origin', 'بلد المنشأ', 'European Certified Non-Woven & Vinyl', 'خامات أوروبية معتمدة نان-وفن وفينيل'],
                ['Panel Width', 'عرض الشريحة', '65 cm – 105 cm custom seamless strip', 'من ٦٥ إلى ١٠٥ سم حسب مقاس جدارك']
            ];
            foreach ($defaultSpecs as $ds) {
                $stmtSp->execute([$newPid, $ds[0], $ds[1], $ds[2], $ds[3], ++$spCount]);
            }
        }

        $reelsPost = $_POST['reels'] ?? [];
        $stmtRl = $pdo->prepare("INSERT INTO product_reels (product_id, title_en, title_ar, subtitle_en, subtitle_ar, tag_en, tag_ar, duration, poster_src, video_src, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $rlCount = 0;

        foreach ($reelsPost as $rIdx => $rItem) {
            $rTitleEn = trim((string)($rItem['title_en'] ?? ''));
            $rTitleAr = trim((string)($rItem['title_ar'] ?? ''));
            $rVidUrl  = trim((string)($rItem['video_src'] ?? ''));

            $rVid = null;
            if (!empty($_FILES['reels']['name'][$rIdx]['video'])) {
                $vFile = [
                    'name'     => $_FILES['reels']['name'][$rIdx]['video'],
                    'type'     => $_FILES['reels']['type'][$rIdx]['video'],
                    'tmp_name' => $_FILES['reels']['tmp_name'][$rIdx]['video'],
                    'error'    => $_FILES['reels']['error'][$rIdx]['video'],
                    'size'     => $_FILES['reels']['size'][$rIdx]['video']
                ];
                $rVid = gwUploadSingle($vFile, $uploadDir, 'rl_v_' . $newPid . '_');
            }
            if ($rVid === null && $rVidUrl !== '') {
                $rVid = $rVidUrl;
            }

            if ($rTitleEn === '' && $rTitleAr === '' && $rVid === null) {
                continue;
            }
            if ($rTitleEn === '') $rTitleEn = ($rTitleAr !== '' ? $rTitleAr : ($nameEn . ' Reel'));
            if ($rTitleAr === '') $rTitleAr = $rTitleEn;

            $rSubEn = trim((string)($rItem['subtitle_en'] ?? ''));
            $rSubAr = trim((string)($rItem['subtitle_ar'] ?? ''));
            $rTagEn = trim((string)($rItem['tag_en'] ?? 'Installation'));
            $rTagAr = trim((string)($rItem['tag_ar'] ?? 'تركيب'));
            $rDur   = trim((string)($rItem['duration'] ?? '0:35'));

            $rPoster = null;
            if (!empty($_FILES['reels']['name'][$rIdx]['poster'])) {
                $pFile = [
                    'name'     => $_FILES['reels']['name'][$rIdx]['poster'],
                    'type'     => $_FILES['reels']['type'][$rIdx]['poster'],
                    'tmp_name' => $_FILES['reels']['tmp_name'][$rIdx]['poster'],
                    'error'    => $_FILES['reels']['error'][$rIdx]['poster'],
                    'size'     => $_FILES['reels']['size'][$rIdx]['poster']
                ];
                $rPoster = gwUploadSingle($pFile, $uploadDir, 'rl_p_' . $newPid . '_');
            }
            if ($rPoster === null) {
                $rPoster = $detailImg;
            }

            if ($rVid === null) {
                $rVid = 'assets/videos/project-1.mp4';
            }

            $stmtRl->execute([$newPid, $rTitleEn, $rTitleAr, $rSubEn, $rSubAr, $rTagEn, $rTagAr, $rDur, $rPoster, $rVid, ++$rlCount]);
        }

        $baPost = $_POST['ba'] ?? [];
        $stmtBa = $pdo->prepare("INSERT INTO product_before_after (product_id, title_en, title_ar, material_en, material_ar, before_src, after_src, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $baCount = 0;

        foreach ($baPost as $bIdx => $bItem) {
            $bTitleEn = trim((string)($bItem['title_en'] ?? ''));
            $bTitleAr = trim((string)($bItem['title_ar'] ?? ''));
            $bMatEn = trim((string)($bItem['material_en'] ?? 'Non-woven'));
            $bMatAr = trim((string)($bItem['material_ar'] ?? 'نان وفن'));

            $beforeImg = null;
            if (!empty($_FILES['ba']['name'][$bIdx]['before_image'])) {
                $bFile = [
                    'name'     => $_FILES['ba']['name'][$bIdx]['before_image'],
                    'type'     => $_FILES['ba']['type'][$bIdx]['before_image'],
                    'tmp_name' => $_FILES['ba']['tmp_name'][$bIdx]['before_image'],
                    'error'    => $_FILES['ba']['error'][$bIdx]['before_image'],
                    'size'     => $_FILES['ba']['size'][$bIdx]['before_image']
                ];
                $beforeImg = gwUploadSingle($bFile, $uploadDir, 'ba_bef_' . $newPid . '_');
            }

            $afterImg = null;
            if (!empty($_FILES['ba']['name'][$bIdx]['after_image'])) {
                $aFile = [
                    'name'     => $_FILES['ba']['name'][$bIdx]['after_image'],
                    'type'     => $_FILES['ba']['type'][$bIdx]['after_image'],
                    'tmp_name' => $_FILES['ba']['tmp_name'][$bIdx]['after_image'],
                    'error'    => $_FILES['ba']['error'][$bIdx]['after_image'],
                    'size'     => $_FILES['ba']['size'][$bIdx]['after_image']
                ];
                $afterImg = gwUploadSingle($aFile, $uploadDir, 'ba_aft_' . $newPid . '_');
            }

            if ($bTitleEn === '' && $bTitleAr === '' && $beforeImg === null && $afterImg === null) {
                continue;
            }
            if ($bTitleEn === '') $bTitleEn = ($bTitleAr !== '' ? $bTitleAr : ($nameEn . ' Transformation'));
            if ($bTitleAr === '') $bTitleAr = $bTitleEn;
            if ($beforeImg === null) $beforeImg = '1618221195710-dd6b41faaea6';
            if ($afterImg === null) $afterImg = $detailImg;

            $stmtBa->execute([$newPid, $bTitleEn, $bTitleAr, $bMatEn, $bMatAr, $beforeImg, $afterImg, ++$baCount]);
        }

        $pdo->commit();

        header('Location: products.php?msg=added');
        exit;
    }
}

$categoriesList = $pdo->query("SELECT id, name_en, name_ar FROM categories ORDER BY id ASC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add Mural — Gray Walls Admin</title>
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
                        body:    ['Cairo', 'sans-serif'],
                    }
                }
            }
        }
    </script>
    <style>
        body { font-family: 'Cairo', sans-serif; }
        .font-display { font-family: 'Cairo', sans-serif; letter-spacing: 0; }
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
        .custom-scrollbar::-webkit-scrollbar { height: 5px; width: 5px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: #f5f3ef; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #d1d5db; }
        .upload-box {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 6px;
            height: 104px;
            border: 1px dashed #d1d5db;
            border-radius: 0;
            background: #fcfcfc;
            cursor: pointer;
            transition: border-color .2s, background .2s;
            padding: 8px;
            text-align: center;
        }
        .upload-box:hover {
            border-color: #000;
            background: #f6f6f6;
        }
        .upload-box span {
            font-size: 0.72rem;
            font-weight: 700;
            color: #6b7280;
        }
        .upload-strip {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            height: 44px;
            border: 1px dashed #d1d5db;
            background: #fff;
            padding: 0 14px;
            cursor: pointer;
            transition: border-color .2s, background .2s;
            border-radius: 0;
            width: 100%;
        }
        .upload-strip:hover {
            border-color: #000;
            background: #fbfbfb;
        }
        .upload-strip span {
            font-size: 0.78rem;
            font-weight: 700;
            color: #6b7280;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        .sec-pill {
            padding: 8px 16px;
            font-size: 11px;
            font-weight: 800;
            border: 1px solid #e5e7eb;
            background: #fff;
            color: #4b5563;
            cursor: pointer;
            transition: all .2s;
            text-transform: uppercase;
            letter-spacing: .08em;
            border-radius: 0;
        }
        .sec-pill.active {
            background: #000;
            color: #fff;
            border-color: #000;
        }
    </style>
</head>
<body class="bg-[#f5f3ef] text-black overflow-hidden flex h-screen">

<?php if (is_file(__DIR__ . '/../includes/aside.php')) { include __DIR__ . '/../includes/aside.php'; } ?>
<div id="sidebarOverlay" class="hidden fixed inset-0 bg-black/60 z-40 md:hidden"></div>

<main class="flex-1 flex flex-col h-full overflow-hidden">
<?php if (is_file(__DIR__ . '/../includes/header.php')) { include __DIR__ . '/../includes/header.php'; } ?>

    <div class="flex-1 overflow-y-auto p-6 md:p-10 custom-scrollbar">
        <div class="mb-8 flex flex-col md:flex-row md:items-end justify-between gap-4 w-full">
            <div>
                <h1 class="font-display text-4xl font-black text-black mb-1">Add Mural Product</h1>
                <p class="text-sm text-gray-500 font-bold">Manage mural pricing, photos, videos, before & after, colorways, and specs</p>
            </div>
            <div class="flex items-center gap-2.5">
                <a href="products.php" class="px-5 py-2.5 bg-white border border-gray-200 text-xs font-bold uppercase tracking-wider hover:border-black transition-colors">
                    Back to Products
                </a>
                <button form="muralForm" type="submit" class="px-6 py-2.5 bg-black text-white text-[10px] tracking-[2px] font-bold uppercase hover:bg-gray-800 transition-colors cursor-pointer">
                    Save Mural
                </button>
            </div>
        </div>

        <div class="flex flex-wrap gap-2 mb-6 w-full" id="quickNav">
            <button type="button" class="sec-pill active" onclick="scrollToCard('secCore', this)">1. Basic & Pricing</button>
            <button type="button" class="sec-pill" onclick="scrollToCard('secMedia', this)">2. Photos, Video & Before/After</button>
            <button type="button" class="sec-pill" onclick="scrollToCard('secDetails', this)">3. Colorways & Specs</button>
        </div>

        <?php if ($errorMsg !== ''): ?>
        <div class="mb-6 w-full border border-red-200 bg-red-50 px-5 py-4 text-red-700 font-bold text-sm">
            <?= e($errorMsg) ?>
        </div>
        <?php endif; ?>

        <form id="muralForm" method="POST" action="add_product.php" enctype="multipart/form-data" class="space-y-6 w-full pb-12">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="create_product" value="1">

            <div id="secCore" class="bg-white border border-gray-100 p-6 md:p-8 space-y-5 w-full">
                <div class="flex items-center justify-between border-b border-gray-100 pb-4">
                    <div>
                        <h2 class="font-display text-2xl font-black text-black">Basic Info & Pricing</h2>
                        <p class="text-xs text-gray-400 font-bold mt-0.5">Mural name, category, SKU, rate per m², and short description</p>
                    </div>
                    <label class="inline-flex items-center gap-2 text-xs font-black text-black cursor-pointer bg-[#f5f3ef] border border-gray-200 px-3.5 py-2">
                        <input type="checkbox" name="is_active" value="1" checked class="w-4 h-4 accent-black">
                        <span>Active</span>
                    </label>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="field-label">Name (English) *</label>
                        <input type="text" name="name_en" required class="field-input" placeholder="Misty Forest">
                    </div>
                    <div>
                        <label class="field-label">Name (Arabic) *</label>
                        <input type="text" name="name_ar" required class="field-input" placeholder="غابة ضبابية">
                    </div>
                    <div>
                        <label class="field-label">SKU</label>
                        <input type="text" name="sku" class="field-input" placeholder="GW-1042">
                    </div>
                </div>

                <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                    <div>
                        <label class="field-label">Category *</label>
                        <select name="category_id" class="field-input">
                            <?php foreach ($categoriesList as $catOpt): ?>
                                <option value="<?= (int)$catOpt['id'] ?>"><?= e((string)($catOpt['name_en'] ?: $catOpt['name_ar'])) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="field-label">Price / m² (EGP) *</label>
                        <input type="number" step="0.01" min="0" name="base_price" value="690.00" required class="field-input">
                    </div>
                    <div>
                        <label class="field-label">Old Price / m²</label>
                        <input type="number" step="0.01" min="0" name="old_price" placeholder="920.00" class="field-input">
                    </div>
                    <div>
                        <label class="field-label">Discount (%)</label>
                        <input type="number" min="0" max="95" name="discount_pct" value="0" class="field-input">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="field-label">Short Description (EN)</label>
                        <input type="text" name="short_desc_en" class="field-input" placeholder="Deep watercolor landscape with morning mist">
                    </div>
                    <div>
                        <label class="field-label">Short Description (AR)</label>
                        <input type="text" name="short_desc_ar" class="field-input" placeholder="تصميم هادئ بألوان مائية وضباب صباحي">
                    </div>
                </div>
            </div>

            <div id="secMedia" class="bg-white border border-gray-100 p-6 md:p-8 space-y-6 w-full">
                <div class="border-b border-gray-100 pb-4">
                    <h2 class="font-display text-2xl font-black text-black">Photos, Videos & Before / After</h2>
                    <p class="text-xs text-gray-400 font-bold mt-0.5">Upload main photos, gallery angles, video clips, and room before/after photos</p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="field-label">Main Image *</label>
                        <label class="upload-box">
                            <i class="bi bi-image text-lg text-gray-500"></i>
                            <span id="lbl_main">Choose main photo</span>
                            <input type="file" name="main_image" accept="image/*" class="hidden" onchange="showFileName(this, 'lbl_main', 'prev_main')">
                        </label>
                        <img id="prev_main" class="hidden w-full h-24 object-cover mt-2 border border-gray-100" alt="">
                    </div>

                    <div>
                        <label class="field-label">Hover Image</label>
                        <label class="upload-box">
                            <i class="bi bi-images text-lg text-gray-500"></i>
                            <span id="lbl_alt">Choose hover photo</span>
                            <input type="file" name="alt_image" accept="image/*" class="hidden" onchange="showFileName(this, 'lbl_alt', 'prev_alt')">
                        </label>
                        <img id="prev_alt" class="hidden w-full h-24 object-cover mt-2 border border-gray-100" alt="">
                    </div>

                    <div>
                        <label class="field-label">Gallery Photos</label>
                        <label class="upload-box">
                            <i class="bi bi-collection text-lg text-gray-500"></i>
                            <span id="lbl_gal">Multiple images</span>
                            <input type="file" name="gallery[]" multiple accept="image/*" class="hidden" onchange="showMultiName(this, 'lbl_gal')">
                        </label>
                    </div>
                </div>

                <div class="pt-5 border-t border-gray-100 space-y-4">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-base font-black text-black">Videos & Reels</h3>
                            <p class="text-xs text-gray-400 font-bold">Main product video or installation reels (MP4)</p>
                        </div>
                        <button type="button" onclick="addReelRow()" class="px-4 py-2 bg-black text-white text-[10px] tracking-[1px] font-bold uppercase hover:bg-gray-800 transition-colors cursor-pointer">
                            + Add Video Reel
                        </button>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 bg-[#fcfcfc] p-4 border border-gray-100">
                        <div>
                            <label class="field-label">Product Main Video (MP4)</label>
                            <label class="upload-strip">
                                <span id="lbl_vid"><i class="bi bi-camera-video me-1.5"></i>Upload MP4 Video</span>
                                <i class="bi bi-upload text-xs text-gray-400"></i>
                                <input type="file" name="video_file" accept="video/mp4,video/webm,video/quicktime" class="hidden" onchange="showFileName(this, 'lbl_vid', null)">
                            </label>
                        </div>
                        <div>
                            <label class="field-label">Or Video Path / URL</label>
                            <input type="text" name="video_src" class="field-input text-xs" placeholder="assets/videos/project-1.mp4">
                        </div>
                    </div>

                    <div id="reelsContainer" class="space-y-3"></div>
                </div>

                <div class="pt-5 border-t border-gray-100 space-y-4">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-base font-black text-black">Before & After Comparisons</h3>
                            <p class="text-xs text-gray-400 font-bold">Upload wall before and after images for the interactive comparison slider</p>
                        </div>
                        <button type="button" onclick="addBaRow()" class="px-4 py-2 bg-black text-white text-[10px] tracking-[1px] font-bold uppercase hover:bg-gray-800 transition-colors cursor-pointer">
                            + Add Before / After
                        </button>
                    </div>

                    <div id="baContainer" class="space-y-3"></div>
                </div>
            </div>

            <div id="secDetails" class="bg-white border border-gray-100 p-6 md:p-8 space-y-6 w-full">
                <div class="border-b border-gray-100 pb-4">
                    <h2 class="font-display text-2xl font-black text-black">Colorways & Specifications</h2>
                    <p class="text-xs text-gray-400 font-bold mt-0.5">Color swatches, technical specifications, and story copy</p>
                </div>

                <div class="space-y-3">
                    <div class="flex items-center justify-between">
                        <h3 class="text-xs font-black uppercase tracking-wider text-black">Colorways</h3>
                        <button type="button" onclick="addColorwayRow()" class="px-3.5 py-1.5 bg-black text-white text-[10px] tracking-[1px] font-bold uppercase hover:bg-gray-800 transition-colors cursor-pointer">
                            + Add Colorway
                        </button>
                    </div>
                    <div id="colorwaysContainer" class="space-y-3"></div>
                </div>

                <div class="pt-5 border-t border-gray-100 space-y-3">
                    <div class="flex items-center justify-between">
                        <h3 class="text-xs font-black uppercase tracking-wider text-black">Specifications</h3>
                        <button type="button" onclick="addSpecRow()" class="px-3.5 py-1.5 bg-black text-white text-[10px] tracking-[1px] font-bold uppercase hover:bg-gray-800 transition-colors cursor-pointer">
                            + Add Spec
                        </button>
                    </div>
                    <div id="specsContainer" class="space-y-2.5"></div>
                </div>

                <div class="pt-5 border-t border-gray-100 grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="field-label">Story Title (EN)</label>
                        <input type="text" name="story_title_en" class="field-input" placeholder="A quiet wall wrapped in natural calm">
                    </div>
                    <div>
                        <label class="field-label">Story Title (AR)</label>
                        <input type="text" name="story_title_ar" class="field-input" placeholder="جدار هادئ بلمسة طبيعية مميزة">
                    </div>
                    <div>
                        <label class="field-label">Story Description (EN)</label>
                        <input type="text" name="story_desc_en" class="field-input" placeholder="Crafted with gentle layers for calm interior spaces">
                    </div>
                    <div>
                        <label class="field-label">Story Description (AR)</label>
                        <input type="text" name="story_desc_ar" class="field-input" placeholder="طبقات لونية ناعمة تناسب المساحات الداخلية الهادئة">
                    </div>
                </div>
            </div>

            <div class="flex items-center justify-end gap-3 pt-2">
                <a href="products.php" class="px-6 py-3 border border-gray-200 bg-white text-xs font-bold uppercase tracking-wider text-black hover:border-black transition-colors">
                    Cancel
                </a>
                <button type="submit" class="px-8 py-3 bg-black text-white text-[10px] tracking-[2px] font-bold uppercase hover:bg-gray-800 transition-colors cursor-pointer">
                    Save Mural
                </button>
            </div>
        </form>
    </div>
</main>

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

function scrollToCard(id, btn) {
    var el = document.getElementById(id);
    if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
    document.querySelectorAll('#quickNav .sec-pill').forEach(function(b) { b.classList.remove('active'); });
    if (btn) btn.classList.add('active');
}

function showFileName(input, lblId, imgId) {
    if (!input.files || !input.files[0]) return;
    var f = input.files[0];
    var lbl = document.getElementById(lblId);
    if (lbl) lbl.textContent = f.name;
    if (imgId && f.type.indexOf('image/') === 0) {
        var img = document.getElementById(imgId);
        if (img) {
            var reader = new FileReader();
            reader.onload = function(e) {
                img.src = e.target.result;
                img.classList.remove('hidden');
            };
            reader.readAsDataURL(f);
        }
    }
}

function showMultiName(input, lblId) {
    if (!input.files || !input.files.length) return;
    var lbl = document.getElementById(lblId);
    if (lbl) lbl.textContent = input.files.length + ' file(s) selected';
}

let cwIndex = 0;
function addColorwayRow(nameEn = '', nameAr = '', hex = '#1E1E1C') {
    var c = document.getElementById('colorwaysContainer');
    var idx = cwIndex++;
    var div = document.createElement('div');
    div.className = 'p-4 border border-gray-100 bg-[#fcfcfc] grid grid-cols-1 md:grid-cols-12 gap-3 items-center';
    div.innerHTML = `
        <div class="md:col-span-3">
            <input type="text" name="colorways[${idx}][name_en]" value="${nameEn}" class="field-input bg-white text-xs" placeholder="Color EN">
        </div>
        <div class="md:col-span-3">
            <input type="text" name="colorways[${idx}][name_ar]" value="${nameAr}" class="field-input bg-white text-xs" placeholder="اللون AR">
        </div>
        <div class="md:col-span-2 flex items-center gap-2">
            <input type="color" name="colorways[${idx}][hex]" value="${hex}" class="h-11 w-12 border border-gray-200 bg-white p-1 cursor-pointer">
            <span class="text-xs font-mono text-gray-500">${hex}</span>
        </div>
        <div class="md:col-span-3">
            <label class="upload-strip">
                <span id="cw_lbl_${idx}"><i class="bi bi-image me-1.5"></i>Upload Tone Image</span>
                <i class="bi bi-upload text-xs text-gray-400"></i>
                <input type="file" name="colorways[${idx}][image]" accept="image/*" class="hidden" onchange="showFileName(this, 'cw_lbl_${idx}', null)">
            </label>
        </div>
        <div class="md:col-span-1 text-end">
            <button type="button" onclick="this.closest('div.grid').remove()" class="h-11 w-11 inline-flex items-center justify-center border border-gray-200 bg-white text-gray-400 hover:border-red-500 hover:text-red-500 cursor-pointer">
                <i class="bi bi-trash"></i>
            </button>
        </div>
    `;
    c.appendChild(div);
}

let specIndex = 0;
function addSpecRow(lEn = '', lAr = '', vEn = '', vAr = '') {
    var c = document.getElementById('specsContainer');
    var idx = specIndex++;
    var div = document.createElement('div');
    div.className = 'p-3 border border-gray-100 bg-[#fcfcfc] grid grid-cols-1 md:grid-cols-12 gap-2.5 items-center';
    div.innerHTML = `
        <div class="md:col-span-3">
            <input type="text" name="specs[${idx}][label_en]" value="${lEn}" class="field-input bg-white text-xs" placeholder="Spec EN">
        </div>
        <div class="md:col-span-3">
            <input type="text" name="specs[${idx}][label_ar]" value="${lAr}" class="field-input bg-white text-xs" placeholder="المواصفة AR">
        </div>
        <div class="md:col-span-3">
            <input type="text" name="specs[${idx}][value_en]" value="${vEn}" class="field-input bg-white text-xs" placeholder="Value EN">
        </div>
        <div class="md:col-span-2">
            <input type="text" name="specs[${idx}][value_ar]" value="${vAr}" class="field-input bg-white text-xs" placeholder="القيمة AR">
        </div>
        <div class="md:col-span-1 text-end">
            <button type="button" onclick="this.closest('div.grid').remove()" class="h-10 w-10 inline-flex items-center justify-center border border-gray-200 bg-white text-gray-400 hover:border-red-500 hover:text-red-500 cursor-pointer">
                <i class="bi bi-trash"></i>
            </button>
        </div>
    `;
    c.appendChild(div);
}

let reelIndex = 0;
function addReelRow() {
    var c = document.getElementById('reelsContainer');
    var idx = reelIndex++;
    var div = document.createElement('div');
    div.className = 'p-4 border border-gray-100 bg-[#fcfcfc] space-y-3';
    div.innerHTML = `
        <div class="flex items-center justify-between border-b border-gray-100 pb-2">
            <span class="text-xs font-black text-black uppercase tracking-wider">Reel #${idx + 1}</span>
            <button type="button" onclick="this.closest('div.space-y-3').remove()" class="text-xs font-bold text-red-500 hover:underline cursor-pointer">Remove</button>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <input type="text" name="reels[${idx}][title_en]" class="field-input bg-white text-xs" placeholder="Title (EN)">
            <input type="text" name="reels[${idx}][title_ar]" class="field-input bg-white text-xs" placeholder="العنوان (AR)">
            <input type="text" name="reels[${idx}][duration]" value="0:35" class="field-input bg-white text-xs" placeholder="0:35">
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <div>
                <label class="field-label">Video File (MP4)</label>
                <label class="upload-strip">
                    <span id="reel_vid_lbl_${idx}"><i class="bi bi-camera-video me-1.5"></i>Upload MP4 Video</span>
                    <i class="bi bi-upload text-xs text-gray-400"></i>
                    <input type="file" name="reels[${idx}][video]" accept="video/mp4,video/webm,video/quicktime" class="hidden" onchange="showFileName(this, 'reel_vid_lbl_${idx}', null)">
                </label>
            </div>
            <div>
                <label class="field-label">Poster Image</label>
                <label class="upload-strip">
                    <span id="reel_img_lbl_${idx}"><i class="bi bi-image me-1.5"></i>Upload Poster Image</span>
                    <i class="bi bi-upload text-xs text-gray-400"></i>
                    <input type="file" name="reels[${idx}][poster]" accept="image/*" class="hidden" onchange="showFileName(this, 'reel_img_lbl_${idx}', null)">
                </label>
            </div>
        </div>
    `;
    c.appendChild(div);
}

let baIndex = 0;
function addBaRow() {
    var c = document.getElementById('baContainer');
    var idx = baIndex++;
    var div = document.createElement('div');
    div.className = 'p-4 border border-gray-100 bg-[#fcfcfc] space-y-3';
    div.innerHTML = `
        <div class="flex items-center justify-between border-b border-gray-100 pb-2">
            <span class="text-xs font-black text-black uppercase tracking-wider">Before & After #${idx + 1}</span>
            <button type="button" onclick="this.closest('div.space-y-3').remove()" class="text-xs font-bold text-red-500 hover:underline cursor-pointer">Remove</button>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <input type="text" name="ba[${idx}][title_en]" class="field-input bg-white text-xs" placeholder="Room Title (EN)">
            <input type="text" name="ba[${idx}][title_ar]" class="field-input bg-white text-xs" placeholder="اسم الغرفة (AR)">
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <div>
                <label class="field-label">Before Photo (Plain Wall)</label>
                <label class="upload-strip">
                    <span id="ba_bef_lbl_${idx}"><i class="bi bi-image me-1.5"></i>Choose Before Image</span>
                    <i class="bi bi-upload text-xs text-gray-400"></i>
                    <input type="file" name="ba[${idx}][before_image]" accept="image/*" class="hidden" onchange="showFileName(this, 'ba_bef_lbl_${idx}', null)">
                </label>
            </div>
            <div>
                <label class="field-label">After Photo (Installed Mural)</label>
                <label class="upload-strip">
                    <span id="ba_aft_lbl_${idx}"><i class="bi bi-image me-1.5"></i>Choose After Image</span>
                    <i class="bi bi-upload text-xs text-gray-400"></i>
                    <input type="file" name="ba[${idx}][after_image]" accept="image/*" class="hidden" onchange="showFileName(this, 'ba_aft_lbl_${idx}', null)">
                </label>
            </div>
        </div>
    `;
    c.appendChild(div);
}

document.addEventListener('DOMContentLoaded', function() {
    addColorwayRow('Default Charcoal', 'الفحمي الافتراضي', '#1E1E1C');
    addSpecRow('Print Technology', 'تقنية الطباعة', 'HP Latex Odourless', 'أحبار لاتكس بدون رائحة');
    addSpecRow('Material', 'الخامة', 'European Non-Woven', 'نان-وفن أوروبي');
    addReelRow();
    addBaRow();
});
</script>
</body>
</html>