<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/page_access.php';
require_once __DIR__ . '/../includes/csrf_helper.php';
require_once __DIR__ . '/../includes/upload_helper.php';

pommy_require_page_access($pdo, 'manage_banners');

$successMsg = '';
$errorMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    pommy_require_csrf('POST');
    $act = (string)($_POST['action'] ?? '');

    try {
        if ($act === 'save') {
            $id = (int)($_POST['id'] ?? 0);
            $capEn = trim((string)($_POST['caption_en'] ?? ''));
            $capAr = trim((string)($_POST['caption_ar'] ?? ''));
            $descEn = trim((string)($_POST['description_en'] ?? ''));
            $descAr = trim((string)($_POST['description_ar'] ?? ''));
            $categoryId = (int)($_POST['category_id'] ?? 0) ?: null;
            $productId = (int)($_POST['product_id'] ?? 0) ?: null;
            $projectInfo = trim((string)($_POST['project_info'] ?? ''));
            $sortOrder = max(1, (int)($_POST['sort_order'] ?? 1));
            $isActive = isset($_POST['is_active']) ? 1 : 0;

            if ($capEn === '') {
                throw new RuntimeException('Title (English) is required.');
            }

            $beforeImg = trim((string)($_POST['existing_before'] ?? ''));
            $afterImg = trim((string)($_POST['existing_after'] ?? ''));

            if (!empty($_FILES['before_file']['name']) && (int)$_FILES['before_file']['error'] === UPLOAD_ERR_OK) {
                $upB = pommy_secure_upload_image($_FILES['before_file'], gwProjectRoot() . '/uploads/before_after', 'ba_before_');
                if ($upB['success']) {
                    $beforeImg = 'uploads/before_after/' . $upB['filename'];
                    gwRegisterMedia($pdo, $beforeImg, (string)$_FILES['before_file']['name'], 'image', 'before_after');
                } else {
                    throw new RuntimeException('Before image: ' . $upB['error']);
                }
            }

            if (!empty($_FILES['after_file']['name']) && (int)$_FILES['after_file']['error'] === UPLOAD_ERR_OK) {
                $upA = pommy_secure_upload_image($_FILES['after_file'], gwProjectRoot() . '/uploads/before_after', 'ba_after_');
                if ($upA['success']) {
                    $afterImg = 'uploads/before_after/' . $upA['filename'];
                    gwRegisterMedia($pdo, $afterImg, (string)$_FILES['after_file']['name'], 'image', 'before_after');
                } else {
                    throw new RuntimeException('After image: ' . $upA['error']);
                }
            }

            if ($beforeImg === '' || $afterImg === '') {
                throw new RuntimeException('Both BEFORE and AFTER images are required.');
            }

            if ($id > 0) {
                $stmt = $pdo->prepare('
                    UPDATE home_before_after
                    SET caption_en=?, caption_ar=?, description_en=?, description_ar=?, category_id=?, product_id=?, project_info=?, before_img=?, after_img=?, sort_order=?, is_active=?
                    WHERE id=?
                ');
                $stmt->execute([$capEn, $capAr ?: $capEn, $descEn ?: null, $descAr ?: null, $categoryId, $productId, $projectInfo ?: null, $beforeImg, $afterImg, $sortOrder, $isActive, $id]);
                gwLogActivity($pdo, 'update_before_after', 'home_before_after', (string)$id, $capEn);
                $successMsg = 'Before & After transformation updated.';
            } else {
                $stmt = $pdo->prepare('
                    INSERT INTO home_before_after (caption_en, caption_ar, description_en, description_ar, category_id, product_id, project_info, before_img, after_img, sort_order, is_active)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ');
                $stmt->execute([$capEn, $capAr ?: $capEn, $descEn ?: null, $descAr ?: null, $categoryId, $productId, $projectInfo ?: null, $beforeImg, $afterImg, $sortOrder, $isActive]);
                gwLogActivity($pdo, 'create_before_after', 'home_before_after', (string)$pdo->lastInsertId(), $capEn);
                $successMsg = 'Before & After transformation added.';
            }
        } elseif ($act === 'toggle') {
            $id = (int)($_POST['id'] ?? 0);
            $pdo->prepare('UPDATE home_before_after SET is_active = IF(is_active=1, 0, 1) WHERE id = ?')->execute([$id]);
            $successMsg = 'Visibility updated.';
        } elseif ($act === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            $pdo->prepare('DELETE FROM home_before_after WHERE id = ?')->execute([$id]);
            gwLogActivity($pdo, 'delete_before_after', 'home_before_after', (string)$id);
            $successMsg = 'Record deleted.';
        }
    } catch (Throwable $e) {
        $errorMsg = $e->getMessage();
    }
}

$items = $pdo->query('
    SELECT ba.*, c.name_en AS cat_name, p.name_en AS prod_name
    FROM home_before_after ba
    LEFT JOIN categories c ON c.id = ba.category_id
    LEFT JOIN products p ON p.id = ba.product_id
    ORDER BY ba.sort_order ASC, ba.id ASC
')->fetchAll(PDO::FETCH_ASSOC);

$categories = $pdo->query('SELECT id, name_en FROM categories ORDER BY name_en ASC')->fetchAll(PDO::FETCH_ASSOC);
$products = $pdo->query('SELECT id, name_en, sku FROM products WHERE is_active = 1 ORDER BY name_en ASC')->fetchAll(PDO::FETCH_ASSOC);

$editId = (int)($_GET['edit'] ?? 0);
$editing = null;
foreach ($items as $it) {
    if ((int)$it['id'] === $editId) {
        $editing = $it;
        break;
    }
}

$page_title = 'Before & After';
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Before & After — Gray Walls Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="icon" href="../../logo/gray-walls-G-charcoal.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <script>tailwind.config={theme:{extend:{fontFamily:{display:['Cairo','sans-serif'],body:['Cairo','sans-serif']}}}}</script>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800;900&display=swap" rel="stylesheet">
    <style>
    body{font-family:'Cairo',sans-serif}
    .ba-prev{position:relative;overflow:hidden;aspect-ratio:4/3;border-radius:6px;background:#ddd}
    .ba-prev img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}
    .ba-prev .ba-b{position:absolute;inset:0;clip-path:inset(0 50% 0 0)}
    .ba-prev input{position:absolute;inset:0;width:100%;height:100%;opacity:0;cursor:ew-resize;z-index:4}
    .ba-prev .line{position:absolute;top:0;bottom:0;left:50%;width:2px;background:#fff;z-index:3;pointer-events:none}
    </style>
</head>
<body class="bg-[#f5f3ef] text-black overflow-hidden flex h-screen">
<?php include __DIR__ . '/../includes/aside.php'; ?>
<div id="sidebarOverlay" class="hidden fixed inset-0 bg-black/60 z-40 md:hidden"></div>

<main class="flex-1 flex flex-col h-full overflow-hidden">
    <?php include __DIR__ . '/../includes/header.php'; ?>
    <div class="flex-1 overflow-y-auto p-6 md:p-10 space-y-6">
        <div>
            <p class="text-xs font-bold uppercase tracking-widest text-[#765338]">Interactive Transformations</p>
            <h2 class="font-display text-4xl font-black text-black">Before & After Manager</h2>
            <p class="text-sm text-gray-500 mt-1">Upload paired BEFORE and AFTER photographs. Incomplete records missing either image are automatically excluded from the storefront.</p>
        </div>

        <?php if ($successMsg): ?><div class="p-4 bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-bold rounded"><?= e($successMsg) ?></div><?php endif; ?>
        <?php if ($errorMsg): ?><div class="p-4 bg-red-50 border border-red-200 text-red-800 text-sm font-bold rounded"><?= e($errorMsg) ?></div><?php endif; ?>

        <div class="bg-white border border-gray-100 p-6">
            <h3 class="text-base font-black mb-4"><?= $editing ? 'Edit Transformation #' . (int)$editing['id'] : 'Add Before & After Transformation' ?></h3>
            <form method="POST" enctype="multipart/form-data" class="grid md:grid-cols-3 gap-4">
                <?= pommy_csrf_input() ?>
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?= (int)($editing['id'] ?? 0) ?>">
                <input type="hidden" name="existing_before" value="<?= e((string)($editing['before_img'] ?? '')) ?>">
                <input type="hidden" name="existing_after" value="<?= e((string)($editing['after_img'] ?? '')) ?>">

                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">Project Title (English) *</label>
                    <input type="text" name="caption_en" required value="<?= e((string)($editing['caption_en'] ?? '')) ?>" placeholder="Living room · Non-woven" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">Project Title (Arabic)</label>
                    <input type="text" name="caption_ar" dir="rtl" value="<?= e((string)($editing['caption_ar'] ?? '')) ?>" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">Project Info (Dimensions / Room)</label>
                    <input type="text" name="project_info" value="<?= e((string)($editing['project_info'] ?? '')) ?>" placeholder="380×270 cm · New Cairo" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm">
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">BEFORE Image <?= $editing ? '(optional replace)' : '*' ?></label>
                    <input type="file" name="before_file" accept="image/*" class="w-full text-xs">
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">AFTER Image <?= $editing ? '(optional replace)' : '*' ?></label>
                    <input type="file" name="after_file" accept="image/*" class="w-full text-xs">
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">Display Order</label>
                    <input type="number" name="sort_order" min="1" value="<?= (int)($editing['sort_order'] ?? (count($items) + 1)) ?>" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm">
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">Category</label>
                    <select name="category_id" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm bg-white">
                        <option value="">— Select —</option>
                        <?php foreach ($categories as $c): ?>
                            <option value="<?= (int)$c['id'] ?>" <?= (int)($editing['category_id'] ?? 0) === (int)$c['id'] ? 'selected' : '' ?>><?= e((string)$c['name_en']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">Associated Wallpaper Product</label>
                    <select name="product_id" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm bg-white">
                        <option value="">— None —</option>
                        <?php foreach ($products as $p): ?>
                            <option value="<?= (int)$p['id'] ?>" <?= (int)($editing['product_id'] ?? 0) === (int)$p['id'] ? 'selected' : '' ?>><?= e((string)$p['name_en']) ?> (<?= e((string)$p['sku']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="flex items-end pb-2">
                    <label class="inline-flex items-center gap-2 text-sm font-bold"><input type="checkbox" name="is_active" <?= !isset($editing) || (int)$editing['is_active'] === 1 ? 'checked' : '' ?>> Active on Homepage</label>
                </div>

                <div class="md:col-span-3">
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">Description (English)</label>
                    <textarea name="description_en" rows="2" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm"><?= e((string)($editing['description_en'] ?? '')) ?></textarea>
                </div>

                <div class="md:col-span-3 flex justify-end gap-3 pt-3 border-t border-gray-100">
                    <?php if ($editing): ?><a href="before_after.php" class="px-5 py-2 border border-gray-300 rounded text-xs font-bold uppercase">Cancel</a><?php endif; ?>
                    <button type="submit" class="px-6 py-2.5 bg-black text-white text-[10px] tracking-[2px] hover:bg-gray-800 transition-colors font-bold uppercase hover:bg-neutral-800 cursor-pointer"><?= $editing ? 'Update Transformation' : 'Save Transformation' ?></button>
                </div>
            </form>
        </div>

        <div class="grid md:grid-cols-2 gap-6">
            <?php foreach ($items as $it): ?>
            <div class="bg-white border border-gray-100 p-4">
                <div class="ba-prev">
                    <img src="<?= e(gwImgUrl((string)$it['after_img'], 800)) ?>" alt="After">
                    <div class="ba-b"><img src="<?= e(gwImgUrl((string)$it['before_img'], 800)) ?>" alt="Before"></div>
                    <span class="line"></span>
                    <input type="range" min="0" max="100" value="50" oninput="this.previousElementSibling.style.left=this.value+'%';this.parentElement.querySelector('.ba-b').style.clipPath='inset(0 '+(100-this.value)+'% 0 0)'">
                </div>
                <div class="mt-3 flex items-center justify-between gap-2">
                    <div>
                        <div class="font-black text-base"><?= e((string)$it['caption_en']) ?></div>
                        <div class="text-xs text-gray-500">Order #<?= (int)$it['sort_order'] ?><?php if (!empty($it['prod_name'])): ?> · <?= e((string)$it['prod_name']) ?><?php endif; ?></div>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <form method="POST">
                            <?= pommy_csrf_input() ?>
                            <input type="hidden" name="action" value="toggle">
                            <input type="hidden" name="id" value="<?= (int)$it['id'] ?>">
                            <button type="submit" class="px-2.5 py-1 rounded text-xs font-bold cursor-pointer <?= (int)($it['is_active'] ?? 1) === 1 ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-200 text-gray-600' ?>"><?= (int)($it['is_active'] ?? 1) === 1 ? 'Active' : 'Hidden' ?></button>
                        </form>
                        <a href="?edit=<?= (int)$it['id'] ?>" class="px-2.5 py-1 bg-gray-100 hover:bg-black hover:text-white rounded text-xs font-bold">Edit</a>
                        <form method="POST" onsubmit="return confirm('Delete this transformation?')">
                            <?= pommy_csrf_input() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$it['id'] ?>">
                            <button type="submit" class="px-2.5 py-1 bg-red-50 text-red-700 hover:bg-red-600 hover:text-white rounded text-xs font-bold cursor-pointer">Delete</button>
                        </form>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</main>
</body>
</html>
