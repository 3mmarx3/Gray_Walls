<?php
/**
 * GARBALIA Admin — Pixel Management & Tracking Settings
 */

require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/page_access.php';
require_once __DIR__ . '/../includes/csrf_helper.php';
require_once __DIR__ . '/../../includes/tracking/Tracking.php';

pommy_require_page_access($pdo, 'manage_tracking');
GarbaliaTracking::init($pdo);

$successMsg = '';
$errorMsg   = '';

// Save Settings Form
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['save_tracking_settings'])) {
    pommy_require_csrf('POST');

    try {
        $fields = [
            'gtm_container_id'           => trim((string)($_POST['gtm_container_id'] ?? '')),
            'gtm_enabled'                => isset($_POST['gtm_enabled']) ? '1' : '0',
            'ga4_measurement_id'         => trim((string)($_POST['ga4_measurement_id'] ?? '')),
            'ga4_api_secret'             => trim((string)($_POST['ga4_api_secret'] ?? '')),
            'ga4_enabled'                => isset($_POST['ga4_enabled']) ? '1' : '0',
            'meta_pixel_id'              => trim((string)($_POST['meta_pixel_id'] ?? '')),
            'meta_capi_enabled'          => isset($_POST['meta_capi_enabled']) ? '1' : '0',
            'meta_capi_token'            => trim((string)($_POST['meta_capi_token'] ?? '')),
            'meta_test_event_code'       => trim((string)($_POST['meta_test_event_code'] ?? '')),
            'tiktok_pixel_id'            => trim((string)($_POST['tiktok_pixel_id'] ?? '')),
            'tiktok_events_api_enabled'  => isset($_POST['tiktok_events_api_enabled']) ? '1' : '0',
            'tiktok_api_token'           => trim((string)($_POST['tiktok_api_token'] ?? '')),
            'tiktok_test_event_code'     => trim((string)($_POST['tiktok_test_event_code'] ?? '')),
            'google_ads_conversion_id'   => trim((string)($_POST['google_ads_conversion_id'] ?? '')),
            'google_ads_conversion_label'=> trim((string)($_POST['google_ads_conversion_label'] ?? '')),
            'google_ads_enabled'         => isset($_POST['google_ads_enabled']) ? '1' : '0',
            'gsc_verification_code'      => trim((string)($_POST['gsc_verification_code'] ?? '')),
            'gsc_enabled'                => isset($_POST['gsc_enabled']) ? '1' : '0',
            'server_side_enabled'        => isset($_POST['server_side_enabled']) ? '1' : '0',
            'cod_purchase_policy'        => in_array($_POST['cod_purchase_policy'] ?? '', ['immediate', 'confirmed']) ? $_POST['cod_purchase_policy'] : 'immediate',
            'consent_mode_enabled'       => isset($_POST['consent_mode_enabled']) ? '1' : '0',
            'consent_default_status'     => in_array($_POST['consent_default_status'] ?? '', ['granted', 'denied']) ? $_POST['consent_default_status'] : 'granted',
            'event_deduplication_mode'   => in_array($_POST['event_deduplication_mode'] ?? '', ['strict', 'standard']) ? $_POST['event_deduplication_mode'] : 'strict',
            'pii_masking_enabled'        => isset($_POST['pii_masking_enabled']) ? '1' : '0',
        ];

        // Do not overwrite sensitive secrets if left blank in form
        $sensitiveKeys = ['meta_capi_token', 'tiktok_api_token', 'ga4_api_secret'];
        foreach ($sensitiveKeys as $sk) {
            if ($fields[$sk] === '') {
                unset($fields[$sk]);
            }
        }

        foreach ($fields as $k => $v) {
            GarbaliaTracking::setSetting($k, $v);
        }

        // Update tracking_integrations status flags
        $pdo->prepare("UPDATE tracking_integrations SET is_configured = ?, is_enabled = ? WHERE integration_key = 'gtm'")
            ->execute([$fields['gtm_container_id'] !== '' ? 1 : 0, (int)$fields['gtm_enabled']]);

        $pdo->prepare("UPDATE tracking_integrations SET is_configured = ?, is_enabled = ? WHERE integration_key = 'ga4'")
            ->execute([$fields['ga4_measurement_id'] !== '' ? 1 : 0, (int)$fields['ga4_enabled']]);

        $pdo->prepare("UPDATE tracking_integrations SET is_configured = ?, is_enabled = ? WHERE integration_key = 'meta'")
            ->execute([$fields['meta_pixel_id'] !== '' ? 1 : 0, (int)$fields['meta_capi_enabled']]);

        $pdo->prepare("UPDATE tracking_integrations SET is_configured = ?, is_enabled = ? WHERE integration_key = 'tiktok'")
            ->execute([$fields['tiktok_pixel_id'] !== '' ? 1 : 0, (int)$fields['tiktok_events_api_enabled']]);

        $pdo->prepare("UPDATE tracking_integrations SET is_configured = ?, is_enabled = ? WHERE integration_key = 'google_ads'")
            ->execute([$fields['google_ads_conversion_id'] !== '' ? 1 : 0, (int)$fields['google_ads_enabled']]);

        $pdo->prepare("UPDATE tracking_integrations SET is_configured = ?, is_enabled = ? WHERE integration_key = 'gsc'")
            ->execute([$fields['gsc_verification_code'] !== '' ? 1 : 0, (int)$fields['gsc_enabled']]);

        $pdo->prepare("UPDATE tracking_integrations SET is_configured = 1, is_enabled = ? WHERE integration_key = 'server_side'")
            ->execute([(int)$fields['server_side_enabled']]);

        $successMsg = 'Tracking settings and pixel credentials saved successfully.';
    } catch (Throwable $e) {
        $errorMsg = 'Error saving settings: ' . $e->getMessage();
    }
}

$cfg = GarbaliaTracking::getAllSettings();
$page_title = 'Pixel Management';
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pixel Management — GARBALIA Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        display: ['Cairo', 'sans-serif'],
                        body: ['Cairo', 'sans-serif']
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
    </style>
</head>
<body class="bg-[#f5f3ef] text-black overflow-hidden flex h-screen">

<?php include __DIR__ . '/../includes/aside.php'; ?>
<div id="sidebarOverlay" class="hidden fixed inset-0 bg-black/60 z-40 md:hidden"></div>

<main class="flex-1 flex flex-col h-full overflow-hidden">
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="flex-1 overflow-y-auto p-6 md:p-10 custom-scrollbar">
        <!-- Header -->
        <div class="mb-8 flex flex-col md:flex-row md:items-end justify-between gap-4">
            <div>
                <div class="flex items-center gap-2 mb-1">
                    <span class="text-xs font-bold uppercase tracking-widest text-gray-500">Credential & Channel Configuration</span>
                </div>
                <h2 class="font-display text-4xl font-black text-black">Pixel & Platform Management</h2>
                <p class="text-sm text-gray-500 font-bold mt-1">Configure containers, advertising IDs, server tokens, and attribution policies</p>
            </div>

            <button type="submit" form="trackingSettingsForm" class="inline-flex items-center gap-2 px-6 py-3 bg-black text-white hover:bg-gray-800 text-xs font-bold uppercase tracking-wider transition-colors">
                <i class="bi bi-check2"></i> Save All Settings
            </button>
        </div>

        <!-- Sub Navigation Tabs -->
        <?php include __DIR__ . '/../includes/tracking_nav.php'; ?>

        <?php if (!empty($successMsg)): ?>
            <div class="mb-6 p-4 bg-emerald-50 border border-emerald-200 text-emerald-800 font-bold text-sm flex items-center gap-2">
                <i class="bi bi-check-circle-fill text-emerald-600"></i> <?= htmlspecialchars($successMsg) ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($errorMsg)): ?>
            <div class="mb-6 p-4 bg-red-50 border border-red-200 text-red-800 font-bold text-sm flex items-center gap-2">
                <i class="bi bi-exclamation-triangle-fill text-red-600"></i> <?= htmlspecialchars($errorMsg) ?>
            </div>
        <?php endif; ?>

        <?php if (!GarbaliaTracking::isGtmContainerExpected()): ?>
            <div class="mb-6 p-5 bg-amber-50 border-l-4 border-amber-500 text-amber-950 text-sm">
                <div class="font-black flex items-center gap-2 mb-1.5 text-base">
                    <i class="bi bi-exclamation-triangle-fill text-amber-600 text-lg"></i> GTM Container Discrepancy Warning
                </div>
                <p class="text-xs text-amber-900 leading-relaxed font-medium">
                    The verified expected GTM container for Garbalia is <strong><?= GarbaliaTracking::EXPECTED_GTM_CONTAINER_ID ?></strong> (Version 2 with live published Google Egypt tags and triggers). The currently configured container differs. Please ensure this container is verified in your Google Tag Manager dashboard before directing live advertising traffic.
                </p>
            </div>
        <?php endif; ?>

        <form id="trackingSettingsForm" method="POST" action="" class="space-y-8">
            <?= pommy_csrf_input() ?>
            <input type="hidden" name="save_tracking_settings" value="1">

            <!-- 1. Google Tag Manager Card -->
            <div class="bg-white border border-gray-100 p-6 md:p-8">
                <div class="flex items-center justify-between pb-4 border-b border-gray-100 mb-6">
                    <div>
                        <h3 class="text-base font-black text-black uppercase tracking-wider flex items-center gap-2">
                            <i class="bi bi-tag text-blue-600"></i> Google Tag Manager (GTM)
                        </h3>
                        <p class="text-xs text-gray-500 font-bold mt-0.5">Central browser-side deployment container for all analytics and pixels</p>
                    </div>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="gtm_enabled" value="1" <?= ($cfg['gtm_enabled'] ?? '1') === '1' ? 'checked' : '' ?> class="w-4 h-4 text-black focus:ring-0 rounded-none">
                        <span class="text-xs font-bold text-black uppercase tracking-wider">Enable GTM</span>
                    </label>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-2">GTM Container ID</label>
                        <input type="text" name="gtm_container_id" value="<?= htmlspecialchars($cfg['gtm_container_id'] ?? '') ?>" placeholder="GTM-XXXXXXX" class="w-full px-4 py-2.5 border border-gray-200 focus:border-black focus:ring-0 text-sm font-mono" required>
                        <?php if ($cfg['gtm_container_id'] === GarbaliaTracking::EXPECTED_GTM_CONTAINER_ID): ?>
                            <span class="inline-flex items-center gap-1 text-[11px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 mt-1 border border-emerald-200">
                                <i class="bi bi-check-circle-fill"></i> Primary Verified Account Container (GTM-WL9D3P2G)
                            </span>
                        <?php else: ?>
                            <span class="inline-flex items-center gap-1 text-[11px] font-bold text-amber-700 bg-amber-50 px-2 py-0.5 mt-1 border border-amber-200">
                                <i class="bi bi-exclamation-circle-fill"></i> Unverified / Custom Container ID (Expected: <?= GarbaliaTracking::EXPECTED_GTM_CONTAINER_ID ?>)
                            </span>
                        <?php endif; ?>
                        <span class="text-[11px] text-gray-400 mt-1 block">Format: GTM-XXXXXXX (Found in GTM Container settings)</span>
                    </div>

                    <div class="bg-blue-50/50 border border-blue-100 p-4">
                        <h5 class="text-xs font-black text-blue-900 mb-1"><i class="bi bi-info-circle"></i> Single Container Policy</h5>
                        <p class="text-xs text-blue-800 leading-relaxed">
                            All browser-side advertising tags (Meta Pixel, TikTok Pixel, Google Ads) must be deployed through this container to eliminate code duplication and latency.
                        </p>
                    </div>
                </div>
            </div>

            <!-- 2. Google Analytics 4 (GA4) Card -->
            <div class="bg-white border border-gray-100 p-6 md:p-8">
                <div class="flex items-center justify-between pb-4 border-b border-gray-100 mb-6">
                    <div>
                        <h3 class="text-base font-black text-black uppercase tracking-wider flex items-center gap-2">
                            <i class="bi bi-bar-chart-line text-amber-600"></i> Google Analytics 4 (GA4)
                        </h3>
                        <p class="text-xs text-gray-500 font-bold mt-0.5">Standard ecommerce measurement and server Measurement Protocol</p>
                    </div>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="ga4_enabled" value="1" <?= ($cfg['ga4_enabled'] ?? '1') === '1' ? 'checked' : '' ?> class="w-4 h-4 text-black focus:ring-0 rounded-none">
                        <span class="text-xs font-bold text-black uppercase tracking-wider">Enable GA4</span>
                    </label>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-2">GA4 Measurement ID</label>
                        <input type="text" name="ga4_measurement_id" value="<?= htmlspecialchars($cfg['ga4_measurement_id'] ?? '') ?>" placeholder="G-XXXXXXXXXX" class="w-full px-4 py-2.5 border border-gray-200 focus:border-black focus:ring-0 text-sm font-mono">
                        <span class="text-[11px] text-gray-400 mt-1 block">Data stream Measurement ID</span>
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider">Measurement Protocol API Secret</label>
                            <span class="text-[10px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 border border-emerald-200"><i class="bi bi-shield-lock-fill"></i> AES-256-GCM Encrypted</span>
                        </div>
                        <input type="password" name="ga4_api_secret" value="" placeholder="<?= !empty($cfg['ga4_api_secret']) ? '•••••••••••• (Encrypted at rest — Leave blank to keep)' : 'Secret from GA4 Admin > Data Streams > API secrets' ?>" class="w-full px-4 py-2.5 border border-gray-200 focus:border-black focus:ring-0 text-sm font-mono">
                        <span class="text-[11px] text-gray-400 mt-1 block">Used for server-side purchase delivery and debug validation. Plaintext is never exposed.</span>
                    </div>
                </div>
            </div>

            <!-- 3. Meta Pixel & Conversions API (CAPI) Card -->
            <div class="bg-white border border-gray-100 p-6 md:p-8">
                <div class="flex items-center justify-between pb-4 border-b border-gray-100 mb-6">
                    <div>
                        <h3 class="text-base font-black text-black uppercase tracking-wider flex items-center gap-2">
                            <i class="bi bi-facebook text-indigo-600"></i> Meta Pixel & Conversions API (CAPI)
                        </h3>
                        <p class="text-xs text-gray-500 font-bold mt-0.5">Dual browser + server event tracking with SHA-256 PII deduplication</p>
                    </div>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="meta_capi_enabled" value="1" <?= ($cfg['meta_capi_enabled'] ?? '1') === '1' ? 'checked' : '' ?> class="w-4 h-4 text-black focus:ring-0 rounded-none">
                        <span class="text-xs font-bold text-black uppercase tracking-wider">Enable Meta CAPI</span>
                    </label>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-2">Meta Pixel ID</label>
                        <input type="text" name="meta_pixel_id" value="<?= htmlspecialchars($cfg['meta_pixel_id'] ?? '') ?>" placeholder="123456789012345" class="w-full px-4 py-2.5 border border-gray-200 focus:border-black focus:ring-0 text-sm font-mono">
                        <span class="text-[11px] text-gray-400 mt-1 block">Dataset / Pixel ID</span>
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider">Conversions API Access Token</label>
                            <span class="text-[10px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 border border-emerald-200"><i class="bi bi-shield-lock-fill"></i> AES-256-GCM</span>
                        </div>
                        <div class="relative">
                            <input type="password" id="metaTokenInput" name="meta_capi_token" value="" placeholder="<?= !empty($cfg['meta_capi_token']) ? '•••••••••••• (Encrypted at rest — Leave blank to keep)' : 'Paste Meta CAPI token' ?>" class="w-full px-4 py-2.5 border border-gray-200 focus:border-black focus:ring-0 text-sm font-mono pr-10">
                            <button type="button" onclick="togglePass('metaTokenInput', this)" class="absolute right-3 top-3 text-gray-400 hover:text-black"><i class="bi bi-eye"></i></button>
                        </div>
                        <span class="text-[11px] text-gray-400 mt-1 block">Meta System User Access Token (Stored encrypted at rest)</span>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-2">Test Event Code (Optional)</label>
                        <input type="text" name="meta_test_event_code" value="<?= htmlspecialchars($cfg['meta_test_event_code'] ?? '') ?>" placeholder="TEST12345" class="w-full px-4 py-2.5 border border-gray-200 focus:border-black focus:ring-0 text-sm font-mono">
                        <span class="text-[11px] text-gray-400 mt-1 block">From Meta Events Manager 'Test Events' tab</span>
                    </div>
                </div>
            </div>

            <!-- 4. TikTok Pixel & Events API Card -->
            <div class="bg-white border border-gray-100 p-6 md:p-8">
                <div class="flex items-center justify-between pb-4 border-b border-gray-100 mb-6">
                    <div>
                        <h3 class="text-base font-black text-black uppercase tracking-wider flex items-center gap-2">
                            <i class="bi bi-tiktok text-black"></i> TikTok Pixel & Events API
                        </h3>
                        <p class="text-xs text-gray-500 font-bold mt-0.5">Server-side purchase tracking and attribution via TikTok Business API</p>
                    </div>
                    <label class="flex items-center gap-2 cursor-pointer">
                        <input type="checkbox" name="tiktok_events_api_enabled" value="1" <?= ($cfg['tiktok_events_api_enabled'] ?? '1') === '1' ? 'checked' : '' ?> class="w-4 h-4 text-black focus:ring-0 rounded-none">
                        <span class="text-xs font-bold text-black uppercase tracking-wider">Enable TikTok API</span>
                    </label>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-2">TikTok Pixel ID / Code</label>
                        <input type="text" name="tiktok_pixel_id" value="<?= htmlspecialchars($cfg['tiktok_pixel_id'] ?? '') ?>" placeholder="CXXXXXXXXXXXXXX" class="w-full px-4 py-2.5 border border-gray-200 focus:border-black focus:ring-0 text-sm font-mono">
                        <span class="text-[11px] text-gray-400 mt-1 block">TikTok Business Pixel Code</span>
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider">Events API Access Token</label>
                            <span class="text-[10px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 border border-emerald-200"><i class="bi bi-shield-lock-fill"></i> AES-256-GCM</span>
                        </div>
                        <div class="relative">
                            <input type="password" id="ttTokenInput" name="tiktok_api_token" value="" placeholder="<?= !empty($cfg['tiktok_api_token']) ? '•••••••••••• (Encrypted at rest — Leave blank to keep)' : 'Paste TikTok API token' ?>" class="w-full px-4 py-2.5 border border-gray-200 focus:border-black focus:ring-0 text-sm font-mono pr-10">
                            <button type="button" onclick="togglePass('ttTokenInput', this)" class="absolute right-3 top-3 text-gray-400 hover:text-black"><i class="bi bi-eye"></i></button>
                        </div>
                        <span class="text-[11px] text-gray-400 mt-1 block">Generated in TikTok Events Manager (Stored encrypted at rest)</span>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-2">Test Event Code (Optional)</label>
                        <input type="text" name="tiktok_test_event_code" value="<?= htmlspecialchars($cfg['tiktok_test_event_code'] ?? '') ?>" placeholder="TESTXXXXX" class="w-full px-4 py-2.5 border border-gray-200 focus:border-black focus:ring-0 text-sm font-mono">
                        <span class="text-[11px] text-gray-400 mt-1 block">From TikTok Test Events tool</span>
                    </div>
                </div>
            </div>

            <!-- 5. Google Ads & Google Search Console Card -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div class="bg-white border border-gray-100 p-6">
                    <div class="flex items-center justify-between pb-3 border-b border-gray-100 mb-4">
                        <h4 class="text-sm font-black text-black uppercase tracking-wider flex items-center gap-2">
                            <i class="bi bi-google text-red-500"></i> Google Ads Conversion Tracking
                        </h4>
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" name="google_ads_enabled" value="1" <?= ($cfg['google_ads_enabled'] ?? '1') === '1' ? 'checked' : '' ?> class="w-4 h-4 text-black focus:ring-0 rounded-none">
                            <span class="text-xs font-bold text-black uppercase">Enable</span>
                        </label>
                    </div>
                    <div class="space-y-4">
                        <div>
                            <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">Conversion ID</label>
                            <input type="text" name="google_ads_conversion_id" value="<?= htmlspecialchars($cfg['google_ads_conversion_id'] ?? '') ?>" placeholder="AW-1123456789" class="w-full px-3 py-2 border border-gray-200 text-sm font-mono">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">Conversion Label</label>
                            <input type="text" name="google_ads_conversion_label" value="<?= htmlspecialchars($cfg['google_ads_conversion_label'] ?? '') ?>" placeholder="AbCdEfGhIjK" class="w-full px-3 py-2 border border-gray-200 text-sm font-mono">
                        </div>
                    </div>
                </div>

                <div class="bg-white border border-gray-100 p-6">
                    <div class="flex items-center justify-between pb-3 border-b border-gray-100 mb-4">
                        <h4 class="text-sm font-black text-black uppercase tracking-wider flex items-center gap-2">
                            <i class="bi bi-search text-emerald-600"></i> Google Search Console
                        </h4>
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" name="gsc_enabled" value="1" <?= ($cfg['gsc_enabled'] ?? '1') === '1' ? 'checked' : '' ?> class="w-4 h-4 text-black focus:ring-0 rounded-none">
                            <span class="text-xs font-bold text-black uppercase">Enable</span>
                        </label>
                    </div>
                    <div class="space-y-4">
                        <div>
                            <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">HTML Verification Code / Tag</label>
                            <input type="text" name="gsc_verification_code" value="<?= htmlspecialchars($cfg['gsc_verification_code'] ?? '') ?>" placeholder="google-site-verification=..." class="w-full px-3 py-2 border border-gray-200 text-sm font-mono">
                            <span class="text-[11px] text-gray-400 mt-1 block">Rendered automatically in &lt;head&gt; across all public storefront routes</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 6. Server Policies & Privacy Settings Card -->
            <div class="bg-white border border-gray-100 p-6 md:p-8">
                <div class="pb-4 border-b border-gray-100 mb-6">
                    <h3 class="text-base font-black text-black uppercase tracking-wider flex items-center gap-2">
                        <i class="bi bi-shield-lock text-purple-600"></i> Server-Side Policies, Deduplication & Consent
                    </h3>
                    <p class="text-xs text-gray-500 font-bold mt-0.5">Control Cash on Delivery (COD) dispatch rules, Google Consent Mode, and PII protection</p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 text-xs">
                    <div>
                        <label class="block font-bold text-gray-700 uppercase tracking-wider mb-2">COD Purchase Policy</label>
                        <select name="cod_purchase_policy" class="w-full px-3 py-2 border border-gray-200 font-bold">
                            <option value="immediate" <?= ($cfg['cod_purchase_policy'] ?? 'immediate') === 'immediate' ? 'selected' : '' ?>>Immediate (On Order Placement)</option>
                            <option value="confirmed" <?= ($cfg['cod_purchase_policy'] ?? '') === 'confirmed' ? 'selected' : '' ?>>Delayed (Upon Admin Confirmation)</option>
                        </select>
                        <span class="text-[11px] text-gray-400 mt-1 block">Determines when CAPI purchase events fire for COD orders</span>
                    </div>

                    <div>
                        <label class="block font-bold text-gray-700 uppercase tracking-wider mb-2">Consent Mode Default</label>
                        <select name="consent_default_status" class="w-full px-3 py-2 border border-gray-200 font-bold">
                            <option value="granted" <?= ($cfg['consent_default_status'] ?? 'granted') === 'granted' ? 'selected' : '' ?>>Granted (Default)</option>
                            <option value="denied" <?= ($cfg['consent_default_status'] ?? '') === 'denied' ? 'selected' : '' ?>>Denied (Require explicit consent)</option>
                        </select>
                        <span class="text-[11px] text-gray-400 mt-1 block">Google Consent Mode v2 ad_storage & analytics_storage</span>
                    </div>

                    <div>
                        <label class="block font-bold text-gray-700 uppercase tracking-wider mb-2">Deduplication Mode</label>
                        <select name="event_deduplication_mode" class="w-full px-3 py-2 border border-gray-200 font-bold">
                            <option value="strict" <?= ($cfg['event_deduplication_mode'] ?? 'strict') === 'strict' ? 'selected' : '' ?>>Strict (SHA-256 + Tx ID)</option>
                            <option value="standard" <?= ($cfg['event_deduplication_mode'] ?? '') === 'standard' ? 'selected' : '' ?>>Standard</option>
                        </select>
                        <span class="text-[11px] text-gray-400 mt-1 block">Prevents double-counting across Browser & CAPI</span>
                    </div>

                    <div class="flex flex-col justify-center space-y-3 pt-2">
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" name="server_side_enabled" value="1" <?= ($cfg['server_side_enabled'] ?? '1') === '1' ? 'checked' : '' ?> class="w-4 h-4 text-black focus:ring-0 rounded-none">
                            <span class="font-bold text-black">Server-Side Tracking Enabled</span>
                        </label>
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" name="pii_masking_enabled" value="1" <?= ($cfg['pii_masking_enabled'] ?? '1') === '1' ? 'checked' : '' ?> class="w-4 h-4 text-black focus:ring-0 rounded-none">
                            <span class="font-bold text-black">Mask Raw Customer PII in Logs</span>
                        </label>
                    </div>
                </div>
            </div>

            <div class="flex justify-end pt-4">
                <button type="submit" class="px-8 py-3 bg-black text-white hover:bg-gray-800 text-xs font-bold uppercase tracking-wider transition-colors">
                    Save Changes
                </button>
            </div>
        </form>
    </div>
</main>

<script>
    const sidebar  = document.getElementById('adminSidebar');
    const overlay  = document.getElementById('sidebarOverlay');
    const openBtn  = document.getElementById('mobileMenuBtn');
    const closeBtn = document.getElementById('closeSidebarBtn');

    function openSidebar() {
        if (!sidebar) return;
        sidebar.classList.remove('hidden');
        sidebar.classList.add('flex','fixed','inset-y-0','left-0','z-50');
        if (overlay) overlay.classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
    }

    function closeSidebar() {
        if (!sidebar) return;
        sidebar.classList.add('hidden');
        sidebar.classList.remove('flex','fixed','inset-y-0','left-0','z-50');
        if (overlay) overlay.classList.add('hidden');
        document.body.classList.remove('overflow-hidden');
    }

    if (openBtn) openBtn.addEventListener('click', openSidebar);
    if (closeBtn) closeBtn.addEventListener('click', closeSidebar);
    if (overlay) overlay.addEventListener('click', closeSidebar);

    function togglePass(id, btn) {
        const inp = document.getElementById(id);
        if (inp.type === 'password') {
            inp.type = 'text';
            btn.innerHTML = '<i class="bi bi-eye-slash"></i>';
        } else {
            inp.type = 'password';
            btn.innerHTML = '<i class="bi bi-eye"></i>';
        }
    }
</script>

</body>
</html>
