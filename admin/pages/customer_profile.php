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

$currency = 'EGP';
$decimals = 2;

$userId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$userId || (int)$userId <= 0) {
    header('Location: customers.php?tab=users');
    exit;
}
$userId = (int)$userId;

$userCols = $pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
$hasStreetAddr = in_array('street_address', $userCols, true);
$hasAddressLine = in_array('address_line', $userCols, true);
$hasGovCol = in_array('governorate', $userCols, true);

$addrExpr = $hasStreetAddr
    ? 'COALESCE(NULLIF(u.street_address, ""), "")'
    : ($hasAddressLine ? 'COALESCE(NULLIF(u.address_line, ""), "")' : '""');
$govExpr = $hasGovCol ? 'COALESCE(NULLIF(u.governorate, ""), "")' : '""';

$orderCols = $pdo->query("SHOW COLUMNS FROM orders")->fetchAll(PDO::FETCH_COLUMN);
$hasOrderUserId = in_array('user_id', $orderCols, true);
$hasOrderTotalCol = in_array('grand_total', $orderCols, true) ? 'o.grand_total' : (in_array('final_total', $orderCols, true) ? 'o.final_total' : '0');
$hasOrderPaymentCol = in_array('payment_method', $orderCols, true) ? 'o.payment_method' : '""';

$stmtTarget = $pdo->prepare("SELECT u.id, u.full_name, u.email, u.phone, u.city, u.is_active, u.created_at, {$addrExpr} AS street_addr, {$govExpr} AS gov_val FROM users u WHERE u.id = ? LIMIT 1");
$stmtTarget->execute([$userId]);
$targetUser = $stmtTarget->fetch();

if (!$targetUser) {
    http_response_code(404);
    exit('Customer not found.');
}

$targetEmail = strtolower(trim((string)($targetUser['email'] ?? '')));
$orderCond = $hasOrderUserId
    ? ($targetEmail !== '' ? '(o.user_id = ? OR LOWER(TRIM(o.email)) = ?)' : 'o.user_id = ?')
    : 'LOWER(TRIM(o.email)) = ?';
$orderParams = $hasOrderUserId
    ? ($targetEmail !== '' ? [$userId, $targetEmail] : [$userId])
    : [$targetEmail];

if (!$hasOrderUserId && $targetEmail === '') {
    $totalOrders = 0;
    $totalSpent = 0.0;
    $orders = [];
} else {
    $stmtStats = $pdo->prepare("
        SELECT COUNT(o.id) AS total_orders, COALESCE(SUM({$hasOrderTotalCol}), 0) AS total_spent
        FROM orders o
        WHERE {$orderCond}
    ");
    $stmtStats->execute($orderParams);
    $stRow = $stmtStats->fetch() ?: [];
    $totalOrders = (int)($stRow['total_orders'] ?? 0);
    $totalSpent = (float)($stRow['total_spent'] ?? 0);

    $stmtOrders = $pdo->prepare("
        SELECT o.id, o.order_number, o.status, o.created_at, {$hasOrderTotalCol} AS total_val, {$hasOrderPaymentCol} AS pay_method
        FROM orders o
        WHERE {$orderCond}
        ORDER BY o.id DESC
    ");
    $stmtOrders->execute($orderParams);
    $orders = $stmtOrders->fetchAll();
}

$statusBadges = [
    'pending_receipt_review' => ['label' => 'Receipt Review', 'class' => 'bg-blue-100 text-blue-800'],
    'pending_proof'          => ['label' => 'Pending Proof',  'class' => 'bg-amber-100 text-amber-800'],
    'deposit_confirmed'      => ['label' => 'Deposit Paid',   'class' => 'bg-emerald-100 text-emerald-800'],
    'in_production'          => ['label' => 'In Production',  'class' => 'bg-orange-100 text-orange-800'],
    'shipped'                => ['label' => 'Shipped',        'class' => 'bg-purple-100 text-purple-800'],
    'completed'              => ['label' => 'Completed',      'class' => 'bg-green-100 text-green-800'],
    'delivered'              => ['label' => 'Delivered',      'class' => 'bg-green-100 text-green-800'],
    'pending'                => ['label' => 'Pending',        'class' => 'bg-blue-100 text-blue-800'],
    'processing'             => ['label' => 'Processing',     'class' => 'bg-orange-100 text-orange-800'],
    'cancelled'              => ['label' => 'Cancelled',      'class' => 'bg-red-100 text-red-800'],
];

$isCustomerActive = (int)($targetUser['is_active'] ?? 1) === 1;
$displayLoc = trim((string)($targetUser['city'] ?? '')) !== ''
    ? (string)$targetUser['city']
    : (trim((string)($targetUser['gov_val'] ?? '')) !== '' ? (string)$targetUser['gov_val'] : '—');
$displayAddr = trim((string)($targetUser['street_addr'] ?? '')) !== '' ? (string)$targetUser['street_addr'] : '—';
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Profile — Gray Walls Admin</title>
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
                        body: ['Cairo', 'sans-serif']
                    }
                }
            }
        }
    </script>
    <style>
        body { font-family: 'Cairo', sans-serif; }
        .font-display { font-family: 'Cairo', sans-serif; letter-spacing: 0; }
        .custom-scrollbar::-webkit-scrollbar { height: 5px; width: 5px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: #f5f3ef; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #d1d5db; }
    </style>
</head>
<body class="bg-[#f5f3ef] text-black overflow-hidden flex h-screen">

<?php if (is_file(__DIR__ . '/../includes/aside.php')) { include __DIR__ . '/../includes/aside.php'; } ?>
<div id="sidebarOverlay" class="hidden fixed inset-0 bg-black/60 z-40 md:hidden"></div>

<main class="flex-1 flex flex-col h-full overflow-hidden">
<?php if (is_file(__DIR__ . '/../includes/header.php')) { include __DIR__ . '/../includes/header.php'; } ?>

    <div class="flex-1 overflow-y-auto p-6 md:p-10">

        <div class="mb-8 flex items-center justify-between gap-4">
            <div>
                <h2 class="font-display text-4xl font-black text-black mb-1">Customer Profile</h2>
                <p class="text-sm text-gray-500 font-bold">Viewing details and order history for #<?= (int)$targetUser['id'] ?></p>
            </div>
            <a href="customers.php?tab=users" class="px-5 py-2.5 bg-white border border-gray-200 text-xs font-bold uppercase tracking-wider hover:border-black transition-colors">
                Back to Customers
            </a>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-8">

            <div class="bg-white border border-gray-100 p-6 space-y-4">
                <div class="flex items-center gap-4 pb-4 border-b border-gray-100">
                    <div class="w-16 h-16 rounded-full bg-[#f6f6f6] border border-gray-200 flex items-center justify-center text-2xl font-black text-black shrink-0">
                        <?= e(mb_substr((string)($targetUser['full_name'] ?? '?'), 0, 1, 'UTF-8')) ?>
                    </div>
                    <div>
                        <h3 class="text-lg font-black text-black"><?= e((string)($targetUser['full_name'] ?? '')) ?></h3>
                        <span class="inline-block px-2.5 py-0.5 text-[10px] font-bold uppercase mt-1 <?= $isCustomerActive ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' ?>">
                            <?= $isCustomerActive ? 'Active' : 'Inactive' ?>
                        </span>
                    </div>
                </div>

                <div class="space-y-3 text-xs font-bold">
                    <div class="flex justify-between py-1 border-b border-gray-50">
                        <span class="text-gray-400">Email:</span>
                        <span class="text-black" dir="ltr"><?= e((string)($targetUser['email'] ?? '')) ?></span>
                    </div>
                    <div class="flex justify-between py-1 border-b border-gray-50">
                        <span class="text-gray-400">Phone:</span>
                        <span class="text-black" dir="ltr"><?= e((string)($targetUser['phone'] ?: '—')) ?></span>
                    </div>
                    <div class="flex justify-between py-1 border-b border-gray-50">
                        <span class="text-gray-400">City / Governorate:</span>
                        <span class="text-black"><?= e($displayLoc) ?></span>
                    </div>
                    <div class="flex justify-between py-1 border-b border-gray-50">
                        <span class="text-gray-400">Street Address:</span>
                        <span class="text-black truncate max-w-[200px]" title="<?= e($displayAddr) ?>"><?= e($displayAddr) ?></span>
                    </div>
                    <div class="flex justify-between py-1">
                        <span class="text-gray-400">Registration Date:</span>
                        <span class="text-black" dir="ltr"><?= e(!empty($targetUser['created_at']) ? date('Y-m-d H:i', strtotime((string)$targetUser['created_at'])) : '—') ?></span>
                    </div>
                </div>
            </div>

            <div class="lg:col-span-2 grid grid-cols-1 sm:grid-cols-2 gap-6">
                <div class="bg-white p-7 border border-gray-100 flex flex-col justify-between">
                    <div class="flex items-start justify-between">
                        <span class="text-xs font-bold text-gray-500 uppercase">Total Orders</span>
                        <div class="w-10 h-10 bg-[#f5f3ef] flex items-center justify-center text-black">
                            <i class="bi bi-box-seam text-lg"></i>
                        </div>
                    </div>
                    <div class="my-3">
                        <h3 class="text-4xl font-black text-black"><?= $totalOrders ?></h3>
                    </div>
                    <p class="text-xs font-bold text-gray-400">Placed orders for this customer</p>
                </div>

                <div class="bg-black p-7 text-white flex flex-col justify-between">
                    <div class="flex items-start justify-between">
                        <span class="text-xs font-bold text-gray-300 uppercase">Total Spent</span>
                        <div class="w-10 h-10 bg-white/10 flex items-center justify-center text-white">
                            <i class="bi bi-wallet2 text-lg"></i>
                        </div>
                    </div>
                    <div class="my-3">
                        <h3 class="text-3xl font-black text-white" dir="ltr"><?= e($currency . ' ' . number_format($totalSpent, $decimals)) ?></h3>
                    </div>
                    <p class="text-xs font-bold text-gray-400">Lifetime customer order value</p>
                </div>
            </div>

        </div>

        <div class="bg-white border border-gray-100">
            <div class="p-6 border-b border-gray-100 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <h3 class="font-display text-2xl font-black text-black">Customer Orders</h3>
                    <span class="inline-block border border-gray-200 px-2 py-0.5 text-[10px] tracking-[1px] font-bold text-gray-500 uppercase">
                        <?= count($orders) ?> Order(s)
                    </span>
                </div>
            </div>

            <div class="overflow-x-auto custom-scrollbar">
                <table class="w-full text-left border-collapse min-w-[800px]">
                    <thead>
                        <tr class="bg-[#fcfcfc] border-b border-gray-100 text-[10px] tracking-[1px] text-gray-500 uppercase">
                            <th class="py-4 px-6 font-bold">Order #</th>
                            <th class="py-4 px-6 font-bold">Status</th>
                            <th class="py-4 px-6 font-bold">Payment Method</th>
                            <th class="py-4 px-6 font-bold">Total Amount</th>
                            <th class="py-4 px-6 font-bold">Date</th>
                            <th class="py-4 px-6 font-bold text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="text-sm">
                        <?php if (!empty($orders)): ?>
                            <?php foreach ($orders as $ord):
                                $st = (string)($ord['status'] ?? 'pending_proof');
                                $badge = $statusBadges[$st] ?? ['label' => ucfirst(str_replace('_', ' ', $st)), 'class' => 'bg-gray-100 text-gray-800'];
                                $ordNum = (string)($ord['order_number'] ?? ('#' . (int)$ord['id']));
                                $receiptUrl = '../../order_receipt.php?order=' . rawurlencode($ordNum);
                            ?>
                            <tr class="border-b border-gray-50 hover:bg-[#f6f6f6] transition-colors">
                                <td class="py-4 px-6 font-black text-black">
                                    <a href="<?= e($receiptUrl) ?>" class="hover:underline">
                                        <?= e($ordNum) ?>
                                    </a>
                                </td>
                                <td class="py-4 px-6">
                                    <span class="inline-block px-2.5 py-1 text-[10px] tracking-[1px] font-bold uppercase <?= e($badge['class']) ?>">
                                        <?= e($badge['label']) ?>
                                    </span>
                                </td>
                                <td class="py-4 px-6 text-gray-600 font-semibold">
                                    <?= e((string)($ord['pay_method'] ?: '—')) ?>
                                </td>
                                <td class="py-4 px-6 font-black text-black" dir="ltr">
                                    <?= e($currency . ' ' . number_format((float)($ord['total_val'] ?? 0), $decimals)) ?>
                                </td>
                                <td class="py-4 px-6 text-gray-500 font-bold whitespace-nowrap" dir="ltr">
                                    <?= e(!empty($ord['created_at']) ? date('Y-m-d H:i', strtotime((string)$ord['created_at'])) : '—') ?>
                                </td>
                                <td class="py-4 px-6 text-center">
                                    <a href="<?= e($receiptUrl) ?>" class="inline-flex items-center justify-center w-8 h-8 border border-gray-200 text-gray-400 hover:border-black hover:text-black transition-all" title="View Receipt">
                                        <i class="bi bi-eye"></i>
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="py-16 text-center text-gray-400 font-bold text-sm">
                                    No orders found for this customer.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</main>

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

</body>
</html>