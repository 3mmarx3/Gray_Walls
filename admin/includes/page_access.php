<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';

function gw_current_admin_id(): int {
    if (!empty($_SESSION['gw_user']['id'])) {
        return (int)$_SESSION['gw_user']['id'];
    }
    return (int)($_SESSION['admin_id'] ?? 0);
}

function gw_is_authenticated_admin(PDO $pdo): bool {
    $role = strtolower((string)($_SESSION['gw_user']['role'] ?? ''));
    $uid = gw_current_admin_id();
    if ($uid <= 0) {
        return false;
    }
    if (in_array($role, ['admin', 'super_admin'], true)) {
        $_SESSION['admin_id'] = $uid;
        return true;
    }
    try {
        $st = $pdo->prepare("SELECT id, full_name, email, role FROM users WHERE id = ? AND is_active = 1 AND role IN ('admin', 'super_admin') LIMIT 1");
        $st->execute([$uid]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $_SESSION['gw_user'] = [
                'id' => (int)$row['id'],
                'full_name' => (string)$row['full_name'],
                'email' => (string)$row['email'],
                'role' => (string)$row['role'],
            ];
            $_SESSION['admin_id'] = (int)$row['id'];
            return true;
        }
    } catch (Throwable $e) {
    }
    return false;
}

function pommy_admin_base(): string {
    return gwBasePath() . 'admin/';
}

function pommy_is_super_admin(PDO $pdo, int $admin_id): bool {
    return gw_is_authenticated_admin($pdo);
}

function pommy_get_admin_permissions(PDO $pdo, int $admin_id): array {
    return gw_is_authenticated_admin($pdo) ? ['*'] : [];
}

function pommy_has_permission(PDO $pdo, $arg2, $arg3 = null): bool {
    return gw_is_authenticated_admin($pdo);
}

function pommy_has_current_script_permission(PDO $pdo, int $admin_id): bool {
    return gw_is_authenticated_admin($pdo);
}

function pommy_get_first_allowed_url(PDO $pdo, int $admin_id): string {
    return gw_is_authenticated_admin($pdo) ? (pommy_admin_base() . 'index.php') : (pommy_admin_base() . 'auth/login.php');
}

function pommy_require_page_access(PDO $pdo, $arg2 = '', $arg3 = null, bool $jsonResponse = false): void {
    if (!headers_sent()) {
        header('Cache-Control: no-store, no-cache, must-revalidate, private');
        header('Pragma: no-cache');
    }
    if (is_bool($arg3)) {
        $jsonResponse = $arg3;
    }
    if (!gw_is_authenticated_admin($pdo)) {
        if ($jsonResponse) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'ok' => false, 'error' => 'Unauthenticated']);
            exit;
        }
        header('Location: ' . pommy_admin_base() . 'auth/login.php');
        exit;
    }
}

function pommy_require_super_admin(PDO $pdo, $admin_id = null, bool $jsonResponse = false): void {
    if (is_bool($admin_id)) {
        $jsonResponse = $admin_id;
    }
    pommy_require_page_access($pdo, 'super_admin', null, $jsonResponse);
}
