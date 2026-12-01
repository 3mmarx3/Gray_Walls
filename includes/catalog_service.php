<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/offer_service.php';

if (!function_exists('gwCatalogParseMulti')) {
    function gwCatalogParseMulti($raw): array
    {
        $out = [];
        if (is_array($raw)) {
            $parts = $raw;
        } else {
            $str = trim((string)$raw);
            if ($str === '') {
                return [];
            }
            $parts = explode(',', $str);
        }
        foreach ($parts as $p) {
            $v = strtolower(trim((string)$p));
            if ($v === '' || $v === 'all') {
                continue;
            }
            if (!in_array($v, $out, true)) {
                $out[] = $v;
            }
        }
        return $out;
    }
}

if (!function_exists('gwCatalogNormalizeSearch')) {
    function gwCatalogNormalizeSearch(string $q): string
    {
        $q = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $q);
        $q = preg_replace('/\s+/u', ' ', trim((string)$q));
        if (mb_strlen($q, 'UTF-8') > 120) {
            $q = mb_substr($q, 0, 120, 'UTF-8');
        }
        return $q;
    }
}

if (!function_exists('gwCatalogNormalizeArabic')) {
    function gwCatalogNormalizeArabic(string $s): string
    {
        $s = str_replace(['أ', 'إ', 'آ', 'ٱ'], 'ا', $s);
        $s = str_replace('ة', 'ه', $s);
        $s = str_replace('ى', 'ي', $s);
        $s = preg_replace('/[\x{064B}-\x{065F}\x{0670}]/u', '', $s);
        return (string)$s;
    }
}

if (!function_exists('gwCatalogEscapeLike')) {
    function gwCatalogEscapeLike(string $s): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $s);
    }
}

if (!function_exists('gwCatalogGetFacets')) {
    function gwCatalogGetFacets(PDO $pdo): array
    {
        $categories = $pdo->query("
            SELECT c.id, c.slug, c.name_en, c.name_ar, COUNT(p.id) AS prod_count
            FROM categories c
            INNER JOIN products p ON p.category_id = c.id AND p.is_active = 1
            WHERE c.is_active = 1
            GROUP BY c.id, c.slug, c.name_en, c.name_ar
            ORDER BY c.display_order ASC, c.id ASC
        ")->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $materials = $pdo->query("
            SELECT id, code, name_en, name_ar, tag_en, tag_ar, price_per_m2, old_price_per_m2
            FROM materials
            ORDER BY sort_order ASC, id ASC
        ")->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $stats = $pdo->query("
            SELECT
                COUNT(*) AS total_catalog,
                COALESCE(MIN(COALESCE(sale_price, base_price)), 250) AS min_price,
                COALESCE(MAX(COALESCE(sale_price, base_price)), 900) AS max_price,
                COALESCE(MAX(discount_pct), 0) AS max_discount
            FROM products
            WHERE is_active = 1
        ")->fetch(PDO::FETCH_ASSOC) ?: [];

        $minBound = max(0, (int)(floor(((float)($stats['min_price'] ?? 250)) / 50) * 50));
        $maxBound = max(900, (int)(ceil(((float)($stats['max_price'] ?? 900)) / 50) * 50));
        if ($minBound >= $maxBound) {
            $minBound = 0;
        }

        $colorRows = $pdo->query("
            SELECT DISTINCT LOWER(TRIM(color_key)) AS color_key
            FROM products
            WHERE is_active = 1 AND color_key IS NOT NULL AND TRIM(color_key) <> ''
        ")->fetchAll(PDO::FETCH_COLUMN) ?: [];

        return [
            'categories' => $categories,
            'materials' => $materials,
            'colors' => array_values($colorRows),
            'totalCatalog' => (int)($stats['total_catalog'] ?? 0),
            'minPriceBound' => $minBound,
            'maxPriceBound' => $maxBound,
            'maxDiscount' => (int)($stats['max_discount'] ?? 0),
        ];
    }
}

if (!function_exists('gwCatalogQuery')) {
    /**
     * Execute a parameterized database query for Products / Search filtering, sorting, and pagination.
     */
    function gwCatalogQuery(PDO $pdo, array $input, array $facets = null): array
    {
        if ($facets === null) {
            $facets = gwCatalogGetFacets($pdo);
        }

        $minBound = (int)$facets['minPriceBound'];
        $maxBound = (int)$facets['maxPriceBound'];
        $validMatCodes = [];
        foreach ($facets['materials'] as $m) {
            $validMatCodes[] = strtolower((string)$m['code']);
        }

        $q = gwCatalogNormalizeSearch((string)($input['q'] ?? ($input['search'] ?? '')));
        $cats = gwCatalogParseMulti($input['categories'] ?? ($input['category'] ?? ''));
        $rooms = gwCatalogParseMulti($input['rooms'] ?? ($input['room'] ?? ''));
        $colors = gwCatalogParseMulti($input['colors'] ?? ($input['color'] ?? ''));
        $materials = gwCatalogParseMulti($input['materials'] ?? ($input['material'] ?? ''));
        $saleOnly = !empty($input['sale']) && (string)$input['sale'] !== '0' && strtolower((string)$input['sale']) !== 'false';
        $newOnly = !empty($input['new']) && (string)$input['new'] !== '0' && strtolower((string)$input['new']) !== 'false';

        $minPriceRaw = isset($input['min_price']) && $input['min_price'] !== '' ? $input['min_price'] : null;
        $maxPriceRaw = isset($input['max_price']) && $input['max_price'] !== '' ? $input['max_price'] : null;

        $minPrice = $minBound;
        $maxPrice = $maxBound;
        $invalidFilter = false;

        if ($minPriceRaw !== null) {
            if (!is_numeric($minPriceRaw)) {
                $minPrice = $minBound;
            } else {
                $v = (int)floor((float)$minPriceRaw);
                if ($v < 0) {
                    $v = 0;
                }
                $minPrice = max($minBound, min($maxBound, $v));
            }
        }
        if ($maxPriceRaw !== null) {
            if (!is_numeric($maxPriceRaw)) {
                $maxPrice = $maxBound;
            } else {
                $v = (int)ceil((float)$maxPriceRaw);
                if ($v < 0) {
                    $invalidFilter = true;
                    $maxPrice = 0;
                } else {
                    $maxPrice = min($maxBound, $v);
                }
            }
        }
        if ($minPrice > $maxPrice) {
            $invalidFilter = true;
        }

        $allowedSorts = ['featured', 'relevance', 'price-asc', 'price-desc', 'discount', 'newest'];
        $sort = strtolower(trim((string)($input['sort'] ?? 'featured')));
        if (!in_array($sort, $allowedSorts, true)) {
            $sort = 'featured';
        }

        $perPage = isset($input['per_page']) && is_numeric($input['per_page']) ? (int)$input['per_page'] : 9;
        $perPage = max(1, min(48, $perPage));
        $page = isset($input['page']) && is_numeric($input['page']) ? (int)$input['page'] : 1;
        if ($page < 1) {
            $page = 1;
        }

        $where = ['p.is_active = 1'];
        $params = [];

        if ($invalidFilter) {
            $where[] = '1 = 0';
        }

        if (!empty($cats)) {
            $ph = implode(',', array_fill(0, count($cats), '?'));
            $where[] = "LOWER(c.slug) IN ({$ph})";
            foreach ($cats as $slug) {
                $params[] = $slug;
            }
        }

        if (!empty($colors)) {
            $ph = implode(',', array_fill(0, count($colors), '?'));
            $where[] = "LOWER(p.color_key) IN ({$ph})";
            foreach ($colors as $col) {
                $params[] = $col;
            }
        }

        if (!empty($rooms)) {
            $roomConds = [];
            foreach ($rooms as $rm) {
                $roomConds[] = "FIND_IN_SET(?, REPLACE(LOWER(COALESCE(p.rooms, '')), ' ', '')) > 0";
                $params[] = $rm;
            }
            $where[] = '(' . implode(' OR ', $roomConds) . ')';
        }

        if (!empty($materials)) {
            $matchedValidMats = array_values(array_intersect($materials, $validMatCodes));
            if (empty($matchedValidMats)) {
                // Unknown material code -> safely return 0 results
                $where[] = '1 = 0';
            } else {
                // All custom wallpaper murals (non-kit products) are printed to order on any selected European substrate.
                $where[] = "COALESCE(p.sku, '') <> 'GW-KIT'";
            }
        }

        if ($saleOnly) {
            $activeOffers = gwOfferGetActiveOffers($pdo);
            $saleOrParts = ['p.discount_pct > 0'];
            $hasAllOffer = false;
            $offerPids = [];
            $offerCids = [];
            foreach ($activeOffers as $ao) {
                $sc = (string)($ao['scope_type'] ?? '');
                if ($sc === 'all') {
                    $hasAllOffer = true;
                    break;
                }
                if ($sc === 'single_product' || $sc === 'selected_products') {
                    foreach (($ao['product_ids'] ?? []) as $opid) {
                        $offerPids[(int)$opid] = (int)$opid;
                    }
                } elseif ($sc === 'selected_categories') {
                    foreach (($ao['category_ids'] ?? []) as $ocid) {
                        $offerCids[(int)$ocid] = (int)$ocid;
                    }
                }
            }
            if ($hasAllOffer) {
                $saleOrParts[] = "UPPER(COALESCE(p.sku, '')) <> 'GW-KIT'";
            } else {
                if (!empty($offerPids)) {
                    $ph = implode(',', array_fill(0, count($offerPids), '?'));
                    $saleOrParts[] = "(p.id IN ({$ph}) AND UPPER(COALESCE(p.sku, '')) <> 'GW-KIT')";
                    foreach ($offerPids as $opid) {
                        $params[] = $opid;
                    }
                }
                if (!empty($offerCids)) {
                    $ph = implode(',', array_fill(0, count($offerCids), '?'));
                    $saleOrParts[] = "(p.category_id IN ({$ph}) AND UPPER(COALESCE(p.sku, '')) <> 'GW-KIT')";
                    foreach ($offerCids as $ocid) {
                        $params[] = $ocid;
                    }
                }
            }
            $where[] = '(' . implode(' OR ', $saleOrParts) . ')';
        }

        if ($newOnly) {
            $where[] = 'p.is_new = 1';
        }

        if ($minPrice > $minBound) {
            $where[] = 'COALESCE(p.sale_price, p.base_price) >= ?';
            $params[] = $minPrice;
        }

        if ($maxPrice < $maxBound) {
            $where[] = 'COALESCE(p.sale_price, p.base_price) <= ?';
            $params[] = $maxPrice;
        }

        $tokens = [];
        if ($q !== '') {
            $rawTokens = preg_split('/\s+/u', $q, -1, PREG_SPLIT_NO_EMPTY);
            if (is_array($rawTokens)) {
                $tokens = array_slice($rawTokens, 0, 8);
            }
            foreach ($tokens as $tok) {
                $like = '%' . gwCatalogEscapeLike($tok) . '%';
                $arNorm = gwCatalogNormalizeArabic($tok);
                $likeAr = '%' . gwCatalogEscapeLike($arNorm) . '%';

                $arColNorm = static function (string $col): string {
                    return "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE({$col}, ''), 'أ', 'ا'), 'إ', 'ا'), 'آ', 'ا'), 'ة', 'ه'), 'ى', 'ي')";
                };

                $tokParts = [
                    'p.name_en LIKE ?',
                    'p.name_ar LIKE ?',
                    $arColNorm('p.name_ar') . ' LIKE ?',
                    'p.short_desc_en LIKE ?',
                    'p.short_desc_ar LIKE ?',
                    $arColNorm('p.short_desc_ar') . ' LIKE ?',
                    'p.story_title_en LIKE ?',
                    'p.story_title_ar LIKE ?',
                    'p.story_desc_en LIKE ?',
                    'p.story_desc_ar LIKE ?',
                    'p.sku LIKE ?',
                    'p.slug LIKE ?',
                    'p.color_key LIKE ?',
                    'p.rooms LIKE ?',
                    'c.name_en LIKE ?',
                    'c.name_ar LIKE ?',
                    $arColNorm('c.name_ar') . ' LIKE ?',
                    'c.slug LIKE ?',
                    'EXISTS (SELECT 1 FROM product_colorways pc WHERE pc.product_id = p.id AND (pc.name_en LIKE ? OR pc.name_ar LIKE ?))',
                    "EXISTS (SELECT 1 FROM materials mt WHERE (mt.name_en LIKE ? OR mt.name_ar LIKE ? OR {$arColNorm('mt.name_ar')} LIKE ? OR mt.code LIKE ?) AND (COALESCE(p.sku, '') <> 'GW-KIT' OR p.story_desc_en LIKE CONCAT('%', mt.name_en, '%')))",
                ];

                $where[] = '(' . implode(' OR ', $tokParts) . ')';
                $params[] = $like;
                $params[] = $like;
                $params[] = $likeAr;
                $params[] = $like;
                $params[] = $like;
                $params[] = $likeAr;
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
                $params[] = $likeAr;
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
                $params[] = $likeAr;
                $params[] = $like;
            }
        }

        $whereSql = implode(' AND ', $where);

        $countSql = "
            SELECT COUNT(DISTINCT p.id)
            FROM products p
            INNER JOIN categories c ON c.id = p.category_id
            WHERE {$whereSql}
        ";
        $cntStmt = $pdo->prepare($countSql);
        foreach ($params as $idx => $val) {
            $cntStmt->bindValue($idx + 1, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $cntStmt->execute();
        $total = (int)$cntStmt->fetchColumn();

        $totalPages = max(1, (int)ceil($total / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        $orderParams = [];
        switch ($sort) {
            case 'price-asc':
                $orderSql = 'COALESCE(p.sale_price, p.base_price) ASC, p.id ASC';
                break;
            case 'price-desc':
                $orderSql = 'COALESCE(p.sale_price, p.base_price) DESC, p.id ASC';
                break;
            case 'discount':
                $orderSql = 'p.discount_pct DESC, COALESCE(p.sale_price, p.base_price) ASC, p.id ASC';
                break;
            case 'newest':
                $orderSql = 'p.is_new DESC, p.id DESC';
                break;
            default:
                if ($q !== '') {
                    $qLike = '%' . gwCatalogEscapeLike($q) . '%';
                    $qPrefix = gwCatalogEscapeLike($q) . '%';
                    $orderSql = '(CASE
                        WHEN p.name_en LIKE ? OR p.name_ar LIKE ? THEN 0
                        WHEN p.name_en LIKE ? OR p.name_ar LIKE ? THEN 1
                        WHEN c.name_en LIKE ? OR c.name_ar LIKE ? THEN 2
                        ELSE 3
                    END) ASC, p.is_featured DESC, p.id ASC';
                    $orderParams = [$qPrefix, $qPrefix, $qLike, $qLike, $qLike, $qLike];
                } else {
                    $orderSql = 'p.is_featured DESC, p.id ASC';
                }
                break;
        }

        $dataSql = "
            SELECT
                p.*,
                c.slug AS cat_slug,
                c.name_en AS cat_en,
                c.name_ar AS cat_ar,
                (SELECT pm.src FROM product_media pm WHERE pm.product_id = p.id AND pm.media_type = 'img' ORDER BY pm.sort_order ASC, pm.id ASC LIMIT 1) AS main_img,
                (SELECT pm.src FROM product_media pm WHERE pm.product_id = p.id AND pm.media_type = 'img' ORDER BY pm.sort_order ASC, pm.id ASC LIMIT 1 OFFSET 1) AS alt_media_img
            FROM products p
            INNER JOIN categories c ON c.id = p.category_id
            WHERE {$whereSql}
            ORDER BY {$orderSql}
            LIMIT ? OFFSET ?
        ";

        $stmt = $pdo->prepare($dataSql);
        $bindPos = 1;
        foreach ($params as $val) {
            $stmt->bindValue($bindPos++, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        foreach ($orderParams as $val) {
            $stmt->bindValue($bindPos++, $val, PDO::PARAM_STR);
        }
        $stmt->bindValue($bindPos++, $perPage, PDO::PARAM_INT);
        $stmt->bindValue($bindPos++, $offset, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $swatchesByProd = [];
        if ($rows) {
            $pids = array_map(static function ($r) {
                return (int)$r['id'];
            }, $rows);
            $in = implode(',', array_fill(0, count($pids), '?'));
            $swStmt = $pdo->prepare("SELECT product_id, swatch_hex FROM product_colorways WHERE product_id IN ({$in}) ORDER BY sort_order ASC, id ASC");
            $swStmt->execute($pids);
            foreach ($swStmt->fetchAll(PDO::FETCH_ASSOC) as $sr) {
                $swatchesByProd[(int)$sr['product_id']][] = (string)$sr['swatch_hex'];
            }
        }

        $selectedMatParam = (count($materials) === 1 && in_array($materials[0], $validMatCodes, true)) ? ('&material=' . rawurlencode($materials[0])) : '';
        $items = [];
        foreach ($rows as $r) {
            $pid = (int)$r['id'];
            $effectivePrice = (float)($r['sale_price'] ?: $r['base_price']);
            $price = (int)round($effectivePrice);
            $oldPrice = $r['old_price'] !== null && (float)$r['old_price'] > 0 ? (int)round((float)$r['old_price']) : null;
            $offerSummary = gwOfferGetProductDisplaySummary($pdo, $pid, (int)$r['category_id'], (string)($r['sku'] ?? ''), $effectivePrice);
            if (!empty($offerSummary['has_immediate_discount'])) {
                $discUnit = (int)round((float)$offerSummary['discounted_unit_price']);
                if ($discUnit < $price) {
                    if ($oldPrice === null || $oldPrice <= $price) {
                        $oldPrice = $price;
                    }
                    $price = $discUnit;
                }
            }
            $mainSrc = (string)(($r['main_img'] ?? '') ?: ($r['detail_img'] ?? ''));
            $altSrc = (string)(($r['alt_img'] ?? '') ?: (($r['alt_media_img'] ?? '') ?: $mainSrc));
            $roomsArr = array_values(array_filter(array_map('trim', explode(',', (string)($r['rooms'] ?? '')))));
            $sw = $swatchesByProd[$pid] ?? ['#6A5F4E', '#DCD6CB'];
            $productUrl = gwUrl('pages/product.php?slug=' . rawurlencode((string)$r['slug']) . '&id=' . $pid . $selectedMatParam);

            $items[] = [
                'id' => $pid,
                'sku' => (string)($r['sku'] ?? ''),
                'slug' => (string)$r['slug'],
                'url' => $productUrl,
                'nameEn' => (string)$r['name_en'],
                'nameAr' => (string)$r['name_ar'],
                'cat' => (string)$r['cat_slug'],
                'catEn' => (string)$r['cat_en'],
                'catAr' => (string)$r['cat_ar'],
                'rooms' => $roomsArr,
                'color' => (string)($r['color_key'] ?: 'sand'),
                'price' => $price,
                'oldPrice' => $oldPrice,
                'discount' => (int)($r['discount_pct'] ?? 0),
                'isNew' => !empty($r['is_new']),
                'offerHas' => !empty($offerSummary['has_offer']),
                'offerImmediate' => !empty($offerSummary['has_immediate_discount']),
                'offerBadgeEn' => (string)($offerSummary['badge_en'] ?? ''),
                'offerBadgeAr' => (string)($offerSummary['badge_ar'] ?? ''),
                'offerShortEn' => (string)($offerSummary['short_en'] ?? ''),
                'offerShortAr' => (string)($offerSummary['short_ar'] ?? ''),
                'offerCondEn' => (string)($offerSummary['condition_en'] ?? ''),
                'offerCondAr' => (string)($offerSummary['condition_ar'] ?? ''),
                'offerName' => (string)($offerSummary['offer_name'] ?? ''),
                'offerMinArea' => (float)($offerSummary['min_area_m2'] ?? 0.0),
                'img' => gwImgUrl($mainSrc, 800),
                'imgLg' => gwImgUrl($mainSrc, 1000),
                'thumb' => gwImgUrl($mainSrc, 160),
                'qvImg' => gwImgUrl($mainSrc, 1000),
                'alt' => gwImgUrl($altSrc, 800),
                'swatches' => $sw,
                'descEn' => (string)($r['short_desc_en'] ?? ''),
                'descAr' => (string)($r['short_desc_ar'] ?? ''),
            ];
        }

        return [
            'ok' => true,
            'items' => $items,
            'total' => $total,
            'page' => $page,
            'perPage' => $perPage,
            'totalPages' => $totalPages,
            'applied' => [
                'q' => $q,
                'categories' => $cats,
                'rooms' => $rooms,
                'colors' => $colors,
                'materials' => $materials,
                'sale' => $saleOnly,
                'new' => $newOnly,
                'minPrice' => $minPrice,
                'maxPrice' => $maxPrice,
                'sort' => $sort,
            ],
            'bounds' => [
                'minPrice' => $minBound,
                'maxPrice' => $maxBound,
                'totalCatalog' => (int)$facets['totalCatalog'],
                'maxDiscount' => (int)$facets['maxDiscount'],
            ],
        ];
    }
}
