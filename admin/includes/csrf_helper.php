<?php

$sessionHelper = dirname(dirname(__DIR__)) . '/includes/session.php';
if (file_exists($sessionHelper)) {
    require_once $sessionHelper;
} elseif (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function pommy_csrf_token(): string {
    $now = time();
    if (!isset($_SESSION['csrf_token_history']) || !is_array($_SESSION['csrf_token_history'])) {
        $_SESSION['csrf_token_history'] = [];
    }

    
    foreach ($_SESSION['csrf_token_history'] as $t => $ts) {
        if ($now - $ts > 900) {
            unset($_SESSION['csrf_token_history'][$t]);
        }
    }

    $existingToken = $_SESSION['admin_csrf_token'] ?? ($_SESSION['csrf_token'] ?? null);
    if (empty($existingToken) || !is_string($existingToken) || strlen($existingToken) !== 64) {
        $token = bin2hex(random_bytes(32));
        $_SESSION['admin_csrf_token'] = $token;
        $_SESSION['csrf_token'] = $token;
        $_SESSION['csrf_token_history'][$token] = $now;
    } else {
        $token = $existingToken;
        $_SESSION['admin_csrf_token'] = $token;
        $_SESSION['csrf_token'] = $token;
        $_SESSION['csrf_token_history'][$token] = $now;
    }

    return $token;
}

function pommy_csrf_input(): string {
    $token = pommy_csrf_token();
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">';
}

if (!function_exists('pommy_csrf_field')) {
    function pommy_csrf_field(): string {
        return pommy_csrf_input();
    }
}

if (!function_exists('pommy_generate_csrf_token')) {
    function pommy_generate_csrf_token(): string {
        return pommy_csrf_token();
    }
}

function pommy_verify_csrf_token(?string $submittedToken): bool {
    if (empty($submittedToken) || !is_string($submittedToken)) {
        return false;
    }

    $now = time();
    $validTokens = [];

    if (!empty($_SESSION['admin_csrf_token']) && is_string($_SESSION['admin_csrf_token'])) {
        $validTokens[] = $_SESSION['admin_csrf_token'];
    }
    if (!empty($_SESSION['csrf_token']) && is_string($_SESSION['csrf_token'])) {
        $validTokens[] = $_SESSION['csrf_token'];
    }

    if (!empty($_SESSION['csrf_token_history']) && is_array($_SESSION['csrf_token_history'])) {
        foreach ($_SESSION['csrf_token_history'] as $tok => $ts) {
            if (is_string($tok) && ($now - (int)$ts <= 900)) {
                $validTokens[] = $tok;
            }
        }
    }

    $validTokens = array_values(array_unique($validTokens));
    if (empty($validTokens)) {
        return false;
    }

    foreach ($validTokens as $expected) {
        if (hash_equals($expected, $submittedToken)) {
            return true;
        }
    }

    return false;
}

function pommy_require_csrf($methodOrJson = false, bool $jsonResponse = false): void {
    $isJson = ($methodOrJson === true || $jsonResponse === true);

    if (is_string($methodOrJson) && in_array(strtoupper($methodOrJson), ['POST', 'GET', 'PUT', 'DELETE'], true)) {
        if ($_SERVER['REQUEST_METHOD'] !== strtoupper($methodOrJson)) {
            http_response_code(405);
            if ($isJson) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'error' => 'Method Not Allowed']);
                exit();
            }
            die('خطأ أمني: نوع الطلب غير مسموح.');
        }
    }

    $token = $_POST['csrf_token']
        ?? ($_POST['token']
        ?? ($_GET['csrf_token']
        ?? ($_GET['token']
        ?? ($_SERVER['HTTP_X_CSRF_TOKEN']
        ?? ($_SERVER['HTTP_X_XSRF_TOKEN']
        ?? ($_SERVER['HTTP_CSRF_TOKEN'] ?? null))))));

    if (empty($token) && in_array($_SERVER['REQUEST_METHOD'], ['POST', 'PUT', 'DELETE'], true)) {
        $rawInput = file_get_contents('php://input');
        if (!empty($rawInput)) {
            $json = json_decode($rawInput, true);
            if (is_array($json)) {
                $token = $json['csrf_token'] ?? ($json['token'] ?? null);
            }
        }
    }

    if (!pommy_verify_csrf_token($token)) {
        http_response_code(403);
        if ($isJson) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => 'Invalid or expired CSRF security token']);
            exit();
        }
        die('خطأ أمني: رمز الحماية من تزوير الطلبات (CSRF) غير صالح أو منتهي الصلاحية. يرجى إعادة تحميل الصفحة والمحاولة مرة أخرى.');
    }
}
