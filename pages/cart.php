<?php
declare(strict_types=1);
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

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

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/offer_service.php';
require_once __DIR__ . '/../includes/custom_design_service.php';
require_once __DIR__ . '/../includes/coupon_service.php';
require_once __DIR__ . '/../includes/components/product-card.php';
require_once __DIR__ . '/../includes/components/empty-state.php';

if (!function_exists('e')) {
    function e(?string $v): string {
        return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('imgUrl')) {
    function imgUrl(string $src, int $w = 600): string {
        if (function_exists('gwImgUrl')) {
            return (string)gwImgUrl($src, $w);
        }
        if (strpos($src, 'http://') === 0 || strpos($src, 'https://') === 0 || strpos($src, '/') !== false) {
            return $src;
        }
        return 'https://images.unsplash.com/photo-' . $src . '?auto=format&fit=crop&w=' . $w . '&q=75';
    }
}

$sessionId = session_id();

function recalculateCartRow(PDO $pdo, int $cartItemId, string $sessionId): void {
    $stmt = $pdo->prepare('
        SELECT ci.*, p.category_id, p.sku, p.base_price, m.price_per_m2
        FROM cart_items ci
        JOIN products p ON p.id = ci.product_id
        LEFT JOIN materials m ON m.id = ci.material_id
        WHERE ci.id = ? AND ci.session_id = ?
        LIMIT 1
    ');
    $stmt->execute([$cartItemId, $sessionId]);
    $row = $stmt->fetch();
    if (!$row) {
        return;
    }

    $qty = max(1, (int)$row['quantity']);
    $offerEval = null;
    if (($row['item_type'] ?? 'wall') === 'kit') {
        $unitPrice = (float)$row['base_price'];
        $totalPrice = round($unitPrice * $qty, 2);
    } else {
        $w = max(50, min(1500, (int)$row['width_cm']));
        $h = max(50, min(800, (int)$row['height_cm']));
        $margin = !empty($row['safety_margin']);
        $install = !empty($row['include_install']);
        $rate = $row['price_per_m2'] !== null ? (float)$row['price_per_m2'] : (float)$row['unit_price'];
        $netArea = ($w * $h) / 10000;
        $billArea = $margin ? $netArea * 1.1 : $netArea;
        $offerEval = gwOfferEvaluateWallItem(
            $pdo,
            (int)$row['product_id'],
            (int)($row['category_id'] ?? 0),
            (string)($row['sku'] ?? ''),
            $rate,
            $billArea,
            $qty
        );
        $installCost = $install ? round($billArea * 120.0 * $qty, 2) : 0.0;
        $totalPrice = round($offerEval['final_subtotal'] + $installCost, 2);
        $unitPrice = $rate;
    }

    $upd = $pdo->prepare('UPDATE cart_items SET quantity = ?, unit_price = ?, total_price = ? WHERE id = ? AND session_id = ?');
    $upd->execute([$qty, $unitPrice, $totalPrice, $cartItemId, $sessionId]);

    if (!empty($row['is_custom_design']) && ($row['item_type'] ?? 'wall') === 'wall') {
        $cfg = gwParseCustomConfig($row['custom_config_json'] ?? null, $row['note'] ?? null);
        $w = max(50, min(1500, (int)$row['width_cm']));
        $h = max(50, min(800, (int)$row['height_cm']));
        $margin = !empty($row['safety_margin']);
        $install = !empty($row['include_install']);
        $netArea = ($w * $h) / 10000;
        $billArea = $margin ? $netArea * 1.1 : $netArea;
        $cfg['width_cm'] = $w;
        $cfg['height_cm'] = $h;
        $cfg['net_area_m2'] = round($netArea, 2);
        $cfg['bill_area_m2'] = round($billArea, 2);
        $cfg['panels'] = max(1, (int)ceil($w / 95));
        $cfg['safety_margin'] = $margin;
        $cfg['include_install'] = $install;
        $cfg['material_id'] = $row['material_id'] ? (int)$row['material_id'] : (int)($cfg['material_id'] ?? 1);
        $cfg['rate_per_m2'] = round((float)$unitPrice, 2);
        $cfg['offer_discount'] = $offerEval ? $offerEval['discount_amount'] : 0.0;
        $cfg['applied_offer'] = $offerEval ? $offerEval['applied_offer'] : null;
        $mRow = $pdo->prepare('SELECT name_en, name_ar FROM materials WHERE id = ? LIMIT 1');
        $mRow->execute([$cfg['material_id']]);
        $mData = $mRow->fetch(PDO::FETCH_ASSOC);
        if ($mData) {
            $cfg['material_en'] = (string)$mData['name_en'];
            $cfg['material_ar'] = (string)$mData['name_ar'];
        }
        $pdo->prepare('UPDATE cart_items SET custom_config_json = ? WHERE id = ? AND session_id = ?')
            ->execute([json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $cartItemId, $sessionId]);
    }
}

function buildCartPayload(PDO $pdo, string $sessionId, string $note = ''): array {
    $materialsRows = $pdo->query('SELECT id, code, name_en, name_ar, price_per_m2 FROM materials ORDER BY sort_order ASC, id ASC')->fetchAll();
    $materials = array_map(static fn($m) => [
        'id' => (int)$m['id'],
        'code' => $m['code'],
        'en' => $m['name_en'],
        'ar' => $m['name_ar'],
        'rate' => (float)$m['price_per_m2'],
    ], $materialsRows);

    $stmt = $pdo->prepare('
        SELECT ci.*, p.category_id, p.sku, p.slug, p.name_en, p.name_ar, p.detail_img, p.base_price,
               cw.name_en AS tone_en, cw.name_ar AS tone_ar, cw.swatch_hex, cw.image_src AS cw_img,
               m.name_en AS mat_en, m.name_ar AS mat_ar, m.price_per_m2 AS mat_rate,
               (SELECT pm.src FROM product_media pm WHERE pm.product_id = p.id AND pm.media_type = "img" ORDER BY pm.sort_order ASC, pm.id ASC LIMIT 1) AS media_img
        FROM cart_items ci
        JOIN products p ON p.id = ci.product_id
        LEFT JOIN product_colorways cw ON cw.id = ci.colorway_id
        LEFT JOIN materials m ON m.id = ci.material_id
        WHERE ci.session_id = ?
        ORDER BY ci.id ASC
    ');
    $stmt->execute([$sessionId]);
    $rows = $stmt->fetchAll();

    $items = [];
    $originalPrintSubtotal = 0.0;
    $offerDiscountTotal = 0.0;
    $printSubtotal = 0.0;
    foreach ($rows as $r) {
        $isCustom = !empty($r['is_custom_design']);
        $customCfg = gwParseCustomConfig($r['custom_config_json'] ?? null, $r['note'] ?? null);
        $isUploadedArtwork = !empty($r['custom_image_path']) || !empty($customCfg['is_uploaded_artwork']);
        $customNameEn = trim((string)($r['custom_design_name'] ?? ($customCfg['design_name_en'] ?? '')));
        $customNameAr = trim((string)($customCfg['design_name_ar'] ?? ''));

        $displayNameEn = ($isCustom && $isUploadedArtwork && $customNameEn !== '') ? $customNameEn : (string)$r['name_en'];
        $displayNameAr = ($isCustom && $isUploadedArtwork && $customNameAr !== '') ? $customNameAr : (string)$r['name_ar'];
        $imgResolved = $isCustom
            ? gwResolveCustomPreviewImg($r, 600)
            : imgUrl((string)($r['cw_img'] ?: ($r['media_img'] ?: $r['detail_img'])), 500);
        $fullImgResolved = $isCustom ? gwResolveCustomPreviewImg($r, 1400) : $imgResolved;

        $type = $r['item_type'] ?: 'wall';
        $qty = max(1, (int)$r['quantity']);
        $rate = $r['mat_rate'] !== null ? (float)$r['mat_rate'] : (float)$r['unit_price'];
        $w = (int)$r['width_cm'];
        $h = (int)$r['height_cm'];
        $margin = !empty($r['safety_margin']);
        $install = !empty($r['include_install']);

        if ($type === 'kit') {
            $itemOrigPrint = round((float)$r['base_price'] * $qty, 2);
            $itemOfferDisc = 0.0;
            $itemFinalPrint = $itemOrigPrint;
            $itemAppliedOffer = null;
            $itemInstCost = 0.0;
        } else {
            $w = max(50, min(1500, $w));
            $h = max(50, min(800, $h));
            $net = ($w * $h) / 10000.0;
            $area = $margin ? ($net * 1.1) : $net;
            $eval = gwOfferEvaluateWallItem(
                $pdo,
                (int)$r['product_id'],
                (int)($r['category_id'] ?? 0),
                (string)($r['sku'] ?? ''),
                $rate,
                $area,
                $qty
            );
            $itemOrigPrint = $eval['original_subtotal'];
            $itemOfferDisc = $eval['discount_amount'];
            $itemFinalPrint = $eval['final_subtotal'];
            $itemAppliedOffer = $eval['applied_offer'];
            $itemInstCost = $install ? round($area * 120.0 * $qty, 2) : 0.0;
        }

        $originalPrintSubtotal = round($originalPrintSubtotal + $itemOrigPrint, 2);
        $offerDiscountTotal = round($offerDiscountTotal + $itemOfferDisc, 2);
        $printSubtotal = round($printSubtotal + $itemFinalPrint, 2);

        $items[] = [
            'id' => (int)$r['id'],
            'productId' => (int)$r['product_id'],
            'colorwayId' => $r['colorway_id'] ? (int)$r['colorway_id'] : null,
            'sku' => $r['sku'],
            'slug' => $r['slug'],
            'url' => $isCustom
                ? ('customize.php?product_id=' . (int)$r['product_id'] . '&w=' . $w . '&h=' . $h)
                : ('product.php?slug=' . rawurlencode((string)$r['slug']) . '&id=' . (int)$r['product_id']),
            'type' => $type,
            'isCustomDesign' => $isCustom,
            'isUploadedArtwork' => $isUploadedArtwork,
            'customDesignCode' => (string)($r['custom_design_code'] ?? ($customCfg['code'] ?? '')),
            'customDesignName' => $customNameEn,
            'customImagePath' => (string)($r['custom_image_path'] ?? ''),
            'customConfigJson' => (string)($r['custom_config_json'] ?? ''),
            'zoomPct' => (int)($customCfg['zoom_pct'] ?? 100),
            'customNotes' => (string)($customCfg['notes'] ?? ''),
            'nameEn' => $displayNameEn,
            'nameAr' => $displayNameAr,
            'baseProductEn' => (string)$r['name_en'],
            'baseProductAr' => (string)$r['name_ar'],
            'toneEn' => $isCustom ? ($isUploadedArtwork ? 'Custom Uploaded Artwork' : ($r['tone_en'] ?: 'Custom Studio Crop')) : ($r['tone_en'] ?: 'Default'),
            'toneAr' => $isCustom ? ($isUploadedArtwork ? 'صورة مرفوعة مخصصة' : ($r['tone_ar'] ?: 'تخصيص الاستوديو')) : ($r['tone_ar'] ?: 'افتراضي'),
            'swatch' => $r['swatch_hex'] ?: '#765338',
            'matId' => $r['material_id'] ? (int)$r['material_id'] : ($materials[0]['id'] ?? 1),
            'rate' => $rate,
            'w' => $w,
            'h' => $h,
            'margin' => $margin,
            'install' => $install,
            'qty' => $qty,
            'basePrice' => (float)$r['base_price'],
            'originalPrintCost' => $itemOrigPrint,
            'offerDiscount' => $itemOfferDisc,
            'printCost' => $itemFinalPrint,
            'instCost' => $itemInstCost,
            'appliedOffer' => $itemAppliedOffer,
            'img' => $imgResolved,
            'fullImg' => $fullImgResolved,
            'note' => (string)($r['note'] ?? ''),
        ];
    }

    $savedNote = $note;
    if ($savedNote === '' && $items) {
        foreach ($items as $it) {
            if (empty($it['isCustomDesign']) && $it['note'] !== '') {
                $savedNote = $it['note'];
                break;
            }
        }
    }

    $couponInfo = gwGetAppliedCouponFromSession($pdo, $printSubtotal, $items);
    $appliedCoupon = $couponInfo['coupon'];

    return [
        'ok' => true,
        'items' => $items,
        'materials' => $materials,
        'promoCode' => $couponInfo['applied'] ? (string)$couponInfo['code'] : '',
        'promoType' => ($couponInfo['applied'] && $appliedCoupon) ? (string)$appliedCoupon['discount_type'] : '',
        'promoValue' => ($couponInfo['applied'] && $appliedCoupon) ? (float)$appliedCoupon['discount_amount'] : 0.0,
        'promoLabelEn' => (string)$couponInfo['label_en'],
        'promoLabelAr' => (string)$couponInfo['label_ar'],
        'discountAmount' => $couponInfo['applied'] ? round((float)$couponInfo['discount'], 2) : 0.0,
        'originalPrintSubtotal' => round($originalPrintSubtotal, 2),
        'offerDiscountTotal' => round($offerDiscountTotal, 2),
        'printSubtotal' => round($printSubtotal, 2),
        'note' => $savedNote,
    ];
}

$sessionNote = (string)($_SESSION['gw_cart_note'] ?? '');
$waDigits = preg_replace('/[^0-9]/', '', gwSetting($pdo, 'whatsapp_number', '201000000000'));
if ($waDigits === '') {
    $waDigits = '201000000000';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = (string)$_POST['action'];

    if ($action === 'inc_qty' || $action === 'dec_qty') {
        $itemId = (int)($_POST['item_id'] ?? 0);
        $qStmt = $pdo->prepare('SELECT quantity FROM cart_items WHERE id = ? AND session_id = ? LIMIT 1');
        $qStmt->execute([$itemId, $sessionId]);
        $curQty = (int)$qStmt->fetchColumn();
        if ($curQty > 0) {
            $nextQty = $action === 'inc_qty' ? $curQty + 1 : max(1, $curQty - 1);
            $pdo->prepare('UPDATE cart_items SET quantity = ? WHERE id = ? AND session_id = ?')->execute([$nextQty, $itemId, $sessionId]);
            recalculateCartRow($pdo, $itemId, $sessionId);
        }
        echo json_encode(buildCartPayload($pdo, $sessionId, $sessionNote), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($action === 'set_material') {
        $itemId = (int)($_POST['item_id'] ?? 0);
        $matId = (int)($_POST['material_id'] ?? 0);
        $mStmt = $pdo->prepare('SELECT id, price_per_m2 FROM materials WHERE id = ? LIMIT 1');
        $mStmt->execute([$matId]);
        $mat = $mStmt->fetch();
        if ($itemId > 0 && $mat) {
            $pdo->prepare('UPDATE cart_items SET material_id = ?, unit_price = ? WHERE id = ? AND session_id = ?')->execute([(int)$mat['id'], (float)$mat['price_per_m2'], $itemId, $sessionId]);
            recalculateCartRow($pdo, $itemId, $sessionId);
        }
        echo json_encode(buildCartPayload($pdo, $sessionId, $sessionNote), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($action === 'set_install') {
        $itemId = (int)($_POST['item_id'] ?? 0);
        $install = !empty($_POST['install']) ? 1 : 0;
        if ($itemId > 0) {
            $pdo->prepare('UPDATE cart_items SET include_install = ? WHERE id = ? AND session_id = ?')->execute([$install, $itemId, $sessionId]);
            recalculateCartRow($pdo, $itemId, $sessionId);
        }
        echo json_encode(buildCartPayload($pdo, $sessionId, $sessionNote), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($action === 'set_dims') {
        $itemId = (int)($_POST['item_id'] ?? 0);
        $w = max(50, min(1500, (int)($_POST['width_cm'] ?? 350)));
        $h = max(50, min(800, (int)($_POST['height_cm'] ?? 260)));
        if ($itemId > 0) {
            $pdo->prepare('UPDATE cart_items SET width_cm = ?, height_cm = ? WHERE id = ? AND session_id = ?')->execute([$w, $h, $itemId, $sessionId]);
            recalculateCartRow($pdo, $itemId, $sessionId);
        }
        echo json_encode(buildCartPayload($pdo, $sessionId, $sessionNote), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($action === 'remove_item') {
        $itemId = (int)($_POST['item_id'] ?? 0);
        if ($itemId > 0) {
            $pdo->prepare('DELETE FROM cart_items WHERE id = ? AND session_id = ?')->execute([$itemId, $sessionId]);
        }
        echo json_encode(buildCartPayload($pdo, $sessionId, $sessionNote), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($action === 'restore_item') {
        $itemData = json_decode((string)($_POST['item_json'] ?? ''), true);
        if (is_array($itemData) && !empty($itemData['productId'])) {
            $pid = (int)$itemData['productId'];
            $cid = !empty($itemData['colorwayId']) ? (int)$itemData['colorwayId'] : null;
            $mid = !empty($itemData['matId']) ? (int)$itemData['matId'] : null;
            $w = max(50, min(1500, (int)($itemData['w'] ?? 350)));
            $h = max(50, min(800, (int)($itemData['h'] ?? 260)));
            $margin = !empty($itemData['margin']) ? 1 : 0;
            $install = !empty($itemData['install']) ? 1 : 0;
            $qty = max(1, (int)($itemData['qty'] ?? 1));
            $type = (($itemData['type'] ?? 'wall') === 'kit') ? 'kit' : 'wall';

            $pMetaSt = $pdo->prepare('SELECT category_id, sku, base_price FROM products WHERE id = ? LIMIT 1');
            $pMetaSt->execute([$pid]);
            $pMeta = $pMetaSt->fetch(PDO::FETCH_ASSOC) ?: ['category_id' => 0, 'sku' => '', 'base_price' => 250];
            $rate = 690.0;
            if ($type === 'kit') {
                $rate = (float)($pMeta['base_price'] ?: 250);
            } elseif ($mid) {
                $mSt = $pdo->prepare('SELECT price_per_m2 FROM materials WHERE id = ? LIMIT 1');
                $mSt->execute([$mid]);
                $rate = (float)($mSt->fetchColumn() ?: 690);
            }

            $netArea = ($w * $h) / 10000;
            $billArea = $margin ? $netArea * 1.1 : $netArea;
            if ($type === 'kit') {
                $totalPrice = round($rate * $qty, 2);
            } else {
                $rEval = gwOfferEvaluateWallItem($pdo, $pid, (int)$pMeta['category_id'], (string)$pMeta['sku'], $rate, $billArea, $qty);
                $totalPrice = round($rEval['final_subtotal'] + ($install ? round($billArea * 120.0 * $qty, 2) : 0.0), 2);
            }

            $isCust = !empty($itemData['isCustomDesign']) ? 1 : 0;
            $custCode = !empty($itemData['customDesignCode']) ? substr((string)$itemData['customDesignCode'], 0, 40) : null;
            $custName = !empty($itemData['customDesignName']) ? substr((string)$itemData['customDesignName'], 0, 180) : null;
            $custImg = !empty($itemData['customImagePath']) ? substr((string)$itemData['customImagePath'], 0, 255) : null;
            $custCfg = !empty($itemData['customConfigJson']) ? (string)$itemData['customConfigJson'] : null;

            $ins = $pdo->prepare('
                INSERT INTO cart_items (
                    session_id, product_id, colorway_id, material_id, item_type,
                    is_custom_design, custom_design_code, custom_design_name, custom_image_path, custom_config_json,
                    width_cm, height_cm, safety_margin, include_install, quantity, unit_price, total_price, note
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ');
            $ins->execute([
                $sessionId, $pid, $cid, $mid, $type,
                $isCust, $custCode, $custName, $custImg, $custCfg,
                $w, $h, $margin, $install, $qty, $rate, $totalPrice, (string)($itemData['note'] ?? '')
            ]);
        }
        echo json_encode(buildCartPayload($pdo, $sessionId, $sessionNote), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($action === 'clear_cart') {
        $pdo->prepare('DELETE FROM cart_items WHERE session_id = ?')->execute([$sessionId]);
        gwClearAppliedCoupon();
        $_SESSION['gw_cart_note'] = '';
        echo json_encode(buildCartPayload($pdo, $sessionId, ''), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($action === 'add_to_cart') {
        $pid = (int)($_POST['product_id'] ?? 0);
        if ($pid > 0) {
            $pStmt = $pdo->prepare('SELECT id, category_id, sku, base_price FROM products WHERE id = ? AND is_active = 1 LIMIT 1');
            $pStmt->execute([$pid]);
            $prod = $pStmt->fetch();
            if ($prod) {
                $isKit = ((string)($prod['sku'] ?? '') === 'GW-KIT');
                $type = $isKit ? 'kit' : 'wall';
                $w = $isKit ? 0 : 350;
                $h = $isKit ? 0 : 260;

                $cwRow = $pdo->prepare('SELECT id FROM product_colorways WHERE product_id = ? ORDER BY sort_order ASC, id ASC LIMIT 1');
                $cwRow->execute([$pid]);
                $cid = $cwRow->fetchColumn() ?: null;

                $mRow = $pdo->query('SELECT id, price_per_m2 FROM materials ORDER BY sort_order ASC, id ASC LIMIT 1')->fetch();
                $mid = $mRow ? (int)$mRow['id'] : null;
                $rate = $isKit ? (float)$prod['base_price'] : ($mRow ? (float)$mRow['price_per_m2'] : (float)$prod['base_price']);
                $netArea = ($w * $h) / 10000;
                $billArea = $netArea * 1.1;
                if ($isKit) {
                    $totalPrice = round($rate, 2);
                } else {
                    $aEval = gwOfferEvaluateWallItem($pdo, $pid, (int)($prod['category_id'] ?? 0), (string)($prod['sku'] ?? ''), $rate, $billArea, 1);
                    $totalPrice = $aEval['final_subtotal'];
                }

                $ins = $pdo->prepare('INSERT INTO cart_items (session_id, product_id, colorway_id, material_id, item_type, width_cm, height_cm, safety_margin, include_install, quantity, unit_price, total_price) VALUES (?, ?, ?, ?, ?, ?, ?, 1, 0, 1, ?, ?)');
                $ins->execute([$sessionId, $pid, $cid, $mid, $type, $w, $h, $rate, $totalPrice]);
            }
        }
        echo json_encode(buildCartPayload($pdo, $sessionId, $sessionNote), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($action === 'quick_add') {
        $key = (string)($_POST['key'] ?? '');
        $skuMap = [
            'swatch' => ['sku' => 'GW-KIT', 'type' => 'kit', 'w' => 0, 'h' => 0, 'install' => 0],
            'sahara' => ['sku' => 'GW-3012', 'type' => 'wall', 'w' => 250, 'h' => 260, 'install' => 1],
            'pines'  => ['sku' => 'GW-1088', 'type' => 'wall', 'w' => 300, 'h' => 260, 'install' => 0],
            'marble' => ['sku' => 'GW-4015', 'type' => 'wall', 'w' => 300, 'h' => 260, 'install' => 1],
        ];
        if (isset($skuMap[$key])) {
            $cfg = $skuMap[$key];
            $pStmt = $pdo->prepare('SELECT id, category_id, sku, base_price FROM products WHERE sku = ? AND is_active = 1 LIMIT 1');
            $pStmt->execute([$cfg['sku']]);
            $prod = $pStmt->fetch();
            if ($prod) {
                $pid = (int)$prod['id'];
                $cwRow = $pdo->prepare('SELECT id FROM product_colorways WHERE product_id = ? ORDER BY sort_order ASC, id ASC LIMIT 1');
                $cwRow->execute([$pid]);
                $cid = $cwRow->fetchColumn() ?: null;

                $mRow = $pdo->query('SELECT id, price_per_m2 FROM materials ORDER BY sort_order ASC, id ASC LIMIT 1')->fetch();
                $mid = $mRow ? (int)$mRow['id'] : null;
                $rate = $cfg['type'] === 'kit' ? (float)$prod['base_price'] : ($mRow ? (float)$mRow['price_per_m2'] : (float)$prod['base_price']);
                $netArea = ($cfg['w'] * $cfg['h']) / 10000;
                $billArea = $netArea * 1.1;
                if ($cfg['type'] === 'kit') {
                    $totalPrice = round($rate, 2);
                } else {
                    $qEval = gwOfferEvaluateWallItem($pdo, $pid, (int)($prod['category_id'] ?? 0), (string)($prod['sku'] ?? ''), $rate, $billArea, 1);
                    $totalPrice = round($qEval['final_subtotal'] + ($cfg['install'] ? round($billArea * 120.0, 2) : 0.0), 2);
                }

                $ins = $pdo->prepare('INSERT INTO cart_items (session_id, product_id, colorway_id, material_id, item_type, width_cm, height_cm, safety_margin, include_install, quantity, unit_price, total_price) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, 1, ?, ?)');
                $ins->execute([$sessionId, $pid, $cid, $mid, $cfg['type'], $cfg['w'], $cfg['h'], $cfg['install'], $rate, $totalPrice]);
            }
        }
        echo json_encode(buildCartPayload($pdo, $sessionId, $sessionNote), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($action === 'remove_promo') {
        gwClearAppliedCoupon();
        $payload = buildCartPayload($pdo, $sessionId, $sessionNote);
        $payload['promoStatus'] = 'removed';
        $payload['promoMessageEn'] = 'Coupon removed.';
        $payload['promoMessageAr'] = 'تمت إزالة كود الخصم.';
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($action === 'apply_promo') {
        $code = strtoupper(trim((string)($_POST['code'] ?? '')));
        if ($code === '') {
            gwClearAppliedCoupon();
            $payload = buildCartPayload($pdo, $sessionId, $sessionNote);
            $payload['promoStatus'] = 'empty';
            $payload['promoMessageEn'] = 'Please enter a coupon code.';
            $payload['promoMessageAr'] = 'يرجى إدخال كود الخصم.';
            echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        $basePayload = buildCartPayload($pdo, $sessionId, $sessionNote);
        $check = gwValidateCoupon($pdo, $code, (float)$basePayload['printSubtotal'], $basePayload['items']);
        if ($check['ok']) {
            gwStoreAppliedCoupon($check['coupon']);
        } else {
            gwClearAppliedCoupon();
        }
        $payload = buildCartPayload($pdo, $sessionId, $sessionNote);
        $payload['promoStatus'] = (string)$check['status'];
        $payload['promoMessageEn'] = (string)$check['message_en'];
        $payload['promoMessageAr'] = (string)$check['message_ar'];
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($action === 'save_note') {
        $note = trim((string)($_POST['note'] ?? ''));
        $_SESSION['gw_cart_note'] = $note;
        $pdo->prepare('UPDATE cart_items SET note = ? WHERE session_id = ? AND COALESCE(is_custom_design, 0) = 0')->execute([$note, $sessionId]);
        echo json_encode(buildCartPayload($pdo, $sessionId, $note), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    echo json_encode(['ok' => false]);
    exit;
}

$upsellRows = $pdo->query('
    SELECT p.*,
           c.name_en AS cat_en, c.name_ar AS cat_ar, c.slug AS cat_slug,
           (SELECT pm.src FROM product_media pm WHERE pm.product_id = p.id AND pm.media_type = "img" ORDER BY pm.sort_order ASC, pm.id ASC LIMIT 1) AS main_img,
           (SELECT pm.src FROM product_media pm WHERE pm.product_id = p.id AND pm.media_type = "img" ORDER BY pm.sort_order ASC, pm.id ASC LIMIT 1 OFFSET 1) AS alt_img
    FROM products p
    JOIN categories c ON c.id = p.category_id
    WHERE p.is_active = 1 AND p.sku IN ("GW-KIT", "GW-3012", "GW-1088", "GW-4015")
    ORDER BY FIELD(p.sku, "GW-KIT", "GW-3012", "GW-1088", "GW-4015")
')->fetchAll();

if (!$upsellRows) {
    $upsellRows = $pdo->query('
        SELECT p.*,
               c.name_en AS cat_en, c.name_ar AS cat_ar, c.slug AS cat_slug,
               (SELECT pm.src FROM product_media pm WHERE pm.product_id = p.id AND pm.media_type = "img" ORDER BY pm.sort_order ASC, pm.id ASC LIMIT 1) AS main_img,
               (SELECT pm.src FROM product_media pm WHERE pm.product_id = p.id AND pm.media_type = "img" ORDER BY pm.sort_order ASC, pm.id ASC LIMIT 1 OFFSET 1) AS alt_img
        FROM products p
        JOIN categories c ON c.id = p.category_id
        WHERE p.is_active = 1
        ORDER BY p.id ASC LIMIT 4
    ')->fetchAll();
}

$upsellSwatches = [];
if ($upsellRows) {
    $upIds = array_map(static fn($r) => (int)$r['id'], $upsellRows);
    $ph = implode(',', array_fill(0, count($upIds), '?'));
    try {
        $swStmt = $pdo->prepare("SELECT product_id, swatch_hex FROM product_colorways WHERE product_id IN ($ph) ORDER BY sort_order ASC, id ASC");
        $swStmt->execute($upIds);
        foreach ($swStmt->fetchAll() as $swRow) {
            if (!empty($swRow['swatch_hex'])) {
                $upsellSwatches[(int)$swRow['product_id']][] = (string)$swRow['swatch_hex'];
            }
        }
    } catch (Throwable $e) {
    }
}

$initialPayload = buildCartPayload($pdo, $sessionId, $sessionNote);
$promoCode = (string)($initialPayload['promoCode'] ?? '');
?>
<!doctype html>
<html lang="en" dir="ltr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Your Cart — Gray Walls Custom 3D Wallpaper</title>
<meta name="description" content="Review your custom-sized 3D wallpaper order, dimensions, materials, and installation.">
<link rel="icon" href="logo/gray-walls-G-charcoal.png">
<script src="https://cdn.tailwindcss.com"></script>
<script>
tailwind.config={theme:{extend:{colors:{charcoal:'#1E1E1C',umber:'#6A5F4E',taupe:'#8A8479',greige:'#B7B2A6',linen:'#E8E5DF',cream:'#F7F5F0',bronze:'#765338',lightbronze:'#C19A6B',ink:'#2B2A28'},fontFamily:{serif:['TM Serif','Georgia','serif'],sans:['TM Sans','Helvetica Neue','Arial','sans-serif']},letterSpacing:{label:'.2em'}}}}
</script>
<style>
@font-face{font-family:'TM Serif';src:url('fonts/thmanyahserifdisplay-Regular.woff2') format('woff2');font-weight:400;font-display:swap}
@font-face{font-family:'TM Serif';src:url('fonts/thmanyahserifdisplay-Medium.woff2') format('woff2');font-weight:500;font-display:swap}
@font-face{font-family:'TM Serif';src:url('fonts/thmanyahserifdisplay-Bold.woff2') format('woff2');font-weight:700;font-display:swap}
@font-face{font-family:'TM Sans';src:url('fonts/thmanyahsans-Regular.woff2') format('woff2');font-weight:400;font-display:swap}
@font-face{font-family:'TM Sans';src:url('fonts/thmanyahsans-Medium.woff2') format('woff2');font-weight:500;font-display:swap}
@font-face{font-family:'TM Sans';src:url('fonts/thmanyahsans-Bold.woff2') format('woff2');font-weight:700;font-display:swap}
html{scroll-behavior:smooth}
html,body{overflow-x:clip;max-width:100%;background:#FFFFFF}
body{line-height:1.7;font-variant-numeric:tabular-nums;color:#1E1E1C}
[dir="rtl"] body{line-height:1.9}
[dir="rtl"] [class*="tracking-"],[dir="rtl"] .eyebrow{letter-spacing:0!important;text-transform:none!important}
[dir="rtl"] .arrow{display:inline-block;transform:scaleX(-1)}
:focus-visible{outline:2px solid #765338;outline-offset:3px}
img{display:block;max-width:100%}
.ph{width:100%;height:100%;object-fit:cover;background:#EFECE6;transition:transform .85s cubic-bezier(.2,.7,.2,1)}
.zoom:hover .ph{transform:scale(1.05)}
.eyebrow{font-size:12px;letter-spacing:.24em;text-transform:uppercase;color:#765338;margin-bottom:8px}

.meter-track{height:4px;background:#E8E5DF;border-radius:99px;overflow:hidden}
.meter-bar{height:100%;background:#1E1E1C;border-radius:99px;transition:width .55s cubic-bezier(.2,.7,.2,1),background .3s}
.meter-bar.done{background:#765338}

.cart-item{display:grid;grid-template-columns:104px 1fr;gap:20px;padding:28px 0;border-bottom:1px solid #E8E5DF;transition:opacity .28s ease,transform .28s ease}
@media (min-width:640px){.cart-item{grid-template-columns:138px 1fr;gap:28px;padding:32px 0}}
.cart-item.removing{opacity:0;transform:translateX(-16px)}

.dim-pill{display:inline-flex;align-items:center;border:1px solid #E5E2DC;border-radius:8px;height:38px;padding:0 10px;background:#FFFFFF;transition:border-color .2s}
.dim-pill:focus-within{border-color:#1E1E1C}
.dim-pill input{width:46px;border:0;outline:none;background:transparent;font-size:14px;font-weight:500;color:#1E1E1C;text-align:center}
.dim-pill span{font-size:11px;color:#8A8479}

.mat-chip{padding:5px 11px;border-radius:99px;border:1px solid #E8E5DF;background:#FFFFFF;font-size:11px;font-weight:500;color:#6A5F4E;cursor:pointer;transition:all .2s}
.mat-chip:hover{border-color:#B7B2A6;color:#1E1E1C}
.mat-chip.on{background:#1E1E1C;border-color:#1E1E1C;color:#FFFFFF}

.qty-box{display:inline-flex;align-items:center;border:1px solid #E5E2DC;border-radius:8px;height:36px;background:#FFFFFF}
.qty-btn{width:32px;height:100%;display:inline-flex;align-items:center;justify-content:center;color:#6A5F4E;font-size:15px;transition:color .2s,background .2s}
.qty-btn:hover{color:#1E1E1C;background:#F7F5F0}
.qty-num{min-width:26px;text-align:center;font-size:13px;font-weight:600;color:#1E1E1C}

.sw-toggle{position:relative;width:36px;height:20px;flex:none}
.sw-toggle input{opacity:0;width:0;height:0}
.sw-slider{position:absolute;inset:0;background:#E2DFD9;border-radius:99px;transition:.22s;cursor:pointer}
.sw-slider:before{content:"";position:absolute;width:14px;height:14px;left:3px;top:3px;background:#FFFFFF;border-radius:50%;transition:.22s}
.sw-toggle input:checked+.sw-slider{background:#1E1E1C}
.sw-toggle input:checked+.sw-slider:before{transform:translateX(16px)}

.field-box{width:100%;height:44px;border:1px solid #E2DFD9;border-radius:8px;padding:0 14px;font-size:13px;color:#1E1E1C;background:#FFFFFF;outline:none;transition:border-color .2s}
.field-box:focus{border-color:#1E1E1C}
.field-box::placeholder{color:#8A8479}

.cta-dark{display:inline-flex;align-items:center;justify-content:center;gap:10px;width:100%;height:52px;background:#1E1E1C;color:#FFFFFF;font-size:12px;letter-spacing:.16em;text-transform:uppercase;font-weight:500;border-radius:8px;transition:background .22s;cursor:pointer}
.cta-dark:hover{background:#765338}
[dir="rtl"] .cta-dark{letter-spacing:0;text-transform:none}

.toast{position:fixed;bottom:24px;left:50%;transform:translateX(-50%) translateY(20px);background:#1E1E1C;color:#FFFFFF;padding:12px 22px;border-radius:99px;font-size:13px;z-index:90;opacity:0;pointer-events:none;transition:all .3s;display:inline-flex;align-items:center;gap:14px}
.toast.show{opacity:1;transform:translateX(-50%) translateY(0);pointer-events:auto}
</style>
<?php require_once __DIR__ . "/../includes/tracking/Tracking.php"; GrayWallsTracking::init($pdo); echo GrayWallsTracking::renderHeadScripts("../"); ?>
</head>
<body class="bg-white text-charcoal font-sans antialiased">
<?php echo GrayWallsTracking::renderBodyNoScript(); require __DIR__ . "/../includes/navbar.php"; ?>

<main class="max-w-[1400px] mx-auto px-5 py-10 sm:py-14">

  <div class="flex flex-wrap items-center justify-between gap-4 pb-8 border-b border-linen">
    <div class="flex flex-wrap items-center gap-x-3 gap-y-2 text-xs">
      <span class="inline-flex items-center gap-2 font-medium text-charcoal">
        <span class="w-5 h-5 rounded-full bg-charcoal text-white inline-flex items-center justify-center text-[10px]">1</span>
        <span data-ar="السلة">Cart</span>
      </span>
      <span class="w-8 h-px bg-linen"></span>
      <span class="inline-flex items-center gap-2 text-taupe">
        <span class="w-5 h-5 rounded-full border border-linen inline-flex items-center justify-center text-[10px]">2</span>
        <span data-ar="الدفع والشحن">Checkout</span>
      </span>
      <span class="w-8 h-px bg-linen"></span>
      <span class="inline-flex items-center gap-2 text-taupe">
        <span class="w-5 h-5 rounded-full border border-linen inline-flex items-center justify-center text-[10px]">3</span>
        <span data-ar="معاينة واتساب">WhatsApp Proof</span>
      </span>
    </div>

    <a href="products.php" class="text-xs font-medium text-umber hover:text-charcoal transition-colors inline-flex items-center gap-2">
      <span class="arrow">←</span>
      <span data-ar="متابعة التسوّق">Continue Shopping</span>
    </a>
  </div>

  <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-6 pt-10 pb-8">
    <div>
      <p class="eyebrow" data-ar="جراي وولز · مطبوع بالسنتيمتر">Gray Walls · Made to Measure</p>
      <h1 class="font-serif font-medium text-[clamp(36px,4.8vw,56px)] leading-[1.05] text-charcoal">
        <span data-ar="سلة المشتريات">Your Cart</span>
        <span class="text-bronze font-sans text-lg sm:text-xl font-normal ms-2" id="cartCountLabel">(00)</span>
      </h1>
    </div>

    <div class="flex items-center gap-8 text-xs">
      <div>
        <span class="block text-[10px] uppercase tracking-[.18em] text-taupe" data-ar="إجمالي المساحة">Total Print Area</span>
        <b class="font-serif text-2xl font-normal text-charcoal" id="topArea" dir="ltr">0.0 m²</b>
      </div>
      <span class="w-px h-8 bg-linen"></span>
      <div>
        <span class="block text-[10px] uppercase tracking-[.18em] text-taupe" data-ar="عدد الشرائح">Numbered Panels</span>
        <b class="font-serif text-2xl font-normal text-charcoal" id="topPanels">0</b>
      </div>
    </div>
  </div>

  <div id="offerBar" class="mb-10 bg-cream/70 border border-linen rounded-xl px-5 py-4">
    <div class="flex flex-wrap items-center justify-between gap-2 text-xs mb-2.5">
      <span id="offerText" class="text-charcoal font-medium"></span>
      <span id="offerBadge" class="text-[11px] uppercase tracking-[.16em] text-bronze font-semibold"></span>
    </div>
    <div class="meter-track">
      <div id="offerFill" class="meter-bar" style="width:0%"></div>
    </div>
  </div>

  <div id="cartLayout" class="grid lg:grid-cols-12 gap-10 xl:gap-14 items-start">
    <section class="lg:col-span-7 xl:col-span-8">
      <div class="flex items-center justify-between text-[11px] uppercase tracking-[.18em] text-taupe pb-3.5 border-b border-charcoal">
        <span data-ar="الجدران والمقاسات">Mural & Custom Dimensions</span>
        <button id="clearCartBtn" type="button" class="hover:text-[#B3261E] transition-colors" data-ar="إفراغ السلة">Clear cart</button>
      </div>
      <div id="cartList"></div>
    </section>

    <aside class="lg:col-span-5 xl:col-span-4 lg:sticky lg:top-10 bg-cream/60 border border-linen rounded-2xl p-6 sm:p-8">
      <div class="flex items-baseline justify-between pb-5 border-b border-linen">
        <h2 class="font-serif text-3xl font-medium text-charcoal" data-ar="ملخص الطلب">Order Summary</h2>
        <span class="text-xs text-umber" id="sumMeta"></span>
      </div>

      <div class="py-5 space-y-3 text-sm border-b border-linen">
        <div class="flex justify-between">
          <span class="text-umber" data-ar="إجمالي الطباعة">Print Subtotal</span>
          <b class="font-medium text-charcoal" id="sumSub" dir="ltr">0 EGP</b>
        </div>
        <div class="flex justify-between">
          <span class="text-umber" data-ar="خدمة التركيب">Installation</span>
          <span class="text-end">
            <s id="sumInstallOld" class="text-xs text-taupe me-2 hidden" dir="ltr"></s>
            <b class="font-medium text-charcoal" id="sumInstall" dir="ltr">0 EGP</b>
          </span>
        </div>
        <div id="offerDiscountRow" class="flex justify-between text-[#1E6B43] hidden">
          <span data-ar="خصم العروض التلقائي">Product Offers</span>
          <b class="font-medium" id="sumOfferDiscount" dir="ltr">-0 EGP</b>
        </div>
        <div id="discountRow" class="flex justify-between text-bronze hidden">
          <span data-ar="خصم الكود">Promo Discount</span>
          <b class="font-medium" id="sumDiscount" dir="ltr">-0 EGP</b>
        </div>
        <div class="flex justify-between">
          <span class="text-umber" data-ar="الشحن لجميع المحافظات">Delivery across Egypt</span>
          <b class="font-medium text-bronze" data-ar="مجاني">Free</b>
        </div>
      </div>

      <div class="py-5 space-y-4 border-b border-linen">
        <div>
          <label for="promoInput" class="block text-[11px] uppercase tracking-[.16em] text-umber mb-2" data-ar="كود الخصم">Coupon Code</label>
          <div class="flex gap-2">
            <input id="promoInput" type="text" value="" autocomplete="off" placeholder="Enter coupon code" data-ar-ph="أدخل كود الخصم" class="field-box uppercase tracking-[.08em]" dir="ltr">
            <button id="applyPromoBtn" type="button" class="px-4 h-[44px] rounded-lg border border-charcoal text-[11px] uppercase tracking-[.14em] font-medium text-charcoal hover:bg-charcoal hover:text-white transition-colors shrink-0 cursor-pointer" data-ar="تطبيق">Apply</button>
          </div>
          <div id="appliedCouponBar" class="hidden mt-2.5 flex items-center justify-between gap-2 px-3 py-2 rounded-lg bg-white border border-bronze/30 text-xs">
            <span class="font-medium text-charcoal truncate"><b id="appliedCouponCode" class="text-bronze" dir="ltr"></b> <span id="appliedCouponLabel" class="text-umber ms-1"></span></span>
            <button id="removePromoBtn" type="button" class="text-[11px] font-semibold text-[#B3261E] hover:underline shrink-0 cursor-pointer" data-ar="إزالة">Remove</button>
          </div>
          <p id="promoMsg" class="text-xs mt-1.5 min-h-[1rem] text-bronze"></p>
        </div>

        <div>
          <label for="orderNote" class="block text-[11px] uppercase tracking-[.16em] text-umber mb-2" data-ar="ملاحظات للجدار (اختياري)">Wall Notes (Optional)</label>
          <input id="orderNote" type="text" value="<?= e($initialPayload['note']) ?>" placeholder="e.g. AC unit on top right" data-ar-ph="مثال: يوجد تكييف أعلى اليمين" class="field-box">
        </div>
      </div>

      <div class="py-6 flex items-end justify-between gap-4">
        <div>
          <span class="text-[11px] uppercase tracking-[.18em] text-umber block" data-ar="الإجمالي التقديري">Estimated Total</span>
          <p class="font-serif text-4xl sm:text-[42px] font-medium leading-none mt-2 text-charcoal"><span id="sumTotal">0</span> <span class="text-base text-umber" data-ar="جنيه">EGP</span></p>
        </div>
        <span class="text-[11px] text-taupe text-end leading-snug" data-ar="شامل الضريبة<br>وبروفة واتساب">VAT incl.<br>Free proof</span>
      </div>

      <div class="space-y-2.5">
        <a href="checkout.php" id="checkoutBtn" class="cta-dark">
          <span data-ar="إتمام الطلب">Proceed to Checkout</span>
          <span class="arrow">→</span>
        </a>
        <a id="waCartBtn" href="https://wa.me/<?= e($waDigits) ?>" target="_blank" rel="noopener" class="w-full h-[50px] inline-flex items-center justify-center gap-2.5 border border-charcoal bg-white text-charcoal text-[12px] tracking-[.15em] uppercase font-medium rounded-lg hover:bg-[#25D366] hover:border-[#25D366] hover:text-white transition-colors">
          <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="M3 21l1.5-4.5A8.5 8.5 0 1112 20.5a8.5 8.5 0 01-4-1z"/><path d="M9 8.5c0 3.5 3 6.5 6.5 6.5l1-1.5-2-1-1 .7a4 4 0 01-2-2l.7-1-1-2z" fill="currentColor"/></svg>
          <span data-ar="تأكيد عبر واتساب">Confirm via WhatsApp</span>
        </a>
      </div>

      <ul class="mt-6 pt-5 border-t border-linen space-y-2 text-xs text-umber">
        <li class="flex items-center gap-2">
          <svg class="w-3.5 h-3.5 text-bronze shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 13l4 4L19 7"/></svg>
          <span data-ar="مراجعة التصميم والألوان على واتساب قبل الطباعة">Free WhatsApp layout proof before printing</span>
        </li>
        <li class="flex items-center gap-2">
          <svg class="w-3.5 h-3.5 text-bronze shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 13l4 4L19 7"/></svg>
          <span data-ar="توصيل خلال ٣–٥ أيام عمل لجميع المحافظات">3–5 business days delivery across Egypt</span>
        </li>
        <li class="flex items-center gap-2">
          <svg class="w-3.5 h-3.5 text-bronze shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 13l4 4L19 7"/></svg>
          <span data-ar="خامات أوروبية وأحبار آمنة بدون رائحة">Certified European substrates & odourless inks</span>
        </li>
      </ul>
    </aside>
  </div>

  <?php if ($upsellRows): ?>
  <section id="upsellSec" class="mt-20 pt-14 border-t border-linen">
    <div class="flex items-end justify-between mb-8">
      <div>
        <p class="eyebrow" data-ar="أكمل مساحتك">Complete Your Space</p>
        <h2 class="font-serif font-medium text-[clamp(28px,3.8vw,42px)] leading-[1.1]" data-ar="تصاميم وعينات مقترحة">Pair with your wall</h2>
      </div>
      <a href="products.php" class="text-sm text-umber hover:text-charcoal transition-colors"><span data-ar="عرض الكل">Show all</span> <span class="arrow">→</span></a>
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-5">
      <?php foreach ($upsellRows as $up): ?>
        <?php
          $up['main_img'] = $up['main_img'] ?: ($up['detail_img'] ?? '');
          $up['alt_img'] = $up['alt_img'] ?: $up['main_img'];
          gwRenderProductCard($up, [
              'swatches' => $upsellSwatches[(int)$up['id']] ?? [],
              'show_category' => true,
          ]);
        ?>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php
  gwRenderEmptyState([
      'id'         => 'emptyState',
      'hidden'     => true,
      'class'      => 'my-10 max-w-2xl mx-auto',
      'icon'       => 'cart',
      'eyebrow_en' => 'Shopping Cart',
      'eyebrow_ar' => 'سلة المشتريات',
      'title_en'   => 'Your cart is waiting for something beautiful.',
      'title_ar'   => 'سلتك بانتظار تصميم استثنائي.',
      'desc_en'    => 'Explore our collection and find the perfect design for your space.',
      'desc_ar'    => 'استكشف مجموعتنا واختر التصميم المثالي لمساحتك.',
      'primary'    => [
          'label_en' => 'Explore Products',
          'label_ar' => 'تصفح المنتجات',
          'href'     => gwUrl('pages/products.php'),
      ],
      'secondary'  => [
          'label_en' => 'Custom Wall Studio',
          'label_ar' => 'استوديو التصميم المخصص',
          'href'     => gwUrl('pages/customize.php'),
      ],
  ]);
  ?>

</main>

<div id="toast" class="toast" role="status">
  <span id="toastText"></span>
  <button id="toastUndo" type="button" class="hidden text-lightbronze underline underline-offset-4 text-xs uppercase tracking-[.12em] font-semibold" data-ar="تراجع">Undo</button>
</div>

<script>
(function(){
var $=function(s,c){return(c||document).querySelector(s)};
var $$=function(s,c){return Array.prototype.slice.call((c||document).querySelectorAll(s))};

var initData=<?= json_encode($initialPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
var waDigits=<?= json_encode($waDigits) ?>;
var lang='en';
var items=initData.items||[];
var materials=initData.materials||[];
var promoCode=String(initData.promoCode||'');
var promoLabelEn=String(initData.promoLabelEn||'');
var promoLabelAr=String(initData.promoLabelAr||'');
var discountAmount=Number(initData.discountAmount||0);
var lastRemoved=null;
var shownTotal=0,totalAnim=0;
var noteTimer=null;

function postCart(payload,cb){
  var fd=new FormData();
  Object.keys(payload).forEach(function(k){fd.append(k,payload[k])});
  fetch(window.location.href,{method:'POST',body:fd})
    .then(function(r){return r.json()})
    .then(function(d){
      if(d&&d.ok){
        items=d.items||[];
        if(Array.isArray(d.materials)&&d.materials.length)materials=d.materials;
        promoCode=String(d.promoCode||'');
        promoLabelEn=String(d.promoLabelEn||'');
        promoLabelAr=String(d.promoLabelAr||'');
        discountAmount=Number(d.discountAmount||0);
      }
      if(cb)cb(d);
    })
    .catch(function(){});
}

function getMat(id){
  return materials.find(function(m){return Number(m.id)===Number(id)})||materials[0]||{id:1,en:'Non-woven',ar:'نان وفن',rate:690};
}

function animateTotal(target){
  cancelAnimationFrame(totalAnim);
  var start=shownTotal,diff=target-start,t0=performance.now(),dur=240;
  function step(t){
    var p=Math.min(1,(t-t0)/dur);
    var ease=1-Math.pow(1-p,3);
    shownTotal=Math.round(start+diff*ease);
    $('#sumTotal').textContent=shownTotal.toLocaleString();
    if(p<1)totalAnim=requestAnimationFrame(step);
  }
  totalAnim=requestAnimationFrame(step);
}

var toast=$('#toast'),toastText=$('#toastText'),toastUndo=$('#toastUndo'),toastT=null;
function showToast(txt,canUndo){
  toastText.textContent=txt;
  toastUndo.classList.toggle('hidden',!canUndo);
  toast.classList.add('show');
  clearTimeout(toastT);
  toastT=setTimeout(function(){toast.classList.remove('show')},3400);
}

toastUndo.addEventListener('click',function(){
  if(!lastRemoved)return;
  var saved=lastRemoved;
  lastRemoved=null;
  toast.classList.remove('show');
  postCart({action:'restore_item',item_json:JSON.stringify(saved.item)},function(){render()});
});

function calcItem(it){
  if(it.type==='kit'){
    var kp=typeof it.printCost==='number'?it.printCost:Math.round((it.basePrice||it.rate||250)*it.qty);
    return{area:0,panels:0,origPrintCost:kp,offerDiscount:0,printCost:kp,instCost:0,mat:getMat(it.matId)};
  }
  var m=getMat(it.matId);
  var rate=m.rate||it.rate||690;
  var net=(it.w*it.h)/10000;
  var area=it.margin?net*1.1:net;
  var panels=Math.max(1,Math.ceil(it.w/95));
  var origPrintCost=typeof it.originalPrintCost==='number'?it.originalPrintCost:Math.round(area*rate*it.qty*100)/100;
  var offerDiscount=typeof it.offerDiscount==='number'?it.offerDiscount:0;
  var printCost=typeof it.printCost==='number'?it.printCost:Math.max(0,Math.round((origPrintCost-offerDiscount)*100)/100);
  var instCost=typeof it.instCost==='number'?it.instCost:(it.install?Math.round(area*120*it.qty*100)/100:0);
  return{area:area,panels:panels,origPrintCost:origPrintCost,offerDiscount:offerDiscount,printCost:printCost,instCost:instCost,mat:m};
}

function render(){
  var ar=lang==='ar';
  var cur=ar?'جنيه':'EGP';
  var list=$('#cartList');
  var totalCount=items.reduce(function(a,it){return a+it.qty},0);
  var totalWalls=items.reduce(function(a,it){return a+(it.type==='wall'?it.qty:0)},0);
  $('#cartCountLabel').textContent='('+(totalCount<10?'0':'')+totalCount+')';

  var cc=document.getElementById('cartCnt');
  if(cc)cc.textContent=totalCount;

  if(items.length===0){
    $('#cartLayout').classList.add('hidden');
    $('#offerBar').classList.add('hidden');
    if($('#upsellSec'))$('#upsellSec').classList.add('hidden');
    $('#emptyState').classList.remove('hidden');
    $('#topArea').textContent='0.0 m²';
    $('#topPanels').textContent='0';
    return;
  }
  $('#cartLayout').classList.remove('hidden');
  $('#offerBar').classList.remove('hidden');
  if($('#upsellSec'))$('#upsellSec').classList.remove('hidden');
  $('#emptyState').classList.add('hidden');

  var freeInstall=totalWalls>=2;
  var pct=Math.min(100,(totalWalls/2)*100);
  var fill=$('#offerFill');
  fill.style.width=pct+'%';
  fill.classList.toggle('done',freeInstall);
  if(freeInstall){
    $('#offerText').textContent=ar?'تركيب مجاني داخل القاهرة والجيزة مفعّل (عرض الجدارين)':'Free installation in Cairo & Giza unlocked (2+ Walls Offer)';
    $('#offerBadge').textContent=ar?'مفعّل ✓':'Unlocked ✓';
  }else{
    $('#offerText').textContent=ar?'أضف جداراً واحداً آخر للحصول على تركيب مجاني داخل القاهرة والجيزة':'Add 1 more wall to unlock free installation in Cairo & Giza';
    $('#offerBadge').textContent=totalWalls+' / 2';
  }

  var html='';
  var origSub=0,offerDiscTotal=0,sub=0,rawInst=0,totalArea=0,totalPanels=0;
  var waLines=[];

  items.forEach(function(it){
    var c=calcItem(it);
    origSub+=c.origPrintCost;
    offerDiscTotal+=c.offerDiscount;
    sub+=c.printCost;
    rawInst+=c.instCost;
    totalArea+=c.area*it.qty;
    totalPanels+=c.panels*it.qty;
    var name=ar?it.nameAr:it.nameEn;
    var tone=ar?it.toneAr:it.toneEn;

    if(it.type==='wall'){
      waLines.push('- '+name+' ('+it.qty+'x) | '+it.w+'x'+it.h+'cm ('+c.area.toFixed(2)+'m²) | '+(ar?c.mat.ar:c.mat.en)+(it.install?(ar?' + تركيب':' + Install'):''));
    }else{
      waLines.push('- '+name+' ('+it.qty+'x)');
    }

    var matChoices='';
    if(it.type==='wall'){
      materials.forEach(function(m){
        matChoices+='<button type="button" data-act="mat" data-id="'+it.id+'" data-mat="'+m.id+'" class="mat-chip'+(Number(it.matId)===Number(m.id)?' on':'')+'">'+(ar?m.ar:m.en)+'</button>';
      });
    }

    var escHtml=function(s){
      return String(s==null?'':s).replace(/[&<>"']/g,function(ch){
        if(ch==='&')return '&amp;';
        if(ch==='<')return '&lt;';
        if(ch==='>')return '&gt;';
        if(ch==='"')return '&quot;';
        return '&#39;';
      });
    };
    var customBadge='';
    if(it.isCustomDesign){
      customBadge='<div class="flex flex-wrap items-center gap-1.5 mb-1.5">'+
        '<span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-bronze/12 border border-bronze/30 text-[10px] uppercase tracking-[.12em] font-semibold text-bronze">'+(ar?'تصميم جدار مخصص':'Custom Wall Design')+'</span>'+
        (it.customDesignCode?'<span class="inline-flex items-center px-2 py-0.5 rounded-full bg-cream border border-linen text-[10px] font-mono text-charcoal" dir="ltr">'+escHtml(it.customDesignCode)+'</span>':'')+
        (it.isUploadedArtwork?'<span class="inline-flex items-center px-2 py-0.5 rounded-full bg-charcoal text-cream text-[10px] font-medium">'+(ar?'صورة مرفوعة':'Uploaded Artwork')+'</span>':'')+
      '</div>';
    }
    var customMetaHtml='';
    if(it.isCustomDesign){
      var metaPieces=[];
      if(it.zoomPct&&Number(it.zoomPct)!==100)metaPieces.push((ar?'تقريب: ':'Zoom: ')+Number(it.zoomPct)+'%');
      if(it.customNotes)metaPieces.push((ar?'ملاحظة: ':'Note: ')+escHtml(it.customNotes));
      if(it.fullImg&&it.isUploadedArtwork)metaPieces.push('<a href="'+escHtml(it.fullImg)+'" target="_blank" rel="noopener" class="text-bronze underline underline-offset-2">'+(ar?'معاينة الصورة المرفوعة':'View uploaded artwork')+'</a>');
      if(metaPieces.length){
        customMetaHtml='<p class="text-[11px] text-umber mt-1 flex flex-wrap items-center gap-x-2.5 gap-y-1">'+metaPieces.join(' <span class="text-linen">·</span> ')+'</p>';
      }
    }
    var marginTxt=it.margin?(ar?'هامش قص +١٠٪':'+10% safety margin'):(ar?'مقاس صافي بدون هامش':'Exact cut (no margin)');

    html+='<article class="cart-item" data-id="'+it.id+'">'+
      '<a href="'+(it.isCustomDesign&&it.isUploadedArtwork?escHtml(it.fullImg||it.img):escHtml(it.url))+'"'+(it.isCustomDesign&&it.isUploadedArtwork?' target="_blank" rel="noopener"':'')+' class="block aspect-[4/5] overflow-hidden rounded-xl bg-cream zoom relative">'+
        '<img class="ph" src="'+escHtml(it.img)+'" alt="'+escHtml(name)+'" onerror="this.onerror=null;this.src=\'../assets/wall-art-hires.jpg\'">'+
        (it.isCustomDesign?'<span class="absolute top-2 start-2 px-2 py-0.5 rounded-full bg-charcoal/85 text-cream text-[9px] uppercase tracking-[.12em]">'+(ar?'مخصص':'Custom')+'</span>':'')+
      '</a>'+
      '<div class="flex flex-col justify-between gap-4 min-w-0">'+
        '<div class="flex flex-wrap items-start justify-between gap-3">'+
          '<div class="min-w-0">'+
            customBadge+
            '<span class="text-[11px] uppercase tracking-[.16em] text-taupe block">'+escHtml(it.sku)+'</span>'+
            '<h3 class="font-serif text-2xl sm:text-[26px] font-medium leading-tight mt-0.5"><a href="'+escHtml(it.url)+'" class="hover:text-bronze transition-colors">'+escHtml(name)+'</a></h3>'+
            (it.type==='wall'?'<span class="inline-flex items-center gap-1.5 text-xs text-umber mt-1"><i class="w-2.5 h-2.5 rounded-full inline-block border border-black/15" style="background:'+escHtml(it.swatch)+'"></i>'+escHtml(tone)+'</span>':'<span class="text-xs text-umber block mt-1">'+(ar?'٤ عينات خامات أوروبية':'4 European material samples')+'</span>')+
            customMetaHtml+
          '</div>'+
          '<div class="text-end">'+
            (c.offerDiscount>0?'<s class="text-xs text-taupe block" dir="ltr">'+Math.round(c.origPrintCost).toLocaleString()+' '+cur+'</s>':'')+
            '<b class="font-serif text-2xl sm:text-[28px] font-medium block leading-none text-charcoal" dir="ltr">'+Math.round(c.printCost).toLocaleString()+' <span class="text-xs font-sans text-umber">'+cur+'</span></b>'+
            (c.offerDiscount>0&&it.appliedOffer?'<span class="inline-flex items-center px-2 py-0.5 mt-1.5 rounded-full bg-[#EEF7F1] border border-[#BFE2CC] text-[#1E6B43] text-[10px] font-semibold">'+escHtml(ar?(it.appliedOffer.badge.short_ar+' · '+it.appliedOffer.name):(it.appliedOffer.badge.short_en+' · '+it.appliedOffer.name))+' (−'+Math.round(c.offerDiscount).toLocaleString()+' '+cur+')</span>':'')+
            (it.type==='wall'?'<span class="text-[11px] text-taupe block mt-1.5" dir="ltr">'+c.area.toFixed(2)+' m² · '+c.panels+' '+(ar?'شرائح':'panels')+'</span>':'')+
          '</div>'+
        '</div>'+

        (it.type==='wall'
          ?'<div class="space-y-3">'+
            '<div class="flex flex-wrap items-center gap-3">'+
              '<div class="inline-flex items-center gap-2" dir="ltr">'+
                '<div class="dim-pill"><span>W</span><input type="number" min="50" max="1500" value="'+it.w+'" data-dim="w" data-id="'+it.id+'" aria-label="Width cm"><span>cm</span></div>'+
                '<span class="text-taupe text-xs">×</span>'+
                '<div class="dim-pill"><span>H</span><input type="number" min="50" max="800" value="'+it.h+'" data-dim="h" data-id="'+it.id+'" aria-label="Height cm"><span>cm</span></div>'+
              '</div>'+
              '<span class="text-xs text-taupe">'+(c.mat.rate||it.rate)+' '+cur+'/m² · '+marginTxt+'</span>'+
            '</div>'+
            '<div class="flex flex-wrap items-center gap-1.5">'+matChoices+'</div>'+
          '</div>'
          :'')+

        '<div class="flex flex-wrap items-center justify-between gap-4 pt-1">'+
          '<div class="flex flex-wrap items-center gap-5">'+
            '<div class="qty-box" dir="ltr">'+
              '<button type="button" class="qty-btn" data-act="dec" data-id="'+it.id+'" aria-label="Decrease">−</button>'+
              '<span class="qty-num">'+it.qty+'</span>'+
              '<button type="button" class="qty-btn" data-act="inc" data-id="'+it.id+'" aria-label="Increase">+</button>'+
            '</div>'+
            (it.type==='wall'
              ?'<label class="inline-flex items-center gap-2.5 cursor-pointer text-xs">'+
                '<span class="sw-toggle"><input type="checkbox" data-act="inst" data-id="'+it.id+'"'+(it.install?' checked':'')+'><span class="sw-slider"></span></span>'+
                '<span class="text-charcoal">'+(ar?'التركيب':'Install')+(freeInstall&&it.install?' <b class="text-bronze">('+(ar?'مجاني':'Free')+')</b>':'')+'</span>'+
              '</label>'
              :'')+
          '</div>'+
          '<button type="button" data-act="rem" data-id="'+it.id+'" class="text-xs text-taupe hover:text-[#B3261E] transition-colors inline-flex items-center gap-1.5">'+
            '<svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M3 6h18M8 6V4h8v2M6 6l1 14h10l1-14"/></svg>'+
            '<span>'+(ar?'حذف':'Remove')+'</span>'+
          '</button>'+
        '</div>'+
      '</div>'+
    '</article>';
  });

  list.innerHTML=html;

  var instFinal=freeInstall?0:Math.round(rawInst);
  var origSubRnd=Math.round(origSub);
  var offerDiscRnd=Math.round(offerDiscTotal);
  var subRnd=Math.max(0,Math.round(sub));
  var discount=promoCode?Math.min(subRnd,Math.max(0,Math.round(discountAmount))):0;
  var grand=Math.max(0,subRnd+instFinal-discount);
  var note=$('#orderNote')?$('#orderNote').value.trim():'';

  var appliedBar=$('#appliedCouponBar');
  if(appliedBar){
    if(promoCode&&discount>0){
      appliedBar.classList.remove('hidden');
      if($('#appliedCouponCode'))$('#appliedCouponCode').textContent=promoCode;
      if($('#appliedCouponLabel'))$('#appliedCouponLabel').textContent='('+(ar?promoLabelAr:promoLabelEn)+')';
    }else{
      appliedBar.classList.add('hidden');
    }
  }

  $('#topArea').textContent=totalArea.toFixed(1)+' m²';
  $('#topPanels').textContent=totalPanels;
  $('#sumSub').textContent=origSubRnd.toLocaleString()+' '+cur;
  if(offerDiscRnd>0){
    $('#offerDiscountRow').classList.remove('hidden');
    $('#sumOfferDiscount').textContent='-'+offerDiscRnd.toLocaleString()+' '+cur;
  }else{
    $('#offerDiscountRow').classList.add('hidden');
  }
  if(freeInstall&&rawInst>0){
    $('#sumInstallOld').textContent=rawInst.toLocaleString()+' '+cur;
    $('#sumInstallOld').classList.remove('hidden');
    $('#sumInstall').textContent=ar?'مجاني':'Free';
    $('#sumInstall').classList.add('text-bronze');
  }else{
    $('#sumInstallOld').classList.add('hidden');
    $('#sumInstall').textContent=instFinal.toLocaleString()+' '+cur;
    $('#sumInstall').classList.remove('text-bronze');
  }

  if(discount>0){
    $('#discountRow').classList.remove('hidden');
    $('#sumDiscount').textContent='-'+discount.toLocaleString()+' '+cur;
  }else{
    $('#discountRow').classList.add('hidden');
  }

  animateTotal(grand);
  $('#sumMeta').textContent=totalArea>0?(totalArea.toFixed(1)+' m²'):(totalCount+' '+(ar?'منتج':'item(s)'));

  var waMsg=(ar?'مرحباً Gray Walls، أريد تأكيد طلبي:\n':'Hello Gray Walls, I would like to confirm my cart:\n')+
    waLines.join('\n')+
    '\n'+(ar?'الإجمالي التقديري: ':'Estimated Total: ')+grand.toLocaleString()+' '+cur+
    (promoCode?' ('+promoCode+')':'')+
    (note?'\n'+(ar?'ملاحظة: ':'Note: ')+note:'');
  $('#waCartBtn').href='https://wa.me/'+waDigits+'?text='+encodeURIComponent(waMsg);
}

$('#cartList').addEventListener('click',function(e){
  var btn=e.target.closest('[data-act]');
  if(!btn)return;
  var act=btn.getAttribute('data-act'),id=Number(btn.getAttribute('data-id'));
  var idx=items.findIndex(function(x){return Number(x.id)===id});
  if(idx===-1)return;
  if(act==='inc'){
    postCart({action:'inc_qty',item_id:id},function(){render()});
  }else if(act==='dec'){
    if(items[idx].qty>1){
      postCart({action:'dec_qty',item_id:id},function(){render()});
    }
  }else if(act==='mat'){
    postCart({action:'set_material',item_id:id,material_id:Number(btn.getAttribute('data-mat'))},function(){render()});
  }else if(act==='rem'){
    var row=btn.closest('.cart-item');
    var removedObj={item:items[idx],index:idx};
    if(row)row.classList.add('removing');
    setTimeout(function(){
      postCart({action:'remove_item',item_id:id},function(){
        lastRemoved=removedObj;
        render();
        showToast(lang==='ar'?'تم حذف المنتج من السلة':'Item removed from cart',true);
      });
    },260);
  }
});

$('#cartList').addEventListener('change',function(e){
  var inst=e.target.closest('input[data-act="inst"]');
  if(inst){
    postCart({action:'set_install',item_id:Number(inst.getAttribute('data-id')),install:inst.checked?1:0},function(){render()});
    return;
  }
  var dim=e.target.closest('input[data-dim]');
  if(dim){
    var itemId=Number(dim.getAttribute('data-id'));
    var it=items.find(function(x){return Number(x.id)===itemId});
    if(!it)return;
    var val=Math.round(Number(dim.value)||260);
    var w=dim.getAttribute('data-dim')==='w'?Math.max(50,Math.min(1500,val)):it.w;
    var h=dim.getAttribute('data-dim')==='h'?Math.max(50,Math.min(800,val)):it.h;
    postCart({action:'set_dims',item_id:itemId,width_cm:w,height_cm:h},function(){render()});
  }
});

$('#orderNote').addEventListener('input',function(){
  render();
  clearTimeout(noteTimer);
  var val=$('#orderNote').value;
  noteTimer=setTimeout(function(){
    postCart({action:'save_note',note:val},function(){});
  },350);
});

$$('#upsellSec [data-add]').forEach(function(btn){
  btn.addEventListener('click',function(e){
    e.preventDefault();
    e.stopPropagation();
    var pid=Number(btn.getAttribute('data-add'))||0;
    if(!pid)return;
    postCart({action:'add_to_cart',product_id:pid},function(){
      render();
      showToast(lang==='ar'?'تمت الإضافة إلى السلة ✓':'Added to cart ✓',false);
      if(typeof window.gwTrack==='function'){window.gwTrack('add_to_cart',{item_id:pid});}
    });
  });
});

$$('[data-quick-add]').forEach(function(btn){
  btn.addEventListener('click',function(){
    var k=btn.getAttribute('data-quick-add');
    postCart({action:'quick_add',key:k},function(){
      render();
      showToast(lang==='ar'?'تمت الإضافة إلى السلة ✓':'Added to cart ✓',false);
    });
  });
});

$('#clearCartBtn').addEventListener('click',function(){
  postCart({action:'clear_cart'},function(){
    lastRemoved=null;
    $('#promoInput').value='';
    $('#orderNote').value='';
    $('#promoMsg').textContent='';
    render();
    showToast(lang==='ar'?'تم إفراغ السلة':'Cart cleared',false);
  });
});

$('#applyPromoBtn').addEventListener('click',function(){
  var v=$('#promoInput').value.trim().toUpperCase();
  var ar=lang==='ar',msg=$('#promoMsg');
  postCart({action:'apply_promo',code:v},function(d){
    if(d&&d.promoStatus==='valid'){
      msg.className='text-xs mt-1.5 min-h-[1rem] text-emerald-700';
      msg.textContent=ar?(d.promoMessageAr||'تم تطبيق الكود بنجاح'):(d.promoMessageEn||'Coupon applied');
      $('#promoInput').value='';
    }else if(d&&d.promoStatus==='empty'){
      msg.className='text-xs mt-1.5 min-h-[1rem] text-umber';
      msg.textContent=ar?(d.promoMessageAr||'يرجى إدخال كود الخصم.'):(d.promoMessageEn||'Please enter a coupon code.');
    }else{
      msg.className='text-xs mt-1.5 min-h-[1rem] text-[#B3261E]';
      msg.textContent=ar?(d&&d.promoMessageAr?d.promoMessageAr:'كود الخصم غير صالح.'):(d&&d.promoMessageEn?d.promoMessageEn:'Invalid coupon code.');
    }
    render();
  });
});

var remPromoBtn=$('#removePromoBtn');
if(remPromoBtn){
  remPromoBtn.addEventListener('click',function(){
    var ar=lang==='ar',msg=$('#promoMsg');
    postCart({action:'remove_promo'},function(d){
      $('#promoInput').value='';
      msg.className='text-xs mt-1.5 min-h-[1rem] text-umber';
      msg.textContent=ar?(d&&d.promoMessageAr?d.promoMessageAr:'تمت إزالة كود الخصم.'):(d&&d.promoMessageEn?d.promoMessageEn:'Coupon removed.');
      render();
    });
  });
}

$$('[data-ar]').forEach(function(el){el.setAttribute('data-en',el.innerHTML)});
$$('[data-ar-ph]').forEach(function(el){el.setAttribute('data-en-ph',el.getAttribute('placeholder'))});

function setLang(l){
  lang=l;var ar=l==='ar';
  document.documentElement.lang=l;document.documentElement.dir=ar?'rtl':'ltr';
  $$('[data-ar]').forEach(function(el){el.innerHTML=el.getAttribute(ar?'data-ar':'data-en')});
  $$('[data-ar-ph]').forEach(function(el){el.setAttribute('placeholder',el.getAttribute(ar?'data-ar-ph':'data-en-ph'))});
  render();
}

var saved=null;try{saved=localStorage.getItem('gw-lang')}catch(e){}
if(saved==='ar')setLang('ar');
else render();
})();
</script>
<?php require __DIR__ . "/../includes/footer.php"; ?>
<script>document.addEventListener("DOMContentLoaded",function(){if(typeof window.gwTrack==="function"){window.gwTrack('view_cart',{page_path:location.pathname});document.addEventListener("click",function(e){var b=e.target&&e.target.closest?e.target.closest("[data-remove],[data-del],.remove-item"):null;if(b)window.gwTrack('remove_from_cart',{item_id:b.getAttribute("data-id")||""});});}});</script>
</body>
</html>