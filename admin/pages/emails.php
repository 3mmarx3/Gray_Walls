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
    CREATE TABLE IF NOT EXISTS newsletter_subscribers (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        email VARCHAR(190) NOT NULL UNIQUE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_subscriber'])) {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedToken)) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }

    $id = (int)($_POST['delete_subscriber'] ?? 0);
    if ($id > 0) {
        $stmt = $pdo->prepare('DELETE FROM newsletter_subscribers WHERE id = ?');
        $stmt->execute([$id]);
    }
    header('Location: emails.php?msg=deleted');
    exit;
}

$search = isset($_GET['search']) ? trim((string)$_GET['search']) : '';
$where = 'WHERE 1=1';
$params = [];
if ($search !== '') {
    $where .= ' AND email LIKE ?';
    $params[] = '%' . $search . '%';
}

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $stmtExport = $pdo->prepare("SELECT id, email, created_at FROM newsletter_subscribers {$where} ORDER BY id DESC");
    $stmtExport->execute($params);
    $exportData = $stmtExport->fetchAll();

    $filename = 'graywalls_newsletter_subscribers_' . date('Y-m-d_H-i') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
    fputcsv($out, ['ID', 'Email Address', 'Subscribed Date']);

    foreach ($exportData as $row) {
        fputcsv($out, [
            $row['id'] ?? '',
            $row['email'] ?? '',
            $row['created_at'] ?? '',
        ]);
    }
    fclose($out);
    exit;
}

$limit = 15;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $limit;

$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM newsletter_subscribers {$where}");
$stmtCount->execute($params);
$totalRecords = (int)$stmtCount->fetchColumn();
$totalPages = max(1, (int)ceil($totalRecords / $limit));
if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $limit;
}

$stmtList = $pdo->prepare("
    SELECT id, email, created_at
    FROM newsletter_subscribers
    {$where}
    ORDER BY id DESC
    LIMIT ? OFFSET ?
");
$bindIdx = 1;
foreach ($params as $val) {
    $stmtList->bindValue($bindIdx++, $val, PDO::PARAM_STR);
}
$stmtList->bindValue($bindIdx++, $limit, PDO::PARAM_INT);
$stmtList->bindValue($bindIdx++, $offset, PDO::PARAM_INT);
$stmtList->execute();
$subscribers = $stmtList->fetchAll();

$totalSubscribers = (int)$pdo->query('SELECT COUNT(*) FROM newsletter_subscribers')->fetchColumn();
$flash = (string)($_GET['msg'] ?? '');
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Newsletter Subscribers — Gray Walls Admin</title>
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
                <h2 class="font-display text-4xl font-black text-black mb-1">Newsletter Subscribers</h2>
                <p class="text-sm text-gray-500 font-bold">Manage Gray Walls emails collected from the storefront subscription form</p>
            </div>

            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                <form method="GET" action="emails.php" class="relative">
                    <span class="absolute top-1/2 -translate-y-1/2 left-4 pointer-events-none">
                        <svg width="14" height="14" fill="none" stroke="#9ca3af" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                    </span>
                    <input type="text" name="search" value="<?= e($search) ?>"
                           placeholder="Search by email address..."
                           class="h-11 w-full sm:w-80 border border-gray-200 bg-white pl-10 pr-4 text-sm font-bold text-black placeholder-gray-400 outline-none focus:border-black transition-colors">
                </form>

                <a href="?export=csv<?= $search !== '' ? '&search=' . urlencode($search) : '' ?>"
                   class="h-11 px-5 bg-black text-white hover:bg-gray-800 transition-colors flex items-center justify-center gap-2 text-xs font-bold whitespace-nowrap">
                    <i class="bi bi-file-earmark-spreadsheet text-base"></i>
                    <span>Export CSV</span>
                </a>
            </div>
        </div>

        <?php if ($flash === 'deleted'): ?>
            <div class="mb-6 flex items-center gap-3 bg-green-50 border border-green-200 px-5 py-4 text-green-700 font-bold text-sm">Subscriber removed successfully.</div>
        <?php endif; ?>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-8">
            <div class="bg-white p-7 border border-gray-100 flex flex-col justify-between min-h-[140px]">
                <div class="flex items-start justify-between">
                    <span class="text-xs font-bold text-gray-500 uppercase">Total Subscribers</span>
                    <div class="w-10 h-10 bg-[#f5f3ef] flex items-center justify-center text-black">
                        <i class="bi bi-envelope-check text-lg"></i>
                    </div>
                </div>
                <div class="my-2">
                    <h3 class="text-3xl font-black text-black"><?= number_format($totalSubscribers) ?></h3>
                </div>
                <p class="text-xs font-bold text-gray-400">Total emails registered for Gray Walls updates</p>
            </div>

            <div class="bg-black p-7 text-white flex flex-col justify-between min-h-[140px]">
                <div class="flex items-start justify-between">
                    <span class="text-xs font-bold text-gray-300 uppercase">Storefront Form</span>
                    <div class="w-10 h-10 bg-white/10 flex items-center justify-center text-white">
                        <i class="bi bi-envelope-at text-lg"></i>
                    </div>
                </div>
                <div class="my-2">
                    <h3 class="text-3xl font-black text-white"><?= number_format($totalRecords) ?></h3>
                </div>
                <p class="text-xs font-bold text-gray-400">Matching current filter</p>
            </div>
        </div>

        <div class="bg-white border border-gray-100">
            <div class="p-6 border-b border-gray-100 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <h3 class="font-display text-2xl font-black text-black">Subscribers List</h3>
                    <span class="inline-block border border-gray-200 px-2 py-0.5 text-[10px] tracking-[1px] font-bold text-gray-500 uppercase">
                        <?= number_format($totalRecords) ?> Email(s)
                    </span>
                </div>
            </div>

            <div class="overflow-x-auto custom-scrollbar">
                <table class="w-full text-left border-collapse min-w-[700px]">
                    <thead>
                        <tr class="bg-[#fcfcfc] border-b border-gray-100 text-[10px] tracking-[1px] text-gray-500 uppercase">
                            <th class="py-4 px-6 font-bold">#</th>
                            <th class="py-4 px-6 font-bold">Email Address</th>
                            <th class="py-4 px-6 font-bold">Subscribed Date</th>
                            <th class="py-4 px-6 font-bold text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="text-sm">
                        <?php if (!empty($subscribers)): ?>
                            <?php foreach ($subscribers as $sub): ?>
                            <?php $sid = (int)$sub['id']; ?>
                            <tr class="border-b border-gray-50 hover:bg-[#f6f6f6] transition-colors">
                                <td class="py-4 px-6 font-black text-gray-400 text-xs">
                                    <?= e(str_pad((string)$sid, 3, '0', STR_PAD_LEFT)) ?>
                                </td>
                                <td class="py-4 px-6 font-bold text-black" dir="ltr">
                                    <?= e((string)($sub['email'] ?? '')) ?>
                                </td>
                                <td class="py-4 px-6 text-gray-500 font-bold whitespace-nowrap" dir="ltr">
                                    <?= e((string)($sub['created_at'] ?? '')) ?>
                                </td>
                                <td class="py-4 px-6 text-center">
                                    <form method="POST" action="emails.php" class="inline-block m-0 p-0" onsubmit="return confirm('Are you sure you want to delete this subscriber?');">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                        <input type="hidden" name="delete_subscriber" value="<?= $sid ?>">
                                        <button type="submit" title="Delete" class="w-8 h-8 inline-flex items-center justify-center border border-gray-200 text-gray-400 hover:border-red-500 hover:text-red-500 transition-all bg-transparent cursor-pointer">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="4" class="py-16 text-center text-gray-400 font-bold text-sm">
                                    <?= $search !== '' ? 'No matching emails found' : 'No newsletter subscribers yet' ?>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="flex flex-col sm:flex-row items-center justify-between p-6 border-t border-gray-100 gap-4">
                <p class="text-xs text-gray-400 font-bold">
                    Showing <?= count($subscribers) ?> of <?= $totalRecords ?> subscriber(s)
                </p>
                <?php if ($totalPages > 1): ?>
                <div class="flex items-center gap-1">
                    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                        <a href="?page=<?= $i ?><?= $search !== '' ? '&search=' . urlencode($search) : '' ?>"
                           class="w-9 h-9 flex items-center justify-center text-xs font-bold border transition-all <?= $page === $i ? 'bg-black text-white border-black' : 'bg-white text-gray-500 border-gray-200 hover:border-black hover:text-black' ?>">
                            <?= $i ?>
                        </a>
                    <?php endfor; ?>
                </div>
                <?php endif; ?>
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