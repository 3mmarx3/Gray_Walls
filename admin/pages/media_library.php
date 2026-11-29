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
        if ($act === 'upload' && !empty($_FILES['media_file']['name'])) {
            $ext = strtolower(pathinfo((string)$_FILES['media_file']['name'], PATHINFO_EXTENSION));
            $isVid = in_array($ext, ['mp4', 'webm', 'mov'], true);
            $dir = gwProjectRoot() . '/uploads/media';
            $up = $isVid
                ? pommy_secure_upload_video($_FILES['media_file'], $dir, 'med_vid_')
                : pommy_secure_upload_image($_FILES['media_file'], $dir, 'med_img_');

            if (!$up['success']) {
                throw new RuntimeException((string)$up['error']);
            }
            $rel = 'uploads/media/' . $up['filename'];
            gwRegisterMedia($pdo, $rel, (string)$_FILES['media_file']['name'], $isVid ? 'video' : 'image', 'media');
            gwLogActivity($pdo, 'upload_media', 'media_library', null, $rel);
            $successMsg = 'Media uploaded to library: ' . $rel;
        } elseif ($act === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            $st = $pdo->prepare('SELECT * FROM media_library WHERE id = ? LIMIT 1');
            $st->execute([$id]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $p = (string)$row['file_path'];
                // Check active references before deleting
                $usedCount = 0;
                $checks = [
                    'SELECT COUNT(*) FROM homepage_sections WHERE image_path = ? AND is_deleted = 0',
                    'SELECT COUNT(*) FROM home_reels WHERE poster_src = ? OR video_src = ?',
                    'SELECT COUNT(*) FROM projects WHERE main_image = ?',
                    'SELECT COUNT(*) FROM home_before_after WHERE before_img = ? OR after_img = ?',
                ];
                foreach ($checks as $sql) {
                    $cSt = $pdo->prepare($sql);
                    $params = substr_count($sql, '?') === 2 ? [$p, $p] : [$p];
                    $cSt->execute($params);
                    $usedCount += (int)$cSt->fetchColumn();
                }
                if ($usedCount > 0) {
                    throw new RuntimeException('Cannot delete media currently used by active homepage content (' . $usedCount . ' reference(s)). Update the content first.');
                }
                $full = gwProjectRoot() . '/' . ltrim($p, '/');
                if (is_file($full)) {
                    @unlink($full);
                }
                $pdo->prepare('DELETE FROM media_library WHERE id = ?')->execute([$id]);
                gwLogActivity($pdo, 'delete_media', 'media_library', (string)$id, $p);
                $successMsg = 'Unused media deleted safely.';
            }
        }
    } catch (Throwable $e) {
        $errorMsg = $e->getMessage();
    }
}

$q = trim((string)($_GET['q'] ?? ''));
$typeFilter = in_array($_GET['type'] ?? '', ['image', 'video'], true) ? (string)$_GET['type'] : '';

$sql = 'SELECT * FROM media_library WHERE 1=1';
$params = [];
if ($q !== '') {
    $sql .= ' AND (original_name LIKE ? OR file_path LIKE ?)';
    $params[] = "%{$q}%";
    $params[] = "%{$q}%";
}
if ($typeFilter !== '') {
    $sql .= ' AND media_type = ?';
    $params[] = $typeFilter;
}
$sql .= ' ORDER BY id DESC LIMIT 120';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

$page_title = 'Media Library';
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Media Library — Gray Walls Admin</title>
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
                <p class="text-xs font-bold uppercase tracking-widest text-[#765338]">Centralized Assets</p>
                <h2 class="font-display text-4xl font-black text-black">Media Library</h2>
                <p class="text-sm text-gray-500 mt-1">Upload validated images & videos, copy paths to reuse across CMS sections, and safely delete unused files.</p>
            </div>
            <form method="POST" enctype="multipart/form-data" class="flex items-center gap-2 bg-white border border-gray-200 p-2 rounded-lg">
                <?= pommy_csrf_input() ?>
                <input type="hidden" name="action" value="upload">
                <input type="file" name="media_file" accept="image/*,video/mp4,video/webm,video/quicktime" required class="text-xs">
                <button type="submit" class="px-4 py-2 bg-black text-white text-xs font-bold uppercase hover:bg-gray-800 transition-colors cursor-pointer">Upload</button>
            </form>
        </div>

        <?php if ($successMsg): ?><div class="p-4 bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-bold rounded"><?= e($successMsg) ?></div><?php endif; ?>
        <?php if ($errorMsg): ?><div class="p-4 bg-red-50 border border-red-200 text-red-800 text-sm font-bold rounded"><?= e($errorMsg) ?></div><?php endif; ?>

        <form method="GET" class="flex flex-wrap gap-3 items-center bg-white border border-gray-200 p-4 rounded-lg">
            <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search filename or path..." class="border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm flex-1 min-w-[200px]">
            <select name="type" class="border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm bg-white">
                <option value="">All Media</option>
                <option value="image" <?= $typeFilter === 'image' ? 'selected' : '' ?>>Images</option>
                <option value="video" <?= $typeFilter === 'video' ? 'selected' : '' ?>>Videos</option>
            </select>
            <button type="submit" class="px-5 py-2 bg-black text-white text-xs font-bold uppercase rounded cursor-pointer">Filter</button>
        </form>

        <?php if (!$items): ?>
            <div class="bg-white border border-gray-100 p-12 text-center text-gray-500 text-sm">No media uploaded to the library yet. Upload an image or video above.</div>
        <?php else: ?>
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-4">
            <?php foreach ($items as $m): ?>
            <div class="bg-white border border-gray-100 overflow-hidden flex flex-col">
                <div class="aspect-square bg-gray-100 relative overflow-hidden">
                    <?php if ($m['media_type'] === 'video'): ?>
                        <video src="<?= e(gwUrl((string)$m['file_path'])) ?>" class="w-full h-full object-cover" muted controls></video>
                    <?php else: ?>
                        <img src="<?= e(gwUrl((string)$m['file_path'])) ?>" loading="lazy" class="w-full h-full object-cover" alt="">
                    <?php endif; ?>
                </div>
                <div class="p-3 text-xs space-y-1.5">
                    <div class="font-bold truncate" title="<?= e((string)$m['original_name']) ?>"><?= e((string)$m['original_name']) ?></div>
                    <div class="text-[11px] text-gray-500"><?= round(((int)$m['file_size']) / 1024, 1) ?> KB<?php if ($m['width']): ?> · <?= (int)$m['width'] ?>×<?= (int)$m['height'] ?><?php endif; ?></div>
                    <div class="flex items-center justify-between pt-2 border-t border-gray-100">
                        <button type="button" onclick="navigator.clipboard.writeText(<?= json_encode((string)$m['file_path']) ?>);this.textContent='Copied!'" class="text-[#765338] font-bold hover:underline cursor-pointer">Copy Path</button>
                        <form method="POST" onsubmit="return confirm('Delete this media file?')">
                            <?= pommy_csrf_input() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                            <button type="submit" class="text-red-600 font-bold hover:underline cursor-pointer">Delete</button>
                        </form>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</main>
</body>
</html>
