<?php

if (!function_exists('pommy_secure_upload_image')) {
    function pommy_secure_upload_image(array $file, string $destinationDir, string $prefix = 'img_', int $maxBytes = 10485760): array {
        if (!isset($file['error']) || is_array($file['error'])) {
            return ['success' => false, 'error' => 'معلومات الملف غير صالحة.'];
        }

        switch ($file['error']) {
            case UPLOAD_ERR_OK:
                break;
            case UPLOAD_ERR_NO_FILE:
                return ['success' => false, 'error' => 'لم يتم اختيار أي ملف للرفع.'];
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                return ['success' => false, 'error' => 'حجم الملف يتجاوز الحد المسموح به.'];
            default:
                return ['success' => false, 'error' => 'حدث خطأ غير معروف أثناء رفع الملف.'];
        }

        if ($file['size'] > $maxBytes) {
            return ['success' => false, 'error' => 'حجم الملف يتجاوز الحد الأقصى المسموح به (' . round($maxBytes / 1048576) . ' ميجابايت).'];
        }

        $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'avif'];
        $allowedMimeTypes = [
            'image/jpeg',
            'image/png',
            'image/webp',
            'image/gif',
            'image/avif'
        ];

        $clientExt = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
        if (!in_array($clientExt, $allowedExtensions, true)) {
            return ['success' => false, 'error' => 'نوع الملف غير مدعوم. الأنواع المسموحة هي: JPG, JPEG, PNG, WEBP, AVIF, GIF.'];
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);
        if (!in_array($mime, $allowedMimeTypes, true)) {
            return ['success' => false, 'error' => 'محتوى الملف لا يطابق صيغة صورة صالحة.'];
        }

        if ($mime !== 'image/avif') {
            $imageInfo = @getimagesize($file['tmp_name']);
            if ($imageInfo === false) {
                return ['success' => false, 'error' => 'الملف المرفوع ليس صورة صالحة أو تالف.'];
            }
        }

        $mimeMap = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
            'image/gif'  => 'gif',
            'image/avif' => 'avif'
        ];
        $canonicalExt = $mimeMap[$mime] ?? $clientExt;

        if (!is_dir($destinationDir)) {
            if (!@mkdir($destinationDir, 0755, true) && !is_dir($destinationDir)) {
                return ['success' => false, 'error' => 'تعذر إنشاء مجلد الحفظ على الخادم.'];
            }
        }

        pommy_protect_upload_directory($destinationDir);

        $safeFilename = $prefix . time() . '_' . bin2hex(random_bytes(8)) . '.' . $canonicalExt;
        $targetPath = rtrim($destinationDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $safeFilename;

        $moved = is_uploaded_file($file['tmp_name']) 
            ? move_uploaded_file($file['tmp_name'], $targetPath) 
            : rename($file['tmp_name'], $targetPath);

        if (!$moved) {
            return ['success' => false, 'error' => 'فشل في حفظ الملف على الخادم.'];
        }

        @chmod($targetPath, 0644);

        return [
            'success' => true,
            'filename' => $safeFilename,
            'target_path' => $targetPath
        ];
    }

    function pommy_protect_upload_directory(string $dir): void {
        $htaccess = rtrim($dir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . '.htaccess';
        if (!file_exists($htaccess)) {
            $content = "Options -Indexes\n<FilesMatch \"\\.(php|phtml|php3|php4|php5|php7|php8|phps|phar|inc|cgi|pl|sh|html|htm|svg)$\">\n    <IfModule mod_authz_core.c>\n        Require all denied\n    </IfModule>\n    <IfModule !mod_authz_core.c>\n        Order allow,deny\n        Deny from all\n    </IfModule>\n</FilesMatch>\n<IfModule mod_headers.c>\n    Header always set X-Content-Type-Options \"nosniff\"\n</IfModule>\n";
            @file_put_contents($htaccess, $content);
        }
    }

    function pommy_secure_upload_video(array $file, string $destinationDir, string $prefix = 'bn_vid_', int $maxBytes = 104857600): array {
        if (!isset($file['error']) || is_array($file['error'])) {
            return ['success' => false, 'error' => 'معلومات ملف الفيديو غير صالحة.'];
        }

        switch ($file['error']) {
            case UPLOAD_ERR_OK:
                break;
            case UPLOAD_ERR_NO_FILE:
                return ['success' => false, 'error' => 'لم يتم اختيار أي ملف فيديو للرفع.'];
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                return ['success' => false, 'error' => 'حجم الفيديو يتجاوز الحد المسموح به في إعدادات السيرفر.'];
            default:
                return ['success' => false, 'error' => 'حدث خطأ غير متوقع أثناء رفع ملف الفيديو.'];
        }

        if ($file['size'] > $maxBytes) {
            return ['success' => false, 'error' => 'حجم ملف الفيديو يتجاوز الحد الأقصى المسموح به (' . round($maxBytes / 1048576) . ' ميجابايت).'];
        }

        $allowedExtensions = ['mp4', 'webm', 'mov'];
        $allowedMimeTypes = [
            'video/mp4',
            'video/webm',
            'video/quicktime',
            'application/mp4',
            'video/x-m4v'
        ];

        $clientExt = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
        if (!in_array($clientExt, $allowedExtensions, true)) {
            return ['success' => false, 'error' => 'صيغة الفيديو غير مدعومة. الصيغ المسموحة هي: MP4, WebM, MOV.'];
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);
        if (!in_array($mime, $allowedMimeTypes, true)) {
            return ['success' => false, 'error' => 'محتوى الملف لا يطابق صيغة فيديو صالحة (' . htmlspecialchars($mime) . ').'];
        }

        $canonicalExt = ($clientExt === 'webm') ? 'webm' : 'mp4';

        if (!is_dir($destinationDir)) {
            if (!@mkdir($destinationDir, 0755, true) && !is_dir($destinationDir)) {
                return ['success' => false, 'error' => 'تعذر إنشاء مجلد حفظ الفيديو على الخادم.'];
            }
        }

        pommy_protect_upload_directory($destinationDir);

        $safeFilename = $prefix . time() . '_' . bin2hex(random_bytes(8)) . '.' . $canonicalExt;
        $targetPath = rtrim($destinationDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $safeFilename;

        $moved = is_uploaded_file($file['tmp_name']) 
            ? move_uploaded_file($file['tmp_name'], $targetPath) 
            : rename($file['tmp_name'], $targetPath);

        if (!$moved) {
            return ['success' => false, 'error' => 'فشل في حفظ ملف الفيديو على الخادم.'];
        }

        @chmod($targetPath, 0644);

        return [
            'success'     => true,
            'filename'    => $safeFilename,
            'target_path' => $targetPath
        ];
    }
}