<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/page_access.php';
require_once __DIR__ . '/../includes/csrf_helper.php';

pommy_require_page_access($pdo, 'manage_top_bar');

$successMsg = '';
$errorMsg = '';

$editableKeys = [
    'site_name' => 'Website Name',
    'site_tagline_en' => 'Tagline (English)',
    'site_tagline_ar' => 'Tagline (Arabic)',
    'contact_email' => 'Contact Email',
    'contact_phone' => 'Contact Phone',
    'whatsapp_number' => 'WhatsApp Number (digits only, e.g. 201000000000)',
    'business_hours_en' => 'Business Hours (English)',
    'business_hours_ar' => 'Business Hours (Arabic)',
    'instagram_url' => 'Instagram URL',
    'facebook_url' => 'Facebook URL',
    'tiktok_url' => 'TikTok URL',
    'seo_default_title' => 'Default SEO Page Title',
    'seo_default_description' => 'Default SEO Meta Description',
    'footer_about_en' => 'Footer About Text (English)',
    'footer_about_ar' => 'Footer About Text (Arabic)',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    pommy_require_csrf('POST');
    try {
        $stmt = $pdo->prepare('INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
        foreach (array_keys($editableKeys) as $k) {
            $val = trim((string)($_POST[$k] ?? ''));
            $stmt->execute([$k, $val]);
        }
        gwLogActivity($pdo, 'update_site_settings', 'site_settings', null, 'Updated website, footer, and SEO settings');
        $successMsg = 'Website, footer, and SEO settings saved successfully.';
    } catch (Throwable $e) {
        $errorMsg = $e->getMessage();
    }
}

$settings = [];
foreach ($pdo->query('SELECT setting_key, setting_value FROM site_settings')->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $settings[(string)$r['setting_key']] = (string)$r['setting_value'];
}

$page_title = 'Website & SEO Settings';
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Website & SEO Settings — Gray Walls Admin</title>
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
            <p class="text-xs font-bold uppercase tracking-widest text-[#765338]">System Configuration</p>
            <h2 class="font-display text-4xl font-black text-black">Website, Navigation, Footer & SEO Settings</h2>
        </div>

        <?php if ($successMsg): ?><div class="p-4 bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-bold rounded"><?= e($successMsg) ?></div><?php endif; ?>
        <?php if ($errorMsg): ?><div class="p-4 bg-red-50 border border-red-200 text-red-800 text-sm font-bold rounded"><?= e($errorMsg) ?></div><?php endif; ?>

        <form method="POST" class="bg-white border border-gray-100 p-6 grid md:grid-cols-2 gap-4">
            <?= pommy_csrf_input() ?>
            <?php foreach ($editableKeys as $key => $label): ?>
            <div class="<?= in_array($key, ['seo_default_description', 'footer_about_en', 'footer_about_ar'], true) ? 'md:col-span-2' : '' ?>">
                <label class="block text-xs font-bold uppercase text-gray-600 mb-1"><?= e($label) ?></label>
                <?php if (in_array($key, ['seo_default_description', 'footer_about_en', 'footer_about_ar'], true)): ?>
                    <textarea name="<?= e($key) ?>" rows="2" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm"><?= e($settings[$key] ?? '') ?></textarea>
                <?php else: ?>
                    <input type="text" name="<?= e($key) ?>" value="<?= e($settings[$key] ?? '') ?>" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm">
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
            <div class="md:col-span-2 flex justify-end pt-4 border-t border-gray-100">
                <button type="submit" class="px-6 py-2.5 bg-black text-white text-[10px] tracking-[2px] hover:bg-gray-800 transition-colors font-bold uppercase hover:bg-neutral-800 cursor-pointer">Save Settings</button>
            </div>
        </form>
    </div>
</main>
</body>
</html>
