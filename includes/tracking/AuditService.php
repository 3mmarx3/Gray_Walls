<?php
declare(strict_types=1);

class GrayWallsAuditService
{
    public static function scanAll(PDO $pdo, bool $onlyFailed = false): array
    {
        $root = dirname(__DIR__, 2);
        $pages = [
            'index.php' => ['label' => 'Homepage', 'expected' => ['page_view', 'add_to_cart']],
            'pages/products.php' => ['label' => 'Products Catalog', 'expected' => ['page_view', 'view_item_list']],
            'pages/categories.php' => ['label' => 'Categories', 'expected' => ['page_view']],
            'pages/product.php' => ['label' => 'Product Detail', 'expected' => ['page_view', 'view_item', 'add_to_cart']],
            'pages/search.php' => ['label' => 'Search', 'expected' => ['page_view', 'search']],
            'pages/customize.php' => ['label' => 'Customization Request', 'expected' => ['page_view', 'generate_lead']],
            'pages/cart.php' => ['label' => 'Cart', 'expected' => ['page_view']],
            'pages/checkout.php' => ['label' => 'Checkout', 'expected' => ['page_view', 'begin_checkout']],
            'pages/order_receipt.php' => ['label' => 'Order Confirmation', 'expected' => ['page_view', 'purchase']],
            'pages/contact.php' => ['label' => 'Contact Us', 'expected' => ['page_view', 'generate_lead']],
            'pages/wishlist.php' => ['label' => 'Wishlist', 'expected' => ['page_view']],
        ];

        $results = [];
        foreach ($pages as $rel => $meta) {
            $path = $root . '/' . $rel;
            $exists = is_file($path);
            $content = $exists ? (string)file_get_contents($path) : '';
            $hasHeader = $exists && (strpos($content, 'storefront_header.php') !== false || strpos($content, 'renderHeadScripts') !== false);
            $duplicateGtm = $exists && substr_count($content, 'googletagmanager.com/gtm.js') > 1;
            $status = ($exists && $hasHeader && !$duplicateGtm) ? 'pass' : 'fail';
            $notes = !$exists
                ? 'Page file missing'
                : (!$hasHeader ? 'Tracking runtime not included in head' : ($duplicateGtm ? 'Duplicate GTM snippet detected' : 'Tracking runtime active via shared layout'));

            if ($onlyFailed && $status === 'pass') {
                continue;
            }
            $results[] = [
                'route' => $rel,
                'label' => $meta['label'],
                'expected_events' => implode(', ', $meta['expected']),
                'tracking_loaded' => $hasHeader,
                'duplicate_detected' => $duplicateGtm,
                'status' => $status,
                'notes' => $notes,
            ];
        }
        return $results;
    }

    public static function exportCsv(PDO $pdo): string
    {
        $rows = self::scanAll($pdo, false);
        $out = "Route,Page,Expected Events,Tracking Loaded,Duplicate Detected,Status,Notes\n";
        foreach ($rows as $r) {
            $out .= sprintf(
                "\"%s\",\"%s\",\"%s\",\"%s\",\"%s\",\"%s\",\"%s\"\n",
                $r['route'],
                $r['label'],
                $r['expected_events'],
                $r['tracking_loaded'] ? 'Yes' : 'No',
                $r['duplicate_detected'] ? 'Yes' : 'No',
                strtoupper($r['status']),
                str_replace('"', '""', $r['notes'])
            );
        }
        return $out;
    }
}

if (!class_exists('GarbaliaAuditService', false)) {
    class_alias(GrayWallsAuditService::class, 'GarbaliaAuditService');
}
