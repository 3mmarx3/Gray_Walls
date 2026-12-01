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
    $formAction = (string)($_POST['settings_section'] ?? 'general');
    try {
        $stmt = $pdo->prepare('INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
        if ($formAction === 'custom_designer_pricing') {
            $enabled = isset($_POST['custom_designer_pricing_enabled']) && (string)$_POST['custom_designer_pricing_enabled'] === '1' ? '1' : '0';
            $rawPrice = trim((string)($_POST['custom_designer_price_per_m2'] ?? ''));
            $currency = strtoupper(trim((string)($_POST['custom_designer_currency'] ?? 'EGP')));
            if (!preg_match('/^[A-Z]{3}$/', $currency)) {
                $currency = 'EGP';
            }
            if ($rawPrice === '' || !is_numeric($rawPrice)) {
                throw new RuntimeException('Custom Wall Designer price per m² must be a valid number.');
            }
            $priceVal = round((float)$rawPrice, 2);
            if ($priceVal <= 0.0 || $priceVal > 100000.0) {
                throw new RuntimeException('Custom Wall Designer price per m² must be greater than 0 and up to 100,000.');
            }
            $stmt->execute(['custom_designer_pricing_enabled', $enabled]);
            $stmt->execute(['custom_designer_price_per_m2', number_format($priceVal, 2, '.', '')]);
            $stmt->execute(['custom_designer_currency', $currency]);
            gwLogActivity($pdo, 'update_custom_designer_pricing', 'site_settings', null, 'Updated Custom Wall Designer price to ' . number_format($priceVal, 2, '.', '') . ' ' . $currency . '/m² (enabled=' . $enabled . ')');
            $successMsg = 'Custom Wall Designer pricing saved: ' . number_format($priceVal, 2) . ' ' . $currency . ' / m² (' . ($enabled === '1' ? 'Active' : 'Disabled — using material rates') . ').';
        } else {
            foreach (array_keys($editableKeys) as $k) {
                $val = trim((string)($_POST[$k] ?? ''));
                $stmt->execute([$k, $val]);
            }
            gwLogActivity($pdo, 'update_site_settings', 'site_settings', null, 'Updated website, footer, and SEO settings');
            $successMsg = 'Website, footer, and SEO settings saved successfully.';
        }
    } catch (Throwable $e) {
        $errorMsg = $e->getMessage();
    }
}

$settings = [];
foreach ($pdo->query('SELECT setting_key, setting_value FROM site_settings')->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $settings[(string)$r['setting_key']] = (string)$r['setting_value'];
}
$designerPricingEnabled = (($settings['custom_designer_pricing_enabled'] ?? '1') === '1');
$designerPricePerM2 = (float)($settings['custom_designer_price_per_m2'] ?? 690.00);
if ($designerPricePerM2 <= 0.0) {
    $designerPricePerM2 = 690.00;
}
$designerCurrency = trim((string)($settings['custom_designer_currency'] ?? 'EGP')) ?: 'EGP';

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

        <form method="POST" class="bg-white border border-gray-200 p-6 space-y-5">
            <?= pommy_csrf_input() ?>
            <input type="hidden" name="settings_section" value="custom_designer_pricing">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-gray-100">
                <div>
                    <p class="text-[10px] font-bold uppercase tracking-widest text-[#765338]">Dynamic Square-Meter Pricing</p>
                    <h3 class="font-display text-2xl font-black text-black">Custom Wall Designer Pricing</h3>
                    <p class="text-xs text-gray-500 font-semibold mt-0.5">Controls the base price per square meter (m²) used across the Custom Wall Designer, Cart, and Checkout. Integrates automatically with active Product Offers.</p>
                </div>
                <div class="text-left sm:text-right shrink-0">
                    <span class="inline-block px-3 py-1 text-[11px] font-black uppercase tracking-wider border <?= $designerPricingEnabled ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-gray-100 text-gray-600 border-gray-200' ?>">
                        <?= $designerPricingEnabled ? ('Active · ' . number_format($designerPricePerM2, 2) . ' ' . e($designerCurrency) . ' / m²') : 'Disabled · Material Rates' ?>
                    </span>
                </div>
            </div>

            <div class="grid md:grid-cols-3 gap-4 items-end">
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1" for="custom_designer_pricing_enabled">Custom Designer Pricing</label>
                    <select id="custom_designer_pricing_enabled" name="custom_designer_pricing_enabled" class="w-full h-[42px] border border-gray-200 bg-[#f9f9f9] px-3 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm">
                        <option value="1" <?= $designerPricingEnabled ? 'selected' : '' ?>>Enabled (Use Base Price Below)</option>
                        <option value="0" <?= !$designerPricingEnabled ? 'selected' : '' ?>>Disabled (Use Material Prices)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1" for="custom_designer_price_per_m2">Base Price per Square Meter (m²) *</label>
                    <input id="custom_designer_price_per_m2" type="number" step="0.01" min="1" max="100000" required name="custom_designer_price_per_m2" value="<?= e(number_format($designerPricePerM2, 2, '.', '')) ?>" class="w-full h-[42px] border border-gray-200 bg-[#f9f9f9] px-3 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-600 mb-1" for="custom_designer_currency">Currency</label>
                    <input id="custom_designer_currency" type="text" name="custom_designer_currency" value="<?= e($designerCurrency) ?>" readonly class="w-full h-[42px] border border-gray-200 bg-gray-100 px-3 font-bold text-gray-600 text-sm cursor-not-allowed">
                </div>
            </div>

            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-4 border-t border-gray-100">
                <p class="text-xs text-gray-500 font-semibold">Example (300 × 250 cm = 7.50 m² net): <b class="text-black"><?= number_format(7.5 * $designerPricePerM2, 2) ?> <?= e($designerCurrency) ?></b> before safety margin, installation, or active offers.</p>
                <button type="submit" class="px-6 py-2.5 bg-black text-white text-[10px] tracking-[2px] hover:bg-gray-800 transition-colors font-bold uppercase cursor-pointer shrink-0">Save Designer Price</button>
            </div>
        </form>

        <form method="POST" class="bg-white border border-gray-100 p-6 grid md:grid-cols-2 gap-4">
            <?= pommy_csrf_input() ?>
            <input type="hidden" name="settings_section" value="general">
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
