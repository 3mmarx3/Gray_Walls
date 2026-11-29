<?php
include '../config/db.php';
require_once __DIR__ . '/../../includes/session.php';
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);

if (!function_exists('t')) {
    function t($key, $params = []) {
        return $key;
    }
}
require_once '../includes/page_access.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

$current_admin_id = (int)$_SESSION['admin_id'];
pommy_require_page_access($pdo, $current_admin_id, 'manage_orders');

if (!isset($_GET['id'])) {
    header("Location: orders.php");
    exit();
}
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$order_id = (int)$_GET['id'];

$allowed_statuses = ['pending', 'processing', 'shipped', 'delivered', 'cancelled'];

$status_labels = [
    'pending'    => 'Pending',
    'processing' => 'Accepted',
    'shipped'    => 'Out for Delivery',
    'delivered'  => 'Delivered',
    'cancelled'  => 'Cancelled',
];

$status_classes = [
    'pending'    => 'bg-amber-100 text-amber-800 border-amber-200',
    'processing' => 'bg-blue-100 text-blue-800 border-blue-200',
    'shipped'    => 'bg-violet-100 text-violet-800 border-violet-200',
    'delivered'  => 'bg-green-100 text-green-800 border-green-200',
    'cancelled'  => 'bg-red-100 text-red-800 border-red-200',
];

function restoreStock($pdo, $order_id) {
    $stmtItems = $pdo->prepare("SELECT product_id, quantity FROM order_items WHERE order_id = ?");
    $stmtItems->execute([$order_id]);
    $orderItems = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

    foreach ($orderItems as $oi) {
        $pid = (int)$oi['product_id'];
        $qty = (int)$oi['quantity'];
        if ($pid > 0 && $qty > 0) {
            $pdo->prepare("UPDATE products SET stock_quantity = stock_quantity + ? WHERE id = ?")->execute([$qty, $pid]);
        }
    }
}

function deductStock($pdo, $order_id) {
    $stmtItems = $pdo->prepare("SELECT product_id, quantity FROM order_items WHERE order_id = ?");
    $stmtItems->execute([$order_id]);
    $orderItems = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

    foreach ($orderItems as $oi) {
        $pid = (int)$oi['product_id'];
        $qty = (int)$oi['quantity'];
        if ($pid > 0 && $qty > 0) {
            $pdo->prepare("UPDATE products SET stock_quantity = GREATEST(0, stock_quantity - ?) WHERE id = ?")->execute([$qty, $pid]);
        }
    }
}

if (isset($_POST['save_order_actions'])) {
    $failed = false;

    if (!hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'] ?? '')) {
        $failed = true;
    } else {
        try {
            $pdo->beginTransaction();

            $stmtOld = $pdo->prepare("SELECT status FROM orders WHERE id = ? FOR UPDATE");
            $stmtOld->execute([$order_id]);
            $oldStatus = $stmtOld->fetchColumn();

            if (isset($_POST['status'])) {
                $status = (string)$_POST['status'];
                if (in_array($status, $allowed_statuses, true) && $oldStatus !== false && $oldStatus !== $status) {
                    $pdo->prepare("UPDATE orders SET status = ? WHERE id = ?")->execute([$status, $order_id]);

                    if ($status === 'cancelled' && $oldStatus !== 'cancelled') {
                        restoreStock($pdo, $order_id);
                    } elseif ($oldStatus === 'cancelled' && $status !== 'cancelled') {
                        deductStock($pdo, $order_id);
                    }

                    require_once __DIR__ . '/../../includes/tracking/Tracking.php';
                    GarbaliaTracking::init($pdo);
                    GarbaliaTracking::recordStatusChange($order_id, $status, $oldStatus, $_SESSION['admin_user'] ?? 'Admin', 'Updated via order details save', $pdo);
                }
            }

            $pdo->commit();
        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('order_details.php save actions: ' . $e->getMessage());
            $failed = true;
        }
    }

    header("Location: order_details.php?id=" . $order_id . ($failed ? "&err=1" : ""));
    exit();
}

$stmt = $pdo->prepare("SELECT o.*, p.payment_method, a.full_name as admin_name FROM orders o LEFT JOIN payments p ON o.id = p.order_id LEFT JOIN admins a ON o.admin_id = a.id WHERE o.id = ?");
$stmt->execute([$order_id]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$order) {
    die("Order not found.");
}

$stmt = $pdo->prepare("SELECT * FROM shipping_details WHERE order_id = ?");
$stmt->execute([$order_id]);
$shipping = $stmt->fetch(PDO::FETCH_ASSOC);

$stmt = $pdo->prepare("
    SELECT oi.*, pr.name as prod_name
    FROM order_items oi
    LEFT JOIN products pr ON oi.product_id = pr.id
    WHERE oi.order_id = ?
");
$stmt->execute([$order_id]);
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

$hasOfferOnOrder = false;
foreach ($items as $it) {
    if (!empty($it['offer_text'])) {
        $hasOfferOnOrder = true;
        break;
    }
}
$isFreeShippingFromOffer = ((float)$order['shipping_fee'] == 0.0) && $hasOfferOnOrder;

$decimals = 2;
$currency_text = 'EGP';
$egypt_governorates = [
    'Cairo' => 'Cairo', 'Giza' => 'Giza', 'Alexandria' => 'Alexandria',
    'Dakahlia' => 'Dakahlia', 'Red Sea' => 'Red Sea', 'Beheira' => 'Beheira',
    'Fayoum' => 'Fayoum', 'Gharbia' => 'Gharbia', 'Ismailia' => 'Ismailia',
    'Menofia' => 'Menofia', 'Minya' => 'Minya', 'Qaliubia' => 'Qaliubia',
    'New Valley' => 'New Valley', 'Suez' => 'Suez', 'Aswan' => 'Aswan',
    'Asyut' => 'Asyut', 'Beni Suef' => 'Beni Suef', 'Port Said' => 'Port Said',
    'Damietta' => 'Damietta', 'Sharkia' => 'Sharkia', 'South Sinai' => 'South Sinai',
    'Kafr El Sheikh' => 'Kafr El Sheikh', 'Matrouh' => 'Matrouh', 'Luxor' => 'Luxor',
    'Qena' => 'Qena', 'Sohag' => 'Sohag', 'North Sinai' => 'North Sinai', 'Helwan' => 'Helwan'
];
$gov_key = $shipping['city'] ?? '';
$gov_name = $egypt_governorates[$gov_key] ?? $gov_key;

function fix_image_path($path) {
    if (empty($path)) return '';
    if (preg_match('/^https?:\/\//', $path)) return $path;
    $path = ltrim($path, './');
    return '../' . $path;
}

$current_status = (string)$order['status'];
$st_class = $status_classes[$current_status] ?? 'bg-gray-100 text-gray-700 border-gray-200';
$st_label = $status_labels[$current_status] ?? ucfirst($current_status);
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Order Details #<?php echo $order_id; ?> - Garbalia</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800;900&display=swap" rel="stylesheet">
<script>
tailwind.config = {
    theme: {
        extend: {
            fontFamily: { cairo: ['Cairo', 'sans-serif'] }
        }
    }
}
</script>
<style>
* { box-shadow: none !important; border-radius: 0 !important; }
body { font-family: 'Cairo', sans-serif; background-color: #f5f3ef; color: #1f2937; }
.custom-scrollbar::-webkit-scrollbar { width: 4px; height: 4px; }
.custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
.custom-scrollbar::-webkit-scrollbar-thumb { background: #d1d5db; }
#statusModal { display: none; }
#statusModal.open { display: flex; }
</style>
</head>
<body class="bg-[#f5f3ef] text-gray-800 overflow-hidden flex h-screen">
<?php include '../includes/aside.php'; ?>
<div id="sidebarOverlay" class="hidden fixed inset-0 bg-black/60 z-40 md:hidden"></div>
<main class="flex-1 flex flex-col h-full overflow-hidden">
<?php include '../includes/header.php'; ?>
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

<div class="flex-1 overflow-y-auto p-4 md:p-8">
    <?php if (isset($_GET['err'])): ?>
    <div class="mb-6 flex items-center gap-3 bg-red-50 border border-red-200 px-5 py-4 text-red-700 font-bold text-sm">
        <span class="w-8 h-8 bg-red-100 text-red-700 flex items-center justify-center">!</span>
        Could not save changes. No data was modified. Please refresh and try again.
    </div>
    <?php endif; ?>

    <div class="mb-6 flex flex-col md:flex-row md:items-end justify-between gap-4 bg-white p-5 border border-gray-200">
        <div>
            <h1 class="text-2xl md:text-3xl font-black text-gray-900 mb-1">Order Details</h1>
            <p class="text-xs font-bold text-gray-500">Order ID: #<?php echo str_pad($order_id, 5, '0', STR_PAD_LEFT); ?></p>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" onclick="openStatusModal()" class="px-3 py-2 border border-gray-300 bg-white text-[11px] text-black hover:border-black transition-colors flex items-center gap-2 font-bold">
                <i class="fa-solid fa-pen"></i> Update Status
            </button>
            <button onclick="window.print()" class="px-3 py-2 border border-gray-300 bg-white text-[11px] text-black hover:border-black transition-colors flex items-center gap-2 font-bold">
                <i class="fa-solid fa-print"></i> Print
            </button>
            <a href="orders.php" class="px-3 py-2 bg-black text-white text-[11px] hover:bg-gray-800 transition-colors font-bold">
                Back to Orders
            </a>
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-6">
        <div class="bg-white border border-gray-200 p-4">
            <span class="block text-[10px] text-gray-400 font-bold uppercase mb-2">Order Status</span>
            <span class="inline-block px-3 py-1.5 border text-xs font-bold <?php echo $st_class; ?>"><?php echo htmlspecialchars($st_label); ?></span>
        </div>
        <div class="bg-white border border-gray-200 p-4">
            <span class="block text-[10px] text-gray-400 font-bold uppercase mb-2">Order Date</span>
            <span class="text-xs font-black text-black"><?php echo date('Y-m-d H:i', strtotime($order['created_at'])); ?></span>
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
        <div class="xl:col-span-1 space-y-6">
            <div class="bg-white border border-gray-200 p-5">
                <div class="flex items-center gap-3 mb-4 pb-3 border-b border-gray-100">
                    <div class="w-10 h-10 bg-gray-100 text-black flex items-center justify-center font-bold">
                        <i class="fa-solid fa-user"></i>
                    </div>
                    <div>
                        <h2 class="text-base font-black text-gray-900">Customer Details</h2>
                        <p class="text-[11px] text-gray-400 font-bold"><?php echo date('Y-m-d H:i', strtotime($order['created_at'])); ?></p>
                    </div>
                </div>
                <div class="space-y-3.5 text-xs">
                    <div>
                        <span class="block text-[10px] text-gray-400 font-bold uppercase mb-0.5">Customer Name</span>
                        <span class="block font-black text-black text-sm"><?php echo htmlspecialchars($shipping['full_name'] ?? 'N/A'); ?></span>
                    </div>
                    <div>
                        <span class="block text-[10px] text-gray-400 font-bold uppercase mb-0.5">Phone Number</span>
                        <a href="tel:<?php echo htmlspecialchars($shipping['phone_number'] ?? ''); ?>" class="block font-black text-black text-sm hover:underline">
                            <?php echo htmlspecialchars($shipping['phone_number'] ?? 'N/A'); ?>
                        </a>
                    </div>
                    <div>
                        <span class="block text-[10px] text-gray-400 font-bold uppercase mb-0.5">Governorate/City</span>
                        <span class="block font-black text-black text-sm"><?php echo htmlspecialchars($gov_name !== 'N/A' && $gov_name !== '' ? $gov_name : 'N/A'); ?></span>
                    </div>
                    <div>
                        <span class="block text-[10px] text-gray-400 font-bold uppercase mb-0.5">Created By</span>
                        <span class="block font-black text-black text-sm"><?php echo htmlspecialchars($order['admin_name'] ?? 'Store Order (Customer)'); ?></span>
                    </div>
                    <div class="pt-3 border-t border-gray-100">
                        <span class="block text-[10px] text-gray-400 font-bold uppercase mb-0.5">Detailed Address</span>
                        <span class="block font-bold text-gray-700 leading-relaxed text-xs">
                            <?php echo htmlspecialchars($shipping['street_address'] ?? ''); ?>
                        </span>
                    </div>
                </div>
            </div>

            <div class="bg-white border border-gray-200 p-5">
                <div class="flex items-center gap-3 mb-4 pb-3 border-b border-gray-100">
                    <div class="w-10 h-10 bg-gray-100 text-black flex items-center justify-center font-bold">
                        <i class="fa-solid fa-wallet"></i>
                    </div>
                    <div>
                        <h2 class="text-base font-black text-gray-900">Payment Method</h2>
                    </div>
                </div>
                <div class="w-full bg-gray-50 border border-gray-200 px-4 py-2.5 text-center text-xs font-black text-black">
                    <?php echo htmlspecialchars($order['payment_method'] ?? 'Cash on Delivery (COD)'); ?>
                </div>
            </div>

            <div class="bg-black text-white p-5">
                <h2 class="text-base font-black mb-4 pb-2 border-b border-gray-800">Order Summary</h2>
                <div class="space-y-3 text-xs">
                    <div class="flex items-center justify-between">
                        <span class="text-gray-400 font-bold">Subtotal</span>
                        <span class="font-black"><?php echo number_format($order['subtotal'], $decimals); ?> <?php echo $currency_text; ?></span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-gray-400 font-bold">Shipping Fee</span>
                        <?php if ($isFreeShippingFromOffer): ?>
                            <span class="font-black text-emerald-400">Free (Promo)</span>
                        <?php elseif ((float)$order['shipping_fee'] == 0): ?>
                            <span class="font-black text-emerald-400">Free</span>
                        <?php else: ?>
                            <span class="font-black"><?php echo number_format($order['shipping_fee'], $decimals); ?> <?php echo $currency_text; ?></span>
                        <?php endif; ?>
                    </div>
                    <?php if ($order['discount_total'] > 0): ?>
                    <div class="flex items-center justify-between">
                        <span class="text-green-400 font-bold">Total Savings & Discounts</span>
                        <span class="font-black text-green-400">- <?php echo number_format($order['discount_total'], $decimals); ?> <?php echo $currency_text; ?></span>
                    </div>
                    <?php endif; ?>
                </div>
                <div class="mt-4 pt-4 border-t border-gray-800 flex items-end justify-between">
                    <span class="text-[11px] font-bold text-gray-400 uppercase">Final Total</span>
                    <span class="text-2xl font-black"><?php echo number_format($order['final_total'], $decimals); ?> <span class="text-xs"><?php echo $currency_text; ?></span></span>
                </div>
            </div>
        </div>

        <div class="xl:col-span-2 bg-white border border-gray-200 overflow-hidden flex flex-col">
            <div class="p-5 border-b border-gray-200 flex items-center justify-between bg-gray-50">
                <h2 class="text-base font-black text-gray-900">Ordered Products</h2>
                <span class="text-[11px] font-bold text-gray-700 bg-white border border-gray-300 px-3 py-1"><?php echo count($items); ?> Product(s)</span>
            </div>
            <div class="overflow-x-auto custom-scrollbar flex-1">
                <table class="w-full text-left border-collapse min-w-[650px]">
                    <thead>
                        <tr class="bg-gray-100 border-b border-gray-200 text-[11px] font-bold text-gray-600">
                            <th class="py-3 px-5">Product</th>
                            <th class="py-3 px-4 text-center">color / Option</th>
                            <th class="py-3 px-4 text-center">Price</th>
                            <th class="py-3 px-4 text-center">Quantity</th>
                            <th class="py-3 px-5 text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody class="text-xs">
                        <?php if (!empty($items)): ?>
                            <?php foreach ($items as $item): ?>
                            <tr class="border-b border-gray-100 hover:bg-gray-50 transition-colors">
                                <td class="py-3 px-5">
                                    <div class="flex items-center gap-3">
                                        <div class="w-12 h-12 bg-gray-100 border border-gray-200 flex items-center justify-center shrink-0 overflow-hidden p-1">
                                            <?php if (!empty($item['image_url'])): ?>
                                                <img src="<?php echo htmlspecialchars(fix_image_path($item['image_url'])); ?>" class="w-full h-full object-contain">
                                            <?php endif; ?>
                                        </div>
                                        <div class="flex flex-col gap-1">
                                            <h4 class="font-black text-gray-900 text-xs leading-snug"><?php echo htmlspecialchars($item['prod_name'] ?? 'Product'); ?></h4>
                                            <?php if (!empty($item['offer_text'])): ?>
                                            <span class="inline-flex items-center px-2 py-0.5 bg-gray-100 border border-gray-200 text-[10px] font-bold text-gray-700">
                                                <i class="fa-solid fa-gift mr-1"></i> <?php echo htmlspecialchars($item['offer_text']); ?>
                                            </span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3 px-4 text-center">
                                    <?php
                                        $badValues = ['', 'null', 'default'];
                                        $optColor = trim((string)($item['color_name'] ?? ''));
                                        $optSize  = trim((string)($item['selected_size'] ?? ''));
                                        if (in_array(strtolower($optColor), $badValues, true)) $optColor = '';
                                        if (in_array(strtolower($optSize), $badValues, true)) $optSize = '';
                                        $optLabel = implode(' / ', array_filter([$optColor, $optSize]));
                                    ?>
                                    <?php if ($optLabel !== ''): ?>
                                        <span class="inline-flex items-center px-2 py-0.5 border text-[11px] font-black bg-gray-100 border-gray-200 text-gray-900">
                                            <?php echo htmlspecialchars($optLabel); ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-gray-300 font-bold">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="py-3 px-4 text-center font-bold text-gray-800">
                                    <?php echo number_format($item['price_at_purchase'], $decimals); ?> <?php echo $currency_text; ?>
                                </td>
                                <td class="py-3 px-4 text-center">
                                    <span class="inline-flex w-7 h-7 items-center justify-center bg-gray-100 text-gray-900 font-black text-xs">
                                        <?php echo (int)$item['quantity']; ?>
                                    </span>
                                </td>
                                <td class="py-3 px-5 text-right font-black text-gray-900">
                                    <?php echo number_format($item['price_at_purchase'] * $item['quantity'], $decimals); ?> <?php echo $currency_text; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" class="py-10 px-6 text-center text-gray-400 font-bold">
                                    No products in this order
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
</main>

<div id="statusModal" class="fixed inset-0 z-50 items-center justify-center bg-black/50 p-4">
    <div class="bg-white w-full max-w-md border border-gray-200">
        <div class="flex items-center justify-between p-5 border-b border-gray-100">
            <h3 class="text-lg font-black text-black">Update Order #<?php echo str_pad($order_id, 5, '0', STR_PAD_LEFT); ?></h3>
            <button type="button" onclick="closeStatusModal()" class="w-8 h-8 flex items-center justify-center border border-gray-200 text-gray-500 hover:border-black hover:text-black">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
        <form method="POST" class="p-5 space-y-5">
            <input type="hidden" name="save_order_actions" value="1">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($_SESSION['csrf_token']); ?>">

            <div>
                <label class="block text-xs font-bold text-gray-500 mb-2">Order Status</label>
                <select name="status" class="w-full h-11 border border-gray-200 bg-white px-3 text-sm font-bold text-black outline-none focus:border-black">
                    <?php foreach ($allowed_statuses as $s): ?>
                        <option value="<?php echo $s; ?>" <?php echo $current_status === $s ? 'selected' : ''; ?>><?php echo htmlspecialchars($status_labels[$s]); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="flex items-center justify-start gap-3 pt-3 border-t border-gray-100">
                <button type="submit" class="px-6 py-2.5 bg-black text-white text-xs font-bold uppercase hover:bg-gray-800 transition-colors">Save Changes</button>
                <button type="button" onclick="closeStatusModal()" class="px-6 py-2.5 border border-gray-200 text-xs font-bold text-gray-600 uppercase">Cancel</button>
            </div>
        </form>
    </div>
</div>

<script>
function openStatusModal() {
    document.getElementById('statusModal').classList.add('open');
    document.body.style.overflow = 'hidden';
}
function closeStatusModal() {
    document.getElementById('statusModal').classList.remove('open');
    document.body.style.overflow = '';
}
document.getElementById('statusModal').addEventListener('click', function (e) {
    if (e.target === this) closeStatusModal();
});
</script>
</body>
</html>