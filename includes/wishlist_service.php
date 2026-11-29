<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

if (!function_exists('gwCurrentCustomerId')) {
    function gwCurrentCustomerId(): int
    {
        return !empty($_SESSION['gw_user']['id']) ? (int)$_SESSION['gw_user']['id'] : 0;
    }
}

if (!function_exists('gwGetWishlistProductIds')) {
    function gwGetWishlistProductIds(PDO $pdo, ?int $userId = null): array
    {
        static $cache = [];
        $uid = $userId !== null ? $userId : gwCurrentCustomerId();
        if ($uid <= 0) {
            return [];
        }
        if (isset($cache[$uid])) {
            return $cache[$uid];
        }
        try {
            $stmt = $pdo->prepare('
                SELECT w.product_id
                FROM wishlists w
                INNER JOIN products p ON p.id = w.product_id AND p.is_active = 1
                WHERE w.user_id = ?
                ORDER BY w.created_at DESC, w.id DESC
            ');
            $stmt->execute([$uid]);
            $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
            $cache[$uid] = $ids;
            return $ids;
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('gwGetWishlistCount')) {
    function gwGetWishlistCount(PDO $pdo, ?int $userId = null): int
    {
        return count(gwGetWishlistProductIds($pdo, $userId));
    }
}

if (!function_exists('gwGetWishlistProducts')) {
    function gwGetWishlistProducts(PDO $pdo, int $userId): array
    {
        if ($userId <= 0) {
            return [];
        }
        $stmt = $pdo->prepare('
            SELECT p.*,
                   w.created_at AS wishlisted_at,
                   c.slug AS cat_slug,
                   COALESCE(NULLIF(c.name_en, ""), c.name_ar, "Collection") AS cat_en,
                   COALESCE(NULLIF(c.name_ar, ""), c.name_en, "مجموعة") AS cat_ar,
                   (SELECT pm.src FROM product_media pm WHERE pm.product_id = p.id AND pm.media_type = "img" ORDER BY pm.sort_order ASC, pm.id ASC LIMIT 1) AS main_img
            FROM wishlists w
            INNER JOIN products p ON p.id = w.product_id AND p.is_active = 1
            LEFT JOIN categories c ON c.id = p.category_id
            WHERE w.user_id = ?
            ORDER BY w.created_at DESC, w.id DESC
        ');
        $stmt->execute([$userId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if ($rows) {
            $ids = array_map(static fn($r) => (int)$r['id'], $rows);
            $in = implode(',', array_fill(0, count($ids), '?'));
            $swStmt = $pdo->prepare("SELECT product_id, swatch_hex FROM product_colorways WHERE product_id IN ($in) ORDER BY sort_order ASC, id ASC");
            $swStmt->execute($ids);
            $swMap = [];
            foreach ($swStmt->fetchAll(PDO::FETCH_ASSOC) as $sw) {
                $swMap[(int)$sw['product_id']][] = (string)$sw['swatch_hex'];
            }
            foreach ($rows as &$r) {
                $r['swatches'] = $swMap[(int)$r['id']] ?? [];
            }
            unset($r);
        }
        return $rows;
    }
}

if (!function_exists('gwAddWishlistItem')) {
    function gwAddWishlistItem(PDO $pdo, int $userId, int $productId): array
    {
        if ($userId <= 0) {
            return ['ok' => false, 'error' => 'auth_required'];
        }
        if ($productId <= 0) {
            return ['ok' => false, 'error' => 'invalid_product'];
        }
        $pStmt = $pdo->prepare('SELECT id, name_en, base_price FROM products WHERE id = ? AND is_active = 1 LIMIT 1');
        $pStmt->execute([$productId]);
        $prod = $pStmt->fetch(PDO::FETCH_ASSOC);
        if (!$prod) {
            return ['ok' => false, 'error' => 'product_not_found'];
        }
        $ins = $pdo->prepare('INSERT IGNORE INTO wishlists (user_id, product_id) VALUES (?, ?)');
        $ins->execute([$userId, $productId]);

        $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM wishlists w INNER JOIN products p ON p.id = w.product_id AND p.is_active = 1 WHERE w.user_id = ?');
        $cntStmt->execute([$userId]);
        $count = (int)$cntStmt->fetchColumn();

        return [
            'ok' => true,
            'saved' => true,
            'action' => 'added',
            'product_id' => $productId,
            'product_name' => (string)$prod['name_en'],
            'product_price' => (float)$prod['base_price'],
            'count' => $count,
        ];
    }
}

if (!function_exists('gwRemoveWishlistItem')) {
    function gwRemoveWishlistItem(PDO $pdo, int $userId, int $productId): array
    {
        if ($userId <= 0) {
            return ['ok' => false, 'error' => 'auth_required'];
        }
        if ($productId <= 0) {
            return ['ok' => false, 'error' => 'invalid_product'];
        }
        $del = $pdo->prepare('DELETE FROM wishlists WHERE user_id = ? AND product_id = ?');
        $del->execute([$userId, $productId]);

        $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM wishlists w INNER JOIN products p ON p.id = w.product_id AND p.is_active = 1 WHERE w.user_id = ?');
        $cntStmt->execute([$userId]);
        $count = (int)$cntStmt->fetchColumn();

        return [
            'ok' => true,
            'saved' => false,
            'action' => 'removed',
            'product_id' => $productId,
            'count' => $count,
        ];
    }
}
