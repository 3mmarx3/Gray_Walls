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

$role = strtolower((string)($_SESSION['gw_user']['role'] ?? ''));
$isAdmin = !empty($_SESSION['gw_user']) && in_array($role, ['admin', 'super_admin'], true);
if (!$isAdmin) {
    header('Location: ../auth/login.php');
    exit;
}
$isSuperAdmin = ($role === 'super_admin') || $isAdmin;

if (empty($_SESSION['gw_csrf'])) {
    $_SESSION['gw_csrf'] = bin2hex(random_bytes(32));
}
$csrfToken = (string)$_SESSION['gw_csrf'];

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

$redirectBack = static function (): void {
    $q = [];
    if (!empty($_POST['return_query'])) {
        parse_str((string)$_POST['return_query'], $q);
    }
    $url = 'orders.php';
    if (!empty($q)) {
        $url .= '?' . http_build_query($q);
    }
    header('Location: ' . $url);
    exit;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_order_actions'], $_POST['action_order_id'])) {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedToken)) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }

    $orderId = (int)$_POST['action_order_id'];
    $newStatus = (string)($_POST['status'] ?? '');
    if ($orderId > 0 && in_array($newStatus, $allowedStatuses, true)) {
        $pdo->beginTransaction();
        $upd = $pdo->prepare('UPDATE orders SET status = ? WHERE id = ?');
        $upd->execute([$newStatus, $orderId]);
        $pdo->commit();
    }
    $redirectBack();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_order'])) {
    if (!$isSuperAdmin) {
        http_response_code(403);
        exit('Security Error: Deleting orders is restricted to Admins only.');
    }
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedToken)) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }

    $delId = (int)$_POST['delete_order'];
    if ($delId > 0) {
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM order_items WHERE order_id = ?')->execute([$delId]);
        $pdo->prepare('DELETE FROM orders WHERE id = ?')->execute([$delId]);
        $pdo->commit();
    }
    header('Location: orders.php');
    exit;
}

$search = isset($_GET['search']) ? trim((string)$_GET['search']) : '';
$filterStatus = isset($_GET['status']) ? (string)$_GET['status'] : '';
$conditions = [];
$params = [];

if ($search !== '') {
    $conditions[] = '(o.order_number LIKE ? OR o.full_name LIKE ? OR o.phone LIKE ? OR o.email LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($filterStatus !== '' && in_array($filterStatus, $allowedStatuses, true)) {
    $conditions[] = 'o.status = ?';
    $params[] = $filterStatus;
}

$where = $conditions ? ('WHERE ' . implode(' AND ', $conditions)) : '';
$hasFilters = ($search !== '' || $filterStatus !== '');

$stmtStats = $pdo->prepare("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN status IN ('pending_receipt_review', 'pending_proof') THEN 1 ELSE 0 END) AS pending,
        IFNULL(SUM(pay_now_amount), 0) AS total_paid_now,
        IFNULL(SUM(grand_total), 0) AS total_revenue
    FROM orders o
    $where
");
$stmtStats->execute($params);
$stats = $stmtStats->fetch() ?: [];

$allowedLimits = [10, 25, 50, 100];
$limit = (isset($_GET['limit']) && in_array((int)$_GET['limit'], $allowedLimits, true)) ? (int)$_GET['limit'] : 25;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $limit;

$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM orders o $where");
$stmtCount->execute($params);
$totalOrders = (int)$stmtCount->fetchColumn();
$totalPages = max(1, (int)ceil($totalOrders / $limit));
if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $limit;
}

$sqlOrders = "
    SELECT o.*, pm.name_en AS pm_en, pm.name_ar AS pm_ar,
           (SELECT COUNT(*) FROM order_items oi WHERE oi.order_id = o.id) AS total_items_count,
           (SELECT SUM(CASE WHEN COALESCE(oi.is_custom_design, 0) = 1 THEN 1 ELSE 0 END) FROM order_items oi WHERE oi.order_id = o.id) AS custom_items_count
    FROM orders o
    LEFT JOIN payment_methods pm ON pm.code = o.payment_method
    $where
    ORDER BY o.id DESC
    LIMIT ? OFFSET ?
";
$stmtOrders = $pdo->prepare($sqlOrders);
$bindIdx = 1;
foreach ($params as $val) {
    $stmtOrders->bindValue($bindIdx++, $val, PDO::PARAM_STR);
}
$stmtOrders->bindValue($bindIdx++, $limit, PDO::PARAM_INT);
$stmtOrders->bindValue($bindIdx++, $offset, PDO::PARAM_INT);
$stmtOrders->execute();
$orders = $stmtOrders->fetchAll();

$returnQuery = http_build_query(array_filter([
    'search' => $search !== '' ? $search : null,
    'status' => $filterStatus !== '' ? $filterStatus : null,
    'page'   => $page > 1 ? $page : null,
    'limit'  => $limit !== 25 ? $limit : null,
]));

function buildUrl(array $overrides = []): string {
    $q = array_merge($_GET, $overrides);
    $filtered = array_filter($q, static fn($v) => $v !== '' && $v !== null);
    return '?' . http_build_query($filtered);
}
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Orders — Gray Walls Admin</title>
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
#orderModal { display: none; }
#orderModal.open { display: flex; }
</style>
</head>
<body class="bg-[#f5f3ef] text-black overflow-hidden flex h-screen">
<?php if (is_file(__DIR__ . '/../includes/aside.php')) { include __DIR__ . '/../includes/aside.php'; } ?>
<div id="sidebarOverlay" class="hidden fixed inset-0 bg-black/60 z-40 md:hidden"></div>
<main class="flex-1 flex flex-col h-full overflow-hidden">
<?php if (is_file(__DIR__ . '/../includes/header.php')) { include __DIR__ . '/../includes/header.php'; } ?>
<div class="flex-1 overflow-y-auto p-6 md:p-10">
    <div class="mb-10 flex flex-col sm:flex-row sm:items-end justify-between gap-4">
        <div>
            <h2 class="font-display text-4xl font-black text-black mb-1">Orders</h2>
            <p class="text-sm text-gray-500 font-bold">Manage and track Gray Walls customer orders</p>
        </div>
        <a href="admin_payments.php" class="h-11 px-5 inline-flex items-center justify-center gap-2 bg-black text-white text-xs font-bold hover:bg-gray-800 transition-colors">
            <i class="fa-solid fa-receipt"></i> Receipts & Deposits
        </a>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5 mb-10">
        <div class="bg-white p-6 border border-gray-100">
            <div class="flex items-center justify-between mb-5">
                <h3 class="text-[11px] tracking-[1px] text-gray-500 font-bold uppercase">Total Orders</h3>
                <span class="w-9 h-9 bg-black text-white flex items-center justify-center"><i class="fa-solid fa-box text-xs"></i></span>
            </div>
            <p class="font-display text-3xl font-black text-black mb-1"><?= (int)($stats['total'] ?? 0) ?></p>
            <p class="text-xs text-gray-400 font-bold">All registered orders</p>
        </div>
        <div class="bg-white p-6 border border-gray-100">
            <div class="flex items-center justify-between mb-5">
                <h3 class="text-[11px] tracking-[1px] text-gray-500 font-bold uppercase">Paid Deposits</h3>
                <span class="w-9 h-9 bg-black text-white flex items-center justify-center"><i class="fa-solid fa-coins text-xs"></i></span>
            </div>
            <p class="font-display text-3xl font-black text-black mb-1"><?= e($currency . ' ' . number_format((float)($stats['total_paid_now'] ?? 0), $decimals)) ?></p>
            <p class="text-xs text-gray-400 font-bold">Order Value: <?= e(number_format((float)($stats['total_revenue'] ?? 0), $decimals) . ' ' . $currency) ?></p>
        </div>
        <div class="bg-white p-6 border border-gray-100">
            <div class="flex items-center justify-between mb-5">
                <h3 class="text-[11px] tracking-[1px] text-gray-500 font-bold uppercase">Pending Action</h3>
                <span class="w-9 h-9 bg-black text-white flex items-center justify-center"><i class="fa-solid fa-clock text-xs"></i></span>
            </div>
            <p class="font-display text-3xl font-black text-black mb-1"><?= (int)($stats['pending'] ?? 0) ?></p>
            <p class="text-xs text-amber-600 font-bold">Receipt review or proof</p>
        </div>
    </div>

    <div class="bg-white border border-gray-100">
        <div class="p-6 md:p-8 border-b border-gray-100 flex flex-col gap-6">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-5">
                <div>
                    <h3 class="font-display text-2xl font-black text-black">Orders History</h3>
                    <p class="text-xs text-gray-400 font-bold mt-1">Click on any order row to open full order &amp; custom wall design details</p>
                </div>
            </div>

            <form method="GET" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 p-4 bg-[#fafafa] border border-gray-100">
                <div class="relative lg:col-span-2">
                    <span class="absolute top-1/2 -translate-y-1/2 left-4 pointer-events-none">
                        <i class="fa-solid fa-search text-gray-400 text-xs"></i>
                    </span>
                    <input type="text" name="search" value="<?= e($search) ?>"
                           placeholder="Search by Order # / Name / Phone / Email..."
                           class="h-11 w-full border border-gray-200 bg-white pl-10 pr-4 text-sm font-bold text-black placeholder-gray-400 outline-none focus:border-black transition-colors">
                </div>
                <select name="status" class="h-11 border border-gray-200 bg-white px-3 text-xs font-bold text-black outline-none focus:border-black">
                    <option value="">All Statuses</option>
                    <?php foreach ($allowedStatuses as $s): ?>
                        <option value="<?= e($s) ?>" <?= $filterStatus === $s ? 'selected' : '' ?>><?= e($statusLabels[$s]) ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="flex items-center gap-2">
                    <button type="submit" class="h-11 flex-1 px-5 bg-black text-white text-xs font-bold hover:bg-gray-800 transition-colors whitespace-nowrap cursor-pointer">Apply</button>
                    <?php if ($hasFilters): ?>
                    <a href="orders.php" title="Clear Filters" class="h-11 w-11 flex items-center justify-center text-gray-500 hover:text-black border border-gray-200 bg-white shrink-0">
                        <i class="fa-solid fa-xmark text-xs"></i>
                    </a>
                    <?php endif; ?>
                </div>
            </form>
        </div>

        <div class="overflow-x-auto custom-scrollbar">
            <table class="w-full text-left border-separate border-spacing-0 min-w-[820px]">
                <thead>
                    <tr class="bg-[#fcfcfc] text-[11px] text-gray-500">
                        <th class="py-4 px-4 font-bold border-b border-gray-100 whitespace-nowrap">Order #</th>
                        <th class="py-4 px-4 font-bold border-b border-gray-100 whitespace-nowrap">Customer</th>
                        <th class="py-4 px-4 font-bold border-b border-gray-100 whitespace-nowrap">Grand Total</th>
                        <th class="py-4 px-4 font-bold border-b border-gray-100 whitespace-nowrap">Date</th>
                        <th class="py-4 px-4 font-bold text-center border-b border-gray-100 whitespace-nowrap">Status</th>
                        <th class="py-4 px-4 font-bold text-center border-b border-gray-100 whitespace-nowrap">Actions</th>
                    </tr>
                </thead>
                <tbody class="text-sm">
                    <?php if (!empty($orders)): ?>
                        <?php foreach ($orders as $row):
                            $rowStatus = (string)($row['status'] ?? 'pending_proof');
                            $stClass = $statusClasses[$rowStatus] ?? 'bg-gray-50 text-gray-700 border-gray-200';
                            $stLabel = $statusLabels[$rowStatus] ?? $rowStatus;
                            $oid = (int)$row['id'];
                            $ordNum = (string)($row['order_number'] ?? ('#' . $oid));
                            $phoneClean = preg_replace('/[^0-9]/', '', (string)($row['phone'] ?? ''));
                            $customItemsCount = (int)($row['custom_items_count'] ?? 0);
                            $totalItemsCount = (int)($row['total_items_count'] ?? 0);
                        ?>
                        <tr data-href="order_details.php?id=<?= $oid ?>" class="bg-white hover:bg-[#f0eeea] transition-colors cursor-pointer">
                            <td class="py-6 px-4 border-b border-gray-100 align-middle">
                                <a href="order_details.php?id=<?= $oid ?>" class="block font-black text-black whitespace-nowrap hover:underline"><?= e($ordNum) ?></a>
                                <?php if ($customItemsCount > 0): ?>
                                    <span class="inline-flex items-center gap-1 mt-1.5 px-2 py-0.5 bg-[#765338]/10 border border-[#765338]/30 text-[#765338] text-[10px] font-extrabold uppercase tracking-wide whitespace-nowrap">
                                        <i class="fa-solid fa-wand-magic-sparkles text-[9px]"></i> Custom Design (<?= $customItemsCount ?>)
                                    </span>
                                <?php elseif ($totalItemsCount > 0): ?>
                                    <span class="block mt-1 text-[11px] font-bold text-gray-400 whitespace-nowrap"><?= $totalItemsCount ?> item(s)</span>
                                <?php endif; ?>
                            </td>

                            <td class="py-6 px-4 border-b border-gray-100 align-middle">
                                <span class="block font-black text-gray-900 text-sm whitespace-nowrap"><?= e((string)($row['full_name'] ?? 'N/A')) ?></span>
                                <span class="block mt-1.5 text-xs font-bold text-gray-400 whitespace-nowrap">
                                    <i class="fa-solid fa-phone text-[10px] mr-1"></i><?= e((string)($row['phone'] ?: '---')) ?>
                                </span>
                            </td>

                            <td class="py-6 px-4 border-b border-gray-100 align-middle whitespace-nowrap">
                                <span class="block font-black text-black"><?= e(number_format((float)($row['grand_total'] ?? 0), $decimals) . ' ' . $currency) ?></span>
                                <span class="block text-[11px] font-bold text-gray-400 mt-1">Paid: <?= e(number_format((float)($row['pay_now_amount'] ?? 0), $decimals)) ?> · Rem: <?= e(number_format((float)($row['remaining_amount'] ?? 0), $decimals)) ?></span>
                            </td>

                            <td class="py-6 px-4 border-b border-gray-100 align-middle whitespace-nowrap">
                                <span class="block text-xs font-black text-black"><?= e(date('Y-m-d', strtotime((string)$row['created_at']))) ?></span>
                                <span class="block text-[11px] font-bold text-gray-400 mt-1"><?= e(date('h:i A', strtotime((string)$row['created_at']))) ?></span>
                            </td>

                            <td class="py-6 px-4 text-center border-b border-gray-100 align-middle">
                                <span class="inline-block px-3 py-1.5 border <?= e($stClass) ?> text-[11px] font-bold whitespace-nowrap"><?= e($stLabel) ?></span>
                            </td>

                            <td class="py-6 px-4 border-b border-gray-100 align-middle">
                                <div class="flex items-center justify-center gap-1.5">
                                    <a href="order_details.php?id=<?= $oid ?>" title="View Order Details"
                                       class="w-9 h-9 flex items-center justify-center border border-gray-200 text-gray-700 hover:border-black hover:bg-black hover:text-white transition-all">
                                        <i class="fa-solid fa-eye text-sm"></i>
                                    </a>

                                    <?php if ($phoneClean !== ''): ?>
                                    <a href="https://wa.me/<?= e($phoneClean) ?>" target="_blank" rel="noopener" title="WhatsApp"
                                       class="w-9 h-9 flex items-center justify-center border border-green-200 text-green-600 hover:border-green-600 hover:bg-green-50 transition-all">
                                        <i class="fa-brands fa-whatsapp text-sm"></i>
                                    </a>
                                    <?php endif; ?>

                                    <button type="button" title="Update Status"
                                        onclick="openOrderModal(<?= $oid ?>, '<?= e($rowStatus) ?>', '<?= e($ordNum) ?>')"
                                        class="w-9 h-9 flex items-center justify-center border border-gray-200 text-gray-500 hover:border-black hover:text-black transition-all cursor-pointer">
                                        <i class="fa-solid fa-pen text-sm"></i>
                                    </button>

                                    <?php if ($isSuperAdmin): ?>
                                    <form method="POST" action="orders.php" class="inline-block m-0 p-0" onsubmit="return confirm('Are you sure you want to delete this order?')">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                        <input type="hidden" name="delete_order" value="<?= $oid ?>">
                                        <button type="submit" title="Delete" class="w-9 h-9 flex items-center justify-center border border-gray-200 text-gray-400 hover:border-red-500 hover:text-red-500 transition-all bg-transparent cursor-pointer">
                                            <i class="fa-solid fa-trash text-sm"></i>
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="py-20 text-center text-gray-400 font-bold text-sm">
                                <?= $hasFilters ? 'No orders match the selected filters' : 'No orders found' ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="flex flex-col sm:flex-row items-center justify-between p-6 border-t border-gray-100 gap-4">
            <p class="text-xs text-gray-400 font-bold">
                Showing <?= count($orders) ?> of <?= $totalOrders ?> total orders
            </p>
            <?php if ($totalPages > 1): ?>
            <div class="flex items-center gap-1">
                <?php if ($page > 1): ?>
                    <a href="<?= e(buildUrl(['page' => $page - 1])) ?>" class="w-9 h-9 flex items-center justify-center bg-white text-gray-500 border border-gray-200 hover:border-black hover:text-black transition-all">
                        <i class="fa-solid fa-chevron-left text-xs"></i>
                    </a>
                <?php else: ?>
                    <span class="w-9 h-9 flex items-center justify-center bg-gray-50 text-gray-300 border border-gray-100 cursor-not-allowed">
                        <i class="fa-solid fa-chevron-left text-xs"></i>
                    </span>
                <?php endif; ?>

                <?php
                $visiblePages = 3;
                $startPage = max(1, $page - 1);
                $endPage = min($totalPages, $startPage + $visiblePages - 1);
                if ($endPage - $startPage + 1 < $visiblePages) {
                    $startPage = max(1, $endPage - $visiblePages + 1);
                }
                for ($i = $startPage; $i <= $endPage; $i++):
                ?>
                    <a href="<?= e(buildUrl(['page' => $i])) ?>"
                       class="w-9 h-9 flex items-center justify-center text-xs font-bold border transition-all
                            <?= $page === $i ? 'bg-black text-white border-black' : 'bg-white text-gray-500 border-gray-200 hover:border-black hover:text-black' ?>">
                        <?= $i ?>
                    </a>
                <?php endfor; ?>

                <?php if ($page < $totalPages): ?>
                    <a href="<?= e(buildUrl(['page' => $page + 1])) ?>" class="w-9 h-9 flex items-center justify-center bg-white text-gray-500 border border-gray-200 hover:border-black hover:text-black transition-all">
                        <i class="fa-solid fa-chevron-right text-xs"></i>
                    </a>
                <?php else: ?>
                    <span class="w-9 h-9 flex items-center justify-center bg-gray-50 text-gray-300 border border-gray-100 cursor-not-allowed">
                        <i class="fa-solid fa-chevron-right text-xs"></i>
                    </span>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>
</main>

<div id="orderModal" class="fixed inset-0 z-50 items-center justify-center bg-black/50 p-4">
    <div class="bg-white w-full max-w-md border border-gray-200">
        <div class="flex items-center justify-between p-5 border-b border-gray-100">
            <h3 class="text-lg font-black text-black" id="modalTitle">Manage Order</h3>
            <button type="button" onclick="closeOrderModal()" class="w-8 h-8 flex items-center justify-center border border-gray-200 text-gray-500 hover:border-black hover:text-black cursor-pointer">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
        <form method="POST" action="orders.php" class="p-5 space-y-5">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="save_order_actions" value="1">
            <input type="hidden" name="action_order_id" id="modalOrderId" value="">
            <input type="hidden" name="return_query" value="<?= e($returnQuery) ?>">

            <div>
                <label class="block text-xs font-bold text-gray-500 mb-2">Order Status</label>
                <select name="status" id="modalStatus" class="w-full h-11 border border-gray-200 bg-[#f9f9f9] px-3 text-sm font-bold text-black outline-none focus:border-black focus:bg-white">
                    <?php foreach ($allowedStatuses as $s): ?>
                        <option value="<?= e($s) ?>"><?= e($statusLabels[$s]) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="flex items-center gap-3 pt-2 border-t border-gray-100">
                <button type="submit" class="h-11 px-6 bg-black text-white text-xs font-bold tracking-[1px] hover:bg-gray-800 transition-colors cursor-pointer">Save</button>
                <button type="button" onclick="closeOrderModal()" class="h-11 px-6 border border-gray-200 bg-white text-xs font-bold text-black hover:border-black transition-colors cursor-pointer">Cancel</button>
            </div>
        </form>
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

function openOrderModal(id, status, orderNum) {
    document.getElementById('modalOrderId').value = id;
    document.getElementById('modalTitle').textContent = 'Manage Order ' + (orderNum || ('#' + id));
    const select = document.getElementById('modalStatus');
    const exists = Array.prototype.some.call(select.options, function (o) { return o.value === status; });
    select.value = exists ? status : 'pending_proof';
    document.getElementById('orderModal').classList.add('open');
    document.body.style.overflow = 'hidden';
}

function closeOrderModal() {
    document.getElementById('orderModal').classList.remove('open');
    document.body.style.overflow = '';
}

document.getElementById('orderModal').addEventListener('click', function (e) {
    if (e.target === this) closeOrderModal();
});

document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('tr[data-href]').forEach(function (tr) {
        tr.addEventListener('click', function (e) {
            if (e.target.closest('a, button, input, label, select, form')) return;
            window.location.href = tr.getAttribute('data-href');
        });
    });
});
</script>
</body>
</html>