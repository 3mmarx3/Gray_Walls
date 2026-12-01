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

function gwSlugify(string $name): string {
    $slug = strtolower(trim($name));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
    $slug = trim((string)$slug, '-');
    return $slug !== '' ? $slug : ('category-' . time());
}

function gwCatImgSrc(string $src): string {
    if ($src === '') {
        return '';
    }
    if (strpos($src, 'http://') === 0 || strpos($src, 'https://') === 0 || strpos($src, '/') !== false || strpos($src, 'uploads/') === 0) {
        return $src;
    }
    return 'https://images.unsplash.com/photo-' . $src . '?auto=format&fit=crop&w=600&q=75';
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

try {
    $cols = $pdo->query("SHOW COLUMNS FROM categories")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('show_on_home', $cols, true)) {
        $pdo->exec("ALTER TABLE categories ADD COLUMN show_on_home TINYINT(1) NOT NULL DEFAULT 1");
    }
    if (!in_array('display_order', $cols, true)) {
        $pdo->exec("ALTER TABLE categories ADD COLUMN display_order INT NOT NULL DEFAULT 0");
    }
    if (!in_array('image', $cols, true)) {
        $pdo->exec("ALTER TABLE categories ADD COLUMN image VARCHAR(255) DEFAULT NULL");
    }
    if (!in_array('secondary_image', $cols, true)) {
        $pdo->exec("ALTER TABLE categories ADD COLUMN secondary_image VARCHAR(255) DEFAULT NULL");
    }
    if (!in_array('third_image', $cols, true)) {
        $pdo->exec("ALTER TABLE categories ADD COLUMN third_image VARCHAR(255) DEFAULT NULL");
    }
} catch (Throwable $e) {
}

$uploadDir = __DIR__ . '/../../uploads/categories/';
if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0755, true);
}

function gwUploadCatFile(array $file, string $targetDir, string $prefix): ?string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return null;
    }
    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return null;
    }
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? (string)finfo_file($finfo, $tmp) : '';
    if ($finfo) {
        finfo_close($finfo);
    }
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];
    if (!isset($allowed[$mime])) {
        return null;
    }
    $ext = $allowed[$mime];
    $filename = $prefix . bin2hex(random_bytes(8)) . '.' . $ext;
    $dest = rtrim($targetDir, '/') . '/' . $filename;
    if (move_uploaded_file($tmp, $dest)) {
        return 'uploads/categories/' . $filename;
    }
    return null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_home_order'])) {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedToken)) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }
    $orderData = json_decode((string)($_POST['order_data'] ?? '[]'), true);
    if (is_array($orderData)) {
        $stmtOrder = $pdo->prepare("UPDATE categories SET display_order = ? WHERE id = ?");
        foreach ($orderData as $pos => $catId) {
            $stmtOrder->execute([(int)$pos, (int)$catId]);
        }
        $_SESSION['cat_flash'] = ['type' => 'success', 'msg' => 'Homepage category order updated successfully.'];
    }
    header('Location: categories.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_home'])) {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedToken)) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }
    $catId = (int)$_POST['toggle_home'];
    if ($catId > 0) {
        $pdo->prepare("UPDATE categories SET show_on_home = 1 - show_on_home WHERE id = ?")->execute([$catId]);
        $_SESSION['cat_flash'] = ['type' => 'success', 'msg' => 'Category homepage visibility updated.'];
    }
    header('Location: categories.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_category'])) {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedToken)) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }
    $id = (int)$_POST['delete_category'];

    try {
        $stmtCnt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE category_id = ?");
        $stmtCnt->execute([$id]);
        $productsCount = (int)$stmtCnt->fetchColumn();

        if ($productsCount > 0) {
            $_SESSION['cat_flash'] = [
                'type' => 'error',
                'msg'  => "Cannot delete this category because it contains {$productsCount} mural(s). Reassign or remove them first."
            ];
        } else {
            $stmt = $pdo->prepare("SELECT image, secondary_image, third_image FROM categories WHERE id = ?");
            $stmt->execute([$id]);
            $cat = $stmt->fetch();

            $pdo->beginTransaction();
            $pdo->prepare("DELETE FROM categories WHERE id = ?")->execute([$id]);
            $pdo->commit();

            if ($cat) {
                foreach (['image', 'secondary_image', 'third_image'] as $imgKey) {
                    $rel = (string)($cat[$imgKey] ?? '');
                    if ($rel !== '' && strpos($rel, 'uploads/categories/') === 0 && is_file(__DIR__ . '/../../' . $rel)) {
                        @unlink(__DIR__ . '/../../' . $rel);
                    }
                }
            }

            $_SESSION['cat_flash'] = ['type' => 'success', 'msg' => 'Category deleted successfully.'];
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['cat_flash'] = [
            'type' => 'error',
            'msg'  => 'Could not delete category because it is linked to other records.'
        ];
    }

    header('Location: categories.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_category'])) {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedToken)) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }

    $nameEn = trim((string)($_POST['name_en'] ?? ''));
    $nameAr = trim((string)($_POST['name_ar'] ?? ''));
    if ($nameEn === '' && $nameAr !== '') {
        $nameEn = $nameAr;
    }
    if ($nameAr === '' && $nameEn !== '') {
        $nameAr = $nameEn;
    }

    $slug = gwSlugify($nameEn);
    $showOnHome = !empty($_POST['show_on_home']) ? 1 : 0;

    $imagePath = !empty($_FILES['image']) ? gwUploadCatFile($_FILES['image'], $uploadDir, 'cat_m_') : null;
    $secImagePath = !empty($_FILES['secondary_image']) ? gwUploadCatFile($_FILES['secondary_image'], $uploadDir, 'cat_s_') : null;
    $thirdImagePath = !empty($_FILES['third_image']) ? gwUploadCatFile($_FILES['third_image'], $uploadDir, 'cat_t_') : null;

    $maxOrder = (int)$pdo->query("SELECT COALESCE(MAX(display_order), 0) FROM categories")->fetchColumn();
    $displayOrder = $maxOrder + 1;

    if ($nameEn !== '') {
        $chkSlug = $pdo->prepare("SELECT COUNT(*) FROM categories WHERE slug = ?");
        $chkSlug->execute([$slug]);
        if ((int)$chkSlug->fetchColumn() > 0) {
            $slug .= '-' . substr(bin2hex(random_bytes(2)), 0, 4);
        }

        $pdo->prepare("INSERT INTO categories (slug, name_en, name_ar, image, secondary_image, third_image, show_on_home, display_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?)")
            ->execute([$slug, $nameEn, $nameAr, $imagePath, $secImagePath, $thirdImagePath, $showOnHome, $displayOrder]);
        $_SESSION['cat_flash'] = ['type' => 'success', 'msg' => 'Category added to Gray Walls.'];
    }

    header('Location: categories.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_category'])) {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedToken)) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }

    $id = (int)($_POST['category_id'] ?? 0);
    $nameEn = trim((string)($_POST['name_en'] ?? ''));
    $nameAr = trim((string)($_POST['name_ar'] ?? ''));
    if ($nameEn === '' && $nameAr !== '') {
        $nameEn = $nameAr;
    }
    if ($nameAr === '' && $nameEn !== '') {
        $nameAr = $nameEn;
    }
    $showOnHome = !empty($_POST['show_on_home']) ? 1 : 0;

    if ($id > 0 && $nameEn !== '') {
        $stmt = $pdo->prepare("SELECT image, secondary_image, third_image FROM categories WHERE id = ?");
        $stmt->execute([$id]);
        $cur = $stmt->fetch() ?: [];

        $imgPath = (string)($cur['image'] ?? '');
        $secPath = (string)($cur['secondary_image'] ?? '');
        $trdPath = (string)($cur['third_image'] ?? '');

        if (!empty($_POST['delete_main_image'])) {
            if ($imgPath !== '' && strpos($imgPath, 'uploads/categories/') === 0 && is_file(__DIR__ . '/../../' . $imgPath)) {
                @unlink(__DIR__ . '/../../' . $imgPath);
            }
            $imgPath = '';
        } elseif (!empty($_FILES['image']) && ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $up = gwUploadCatFile($_FILES['image'], $uploadDir, 'cat_m_');
            if ($up) {
                if ($imgPath !== '' && strpos($imgPath, 'uploads/categories/') === 0 && is_file(__DIR__ . '/../../' . $imgPath)) {
                    @unlink(__DIR__ . '/../../' . $imgPath);
                }
                $imgPath = $up;
            }
        }

        if (!empty($_POST['delete_secondary_image'])) {
            if ($secPath !== '' && strpos($secPath, 'uploads/categories/') === 0 && is_file(__DIR__ . '/../../' . $secPath)) {
                @unlink(__DIR__ . '/../../' . $secPath);
            }
            $secPath = '';
        } elseif (!empty($_FILES['secondary_image']) && ($_FILES['secondary_image']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $up2 = gwUploadCatFile($_FILES['secondary_image'], $uploadDir, 'cat_s_');
            if ($up2) {
                if ($secPath !== '' && strpos($secPath, 'uploads/categories/') === 0 && is_file(__DIR__ . '/../../' . $secPath)) {
                    @unlink(__DIR__ . '/../../' . $secPath);
                }
                $secPath = $up2;
            }
        }

        if (!empty($_POST['delete_third_image'])) {
            if ($trdPath !== '' && strpos($trdPath, 'uploads/categories/') === 0 && is_file(__DIR__ . '/../../' . $trdPath)) {
                @unlink(__DIR__ . '/../../' . $trdPath);
            }
            $trdPath = '';
        } elseif (!empty($_FILES['third_image']) && ($_FILES['third_image']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $up3 = gwUploadCatFile($_FILES['third_image'], $uploadDir, 'cat_t_');
            if ($up3) {
                if ($trdPath !== '' && strpos($trdPath, 'uploads/categories/') === 0 && is_file(__DIR__ . '/../../' . $trdPath)) {
                    @unlink(__DIR__ . '/../../' . $trdPath);
                }
                $trdPath = $up3;
            }
        }

        $pdo->prepare("UPDATE categories SET name_en = ?, name_ar = ?, image = ?, secondary_image = ?, third_image = ?, show_on_home = ? WHERE id = ?")
            ->execute([
                $nameEn,
                $nameAr,
                $imgPath !== '' ? $imgPath : null,
                $secPath !== '' ? $secPath : null,
                $trdPath !== '' ? $trdPath : null,
                $showOnHome,
                $id,
            ]);
        $_SESSION['cat_flash'] = ['type' => 'success', 'msg' => 'Category updated successfully.'];
    }

    header('Location: categories.php');
    exit;
}

$categories = $pdo->query("
    SELECT
        c.id,
        c.slug,
        c.name_en,
        c.name_ar,
        c.image,
        c.secondary_image,
        c.third_image,
        c.show_on_home,
        c.display_order,
        (SELECT COUNT(*) FROM products pr WHERE pr.category_id = c.id AND pr.is_active = 1) AS total_products,
        (SELECT pm.src FROM products p2 JOIN product_media pm ON pm.product_id = p2.id AND pm.media_type = 'img' WHERE p2.category_id = c.id AND p2.is_active = 1 ORDER BY p2.id ASC, pm.sort_order ASC, pm.id ASC LIMIT 1) AS fallback_img
    FROM categories c
    ORDER BY c.display_order ASC, c.id ASC
")->fetchAll();

$categoriesCount = count($categories);
$shownHomeCount = count(array_filter($categories, static fn($c) => !empty($c['show_on_home'])));

$catFlash = $_SESSION['cat_flash'] ?? null;
unset($_SESSION['cat_flash']);
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Categories — Gray Walls Admin</title>
    <link rel="icon" href="../../logo/gray-walls-G-charcoal.png">
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.0/Sortable.min.js"></script>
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
            height: 44px;
            border: 1px solid #e5e7eb;
            background: #f9f9f9;
            padding: 0 1rem;
            font-size: 0.875rem;
            font-weight: 600;
            color: #111;
            outline: none;
            transition: border-color .15s, background .15s;
            font-family: 'Cairo', sans-serif;
        }
        .field-input:focus { border-color: #111; background: #fff; }

        .upload-box {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 8px;
            height: 96px;
            border: 1px dashed #d1d5db;
            background: #fcfcfc;
            cursor: pointer;
            transition: border-color .2s, background .2s;
        }
        .upload-box:hover {
            border-color: #000;
            background: #f6f6f6;
        }
        .upload-box span {
            font-size: 0.72rem;
            font-weight: 700;
            color: #6b7280;
            text-align: center;
        }
        .sortable-ghost {
            opacity: 0.35;
            background: #f0fdf4 !important;
            border: 2px dashed #16a34a !important;
        }
        .drag-handle { cursor: grab; }
        .drag-handle:active { cursor: grabbing; }
    </style>
</head>
<body class="bg-[#f5f3ef] text-black overflow-hidden flex h-screen">

<?php if (is_file(__DIR__ . '/../includes/aside.php')) { include __DIR__ . '/../includes/aside.php'; } ?>
<div id="sidebarOverlay" class="hidden fixed inset-0 bg-black/60 z-40 md:hidden"></div>

<div id="addModal" class="hidden fixed inset-0 z-[99999] flex items-center justify-center p-4">
    <div class="absolute inset-0 bg-black/50" onclick="closeModal('addModal')"></div>
    <div class="relative w-full max-w-md bg-white p-8 z-10 overflow-y-auto max-h-[90vh]">
        <div class="mb-6 flex items-center justify-between border-b border-gray-100 pb-5">
            <h4 class="font-display text-xl font-black text-black">Add New Category</h4>
            <button type="button" onclick="closeModal('addModal')"
                    class="w-8 h-8 flex items-center justify-center border border-gray-200 text-gray-400 hover:border-black hover:text-black transition-all cursor-pointer">
                <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
            </button>
        </div>
        <form method="POST" action="categories.php" enctype="multipart/form-data" class="space-y-4">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="add_category" value="1">
            <div>
                <label class="field-label">Category Name (English)</label>
                <input type="text" name="name_en" required class="field-input" placeholder="e.g. Botanical Murals">
            </div>
            <div>
                <label class="field-label">Category Name (Arabic)</label>
                <input type="text" name="name_ar" class="field-input" placeholder="مثال: طبيعة ونباتات">
            </div>

            <div class="p-3 bg-gray-50 border border-gray-200 rounded">
                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" name="show_on_home" value="1" checked class="w-4 h-4 text-black border-gray-300 rounded">
                    <span class="text-xs font-bold text-black uppercase tracking-wider">Show On Homepage</span>
                </label>
            </div>

            <div class="space-y-3">
                <div>
                    <label class="field-label">Main Category Image</label>
                    <label class="upload-box">
                        <span>Choose main image</span>
                        <input type="file" name="image" accept="image/*" class="hidden" onchange="previewImg(this, 'add_img_preview')">
                    </label>
                    <img id="add_img_preview" class="hidden w-full h-24 object-contain mt-2 border border-gray-100 bg-gray-50">
                </div>
                <div>
                    <label class="field-label">Secondary / Cover Image</label>
                    <label class="upload-box">
                        <span>Choose secondary image</span>
                        <input type="file" name="secondary_image" accept="image/*" class="hidden" onchange="previewImg(this, 'add_sec_img_preview')">
                    </label>
                    <img id="add_sec_img_preview" class="hidden w-full h-24 object-contain mt-2 border border-gray-100 bg-gray-50">
                </div>
                <div>
                    <label class="field-label">Third Image (Optional)</label>
                    <label class="upload-box">
                        <span>Choose third image</span>
                        <input type="file" name="third_image" accept="image/*" class="hidden" onchange="previewImg(this, 'add_third_img_preview')">
                    </label>
                    <img id="add_third_img_preview" class="hidden w-full h-24 object-contain mt-2 border border-gray-100 bg-gray-50">
                </div>
            </div>

            <div class="flex items-center justify-end gap-3 pt-2 border-t border-gray-100">
                <button type="button" onclick="closeModal('addModal')"
                        class="px-5 py-2.5 border border-gray-200 text-xs tracking-[1px] font-bold text-gray-600 uppercase hover:border-black hover:text-black transition-all cursor-pointer">
                    Cancel
                </button>
                <button type="submit"
                        class="px-5 py-2.5 bg-black text-white text-xs tracking-[1px] font-bold uppercase hover:bg-gray-800 transition-colors cursor-pointer">
                    Save Category
                </button>
            </div>
        </form>
    </div>
</div>

<div id="editModal" class="hidden fixed inset-0 z-[99999] flex items-center justify-center p-4">
    <div class="absolute inset-0 bg-black/50" onclick="closeModal('editModal')"></div>
    <div class="relative w-full max-w-md bg-white p-8 z-10 overflow-y-auto max-h-[90vh]">
        <div class="mb-6 flex items-center justify-between border-b border-gray-100 pb-5">
            <h4 class="font-display text-xl font-black text-black">Edit Category</h4>
            <button type="button" onclick="closeModal('editModal')"
                    class="w-8 h-8 flex items-center justify-center border border-gray-200 text-gray-400 hover:border-black hover:text-black transition-all cursor-pointer">
                <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
            </button>
        </div>
        <form method="POST" action="categories.php" enctype="multipart/form-data" class="space-y-4">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="update_category" value="1">
            <input type="hidden" name="category_id" id="edit_category_id">

            <div>
                <label class="field-label">Category Name (English)</label>
                <input type="text" name="name_en" id="edit_name_en" required class="field-input">
            </div>
            <div>
                <label class="field-label">Category Name (Arabic)</label>
                <input type="text" name="name_ar" id="edit_name_ar" class="field-input">
            </div>

            <div class="p-3 bg-gray-50 border border-gray-200 rounded">
                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" name="show_on_home" id="edit_show_on_home" value="1" class="w-4 h-4 text-black border-gray-300 rounded">
                    <span class="text-xs font-bold text-black uppercase tracking-wider">Show On Homepage</span>
                </label>
            </div>

            <div class="space-y-3">
                <div class="border border-gray-100 p-3 bg-gray-50/50">
                    <label class="field-label">Main Category Image</label>
                    <div id="current_image_preview" class="mb-2"></div>
                    <label class="upload-box">
                        <span>Upload / Replace main image</span>
                        <input type="file" name="image" accept="image/*" class="hidden" onchange="previewImg(this, 'edit_img_preview')">
                    </label>
                    <img id="edit_img_preview" class="hidden w-full h-24 object-contain mt-2 border border-gray-100 bg-white">
                </div>

                <div class="border border-gray-100 p-3 bg-gray-50/50">
                    <label class="field-label">Secondary / Cover Image</label>
                    <div id="current_sec_image_preview" class="mb-2"></div>
                    <label class="upload-box">
                        <span>Upload / Replace secondary image</span>
                        <input type="file" name="secondary_image" accept="image/*" class="hidden" onchange="previewImg(this, 'edit_sec_img_preview')">
                    </label>
                    <img id="edit_sec_img_preview" class="hidden w-full h-24 object-contain mt-2 border border-gray-100 bg-white">
                </div>

                <div class="border border-gray-100 p-3 bg-gray-50/50">
                    <label class="field-label">Third Image</label>
                    <div id="current_third_image_preview" class="mb-2"></div>
                    <label class="upload-box">
                        <span>Upload / Replace third image</span>
                        <input type="file" name="third_image" accept="image/*" class="hidden" onchange="previewImg(this, 'edit_third_img_preview')">
                    </label>
                    <img id="edit_third_img_preview" class="hidden w-full h-24 object-contain mt-2 border border-gray-100 bg-white">
                </div>
            </div>

            <div class="flex items-center justify-end gap-3 pt-2 border-t border-gray-100">
                <button type="button" onclick="closeModal('editModal')"
                        class="px-5 py-2.5 border border-gray-200 text-xs tracking-[1px] font-bold text-gray-600 uppercase hover:border-black hover:text-black transition-all cursor-pointer">
                    Cancel
                </button>
                <button type="submit"
                        class="px-5 py-2.5 bg-black text-white text-xs tracking-[1px] font-bold uppercase hover:bg-gray-800 transition-colors cursor-pointer">
                    Save Changes
                </button>
            </div>
        </form>
    </div>
</div>

<main class="flex-1 flex flex-col h-full overflow-hidden">

<?php if (is_file(__DIR__ . '/../includes/header.php')) { include __DIR__ . '/../includes/header.php'; } ?>

    <div class="flex-1 overflow-y-auto p-6 md:p-10">

        <?php if ($catFlash): ?>
            <div role="status" class="mb-6 px-5 py-4 border text-sm font-bold flex items-start justify-between gap-4 <?= ($catFlash['type'] ?? '') === 'success' ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-red-50 border-red-200 text-red-700' ?>">
                <span><?= e((string)($catFlash['msg'] ?? '')) ?></span>
                <button type="button" onclick="this.parentElement.remove()" class="text-xs font-bold underline shrink-0 cursor-pointer">Close</button>
            </div>
        <?php endif; ?>

        <div class="mb-10 flex flex-col md:flex-row md:items-end justify-between gap-4">
            <div>
                <h2 class="font-display text-4xl font-black text-black mb-1">Categories</h2>
                <p class="text-sm text-gray-500 font-bold">Manage Gray Walls categories, homepage visibility & sort order</p>
            </div>
            <div class="flex items-center gap-3">
                <form id="saveOrderForm" method="POST" action="categories.php" class="hidden">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="save_home_order" value="1">
                    <input type="hidden" name="order_data" id="order_data_input">
                </form>
                <button type="button" id="saveOrderBtn" onclick="submitSortOrder()"
                        class="hidden items-center gap-2 px-5 py-2.5 bg-emerald-600 text-white text-[10px] tracking-[2px] font-bold uppercase hover:bg-emerald-700 transition-colors shadow cursor-pointer">
                    Save New Order
                </button>
                <button type="button" onclick="openModal('addModal')"
                        class="inline-flex items-center gap-2 px-5 py-2.5 bg-black text-white text-[10px] tracking-[2px] font-bold uppercase hover:bg-gray-800 transition-colors self-start md:self-auto cursor-pointer">
                    Add Category
                </button>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-10">
            <div class="bg-white p-6 border border-gray-100">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-[10px] tracking-[1px] text-gray-500 font-bold uppercase">Total Categories</h3>
                </div>
                <p class="font-display text-3xl font-black text-black mb-2"><?= $categoriesCount ?></p>
                <p class="text-xs text-gray-400 font-bold">All Gray Walls categories</p>
            </div>

            <div class="bg-black p-6 border border-black">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-[10px] tracking-[1px] text-gray-400 font-bold uppercase">Slug Count</h3>
                </div>
                <p class="font-display text-3xl font-black text-white mb-2"><?= $categoriesCount ?></p>
                <p class="text-xs text-gray-500 font-bold">Active catalog groups</p>
            </div>

            <div class="bg-white p-6 border border-gray-100">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-[10px] tracking-[1px] text-gray-500 font-bold uppercase">Shown On Homepage</h3>
                </div>
                <p class="font-display text-3xl font-black text-black mb-2"><?= $shownHomeCount ?></p>
                <p class="text-xs text-gray-400 font-bold">Active sections on homepage</p>
            </div>
        </div>

        <div class="bg-white border border-gray-100">
            <div class="p-6 border-b border-gray-100 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <h3 class="font-display text-2xl font-black text-black">Categories List</h3>
                    <span class="inline-block border border-gray-200 px-2 py-0.5 text-[10px] tracking-[1px] font-bold text-gray-500 uppercase">
                        <?= $categoriesCount ?> Categories
                    </span>
                </div>
                <span class="text-xs text-gray-400 font-bold hidden sm:inline-block">
                    Drag rows to reorder categories
                </span>
            </div>

            <div class="overflow-x-auto custom-scrollbar">
                <table class="w-full text-left border-collapse min-w-[750px]">
                    <thead>
                        <tr class="bg-[#fcfcfc] border-b border-gray-100 text-[10px] tracking-[1px] text-gray-500 uppercase">
                            <th class="py-4 px-4 font-bold text-center w-12">Order</th>
                            <th class="py-4 px-6 font-bold">Images</th>
                            <th class="py-4 px-6 font-bold">Category Name</th>
                            <th class="py-4 px-6 font-bold">Slug</th>
                            <th class="py-4 px-6 font-bold">Murals</th>
                            <th class="py-4 px-6 font-bold text-center">Homepage</th>
                            <th class="py-4 px-6 font-bold text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="sortableCategories" class="text-sm">
                        <?php if ($categoriesCount > 0): ?>
                            <?php foreach ($categories as $row): ?>
                            <?php
                                $cid = (int)$row['id'];
                                $rawImg = (string)($row['image'] ?: ($row['fallback_img'] ?? ''));
                                $dispImg = $rawImg !== '' ? gwCatImgSrc($rawImg) : '';
                                if ($dispImg !== '' && strpos($dispImg, 'uploads/') === 0) {
                                    $dispImg = '../../' . $dispImg;
                                }
                            ?>
                            <tr data-id="<?= $cid ?>" class="border-b border-gray-50 hover:bg-[#f6f6f6] transition-colors">
                                <td class="py-4 px-4 text-center drag-handle text-gray-400 hover:text-black">
                                    <svg class="w-5 h-5 mx-auto" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="9" cy="6" r="1"></circle><circle cx="9" cy="12" r="1"></circle><circle cx="9" cy="18" r="1"></circle><circle cx="15" cy="6" r="1"></circle><circle cx="15" cy="12" r="1"></circle><circle cx="15" cy="18" r="1"></circle></svg>
                                </td>

                                <td class="py-4 px-6">
                                    <div class="flex items-center gap-1.5">
                                        <?php if ($dispImg !== ''): ?>
                                            <img src="<?= e($dispImg) ?>" alt="<?= e((string)$row['name_en']) ?>" class="w-10 h-10 object-cover border border-gray-200" onerror="this.onerror=null;this.src='../../assets/wall-art-hires.jpg'">
                                        <?php else: ?>
                                            <div class="w-10 h-10 bg-gray-100 border border-gray-200 flex items-center justify-center text-gray-400 text-[9px] font-bold">None</div>
                                        <?php endif; ?>
                                    </div>
                                </td>

                                <td class="py-4 px-6">
                                    <a href="../../search.php?category=<?= rawurlencode((string)$row['slug']) ?>"
                                       class="font-bold text-black hover:opacity-60 transition-opacity">
                                        <?= e((string)$row['name_en']) ?>
                                    </a>
                                    <?php if (!empty($row['name_ar']) && $row['name_ar'] !== $row['name_en']): ?>
                                        <span class="block text-xs text-gray-400 font-bold"><?= e((string)$row['name_ar']) ?></span>
                                    <?php endif; ?>
                                </td>

                                <td class="py-4 px-6">
                                    <span class="inline-block border border-gray-200 px-2 py-0.5 text-[10px] tracking-[1px] font-bold text-gray-600 uppercase">
                                        <?= e((string)$row['slug']) ?>
                                    </span>
                                </td>

                                <td class="py-4 px-6">
                                    <span class="font-bold text-gray-700">
                                        <?= (int)$row['total_products'] ?>
                                        <span class="text-xs text-gray-400 font-bold">murals</span>
                                    </span>
                                </td>

                                <td class="py-4 px-6 text-center">
                                    <form method="POST" action="categories.php" class="inline-block m-0 p-0">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                        <input type="hidden" name="toggle_home" value="<?= $cid ?>">
                                        <button type="submit" class="px-2.5 py-1 text-[10px] font-black uppercase tracking-[1px] transition-colors border cursor-pointer <?= !empty($row['show_on_home']) ? 'bg-emerald-50 text-emerald-700 border-emerald-200 hover:bg-emerald-100' : 'bg-gray-100 text-gray-400 border-gray-200 hover:bg-gray-200' ?>">
                                            <?= !empty($row['show_on_home']) ? 'Visible' : 'Hidden' ?>
                                        </button>
                                    </form>
                                </td>

                                <td class="py-4 px-6">
                                    <div class="flex items-center justify-center gap-2">
                                        <button type="button"
                                                data-cat='<?= json_encode([
                                                    'id' => $cid,
                                                    'name_en' => (string)$row['name_en'],
                                                    'name_ar' => (string)$row['name_ar'],
                                                    'image' => (string)($row['image'] ?? ''),
                                                    'secondary_image' => (string)($row['secondary_image'] ?? ''),
                                                    'third_image' => (string)($row['third_image'] ?? ''),
                                                    'show_on_home' => !empty($row['show_on_home']) ? 1 : 0,
                                                ], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?>'
                                                onclick="openEditFromBtn(this)"
                                                title="Edit"
                                                class="w-8 h-8 flex items-center justify-center border border-gray-200 text-gray-400 hover:border-black hover:text-black transition-all cursor-pointer">
                                            <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                                        </button>
                                        <form method="POST" action="categories.php" class="inline-block m-0 p-0" onsubmit="return confirm('Are you sure you want to delete this category?');">
                                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="delete_category" value="<?= $cid ?>">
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
                                <td colspan="7" class="py-16 text-center text-gray-400 font-bold text-sm">
                                    No categories registered yet.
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
    function openSidebar()  { if (sidebar) { sidebar.classList.remove('hidden'); sidebar.classList.add('flex','fixed','inset-y-0','left-0','z-50'); } if (overlay) overlay.classList.remove('hidden'); document.body.classList.add('overflow-hidden'); }
    function closeSidebar() { if (sidebar) { sidebar.classList.add('hidden'); sidebar.classList.remove('flex','fixed','inset-y-0','left-0','z-50'); } if (overlay) overlay.classList.add('hidden'); document.body.classList.remove('overflow-hidden'); }
    if (openBtn) openBtn.addEventListener('click', openSidebar);
    if (closeBtn) closeBtn.addEventListener('click', closeSidebar);
    if (overlay) overlay.addEventListener('click', closeSidebar);

    function openModal(id)  { document.getElementById(id).classList.remove('hidden'); }
    function closeModal(id) { document.getElementById(id).classList.add('hidden'); }

    function previewImg(input, targetId) {
        const img = document.getElementById(targetId);
        if (input.files && input.files[0]) {
            const reader = new FileReader();
            reader.onload = function(ev) {
                img.src = ev.target.result;
                img.classList.remove('hidden');
            };
            reader.readAsDataURL(input.files[0]);
        }
    }

    function mediaUrl(val) {
        if (!val) return '';
        if (val.indexOf('http://') === 0 || val.indexOf('https://') === 0 || val.indexOf('/') === 0) return val;
        if (val.indexOf('uploads/') === 0) return '../../' + val;
        return 'https://images.unsplash.com/photo-' + val + '?auto=format&fit=crop&w=400&q=75';
    }

    function openEditFromBtn(btn) {
        var cat = JSON.parse(btn.getAttribute('data-cat') || '{}');
        document.getElementById('edit_category_id').value = cat.id || '';
        document.getElementById('edit_name_en').value = cat.name_en || '';
        document.getElementById('edit_name_ar').value = cat.name_ar || '';
        document.getElementById('edit_show_on_home').checked = (parseInt(cat.show_on_home, 10) === 1);

        document.getElementById('edit_img_preview').classList.add('hidden');
        document.getElementById('edit_sec_img_preview').classList.add('hidden');
        document.getElementById('edit_third_img_preview').classList.add('hidden');

        var prev1 = document.getElementById('current_image_preview');
        var prev2 = document.getElementById('current_sec_image_preview');
        var prev3 = document.getElementById('current_third_image_preview');

        prev1.innerHTML = cat.image
            ? `<div class="flex items-center gap-3"><img src="${mediaUrl(cat.image)}" class="w-14 h-14 object-cover border border-gray-200"><label class="text-xs text-red-500 font-bold flex items-center gap-1 cursor-pointer"><input type="checkbox" name="delete_main_image" value="1" class="rounded"> Remove main image</label></div>`
            : `<span class="text-xs text-gray-400 block mb-1">No main image uploaded</span>`;

        prev2.innerHTML = cat.secondary_image
            ? `<div class="flex items-center gap-3"><img src="${mediaUrl(cat.secondary_image)}" class="w-14 h-14 object-cover border border-amber-400"><label class="text-xs text-red-500 font-bold flex items-center gap-1 cursor-pointer"><input type="checkbox" name="delete_secondary_image" value="1" class="rounded"> Remove secondary image</label></div>`
            : `<span class="text-xs text-gray-400 block mb-1">No secondary image uploaded</span>`;

        prev3.innerHTML = cat.third_image
            ? `<div class="flex items-center gap-3"><img src="${mediaUrl(cat.third_image)}" class="w-14 h-14 object-cover border border-gray-200"><label class="text-xs text-red-500 font-bold flex items-center gap-1 cursor-pointer"><input type="checkbox" name="delete_third_image" value="1" class="rounded"> Remove third image</label></div>`
            : `<span class="text-xs text-gray-400 block mb-1">No third image uploaded</span>`;

        openModal('editModal');
    }

    let sortableInstance = null;
    document.addEventListener('DOMContentLoaded', function () {
        const el = document.getElementById('sortableCategories');
        if (el && typeof Sortable !== 'undefined') {
            sortableInstance = new Sortable(el, {
                handle: '.drag-handle',
                animation: 150,
                ghostClass: 'sortable-ghost',
                onEnd: function () {
                    const saveBtn = document.getElementById('saveOrderBtn');
                    if (saveBtn) {
                        saveBtn.classList.remove('hidden');
                        saveBtn.classList.add('inline-flex');
                    }
                }
            });
        }
    });

    function submitSortOrder() {
        if (!sortableInstance) return;
        const rows = document.querySelectorAll('#sortableCategories tr[data-id]');
        const orderIds = Array.from(rows).map(function(row) { return row.getAttribute('data-id'); });
        document.getElementById('order_data_input').value = JSON.stringify(orderIds);
        document.getElementById('saveOrderForm').submit();
    }
</script>

</body>
</html>