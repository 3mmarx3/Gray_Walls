<?php
declare(strict_types=1);

$GLOBALS['gw_offer_cache'] = [];
$GLOBALS['gw_offer_prod_meta_cache'] = null;

function gwOfferResetCache(): void
{
    $GLOBALS['gw_offer_cache'] = [];
    $GLOBALS['gw_offer_prod_meta_cache'] = null;
}

function gwOfferResolveProductMeta(PDO $pdo, int $productId, int $categoryId = 0, string $sku = ''): array
{
    if ($productId <= 0 || ($categoryId > 0 && $sku !== '')) {
        return ['category_id' => $categoryId, 'sku' => $sku];
    }
    if ($GLOBALS['gw_offer_prod_meta_cache'] === null) {
        $GLOBALS['gw_offer_prod_meta_cache'] = [];
        try {
            $rows = $pdo->query('SELECT id, category_id, sku FROM products')->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $row) {
                $GLOBALS['gw_offer_prod_meta_cache'][(int)$row['id']] = [
                    'category_id' => (int)($row['category_id'] ?? 0),
                    'sku'         => (string)($row['sku'] ?? ''),
                ];
            }
        } catch (Throwable $e) {
        }
    }
    $meta = $GLOBALS['gw_offer_prod_meta_cache'][$productId] ?? ['category_id' => 0, 'sku' => ''];
    return [
        'category_id' => $categoryId > 0 ? $categoryId : (int)$meta['category_id'],
        'sku'         => $sku !== '' ? $sku : (string)$meta['sku'],
    ];
}

function gwOfferToday(?string $today = null): string
{
    $t = trim((string)$today);
    if ($t !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $t)) {
        return $t;
    }
    return date('Y-m-d');
}

function gwOfferComputeStatus(array $offer, ?string $today = null): string
{
    if ((int)($offer['is_active'] ?? 0) !== 1) {
        return 'inactive';
    }
    $refDate = gwOfferToday($today);
    $startDate = trim((string)($offer['start_date'] ?? ''));
    $endDate = trim((string)($offer['end_date'] ?? ''));
    if ($endDate !== '' && $endDate < $refDate) {
        return 'expired';
    }
    if ($startDate !== '' && $startDate > $refDate) {
        return 'scheduled';
    }
    return 'live';
}

function gwOfferFormatNumber(float $val): string
{
    $s = number_format($val, 2, '.', '');
    $s = rtrim(rtrim($s, '0'), '.');
    return $s === '' ? '0' : $s;
}

function gwOfferFormatBadge(array $offer): array
{
    $type = strtolower((string)($offer['discount_type'] ?? 'percentage'));
    $val = max(0.0, (float)($offer['discount_value'] ?? 0.0));
    $minArea = max(0.0, (float)($offer['min_area_m2'] ?? 0.0));
    $minOrder = max(0.0, (float)($offer['min_order_amount'] ?? 0.0));
    $maxCap = isset($offer['max_discount_amount']) && $offer['max_discount_amount'] !== null && (float)$offer['max_discount_amount'] > 0
        ? (float)$offer['max_discount_amount']
        : null;

    if ($type === 'fixed') {
        $fmtVal = number_format($val, 0);
        $shortEn = $fmtVal . ' EGP OFF';
        $shortAr = 'خصم ' . $fmtVal . ' ج.م';
    } else {
        $fmtPct = gwOfferFormatNumber($val);
        $shortEn = $fmtPct . '% OFF';
        $shortAr = 'خصم ' . $fmtPct . '%';
    }

    $condPartsEn = [];
    $condPartsAr = [];
    if ($minArea > 0.0) {
        $fmtArea = gwOfferFormatNumber($minArea);
        $condPartsEn[] = $fmtArea . '+ m²';
        $condPartsAr[] = $fmtArea . '+ م²';
    }
    if ($minOrder > 0.0) {
        $fmtMinOrd = number_format($minOrder, 0);
        $condPartsEn[] = $fmtMinOrd . '+ EGP';
        $condPartsAr[] = $fmtMinOrd . '+ ج.م';
    }

    $condEn = implode(' · ', $condPartsEn);
    $condAr = implode(' · ', $condPartsAr);
    $pillEn = $condEn !== '' ? ($shortEn . ' · ' . $condEn) : $shortEn;
    $pillAr = $condAr !== '' ? ($shortAr . ' · ' . $condAr) : $shortAr;

    $headlineEn = $shortEn;
    $headlineAr = $shortAr;
    if ($minArea > 0.0) {
        $fmtArea = gwOfferFormatNumber($minArea);
        $headlineEn .= ' on ' . $fmtArea . '+ m²';
        $headlineAr .= ' عند طلب ' . $fmtArea . ' م² أو أكثر';
    }
    if ($minOrder > 0.0) {
        $fmtMinOrd = number_format($minOrder, 0);
        $headlineEn .= ' (min ' . $fmtMinOrd . ' EGP)';
        $headlineAr .= ' (حد أدنى ' . $fmtMinOrd . ' ج.م)';
    }
    if ($maxCap !== null) {
        $fmtCap = number_format($maxCap, 0);
        $headlineEn .= ' · max ' . $fmtCap . ' EGP';
        $headlineAr .= ' · بحد أقصى ' . $fmtCap . ' ج.م';
    }

    return [
        'short_en'     => $shortEn,
        'short_ar'     => $shortAr,
        'condition_en' => $condEn,
        'condition_ar' => $condAr,
        'pill_en'      => $pillEn,
        'pill_ar'      => $pillAr,
        'headline_en'  => $headlineEn,
        'headline_ar'  => $headlineAr,
    ];
}

function gwOfferGetActiveOffers(PDO $pdo, ?string $today = null): array
{
    $refDate = gwOfferToday($today);
    if (isset($GLOBALS['gw_offer_cache'][$refDate])) {
        return $GLOBALS['gw_offer_cache'][$refDate];
    }

    try {
        $stmt = $pdo->prepare("
            SELECT id, name, description, scope_type, discount_type, discount_value,
                   min_area_m2, max_discount_amount, min_order_amount,
                   start_date, end_date, is_active, applied_count
            FROM product_offers
            WHERE is_active = 1
              AND (start_date IS NULL OR start_date <= ?)
              AND (end_date IS NULL OR end_date >= ?)
            ORDER BY id DESC
        ");
        $stmt->execute([$refDate, $refDate]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $GLOBALS['gw_offer_cache'][$refDate] = [];
        return [];
    }

    if (empty($rows)) {
        $GLOBALS['gw_offer_cache'][$refDate] = [];
        return [];
    }

    $offerIds = [];
    $offersById = [];
    foreach ($rows as $row) {
        $oid = (int)$row['id'];
        $offerIds[] = $oid;
        $offersById[$oid] = [
            'id'                  => $oid,
            'name'                => (string)$row['name'],
            'description'         => (string)($row['description'] ?? ''),
            'scope_type'          => (string)$row['scope_type'],
            'discount_type'       => strtolower((string)$row['discount_type']),
            'discount_value'      => (float)$row['discount_value'],
            'min_area_m2'         => (float)$row['min_area_m2'],
            'max_discount_amount' => ($row['max_discount_amount'] !== null && $row['max_discount_amount'] !== '') ? (float)$row['max_discount_amount'] : null,
            'min_order_amount'    => (float)$row['min_order_amount'],
            'start_date'          => $row['start_date'] !== null ? (string)$row['start_date'] : null,
            'end_date'            => $row['end_date'] !== null ? (string)$row['end_date'] : null,
            'is_active'           => (int)$row['is_active'],
            'applied_count'       => (int)$row['applied_count'],
            'product_ids'         => [],
            'category_ids'        => [],
        ];
    }

    $placeholders = implode(',', array_fill(0, count($offerIds), '?'));
    try {
        $pStmt = $pdo->prepare("SELECT offer_id, product_id FROM product_offer_products WHERE offer_id IN ($placeholders)");
        $pStmt->execute($offerIds);
        foreach ($pStmt->fetchAll(PDO::FETCH_ASSOC) as $pr) {
            $oid = (int)$pr['offer_id'];
            if (isset($offersById[$oid])) {
                $offersById[$oid]['product_ids'][] = (int)$pr['product_id'];
            }
        }
    } catch (Throwable $e) {
    }

    try {
        $cStmt = $pdo->prepare("SELECT offer_id, category_id FROM product_offer_categories WHERE offer_id IN ($placeholders)");
        $cStmt->execute($offerIds);
        foreach ($cStmt->fetchAll(PDO::FETCH_ASSOC) as $cr) {
            $oid = (int)$cr['offer_id'];
            if (isset($offersById[$oid])) {
                $offersById[$oid]['category_ids'][] = (int)$cr['category_id'];
            }
        }
    } catch (Throwable $e) {
    }

    foreach ($offersById as $oid => $offer) {
        $offersById[$oid]['badge'] = gwOfferFormatBadge($offer);
    }

    $result = array_values($offersById);
    $GLOBALS['gw_offer_cache'][$refDate] = $result;
    return $result;
}

function gwOfferAppliesToProduct(array $offer, int $productId, int $categoryId, string $sku = ''): bool
{
    if (strtoupper(trim($sku)) === 'GW-KIT') {
        return false;
    }
    $scope = (string)($offer['scope_type'] ?? 'all');
    if ($scope === 'all') {
        return true;
    }
    if ($scope === 'single_product' || $scope === 'selected_products') {
        if ($productId <= 0) {
            return false;
        }
        return in_array($productId, $offer['product_ids'] ?? [], true);
    }
    if ($scope === 'selected_categories') {
        if ($categoryId <= 0) {
            return false;
        }
        return in_array($categoryId, $offer['category_ids'] ?? [], true);
    }
    return false;
}

function gwOfferCalculateItemDiscount(array $offer, float $originalSubtotal, float $totalAreaM2): float
{
    if ($originalSubtotal <= 0.0 || $totalAreaM2 <= 0.0) {
        return 0.0;
    }
    $minArea = max(0.0, (float)($offer['min_area_m2'] ?? 0.0));
    if ($minArea > 0.0 && ($totalAreaM2 + 0.0001) < $minArea) {
        return 0.0;
    }
    $minOrder = max(0.0, (float)($offer['min_order_amount'] ?? 0.0));
    if ($minOrder > 0.0 && ($originalSubtotal + 0.0001) < $minOrder) {
        return 0.0;
    }

    $type = strtolower((string)($offer['discount_type'] ?? 'percentage'));
    $value = max(0.0, (float)($offer['discount_value'] ?? 0.0));
    if ($value <= 0.0) {
        return 0.0;
    }

    if ($type === 'percentage') {
        $pct = min(100.0, $value);
        $discount = ($originalSubtotal * $pct) / 100.0;
    } elseif ($type === 'fixed') {
        $discount = $value;
    } else {
        return 0.0;
    }

    $maxCap = isset($offer['max_discount_amount']) && $offer['max_discount_amount'] !== null && (float)$offer['max_discount_amount'] > 0.0
        ? (float)$offer['max_discount_amount']
        : null;
    if ($maxCap !== null && $discount > $maxCap) {
        $discount = $maxCap;
    }

    $discount = round($discount, 2);
    if ($discount > $originalSubtotal) {
        $discount = round($originalSubtotal, 2);
    }
    return max(0.0, $discount);
}

function gwOfferSerializeForClient(array $offer): array
{
    return [
        'id'                  => (int)$offer['id'],
        'name'                => (string)$offer['name'],
        'description'         => (string)($offer['description'] ?? ''),
        'scope_type'          => (string)$offer['scope_type'],
        'discount_type'       => (string)$offer['discount_type'],
        'discount_value'      => (float)$offer['discount_value'],
        'min_area_m2'         => (float)$offer['min_area_m2'],
        'max_discount_amount' => $offer['max_discount_amount'] !== null ? (float)$offer['max_discount_amount'] : null,
        'min_order_amount'    => (float)$offer['min_order_amount'],
        'badge'               => $offer['badge'] ?? gwOfferFormatBadge($offer),
    ];
}

function gwOfferGetActiveOffersForProduct(PDO $pdo, int $productId, int $categoryId, string $sku = '', ?string $today = null): array
{
    if (strtoupper(trim($sku)) === 'GW-KIT') {
        return [];
    }
    $all = gwOfferGetActiveOffers($pdo, $today);
    $matched = [];
    foreach ($all as $offer) {
        if (gwOfferAppliesToProduct($offer, $productId, $categoryId, $sku)) {
            $matched[] = gwOfferSerializeForClient($offer);
        }
    }
    usort($matched, static function (array $a, array $b): int {
        if ($a['min_area_m2'] !== $b['min_area_m2']) {
            return $a['min_area_m2'] <=> $b['min_area_m2'];
        }
        return $b['id'] <=> $a['id'];
    });
    return $matched;
}

function gwOfferIsBetterChoice(float $candDiscount, array $candOffer, float $bestDiscount, ?array $bestOffer): bool
{
    if ($candDiscount <= 0.0) {
        return false;
    }
    if ($bestOffer === null) {
        return true;
    }
    if ($candDiscount > $bestDiscount + 0.005) {
        return true;
    }
    if (abs($candDiscount - $bestDiscount) <= 0.005) {
        $candMin = (float)($candOffer['min_area_m2'] ?? 0.0);
        $bestMin = (float)($bestOffer['min_area_m2'] ?? 0.0);
        if ($candMin < $bestMin - 0.0001) {
            return true;
        }
        if (abs($candMin - $bestMin) <= 0.0001 && (int)$candOffer['id'] > (int)$bestOffer['id']) {
            return true;
        }
    }
    return false;
}

function gwOfferEvaluateWallItem(
    PDO $pdo,
    int $productId,
    int $categoryId,
    string $sku,
    float $ratePerM2,
    float $areaPerUnitM2,
    int $quantity = 1,
    ?string $today = null
): array {
    $qty = max(1, $quantity);
    $rate = max(0.0, $ratePerM2);
    $areaPerUnit = max(0.0, $areaPerUnitM2);
    $totalAreaM2 = round($areaPerUnit * $qty, 4);
    $originalSubtotal = round($rate * $areaPerUnit * $qty, 2);

    $bestOffer = null;
    $bestDiscount = 0.0;
    $availableOffers = [];

    if (strtoupper(trim($sku)) !== 'GW-KIT' && $originalSubtotal > 0.0 && $totalAreaM2 > 0.0) {
        $all = gwOfferGetActiveOffers($pdo, $today);
        foreach ($all as $offer) {
            if (!gwOfferAppliesToProduct($offer, $productId, $categoryId, $sku)) {
                continue;
            }
            $serialized = gwOfferSerializeForClient($offer);
            $availableOffers[] = $serialized;
            $candDiscount = gwOfferCalculateItemDiscount($offer, $originalSubtotal, $totalAreaM2);
            if (gwOfferIsBetterChoice($candDiscount, $serialized, $bestDiscount, $bestOffer)) {
                $bestDiscount = $candDiscount;
                $bestOffer = $serialized;
            }
        }
    }

    $finalSubtotal = round(max(0.0, $originalSubtotal - $bestDiscount), 2);
    $effectiveRate = $totalAreaM2 > 0.0 ? round($finalSubtotal / $totalAreaM2, 2) : round($rate, 2);
    $effectiveUnit = $qty > 0 ? round($finalSubtotal / $qty, 2) : $finalSubtotal;

    return [
        'rate_per_m2'           => round($rate, 2),
        'area_per_unit_m2'      => round($areaPerUnit, 4),
        'quantity'              => $qty,
        'total_area_m2'         => $totalAreaM2,
        'original_subtotal'     => $originalSubtotal,
        'discount_amount'       => round($bestDiscount, 2),
        'final_subtotal'        => $finalSubtotal,
        'effective_rate_per_m2' => $effectiveRate,
        'effective_unit_price'  => $effectiveUnit,
        'applied_offer'         => $bestOffer,
        'available_offers'      => $availableOffers,
    ];
}

function gwOfferGetProductDisplaySummary(
    PDO $pdo,
    int $productId,
    int $categoryId,
    string $sku,
    float $unitPricePerM2,
    ?string $today = null
): array {
    $unitPrice = round(max(0.0, $unitPricePerM2), 2);
    $empty = [
        'has_offer'              => false,
        'has_immediate_discount' => false,
        'original_unit_price'    => $unitPrice,
        'discounted_unit_price'  => $unitPrice,
        'immediate_discount'     => 0.0,
        'badge_en'               => '',
        'badge_ar'               => '',
        'short_en'               => '',
        'short_ar'               => '',
        'condition_en'           => '',
        'condition_ar'           => '',
        'offer_id'               => 0,
        'offer_name'             => '',
        'min_area_m2'            => 0.0,
        'offer_count'            => 0,
    ];

    if (strtoupper(trim($sku)) === 'GW-KIT' || $unitPrice <= 0.0) {
        return $empty;
    }

    $offers = gwOfferGetActiveOffersForProduct($pdo, $productId, $categoryId, $sku, $today);
    if (empty($offers)) {
        return $empty;
    }

    $bestImmediate = null;
    $bestImmediateDisc = 0.0;
    foreach ($offers as $offer) {
        $d1 = gwOfferCalculateItemDiscount($offer, $unitPrice, 1.0);
        if (gwOfferIsBetterChoice($d1, $offer, $bestImmediateDisc, $bestImmediate)) {
            $bestImmediateDisc = $d1;
            $bestImmediate = $offer;
        }
    }

    if ($bestImmediate !== null && $bestImmediateDisc > 0.0) {
        $badge = $bestImmediate['badge'];
        return [
            'has_offer'              => true,
            'has_immediate_discount' => true,
            'original_unit_price'    => $unitPrice,
            'discounted_unit_price'  => round(max(0.0, $unitPrice - $bestImmediateDisc), 2),
            'immediate_discount'     => round($bestImmediateDisc, 2),
            'badge_en'               => $badge['pill_en'],
            'badge_ar'               => $badge['pill_ar'],
            'short_en'               => $badge['short_en'],
            'short_ar'               => $badge['short_ar'],
            'condition_en'           => $badge['condition_en'],
            'condition_ar'           => $badge['condition_ar'],
            'offer_id'               => (int)$bestImmediate['id'],
            'offer_name'             => (string)$bestImmediate['name'],
            'min_area_m2'            => (float)$bestImmediate['min_area_m2'],
            'offer_count'            => count($offers),
        ];
    }

    $primary = null;
    $bestRefDisc = -1.0;
    foreach ($offers as $offer) {
        $refArea = max(3.0, (float)$offer['min_area_m2']);
        $refSubtotal = round($unitPrice * $refArea, 2);
        $refDisc = gwOfferCalculateItemDiscount($offer, $refSubtotal, $refArea);
        if ($primary === null || $refDisc > $bestRefDisc + 0.005 || (abs($refDisc - $bestRefDisc) <= 0.005 && (float)$offer['min_area_m2'] < (float)$primary['min_area_m2'])) {
            $primary = $offer;
            $bestRefDisc = $refDisc;
        }
    }

    $badge = $primary['badge'];
    return [
        'has_offer'              => true,
        'has_immediate_discount' => false,
        'original_unit_price'    => $unitPrice,
        'discounted_unit_price'  => $unitPrice,
        'immediate_discount'     => 0.0,
        'badge_en'               => $badge['pill_en'],
        'badge_ar'               => $badge['pill_ar'],
        'short_en'               => $badge['short_en'],
        'short_ar'               => $badge['short_ar'],
        'condition_en'           => $badge['condition_en'],
        'condition_ar'           => $badge['condition_ar'],
        'offer_id'               => (int)$primary['id'],
        'offer_name'             => (string)$primary['name'],
        'min_area_m2'            => (float)$primary['min_area_m2'],
        'offer_count'            => count($offers),
    ];
}

function gwOfferGetCategoryDisplaySummary(PDO $pdo, int $categoryId, ?string $today = null): ?array
{
    if ($categoryId <= 0) {
        return null;
    }
    $all = gwOfferGetActiveOffers($pdo, $today);
    $matched = [];
    foreach ($all as $offer) {
        $scope = (string)$offer['scope_type'];
        if ($scope === 'selected_categories' && in_array($categoryId, $offer['category_ids'], true)) {
            $matched[] = ['priority' => 2, 'offer' => $offer];
        } elseif ($scope === 'all') {
            $matched[] = ['priority' => 1, 'offer' => $offer];
        }
    }
    if (empty($matched)) {
        return null;
    }
    usort($matched, static function (array $a, array $b): int {
        if ($a['priority'] !== $b['priority']) {
            return $b['priority'] <=> $a['priority'];
        }
        return (int)$b['offer']['id'] <=> (int)$a['offer']['id'];
    });
    return gwOfferSerializeForClient($matched[0]['offer']);
}

function gwOfferIncrementAppliedCounts(PDO $pdo, array $offerIds): void
{
    $cleanIds = [];
    foreach ($offerIds as $oid) {
        $id = (int)$oid;
        if ($id > 0) {
            $cleanIds[$id] = $id;
        }
    }
    if (empty($cleanIds)) {
        return;
    }
    $stmt = $pdo->prepare('UPDATE product_offers SET applied_count = applied_count + 1 WHERE id = ?');
    foreach ($cleanIds as $id) {
        $stmt->execute([$id]);
    }
}
