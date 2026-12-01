<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/session.php';
header('Cache-Control: no-store, no-cache, must-revalidate, private');
header('Pragma: no-cache');

$dbCandidates = [
    __DIR__ . '/../config/db.php',
    __DIR__ . '/config/db.php',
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

function gwImg(string $src): string {
    if ($src === '') {
        return '../assets/wall-art-hires.jpg';
    }
    if (strpos($src, 'http://') === 0 || strpos($src, 'https://') === 0 || strpos($src, '/') !== false) {
        return $src;
    }
    return 'https://images.unsplash.com/photo-' . $src . '?auto=format&fit=crop&w=400&q=75';
}

$role = strtolower((string)($_SESSION['gw_user']['role'] ?? ''));
$isAdmin = !empty($_SESSION['gw_user']) && in_array($role, ['admin', 'super_admin'], true);
if (!$isAdmin) {
    header('Location: auth/login.php');
    exit;
}

if (empty($_SESSION['gw_csrf'])) {
    $_SESSION['gw_csrf'] = bin2hex(random_bytes(32));
}
$csrfToken = (string)$_SESSION['gw_csrf'];

$currency = 'EGP';
$decimals = 2;
$limit = 5;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $limit;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedToken)) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }

    $orderIdToUpdate = (int)($_POST['order_id'] ?? 0);
    $newStatus = (string)($_POST['new_status'] ?? '');
    $allowedStatuses = [
        'pending_receipt_review',
        'pending_proof',
        'deposit_confirmed',
        'in_production',
        'shipped',
        'completed',
    ];

    if ($orderIdToUpdate > 0 && in_array($newStatus, $allowedStatuses, true)) {
        $pdo->beginTransaction();
        $updStmt = $pdo->prepare('UPDATE orders SET status = ? WHERE id = ?');
        $updStmt->execute([$newStatus, $orderIdToUpdate]);
        $pdo->commit();
    }

    $redirectQuery = $_GET;
    header('Location: ' . $_SERVER['PHP_SELF'] . ($redirectQuery ? '?' . http_build_query($redirectQuery) : ''));
    exit;
}

$stmtSummary = $pdo->query("
    SELECT
        COUNT(*) AS total_orders,
        COUNT(CASE WHEN status NOT IN ('pending_receipt_review', 'pending_proof') THEN 1 END) AS confirmed_orders,
        IFNULL(SUM(grand_total), 0) AS total_all_revenue,
        IFNULL(SUM(pay_now_amount), 0) AS total_paid_now,
        IFNULL(SUM(remaining_amount), 0) AS total_remaining,
        IFNULL(AVG(grand_total), 0) AS avg_aov
    FROM orders
");
$summary = $stmtSummary->fetch() ?: [];

$stmtItemsSummary = $pdo->query("
    SELECT
        IFNULL(SUM(oi.quantity), 0) AS total_units,
        IFNULL(SUM(CASE WHEN o.status NOT IN ('pending_receipt_review', 'pending_proof') THEN oi.quantity ELSE 0 END), 0) AS confirmed_units
    FROM order_items oi
    JOIN orders o ON o.id = oi.order_id
");
$itemsSummary = $stmtItemsSummary->fetch() ?: [];

$activeProductsCount = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE is_active = 1")->fetchColumn();
$wishlistStats = ['total_saved' => 0, 'customers_with_wishlist' => 0];
$topWishlisted = null;
try {
    $wishlistStats = $pdo->query("SELECT COUNT(*) AS total_saved, COUNT(DISTINCT user_id) AS customers_with_wishlist FROM wishlists")->fetch(PDO::FETCH_ASSOC) ?: $wishlistStats;
    $topWishlisted = $pdo->query("SELECT p.name_en, COUNT(w.id) AS saves FROM wishlists w INNER JOIN products p ON p.id = w.product_id GROUP BY w.product_id, p.name_en ORDER BY saves DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: null;
} catch (Throwable $e) {
}

$totalMatchingOrders = (int)($summary['total_orders'] ?? 0);
$confirmedOrders = (int)($summary['confirmed_orders'] ?? 0);
$totalAllRevenue = (float)($summary['total_all_revenue'] ?? 0);
$totalPaidNow = (float)($summary['total_paid_now'] ?? 0);
$totalRemaining = (float)($summary['total_remaining'] ?? 0);
$avgOrderValue = (float)($summary['avg_aov'] ?? 0);
$totalUnits = (int)($itemsSummary['total_units'] ?? 0);
$confirmedUnits = (int)($itemsSummary['confirmed_units'] ?? 0);

$totalPages = max(1, (int)ceil($totalMatchingOrders / $limit));
if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $limit;
}

$stmtOrders = $pdo->prepare("
    SELECT
        o.id,
        o.order_number,
        o.full_name,
        o.phone,
        o.email,
        o.city,
        o.governorate,
        o.grand_total,
        o.pay_now_amount,
        o.remaining_amount,
        o.status,
        o.created_at
    FROM orders o
    ORDER BY o.id DESC
    LIMIT :lim OFFSET :off
");
$stmtOrders->bindValue(':lim', $limit, PDO::PARAM_INT);
$stmtOrders->bindValue(':off', $offset, PDO::PARAM_INT);
$stmtOrders->execute();
$allOrders = $stmtOrders->fetchAll();

$stmtTopProducts = $pdo->query("
    SELECT
        p.id,
        p.slug,
        p.name_en,
        p.name_ar,
        COALESCE(p.base_price, 0) AS price,
        (
            SELECT pm.src
            FROM product_media pm
            WHERE pm.product_id = p.id AND pm.media_type = 'img'
            ORDER BY pm.sort_order ASC, pm.id ASC
            LIMIT 1
        ) AS main_img,
        p.detail_img,
        COALESCE(SUM(oi.quantity), 0) AS total_sales
    FROM products p
    LEFT JOIN order_items oi ON oi.product_id = p.id
    WHERE p.is_active = 1
    GROUP BY p.id, p.slug, p.name_en, p.name_ar, p.base_price, p.detail_img
    ORDER BY total_sales DESC, p.id ASC
    LIMIT 4
");
$topProducts = $stmtTopProducts->fetchAll();

$statusMeta = [
    'pending_receipt_review' => ['label' => 'Receipt Review', 'class' => 'bg-blue-100 text-blue-800'],
    'pending_proof'          => ['label' => 'Pending Proof',  'class' => 'bg-amber-100 text-amber-800'],
    'deposit_confirmed'      => ['label' => 'Deposit Paid',   'class' => 'bg-emerald-100 text-emerald-800'],
    'in_production'          => ['label' => 'In Production',  'class' => 'bg-orange-100 text-orange-800'],
    'shipped'                => ['label' => 'Shipped',        'class' => 'bg-purple-100 text-purple-800'],
    'completed'              => ['label' => 'Completed',      'class' => 'bg-green-100 text-green-800'],
];
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Dashboard — Gray Walls Admin</title>
<link rel="icon" href="../logo/gray-walls-G-charcoal.png">
<script src="https://cdn.tailwindcss.com"></script>
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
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
    .font-display { font-family: 'Cairo', sans-serif; letter-spacing: 0; }
</style>
</head>
<body class="bg-[#f5f3ef] text-black overflow-hidden flex h-screen">
<?php if (is_file(__DIR__ . '/includes/aside.php')) { include __DIR__ . '/includes/aside.php'; } ?>
<div id="sidebarOverlay" class="hidden fixed inset-0 bg-black/60 z-40 md:hidden"></div>
<main class="flex-1 flex flex-col h-full overflow-hidden">

    <?php if (is_file(__DIR__ . '/includes/header.php')): ?>
        <?php include __DIR__ . '/includes/header.php'; ?>
    <?php else: ?>
        <header class="h-16 bg-white border-b border-gray-200 px-6 flex items-center justify-between shrink-0">
            <div class="flex items-center gap-3">
                <button type="button" id="mobileMenuBtn" class="md:hidden p-2 border border-gray-200 text-black" aria-label="Open menu">
                    <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M3 7h18M3 12h18M3 17h18"/></svg>
                </button>
                <a href="../index.php" class="font-display text-lg font-black text-black">Gray Walls Admin</a>
            </div>
            <div class="flex items-center gap-4 text-xs font-bold">
                <span class="text-gray-500"><?= e((string)($_SESSION['gw_user']['full_name'] ?? 'Admin')) ?></span>
                <a href="../profile.php?logout=1" class="px-3 py-1.5 border border-gray-200 hover:border-black transition-colors">Sign Out</a>
            </div>
        </header>
    <?php endif; ?>

    <script>
        const sidebar = document.getElementById('adminSidebar');
        const overlay = document.getElementById('sidebarOverlay');
        const openBtn = document.getElementById('mobileMenuBtn');
        const closeBtn = document.getElementById('closeSidebarBtn');
        function openSidebar() {
            if (!sidebar) return;
            sidebar.classList.remove('hidden');
            sidebar.classList.add('flex', 'fixed', 'inset-y-0', 'left-0', 'z-50');
            if (overlay) overlay.classList.remove('hidden');
            document.body.classList.add('overflow-hidden');
        }
        function closeSidebar() {
            if (!sidebar) return;
            sidebar.classList.add('hidden');
            sidebar.classList.remove('flex', 'fixed', 'inset-y-0', 'left-0', 'z-50');
            if (overlay) overlay.classList.add('hidden');
            document.body.classList.remove('overflow-hidden');
        }
        if (openBtn) openBtn.addEventListener('click', openSidebar);
        if (closeBtn) closeBtn.addEventListener('click', closeSidebar);
        if (overlay) overlay.addEventListener('click', closeSidebar);
    </script>

    <div class="flex-1 overflow-y-auto p-6 md:p-10">

        <div class="mb-8 flex flex-col md:flex-row md:items-end justify-between gap-4">
            <div>
                <h1 class="font-display text-4xl font-black text-black mb-1">Overview & Reports</h1>
                <p class="text-sm text-gray-500 font-bold">Welcome to the Gray Walls store dashboard</p>
            </div>
            <div class="flex items-center gap-2.5">
                <a href="admin_payments.php" class="px-4 py-2 bg-white border border-gray-200 text-black text-[10px] tracking-[2px] hover:border-black transition-colors font-bold uppercase">
                    Receipts & Payments
                </a>
                <a href="../index.php" class="px-4 py-2 bg-black text-white text-[10px] tracking-[2px] hover:bg-gray-800 transition-colors font-bold uppercase inline-flex items-center gap-1.5">
                    Storefront
                </a>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 mb-10">

            <div class="bg-white p-6 border border-gray-100">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-[10px] tracking-[1px] text-gray-500 font-bold uppercase">Orders</h3>
                    <span class="w-8 h-8 bg-black text-white flex items-center justify-center rounded-sm">
                        <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
                    </span>
                </div>
                <p class="font-display text-3xl font-black text-black mb-2"><?= $totalMatchingOrders ?></p>
                <p class="text-xs text-green-600 flex items-center gap-1 font-bold">
                    <svg width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"></polyline></svg>
                    <?= $confirmedOrders ?> Confirmed
                </p>
            </div>

            <div class="bg-white p-6 border border-gray-100">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-[10px] tracking-[1px] text-gray-500 font-bold uppercase">Murals / Units Sold</h3>
                    <span class="w-8 h-8 bg-black text-white flex items-center justify-center rounded-sm">
                        <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path><polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline><line x1="12" y1="22.08" x2="12" y2="12"></line></svg>
                    </span>
                </div>
                <p class="font-display text-3xl font-black text-black mb-2"><?= $totalUnits ?></p>
                <p class="text-xs text-green-600 flex items-center gap-1 font-bold">
                    <svg width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"></polyline></svg>
                    <?= $confirmedUnits ?> Confirmed
                </p>
            </div>

            <div class="bg-white p-6 border border-gray-100">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-[10px] tracking-[1px] text-gray-500 font-bold uppercase">Paid Deposits</h3>
                    <span class="w-8 h-8 bg-[#f6f6f6] text-black flex items-center justify-center rounded-sm">
                        <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><line x1="12" y1="1" x2="12" y2="23"></line><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path></svg>
                    </span>
                </div>
                <p class="font-display text-2xl font-black text-black mb-2">
                    <?= e($currency . ' ' . number_format($totalPaidNow, $decimals)) ?>
                </p>
                <p class="text-xs text-gray-400 flex items-center gap-1 font-bold">
                    Grand Total: <?= e(number_format($totalAllRevenue, $decimals) . ' ' . $currency) ?>
                </p>
            </div>

            <div class="bg-white p-6 border border-gray-100">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-[10px] tracking-[1px] text-gray-500 font-bold uppercase">Remaining Balance</h3>
                    <span class="w-8 h-8 bg-[#f6f6f6] text-black flex items-center justify-center rounded-sm">
                        <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path><line x1="3" y1="6" x2="21" y2="6"></line><path d="M16 10a4 4 0 0 1-8 0"></path></svg>
                    </span>
                </div>
                <p class="font-display text-3xl font-black text-black mb-2"><?= e(number_format($totalRemaining, $decimals) . ' ' . $currency) ?></p>
                <p class="text-xs text-gray-400 flex items-center gap-1 font-bold">
                    Across <?= $totalMatchingOrders ?> orders
                </p>
            </div>

            <div class="bg-white p-6 border border-gray-100">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-[10px] tracking-[1px] text-gray-500 font-bold uppercase">Average Order Value (AOV)</h3>
                    <span class="w-8 h-8 bg-[#f6f6f6] text-black flex items-center justify-center rounded-sm">
                        <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M21 21H4.6a1 1 0 0 1-.7-1.7l4.5-4.5M16 3h5v5M15.5 8.5L21 3"></path></svg>
                    </span>
                </div>
                <p class="font-display text-3xl font-black text-black mb-2">
                    <?= e($currency . ' ' . number_format($avgOrderValue, $decimals)) ?>
                </p>
                <p class="text-xs text-gray-400 flex items-center gap-1 font-bold">
                    Average value overall
                </p>
            </div>

            <div class="bg-white p-6 border border-gray-100">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-[10px] tracking-[1px] text-gray-500 font-bold uppercase">Active Murals</h3>
                    <span class="w-8 h-8 bg-[#f6f6f6] text-black flex items-center justify-center rounded-sm">
                        <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"></path><line x1="7" y1="7" x2="7.01" y2="7"></line></svg>
                    </span>
                </div>
                <p class="font-display text-3xl font-black text-black mb-2"><?= $activeProductsCount ?></p>
                <p class="text-xs text-gray-400 flex items-center gap-1 font-bold">
                    Currently available in store
                </p>
            </div>

            <div class="bg-white p-6 border border-gray-100">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-[10px] tracking-[1px] text-gray-500 font-bold uppercase">Wishlist Saves</h3>
                    <span class="w-8 h-8 bg-[#f6f6f6] text-black flex items-center justify-center rounded-sm">
                        <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path></svg>
                    </span>
                </div>
                <p class="font-display text-3xl font-black text-black mb-2"><?= (int)($wishlistStats['total_saved'] ?? 0) ?></p>
                <p class="text-xs text-gray-400 flex items-center gap-1 font-bold truncate">
                    <?= (int)($wishlistStats['customers_with_wishlist'] ?? 0) ?> customers<?= $topWishlisted ? ' · Top: ' . e((string)$topWishlisted['name_en']) : '' ?>
                </p>
            </div>
        </div>

        <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">

            <div class="xl:col-span-2 bg-white border border-gray-100 flex flex-col justify-between">
                <div>
                    <div class="p-6 border-b border-gray-100 flex items-center justify-between">
                        <div>
                            <h2 class="font-display text-2xl font-black text-black">Recent Orders</h2>
                        </div>
                        <span class="text-xs text-gray-400 font-bold">Total Results: <?= $totalMatchingOrders ?></span>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse min-w-[700px]">
                            <thead>
                                <tr class="bg-[#fcfcfc] border-b border-gray-100 text-[10px] tracking-[1px] text-gray-500 uppercase">
                                    <th class="py-4 px-6 font-bold">Order #</th>
                                    <th class="py-4 px-6 font-bold">Customer & Phone</th>
                                    <th class="py-4 px-6 font-bold text-center">Status</th>
                                    <th class="py-4 px-6 font-bold text-right">Total</th>
                                </tr>
                            </thead>
                            <tbody class="text-sm">
                                <?php if (!empty($allOrders)): ?>
                                    <?php foreach ($allOrders as $row):
                                        $st = (string)($row['status'] ?? 'pending_proof');
                                        $meta = $statusMeta[$st] ?? ['label' => $st, 'class' => 'bg-gray-100 text-gray-800'];
                                        $ordNum = (string)($row['order_number'] ?? ('#' . (int)$row['id']));
                                    ?>
                                    <tr onclick="window.location.href='../order_receipt.php?order=<?= rawurlencode($ordNum) ?>'" class="border-b border-gray-50 hover:bg-[#f6f6f6] transition-colors cursor-pointer">
                                        <td class="py-4 px-6 font-black text-black"><?= e($ordNum) ?></td>
                                        <td class="py-4 px-6">
                                            <div class="font-bold text-black"><?= e((string)($row['full_name'] ?? 'Guest')) ?></div>
                                            <div class="text-xs text-gray-400 font-bold"><?= e((string)($row['phone'] ?: '---')) ?></div>
                                        </td>
                                        <td class="py-4 px-6 text-center">
                                            <span class="inline-block px-3 py-1 <?= e($meta['class']) ?> text-[10px] tracking-[1px] font-bold rounded-sm uppercase">
                                                <?= e($meta['label']) ?>
                                            </span>
                                        </td>
                                        <td class="py-4 px-6 text-right font-black text-black">
                                            <?= e($currency . ' ' . number_format((float)($row['grand_total'] ?? 0), $decimals)) ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="4" class="py-12 px-6 text-center text-gray-400 font-bold">No orders found</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <?php if ($totalPages > 1): ?>
                <?php
                    $queryParams = $_GET;
                    unset($queryParams['page']);
                    $pageUrl = static function (int $p) use ($queryParams): string {
                        return '?' . e(http_build_query(array_merge($queryParams, ['page' => $p])));
                    };
                    $btnBase = 'w-9 h-9 flex items-center justify-center border text-sm font-bold transition-colors';
                    $btnNormal = $btnBase . ' bg-white border-gray-200 text-gray-500 hover:bg-gray-50 hover:text-black';
                    $btnActive = $btnBase . ' bg-black border-black text-white';
                    $btnDisabled = $btnBase . ' bg-gray-50 border-gray-100 text-gray-300 cursor-not-allowed';
                    $iconPrev = '<svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><polyline points="15 18 9 12 15 6"></polyline></svg>';
                    $iconNext = '<svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><polyline points="9 18 15 12 9 6"></polyline></svg>';
                ?>
                <div class="p-4 border-t border-gray-100 bg-[#fcfcfc] flex flex-wrap items-center justify-between gap-3">
                    <div class="text-xs text-gray-500 font-bold">
                        Page <?= $page ?> of <?= $totalPages ?>
                    </div>
                    <nav class="flex items-center gap-2" aria-label="Pagination">
                        <?php if ($page > 1): ?>
                            <a href="<?= $pageUrl($page - 1) ?>" class="<?= $btnNormal ?>" aria-label="Previous"><?= $iconPrev ?></a>
                        <?php else: ?>
                            <span class="<?= $btnDisabled ?>" aria-disabled="true"><?= $iconPrev ?></span>
                        <?php endif; ?>

                        <?php
                            $winStart = max(1, $page - 1);
                            $winEnd = min($totalPages, $winStart + 2);
                            $winStart = max(1, $winEnd - 2);
                        ?>
                        <?php for ($i = $winStart; $i <= $winEnd; $i++): ?>
                            <?php if ($i === $page): ?>
                                <span class="<?= $btnActive ?>" aria-current="page"><?= $i ?></span>
                            <?php else: ?>
                                <a href="<?= $pageUrl($i) ?>" class="<?= $btnNormal ?>"><?= $i ?></a>
                            <?php endif; ?>
                        <?php endfor; ?>

                        <?php if ($page < $totalPages): ?>
                            <a href="<?= $pageUrl($page + 1) ?>" class="<?= $btnNormal ?>" aria-label="Next"><?= $iconNext ?></a>
                        <?php else: ?>
                            <span class="<?= $btnDisabled ?>" aria-disabled="true"><?= $iconNext ?></span>
                        <?php endif; ?>
                    </nav>
                </div>
                <?php endif; ?>
            </div>

            <div class="bg-white border border-gray-100 flex flex-col">
                <div class="p-6 border-b border-gray-100">
                    <h2 class="font-display text-2xl font-black text-black">Top Selling Murals</h2>
                </div>
                <div class="p-6 flex flex-col gap-6 flex-1">
                    <?php if (!empty($topProducts)): ?>
                        <?php foreach ($topProducts as $product): ?>
                            <?php $pImg = gwImg((string)($product['main_img'] ?: $product['detail_img'])); ?>
                            <div class="flex items-center gap-4">
                                <div class="w-16 h-16 bg-[#f6f6f6] flex items-center justify-center shrink-0 overflow-hidden">
                                    <img src="<?= e($pImg) ?>" alt="<?= e((string)$product['name_en']) ?>" class="w-full h-full object-cover" onerror="this.onerror=null;this.src='../assets/wall-art-hires.jpg'">
                                </div>
                                <div class="flex-1 min-w-0">
                                    <h4 class="text-sm font-bold text-black truncate"><?= e((string)$product['name_en']) ?></h4>
                                    <p class="text-xs text-gray-400 mt-0.5 font-bold"><?= (int)$product['total_sales'] ?> units sold</p>
                                </div>
                                <span class="text-sm font-black text-black"><?= e($currency . ' ' . number_format((float)$product['price'], $decimals)) ?></span>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="flex items-center justify-center h-full text-gray-400 font-bold text-sm">
                            No murals found
                        </div>
                    <?php endif; ?>
                </div>
                <div class="p-4 border-t border-gray-100 bg-[#fcfcfc] text-center">
                    <a href="../search.php" class="text-[10px] tracking-[1px] text-black hover:opacity-60 transition-opacity font-bold uppercase">View All Murals</a>
                </div>
            </div>
        </div>
    </div>
</main>
</body>
</html>