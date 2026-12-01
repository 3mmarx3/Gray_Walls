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

$currency = 'EGP';
$decimals = 2;

$orderCols = $pdo->query("SHOW COLUMNS FROM orders")->fetchAll(PDO::FETCH_COLUMN);
$hasOrderUserId = in_array('user_id', $orderCols, true);
$hasOrderTotalCol = in_array('grand_total', $orderCols, true) ? 'o.grand_total' : (in_array('final_total', $orderCols, true) ? 'o.final_total' : '0');

$orderAddrCol = '""';
if (in_array('address_line', $orderCols, true)) {
    $orderAddrCol = 'COALESCE(o.address_line, "")';
} elseif (in_array('street_address', $orderCols, true)) {
    $orderAddrCol = 'COALESCE(o.street_address, "")';
} elseif (in_array('address', $orderCols, true)) {
    $orderAddrCol = 'COALESCE(o.address, "")';
}

$joinUserOrder = $hasOrderUserId
    ? '(o.user_id = u.id OR (u.email <> "" AND LOWER(TRIM(o.email)) = LOWER(TRIM(u.email))))'
    : '(u.email <> "" AND LOWER(TRIM(o.email)) = LOWER(TRIM(u.email)))';

$guestCond = $hasOrderUserId
    ? '(o.user_id IS NULL AND (u.id IS NULL OR u.role <> "customer"))'
    : '(u.id IS NULL OR u.role <> "customer")';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'toggle_status') {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedToken)) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }

    $userId = (int)($_POST['user_id'] ?? 0);
    $newStatus = ((int)($_POST['status'] ?? 0) === 1) ? 1 : 0;
    if ($userId > 0) {
        $stmt = $pdo->prepare('UPDATE users SET is_active = ? WHERE id = ? AND role = "customer"');
        $stmt->execute([$newStatus, $userId]);
    }
    $qs = !empty($_GET['search']) ? ('?tab=users&search=' . urlencode((string)$_GET['search']) . '&msg=status_updated') : '?tab=users&msg=status_updated';
    header('Location: customers.php' . $qs);
    exit;
}

function normalizeGovernorateName(?string $rawCity): string {
    $city = trim((string)$rawCity);
    if ($city === '') {
        return 'Unknown';
    }

    $map = [
        'cairo' => 'Cairo',
        'kahire' => 'Cairo',
        'القاهرة' => 'Cairo',
        'giza' => 'Giza',
        'الجيزة' => 'Giza',
        'alexandria' => 'Alexandria',
        'alex' => 'Alexandria',
        'الإسكندرية' => 'Alexandria',
        'dakahlia' => 'Dakahlia',
        'الدقهلية' => 'Dakahlia',
        'red sea' => 'Red Sea',
        'البحر الأحمر' => 'Red Sea',
        'beheira' => 'Beheira',
        'البحيرة' => 'Beheira',
        'fayoum' => 'Fayoum',
        'الفيوم' => 'Fayoum',
        'gharbia' => 'Gharbia',
        'الغربية' => 'Gharbia',
        'ismailia' => 'Ismailia',
        'الإسماعيلية' => 'Ismailia',
        'menofia' => 'Menofia',
        'المنوفية' => 'Menofia',
        'minya' => 'Minya',
        'المنيا' => 'Minya',
        'qaliubia' => 'Qaliubia',
        'القليوبية' => 'Qaliubia',
        'new valley' => 'New Valley',
        'الوادي الجديد' => 'New Valley',
        'suez' => 'Suez',
        'السويس' => 'Suez',
        'aswan' => 'Aswan',
        'أسوان' => 'Aswan',
        'asyut' => 'Asyut',
        'أسيوط' => 'Asyut',
        'beni suef' => 'Beni Suef',
        'بني سويف' => 'Beni Suef',
        'port said' => 'Port Said',
        'بورسعيد' => 'Port Said',
        'damietta' => 'Damietta',
        'دمياط' => 'Damietta',
        'sharkia' => 'Sharkia',
        'الشرقية' => 'Sharkia',
        'south sinai' => 'South Sinai',
        'جنوب سيناء' => 'South Sinai',
        'kafr el sheikh' => 'Kafr El Sheikh',
        'كفر الشيخ' => 'Kafr El Sheikh',
        'matrouh' => 'Matrouh',
        'مطروح' => 'Matrouh',
        'luxor' => 'Luxor',
        'الأقصر' => 'Luxor',
        'qena' => 'Qena',
        'قنا' => 'Qena',
        'sohag' => 'Sohag',
        'sohage' => 'Sohag',
        'سوهاج' => 'Sohag',
        'north sinai' => 'North Sinai',
        'شمال سيناء' => 'North Sinai',
        'helwan' => 'Helwan',
        'حلوان' => 'Helwan',
    ];

    $lower = mb_strtolower($city, 'UTF-8');
    if (isset($map[$lower])) {
        return $map[$lower];
    }
    return $city;
}

$tab = (string)($_GET['tab'] ?? 'users');
if (!in_array($tab, ['users', 'guests', 'shipping'], true)) {
    $tab = 'users';
}
if ($tab === 'shipping') {
    $tab = 'guests';
}

$search = isset($_GET['search']) ? trim((string)$_GET['search']) : '';
$limit = 15;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $limit;

$userRows = [];
$totalRegistered = 0;
$totalActive = 0;
$totalUserRevenue = 0.0;
$totalRecords = 0;
$totalPages = 1;

$govStatsAggregated = [];
$totalAllOrders = 0;
$topGovName = 'N/A';
$topGovCount = 0;
$topGovPercent = 0.0;
$totalGovernorates = 0;
$guestRows = [];

if ($tab === 'users') {
    $userWhere = 'WHERE u.role = "customer"';
    $userParams = [];

    if ($search !== '') {
        $userWhere .= ' AND (u.full_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ? OR u.city LIKE ?)';
        $searchWild = '%' . $search . '%';
        $userParams = [$searchWild, $searchWild, $searchWild, $searchWild];
    }

    if (isset($_GET['export']) && $_GET['export'] === 'csv') {
        $stmtExport = $pdo->prepare("
            SELECT u.id, u.full_name, u.email, u.phone, u.city, u.is_active, u.created_at,
                   COUNT(o.id) AS total_orders,
                   COALESCE(SUM({$hasOrderTotalCol}), 0) AS total_spent
            FROM users u
            LEFT JOIN orders o ON {$joinUserOrder}
            {$userWhere}
            GROUP BY u.id, u.full_name, u.email, u.phone, u.city, u.is_active, u.created_at
            ORDER BY u.id DESC
        ");
        $stmtExport->execute($userParams);
        $exportData = $stmtExport->fetchAll();

        $filename = 'graywalls_registered_customers_' . date('Y-m-d_H-i') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $out = fopen('php://output', 'w');
        fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($out, ['ID', 'Full Name', 'Email', 'Phone', 'City', 'Total Orders', 'Total Spent (EGP)', 'Status', 'Registration Date']);

        foreach ($exportData as $row) {
            fputcsv($out, [
                $row['id'],
                $row['full_name'],
                $row['email'],
                $row['phone'],
                $row['city'],
                $row['total_orders'],
                number_format((float)($row['total_spent'] ?? 0), 2, '.', ''),
                !empty($row['is_active']) ? 'Active' : 'Inactive',
                $row['created_at'],
            ]);
        }
        fclose($out);
        exit;
    }

    $stmtUserCount = $pdo->prepare("SELECT COUNT(*) FROM users u {$userWhere}");
    $stmtUserCount->execute($userParams);
    $totalRecords = (int)$stmtUserCount->fetchColumn();
    $totalPages = max(1, (int)ceil($totalRecords / $limit));
    if ($page > $totalPages) {
        $page = $totalPages;
        $offset = ($page - 1) * $limit;
    }

    $stmtUsers = $pdo->prepare("
        SELECT u.id, u.full_name, u.email, u.phone, u.city, u.is_active, u.created_at,
               COUNT(o.id) AS total_orders,
               COALESCE(SUM({$hasOrderTotalCol}), 0) AS total_spent,
               MAX(o.created_at) AS last_order_date
        FROM users u
        LEFT JOIN orders o ON {$joinUserOrder}
        {$userWhere}
        GROUP BY u.id, u.full_name, u.email, u.phone, u.city, u.is_active, u.created_at
        ORDER BY u.id DESC
        LIMIT ? OFFSET ?
    ");
    $bindIdx = 1;
    foreach ($userParams as $val) {
        $stmtUsers->bindValue($bindIdx++, $val, PDO::PARAM_STR);
    }
    $stmtUsers->bindValue($bindIdx++, $limit, PDO::PARAM_INT);
    $stmtUsers->bindValue($bindIdx++, $offset, PDO::PARAM_INT);
    $stmtUsers->execute();
    $userRows = $stmtUsers->fetchAll();

    $totalRegistered = (int)$pdo->query('SELECT COUNT(*) FROM users WHERE role = "customer"')->fetchColumn();
    $totalActive = (int)$pdo->query('SELECT COUNT(*) FROM users WHERE role = "customer" AND is_active = 1')->fetchColumn();
    $totalUserRevenue = (float)$pdo->query("
        SELECT COALESCE(SUM({$hasOrderTotalCol}), 0)
        FROM orders o
        INNER JOIN users u ON u.role = 'customer' AND u.email <> '' AND LOWER(TRIM(o.email)) = LOWER(TRIM(u.email))
    ")->fetchColumn();
}

if ($tab === 'guests') {
    $where = "WHERE {$guestCond}";
    $params = [];

    if ($search !== '') {
        $where .= ' AND (o.full_name LIKE ? OR o.phone LIKE ? OR o.city LIKE ? OR o.order_number LIKE ?)';
        $sw = '%' . $search . '%';
        $params = [$sw, $sw, $sw, $sw];
    }

    if (isset($_GET['export']) && $_GET['export'] === 'csv') {
        $stmtExport = $pdo->prepare("
            SELECT o.order_number, o.full_name, o.city, o.governorate, {$orderAddrCol} AS addr, o.phone, o.created_at, {$hasOrderTotalCol} AS order_total
            FROM orders o
            LEFT JOIN users u ON u.role = 'customer' AND u.email <> '' AND LOWER(TRIM(o.email)) = LOWER(TRIM(u.email))
            {$where}
            ORDER BY o.id DESC
        ");
        $stmtExport->execute($params);
        $allCustomers = $stmtExport->fetchAll();

        $filename = 'graywalls_guest_purchases_' . date('Y-m-d_H-i') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($output, ['Order #', 'Name', 'Governorate', 'Address', 'Phone', 'Date', 'Value (EGP)']);

        foreach ($allCustomers as $row) {
            $date = !empty($row['created_at']) ? date('Y-m-d H:i', strtotime((string)$row['created_at'])) : '';
            $govEn = normalizeGovernorateName((string)($row['city'] ?: ($row['governorate'] ?? '')));
            fputcsv($output, [
                $row['order_number'] ?? '',
                $row['full_name'] ?? '',
                $govEn,
                $row['addr'] ?? '',
                $row['phone'] ?? '',
                $date,
                $row['order_total'] ?? 0,
            ]);
        }
        fclose($output);
        exit;
    }

    $stmtGov = $pdo->query("
        SELECT COALESCE(NULLIF(o.city, ''), o.governorate) AS loc, COUNT(o.id) AS orders_count
        FROM orders o
        LEFT JOIN users u ON u.role = 'customer' AND u.email <> '' AND LOWER(TRIM(o.email)) = LOWER(TRIM(u.email))
        WHERE {$guestCond}
        GROUP BY COALESCE(NULLIF(o.city, ''), o.governorate)
    ");
    $rawGovStats = $stmtGov->fetchAll();

    foreach ($rawGovStats as $g) {
        $normalizedName = normalizeGovernorateName((string)($g['loc'] ?? ''));
        if (!isset($govStatsAggregated[$normalizedName])) {
            $govStatsAggregated[$normalizedName] = 0;
        }
        $govStatsAggregated[$normalizedName] += (int)($g['orders_count'] ?? 0);
        $totalAllOrders += (int)($g['orders_count'] ?? 0);
    }
    arsort($govStatsAggregated);

    if (!empty($govStatsAggregated)) {
        $topGovName = (string)array_key_first($govStatsAggregated);
        $topGovCount = (int)$govStatsAggregated[$topGovName];
    }
    $topGovPercent = $totalAllOrders > 0 ? round(($topGovCount / $totalAllOrders) * 100, 1) : 0.0;
    $totalGovernorates = count($govStatsAggregated);

    $stmtCount = $pdo->prepare("
        SELECT COUNT(o.id)
        FROM orders o
        LEFT JOIN users u ON u.role = 'customer' AND u.email <> '' AND LOWER(TRIM(o.email)) = LOWER(TRIM(u.email))
        {$where}
    ");
    $stmtCount->execute($params);
    $totalRecords = (int)$stmtCount->fetchColumn();
    $totalPages = max(1, (int)ceil($totalRecords / $limit));
    if ($page > $totalPages) {
        $page = $totalPages;
        $offset = ($page - 1) * $limit;
    }

    $stmtGuests = $pdo->prepare("
        SELECT o.id, o.order_number, o.full_name, o.city, o.governorate, {$orderAddrCol} AS addr, o.phone, o.created_at, {$hasOrderTotalCol} AS order_total
        FROM orders o
        LEFT JOIN users u ON u.role = 'customer' AND u.email <> '' AND LOWER(TRIM(o.email)) = LOWER(TRIM(u.email))
        {$where}
        ORDER BY o.id DESC
        LIMIT ? OFFSET ?
    ");
    $bindIdx = 1;
    foreach ($params as $val) {
        $stmtGuests->bindValue($bindIdx++, $val, PDO::PARAM_STR);
    }
    $stmtGuests->bindValue($bindIdx++, $limit, PDO::PARAM_INT);
    $stmtGuests->bindValue($bindIdx++, $offset, PDO::PARAM_INT);
    $stmtGuests->execute();
    $guestRows = $stmtGuests->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customers — Gray Walls Admin</title>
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

        <div class="mb-8 flex flex-col md:flex-row md:items-end justify-between gap-4">
            <div>
                <h2 class="font-display text-4xl font-black text-black mb-1">Customers</h2>
                <p class="text-sm text-gray-500 font-bold">Manage Gray Walls registered customers and direct guest orders</p>

                <div class="flex flex-wrap items-center gap-2 mt-4">
                    <a href="?tab=users" class="px-5 py-2 text-xs font-black uppercase tracking-wider transition-colors <?= $tab === 'users' ? 'bg-black text-white' : 'bg-white text-gray-700 border border-gray-200 hover:border-black' ?>">
                        Registered Customers (Accounts)
                    </a>
                    <a href="?tab=guests" class="px-5 py-2 text-xs font-black uppercase tracking-wider transition-colors <?= $tab === 'guests' ? 'bg-black text-white' : 'bg-white text-gray-700 border border-gray-200 hover:border-black' ?>">
                        Guest Customers (Direct Purchases)
                    </a>
                </div>
            </div>

            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                <form method="GET" class="relative">
                    <input type="hidden" name="tab" value="<?= e($tab) ?>">
                    <span class="absolute top-1/2 -translate-y-1/2 left-4 pointer-events-none">
                        <svg width="14" height="14" fill="none" stroke="#9ca3af" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                    </span>
                    <input type="text" name="search" value="<?= e($search) ?>"
                           placeholder="<?= $tab === 'users' ? 'Search by name, email, or phone...' : 'Search by name, phone, or city...' ?>"
                           class="h-11 w-full sm:w-80 border border-gray-200 bg-white pl-10 pr-4 text-sm font-bold text-black placeholder-gray-400 outline-none focus:border-black transition-colors">
                </form>

                <a href="?tab=<?= e($tab) ?>&export=csv<?= $search !== '' ? '&search=' . urlencode($search) : '' ?>"
                   class="h-11 px-5 bg-black text-white hover:bg-gray-800 transition-colors flex items-center justify-center gap-2 text-xs font-bold whitespace-nowrap">
                    <i class="bi bi-file-earmark-spreadsheet text-base"></i>
                    <span>Export Excel / CSV</span>
                </a>
            </div>
        </div>

        <?php if ($tab === 'users'): ?>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
                <div class="bg-white p-7 border border-gray-100 flex flex-col justify-between min-h-[140px]">
                    <div class="flex items-start justify-between">
                        <span class="text-xs font-bold text-gray-500 uppercase">Total Registered Accounts</span>
                        <div class="w-10 h-10 bg-[#f5f3ef] flex items-center justify-center text-black">
                            <i class="bi bi-people text-lg"></i>
                        </div>
                    </div>
                    <div class="my-2">
                        <h3 class="text-3xl font-black text-black"><?= number_format($totalRegistered) ?></h3>
                    </div>
                    <p class="text-xs font-bold text-gray-400">Customers with a registered account</p>
                </div>

                <div class="bg-black p-7 text-white flex flex-col justify-between min-h-[140px]">
                    <div class="flex items-start justify-between">
                        <span class="text-xs font-bold text-gray-300 uppercase">Active Accounts</span>
                        <div class="w-10 h-10 bg-white/10 flex items-center justify-center text-white">
                            <i class="bi bi-check-circle text-lg"></i>
                        </div>
                    </div>
                    <div class="my-2 flex items-baseline gap-2">
                        <h3 class="text-3xl font-black text-white"><?= number_format($totalActive) ?></h3>
                    </div>
                    <p class="text-xs font-bold text-gray-400">Active customer accounts</p>
                </div>

                <div class="bg-white p-7 border border-gray-100 flex flex-col justify-between min-h-[140px]">
                    <div class="flex items-start justify-between">
                        <span class="text-xs font-bold text-gray-500 uppercase">Total Registered Spending</span>
                        <div class="w-10 h-10 bg-[#f5f3ef] flex items-center justify-center text-black">
                            <i class="bi bi-wallet2 text-lg"></i>
                        </div>
                    </div>
                    <div class="my-2">
                        <h3 class="text-3xl font-black text-black"><?= e($currency . ' ' . number_format($totalUserRevenue, $decimals)) ?></h3>
                    </div>
                    <p class="text-xs font-bold text-gray-400">Value of orders linked to accounts</p>
                </div>
            </div>

            <div class="bg-white border border-gray-100">
                <div class="p-6 border-b border-gray-100 flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        <h3 class="font-display text-2xl font-black text-black">Registered Customers List</h3>
                        <span class="inline-block border border-gray-200 px-2 py-0.5 text-[10px] tracking-[1px] font-bold text-gray-500 uppercase">
                            <?= number_format($totalRecords) ?> Customers
                        </span>
                    </div>
                </div>

                <div class="overflow-x-auto custom-scrollbar">
                    <table class="w-full text-left border-collapse min-w-[950px]">
                        <thead>
                            <tr class="bg-[#fcfcfc] border-b border-gray-100 text-[10px] tracking-[1px] text-gray-500 uppercase">
                                <th class="py-4 px-6 font-bold">Customer</th>
                                <th class="py-4 px-6 font-bold">Email</th>
                                <th class="py-4 px-6 font-bold">Phone</th>
                                <th class="py-4 px-6 font-bold">City</th>
                                <th class="py-4 px-6 font-bold">Orders</th>
                                <th class="py-4 px-6 font-bold">Total Spent</th>
                                <th class="py-4 px-6 font-bold">Registration Date</th>
                                <th class="py-4 px-6 font-bold text-center">Status</th>
                            </tr>
                        </thead>
                        <tbody class="text-sm">
                            <?php if (!empty($userRows)): ?>
                                <?php foreach ($userRows as $user): ?>
                                <?php
                                    $isAct = (int)($user['is_active'] ?? 1) === 1;
                                    $uid = (int)$user['id'];
                                ?>
                                <tr class="border-b border-gray-50 hover:bg-[#f6f6f6] transition-colors">
                                    <td class="py-4 px-6">
                                        <div class="flex items-center gap-3">
                                            <a href="customer_profile.php?id=<?= $uid ?>" class="w-10 h-10 rounded-full bg-[#f6f6f6] border border-gray-200 flex items-center justify-center font-black text-black shrink-0 hover:border-black transition-colors" title="View Profile">
                                                <?= e(mb_substr((string)($user['full_name'] ?? '?'), 0, 1, 'UTF-8')) ?>
                                            </a>
                                            <div>
                                                <a href="customer_profile.php?id=<?= $uid ?>" class="font-bold text-black hover:underline whitespace-nowrap block" title="View Profile">
                                                    <?= e((string)($user['full_name'] ?? '')) ?>
                                                </a>
                                                <span class="block text-xs text-gray-400">ID: #<?= $uid ?></span>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="py-4 px-6 text-gray-600 font-medium">
                                        <span><?= e((string)($user['email'] ?? '')) ?></span>
                                    </td>
                                    <td class="py-4 px-6">
                                        <span class="font-bold text-black"><?= e((string)($user['phone'] ?: '—')) ?></span>
                                    </td>
                                    <td class="py-4 px-6 text-gray-700 font-bold">
                                        <?= e(normalizeGovernorateName((string)($user['city'] ?? 'Unknown'))) ?>
                                    </td>
                                    <td class="py-4 px-6 font-bold text-black">
                                        <span class="inline-block bg-neutral-100 px-2.5 py-1 text-xs"><?= (int)($user['total_orders'] ?? 0) ?> Order(s)</span>
                                    </td>
                                    <td class="py-4 px-6 font-bold text-black">
                                        <?= e($currency . ' ' . number_format((float)($user['total_spent'] ?? 0), $decimals)) ?>
                                    </td>
                                    <td class="py-4 px-6 text-gray-500 font-bold whitespace-nowrap">
                                        <?= e(!empty($user['created_at']) ? date('Y-m-d', strtotime((string)$user['created_at'])) : '—') ?>
                                    </td>
                                    <td class="py-4 px-6 text-center">
                                        <form method="POST" action="customers.php?tab=users<?= $search !== '' ? '&search=' . urlencode($search) : '' ?>" class="inline-block">
                                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="action" value="toggle_status">
                                            <input type="hidden" name="user_id" value="<?= $uid ?>">
                                            <input type="hidden" name="status" value="<?= $isAct ? 0 : 1 ?>">
                                            <button type="submit" class="px-3 py-1 text-xs font-bold uppercase transition-colors cursor-pointer <?= $isAct ? 'bg-green-100 text-green-800 hover:bg-red-100 hover:text-red-800' : 'bg-red-100 text-red-800 hover:bg-green-100 hover:text-green-800' ?>" title="Click to toggle status">
                                                <?= $isAct ? 'Active' : 'Inactive' ?>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="8" class="py-16 text-center text-gray-400 font-bold text-sm">
                                        <?= $search !== '' ? 'No matching accounts found' : 'No accounts registered yet' ?>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="flex flex-col sm:flex-row items-center justify-between p-6 border-t border-gray-100 gap-4">
                    <p class="text-xs text-gray-400 font-bold">
                        Showing <?= count($userRows) ?> of <?= $totalRecords ?> registered customer(s)
                    </p>
                    <?php if ($totalPages > 1): ?>
                    <div class="flex items-center gap-1">
                        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                            <a href="?tab=users&page=<?= $i ?><?= $search !== '' ? '&search=' . urlencode($search) : '' ?>"
                               class="w-9 h-9 flex items-center justify-center text-xs font-bold border transition-all <?= $page === $i ? 'bg-black text-white border-black' : 'bg-white text-gray-500 border-gray-200 hover:border-black hover:text-black' ?>">
                                <?= $i ?>
                            </a>
                        <?php endfor; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

        <?php else: ?>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
                <div class="bg-white p-7 border border-gray-100 flex flex-col justify-between min-h-[160px]">
                    <div class="flex items-start justify-between">
                        <span class="text-xs font-bold text-gray-500 uppercase">Total Guest Orders</span>
                        <div class="w-10 h-10 bg-[#f5f3ef] flex items-center justify-center text-black">
                            <i class="bi bi-grid text-lg"></i>
                        </div>
                    </div>
                    <div class="my-3">
                        <h3 class="text-4xl font-black text-black"><?= number_format($totalAllOrders) ?></h3>
                    </div>
                    <p class="text-xs font-bold text-gray-400">All guest shipping orders</p>
                </div>

                <div class="bg-black p-7 text-white flex flex-col justify-between min-h-[160px]">
                    <div class="flex items-start justify-between">
                        <span class="text-xs font-bold text-gray-300 uppercase">Top Governorate</span>
                        <div class="w-10 h-10 bg-white/10 flex items-center justify-center text-white">
                            <i class="bi bi-geo-alt text-lg"></i>
                        </div>
                    </div>
                    <div class="my-3 flex items-baseline gap-2">
                        <h3 class="text-3xl font-black text-white"><?= e($topGovName) ?></h3>
                    </div>
                    <p class="text-xs font-bold text-gray-400">
                        Accounts for <?= $topGovPercent ?>% (<?= number_format($topGovCount) ?> order(s))
                    </p>
                </div>

                <div class="bg-white p-7 border border-gray-100 flex flex-col justify-between min-h-[160px]">
                    <div class="flex items-start justify-between">
                        <span class="text-xs font-bold text-gray-500 uppercase">Active Governorates</span>
                        <div class="w-10 h-10 bg-[#f5f3ef] flex items-center justify-center text-black">
                            <i class="bi bi-arrow-left-right text-lg"></i>
                        </div>
                    </div>
                    <div class="my-3">
                        <h3 class="text-4xl font-black text-black"><?= number_format($totalGovernorates) ?></h3>
                    </div>
                    <p class="text-xs font-bold text-gray-400">Governorates ordered from</p>
                </div>
            </div>

            <div class="bg-white border border-gray-100 p-6 md:p-8 mb-8">
                <h3 class="font-display text-2xl font-black text-black mb-8">Governorate Statistics</h3>
                <?php if (!empty($govStatsAggregated)): ?>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-x-14 gap-y-6">
                        <?php foreach ($govStatsAggregated as $govName => $count):
                            $percent = $totalAllOrders > 0 ? round(($count / $totalAllOrders) * 100, 1) : 0.0;
                        ?>
                        <div>
                            <div class="flex items-center justify-between mb-2">
                                <span class="font-black text-sm text-black">
                                    <?= e((string)$govName) ?>
                                </span>
                                <span class="text-xs font-bold text-gray-500">
                                    <?= $percent ?>% (<?= number_format((int)$count) ?>)
                                </span>
                            </div>
                            <div class="w-full h-2 bg-[#f2f2f2] overflow-hidden">
                                <div class="bg-black h-full transition-all duration-500" style="width: <?= $percent ?>%;"></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p class="text-center text-gray-400 font-bold text-sm py-6">No governorate data recorded yet</p>
                <?php endif; ?>
            </div>

            <div class="bg-white border border-gray-100">
                <div class="p-6 border-b border-gray-100 flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        <h3 class="font-display text-2xl font-black text-black">Guest Customers List</h3>
                        <span class="inline-block border border-gray-200 px-2 py-0.5 text-[10px] tracking-[1px] font-bold text-gray-500 uppercase">
                            <?= number_format($totalRecords) ?> records
                        </span>
                    </div>
                </div>

                <div class="overflow-x-auto custom-scrollbar">
                    <table class="w-full text-left border-collapse min-w-[950px]">
                        <thead>
                            <tr class="bg-[#fcfcfc] border-b border-gray-100 text-[10px] tracking-[1px] text-gray-500 uppercase">
                                <th class="py-4 px-6 font-bold">Name</th>
                                <th class="py-4 px-6 font-bold">Governorate</th>
                                <th class="py-4 px-6 font-bold">Address</th>
                                <th class="py-4 px-6 font-bold">Phone</th>
                                <th class="py-4 px-6 font-bold">Order #</th>
                                <th class="py-4 px-6 font-bold">Date</th>
                            </tr>
                        </thead>
                        <tbody class="text-sm">
                            <?php if (!empty($guestRows)): ?>
                                <?php foreach ($guestRows as $customer):
                                    $govLabel = normalizeGovernorateName((string)($customer['city'] ?: ($customer['governorate'] ?? '')));
                                    $ordNum = (string)($customer['order_number'] ?? ('#' . (int)$customer['id']));
                                ?>
                                <tr class="border-b border-gray-50 hover:bg-[#f6f6f6] transition-colors">
                                    <td class="py-4 px-6">
                                        <div class="flex items-center gap-3">
                                            <div class="w-10 h-10 rounded-full bg-[#f6f6f6] border border-gray-200 flex items-center justify-center font-black text-black shrink-0">
                                                <?= e(mb_substr((string)($customer['full_name'] ?? '?'), 0, 1, 'UTF-8')) ?>
                                            </div>
                                            <p class="font-bold text-black whitespace-nowrap"><?= e((string)($customer['full_name'] ?? '')) ?></p>
                                        </div>
                                    </td>
                                    <td class="py-4 px-6 whitespace-nowrap">
                                        <span><?= e($govLabel) ?></span>
                                    </td>
                                    <td class="py-4 px-6 text-gray-600 font-medium">
                                        <div class="max-w-[220px] truncate" title="<?= e((string)($customer['addr'] ?? '')) ?>">
                                            <?= e((string)($customer['addr'] ?? '')) ?>
                                        </div>
                                    </td>
                                    <td class="py-4 px-6">
                                        <span class="font-bold text-black"><?= e((string)($customer['phone'] ?? '')) ?></span>
                                    </td>
                                    <td class="py-4 px-6 font-bold text-black">
                                        <a href="../../order_receipt.php?order=<?= rawurlencode($ordNum) ?>" class="text-black hover:underline">
                                            <?= e($ordNum) ?>
                                        </a>
                                    </td>
                                    <td class="py-4 px-6 text-gray-500 font-bold whitespace-nowrap">
                                        <span><?= e(!empty($customer['created_at']) ? date('Y-m-d H:i', strtotime((string)$customer['created_at'])) : '') ?></span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" class="py-16 text-center text-gray-400 font-bold text-sm">
                                        <?= $search !== '' ? 'No matching results found' : 'No guest orders registered yet' ?>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="flex flex-col sm:flex-row items-center justify-between p-6 border-t border-gray-100 gap-4">
                    <p class="text-xs text-gray-400 font-bold">
                        Showing <?= count($guestRows) ?> of <?= $totalRecords ?> record(s)
                    </p>
                    <?php if ($totalPages > 1): ?>
                    <div class="flex items-center gap-1">
                        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                            <a href="?tab=guests&page=<?= $i ?><?= $search !== '' ? '&search=' . urlencode($search) : '' ?>"
                               class="w-9 h-9 flex items-center justify-center text-xs font-bold border transition-all <?= $page === $i ? 'bg-black text-white border-black' : 'bg-white text-gray-500 border-gray-200 hover:border-black hover:text-black' ?>">
                                <?= $i ?>
                            </a>
                        <?php endfor; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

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