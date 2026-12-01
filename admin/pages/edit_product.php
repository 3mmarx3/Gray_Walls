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

function gwEditMediaSrc(string $src): string {
    if ($src === '') {
        return '../../assets/wall-art-hires.jpg';
    }
    if (strpos($src, 'http://') === 0 || strpos($src, 'https://') === 0 || strpos($src, '/') === 0) {
        return $src;
    }
    if (strpos($src, 'uploads/') === 0 || strpos($src, 'assets/') === 0 || strpos($src, 'logo/') === 0) {
        return '../../' . $src;
    }
    return 'https://images.unsplash.com/photo-' . $src . '?auto=format&fit=crop&w=600&q=75';
}

function gwUploadEditFile(array $file, string $targetDir, string $prefix): ?string {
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

$productId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$productId || (int)$productId <= 0) {
    header('Location: products.php');
    exit;
}
$productId = (int)$productId;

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

$stmtProd = $pdo->prepare("SELECT * FROM products WHERE id = ? LIMIT 1");
$stmtProd->execute([$productId]);
$product = $stmtProd->fetch();

if (!$product) {
    http_response_code(404);
    exit('Mural not found.');
}

$flashMsg = (string)($_GET['msg'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_product'])) {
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

    $sku = trim((string)($_POST['sku'] ?? (string)($product['sku'] ?? '')));
    if ($sku === '') {
        $sku = 'GW-' . $productId;
    }

    $categoryId = (int)($_POST['category_id'] ?? (int)($product['category_id'] ?? 1));
    if ($categoryId <= 0) {
        $catVal = $pdo->query("SELECT id FROM categories ORDER BY id ASC LIMIT 1")->fetchColumn();
        $categoryId = $catVal ? (int)$catVal : 1;
    }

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

    $mainImgUploaded = !empty($_FILES['main_image']) ? gwUploadEditFile($_FILES['main_image'], $uploadDir, 'main_' . $productId . '_') : null;
    $altImgUploaded = !empty($_FILES['alt_image']) ? gwUploadEditFile($_FILES['alt_image'], $uploadDir, 'alt_' . $productId . '_') : null;

    $detailImg = $mainImgUploaded ?? (string)($product['detail_img'] ?: '1448375240586-882707db888b');
    $altImg = $altImgUploaded ?? (string)($product['alt_img'] ?: $detailImg);

    if ($nameEn !== '') {
        $pdo->beginTransaction();

        $upd = $pdo->prepare("
            UPDATE products
            SET name_en = ?, name_ar = ?, sku = ?, category_id = ?, base_price = ?, old_price = ?, discount_pct = ?,
                is_active = ?, short_desc_en = ?, short_desc_ar = ?, story_title_en = ?, story_title_ar = ?,
                story_desc_en = ?, story_desc_ar = ?, detail_img = ?, alt_img = ?
            WHERE id = ?
        ");
        $upd->execute([
            $nameEn, $nameAr, $sku, $categoryId, $basePrice, $oldPrice, $discountPct,
            $isActive, $shortDescEn, $shortDescAr, $storyTitleEn, $storyTitleAr,
            $storyDescEn, $storyDescAr, $detailImg, $altImg, $productId
        ]);

        if ($mainImgUploaded !== null) {
            $stmtFirstMed = $pdo->prepare("SELECT id FROM product_media WHERE product_id = ? AND media_type = 'img' ORDER BY sort_order ASC, id ASC LIMIT 1");
            $stmtFirstMed->execute([$productId]);
            $firstMedId = $stmtFirstMed->fetchColumn();
            if ($firstMedId) {
                $pdo->prepare("UPDATE product_media SET src = ?, alt_en = ?, alt_ar = ? WHERE id = ?")
                    ->execute([$mainImgUploaded, $nameEn, $nameAr, (int)$firstMedId]);
            } else {
                $pdo->prepare("INSERT INTO product_media (product_id, media_type, src, poster, alt_en, alt_ar, sort_order) VALUES (?, 'img', ?, NULL, ?, ?, 1)")
                    ->execute([$productId, $mainImgUploaded, $nameEn, $nameAr]);
            }
        }

        if (!empty($_FILES['gallery']['name']) && is_array($_FILES['gallery']['name'])) {
            $maxSortMed = (int)$pdo->query("SELECT COALESCE(MAX(sort_order), 0) FROM product_media WHERE product_id = " . $productId)->fetchColumn();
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
                    $gUp = gwUploadEditFile($itemFile, $uploadDir, 'gal_' . $productId . '_');
                    if ($gUp !== null) {
                        $pdo->prepare("INSERT INTO product_media (product_id, media_type, src, poster, alt_en, alt_ar, sort_order) VALUES (?, 'img', ?, NULL, ?, ?, ?)")
                            ->execute([$productId, $gUp, $nameEn . ' view', $nameAr . ' زاوية', ++$maxSortMed]);
                    }
                }
            }
        }

        $videoSrcInput = trim((string)($_POST['video_src'] ?? ''));
        $vidUpload = !empty($_FILES['video_file']) ? gwUploadEditFile($_FILES['video_file'], $uploadDir, 'vid_' . $productId . '_') : null;
        $finalVid = $vidUpload ?? ($videoSrcInput !== '' ? $videoSrcInput : null);
        if ($finalVid !== null) {
            $stmtVid = $pdo->prepare("SELECT id FROM product_media WHERE product_id = ? AND media_type = 'vid' ORDER BY id ASC LIMIT 1");
            $stmtVid->execute([$productId]);
            $existVidId = $stmtVid->fetchColumn();
            if ($existVidId) {
                $pdo->prepare("UPDATE product_media SET src = ?, poster = ? WHERE id = ?")
                    ->execute([$finalVid, $detailImg, (int)$existVidId]);
            } else {
                $maxSortMed = (int)$pdo->query("SELECT COALESCE(MAX(sort_order), 0) FROM product_media WHERE product_id = " . $productId)->fetchColumn();
                $pdo->prepare("INSERT INTO product_media (product_id, media_type, src, poster, alt_en, alt_ar, sort_order) VALUES (?, 'vid', ?, ?, ?, ?, ?)")
                    ->execute([$productId, $finalVid, $detailImg, $nameEn . ' video', $nameAr . ' فيديو', ++$maxSortMed]);
            }
        }

        $colorsPost = $_POST['colorways'] ?? [];
        $stmtCwOld = $pdo->prepare("SELECT id, image_src FROM product_colorways WHERE product_id = ?");
        $stmtCwOld->execute([$productId]);
        $oldCwMap = [];
        foreach ($stmtCwOld->fetchAll() as $oc) {
            $oldCwMap[(int)$oc['id']] = (string)($oc['image_src'] ?? $detailImg);
        }

        $pdo->prepare("DELETE FROM product_colorways WHERE product_id = ?")->execute([$productId]);
        $stmtCwIns = $pdo->prepare("INSERT INTO product_colorways (product_id, name_en, name_ar, image_src, swatch_hex, sort_order) VALUES (?, ?, ?, ?, ?, ?)");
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

            $oldId = (int)($cwItem['id'] ?? 0);
            $prevImg = ($oldId > 0 && isset($oldCwMap[$oldId])) ? $oldCwMap[$oldId] : $detailImg;

            $cwImg = null;
            if (!empty($_FILES['colorways']['name'][$cIdx]['image'])) {
                $cwFile = [
                    'name'     => $_FILES['colorways']['name'][$cIdx]['image'],
                    'type'     => $_FILES['colorways']['type'][$cIdx]['image'],
                    'tmp_name' => $_FILES['colorways']['tmp_name'][$cIdx]['image'],
                    'error'    => $_FILES['colorways']['error'][$cIdx]['image'],
                    'size'     => $_FILES['colorways']['size'][$cIdx]['image']
                ];
                $cwImg = gwUploadEditFile($cwFile, $uploadDir, 'cw_' . $productId . '_');
            }
            if ($cwImg === null) {
                $cwImg = $prevImg;
            }

            $stmtCwIns->execute([$productId, $cEn, $cAr, $cwImg, $hex, ++$cwCount]);
        }

        if ($cwCount === 0) {
            $stmtCwIns->execute([$productId, 'Default', 'افتراضي', $detailImg, '#1E1E1C', 1]);
        }

        $specsPost = $_POST['specs'] ?? [];
        $pdo->prepare("DELETE FROM product_specs WHERE product_id = ?")->execute([$productId]);
        $stmtSpIns = $pdo->prepare("INSERT INTO product_specs (product_id, label_en, label_ar, value_en, value_ar, sort_order) VALUES (?, ?, ?, ?, ?, ?)");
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

            $stmtSpIns->execute([$productId, $lEn, $lAr, $vEn, $vAr, ++$spCount]);
        }

        $reelsPost = $_POST['reels'] ?? [];
        $stmtRlOld = $pdo->prepare("SELECT id, poster_src, video_src FROM product_reels WHERE product_id = ?");
        $stmtRlOld->execute([$productId]);
        $oldRlMap = [];
        foreach ($stmtRlOld->fetchAll() as $or) {
            $oldRlMap[(int)$or['id']] = [
                'poster' => (string)($or['poster_src'] ?? $detailImg),
                'video'  => (string)($or['video_src'] ?? 'assets/videos/project-1.mp4'),
            ];
        }

        $pdo->prepare("DELETE FROM product_reels WHERE product_id = ?")->execute([$productId]);
        $stmtRlIns = $pdo->prepare("INSERT INTO product_reels (product_id, title_en, title_ar, subtitle_en, subtitle_ar, tag_en, tag_ar, duration, poster_src, video_src, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $rlCount = 0;

        foreach ($reelsPost as $rIdx => $rItem) {
            $oldRlId = (int)($rItem['id'] ?? 0);
            $prevRl = ($oldRlId > 0 && isset($oldRlMap[$oldRlId])) ? $oldRlMap[$oldRlId] : ['poster' => $detailImg, 'video' => ''];

            $rTitleEn = trim((string)($rItem['title_en'] ?? ''));
            $rTitleAr = trim((string)($rItem['title_ar'] ?? ''));

            $rVid = null;
            if (!empty($_FILES['reels']['name'][$rIdx]['video'])) {
                $vFile = [
                    'name'     => $_FILES['reels']['name'][$rIdx]['video'],
                    'type'     => $_FILES['reels']['type'][$rIdx]['video'],
                    'tmp_name' => $_FILES['reels']['tmp_name'][$rIdx]['video'],
                    'error'    => $_FILES['reels']['error'][$rIdx]['video'],
                    'size'     => $_FILES['reels']['size'][$rIdx]['video']
                ];
                $rVid = gwUploadEditFile($vFile, $uploadDir, 'rl_v_' . $productId . '_');
            }
            if ($rVid === null && $prevRl['video'] !== '') {
                $rVid = $prevRl['video'];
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
                $rPoster = gwUploadEditFile($pFile, $uploadDir, 'rl_p_' . $productId . '_');
            }
            if ($rPoster === null) {
                $rPoster = $prevRl['poster'] !== '' ? $prevRl['poster'] : $detailImg;
            }
            if ($rVid === null) {
                $rVid = 'assets/videos/project-1.mp4';
            }

            $stmtRlIns->execute([$productId, $rTitleEn, $rTitleAr, $rSubEn, $rSubAr, $rTagEn, $rTagAr, $rDur, $rPoster, $rVid, ++$rlCount]);
        }

        $baPost = $_POST['ba'] ?? [];
        $stmtBaOld = $pdo->prepare("SELECT id, before_src, after_src FROM product_before_after WHERE product_id = ?");
        $stmtBaOld->execute([$productId]);
        $oldBaMap = [];
        foreach ($stmtBaOld->fetchAll() as $ob) {
            $oldBaMap[(int)$ob['id']] = [
                'before' => (string)($ob['before_src'] ?? '1618221195710-dd6b41faaea6'),
                'after'  => (string)($ob['after_src'] ?? $detailImg),
            ];
        }

        $pdo->prepare("DELETE FROM product_before_after WHERE product_id = ?")->execute([$productId]);
        $stmtBaIns = $pdo->prepare("INSERT INTO product_before_after (product_id, title_en, title_ar, material_en, material_ar, before_src, after_src, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $baCount = 0;

        foreach ($baPost as $bIdx => $bItem) {
            $oldBaId = (int)($bItem['id'] ?? 0);
            $prevBa = ($oldBaId > 0 && isset($oldBaMap[$oldBaId])) ? $oldBaMap[$oldBaId] : ['before' => '', 'after' => ''];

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
                $beforeImg = gwUploadEditFile($bFile, $uploadDir, 'ba_bef_' . $productId . '_');
            }
            if ($beforeImg === null && $prevBa['before'] !== '') {
                $beforeImg = $prevBa['before'];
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
                $afterImg = gwUploadEditFile($aFile, $uploadDir, 'ba_aft_' . $productId . '_');
            }
            if ($afterImg === null && $prevBa['after'] !== '') {
                $afterImg = $prevBa['after'];
            }

            if ($bTitleEn === '' && $bTitleAr === '' && $beforeImg === null && $afterImg === null) {
                continue;
            }
            if ($bTitleEn === '') $bTitleEn = ($bTitleAr !== '' ? $bTitleAr : ($nameEn . ' Transformation'));
            if ($bTitleAr === '') $bTitleAr = $bTitleEn;
            if ($beforeImg === null) $beforeImg = '1618221195710-dd6b41faaea6';
            if ($afterImg === null) $afterImg = $detailImg;

            $stmtBaIns->execute([$productId, $bTitleEn, $bTitleAr, $bMatEn, $bMatAr, $beforeImg, $afterImg, ++$baCount]);
        }

        $pdo->commit();

        header('Location: edit_product.php?id=' . $productId . '&msg=updated');
        exit;
    }
}

$stmtProd->execute([$productId]);
$product = $stmtProd->fetch();

$categoriesList = $pdo->query("SELECT id, name_en, name_ar FROM categories ORDER BY id ASC")->fetchAll();

$stmtMedAll = $pdo->prepare("SELECT * FROM product_media WHERE product_id = ? ORDER BY sort_order ASC, id ASC");
$stmtMedAll->execute([$productId]);
$mediaRows = $stmtMedAll->fetchAll();

$galleryList = [];
$existingVideoSrc = '';
foreach ($mediaRows as $mr) {
    if (($mr['media_type'] ?? 'img') === 'vid' && $existingVideoSrc === '') {
        $existingVideoSrc = (string)($mr['src'] ?? '');
    } else {
        $galleryList[] = $mr;
    }
}

$stmtCwAll = $pdo->prepare("SELECT * FROM product_colorways WHERE product_id = ? ORDER BY sort_order ASC, id ASC");
$stmtCwAll->execute([$productId]);
$existingColorways = $stmtCwAll->fetchAll();

$stmtSpAll = $pdo->prepare("SELECT * FROM product_specs WHERE product_id = ? ORDER BY sort_order ASC, id ASC");
$stmtSpAll->execute([$productId]);
$existingSpecs = $stmtSpAll->fetchAll();

$stmtRlAll = $pdo->prepare("SELECT * FROM product_reels WHERE product_id = ? ORDER BY sort_order ASC, id ASC");
$stmtRlAll->execute([$productId]);
$existingReels = $stmtRlAll->fetchAll();

$stmtBaAll = $pdo->prepare("SELECT * FROM product_before_after WHERE product_id = ? ORDER BY sort_order ASC, id ASC");
$stmtBaAll->execute([$productId]);
$existingBa = $stmtBaAll->fetchAll();

$currentMainSrc = gwEditMediaSrc((string)($product['detail_img'] ?? ''));
$currentAltSrc = gwEditMediaSrc((string)($product['alt_img'] ?? ($product['detail_img'] ?? '')));
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Mural #<?= $productId ?> — Gray Walls Admin</title>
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
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            max-width: 100%;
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
                <h1 class="font-display text-4xl font-black text-black mb-1">Edit Mural #<?= $productId ?></h1>
                <p class="text-sm text-gray-500 font-bold">Update mural pricing, photos, videos, before & after, colorways, and specs</p>
            </div>
            <div class="flex items-center gap-2.5">
                <a href="products.php" class="px-5 py-2.5 bg-white border border-gray-200 text-xs font-bold uppercase tracking-wider hover:border-black transition-colors">
                    Back to Products
                </a>
                <button form="muralEditForm" type="submit" class="px-6 py-2.5 bg-black text-white text-[10px] tracking-[2px] font-bold uppercase hover:bg-gray-800 transition-colors cursor-pointer">
                    Save Changes
                </button>
            </div>
        </div>

        <div class="flex flex-wrap gap-2 mb-6 w-full" id="quickNav">
            <button type="button" class="sec-pill active" onclick="scrollToCard('secCore', this)">1. Basic & Pricing</button>
            <button type="button" class="sec-pill" onclick="scrollToCard('secMedia', this)">2. Photos, Video & Before/After</button>
            <button type="button" class="sec-pill" onclick="scrollToCard('secDetails', this)">3. Colorways & Specs</button>
        </div>

        <?php if ($flashMsg === 'updated'): ?>
        <div class="mb-6 w-full border border-green-200 bg-green-50 px-5 py-4 text-green-700 font-bold text-sm">
            Mural updated successfully.
        </div>
        <?php endif; ?>

        <form id="muralEditForm" method="POST" action="edit_product.php?id=<?= $productId ?>" enctype="multipart/form-data" class="space-y-6 w-full pb-12">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="update_product" value="1">

            <div id="secCore" class="bg-white border border-gray-100 p-6 md:p-8 space-y-5 w-full">
                <div class="flex items-center justify-between border-b border-gray-100 pb-4">
                    <div>
                        <h2 class="font-display text-2xl font-black text-black">Basic Info & Pricing</h2>
                        <p class="text-xs text-gray-400 font-bold mt-0.5">Mural name, category, SKU, rate per m², and short description</p>
                    </div>
                    <label class="inline-flex items-center gap-2 text-xs font-black text-black cursor-pointer bg-[#f5f3ef] border border-gray-200 px-3.5 py-2">
                        <input type="checkbox" name="is_active" value="1" <?= ((int)($product['is_active'] ?? 1) === 1) ? 'checked' : '' ?> class="w-4 h-4 accent-black">
                        <span>Active</span>
                    </label>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="field-label">Name (English) *</label>
                        <input type="text" name="name_en" required value="<?= e((string)($product['name_en'] ?? '')) ?>" class="field-input">
                    </div>
                    <div>
                        <label class="field-label">Name (Arabic) *</label>
                        <input type="text" name="name_ar" required value="<?= e((string)($product['name_ar'] ?? '')) ?>" class="field-input">
                    </div>
                    <div>
                        <label class="field-label">SKU</label>
                        <input type="text" name="sku" value="<?= e((string)($product['sku'] ?? '')) ?>" class="field-input">
                    </div>
                </div>

                <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                    <div>
                        <label class="field-label">Category *</label>
                        <select name="category_id" class="field-input">
                            <?php foreach ($categoriesList as $catOpt): ?>
                                <option value="<?= (int)$catOpt['id'] ?>" <?= ((int)$catOpt['id'] === (int)($product['category_id'] ?? 0)) ? 'selected' : '' ?>>
                                    <?= e((string)($catOpt['name_en'] ?: $catOpt['name_ar'])) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="field-label">Price / m² (EGP) *</label>
                        <input type="number" step="0.01" min="0" name="base_price" required value="<?= e((string)($product['base_price'] ?? 690)) ?>" class="field-input">
                    </div>
                    <div>
                        <label class="field-label">Old Price / m²</label>
                        <input type="number" step="0.01" min="0" name="old_price" value="<?= e((string)($product['old_price'] ?? '')) ?>" class="field-input">
                    </div>
                    <div>
                        <label class="field-label">Discount (%)</label>
                        <input type="number" min="0" max="95" name="discount_pct" value="<?= (int)($product['discount_pct'] ?? 0) ?>" class="field-input">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="field-label">Short Description (EN)</label>
                        <input type="text" name="short_desc_en" value="<?= e((string)($product['short_desc_en'] ?? '')) ?>" class="field-input">
                    </div>
                    <div>
                        <label class="field-label">Short Description (AR)</label>
                        <input type="text" name="short_desc_ar" value="<?= e((string)($product['short_desc_ar'] ?? '')) ?>" class="field-input">
                    </div>
                </div>
            </div>

            <div id="secMedia" class="bg-white border border-gray-100 p-6 md:p-8 space-y-6 w-full">
                <div class="border-b border-gray-100 pb-4">
                    <h2 class="font-display text-2xl font-black text-black">Photos, Videos & Before / After</h2>
                    <p class="text-xs text-gray-400 font-bold mt-0.5">Replace main/hover photos, add gallery angles, update video clips, and manage before/after</p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="field-label">Main Image</label>
                        <img id="prev_main" src="<?= e($currentMainSrc) ?>" class="w-full h-24 object-cover mb-2 border border-gray-100" alt="" onerror="this.onerror=null;this.src='../../assets/wall-art-hires.jpg'">
                        <label class="upload-box">
                            <i class="bi bi-image text-lg text-gray-500"></i>
                            <span id="lbl_main">Replace main photo</span>
                            <input type="file" name="main_image" accept="image/*" class="hidden" onchange="showFileName(this, 'lbl_main', 'prev_main')">
                        </label>
                    </div>

                    <div>
                        <label class="field-label">Hover Image</label>
                        <img id="prev_alt" src="<?= e($currentAltSrc) ?>" class="w-full h-24 object-cover mb-2 border border-gray-100" alt="" onerror="this.onerror=null;this.src='../../assets/wall-art-hires.jpg'">
                        <label class="upload-box">
                            <i class="bi bi-images text-lg text-gray-500"></i>
                            <span id="lbl_alt">Replace hover photo</span>
                            <input type="file" name="alt_image" accept="image/*" class="hidden" onchange="showFileName(this, 'lbl_alt', 'prev_alt')">
                        </label>
                    </div>

                    <div>
                        <label class="field-label">Add Gallery Photos</label>
                        <?php if (!empty($galleryList)): ?>
                        <div class="flex flex-wrap gap-1.5 mb-2">
                            <?php foreach ($galleryList as $gl): ?>
                                <img src="<?= e(gwEditMediaSrc((string)($gl['src'] ?? ''))) ?>" class="w-12 h-12 object-cover border border-gray-100" alt="" onerror="this.onerror=null;this.src='../../assets/wall-art-hires.jpg'">
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                        <label class="upload-box">
                            <i class="bi bi-collection text-lg text-gray-500"></i>
                            <span id="lbl_gal">Add more photos</span>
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
                                <span id="lbl_vid"><i class="bi bi-camera-video me-1.5"></i><?= $existingVideoSrc !== '' ? e($existingVideoSrc) : 'Upload MP4 Video' ?></span>
                                <i class="bi bi-upload text-xs text-gray-400"></i>
                                <input type="file" name="video_file" accept="video/mp4,video/webm,video/quicktime" class="hidden" onchange="showFileName(this, 'lbl_vid', null)">
                            </label>
                        </div>
                        <div>
                            <label class="field-label">Or Video Path / URL</label>
                            <input type="text" name="video_src" value="<?= e($existingVideoSrc) ?>" class="field-input text-xs" placeholder="assets/videos/project-1.mp4">
                        </div>
                    </div>

                    <div id="reelsContainer" class="space-y-3"></div>
                </div>

                <div class="pt-5 border-t border-gray-100 space-y-4">
                    <div class="flex items-center justify-between">
                        <div>
                            <h3 class="text-base font-black text-black">Before & After Comparisons</h3>
                            <p class="text-xs text-gray-400 font-bold">Room before and after photos for the interactive comparison slider</p>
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
                        <input type="text" name="story_title_en" value="<?= e((string)($product['story_title_en'] ?? '')) ?>" class="field-input">
                    </div>
                    <div>
                        <label class="field-label">Story Title (AR)</label>
                        <input type="text" name="story_title_ar" value="<?= e((string)($product['story_title_ar'] ?? '')) ?>" class="field-input">
                    </div>
                    <div>
                        <label class="field-label">Story Description (EN)</label>
                        <input type="text" name="story_desc_en" value="<?= e((string)($product['story_desc_en'] ?? '')) ?>" class="field-input">
                    </div>
                    <div>
                        <label class="field-label">Story Description (AR)</label>
                        <input type="text" name="story_desc_ar" value="<?= e((string)($product['story_desc_ar'] ?? '')) ?>" class="field-input">
                    </div>
                </div>
            </div>

            <div class="flex items-center justify-end gap-3 pt-2">
                <a href="products.php" class="px-6 py-3 border border-gray-200 bg-white text-xs font-bold uppercase tracking-wider text-black hover:border-black transition-colors">
                    Cancel
                </a>
                <button type="submit" class="px-8 py-3 bg-black text-white text-[10px] tracking-[2px] font-bold uppercase hover:bg-gray-800 transition-colors cursor-pointer">
                    Save Changes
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

function escAttr(s) {
    return String(s ?? '').replace(/&/g, '&').replace(/"/g, '"').replace(/</g, '<').replace(/>/g, '>');
}

let cwIndex = 0;
function addColorwayRow(data) {
    data = data || {};
    var c = document.getElementById('colorwaysContainer');
    var idx = cwIndex++;
    var hex = data.swatch_hex || '#1E1E1C';
    var div = document.createElement('div');
    div.className = 'p-4 border border-gray-100 bg-[#fcfcfc] grid grid-cols-1 md:grid-cols-12 gap-3 items-center';
    div.innerHTML = `
        <input type="hidden" name="colorways[${idx}][id]" value="${escAttr(data.id || 0)}">
        <div class="md:col-span-3">
            <input type="text" name="colorways[${idx}][name_en]" value="${escAttr(data.name_en || '')}" class="field-input bg-white text-xs" placeholder="Color EN">
        </div>
        <div class="md:col-span-3">
            <input type="text" name="colorways[${idx}][name_ar]" value="${escAttr(data.name_ar || '')}" class="field-input bg-white text-xs" placeholder="اللون AR">
        </div>
        <div class="md:col-span-2 flex items-center gap-2">
            <input type="color" name="colorways[${idx}][hex]" value="${escAttr(hex)}" class="h-11 w-12 border border-gray-200 bg-white p-1 cursor-pointer">
            <span class="text-xs font-mono text-gray-500">${escAttr(hex)}</span>
        </div>
        <div class="md:col-span-3">
            <label class="upload-strip">
                <span id="cw_lbl_${idx}"><i class="bi bi-image me-1.5"></i>${data.image_src ? escAttr(data.image_src) : 'Upload Tone Image'}</span>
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
function addSpecRow(data) {
    data = data || {};
    var c = document.getElementById('specsContainer');
    var idx = specIndex++;
    var div = document.createElement('div');
    div.className = 'p-3 border border-gray-100 bg-[#fcfcfc] grid grid-cols-1 md:grid-cols-12 gap-2.5 items-center';
    div.innerHTML = `
        <div class="md:col-span-3">
            <input type="text" name="specs[${idx}][label_en]" value="${escAttr(data.label_en || '')}" class="field-input bg-white text-xs" placeholder="Spec EN">
        </div>
        <div class="md:col-span-3">
            <input type="text" name="specs[${idx}][label_ar]" value="${escAttr(data.label_ar || '')}" class="field-input bg-white text-xs" placeholder="المواصفة AR">
        </div>
        <div class="md:col-span-3">
            <input type="text" name="specs[${idx}][value_en]" value="${escAttr(data.value_en || '')}" class="field-input bg-white text-xs" placeholder="Value EN">
        </div>
        <div class="md:col-span-2">
            <input type="text" name="specs[${idx}][value_ar]" value="${escAttr(data.value_ar || '')}" class="field-input bg-white text-xs" placeholder="القيمة AR">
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
function addReelRow(data) {
    data = data || {};
    var c = document.getElementById('reelsContainer');
    var idx = reelIndex++;
    var div = document.createElement('div');
    div.className = 'p-4 border border-gray-100 bg-[#fcfcfc] space-y-3';
    div.innerHTML = `
        <input type="hidden" name="reels[${idx}][id]" value="${escAttr(data.id || 0)}">
        <div class="flex items-center justify-between border-b border-gray-100 pb-2">
            <span class="text-xs font-black text-black uppercase tracking-wider">Reel #${idx + 1}</span>
            <button type="button" onclick="this.closest('div.space-y-3').remove()" class="text-xs font-bold text-red-500 hover:underline cursor-pointer">Remove</button>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            <input type="text" name="reels[${idx}][title_en]" value="${escAttr(data.title_en || '')}" class="field-input bg-white text-xs" placeholder="Title (EN)">
            <input type="text" name="reels[${idx}][title_ar]" value="${escAttr(data.title_ar || '')}" class="field-input bg-white text-xs" placeholder="العنوان (AR)">
            <input type="text" name="reels[${idx}][duration]" value="${escAttr(data.duration || '0:35')}" class="field-input bg-white text-xs" placeholder="0:35">
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <div>
                <label class="field-label">Video File (MP4)</label>
                <label class="upload-strip">
                    <span id="reel_vid_lbl_${idx}"><i class="bi bi-camera-video me-1.5"></i>${data.video_src ? escAttr(data.video_src) : 'Upload MP4 Video'}</span>
                    <i class="bi bi-upload text-xs text-gray-400"></i>
                    <input type="file" name="reels[${idx}][video]" accept="video/mp4,video/webm,video/quicktime" class="hidden" onchange="showFileName(this, 'reel_vid_lbl_${idx}', null)">
                </label>
            </div>
            <div>
                <label class="field-label">Poster Image</label>
                <label class="upload-strip">
                    <span id="reel_img_lbl_${idx}"><i class="bi bi-image me-1.5"></i>${data.poster_src ? escAttr(data.poster_src) : 'Upload Poster Image'}</span>
                    <i class="bi bi-upload text-xs text-gray-400"></i>
                    <input type="file" name="reels[${idx}][poster]" accept="image/*" class="hidden" onchange="showFileName(this, 'reel_img_lbl_${idx}', null)">
                </label>
            </div>
        </div>
    `;
    c.appendChild(div);
}

let baIndex = 0;
function addBaRow(data) {
    data = data || {};
    var c = document.getElementById('baContainer');
    var idx = baIndex++;
    var div = document.createElement('div');
    div.className = 'p-4 border border-gray-100 bg-[#fcfcfc] space-y-3';
    div.innerHTML = `
        <input type="hidden" name="ba[${idx}][id]" value="${escAttr(data.id || 0)}">
        <div class="flex items-center justify-between border-b border-gray-100 pb-2">
            <span class="text-xs font-black text-black uppercase tracking-wider">Before & After #${idx + 1}</span>
            <button type="button" onclick="this.closest('div.space-y-3').remove()" class="text-xs font-bold text-red-500 hover:underline cursor-pointer">Remove</button>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <input type="text" name="ba[${idx}][title_en]" value="${escAttr(data.title_en || '')}" class="field-input bg-white text-xs" placeholder="Room Title (EN)">
            <input type="text" name="ba[${idx}][title_ar]" value="${escAttr(data.title_ar || '')}" class="field-input bg-white text-xs" placeholder="اسم الغرفة (AR)">
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <div>
                <label class="field-label">Before Photo (Plain Wall)</label>
                <label class="upload-strip">
                    <span id="ba_bef_lbl_${idx}"><i class="bi bi-image me-1.5"></i>${data.before_src ? escAttr(data.before_src) : 'Choose Before Image'}</span>
                    <i class="bi bi-upload text-xs text-gray-400"></i>
                    <input type="file" name="ba[${idx}][before_image]" accept="image/*" class="hidden" onchange="showFileName(this, 'ba_bef_lbl_${idx}', null)">
                </label>
            </div>
            <div>
                <label class="field-label">After Photo (Installed Mural)</label>
                <label class="upload-strip">
                    <span id="ba_aft_lbl_${idx}"><i class="bi bi-image me-1.5"></i>${data.after_src ? escAttr(data.after_src) : 'Choose After Image'}</span>
                    <i class="bi bi-upload text-xs text-gray-400"></i>
                    <input type="file" name="ba[${idx}][after_image]" accept="image/*" class="hidden" onchange="showFileName(this, 'ba_aft_lbl_${idx}', null)">
                </label>
            </div>
        </div>
    `;
    c.appendChild(div);
}

const initColorways = <?= json_encode($existingColorways, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?>;
const initSpecs = <?= json_encode($existingSpecs, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?>;
const initReels = <?= json_encode($existingReels, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?>;
const initBa = <?= json_encode($existingBa, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?>;

document.addEventListener('DOMContentLoaded', function() {
    if (Array.isArray(initColorways) && initColorways.length > 0) {
        initColorways.forEach(function(item) { addColorwayRow(item); });
    } else {
        addColorwayRow({ name_en: 'Default Charcoal', name_ar: 'الفحمي الافتراضي', swatch_hex: '#1E1E1C' });
    }

    if (Array.isArray(initSpecs) && initSpecs.length > 0) {
        initSpecs.forEach(function(item) { addSpecRow(item); });
    } else {
        addSpecRow({ label_en: 'Print Technology', label_ar: 'تقنية الطباعة', value_en: 'HP Latex Odourless', value_ar: 'أحبار لاتكس بدون رائحة' });
    }

    if (Array.isArray(initReels) && initReels.length > 0) {
        initReels.forEach(function(item) { addReelRow(item); });
    }

    if (Array.isArray(initBa) && initBa.length > 0) {
        initBa.forEach(function(item) { addBaRow(item); });
    }
});
</script>
</body>
</html>