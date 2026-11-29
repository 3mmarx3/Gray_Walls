<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/wishlist_service.php';

header('Content-Type: application/json; charset=utf-8');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$userId = gwCurrentCustomerId();

if ($method === 'GET') {
    $action = (string)($_GET['action'] ?? 'list');
    if ($action === 'count') {
        echo json_encode(['ok' => true, 'authenticated' => $userId > 0, 'count' => gwGetWishlistCount($pdo, $userId)]);
        exit;
    }
    if ($action === 'check') {
        $pid = (int)($_GET['product_id'] ?? 0);
        $ids = gwGetWishlistProductIds($pdo, $userId);
        echo json_encode(['ok' => true, 'authenticated' => $userId > 0, 'product_id' => $pid, 'saved' => in_array($pid, $ids, true), 'count' => count($ids)]);
        exit;
    }
    if ($userId <= 0) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'auth_required' => true, 'ids' => [], 'count' => 0]);
        exit;
    }
    $ids = gwGetWishlistProductIds($pdo, $userId);
    echo json_encode(['ok' => true, 'ids' => $ids, 'count' => count($ids)]);
    exit;
}

if ($method !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'method_not_allowed']);
    exit;
}

$raw = file_get_contents('php://input');
$json = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
$input = is_array($json) ? $json : $_POST;

$action = (string)($input['action'] ?? 'toggle');
$productId = (int)($input['product_id'] ?? 0);
$csrf = (string)($input['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));

if ($userId <= 0) {
    http_response_code(401);
    $next = trim((string)($input['next'] ?? ''));
    $safeNext = ($next !== '' && strpos($next, '://') === false && strpos($next, '//') !== 0) ? ('?next=' . rawurlencode($next)) : '';
    echo json_encode([
        'ok' => false,
        'auth_required' => true,
        'error' => 'Please sign in to save items to your wishlist.',
        'login_url' => gwUrl('auth/login.php') . $safeNext,
    ]);
    exit;
}

if (!gwVerifyCsrf($csrf)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'invalid_csrf']);
    exit;
}

if ($productId <= 0) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'invalid_product']);
    exit;
}

try {
    if ($action === 'add') {
        $res = gwAddWishlistItem($pdo, $userId, $productId);
    } elseif ($action === 'remove') {
        $res = gwRemoveWishlistItem($pdo, $userId, $productId);
    } else {
        // toggle
        $chk = $pdo->prepare('SELECT 1 FROM wishlists WHERE user_id = ? AND product_id = ? LIMIT 1');
        $chk->execute([$userId, $productId]);
        $res = $chk->fetchColumn()
            ? gwRemoveWishlistItem($pdo, $userId, $productId)
            : gwAddWishlistItem($pdo, $userId, $productId);
    }

    if (empty($res['ok'])) {
        http_response_code(($res['error'] ?? '') === 'product_not_found' ? 404 : 400);
    }
    echo json_encode($res, JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'server_error']);
}
