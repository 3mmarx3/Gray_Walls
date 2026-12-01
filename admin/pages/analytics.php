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

$pdo->exec("
    CREATE TABLE IF NOT EXISTS site_analytics (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        visit_date DATE NOT NULL,
        visit_time TIME NOT NULL,
        country_code VARCHAR(16) NOT NULL DEFAULT 'Unknown',
        ip_address VARCHAR(64) NOT NULL DEFAULT '',
        latitude DECIMAL(10,6) DEFAULT NULL,
        longitude DECIMAL(10,6) DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        KEY idx_visit_date (visit_date),
        KEY idx_country (country_code)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$cols = $pdo->query("SHOW COLUMNS FROM site_analytics")->fetchAll(PDO::FETCH_COLUMN);
if (!in_array('latitude', $cols, true)) {
    $pdo->exec("ALTER TABLE site_analytics ADD COLUMN latitude DECIMAL(10,6) DEFAULT NULL");
}
if (!in_array('longitude', $cols, true)) {
    $pdo->exec("ALTER TABLE site_analytics ADD COLUMN longitude DECIMAL(10,6) DEFAULT NULL");
}

if (!isset($_SESSION['gw_counted_visit'])) {
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ip = trim(explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
    } elseif (!empty($_SERVER['HTTP_CLIENT_IP'])) {
        $ip = (string)$_SERVER['HTTP_CLIENT_IP'];
    }

    $visitorCountry = 'Unknown';
    $latitude = null;
    $longitude = null;

    if ($ip !== '' && $ip !== '127.0.0.1' && $ip !== '::1') {
        $ctx = stream_context_create(['http' => ['timeout' => 2]]);
        $apiRes = @file_get_contents("http://ip-api.com/json/" . rawurlencode($ip), false, $ctx);
        if ($apiRes !== false) {
            $details = json_decode($apiRes);
            if ($details && isset($details->status) && $details->status === 'success') {
                $visitorCountry = (string)($details->countryCode ?? 'Unknown');
                $latitude = isset($details->lat) ? (float)$details->lat : null;
                $longitude = isset($details->lon) ? (float)$details->lon : null;
            }
        }
    } else {
        $visitorCountry = 'EG';
    }

    $vDate = date('Y-m-d');
    $vTime = date('H:i:s');

    $stmt = $pdo->prepare("INSERT INTO site_analytics (visit_date, visit_time, country_code, ip_address, latitude, longitude) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->execute([$vDate, $vTime, $visitorCountry, $ip, $latitude, $longitude]);

    $_SESSION['gw_counted_visit'] = true;
}

$today = date('Y-m-d');
$stmtToday = $pdo->prepare("SELECT COUNT(*) FROM site_analytics WHERE visit_date = ?");
$stmtToday->execute([$today]);
$todayVisitors = (int)$stmtToday->fetchColumn();

$totalVisits = (int)$pdo->query("SELECT COUNT(*) FROM site_analytics")->fetchColumn();
$last7Days   = (int)$pdo->query("SELECT COUNT(*) FROM site_analytics WHERE visit_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)")->fetchColumn();
$last30Days  = (int)$pdo->query("SELECT COUNT(*) FROM site_analytics WHERE visit_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)")->fetchColumn();

$stmtCountries = $pdo->query("SELECT country_code, COUNT(*) AS cnt FROM site_analytics GROUP BY country_code ORDER BY cnt DESC LIMIT 10");
$countriesStats = $stmtCountries->fetchAll();

$limit = 10;
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$totalPages = max(1, (int)ceil($totalVisits / $limit));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $limit;

$stmtRows = $pdo->prepare("SELECT id, visit_date, visit_time, country_code, ip_address FROM site_analytics ORDER BY id DESC LIMIT :lim OFFSET :off");
$stmtRows->bindValue(':lim', $limit, PDO::PARAM_INT);
$stmtRows->bindValue(':off', $offset, PDO::PARAM_INT);
$stmtRows->execute();
$analyticsRows = $stmtRows->fetchAll();
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Analytics — Gray Walls Admin</title>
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
        .custom-scrollbar::-webkit-scrollbar { height: 5px; }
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
        <div class="mb-10 flex flex-col md:flex-row md:items-end justify-between gap-4">
            <div>
                <h2 class="font-display text-4xl font-black text-black mb-1">Analytics</h2>
                <p class="text-sm text-gray-500 font-bold">Monitor Gray Walls visitor analytics and store traffic</p>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-10">
            <div class="bg-white border border-gray-100 p-6">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-[1px]">Today's Visitors</p>
                <div class="mt-3 flex items-end justify-between">
                    <h3 class="text-3xl font-black text-black"><?= number_format($todayVisitors) ?></h3>
                    <div class="w-12 h-12 bg-[#f6f6f6] flex items-center justify-center text-black">
                        <i class="bi bi-person-check text-xl"></i>
                    </div>
                </div>
            </div>
            <div class="bg-white border border-gray-100 p-6">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-[1px]">Total Visits</p>
                <div class="mt-3 flex items-end justify-between">
                    <h3 class="text-3xl font-black text-black"><?= number_format($totalVisits) ?></h3>
                    <div class="w-12 h-12 bg-[#f6f6f6] flex items-center justify-center text-black">
                        <i class="bi bi-bar-chart-line text-xl"></i>
                    </div>
                </div>
            </div>
            <div class="bg-white border border-gray-100 p-6">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-[1px]">Last 7 Days</p>
                <div class="mt-3 flex items-end justify-between">
                    <h3 class="text-3xl font-black text-black"><?= number_format($last7Days) ?></h3>
                    <div class="w-12 h-12 bg-[#f6f6f6] flex items-center justify-center text-black">
                        <i class="bi bi-calendar-week text-xl"></i>
                    </div>
                </div>
            </div>
            <div class="bg-white border border-gray-100 p-6">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-[1px]">Last 30 Days</p>
                <div class="mt-3 flex items-end justify-between">
                    <h3 class="text-3xl font-black text-black"><?= number_format($last30Days) ?></h3>
                    <div class="w-12 h-12 bg-[#f6f6f6] flex items-center justify-center text-black">
                        <i class="bi bi-calendar-month text-xl"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="bg-white border border-gray-100 mb-10 p-6">
            <h3 class="font-display text-xl font-black text-black mb-6">Country Statistics</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-x-10 gap-y-6">
                <?php if ($totalVisits > 0): foreach ($countriesStats as $cStat):
                    $cntVal = (int)($cStat['cnt'] ?? 0);
                    $percent = round(($cntVal / $totalVisits) * 100, 1);
                ?>
                <div>
                    <div class="flex justify-between items-end text-sm font-bold text-gray-700 mb-2">
                        <span class="uppercase tracking-[1px]"><?= e((string)($cStat['country_code'] ?? 'Unknown')) ?></span>
                        <span class="text-xs text-gray-500"><?= $percent ?>% (<?= number_format($cntVal) ?>)</span>
                    </div>
                    <div class="w-full bg-[#f5f3ef] h-1.5 overflow-hidden">
                        <div class="bg-black h-full" style="width: <?= $percent ?>%"></div>
                    </div>
                </div>
                <?php endforeach; else: ?>
                <p class="text-sm text-gray-400 font-bold col-span-2">Not enough data yet.</p>
                <?php endif; ?>
            </div>
        </div>

        <div class="bg-white border border-gray-100">
            <div class="p-6 border-b border-gray-100 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <h3 class="font-display text-2xl font-black text-black">Live Visit Log</h3>
                    <span class="inline-block border border-gray-200 px-2 py-0.5 text-[10px] tracking-[1px] font-bold text-gray-500 uppercase">
                        <?= number_format($totalVisits) ?> visit(s)
                    </span>
                </div>
            </div>

            <div class="overflow-x-auto custom-scrollbar">
                <table class="w-full text-left border-collapse min-w-[900px]">
                    <thead>
                        <tr class="bg-[#fcfcfc] border-b border-gray-100 text-[10px] tracking-[1px] text-gray-500 uppercase">
                            <th class="py-4 px-6 font-bold">#</th>
                            <th class="py-4 px-6 font-bold">Country</th>
                            <th class="py-4 px-6 font-bold">IP Address</th>
                            <th class="py-4 px-6 font-bold">Date</th>
                            <th class="py-4 px-6 font-bold">Time</th>
                        </tr>
                    </thead>
                    <tbody class="text-sm">
                        <?php if (!empty($analyticsRows)): ?>
                            <?php foreach ($analyticsRows as $i => $row): ?>
                            <tr class="border-b border-gray-50 hover:bg-[#f6f6f6] transition-colors">
                                <td class="py-4 px-6 text-xs font-bold text-gray-400"><?= $offset + $i + 1 ?></td>
                                <td class="py-4 px-6">
                                    <span class="inline-block border border-gray-200 px-2 py-0.5 text-[10px] tracking-[1px] font-bold text-gray-600">
                                        <?= e((string)($row['country_code'] ?? 'Unknown')) ?>
                                    </span>
                                </td>
                                <td class="py-4 px-6 text-gray-600 font-semibold">
                                    <?= e((string)($row['ip_address'] ?? '')) ?>
                                </td>
                                <td class="py-4 px-6 text-gray-600">
                                    <span class="inline-flex items-center gap-1">
                                        <i class="bi bi-calendar3 text-xs text-gray-400"></i>
                                        <?= e((string)($row['visit_date'] ?? '')) ?>
                                    </span>
                                </td>
                                <td class="py-4 px-6 text-gray-600">
                                    <span class="inline-flex items-center gap-1">
                                        <i class="bi bi-clock text-xs text-gray-400"></i>
                                        <?= e(date('h:i A', strtotime((string)($row['visit_time'] ?? 'now')))) ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" class="py-16 text-center text-gray-400 font-bold text-sm">
                                    No visits recorded yet.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="flex flex-col sm:flex-row items-center justify-between p-6 border-t border-gray-100 gap-4">
                <p class="text-xs text-gray-400 font-bold">
                    Showing <?= count($analyticsRows) ?> of <?= $totalVisits ?> total visits
                </p>
                <?php if ($totalPages > 1): ?>
                <div class="flex items-center gap-1">
                    <?php if ($page > 1): ?>
                        <a href="?page=<?= $page - 1 ?>"
                           class="w-9 h-9 flex items-center justify-center bg-white text-gray-500 border border-gray-200 hover:border-black hover:text-black transition-all">
                            <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="15 18 9 12 15 6"></polyline></svg>
                        </a>
                    <?php else: ?>
                        <span class="w-9 h-9 flex items-center justify-center bg-gray-50 text-gray-300 border border-gray-100 cursor-not-allowed">
                            <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="15 18 9 12 15 6"></polyline></svg>
                        </span>
                    <?php endif; ?>

                    <?php
                    $visiblePages = 3;
                    $startPage = max(1, $page - 1);
                    $endPage = min($totalPages, $startPage + $visiblePages - 1);

                    if ($endPage - $startPage + 1 < $visiblePages) {
                        $startPage = max(1, $endPage - $visiblePages + 1);
                    }
                    ?>
                    <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                        <a href="?page=<?= $i ?>"
                           class="w-9 h-9 flex items-center justify-center text-xs font-bold border transition-all
                                <?= $page === $i
                                    ? 'bg-black text-white border-black'
                                    : 'bg-white text-gray-500 border-gray-200 hover:border-black hover:text-black' ?>">
                            <?= $i ?>
                        </a>
                    <?php endfor; ?>

                    <?php if ($page < $totalPages): ?>
                        <a href="?page=<?= $page + 1 ?>"
                           class="w-9 h-9 flex items-center justify-center bg-white text-gray-500 border border-gray-200 hover:border-black hover:text-black transition-all">
                            <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="9 18 15 12 9 6"></polyline></svg>
                        </a>
                    <?php else: ?>
                        <span class="w-9 h-9 flex items-center justify-center bg-gray-50 text-gray-300 border border-gray-100 cursor-not-allowed">
                            <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="9 18 15 12 9 6"></polyline></svg>
                        </span>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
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
</script>

</body>
</html>