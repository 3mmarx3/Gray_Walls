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

// Strict server-side purchase deduplication
if ($eventName === 'purchase' && GrayWallsTracking::isPurchaseAlreadyTracked($orderId, $orderNumber)) {
    echo json_encode(['ok' => true, 'deduplicated' => true]);
    exit;
}

$eventId = GrayWallsTracking::recordEvent($eventName, $params, 'browser', 'datalayer', $orderId, $orderNumber);
$serverResults = GrayWallsTracking::dispatchServerEvents($eventName, $params, $eventId);

echo json_encode(['ok' => true, 'event_id' => $eventId, 'server_dispatch' => $serverResults]);
