<?php
/**
 * GARBALIA Admin Tracking API Handler
 * Handles AJAX requests for diagnostic testing, route audits,
 * purchase retries, event inspections, queue processing, and integration toggles.
 */

require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/page_access.php';
require_once __DIR__ . '/../includes/csrf_helper.php';
require_once __DIR__ . '/../../includes/tracking/Tracking.php';
require_once __DIR__ . '/../../includes/tracking/DiagnosticService.php';
require_once __DIR__ . '/../../includes/tracking/AuditService.php';

pommy_require_page_access($pdo, 'manage_tracking', null, true);
GarbaliaTracking::init($pdo);

$action = $_GET['action'] ?? ($_POST['action'] ?? '');

if ($action === 'export_audit_csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="garbalia_tracking_audit_' . date('Y-m-d_His') . '.csv"');
    echo GarbaliaAuditService::exportCsv($pdo);
    exit;
}

header('Content-Type: application/json; charset=utf-8');

try {
    switch ($action) {
        case 'test_single':
            $testKey = $_GET['test'] ?? ($_POST['test'] ?? '');
            switch ($testKey) {
                case 'gtm':
                    $res = GarbaliaDiagnosticService::testGtm($pdo);
                    break;
                case 'ga4':
                    $res = GarbaliaDiagnosticService::testGa4($pdo);
                    break;
                case 'meta':
                    $res = GarbaliaDiagnosticService::testMetaPixel($pdo);
                    break;
                case 'tiktok':
                    $res = GarbaliaDiagnosticService::testTikTokPixel($pdo);
                    break;
                case 'google_ads':
                    $res = GarbaliaDiagnosticService::testGoogleAds($pdo);
                    break;
                case 'datalayer':
                    $res = GarbaliaDiagnosticService::testDataLayer($pdo);
                    break;
                case 'purchase':
                    $res = GarbaliaDiagnosticService::testPurchaseEvent($pdo);
                    break;
                case 'server_side':
                    $res = GarbaliaDiagnosticService::testServerSideDelivery($pdo);
                    break;
                default:
                    echo json_encode(['ok' => false, 'error' => 'Unknown test key: ' . htmlspecialchars($testKey)]);
                    exit;
            }
            echo json_encode(['ok' => true, 'result' => $res]);
            exit;

        case 'run_health_check':
            $health = GarbaliaDiagnosticService::runHealthCheck($pdo);
            echo json_encode(['ok' => true, 'health' => $health]);
            exit;

        case 'scan_audit':
            $onlyFailed = (isset($_GET['only_failed']) && $_GET['only_failed'] === '1');
            $results = GarbaliaAuditService::scanAll($pdo, $onlyFailed);
            echo json_encode(['ok' => true, 'total' => count($results), 'results' => $results]);
            exit;

        case 'get_event_details':
            $id = (int)($_GET['id'] ?? 0);
            $stmt = $pdo->prepare("SELECT * FROM tracking_events_log WHERE id = ? LIMIT 1");
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                echo json_encode(['ok' => false, 'error' => 'Event not found']);
                exit;
            }
            $row['payload'] = json_decode((string)($row['payload_json'] ?? '[]'), true);
            $row['destinations'] = json_decode((string)($row['destinations_json'] ?? '[]'), true);
            echo json_encode(['ok' => true, 'event' => $row]);
            exit;

        case 'process_queue':
            pommy_require_csrf('POST', true);
            $batch = isset($_POST['limit']) ? (int)$_POST['limit'] : 20;
            $res = GarbaliaTracking::processQueue($batch, $pdo);
            echo json_encode(['ok' => true, 'result' => $res]);
            exit;

        case 'retry_purchase':
            pommy_require_csrf();
            $orderId = (int)($_POST['order_id'] ?? 0);
            if ($orderId <= 0) {
                echo json_encode(['ok' => false, 'error' => 'Invalid order ID']);
                exit;
            }
            $res = GarbaliaTracking::trackServerPurchase($orderId, $pdo, true);
            echo json_encode($res);
            exit;

        case 'get_purchase_logs':
            $orderId = (int)($_GET['order_id'] ?? 0);
            $stmt = $pdo->prepare("SELECT * FROM tracking_purchase_deliveries WHERE order_id = ? LIMIT 1");
            $stmt->execute([$orderId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                echo json_encode(['ok' => false, 'error' => 'Purchase delivery record not found']);
                exit;
            }
            $row['responses'] = json_decode((string)($row['response_logs'] ?? '[]'), true);
            echo json_encode(['ok' => true, 'delivery' => $row]);
            exit;

        case 'toggle_integration':
            pommy_require_csrf();
            $key = trim((string)($_POST['key'] ?? ''));
            $status = (int)($_POST['status'] ?? 0);

            $stmt = $pdo->prepare("UPDATE tracking_integrations SET is_enabled = ?, updated_at = NOW() WHERE integration_key = ?");
            $res = $stmt->execute([$status, $key]);

            // Sync with settings table
            $settingMap = [
                'gtm'         => 'gtm_enabled',
                'ga4'         => 'ga4_enabled',
                'meta'        => 'meta_capi_enabled',
                'tiktok'      => 'tiktok_events_api_enabled',
                'google_ads'  => 'google_ads_enabled',
                'gsc'         => 'gsc_enabled',
                'server_side' => 'server_side_enabled',
            ];
            if (isset($settingMap[$key])) {
                GarbaliaTracking::setSetting($settingMap[$key], (string)$status);
            }

            echo json_encode(['ok' => $res]);
            exit;

        default:
            echo json_encode(['ok' => false, 'error' => 'Invalid API action']);
            exit;
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Internal server error']);
    exit;
}
