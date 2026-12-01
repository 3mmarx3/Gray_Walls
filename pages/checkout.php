<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/offer_service.php';
require_once __DIR__ . '/../includes/custom_design_service.php';
require_once __DIR__ . '/../includes/coupon_service.php';
require_once __DIR__ . '/../includes/components/empty-state.php';

header('Cache-Control: no-store, no-cache, must-revalidate, private');
header('Pragma: no-cache');

if (!function_exists('imgUrl')) {
    function imgUrl(string $src, int $w = 600): string {
        return gwImgUrl($src, $w);
    }
}

$sessionId = session_id();

function getDepositConfig(PDO $pdo): array {
    $rows = $pdo->query('SELECT setting_key, setting_value FROM site_settings WHERE setting_key IN ("deposit_enabled","deposit_percent","deposit_min_egp")')->fetchAll();
    $map = [];
    foreach ($rows as $r) {
        $map[$r['setting_key']] = $r['setting_value'];
    }
    return [
        'enabled' => (($map['deposit_enabled'] ?? '1') === '1'),
        'percent' => max(5, min(95, (int)($map['deposit_percent'] ?? 30))),
        'minEgp'  => max(0, (int)($map['deposit_min_egp'] ?? 500)),
    ];
}

function getActivePaymentMethods(PDO $pdo): array {
    $stmt = $pdo->query('SELECT * FROM payment_methods WHERE is_active = 1 ORDER BY sort_order ASC, id ASC');
    $rows = $stmt->fetchAll();
    if ($rows) {
        return $rows;
    }
    return [[
        'id' => 1,
        'code' => 'instapay',
        'name_en' => 'InstaPay',
        'name_ar' => 'إنستاباي',
        'desc_en' => 'Instant transfer via InstaPay IPA or account.',
        'desc_ar' => 'تحويل فوري عبر إنستاباي برقم الحساب أو عنوان الدفع.',
        'account_label_en' => 'InstaPay IPA / Account',
        'account_label_ar' => 'حساب / عنوان إنستاباي',
        'account_value' => 'graywalls@instapay',
        'instructions_en' => 'Transfer the deposit amount via InstaPay and upload the transfer screenshot below.',
        'instructions_ar' => 'حوّل قيمة الديبوزيت عبر إنستاباي ثم ارفع صورة إيصال التحويل بالأسفل.',
        'requires_receipt' => 1,
    ]];
}

function loadCartItems(PDO $pdo, string $sessionId): array {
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
    foreach ($rows as $r) {
        $type = (($r['item_type'] ?? 'wall') === 'kit') ? 'kit' : 'wall';
        $qty = max(1, (int)$r['quantity']);
        $w = (int)$r['width_cm'];
        $h = (int)$r['height_cm'];
        $margin = !empty($r['safety_margin']);
        $install = !empty($r['include_install']);
        $isCustom = !empty($r['is_custom_design']);
        $matRate = $r['mat_rate'] !== null ? (float)$r['mat_rate'] : (float)$r['unit_price'];
        $rate = ($type === 'wall' && $isCustom)
            ? (float)gwResolveCustomDesignerRatePerM2($pdo, $matRate)['rate_per_m2']
            : $matRate;
        $basePrice = (float)$r['base_price'];

        $customCfg = gwParseCustomConfig($r['custom_config_json'] ?? null, $r['note'] ?? null);
        $isUploadedArtwork = !empty($r['custom_image_path']) || !empty($customCfg['is_uploaded_artwork']);
        $customCode = (string)($r['custom_design_code'] ?? ($customCfg['code'] ?? ''));
        $customNameEn = trim((string)($r['custom_design_name'] ?? ($customCfg['design_name_en'] ?? '')));
        $customNameAr = trim((string)($customCfg['design_name_ar'] ?? ''));

        $displayNameEn = ($isCustom && $isUploadedArtwork && $customNameEn !== '') ? $customNameEn : (string)$r['name_en'];
        $displayNameAr = ($isCustom && $isUploadedArtwork && $customNameAr !== '') ? $customNameAr : (string)$r['name_ar'];

        $appliedOffer = null;
        if ($type === 'kit') {
            $net = 0.0;
            $area = 0.0;
            $panels = 0;
            $origPrintCost = round($basePrice * $qty, 2);
            $offerDiscount = 0.0;
            $printCost = $origPrintCost;
            $rawInst = 0.0;
        } else {
            $w = max(50, min(1500, $w));
            $h = max(50, min(800, $h));
            $net = ($w * $h) / 10000.0;
            $area = $margin ? $net * 1.1 : $net;
            $panels = max(1, (int)ceil($w / 95));
            $eval = gwOfferEvaluateWallItem(
                $pdo,
                (int)$r['product_id'],
                (int)($r['category_id'] ?? 0),
                (string)($r['sku'] ?? ''),
                $rate,
                $area,
                $qty
            );
            $origPrintCost = $eval['original_subtotal'];
            $offerDiscount = $eval['discount_amount'];
            $printCost = $eval['final_subtotal'];
            $appliedOffer = $eval['applied_offer'];
            $rawInst = $install ? round($area * 120.0 * $qty, 2) : 0.0;
        }

        if ($isCustom) {
            $customCfg['code'] = $customCode;
            $customCfg['is_uploaded_artwork'] = $isUploadedArtwork;
            $customCfg['design_name_en'] = $customNameEn !== '' ? $customNameEn : (string)$r['name_en'];
            $customCfg['design_name_ar'] = $customNameAr !== '' ? $customNameAr : (string)$r['name_ar'];
            $customCfg['product_name_en'] = (string)$r['name_en'];
            $customCfg['product_name_ar'] = (string)$r['name_ar'];
            $customCfg['material_en'] = (string)($r['mat_en'] ?: ($customCfg['material_en'] ?? 'Non-woven'));
            $customCfg['material_ar'] = (string)($r['mat_ar'] ?: ($customCfg['material_ar'] ?? 'نان وفن'));
            $customCfg['rate_per_m2'] = round($rate, 2);
            $customCfg['width_cm'] = $w;
            $customCfg['height_cm'] = $h;
            $customCfg['display_unit'] = (string)($customCfg['display_unit'] ?? 'cm');
            $customCfg['net_area_m2'] = round($net, 2);
            $customCfg['bill_area_m2'] = round($area, 2);
            $customCfg['panels'] = $panels;
            $customCfg['safety_margin'] = $margin;
            $customCfg['include_install'] = $install;
            $customCfg['offer_discount'] = $offerDiscount;
            $customCfg['applied_offer'] = $appliedOffer;
            if (!empty($r['custom_image_path'])) {
                $customCfg['custom_image_path'] = (string)$r['custom_image_path'];
                $customCfg['preview_image'] = (string)$r['custom_image_path'];
            }
        }

        $imgResolved = $isCustom
            ? gwResolveCustomPreviewImg($r, 500)
            : imgUrl((string)($r['cw_img'] ?: ($r['media_img'] ?: $r['detail_img'])), 400);

        $items[] = [
            'id' => (int)$r['id'],
            'productId' => (int)$r['product_id'],
            'sku' => (string)$r['sku'],
            'type' => $type,
            'isCustomDesign' => $isCustom,
            'isUploadedArtwork' => $isUploadedArtwork,
            'customDesignCode' => $customCode,
            'customDesignName' => $customNameEn !== '' ? $customNameEn : $displayNameEn,
            'customImagePath' => (string)($r['custom_image_path'] ?? ''),
            'customConfig' => $customCfg,
            'customConfigJson' => $isCustom ? json_encode($customCfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            'nameEn' => $displayNameEn,
            'nameAr' => $displayNameAr,
            'baseProductEn' => (string)$r['name_en'],
            'baseProductAr' => (string)$r['name_ar'],
            'toneEn' => $isCustom ? ($isUploadedArtwork ? 'Custom Uploaded Artwork' : ($r['tone_en'] ?: 'Custom Studio Crop')) : (string)($r['tone_en'] ?: 'Default'),
            'toneAr' => $isCustom ? ($isUploadedArtwork ? 'صورة مرفوعة مخصصة' : ($r['tone_ar'] ?: 'تخصيص الاستوديو')) : (string)($r['tone_ar'] ?: 'افتراضي'),
            'swatch' => (string)($r['swatch_hex'] ?: '#6A5F4E'),
            'matEn' => (string)($r['mat_en'] ?: 'Non-woven'),
            'matAr' => (string)($r['mat_ar'] ?: 'نان وفن'),
            'w' => $w,
            'h' => $h,
            'netArea' => round($net, 2),
            'area' => round($area, 2),
            'panels' => $panels,
            'margin' => $margin,
            'install' => $install,
            'qty' => $qty,
            'unitPrice' => $type === 'kit' ? $basePrice : $rate,
            'originalPrintCost' => $origPrintCost,
            'offerDiscount' => $offerDiscount,
            'printCost' => $printCost,
            'appliedOffer' => $appliedOffer,
            'offerId' => $appliedOffer ? (int)$appliedOffer['id'] : null,
            'offerName' => $appliedOffer ? (string)$appliedOffer['name'] : null,
            'offerDiscountType' => $appliedOffer ? (string)$appliedOffer['discount_type'] : null,
            'offerDiscountValue' => $appliedOffer ? (float)$appliedOffer['discount_value'] : null,
            'rawInst' => $rawInst,
            'img' => $imgResolved,
            'note' => (string)($r['note'] ?? ''),
        ];
    }

    return $items;
}

function computeTotals(PDO $pdo, array $items, array $depCfg, string $payOption = 'deposit'): array {
    $origSub = 0.0;
    $offerDiscountTotal = 0.0;
    $discountedSub = 0.0;
    $rawInst = 0.0;
    $totalArea = 0.0;
    $totalPanels = 0;
    $totalWalls = 0;
    $appliedOfferIds = [];

    foreach ($items as $it) {
        $origSub += (float)$it['originalPrintCost'];
        $offerDiscountTotal += (float)$it['offerDiscount'];
        $discountedSub += (float)$it['printCost'];
        $rawInst += (float)$it['rawInst'];
        $totalArea += (float)$it['area'] * (int)$it['qty'];
        $totalPanels += (int)$it['panels'] * (int)$it['qty'];
        if ($it['type'] === 'wall') {
            $totalWalls += (int)$it['qty'];
        }
        if (!empty($it['offerId']) && (float)$it['offerDiscount'] > 0.0) {
            $appliedOfferIds[(int)$it['offerId']] = (int)$it['offerId'];
        }
    }

    $origSub = round($origSub, 2);
    $offerDiscountTotal = round($offerDiscountTotal, 2);
    $discountedSub = round(max(0.0, $discountedSub), 2);
    $rawInst = round($rawInst, 2);

    $freeInstall = $totalWalls >= 2;
    $instFinal = $freeInstall ? 0.0 : $rawInst;
    $couponInfo = gwGetAppliedCouponFromSession($pdo, $discountedSub, $items);
    $discount = $couponInfo['applied'] ? round((float)$couponInfo['discount'], 2) : 0.0;
    $discount = min($discountedSub, max(0.0, $discount));
    $grand = round(max(0.0, $discountedSub + $instFinal - $discount), 2);

    $depositAllowed = !empty($depCfg['enabled']) && $grand > 0.0;
    $pct = (int)($depCfg['percent'] ?? 30);
    $minEgp = (int)($depCfg['minEgp'] ?? 500);

    $calculatedDeposit = round($grand * ($pct / 100.0), 2);
    if ($grand > 0.0 && $minEgp > 0 && $calculatedDeposit < $minEgp) {
        $calculatedDeposit = min($grand, (float)$minEgp);
    }

    $useDeposit = $depositAllowed && ($payOption !== 'full');
    $payNow = $useDeposit ? $calculatedDeposit : $grand;
    $remaining = round(max(0.0, $grand - $payNow), 2);

    return [
        'sub' => $origSub,
        'discountedSub' => $discountedSub,
        'offerDiscountTotal' => $offerDiscountTotal,
        'appliedOfferIds' => array_values($appliedOfferIds),
        'rawInst' => $rawInst,
        'instFinal' => $instFinal,
        'freeInstall' => $freeInstall,
        'discount' => $discount,
        'promoCode' => $couponInfo['applied'] ? (string)$couponInfo['code'] : '',
        'couponId' => ($couponInfo['applied'] && !empty($couponInfo['coupon']['id'])) ? (int)$couponInfo['coupon']['id'] : 0,
        'grand' => $grand,
        'totalArea' => round($totalArea, 1),
        'totalPanels' => $totalPanels,
        'totalWalls' => $totalWalls,
        'depositAllowed' => $depositAllowed,
        'depositPercent' => $pct,
        'depositAmount' => $calculatedDeposit,
        'payOption' => $useDeposit ? 'deposit' : 'full',
        'payNow' => $payNow,
        'remaining' => $remaining,
    ];
}

$depCfg = getDepositConfig($pdo);
$paymentMethods = getActivePaymentMethods($pdo);
$savedNote = (string)($_SESSION['gw_cart_note'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'place_order') {
    header('Content-Type: application/json; charset=utf-8');

    $fullName = trim((string)($_POST['full_name'] ?? ''));
    $phone = trim((string)($_POST['phone'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $governorate = trim((string)($_POST['governorate'] ?? 'Cairo'));
    $city = trim((string)($_POST['city'] ?? ''));
    $streetAddress = trim((string)($_POST['street_address'] ?? ''));
    $preferredTime = trim((string)($_POST['preferred_time'] ?? '12pm - 4pm'));
    $paymentMethod = trim((string)($_POST['payment_method'] ?? ''));
    $payOption = (string)($_POST['payment_option'] ?? ($depCfg['enabled'] ? 'deposit' : 'full'));
    $wallNotes = trim((string)($_POST['wall_notes'] ?? ''));

    $validCodes = array_map(static fn($pm) => (string)$pm['code'], $paymentMethods);
    if (!in_array($paymentMethod, $validCodes, true)) {
        $paymentMethod = (string)$paymentMethods[0]['code'];
    }

    $selectedMethodRow = null;
    foreach ($paymentMethods as $pm) {
        if ((string)$pm['code'] === $paymentMethod) {
            $selectedMethodRow = $pm;
            break;
        }
    }
    $requiresReceipt = !empty($selectedMethodRow['requires_receipt']);

    if ($fullName === '' || $phone === '' || $city === '' || $streetAddress === '') {
        echo json_encode(['ok' => false, 'error' => 'missing_fields'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $items = loadCartItems($pdo, $sessionId);
    if (!$items) {
        echo json_encode(['ok' => false, 'error' => 'empty_cart'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $receiptPath = null;
    if ($requiresReceipt) {
        if (empty($_FILES['receipt']) || (int)($_FILES['receipt']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            echo json_encode(['ok' => false, 'error' => 'receipt_required'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $tmpName = (string)$_FILES['receipt']['tmp_name'];
        $fileSize = (int)($_FILES['receipt']['size'] ?? 0);
        if ($fileSize <= 0 || $fileSize > 6 * 1024 * 1024) {
            echo json_encode(['ok' => false, 'error' => 'receipt_size'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string)$finfo->file($tmpName);
        $allowedMimes = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
            'application/pdf' => 'pdf',
        ];
        if (!isset($allowedMimes[$mime])) {
            echo json_encode(['ok' => false, 'error' => 'receipt_type'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $uploadDir = gwProjectRoot() . '/uploads/receipts';
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
            echo json_encode(['ok' => false, 'error' => 'upload_dir'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $ext = $allowedMimes[$mime];
        $fileName = 'rcpt_' . date('Ymd_His') . '_' . bin2hex(random_bytes(5)) . '.' . $ext;
        $destFull = $uploadDir . '/' . $fileName;
        if (!move_uploaded_file($tmpName, $destFull)) {
            echo json_encode(['ok' => false, 'error' => 'upload_move'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $receiptPath = 'uploads/receipts/' . $fileName;
    }

    $totals = computeTotals($pdo, $items, $depCfg, $payOption);
    $promoCode = (string)($totals['promoCode'] ?? '');
    $couponId = (int)($totals['couponId'] ?? 0);
    $orderNumber = 'GW-' . date('ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
    $orderStatus = $requiresReceipt ? 'pending_receipt_review' : 'pending_proof';

    try {
        $pdo->beginTransaction();

        if ($couponId > 0 && $totals['discount'] > 0) {
            if (!gwConsumeCouponUsage($pdo, $couponId)) {
                $pdo->rollBack();
                gwClearAppliedCoupon();
                echo json_encode(['ok' => false, 'error' => 'coupon_unavailable'], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }

        $insOrder = $pdo->prepare('
            INSERT INTO orders (
                order_number, session_id, full_name, phone, email, governorate, city, street_address,
                preferred_time, payment_method, payment_option, deposit_percent, pay_now_amount,
                remaining_amount, receipt_path, promo_code, subtotal, install_total, offer_discount_total,
                discount_total, grand_total, wall_notes, status
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ');
        $insOrder->execute([
            $orderNumber,
            $sessionId,
            $fullName,
            $phone,
            $email !== '' ? $email : null,
            $governorate,
            $city,
            $streetAddress,
            $preferredTime,
            $paymentMethod,
            $totals['payOption'],
            $totals['depositPercent'],
            $totals['payNow'],
            $totals['remaining'],
            $receiptPath,
            $promoCode !== '' ? $promoCode : null,
            $totals['sub'],
            $totals['instFinal'],
            $totals['offerDiscountTotal'],
            $totals['discount'],
            $totals['grand'],
            $wallNotes !== '' ? $wallNotes : null,
            $orderStatus,
        ]);

        $orderId = (int)$pdo->lastInsertId();

        $insItem = $pdo->prepare('
            INSERT INTO order_items (
                order_id, product_id, sku, product_name_en, product_name_ar,
                tone_en, tone_ar, material_en, material_ar, item_type,
                is_custom_design, custom_design_code, custom_design_name, custom_image_path,
                width_cm, height_cm, bill_area, panels, safety_margin, include_install,
                quantity, unit_price, original_subtotal, offer_id, offer_name,
                offer_discount_type, offer_discount_value, offer_discount_amount,
                line_total, custom_config_json, item_note
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ');

        foreach ($items as $it) {
            $lineTotal = round((float)$it['printCost'] + ($totals['freeInstall'] ? 0.0 : (float)$it['rawInst']), 2);
            $insItem->execute([
                $orderId,
                $it['productId'],
                $it['sku'],
                $it['nameEn'],
                $it['nameAr'],
                $it['toneEn'],
                $it['toneAr'],
                $it['matEn'],
                $it['matAr'],
                $it['type'],
                !empty($it['isCustomDesign']) ? 1 : 0,
                !empty($it['customDesignCode']) ? $it['customDesignCode'] : null,
                !empty($it['isCustomDesign']) ? $it['customDesignName'] : null,
                !empty($it['customImagePath']) ? $it['customImagePath'] : null,
                $it['w'],
                $it['h'],
                $it['area'],
                $it['panels'],
                !empty($it['margin']) ? 1 : 0,
                $it['install'] ? 1 : 0,
                $it['qty'],
                $it['unitPrice'],
                $it['originalPrintCost'],
                $it['offerId'],
                $it['offerName'],
                $it['offerDiscountType'],
                $it['offerDiscountValue'],
                $it['offerDiscount'],
                $lineTotal,
                $it['customConfigJson'] ?? null,
                $it['note'] !== '' ? substr((string)$it['note'], 0, 250) : null,
            ]);
        }

        if (!empty($totals['appliedOfferIds'])) {
            gwOfferIncrementAppliedCounts($pdo, $totals['appliedOfferIds']);
        }

        $pdo->prepare('DELETE FROM cart_items WHERE session_id = ?')->execute([$sessionId]);
        $pdo->commit();

        if (!isset($_SESSION['gw_owned_orders']) || !is_array($_SESSION['gw_owned_orders'])) {
            $_SESSION['gw_owned_orders'] = [];
        }
        $_SESSION['gw_owned_orders'][] = $orderNumber;

        gwClearAppliedCoupon();
        $_SESSION['gw_cart_note'] = '';

        echo json_encode([
            'ok' => true,
            'order_number' => $orderNumber,
            'redirect' => 'order_receipt.php?order=' . rawurlencode($orderNumber),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'db_error'], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

$items = loadCartItems($pdo, $sessionId);
if ($savedNote === '' && $items) {
    foreach ($items as $it) {
        if (empty($it['isCustomDesign']) && $it['note'] !== '') {
            $savedNote = $it['note'];
            break;
        }
    }
}
$initialPayOption = $depCfg['enabled'] ? 'deposit' : 'full';
$totals = computeTotals($pdo, $items, $depCfg, $initialPayOption);
$promoCode = (string)($totals['promoCode'] ?? '');
$defaultMethod = $paymentMethods[0];
?>
<!doctype html>
<html lang="en" dir="ltr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Checkout — Gray Walls Custom 3D Wallpaper</title>
<meta name="description" content="Complete your custom-sized 3D wallpaper order, pay deposit, and upload payment receipt.">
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
.eyebrow{font-size:11px;letter-spacing:.24em;text-transform:uppercase;color:#765338;margin-bottom:8px;font-weight:500}

.co-field{width:100%;height:48px;border:1px solid #E2DFD9;border-radius:10px;padding:0 15px;font-size:14px;color:#1E1E1C;background:#FFFFFF;outline:none;transition:border-color .2s}
.co-field:focus{border-color:#1E1E1C}
.co-field::placeholder{color:#8A8479}

.co-label{display:block;font-size:11px;text-transform:uppercase;letter-spacing:.14em;color:#6A5F4E;font-weight:500;margin-bottom:7px}

.dep-choice{padding:16px 18px;border:1px solid #E8E5DF;border-radius:12px;background:#FFFFFF;text-align:start;cursor:pointer;transition:all .2s}
.dep-choice:hover{border-color:#B7B2A6}
.dep-choice.on{border-color:#1E1E1C;background:#F7F5F0}

.pay-card{display:flex;align-items:flex-start;gap:14px;padding:16px 18px;border:1px solid #E8E5DF;border-radius:12px;background:#FFFFFF;cursor:pointer;transition:border-color .2s,background .2s}
.pay-card:hover{border-color:#B7B2A6}
.pay-card.on{border-color:#1E1E1C;background:#F7F5F0}
.pay-radio{width:18px;height:18px;border-radius:50%;border:1.5px solid #B7B2A6;margin-top:2px;display:inline-flex;align-items:center;justify-content:center;flex:none;transition:border-color .2s}
.pay-card.on .pay-radio{border-color:#1E1E1C}
.pay-card.on .pay-radio:after{content:"";width:8px;height:8px;border-radius:50%;background:#1E1E1C}

.slot-pill{padding:9px 14px;border-radius:99px;border:1px solid #E8E5DF;background:#FFFFFF;font-size:12px;color:#6A5F4E;cursor:pointer;transition:all .2s}
.slot-pill:hover{border-color:#1E1E1C;color:#1E1E1C}
.slot-pill.on{background:#1E1E1C;border-color:#1E1E1C;color:#FFFFFF;font-weight:500}

.upload-zone{border:1px dashed #B7B2A6;border-radius:12px;padding:18px;background:#FFFFFF;transition:border-color .2s,background .2s;cursor:pointer}
.upload-zone:hover,.upload-zone.drag{border-color:#1E1E1C;background:#F7F5F0}

.cta-dark{display:inline-flex;align-items:center;justify-content:center;gap:10px;width:100%;height:54px;background:#1E1E1C;color:#FFFFFF;font-size:12px;letter-spacing:.16em;text-transform:uppercase;font-weight:500;border-radius:10px;transition:background .22s;cursor:pointer}
.cta-dark:hover{background:#765338}
.cta-dark:disabled{opacity:.55;cursor:not-allowed}
[dir="rtl"] .cta-dark{letter-spacing:0;text-transform:none}

.toast{position:fixed;bottom:24px;left:50%;transform:translateX(-50%) translateY(20px);background:#1E1E1C;color:#FFFFFF;padding:12px 22px;border-radius:99px;font-size:13px;z-index:90;opacity:0;pointer-events:none;transition:all .3s}
.toast.show{opacity:1;transform:translateX(-50%) translateY(0)}
</style>
<?php require_once __DIR__ . "/../includes/tracking/Tracking.php"; GrayWallsTracking::init($pdo); echo GrayWallsTracking::renderHeadScripts("../"); ?>
</head>
<body class="bg-white text-charcoal font-sans antialiased">
<?php echo GrayWallsTracking::renderBodyNoScript(); require __DIR__ . "/../includes/navbar.php"; ?>

<main class="max-w-[1400px] mx-auto px-5 py-10 sm:py-14">

  <div class="flex flex-wrap items-center justify-between gap-4 pb-8 border-b border-linen">
    <div class="flex items-center gap-3 text-xs">
      <a href="cart.php" class="inline-flex items-center gap-2 text-taupe hover:text-charcoal transition-colors">
        <span class="w-5 h-5 rounded-full bg-bronze text-white inline-flex items-center justify-center text-[10px]">✓</span>
        <span data-ar="السلة">Cart</span>
      </a>
      <span class="w-8 h-px bg-charcoal"></span>
      <span class="inline-flex items-center gap-2 font-medium text-charcoal">
        <span class="w-5 h-5 rounded-full bg-charcoal text-white inline-flex items-center justify-center text-[10px]">2</span>
        <span data-ar="الدفع والديبوزيت">Checkout & Deposit</span>
      </span>
      <span class="w-8 h-px bg-linen"></span>
      <span class="inline-flex items-center gap-2 text-taupe">
        <span class="w-5 h-5 rounded-full border border-linen inline-flex items-center justify-center text-[10px]">3</span>
        <span data-ar="الإيصال">Receipt</span>
      </span>
    </div>

    <a href="cart.php" class="text-xs font-medium text-umber hover:text-charcoal transition-colors inline-flex items-center gap-2">
      <span class="arrow">←</span>
      <span data-ar="العودة للسلة">Back to Cart</span>
    </a>
  </div>

  <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-6 pt-10 pb-8">
    <div>
      <p class="eyebrow" data-ar="الطباعة المخصصة بالطلب">Custom Made-to-Order Production</p>
      <h1 class="font-serif font-medium text-[clamp(36px,4.8vw,56px)] leading-[1.05] text-charcoal" data-ar="إتمام الطلب ودفع الديبوزيت">Checkout & Deposit</h1>
    </div>
    <div class="flex items-center gap-7 text-xs">
      <div>
        <span class="block text-[10px] uppercase tracking-[.18em] text-taupe" data-ar="إجمالي المساحة">Total Area</span>
        <b class="font-serif text-2xl font-normal text-charcoal" dir="ltr"><?= number_format($totals['totalArea'], 1) ?> m²</b>
      </div>
      <span class="w-px h-8 bg-linen"></span>
      <div>
        <span class="block text-[10px] uppercase tracking-[.18em] text-taupe" data-ar="نسبة الديبوزيت">Deposit Rate</span>
        <b class="font-serif text-2xl font-normal text-bronze" dir="ltr"><?= (int)$totals['depositPercent'] ?>%</b>
      </div>
    </div>
  </div>

  <?php if (!$items): ?>
    <?php
    gwRenderEmptyState([
        'class'      => 'my-10 max-w-2xl mx-auto',
        'icon'       => 'cart',
        'eyebrow_en' => 'Checkout',
        'eyebrow_ar' => 'إتمام الطلب',
        'title_en'   => 'Your cart is waiting for something beautiful.',
        'title_ar'   => 'سلتك بانتظار تصميم استثنائي.',
        'desc_en'    => 'Explore our collection and add a wall mural before proceeding to checkout.',
        'desc_ar'    => 'استكشف مجموعتنا وأضف تصميماً بمقاس جدارك قبل إتمام الطلب.',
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
  <?php else: ?>

  <div class="grid lg:grid-cols-12 gap-10 xl:gap-14 items-start">

    <form id="checkoutForm" class="lg:col-span-7 xl:col-span-8 space-y-10" enctype="multipart/form-data" novalidate>

      <div class="border-t border-linen pt-8">
        <div class="flex items-baseline justify-between mb-6">
          <div>
            <span class="text-[11px] uppercase tracking-[.18em] text-bronze block" data-ar="٠١ · بيانات العميل">01 · Contact Details</span>
            <h2 class="font-serif text-2xl sm:text-3xl font-medium text-charcoal mt-0.5" data-ar="معلومات التواصل ومعاينة واتساب">Customer & WhatsApp Proof</h2>
          </div>
          <span class="text-xs text-taupe" data-ar="لتأكيد بروفة التصميم">For layout approval</span>
        </div>

        <div class="grid sm:grid-cols-2 gap-5">
          <div>
            <label for="coName" class="co-label" data-ar="الاسم الكامل *">Full Name *</label>
            <input id="coName" name="full_name" type="text" required placeholder="Amr Khaled" data-ar-ph="عمرو خالد" class="co-field">
          </div>
          <div>
            <label for="coPhone" class="co-label" data-ar="رقم الموبايل / واتساب *">Phone / WhatsApp *</label>
            <input id="coPhone" name="phone" type="tel" required placeholder="+20 10 0000 0000" data-ar-ph="٠١٠ ٠٠٠٠ ٠٠٠٠" class="co-field" dir="ltr">
          </div>
          <div class="sm:col-span-2">
            <label for="coEmail" class="co-label" data-ar="البريد الإلكتروني (اختياري)">Email (Optional)</label>
            <input id="coEmail" name="email" type="email" placeholder="name@example.com" class="co-field" dir="ltr">
          </div>
        </div>
      </div>

      <div class="border-t border-linen pt-8">
        <div class="flex items-baseline justify-between mb-6">
          <div>
            <span class="text-[11px] uppercase tracking-[.18em] text-bronze block" data-ar="٠٢ · عنوان التوصيل والتركيب">02 · Delivery & Installation</span>
            <h2 class="font-serif text-2xl sm:text-3xl font-medium text-charcoal mt-0.5" data-ar="عنوان الجدار وموعد التواصل">Shipping Address</h2>
          </div>
          <span class="text-xs text-bronze font-medium" data-ar="شحن مجاني لكل المحافظات">Free delivery across Egypt</span>
        </div>

        <div class="grid sm:grid-cols-2 gap-5">
          <div>
            <label for="coGov" class="co-label" data-ar="المحافظة">Governorate</label>
            <select id="coGov" name="governorate" class="co-field">
              <option value="Cairo" data-ar="القاهرة">Cairo</option>
              <option value="Giza" data-ar="الجيزة">Giza</option>
              <option value="Alexandria" data-ar="الإسكندرية">Alexandria</option>
              <option value="Luxor" data-ar="الأقصر">Luxor</option>
              <option value="Aswan" data-ar="أسوان">Aswan</option>
              <option value="Dakahlia" data-ar="الدقهلية">Dakahlia</option>
              <option value="Sharqia" data-ar="الشرقية">Sharqia</option>
              <option value="Gharbia" data-ar="الغربية">Gharbia</option>
              <option value="Red Sea" data-ar="البحر الأحمر">Red Sea</option>
            </select>
          </div>
          <div>
            <label for="coCity" class="co-label" data-ar="المدينة / المنطقة *">City / District *</label>
            <input id="coCity" name="city" type="text" required placeholder="New Cairo / Sheikh Zayed" data-ar-ph="التجمع الخامس / الشيخ زايد" class="co-field">
          </div>
          <div class="sm:col-span-2">
            <label for="coAddress" class="co-label" data-ar="العنوان بالتفصيل (الشارع، العقار، الدور) *">Street Address, Building & Floor *</label>
            <input id="coAddress" name="street_address" type="text" required placeholder="Street name, villa/building no., apartment/floor" data-ar-ph="اسم الشارع، رقم الفيلا أو العقار، الدور" class="co-field">
          </div>
        </div>

        <div class="mt-6">
          <span class="co-label" data-ar="الوقت المفضل لتأكيد بروفة واتساب">Preferred Proof & Call Window</span>
          <div class="flex flex-wrap gap-2" id="timeSlots">
            <button type="button" class="slot-pill" data-slot="10am - 12pm" data-ar="١٠ ص – ١٢ م">10am - 12pm</button>
            <button type="button" class="slot-pill on" data-slot="12pm - 4pm" data-ar="١٢ م – ٤ م">12pm - 4pm</button>
            <button type="button" class="slot-pill" data-slot="4pm - 8pm" data-ar="٤ م – ٨ م">4pm - 8pm</button>
            <button type="button" class="slot-pill" data-slot="8pm - 11pm" data-ar="٨ م – ١١ م">8pm - 11pm</button>
          </div>
          <input type="hidden" id="coTime" name="preferred_time" value="12pm - 4pm">
        </div>

        <div class="mt-6">
          <label for="coNotes" class="co-label" data-ar="ملاحظات إضافية على الجدار أو القص">Wall & Crop Notes</label>
          <input id="coNotes" name="wall_notes" type="text" value="<?= e($savedNote) ?>" placeholder="e.g. TV niche, split AC, or custom tone adjustment" data-ar-ph="مثال: يوجد مكان لشاشة أو تكييف أو تعديل إضاءة" class="co-field">
        </div>
      </div>

      <div class="border-t border-linen pt-8">
        <div class="mb-6">
          <span class="text-[11px] uppercase tracking-[.18em] text-bronze block" data-ar="٠٣ · نظام الديبوزيت">03 · Deposit & Settlement</span>
          <h2 class="font-serif text-2xl sm:text-3xl font-medium text-charcoal mt-0.5" data-ar="اختر طريقة السداد للطباعة المخصصة">Payment Plan</h2>
          <p class="text-xs text-umber mt-1" data-ar="نظراً لأن كل تصميم يُطبع حسب مقاس جدارك، يتم تأكيد الطلب بدفع الديبوزيت المحدد من الإدارة وسداد الباقي لاحقاً.">Because each mural is printed custom to your wall dimensions, production starts upon deposit confirmation.</p>
        </div>

        <?php if ($totals['depositAllowed']): ?>
          <div class="grid sm:grid-cols-2 gap-3 mb-7" id="depositPlanOpts">
            <button type="button" class="dep-choice on" data-plan="deposit">
              <div class="flex items-center justify-between gap-2">
                <span class="text-xs uppercase tracking-[.14em] text-bronze font-semibold" data-ar="ديبوزيت <?= (int)$totals['depositPercent'] ?>٪">Deposit (<?= (int)$totals['depositPercent'] ?>%)</span>
                <span class="text-[11px] text-taupe" data-ar="بدء الطباعة">Start Print</span>
              </div>
              <b class="font-serif text-2xl text-charcoal block mt-1.5" dir="ltr"><?= number_format($totals['depositAmount']) ?> <span class="text-xs font-sans text-umber" data-ar="جنيه">EGP</span></b>
              <span class="text-[11px] text-umber block mt-1" data-ar="المتبقي: <?= number_format(max(0, $totals['grand'] - $totals['depositAmount'])) ?> جنيه">Remaining: <?= number_format(max(0, $totals['grand'] - $totals['depositAmount'])) ?> EGP</span>
            </button>

            <button type="button" class="dep-choice" data-plan="full">
              <div class="flex items-center justify-between gap-2">
                <span class="text-xs uppercase tracking-[.14em] text-charcoal font-semibold" data-ar="سداد كامل ١٠٠٪">Full Payment (100%)</span>
                <span class="text-[11px] text-taupe" data-ar="خالص">Settled</span>
              </div>
              <b class="font-serif text-2xl text-charcoal block mt-1.5" dir="ltr"><?= number_format($totals['grand']) ?> <span class="text-xs font-sans text-umber" data-ar="جنيه">EGP</span></b>
              <span class="text-[11px] text-umber block mt-1" data-ar="المتبقي: ٠ جنيه">Remaining: 0 EGP</span>
            </button>
          </div>
          <input type="hidden" id="coPayOption" name="payment_option" value="deposit">
        <?php else: ?>
          <input type="hidden" id="coPayOption" name="payment_option" value="full">
        <?php endif; ?>

        <span class="co-label" data-ar="وسيلة الدفع">Payment Method</span>
        <div class="space-y-3" id="payMethods">
          <?php foreach ($paymentMethods as $idx => $pm): ?>
            <label class="pay-card<?= $idx === 0 ? ' on' : '' ?>"
                   data-code="<?= e((string)$pm['code']) ?>"
                   data-acc-label-en="<?= e((string)$pm['account_label_en']) ?>"
                   data-acc-label-ar="<?= e((string)$pm['account_label_ar']) ?>"
                   data-acc-val="<?= e((string)$pm['account_value']) ?>"
                   data-inst-en="<?= e((string)$pm['instructions_en']) ?>"
                   data-inst-ar="<?= e((string)$pm['instructions_ar']) ?>"
                   data-req-receipt="<?= !empty($pm['requires_receipt']) ? '1' : '0' ?>">
              <span class="pay-radio"></span>
              <input type="radio" name="payment_method" value="<?= e((string)$pm['code']) ?>"<?= $idx === 0 ? ' checked' : '' ?> class="sr-only">
              <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center justify-between gap-2">
                  <b class="text-sm font-medium text-charcoal" data-ar="<?= e((string)$pm['name_ar']) ?>"><?= e((string)$pm['name_en']) ?></b>
                  <?php if (!empty($pm['requires_receipt'])): ?>
                    <span class="text-[10px] uppercase tracking-[.14em] text-bronze bg-cream px-2.5 py-0.5 rounded-full" data-ar="يتطلب رفع إيصال">Receipt Required</span>
                  <?php endif; ?>
                </div>
                <span class="text-xs text-umber mt-0.5 block" data-ar="<?= e((string)$pm['desc_ar']) ?>"><?= e((string)$pm['desc_en']) ?></span>
              </div>
            </label>
          <?php endforeach; ?>
        </div>

        <div id="paymentDetailsBox" class="mt-6 rounded-2xl border border-linen bg-cream/60 p-5 sm:p-6 space-y-4">
          <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-linen">
            <div>
              <span class="text-[11px] uppercase tracking-[.14em] text-taupe block" id="pmAccLabel" data-ar="<?= e((string)$defaultMethod['account_label_ar']) ?>"><?= e((string)$defaultMethod['account_label_en']) ?></span>
              <b class="font-serif text-xl text-charcoal mt-0.5 block" id="pmAccValue" dir="ltr"><?= e((string)$defaultMethod['account_value']) ?></b>
            </div>
            <button type="button" id="copyAccBtn" class="px-3.5 py-2 rounded-lg border border-charcoal bg-white text-xs font-medium text-charcoal hover:bg-charcoal hover:text-white transition-colors" data-ar="نسخ الرقم / الحساب">Copy</button>
          </div>

          <p class="text-xs text-umber leading-relaxed" id="pmInstructions" data-ar="<?= e((string)$defaultMethod['instructions_ar']) ?>"><?= e((string)$defaultMethod['instructions_en']) ?></p>

          <div id="receiptUploadWrap" class="<?= !empty($defaultMethod['requires_receipt']) ? '' : 'hidden' ?>">
            <label for="receiptInput" class="co-label" data-ar="رفع إيصال التحويل (صورة أو PDF) *">Upload Transfer Receipt (JPG, PNG, WEBP, PDF) *</label>
            <label for="receiptInput" id="uploadZone" class="upload-zone block text-center">
              <input id="receiptInput" name="receipt" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" class="sr-only">
              <div class="text-xs text-umber" id="receiptPlaceholder" data-ar="اضغط لاختيار صورة الإيصال أو اسحبها هنا (حد أقصى ٦ ميجابايت)">Click to choose receipt image or PDF, or drop here (Max 6MB)</div>
              <div class="text-xs font-medium text-bronze mt-1.5 hidden" id="receiptFileName" dir="ltr"></div>
            </label>
          </div>
        </div>
      </div>

      <div class="pt-2">
        <button id="submitOrderBtn" type="submit" class="cta-dark">
          <span id="submitBtnText" data-ar="تأكيد وإرسال الديبوزيت">Confirm & Submit Deposit</span>
          <span class="arrow">→</span>
        </button>
        <p id="coError" class="text-xs text-[#B3261E] mt-3 hidden"></p>
      </div>

    </form>

    <aside class="lg:col-span-5 xl:col-span-4 lg:sticky lg:top-10 bg-cream/60 border border-linen rounded-2xl p-6 sm:p-8">
      <div class="flex items-baseline justify-between pb-5 border-b border-linen">
        <h2 class="font-serif text-3xl font-medium text-charcoal" data-ar="ملخص الطلب">Order Summary</h2>
        <span class="text-xs text-umber" dir="ltr"><?= number_format($totals['totalArea'], 1) ?> m²</span>
      </div>

      <div class="divide-y divide-linen max-h-[380px] overflow-y-auto pe-1">
        <?php foreach ($items as $it): ?>
          <?php
            $lineCost = $it['printCost'] + ($totals['freeInstall'] ? 0 : $it['rawInst']);
            $cCfg = is_array($it['customConfig'] ?? null) ? $it['customConfig'] : [];
          ?>
          <div class="py-4 flex gap-3.5 items-start">
            <img src="<?= e($it['img']) ?>" alt="<?= e($it['nameEn']) ?>" class="w-16 aspect-[4/5] object-cover rounded-lg bg-cream shrink-0" onerror="this.onerror=null;this.src='../assets/wall-art-hires.jpg'">
            <div class="min-w-0 flex-1">
              <?php if (!empty($it['isCustomDesign'])): ?>
                <div class="flex flex-wrap items-center gap-1 mb-1">
                  <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-bronze/15 text-bronze text-[9px] uppercase tracking-[.12em] font-semibold" data-ar="تصميم مخصص">Custom Wall Design</span>
                  <?php if (!empty($it['customDesignCode'])): ?>
                    <span class="text-[9px] font-mono text-charcoal bg-white border border-linen px-1.5 py-0.5 rounded" dir="ltr"><?= e((string)$it['customDesignCode']) ?></span>
                  <?php endif; ?>
                </div>
              <?php endif; ?>
              <div class="flex items-start justify-between gap-2">
                <h3 class="font-serif text-lg leading-snug text-charcoal truncate" data-ar="<?= e($it['nameAr']) ?>"><?= e($it['nameEn']) ?></h3>
                <div class="text-end shrink-0">
                  <?php if ((float)($it['offerDiscount'] ?? 0) > 0): ?>
                    <s class="text-[11px] text-taupe block" dir="ltr"><?= number_format((float)$it['originalPrintCost'] + ($totals['freeInstall'] ? 0 : (float)$it['rawInst'])) ?> EGP</s>
                  <?php endif; ?>
                  <b class="text-sm font-medium text-charcoal" dir="ltr"><?= number_format($lineCost) ?> <span class="text-xs text-umber" data-ar="جنيه">EGP</span></b>
                </div>
              </div>
              <?php if ((float)($it['offerDiscount'] ?? 0) > 0 && !empty($it['appliedOffer'])): ?>
                <div class="mt-1">
                  <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-[#EEF7F1] border border-[#BFE2CC] text-[#1E6B43] text-[10px] font-semibold">
                    <?= e((string)$it['appliedOffer']['name']) ?> (−<?= number_format((float)$it['offerDiscount']) ?> EGP)
                  </span>
                </div>
              <?php endif; ?>
              <?php if ($it['type'] === 'wall'): ?>
                <p class="text-xs text-umber mt-0.5">
                  <span data-ar="<?= e($it['toneAr']) ?>"><?= e($it['toneEn']) ?></span> · <span data-ar="<?= e($it['matAr']) ?>"><?= e($it['matEn']) ?></span>
                </p>
                <p class="text-[11px] text-taupe mt-0.5" dir="ltr">
                  <?= (int)$it['w'] ?>×<?= (int)$it['h'] ?> cm · <?= number_format($it['area'], 2) ?> m² · <?= (int)$it['panels'] ?> panels · ×<?= (int)$it['qty'] ?>
                  <?= !empty($it['margin']) ? ' · +10% margin' : ' · Exact cut' ?>
                  <?= $it['install'] ? ($totals['freeInstall'] ? ' · Free Install' : ' · +Install') : '' ?>
                </p>
                <?php if (!empty($it['isCustomDesign'])): ?>
                  <?php
                    $cZoom = (int)($cCfg['zoom_pct'] ?? 100);
                    $cNote = trim((string)($cCfg['notes'] ?? ''));
                  ?>
                  <?php if ($cZoom !== 100 || $cNote !== ''): ?>
                    <p class="text-[11px] text-umber mt-0.5">
                      <?= $cZoom !== 100 ? ('Zoom: ' . $cZoom . '%') : '' ?>
                      <?= ($cZoom !== 100 && $cNote !== '') ? ' · ' : '' ?>
                      <?= $cNote !== '' ? ('Note: ' . e($cNote)) : '' ?>
                    </p>
                  <?php endif; ?>
                <?php endif; ?>
              <?php else: ?>
                <p class="text-xs text-umber mt-0.5" data-ar="٤ عينات خامات أوروبية · ×<?= (int)$it['qty'] ?>">4 European samples · ×<?= (int)$it['qty'] ?></p>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

      <div class="py-5 space-y-3 text-sm border-t border-linen">
        <div class="flex justify-between">
          <span class="text-umber" data-ar="إجمالي الطباعة">Print Subtotal</span>
          <b class="font-medium text-charcoal" dir="ltr"><?= number_format($totals['sub']) ?> <span class="text-xs text-umber" data-ar="جنيه">EGP</span></b>
        </div>
        <?php if ($totals['offerDiscountTotal'] > 0): ?>
          <div class="flex justify-between text-[#1E6B43]">
            <span data-ar="خصم العروض التلقائي">Product Offers</span>
            <b class="font-medium" dir="ltr">-<?= number_format($totals['offerDiscountTotal']) ?> <span class="text-xs" data-ar="جنيه">EGP</span></b>
          </div>
        <?php endif; ?>
        <div class="flex justify-between">
          <span class="text-umber" data-ar="خدمة التركيب">Installation</span>
          <?php if ($totals['freeInstall'] && $totals['rawInst'] > 0): ?>
            <span>
              <s class="text-xs text-taupe me-1.5" dir="ltr"><?= number_format($totals['rawInst']) ?></s>
              <b class="font-medium text-bronze" data-ar="مجاني">Free</b>
            </span>
          <?php else: ?>
            <b class="font-medium text-charcoal" dir="ltr"><?= number_format($totals['instFinal']) ?> <span class="text-xs text-umber" data-ar="جنيه">EGP</span></b>
          <?php endif; ?>
        </div>
        <?php if ($totals['discount'] > 0): ?>
          <div class="flex justify-between text-bronze">
            <span data-ar="خصم الكود<?= $promoCode !== '' ? ' (' . e($promoCode) . ')' : '' ?>">Promo<?= $promoCode !== '' ? ' (' . e($promoCode) . ')' : '' ?></span>
            <b class="font-medium" dir="ltr">-<?= number_format($totals['discount']) ?> <span class="text-xs" data-ar="جنيه">EGP</span></b>
          </div>
        <?php endif; ?>
        <div class="flex justify-between">
          <span class="text-umber" data-ar="الشحن لجميع المحافظات">Shipping</span>
          <b class="font-medium text-bronze" data-ar="مجاني">Free</b>
        </div>
        <div class="flex justify-between pt-2 border-t border-linen">
          <span class="text-umber" data-ar="إجمالي الطلب">Order Total</span>
          <b class="font-medium text-charcoal" dir="ltr"><?= number_format($totals['grand']) ?> <span class="text-xs text-umber" data-ar="جنيه">EGP</span></b>
        </div>
        <div class="flex justify-between text-umber">
          <span data-ar="المتبقي بعد السداد">Remaining Balance</span>
          <b class="font-medium text-charcoal" id="sumRemaining" dir="ltr"><?= number_format($totals['remaining']) ?> <span class="text-xs text-umber" data-ar="جنيه">EGP</span></b>
        </div>
      </div>

      <div class="pt-5 border-t border-linen flex items-end justify-between gap-4">
        <div>
          <span class="text-[11px] uppercase tracking-[.18em] text-bronze block font-semibold" id="payNowLabel" data-ar="<?= $totals['depositAllowed'] ? 'المطلوب دفعه الآن (ديبوزيت ' . (int)$totals['depositPercent'] . '٪)' : 'المطلوب دفعه الآن' ?>"><?= $totals['depositAllowed'] ? 'Pay Now (Deposit ' . (int)$totals['depositPercent'] . '%)' : 'Pay Now' ?></span>
          <span class="text-[11px] text-taupe" data-ar="شامل الضريبة وبروفة واتساب">VAT & WhatsApp proof incl.</span>
        </div>
        <p class="font-serif text-4xl sm:text-[42px] font-medium leading-none text-charcoal" dir="ltr">
          <span id="sumPayNow"><?= number_format($totals['payNow']) ?></span> <span class="text-base font-sans text-umber" data-ar="جنيه">EGP</span>
        </p>
      </div>

      <ul class="mt-6 pt-5 border-t border-linen space-y-2 text-xs text-umber">
        <li class="flex items-center gap-2">
          <svg class="w-3.5 h-3.5 text-bronze shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 13l4 4L19 7"/></svg>
          <span data-ar="نبعتلك بروفة التصميم على واتساب قبل بدء الطباعة">Scaled WhatsApp proof sent before printing starts</span>
        </li>
        <li class="flex items-center gap-2">
          <svg class="w-3.5 h-3.5 text-bronze shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 13l4 4L19 7"/></svg>
          <span data-ar="توصيل خلال ٣–٥ أيام عمل داخل أنبوب مقوى">3–5 business days delivery in reinforced tube</span>
        </li>
      </ul>
    </aside>

  </div>

  <?php endif; ?>

</main>

<div id="toast" class="toast" role="status"></div>

<script>
(function(){
var $=function(s,c){return(c||document).querySelector(s)};
var $$=function(s,c){return Array.prototype.slice.call((c||document).querySelectorAll(s))};

var totalsCfg=<?= json_encode($totals, JSON_UNESCAPED_UNICODE) ?>;
var lang='en';
$$('[data-ar]').forEach(function(el){el.setAttribute('data-en',el.innerHTML)});
$$('[data-ar-ph]').forEach(function(el){el.setAttribute('data-en-ph',el.getAttribute('placeholder'))});

var toast=$('#toast'),toastT=null;
function showToast(txt){
  if(!toast)return;
  toast.textContent=txt;toast.classList.add('show');
  clearTimeout(toastT);toastT=setTimeout(function(){toast.classList.remove('show')},2800);
}

function refreshPayAmounts(){
  var ar=lang==='ar';
  var cur=ar?'جنيه':'EGP';
  var planEl=$('#coPayOption');
  var isDep=totalsCfg.depositAllowed && planEl && planEl.value==='deposit';
  var nowVal=isDep?totalsCfg.depositAmount:totalsCfg.grand;
  var remVal=Math.max(0,totalsCfg.grand-nowVal);

  if($('#sumPayNow'))$('#sumPayNow').textContent=Number(nowVal).toLocaleString();
  if($('#sumRemaining'))$('#sumRemaining').innerHTML=Number(remVal).toLocaleString()+' <span class="text-xs text-umber">'+cur+'</span>';
  if($('#payNowLabel')){
    if(totalsCfg.depositAllowed){
      $('#payNowLabel').textContent=ar
        ?(isDep?'المطلوب دفعه الآن (ديبوزيت '+totalsCfg.depositPercent+'٪)':'المطلوب دفعه الآن (سداد كامل ١٠٠٪)')
        :(isDep?'Pay Now (Deposit '+totalsCfg.depositPercent+'%)':'Pay Now (Full 100%)');
    }else{
      $('#payNowLabel').textContent=ar?'المطلوب دفعه الآن':'Pay Now';
    }
  }
}

$$('#depositPlanOpts .dep-choice').forEach(function(btn){
  btn.addEventListener('click',function(){
    $$('#depositPlanOpts .dep-choice').forEach(function(x){x.classList.remove('on')});
    btn.classList.add('on');
    if($('#coPayOption'))$('#coPayOption').value=btn.getAttribute('data-plan');
    refreshPayAmounts();
  });
});

function syncPaymentMethodBox(card){
  if(!card)return;
  var ar=lang==='ar';
  var accLbl=card.getAttribute(ar?'data-acc-label-ar':'data-acc-label-en')||'';
  var accVal=card.getAttribute('data-acc-val')||'';
  var instTxt=card.getAttribute(ar?'data-inst-ar':'data-inst-en')||'';
  var reqRcpt=card.getAttribute('data-req-receipt')==='1';

  if($('#pmAccLabel'))$('#pmAccLabel').textContent=accLbl;
  if($('#pmAccValue'))$('#pmAccValue').textContent=accVal;
  if($('#pmInstructions'))$('#pmInstructions').textContent=instTxt;
  if($('#receiptUploadWrap'))$('#receiptUploadWrap').classList.toggle('hidden',!reqRcpt);
}

$$('#payMethods .pay-card').forEach(function(card){
  card.addEventListener('click',function(){
    $$('#payMethods .pay-card').forEach(function(x){x.classList.remove('on')});
    card.classList.add('on');
    var radio=$('input[type="radio"]',card);
    if(radio)radio.checked=true;
    syncPaymentMethodBox(card);
  });
});

var copyBtn=$('#copyAccBtn');
if(copyBtn){
  copyBtn.addEventListener('click',function(){
    var txt=$('#pmAccValue')?$('#pmAccValue').textContent.trim():'';
    if(!txt)return;
    if(navigator.clipboard&&navigator.clipboard.writeText){
      navigator.clipboard.writeText(txt).catch(function(){});
    }
    showToast(lang==='ar'?'تم نسخ بيانات الحساب ✓':'Account copied ✓');
  });
}

var rcptInput=$('#receiptInput');
var uploadZone=$('#uploadZone');
function handleReceiptFile(file){
  if(!file)return;
  $('#receiptFileName').textContent=file.name;
  $('#receiptFileName').classList.remove('hidden');
}
if(rcptInput){
  rcptInput.addEventListener('change',function(){
    if(rcptInput.files&&rcptInput.files[0])handleReceiptFile(rcptInput.files[0]);
  });
}
if(uploadZone&&rcptInput){
  ['dragenter','dragover'].forEach(function(ev){
    uploadZone.addEventListener(ev,function(e){e.preventDefault();uploadZone.classList.add('drag')});
  });
  ['dragleave','drop'].forEach(function(ev){
    uploadZone.addEventListener(ev,function(e){e.preventDefault();uploadZone.classList.remove('drag')});
  });
  uploadZone.addEventListener('drop',function(e){
    if(e.dataTransfer&&e.dataTransfer.files&&e.dataTransfer.files[0]){
      rcptInput.files=e.dataTransfer.files;
      handleReceiptFile(e.dataTransfer.files[0]);
    }
  });
}

$$('#timeSlots .slot-pill').forEach(function(btn){
  btn.addEventListener('click',function(){
    $$('#timeSlots .slot-pill').forEach(function(x){x.classList.remove('on')});
    btn.classList.add('on');
    $('#coTime').value=btn.getAttribute('data-slot');
  });
});

var form=$('#checkoutForm');
if(form){
  form.addEventListener('submit',function(e){
    e.preventDefault();
    var ar=lang==='ar';
    var errEl=$('#coError');
    errEl.classList.add('hidden');

    var nameVal=$('#coName').value.trim();
    var phoneVal=$('#coPhone').value.trim();
    var cityVal=$('#coCity').value.trim();
    var addrVal=$('#coAddress').value.trim();

    if(!nameVal||!phoneVal||!cityVal||!addrVal){
      errEl.textContent=ar?'يرجى استكمال الاسم ورقم الموبايل والمدينة والعنوان.':'Please fill in your name, phone number, city, and street address.';
      errEl.classList.remove('hidden');
      return;
    }

    var activeCard=$('#payMethods .pay-card.on');
    var reqRcpt=activeCard&&activeCard.getAttribute('data-req-receipt')==='1';
    if(reqRcpt&&(!rcptInput||!rcptInput.files||!rcptInput.files[0])){
      errEl.textContent=ar?'يرجى رفع صورة أو ملف إيصال التحويل قبل تأكيد الطلب.':'Please upload your payment receipt before placing the order.';
      errEl.classList.remove('hidden');
      return;
    }

    var btn=$('#submitOrderBtn');
    btn.disabled=true;

    var fd=new FormData(form);
    fd.append('action','place_order');

    fetch(window.location.href,{method:'POST',body:fd})
      .then(function(r){return r.json()})
      .then(function(d){
        if(!d||!d.ok){
          btn.disabled=false;
          var msgEn='Could not place order. Please check your details and receipt.';
          var msgAr='تعذر إتمام الطلب، تأكد من البيانات ورفع الإيصال ثم حاول مرة أخرى.';
          if(d&&d.error==='receipt_type'){
            msgEn='Receipt must be JPG, PNG, WEBP, or PDF.';
            msgAr='صيغة الإيصال يجب أن تكون JPG أو PNG أو WEBP أو PDF.';
          }else if(d&&d.error==='receipt_size'){
            msgEn='Receipt file must be 6MB or smaller.';
            msgAr='حجم ملف الإيصال يجب ألا يتجاوز ٦ ميجابايت.';
          }
          errEl.textContent=ar?msgAr:msgEn;
          errEl.classList.remove('hidden');
          return;
        }

        window.location.href=d.redirect||('order_receipt.php?order='+encodeURIComponent(d.order_number));
      })
      .catch(function(){
        btn.disabled=false;
        errEl.textContent=ar?'حدث خطأ في الاتصال بالخادم.':'Network error. Please try again.';
        errEl.classList.remove('hidden');
      });
  });
}

function setLang(l){
  lang=l;var ar=l==='ar';
  document.documentElement.lang=l;document.documentElement.dir=ar?'rtl':'ltr';
  $$('[data-ar]').forEach(function(el){el.innerHTML=el.getAttribute(ar?'data-ar':'data-en')});
  $$('[data-ar-ph]').forEach(function(el){el.setAttribute('placeholder',el.getAttribute(ar?'data-ar-ph':'data-en-ph'))});
  syncPaymentMethodBox($('#payMethods .pay-card.on'));
  refreshPayAmounts();
}

var saved=null;try{saved=localStorage.getItem('gw-lang')}catch(e){}
if(saved==='ar')setLang('ar');
else refreshPayAmounts();
})();
</script>
<?php
$gwCheckoutTrackItems = [];
$gwCheckoutContentIds = [];
$gwCheckoutNumItems = 0;
foreach ($items as $cit) {
    $cid = (string)($cit['productId'] ?? '');
    $cqty = max(1, (int)($cit['qty'] ?? 1));
    $gwCheckoutNumItems += $cqty;
    if ($cid !== '') {
        $gwCheckoutContentIds[] = $cid;
    }
    $gwCheckoutTrackItems[] = [
        'id' => $cid,
        'quantity' => $cqty,
        'item_price' => round((float)($cit['printCost'] ?? 0) / $cqty, 2),
    ];
}
?>
<script>document.addEventListener("DOMContentLoaded",function(){if(typeof window.gwTrack==="function"){window.gwTrack('begin_checkout',{page_path:location.pathname,value:<?= json_encode(round((float)($totals['grand'] ?? 0), 2)) ?>,currency:'EGP',num_items:<?= (int)$gwCheckoutNumItems ?>,content_ids:<?= json_encode($gwCheckoutContentIds) ?>,items:<?= json_encode($gwCheckoutTrackItems) ?>});}});</script>
<?php require __DIR__ . "/../includes/footer.php"; ?>
<script>document.addEventListener("DOMContentLoaded",function(){if(typeof window.gwTrack!=="function")return;document.addEventListener("change",function(e){var t=e.target;if(!t)return;if(t.name==="governorate"){window.gwTrack('add_shipping_info',{shipping_tier:t.value});}else if(t.name==="payment_method"){window.gwTrack('add_payment_info',{payment_type:t.value});}});});</script>
</body>
</html>