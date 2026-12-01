<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';
require_once __DIR__ . '/../../includes/custom_design_service.php';

$role = strtolower((string)($_SESSION['gw_user']['role'] ?? ''));
$isAdmin = !empty($_SESSION['gw_user']) && in_array($role, ['admin', 'super_admin'], true);
if (!$isAdmin) {
    header('Location: ../auth/login.php');
    exit;
}

$csrfToken = gwCsrfToken();

$currency = 'EGP';
$decimals = 2;

$allowedStatuses = [
    'pending_receipt_review',
    'pending_proof',
    'deposit_confirmed',
    'in_production',
    'shipped',
    'completed',
];

$statusLabels = [
    'pending_receipt_review' => 'Receipt Review',
    'pending_proof'          => 'Pending Proof',
    'deposit_confirmed'      => 'Deposit Paid',
    'in_production'          => 'In Production',
    'shipped'                => 'Shipped',
    'completed'              => 'Completed',
];

$statusClasses = [
    'pending_receipt_review' => 'bg-blue-50 text-blue-700 border-blue-200',
    'pending_proof'          => 'bg-amber-50 text-amber-700 border-amber-200',
    'deposit_confirmed'      => 'bg-emerald-50 text-emerald-700 border-emerald-200',
    'in_production'          => 'bg-orange-50 text-orange-700 border-orange-200',
    'shipped'                => 'bg-violet-50 text-violet-700 border-violet-200',
    'completed'              => 'bg-green-50 text-green-700 border-green-200',
];

$orderId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$orderRef = trim((string)($_GET['order'] ?? ''));

if ($orderId <= 0 && $orderRef === '') {
    header('Location: orders.php');
    exit;
}

if ($orderId > 0) {
    $oStmt = $pdo->prepare('
        SELECT o.*, pm.name_en AS pm_en, pm.name_ar AS pm_ar, pm.account_value AS pm_account
        FROM orders o
        LEFT JOIN payment_methods pm ON pm.code = o.payment_method
        WHERE o.id = ?
        LIMIT 1
    ');
    $oStmt->execute([$orderId]);
} else {
    $oStmt = $pdo->prepare('
        SELECT o.*, pm.name_en AS pm_en, pm.name_ar AS pm_ar, pm.account_value AS pm_account
        FROM orders o
        LEFT JOIN payment_methods pm ON pm.code = o.payment_method
        WHERE o.order_number = ?
        LIMIT 1
    ');
    $oStmt->execute([$orderRef]);
}

$order = $oStmt->fetch(PDO::FETCH_ASSOC);
if (!$order) {
    header('Location: orders.php');
    exit;
}
$orderId = (int)$order['id'];

$flashSuccess = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_order_actions'])) {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if (!gwVerifyCsrf($postedToken)) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }

    $newStatus = trim((string)($_POST['status'] ?? ''));
    if (in_array($newStatus, $allowedStatuses, true)) {
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE orders SET status = ? WHERE id = ?')->execute([$newStatus, $orderId]);
        $pdo->commit();
        gwLogActivity($pdo, 'update_order_status', 'order', (string)$orderId, 'Status updated to ' . $newStatus);
        header('Location: order_details.php?id=' . $orderId . '&updated=1');
        exit;
    }
}

if (!empty($_GET['updated'])) {
    $flashSuccess = 'Order status updated successfully.';
}

$itemStmt = $pdo->prepare('
    SELECT oi.*, p.detail_img, p.slug AS prod_slug,
           (SELECT pm.src FROM product_media pm WHERE pm.product_id = oi.product_id AND pm.media_type = "img" ORDER BY pm.sort_order ASC, pm.id ASC LIMIT 1) AS media_img
    FROM order_items oi
    LEFT JOIN products p ON p.id = oi.product_id
    WHERE oi.order_id = ?
    ORDER BY oi.id ASC
');
$itemStmt->execute([$orderId]);
$items = $itemStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

$customDesignCount = 0;
$totalArea = 0.0;
$totalPanels = 0;
foreach ($items as $it) {
    if (!empty($it['is_custom_design'])) {
        $customDesignCount++;
    }
    $q = max(1, (int)$it['quantity']);
    $totalArea += (float)($it['bill_area'] ?? 0) * $q;
    $totalPanels += (int)($it['panels'] ?? 0) * $q;
}

$currentStatus = (string)($order['status'] ?? 'pending_proof');
$stClass = $statusClasses[$currentStatus] ?? 'bg-gray-50 text-gray-700 border-gray-200';
$stLabel = $statusLabels[$currentStatus] ?? $currentStatus;
$orderNumber = (string)($order['order_number'] ?? ('#' . $orderId));
$phoneClean = preg_replace('/[^0-9]/', '', (string)($order['phone'] ?? ''));
$pmName = (string)($order['pm_en'] ?: ($order['payment_method'] ?? 'N/A'));
$pmAccount = (string)($order['pm_account'] ?? '');
$receiptPath = trim((string)($order['receipt_path'] ?? ''));
$receiptUrl = $receiptPath !== '' ? gwUrl('api/receipt.php?order=' . rawurlencode($orderNumber)) : '';
$isPdfReceipt = $receiptPath !== '' && strtolower(pathinfo($receiptPath, PATHINFO_EXTENSION)) === 'pdf';
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Order <?= e($orderNumber) ?> — Gray Walls Admin</title>
<link rel="icon" href="../../logo/gray-walls-G-charcoal.png">
<script src="https://cdn.tailwindcss.com"></script>
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<script>
tailwind.config = {
    theme: {
        extend: {
            fontFamily: {
                display: ['Cairo', 'sans-serif'],
                body: ['Cairo', 'sans-serif'],
            }
        }
    }
}
</script>
<style>
body { font-family: 'Cairo', sans-serif; }
.custom-scrollbar::-webkit-scrollbar { height: 5px; }
.custom-scrollbar::-webkit-scrollbar-track { background: #f5f3ef; }
.custom-scrollbar::-webkit-scrollbar-thumb { background: #d1d5db; }
#statusModal, #artworkModal { display: none; }
#statusModal.open, #artworkModal.open { display: flex; }
@media print {
    .no-print, #adminSidebar, #sidebarOverlay, header { display: none !important; }
    body { overflow: visible !important; height: auto !important; background: #ffffff !important; }
    main, #orderScrollWrap { overflow: visible !important; height: auto !important; }
}
</style>
</head>
<body class="bg-[#f5f3ef] text-black overflow-hidden flex h-screen">
<?php if (is_file(__DIR__ . '/../includes/aside.php')) { include __DIR__ . '/../includes/aside.php'; } ?>
<div id="sidebarOverlay" class="hidden fixed inset-0 bg-black/60 z-40 md:hidden"></div>
<main class="flex-1 flex flex-col h-full overflow-hidden">
<?php if (is_file(__DIR__ . '/../includes/header.php')) { include __DIR__ . '/../includes/header.php'; } ?>

<div id="orderScrollWrap" class="flex-1 overflow-y-auto p-6 md:p-10">
    <div class="mb-6 flex flex-col md:flex-row md:items-center justify-between gap-4 no-print">
        <div class="flex items-center gap-3 flex-wrap">
            <a href="orders.php" class="h-10 px-4 bg-white border border-gray-200 text-xs font-bold text-gray-700 hover:border-black hover:text-black inline-flex items-center gap-2 transition-colors">
                <i class="fa-solid fa-arrow-left text-[11px]"></i> Back to Orders
            </a>
            <a href="../../pages/order_receipt.php?order=<?= rawurlencode($orderNumber) ?>" target="_blank" rel="noopener" class="h-10 px-4 bg-white border border-gray-200 text-xs font-bold text-gray-700 hover:border-black hover:text-black inline-flex items-center gap-2 transition-colors">
                <i class="fa-solid fa-receipt text-[11px]"></i> Customer Receipt
            </a>
        </div>

        <div class="flex items-center gap-2.5 flex-wrap">
            <?php if ($phoneClean !== ''): ?>
            <a href="https://wa.me/<?= e($phoneClean) ?>" target="_blank" rel="noopener" class="h-10 px-4 bg-green-600 text-white text-xs font-bold hover:bg-green-700 inline-flex items-center gap-2 transition-colors">
                <i class="fa-brands fa-whatsapp"></i> WhatsApp Customer
            </a>
            <?php endif; ?>
            <button type="button" onclick="window.print()" class="h-10 px-4 bg-white border border-gray-200 text-xs font-bold text-black hover:border-black inline-flex items-center gap-2 transition-colors cursor-pointer">
                <i class="fa-solid fa-print"></i> Print Production Sheet
            </button>
            <button type="button" onclick="openStatusModal()" class="h-10 px-5 bg-black text-white text-xs font-bold hover:bg-gray-800 inline-flex items-center gap-2 transition-colors cursor-pointer">
                <i class="fa-solid fa-pen"></i> Update Status
            </button>
        </div>
    </div>

    <?php if ($flashSuccess !== ''): ?>
    <div class="mb-6 px-4 py-3 bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-bold flex items-center gap-2 no-print">
        <i class="fa-solid fa-circle-check"></i> <?= e($flashSuccess) ?>
    </div>
    <?php endif; ?>

    <div class="mb-6 flex flex-col sm:flex-row sm:items-end justify-between gap-3">
        <div>
            <div class="flex flex-wrap items-center gap-2.5 mb-1">
                <h1 class="font-display text-3xl md:text-4xl font-black text-black">Order <?= e($orderNumber) ?></h1>
                <?php if ($customDesignCount > 0): ?>
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 bg-[#765338] text-white text-[11px] font-extrabold uppercase tracking-wider">
                        <i class="fa-solid fa-wand-magic-sparkles text-[10px]"></i> Custom Wall Design Order (<?= $customDesignCount ?>)
                    </span>
                <?php endif; ?>
            </div>
            <p class="text-xs font-bold text-gray-500">Placed on <?= e(date('Y-m-d h:i A', strtotime((string)$order['created_at']))) ?> · <?= count($items) ?> item(s) · <?= number_format($totalArea, 2) ?> m² total · <?= $totalPanels ?> panel(s)</p>
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <div class="bg-white border border-gray-200 p-4">
            <span class="block text-[10px] text-gray-400 font-bold uppercase mb-1.5">Order Total</span>
            <span class="text-xl font-black text-black"><?= e(number_format((float)$order['grand_total'], $decimals) . ' ' . $currency) ?></span>
            <span class="block text-[11px] font-bold text-gray-400 mt-1">Option: <?= e(strtoupper((string)$order['payment_option'])) ?> (<?= (int)$order['deposit_percent'] ?>%)</span>
        </div>
        <div class="bg-white border border-gray-200 p-4">
            <span class="block text-[10px] text-gray-400 font-bold uppercase mb-1.5">Paid Now / Remaining</span>
            <span class="text-xl font-black text-emerald-700"><?= e(number_format((float)$order['pay_now_amount'], $decimals) . ' ' . $currency) ?></span>
            <span class="block text-[11px] font-bold text-gray-500 mt-1">Remaining: <?= e(number_format((float)$order['remaining_amount'], $decimals) . ' ' . $currency) ?></span>
        </div>
        <div class="bg-white border border-gray-200 p-4">
            <span class="block text-[10px] text-gray-400 font-bold uppercase mb-2">Order Status</span>
            <span class="inline-block px-3 py-1 border text-xs font-bold <?= e($stClass) ?>"><?= e($stLabel) ?></span>
        </div>
        <div class="bg-white border border-gray-200 p-4">
            <span class="block text-[10px] text-gray-400 font-bold uppercase mb-1.5">Production Summary</span>
            <span class="text-xl font-black text-black"><?= number_format($totalArea, 2) ?> m²</span>
            <span class="block text-[11px] font-bold text-gray-500 mt-1"><?= $totalPanels ?> panels · <?= $customDesignCount ?> custom wall(s)</span>
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
        <div class="xl:col-span-1 space-y-6">
            <div class="bg-white border border-gray-200 p-5">
                <div class="flex items-center gap-3 mb-4 pb-3 border-b border-gray-100">
                    <div class="w-10 h-10 bg-gray-100 text-black flex items-center justify-center font-bold">
                        <i class="fa-solid fa-user"></i>
                    </div>
                    <div>
                        <h2 class="text-base font-black text-gray-900">Customer &amp; Delivery</h2>
                        <p class="text-[11px] text-gray-400 font-bold">Proof Window: <?= e((string)($order['preferred_time'] ?: 'N/A')) ?></p>
                    </div>
                </div>
                <div class="space-y-3 text-xs">
                    <div>
                        <span class="block text-[10px] text-gray-400 font-bold uppercase mb-0.5">Customer Name</span>
                        <span class="block font-black text-black text-sm"><?= e((string)($order['full_name'] ?? 'N/A')) ?></span>
                    </div>
                    <div>
                        <span class="block text-[10px] text-gray-400 font-bold uppercase mb-0.5">Phone / WhatsApp</span>
                        <a href="tel:<?= e((string)($order['phone'] ?? '')) ?>" class="block font-black text-black text-sm hover:underline"><?= e((string)($order['phone'] ?: 'N/A')) ?></a>
                    </div>
                    <?php if (!empty($order['email'])): ?>
                    <div>
                        <span class="block text-[10px] text-gray-400 font-bold uppercase mb-0.5">Email</span>
                        <span class="block font-bold text-gray-800"><?= e((string)$order['email']) ?></span>
                    </div>
                    <?php endif; ?>
                    <div>
                        <span class="block text-[10px] text-gray-400 font-bold uppercase mb-0.5">Governorate / City</span>
                        <span class="block font-black text-black text-sm"><?= e((string)($order['governorate'] ?? 'N/A')) ?> · <?= e((string)($order['city'] ?? 'N/A')) ?></span>
                    </div>
                    <div class="pt-3 border-t border-gray-100">
                        <span class="block text-[10px] text-gray-400 font-bold uppercase mb-0.5">Street Address</span>
                        <span class="block font-bold text-gray-700 leading-relaxed"><?= e((string)($order['street_address'] ?? 'N/A')) ?></span>
                    </div>
                    <?php if (!empty($order['wall_notes'])): ?>
                    <div class="pt-3 border-t border-gray-100">
                        <span class="block text-[10px] text-[#765338] font-bold uppercase mb-0.5">Order Wall Notes</span>
                        <span class="block font-bold text-gray-800 bg-[#f9f6f1] border border-[#e6dfd5] p-2.5 leading-relaxed"><?= e((string)$order['wall_notes']) ?></span>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="bg-white border border-gray-200 p-5">
                <div class="flex items-center gap-3 mb-4 pb-3 border-b border-gray-100">
                    <div class="w-10 h-10 bg-gray-100 text-black flex items-center justify-center font-bold">
                        <i class="fa-solid fa-wallet"></i>
                    </div>
                    <div>
                        <h2 class="text-base font-black text-gray-900">Payment &amp; Receipt</h2>
                    </div>
                </div>
                <div class="space-y-3 text-xs">
                    <div class="w-full bg-gray-50 border border-gray-200 px-4 py-2.5 text-center font-black text-black">
                        <?= e($pmName) ?>
                    </div>
                    <?php if ($pmAccount !== ''): ?>
                    <div class="flex justify-between gap-2">
                        <span class="text-gray-400 font-bold">Account / Wallet</span>
                        <span class="font-bold text-black"><?= e($pmAccount) ?></span>
                    </div>
                    <?php endif; ?>
                    <?php if (!empty($order['promo_code'])): ?>
                    <div class="flex justify-between gap-2">
                        <span class="text-gray-400 font-bold">Promo Code</span>
                        <span class="font-black text-[#765338]"><?= e((string)$order['promo_code']) ?></span>
                    </div>
                    <?php endif; ?>
                    <?php if ($receiptUrl !== ''): ?>
                    <div class="pt-3 border-t border-gray-100">
                        <span class="block text-[10px] text-gray-400 font-bold uppercase mb-2">Uploaded Payment Receipt</span>
                        <?php if ($isPdfReceipt): ?>
                            <a href="<?= e($receiptUrl) ?>" target="_blank" rel="noopener" class="inline-flex items-center gap-2 px-3 py-2 bg-black text-white text-xs font-bold hover:bg-gray-800">
                                <i class="fa-solid fa-file-pdf"></i> Open Receipt PDF
                            </a>
                        <?php else: ?>
                            <button type="button" onclick="openArtworkModal('<?= e($receiptUrl) ?>', 'Payment Receipt — <?= e($orderNumber) ?>')" class="block w-full border border-gray-200 overflow-hidden bg-gray-50 hover:border-black transition-colors cursor-pointer">
                                <img src="<?= e($receiptUrl) ?>" alt="Payment Receipt" class="w-full max-h-48 object-contain">
                            </button>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="bg-black text-white p-5">
                <h2 class="text-base font-black mb-4 pb-2 border-b border-gray-800">Order Financial Summary</h2>
                <div class="space-y-2.5 text-xs">
                    <div class="flex items-center justify-between">
                        <span class="text-gray-400 font-bold">Print Subtotal</span>
                        <span class="font-black"><?= e(number_format((float)$order['subtotal'], $decimals) . ' ' . $currency) ?></span>
                    </div>
                    <?php if ((float)($order['offer_discount_total'] ?? 0) > 0): ?>
                    <div class="flex items-center justify-between text-emerald-400">
                        <span class="font-bold">Product Offers</span>
                        <span class="font-black">- <?= e(number_format((float)$order['offer_discount_total'], $decimals) . ' ' . $currency) ?></span>
                    </div>
                    <?php endif; ?>
                    <div class="flex items-center justify-between">
                        <span class="text-gray-400 font-bold">Installation</span>
                        <span class="font-black"><?= (float)$order['install_total'] > 0 ? e(number_format((float)$order['install_total'], $decimals) . ' ' . $currency) : '0.00 ' . $currency ?></span>
                    </div>
                    <?php if ((float)$order['discount_total'] > 0): ?>
                    <div class="flex items-center justify-between text-emerald-400">
                        <span class="font-bold">Promo Discount</span>
                        <span class="font-black">- <?= e(number_format((float)$order['discount_total'], $decimals) . ' ' . $currency) ?></span>
                    </div>
                    <?php endif; ?>
                    <div class="flex items-center justify-between">
                        <span class="text-gray-400 font-bold">Shipping</span>
                        <span class="font-black text-emerald-400">Free</span>
                    </div>
                </div>
                <div class="mt-4 pt-4 border-t border-gray-800 space-y-2">
                    <div class="flex items-end justify-between">
                        <span class="text-[11px] font-bold text-gray-400 uppercase">Grand Total</span>
                        <span class="text-2xl font-black"><?= e(number_format((float)$order['grand_total'], $decimals)) ?> <span class="text-xs"><?= e($currency) ?></span></span>
                    </div>
                    <div class="flex items-center justify-between text-xs text-emerald-400">
                        <span class="font-bold">Paid Now (<?= (int)$order['deposit_percent'] ?>%)</span>
                        <span class="font-black"><?= e(number_format((float)$order['pay_now_amount'], $decimals) . ' ' . $currency) ?></span>
                    </div>
                    <div class="flex items-center justify-between text-xs text-gray-300">
                        <span class="font-bold">Remaining Balance</span>
                        <span class="font-black"><?= e(number_format((float)$order['remaining_amount'], $decimals) . ' ' . $currency) ?></span>
                    </div>
                </div>
            </div>
        </div>

        <div class="xl:col-span-2 space-y-6">
            <div class="bg-white border border-gray-200 overflow-hidden">
                <div class="p-5 border-b border-gray-200 flex flex-wrap items-center justify-between gap-3 bg-gray-50">
                    <div>
                        <h2 class="text-base font-black text-gray-900">Ordered Items &amp; Custom Wall Design Specifications</h2>
                        <p class="text-[11px] text-gray-500 font-bold">Standard products and custom wall designs are clearly separated with complete production data</p>
                    </div>
                    <span class="text-[11px] font-bold text-gray-700 bg-white border border-gray-300 px-3 py-1"><?= count($items) ?> Item(s)</span>
                </div>

                <?php if (empty($items)): ?>
                    <div class="py-12 px-6 text-center text-gray-400 font-bold text-sm">No items recorded for this order.</div>
                <?php else: ?>
                    <div class="divide-y divide-gray-200">
                        <?php foreach ($items as $item):
                            $isCustom = !empty($item['is_custom_design']);
                            $cfg = gwParseCustomConfig($item['custom_config_json'] ?? null, $item['item_note'] ?? null);
                            $thumbUrl = gwResolveCustomPreviewImg($item, 500);
                            $fullImgUrl = gwResolveCustomPreviewImg($item, 1600);
                            $isUploaded = !empty($item['custom_image_path']) || !empty($cfg['is_uploaded_artwork']);
                            $designCode = (string)($item['custom_design_code'] ?? ($cfg['code'] ?? ''));
                            $customDesignName = trim((string)($item['custom_design_name'] ?? ($cfg['design_name_en'] ?? '')));
                            $baseProductName = trim((string)($cfg['product_name_en'] ?? $item['product_name_en']));
                            $itemW = (int)($item['width_cm'] ?? 0);
                            $itemH = (int)($item['height_cm'] ?? 0);
                            $netArea = isset($cfg['net_area_m2']) ? (float)$cfg['net_area_m2'] : (($itemW * $itemH) / 10000.0);
                            $billArea = (float)($item['bill_area'] ?? 0);
                            $panels = (int)($item['panels'] ?? 0);
                            $displayUnit = strtoupper((string)($cfg['display_unit'] ?? 'cm'));
                            $safetyMargin = isset($item['safety_margin']) ? !empty($item['safety_margin']) : (!isset($cfg['safety_margin']) || !empty($cfg['safety_margin']));
                            $includeInstall = !empty($item['include_install']);
                            $zoomPct = (int)($cfg['zoom_pct'] ?? 100);
                            $cropPosX = isset($cfg['crop_pos_x']) ? (float)$cfg['crop_pos_x'] : 50.0;
                            $cropPosY = isset($cfg['crop_pos_y']) ? (float)$cfg['crop_pos_y'] : 50.0;
                            $cropTx = (int)($cfg['crop_tx'] ?? 0);
                            $cropTy = (int)($cfg['crop_ty'] ?? 0);
                            $customNotes = trim((string)($cfg['notes'] ?? ''));
                            $sourceLabel = ((string)($cfg['source'] ?? '') === 'customize_page') ? 'Customize Page' : 'Homepage Studio';
                        ?>
                        <div class="p-5 <?= $isCustom ? 'bg-[#fcfaf6]' : 'bg-white' ?>">
                            <div class="flex flex-col sm:flex-row gap-4 justify-between items-start">
                                <div class="flex items-start gap-4 min-w-0 flex-1">
                                    <button type="button" onclick="openArtworkModal('<?= e($fullImgUrl) ?>', '<?= e($customDesignName !== '' ? $customDesignName : (string)$item['product_name_en']) ?>')" class="w-24 h-28 bg-gray-100 border border-gray-200 overflow-hidden shrink-0 relative group cursor-pointer" title="Click to preview full image">
                                        <img src="<?= e($thumbUrl) ?>" alt="<?= e((string)$item['product_name_en']) ?>" class="w-full h-full object-cover group-hover:scale-105 transition-transform">
                                        <span class="absolute inset-x-0 bottom-0 bg-black/70 text-white text-[9px] font-bold py-0.5 text-center opacity-90 no-print">Preview</span>
                                    </button>

                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center gap-1.5 mb-1.5">
                                            <?php if ($isCustom): ?>
                                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 bg-[#765338] text-white text-[10px] font-extrabold uppercase tracking-wider">
                                                    <i class="fa-solid fa-wand-magic-sparkles text-[9px]"></i> Custom Wall Design
                                                </span>
                                                <?php if ($designCode !== ''): ?>
                                                    <span class="inline-flex items-center px-2 py-0.5 bg-white border border-gray-300 text-black font-mono text-[10px] font-bold"><?= e($designCode) ?></span>
                                                <?php endif; ?>
                                                <?php if ($isUploaded): ?>
                                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 bg-black text-white text-[10px] font-bold uppercase">
                                                        <i class="fa-solid fa-upload text-[9px]"></i> Uploaded Artwork
                                                    </span>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="inline-flex items-center px-2.5 py-0.5 bg-gray-100 border border-gray-200 text-gray-700 text-[10px] font-extrabold uppercase tracking-wider">
                                                    <?= ($item['item_type'] ?? 'wall') === 'kit' ? 'Sample Kit' : 'Standard Product' ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>

                                        <h3 class="text-base font-black text-gray-900 leading-snug">
                                            <?= e((string)$item['product_name_en']) ?>
                                        </h3>
                                        <p class="text-xs font-bold text-gray-500 mt-0.5">
                                            SKU: <?= e((string)$item['sku']) ?>
                                            <?php if ($isCustom && $isUploaded && $baseProductName !== '' && $baseProductName !== (string)$item['product_name_en']): ?>
                                                · Base Product: <?= e($baseProductName) ?>
                                            <?php endif; ?>
                                            · <?= e((string)$item['tone_en']) ?>
                                        </p>

                                        <div class="mt-2.5 flex flex-wrap items-center gap-2 no-print">
                                            <button type="button" onclick="openArtworkModal('<?= e($fullImgUrl) ?>', '<?= e((string)$item['product_name_en']) ?>')" class="px-2.5 py-1 bg-white border border-gray-300 text-[11px] font-bold text-black hover:border-black cursor-pointer inline-flex items-center gap-1.5">
                                                <i class="fa-solid fa-magnifying-glass-plus text-[10px]"></i> Inspect Full Image
                                            </button>
                                            <?php if ($isUploaded): ?>
                                                <a href="<?= e($fullImgUrl) ?>" download class="px-2.5 py-1 bg-[#765338] text-white text-[11px] font-bold hover:bg-black inline-flex items-center gap-1.5">
                                                    <i class="fa-solid fa-download text-[10px]"></i> Download Customer Artwork
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>

                                <div class="text-left sm:text-right shrink-0 border-t sm:border-t-0 pt-3 sm:pt-0 w-full sm:w-auto border-gray-200">
                                    <span class="block text-[10px] font-bold uppercase text-gray-400">Line Subtotal</span>
                                    <?php if ((float)($item['offer_discount_amount'] ?? 0) > 0 && (float)($item['original_subtotal'] ?? 0) > 0): ?>
                                        <span class="block text-xs font-bold text-gray-400 line-through"><?= e(number_format((float)$item['original_subtotal'], $decimals) . ' ' . $currency) ?></span>
                                    <?php endif; ?>
                                    <span class="block text-xl font-black text-black"><?= e(number_format((float)$item['line_total'], $decimals) . ' ' . $currency) ?></span>
                                    <?php if ((float)($item['offer_discount_amount'] ?? 0) > 0): ?>
                                        <span class="inline-block mt-1 px-2 py-0.5 bg-emerald-50 border border-emerald-200 text-emerald-700 text-[10px] font-extrabold">
                                            Offer: <?= e((string)($item['offer_name'] ?: 'Product Offer')) ?> (−<?= e(number_format((float)$item['offer_discount_amount'], $decimals) . ' ' . $currency) ?>)
                                        </span>
                                    <?php endif; ?>
                                    <span class="block text-[11px] font-bold text-gray-500 mt-0.5">
                                        Qty: ×<?= (int)$item['quantity'] ?> · Rate: <?= e(number_format((float)$item['unit_price'], $decimals)) ?> <?= ($item['item_type'] ?? 'wall') === 'wall' ? 'EGP/m²' : 'EGP' ?>
                                    </span>
                                </div>
                            </div>

                            <?php if (($item['item_type'] ?? 'wall') === 'wall'): ?>
                            <div class="mt-4 pt-4 border-t <?= $isCustom ? 'border-[#e6dfd5]' : 'border-gray-100' ?>">
                                <?php if ($isCustom): ?>
                                    <p class="text-[10px] font-black uppercase tracking-wider text-[#765338] mb-2.5">Custom Wall Design Details</p>
                                <?php endif; ?>
                                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs">
                                    <div class="bg-white border border-gray-200 p-2.5">
                                        <span class="block text-[10px] font-bold uppercase text-gray-400">Dimensions</span>
                                        <span class="font-black text-black"><?= $itemW ?> × <?= $itemH ?> cm</span>
                                        <span class="block text-[10px] font-bold text-gray-400">Unit: <?= e($displayUnit) ?></span>
                                    </div>
                                    <div class="bg-white border border-gray-200 p-2.5">
                                        <span class="block text-[10px] font-bold uppercase text-gray-400">Area &amp; Panels</span>
                                        <span class="font-black text-black"><?= number_format($billArea, 2) ?> m² billed</span>
                                        <span class="block text-[10px] font-bold text-gray-400">Net <?= number_format($netArea, 2) ?> m² · <?= $panels ?> panels</span>
                                    </div>
                                    <div class="bg-white border border-gray-200 p-2.5">
                                        <span class="block text-[10px] font-bold uppercase text-gray-400">Material</span>
                                        <span class="font-black text-black"><?= e((string)$item['material_en']) ?></span>
                                        <span class="block text-[10px] font-bold text-gray-400"><?= e(number_format((float)$item['unit_price'], 2)) ?> EGP/m²</span>
                                    </div>
                                    <div class="bg-white border border-gray-200 p-2.5">
                                        <span class="block text-[10px] font-bold uppercase text-gray-400">Selected Options</span>
                                        <span class="block font-bold text-black"><?= $safetyMargin ? '+10% Safety Margin' : 'Exact Cut (0% Margin)' ?></span>
                                        <span class="block text-[10px] font-bold <?= $includeInstall ? 'text-emerald-700' : 'text-gray-400' ?>"><?= $includeInstall ? 'Installation Included' : 'Print Only (No Install)' ?></span>
                                    </div>
                                </div>

                                <?php if ($isCustom): ?>
                                <div class="mt-3 grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                                    <div class="bg-white border border-gray-200 p-2.5">
                                        <span class="block text-[10px] font-bold uppercase text-gray-400">Crop &amp; Zoom</span>
                                        <span class="font-bold text-black">Zoom <?= $zoomPct ?>% · Focus <?= number_format($cropPosX, 0) ?>% / <?= number_format($cropPosY, 0) ?>%<?= ($cropTx !== 0 || $cropTy !== 0) ? (' · Offset ' . $cropTx . ',' . $cropTy) : '' ?></span>
                                    </div>
                                    <div class="bg-white border border-gray-200 p-2.5">
                                        <span class="block text-[10px] font-bold uppercase text-gray-400">Design Source</span>
                                        <span class="font-bold text-black"><?= e($sourceLabel) ?></span>
                                    </div>
                                    <div class="bg-white border border-gray-200 p-2.5">
                                        <span class="block text-[10px] font-bold uppercase text-gray-400">Design Notes</span>
                                        <span class="font-bold text-black"><?= $customNotes !== '' ? e($customNotes) : 'None' ?></span>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
</main>

<div id="statusModal" class="fixed inset-0 z-50 items-center justify-center bg-black/50 p-4 no-print">
    <div class="bg-white w-full max-w-md border border-gray-200">
        <div class="flex items-center justify-between p-5 border-b border-gray-100">
            <h3 class="text-lg font-black text-black">Update Order <?= e($orderNumber) ?></h3>
            <button type="button" onclick="closeStatusModal()" class="w-8 h-8 flex items-center justify-center border border-gray-200 text-gray-500 hover:border-black hover:text-black cursor-pointer">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
        <form method="POST" action="order_details.php?id=<?= $orderId ?>" class="p-5 space-y-5">
            <input type="hidden" name="save_order_actions" value="1">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

            <div>
                <label class="block text-xs font-bold text-gray-500 mb-2">Order Status</label>
                <select name="status" class="w-full h-11 border border-gray-200 bg-white px-3 text-sm font-bold text-black outline-none focus:border-black">
                    <?php foreach ($allowedStatuses as $s): ?>
                        <option value="<?= e($s) ?>" <?= $currentStatus === $s ? 'selected' : '' ?>><?= e($statusLabels[$s]) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="flex items-center justify-start gap-3 pt-3 border-t border-gray-100">
                <button type="submit" class="px-6 py-2.5 bg-black text-white text-xs font-bold uppercase hover:bg-gray-800 transition-colors cursor-pointer">Save Changes</button>
                <button type="button" onclick="closeStatusModal()" class="px-6 py-2.5 border border-gray-200 text-xs font-bold text-gray-600 uppercase cursor-pointer">Cancel</button>
            </div>
        </form>
    </div>
</div>

<div id="artworkModal" class="fixed inset-0 z-50 items-center justify-center bg-black/75 p-4 no-print">
    <div class="bg-white w-full max-w-3xl border border-gray-200 overflow-hidden">
        <div class="flex items-center justify-between p-4 border-b border-gray-200">
            <h3 id="artworkModalTitle" class="text-sm font-black text-black truncate">Artwork Preview</h3>
            <div class="flex items-center gap-2">
                <a id="artworkModalOpen" href="#" target="_blank" rel="noopener" class="px-3 py-1.5 bg-black text-white text-[11px] font-bold hover:bg-gray-800">Open Original</a>
                <button type="button" onclick="closeArtworkModal()" class="w-8 h-8 flex items-center justify-center border border-gray-200 text-gray-600 hover:border-black hover:text-black cursor-pointer">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
        </div>
        <div class="bg-[#f5f3ef] p-4 flex items-center justify-center max-h-[75vh] overflow-auto">
            <img id="artworkModalImg" src="" alt="Preview" class="max-w-full max-h-[68vh] object-contain border border-gray-200 bg-white">
        </div>
    </div>
</div>

<script>
const sidebar = document.getElementById('adminSidebar');
const overlay = document.getElementById('sidebarOverlay');
const openBtn = document.getElementById('mobileMenuBtn');
const closeBtn = document.getElementById('closeSidebarBtn');
if (openBtn && closeBtn && sidebar && overlay) {
    function openSidebar() {
        sidebar.classList.remove('hidden');
        sidebar.classList.add('flex', 'fixed', 'inset-y-0', 'left-0', 'z-50');
        overlay.classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
    }
    function closeSidebar() {
        sidebar.classList.add('hidden');
        sidebar.classList.remove('flex', 'fixed', 'inset-y-0', 'left-0', 'z-50');
        overlay.classList.add('hidden');
        document.body.classList.remove('overflow-hidden');
    }
    openBtn.addEventListener('click', openSidebar);
    closeBtn.addEventListener('click', closeSidebar);
    overlay.addEventListener('click', closeSidebar);
}

function openStatusModal() {
    document.getElementById('statusModal').classList.add('open');
    document.body.style.overflow = 'hidden';
}
function closeStatusModal() {
    document.getElementById('statusModal').classList.remove('open');
    document.body.style.overflow = '';
}
document.getElementById('statusModal').addEventListener('click', function (e) {
    if (e.target === this) closeStatusModal();
});

function openArtworkModal(src, title) {
    document.getElementById('artworkModalImg').src = src;
    document.getElementById('artworkModalTitle').textContent = title || 'Artwork Preview';
    document.getElementById('artworkModalOpen').href = src;
    document.getElementById('artworkModal').classList.add('open');
    document.body.style.overflow = 'hidden';
}
function closeArtworkModal() {
    document.getElementById('artworkModal').classList.remove('open');
    document.body.style.overflow = '';
}
document.getElementById('artworkModal').addEventListener('click', function (e) {
    if (e.target === this) closeArtworkModal();
});
</script>
</body>
</html>
