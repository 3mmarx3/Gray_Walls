<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/tracking/Tracking.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

if (!gwRateLimit('track_event', 60, 60)) {
    http_response_code(429);
    echo json_encode(['ok' => false, 'error' => 'Rate limit exceeded']);
    exit;
}

$raw = file_get_contents('php://input');
$data = json_decode((string)$raw, true);
if (!is_array($data)) {
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON']);
    exit;
}

$eventName = preg_replace('/[^a-z0-9_]/i', '', (string)($data['event_name'] ?? ''));
if ($eventName === '') {
    echo json_encode(['ok' => false, 'error' => 'Missing event_name']);
    exit;
}

GrayWallsTracking::init($pdo);
$enabled = GrayWallsTracking::getEnabledEvents();
if (!isset($enabled[$eventName])) {
    echo json_encode(['ok' => false, 'skipped' => true, 'reason' => 'Event disabled or unknown']);
    exit;
}

$params = is_array($data['params'] ?? null) ? $data['params'] : [];
$params['event_id'] = (string)($data['event_id'] ?? '');
$params['page_url'] = (string)($data['page_url'] ?? '');

$orderId = isset($params['order_id']) ? (int)$params['order_id'] : null;
$orderNumber = isset($params['transaction_id']) ? (string)$params['transaction_id'] : null;

if ($eventName === 'purchase') {
    $ordRow = null;
    if ($orderId && $orderId > 0) {
        $oSt = $pdo->prepare('SELECT id, order_number, grand_total, status FROM orders WHERE id = ? LIMIT 1');
        $oSt->execute([$orderId]);
        $ordRow = $oSt->fetch(PDO::FETCH_ASSOC) ?: null;
    } elseif ($orderNumber !== null && $orderNumber !== '') {
        $oSt = $pdo->prepare('SELECT id, order_number, grand_total, status FROM orders WHERE order_number = ? LIMIT 1');
        $oSt->execute([$orderNumber]);
        $ordRow = $oSt->fetch(PDO::FETCH_ASSOC) ?: null;
    }
    if (!$ordRow) {
        echo json_encode(['ok' => false, 'skipped' => true, 'reason' => 'Order not found']);
        exit;
    }
    $ordStatus = strtolower(trim((string)($ordRow['status'] ?? '')));
    if (in_array($ordStatus, ['cancelled', 'canceled', 'failed', 'refunded', 'rejected'], true)) {
        echo json_encode(['ok' => false, 'skipped' => true, 'reason' => 'Order not eligible for purchase event']);
        exit;
    }
    $orderId = (int)$ordRow['id'];
    $orderNumber = (string)$ordRow['order_number'];
    $params['order_id'] = $orderId;
    $params['transaction_id'] = $orderNumber;
    $params['value'] = round((float)$ordRow['grand_total'], 2);
    $params['currency'] = 'EGP';
    if (empty($params['event_id'])) {
        $params['event_id'] = 'gw_purchase_' . $orderNumber;
    }
    if (GrayWallsTracking::isPurchaseAlreadyTracked($orderId, $orderNumber)) {
        echo json_encode(['ok' => true, 'deduplicated' => true]);
        exit;
    }
}

$eventId = GrayWallsTracking::recordEvent($eventName, $params, 'browser', 'datalayer', $orderId, $orderNumber);
$serverResults = GrayWallsTracking::dispatchServerEvents($eventName, $params, $eventId);

echo json_encode(['ok' => true, 'event_id' => $eventId, 'server_dispatch' => $serverResults]);
