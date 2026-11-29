<?php
require_once '../config/db.php';
require_once '../includes/page_access.php';

pommy_require_page_access($pdo, 'manage_orders');

$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$limit = 20;
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;

$count_sql = "
    SELECT COUNT(DISTINCT c.id) 
    FROM carts c
    JOIN cart_items ci ON ci.cart_id = c.id
    WHERE NOT EXISTS (
        SELECT 1 FROM orders o WHERE o.id = c.id OR (c.user_id IS NOT NULL AND o.user_id = c.user_id)
    )
";
$count_params = [];
if ($search !== '') {
    $count_sql .= " AND (c.session_id LIKE ? OR c.id LIKE ?)";
    $count_params[] = "%$search%";
    $count_params[] = "%$search%";
}
$stmt_count = $pdo->prepare($count_sql);
$stmt_count->execute($count_params);
$total_rows = $stmt_count->fetchColumn();
$total_pages = ceil($total_rows / $limit);

$sql = "
    SELECT 
        c.id AS cart_id,
        c.session_id,
        c.created_at AS added_time,
        u.full_name AS customer_name,
        u.phone AS customer_phone,
        GROUP_CONCAT(CONCAT(p.name, ' (المقاس: ', COALESCE(ci.selected_size, '—'), ' - الكمية: ', ci.quantity, ')') SEPARATOR ' <br> ') AS products_list,
        SUM(COALESCE(p.sale_price, p.regular_price) * ci.quantity) AS total_cart_price,
        SUM(ci.quantity) as total_items_count
    FROM carts c
    JOIN cart_items ci ON ci.cart_id = c.id
    JOIN products p ON ci.product_id = p.id
    LEFT JOIN users u ON c.user_id = u.id
    WHERE NOT EXISTS (
        SELECT 1 FROM orders o WHERE o.id = c.id OR (c.user_id IS NOT NULL AND o.user_id = c.user_id)
    )
";
$params = [];
if ($search !== '') {
    $sql .= " AND (c.session_id LIKE ? OR c.id LIKE ? OR p.name LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}
$sql .= " GROUP BY c.id ORDER BY c.created_at DESC LIMIT $limit OFFSET $offset";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$abandoned_carts = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>السلال المتروكة — GARBALIA</title>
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

<?php include '../includes/aside.php'; ?>
<div id="sidebarOverlay" class="hidden fixed inset-0 bg-black/60 z-40 md:hidden"></div>

<main class="flex-1 flex flex-col h-full overflow-hidden">
<?php include '../includes/header.php'; ?>

<div class="flex-1 overflow-y-auto p-6 md:p-10">
    <div class="mb-10 flex flex-col md:flex-row md:items-end justify-between gap-4">
        <div>
            <h1 class="font-display text-4xl font-black text-black mb-1">السلال المتروكة</h1>
            <p class="text-sm text-gray-500 font-bold">العملاء الذين أضافوا منتجات إلى السلة ولم يقوموا بإتمام عملية الشراء (Checkout)</p>
        </div>
        <div class="flex items-center gap-3">
            <form method="GET" class="relative">
                <span class="absolute top-1/2 -translate-y-1/2 right-4 pointer-events-none">
                    <svg width="14" height="14" fill="none" stroke="#9ca3af" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                </span>
                <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>"
                       placeholder="ابحث برقم السلة أو اسم المنتج..."
                       class="h-11 w-full sm:w-72 border border-gray-200 bg-white pr-10 pl-4 text-sm font-bold text-black placeholder-gray-400 outline-none focus:border-black transition-colors">
            </form>
        </div>
    </div>


    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-10">
        <div class="bg-white p-6 border border-gray-100">
            <h3 class="text-[10px] tracking-[1px] text-gray-500 font-bold uppercase mb-2">إجمالي السلال غير المكتملة</h3>
            <p class="font-display text-3xl font-black text-black"><?php echo number_format($total_rows); ?> سلة</p>
        </div>
        <div class="bg-black p-6 border border-black">
            <h3 class="text-[10px] tracking-[1px] text-gray-400 font-bold uppercase mb-2">الحالة</h3>
            <p class="font-display text-3xl font-black text-white">تحتاج متابعة مع العملاء</p>
        </div>
    </div>

     جدول السلال المتروكة المنظم 
    <div class="bg-white border border-gray-100 mb-10">
        <div class="p-6 border-b border-gray-100 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <h3 class="font-display text-2xl font-black text-black">قائمة السلال المتروكة</h3>
                <span class="inline-block border border-gray-200 px-2 py-0.5 text-[10px] tracking-[1px] font-bold text-gray-500 uppercase"><?php echo $total_rows; ?> سلة</span>
            </div>
            <?php if (!empty($search)): ?>
                <a href="abandoned_carts.php" class="text-xs font-bold text-red-500 hover:underline">إلغاء البحث</a>
            <?php endif; ?>
        </div>

        <div class="overflow-x-auto custom-scrollbar">
            <table class="w-full text-right border-collapse min-w-[800px]">
                <thead>
                    <tr class="bg-[#fcfcfc] border-b border-gray-100 text-[10px] tracking-[1px] text-gray-500 uppercase">
                        <th class="py-4 px-6 font-bold">رقم السلة</th>
                        <th class="py-4 px-6 font-bold">بيانات العميل / الزائر</th>
                        <th class="py-4 px-6 font-bold">المنتجات المقترحة في السلة</th>
                        <th class="py-4 px-6 font-bold">إجمالي السلة</th>
                        <th class="py-4 px-6 font-bold text-left">تاريخ ووقت الإضافة</th>
                    </tr>
                </thead>
                <tbody class="text-sm">
                    <?php if (!empty($abandoned_carts)): ?>
                        <?php foreach ($abandoned_carts as $row): ?>
                        <tr class="border-b border-gray-50 hover:bg-[#f6f6f6] transition-colors">
                            <td class="py-4 px-6 font-mono font-black text-black">
                                #CART-<?php echo (int)$row['cart_id']; ?>
                            </td>
                            <td class="py-4 px-6 font-bold text-gray-600 text-xs">
                                <?php if (!empty($row['customer_name'])): ?>
                                    <span class="text-black block font-bold"><?php echo htmlspecialchars($row['customer_name']); ?></span>
                                    <span class="text-gray-400" dir="ltr"><?php echo htmlspecialchars($row['customer_phone']); ?></span>
                                <?php else: ?>
                                    <span class="bg-gray-100 px-2 py-0.5 text-gray-500 text-[10px] uppercase">زائر غير مسجل</span>
                                    <span class="block text-[10px] font-mono text-gray-400 truncate w-32 mt-1" title="<?php echo htmlspecialchars($row['session_id']); ?>">Session: <?php echo substr($row['session_id'], 0, 10); ?>...</span>
                                <?php endif; ?>
                            </td>
                            <td class="py-4 px-6 font-bold text-gray-800 text-xs leading-relaxed">
                                <div class="bg-gray-50 border border-gray-100 p-2.5 rounded">
                                    <?php echo $row['products_list']; ?>
                                </div>
                            </td>
                            <td class="py-4 px-6 font-black text-black" dir="ltr">
                                EGP <?php echo number_format($row['total_cart_price'], 2); ?>
                            </td>
                            <td class="py-4 px-6 text-left font-mono text-xs font-bold text-gray-500" dir="ltr">
                                <?php echo $row['added_time']; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" class="py-16 text-center text-gray-400 font-bold text-sm">
                                لا توجد سلال متروكة حالياً.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($total_pages > 1): ?>
        <div class="flex flex-col sm:flex-row items-center justify-between p-6 border-t border-gray-100 gap-4">
            <p class="text-xs text-gray-400 font-bold">
                عرض <?php echo count($abandoned_carts); ?> من إجمالي <?php echo $total_rows; ?> سلة
            </p>
            <div class="flex items-center gap-1">
                <?php if ($page > 1): ?>
                    <a href="?page=<?php echo $page - 1; ?>&search=<?php echo urlencode($search); ?>"
                       class="w-9 h-9 flex items-center justify-center bg-white text-gray-500 border border-gray-200 hover:border-black hover:text-black transition-all">
                        <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="9 18 15 12 9 6"></polyline></svg>
                    </a>
                <?php else: ?>
                    <span class="w-9 h-9 flex items-center justify-center bg-gray-50 text-gray-300 border border-gray-100 cursor-not-allowed">
                        <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="9 18 15 12 9 6"></polyline></svg>
                    </span>
                <?php endif; ?>

                <?php 
                $visible_pages = 3;
                $start_page = max(1, $page - 1);
                $end_page = min($total_pages, $start_page + $visible_pages - 1);
                if ($end_page - $start_page + 1 < $visible_pages) {
                    $start_page = max(1, $end_page - $visible_pages + 1);
                }
                ?>
                <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                    <a href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>"
                       class="w-9 h-9 flex items-center justify-center text-xs font-bold border transition-all
                            <?php echo $page == $i
                                ? 'bg-black text-white border-black'
                                : 'bg-white text-gray-500 border-gray-200 hover:border-black hover:text-black'; ?>">
                        <?php echo $i; ?>
                    </a>
                <?php endfor; ?>

                <?php if ($page < $total_pages): ?>
                    <a href="?page=<?php echo $page + 1; ?>&search=<?php echo urlencode($search); ?>"
                       class="w-9 h-9 flex items-center justify-center bg-white text-gray-500 border border-gray-200 hover:border-black hover:text-black transition-all">
                        <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="15 18 9 12 15 6"></polyline></svg>
                    </a>
                <?php else: ?>
                    <span class="w-9 h-9 flex items-center justify-center bg-gray-50 text-gray-300 border border-gray-100 cursor-not-allowed">
                        <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="15 18 9 12 15 6"></polyline></svg>
                    </span>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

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
    sidebar.classList.add('flex', 'fixed', 'inset-y-0', 'right-0', 'z-50');
    if (overlay) overlay.classList.remove('hidden');
    document.body.classList.add('overflow-hidden');
}
function closeSidebar() {
    if (!sidebar) return;
    sidebar.classList.add('hidden');
    sidebar.classList.0 && sidebar.classList.remove('flex', 'fixed', 'inset-y-0', 'right-0', 'z-50');
    sidebar.classList.remove('flex', 'fixed', 'inset-y-0', 'right-0', 'z-50');
    if (overlay) overlay.classList.add('hidden');
    document.body.classList.remove('overflow-hidden');
}
if (openBtn) openBtn.addEventListener('click', openSidebar);
if (closeBtn) closeBtn.addEventListener('click', closeSidebar);
if (overlay) overlay.addEventListener('click', closeSidebar);
</script>

</body>
</html>