<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

header('Cache-Control: no-store, no-cache, must-revalidate, private');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

$orderRef = trim((string)($_GET['order'] ?? ''));
$orderIdParam = (int)($_GET['id'] ?? 0);

if ($orderRef !== '') {
    $stmt = $pdo->prepare('SELECT id, order_number, session_id, email, receipt_path FROM orders WHERE order_number = ? LIMIT 1');
    $stmt->execute([$orderRef]);
} elseif ($orderIdParam > 0) {
    $stmt = $pdo->prepare('SELECT id, order_number, session_id, email, receipt_path FROM orders WHERE id = ? LIMIT 1');
    $stmt->execute([$orderIdParam]);
} else {
    http_response_code(400);
    exit('Bad request.');
}

$order = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$order) {
    http_response_code(404);
    exit('Not found.');
}

$curSession = session_id();
$ownedOrders = is_array($_SESSION['gw_owned_orders'] ?? null) ? $_SESSION['gw_owned_orders'] : [];
$sessUser = is_array($_SESSION['gw_user'] ?? null) ? $_SESSION['gw_user'] : [];
$sessRole = strtolower((string)($sessUser['role'] ?? ''));

$authorized = false;
if (in_array($sessRole, ['admin', 'super_admin'], true)) {
    $authorized = true;
} elseif (!empty($order['session_id']) && hash_equals((string)$order['session_id'], $curSession)) {
    $authorized = true;
} elseif (in_array((string)$order['order_number'], $ownedOrders, true)) {
    $authorized = true;
} elseif (!empty($sessUser['email']) && !empty($order['email']) && strcasecmp((string)$sessUser['email'], (string)$order['email']) === 0) {
    $authorized = true;
}

if (!$authorized) {
    http_response_code(403);
    exit('Forbidden.');
}

$relPath = ltrim(str_replace('\\', '/', trim((string)($order['receipt_path'] ?? ''))), '/');
if ($relPath === '' || strpos($relPath, '..') !== false) {
    http_response_code(404);
    exit('Receipt not found.');
}

$receiptsBase = realpath(gwProjectRoot() . '/uploads/receipts');
$fullPath = realpath(gwProjectRoot() . '/' . $relPath);
if ($receiptsBase === false || $fullPath === false || strpos($fullPath, $receiptsBase . DIRECTORY_SEPARATOR) !== 0 || !is_file($fullPath)) {
    http_response_code(404);
    exit('Receipt file not found.');
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = (string)$finfo->file($fullPath);
$allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
if (!in_array($mime, $allowedMimes, true)) {
    http_response_code(403);
    exit('Unsupported file type.');
}

$safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($fullPath));
header('Content-Type: ' . $mime);
header('Content-Length: ' . (string)filesize($fullPath));
header('Content-Disposition: inline; filename="' . $safeName . '"');
readfile($fullPath);
exit;
