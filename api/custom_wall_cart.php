<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/custom_design_service.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'ok'      => false,
        'error'   => 'method_not_allowed',
        'message' => 'POST request required.',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$sessionId = session_id();
if ($sessionId === '') {
    http_response_code(500);
    echo json_encode([
        'ok'      => false,
        'error'   => 'session_unavailable',
        'message' => 'Shopping session could not be initialized.',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

try {
    $result = gwHandleCustomWallAddToCart($pdo, $_POST, $_FILES, $sessionId);
    $statusCode = (int)($result['httpCode'] ?? (!empty($result['ok']) ? 200 : 400));
    unset($result['httpCode']);
    http_response_code($statusCode);
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    error_log('[GrayWalls custom_wall_cart] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'ok'      => false,
        'error'   => 'server_error',
        'message' => 'Could not save your custom wall design right now. Please try again.',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
