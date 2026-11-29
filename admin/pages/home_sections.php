<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/page_access.php';
require_once __DIR__ . '/../includes/csrf_helper.php';
require_once __DIR__ . '/../includes/upload_helper.php';

pommy_require_page_access($pdo, 'manage_banners');

$csrfToken = pommy_csrf_token();
$successMsg = '';
$errorMsg = '';

// AJAX drag-and-drop reorder
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reorder') {
    header('Content-Type: application/json; charset=utf-8');
    if (!pommy_verify_csrf_token($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Invalid CSRF token']);
        exit;
    }
    $order = $_POST['order'] ?? [];
    if (is_array($order)) {
        $upd = $pdo->prepare('UPDATE homepage_sections SET display_order = ? WHERE id = ?');
        foreach (array_values($order) as $idx => $id) {
            $upd->execute([$idx + 1, (int)$id]);
        }
        gwLogActivity($pdo, 'reorder_sections', 'homepage_sections', null, 'Updated homepage section order');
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
        if ($act === 'toggle') {
            $id = (int)($_POST['id'] ?? 0);
            $field = in_array($_POST['field'] ?? '', ['is_enabled', 'show_desktop', 'show_mobile'], true) ? (string)$_POST['field'] : 'is_enabled';
            $pdo->prepare("UPDATE homepage_sections SET {$field} = IF({$field}=1, 0, 1) WHERE id = ?")->execute([$id]);
            gwLogActivity($pdo, 'toggle_section_' . $field, 'homepage_sections', (string)$id);
            $successMsg = 'Section visibility updated.';
        } elseif ($act === 'soft_delete') {
            $id = (int)($_POST['id'] ?? 0);
            $pdo->prepare('UPDATE homepage_sections SET is_deleted = 1, is_enabled = 0 WHERE id = ?')->execute([$id]);
            gwLogActivity($pdo, 'delete_section', 'homepage_sections', (string)$id);
            $successMsg = 'Section archived. You can restore it anytime below.';
        } elseif ($act === 'restore') {
            $id = (int)($_POST['id'] ?? 0);
            $pdo->prepare('UPDATE homepage_sections SET is_deleted = 0 WHERE id = ?')->execute([$id]);
            gwLogActivity($pdo, 'restore_section', 'homepage_sections', (string)$id);
            $successMsg = 'Section restored.';
        } elseif ($act === 'save_section') {
            $id = (int)($_POST['id'] ?? 0);
            $titleEn = trim((string)($_POST['title_en'] ?? ''));
            $titleAr = trim((string)($_POST['title_ar'] ?? ''));
            $eyebrowEn = trim((string)($_POST['eyebrow_en'] ?? ''));
            $eyebrowAr = trim((string)($_POST['eyebrow_ar'] ?? ''));
            $subEn = trim((string)($_POST['subtitle_en'] ?? ''));
            $subAr = trim((string)($_POST['subtitle_ar'] ?? ''));
            $ctaEn = trim((string)($_POST['cta_text_en'] ?? ''));
            $ctaAr = trim((string)($_POST['cta_text_ar'] ?? ''));
            $ctaUrl = trim((string)($_POST['cta_url'] ?? ''));
            $bgColor = trim((string)($_POST['bg_color'] ?? ''));
            $imagePath = trim((string)($_POST['existing_image'] ?? ''));
            $isEnabled = isset($_POST['is_enabled']) ? 1 : 0;
            $showDesktop = isset($_POST['show_desktop']) ? 1 : 0;
            $showMobile = isset($_POST['show_mobile']) ? 1 : 0;

            if (!empty($_FILES['section_image']['name']) && (int)$_FILES['section_image']['error'] === UPLOAD_ERR_OK) {
                $up = pommy_secure_upload_image($_FILES['section_image'], gwProjectRoot() . '/uploads/banners', 'sec_');
                if ($up['success']) {
                    $imagePath = 'uploads/banners/' . $up['filename'];
                    gwRegisterMedia($pdo, $imagePath, (string)$_FILES['section_image']['name'], 'image', 'banners');
                } else {
                    throw new RuntimeException((string)$up['error']);
                }
            }

            $stmt = $pdo->prepare('
                UPDATE homepage_sections
                SET title_en = ?, title_ar = ?, eyebrow_en = ?, eyebrow_ar = ?, subtitle_en = ?, subtitle_ar = ?,
                    image_path = ?, bg_color = ?, cta_text_en = ?, cta_text_ar = ?, cta_url = ?,
                    is_enabled = ?, show_desktop = ?, show_mobile = ?
                WHERE id = ?
            ');
            $stmt->execute([
                $titleEn, $titleAr, $eyebrowEn, $eyebrowAr, $subEn, $subAr,
                $imagePath !== '' ? $imagePath : null, $bgColor !== '' ? $bgColor : null,
                $ctaEn !== '' ? $ctaEn : null, $ctaAr !== '' ? $ctaAr : null, $ctaUrl !== '' ? $ctaUrl : null,
                $isEnabled, $showDesktop, $showMobile, $id,
            ]);
            gwLogActivity($pdo, 'update_section', 'homepage_sections', (string)$id, $titleEn);
            $successMsg = 'Homepage section saved successfully.';
        }
    } catch (Throwable $e) {
        $errorMsg = $e->getMessage();
    }
}

$activeSections = $pdo->query('SELECT * FROM homepage_sections WHERE is_deleted = 0 ORDER BY display_order ASC, id ASC')->fetchAll(PDO::FETCH_ASSOC);
$deletedSections = $pdo->query('SELECT * FROM homepage_sections WHERE is_deleted = 1 ORDER BY updated_at DESC')->fetchAll(PDO::FETCH_ASSOC);
$editId = (int)($_GET['edit'] ?? 0);
$editingSection = null;
foreach ($activeSections as $s) {
    if ((int)$s['id'] === $editId) {
        $editingSection = $s;
        break;
    }
}

$page_title = 'Homepage Sections';
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Homepage Sections — Gray Walls Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="icon" href="../../logo/gray-walls-G-charcoal.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <script>tailwind.config={theme:{extend:{fontFamily:{display:['Cairo','sans-serif'],body:['Cairo','sans-serif']}}}}</script>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800;900&display=swap" rel="stylesheet">
    <style>body{font-family:'Cairo',sans-serif}.drag-over{border-color:#765338!important;background:#FAF7F2!important}</style>
</head>
<body class="bg-[#f5f3ef] text-black overflow-hidden flex h-screen">
<?php include __DIR__ . '/../includes/aside.php'; ?>
<div id="sidebarOverlay" class="hidden fixed inset-0 bg-black/60 z-40 md:hidden"></div>

<main class="flex-1 flex flex-col h-full overflow-hidden">
    <?php include __DIR__ . '/../includes/header.php'; ?>
    <div class="flex-1 overflow-y-auto p-6 md:p-10 space-y-6">
        <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
            <div>
                <p class="text-xs font-bold uppercase tracking-widest text-[#765338]">Dynamic Homepage CMS</p>
                <h2 class="font-display text-4xl font-black text-black text-black">Homepage Sections Manager</h2>
                <p class="text-sm text-gray-500 mt-1">Drag rows to reorder, toggle desktop/mobile visibility, or edit titles, images, and CTAs. Disabled sections are never rendered publicly.</p>
            </div>
            <a href="../../index.php" target="_blank" class="inline-flex items-center gap-2 px-5 py-2.5 bg-black text-white text-xs font-bold uppercase tracking-wider hover:bg-gray-800 transition-colors">
                <i class="bi bi-eye"></i> Preview Live Homepage
            </a>
        </div>

        <?php if ($successMsg): ?>
            <div class="p-4 bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-bold rounded flex items-center gap-2"><i class="bi bi-check-circle-fill"></i> <?= e($successMsg) ?></div>
        <?php endif; ?>
        <?php if ($errorMsg): ?>
            <div class="p-4 bg-red-50 border border-red-200 text-red-800 text-sm font-bold rounded flex items-center gap-2"><i class="bi bi-exclamation-triangle-fill"></i> <?= e($errorMsg) ?></div>
        <?php endif; ?>

        <?php if ($editingSection): ?>
        <div class="bg-white border border-gray-100 p-6">
            <div class="flex items-center justify-between mb-5 pb-3 border-b border-gray-100">
                <h3 class="text-lg font-black">Edit Section: <span class="text-[#765338]"><?= e((string)$editingSection['section_key']) ?></span></h3>
                <a href="home_sections.php" class="text-xs font-bold text-gray-500 hover:text-black">Cancel</a>
            </div>
            <form method="POST" enctype="multipart/form-data" class="grid md:grid-cols-2 gap-4">
                <?= pommy_csrf_input() ?>
                <input type="hidden" name="action" value="save_section">
                <input type="hidden" name="id" value="<?= (int)$editingSection['id'] ?>">
                <input type="hidden" name="existing_image" value="<?= e((string)($editingSection['image_path'] ?? '')) ?>">

                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">Title (English)</label>
                    <input type="text" name="title_en" value="<?= e((string)$editingSection['title_en']) ?>" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">Title (Arabic)</label>
                    <input type="text" name="title_ar" dir="rtl" value="<?= e((string)$editingSection['title_ar']) ?>" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">Eyebrow / Pill (English)</label>
                    <input type="text" name="eyebrow_en" value="<?= e((string)($editingSection['eyebrow_en'] ?? '')) ?>" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">Eyebrow / Pill (Arabic)</label>
                    <input type="text" name="eyebrow_ar" dir="rtl" value="<?= e((string)($editingSection['eyebrow_ar'] ?? '')) ?>" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">Description / Subtitle (English)</label>
                    <textarea name="subtitle_en" rows="2" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm"><?= e((string)($editingSection['subtitle_en'] ?? '')) ?></textarea>
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">Description / Subtitle (Arabic)</label>
                    <textarea name="subtitle_ar" dir="rtl" rows="2" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm"><?= e((string)($editingSection['subtitle_ar'] ?? '')) ?></textarea>
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">CTA Label (English)</label>
                    <input type="text" name="cta_text_en" value="<?= e((string)($editingSection['cta_text_en'] ?? '')) ?>" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">CTA Label (Arabic)</label>
                    <input type="text" name="cta_text_ar" dir="rtl" value="<?= e((string)($editingSection['cta_text_ar'] ?? '')) ?>" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">CTA URL</label>
                    <input type="text" name="cta_url" value="<?= e((string)($editingSection['cta_url'] ?? '')) ?>" placeholder="pages/customize.php" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">Background Color (optional CSS hex)</label>
                    <input type="text" name="bg_color" value="<?= e((string)($editingSection['bg_color'] ?? '')) ?>" placeholder="#F4F0E9" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm">
                </div>
                <div class="md:col-span-2">
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1">Section Background / Hero Image</label>
                    <div class="flex items-center gap-4">
                        <?php if (!empty($editingSection['image_path'])): ?>
                            <img src="<?= e(gwImgUrl((string)$editingSection['image_path'], 300)) ?>" class="w-24 h-16 object-cover rounded border">
                        <?php endif; ?>
                        <input type="file" name="section_image" accept="image/*" class="text-sm">
                    </div>
                </div>
                <div class="md:col-span-2 flex flex-wrap items-center gap-6 pt-2">
                    <label class="inline-flex items-center gap-2 text-sm font-bold"><input type="checkbox" name="is_enabled" <?= (int)$editingSection['is_enabled'] === 1 ? 'checked' : '' ?>> Enabled on Homepage</label>
                    <label class="inline-flex items-center gap-2 text-sm font-bold"><input type="checkbox" name="show_desktop" <?= (int)$editingSection['show_desktop'] === 1 ? 'checked' : '' ?>> Show on Desktop</label>
                    <label class="inline-flex items-center gap-2 text-sm font-bold"><input type="checkbox" name="show_mobile" <?= (int)$editingSection['show_mobile'] === 1 ? 'checked' : '' ?>> Show on Mobile</label>
                </div>
                <div class="md:col-span-2 flex justify-end gap-3 pt-3 border-t border-gray-100">
                    <a href="home_sections.php" class="px-5 py-2.5 border border-gray-300 rounded text-xs font-bold uppercase">Cancel</a>
                    <button type="submit" class="px-6 py-2.5 bg-black text-white text-[10px] tracking-[2px] hover:bg-gray-800 transition-colors font-bold uppercase hover:bg-neutral-800 cursor-pointer">Save Section Changes</button>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <div class="bg-white border border-gray-100 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between">
                <h3 class="font-black text-sm uppercase tracking-wider">Active & Configured Sections (<?= count($activeSections) ?>)</h3>
                <span id="orderStatus" class="text-xs font-bold text-emerald-700 hidden">Order saved!</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-[#fcfcfc] text-[10px] tracking-[1px] uppercase tracking-wider text-gray-500 border-b">
                        <tr>
                            <th class="px-4 py-3 w-10">Order</th>
                            <th class="px-4 py-3">Section</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Devices</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="sectionsList" class="divide-y divide-gray-100">
                        <?php foreach ($activeSections as $sec): ?>
                        <tr draggable="true" data-id="<?= (int)$sec['id'] ?>" class="hover:bg-gray-50 transition-colors cursor-move">
                            <td class="px-4 py-3 text-gray-400 font-bold"><i class="bi bi-grip-vertical"></i> #<?= (int)$sec['display_order'] ?></td>
                            <td class="px-4 py-3">
                                <div class="font-bold text-black"><?= e((string)$sec['title_en']) ?></div>
                                <div class="text-xs text-gray-500 font-mono"><?= e((string)$sec['section_key']) ?><?php if (!empty($sec['title_ar'])): ?> · <?= e((string)$sec['title_ar']) ?><?php endif; ?></div>
                            </td>
                            <td class="px-4 py-3">
                                <form method="POST" class="inline">
                                    <?= pommy_csrf_input() ?>
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="id" value="<?= (int)$sec['id'] ?>">
                                    <input type="hidden" name="field" value="is_enabled">
                                    <button type="submit" class="px-3 py-1 rounded-full text-xs font-bold cursor-pointer <?= (int)$sec['is_enabled'] === 1 ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-200 text-gray-600' ?>">
                                        <?= (int)$sec['is_enabled'] === 1 ? 'Enabled' : 'Disabled' ?>
                                    </button>
                                </form>
                            </td>
                            <td class="px-4 py-3 text-xs space-x-2">
                                <form method="POST" class="inline">
                                    <?= pommy_csrf_input() ?>
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="id" value="<?= (int)$sec['id'] ?>">
                                    <input type="hidden" name="field" value="show_desktop">
                                    <button type="submit" class="px-2 py-0.5 rounded border cursor-pointer <?= (int)$sec['show_desktop'] === 1 ? 'border-black bg-black text-white' : 'border-gray-300 text-gray-400' ?>"><i class="bi bi-laptop"></i></button>
                                </form>
                                <form method="POST" class="inline">
                                    <?= pommy_csrf_input() ?>
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="id" value="<?= (int)$sec['id'] ?>">
                                    <input type="hidden" name="field" value="show_mobile">
                                    <button type="submit" class="px-2 py-0.5 rounded border cursor-pointer <?= (int)$sec['show_mobile'] === 1 ? 'border-black bg-black text-white' : 'border-gray-300 text-gray-400' ?>"><i class="bi bi-phone"></i></button>
                                </form>
                            </td>
                            <td class="px-4 py-3 text-right space-x-2 whitespace-nowrap">
                                <a href="?edit=<?= (int)$sec['id'] ?>" class="px-3 py-1.5 bg-gray-100 hover:bg-black hover:text-white rounded text-xs font-bold transition-colors">Edit</a>
                                <form method="POST" class="inline" onsubmit="return confirm('Archive this section from the homepage?')">
                                    <?= pommy_csrf_input() ?>
                                    <input type="hidden" name="action" value="soft_delete">
                                    <input type="hidden" name="id" value="<?= (int)$sec['id'] ?>">
                                    <button type="submit" class="px-3 py-1.5 bg-red-50 text-red-700 hover:bg-red-600 hover:text-white rounded text-xs font-bold cursor-pointer">Archive</button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <?php if ($deletedSections): ?>
        <div class="bg-white border border-gray-100 p-5">
            <h3 class="font-black text-xs uppercase tracking-wider text-gray-500 mb-3">Archived / Disabled Sections</h3>
            <div class="space-y-2">
                <?php foreach ($deletedSections as $ds): ?>
                <div class="flex items-center justify-between p-3 bg-gray-50 rounded">
                    <div>
                        <span class="font-bold text-sm"><?= e((string)$ds['title_en']) ?></span>
                        <span class="text-xs text-gray-500 ml-2 font-mono"><?= e((string)$ds['section_key']) ?></span>
                    </div>
                    <form method="POST">
                        <?= pommy_csrf_input() ?>
                        <input type="hidden" name="action" value="restore">
                        <input type="hidden" name="id" value="<?= (int)$ds['id'] ?>">
                        <button type="submit" class="px-3 py-1.5 bg-black text-white text-[10px] tracking-[2px] hover:bg-gray-800 transition-colors font-bold cursor-pointer">Restore</button>
                    </form>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
</main>
<script>
(function(){
  var tbody = document.getElementById('sectionsList'), dragged = null;
  if(!tbody) return;
  tbody.addEventListener('dragstart', function(e){
    dragged = e.target.closest('tr');
    if(dragged) dragged.style.opacity = '0.5';
  });
  tbody.addEventListener('dragend', function(){
    if(dragged) dragged.style.opacity = '';
    tbody.querySelectorAll('tr').forEach(function(r){ r.classList.remove('drag-over'); });
  });
  tbody.addEventListener('dragover', function(e){
    e.preventDefault();
    var target = e.target.closest('tr');
    if(target && target !== dragged){
      var rect = target.getBoundingClientRect();
      if(e.clientY - rect.top > rect.height / 2) target.after(dragged);
      else target.before(dragged);
    }
  });
  tbody.addEventListener('drop', function(e){
    e.preventDefault();
    var ids = Array.from(tbody.querySelectorAll('tr')).map(function(r){ return r.dataset.id; });
    var fd = new FormData();
    fd.append('action', 'reorder');
    fd.append('csrf_token', <?= json_encode($csrfToken) ?>);
    ids.forEach(function(id){ fd.append('order[]', id); });
    fetch('home_sections.php', {method:'POST', body:fd})
      .then(function(r){ return r.json(); })
      .then(function(d){
        if(d && d.ok){
          var st = document.getElementById('orderStatus');
          st.classList.remove('hidden');
          setTimeout(function(){ st.classList.add('hidden'); }, 2000);
        }
      });
  });
})();
</script>
</body>
</html>
