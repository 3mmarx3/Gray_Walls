<?php


if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


function pommy_get_page_permission_map(): array {
    return [
        'index.php'                  => ['view_dashboard'],
        'orders.php'                 => ['manage_orders'],
        'order_details.php'          => ['manage_orders'],
        'products.php'               => ['manage_products'],
        'add_product.php'            => ['manage_products'],
        'edit_product.php'           => ['manage_products'],
        'brands.php'                 => ['manage_products', 'manage_categories'],
        'category_products.php'      => ['manage_categories', 'manage_products'],
        'categories.php'             => ['manage_categories'],
        'customers.php'              => ['manage_customers'],
        'customer_profile.php'       => ['manage_customers'],
        'emails.php'                 => ['manage_customers'],
        'customer_reviews.php'       => ['manage_reviews'],
        'shipping.php'               => ['manage_shipping'],
        'manual_order.php'           => ['create_manual_orders'],
        'daily_orders.php'           => ['manage_daily_orders'],
        'export_orders.php'          => ['manage_orders'],
        'export_excel.php'           => ['manage_orders'],
        'coupons.php'                => ['manage_coupons'],
        'product_offers.php'         => ['manage_offers'],
        'advertisements.php'         => ['manage_banners'],
        'banners.php'                => ['manage_banners'],
        'analytics.php'              => ['manage_analytics'],
        'abandoned_carts.php'        => ['manage_abandoned_carts'],
        'manage_top_bar.php'         => ['manage_top_bar'],
        'admins.php'                 => ['manage_admins'],
        'tracking.php'               => ['manage_tracking'],
        'tracking_settings.php'      => ['manage_tracking'],
        'tracking_events.php'        => ['manage_tracking'],
        'tracking_test.php'          => ['manage_tracking'],
        'tracking_audit.php'         => ['manage_tracking'],
        'tracking_purchases.php'     => ['manage_tracking'],
        'tracking_errors.php'        => ['manage_tracking'],
        'tracking_api.php'           => ['manage_tracking'],
        'settings.php'               => ['manage_tracking'],
        'events.php'                 => ['manage_tracking'],
        'test.php'                   => ['manage_tracking'],
        'audit.php'                  => ['manage_tracking'],
        'purchases.php'              => ['manage_tracking'],
        'errors.php'                 => ['manage_tracking'],
    ];
}


function pommy_has_current_script_permission(PDO $pdo, int $admin_id): bool {
    $script = $_SERVER['PHP_SELF'] ?? ($_SERVER['SCRIPT_NAME'] ?? '');
    $current_page = basename($script);
    $map = pommy_get_page_permission_map();

    if (strpos($script, '/admin/tracking/') !== false) {
        $allowed = ['manage_tracking'];
    } elseif (!isset($map[$current_page])) {
        return false;
    } else {
        $allowed = $map[$current_page];
    }

    $adminPerms = pommy_get_admin_permissions($pdo, $admin_id);
    foreach ($allowed as $allowed_perm) {
        if (in_array($allowed_perm, $adminPerms, true)) {
            return true;
        }
    }

    return false;
}


function pommy_admin_base(): string {
    $script = $_SERVER['SCRIPT_NAME'] ?? '';
    $adminPos = strpos($script, '/admin/');
    if ($adminPos !== false) {
        return substr($script, 0, $adminPos + 7);
    }
    return '/admin/';
}

function pommy_get_first_allowed_url(PDO $pdo, int $admin_id): string {
    $base = pommy_admin_base();
    if ($admin_id <= 0) {
        return $base . 'auth/login.php';
    }
    if (pommy_is_super_admin($pdo, $admin_id)) {
        return $base . 'index.php';
    }

    $adminPerms = pommy_get_admin_permissions($pdo, $admin_id);
    $map = pommy_get_page_permission_map();
    $routes = [
        'view_dashboard'         => $base . 'index.php',
        'manage_orders'          => $base . 'pages/orders.php',
        'manage_products'        => $base . 'pages/products.php',
        'manage_categories'      => $base . 'pages/categories.php',
        'manage_customers'       => $base . 'pages/customers.php',
        'manage_reviews'         => $base . 'pages/customer_reviews.php',
        'manage_shipping'        => $base . 'pages/shipping.php',
        'create_manual_orders'   => $base . 'pages/manual_order.php',
        'manage_daily_orders'    => $base . 'pages/daily_orders.php',
        'manage_coupons'         => $base . 'pages/coupons.php',
        'manage_offers'          => $base . 'pages/product_offers.php',
        'manage_banners'         => $base . 'pages/advertisements.php',
        'manage_analytics'       => $base . 'pages/analytics.php',
        'manage_abandoned_carts' => $base . 'pages/abandoned_carts.php',
        'manage_top_bar'         => $base . 'pages/manage_top_bar.php',
        'manage_admins'          => $base . 'pages/admins.php',
        'manage_tracking'        => $base . 'tracking/index.php',
    ];

    foreach ($routes as $perm => $url) {
        if (in_array($perm, $adminPerms, true)) {
            return $url;
        }
    }

    return $base . 'index.php';
}

function pommy_is_super_admin(PDO $pdo, int $admin_id): bool {
    static $cache = [];
    if (isset($cache[$admin_id])) {
        return $cache[$admin_id];
    }
    if ($admin_id <= 0) {
        return false;
    }
    try {
        $stmt = $pdo->prepare("SELECT is_super_admin FROM admins WHERE id = ? LIMIT 1");
        $stmt->execute([$admin_id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $is_super = $row && (int)$row['is_super_admin'] === 1;
        $cache[$admin_id] = $is_super;
        return $is_super;
    } catch (Throwable $e) {
        return false;
    }
}

function pommy_get_admin_permissions(PDO $pdo, int $admin_id): array {
    static $perm_cache = [];
    if (isset($perm_cache[$admin_id])) {
        return $perm_cache[$admin_id];
    }
    if ($admin_id <= 0) {
        return [];
    }

    try {
        $stmt = $pdo->prepare("
            SELECT p.name 
            FROM permissions p
            INNER JOIN admin_permissions ap ON p.id = ap.permission_id
            WHERE ap.admin_id = ?
        ");
        $stmt->execute([$admin_id]);
        $perms = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $perm_cache[$admin_id] = is_array($perms) ? $perms : [];
        return $perm_cache[$admin_id];
    } catch (Throwable $e) {
        return [];
    }
}

function pommy_has_permission(PDO $pdo, $arg2, $arg3 = null): bool {
    if (is_numeric($arg2) && $arg3 !== null) {
        $admin_id = (int)$arg2;
        $permission = $arg3;
    } elseif (is_string($arg2) || is_array($arg2)) {
        $permission = $arg2;
        $admin_id = is_numeric($arg3) ? (int)$arg3 : (int)($_SESSION['admin_id'] ?? 0);
    } else {
        $admin_id = (int)$arg2;
        $permission = $arg3;
    }

    if ($admin_id <= 0) {
        return false;
    }

    if (pommy_is_super_admin($pdo, $admin_id)) {
        return true;
    }

    $adminPerms = pommy_get_admin_permissions($pdo, $admin_id);

    if (is_array($permission)) {
        foreach ($permission as $p) {
            if (in_array($p, $adminPerms, true)) {
                return true;
            }
        }
        return false;
    }

    return in_array($permission, $adminPerms, true);
}

function pommy_require_page_access(PDO $pdo, $arg2, $arg3 = null, bool $jsonResponse = false): void {
    if (is_numeric($arg2) && $arg3 !== null && !is_bool($arg3)) {
        $admin_id = (int)$arg2;
        $permission = $arg3;
    } else {
        $permission = $arg2;
        $admin_id = (int)($_SESSION['admin_id'] ?? 0);
        if (is_bool($arg3)) {
            $jsonResponse = $arg3;
        }
    }

    if ($admin_id <= 0) {
        if ($jsonResponse) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => 'Unauthenticated']);
            exit();
        }
        header("Location: " . pommy_admin_base() . "auth/login.php");
        exit();
    }

    if (!pommy_has_permission($pdo, $admin_id, $permission) && !pommy_has_current_script_permission($pdo, $admin_id)) {
        http_response_code(403);
        if ($jsonResponse) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => 'Unauthorized: Insufficient permissions']);
            exit();
        }
        $fallback_url = pommy_get_first_allowed_url($pdo, $admin_id);
        pommy_render_unauthorized_page($permission, $fallback_url);
        exit();
    }
}

function pommy_require_super_admin(PDO $pdo, $admin_id = null, bool $jsonResponse = false): void {
    if (is_bool($admin_id)) {
        $jsonResponse = $admin_id;
        $admin_id = null;
    }
    $aid = $admin_id !== null ? (int)$admin_id : (int)($_SESSION['admin_id'] ?? 0);

    if ($aid <= 0) {
        if ($jsonResponse) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => 'Unauthenticated']);
            exit();
        }
        header("Location: " . pommy_admin_base() . "auth/login.php");
        exit();
    }

    if (!pommy_is_super_admin($pdo, $aid) && !pommy_has_current_script_permission($pdo, $aid)) {
        http_response_code(403);
        if ($jsonResponse) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => 'Unauthorized: Super Admin required']);
            exit();
        }
        $fallback_url = pommy_get_first_allowed_url($pdo, $aid);
        pommy_render_unauthorized_page('super_admin', $fallback_url);
        exit();
    }
}

function pommy_render_unauthorized_page($required = '', string $fallback_url = '/admin/index.php'): void {
    ?>
    <!DOCTYPE html>
    <html lang="ar" dir="rtl">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>غير مصرح بالدخول — GARBALIA</title>
        <script src="https://cdn.tailwindcss.com"></script>
        <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800;900&display=swap" rel="stylesheet">
        <style>body { font-family: 'Cairo', sans-serif; }</style>
    </head>
    <body class="bg-white text-black flex items-center justify-center min-h-screen p-6">
        <div class="max-w-md w-full bg-white p-6 text-center">
            <div class="w-16 h-16 bg-gray-50 text-black flex items-center justify-center mx-auto mb-6">
                <svg width="28" height="28" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <circle cx="12" cy="12" r="10"></circle>
                    <line x1="4.93" y1="4.93" x2="19.07" y2="19.07"></line>
                </svg>
            </div>
            <h1 class="text-2xl font-black text-black mb-2">عذراً، لا تملك صلاحية الوصول</h1>
            <p class="text-sm font-bold text-gray-400 mb-8 leading-relaxed">
                حسابك الحالي لا يمتلك الإذن الكافي لعرض هذه الصفحة أو تنفيذ هذا الإجراء.
            </p>
            <div class="flex gap-3">
                <a href="<?= htmlspecialchars($fallback_url, ENT_QUOTES, 'UTF-8') ?>" class="flex-1 py-3.5 px-5 bg-black hover:bg-gray-800 text-white font-bold text-xs tracking-wider uppercase transition-colors">
                    العودة للصفحة الرئيسية
                </a>
                <a href="javascript:history.back()" class="py-3.5 px-6 bg-gray-100 hover:bg-gray-200 text-black font-bold text-xs transition-colors">
                    السابق
                </a>
            </div>
        </div>
    </body>
    </html>
    <?php
}