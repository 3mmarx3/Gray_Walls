<?php
/**
 * GRAY WALLS Admin — Unified Tracking & Pixels Sub-Navigation
 * Shared component providing seamless tab switching across all 7 tracking modules.
 */

$currentScript = basename($_SERVER['PHP_SELF'] ?? '');
$isTrackingDir = (strpos($_SERVER['PHP_SELF'] ?? '', '/admin/tracking/') !== false);

$navItems = [
    [
        'id'        => 'overview',
        'title'     => 'Overview',
        'icon'      => 'bi-speedometer2',
        'href'      => $isTrackingDir ? 'index.php' : 'tracking.php',
        'is_active' => ($isTrackingDir && in_array($currentScript, ['index.php', ''])) || $currentScript === 'tracking.php',
    ],
    [
        'id'        => 'settings',
        'title'     => 'Pixel Management',
        'icon'      => 'bi-sliders',
        'href'      => $isTrackingDir ? 'settings.php' : 'tracking_settings.php',
        'is_active' => ($isTrackingDir && $currentScript === 'settings.php') || $currentScript === 'tracking_settings.php',
    ],
    [
        'id'        => 'events',
        'title'     => 'Events Monitor',
        'icon'      => 'bi-activity',
        'href'      => $isTrackingDir ? 'events.php' : 'tracking_events.php',
        'is_active' => ($isTrackingDir && $currentScript === 'events.php') || $currentScript === 'tracking_events.php',
    ],
    [
        'id'        => 'test',
        'title'     => 'Test Pixels & Events',
        'icon'      => 'bi-lightning-charge',
        'href'      => $isTrackingDir ? 'test.php' : 'tracking_test.php',
        'is_active' => ($isTrackingDir && $currentScript === 'test.php') || $currentScript === 'tracking_test.php',
    ],
    [
        'id'        => 'audit',
        'title'     => 'Website Tracking Audit',
        'icon'      => 'bi-check2-all',
        'href'      => $isTrackingDir ? 'audit.php' : 'tracking_audit.php',
        'is_active' => ($isTrackingDir && $currentScript === 'audit.php') || $currentScript === 'tracking_audit.php',
    ],
    [
        'id'        => 'purchases',
        'title'     => 'Purchase Monitor',
        'icon'      => 'bi-bag-check',
        'href'      => $isTrackingDir ? 'purchases.php' : 'tracking_purchases.php',
        'is_active' => ($isTrackingDir && $currentScript === 'purchases.php') || $currentScript === 'tracking_purchases.php',
    ],
    [
        'id'        => 'errors',
        'title'     => 'Error Center',
        'icon'      => 'bi-exclamation-octagon',
        'href'      => $isTrackingDir ? 'errors.php' : 'tracking_errors.php',
        'is_active' => ($isTrackingDir && $currentScript === 'errors.php') || $currentScript === 'tracking_errors.php',
    ],
];
?>
<div class="flex items-center gap-2 border-b border-gray-200 mb-8 overflow-x-auto">
    <?php foreach ($navItems as $item): ?>
        <a href="<?= htmlspecialchars($item['href']) ?>"
           class="px-4 py-3 text-sm font-bold border-b-2 flex items-center gap-2 whitespace-nowrap transition-colors <?= $item['is_active'] ? 'border-black text-black' : 'border-transparent text-gray-500 hover:text-black hover:border-gray-300' ?>">
            <i class="bi <?= $item['icon'] ?>"></i> <?= htmlspecialchars($item['title']) ?>
        </a>
    <?php endforeach; ?>
</div>
