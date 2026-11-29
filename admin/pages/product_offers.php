<?php
require_once '../config/db.php';
require_once '../includes/page_access.php';
require_once '../includes/csrf_helper.php';

pommy_require_page_access($pdo, 'manage_offers');

$allowed_types = ['fixed_price', 'free_item', 'free_shipping'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_offer'])) {
    pommy_require_csrf('POST');
    $apply_to_all = isset($_POST['apply_to_all']) && $_POST['apply_to_all'] == '1';

    if ($apply_to_all) {
        $product_ids = null;
    } else {
        $product_ids_arr = isset($_POST['product_ids']) && is_array($_POST['product_ids']) ? $_POST['product_ids'] : [];
        $product_ids = empty($product_ids_arr) ? '' : implode(',', array_map('intval', $product_ids_arr));
    }

    $required_quantity = (int)$_POST['required_quantity'];
    $offer_type = in_array($_POST['offer_type'] ?? '', $allowed_types, true) ? $_POST['offer_type'] : 'fixed_price';

    $bundle_price = null;
    $free_quantity = 0;
    $free_shipping = isset($_POST['free_shipping']) ? 1 : 0;

    if ($offer_type === 'fixed_price') {
        $bundle_price = (float)$_POST['bundle_price'];
    } elseif ($offer_type === 'free_item') {
        $free_quantity = (int)$_POST['free_quantity'];
    } elseif ($offer_type === 'free_shipping') {
        $free_shipping = 1;
    }

    $stmt = $pdo->prepare("INSERT INTO product_offers (product_id, required_quantity, offer_type, bundle_price, free_quantity, free_shipping, is_active) VALUES (?, ?, ?, ?, ?, ?, 1)");
    $stmt->execute([$product_ids, $required_quantity, $offer_type, $bundle_price, $free_quantity, $free_shipping]);
    header("Location: product_offers.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_offer'])) {
    pommy_require_csrf('POST');
    $id = (int)$_POST['offer_id'];
    $apply_to_all = isset($_POST['apply_to_all']) && $_POST['apply_to_all'] == '1';

    if ($apply_to_all) {
        $product_ids = null;
    } else {
        $product_ids_arr = isset($_POST['product_ids']) && is_array($_POST['product_ids']) ? $_POST['product_ids'] : [];
        $product_ids = empty($product_ids_arr) ? '' : implode(',', array_map('intval', $product_ids_arr));
    }

    $required_quantity = (int)$_POST['required_quantity'];
    $offer_type = in_array($_POST['offer_type'] ?? '', $allowed_types, true) ? $_POST['offer_type'] : 'fixed_price';

    $bundle_price = null;
    $free_quantity = 0;
    $free_shipping = isset($_POST['free_shipping']) ? 1 : 0;

    if ($offer_type === 'fixed_price') {
        $bundle_price = (float)$_POST['bundle_price'];
    } elseif ($offer_type === 'free_item') {
        $free_quantity = (int)$_POST['free_quantity'];
    } elseif ($offer_type === 'free_shipping') {
        $free_shipping = 1;
    }

    $is_active = (int)$_POST['is_active'];
    $stmt = $pdo->prepare("UPDATE product_offers SET product_id=?, required_quantity=?, offer_type=?, bundle_price=?, free_quantity=?, free_shipping=?, is_active=? WHERE id=?");
    $stmt->execute([$product_ids, $required_quantity, $offer_type, $bundle_price, $free_quantity, $free_shipping, $is_active, $id]);
    header("Location: product_offers.php");
    exit();
}

if (isset($_POST['delete']) || isset($_GET['delete'])) {
    pommy_require_csrf();
    $id = (int)($_POST['delete'] ?? $_GET['delete']);
    $stmt = $pdo->prepare("DELETE FROM product_offers WHERE id = ?");
    $stmt->execute([$id]);
    header("Location: product_offers.php");
    exit();
}

$list_separator = ', ';
$stmtOffers = $pdo->prepare("SELECT po.*, (SELECT GROUP_CONCAT(name SEPARATOR '$list_separator') FROM products WHERE FIND_IN_SET(id, po.product_id)) as product_name FROM product_offers po ORDER BY po.id DESC");
$stmtOffers->execute();
$offers_res = $stmtOffers->fetchAll(PDO::FETCH_ASSOC);
$total_offers = count($offers_res);
$active_count = count(array_filter($offers_res, fn($o) => (int)($o['is_active'] ?? 1) === 1));
$fixed_price_count = count(array_filter($offers_res, fn($o) => $o['offer_type'] === 'fixed_price'));
$free_item_count = count(array_filter($offers_res, fn($o) => $o['offer_type'] === 'free_item'));
$free_shipping_count = count(array_filter($offers_res, fn($o) => $o['offer_type'] === 'free_shipping'));

$stmtProducts = $pdo->prepare("SELECT id, name FROM products ORDER BY id DESC");
$stmtProducts->execute();
$products = $stmtProducts->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Product Offers — GARBALIA</title>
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
        .custom-scrollbar::-webkit-scrollbar { height: 5px; width: 5px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: #f5f3ef; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #d1d5db; border-radius: 10px; }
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
            border: 1px solid #e5e7eb;
            background: #f9f9f9;
            padding: 0 1rem;
            font-size: 0.875rem;
            font-weight: 600;
            color: #111;
            outline: none;
            transition: border-color .15s, background .15s;
            font-family: 'Cairo', sans-serif;
            min-height: 44px;
        }
        input[type="text"].field-input, input[type="number"].field-input, select.field-input {
            height: 44px;
        }
        .field-input:focus { border-color: #111; background: #fff; }
    </style>
</head>
<body class="bg-[#f5f3ef] text-black overflow-hidden flex h-screen">
<?php include '../includes/aside.php'; ?>
<div id="sidebarOverlay" class="hidden fixed inset-0 bg-black/60 z-40 md:hidden"></div>

<div id="addModal" class="hidden fixed inset-0 z-[99999] flex items-center justify-center p-4">
    <div class="absolute inset-0 bg-black/50" onclick="closeModal('addModal')"></div>
    <div class="relative w-full max-w-xl bg-white p-8 z-10 max-h-[90vh] overflow-y-auto custom-scrollbar">
        <div class="mb-6 flex items-center justify-between border-b border-gray-100 pb-5">
            <div>
                <p class="text-[10px] tracking-[2px] text-gray-400 font-bold uppercase mb-1">New Offer</p>
                <h4 class="font-display text-2xl font-black text-black">Add New Offer</h4>
            </div>
            <button type="button" onclick="closeModal('addModal')" class="w-8 h-8 flex items-center justify-center border border-gray-200 text-gray-400 hover:border-black hover:text-black transition-all">
                <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
            </button>
        </div>
        <form method="POST" class="space-y-5">
            <?= pommy_csrf_input() ?>
            <input type="hidden" name="add_offer" value="1">
            <input type="hidden" name="apply_to_all" id="add_apply_to_all" value="1">

            <div class="relative custom-select-container">
                <label class="field-label">Included Products</label>
                <div class="field-input flex items-center justify-between cursor-pointer select-none" onclick="toggleSelect('add_product_dropdown')">
                    <span id="add_selected_text" class="truncate text-gray-600 block w-11/12">All Products</span>
                    <i class="bi bi-chevron-down text-gray-400"></i>
                </div>
                <div id="add_product_dropdown" class="select-dropdown hidden absolute z-50 w-full bg-white border border-gray-200 mt-1 max-h-52 overflow-y-auto shadow-lg custom-scrollbar rounded-md">
                    <label class="flex items-center gap-3 p-3 hover:bg-gray-50 border-b border-gray-100 cursor-pointer">
                        <input type="checkbox" class="all-checkbox w-4 h-4 accent-black rounded border-gray-300" onchange="handleAllCheckbox('add')" checked>
                        <span class="text-sm font-bold text-gray-800">Apply to all products</span>
                    </label>
                    <?php foreach ($products as $product): ?>
                    <label class="flex items-center gap-3 p-3 hover:bg-gray-50 cursor-pointer border-b border-gray-50">
                        <input type="checkbox" name="product_ids[]" value="<?php echo $product['id']; ?>" class="product-checkbox w-4 h-4 accent-black rounded border-gray-300" onchange="handleProductCheckbox('add')" data-name="<?php echo htmlspecialchars($product['name']); ?>">
                        <span class="text-sm font-semibold text-gray-700"><?php echo htmlspecialchars($product['name']); ?></span>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-2">
                <div>
                    <label class="field-label">Required Quantity</label>
                    <input type="number" name="required_quantity" required min="1" class="field-input" placeholder="e.g., 2">
                </div>
                <div>
                    <label class="field-label">Offer Type</label>
                    <select name="offer_type" id="add_offer_type" class="field-input" onchange="toggleOfferFields('add')">
                        <option value="fixed_price">Fixed Bundle Price</option>
                        <option value="free_item">Free Items (Mix & Match)</option>
                        <option value="free_shipping">Free Shipping Only (No price change)</option>
                    </select>
                </div>
                <div id="add_price_div">
                    <label class="field-label">Total Bundle Price</label>
                    <input type="number" step="0.01" name="bundle_price" id="add_bundle_price" class="field-input" placeholder="0.00" required>
                </div>
                <div id="add_qty_div" class="hidden">
                    <label class="field-label">Number of Free Items</label>
                    <input type="number" name="free_quantity" id="add_free_quantity" class="field-input" placeholder="e.g., 1">
                </div>
                <div id="add_free_shipping_div" class="md:col-span-2 pt-2">
                    <label class="flex items-center gap-3 cursor-pointer">
                        <input type="checkbox" name="free_shipping" id="add_free_shipping" value="1" class="w-4 h-4 accent-black rounded border-gray-300">
                        <span class="text-sm font-bold text-gray-800">Include free shipping with this offer</span>
                    </label>
                </div>
            </div>
            <div class="flex items-center justify-end gap-3 pt-2 border-t border-gray-100 mt-4">
                <button type="button" onclick="closeModal('addModal')" class="px-5 py-2.5 border border-gray-200 text-xs tracking-[1px] font-bold text-gray-600 uppercase hover:border-black hover:text-black transition-all">
                    Cancel
                </button>
                <button type="submit" class="px-5 py-2.5 bg-black text-white text-xs tracking-[1px] font-bold uppercase hover:bg-gray-800 transition-colors">
                    Save Offer
                </button>
            </div>
        </form>
    </div>
</div>

<div id="editModal" class="hidden fixed inset-0 z-[99999] flex items-center justify-center p-4">
    <div class="absolute inset-0 bg-black/50" onclick="closeModal('editModal')"></div>
    <div class="relative w-full max-w-xl bg-white p-8 z-10 max-h-[90vh] overflow-y-auto custom-scrollbar">
        <div class="mb-6 flex items-center justify-between border-b border-gray-100 pb-5">
            <div>
                <p class="text-[10px] tracking-[2px] text-gray-400 font-bold uppercase mb-1">Edit Offer</p>
                <h4 class="font-display text-2xl font-black text-black">Edit Offer Details</h4>
            </div>
            <button type="button" onclick="closeModal('editModal')" class="w-8 h-8 flex items-center justify-center border border-gray-200 text-gray-400 hover:border-black hover:text-black transition-all">
                <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
            </button>
        </div>
        <form method="POST" class="space-y-5">
            <?= pommy_csrf_input() ?>
            <input type="hidden" name="update_offer" value="1">
            <input type="hidden" name="offer_id" id="edit_offer_id">
            <input type="hidden" name="apply_to_all" id="edit_apply_to_all" value="1">

            <div class="relative custom-select-container">
                <label class="field-label">Included Products</label>
                <div class="field-input flex items-center justify-between cursor-pointer select-none" onclick="toggleSelect('edit_product_dropdown')">
                    <span id="edit_selected_text" class="truncate text-gray-600 block w-11/12">All Products</span>
                    <i class="bi bi-chevron-down text-gray-400"></i>
                </div>
                <div id="edit_product_dropdown" class="select-dropdown hidden absolute z-50 w-full bg-white border border-gray-200 mt-1 max-h-52 overflow-y-auto shadow-lg custom-scrollbar rounded-md">
                    <label class="flex items-center gap-3 p-3 hover:bg-gray-50 border-b border-gray-100 cursor-pointer">
                        <input type="checkbox" class="all-checkbox w-4 h-4 accent-black rounded border-gray-300" onchange="handleAllCheckbox('edit')">
                        <span class="text-sm font-bold text-gray-800">Apply to all products</span>
                    </label>
                    <?php foreach ($products as $product): ?>
                    <label class="flex items-center gap-3 p-3 hover:bg-gray-50 cursor-pointer border-b border-gray-50">
                        <input type="checkbox" name="product_ids[]" value="<?php echo $product['id']; ?>" class="product-checkbox w-4 h-4 accent-black rounded border-gray-300" onchange="handleProductCheckbox('edit')" data-name="<?php echo htmlspecialchars($product['name']); ?>">
                        <span class="text-sm font-semibold text-gray-700"><?php echo htmlspecialchars($product['name']); ?></span>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-2">
                <div>
                    <label class="field-label">Required Quantity</label>
                    <input type="number" name="required_quantity" id="edit_required_quantity" required min="1" class="field-input">
                </div>
                <div>
                    <label class="field-label">Offer Type</label>
                    <select name="offer_type" id="edit_offer_type" class="field-input" onchange="toggleOfferFields('edit')">
                        <option value="fixed_price">Fixed Bundle Price</option>
                        <option value="free_item">Free Items (Mix & Match)</option>
                        <option value="free_shipping">Free Shipping Only (No price change)</option>
                    </select>
                </div>
                <div id="edit_price_div">
                    <label class="field-label">Total Bundle Price</label>
                    <input type="number" step="0.01" name="bundle_price" id="edit_bundle_price" class="field-input">
                </div>
                <div id="edit_qty_div" class="hidden">
                    <label class="field-label">Number of Free Items</label>
                    <input type="number" name="free_quantity" id="edit_free_quantity" class="field-input">
                </div>
                <div>
                    <label class="field-label">Status</label>
                    <select name="is_active" id="edit_is_active" class="field-input">
                        <option value="1">Active</option>
                        <option value="0">Inactive</option>
                    </select>
                </div>
                <div id="edit_free_shipping_div" class="md:col-span-2 pt-2">
                    <label class="flex items-center gap-3 cursor-pointer">
                        <input type="checkbox" name="free_shipping" id="edit_free_shipping" value="1" class="w-4 h-4 accent-black rounded border-gray-300">
                        <span class="text-sm font-bold text-gray-800">Include free shipping with this offer</span>
                    </label>
                </div>
            </div>
            <div class="flex items-center justify-end gap-3 pt-2 border-t border-gray-100 mt-4">
                <button type="button" onclick="closeModal('editModal')" class="px-5 py-2.5 border border-gray-200 text-xs tracking-[1px] font-bold text-gray-600 uppercase hover:border-black hover:text-black transition-all">
                    Cancel
                </button>
                <button type="submit" class="px-5 py-2.5 bg-black text-white text-xs tracking-[1px] font-bold uppercase hover:bg-gray-800 transition-colors">
                    Save Changes
                </button>
            </div>
        </form>
    </div>
</div>

<main class="flex-1 flex flex-col h-full overflow-hidden">
    <?php include '../includes/header.php'; ?>
    <div class="flex-1 overflow-y-auto p-6 md:p-10">
        <div class="mb-10 flex flex-col md:flex-row md:items-end justify-between gap-4">
            <div>
                <h2 class="font-display text-4xl font-black text-black mb-1">Product Offers</h2>
                <p class="text-sm text-gray-500 font-bold">Manage promotional offers, bundles, and quantity discounts</p>
            </div>
            <button onclick="openAddModal()" class="inline-flex items-center gap-2 px-5 py-2.5 bg-black text-white text-[10px] tracking-[2px] font-bold uppercase hover:bg-gray-800 transition-colors self-start md:self-auto">
                <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                Add New Offer
            </button>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-5 gap-4 mb-10">
            <div class="bg-white border border-gray-100 p-6">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-[1px]">Total Offers</p>
                <div class="mt-3 flex items-end justify-between">
                    <h3 class="text-3xl font-black text-black"><?php echo $total_offers; ?></h3>
                    <div class="w-12 h-12 bg-[#f6f6f6] flex items-center justify-center text-black">
                        <i class="bi bi-tags text-xl"></i>
                    </div>
                </div>
            </div>
            <div class="bg-white border border-gray-100 p-6">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-[1px]">Active Offers</p>
                <div class="mt-3 flex items-end justify-between">
                    <h3 class="text-3xl font-black text-black"><?php echo $active_count; ?></h3>
                    <div class="w-12 h-12 bg-[#f6f6f6] flex items-center justify-center text-black">
                        <i class="bi bi-check-circle text-xl"></i>
                    </div>
                </div>
            </div>
            <div class="bg-white border border-gray-100 p-6">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-[1px]">Fixed Price Offers</p>
                <div class="mt-3 flex items-end justify-between">
                    <h3 class="text-3xl font-black text-black"><?php echo $fixed_price_count; ?></h3>
                    <div class="w-12 h-12 bg-[#f6f6f6] flex items-center justify-center text-black">
                        <i class="bi bi-cash-stack text-xl"></i>
                    </div>
                </div>
            </div>
            <div class="bg-white border border-gray-100 p-6">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-[1px]">Free Item Offers</p>
                <div class="mt-3 flex items-end justify-between">
                    <h3 class="text-3xl font-black text-black"><?php echo $free_item_count; ?></h3>
                    <div class="w-12 h-12 bg-[#f6f6f6] flex items-center justify-center text-black">
                        <i class="bi bi-gift text-xl"></i>
                    </div>
                </div>
            </div>
            <div class="bg-white border border-gray-100 p-6">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-[1px]">Free Shipping Offers</p>
                <div class="mt-3 flex items-end justify-between">
                    <h3 class="text-3xl font-black text-black"><?php echo $free_shipping_count; ?></h3>
                    <div class="w-12 h-12 bg-[#f6f6f6] flex items-center justify-center text-black">
                        <i class="bi bi-truck text-xl"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="bg-white border border-gray-100">
            <div class="p-6 border-b border-gray-100 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <h3 class="font-display text-2xl font-black text-black">Offers List</h3>
                    <span class="inline-block border border-gray-200 px-2 py-0.5 text-[10px] tracking-[1px] font-bold text-gray-500 uppercase">
                        <?php echo $total_offers; ?> Offer(s)
                    </span>
                </div>
            </div>
            <div class="overflow-x-auto custom-scrollbar">
                <table class="w-full text-left border-collapse min-w-[900px]">
                    <thead>
                        <tr class="bg-[#fcfcfc] border-b border-gray-100 text-[10px] tracking-[1px] text-gray-500 uppercase">
                            <th class="py-4 px-6 font-bold">Products</th>
                            <th class="py-4 px-6 font-bold">Required Quantity</th>
                            <th class="py-4 px-6 font-bold">Offer Type</th>
                            <th class="py-4 px-6 font-bold">Details</th>
                            <th class="py-4 px-6 font-bold text-center">Status</th>
                            <th class="py-4 px-6 font-bold text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="text-sm">
                        <?php if ($total_offers > 0): ?>
                            <?php foreach ($offers_res as $offer):
                                $is_active = (int)($offer['is_active'] ?? 1) === 1;
                                if ($offer['offer_type'] === 'fixed_price') {
                                    $type_text = 'Fixed Price';
                                } elseif ($offer['offer_type'] === 'free_item') {
                                    $type_text = 'Free Item';
                                } elseif ($offer['offer_type'] === 'free_shipping') {
                                    $type_text = 'Free Shipping Only';
                                } else {
                                    $type_text = 'Unspecified';
                                }
                                $has_free_shipping = (int)($offer['free_shipping'] ?? 0) === 1;
                            ?>
                            <tr class="border-b border-gray-50 hover:bg-[#f6f6f6] transition-colors">
                                <td class="py-4 px-6 font-bold text-black max-w-[250px] truncate" title="<?php echo empty($offer['product_id']) ? 'All Products' : htmlspecialchars($offer['product_name'] ?? ''); ?>">
                                    <?php
                                        if (empty($offer['product_id'])) {
                                            echo '<span class="font-bold">All Products</span>';
                                        } else {
                                            echo htmlspecialchars($offer['product_name'] ?? '');
                                        }
                                    ?>
                                </td>
                                <td class="py-4 px-6 font-bold text-gray-600">
                                    <?php echo htmlspecialchars($offer['required_quantity']); ?> item(s)
                                </td>
                                <td class="py-4 px-6 text-gray-600 font-semibold">
                                    <span class="inline-block bg-gray-100 px-2 py-1 rounded text-xs">
                                        <?php echo $type_text; ?>
                                    </span>
                                </td>
                                <td class="py-4 px-6 font-bold text-black">
                                    <?php if ($offer['offer_type'] === 'fixed_price'): ?>
                                        <?php echo number_format((float)$offer['bundle_price'], 2); ?> EGP
                                    <?php elseif ($offer['offer_type'] === 'free_item'): ?>
                                        + <?php echo htmlspecialchars($offer['free_quantity']); ?> Free
                                    <?php elseif ($offer['offer_type'] === 'free_shipping'): ?>
                                        Normal Price
                                    <?php else: ?>
                                        —
                                    <?php endif; ?>
                                    
                                    <?php if ($has_free_shipping && $offer['offer_type'] !== 'free_shipping'): ?>
                                        <span class="block text-[11px] text-emerald-600 font-black mt-0.5"><i class="bi bi-truck"></i> Extra Free Shipping</span>
                                    <?php endif; ?>
                                </td>
                                <td class="py-4 px-6 text-center">
                                    <span class="inline-block border <?php echo $is_active ? 'border-green-200 text-green-600' : 'border-gray-200 text-gray-600'; ?> px-3 py-1 text-[10px] tracking-[1px] font-bold uppercase">
                                        <?php echo $is_active ? 'Active' : 'Inactive'; ?>
                                    </span>
                                </td>
                                <td class="py-4 px-6">
                                    <div class="flex items-center justify-center gap-2">
                                        <button type="button" onclick="openEditModal(<?php echo htmlspecialchars(json_encode($offer), ENT_QUOTES, 'UTF-8'); ?>)"
                                                title="Edit"
                                                class="w-8 h-8 flex items-center justify-center border border-gray-200 text-gray-400 hover:border-black hover:text-black transition-all">
                                            <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                                        </button>
                                        <form method="POST" action="product_offers.php" class="inline-block m-0 p-0" onsubmit="return confirm('Are you sure you want to delete this offer?');">
                                            <?php echo pommy_csrf_input(); ?>
                                            <input type="hidden" name="delete" value="<?php echo (int)$offer['id']; ?>">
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
                                <td colspan="6" class="py-16 text-center text-gray-400 font-bold text-sm">
                                    No promotional offers registered yet.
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
    function openAddModal() {
        toggleOfferFields('add');
        openModal('addModal');
    }

    function toggleOfferFields(prefix) {
        const type = document.getElementById(prefix + '_offer_type').value;
        const priceDiv = document.getElementById(prefix + '_price_div');
        const qtyDiv = document.getElementById(prefix + '_qty_div');
        const freeShippingDiv = document.getElementById(prefix + '_free_shipping_div');
        const freeShippingCb = document.getElementById(prefix + '_free_shipping');
        const priceInput = document.getElementById(prefix + '_bundle_price');
        const qtyInput = document.getElementById(prefix + '_free_quantity');

        if (type === 'fixed_price') {
            priceDiv.classList.remove('hidden');
            qtyDiv.classList.add('hidden');
            freeShippingDiv.classList.remove('hidden'); 
            priceInput.required = true;
            qtyInput.required = false;
        } else if (type === 'free_item') {
            priceDiv.classList.add('hidden');
            qtyDiv.classList.remove('hidden');
            freeShippingDiv.classList.remove('hidden'); 
            priceInput.required = false;
            qtyInput.required = true;
        } else {
            priceDiv.classList.add('hidden');
            qtyDiv.classList.add('hidden');
            freeShippingDiv.classList.add('hidden'); 
            if (freeShippingCb) freeShippingCb.checked = true;
            priceInput.required = false;
            qtyInput.required = false;
        }
    }

    document.addEventListener('click', function(e) {
        if (!e.target.closest('.custom-select-container')) {
            document.querySelectorAll('.select-dropdown').forEach(d => d.classList.add('hidden'));
        }
    });

    function toggleSelect(id) {
        const dropdown = document.getElementById(id);
        const isHidden = dropdown.classList.contains('hidden');
        document.querySelectorAll('.select-dropdown').forEach(d => d.classList.add('hidden'));
        if (isHidden) dropdown.classList.remove('hidden');
    }

    function updateSelectText(prefix) {
        const container = document.getElementById(prefix + '_product_dropdown');
        const allCheckbox = container.querySelector('.all-checkbox');
        const productCheckboxes = container.querySelectorAll('.product-checkbox');
        const textSpan = document.getElementById(prefix + '_selected_text');

        let selectedNames = [];
        productCheckboxes.forEach(cb => {
            if (cb.checked) selectedNames.push(cb.getAttribute('data-name'));
        });

        if (allCheckbox.checked) {
            textSpan.innerText = 'All Products';
        } else if (selectedNames.length === 0) {
            textSpan.innerText = 'No products selected';
        } else if (selectedNames.length <= 2) {
            textSpan.innerText = selectedNames.join(', ');
        } else {
            textSpan.innerText = selectedNames.length + ' products selected';
        }
    }

    function handleAllCheckbox(prefix) {
        const container = document.getElementById(prefix + '_product_dropdown');
        const allCheckbox = container.querySelector('.all-checkbox');
        const productCheckboxes = container.querySelectorAll('.product-checkbox');
        const applyToAllInput = document.getElementById(prefix + '_apply_to_all');

        if (allCheckbox.checked) {
            productCheckboxes.forEach(cb => cb.checked = false);
            applyToAllInput.value = '1';
        } else {
            applyToAllInput.value = '0';
        }
        updateSelectText(prefix);
    }

    function handleProductCheckbox(prefix) {
        const container = document.getElementById(prefix + '_product_dropdown');
        const allCheckbox = container.querySelector('.all-checkbox');
        const applyToAllInput = document.getElementById(prefix + '_apply_to_all');

        let anyChecked = false;
        container.querySelectorAll('.product-checkbox').forEach(cb => {
            if (cb.checked) anyChecked = true;
        });
        
        if (anyChecked) {
            allCheckbox.checked = false;
            applyToAllInput.value = '0';
        }

        updateSelectText(prefix);
    }

    function openEditModal(offer) {
        document.getElementById('edit_offer_id').value = offer.id || '';

        const container = document.getElementById('edit_product_dropdown');
        const allCheckbox = container.querySelector('.all-checkbox');
        const applyToAllInput = document.getElementById('edit_apply_to_all');
        const productCheckboxes = container.querySelectorAll('.product-checkbox');

        if (offer.product_id === null || offer.product_id === undefined || offer.product_id === '') {
            allCheckbox.checked = true;
            applyToAllInput.value = '1';
            productCheckboxes.forEach(cb => cb.checked = false);
        } else {
            allCheckbox.checked = false;
            applyToAllInput.value = '0';
            const selectedIds = String(offer.product_id).split(',');
            productCheckboxes.forEach(cb => {
                cb.checked = selectedIds.includes(String(cb.value));
            });
        }
        updateSelectText('edit');

        document.getElementById('edit_required_quantity').value = offer.required_quantity || '';
        document.getElementById('edit_offer_type').value = offer.offer_type || 'fixed_price';
        document.getElementById('edit_bundle_price').value = offer.bundle_price || '';
        document.getElementById('edit_free_quantity').value = offer.free_quantity || '';
        document.getElementById('edit_is_active').value = offer.is_active ?? 1;
        document.getElementById('edit_free_shipping').checked = (parseInt(offer.free_shipping || 0) === 1);

        toggleOfferFields('edit');
        openModal('editModal');
    }

    toggleOfferFields('add');
</script>
</body>
</html>