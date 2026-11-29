<?php
$current_page = basename($_SERVER['PHP_SELF']);
$inAdminPages = (strpos($_SERVER['PHP_SELF'] ?? '', '/admin/pages/') !== false);
$inAdminTracking = (strpos($_SERVER['PHP_SELF'] ?? '', '/admin/tracking/') !== false);
$adminOrdersPath = ($inAdminPages || $inAdminTracking) ? '../pages/orders.php' : 'pages/orders.php';

if (!isset($page_title)) {
    if ($inAdminTracking) {
        $tracking_titles = [
            'index.php'     => 'Tracking & Pixels',
            'settings.php'  => 'Tracking Settings & Pixels',
            'events.php'    => 'Events Monitor',
            'test.php'      => 'Test Pixels & Events',
            'audit.php'     => 'Website Tracking Audit',
            'purchases.php' => 'Purchase Tracking Monitor',
            'errors.php'    => 'Tracking Error Center',
        ];
        $page_title = $tracking_titles[$current_page] ?? 'Tracking & Pixels';
    } else {
        $page_titles = [
            'index.php'                  => 'Dashboard',
            'orders.php'                 => 'Orders',
            'manual_order.php'           => 'Manual Order',
            'order_details.php'          => 'Order Details',
            'products.php'               => 'Products',
            'add_product.php'            => 'Add Product',
            'edit_product.php'           => 'Edit Product',
            'categories.php'             => 'Categories',
            'category_products.php'      => 'Category Products',
            'customers.php'              => 'Customers',
            'customer_reviews.php'       => 'Customer Reviews',
            'shipping.php'               => 'Shipping',
            'coupons.php'                => 'Coupons',
            'product_offers.php'         => 'Product Offers',
            'advertisements.php'         => 'Advertisements',
            'analytics.php'              => 'Analytics',
            'manage_top_bar.php'         => 'Top Bar',
            'admins.php'                 => 'Admins',
            'export_orders.php'          => 'Export Orders',
            'subscribers.php'            => 'Subscribers',
            'home_sections.php'          => 'Homepage Sections',
            'announcements.php'          => 'Announcement Bar',
            'reels.php'                  => 'Reels Management',
            'projects.php'               => 'Real Walls, Real Spaces',
            'before_after.php'           => 'Before & After',
            'customization_requests.php' => 'Customization Requests',
            'contact_messages.php'       => 'Contact Messages',
            'media_library.php'          => 'Media Library',
            'site_settings.php'          => 'Website & SEO Settings',
            'activity_logs.php'          => 'Activity Logs',
            'tracking.php'               => 'Tracking & Pixels',
            'tracking_settings.php' => 'Tracking Settings & Pixels',
            'tracking_events.php'   => 'Events Monitor',
            'tracking_test.php'     => 'Test Pixels & Events',
            'tracking_audit.php'    => 'Website Tracking Audit',
            'tracking_purchases.php'=> 'Purchase Tracking Monitor',
            'tracking_errors.php'   => 'Tracking Error Center',
        ];
        $page_title = $page_titles[$current_page] ?? 'Dashboard';
    }
}

$admin_name    = (string)($_SESSION['gw_user']['full_name'] ?? 'Admin');
$admin_role    = ucfirst((string)($_SESSION['gw_user']['role'] ?? 'Admin'));
$admin_initial = mb_strtoupper(mb_substr($admin_name, 0, 1, 'UTF-8'), 'UTF-8');

$pending_count = 0;
try {
    $stmt_pending = $pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('pending','pending_proof','pending_receipt_review')");
    $pending_count = (int)$stmt_pending->fetchColumn();
} catch (Throwable $e) {
}
?>
<header class="h-20 bg-white border-b border-gray-100 flex items-center justify-between px-6 md:px-10 shrink-0 z-40">
    <div class="flex items-center gap-4">
        <button id="mobileMenuBtn" class="md:hidden w-6 h-6 text-black cursor-pointer hover:opacity-70">
            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <line x1="3" y1="12" x2="21" y2="12"></line>
                <line x1="3" y1="6" x2="21" y2="6"></line>
                <line x1="3" y1="18" x2="21" y2="18"></line>
            </svg>
        </button>
        <div>
            <p class="text-[10px] tracking-[2px] text-gray-400 font-bold uppercase">GRAY WALLS</p>
            <h1 class="text-lg font-black text-black leading-tight"><?php echo $page_title; ?></h1>
        </div>
    </div>

    <div class="flex items-center gap-6">
        <a href="<?= $adminOrdersPath ?>" class="relative text-gray-400 hover:text-black transition-colors">
            <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
                <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
            </svg>
            <?php if ($pending_count > 0): ?>
            <span class="absolute -top-1 -right-1 w-4 h-4 bg-red-500 rounded-full border-2 border-white text-[9px] text-white flex items-center justify-center font-bold">
                <?php echo $pending_count > 99 ? '99+' : $pending_count; ?>
            </span>
            <?php endif; ?>
        </a>

        <div class="flex items-center gap-3 pl-6 border-l border-gray-200 cursor-pointer group">
            <div class="w-9 h-9 rounded-full bg-black flex items-center justify-center shrink-0 group-hover:bg-gray-800 transition-colors">
                <span class="text-white text-xs font-bold"><?php echo $admin_initial; ?></span>
            </div>
            <div>
                <p class="text-xs font-bold text-black tracking-[1px] group-hover:opacity-70 transition-opacity"><?php echo htmlspecialchars($admin_name); ?></p>
                <p class="text-[10px] text-gray-400"><?php echo $admin_role; ?></p>
            </div>
        </div>
    </div>
</header>
<script>
document.addEventListener('DOMContentLoaded',function(){
  var b=document.getElementById('mobileMenuBtn'),s=document.getElementById('adminSidebar'),o=document.getElementById('sidebarOverlay'),c=document.getElementById('closeSidebarBtn');
  if(!b||!s||b.dataset.gwBound)return;
  b.dataset.gwBound='1';
  function t(open){
    s.classList.toggle('hidden',!open);
    s.classList.toggle('fixed',open);s.classList.toggle('inset-y-0',open);s.classList.toggle('left-0',open);s.classList.toggle('z-50',open);s.classList.toggle('flex',open);
    if(o)o.classList.toggle('hidden',!open);
  }
  b.addEventListener('click',function(){t(s.classList.contains('hidden'))});
  if(c)c.addEventListener('click',function(){t(false)});
  if(o)o.addEventListener('click',function(){t(false)});
});
</script>