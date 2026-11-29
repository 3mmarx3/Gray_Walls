<?php
require_once '../config/db.php';
require_once __DIR__ . '/../../includes/session.php';

require_once '../includes/page_access.php';
require_once '../includes/csrf_helper.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

$current_admin_id = (int)$_SESSION['admin_id'];
pommy_require_page_access($pdo, $current_admin_id, ['create_manual_orders', 'manage_orders']);
$message = "";
$errorMsg = "";


$stmtShipping = $pdo->query("SELECT governorate, shipping_fee FROM shipping_rates ORDER BY governorate ASC");
$shippingRatesDB = $stmtShipping->fetchAll(PDO::FETCH_ASSOC);
$egypt_governorates = [
    'Cairo' => 'القاهرة', 'Giza' => 'الجيزة', 'Alexandria' => 'الإسكندرية', 'Dakahlia' => 'الدقهلية',
    'Red Sea' => 'البحر الأحمر', 'Beheira' => 'البحيرة', 'Fayoum' => 'الفيوم', 'Gharbia' => 'الغربية',
    'Ismailia' => 'الإسماعيلية', 'Menofia' => 'المنوفية', 'Minya' => 'المنيا', 'Qaliubia' => 'القليوبية',
    'New Valley' => 'الوادي الجديد', 'Suez' => 'السويس', 'Aswan' => 'أسوان', 'Asyut' => 'أسيوط',
    'Beni Suef' => 'بني سويف', 'Port Said' => 'بورسعيد', 'Damietta' => 'دمياط', 'Sharkia' => 'الشرقية',
    'South Sinai' => 'جنوب سيناء', 'Kafr El Sheikh' => 'كفر الشيخ', 'Matrouh' => 'مطروح',
    'Luxor' => 'الأقصر', 'Qena' => 'قنا', 'Sohag' => 'سوهاج', 'North Sinai' => 'شمال سيناء', 'Helwan' => 'حلوان'
];


$stmtProducts = $pdo->query("SELECT id, name, regular_price, sale_price, shose_size FROM products ORDER BY name ASC");
$allProducts = $stmtProducts->fetchAll(PDO::FETCH_ASSOC);


$stmtOffers = $pdo->query("SELECT * FROM product_offers WHERE is_active = 1 ORDER BY id DESC");
$activeOffers = $stmtOffers->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_manual_order'])) {
    pommy_require_csrf('POST');
    $fullName = trim($_POST['full_name'] ?? '');
    $phone = trim($_POST['phone_number'] ?? '');
    $governorate = trim($_POST['governorate'] ?? '');
    $address = trim($_POST['street_address'] ?? '');
    $selectedProducts = $_POST['products'] ?? [];

    if (empty($fullName) || empty($phone) || empty($governorate) || empty($address)) {
        $errorMsg = "يرجى تعبئة كافة بيانات التوصيل الأساسية.";
    } elseif (empty($selectedProducts) || !is_array($selectedProducts)) {
        $errorMsg = "يرجى اختيار منتج واحد على الأقل وإضافة كمية صحيحة.";
    } else {
        try {
            $pdo->beginTransaction();
            $subtotal = 0;
            $orderItemsToProcess = [];
            $groupedCartForOffers = []; 

            foreach ($selectedProducts as $pData) {
                $productId = (int)($pData['product_id'] ?? 0);
                $qty = (int)($pData['quantity'] ?? 0);
                $size = trim($pData['size'] ?? '');
                
                if ($productId <= 0 || $qty <= 0) continue;

                $stmtP = $pdo->prepare("SELECT * FROM products WHERE id = ?");
                $stmtP->execute([$productId]);
                $prod = $stmtP->fetch(PDO::FETCH_ASSOC);
                if (!$prod) continue;

                $regular = (float)$prod['regular_price'];
                $sale = !empty($prod['sale_price']) ? (float)$prod['sale_price'] : null;
                $unitPrice = $sale ?: $regular;
                $lineTotal = $unitPrice * $qty;
                $subtotal += $lineTotal;


                if (!isset($groupedCartForOffers[$productId])) {
                    $groupedCartForOffers[$productId] = ['qty' => 0, 'price' => $unitPrice];
                }
                $groupedCartForOffers[$productId]['qty'] += $qty;


                $stmtStock = $pdo->prepare("SELECT stock_quantity, name FROM products WHERE id = ? FOR UPDATE");
                $stmtStock->execute([$productId]);
                $stockRow = $stmtStock->fetch(PDO::FETCH_ASSOC);

                if (!$stockRow || (int)$stockRow['stock_quantity'] < $qty) {
                    throw new Exception("الكمية غير متوفرة في المخزن للمنتج: " . ($stockRow['name'] ?? $prod['name']) . ($size ? " (مقاس: $size)" : ""));
                }

                $pdo->prepare("UPDATE products SET stock_quantity = stock_quantity - ? WHERE id = ?")->execute([$qty, $productId]);

                $orderItemsToProcess[] = [
                    'product_id' => $productId,
                    'quantity' => $qty,
                    'selected_size' => $size !== '' ? $size : null,
                    'price' => $unitPrice,
                    'barcodes' => null
                ];
            }

            if (empty($orderItemsToProcess)) {
                throw new Exception("لم يتم اختيار أي منتجات صالحة للطلب.");
            }


            $shippingFee = 0;
            if ($governorate !== '') {
                $stmtShip = $pdo->prepare("SELECT shipping_fee FROM shipping_rates WHERE governorate = ?");
                $stmtShip->execute([$governorate]);
                $feeRate = $stmtShip->fetchColumn();
                if ($feeRate !== false) {
                    $shippingFee = (float)$feeRate;
                }
            }

            $discountTotal = 0;
            $hasFreeShippingOffer = false;

            foreach ($groupedCartForOffers as $pid => $data) {
                $qty = $data['qty'];
                $price = $data['price'];
                $bestDiscountForProduct = 0;

                foreach ($activeOffers as $offer) {
                    $applicableIds = empty($offer['product_id']) ? [] : explode(',', $offer['product_id']);
                    $isGlobal = empty($offer['product_id']);

                    if ($isGlobal || in_array($pid, $applicableIds)) {
                        $reqQty = (int)$offer['required_quantity'];
                        
                        if ($qty >= $reqQty && $reqQty > 0) {
                            $multiplier = floor($qty / $reqQty);
                            $currentDiscount = 0;

                            if ($offer['offer_type'] === 'fixed_price') {
                                $bundlePrice = (float)$offer['bundle_price'];
                                $normalPrice = $reqQty * $price;
                                if ($normalPrice > $bundlePrice) {
                                    $currentDiscount = ($normalPrice - $bundlePrice) *$multiplier;
                                }
                            } elseif ($offer['offer_type'] === 'free_item') {$freeQty = (int)$offer['free_quantity'];$freeItemsEarned = $multiplier * $freeQty;

                                $freeItemsEarned = min($freeItemsEarned, $qty);$currentDiscount = $freeItemsEarned * $price;
                            }

                            if ($currentDiscount >$bestDiscountForProduct) {
                                $bestDiscountForProduct =$currentDiscount;
                            }


                            if ((int)$offer['free_shipping'] === 1 || $offer['offer_type'] === 'free_shipping') {$hasFreeShippingOffer = true;
                            }
                        }
                    }
                }
                $discountTotal +=$bestDiscountForProduct;
            }

            if ($hasFreeShippingOffer) {$shippingFee = 0;
            }

            $tax = 0;
            $finalTotal = $subtotal -$discountTotal + $tax +$shippingFee;
            if ($finalTotal < 0)$finalTotal = 0; 

            $stmtOrder =$pdo->prepare("INSERT INTO orders (user_id, admin_id, subtotal, tax, shipping_fee, discount_total, final_total, status) VALUES (NULL, ?, ?, ?, ?, ?, ?, 'pending')");
            $stmtOrder->execute([$current_admin_id,$subtotal, $tax,$shippingFee, $discountTotal,$finalTotal]);
            $orderId =$pdo->lastInsertId();

            $stmtOrderItems =$pdo->prepare("INSERT INTO order_items (order_id, product_id, color_name, quantity, selected_size, price_at_purchase, barcodes) VALUES (?, ?, 'Default', ?, ?, ?, ?)");
            foreach ($orderItemsToProcess as $it) {$stmtOrderItems->execute([
                    $orderId,$it['product_id'],
                    $it['quantity'],$it['selected_size'],
                    $it['price'],$it['barcodes']
                ]);
            }

            $stmtShipping =$pdo->prepare("INSERT INTO shipping_details (order_id, full_name, phone_number, email_address, street_address, city, postal_code, country, delivery_method) VALUES (?, ?, ?, 'N/A', ?, ?, 'N/A', 'N/A', 'Standard delivery')");
            $stmtShipping->execute([$orderId, $fullName,$phone, $address,$governorate]);

            $stmtPayment =$pdo->prepare("INSERT INTO payments (order_id, payment_method, payment_status) VALUES (?, 'Cash on delivery', 'pending')");
            $stmtPayment->execute([$orderId]);

            $pdo->commit();
            header("Location: orders.php?msg=manual_created");
            exit();
        } catch (Exception $e) {$pdo->rollBack();
            $errorMsg =$e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إنشاء طلب يدوي — GARBALIA</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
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
        .field-input {
            width: 100%;
            height: 44px;
            border: 1px solid #e5e7eb;
            background: #fff;
            padding: 0 1rem;
            font-size: 0.875rem;
            font-weight: 600;
            color: #111827;
            outline: none;
            transition: border-color .2s, background .2s;
            font-family: 'Cairo', sans-serif;
        }
        .field-input:focus { border-color: #000; }
        select.field-input { appearance: none; cursor: pointer; }
        .field-label {
            display: block;
            margin-bottom: 6px;
            font-size: 0.72rem;
            font-weight: 800;
            color: #6b7280;
            text-transform: uppercase;
            letter-spacing: .08em;
        }
        .autocomplete-items {
            position: absolute;
            border: 1px solid #e5e7eb;
            border-bottom: none;
            border-top: none;
            z-index: 99;
            top: 100%;
            left: 0;
            right: 0;
            max-height: 200px;
            overflow-y: auto;
            background-color: #fff;
        }
        .autocomplete-items div {
            padding: 10px;
            cursor: pointer;
            background-color: #fff;
            border-bottom: 1px solid #e5e7eb;
            font-size: 0.85rem;
            font-weight: 600;
        }
        .autocomplete-items div:hover {
            background-color: #f3f4f6;
        }
    </style>
</head>
<body class="bg-[#f5f3ef] text-black overflow-hidden flex h-screen">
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
    sidebar.classList.remove('hidden');
    sidebar.classList.add('flex', 'fixed', 'inset-y-0', 'right-0', 'z-50');
    overlay.classList.remove('hidden');
    document.body.classList.add('overflow-hidden');
}
function closeSidebar() {
    sidebar.classList.add('hidden');
    sidebar.classList.remove('flex', 'fixed', 'inset-y-0', 'right-0', 'z-50');
    overlay.classList.add('hidden');
    document.body.classList.remove('overflow-hidden');
}
if (openBtn) openBtn.addEventListener('click', openSidebar);
if (closeBtn) closeBtn.addEventListener('click', closeSidebar);
if (overlay) overlay.addEventListener('click', closeSidebar);
</script>
<div class="flex-1 overflow-y-auto p-6 md:p-10">
    <div class="mb-10 flex flex-col md:flex-row md:items-end justify-between gap-4">
        <div>
            <h1 class="font-display text-4xl font-black text-black mb-1">إنشاء طلب يدوي</h1>
            <p class="text-sm text-gray-500 font-bold">إدخال تفاصيل العميل، اختيار المنتجات، وتطبيق العروض تلقائياً</p>
        </div>
        <div class="flex gap-2">
            <a href="orders.php" class="px-4 py-2 border border-gray-200 bg-white text-[10px] tracking-[2px] text-black hover:border-black transition-colors font-bold uppercase">العودة للطلبات</a>
            <button form="manualOrderForm" type="submit" class="px-4 py-2 bg-black text-white text-[10px] tracking-[2px] hover:bg-gray-800 transition-colors font-bold uppercase">تأكيد الطلب</button>
        </div>
    </div>
    <?php if (!empty($errorMsg)): ?>
    <div class="mb-6 flex items-center gap-3 bg-red-50 border border-red-200 px-5 py-4 text-red-700 font-bold text-sm">
        <span class="w-8 h-8 bg-red-100 text-red-700 flex items-center justify-center">!</span>
        <?php echo htmlspecialchars($errorMsg); ?>
    </div>
    <?php endif; ?>
    <form id="manualOrderForm" method="post" action="">
        <?php echo pommy_csrf_input(); ?>
        <input type="hidden" name="create_manual_order" value="1">
        <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
            <div class="xl:col-span-2 space-y-6">
                <div class="bg-white border border-gray-100 p-6 md:p-8">
                    <div class="mb-6">
                        <h2 class="text-2xl font-black text-black">تفاصيل التوصيل</h2>
                        <p class="text-sm text-gray-400 font-bold mt-1">يرجى إدخال بياناتك بدقة لضمان وصول الطلب بنجاح.</p>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div class="md:col-span-2">
                            <label class="field-label">الاسم الكامل</label>
                            <input type="text" name="full_name" placeholder="أحمد محمد" class="field-input" required>
                        </div>
                        <div>
                            <label class="field-label">رقم الهاتف</label>
                            <input type="text" name="phone_number" placeholder="01xxxxxxxxx" class="field-input" required>
                        </div>
                        <div>
                            <label class="field-label">المحافظة</label>
                            <select name="governorate" id="governorateSelect" onchange="calculateTotal()" class="field-input" required>
                                <option value="" data-fee="0">اختر المحافظة...</option>
                                <?php foreach ($shippingRatesDB as$rate): ?>
                                    <?php $arName =$egypt_governorates[$rate['governorate']] ?? $rate['governorate']; ?>
                                    <option value="<?= htmlspecialchars($rate['governorate']) ?>" data-fee="<?= (float)$rate['shipping_fee'] ?>"><?= htmlspecialchars($arName) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="md:col-span-2">
                            <label class="field-label">عنوان الشارع / الحي</label>
                            <input type="text" name="street_address" placeholder="اسم الشارع، رقم المبنى، الشقة" class="field-input" required>
                        </div>
                    </div>
                </div>
                <div class="bg-white border border-gray-100 p-6 md:p-8">
                    <div class="flex items-center justify-between mb-6">
                        <div>
                            <h2 class="text-2xl font-black text-black">المنتجات المطلوبة</h2>
                            <p class="text-sm text-gray-400 font-bold mt-1">ابحث عن المنتج واختاره يدوياً</p>
                        </div>
                        <button type="button" onclick="addProductRow()" class="inline-flex items-center gap-2 px-3 py-1.5 bg-black text-white text-[10px] font-bold tracking-[2px] uppercase">
                            <i class="bi bi-plus-lg"></i> إضافة منتج
                        </button>
                    </div>
                    <div id="productsWrapper" class="space-y-4"></div>
                </div>
            </div>
            
            <div class="xl:col-span-1 space-y-6">
                <div class="bg-white border border-gray-100 p-6 md:p-8 sticky top-6">
                    <h2 class="text-2xl font-black text-black mb-6">ملخص الطلب</h2>
                    <div class="space-y-4 text-sm font-semibold text-gray-600 border-b border-gray-100 pb-6">
                        <div class="flex items-center justify-between">
                            <span>المجموع الفرعي</span>
                            <span class="font-black text-gray-900" id="subtotalDisplay">0.00 EGP</span>
                        </div>
                        <div class="flex items-center justify-between hidden" id="discountRow">
                            <span>الخصم (العروض)</span>
                            <span class="font-black text-emerald-500" id="discountDisplay">- 0.00 EGP</span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span>قيمة الشحن</span>
                            <span class="font-black text-pink-500" id="shippingDisplay">0.00 EGP</span>
                        </div>
                    </div>
                    <div class="py-6 flex items-end justify-between gap-4">
                        <div>
                            <p class="text-xs font-semibold text-gray-500">الإجمالي النهائي</p>
                            <p class="mt-1 text-3xl font-black text-black" id="totalDisplay">0.00 EGP</p>
                        </div>
                        <p class="text-[10px] font-bold text-gray-400">شامل الضريبة</p>
                    </div>
                    <div class="mt-4 bg-pink-50 p-4 border border-pink-100 text-xs font-bold text-gray-600 leading-relaxed">
                        * سيتم الدفع نقداً عند الاستلام.<br>
                        * الخصومات والعروض تُطبق تلقائياً على المنتجات المؤهلة.<br>
                        * بمجرد التأكيد سيتم خصم الكميات من المخزن.
                    </div>
                    <div class="mt-6 flex items-center gap-3">
                        <a href="orders.php" class="flex-1 px-4 py-3 border border-gray-200 bg-white text-center text-sm font-bold text-black hover:border-black transition-colors">
                            العودة
                        </a>
                        <button type="submit" class="flex-1 px-4 py-3 bg-black text-white text-sm font-bold hover:bg-gray-800 transition-colors">
                            تأكيد الطلب
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>
</main>

<script>
const productsData = <?php echo json_encode($allProducts); ?>;
const activeOffers = <?php echo json_encode($activeOffers); ?>;
let productRowIndex = 0;

function addProductRow() {
    const wrapper = document.getElementById('productsWrapper');
    const row = document.createElement('div');
    row.className = 'product-row grid grid-cols-1 sm:grid-cols-12 gap-3 items-center border border-gray-100 p-4 bg-[#fcfcfc] relative';
    row.innerHTML = `
        <div class="sm:col-span-5 relative">
            <label class="field-label">اسم المنتج</label>
            <input type="text" class="field-input product-search-input" placeholder="اكتب للبحث عن المنتج..." autocomplete="off" oninput="onSearchInput(this)" required>
            <input type="hidden" name="products[${productRowIndex}][product_id]" class="product-id-input" value="">
            <div class="autocomplete-items hidden"></div>
        </div>
        <div class="sm:col-span-3">
            <label class="field-label">المقاس</label>
            <select name="products[${productRowIndex}][size]" class="field-input size-select">
                <option value="">بدون مقاس</option>
            </select>
        </div>
        <div class="sm:col-span-3">
            <label class="field-label">الكمية</label>
            <input type="number" name="products[${productRowIndex}][quantity]" class="field-input qty-input" value="1" min="1" oninput="calculateTotal()" required>
        </div>
        <div class="sm:col-span-1 flex justify-center pt-5">
            <button type="button" onclick="removeProductRow(this)" class="w-11 h-11 bg-white border border-gray-200 text-black hover:border-red-500 hover:text-red-500 transition-colors flex items-center justify-center">
                <i class="bi bi-trash"></i>
            </button>
        </div>
    `;
    wrapper.appendChild(row);
    productRowIndex++;
}

function removeProductRow(btn) {
    const wrapper = document.getElementById('productsWrapper');
    if (wrapper.children.length > 1) {
        btn.closest('.product-row').remove();
        calculateTotal();
    }
}

function onSearchInput(inputElem) {
    const row = inputElem.closest('.product-row');
    const listContainer = row.querySelector('.autocomplete-items');
    const hiddenIdInput = row.querySelector('.product-id-input');
    const query = inputElem.value.trim().toLowerCase();
    
    hiddenIdInput.value = '';
    row.querySelector('.size-select').innerHTML = '<option value="">بدون مقاس</option>';
    calculateTotal();
    
    if (!query) {
        listContainer.innerHTML = '';
        listContainer.classList.add('hidden');
        return;
    }
    const matches = productsData.filter(p => p.name.toLowerCase().includes(query));
    if (matches.length === 0) {
        listContainer.innerHTML = '<div class="text-gray-400">لا توجد نتائج مطابقة</div>';
        listContainer.classList.remove('hidden');
        return;
    }
    let html = '';
    matches.forEach(p => {
        let price = p.sale_price ? p.sale_price : p.regular_price;
        html += `<div data-id="${p.id}" data-name="${escapeHtml(p.name)}" data-price="${price}" data-sizes='${escapeHtml(p.shose_size || '')}' onclick="selectProductItem(this)">
            ${escapeHtml(p.name)} <span class="text-gray-400 text-xs">(${price} EGP)</span>
        </div>`;
    });
    listContainer.innerHTML = html;
    listContainer.classList.remove('hidden');
}

function selectProductItem(divElem) {
    const row = divElem.closest('.product-row');
    const searchInput = row.querySelector('.product-search-input');
    const hiddenIdInput = row.querySelector('.product-id-input');
    const sizeSelect = row.querySelector('.size-select');
    
    const id = divElem.getAttribute('data-id');
    const name = divElem.getAttribute('data-name');
    const price = divElem.getAttribute('data-price');
    const sizesRaw = divElem.getAttribute('data-sizes');
    
    searchInput.value = name;
    hiddenIdInput.value = id;
    row.querySelector('.autocomplete-items').classList.add('hidden');
    row.setAttribute('data-price', price);
    
    sizeSelect.innerHTML = '<option value="">بدون مقاس</option>';
    if (sizesRaw) {
        try {
            let parsed = JSON.parse(sizesRaw);
            if (Array.isArray(parsed)) {
                parsed.forEach(sz => {
                    if (sz.trim() !== '') sizeSelect.innerHTML += `<option value="${sz.trim()}">${sz.trim()}</option>`;
                });
            } else if (typeof parsed === 'string' && parsed.trim() !== '') {
                parsed.split(',').forEach(sz => {
                    sizeSelect.innerHTML += `<option value="${sz.trim()}">${sz.trim()}</option>`;
                });
            }
        } catch(e) {
            sizesRaw.split(',').forEach(sz => {
                if (sz.trim() !== '') sizeSelect.innerHTML += `<option value="${sz.trim()}">${sz.trim()}</option>`;
            });
        }
    }
    calculateTotal();
}

function escapeHtml(text) {
    return text.replace(/"/g, '&quot;').replace(/'/g, '&#039;');
}

document.addEventListener('click', function(e) {
    if (!e.target.closest('.product-search-input') && !e.target.closest('.autocomplete-items')) {
        document.querySelectorAll('.autocomplete-items').forEach(el => el.classList.add('hidden'));
    }
});

function calculateTotal() {
    let subtotal = 0;
    let groupedProducts = {}; 

    document.querySelectorAll('.product-row').forEach(row => {
        const hiddenIdInput = row.querySelector('.product-id-input');
        const qtyInput = row.querySelector('.qty-input');
        if (hiddenIdInput.value !== '') {
            const pid = hiddenIdInput.value;
            const price = parseFloat(row.getAttribute('data-price')) || 0;
            const qty = parseInt(qtyInput.value) || 0;
            
            subtotal += price * qty;
            
            if(!groupedProducts[pid]) {
                groupedProducts[pid] = { qty: 0, price: price };
            }
            groupedProducts[pid].qty += qty;
        }
    });

    let discountTotal = 0;
    let hasFreeShippingOffer = false;

    for (const [pid, data] of Object.entries(groupedProducts)) {
        let bestDiscount = 0;
        
        activeOffers.forEach(offer => {
            const isGlobal = !offer.product_id || offer.product_id.trim() === '';
            const applicableIds = isGlobal ? [] : offer.product_id.split(',');
            
            if (isGlobal || applicableIds.includes(pid)) {
                const reqQty = parseInt(offer.required_quantity);
                
                if (data.qty >= reqQty && reqQty > 0) {
                    const multiplier = Math.floor(data.qty / reqQty);
                    let currentDiscount = 0;

                    if (offer.offer_type === 'fixed_price') {
                        const bundlePrice = parseFloat(offer.bundle_price);
                        const normalPrice = reqQty * data.price;
                        if (normalPrice > bundlePrice) {
                            currentDiscount = (normalPrice - bundlePrice) * multiplier;
                        }
                    } else if (offer.offer_type === 'free_item') {
                        const freeQty = parseInt(offer.free_quantity);
                        let freeItemsEarned = multiplier * freeQty;
                        freeItemsEarned = Math.min(freeItemsEarned, data.qty);
                        currentDiscount = freeItemsEarned * data.price;
                    }

                    if (currentDiscount > bestDiscount) {
                        bestDiscount = currentDiscount;
                    }

                    if (parseInt(offer.free_shipping) === 1 || offer.offer_type === 'free_shipping') {
                        hasFreeShippingOffer = true;
                    }
                }
            }
        });
        discountTotal += bestDiscount;
    }

    const govSelect = document.getElementById('governorateSelect');
    let shippingFee = 0;
    if (govSelect.selectedIndex > 0) {
        const govOpt = govSelect.options[govSelect.selectedIndex];
        shippingFee = parseFloat(govOpt.getAttribute('data-fee')) || 0;
    }

    if (hasFreeShippingOffer) {
        shippingFee = 0;
    }

    let total = subtotal - discountTotal + shippingFee;
    if(total < 0) total = 0;

    document.getElementById('subtotalDisplay').textContent = subtotal.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' EGP';
    
    const discountRow = document.getElementById('discountRow');
    if (discountTotal > 0) {
        discountRow.classList.remove('hidden');
        document.getElementById('discountDisplay').textContent = '- ' + discountTotal.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' EGP';
    } else {
        discountRow.classList.add('hidden');
    }

    if (hasFreeShippingOffer) {
        document.getElementById('shippingDisplay').innerHTML = '<span class="line-through text-gray-400 mr-2">' + shippingFee.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + '</span> <span class="text-emerald-500 font-black">شحن مجاني (عرض)</span>';
    } else {
        document.getElementById('shippingDisplay').textContent = shippingFee === 0 ? 'مجاني' : shippingFee.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' EGP';
    }

    document.getElementById('totalDisplay').textContent = total.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' EGP';
}

addProductRow();
</script>
</body>
</html>