<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/page_access.php';
require_once __DIR__ . '/../includes/csrf_helper.php';
require_once __DIR__ . '/../includes/upload_helper.php';

pommy_require_page_access($pdo, 'manage_banners');

$csrfToken = pommy_csrf_token();
$successMsg = '';
$errorMsg = '';

// AJAX reorder
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reorder') {
    header('Content-Type: application/json; charset=utf-8');
    if (!pommy_verify_csrf_token($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        echo json_encode(['ok' => false]);
        exit;
    }
    $order = $_POST['order'] ?? [];
    if (is_array($order)) {
        $upd = $pdo->prepare('UPDATE home_reels SET sort_order = ? WHERE id = ?');
        foreach (array_values($order) as $idx => $id) {
            $upd->execute([$idx + 1, (int)$id]);
        }
        gwLogActivity($pdo, 'reorder_reels', 'home_reels');
        echo json_encode(['ok' => true]);
        exit;
    }
    echo json_encode(['ok' => false]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    pommy_require_csrf('POST');
    $act = (string)($_POST['action'] ?? '');

    try {
        if ($act === 'save') {
            $id = (int)($_POST['id'] ?? 0);
            $titleEn = trim((string)($_POST['title_en'] ?? ''));
            $titleAr = trim((string)($_POST['title_ar'] ?? ''));
            $descEn = trim((string)($_POST['description_en'] ?? ''));
            $descAr = trim((string)($_POST['description_ar'] ?? ''));
            $handle = trim((string)($_POST['handle_label'] ?? '@graywalls')) ?: '@graywalls';
            $externalUrl = trim((string)($_POST['external_video_url'] ?? ''));
            $productId = (int)($_POST['product_id'] ?? 0) ?: null;
            $ctaTextEn = trim((string)($_POST['cta_text_en'] ?? 'Shop this wallpaper'));
            $ctaTextAr = trim((string)($_POST['cta_text_ar'] ?? 'تسوّق هذا الورق'));
            $ctaUrl = trim((string)($_POST['cta_url'] ?? ''));
            $status = in_array($_POST['status'] ?? '', ['published', 'draft'], true) ? (string)$_POST['status'] : 'published';
            $isActive = isset($_POST['is_active']) ? 1 : 0;
            $sortOrder = max(1, (int)($_POST['sort_order'] ?? 1));

            if ($titleEn === '') {
                throw new RuntimeException('Reel title (English) is required.');
            }

            $videoSrc = trim((string)($_POST['existing_video'] ?? ''));
            $posterSrc = trim((string)($_POST['existing_poster'] ?? ''));

            if (!empty($_FILES['video_file']['name']) && (int)$_FILES['video_file']['error'] === UPLOAD_ERR_OK) {
                $upV = pommy_secure_upload_video($_FILES['video_file'], gwProjectRoot() . '/uploads/reels', 'reel_vid_');
                if ($upV['success']) {
                    $videoSrc = 'uploads/reels/' . $upV['filename'];
                    gwRegisterMedia($pdo, $videoSrc, (string)$_FILES['video_file']['name'], 'video', 'reels');
                } else {
                    throw new RuntimeException((string)$upV['error']);
                }
            }

            if (!empty($_FILES['poster_file']['name']) && (int)$_FILES['poster_file']['error'] === UPLOAD_ERR_OK) {
                $upP = pommy_secure_upload_image($_FILES['poster_file'], gwProjectRoot() . '/uploads/reels', 'reel_thumb_');
                if ($upP['success']) {
                    $posterSrc = 'uploads/reels/' . $upP['filename'];
                    gwRegisterMedia($pdo, $posterSrc, (string)$_FILES['poster_file']['name'], 'image', 'reels');
                } else {
                    throw new RuntimeException((string)$upP['error']);
                }
            }

            if ($id > 0) {
                $stmt = $pdo->prepare('
                    UPDATE home_reels
                    SET handle_label=?, title_en=?, title_ar=?, description_en=?, description_ar=?,
                        poster_src=?, video_src=?, external_video_url=?, product_id=?,
                        cta_text_en=?, cta_text_ar=?, cta_url=?, sort_order=?, is_active=?, status=?
                    WHERE id=?
                ');
                $stmt->execute([
                    $handle, $titleEn, $titleAr ?: $titleEn, $descEn ?: null, $descAr ?: null,
                    $posterSrc, $videoSrc, $externalUrl ?: null, $productId,
                    $ctaTextEn, $ctaTextAr, $ctaUrl ?: null, $sortOrder, $isActive, $status, $id,
                ]);
                gwLogActivity($pdo, 'update_reel', 'home_reels', (string)$id, $titleEn);
                $successMsg = 'Reel updated successfully.';
            } else {
                $stmt = $pdo->prepare('
                    INSERT INTO home_reels (handle_label, title_en, title_ar, description_en, description_ar, poster_src, video_src, external_video_url, product_id, cta_text_en, cta_text_ar, cta_url, sort_order, is_active, status)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ');
                $stmt->execute([
                    $handle, $titleEn, $titleAr ?: $titleEn, $descEn ?: null, $descAr ?: null,
                    $posterSrc, $videoSrc, $externalUrl ?: null, $productId,
                    $ctaTextEn, $ctaTextAr, $ctaUrl ?: null, $sortOrder, $isActive, $status,
                ]);
                gwLogActivity($pdo, 'create_reel', 'home_reels', (string)$pdo->lastInsertId(), $titleEn);
                $successMsg = 'New reel added successfully.';
            }
        } elseif ($act === 'toggle') {
            $id = (int)($_POST['id'] ?? 0);
            $pdo->prepare('UPDATE home_reels SET is_active = IF(is_active=1, 0, 1) WHERE id = ?')->execute([$id]);
            gwLogActivity($pdo, 'toggle_reel', 'home_reels', (string)$id);
            $successMsg = 'Reel status updated.';
        } elseif ($act === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            $pdo->prepare('DELETE FROM home_reels WHERE id = ?')->execute([$id]);
            gwLogActivity($pdo, 'delete_reel', 'home_reels', (string)$id);
            $successMsg = 'Reel deleted.';
        }
    } catch (Throwable $e) {
        $errorMsg = $e->getMessage();
    }
}

$reels = $pdo->query('
    SELECT r.*, p.name_en AS product_name
    FROM home_reels r
    LEFT JOIN products p ON p.id = r.product_id
    ORDER BY r.sort_order ASC, r.id ASC
')->fetchAll(PDO::FETCH_ASSOC);

$products = $pdo->query('SELECT id, name_en, sku FROM products WHERE is_active = 1 ORDER BY name_en ASC')->fetchAll(PDO::FETCH_ASSOC);

$editId = (int)($_GET['edit'] ?? 0);
$editing = null;
foreach ($reels as $r) {
    if ((int)$r['id'] === $editId) {
        $editing = $r;
        break;
    }
}

$page_title = 'Reels Management';
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reels Management — Gray Walls Admin</title>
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
        <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
            <div>
                <p class="text-xs font-bold uppercase tracking-widest text-[#765338]">Homepage Video Gallery</p>
                <h2 class="font-display text-4xl font-black text-black">Reels Management</h2>
                <p class="text-sm text-gray-500 mt-1">Upload vertical installation reels or link external videos. If no active published reels exist, the homepage Reels section hides automatically.</p>
            </div>
        </div>

        <?php if ($successMsg): ?>
            <div class="p-4 bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-bold rounded"><?= e($successMsg) ?></div>
        <?php endif; ?>
        <?php if ($errorMsg): ?>
            <div class="p-4 bg-red-50 border border-red-200 text-red-800 text-sm font-bold rounded"><?= e($errorMsg) ?></div>
        <?php endif; ?>

        <div class="bg-white border border-gray-100 p-6">
            <h3 class="text-base font-black mb-4"><?= $editing ? 'Edit Reel #' . (int)$editing['id'] : 'Add New Reel' ?></h3>
            <form method="POST" enctype="multipart/form-data" class="grid md:grid-cols-3 gap-4">
                <?= pommy_csrf_input() ?>
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?= (int)($editing['id'] ?? 0) ?>">
                <input type="hidden" name="existing_video" value="<?= e((string)($editing['video_src'] ?? '')) ?>">
                <input type="hidden" name="existing_poster" value="<?= e((string)($editing['poster_src'] ?? '')) ?>">

                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">Title (English) *</label>
                    <input type="text" name="title_en" required value="<?= e((string)($editing['title_en'] ?? '')) ?>" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">Title (Arabic)</label>
                    <input type="text" name="title_ar" dir="rtl" value="<?= e((string)($editing['title_ar'] ?? '')) ?>" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">Handle / Account Label</label>
                    <input type="text" name="handle_label" value="<?= e((string)($editing['handle_label'] ?? '@graywalls')) ?>" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm">
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">Upload Video (MP4 / WebM)</label>
                    <input type="file" name="video_file" accept="video/mp4,video/webm,video/quicktime" class="w-full text-xs">
                    <?php if (!empty($editing['video_src'])): ?><p class="text-[11px] text-gray-500 mt-1 truncate">Current: <?= e((string)$editing['video_src']) ?></p><?php endif; ?>
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">Or External Video URL</label>
                    <input type="url" name="external_video_url" value="<?= e((string)($editing['external_video_url'] ?? '')) ?>" placeholder="https://..." class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">Upload Thumbnail Image</label>
                    <input type="file" name="poster_file" accept="image/*" class="w-full text-xs">
                    <?php if (!empty($editing['poster_src'])): ?><p class="text-[11px] text-gray-500 mt-1 truncate">Current: <?= e((string)$editing['poster_src']) ?></p><?php endif; ?>
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">Associated Product</label>
                    <select name="product_id" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm bg-white">
                        <option value="">— None —</option>
                        <?php foreach ($products as $p): ?>
                            <option value="<?= (int)$p['id'] ?>" <?= (int)($editing['product_id'] ?? 0) === (int)$p['id'] ? 'selected' : '' ?>><?= e((string)$p['name_en']) ?> (<?= e((string)$p['sku']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">CTA Text (EN)</label>
                    <input type="text" name="cta_text_en" value="<?= e((string)($editing['cta_text_en'] ?? 'Shop this wallpaper')) ?>" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">Custom CTA URL (optional)</label>
                    <input type="text" name="cta_url" value="<?= e((string)($editing['cta_url'] ?? '')) ?>" placeholder="pages/product.php?slug=..." class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm">
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">Publication Status</label>
                    <select name="status" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm bg-white">
                        <option value="published" <?= ($editing['status'] ?? 'published') === 'published' ? 'selected' : '' ?>>Published</option>
                        <option value="draft" <?= ($editing['status'] ?? '') === 'draft' ? 'selected' : '' ?>>Draft</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">Display Order</label>
                    <input type="number" name="sort_order" min="1" value="<?= (int)($editing['sort_order'] ?? (count($reels) + 1)) ?>" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm">
                </div>
                <div class="flex items-end pb-2">
                    <label class="inline-flex items-center gap-2 text-sm font-bold"><input type="checkbox" name="is_active" <?= !isset($editing) || (int)$editing['is_active'] === 1 ? 'checked' : '' ?>> Active on Homepage</label>
                </div>

                <div class="md:col-span-3 flex justify-end gap-3 pt-3 border-t border-gray-100">
                    <?php if ($editing): ?><a href="reels.php" class="px-5 py-2 border border-gray-300 rounded text-xs font-bold uppercase">Cancel</a><?php endif; ?>
                    <button type="submit" class="px-6 py-2.5 bg-black text-white text-[10px] tracking-[2px] hover:bg-gray-800 transition-colors font-bold uppercase hover:bg-neutral-800 cursor-pointer"><?= $editing ? 'Update Reel' : 'Add Reel' ?></button>
                </div>
            </form>
        </div>

        <div class="bg-white border border-gray-100 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
                <h3 class="font-black text-sm uppercase tracking-wider">All Reels (<?= count($reels) ?>) — Drag to Reorder</h3>
                <span id="reelOrderMsg" class="text-xs font-bold text-emerald-700 hidden">Order saved!</span>
            </div>
            <?php if (!$reels): ?>
                <div class="p-10 text-center text-gray-500 text-sm">No reels added yet. Add your first reel above.</div>
            <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-[#fcfcfc] text-[10px] tracking-[1px] uppercase tracking-wider text-gray-500 border-b">
                        <tr>
                            <th class="px-4 py-3 w-10">Order</th>
                            <th class="px-4 py-3">Preview</th>
                            <th class="px-4 py-3">Title & Product</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="reelsBody" class="divide-y divide-gray-100">
                        <?php foreach ($reels as $r):
                            $vUrl = !empty($r['external_video_url']) ? (string)$r['external_video_url'] : gwVidUrl((string)$r['video_src']);
                        ?>
                        <tr draggable="true" data-id="<?= (int)$r['id'] ?>" class="hover:bg-gray-50 cursor-move">
                            <td class="px-4 py-3 text-gray-400 font-bold"><i class="bi bi-grip-vertical"></i> #<?= (int)$r['sort_order'] ?></td>
                            <td class="px-4 py-3">
                                <img src="<?= e(gwImgUrl((string)$r['poster_src'], 200)) ?>" class="w-12 h-20 object-cover rounded border bg-gray-100" alt="">
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-bold text-black"><?= e((string)$r['title_en']) ?></div>
                                <div class="text-xs text-gray-500"><?= e((string)$r['handle_label']) ?><?php if (!empty($r['product_name'])): ?> · Product: <b><?= e((string)$r['product_name']) ?></b><?php endif; ?></div>
                                <?php if ($vUrl !== ''): ?><div class="text-[11px] text-[#765338] truncate max-w-xs"><?= e($vUrl) ?></div><?php endif; ?>
                            </td>
                            <td class="px-4 py-3 space-x-1">
                                <span class="px-2.5 py-1 rounded-full text-[11px] font-bold <?= ($r['status'] ?? 'published') === 'published' ? 'bg-blue-100 text-blue-800' : 'bg-amber-100 text-amber-800' ?>"><?= e(ucfirst((string)($r['status'] ?? 'published'))) ?></span>
                                <form method="POST" class="inline">
                                    <?= pommy_csrf_input() ?>
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                    <button type="submit" class="px-2.5 py-1 rounded-full text-[11px] font-bold cursor-pointer <?= (int)($r['is_active'] ?? 1) === 1 ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-200 text-gray-600' ?>"><?= (int)($r['is_active'] ?? 1) === 1 ? 'Active' : 'Hidden' ?></button>
                                </form>
                            </td>
                            <td class="px-4 py-3 text-right space-x-2 whitespace-nowrap">
                                <a href="?edit=<?= (int)$r['id'] ?>" class="px-3 py-1.5 bg-gray-100 hover:bg-black hover:text-white rounded text-xs font-bold">Edit</a>
                                <form method="POST" class="inline" onsubmit="return confirm('Delete this reel permanently?')">
                                    <?= pommy_csrf_input() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                    <button type="submit" class="px-3 py-1.5 bg-red-50 text-red-700 hover:bg-red-600 hover:text-white rounded text-xs font-bold cursor-pointer">Delete</button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>
</main>
<script>
(function(){
  var tbody = document.getElementById('reelsBody'), dragged = null;
  if(!tbody) return;
  tbody.addEventListener('dragstart', function(e){ dragged = e.target.closest('tr'); if(dragged) dragged.style.opacity='0.5'; });
  tbody.addEventListener('dragend', function(){ if(dragged) dragged.style.opacity=''; });
  tbody.addEventListener('dragover', function(e){
    e.preventDefault();
    var target = e.target.closest('tr');
    if(target && target !== dragged){
      var rect = target.getBoundingClientRect();
      if(e.clientY - rect.top > rect.height / 2) target.after(dragged); else target.before(dragged);
    }
  });
  tbody.addEventListener('drop', function(e){
    e.preventDefault();
    var fd = new FormData();
    fd.append('action', 'reorder');
    fd.append('csrf_token', <?= json_encode($csrfToken) ?>);
    Array.from(tbody.querySelectorAll('tr')).forEach(function(r){ fd.append('order[]', r.dataset.id); });
    fetch('reels.php', {method:'POST', body:fd}).then(function(r){return r.json()}).then(function(d){
      if(d && d.ok){ var m=document.getElementById('reelOrderMsg'); m.classList.remove('hidden'); setTimeout(function(){m.classList.add('hidden')},2000); }
    });
  });
})();
</script>
</body>
</html>
