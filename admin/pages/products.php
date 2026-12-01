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

function gwProdImgSrc(string $src): string {
    if ($src === '') {
        return '../../assets/wall-art-hires.jpg';
    }
    if (strpos($src, 'http://') === 0 || strpos($src, 'https://') === 0 || strpos($src, '/') === 0) {
        return $src;
    }
    if (strpos($src, 'uploads/') === 0 || strpos($src, 'assets/') === 0 || strpos($src, 'logo/') === 0) {
        return '../../' . $src;
    }
    return 'https://images.unsplash.com/photo-' . $src . '?auto=format&fit=crop&w=500&q=75';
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

$prodCols = $pdo->query("SHOW COLUMNS FROM products")->fetchAll(PDO::FETCH_COLUMN);
if (!in_array('is_active', $prodCols, true)) {
    $pdo->exec("ALTER TABLE products ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1");
}
if (!in_array('discount_pct', $prodCols, true)) {
    $pdo->exec("ALTER TABLE products ADD COLUMN discount_pct INT NOT NULL DEFAULT 0");
}
if (!in_array('old_price', $prodCols, true)) {
    $pdo->exec("ALTER TABLE products ADD COLUMN old_price DECIMAL(10,2) DEFAULT NULL");
}
if (!in_array('detail_img', $prodCols, true)) {
    $pdo->exec("ALTER TABLE products ADD COLUMN detail_img VARCHAR(255) DEFAULT NULL");
}
if (!in_array('alt_img', $prodCols, true)) {
    $pdo->exec("ALTER TABLE products ADD COLUMN alt_img VARCHAR(255) DEFAULT NULL");
}

$search = isset($_GET['search']) ? trim((string)$_GET['search']) : '';
$limit = 12;
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $limit;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedToken)) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }

    $deleteId = (int)($_POST['delete_id'] ?? 0);
    if ($deleteId > 0) {
        $stmtCheckOrders = $pdo->prepare('SELECT COUNT(*) FROM order_items WHERE product_id = ?');
        $stmtCheckOrders->execute([$deleteId]);
        $orderCount = (int)$stmtCheckOrders->fetchColumn();

        if ($orderCount > 0) {
            $pdo->prepare('UPDATE products SET is_active = 0 WHERE id = ?')->execute([$deleteId]);
            header('Location: products.php?msg=archived&page=' . $page . ($search !== '' ? '&search=' . urlencode($search) : ''));
            exit;
        }

        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM product_media WHERE product_id = ?')->execute([$deleteId]);
        $pdo->prepare('DELETE FROM product_colorways WHERE product_id = ?')->execute([$deleteId]);
        $pdo->prepare('DELETE FROM cart_items WHERE product_id = ?')->execute([$deleteId]);
        $pdo->prepare('DELETE FROM products WHERE id = ?')->execute([$deleteId]);
        $pdo->commit();

        header('Location: products.php?msg=deleted&page=' . $page . ($search !== '' ? '&search=' . urlencode($search) : ''));
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_featured'])) {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedToken)) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }

    $pid = (int)($_POST['toggle_featured'] ?? 0);
    if ($pid > 0) {
        $pdo->prepare('UPDATE products SET discount_pct = CASE WHEN COALESCE(discount_pct, 0) > 0 THEN 0 ELSE 25 END WHERE id = ?')->execute([$pid]);
    }
    header('Location: products.php?page=' . $page . ($search !== '' ? '&search=' . urlencode($search) : ''));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_active'])) {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedToken)) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }

    $pid = (int)($_POST['toggle_active'] ?? 0);
    if ($pid > 0) {
        $pdo->prepare('UPDATE products SET is_active = 1 - COALESCE(is_active, 1) WHERE id = ?')->execute([$pid]);
    }
    header('Location: products.php?page=' . $page . ($search !== '' ? '&search=' . urlencode($search) : ''));
    exit;
}

$searchQuery = '';
$params = [];
if ($search !== '') {
    $searchQuery = ' WHERE p.name_en LIKE ? OR p.name_ar LIKE ? OR p.slug LIKE ? OR c.name_en LIKE ? OR c.name_ar LIKE ?';
    $sw = '%' . $search . '%';
    $params = [$sw, $sw, $sw, $sw, $sw];
}

$countSql = 'SELECT COUNT(p.id) FROM products p LEFT JOIN categories c ON p.category_id = c.id' . $searchQuery;
$stmtCount = $pdo->prepare($countSql);
$stmtCount->execute($params);
$totalRows = (int)$stmtCount->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $limit));
if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $limit;
}

$sql = "
    SELECT
        p.id,
        p.slug,
        p.name_en,
        p.name_ar,
        p.category_id,
        COALESCE(p.base_price, 0) AS base_price,
        p.old_price,
        COALESCE(p.discount_pct, 0) AS discount_pct,
        COALESCE(p.is_active, 1) AS is_active,
        p.detail_img,
        c.name_en AS cat_en,
        c.name_ar AS cat_ar,
        (
            SELECT pm.src
            FROM product_media pm
            WHERE pm.product_id = p.id AND pm.media_type = 'img'
            ORDER BY pm.sort_order ASC, pm.id ASC
            LIMIT 1
        ) AS cover_image,
        COALESCE((SELECT SUM(oi.quantity) FROM order_items oi WHERE oi.product_id = p.id), 0) AS units_sold
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.id
    {$searchQuery}
    ORDER BY p.id DESC
    LIMIT ? OFFSET ?
";
$stmtProds = $pdo->prepare($sql);
$bindIdx = 1;
foreach ($params as $val) {
    $stmtProds->bindValue($bindIdx++, $val, PDO::PARAM_STR);
}
$stmtProds->bindValue($bindIdx++, $limit, PDO::PARAM_INT);
$stmtProds->bindValue($bindIdx++, $offset, PDO::PARAM_INT);
$stmtProds->execute();
$products = $stmtProds->fetchAll();

$summaryRow = $pdo->query("
    SELECT
        COUNT(*) AS all_count,
        COALESCE(SUM(CASE WHEN COALESCE(is_active, 1) = 1 THEN 1 ELSE 0 END), 0) AS active_count,
        COALESCE(SUM(CASE WHEN COALESCE(is_active, 1) = 0 THEN 1 ELSE 0 END), 0) AS inactive_count,
        COALESCE(AVG(CASE WHEN COALESCE(is_active, 1) = 1 THEN base_price END), 0) AS avg_price
    FROM products
")->fetch() ?: [];

$allCount = (int)($summaryRow['all_count'] ?? 0);
$activeCount = (int)($summaryRow['active_count'] ?? 0);
$inactiveCount = (int)($summaryRow['inactive_count'] ?? 0);
$avgPrice = (float)($summaryRow['avg_price'] ?? 0);

$flashMsg = (string)($_GET['msg'] ?? '');
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Murals & Products — Gray Walls Admin</title>
    <link rel="icon" href="../../logo/gray-walls-G-charcoal.png">
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        display: ['Cairo', 'sans-serif'],
                        body:    ['Cairo', 'sans-serif'],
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
                <h2 class="font-display text-4xl font-black text-black mb-1">Murals & Products</h2>
                <p class="text-sm text-gray-500 font-bold">Manage Gray Walls murals, pricing per m², and store visibility</p>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
                <a href="add_product.php"
                   class="inline-flex items-center gap-2 px-5 py-2.5 bg-black text-white text-[10px] tracking-[2px] font-bold uppercase hover:bg-gray-800 transition-colors">
                    + Add Product
                </a>
                <a href="../../product.php" target="_blank" rel="noopener"
                   class="inline-flex items-center gap-2 px-5 py-2.5 bg-white border border-gray-200 text-black text-[10px] tracking-[2px] font-bold uppercase hover:border-black transition-colors">
                    Open Mural Studio
                </a>
            </div>
        </div>

        <?php if ($flashMsg === 'added'): ?>
        <div class="mb-6 flex items-center gap-3 border border-green-200 bg-green-50 px-5 py-4 text-green-700 font-bold text-sm">
            Mural added successfully.
        </div>
        <?php elseif ($flashMsg === 'updated'): ?>
        <div class="mb-6 flex items-center gap-3 border border-green-200 bg-green-50 px-5 py-4 text-green-700 font-bold text-sm">
            Mural updated successfully.
        </div>
        <?php elseif ($flashMsg === 'deleted'): ?>
        <div class="mb-6 flex items-center gap-3 border border-green-200 bg-green-50 px-5 py-4 text-green-700 font-bold text-sm">
            Mural deleted successfully.
        </div>
        <?php elseif ($flashMsg === 'archived'): ?>
        <div class="mb-6 flex items-center gap-3 border border-amber-200 bg-amber-50 px-5 py-4 text-amber-800 font-bold text-sm">
            Mural deactivated to protect historical order records.
        </div>
        <?php endif; ?>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-10">
            <div class="bg-white p-6 border border-gray-100">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-[10px] tracking-[1px] text-gray-500 font-bold uppercase">Total Murals</h3>
                </div>
                <p class="font-display text-3xl font-black text-black mb-2"><?= $allCount ?></p>
                <p class="text-xs text-gray-400 font-bold">All Gray Walls designs</p>
            </div>

            <div class="bg-black p-6 border border-black">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-[10px] tracking-[1px] text-gray-400 font-bold uppercase">Average Rate / m²</h3>
                </div>
                <p class="font-display text-3xl font-black text-white mb-2"><?= e($currency . ' ' . number_format($avgPrice, $decimals)) ?></p>
                <p class="text-xs text-gray-500 font-bold">Across active murals</p>
            </div>

            <div class="bg-white p-6 border border-gray-100">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-[10px] tracking-[1px] text-gray-500 font-bold uppercase">Active in Store</h3>
                </div>
                <p class="font-display text-3xl font-black text-black mb-2"><?= $activeCount ?></p>
                <p class="text-xs text-green-600 font-bold">Available for custom sizing</p>
            </div>

            <div class="bg-white p-6 border border-gray-100">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-[10px] tracking-[1px] text-gray-500 font-bold uppercase">Hidden / Inactive</h3>
                </div>
                <p class="font-display text-3xl font-black text-black mb-2"><?= $inactiveCount ?></p>
                <p class="text-xs text-gray-400 font-bold">Unpublished murals</p>
            </div>
        </div>

        <div class="bg-white border border-gray-100">
            <div class="p-6 border-b border-gray-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <h3 class="font-display text-2xl font-black text-black">Murals List</h3>
                <form method="GET" action="products.php" class="relative">
                    <span class="absolute top-1/2 -translate-y-1/2 left-4 pointer-events-none">
                        <svg width="14" height="14" fill="none" stroke="#9ca3af" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                    </span>
                    <input type="text" name="search" value="<?= e($search) ?>"
                           placeholder="Search by mural name, slug, or category..."
                           class="h-11 w-full sm:w-72 border border-gray-200 bg-[#f9f9f9] pl-10 pr-4 text-sm font-bold text-black placeholder-gray-400 outline-none focus:border-black focus:bg-white transition-colors">
                </form>
            </div>

            <div class="overflow-x-auto custom-scrollbar">
                <table class="w-full text-left border-collapse min-w-[960px]">
                    <thead>
                        <tr class="bg-[#fcfcfc] border-b border-gray-100 text-[10px] tracking-[1px] text-gray-500 uppercase">
                            <th class="py-4 px-6 font-bold">Image</th>
                            <th class="py-4 px-6 font-bold">Mural</th>
                            <th class="py-4 px-6 font-bold">Category</th>
                            <th class="py-4 px-6 font-bold">Base Rate / m²</th>
                            <th class="py-4 px-6 font-bold">Units Sold</th>
                            <th class="py-4 px-6 font-bold text-center">Offer</th>
                            <th class="py-4 px-6 font-bold text-center">Visibility</th>
                            <th class="py-4 px-6 font-bold text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="text-sm">
                        <?php if (!empty($products)): ?>
                            <?php foreach ($products as $row): ?>
                            <?php
                                $pid = (int)$row['id'];
                                $slug = (string)($row['slug'] ?? '');
                                $imgSrc = gwProdImgSrc((string)($row['cover_image'] ?: ($row['detail_img'] ?? '')));
                                $disc = (int)($row['discount_pct'] ?? 0);
                                $isActive = (int)($row['is_active'] ?? 1) === 1;
                                $catLabel = trim((string)($row['cat_en'] ?? '')) !== '' ? (string)$row['cat_en'] : (string)($row['cat_ar'] ?? '—');
                            ?>
                            <tr class="border-b border-gray-50 hover:bg-[#f6f6f6] transition-colors">
                                <td class="py-4 px-6">
                                    <div class="w-12 h-12 bg-[#f6f6f6] flex items-center justify-center overflow-hidden">
                                        <img src="<?= e($imgSrc) ?>"
                                             alt="<?= e((string)$row['name_en']) ?>"
                                             class="w-full h-full object-cover"
                                             onerror="this.onerror=null;this.src='../../assets/wall-art-hires.jpg'">
                                    </div>
                                </td>
                                <td class="py-4 px-6 max-w-[210px]">
                                    <div class="font-bold text-black truncate"><?= e((string)$row['name_en']) ?></div>
                                    <div class="text-xs text-gray-400 font-bold truncate"><?= e((string)$row['name_ar']) ?></div>
                                </td>
                                <td class="py-4 px-6">
                                    <span class="inline-block border border-gray-200 px-2 py-0.5 text-[10px] tracking-[1px] font-bold text-gray-600 uppercase">
                                        <?= e($catLabel) ?>
                                    </span>
                                </td>
                                <td class="py-4 px-6 font-black text-black">
                                    <?= e($currency . ' ' . number_format((float)$row['base_price'], $decimals)) ?>
                                </td>
                                <td class="py-4 px-6 font-bold text-gray-600">
                                    <?= (int)($row['units_sold'] ?? 0) ?>
                                </td>
                                <td class="py-4 px-6 text-center">
                                    <form method="POST" action="products.php?page=<?= $page ?><?= $search !== '' ? '&search=' . urlencode($search) : '' ?>" class="inline-block m-0 p-0">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                        <input type="hidden" name="toggle_featured" value="<?= $pid ?>">
                                        <button type="submit"
                                                class="px-2.5 py-1 text-[10px] font-black uppercase tracking-[1px] transition-all border cursor-pointer <?= $disc > 0 ? 'bg-amber-500 text-white border-amber-600' : 'bg-gray-100 text-gray-500 border-gray-200 hover:text-black hover:border-black' ?>">
                                            <?= $disc > 0 ? ($disc . '% OFF') : 'Standard' ?>
                                        </button>
                                    </form>
                                </td>
                                <td class="py-4 px-6 text-center">
                                    <form method="POST" action="products.php?page=<?= $page ?><?= $search !== '' ? '&search=' . urlencode($search) : '' ?>" class="inline-block m-0 p-0">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                        <input type="hidden" name="toggle_active" value="<?= $pid ?>">
                                        <button type="submit"
                                                class="px-3 py-1 text-[10px] font-black uppercase tracking-[1px] transition-colors border cursor-pointer <?= $isActive ? 'bg-green-100 text-green-800 border-green-200' : 'bg-red-100 text-red-700 border-red-200' ?>">
                                            <?= $isActive ? 'Active' : 'Hidden' ?>
                                        </button>
                                    </form>
                                </td>
                                <td class="py-4 px-6">
                                    <div class="flex items-center justify-center gap-2">
                                        <a href="edit_product.php?id=<?= $pid ?>" title="Edit Mural"
                                           class="w-8 h-8 flex items-center justify-center border border-gray-200 text-gray-500 hover:border-black hover:text-black transition-all">
                                            <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                                        </a>
                                        <a href="../../product.php?slug=<?= rawurlencode($slug) ?>&id=<?= $pid ?>"
                                           target="_blank" rel="noopener" title="View in Store"
                                           class="w-8 h-8 flex items-center justify-center border border-gray-200 text-gray-500 hover:border-black hover:text-black transition-all">
                                            <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                        </a>
                                        <form method="POST" action="products.php?page=<?= $page ?><?= $search !== '' ? '&search=' . urlencode($search) : '' ?>" class="inline-block m-0 p-0" onsubmit="return confirm('Are you sure you want to delete this mural?');">
                                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="delete_id" value="<?= $pid ?>">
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
                                <td colspan="8" class="py-16 text-center text-gray-400 font-bold text-sm">
                                    <?= $search !== '' ? ('No results match "' . e($search) . '"') : 'No murals registered yet' ?>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="flex flex-col sm:flex-row items-center justify-between p-6 border-t border-gray-100 gap-4">
                <p class="text-xs text-gray-400 font-bold">
                    Showing <?= count($products) ?> of <?= $totalRows ?> total murals
                </p>
                <?php if ($totalPages > 1): ?>
                <div class="flex items-center gap-1">
                    <?php if ($page > 1): ?>
                        <a href="?page=<?= $page - 1 ?><?= $search !== '' ? '&search=' . urlencode($search) : '' ?>"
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
                        <a href="?page=<?= $i ?><?= $search !== '' ? '&search=' . urlencode($search) : '' ?>"
                           class="w-9 h-9 flex items-center justify-center text-xs font-bold border transition-all
                                <?= $page === $i ? 'bg-black text-white border-black' : 'bg-white text-gray-500 border-gray-200 hover:border-black hover:text-black' ?>">
                            <?= $i ?>
                        </a>
                    <?php endfor; ?>

                    <?php if ($page < $totalPages): ?>
                        <a href="?page=<?= $page + 1 ?><?= $search !== '' ? '&search=' . urlencode($search) : '' ?>"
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
function openSidebar()  { if (sidebar) { sidebar.classList.remove('hidden'); sidebar.classList.add('flex','fixed','inset-y-0','left-0','z-50'); } if (overlay) overlay.classList.remove('hidden'); document.body.classList.add('overflow-hidden'); }
function closeSidebar() { if (sidebar) { sidebar.classList.add('hidden'); sidebar.classList.remove('flex','fixed','inset-y-0','left-0','z-50'); } if (overlay) overlay.classList.add('hidden'); document.body.classList.remove('overflow-hidden'); }
if (openBtn) openBtn.addEventListener('click', openSidebar);
if (closeBtn) closeBtn.addEventListener('click', closeSidebar);
if (overlay) overlay.addEventListener('click', closeSidebar);
</script>
</body>
</html>