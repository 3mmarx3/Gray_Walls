<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/page_access.php';
require_once __DIR__ . '/../includes/csrf_helper.php';
require_once __DIR__ . '/../../includes/components/announcement-bar.php';

pommy_require_page_access($pdo, 'manage_top_bar');

$successMsg = '';
$errorMsg = '';
$timezones = ['Africa/Cairo', 'Asia/Riyadh', 'Asia/Dubai', 'UTC', 'Europe/London'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    pommy_require_csrf('POST');
    $act = (string)($_POST['action'] ?? '');

    try {
        if ($act === 'save') {
            $id = (int)($_POST['id'] ?? 0);
            $title = trim((string)($_POST['title'] ?? ''));
            $textEn = trim((string)($_POST['text_en'] ?? ''));
            $textAr = trim((string)($_POST['text_ar'] ?? ''));
            $ctaLabelEn = trim((string)($_POST['cta_label_en'] ?? ''));
            $ctaLabelAr = trim((string)($_POST['cta_label_ar'] ?? ''));
            $ctaUrl = trim((string)($_POST['cta_url'] ?? ''));
            $promoCode = strtoupper(trim((string)($_POST['promo_code'] ?? '')));
            $bgColor = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($_POST['bg_color'] ?? '')) ? (string)$_POST['bg_color'] : '#765338';
            $textColor = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($_POST['text_color'] ?? '')) ? (string)$_POST['text_color'] : '#F4F0E9';
            $priority = (int)($_POST['priority'] ?? 10);
            $tz = in_array($_POST['timezone'] ?? '', $timezones, true) ? (string)$_POST['timezone'] : 'Africa/Cairo';
            $status = in_array($_POST['status'] ?? '', ['active', 'draft'], true) ? (string)$_POST['status'] : 'active';
            $isEnabled = isset($_POST['is_enabled']) ? 1 : 0;

            $startDate = trim((string)($_POST['start_date'] ?? ''));
            $startTime = trim((string)($_POST['start_time'] ?? '00:00')) ?: '00:00';
            $endDate = trim((string)($_POST['end_date'] ?? ''));
            $endTime = trim((string)($_POST['end_time'] ?? '23:59')) ?: '23:59';

            $startAt = $startDate !== '' ? ($startDate . ' ' . $startTime . ':00') : null;
            $endAt = $endDate !== '' ? ($endDate . ' ' . $endTime . ':59') : null;

            if ($textEn === '') {
                throw new RuntimeException('Announcement text (English) is required.');
            }
            if ($startAt !== null && $endAt !== null) {
                $tzObj = new DateTimeZone($tz);
                if (new DateTimeImmutable($endAt, $tzObj) < new DateTimeImmutable($startAt, $tzObj)) {
                    throw new RuntimeException('End date/time must be after start date/time.');
                }
            }

            if ($id > 0) {
                $stmt = $pdo->prepare('
                    UPDATE announcements
                    SET title=?, text_en=?, text_ar=?, cta_label_en=?, cta_label_ar=?, cta_url=?, promo_code=?,
                        bg_color=?, text_color=?, priority=?, start_at=?, end_at=?, timezone=?, status=?, is_enabled=?
                    WHERE id=?
                ');
                $stmt->execute([
                    $title ?: null, $textEn, $textAr ?: $textEn, $ctaLabelEn ?: null, $ctaLabelAr ?: null,
                    $ctaUrl ?: null, $promoCode ?: null, $bgColor, $textColor, $priority,
                    $startAt, $endAt, $tz, $status, $isEnabled, $id,
                ]);
                gwLogActivity($pdo, 'update_announcement', 'announcements', (string)$id, $title ?: $textEn);
                $successMsg = 'Announcement updated successfully.';
            } else {
                $stmt = $pdo->prepare('
                    INSERT INTO announcements (title, text_en, text_ar, cta_label_en, cta_label_ar, cta_url, promo_code, bg_color, text_color, priority, start_at, end_at, timezone, status, is_enabled)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ');
                $stmt->execute([
                    $title ?: null, $textEn, $textAr ?: $textEn, $ctaLabelEn ?: null, $ctaLabelAr ?: null,
                    $ctaUrl ?: null, $promoCode ?: null, $bgColor, $textColor, $priority,
                    $startAt, $endAt, $tz, $status, $isEnabled,
                ]);
                gwLogActivity($pdo, 'create_announcement', 'announcements', (string)$pdo->lastInsertId(), $title ?: $textEn);
                $successMsg = 'Announcement created successfully.';
            }
        } elseif ($act === 'toggle') {
            $id = (int)($_POST['id'] ?? 0);
            $pdo->prepare('UPDATE announcements SET is_enabled = IF(is_enabled=1, 0, 1) WHERE id = ?')->execute([$id]);
            gwLogActivity($pdo, 'toggle_announcement', 'announcements', (string)$id);
            $successMsg = 'Announcement activation updated.';
        } elseif ($act === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            $pdo->prepare('DELETE FROM announcements WHERE id = ?')->execute([$id]);
            gwLogActivity($pdo, 'delete_announcement', 'announcements', (string)$id);
            $successMsg = 'Announcement deleted.';
        }
    } catch (Throwable $e) {
        $errorMsg = $e->getMessage();
    }
}

$announcements = $pdo->query('SELECT * FROM announcements ORDER BY priority DESC, id DESC')->fetchAll(PDO::FETCH_ASSOC);
$liveActive = gwGetActiveAnnouncement($pdo);

$editId = (int)($_GET['edit'] ?? 0);
$editing = null;
foreach ($announcements as $a) {
    if ((int)$a['id'] === $editId) {
        $editing = $a;
        break;
    }
}

$counts = ['active' => 0, 'scheduled' => 0, 'expired' => 0, 'draft' => 0, 'disabled' => 0];
foreach ($announcements as $a) {
    $st = gwComputeAnnouncementState($a);
    $counts[$st] = ($counts[$st] ?? 0) + 1;
}

$page_title = 'Announcement Bar';
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Announcement Bar — Gray Walls Admin</title>
    <link rel="icon" href="../../logo/gray-walls-G-charcoal.png">
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <script>tailwind.config={theme:{extend:{fontFamily:{display:['Cairo','sans-serif'],body:['Cairo','sans-serif']}}}}</script>
    <style>body{font-family:'Cairo',sans-serif}</style>
</head>
<body class="bg-[#f5f3ef] text-black overflow-hidden flex h-screen">
<?php include __DIR__ . '/../includes/aside.php'; ?>
<div id="sidebarOverlay" class="hidden fixed inset-0 bg-black/60 z-40 md:hidden"></div>

<main class="flex-1 flex flex-col h-full overflow-hidden">
    <?php include __DIR__ . '/../includes/header.php'; ?>
    <div class="flex-1 overflow-y-auto p-6 md:p-10 space-y-8">
        <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
            <div>
                <h2 class="font-display text-4xl font-black text-black mb-1">Promotional Announcement Bar</h2>
                <p class="text-sm text-gray-500 font-bold">Schedule bilingual announcements above the storefront navbar. Highest-priority active announcement displays automatically.</p>
            </div>
            <a href="../../index.php" target="_blank" class="inline-flex items-center gap-2 px-5 py-2.5 bg-white border border-gray-200 text-black text-[10px] tracking-[2px] font-bold uppercase hover:border-black transition-colors">
                Preview Storefront
            </a>
        </div>

        <?php if ($successMsg): ?>
            <div class="p-4 bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-bold"><?= e($successMsg) ?></div>
        <?php endif; ?>
        <?php if ($errorMsg): ?>
            <div class="p-4 bg-red-50 border border-red-200 text-red-800 text-sm font-bold"><?= e($errorMsg) ?></div>
        <?php endif; ?>

        <!-- Live Storefront Bar Preview -->
        <div class="bg-white border border-gray-100 p-6">
            <div class="text-[10px] tracking-[2px] font-bold uppercase text-gray-400 mb-3">Currently Live Above Storefront Navbar</div>
            <?php if ($liveActive): ?>
                <div class="text-center text-[11px] tracking-[.18em] uppercase py-2.5 px-4" style="background:<?= e((string)$liveActive['bg_color']) ?>;color:<?= e((string)$liveActive['text_color']) ?>">
                    <span><?= e((string)$liveActive['text_en']) ?></span>
                    <?php if (!empty($liveActive['promo_code'])): ?>
                        <span class="ml-2 px-2 py-0.5 border border-current/40 text-[10px] font-bold"><?= e((string)$liveActive['promo_code']) ?></span>
                    <?php endif; ?>
                    <?php if (!empty($liveActive['cta_label_en']) && !empty($liveActive['cta_url'])): ?>
                        <span class="ml-2 underline font-bold"><?= e((string)$liveActive['cta_label_en']) ?> →</span>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="p-4 bg-[#f9f9f9] border border-dashed border-gray-300 text-xs text-gray-500 font-bold text-center">No announcement currently active (bar is hidden on storefront with zero empty space).</div>
            <?php endif; ?>
        </div>

        <!-- KPI Summary Cards -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-6">
            <div class="bg-black p-6 border border-black text-white">
                <div class="text-[10px] tracking-[1px] text-gray-400 font-bold uppercase mb-2">Active Now</div>
                <div class="font-display text-3xl font-black"><?= $counts['active'] ?></div>
            </div>
            <div class="bg-white p-6 border border-gray-100">
                <div class="text-[10px] tracking-[1px] text-gray-500 font-bold uppercase mb-2">Scheduled (Future)</div>
                <div class="font-display text-3xl font-black text-blue-700"><?= $counts['scheduled'] ?></div>
            </div>
            <div class="bg-white p-6 border border-gray-100">
                <div class="text-[10px] tracking-[1px] text-gray-500 font-bold uppercase mb-2">Expired</div>
                <div class="font-display text-3xl font-black text-gray-500"><?= $counts['expired'] ?></div>
            </div>
            <div class="bg-white p-6 border border-gray-100">
                <div class="text-[10px] tracking-[1px] text-gray-500 font-bold uppercase mb-2">Draft / Disabled</div>
                <div class="font-display text-3xl font-black text-amber-700"><?= $counts['draft'] + $counts['disabled'] ?></div>
            </div>
        </div>

        <!-- Create / Edit Form -->
        <?php
            $eStartDate = !empty($editing['start_at']) ? substr((string)$editing['start_at'], 0, 10) : '';
            $eStartTime = !empty($editing['start_at']) ? substr((string)$editing['start_at'], 11, 5) : '09:00';
            $eEndDate = !empty($editing['end_at']) ? substr((string)$editing['end_at'], 0, 10) : '';
            $eEndTime = !empty($editing['end_at']) ? substr((string)$editing['end_at'], 11, 5) : '23:59';
        ?>
        <div class="bg-white border border-gray-100 p-6">
            <h3 class="font-display text-2xl font-black text-black mb-5"><?= $editing ? 'Edit Announcement #' . (int)$editing['id'] : 'Create New Announcement' ?></h3>
            <form method="POST" class="grid md:grid-cols-3 gap-4">
                <?= pommy_csrf_input() ?>
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?= (int)($editing['id'] ?? 0) ?>">

                <div>
                    <label class="block text-[10px] tracking-[1px] font-bold uppercase text-gray-500 mb-1.5">Internal Promo Title</label>
                    <input type="text" name="title" value="<?= e((string)($editing['title'] ?? '')) ?>" placeholder="Winter 25% Sale" class="w-full h-11 border border-gray-200 bg-[#f9f9f9] px-3 text-sm font-bold outline-none focus:border-black focus:bg-white">
                </div>
                <div>
                    <label class="block text-[10px] tracking-[1px] font-bold uppercase text-gray-500 mb-1.5">Promo Code (Optional)</label>
                    <input type="text" name="promo_code" value="<?= e((string)($editing['promo_code'] ?? '')) ?>" placeholder="GRAY25" class="w-full h-11 border border-gray-200 bg-[#f9f9f9] px-3 text-sm font-bold font-mono outline-none focus:border-black focus:bg-white">
                </div>
                <div>
                    <label class="block text-[10px] tracking-[1px] font-bold uppercase text-gray-500 mb-1.5">Priority (Higher Wins)</label>
                    <input type="number" name="priority" value="<?= (int)($editing['priority'] ?? 10) ?>" class="w-full h-11 border border-gray-200 bg-[#f9f9f9] px-3 text-sm font-bold outline-none focus:border-black focus:bg-white">
                </div>

                <div class="md:col-span-3 grid md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-[10px] tracking-[1px] font-bold uppercase text-gray-500 mb-1.5">Announcement Text (English) *</label>
                        <input type="text" name="text_en" required value="<?= e((string)($editing['text_en'] ?? '')) ?>" placeholder="Delivery across Egypt · 25% off selected wall murals" class="w-full h-11 border border-gray-200 bg-[#f9f9f9] px-3 text-sm font-bold outline-none focus:border-black focus:bg-white">
                    </div>
                    <div>
                        <label class="block text-[10px] tracking-[1px] font-bold uppercase text-gray-500 mb-1.5">Announcement Text (Arabic)</label>
                        <input type="text" name="text_ar" dir="rtl" value="<?= e((string)($editing['text_ar'] ?? '')) ?>" placeholder="شحن لكل مصر · خصم ٢٥٪ على التصاميم المختارة" class="w-full h-11 border border-gray-200 bg-[#f9f9f9] px-3 text-sm font-bold outline-none focus:border-black focus:bg-white">
                    </div>
                </div>

                <div>
                    <label class="block text-[10px] tracking-[1px] font-bold uppercase text-gray-500 mb-1.5">CTA Label (English, Optional)</label>
                    <input type="text" name="cta_label_en" value="<?= e((string)($editing['cta_label_en'] ?? '')) ?>" placeholder="Shop Now" class="w-full h-11 border border-gray-200 bg-[#f9f9f9] px-3 text-sm font-bold outline-none focus:border-black focus:bg-white">
                </div>
                <div>
                    <label class="block text-[10px] tracking-[1px] font-bold uppercase text-gray-500 mb-1.5">CTA Label (Arabic, Optional)</label>
                    <input type="text" name="cta_label_ar" dir="rtl" value="<?= e((string)($editing['cta_label_ar'] ?? '')) ?>" placeholder="تسوّق الآن" class="w-full h-11 border border-gray-200 bg-[#f9f9f9] px-3 text-sm font-bold outline-none focus:border-black focus:bg-white">
                </div>
                <div>
                    <label class="block text-[10px] tracking-[1px] font-bold uppercase text-gray-500 mb-1.5">CTA URL (Optional)</label>
                    <input type="text" name="cta_url" value="<?= e((string)($editing['cta_url'] ?? '')) ?>" placeholder="pages/products.php" class="w-full h-11 border border-gray-200 bg-[#f9f9f9] px-3 text-sm font-bold outline-none focus:border-black focus:bg-white">
                </div>

                <div>
                    <label class="block text-[10px] tracking-[1px] font-bold uppercase text-gray-500 mb-1.5">Start Date &amp; Time (Optional)</label>
                    <div class="grid grid-cols-2 gap-2">
                        <input type="date" name="start_date" value="<?= e($eStartDate) ?>" class="h-11 border border-gray-200 bg-[#f9f9f9] px-2 text-xs font-bold outline-none focus:border-black">
                        <input type="time" name="start_time" value="<?= e($eStartTime) ?>" class="h-11 border border-gray-200 bg-[#f9f9f9] px-2 text-xs font-bold outline-none focus:border-black">
                    </div>
                </div>
                <div>
                    <label class="block text-[10px] tracking-[1px] font-bold uppercase text-gray-500 mb-1.5">End Date &amp; Time (Optional)</label>
                    <div class="grid grid-cols-2 gap-2">
                        <input type="date" name="end_date" value="<?= e($eEndDate) ?>" class="h-11 border border-gray-200 bg-[#f9f9f9] px-2 text-xs font-bold outline-none focus:border-black">
                        <input type="time" name="end_time" value="<?= e($eEndTime) ?>" class="h-11 border border-gray-200 bg-[#f9f9f9] px-2 text-xs font-bold outline-none focus:border-black">
                    </div>
                </div>
                <div>
                    <label class="block text-[10px] tracking-[1px] font-bold uppercase text-gray-500 mb-1.5">Timezone</label>
                    <select name="timezone" class="w-full h-11 border border-gray-200 bg-[#f9f9f9] px-3 text-sm font-bold outline-none focus:border-black">
                        <?php foreach ($timezones as $tz): ?>
                            <option value="<?= e($tz) ?>" <?= ($editing['timezone'] ?? 'Africa/Cairo') === $tz ? 'selected' : '' ?>><?= e($tz) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="flex items-center gap-4">
                    <div>
                        <label class="block text-[10px] tracking-[1px] font-bold uppercase text-gray-500 mb-1">Background</label>
                        <input type="color" name="bg_color" value="<?= e((string)($editing['bg_color'] ?? '#765338')) ?>" class="h-10 w-16 border border-gray-200 cursor-pointer">
                    </div>
                    <div>
                        <label class="block text-[10px] tracking-[1px] font-bold uppercase text-gray-500 mb-1">Text Color</label>
                        <input type="color" name="text_color" value="<?= e((string)($editing['text_color'] ?? '#F4F0E9')) ?>" class="h-10 w-16 border border-gray-200 cursor-pointer">
                    </div>
                </div>
                <div>
                    <label class="block text-[10px] tracking-[1px] font-bold uppercase text-gray-500 mb-1.5">Status</label>
                    <select name="status" class="w-full h-11 border border-gray-200 bg-[#f9f9f9] px-3 text-sm font-bold outline-none focus:border-black">
                        <option value="active" <?= ($editing['status'] ?? 'active') === 'active' ? 'selected' : '' ?>>Active</option>
                        <option value="draft" <?= ($editing['status'] ?? '') === 'draft' ? 'selected' : '' ?>>Draft</option>
                    </select>
                </div>
                <div class="flex items-end pb-3">
                    <label class="inline-flex items-center gap-2 text-sm font-bold cursor-pointer">
                        <input type="checkbox" name="is_enabled" <?= !isset($editing) || (int)$editing['is_enabled'] === 1 ? 'checked' : '' ?>> Enabled
                    </label>
                </div>

                <div class="md:col-span-3 flex justify-end gap-3 pt-4 border-t border-gray-100">
                    <?php if ($editing): ?><a href="announcements.php" class="px-5 py-2.5 border border-gray-200 text-xs font-bold uppercase">Cancel</a><?php endif; ?>
                    <button type="submit" class="px-6 py-2.5 bg-black text-white text-[10px] tracking-[2px] font-bold uppercase hover:bg-gray-800 transition-colors cursor-pointer"><?= $editing ? 'Update Announcement' : 'Save Announcement' ?></button>
                </div>
            </form>
        </div>

        <!-- Announcements Table -->
        <div class="bg-white border border-gray-100">
            <div class="p-6 border-b border-gray-100">
                <h3 class="font-display text-2xl font-black text-black">All Announcements (<?= count($announcements) ?>)</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse min-w-[820px]">
                    <thead>
                        <tr class="bg-[#fcfcfc] border-b border-gray-100 text-[10px] tracking-[1px] text-gray-500 uppercase">
                            <th class="py-4 px-5 font-bold">Priority</th>
                            <th class="py-4 px-5 font-bold">Message &amp; Preview</th>
                            <th class="py-4 px-5 font-bold">Schedule</th>
                            <th class="py-4 px-5 font-bold">Computed State</th>
                            <th class="py-4 px-5 font-bold text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 text-sm">
                        <?php if (!$announcements): ?>
                            <tr><td colspan="5" class="py-10 text-center text-gray-400 font-bold">No announcements configured yet.</td></tr>
                        <?php else: foreach ($announcements as $a):
                            $state = gwComputeAnnouncementState($a);
                            switch ($state) {
                                case 'active':
                                    $badgeCls = 'bg-emerald-100 text-emerald-800';
                                    break;
                                case 'scheduled':
                                    $badgeCls = 'bg-blue-100 text-blue-800';
                                    break;
                                case 'expired':
                                    $badgeCls = 'bg-gray-200 text-gray-600';
                                    break;
                                case 'draft':
                                    $badgeCls = 'bg-amber-100 text-amber-800';
                                    break;
                                default:
                                    $badgeCls = 'bg-red-100 text-red-700';
                                    break;
                            }
                        ?>
                        <tr class="hover:bg-[#fcfcfc]">
                            <td class="py-4 px-5 font-mono font-bold">#<?= (int)$a['priority'] ?></td>
                            <td class="py-4 px-5">
                                <div class="flex items-center gap-2">
                                    <span class="w-4 h-4 inline-block border border-gray-300 shrink-0" style="background:<?= e((string)$a['bg_color']) ?>"></span>
                                    <span class="font-bold text-black"><?= e((string)$a['text_en']) ?></span>
                                </div>
                                <?php if (!empty($a['text_ar'])): ?><div class="text-xs text-gray-500 mt-0.5" dir="rtl"><?= e((string)$a['text_ar']) ?></div><?php endif; ?>
                                <?php if (!empty($a['promo_code']) || !empty($a['cta_label_en'])): ?>
                                    <div class="text-[11px] text-[#765338] font-bold mt-1">
                                        <?= !empty($a['promo_code']) ? ('Code: ' . e((string)$a['promo_code']) . ' · ') : '' ?>
                                        <?= !empty($a['cta_label_en']) ? ('CTA: ' . e((string)$a['cta_label_en'])) : '' ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="py-4 px-5 text-xs text-gray-600 font-bold">
                                <div>Start: <?= e((string)($a['start_at'] ?: 'Immediate')) ?></div>
                                <div>End: <?= e((string)($a['end_at'] ?: 'No Expiry')) ?></div>
                                <div class="text-[10px] text-gray-400"><?= e((string)$a['timezone']) ?></div>
                            </td>
                            <td class="py-4 px-5">
                                <span class="px-2.5 py-1 text-[10px] font-bold uppercase tracking-wider <?= $badgeCls ?>"><?= e($state) ?></span>
                            </td>
                            <td class="py-4 px-5 text-right space-x-2 whitespace-nowrap">
                                <form method="POST" class="inline">
                                    <?= pommy_csrf_input() ?>
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                                    <button type="submit" class="px-3 py-1.5 border border-gray-200 text-xs font-bold hover:border-black cursor-pointer"><?= (int)$a['is_enabled'] === 1 ? 'Disable' : 'Enable' ?></button>
                                </form>
                                <a href="?edit=<?= (int)$a['id'] ?>" class="px-3 py-1.5 bg-gray-100 hover:bg-black hover:text-white text-xs font-bold">Edit</a>
                                <form method="POST" class="inline" onsubmit="return confirm('Delete this announcement?')">
                                    <?= pommy_csrf_input() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                                    <button type="submit" class="px-3 py-1.5 bg-red-50 text-red-700 hover:bg-red-600 hover:text-white text-xs font-bold cursor-pointer">Delete</button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</main>
</body>
</html>
