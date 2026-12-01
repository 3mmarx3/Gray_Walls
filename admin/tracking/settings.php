<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/page_access.php';
require_once __DIR__ . '/../includes/csrf_helper.php';
require_once __DIR__ . '/../../includes/tracking/Tracking.php';

pommy_require_page_access($pdo, 'manage_tracking');
GrayWallsTracking::init($pdo);

$successMsg = '';
$errorMsg = '';
$warnings = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_tracking_settings'])) {
    pommy_require_csrf('POST');
    try {
        $fields = [
            'gtm_container_id' => trim((string)($_POST['gtm_container_id'] ?? '')),
            'gtm_enabled' => isset($_POST['gtm_enabled']) ? '1' : '0',
            'ga4_measurement_id' => trim((string)($_POST['ga4_measurement_id'] ?? '')),
            'ga4_api_secret' => trim((string)($_POST['ga4_api_secret'] ?? '')),
            'ga4_enabled' => isset($_POST['ga4_enabled']) ? '1' : '0',
            'meta_pixel_id' => trim((string)($_POST['meta_pixel_id'] ?? '')),
            'meta_pixel_enabled' => isset($_POST['meta_pixel_enabled']) ? '1' : '0',
            'meta_capi_enabled' => isset($_POST['meta_capi_enabled']) ? '1' : '0',
            'meta_capi_token' => trim((string)($_POST['meta_capi_token'] ?? '')),
            'meta_test_event_code' => trim((string)($_POST['meta_test_event_code'] ?? '')),
            'tiktok_pixel_id' => trim((string)($_POST['tiktok_pixel_id'] ?? '')),
            'tiktok_pixel_enabled' => isset($_POST['tiktok_pixel_enabled']) ? '1' : '0',
            'tiktok_events_api_enabled' => isset($_POST['tiktok_events_api_enabled']) ? '1' : '0',
            'tiktok_api_token' => trim((string)($_POST['tiktok_api_token'] ?? '')),
            'tiktok_test_event_code' => trim((string)($_POST['tiktok_test_event_code'] ?? '')),
            'google_ads_conversion_id' => trim((string)($_POST['google_ads_conversion_id'] ?? '')),
            'google_ads_conversion_label' => trim((string)($_POST['google_ads_conversion_label'] ?? '')),
            'google_ads_lead_label' => trim((string)($_POST['google_ads_lead_label'] ?? '')),
            'google_ads_enabled' => isset($_POST['google_ads_enabled']) ? '1' : '0',
            'pinterest_tag_id' => trim((string)($_POST['pinterest_tag_id'] ?? '')),
            'pinterest_enabled' => isset($_POST['pinterest_enabled']) ? '1' : '0',
            'custom_scripts_enabled' => isset($_POST['custom_scripts_enabled']) ? '1' : '0',
            'custom_head_script' => trim((string)($_POST['custom_head_script'] ?? '')),
            'gsc_verification_code' => trim((string)($_POST['gsc_verification_code'] ?? '')),
            'gsc_enabled' => isset($_POST['gsc_enabled']) ? '1' : '0',
            'server_side_enabled' => isset($_POST['server_side_enabled']) ? '1' : '0',
            'event_deduplication_mode' => in_array($_POST['event_deduplication_mode'] ?? '', ['strict', 'standard'], true) ? (string)$_POST['event_deduplication_mode'] : 'strict',
            'pii_masking_enabled' => isset($_POST['pii_masking_enabled']) ? '1' : '0',
        ];

        // Validate ID formats when non-empty
        $validateMap = [
            'gtm' => $fields['gtm_container_id'],
            'ga4' => $fields['ga4_measurement_id'],
            'meta' => $fields['meta_pixel_id'],
            'tiktok' => $fields['tiktok_pixel_id'],
            'google_ads' => $fields['google_ads_conversion_id'],
            'pinterest' => $fields['pinterest_tag_id'],
        ];
        foreach ($validateMap as $plat => $val) {
            if ($val !== '') {
                $check = GrayWallsTracking::validateId($plat, $val);
                if (!$check['valid']) {
                    $warnings[] = strtoupper($plat) . ': ' . $check['reason'];
                }
            }
        }

        // Preserve existing secret tokens if left blank
        foreach (GrayWallsTracking::SECRET_KEYS as $sk) {
            if (isset($fields[$sk]) && $fields[$sk] === '') {
                unset($fields[$sk]);
            }
        }

        foreach ($fields as $k => $v) {
            GrayWallsTracking::setSetting($k, $v);
        }

        $updInt = $pdo->prepare('UPDATE tracking_integrations SET tracking_id = ?, is_configured = ?, is_enabled = ?, status = ? WHERE integration_key = ?');
        $mapSync = [
            ['gtm', $fields['gtm_container_id'], $fields['gtm_enabled']],
            ['ga4', $fields['ga4_measurement_id'], $fields['ga4_enabled']],
            ['meta', $fields['meta_pixel_id'], ($fields['meta_pixel_enabled'] === '1' || $fields['meta_capi_enabled'] === '1') ? '1' : '0'],
            ['tiktok', $fields['tiktok_pixel_id'], ($fields['tiktok_pixel_enabled'] === '1' || $fields['tiktok_events_api_enabled'] === '1') ? '1' : '0'],
            ['google_ads', $fields['google_ads_conversion_id'], $fields['google_ads_enabled']],
            ['pinterest', $fields['pinterest_tag_id'], $fields['pinterest_enabled']],
            ['custom_scripts', '', $fields['custom_scripts_enabled']],
            ['gsc', $fields['gsc_verification_code'], $fields['gsc_enabled']],
            ['server_side', '', $fields['server_side_enabled']],
        ];
        foreach ($mapSync as [$ikey, $tid, $en]) {
            $isConf = ($tid !== '' || ($ikey === 'custom_scripts' && $fields['custom_head_script'] !== '') || ($ikey === 'server_side' && $en === '1')) ? 1 : 0;
            $status = ($isConf && $en === '1') ? 'active' : ($isConf ? 'configured_disabled' : 'not_configured');
            $updInt->execute([$tid, $isConf, (int)$en, $status, $ikey]);
        }

        gwLogActivity($pdo, 'update_tracking_settings', 'tracking_integrations', null, 'Updated tracking & pixel settings');
        $successMsg = 'Tracking & pixel settings saved securely.';
    } catch (Throwable $e) {
        $errorMsg = $e->getMessage();
    }
}

$cfg = GrayWallsTracking::getAllSettings();
$page_title = 'Pixels & Integrations';
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pixels & Integrations — Gray Walls Admin</title>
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
                <p class="text-xs font-bold uppercase tracking-widest text-[#765338]">Credential & Tag Configuration</p>
                <h2 class="font-display text-4xl font-black text-black">Pixels & Integrations</h2>
                <p class="text-sm text-gray-500 mt-1">Enter your live tracking IDs and optional server API tokens. Private API secrets are never rendered in frontend HTML or JavaScript.</p>
            </div>
            <button type="submit" form="trackingForm" class="px-6 py-2.5 bg-black text-white text-xs font-bold uppercase hover:bg-gray-800 transition-colors cursor-pointer">Save All Settings</button>
        </div>

        <?php include __DIR__ . '/../includes/tracking_nav.php'; ?>

        <?php if ($successMsg): ?><div class="p-4 bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-bold rounded"><?= e($successMsg) ?></div><?php endif; ?>
        <?php if ($errorMsg): ?><div class="p-4 bg-red-50 border border-red-200 text-red-800 text-sm font-bold rounded"><?= e($errorMsg) ?></div><?php endif; ?>
        <?php if ($warnings): ?>
            <div class="p-4 bg-amber-50 border border-amber-200 text-amber-900 text-sm font-bold rounded">
                Format warnings: <?= e(implode(' | ', $warnings)) ?>
            </div>
        <?php endif; ?>

        <form id="trackingForm" method="POST" class="grid lg:grid-cols-2 gap-6">
            <?= pommy_csrf_input() ?>
            <input type="hidden" name="save_tracking_settings" value="1">

            <!-- 1. GTM -->
            <div class="bg-white border border-gray-100 p-6 space-y-4">
                <div class="flex items-center justify-between">
                    <h3 class="font-black text-base">1. Google Tag Manager (GTM)</h3>
                    <label class="inline-flex items-center gap-2 text-xs font-bold"><input type="checkbox" name="gtm_enabled" <?= ($cfg['gtm_enabled'] ?? '0') === '1' ? 'checked' : '' ?>> Enabled</label>
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-500 mb-1">Container ID (GTM-XXXXXXX)</label>
                    <input type="text" name="gtm_container_id" value="<?= e($cfg['gtm_container_id'] ?? '') ?>" placeholder="GTM-XXXXXXX" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm font-mono">
                </div>
            </div>

            <!-- 2. GA4 -->
            <div class="bg-white border border-gray-100 p-6 space-y-4">
                <div class="flex items-center justify-between">
                    <h3 class="font-black text-base">2. Google Analytics 4 (GA4)</h3>
                    <label class="inline-flex items-center gap-2 text-xs font-bold"><input type="checkbox" name="ga4_enabled" <?= ($cfg['ga4_enabled'] ?? '0') === '1' ? 'checked' : '' ?>> Enabled</label>
                </div>
                <div class="grid sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold uppercase text-gray-500 mb-1">Measurement ID (G-XXXXXXXXXX)</label>
                        <input type="text" name="ga4_measurement_id" value="<?= e($cfg['ga4_measurement_id'] ?? '') ?>" placeholder="G-XXXXXXXXXX" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm font-mono">
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase text-gray-500 mb-1">Measurement Protocol API Secret (Server Only)</label>
                        <input type="password" name="ga4_api_secret" value="" placeholder="<?= !empty($cfg['ga4_api_secret']) ? '•••••••• (Configured — leave blank to keep)' : 'Enter API secret' ?>" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm">
                    </div>
                </div>
            </div>

            <div class="bg-white border border-gray-100 p-6 space-y-4">
                <?php
                    $metaIdCur = trim((string)($cfg['meta_pixel_id'] ?? ''));
                    $metaIdValid = $metaIdCur !== '' && GrayWallsTracking::validateId('meta', $metaIdCur)['valid'];
                    $metaPxOn = ($cfg['meta_pixel_enabled'] ?? '0') === '1';
                    $metaCapiOn = ($cfg['meta_capi_enabled'] ?? '0') === '1';
                    $metaStatusLabel = ($metaIdValid && $metaPxOn) ? 'Active' : ($metaIdCur !== '' ? 'Configured (Disabled)' : 'Not Configured');
                    $metaStatusCls = ($metaIdValid && $metaPxOn) ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : ($metaIdCur !== '' ? 'bg-amber-50 text-amber-800 border-amber-200' : 'bg-gray-100 text-gray-600 border-gray-200');
                ?>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2.5">
                        <h3 class="font-black text-base">3. Meta Pixel &amp; Conversions API</h3>
                        <span class="px-2 py-0.5 text-[10px] font-black uppercase tracking-wider border <?= $metaStatusCls ?>"><?= e($metaStatusLabel) ?></span>
                    </div>
                    <div class="flex items-center gap-4">
                        <label class="inline-flex items-center gap-1.5 text-xs font-bold"><input type="checkbox" name="meta_pixel_enabled" <?= $metaPxOn ? 'checked' : '' ?>> Browser Pixel</label>
                        <label class="inline-flex items-center gap-1.5 text-xs font-bold"><input type="checkbox" name="meta_capi_enabled" <?= $metaCapiOn ? 'checked' : '' ?>> Server CAPI</label>
                    </div>
                </div>
                <div class="grid sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold uppercase text-gray-500 mb-1">Meta Pixel ID (Browser Pixel)</label>
                        <input type="text" name="meta_pixel_id" value="<?= e($cfg['meta_pixel_id'] ?? '') ?>" placeholder="123456789012345" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm font-mono">
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase text-gray-500 mb-1">Test Event Code (Optional)</label>
                        <input type="text" name="meta_test_event_code" value="<?= e($cfg['meta_test_event_code'] ?? '') ?>" placeholder="TEST12345" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm font-mono">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-bold uppercase text-gray-500 mb-1">Conversions API Access Token (Server Only — Never Exposed to Frontend)</label>
                        <input type="password" name="meta_capi_token" value="" placeholder="<?= !empty($cfg['meta_capi_token']) ? '•••••••• (Configured — leave blank to keep)' : 'Paste Meta CAPI access token' ?>" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm">
                    </div>
                </div>
                <div class="pt-2 border-t border-gray-100 flex items-center justify-between gap-2 text-xs">
                    <span class="text-gray-500 font-semibold">Events: PageView, ViewContent, Search, AddToCart, InitiateCheckout, AddPaymentInfo, Purchase, Lead, Contact</span>
                    <a href="test.php" class="px-3 py-1.5 border border-black text-[10px] font-black uppercase tracking-wider text-black hover:bg-black hover:text-white transition-colors shrink-0">Test Connection</a>
                </div>
            </div>

            <!-- 4. TikTok Pixel -->
            <div class="bg-white border border-gray-100 p-6 space-y-4">
                <div class="flex items-center justify-between">
                    <h3 class="font-black text-base">4. TikTok Pixel & Events API</h3>
                    <div class="flex gap-4">
                        <label class="inline-flex items-center gap-1.5 text-xs font-bold"><input type="checkbox" name="tiktok_pixel_enabled" <?= ($cfg['tiktok_pixel_enabled'] ?? '0') === '1' ? 'checked' : '' ?>> Browser Pixel</label>
                        <label class="inline-flex items-center gap-1.5 text-xs font-bold"><input type="checkbox" name="tiktok_events_api_enabled" <?= ($cfg['tiktok_events_api_enabled'] ?? '0') === '1' ? 'checked' : '' ?>> Events API</label>
                    </div>
                </div>
                <div class="grid sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold uppercase text-gray-500 mb-1">TikTok Pixel ID</label>
                        <input type="text" name="tiktok_pixel_id" value="<?= e($cfg['tiktok_pixel_id'] ?? '') ?>" placeholder="CXXXXXXXXXXXXXXX" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm font-mono">
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase text-gray-500 mb-1">Test Event Code</label>
                        <input type="text" name="tiktok_test_event_code" value="<?= e($cfg['tiktok_test_event_code'] ?? '') ?>" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm font-mono">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-bold uppercase text-gray-500 mb-1">TikTok Events API Token (Server Only)</label>
                        <input type="password" name="tiktok_api_token" value="" placeholder="<?= !empty($cfg['tiktok_api_token']) ? '•••••••• (Configured — leave blank to keep)' : 'Paste TikTok API token' ?>" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm">
                    </div>
                </div>
            </div>

            <!-- 5. Google Ads -->
            <div class="bg-white border border-gray-100 p-6 space-y-4">
                <div class="flex items-center justify-between">
                    <h3 class="font-black text-base">5. Google Ads Conversion Tracking</h3>
                    <label class="inline-flex items-center gap-2 text-xs font-bold"><input type="checkbox" name="google_ads_enabled" <?= ($cfg['google_ads_enabled'] ?? '0') === '1' ? 'checked' : '' ?>> Enabled</label>
                </div>
                <div class="grid sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-xs font-bold uppercase text-gray-500 mb-1">Conversion ID</label>
                        <input type="text" name="google_ads_conversion_id" value="<?= e($cfg['google_ads_conversion_id'] ?? '') ?>" placeholder="AW-123456789" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm font-mono">
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase text-gray-500 mb-1">Purchase Label</label>
                        <input type="text" name="google_ads_conversion_label" value="<?= e($cfg['google_ads_conversion_label'] ?? '') ?>" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm font-mono">
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase text-gray-500 mb-1">Lead / Contact Label</label>
                        <input type="text" name="google_ads_lead_label" value="<?= e($cfg['google_ads_lead_label'] ?? '') ?>" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm font-mono">
                    </div>
                </div>
            </div>

            <!-- 6. Pinterest Tag & GSC -->
            <div class="bg-white border border-gray-100 p-6 space-y-4">
                <div class="flex items-center justify-between">
                    <h3 class="font-black text-base">6. Pinterest Tag & Search Console</h3>
                    <div class="flex gap-4">
                        <label class="inline-flex items-center gap-1.5 text-xs font-bold"><input type="checkbox" name="pinterest_enabled" <?= ($cfg['pinterest_enabled'] ?? '0') === '1' ? 'checked' : '' ?>> Pinterest</label>
                        <label class="inline-flex items-center gap-1.5 text-xs font-bold"><input type="checkbox" name="gsc_enabled" <?= ($cfg['gsc_enabled'] ?? '0') === '1' ? 'checked' : '' ?>> GSC</label>
                    </div>
                </div>
                <div class="grid sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold uppercase text-gray-500 mb-1">Pinterest Tag ID</label>
                        <input type="text" name="pinterest_tag_id" value="<?= e($cfg['pinterest_tag_id'] ?? '') ?>" placeholder="2612345678901" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm font-mono">
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase text-gray-500 mb-1">Google Search Console Meta Code</label>
                        <input type="text" name="gsc_verification_code" value="<?= e($cfg['gsc_verification_code'] ?? '') ?>" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm font-mono">
                    </div>
                </div>
            </div>

            <!-- 7. Custom Scripts & Privacy -->
            <div class="bg-white border border-gray-100 p-6 space-y-4 lg:col-span-2">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h3 class="font-black text-base">7. Custom Tracking Scripts & Server-Side Policies</h3>
                    <div class="flex flex-wrap gap-5 text-xs font-bold">
                        <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="custom_scripts_enabled" <?= ($cfg['custom_scripts_enabled'] ?? '0') === '1' ? 'checked' : '' ?>> Enable Custom Head Scripts</label>
                        <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="server_side_enabled" <?= ($cfg['server_side_enabled'] ?? '0') === '1' ? 'checked' : '' ?>> Enable Server-Side Engine</label>
                        <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="pii_masking_enabled" <?= ($cfg['pii_masking_enabled'] ?? '1') === '1' ? 'checked' : '' ?>> Mask PII in Logs</label>
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-500 mb-1">Custom Head Script (Injected only when enabled)</label>
                    <textarea name="custom_head_script" rows="3" placeholder="<!-- Optional custom analytics snippet -->" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-xs font-mono"><?= e($cfg['custom_head_script'] ?? '') ?></textarea>
                </div>
                <div class="flex justify-end">
                    <button type="submit" class="px-6 py-2.5 bg-black text-white text-xs font-bold uppercase hover:bg-gray-800 transition-colors cursor-pointer">Save All Tracking Settings</button>
                </div>
            </div>
        </form>
    </div>
</main>
</body>
</html>
