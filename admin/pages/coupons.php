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

if (empty($_SESSION['gw_csrf'])) {
    $_SESSION['gw_csrf'] = bin2hex(random_bytes(32));
}
$csrfToken = (string)$_SESSION['gw_csrf'];

$pdo->exec("
    CREATE TABLE IF NOT EXISTS coupons (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        code VARCHAR(64) NOT NULL UNIQUE,
        discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        discount_type VARCHAR(20) NOT NULL DEFAULT 'percentage',
        expiry_date DATE DEFAULT NULL,
        usage_limit INT NOT NULL DEFAULT 100,
        used_count INT NOT NULL DEFAULT 0,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_coupon'])) {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedToken)) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }

    $code   = strtoupper(trim((string)($_POST['coupon_code'] ?? '')));
    $value  = (float)($_POST['discount_value'] ?? 0);
    $type   = (string)($_POST['discount_type'] ?? 'percentage');
    if (!in_array($type, ['percentage', 'fixed'], true)) {
        $type = 'percentage';
    }
    $expiry = trim((string)($_POST['expiry_date'] ?? ''));
    $limit  = max(1, (int)($_POST['usage_limit'] ?? 100));
    $minOrd = max(0.0, (float)($_POST['min_order_amount'] ?? 0));

    if ($code !== '') {
        $stmt = $pdo->prepare('INSERT INTO coupons (code, discount_amount, discount_type, min_order_amount, expiry_date, usage_limit, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)');
        $stmt->execute([$code, $value, $type, $minOrd, $expiry !== '' ? $expiry : null, $limit]);
    }

    header('Location: coupons.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_coupon'])) {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedToken)) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }

    $id     = (int)($_POST['coupon_id'] ?? 0);
    $code   = strtoupper(trim((string)($_POST['coupon_code'] ?? '')));
    $value  = (float)($_POST['discount_value'] ?? 0);
    $type   = (string)($_POST['discount_type'] ?? 'percentage');
    if (!in_array($type, ['percentage', 'fixed'], true)) {
        $type = 'percentage';
    }
    $expiry = trim((string)($_POST['expiry_date'] ?? ''));
    $limit  = max(1, (int)($_POST['usage_limit'] ?? 100));
    $minOrd = max(0.0, (float)($_POST['min_order_amount'] ?? 0));
    $active = ((int)($_POST['is_active'] ?? 1) === 1) ? 1 : 0;

    if ($id > 0 && $code !== '') {
        $stmt = $pdo->prepare('UPDATE coupons SET code = ?, discount_amount = ?, discount_type = ?, min_order_amount = ?, expiry_date = ?, usage_limit = ?, is_active = ? WHERE id = ?');
        $stmt->execute([$code, $value, $type, $minOrd, $expiry !== '' ? $expiry : null, $limit, $active, $id]);
    }

    header('Location: coupons.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_coupon'])) {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedToken)) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }

    $id = (int)($_POST['delete_coupon'] ?? 0);
    if ($id > 0) {
        $stmt = $pdo->prepare('DELETE FROM coupons WHERE id = ?');
        $stmt->execute([$id]);
    }

    header('Location: coupons.php');
    exit;
}

$stmtCoupons = $pdo->query('SELECT * FROM coupons ORDER BY id DESC');
$couponsRes = $stmtCoupons->fetchAll();
$totalCoupons = count($couponsRes);

$activeCount   = count(array_filter($couponsRes, static fn($c) => (int)($c['is_active'] ?? 1) === 1));
$expiredCount  = count(array_filter($couponsRes, static fn($c) => !empty($c['expiry_date']) && strtotime((string)$c['expiry_date']) < time()));
$usedCount     = array_sum(array_map(static fn($c) => (int)($c['used_count'] ?? 0), $couponsRes));
$inactiveCount = count(array_filter($couponsRes, static fn($c) => (int)($c['is_active'] ?? 1) === 0));
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Coupons Management — Gray Walls Admin</title>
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
    </style>
</head>
<body class="bg-[#f5f3ef] text-black overflow-hidden flex h-screen">

<?php if (is_file(__DIR__ . '/../includes/aside.php')) { include __DIR__ . '/../includes/aside.php'; } ?>
<div id="sidebarOverlay" class="hidden fixed inset-0 bg-black/60 z-40 md:hidden"></div>

<div id="addModal" class="hidden fixed inset-0 z-[99999] flex items-center justify-center p-4">
    <div class="absolute inset-0 bg-black/50" onclick="closeModal('addModal')"></div>
    <div class="relative w-full max-w-xl bg-white p-8 z-10">
        <div class="mb-6 flex items-center justify-between border-b border-gray-100 pb-5">
            <div>
                <p class="text-[10px] tracking-[2px] text-gray-400 font-bold uppercase mb-1">New Coupon</p>
                <h4 class="font-display text-2xl font-black text-black">Add New Coupon</h4>
            </div>
            <button type="button" onclick="closeModal('addModal')" class="w-8 h-8 flex items-center justify-center border border-gray-200 text-gray-400 hover:border-black hover:text-black transition-all cursor-pointer">
                <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
            </button>
        </div>
        <form method="POST" action="coupons.php" class="space-y-5">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="add_coupon" value="1">
            <div>
                <label class="field-label">Coupon Code</label>
                <input type="text" name="coupon_code" required class="field-input" placeholder="e.g., WALL25">
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="field-label">Discount Value</label>
                    <input type="number" step="0.01" min="0" name="discount_value" required class="field-input" placeholder="0.00">
                </div>
                <div>
                    <label class="field-label">Discount Type</label>
                    <select name="discount_type" class="field-input">
                        <option value="percentage">Percentage (%)</option>
                        <option value="fixed">Fixed Amount (EGP)</option>
                    </select>
                </div>
                <div>
                    <label class="field-label">Expiry Date</label>
                    <input type="date" name="expiry_date" required class="field-input">
                </div>
                <div>
                    <label class="field-label">Usage Limit</label>
                    <input type="number" min="1" name="usage_limit" value="100" class="field-input">
                </div>
                <div class="md:col-span-2">
                    <label class="field-label">Minimum Order Amount (EGP)</label>
                    <input type="number" step="0.01" min="0" name="min_order_amount" value="0" class="field-input" placeholder="0.00">
                </div>
            </div>
            <div class="flex items-center justify-end gap-3 pt-2 border-t border-gray-100">
                <button type="button" onclick="closeModal('addModal')" class="px-5 py-2.5 border border-gray-200 text-xs tracking-[1px] font-bold text-gray-600 uppercase hover:border-black hover:text-black transition-all cursor-pointer">
                    Cancel
                </button>
                <button type="submit" class="px-5 py-2.5 bg-black text-white text-xs tracking-[1px] font-bold uppercase hover:bg-gray-800 transition-colors cursor-pointer">
                    Save Coupon
                </button>
            </div>
        </form>
    </div>
</div>

<div id="editModal" class="hidden fixed inset-0 z-[99999] flex items-center justify-center p-4">
    <div class="absolute inset-0 bg-black/50" onclick="closeModal('editModal')"></div>
    <div class="relative w-full max-w-xl bg-white p-8 z-10">
        <div class="mb-6 flex items-center justify-between border-b border-gray-100 pb-5">
            <div>
                <p class="text-[10px] tracking-[2px] text-gray-400 font-bold uppercase mb-1">Edit Coupon</p>
                <h4 class="font-display text-2xl font-black text-black">Edit Coupon Details</h4>
            </div>
            <button type="button" onclick="closeModal('editModal')" class="w-8 h-8 flex items-center justify-center border border-gray-200 text-gray-400 hover:border-black hover:text-black transition-all cursor-pointer">
                <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
            </button>
        </div>
        <form method="POST" action="coupons.php" class="space-y-5">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="update_coupon" value="1">
            <input type="hidden" name="coupon_id" id="edit_coupon_id">
            <div>
                <label class="field-label">Coupon Code</label>
                <input type="text" name="coupon_code" id="edit_coupon_code" required class="field-input">
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="field-label">Discount Value</label>
                    <input type="number" step="0.01" min="0" name="discount_value" id="edit_discount_value" required class="field-input">
                </div>
                <div>
                    <label class="field-label">Discount Type</label>
                    <select name="discount_type" id="edit_discount_type" class="field-input">
                        <option value="percentage">Percentage (%)</option>
                        <option value="fixed">Fixed Amount (EGP)</option>
                    </select>
                </div>
                <div>
                    <label class="field-label">Expiry Date</label>
                    <input type="date" name="expiry_date" id="edit_expiry_date" required class="field-input">
                </div>
                <div>
                    <label class="field-label">Usage Limit</label>
                    <input type="number" min="1" name="usage_limit" id="edit_usage_limit" class="field-input">
                </div>
                <div>
                    <label class="field-label">Minimum Order Amount (EGP)</label>
                    <input type="number" step="0.01" min="0" name="min_order_amount" id="edit_min_order_amount" value="0" class="field-input">
                </div>
                <div>
                    <label class="field-label">Status</label>
                    <select name="is_active" id="edit_is_active" class="field-input">
                        <option value="1">Active</option>
                        <option value="0">Inactive</option>
                    </select>
                </div>
            </div>
            <div class="flex items-center justify-end gap-3 pt-2 border-t border-gray-100">
                <button type="button" onclick="closeModal('editModal')" class="px-5 py-2.5 border border-gray-200 text-xs tracking-[1px] font-bold text-gray-600 uppercase hover:border-black hover:text-black transition-all cursor-pointer">
                    Cancel
                </button>
                <button type="submit" class="px-5 py-2.5 bg-black text-white text-xs tracking-[1px] font-bold uppercase hover:bg-gray-800 transition-colors cursor-pointer">
                    Save Changes
                </button>
            </div>
        </form>
    </div>
</div>

<main class="flex-1 flex flex-col h-full overflow-hidden">

    <?php if (is_file(__DIR__ . '/../includes/header.php')) { include __DIR__ . '/../includes/header.php'; } ?>

    <div class="flex-1 overflow-y-auto p-6 md:p-10">
        <div class="mb-10 flex flex-col md:flex-row md:items-end justify-between gap-4">
            <div>
                <h2 class="font-display text-4xl font-black text-black mb-1">Coupons</h2>
                <p class="text-sm text-gray-500 font-bold">Manage Gray Walls discount coupons and codes</p>
            </div>
            <button type="button" onclick="openModal('addModal')" class="inline-flex items-center gap-2 px-5 py-2.5 bg-black text-white text-[10px] tracking-[2px] font-bold uppercase hover:bg-gray-800 transition-colors self-start md:self-auto cursor-pointer">
                <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                Add Coupon
            </button>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-10">
            <div class="bg-white border border-gray-100 p-6">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-[1px]">Total Coupons</p>
                <div class="mt-3 flex items-end justify-between">
                    <h3 class="text-3xl font-black text-black"><?= $totalCoupons ?></h3>
                    <div class="w-12 h-12 bg-[#f6f6f6] flex items-center justify-center text-black">
                        <i class="bi bi-ticket-perforated text-xl"></i>
                    </div>
                </div>
            </div>
            <div class="bg-white border border-gray-100 p-6">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-[1px]">Active Coupons</p>
                <div class="mt-3 flex items-end justify-between">
                    <h3 class="text-3xl font-black text-black"><?= $activeCount ?></h3>
                    <div class="w-12 h-12 bg-[#f6f6f6] flex items-center justify-center text-black">
                        <i class="bi bi-check-circle text-xl"></i>
                    </div>
                </div>
            </div>
            <div class="bg-white border border-gray-100 p-6">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-[1px]">Usage Count</p>
                <div class="mt-3 flex items-end justify-between">
                    <h3 class="text-3xl font-black text-black"><?= number_format((int)$usedCount) ?></h3>
                    <div class="w-12 h-12 bg-[#f6f6f6] flex items-center justify-center text-black">
                        <i class="bi bi-bar-chart text-xl"></i>
                    </div>
                </div>
            </div>
            <div class="bg-white border border-gray-100 p-6">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-[1px]">Expired or Inactive</p>
                <div class="mt-3 flex items-end justify-between">
                    <h3 class="text-3xl font-black text-black"><?= $expiredCount + $inactiveCount ?></h3>
                    <div class="w-12 h-12 bg-[#f6f6f6] flex items-center justify-center text-black">
                        <i class="bi bi-clock-history text-xl"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="bg-white border border-gray-100">
            <div class="p-6 border-b border-gray-100 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <h3 class="font-display text-2xl font-black text-black">Coupons List</h3>
                    <span class="inline-block border border-gray-200 px-2 py-0.5 text-[10px] tracking-[1px] font-bold text-gray-500 uppercase">
                        <?= $totalCoupons ?> Coupon(s)
                    </span>
                </div>
            </div>

            <div class="overflow-x-auto custom-scrollbar">
                <table class="w-full text-left border-collapse min-w-[900px]">
                    <thead>
                        <tr class="bg-[#fcfcfc] border-b border-gray-100 text-[10px] tracking-[1px] text-gray-500 uppercase">
                            <th class="py-4 px-6 font-bold">Code</th>
                            <th class="py-4 px-6 font-bold">Discount Value</th>
                            <th class="py-4 px-6 font-bold">Type</th>
                            <th class="py-4 px-6 font-bold">Usage</th>
                            <th class="py-4 px-6 font-bold">Expiry Date</th>
                            <th class="py-4 px-6 font-bold text-center">Status</th>
                            <th class="py-4 px-6 font-bold text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="text-sm">
                        <?php if ($totalCoupons > 0): ?>
                            <?php foreach ($couponsRes as $coupon):
                                $cid = (int)$coupon['id'];
                                $isExpired = !empty($coupon['expiry_date']) && strtotime((string)$coupon['expiry_date']) < time();
                                $isFull    = ((int)($coupon['used_count'] ?? 0)) >= ((int)($coupon['usage_limit'] ?? 0) > 0 ? (int)($coupon['usage_limit'] ?? 0) : 1);
                                $isActive  = (int)($coupon['is_active'] ?? 1) === 1;

                                if ($isExpired) {
                                    $statusText = 'Expired';
                                } elseif ($isFull) {
                                    $statusText = 'Limit Reached';
                                } elseif (!$isActive) {
                                    $statusText = 'Inactive';
                                } else {
                                    $statusText = 'Active';
                                }
                            ?>
                            <tr class="border-b border-gray-50 hover:bg-[#f6f6f6] transition-colors">
                                <td class="py-4 px-6">
                                    <span class="inline-block border border-gray-200 px-2 py-0.5 text-[10px] tracking-[1px] font-bold text-gray-600">
                                        <?= e((string)($coupon['code'] ?? '')) ?>
                                    </span>
                                </td>
                                <td class="py-4 px-6 font-bold text-black">
                                    <?= e(number_format((float)($coupon['discount_amount'] ?? 0), 2)) ?>
                                    <?= (($coupon['discount_type'] ?? '') === 'percentage') ? '%' : 'EGP' ?>
                                </td>
                                <td class="py-4 px-6 text-gray-600 font-semibold">
                                    <?= (($coupon['discount_type'] ?? '') === 'percentage') ? 'Percentage' : 'Fixed Amount' ?>
                                </td>
                                <td class="py-4 px-6">
                                    <?php
                                        $used = (int)($coupon['used_count'] ?? 0);
                                        $limit = max(1, (int)($coupon['usage_limit'] ?? 1));
                                        $pct = min(100, (int)round(($used / $limit) * 100));
                                    ?>
                                    <div class="w-40">
                                        <div class="flex justify-between text-[10px] font-bold text-gray-500 mb-1">
                                            <span><?= $used ?> / <?= $limit ?></span>
                                            <span><?= $pct ?>%</span>
                                        </div>
                                        <div class="h-1.5 bg-gray-100">
                                            <div class="h-1.5 bg-black" style="width: <?= $pct ?>%"></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-4 px-6 text-gray-600">
                                    <?= e((string)($coupon['expiry_date'] ?? '—')) ?>
                                </td>
                                <td class="py-4 px-6 text-center">
                                    <span class="inline-block border border-gray-200 px-3 py-1 text-[10px] tracking-[1px] font-bold text-gray-600">
                                        <?= e($statusText) ?>
                                    </span>
                                </td>
                                <td class="py-4 px-6">
                                    <div class="flex items-center justify-center gap-2">
                                        <button type="button"
                                                data-coupon='<?= json_encode([
                                                    'id' => $cid,
                                                    'code' => (string)($coupon['code'] ?? ''),
                                                    'discount_amount' => (string)($coupon['discount_amount'] ?? '0'),
                                                    'discount_type' => (string)($coupon['discount_type'] ?? 'percentage'),
                                                    'expiry_date' => (string)($coupon['expiry_date'] ?? ''),
                                                    'usage_limit' => (int)($coupon['usage_limit'] ?? 100),
                                                    'min_order_amount' => (string)($coupon['min_order_amount'] ?? '0'),
                                                    'is_active' => (int)($coupon['is_active'] ?? 1),
                                                ], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?>'
                                                onclick="openEditFromBtn(this)"
                                                title="Edit"
                                                class="w-8 h-8 flex items-center justify-center border border-gray-200 text-gray-400 hover:border-black hover:text-black transition-all cursor-pointer">
                                            <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                                        </button>
                                        <form method="POST" action="coupons.php" class="inline-block m-0 p-0" onsubmit="return confirm('Are you sure you want to delete this coupon?');">
                                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="delete_coupon" value="<?= $cid ?>">
                                            <button type="submit" title="Delete"
                                                    class="w-8 h-8 flex items-center justify-center border border-gray-200 text-gray-400 hover:border-red-500 hover:text-red-500 transition-all bg-transparent cursor-pointer">
                                                <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6l-1 14H6L5 6"></path><path d="M10 11v6"></path><path d="M14 11v6"></path><path d="M9 6V4h6v2"></path></svg>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="py-16 text-center text-gray-400 font-bold text-sm">
                                    No discount coupons registered yet.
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
    const sidebar  = document.getElementById('adminSidebar');
    const overlay  = document.getElementById('sidebarOverlay');
    const openBtn  = document.getElementById('mobileMenuBtn');
    const closeBtn = document.getElementById('closeSidebarBtn');

    function openSidebar() {
        if (!sidebar) return;
        sidebar.classList.remove('hidden');
        sidebar.classList.add('flex','fixed','inset-y-0','left-0','z-50');
        if (overlay) overlay.classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
    }

    function closeSidebar() {
        if (!sidebar) return;
        sidebar.classList.add('hidden');
        sidebar.classList.remove('flex','fixed','inset-y-0','left-0','z-50');
        if (overlay) overlay.classList.add('hidden');
        document.body.classList.remove('overflow-hidden');
    }

    if (openBtn) openBtn.addEventListener('click', openSidebar);
    if (closeBtn) closeBtn.addEventListener('click', closeSidebar);
    if (overlay) overlay.addEventListener('click', closeSidebar);

    function openModal(id) {
        document.getElementById(id).classList.remove('hidden');
    }

    function closeModal(id) {
        document.getElementById(id).classList.add('hidden');
    }

    function openEditFromBtn(btn) {
        var coupon = JSON.parse(btn.getAttribute('data-coupon') || '{}');
        document.getElementById('edit_coupon_id').value = coupon.id || '';
        document.getElementById('edit_coupon_code').value = coupon.code || '';
        document.getElementById('edit_discount_value').value = coupon.discount_amount || '';
        document.getElementById('edit_discount_type').value = coupon.discount_type || 'percentage';
        document.getElementById('edit_expiry_date').value = coupon.expiry_date || '';
        document.getElementById('edit_usage_limit').value = coupon.usage_limit || 100;
        document.getElementById('edit_min_order_amount').value = coupon.min_order_amount || '0';
        document.getElementById('edit_is_active').value = (coupon.is_active !== undefined && coupon.is_active !== null) ? coupon.is_active : 1;
        openModal('editModal');
    }
</script>

</body>
</html>