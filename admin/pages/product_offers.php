<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/page_access.php';
require_once __DIR__ . '/../includes/csrf_helper.php';
require_once dirname(__DIR__, 2) . '/includes/offer_service.php';

pommy_require_page_access($pdo, 'manage_offers');

function gwAdminOfferEsc(?string $v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function gwAdminOfferValidDate(string $val): ?string
{
    $v = trim($val);
    if ($v === '') {
        return null;
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
        return '';
    }
    $parts = explode('-', $v);
    if (!checkdate((int)$parts[1], (int)$parts[2], (int)$parts[0])) {
        return '';
    }
    return $v;
}

function gwAdminOfferSetFlash(string $type, string $msg): void
{
    $_SESSION['gw_offers_flash'] = ['type' => $type, 'message' => $msg];
}

function gwAdminOfferReadFlash(): ?array
{
    if (empty($_SESSION['gw_offers_flash']) || !is_array($_SESSION['gw_offers_flash'])) {
        return null;
    }
    $flash = $_SESSION['gw_offers_flash'];
    unset($_SESSION['gw_offers_flash']);
    return $flash;
}

$productsStmt = $pdo->query("
    SELECT p.id, p.sku, p.name_en, p.name_ar, p.base_price, p.is_active,
           c.name_en AS category_name
    FROM products p
    LEFT JOIN categories c ON c.id = p.category_id
    WHERE UPPER(COALESCE(p.sku, '')) <> 'GW-KIT'
    ORDER BY p.is_active DESC, p.name_en ASC, p.id ASC
");
$allProducts = $productsStmt->fetchAll(PDO::FETCH_ASSOC);
$validProductIds = [];
$productsById = [];
foreach ($allProducts as $pr) {
    $pid = (int)$pr['id'];
    $validProductIds[$pid] = true;
    $productsById[$pid] = $pr;
}

$categoriesStmt = $pdo->query("
    SELECT c.id, c.slug, c.name_en, c.name_ar, c.is_active,
           COUNT(p.id) AS product_count
    FROM categories c
    LEFT JOIN products p ON p.category_id = c.id AND UPPER(COALESCE(p.sku, '')) <> 'GW-KIT'
    GROUP BY c.id
    ORDER BY c.sort_order ASC, c.name_en ASC
");
$allCategories = $categoriesStmt->fetchAll(PDO::FETCH_ASSOC);
$validCategoryIds = [];
$categoriesById = [];
foreach ($allCategories as $cr) {
    $cid = (int)$cr['id'];
    $validCategoryIds[$cid] = true;
    $categoriesById[$cid] = $cr;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    pommy_require_csrf('POST');
    $action = (string)($_POST['offer_action'] ?? '');

    if ($action === 'add_offer' || $action === 'update_offer') {
        $offerId = (int)($_POST['offer_id'] ?? 0);
        $name = trim((string)($_POST['name'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));
        $scopeType = (string)($_POST['scope_type'] ?? 'all');
        $discountType = (string)($_POST['discount_type'] ?? 'percentage');
        $rawDiscountVal = trim((string)($_POST['discount_value'] ?? ''));
        $rawMinArea = trim((string)($_POST['min_area_m2'] ?? '0'));
        $rawMinOrder = trim((string)($_POST['min_order_amount'] ?? '0'));
        $rawMaxCap = trim((string)($_POST['max_discount_amount'] ?? ''));
        $startDate = gwAdminOfferValidDate((string)($_POST['start_date'] ?? ''));
        $endDate = gwAdminOfferValidDate((string)($_POST['end_date'] ?? ''));
        $isActive = isset($_POST['is_active']) && (string)$_POST['is_active'] === '1' ? 1 : 0;

        $errors = [];
        if ($action === 'update_offer' && $offerId <= 0) {
            $errors[] = 'Invalid offer ID.';
        }
        if ($name === '' || mb_strlen($name) > 180) {
            $errors[] = 'Offer name is required (up to 180 characters).';
        }
        if (!in_array($scopeType, ['all', 'single_product', 'selected_products', 'selected_categories'], true)) {
            $errors[] = 'Invalid offer scope.';
        }
        if (!in_array($discountType, ['percentage', 'fixed'], true)) {
            $errors[] = 'Invalid discount type.';
        }
        if ($rawDiscountVal === '' || !is_numeric($rawDiscountVal)) {
            $errors[] = 'Discount value must be a valid number.';
        }
        $discountValue = (float)$rawDiscountVal;
        if ($discountValue <= 0.0) {
            $errors[] = 'Discount value must be greater than zero.';
        }
        if ($discountType === 'percentage' && $discountValue > 100.0) {
            $errors[] = 'Percentage discount cannot exceed 100%.';
        }
        if ($rawMinArea !== '' && !is_numeric($rawMinArea)) {
            $errors[] = 'Minimum required area (m²) must be a valid number.';
        }
        $minArea = $rawMinArea === '' ? 0.0 : (float)$rawMinArea;
        if ($minArea < 0.0) {
            $errors[] = 'Minimum required area (m²) cannot be negative.';
        }
        if ($rawMinOrder !== '' && !is_numeric($rawMinOrder)) {
            $errors[] = 'Minimum order value must be a valid number.';
        }
        $minOrder = $rawMinOrder === '' ? 0.0 : (float)$rawMinOrder;
        if ($minOrder < 0.0) {
            $errors[] = 'Minimum order value cannot be negative.';
        }
        $maxCap = null;
        if ($rawMaxCap !== '') {
            if (!is_numeric($rawMaxCap) || (float)$rawMaxCap <= 0.0) {
                $errors[] = 'Maximum discount cap must be greater than zero when provided.';
            } else {
                $maxCap = round((float)$rawMaxCap, 2);
            }
        }
        if ($startDate === '') {
            $errors[] = 'Invalid start date format.';
        }
        if ($endDate === '') {
            $errors[] = 'Invalid expiry date format.';
        }
        if ($startDate !== null && $startDate !== '' && $endDate !== null && $endDate !== '' && $endDate < $startDate) {
            $errors[] = 'Expiry date must be on or after the start date.';
        }

        $targetProductIds = [];
        $targetCategoryIds = [];
        if ($scopeType === 'single_product') {
            $singlePid = (int)($_POST['single_product_id'] ?? 0);
            if ($singlePid > 0 && isset($validProductIds[$singlePid])) {
                $targetProductIds = [$singlePid];
            } else {
                $errors[] = 'Please select a valid target product.';
            }
        } elseif ($scopeType === 'selected_products') {
            $rawPids = $_POST['product_ids'] ?? [];
            if (is_array($rawPids)) {
                foreach ($rawPids as $rp) {
                    $pid = (int)$rp;
                    if ($pid > 0 && isset($validProductIds[$pid])) {
                        $targetProductIds[$pid] = $pid;
                    }
                }
            }
            $targetProductIds = array_values($targetProductIds);
            if (empty($targetProductIds)) {
                $errors[] = 'Please select at least one product for this offer.';
            }
        } elseif ($scopeType === 'selected_categories') {
            $rawCids = $_POST['category_ids'] ?? [];
            if (is_array($rawCids)) {
                foreach ($rawCids as $rc) {
                    $cid = (int)$rc;
                    if ($cid > 0 && isset($validCategoryIds[$cid])) {
                        $targetCategoryIds[$cid] = $cid;
                    }
                }
            }
            $targetCategoryIds = array_values($targetCategoryIds);
            if (empty($targetCategoryIds)) {
                $errors[] = 'Please select at least one category for this offer.';
            }
        }

        if (!empty($errors)) {
            gwAdminOfferSetFlash('error', implode(' ', $errors));
            header('Location: product_offers.php');
            exit;
        }

        try {
            $pdo->beginTransaction();
            if ($action === 'add_offer') {
                $ins = $pdo->prepare("
                    INSERT INTO product_offers
                        (name, description, scope_type, discount_type, discount_value, min_area_m2, max_discount_amount, min_order_amount, start_date, end_date, is_active)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $ins->execute([
                    $name,
                    $description !== '' ? $description : null,
                    $scopeType,
                    $discountType,
                    round($discountValue, 2),
                    round($minArea, 2),
                    $maxCap,
                    round($minOrder, 2),
                    $startDate,
                    $endDate,
                    $isActive,
                ]);
                $offerId = (int)$pdo->lastInsertId();
            } else {
                $chk = $pdo->prepare('SELECT id FROM product_offers WHERE id = ? LIMIT 1');
                $chk->execute([$offerId]);
                if (!$chk->fetch(PDO::FETCH_ASSOC)) {
                    throw new RuntimeException('Offer not found.');
                }
                $upd = $pdo->prepare("
                    UPDATE product_offers
                    SET name = ?, description = ?, scope_type = ?, discount_type = ?, discount_value = ?,
                        min_area_m2 = ?, max_discount_amount = ?, min_order_amount = ?,
                        start_date = ?, end_date = ?, is_active = ?
                    WHERE id = ?
                ");
                $upd->execute([
                    $name,
                    $description !== '' ? $description : null,
                    $scopeType,
                    $discountType,
                    round($discountValue, 2),
                    round($minArea, 2),
                    $maxCap,
                    round($minOrder, 2),
                    $startDate,
                    $endDate,
                    $isActive,
                    $offerId,
                ]);
                $pdo->prepare('DELETE FROM product_offer_products WHERE offer_id = ?')->execute([$offerId]);
                $pdo->prepare('DELETE FROM product_offer_categories WHERE offer_id = ?')->execute([$offerId]);
            }

            if (!empty($targetProductIds)) {
                $insP = $pdo->prepare('INSERT INTO product_offer_products (offer_id, product_id) VALUES (?, ?)');
                foreach ($targetProductIds as $pid) {
                    $insP->execute([$offerId, $pid]);
                }
            }
            if (!empty($targetCategoryIds)) {
                $insC = $pdo->prepare('INSERT INTO product_offer_categories (offer_id, category_id) VALUES (?, ?)');
                foreach ($targetCategoryIds as $cid) {
                    $insC->execute([$offerId, $cid]);
                }
            }

            $pdo->commit();
            gwOfferResetCache();
            gwAdminOfferSetFlash('success', $action === 'add_offer' ? 'Offer created successfully.' : 'Offer updated successfully.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            gwAdminOfferSetFlash('error', 'Failed to save offer: ' . $e->getMessage());
        }

        header('Location: product_offers.php');
        exit;
    }

    if ($action === 'toggle_offer') {
        $offerId = (int)($_POST['offer_id'] ?? 0);
        if ($offerId > 0) {
            $stmt = $pdo->prepare('UPDATE product_offers SET is_active = IF(is_active = 1, 0, 1) WHERE id = ?');
            $stmt->execute([$offerId]);
            gwOfferResetCache();
            gwAdminOfferSetFlash('success', 'Offer status updated.');
        }
        header('Location: product_offers.php');
        exit;
    }

    if ($action === 'delete_offer') {
        $offerId = (int)($_POST['offer_id'] ?? 0);
        if ($offerId > 0) {
            $stmt = $pdo->prepare('DELETE FROM product_offers WHERE id = ?');
            $stmt->execute([$offerId]);
            gwOfferResetCache();
            gwAdminOfferSetFlash('success', 'Offer deleted successfully.');
        }
        header('Location: product_offers.php');
        exit;
    }

    header('Location: product_offers.php');
    exit;
}

$flash = gwAdminOfferReadFlash();
$today = date('Y-m-d');

$offersRows = $pdo->query('SELECT * FROM product_offers ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC);
$prodMap = [];
foreach ($pdo->query('SELECT offer_id, product_id FROM product_offer_products')->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $prodMap[(int)$r['offer_id']][] = (int)$r['product_id'];
}
$catMap = [];
foreach ($pdo->query('SELECT offer_id, category_id FROM product_offer_categories')->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $catMap[(int)$r['offer_id']][] = (int)$r['category_id'];
}

$offers = [];
$kpiTotal = 0;
$kpiLive = 0;
$kpiScheduled = 0;
$kpiInactiveOrExpired = 0;
$kpiApplied = 0;

foreach ($offersRows as $row) {
    $oid = (int)$row['id'];
    $row['id'] = $oid;
    $row['discount_value'] = (float)$row['discount_value'];
    $row['min_area_m2'] = (float)$row['min_area_m2'];
    $row['min_order_amount'] = (float)$row['min_order_amount'];
    $row['max_discount_amount'] = ($row['max_discount_amount'] !== null && $row['max_discount_amount'] !== '') ? (float)$row['max_discount_amount'] : null;
    $row['is_active'] = (int)$row['is_active'];
    $row['applied_count'] = (int)$row['applied_count'];
    $row['product_ids'] = $prodMap[$oid] ?? [];
    $row['category_ids'] = $catMap[$oid] ?? [];
    $row['status'] = gwOfferComputeStatus($row, $today);
    $row['badge'] = gwOfferFormatBadge($row);

    $kpiTotal++;
    $kpiApplied += $row['applied_count'];
    if ($row['status'] === 'live') {
        $kpiLive++;
    } elseif ($row['status'] === 'scheduled') {
        $kpiScheduled++;
    } else {
        $kpiInactiveOrExpired++;
    }
    $offers[] = $row;
}

$filterQ = trim((string)($_GET['q'] ?? ''));
$filterStatus = (string)($_GET['status'] ?? 'all');
$filterScope = (string)($_GET['scope'] ?? 'any');

$filteredOffers = array_values(array_filter($offers, static function (array $o) use ($filterQ, $filterStatus, $filterScope): bool {
    if ($filterStatus !== 'all' && $o['status'] !== $filterStatus) {
        return false;
    }
    if ($filterScope !== 'any' && $o['scope_type'] !== $filterScope) {
        return false;
    }
    if ($filterQ !== '') {
        $hay = strtolower($o['name'] . ' ' . (string)($o['description'] ?? '') . ' ' . $o['badge']['pill_en']);
        if (strpos($hay, strtolower($filterQ)) === false) {
            return false;
        }
    }
    return true;
}));

$scopeLabels = [
    'all'                 => 'All Wallpaper Products',
    'single_product'      => 'Single Product',
    'selected_products'   => 'Selected Products',
    'selected_categories' => 'Selected Categories',
];

$header_title = 'Product Offers';
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Product Offers — Gray Walls Admin</title>
    <link rel="icon" href="../../logo/gray-walls-G-charcoal.png">
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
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
        }
    </script>
    <style>
        body { font-family: 'Cairo', sans-serif; }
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
            padding: 0 0.9rem;
            font-size: 0.875rem;
            font-weight: 600;
            color: #111;
            outline: none;
            transition: border-color .15s, background .15s;
            font-family: 'Cairo', sans-serif;
        }
        .field-textarea {
            width: 100%;
            border: 1px solid #e5e7eb;
            background: #f9f9f9;
            padding: 0.7rem 0.9rem;
            font-size: 0.875rem;
            font-weight: 600;
            color: #111;
            outline: none;
            transition: border-color .15s, background .15s;
            font-family: 'Cairo', sans-serif;
        }
        .field-input:focus, .field-textarea:focus { border-color: #111; background: #fff; }
    </style>
</head>
<body class="bg-[#f5f3ef] text-black overflow-hidden flex h-screen">

<?php if (is_file(__DIR__ . '/../includes/aside.php')) { include __DIR__ . '/../includes/aside.php'; } ?>
<div id="sidebarOverlay" class="hidden fixed inset-0 bg-black/60 z-40 md:hidden"></div>

<div id="offerModal" class="hidden fixed inset-0 z-[99999] flex items-center justify-center p-4">
    <div class="absolute inset-0 bg-black/50" onclick="closeOfferModal()"></div>
    <div class="relative w-full max-w-2xl bg-white p-7 md:p-8 z-10 max-h-[92vh] overflow-y-auto custom-scrollbar">
        <div class="mb-6 flex items-center justify-between border-b border-gray-100 pb-5">
            <div>
                <p id="offerModalEyebrow" class="text-[10px] tracking-[2px] text-gray-400 font-bold uppercase mb-1">Square-Meter Offer</p>
                <h4 id="offerModalTitle" class="font-display text-2xl font-black text-black">Create Product Offer</h4>
            </div>
            <button type="button" onclick="closeOfferModal()" class="w-8 h-8 flex items-center justify-center border border-gray-200 text-gray-400 hover:border-black hover:text-black transition-all cursor-pointer" aria-label="Close modal">
                <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
            </button>
        </div>

        <form method="POST" action="product_offers.php" id="offerForm" class="space-y-5">
            <?= pommy_csrf_input() ?>
            <input type="hidden" name="offer_action" id="f_action" value="add_offer">
            <input type="hidden" name="offer_id" id="f_id" value="0">

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="md:col-span-2">
                    <label class="field-label" for="f_name">Offer Name *</label>
                    <input type="text" name="name" id="f_name" required maxlength="180" class="field-input" placeholder="e.g., 10% Off 3+ m² Wallpapers">
                </div>
                <div>
                    <label class="field-label" for="f_active">Status</label>
                    <select name="is_active" id="f_active" class="field-input">
                        <option value="1">Active</option>
                        <option value="0">Inactive</option>
                    </select>
                </div>
            </div>

            <div>
                <label class="field-label" for="f_description">Description (Optional)</label>
                <textarea name="description" id="f_description" rows="2" class="field-textarea" placeholder="Shown on product detail pages and custom designer (e.g., Automatic discount when ordering 3 square meters or more)"></textarea>
            </div>

            <div class="border border-gray-200 bg-[#faf9f7] p-4 space-y-4">
                <div>
                    <label class="field-label" for="f_scope">Target Scope *</label>
                    <select name="scope_type" id="f_scope" class="field-input bg-white" onchange="syncOfferScopeUi()">
                        <option value="all">All Wallpaper Products</option>
                        <option value="single_product">Single Specific Product</option>
                        <option value="selected_products">Multiple Selected Products</option>
                        <option value="selected_categories">Selected Product Categories</option>
                    </select>
                </div>

                <div id="scopeAllNote" class="text-xs font-semibold text-gray-600 bg-white border border-gray-200 px-3.5 py-2.5">
                    Applies automatically to every active wallpaper product priced per m² (excludes fixed-price sample kits).
                </div>

                <div id="scopeSingleBox" class="hidden">
                    <label class="field-label" for="f_single_product">Select Product *</label>
                    <select name="single_product_id" id="f_single_product" class="field-input bg-white">
                        <option value="">— Choose a product —</option>
                        <?php foreach ($allProducts as $pr): ?>
                        <option value="<?= (int)$pr['id'] ?>">
                            <?= gwAdminOfferEsc($pr['name_en']) ?> (<?= gwAdminOfferEsc($pr['sku']) ?> · <?= number_format((float)$pr['base_price'], 0) ?> EGP/m²)
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div id="scopeMultiProductsBox" class="hidden space-y-2.5">
                    <div class="flex items-center justify-between gap-2">
                        <label class="field-label mb-0">Select Products * (<span id="selectedProductsCount">0</span> selected)</label>
                        <input type="text" id="productSearchFilter" class="h-8 px-2.5 text-xs border border-gray-200 bg-white outline-none focus:border-black" placeholder="Filter products..." oninput="filterProductCheckboxes(this.value)">
                    </div>
                    <div id="productCheckboxesList" class="max-h-44 overflow-y-auto custom-scrollbar border border-gray-200 bg-white divide-y divide-gray-100">
                        <?php foreach ($allProducts as $pr): ?>
                        <label class="product-chk-row flex items-center justify-between gap-3 px-3 py-2 text-xs font-semibold hover:bg-gray-50 cursor-pointer" data-search="<?= gwAdminOfferEsc(strtolower($pr['name_en'] . ' ' . $pr['sku'] . ' ' . ($pr['category_name'] ?? ''))) ?>">
                            <span class="flex items-center gap-2.5 min-w-0">
                                <input type="checkbox" name="product_ids[]" value="<?= (int)$pr['id'] ?>" class="w-4 h-4 accent-black offer-prod-chk" onchange="updateSelectedCounts()">
                                <span class="truncate text-black"><?= gwAdminOfferEsc($pr['name_en']) ?></span>
                                <span class="text-[10px] text-gray-400 font-mono shrink-0"><?= gwAdminOfferEsc($pr['sku']) ?></span>
                            </span>
                            <span class="text-[11px] font-bold text-gray-600 shrink-0"><?= number_format((float)$pr['base_price'], 0) ?> EGP/m²</span>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div id="scopeCategoriesBox" class="hidden space-y-2.5">
                    <label class="field-label mb-0">Select Categories * (<span id="selectedCategoriesCount">0</span> selected)</label>
                    <div class="max-h-44 overflow-y-auto custom-scrollbar border border-gray-200 bg-white divide-y divide-gray-100">
                        <?php foreach ($allCategories as $cr): ?>
                        <label class="flex items-center justify-between gap-3 px-3 py-2 text-xs font-semibold hover:bg-gray-50 cursor-pointer">
                            <span class="flex items-center gap-2.5 min-w-0">
                                <input type="checkbox" name="category_ids[]" value="<?= (int)$cr['id'] ?>" class="w-4 h-4 accent-black offer-cat-chk" onchange="updateSelectedCounts()">
                                <span class="truncate text-black"><?= gwAdminOfferEsc($cr['name_en']) ?></span>
                            </span>
                            <span class="text-[11px] font-bold text-gray-500 shrink-0"><?= (int)$cr['product_count'] ?> products</span>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="field-label" for="f_discount_type">Discount Type *</label>
                    <select name="discount_type" id="f_discount_type" class="field-input" onchange="updateOfferPreview()">
                        <option value="percentage">Percentage Discount (%)</option>
                        <option value="fixed">Fixed Discount (EGP)</option>
                    </select>
                </div>
                <div>
                    <label class="field-label" for="f_discount_value">Discount Value *</label>
                    <input type="number" step="0.01" min="0.01" name="discount_value" id="f_discount_value" required class="field-input" placeholder="e.g., 10" oninput="updateOfferPreview()">
                </div>
                <div>
                    <label class="field-label" for="f_min_area">Minimum Required Area (m²)</label>
                    <input type="number" step="0.01" min="0" name="min_area_m2" id="f_min_area" value="0" class="field-input" placeholder="e.g., 3.00 (0 = any area)" oninput="updateOfferPreview()">
                </div>
                <div>
                    <label class="field-label" for="f_max_cap">Max Discount Cap (EGP, Optional)</label>
                    <input type="number" step="0.01" min="0.01" name="max_discount_amount" id="f_max_cap" class="field-input" placeholder="Leave blank for no cap" oninput="updateOfferPreview()">
                </div>
                <div>
                    <label class="field-label" for="f_min_order">Min Eligible Subtotal (EGP, Optional)</label>
                    <input type="number" step="0.01" min="0" name="min_order_amount" id="f_min_order" value="0" class="field-input" placeholder="0.00" oninput="updateOfferPreview()">
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="field-label" for="f_start_date">Start Date</label>
                        <input type="date" name="start_date" id="f_start_date" class="field-input">
                    </div>
                    <div>
                        <label class="field-label" for="f_end_date">Expiry Date</label>
                        <input type="date" name="end_date" id="f_end_date" class="field-input">
                    </div>
                </div>
            </div>

            <div class="border border-gray-200 bg-black text-white p-4">
                <p class="text-[10px] tracking-[2px] text-gray-400 font-bold uppercase mb-1">Live Square-Meter Calculation Preview</p>
                <p id="offerLivePreview" class="text-xs font-semibold text-gray-200 leading-relaxed">Enter a discount value to preview how this offer calculates on a 690 EGP/m² wall.</p>
            </div>

            <div class="flex items-center justify-end gap-3 pt-3 border-t border-gray-100">
                <button type="button" onclick="closeOfferModal()" class="px-5 py-2.5 border border-gray-200 text-xs tracking-[1px] font-bold text-gray-600 uppercase hover:border-black hover:text-black transition-all cursor-pointer">
                    Cancel
                </button>
                <button type="submit" id="offerSubmitBtn" class="px-6 py-2.5 bg-black text-white text-xs tracking-[1px] font-bold uppercase hover:bg-gray-800 transition-colors cursor-pointer">
                    Save Offer
                </button>
            </div>
        </form>
    </div>
</div>

<div class="flex-1 flex flex-col h-full overflow-hidden">
    <?php if (is_file(__DIR__ . '/../includes/header.php')) { include __DIR__ . '/../includes/header.php'; } ?>

    <main class="flex-1 overflow-y-auto p-6 md:p-8 space-y-6 custom-scrollbar">

        <?php if ($flash): ?>
        <div class="px-5 py-3.5 border text-sm font-bold flex items-center justify-between <?= $flash['type'] === 'success' ? 'bg-green-50 border-green-200 text-green-800' : 'bg-red-50 border-red-200 text-red-700' ?>">
            <span><?= gwAdminOfferEsc($flash['message']) ?></span>
            <button type="button" onclick="this.parentElement.remove()" class="text-xs uppercase font-black tracking-wider opacity-70 hover:opacity-100">Dismiss</button>
        </div>
        <?php endif; ?>

        <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
            <div>
                <p class="text-[10px] tracking-[2.5px] text-gray-400 font-bold uppercase mb-1">Square-Meter Promotions</p>
                <h1 class="font-display text-3xl font-black text-black">Product Offers</h1>
                <p class="text-xs text-gray-500 font-semibold mt-1">Manage dynamic m² discounts for all wallpapers, specific designs, or categories. Best eligible offer applies automatically without stacking.</p>
            </div>
            <button type="button" onclick="openCreateOfferModal()" class="inline-flex items-center justify-center gap-2 px-5 py-3 bg-black text-white text-xs tracking-[1.5px] font-bold uppercase hover:bg-gray-800 transition-colors cursor-pointer shrink-0">
                <i class="bi bi-plus-lg"></i>
                Create New Offer
            </button>
        </div>

        <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
            <div class="bg-white border border-gray-200 p-5">
                <p class="text-[10px] tracking-[2px] text-gray-400 font-bold uppercase">Total Offers</p>
                <p class="font-display text-3xl font-black text-black mt-2"><?= $kpiTotal ?></p>
            </div>
            <div class="bg-white border border-gray-200 p-5">
                <p class="text-[10px] tracking-[2px] text-green-600 font-bold uppercase">Live Now</p>
                <p class="font-display text-3xl font-black text-green-700 mt-2"><?= $kpiLive ?></p>
            </div>
            <div class="bg-white border border-gray-200 p-5">
                <p class="text-[10px] tracking-[2px] text-blue-600 font-bold uppercase">Scheduled</p>
                <p class="font-display text-3xl font-black text-blue-700 mt-2"><?= $kpiScheduled ?></p>
            </div>
            <div class="bg-white border border-gray-200 p-5">
                <p class="text-[10px] tracking-[2px] text-gray-400 font-bold uppercase">Inactive / Expired</p>
                <p class="font-display text-3xl font-black text-gray-700 mt-2"><?= $kpiInactiveOrExpired ?></p>
            </div>
            <div class="bg-white border border-gray-200 p-5 col-span-2 lg:col-span-1">
                <p class="text-[10px] tracking-[2px] text-gray-400 font-bold uppercase">Orders Applied</p>
                <p class="font-display text-3xl font-black text-black mt-2"><?= $kpiApplied ?></p>
            </div>
        </div>

        <form method="GET" action="product_offers.php" class="bg-white border border-gray-200 p-4 flex flex-col md:flex-row items-stretch md:items-center gap-3">
            <input type="text" name="q" value="<?= gwAdminOfferEsc($filterQ) ?>" class="field-input flex-1" placeholder="Search offers by name or condition...">
            <select name="status" class="field-input md:w-44">
                <option value="all" <?= $filterStatus === 'all' ? 'selected' : '' ?>>All Statuses</option>
                <option value="live" <?= $filterStatus === 'live' ? 'selected' : '' ?>>Live Now</option>
                <option value="scheduled" <?= $filterStatus === 'scheduled' ? 'selected' : '' ?>>Scheduled</option>
                <option value="expired" <?= $filterStatus === 'expired' ? 'selected' : '' ?>>Expired</option>
                <option value="inactive" <?= $filterStatus === 'inactive' ? 'selected' : '' ?>>Inactive</option>
            </select>
            <select name="scope" class="field-input md:w-52">
                <option value="any" <?= $filterScope === 'any' ? 'selected' : '' ?>>All Scopes</option>
                <option value="all" <?= $filterScope === 'all' ? 'selected' : '' ?>>All Wallpaper Products</option>
                <option value="single_product" <?= $filterScope === 'single_product' ? 'selected' : '' ?>>Single Product</option>
                <option value="selected_products" <?= $filterScope === 'selected_products' ? 'selected' : '' ?>>Selected Products</option>
                <option value="selected_categories" <?= $filterScope === 'selected_categories' ? 'selected' : '' ?>>Selected Categories</option>
            </select>
            <button type="submit" class="px-5 h-[44px] bg-black text-white text-xs tracking-[1.2px] font-bold uppercase hover:bg-gray-800 transition-colors cursor-pointer">Filter</button>
            <?php if ($filterQ !== '' || $filterStatus !== 'all' || $filterScope !== 'any'): ?>
            <a href="product_offers.php" class="px-4 h-[44px] inline-flex items-center justify-center border border-gray-200 text-xs font-bold uppercase text-gray-600 hover:border-black hover:text-black">Reset</a>
            <?php endif; ?>
        </form>

        <div class="bg-white border border-gray-200 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
                <h2 class="font-display text-lg font-black text-black">Configured Offers (<?= count($filteredOffers) ?>)</h2>
                <span class="text-[11px] font-bold text-gray-400 uppercase tracking-wider">Priority: Highest Valid Discount · Non-Stacking</span>
            </div>

            <div class="overflow-x-auto custom-scrollbar">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="border-b border-gray-200 bg-[#faf9f7] text-[10px] tracking-[1.5px] font-black text-gray-500 uppercase">
                            <th class="py-3.5 px-5">Offer</th>
                            <th class="py-3.5 px-4">Scope &amp; Targets</th>
                            <th class="py-3.5 px-4">Discount</th>
                            <th class="py-3.5 px-4">Conditions (m² / EGP)</th>
                            <th class="py-3.5 px-4">Schedule</th>
                            <th class="py-3.5 px-4">Status</th>
                            <th class="py-3.5 px-5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 text-sm">
                        <?php if (empty($filteredOffers)): ?>
                        <tr>
                            <td colspan="7" class="py-12 px-6 text-center">
                                <p class="font-bold text-black text-base mb-1">No product offers configured yet.</p>
                                <p class="text-xs text-gray-500 mb-4">Create your first square-meter discount (for example: 10% off when ordering 3+ m²).</p>
                                <button type="button" onclick="openCreateOfferModal()" class="px-5 py-2.5 bg-black text-white text-xs tracking-[1.2px] font-bold uppercase hover:bg-gray-800 transition-colors cursor-pointer">
                                    Create Offer
                                </button>
                            </td>
                        </tr>
                        <?php else: ?>
                        <?php foreach ($filteredOffers as $offer): ?>
                        <?php
                            $targetSummary = '';
                            if ($offer['scope_type'] === 'all') {
                                $targetSummary = 'All wallpaper designs';
                            } elseif ($offer['scope_type'] === 'single_product' || $offer['scope_type'] === 'selected_products') {
                                $names = [];
                                foreach ($offer['product_ids'] as $pid) {
                                    if (isset($productsById[$pid])) {
                                        $names[] = $productsById[$pid]['name_en'];
                                    }
                                }
                                if (count($names) <= 2) {
                                    $targetSummary = implode(', ', $names);
                                } else {
                                    $targetSummary = implode(', ', array_slice($names, 0, 2)) . ' +' . (count($names) - 2) . ' more';
                                }
                            } elseif ($offer['scope_type'] === 'selected_categories') {
                                $names = [];
                                foreach ($offer['category_ids'] as $cid) {
                                    if (isset($categoriesById[$cid])) {
                                        $names[] = $categoriesById[$cid]['name_en'];
                                    }
                                }
                                $targetSummary = implode(', ', $names);
                            }

                            $statusClasses = [
                                'live'      => 'bg-green-50 text-green-700 border-green-200',
                                'scheduled' => 'bg-blue-50 text-blue-700 border-blue-200',
                                'expired'   => 'bg-red-50 text-red-700 border-red-200',
                                'inactive'  => 'bg-gray-100 text-gray-600 border-gray-200',
                            ];
                            $statusLabels = [
                                'live'      => 'Live',
                                'scheduled' => 'Scheduled',
                                'expired'   => 'Expired',
                                'inactive'  => 'Inactive',
                            ];
                            $stClass = $statusClasses[$offer['status']] ?? $statusClasses['inactive'];
                            $stLabel = $statusLabels[$offer['status']] ?? 'Inactive';
                            $editPayload = json_encode([
                                'id'                  => $offer['id'],
                                'name'                => $offer['name'],
                                'description'         => (string)($offer['description'] ?? ''),
                                'scope_type'          => $offer['scope_type'],
                                'discount_type'       => $offer['discount_type'],
                                'discount_value'      => $offer['discount_value'],
                                'min_area_m2'         => $offer['min_area_m2'],
                                'max_discount_amount' => $offer['max_discount_amount'],
                                'min_order_amount'    => $offer['min_order_amount'],
                                'start_date'          => $offer['start_date'] ?? '',
                                'end_date'            => $offer['end_date'] ?? '',
                                'is_active'           => $offer['is_active'],
                                'product_ids'         => $offer['product_ids'],
                                'category_ids'        => $offer['category_ids'],
                            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
                        ?>
                        <tr class="hover:bg-[#faf9f7] transition-colors">
                            <td class="py-4 px-5 align-top">
                                <div class="font-bold text-black"><?= gwAdminOfferEsc($offer['name']) ?></div>
                                <?php if (!empty($offer['description'])): ?>
                                <div class="text-xs text-gray-500 mt-0.5 max-w-xs"><?= gwAdminOfferEsc($offer['description']) ?></div>
                                <?php endif; ?>
                                <div class="text-[10px] font-bold uppercase tracking-wider text-gray-400 mt-1">
                                    #<?= (int)$offer['id'] ?> · Applied <?= (int)$offer['applied_count'] ?>×
                                </div>
                            </td>
                            <td class="py-4 px-4 align-top">
                                <span class="inline-block px-2 py-0.5 text-[10px] font-black uppercase tracking-wider bg-gray-100 text-gray-800 border border-gray-200">
                                    <?= gwAdminOfferEsc($scopeLabels[$offer['scope_type']] ?? $offer['scope_type']) ?>
                                </span>
                                <div class="text-xs font-semibold text-gray-600 mt-1 max-w-[220px]"><?= gwAdminOfferEsc($targetSummary !== '' ? $targetSummary : '—') ?></div>
                            </td>
                            <td class="py-4 px-4 align-top">
                                <div class="font-black text-black"><?= gwAdminOfferEsc($offer['badge']['short_en']) ?></div>
                                <?php if ($offer['max_discount_amount'] !== null): ?>
                                <div class="text-[11px] font-semibold text-gray-500">Cap: <?= number_format($offer['max_discount_amount'], 0) ?> EGP</div>
                                <?php endif; ?>
                            </td>
                            <td class="py-4 px-4 align-top">
                                <?php if ($offer['min_area_m2'] > 0): ?>
                                <div class="text-xs font-bold text-black">Min <?= gwOfferFormatNumber($offer['min_area_m2']) ?> m²</div>
                                <?php else: ?>
                                <div class="text-xs font-semibold text-gray-500">Any wall area</div>
                                <?php endif; ?>
                                <?php if ($offer['min_order_amount'] > 0): ?>
                                <div class="text-[11px] font-semibold text-gray-500">Min <?= number_format($offer['min_order_amount'], 0) ?> EGP</div>
                                <?php endif; ?>
                            </td>
                            <td class="py-4 px-4 align-top text-xs font-semibold text-gray-600">
                                <?php if (empty($offer['start_date']) && empty($offer['end_date'])): ?>
                                <span class="text-gray-500">No date limit</span>
                                <?php else: ?>
                                <div>From: <span class="text-black"><?= gwAdminOfferEsc($offer['start_date'] ?: 'Now') ?></span></div>
                                <div>Until: <span class="text-black"><?= gwAdminOfferEsc($offer['end_date'] ?: 'No expiry') ?></span></div>
                                <?php endif; ?>
                            </td>
                            <td class="py-4 px-4 align-top">
                                <span class="inline-block px-2.5 py-1 text-[10px] font-black uppercase tracking-wider border <?= $stClass ?>">
                                    <?= gwAdminOfferEsc($stLabel) ?>
                                </span>
                            </td>
                            <td class="py-4 px-5 align-top text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <form method="POST" action="product_offers.php" class="inline">
                                        <?= pommy_csrf_input() ?>
                                        <input type="hidden" name="offer_action" value="toggle_offer">
                                        <input type="hidden" name="offer_id" value="<?= (int)$offer['id'] ?>">
                                        <button type="submit" class="px-2.5 py-1.5 border border-gray-200 text-[11px] font-bold uppercase text-gray-700 hover:border-black hover:text-black transition-colors cursor-pointer" title="<?= $offer['is_active'] === 1 ? 'Deactivate offer' : 'Activate offer' ?>">
                                            <?= $offer['is_active'] === 1 ? 'Disable' : 'Enable' ?>
                                        </button>
                                    </form>
                                    <button type="button" onclick='openEditOfferModal(<?= $editPayload ?>)' class="px-2.5 py-1.5 border border-gray-200 text-[11px] font-bold uppercase text-black hover:bg-black hover:text-white transition-colors cursor-pointer">
                                        Edit
                                    </button>
                                    <form method="POST" action="product_offers.php" class="inline" onsubmit="return confirm('Delete this offer permanently? Historical orders will retain their saved snapshot.');">
                                        <?= pommy_csrf_input() ?>
                                        <input type="hidden" name="offer_action" value="delete_offer">
                                        <input type="hidden" name="offer_id" value="<?= (int)$offer['id'] ?>">
                                        <button type="submit" class="px-2.5 py-1.5 border border-red-200 text-[11px] font-bold uppercase text-red-600 hover:bg-red-600 hover:text-white transition-colors cursor-pointer">
                                            Delete
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</div>

<script>
function syncOfferScopeUi() {
    var scope = document.getElementById('f_scope').value;
    document.getElementById('scopeAllNote').classList.toggle('hidden', scope !== 'all');
    document.getElementById('scopeSingleBox').classList.toggle('hidden', scope !== 'single_product');
    document.getElementById('scopeMultiProductsBox').classList.toggle('hidden', scope !== 'selected_products');
    document.getElementById('scopeCategoriesBox').classList.toggle('hidden', scope !== 'selected_categories');
    document.getElementById('f_single_product').required = (scope === 'single_product');
}

function updateSelectedCounts() {
    var pCount = document.querySelectorAll('.offer-prod-chk:checked').length;
    var cCount = document.querySelectorAll('.offer-cat-chk:checked').length;
    var pEl = document.getElementById('selectedProductsCount');
    var cEl = document.getElementById('selectedCategoriesCount');
    if (pEl) pEl.textContent = String(pCount);
    if (cEl) cEl.textContent = String(cCount);
}

function filterProductCheckboxes(query) {
    var q = String(query || '').trim().toLowerCase();
    document.querySelectorAll('.product-chk-row').forEach(function (row) {
        var hay = row.getAttribute('data-search') || '';
        row.classList.toggle('hidden', q !== '' && hay.indexOf(q) === -1);
    });
}

function updateOfferPreview() {
    var type = document.getElementById('f_discount_type').value;
    var val = parseFloat(document.getElementById('f_discount_value').value || '0');
    var minArea = parseFloat(document.getElementById('f_min_area').value || '0');
    var minOrder = parseFloat(document.getElementById('f_min_order').value || '0');
    var maxCapRaw = document.getElementById('f_max_cap').value;
    var maxCap = maxCapRaw !== '' ? parseFloat(maxCapRaw) : 0;
    var out = document.getElementById('offerLivePreview');
    if (!out) return;

    if (!val || val <= 0) {
        out.textContent = 'Enter a discount value to preview how this offer calculates on a 690 EGP/m² wall.';
        return;
    }

    var sampleRate = 690;
    var sampleArea = minArea > 0 ? Math.max(minArea, 3.0) : 3.5;
    var subtotal = Math.round(sampleRate * sampleArea * 100) / 100;
    var eligible = (minOrder <= 0 || subtotal >= minOrder);
    var disc = 0;
    if (eligible) {
        disc = type === 'fixed' ? val : (subtotal * Math.min(100, val)) / 100;
        if (maxCap > 0 && disc > maxCap) disc = maxCap;
        disc = Math.min(subtotal, Math.round(disc * 100) / 100);
    }
    var finalTotal = Math.max(0, Math.round((subtotal - disc) * 100) / 100);
    var msg = 'Sample wall: ' + sampleArea.toFixed(2) + ' m² × ' + sampleRate + ' EGP/m² = ' + subtotal.toLocaleString('en-US') + ' EGP';
    if (!eligible) {
        msg += ' → Below minimum subtotal (' + minOrder.toLocaleString('en-US') + ' EGP), discount does not apply yet.';
    } else {
        msg += ' → Discount −' + disc.toLocaleString('en-US') + ' EGP → Final ' + finalTotal.toLocaleString('en-US') + ' EGP';
        if (minArea > 0) {
            msg += ' (below ' + minArea + ' m² stays full price)';
        }
    }
    out.textContent = msg;
}

function resetOfferForm() {
    document.getElementById('f_action').value = 'add_offer';
    document.getElementById('f_id').value = '0';
    document.getElementById('f_name').value = '';
    document.getElementById('f_description').value = '';
    document.getElementById('f_active').value = '1';
    document.getElementById('f_scope').value = 'all';
    document.getElementById('f_single_product').value = '';
    document.getElementById('f_discount_type').value = 'percentage';
    document.getElementById('f_discount_value').value = '';
    document.getElementById('f_min_area').value = '0';
    document.getElementById('f_max_cap').value = '';
    document.getElementById('f_min_order').value = '0';
    document.getElementById('f_start_date').value = '';
    document.getElementById('f_end_date').value = '';
    document.querySelectorAll('.offer-prod-chk').forEach(function (el) { el.checked = false; });
    document.querySelectorAll('.offer-cat-chk').forEach(function (el) { el.checked = false; });
    var searchEl = document.getElementById('productSearchFilter');
    if (searchEl) {
        searchEl.value = '';
        filterProductCheckboxes('');
    }
    syncOfferScopeUi();
    updateSelectedCounts();
    updateOfferPreview();
}

function openCreateOfferModal() {
    resetOfferForm();
    document.getElementById('offerModalEyebrow').textContent = 'New Square-Meter Offer';
    document.getElementById('offerModalTitle').textContent = 'Create Product Offer';
    document.getElementById('offerSubmitBtn').textContent = 'Create Offer';
    document.getElementById('offerModal').classList.remove('hidden');
}

function openEditOfferModal(data) {
    resetOfferForm();
    document.getElementById('f_action').value = 'update_offer';
    document.getElementById('f_id').value = String(data.id || 0);
    document.getElementById('f_name').value = data.name || '';
    document.getElementById('f_description').value = data.description || '';
    document.getElementById('f_active').value = String(Number(data.is_active) === 1 ? 1 : 0);
    document.getElementById('f_scope').value = data.scope_type || 'all';
    document.getElementById('f_discount_type').value = data.discount_type || 'percentage';
    document.getElementById('f_discount_value').value = data.discount_value !== undefined ? String(data.discount_value) : '';
    document.getElementById('f_min_area').value = data.min_area_m2 !== undefined ? String(data.min_area_m2) : '0';
    document.getElementById('f_max_cap').value = (data.max_discount_amount !== null && data.max_discount_amount !== undefined) ? String(data.max_discount_amount) : '';
    document.getElementById('f_min_order').value = data.min_order_amount !== undefined ? String(data.min_order_amount) : '0';
    document.getElementById('f_start_date').value = data.start_date || '';
    document.getElementById('f_end_date').value = data.end_date || '';

    var pIds = Array.isArray(data.product_ids) ? data.product_ids.map(Number) : [];
    var cIds = Array.isArray(data.category_ids) ? data.category_ids.map(Number) : [];
    if (data.scope_type === 'single_product' && pIds.length > 0) {
        document.getElementById('f_single_product').value = String(pIds[0]);
    }
    document.querySelectorAll('.offer-prod-chk').forEach(function (el) {
        el.checked = pIds.indexOf(Number(el.value)) !== -1;
    });
    document.querySelectorAll('.offer-cat-chk').forEach(function (el) {
        el.checked = cIds.indexOf(Number(el.value)) !== -1;
    });

    document.getElementById('offerModalEyebrow').textContent = 'Edit Offer #' + String(data.id || '');
    document.getElementById('offerModalTitle').textContent = 'Edit Product Offer';
    document.getElementById('offerSubmitBtn').textContent = 'Save Changes';
    syncOfferScopeUi();
    updateSelectedCounts();
    updateOfferPreview();
    document.getElementById('offerModal').classList.remove('hidden');
}

function closeOfferModal() {
    document.getElementById('offerModal').classList.add('hidden');
}

document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
        closeOfferModal();
    }
});
</script>
</body>
</html>
