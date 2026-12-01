<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/session.php';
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

function gwReceiptHref(string $src): string {
    if ($src === '') {
        return '';
    }
    if (strpos($src, 'http://') === 0 || strpos($src, 'https://') === 0 || strpos($src, '/') === 0 || strpos($src, '../') === 0) {
        return $src;
    }
    return ltrim($src, './');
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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_payment_method'])) {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedToken)) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }

    $codeRaw = strtolower(trim((string)($_POST['code'] ?? '')));
    $code = preg_replace('/[^a-z0-9_]+/', '_', $codeRaw);
    $code = trim((string)$code, '_');
    $nameEn = trim((string)($_POST['name_en'] ?? ''));
    $nameAr = trim((string)($_POST['name_ar'] ?? ''));
    $accountLabel = trim((string)($_POST['account_label'] ?? ''));
    $accountValue = trim((string)($_POST['account_value'] ?? ''));
    $instructionsEn = trim((string)($_POST['instructions_en'] ?? ''));
    $instructionsAr = trim((string)($_POST['instructions_ar'] ?? ''));
    $requiresReceipt = !empty($_POST['requires_receipt']) ? 1 : 0;
    $isActive = !empty($_POST['is_active']) ? 1 : 0;
    $sortOrder = (int)($_POST['sort_order'] ?? 0);

    if ($nameEn === '' && $nameAr !== '') {
        $nameEn = $nameAr;
    }
    if ($nameAr === '' && $nameEn !== '') {
        $nameAr = $nameEn;
    }
    if ($code === '' && $nameEn !== '') {
        $code = trim((string)preg_replace('/[^a-z0-9_]+/', '_', strtolower($nameEn)), '_');
    }
    if ($code === '') {
        $code = 'method_' . time();
    }

    if ($nameEn !== '') {
        $stmt = $pdo->prepare("
            INSERT INTO payment_methods (
                code, name_en, name_ar, account_label, account_value,
                instructions_en, instructions_ar, requires_receipt, is_active, sort_order
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                name_en = VALUES(name_en),
                name_ar = VALUES(name_ar),
                account_label = VALUES(account_label),
                account_value = VALUES(account_value),
                instructions_en = VALUES(instructions_en),
                instructions_ar = VALUES(instructions_ar),
                requires_receipt = VALUES(requires_receipt),
                is_active = VALUES(is_active),
                sort_order = VALUES(sort_order)
        ");
        $stmt->execute([
            $code,
            $nameEn,
            $nameAr,
            $accountLabel !== '' ? $accountLabel : null,
            $accountValue !== '' ? $accountValue : null,
            $instructionsEn !== '' ? $instructionsEn : null,
            $instructionsAr !== '' ? $instructionsAr : null,
            $requiresReceipt,
            $isActive,
            $sortOrder,
        ]);
        $_SESSION['pay_flash'] = ['type' => 'success', 'msg' => 'Payment method saved successfully.'];
    }

    header('Location: admin_payments.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_method'])) {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedToken)) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }

    $mid = (int)($_POST['toggle_method'] ?? 0);
    if ($mid > 0) {
        $pdo->prepare("UPDATE payment_methods SET is_active = 1 - is_active WHERE id = ?")->execute([$mid]);
        $_SESSION['pay_flash'] = ['type' => 'success', 'msg' => 'Payment method status updated.'];
    }

    header('Location: admin_payments.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_method'])) {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedToken)) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }

    $mid = (int)($_POST['delete_method'] ?? 0);
    if ($mid > 0) {
        $pdo->prepare("DELETE FROM payment_methods WHERE id = ?")->execute([$mid]);
        $_SESSION['pay_flash'] = ['type' => 'success', 'msg' => 'Payment method removed.'];
    }

    header('Location: admin_payments.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['review_order'])) {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedToken)) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }

    $oid = (int)($_POST['order_id'] ?? 0);
    $decision = (string)($_POST['decision'] ?? '');
    if ($oid > 0) {
        if ($decision === 'approve_deposit') {
            $pdo->prepare("UPDATE orders SET status = 'deposit_confirmed' WHERE id = ?")->execute([$oid]);
            $_SESSION['pay_flash'] = ['type' => 'success', 'msg' => 'Deposit receipt approved and order marked as Deposit Confirmed.'];
        } elseif ($decision === 'start_production') {
            $pdo->prepare("UPDATE orders SET status = 'in_production' WHERE id = ?")->execute([$oid]);
            $_SESSION['pay_flash'] = ['type' => 'success', 'msg' => 'Order moved to In Production.'];
        } elseif ($decision === 'mark_completed') {
            $pdo->prepare("UPDATE orders SET status = 'completed' WHERE id = ?")->execute([$oid]);
            $_SESSION['pay_flash'] = ['type' => 'success', 'msg' => 'Order marked as Completed.'];
        } elseif ($decision === 'reject_receipt') {
            $pdo->prepare("UPDATE orders SET status = 'pending_receipt_review' WHERE id = ?")->execute([$oid]);
            $_SESSION['pay_flash'] = ['type' => 'error', 'msg' => 'Receipt flagged for re-review / resubmission.'];
        }
    }

    header('Location: admin_payments.php');
    exit;
}

$methods = $pdo->query("SELECT * FROM payment_methods ORDER BY sort_order ASC, id ASC")->fetchAll();

$receiptOrders = $pdo->query("
    SELECT o.*, pm.name_en AS pm_en, pm.name_ar AS pm_ar
    FROM orders o
    LEFT JOIN payment_methods pm ON pm.code = o.payment_method
    ORDER BY o.id DESC
")->fetchAll();

$totalPaidNow = 0.0;
$totalRemaining = 0.0;
$pendingReceiptCount = 0;
foreach ($receiptOrders as $ro) {
    $totalPaidNow += (float)($ro['pay_now_amount'] ?? 0);
    $totalRemaining += (float)($ro['remaining_amount'] ?? 0);
    if (($ro['status'] ?? '') === 'pending_receipt_review') {
        $pendingReceiptCount++;
    }
}

$activeMethodsCount = count(array_filter($methods, static fn($m) => !empty($m['is_active'])));

$statusBadges = [
    'pending_receipt_review' => ['label' => 'Receipt Review', 'class' => 'bg-blue-50 text-blue-700 border-blue-200'],
    'pending_proof'          => ['label' => 'Pending Proof',  'class' => 'bg-amber-50 text-amber-700 border-amber-200'],
    'deposit_confirmed'      => ['label' => 'Deposit Paid',   'class' => 'bg-emerald-50 text-emerald-700 border-emerald-200'],
    'in_production'          => ['label' => 'In Production',  'class' => 'bg-orange-50 text-orange-700 border-orange-200'],
    'shipped'                => ['label' => 'Shipped',        'class' => 'bg-violet-50 text-violet-700 border-violet-200'],
    'completed'              => ['label' => 'Completed',      'class' => 'bg-green-50 text-green-700 border-green-200'],
];

$payFlash = $_SESSION['pay_flash'] ?? null;
unset($_SESSION['pay_flash']);

$asideCandidates = [
    __DIR__ . '/admin/includes/aside.php',
    __DIR__ . '/includes/aside.php',
    __DIR__ . '/../admin/includes/aside.php',
];
$asideFile = null;
foreach ($asideCandidates as $cand) {
    if (is_file($cand)) {
        $asideFile = $cand;
        break;
    }
}

$headerCandidates = [
    __DIR__ . '/admin/includes/header.php',
    __DIR__ . '/includes/header.php',
    __DIR__ . '/../admin/includes/header.php',
];
$headerFile = null;
foreach ($headerCandidates as $cand) {
    if (is_file($cand)) {
        $headerFile = $cand;
        break;
    }
}
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Payments & Receipts — Gray Walls Admin</title>
<link rel="icon" href="logo/gray-walls-G-charcoal.png">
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
    padding: 0 1rem;
    font-size: 0.875rem;
    font-weight: 600;
    color: #111;
    outline: none;
    transition: border-color .15s, background .15s;
    font-family: 'Cairo', sans-serif;
}
.field-input:focus { border-color: #111; background: #fff; }
#addPaymentModal { display: none; }
#addPaymentModal.open { display: flex; }
</style>
</head>
<body class="bg-[#f5f3ef] text-black overflow-hidden flex h-screen">

<?php if ($asideFile !== null) { include $asideFile; } ?>
<div id="sidebarOverlay" class="hidden fixed inset-0 bg-black/60 z-40 md:hidden"></div>

<main class="flex-1 flex flex-col h-full overflow-hidden">
<?php if ($headerFile !== null): ?>
    <?php include $headerFile; ?>
<?php else: ?>
    <header class="h-16 bg-white border-b border-gray-200 px-6 flex items-center justify-between shrink-0">
        <div class="flex items-center gap-3">
            <button type="button" id="mobileMenuBtn" class="md:hidden p-2 border border-gray-200 text-black cursor-pointer" aria-label="Open menu">
                <i class="fa-solid fa-bars"></i>
            </button>
            <a href="index.php" class="font-display text-lg font-black text-black">Gray Walls Admin</a>
        </div>
        <div class="flex items-center gap-4 text-xs font-bold">
            <span class="text-gray-500"><?= e((string)($_SESSION['gw_user']['full_name'] ?? 'Admin')) ?></span>
            <a href="profile.php?logout=1" class="px-3 py-1.5 border border-gray-200 hover:border-black transition-colors">Sign Out</a>
        </div>
    </header>
<?php endif; ?>

<div class="flex-1 overflow-y-auto p-6 md:p-10 space-y-8">

    <?php if ($payFlash): ?>
        <div role="status" class="px-5 py-4 border text-sm font-bold flex items-center justify-between gap-4 <?= ($payFlash['type'] ?? '') === 'success' ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-red-50 border-red-200 text-red-700' ?>">
            <span><?= e((string)($payFlash['msg'] ?? '')) ?></span>
            <button type="button" onclick="this.parentElement.remove()" class="text-xs font-bold underline shrink-0 cursor-pointer">Close</button>
        </div>
    <?php endif; ?>

    <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
        <div>
            <h1 class="font-display text-3xl md:text-4xl font-black text-black mb-1">Payments & Receipts</h1>
            <p class="text-sm text-gray-500 font-bold">Manage Gray Walls payment methods and review customer deposit receipts</p>
        </div>
        <div class="flex flex-wrap items-center gap-2.5">
            <button type="button" onclick="openPaymentModal()" class="inline-flex items-center gap-2 px-5 py-2.5 bg-black text-white text-xs font-black uppercase tracking-wider hover:bg-gray-800 transition-colors cursor-pointer">
                <i class="fa-solid fa-plus"></i> Add Payment Method
            </button>
            <a href="index.php" class="px-4 py-2.5 bg-white border border-gray-200 text-black text-xs font-bold hover:border-black transition-colors">Dashboard</a>
            <a href="index.php" class="px-4 py-2.5 bg-white border border-gray-200 text-black text-xs font-bold hover:border-black transition-colors">Storefront</a>
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
        <div class="bg-white p-6 border border-gray-100">
            <span class="text-[11px] text-gray-400 font-bold uppercase block">Active Methods</span>
            <b class="text-3xl font-black text-black mt-2 block"><?= $activeMethodsCount ?> / <?= count($methods) ?></b>
        </div>
        <div class="bg-white p-6 border border-gray-100">
            <span class="text-[11px] text-gray-400 font-bold uppercase block">Pending Receipt Review</span>
            <b class="text-3xl font-black text-amber-600 mt-2 block"><?= $pendingReceiptCount ?></b>
        </div>
        <div class="bg-white p-6 border border-gray-100">
            <span class="text-[11px] text-gray-400 font-bold uppercase block">Paid Now (Deposits)</span>
            <b class="text-2xl font-black text-emerald-700 mt-2 block"><?= e(number_format($totalPaidNow, $decimals) . ' ' . $currency) ?></b>
        </div>
        <div class="bg-white p-6 border border-gray-100">
            <span class="text-[11px] text-gray-400 font-bold uppercase block">Remaining Balance</span>
            <b class="text-2xl font-black text-black mt-2 block"><?= e(number_format($totalRemaining, $decimals) . ' ' . $currency) ?></b>
        </div>
    </div>

    <div class="bg-white border border-gray-100">
        <div class="p-6 md:p-8 border-b border-gray-100 flex flex-wrap items-center justify-between gap-4">
            <div>
                <h2 class="font-display text-xl font-black text-black">Payment Methods</h2>
                <p class="text-xs text-gray-400 font-bold mt-0.5">Available checkout payment options</p>
            </div>
            <div class="flex items-center gap-3">
                <span class="text-xs font-bold text-gray-400"><?= count($methods) ?> methods</span>
                <button type="button" onclick="openPaymentModal()" class="px-4 py-2 bg-black text-white text-[11px] font-black uppercase tracking-wider hover:bg-gray-800 transition-colors cursor-pointer">
                    + Add Method
                </button>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse min-w-[700px]">
                <thead>
                    <tr class="bg-[#fcfcfc] border-b border-gray-100 text-[10px] tracking-[1px] text-gray-500 uppercase">
                        <th class="py-3.5 px-5 font-bold">Method</th>
                        <th class="py-3.5 px-5 font-bold">Account Details</th>
                        <th class="py-3.5 px-5 font-bold text-center">Receipt</th>
                        <th class="py-3.5 px-5 font-bold text-center">Status</th>
                        <th class="py-3.5 px-5 font-bold text-center">Actions</th>
                    </tr>
                </thead>
                <tbody class="text-sm divide-y divide-gray-50">
                    <?php if (!$methods): ?>
                        <tr>
                            <td colspan="5" class="py-12 px-5 text-center text-gray-400 font-bold">No payment methods configured yet</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($methods as $m): ?>
                        <?php $mid = (int)$m['id']; $mActive = (int)($m['is_active'] ?? 1) === 1; ?>
                        <tr class="hover:bg-[#fafafa] transition-colors">
                            <td class="py-4 px-5">
                                <div class="font-black text-black"><?= e((string)$m['name_en']) ?></div>
                                <div class="text-xs text-gray-500 font-bold"><?= e((string)$m['name_ar']) ?> · <span class="text-gray-400"><?= e((string)$m['code']) ?></span></div>
                            </td>
                            <td class="py-4 px-5 text-xs">
                                <?php if (!empty($m['account_label']) || !empty($m['account_value'])): ?>
                                    <div class="font-bold text-gray-700"><?= e((string)($m['account_label'] ?? '')) ?></div>
                                    <div class="text-black font-black mt-0.5" dir="ltr"><?= e((string)($m['account_value'] ?? '')) ?></div>
                                <?php else: ?>
                                    <span class="text-gray-400 font-bold">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="py-4 px-5 text-center text-xs font-bold">
                                <?= !empty($m['requires_receipt']) ? '<span class="text-emerald-700">Required</span>' : '<span class="text-gray-400">Optional</span>' ?>
                            </td>
                            <td class="py-4 px-5 text-center">
                                <form method="POST" action="admin_payments.php" class="inline-block m-0 p-0">
                                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                    <input type="hidden" name="toggle_method" value="<?= $mid ?>">
                                    <button type="submit" class="px-2.5 py-1 text-[10px] font-black uppercase border cursor-pointer <?= $mActive ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-gray-100 text-gray-500 border-gray-200' ?>">
                                        <?= $mActive ? 'Active' : 'Disabled' ?>
                                    </button>
                                </form>
                            </td>
                            <td class="py-4 px-5 text-center">
                                <form method="POST" action="admin_payments.php" class="inline-block m-0 p-0" onsubmit="return confirm('Delete this payment method?');">
                                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                    <input type="hidden" name="delete_method" value="<?= $mid ?>">
                                    <button type="submit" title="Delete" class="w-8 h-8 inline-flex items-center justify-center border border-gray-200 text-gray-400 hover:border-red-500 hover:text-red-500 cursor-pointer">
                                        <i class="fa-solid fa-trash text-xs"></i>
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="bg-white border border-gray-100">
        <div class="p-6 md:p-8 border-b border-gray-100 flex items-center justify-between">
            <div>
                <h2 class="font-display text-xl font-black text-black">Orders & Deposit Receipts</h2>
                <p class="text-xs text-gray-400 font-bold mt-0.5">Verify customer receipts and update production status</p>
            </div>
            <span class="text-xs font-bold text-gray-400"><?= count($receiptOrders) ?> orders</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse min-w-[900px]">
                <thead>
                    <tr class="bg-[#fcfcfc] border-b border-gray-100 text-[10px] tracking-[1px] text-gray-500 uppercase">
                        <th class="py-4 px-5 font-bold">Order #</th>
                        <th class="py-4 px-5 font-bold">Customer</th>
                        <th class="py-4 px-5 font-bold">Payment & Amounts</th>
                        <th class="py-4 px-5 font-bold text-center">Receipt</th>
                        <th class="py-4 px-5 font-bold text-center">Status</th>
                        <th class="py-4 px-5 font-bold text-center">Review Action</th>
                    </tr>
                </thead>
                <tbody class="text-sm divide-y divide-gray-50">
                    <?php if (!$receiptOrders): ?>
                        <tr>
                            <td colspan="6" class="py-12 px-5 text-center text-gray-400 font-bold">No orders found</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($receiptOrders as $ord): ?>
                        <?php
                            $oid = (int)$ord['id'];
                            $ordNum = (string)($ord['order_number'] ?? ('#' . $oid));
                            $stKey = (string)($ord['status'] ?? 'pending_proof');
                            $stBadge = $statusBadges[$stKey] ?? ['label' => $stKey, 'class' => 'bg-gray-100 text-gray-700 border-gray-200'];
                            $rcHref = !empty($ord['receipt_path']) ? ('../../api/receipt.php?order=' . rawurlencode($ordNum)) : '';
                        ?>
                        <tr class="hover:bg-[#fafafa] transition-colors">
                            <td class="py-4 px-5 font-black text-black">
                                <a href="order_receipt.php?order=<?= rawurlencode($ordNum) ?>" class="hover:underline"><?= e($ordNum) ?></a>
                                <div class="text-[11px] text-gray-400 font-bold mt-0.5"><?= e((string)($ord['created_at'] ?? '')) ?></div>
                            </td>
                            <td class="py-4 px-5">
                                <div class="font-bold text-black"><?= e((string)($ord['full_name'] ?? 'Guest')) ?></div>
                                <div class="text-xs text-gray-400 font-bold"><?= e((string)($ord['phone'] ?? '')) ?></div>
                            </td>
                            <td class="py-4 px-5 text-xs">
                                <div class="font-bold text-black"><?= e((string)($ord['pm_en'] ?: $ord['payment_method'])) ?> (<?= (int)($ord['deposit_percent'] ?? 0) ?>%)</div>
                                <div class="text-gray-500 font-bold mt-0.5">
                                    Paid: <b class="text-emerald-700"><?= e(number_format((float)($ord['pay_now_amount'] ?? 0), $decimals)) ?></b> ·
                                    Total: <b class="text-black"><?= e(number_format((float)($ord['grand_total'] ?? 0), $decimals)) ?></b>
                                </div>
                            </td>
                            <td class="py-4 px-5 text-center text-xs font-bold">
                                <?php if ($rcHref !== ''): ?>
                                    <a href="<?= e($rcHref) ?>" target="_blank" rel="noopener" class="inline-flex items-center gap-1 px-3 py-1.5 border border-gray-200 text-black hover:border-black">
                                        <i class="fa-solid fa-file-image"></i> View Receipt
                                    </a>
                                <?php else: ?>
                                    <span class="text-gray-400">No file</span>
                                <?php endif; ?>
                            </td>
                            <td class="py-4 px-5 text-center">
                                <span class="inline-block px-3 py-1 border text-[10px] font-black uppercase <?= e($stBadge['class']) ?>">
                                    <?= e($stBadge['label']) ?>
                                </span>
                            </td>
                            <td class="py-4 px-5 text-center">
                                <form method="POST" action="admin_payments.php" class="inline-flex flex-wrap items-center justify-center gap-1.5">
                                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                    <input type="hidden" name="review_order" value="1">
                                    <input type="hidden" name="order_id" value="<?= $oid ?>">
                                    <button type="submit" name="decision" value="approve_deposit" class="px-2.5 py-1.5 bg-emerald-600 text-white text-[10px] font-black uppercase hover:bg-emerald-700 cursor-pointer">Approve</button>
                                    <button type="submit" name="decision" value="start_production" class="px-2.5 py-1.5 bg-black text-white text-[10px] font-black uppercase hover:bg-gray-800 cursor-pointer">Print</button>
                                    <button type="submit" name="decision" value="mark_completed" class="px-2.5 py-1.5 border border-gray-200 text-black text-[10px] font-black uppercase hover:border-black cursor-pointer">Done</button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>
</main>

<div id="addPaymentModal" class="fixed inset-0 z-[99999] items-center justify-center bg-black/50 p-4 overflow-y-auto">
    <div class="bg-white w-full max-w-xl border border-gray-200 p-6 md:p-8 my-8 max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between border-b border-gray-100 pb-4 mb-6">
            <div>
                <p class="text-[10px] tracking-[2px] text-gray-400 font-bold uppercase mb-1">Checkout Option</p>
                <h3 class="font-display text-2xl font-black text-black">Add Payment Method</h3>
            </div>
            <button type="button" onclick="closePaymentModal()" class="w-8 h-8 flex items-center justify-center border border-gray-200 text-gray-500 hover:border-black hover:text-black cursor-pointer" aria-label="Close modal">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form method="POST" action="admin_payments.php" class="space-y-4">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="add_payment_method" value="1">

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="field-label">Name (English) *</label>
                    <input type="text" name="name_en" required placeholder="e.g. InstaPay" class="field-input">
                </div>
                <div>
                    <label class="field-label">Name (Arabic) *</label>
                    <input type="text" name="name_ar" required placeholder="مثال: إنستاباي" class="field-input">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="field-label">Code Slug</label>
                    <input type="text" name="code" placeholder="instapay" class="field-input" dir="ltr">
                </div>
                <div>
                    <label class="field-label">Sort Order</label>
                    <input type="number" name="sort_order" value="1" class="field-input" dir="ltr">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="field-label">Account Label</label>
                    <input type="text" name="account_label" placeholder="IPA / Wallet / IBAN" class="field-input">
                </div>
                <div>
                    <label class="field-label">Account / Wallet Value</label>
                    <input type="text" name="account_value" placeholder="graywalls@instapay / 010..." class="field-input" dir="ltr">
                </div>
            </div>

            <div>
                <label class="field-label">Instructions (English)</label>
                <input type="text" name="instructions_en" placeholder="Transfer deposit and attach receipt screenshot." class="field-input">
            </div>

            <div>
                <label class="field-label">Instructions (Arabic)</label>
                <input type="text" name="instructions_ar" placeholder="حوّل الديبوزيت وارفع صورة الإيصال." class="field-input">
            </div>

            <div class="flex flex-wrap items-center gap-6 pt-1">
                <label class="inline-flex items-center gap-2 text-xs font-bold text-black cursor-pointer">
                    <input type="checkbox" name="requires_receipt" value="1" checked class="w-4 h-4 accent-black">
                    <span>Requires Receipt Upload</span>
                </label>
                <label class="inline-flex items-center gap-2 text-xs font-bold text-black cursor-pointer">
                    <input type="checkbox" name="is_active" value="1" checked class="w-4 h-4 accent-black">
                    <span>Active</span>
                </label>
            </div>

            <div class="flex items-center gap-3 pt-4 border-t border-gray-100">
                <button type="submit" class="h-11 px-6 bg-black text-white text-xs font-black uppercase tracking-wider hover:bg-gray-800 transition-colors cursor-pointer">
                    Save Payment Method
                </button>
                <button type="button" onclick="closePaymentModal()" class="h-11 px-6 border border-gray-200 bg-white text-xs font-bold text-black hover:border-black transition-colors cursor-pointer">
                    Cancel
                </button>
            </div>
        </form>
    </div>
</div>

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

function openPaymentModal() {
    var m = document.getElementById('addPaymentModal');
    if (m) {
        m.classList.add('open');
        document.body.style.overflow = 'hidden';
    }
}
function closePaymentModal() {
    var m = document.getElementById('addPaymentModal');
    if (m) {
        m.classList.remove('open');
        document.body.style.overflow = '';
    }
}
document.getElementById('addPaymentModal').addEventListener('click', function(e) {
    if (e.target === this) closePaymentModal();
});
</script>
</body>
</html>