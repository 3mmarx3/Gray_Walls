<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/page_access.php';
require_once __DIR__ . '/../includes/csrf_helper.php';
require_once __DIR__ . '/../includes/upload_helper.php';

pommy_require_page_access($pdo, 'manage_banners');

$csrfToken = pommy_csrf_token();
$successMsg = '';
$errorMsg = '';
$roomTypes = ['Living Room', 'Bedroom', 'Office', 'Hotel', 'Commercial Space', 'Restaurant', 'Other'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    pommy_require_csrf('POST');
    $act = (string)($_POST['action'] ?? '');

    try {
        if ($act === 'save') {
            $id = (int)($_POST['id'] ?? 0);
            $titleEn = trim((string)($_POST['title_en'] ?? ''));
            $titleAr = trim((string)($_POST['title_ar'] ?? ''));
            $handle = trim((string)($_POST['handle_label'] ?? '@graywalls')) ?: '@graywalls';
            $descEn = trim((string)($_POST['description_en'] ?? ''));
            $descAr = trim((string)($_POST['description_ar'] ?? ''));
            $categoryId = (int)($_POST['category_id'] ?? 0) ?: null;
            $roomType = in_array($_POST['room_type'] ?? '', $roomTypes, true) ? (string)$_POST['room_type'] : 'Living Room';
            $location = trim((string)($_POST['location'] ?? ''));
            $productId = (int)($_POST['product_id'] ?? 0) ?: null;
            $isFeatured = isset($_POST['is_featured']) ? 1 : 0;
            $isActive = isset($_POST['is_active']) ? 1 : 0;
            $displayOrder = max(1, (int)($_POST['display_order'] ?? 1));

            if ($titleEn === '') {
                throw new RuntimeException('Project title (English) is required.');
            }

            $mainImage = trim((string)($_POST['existing_main_image'] ?? ''));
            if (!empty($_FILES['main_image']['name']) && (int)$_FILES['main_image']['error'] === UPLOAD_ERR_OK) {
                $up = pommy_secure_upload_image($_FILES['main_image'], gwProjectRoot() . '/uploads/projects', 'proj_');
                if ($up['success']) {
                    $mainImage = 'uploads/projects/' . $up['filename'];
                    gwRegisterMedia($pdo, $mainImage, (string)$_FILES['main_image']['name'], 'image', 'projects');
                } else {
                    throw new RuntimeException((string)$up['error']);
                }
            }

            if ($mainImage === '') {
                throw new RuntimeException('A main project photograph is required.');
            }

            $gallery = json_decode((string)($_POST['existing_gallery'] ?? '[]'), true);
            if (!is_array($gallery)) {
                $gallery = [];
            }
            if (!empty($_FILES['gallery_images']['name'][0])) {
                $count = count($_FILES['gallery_images']['name']);
                for ($i = 0; $i < $count; $i++) {
                    if ((int)$_FILES['gallery_images']['error'][$i] !== UPLOAD_ERR_OK) continue;
                    $fileItem = [
                        'name' => $_FILES['gallery_images']['name'][$i],
                        'type' => $_FILES['gallery_images']['type'][$i],
                        'tmp_name' => $_FILES['gallery_images']['tmp_name'][$i],
                        'error' => $_FILES['gallery_images']['error'][$i],
                        'size' => $_FILES['gallery_images']['size'][$i],
                    ];
                    $upG = pommy_secure_upload_image($fileItem, gwProjectRoot() . '/uploads/projects', 'proj_gal_');
                    if ($upG['success']) {
                        $pathG = 'uploads/projects/' . $upG['filename'];
                        $gallery[] = $pathG;
                        gwRegisterMedia($pdo, $pathG, (string)$fileItem['name'], 'image', 'projects');
                    }
                }
            }
            $galleryJson = json_encode(array_values(array_unique($gallery)), JSON_UNESCAPED_SLASHES);

            if ($id > 0) {
                $stmt = $pdo->prepare('
                    UPDATE projects
                    SET title_en=?, title_ar=?, handle_label=?, description_en=?, description_ar=?,
                        category_id=?, room_type=?, location=?, product_id=?, main_image=?, gallery_images=?,
                        is_featured=?, is_active=?, display_order=?
                    WHERE id=?
                ');
                $stmt->execute([
                    $titleEn, $titleAr ?: $titleEn, $handle, $descEn ?: null, $descAr ?: null,
                    $categoryId, $roomType, $location ?: null, $productId, $mainImage, $galleryJson,
                    $isFeatured, $isActive, $displayOrder, $id,
                ]);
                gwLogActivity($pdo, 'update_project', 'projects', (string)$id, $titleEn);
                $successMsg = 'Project updated successfully.';
            } else {
                $stmt = $pdo->prepare('
                    INSERT INTO projects (title_en, title_ar, handle_label, description_en, description_ar, category_id, room_type, location, product_id, main_image, gallery_images, is_featured, is_active, display_order)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ');
                $stmt->execute([
                    $titleEn, $titleAr ?: $titleEn, $handle, $descEn ?: null, $descAr ?: null,
                    $categoryId, $roomType, $location ?: null, $productId, $mainImage, $galleryJson,
                    $isFeatured, $isActive, $displayOrder,
                ]);
                gwLogActivity($pdo, 'create_project', 'projects', (string)$pdo->lastInsertId(), $titleEn);
                $successMsg = 'Project created successfully.';
            }
        } elseif ($act === 'toggle') {
            $id = (int)($_POST['id'] ?? 0);
            $field = ($_POST['field'] ?? '') === 'is_featured' ? 'is_featured' : 'is_active';
            $pdo->prepare("UPDATE projects SET {$field} = IF({$field}=1, 0, 1) WHERE id = ?")->execute([$id]);
            gwLogActivity($pdo, 'toggle_project_' . $field, 'projects', (string)$id);
            $successMsg = 'Project updated.';
        } elseif ($act === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            $pdo->prepare('DELETE FROM projects WHERE id = ?')->execute([$id]);
            gwLogActivity($pdo, 'delete_project', 'projects', (string)$id);
            $successMsg = 'Project deleted.';
        }
    } catch (Throwable $e) {
        $errorMsg = $e->getMessage();
    }
}

$projects = $pdo->query('
    SELECT pr.*, c.name_en AS cat_name, p.name_en AS prod_name
    FROM projects pr
    LEFT JOIN categories c ON c.id = pr.category_id
    LEFT JOIN products p ON p.id = pr.product_id
    ORDER BY pr.is_featured DESC, pr.display_order ASC, pr.id ASC
')->fetchAll(PDO::FETCH_ASSOC);

$categories = $pdo->query('SELECT id, name_en FROM categories ORDER BY name_en ASC')->fetchAll(PDO::FETCH_ASSOC);
$products = $pdo->query('SELECT id, name_en, sku FROM products WHERE is_active = 1 ORDER BY name_en ASC')->fetchAll(PDO::FETCH_ASSOC);

$editId = (int)($_GET['edit'] ?? 0);
$editing = null;
foreach ($projects as $pr) {
    if ((int)$pr['id'] === $editId) {
        $editing = $pr;
        break;
    }
}

$page_title = 'Real Walls, Real Spaces';
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Real Walls, Real Spaces — Gray Walls Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="icon" href="../../logo/gray-walls-G-charcoal.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <script>tailwind.config={theme:{extend:{fontFamily:{display:['Cairo','sans-serif'],body:['Cairo','sans-serif']}}}}</script>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800;900&display=swap" rel="stylesheet">
    <style>body{font-family:'Cairo',sans-serif}</style>
</head>
<body class="bg-[#f5f3ef] text-black overflow-hidden flex h-screen">
<?php include __DIR__ . '/../includes/aside.php'; ?>
<div id="sidebarOverlay" class="hidden fixed inset-0 bg-black/60 z-40 md:hidden"></div>

<main class="flex-1 flex flex-col h-full overflow-hidden">
    <?php include __DIR__ . '/../includes/header.php'; ?>
    <div class="flex-1 overflow-y-auto p-6 md:p-10 space-y-6">
        <div>
            <p class="text-xs font-bold uppercase tracking-widest text-[#765338]">Interior Installations Gallery</p>
            <h2 class="font-display text-4xl font-black text-black">Real Walls, Real Spaces</h2>
            <p class="text-sm text-gray-500 mt-1">Manage completed Gray Walls installations. Only active projects appear on the homepage; if none are active, the section hides automatically.</p>
        </div>

        <?php if ($successMsg): ?><div class="p-4 bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-bold rounded"><?= e($successMsg) ?></div><?php endif; ?>
        <?php if ($errorMsg): ?><div class="p-4 bg-red-50 border border-red-200 text-red-800 text-sm font-bold rounded"><?= e($errorMsg) ?></div><?php endif; ?>

        <div class="bg-white border border-gray-100 p-6">
            <h3 class="text-base font-black mb-4"><?= $editing ? 'Edit Project #' . (int)$editing['id'] : 'Add New Project' ?></h3>
            <form method="POST" enctype="multipart/form-data" class="grid md:grid-cols-3 gap-4">
                <?= pommy_csrf_input() ?>
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?= (int)($editing['id'] ?? 0) ?>">
                <input type="hidden" name="existing_main_image" value="<?= e((string)($editing['main_image'] ?? '')) ?>">
                <input type="hidden" name="existing_gallery" value="<?= e((string)($editing['gallery_images'] ?? '[]')) ?>">

                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">Project Title (English) *</label>
                    <input type="text" name="title_en" required value="<?= e((string)($editing['title_en'] ?? '')) ?>" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">Project Title (Arabic)</label>
                    <input type="text" name="title_ar" dir="rtl" value="<?= e((string)($editing['title_ar'] ?? '')) ?>" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">Handle / Tag</label>
                    <input type="text" name="handle_label" value="<?= e((string)($editing['handle_label'] ?? '@graywalls')) ?>" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm">
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">Room Type</label>
                    <select name="room_type" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm bg-white">
                        <?php foreach ($roomTypes as $rt): ?>
                            <option value="<?= e($rt) ?>" <?= ($editing['room_type'] ?? 'Living Room') === $rt ? 'selected' : '' ?>><?= e($rt) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">Location</label>
                    <input type="text" name="location" value="<?= e((string)($editing['location'] ?? '')) ?>" placeholder="New Cairo, Sheikh Zayed..." class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">Category</label>
                    <select name="category_id" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm bg-white">
                        <option value="">— Select Category —</option>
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
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">Main Photo <?= $editing ? '(optional replace)' : '*' ?></label>
                    <input type="file" name="main_image" accept="image/*" class="w-full text-xs">
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">Additional Gallery Photos</label>
                    <input type="file" name="gallery_images[]" accept="image/*" multiple class="w-full text-xs">
                </div>

                <div class="md:col-span-2">
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">Description (English)</label>
                    <textarea name="description_en" rows="2" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm"><?= e((string)($editing['description_en'] ?? '')) ?></textarea>
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">Display Order</label>
                    <input type="number" name="display_order" min="1" value="<?= (int)($editing['display_order'] ?? (count($projects) + 1)) ?>" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm mb-2">
                    <div class="flex items-center gap-4 text-xs font-bold">
                        <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="is_featured" <?= !empty($editing['is_featured']) ? 'checked' : '' ?>> Featured</label>
                        <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="is_active" <?= !isset($editing) || (int)$editing['is_active'] === 1 ? 'checked' : '' ?>> Active</label>
                    </div>
                </div>

                <div class="md:col-span-3 flex justify-end gap-3 pt-3 border-t border-gray-100">
                    <?php if ($editing): ?><a href="projects.php" class="px-5 py-2 border border-gray-300 rounded text-xs font-bold uppercase">Cancel</a><?php endif; ?>
                    <button type="submit" class="px-6 py-2.5 bg-black text-white text-[10px] tracking-[2px] hover:bg-gray-800 transition-colors font-bold uppercase hover:bg-neutral-800 cursor-pointer"><?= $editing ? 'Update Project' : 'Add Project' ?></button>
                </div>
            </form>
        </div>

        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
            <?php foreach ($projects as $pr): ?>
            <div class="bg-white border border-gray-100 overflow-hidden flex flex-col">
                <div class="relative aspect-[4/3] bg-gray-100">
                    <img src="<?= e(gwImgUrl((string)$pr['main_image'], 600)) ?>" class="w-full h-full object-cover" alt="">
                    <div class="absolute top-3 left-3 flex gap-1.5">
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-black/80 text-white"><?= e((string)$pr['room_type']) ?></span>
                        <?php if ((int)$pr['is_featured'] === 1): ?><span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-[#C19A6B] text-black">Featured</span><?php endif; ?>
                    </div>
                    <span class="absolute top-3 right-3 px-2.5 py-0.5 rounded-full text-[10px] font-bold <?= (int)$pr['is_active'] === 1 ? 'bg-emerald-600 text-white' : 'bg-gray-600 text-white' ?>"><?= (int)$pr['is_active'] === 1 ? 'Active' : 'Hidden' ?></span>
                </div>
                <div class="p-4 flex-1 flex flex-col justify-between">
                    <div>
                        <div class="font-black text-base"><?= e((string)$pr['title_en']) ?></div>
                        <div class="text-xs text-gray-500 mt-0.5"><?= e((string)$pr['handle_label']) ?><?php if (!empty($pr['location'])): ?> · <?= e((string)$pr['location']) ?><?php endif; ?></div>
                        <?php if (!empty($pr['prod_name'])): ?><div class="text-xs text-[#765338] font-bold mt-1">Product: <?= e((string)$pr['prod_name']) ?></div><?php endif; ?>
                    </div>
                    <div class="flex items-center justify-between gap-2 pt-4 mt-4 border-t border-gray-100">
                        <div class="flex gap-1.5">
                            <form method="POST">
                                <?= pommy_csrf_input() ?>
                                <input type="hidden" name="action" value="toggle">
                                <input type="hidden" name="field" value="is_active">
                                <input type="hidden" name="id" value="<?= (int)$pr['id'] ?>">
                                <button type="submit" class="px-2.5 py-1 rounded text-xs font-bold border border-gray-300 hover:bg-gray-100 cursor-pointer"><?= (int)$pr['is_active'] === 1 ? 'Hide' : 'Enable' ?></button>
                            </form>
                            <form method="POST">
                                <?= pommy_csrf_input() ?>
                                <input type="hidden" name="action" value="toggle">
                                <input type="hidden" name="field" value="is_featured">
                                <input type="hidden" name="id" value="<?= (int)$pr['id'] ?>">
                                <button type="submit" class="px-2.5 py-1 rounded text-xs font-bold border border-gray-300 hover:bg-gray-100 cursor-pointer"><?= (int)$pr['is_featured'] === 1 ? 'Unfeature' : 'Feature' ?></button>
                            </form>
                        </div>
                        <div class="flex gap-1.5">
                            <a href="?edit=<?= (int)$pr['id'] ?>" class="px-2.5 py-1 bg-gray-100 hover:bg-black hover:text-white rounded text-xs font-bold">Edit</a>
                            <form method="POST" onsubmit="return confirm('Delete this project?')">
                                <?= pommy_csrf_input() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int)$pr['id'] ?>">
                                <button type="submit" class="px-2.5 py-1 bg-red-50 text-red-700 hover:bg-red-600 hover:text-white rounded text-xs font-bold cursor-pointer">Delete</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</main>
</body>
</html>
