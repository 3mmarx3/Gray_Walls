<?php
declare(strict_types=1);

require_once __DIR__ . '/Tracking.php';

class GrayWallsDiagnosticService
{
    public static function testGtm(PDO $pdo): array
    {
        GrayWallsTracking::init($pdo);
        $enabled = GrayWallsTracking::getSetting('gtm_enabled', '0') === '1';
        $id = GrayWallsTracking::getSetting('gtm_container_id', '');
        $v = GrayWallsTracking::validateId('gtm', $id);
        $status = ($enabled && $v['valid']) ? 'pass' : ($enabled ? 'fail' : 'not_configured');
        return self::saveTest($pdo, 'gtm', $status, $enabled ? $v['reason'] : 'GTM is disabled. Enter a GTM-XXXXXXX ID and enable it to activate.');
    }

    public static function testGa4(PDO $pdo): array
    {
        GrayWallsTracking::init($pdo);
        $enabled = GrayWallsTracking::getSetting('ga4_enabled', '0') === '1';
        $id = GrayWallsTracking::getSetting('ga4_measurement_id', '');
        $v = GrayWallsTracking::validateId('ga4', $id);
        $status = ($enabled && $v['valid']) ? 'pass' : ($enabled ? 'fail' : 'not_configured');
        return self::saveTest($pdo, 'ga4', $status, $enabled ? $v['reason'] : 'GA4 is disabled. Enter a G-XXXXXXXXXX Measurement ID and enable it.');
    }

    public static function testMetaPixel(PDO $pdo): array
    {
        GrayWallsTracking::init($pdo);
        $enabled = GrayWallsTracking::getSetting('meta_pixel_enabled', '0') === '1' || GrayWallsTracking::getSetting('meta_capi_enabled', '0') === '1';
        $id = GrayWallsTracking::getSetting('meta_pixel_id', '');
        $v = GrayWallsTracking::validateId('meta', $id);
        $hasToken = GrayWallsTracking::getSetting('meta_capi_token', '') !== '';
        $msg = $enabled
            ? ($v['reason'] . ($hasToken ? ' · Server CAPI token stored securely' : ' · Client-side only (no CAPI token set)'))
            : 'Meta Pixel is disabled. Enter your Pixel ID when ready.';
        $status = ($enabled && $v['valid']) ? 'pass' : ($enabled ? 'fail' : 'not_configured');
        return self::saveTest($pdo, 'meta', $status, $msg);
    }

    public static function testTikTokPixel(PDO $pdo): array
    {
        GrayWallsTracking::init($pdo);
        $enabled = GrayWallsTracking::getSetting('tiktok_pixel_enabled', '0') === '1' || GrayWallsTracking::getSetting('tiktok_events_api_enabled', '0') === '1';
        $id = GrayWallsTracking::getSetting('tiktok_pixel_id', '');
        $v = GrayWallsTracking::validateId('tiktok', $id);
        $status = ($enabled && $v['valid']) ? 'pass' : ($enabled ? 'fail' : 'not_configured');
        return self::saveTest($pdo, 'tiktok', $status, $enabled ? $v['reason'] : 'TikTok Pixel is disabled. Enter your Pixel ID when ready.');
    }

    public static function testGoogleAds(PDO $pdo): array
    {
        GrayWallsTracking::init($pdo);
        $enabled = GrayWallsTracking::getSetting('google_ads_enabled', '0') === '1';
        $id = GrayWallsTracking::getSetting('google_ads_conversion_id', '');
        $v = GrayWallsTracking::validateId('google_ads', $id);
        $status = ($enabled && $v['valid']) ? 'pass' : ($enabled ? 'fail' : 'not_configured');
        return self::saveTest($pdo, 'google_ads', $status, $enabled ? $v['reason'] : 'Google Ads is disabled. Enter AW-XXXXXXXXXX when ready.');
    }

    public static function testPinterest(PDO $pdo): array
    {
        GrayWallsTracking::init($pdo);
        $enabled = GrayWallsTracking::getSetting('pinterest_enabled', '0') === '1';
        $id = GrayWallsTracking::getSetting('pinterest_tag_id', '');
        $v = GrayWallsTracking::validateId('pinterest', $id);
        $status = ($enabled && $v['valid']) ? 'pass' : ($enabled ? 'fail' : 'not_configured');
        return self::saveTest($pdo, 'pinterest', $status, $enabled ? $v['reason'] : 'Pinterest Tag is disabled.');
    }

    public static function testDataLayer(PDO $pdo): array
    {
        GrayWallsTracking::init($pdo);
        $events = GrayWallsTracking::getEnabledEvents();
        $headHtml = GrayWallsTracking::renderHeadScripts('/');
        $hasDataLayer = strpos($headHtml, 'window.dataLayer') !== false;
        $hasDispatcher = strpos($headHtml, 'window.gwTrack') !== false;
        $secretsLeaked = false;
        foreach (GrayWallsTracking::SECRET_KEYS as $sk) {
            $val = GrayWallsTracking::getSetting($sk, '');
            if ($val !== '' && strpos($headHtml, $val) !== false) {
                $secretsLeaked = true;
            }
        }
        $ok = $hasDataLayer && $hasDispatcher && !$secretsLeaked;
        return [
            'status' => $ok ? 'pass' : 'fail',
            'message' => $ok
                ? ('DataLayer & gwTrack dispatcher ready (' . count($events) . ' events enabled, 0 secrets exposed)')
                : 'DataLayer or secret protection check failed.',
            'checked_at' => date('Y-m-d H:i:s'),
        ];
    }

    public static function testPurchaseEvent(PDO $pdo): array
    {
        $receiptFile = dirname(__DIR__, 2) . '/pages/order_receipt.php';
        $hasHook = is_file($receiptFile) && strpos((string)file_get_contents($receiptFile), "gwTrack('purchase'") !== false;
        return [
            'status' => $hasHook ? 'pass' : 'warning',
            'message' => $hasHook
                ? 'Purchase event is wired strictly on order_receipt.php after order confirmation.'
                : 'Purchase event hook not yet detected on order_receipt.php.',
            'checked_at' => date('Y-m-d H:i:s'),
        ];
    }

    public static function testServerSideDelivery(PDO $pdo): array
    {
        GrayWallsTracking::init($pdo);
        $enabled = GrayWallsTracking::getSetting('server_side_enabled', '0') === '1';
        $metaTok = GrayWallsTracking::getSetting('meta_capi_token', '') !== '';
        $ttTok = GrayWallsTracking::getSetting('tiktok_api_token', '') !== '';
        $gaSec = GrayWallsTracking::getSetting('ga4_api_secret', '') !== '';
        if (!$enabled) {
            return ['status' => 'not_configured', 'message' => 'Server-side tracking is disabled.', 'checked_at' => date('Y-m-d H:i:s')];
        }
        $configured = [];
        if ($metaTok) $configured[] = 'Meta CAPI';
        if ($ttTok) $configured[] = 'TikTok Events API';
        if ($gaSec) $configured[] = 'GA4 Measurement Protocol';
        return [
            'status' => count($configured) > 0 ? 'pass' : 'warning',
            'message' => count($configured) > 0
                ? ('Server-side credentials configured for: ' . implode(', ', $configured))
                : 'Server-side enabled, but no API tokens have been entered yet.',
            'checked_at' => date('Y-m-d H:i:s'),
        ];
    }

    public static function runHealthCheck(PDO $pdo): array
    {
        return [
            'gtm' => self::testGtm($pdo),
            'ga4' => self::testGa4($pdo),
            'meta' => self::testMetaPixel($pdo),
            'tiktok' => self::testTikTokPixel($pdo),
            'google_ads' => self::testGoogleAds($pdo),
            'pinterest' => self::testPinterest($pdo),
            'datalayer' => self::testDataLayer($pdo),
            'purchase' => self::testPurchaseEvent($pdo),
            'server_side' => self::testServerSideDelivery($pdo),
        ];
    }

    private static function saveTest(PDO $pdo, string $key, string $status, string $message): array
    {
        try {
            $stmt = $pdo->prepare('UPDATE tracking_integrations SET status = ?, last_tested_at = NOW(), last_test_result = ? WHERE integration_key = ?');
            $stmt->execute([$status, $message, $key]);
        } catch (Throwable $e) {
        }
        return [
            'integration' => $key,
            'status' => $status,
            'message' => $message,
            'checked_at' => date('Y-m-d H:i:s'),
        ];
    }
}

if (!class_exists('GarbaliaDiagnosticService', false)) {
    class_alias(GrayWallsDiagnosticService::class, 'GarbaliaDiagnosticService');
}
