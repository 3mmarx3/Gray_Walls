<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/offer_service.php';
require_once __DIR__ . '/../admin/includes/upload_helper.php';

if (!defined('GW_CUSTOM_MIN_WIDTH_CM')) {
    define('GW_CUSTOM_MIN_WIDTH_CM', 50);
    define('GW_CUSTOM_MAX_WIDTH_CM', 1500);
    define('GW_CUSTOM_MIN_HEIGHT_CM', 50);
    define('GW_CUSTOM_MAX_HEIGHT_CM', 800);
    define('GW_CUSTOM_INSTALL_RATE_M2', 120.0);
    define('GW_CUSTOM_PANEL_WIDTH_CM', 95);
    define('GW_CUSTOM_MARGIN_MULTIPLIER', 1.1);
}

$GLOBALS['gw_custom_designer_pricing_cache'] = null;

function gwResetCustomDesignerPricingCache(): void
{
    $GLOBALS['gw_custom_designer_pricing_cache'] = null;
}

function gwGetCustomDesignerPricingConfig(PDO $pdo): array
{
    if (is_array($GLOBALS['gw_custom_designer_pricing_cache'])) {
        return $GLOBALS['gw_custom_designer_pricing_cache'];
    }
    $enabled = false;
    $pricePerM2 = 0.0;
    $currency = 'EGP';
    try {
        $rows = $pdo->query("SELECT setting_key, setting_value FROM site_settings WHERE setting_key IN ('custom_designer_pricing_enabled','custom_designer_price_per_m2','custom_designer_currency')")->fetchAll(PDO::FETCH_ASSOC);
        $map = [];
        foreach ($rows as $r) {
            $map[(string)$r['setting_key']] = (string)$r['setting_value'];
        }
        $enabled = (($map['custom_designer_pricing_enabled'] ?? '0') === '1');
        $pricePerM2 = isset($map['custom_designer_price_per_m2']) && is_numeric($map['custom_designer_price_per_m2'])
            ? round((float)$map['custom_designer_price_per_m2'], 2)
            : 0.0;
        $cur = strtoupper(trim((string)($map['custom_designer_currency'] ?? 'EGP')));
        if (preg_match('/^[A-Z]{3}$/', $cur)) {
            $currency = $cur;
        }
    } catch (Throwable $e) {
    }
    if ($pricePerM2 <= 0.0) {
        $enabled = false;
    }
    $GLOBALS['gw_custom_designer_pricing_cache'] = [
        'enabled'      => $enabled,
        'price_per_m2' => $pricePerM2,
        'currency'     => $currency,
    ];
    return $GLOBALS['gw_custom_designer_pricing_cache'];
}

function gwResolveCustomDesignerRatePerM2(PDO $pdo, float $materialRatePerM2): array
{
    $cfg = gwGetCustomDesignerPricingConfig($pdo);
    if (!empty($cfg['enabled']) && (float)$cfg['price_per_m2'] > 0.0) {
        return [
            'rate_per_m2'              => (float)$cfg['price_per_m2'],
            'rate_source'              => 'custom_designer_setting',
            'designer_pricing_enabled' => true,
            'designer_base_price'      => (float)$cfg['price_per_m2'],
            'material_rate_per_m2'     => round(max(0.0, $materialRatePerM2), 2),
            'currency'                 => (string)$cfg['currency'],
        ];
    }
    return [
        'rate_per_m2'              => round(max(0.0, $materialRatePerM2), 2),
        'rate_source'              => 'material_rate',
        'designer_pricing_enabled' => false,
        'designer_base_price'      => (float)$cfg['price_per_m2'],
        'material_rate_per_m2'     => round(max(0.0, $materialRatePerM2), 2),
        'currency'                 => (string)$cfg['currency'],
    ];
}

function gwLoadCustomDesignerCatalog(PDO $pdo, int $designLimit = 8): array
{
    $designLimit = max(1, min(30, $designLimit));
    $designs = $pdo->query("
        SELECT p.id, p.category_id, p.sku, p.slug, p.name_en, p.name_ar, p.detail_img,
               (SELECT pm.src FROM product_media pm WHERE pm.product_id = p.id AND pm.media_type = 'img' ORDER BY pm.sort_order ASC, pm.id ASC LIMIT 1) AS main_img
        FROM products p
        WHERE p.is_active = 1 AND COALESCE(p.sku, '') <> 'GW-KIT'
        ORDER BY COALESCE(p.is_featured, 0) DESC, p.id ASC
        LIMIT {$designLimit}
    ")->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $materials = $pdo->query('
        SELECT id, code, name_en, name_ar, price_per_m2
        FROM materials
        ORDER BY sort_order ASC, id ASC
    ')->fetchAll(PDO::FETCH_ASSOC) ?: [];

    return [
        'designs'   => $designs,
        'materials' => $materials,
    ];
}

/**
 * Authoritative server-side pricing calculation for a custom wall design.
 * Client prices are NEVER trusted.
 */
function gwCalculateCustomWallPricing(
    int $widthCm,
    int $heightCm,
    float $ratePerM2,
    bool $safetyMargin = true,
    bool $includeInstall = false,
    int $quantity = 1
): array {
    $w = max(GW_CUSTOM_MIN_WIDTH_CM, min(GW_CUSTOM_MAX_WIDTH_CM, $widthCm));
    $h = max(GW_CUSTOM_MIN_HEIGHT_CM, min(GW_CUSTOM_MAX_HEIGHT_CM, $heightCm));
    $qty = max(1, min(20, $quantity));
    $rate = max(0.0, $ratePerM2);

    $netArea = ($w * $h) / 10000.0;
    $billArea = $safetyMargin ? ($netArea * GW_CUSTOM_MARGIN_MULTIPLIER) : $netArea;
    $panels = max(1, (int)ceil($w / GW_CUSTOM_PANEL_WIDTH_CM));

    $unitPrintCost = round($billArea * $rate, 2);
    $printCost = round($billArea * $rate * $qty, 2);
    $installCost = $includeInstall ? round($billArea * GW_CUSTOM_INSTALL_RATE_M2 * $qty, 2) : 0.0;
    $totalPrice = round($printCost + $installCost, 2);

    return [
        'width_cm'            => $w,
        'height_cm'           => $h,
        'quantity'            => $qty,
        'rate_per_m2'         => round($rate, 2),
        'net_area_m2'         => round($netArea, 2),
        'bill_area_m2'        => round($billArea, 2),
        'panels'              => $panels,
        'safety_margin'       => $safetyMargin ? 1 : 0,
        'include_install'     => $includeInstall ? 1 : 0,
        'install_rate_per_m2' => GW_CUSTOM_INSTALL_RATE_M2,
        'unit_print_cost'     => $unitPrintCost,
        'print_cost'          => $printCost,
        'install_cost'        => $installCost,
        'total_price'         => $totalPrice,
    ];
}

/**
 * Parse custom_config_json (with safe fallback for legacy note strings).
 */
function gwParseCustomConfig(?string $json, ?string $legacyNote = null): array
{
    $cfg = [];
    if ($json !== null && trim($json) !== '') {
        $decoded = json_decode($json, true);
        if (is_array($decoded)) {
            $cfg = $decoded;
        }
    }

    if (!$cfg && $legacyNote !== null && trim($legacyNote) !== '') {
        if (preg_match('/Custom Image:\s*([^\s|]+)/i', $legacyNote, $m)) {
            $cfg['custom_image_path'] = trim($m[1]);
            $cfg['is_uploaded_artwork'] = true;
        }
        if (preg_match('/Zoom:\s*([0-9]+)%?/i', $legacyNote, $zm)) {
            $cfg['zoom_pct'] = (int)$zm[1];
        }
    }

    return $cfg;
}

/**
 * Resolve preview image URL for a cart item or order item, prioritizing custom uploaded artwork.
 */
function gwResolveCustomPreviewImg(array $row, int $w = 600): string
{
    $customImg = trim((string)($row['custom_image_path'] ?? ''));
    if ($customImg === '') {
        $cfg = gwParseCustomConfig($row['custom_config_json'] ?? null, $row['note'] ?? ($row['item_note'] ?? null));
        if (!empty($cfg['custom_image_path'])) {
            $customImg = trim((string)$cfg['custom_image_path']);
        } elseif (!empty($cfg['preview_image'])) {
            $customImg = trim((string)$cfg['preview_image']);
        }
    }

    if ($customImg !== '') {
        return gwImgUrl($customImg, $w);
    }

    foreach (['cw_img', 'color_img', 'media_img', 'main_img', 'detail_img', 'p_detail_img'] as $key) {
        if (!empty($row[$key])) {
            return gwImgUrl((string)$row[$key], $w);
        }
    }

    return gwImgUrl('1618220179428-22790b461013', $w);
}

/**
 * Validate and persist a customized wall design directly into cart_items.
 * Every distinct custom configuration is inserted as its own cart row.
 */
function gwHandleCustomWallAddToCart(PDO $pdo, array $post, array $files, string $sessionId): array
{
    $csrf = (string)($post['csrf_token'] ?? '');
    if (!gwVerifyCsrf($csrf)) {
        return [
            'ok'       => false,
            'httpCode' => 403,
            'error'    => 'invalid_csrf',
            'message'  => 'Security session expired. Please refresh the page and try again.',
        ];
    }

    $unit = strtolower(trim((string)($post['unit'] ?? 'cm')));
    if (!in_array($unit, ['cm', 'm'], true)) {
        $unit = 'cm';
    }

    $rawW = isset($post['width_cm']) ? (float)$post['width_cm'] : 0.0;
    $rawH = isset($post['height_cm']) ? (float)$post['height_cm'] : 0.0;
    if ($unit === 'm') {
        $rawW = $rawW * 100.0;
        $rawH = $rawH * 100.0;
    }

    $w = (int)round($rawW);
    $h = (int)round($rawH);
    if ($w < GW_CUSTOM_MIN_WIDTH_CM || $w > GW_CUSTOM_MAX_WIDTH_CM) {
        return [
            'ok'       => false,
            'httpCode' => 422,
            'error'    => 'invalid_width',
            'message'  => 'Wall width must be between ' . GW_CUSTOM_MIN_WIDTH_CM . ' cm and ' . GW_CUSTOM_MAX_WIDTH_CM . ' cm.',
        ];
    }
    if ($h < GW_CUSTOM_MIN_HEIGHT_CM || $h > GW_CUSTOM_MAX_HEIGHT_CM) {
        return [
            'ok'       => false,
            'httpCode' => 422,
            'error'    => 'invalid_height',
            'message'  => 'Wall height must be between ' . GW_CUSTOM_MIN_HEIGHT_CM . ' cm and ' . GW_CUSTOM_MAX_HEIGHT_CM . ' cm.',
        ];
    }

    $qty = isset($post['quantity']) ? (int)$post['quantity'] : 1;
    if ($qty < 1 || $qty > 20) {
        return [
            'ok'       => false,
            'httpCode' => 422,
            'error'    => 'invalid_quantity',
            'message'  => 'Quantity must be between 1 and 20.',
        ];
    }

    $matId = (int)($post['material_id'] ?? 0);
    $matStmt = $pdo->prepare('SELECT id, code, name_en, name_ar, price_per_m2 FROM materials WHERE id = ? LIMIT 1');
    $matStmt->execute([$matId]);
    $mat = $matStmt->fetch(PDO::FETCH_ASSOC);
    if (!$mat) {
        return [
            'ok'       => false,
            'httpCode' => 422,
            'error'    => 'invalid_material',
            'message'  => 'Selected wallpaper material is not valid.',
        ];
    }

    $prodId = (int)($post['product_id'] ?? 0);
    $prod = null;
    if ($prodId > 0) {
        $pStmt = $pdo->prepare("
            SELECT p.id, p.category_id, p.sku, p.slug, p.name_en, p.name_ar, p.detail_img, p.base_price,
                   (SELECT pm.src FROM product_media pm WHERE pm.product_id = p.id AND pm.media_type = 'img' ORDER BY pm.sort_order ASC, pm.id ASC LIMIT 1) AS main_img
            FROM products p
            WHERE p.id = ? AND p.is_active = 1
            LIMIT 1
        ");
        $pStmt->execute([$prodId]);
        $prod = $pStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    $hasUpload = isset($files['custom_image'])
        && is_array($files['custom_image'])
        && (int)($files['custom_image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

    if (!$prod) {
        if ($hasUpload) {
            $fallbackProd = $pdo->query("
                SELECT p.id, p.category_id, p.sku, p.slug, p.name_en, p.name_ar, p.detail_img, p.base_price,
                       (SELECT pm.src FROM product_media pm WHERE pm.product_id = p.id AND pm.media_type = 'img' ORDER BY pm.sort_order ASC, pm.id ASC LIMIT 1) AS main_img
                FROM products p
                WHERE p.is_active = 1 AND COALESCE(p.sku, '') <> 'GW-KIT'
                ORDER BY p.id ASC
                LIMIT 1
            ")->fetch(PDO::FETCH_ASSOC);
            $prod = $fallbackProd ?: null;
        }
        if (!$prod) {
            return [
                'ok'       => false,
                'httpCode' => 422,
                'error'    => 'invalid_product',
                'message'  => 'Please select a valid wall mural design or upload your own artwork.',
            ];
        }
    }

    $customImagePath = null;
    $isUploadedArtwork = false;
    if ($hasUpload) {
        $uploadRes = pommy_secure_upload_image(
            $files['custom_image'],
            gwProjectRoot() . '/uploads/custom',
            'custom_wall_',
            10485760
        );
        if (empty($uploadRes['success'])) {
            return [
                'ok'       => false,
                'httpCode' => 422,
                'error'    => 'invalid_upload',
                'message'  => (string)($uploadRes['error'] ?? 'Could not upload custom artwork image.'),
            ];
        }
        $customImagePath = 'uploads/custom/' . $uploadRes['filename'];
        $isUploadedArtwork = true;
    }

    $safetyMargin = !isset($post['safety_margin']) || !empty($post['safety_margin']);
    $includeInstall = !empty($post['include_install']);

    $rateMeta = gwResolveCustomDesignerRatePerM2($pdo, (float)$mat['price_per_m2']);
    $effectiveRatePerM2 = (float)$rateMeta['rate_per_m2'];

    $pricing = gwCalculateCustomWallPricing(
        $w,
        $h,
        $effectiveRatePerM2,
        $safetyMargin,
        $includeInstall,
        $qty
    );

    $exactNetArea = ($pricing['width_cm'] * $pricing['height_cm']) / 10000.0;
    $exactBillArea = $safetyMargin ? ($exactNetArea * GW_CUSTOM_MARGIN_MULTIPLIER) : $exactNetArea;
    $offerEval = gwOfferEvaluateWallItem(
        $pdo,
        (int)$prod['id'],
        (int)($prod['category_id'] ?? 0),
        (string)($prod['sku'] ?? ''),
        $effectiveRatePerM2,
        $exactBillArea,
        $pricing['quantity']
    );
    $pricing['rate_source'] = $rateMeta['rate_source'];
    $pricing['designer_pricing_enabled'] = $rateMeta['designer_pricing_enabled'];
    $pricing['designer_base_price'] = $rateMeta['designer_base_price'];
    $pricing['currency'] = $rateMeta['currency'];
    $pricing['original_print_cost'] = $offerEval['original_subtotal'];
    $pricing['offer_discount'] = $offerEval['discount_amount'];
    $pricing['print_cost'] = $offerEval['final_subtotal'];
    $pricing['total_price'] = round($offerEval['final_subtotal'] + $pricing['install_cost'], 2);
    $pricing['applied_offer'] = $offerEval['applied_offer'];

    $cwStmt = $pdo->prepare('SELECT id FROM product_colorways WHERE product_id = ? ORDER BY sort_order ASC, id ASC LIMIT 1');
    $cwStmt->execute([(int)$prod['id']]);
    $colorwayId = $cwStmt->fetchColumn() ?: null;

    $zoomPct = max(100, min(300, (int)round((float)($post['zoom_pct'] ?? 100))));
    $cropPosX = max(0.0, min(100.0, round((float)($post['crop_pos_x'] ?? 50), 1)));
    $cropPosY = max(0.0, min(100.0, round((float)($post['crop_pos_y'] ?? 50), 1)));
    $cropTx = max(-2000, min(2000, (int)round((float)($post['crop_tx'] ?? 0))));
    $cropTy = max(-2000, min(2000, (int)round((float)($post['crop_ty'] ?? 0))));

    $customNote = trim((string)($post['custom_note'] ?? ''));
    if (function_exists('mb_substr')) {
        $customNote = mb_substr($customNote, 0, 220);
    } else {
        $customNote = substr($customNote, 0, 220);
    }

    $sourcePage = trim((string)($post['source'] ?? 'homepage'));
    if (!in_array($sourcePage, ['homepage', 'customize_page'], true)) {
        $sourcePage = 'homepage';
    }

    $submittedName = trim((string)($post['design_name'] ?? ''));
    if ($isUploadedArtwork) {
        $customDesignNameEn = ($submittedName !== '' && strtolower($submittedName) !== 'custom upload')
            ? $submittedName
            : 'Custom Uploaded Artwork';
        $customDesignNameAr = 'تصميمك الخاص المرفوع';
    } else {
        $customDesignNameEn = (string)$prod['name_en'];
        $customDesignNameAr = (string)$prod['name_ar'];
    }
    if (function_exists('mb_substr')) {
        $customDesignNameEn = mb_substr($customDesignNameEn, 0, 175);
    } else {
        $customDesignNameEn = substr($customDesignNameEn, 0, 175);
    }

    $designCode = 'GW-DES-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    $basePreviewSrc = (string)(($prod['main_img'] ?? '') ?: ($prod['detail_img'] ?? ''));
    $effectivePreview = $customImagePath ?: $basePreviewSrc;

    $config = [
        'code'                => $designCode,
        'source'              => $sourcePage,
        'is_uploaded_artwork' => $isUploadedArtwork,
        'design_name_en'      => $customDesignNameEn,
        'design_name_ar'      => $customDesignNameAr,
        'product_id'          => (int)$prod['id'],
        'product_sku'         => (string)$prod['sku'],
        'product_name_en'     => (string)$prod['name_en'],
        'product_name_ar'     => (string)$prod['name_ar'],
        'material_id'         => (int)$mat['id'],
        'material_code'       => (string)$mat['code'],
        'material_en'         => (string)$mat['name_en'],
        'material_ar'         => (string)$mat['name_ar'],
        'rate_per_m2'         => $pricing['rate_per_m2'],
        'rate_source'         => $pricing['rate_source'],
        'designer_pricing_enabled' => $pricing['designer_pricing_enabled'],
        'designer_base_price' => $pricing['designer_base_price'],
        'currency'            => $pricing['currency'],
        'width_cm'            => $pricing['width_cm'],
        'height_cm'           => $pricing['height_cm'],
        'display_unit'        => $unit,
        'net_area_m2'         => $pricing['net_area_m2'],
        'bill_area_m2'        => $pricing['bill_area_m2'],
        'panels'              => $pricing['panels'],
        'safety_margin'       => (bool)$pricing['safety_margin'],
        'include_install'     => (bool)$pricing['include_install'],
        'install_rate_per_m2' => $pricing['install_rate_per_m2'],
        'original_subtotal'   => $pricing['original_print_cost'],
        'final_subtotal'      => $pricing['print_cost'],
        'install_cost'        => $pricing['install_cost'],
        'total_price'         => $pricing['total_price'],
        'zoom_pct'            => $zoomPct,
        'crop_pos_x'          => $cropPosX,
        'crop_pos_y'          => $cropPosY,
        'crop_tx'             => $cropTx,
        'crop_ty'             => $cropTy,
        'custom_image_path'   => $customImagePath,
        'preview_image'       => $effectivePreview,
        'notes'               => $customNote,
        'offer_discount'      => $pricing['offer_discount'] ?? 0.0,
        'applied_offer'       => $pricing['applied_offer'] ?? null,
        'created_at'          => date('Y-m-d H:i:s'),
    ];

    $configJson = json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $summaryNoteParts = ['Zoom: ' . $zoomPct . '%'];
    if ($customNote !== '') {
        $summaryNoteParts[] = $customNote;
    }
    $summaryNote = implode(' | ', $summaryNoteParts);
    if (function_exists('mb_substr')) {
        $summaryNote = mb_substr($summaryNote, 0, 245);
    } else {
        $summaryNote = substr($summaryNote, 0, 245);
    }

    $ins = $pdo->prepare('
        INSERT INTO cart_items (
            session_id, product_id, colorway_id, material_id, item_type,
            is_custom_design, custom_design_code, custom_design_name, custom_image_path, custom_config_json,
            width_cm, height_cm, safety_margin, include_install, quantity, unit_price, total_price, note
        ) VALUES (?, ?, ?, ?, "wall", 1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ');
    $ins->execute([
        $sessionId,
        (int)$prod['id'],
        $colorwayId ? (int)$colorwayId : null,
        (int)$mat['id'],
        $designCode,
        $customDesignNameEn,
        $customImagePath,
        $configJson,
        $pricing['width_cm'],
        $pricing['height_cm'],
        $pricing['safety_margin'],
        $pricing['include_install'],
        $pricing['quantity'],
        $pricing['rate_per_m2'],
        $pricing['total_price'],
        $summaryNote,
    ]);
    $cartItemId = (int)$pdo->lastInsertId();

    $cntStmt = $pdo->prepare('SELECT COALESCE(SUM(quantity), 0) FROM cart_items WHERE session_id = ?');
    $cntStmt->execute([$sessionId]);
    $cartCount = (int)$cntStmt->fetchColumn();

    return [
        'ok'                 => true,
        'httpCode'           => 200,
        'cart_item_id'       => $cartItemId,
        'custom_design_code' => $designCode,
        'custom_design_name' => $customDesignNameEn,
        'cart_count'         => $cartCount,
        'pricing'            => $pricing,
        'preview_url'        => gwImgUrl($effectivePreview, 600),
        'cart_url'           => gwUrl('pages/cart.php'),
        'checkout_url'       => gwUrl('pages/checkout.php'),
    ];
}
