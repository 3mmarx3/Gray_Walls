<?php
require_once '../config/db.php';
require_once '../includes/page_access.php';
require_once '../includes/csrf_helper.php';

require_once __DIR__ . '/../../includes/session.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

$current_admin_id = (int)$_SESSION['admin_id'];
pommy_require_page_access($pdo, $current_admin_id, 'manage_products');

if (!isset($_GET['category_id'])) {
    header("Location: categories.php");
    exit();
}

$cat_id = (int)$_GET['category_id'];


$stmtCat = $pdo->prepare("SELECT id, name FROM categories WHERE id = ? LIMIT 1");
$stmtCat->execute([$cat_id]);
$cat_info = $stmtCat->fetch(PDO::FETCH_ASSOC);

if (!$cat_info) {
    header("Location: categories.php");
    exit();
}

$category_display_name = $cat_info['name'];


if (isset($_POST['delete_id']) || isset($_GET['delete_id'])) {
    pommy_require_csrf();
    $delete_id = (int)($_POST['delete_id'] ?? $_GET['delete_id']);
    if ($delete_id > 0) {
        try {
            $pdo->beginTransaction();
            $pdo->prepare("DELETE FROM product_images WHERE product_id = ?")->execute([$delete_id]);
            $pdo->prepare("DELETE FROM products WHERE id = ?")->execute([$delete_id]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }
    }
    header("Location: category_products.php?category_id={$cat_id}&msg=deleted");
    exit();
}

$search = trim($_GET['search'] ?? '');
$search_query = " AND p.category_id = ? ";
$params = [$cat_id];

if ($search !== '') {
    $search_query .= " AND (p.name LIKE ? OR p.sku LIKE ? OR p.barcode LIKE ?) ";
    $s_term = "%{$search}%";
    $params[] = $s_term;
    $params[] = $s_term;
    $params[] = $s_term;
}

$limit = 10;
$page = max(1, (int)($_GET['page'] ?? 1));
$offset = ($page - 1) * $limit;


$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM products p WHERE 1=1 $search_query");
$stmtCount->execute($params);
$total_rows = (int)$stmtCount->fetchColumn();
$total_pages = ceil($total_rows / $limit);


$sqlProducts = "
    SELECT p.*,
           (SELECT image_url FROM product_images pi WHERE pi.product_id = p.id AND pi.is_main = 1 LIMIT 1) as main_image,
           p.stock_quantity as available_stock
    FROM products p
    WHERE 1=1 $search_query
    ORDER BY p.id DESC
    LIMIT $limit OFFSET $offset
";
$stmtProducts = $pdo->prepare($sqlProducts);
$stmtProducts->execute($params);
$products = $stmtProducts->fetchAll(PDO::FETCH_ASSOC);


$stmtStats = $pdo->prepare("
    SELECT 
        COUNT(p.id) as total_products,
        COALESCE(SUM(p.stock_quantity), 0) as total_stock,
        COALESCE(SUM(CASE WHEN p.stock_quantity <= 0 THEN 1 ELSE 0 END), 0) as out_of_stock_count,
        COALESCE(SUM(COALESCE(p.sale_price, p.regular_price) * p.stock_quantity), 0) as total_value
    FROM products p 
    WHERE p.category_id = ?
");
$stmtStats->execute([$cat_id]);
$catStats = $stmtStats->fetch(PDO::FETCH_ASSOC);

$currency = 'EGP';
$page_title = 'منتجات قسم: ' . $category_display_name;

function fix_admin_image(?string $path): string {
    if (empty($path)) {
        return 'https://static.vecteezy.com/system/resources/previews/022/059/000/non_2x/no-image-available-icon-vector.jpg';
    }
    if (preg_match('/^https?:\/\//', $path)) {
        return $path;
    }
    $clean = ltrim($path, '/');
    if (strpos($clean, 'admin/') === 0) {
        return '../../' . $clean;
    }
    return '../' . $clean;
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($page_title) ?> — GARBALIA</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800;900&display=swap" rel="stylesheet">
    <style>body { font-family: 'Cairo', sans-serif; }</style>
</head>
<body class="bg-[#f5f3ef] text-gray-800 flex h-screen overflow-hidden">

<?php include '../includes/aside.php'; ?>

<div class="flex-1 flex flex-col min-w-0 overflow-hidden">
    <?php include '../includes/header.php'; ?>

    <main class="flex-1 overflow-y-auto p-6 md:p-10 space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <a href="categories.php" class="text-xs font-bold text-gray-400 hover:text-black transition-colors flex items-center gap-1 mb-1">
                    &larr; العودة للأقسام
                </a>
                <h2 class="text-2xl font-black text-black">منتجات قسم: <?= htmlspecialchars($category_display_name) ?></h2>
            </div>
            <div class="flex items-center gap-3">
                <a href="add_product.php?category_id=<?= $cat_id ?>" class="px-5 py-2.5 bg-black hover:bg-gray-800 text-white font-bold rounded-xl text-xs transition-colors flex items-center gap-1.5">
                    + إضافة منتج جديد بهذا القسم
                </a>
            </div>
        </div>

        
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
            <div class="bg-white border border-gray-200 p-5 rounded-2xl shadow-sm">
                <p class="text-xs font-bold text-gray-400 uppercase tracking-wider">إجمالي المنتجات</p>
                <p class="text-2xl font-black text-gray-900 mt-2"><?= number_format($catStats['total_products'] ?? 0) ?></p>
            </div>
            <div class="bg-white border border-gray-200 p-5 rounded-2xl shadow-sm">
                <p class="text-xs font-bold text-gray-400 uppercase tracking-wider">القطع بالمخزن</p>
                <p class="text-2xl font-black text-gray-900 mt-2"><?= number_format($catStats['total_stock'] ?? 0) ?></p>
            </div>
            <div class="bg-white border border-red-100 p-5 rounded-2xl shadow-sm">
                <p class="text-xs font-bold text-red-600 uppercase tracking-wider">منتجات نفدت كميتها</p>
                <p class="text-2xl font-black text-red-600 mt-2"><?= number_format($catStats['out_of_stock_count'] ?? 0) ?></p>
            </div>
            <div class="bg-white border border-gray-200 p-5 rounded-2xl shadow-sm">
                <p class="text-xs font-bold text-gray-400 uppercase tracking-wider">قيمة بضاعة القسم</p>
                <p class="text-2xl font-black text-gray-900 mt-2"><?= number_format($catStats['total_value'] ?? 0, 2) ?> <?= $currency ?></p>
            </div>
        </div>

        
        <div class="bg-white border border-gray-200 p-4 rounded-2xl shadow-sm flex flex-col sm:flex-row items-center justify-between gap-4">
            <form method="GET" class="flex items-center gap-2 w-full sm:w-80">
                <input type="hidden" name="category_id" value="<?= $cat_id ?>">
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="بحث بالاسم، الكود، الباركود..." class="w-full bg-[#f9f9f9] border border-gray-200 px-3 py-2 text-sm rounded-lg font-bold text-black outline-none focus:border-black">
                <button type="submit" class="px-4 py-2 bg-black hover:bg-gray-800 text-white font-bold rounded-lg text-xs">
                    بحث
                </button>
            </form>
            <div class="text-xs font-bold text-gray-400">
                إجمالي النتائج: <?= number_format($total_rows) ?>
            </div>
        </div>

        
        <div class="bg-white border border-gray-200 rounded-2xl shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-right text-xs">
                    <thead class="bg-gray-50 border-b border-gray-100 text-gray-500 font-bold uppercase tracking-wider">
                        <tr>
                            <th class="py-3 px-4">الصورة</th>
                            <th class="py-3 px-4">المنتج</th>
                            <th class="py-3 px-4">السعر</th>
                            <th class="py-3 px-4">المخزون المتاح</th>
                            <th class="py-3 px-4">الباركود</th>
                            <th class="py-3 px-4 text-center">إجراءات</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 font-semibold">
                        <?php if (empty($products)): ?>
                            <tr>
                                <td colspan="6" class="py-12 text-center text-gray-400 font-bold">لا توجد منتجات مطابقة في هذا القسم.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($products as $p): ?>
                                <tr class="hover:bg-gray-50 transition-colors">
                                    <td class="py-3 px-4">
                                        <img src="<?= htmlspecialchars(fix_admin_image($p['main_image'] ?? '')) ?>" class="w-12 h-12 object-cover rounded-lg border border-gray-200" alt="">
                                    </td>
                                    <td class="py-3 px-4">
                                        <p class="font-bold text-gray-900"><?= htmlspecialchars($p['name']) ?></p>
                                        <p class="text-[10px] text-gray-400 font-mono"><?= htmlspecialchars($p['sku'] ?? '—') ?></p>
                                    </td>
                                    <td class="py-3 px-4 font-mono font-bold">
                                        <?php if (!empty($p['sale_price'])): ?>
                                            <span class="text-pink-600"><?= number_format($p['sale_price'], 2) ?> <?= $currency ?></span>
                                            <span class="line-through text-gray-400 text-[10px] mr-1"><?= number_format($p['regular_price'], 2) ?></span>
                                        <?php else: ?>
                                            <span><?= number_format($p['regular_price'], 2) ?> <?= $currency ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="py-3 px-4 font-mono font-bold <?= ($p['available_stock'] > 0) ? 'text-emerald-600' : 'text-red-500' ?>">
                                        <?= (int)$p['available_stock'] ?> قطعة
                                    </td>
                                    <td class="py-3 px-4 font-mono text-gray-500"><?= htmlspecialchars($p['barcode'] ?? '—') ?></td>
                                    <td class="py-3 px-4 text-center">
                                        <div class="flex items-center justify-center gap-2">
                                            <a href="edit_product.php?id=<?= $p['id'] ?>" class="p-1.5 border border-gray-200 text-gray-500 hover:text-black hover:border-black rounded-lg transition-colors" title="تعديل">
                                                <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                                            </a>
                                            <form method="POST" action="category_products.php?category_id=<?= $cat_id ?>" class="inline-block m-0 p-0" onsubmit="return confirm('هل أنت متأكد من حذف هذا المنتج وجميع قطعه المخزنية؟');">
                                                <?= pommy_csrf_input() ?>
                                                <input type="hidden" name="delete_id" value="<?= $p['id'] ?>">
                                                <button type="submit" class="p-1.5 border border-gray-200 text-gray-400 hover:text-red-600 hover:border-red-300 rounded-lg transition-colors bg-transparent cursor-pointer" title="حذف">
                                                    <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6l-1 14H6L5 6"></path><path d="M10 11v6"></path><path d="M14 11v6"></path><path d="M9 6V4h6v2"></path></svg>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            
            <?php if ($total_pages > 1): ?>
                <div class="p-4 border-t border-gray-100 flex items-center justify-between text-xs font-bold text-gray-600">
                    <div>صفحة <?= $page ?> من <?= $total_pages ?></div>
                    <div class="flex gap-2">
                        <?php if ($page > 1): ?>
                            <a href="?category_id=<?= $cat_id ?>&page=<?= $page - 1 ?>&search=<?= urlencode($search) ?>" class="px-3 py-1 bg-gray-100 hover:bg-gray-200 rounded-lg">السابق</a>
                        <?php endif; ?>
                        <?php if ($page < $total_pages): ?>
                            <a href="?category_id=<?= $cat_id ?>&page=<?= $page + 1 ?>&search=<?= urlencode($search) ?>" class="px-3 py-1 bg-gray-100 hover:bg-gray-200 rounded-lg">التالي</a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </main>
</div>
</body>
</html>