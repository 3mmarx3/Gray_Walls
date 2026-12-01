<?php
declare(strict_types=1);

require_once __DIR__ . '/session.php';
require_once __DIR__ . '/../config/db.php';

if (!function_exists('e')) {
    function e(?string $v): string {
        return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('gwProjectRoot')) {
    function gwProjectRoot(): string {
        return dirname(__DIR__);
    }
}

if (!function_exists('gwBasePath')) {
    function gwBasePath(): string {
        static $base = null;
        if ($base !== null) {
            return $base;
        }
        $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
        foreach (['/admin/tracking/', '/admin/pages/', '/admin/auth/', '/admin/api/', '/admin/', '/pages/', '/auth/', '/api/'] as $marker) {
            $pos = strpos($script, $marker);
            if ($pos !== false) {
                $base = rtrim(substr($script, 0, $pos), '/') . '/';
                return $base;
            }
        }
        $dir = rtrim(dirname($script), '/');
        $base = ($dir === '' || $dir === '.') ? '/' : ($dir . '/');
        return $base;
    }
}

if (!function_exists('gwUrl')) {
    function gwUrl(string $path = ''): string {
        $p = trim($path);
        if ($p === '' || $p === '#') {
            return gwBasePath();
        }
        if (preg_match('#^(https?://|mailto:|tel:|\#)#i', $p)) {
            return $p;
        }
        return gwBasePath() . ltrim($p, '/');
    }
}

if (!function_exists('gwImgUrl')) {
    function gwImgUrl(?string $src, int $w = 1200): string {
        $s = trim((string)$src);
        if ($s === '') {
            return 'https://images.unsplash.com/photo-1618220179428-22790b461013?auto=format&fit=crop&w=' . $w . '&q=75';
        }
        if (preg_match('#^https?://#i', $s)) {
            return $s;
        }
        if (strpos($s, '/') === 0) {
            return $s;
        }
        if (strpos($s, 'uploads/') === 0 || strpos($s, 'assets/') === 0 || strpos($s, 'logo/') === 0 || strpos($s, 'admin/uploads/') === 0) {
            return gwBasePath() . $s;
        }
        return 'https://images.unsplash.com/photo-' . rawurlencode($s) . '?auto=format&fit=crop&w=' . $w . '&q=75';
    }
}

if (!function_exists('gwVidUrl')) {
    function gwVidUrl(?string $src): string {
        $s = trim((string)$src);
        if ($s === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $s)) {
            return $s;
        }
        if (strpos($s, '/') === 0) {
            return $s;
        }
        if (strpos($s, 'uploads/') === 0 || strpos($s, 'assets/') === 0) {
            return gwBasePath() . $s;
        }
        return gwBasePath() . 'assets/videos/' . ltrim($s, '/');
    }
}

if (!function_exists('gwGetSiteSettings')) {
    function gwGetSiteSettings(PDO $pdo): array {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $cache = [];
        try {
            $rows = $pdo->query('SELECT setting_key, setting_value FROM site_settings')->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                $cache[(string)$r['setting_key']] = (string)$r['setting_value'];
            }
        } catch (Throwable $e) {
        }
        return $cache;
    }
}

if (!function_exists('gwSetting')) {
    function gwSetting(PDO $pdo, string $key, string $default = ''): string {
        $all = gwGetSiteSettings($pdo);
        return isset($all[$key]) && $all[$key] !== '' ? $all[$key] : $default;
    }
}

if (!function_exists('gwCsrfToken')) {
    function gwCsrfToken(): string {
        if (empty($_SESSION['gw_csrf']) || !is_string($_SESSION['gw_csrf'])) {
            $_SESSION['gw_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['gw_csrf'];
    }
}

if (!function_exists('gwVerifyCsrf')) {
    function gwVerifyCsrf(?string $token): bool {
        if (empty($token) || empty($_SESSION['gw_csrf'])) {
            return false;
        }
        return hash_equals((string)$_SESSION['gw_csrf'], (string)$token);
    }
}

if (!function_exists('gwRateLimit')) {
    function gwRateLimit(string $bucket, int $maxAttempts = 10, int $windowSeconds = 300): bool {
        $key = 'gw_rl_' . $bucket;
        $now = time();
        $entries = $_SESSION[$key] ?? [];
        if (!is_array($entries)) {
            $entries = [];
        }
        $entries = array_values(array_filter($entries, static fn($ts) => ($now - (int)$ts) < $windowSeconds));
        if (count($entries) >= $maxAttempts) {
            $_SESSION[$key] = $entries;
            return false;
        }
        $entries[] = $now;
        $_SESSION[$key] = $entries;
        return true;
    }
}

if (!function_exists('gwRenderErrorPage')) {
    function gwRenderErrorPage(int $statusCode, ?string $title = null, ?string $description = null): void {
        require_once __DIR__ . '/errors/render.php';
        gwOutputBrandedError($statusCode, $title, $description);
    }
}

if (!function_exists('gwLogActivity')) {
    function gwLogActivity(PDO $pdo, string $action, ?string $entityType = null, ?string $entityId = null, ?string $details = null): void {
        try {
            $adminId = (int)($_SESSION['gw_user']['id'] ?? ($_SESSION['admin_id'] ?? 0)) ?: null;
            $adminName = (string)($_SESSION['gw_user']['full_name'] ?? 'Admin');
            $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
            $stmt = $pdo->prepare('
                INSERT INTO admin_activity_logs (admin_id, admin_name, action, entity_type, entity_id, details, ip_address)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ');
            $stmt->execute([$adminId, $adminName, $action, $entityType, $entityId, $details, $ip]);
        } catch (Throwable $e) {
        }
    }
}

if (!function_exists('gwRegisterMedia')) {
    function gwRegisterMedia(PDO $pdo, string $relativePath, string $originalName, string $mediaType = 'image', string $folder = 'media'): void {
        try {
            $full = gwProjectRoot() . '/' . ltrim($relativePath, '/');
            $size = is_file($full) ? (int)filesize($full) : 0;
            $mime = '';
            $w = null;
            $h = null;
            if (is_file($full)) {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = (string)$finfo->file($full);
                if ($mediaType === 'image') {
                    $info = @getimagesize($full);
                    if (is_array($info)) {
                        $w = (int)$info[0];
                        $h = (int)$info[1];
                    }
                }
            }
            $adminId = (int)($_SESSION['gw_user']['id'] ?? 0) ?: null;
            $stmt = $pdo->prepare('
                INSERT IGNORE INTO media_library (file_name, original_name, file_path, media_type, mime_type, file_size, width, height, folder, uploaded_by)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ');
            $stmt->execute([
                basename($relativePath),
                $originalName !== '' ? $originalName : basename($relativePath),
                ltrim($relativePath, '/'),
                $mediaType,
                $mime,
                $size,
                $w,
                $h,
                $folder,
                $adminId,
            ]);
        } catch (Throwable $e) {
        }
    }
}
