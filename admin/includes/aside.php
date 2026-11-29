<?php
declare(strict_types=1);
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$current_page = basename((string)($_SERVER['PHP_SELF'] ?? 'index.php'));
$inAdminPages = (strpos($_SERVER['PHP_SELF'] ?? '', '/admin/pages/') !== false);
$inAdminTracking = (strpos($_SERVER['PHP_SELF'] ?? '', '/admin/tracking/') !== false);
$inSubdir = ($inAdminPages || $inAdminTracking);
$adminRoot = $inSubdir ? '../' : '';
$adminPagesPath = $adminRoot . 'pages/';
$adminTrackingPath = $adminRoot . 'tracking/';
$adminDashboardPath = $adminRoot . 'index.php';
$adminLogoutPath = $adminRoot . 'auth/logout.php';
$storeHomePath = $inSubdir ? '../../index.php' : '../index.php';
$adminPaymentsPath = $adminPagesPath . 'admin_payments.php';
$brandLogoSrc = $inSubdir ? '../../logo/gray-walls-G-charcoal.png' : '../logo/gray-walls-G-charcoal.png';

$role = strtolower((string)($_SESSION['gw_user']['role'] ?? ''));
$is_admin_logged_in = !empty($_SESSION['gw_user']) && in_array($role, ['admin', 'super_admin'], true);
$is_super_admin = ($role === 'super_admin') || $is_admin_logged_in;
$can_access = static fn($perm): bool => $is_admin_logged_in;

$show_dashboard       = $is_super_admin || $can_access('view_dashboard');
$show_orders          = $can_access('manage_orders');
$show_manual_order    = $can_access('create_manual_orders');
$show_daily_orders    = $can_access('manage_daily_orders');
$show_products        = $can_access('manage_products');
$show_categories      = $can_access('manage_categories');
$show_brands          = $can_access('manage_brands');
$show_customers       = $can_access('manage_customers');
$show_reviews         = $can_access('manage_reviews');
$show_shipping        = $can_access('manage_shipping');
$has_basic_section    = ($show_orders || $show_manual_order || $show_daily_orders || $show_products || $show_categories || $show_brands || $show_customers || $show_reviews || $show_shipping);

$show_coupons         = $can_access('manage_coupons');
$show_offers          = $can_access('manage_offers');
$show_banners         = $can_access('manage_banners');
$show_analytics       = $is_super_admin || $can_access('manage_analytics');
$show_abandoned       = $can_access('manage_abandoned_carts');
$show_emails          = $can_access('manage_emails');
$has_marketing        = ($show_coupons || $show_offers || $show_banners || $show_analytics || $show_abandoned || $show_emails);

$show_top_bar         = $is_super_admin || $can_access('manage_top_bar');
$show_admins          = $is_super_admin || $can_access('manage_admins');
$show_tracking        = $is_super_admin || $can_access('manage_tracking');
$has_settings         = ($show_top_bar || $show_admins);
?>
<style>
.hide-scrollbar {
    -ms-overflow-style: none;
    scrollbar-width: none;
}
.hide-scrollbar::-webkit-scrollbar {
    display: none;
}
</style>
<aside id="adminSidebar" class="w-64 bg-black text-white hidden md:flex flex-col h-full shrink-0">
    <div class="h-20 flex items-center justify-between px-6 border-b border-white/10">
        <a href="<?= htmlspecialchars($adminDashboardPath, ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-2.5 text-white">
            <img src="<?= htmlspecialchars($brandLogoSrc, ENT_QUOTES, 'UTF-8') ?>" alt="Gray Walls" class="w-7 h-7 rounded-sm object-contain bg-[#F4F0E9] p-0.5" onerror="this.onerror=null;this.style.display='none'">
            <span class="font-display text-xl font-black tracking-widest uppercase" dir="ltr">GRAY WALLS</span>
        </a>
        <button type="button" id="closeSidebarBtn" class="md:hidden text-gray-400 hover:text-white transition-colors" aria-label="Close sidebar">
            <svg width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <line x1="18" y1="6" x2="6" y2="18"></line>
                <line x1="6" y1="6" x2="18" y2="18"></line>
            </svg>
        </button>
    </div>
    <nav class="flex-1 overflow-y-auto py-6 flex flex-col gap-1 px-4 hide-scrollbar" aria-label="Sidebar Navigation">
        <?php if ($show_dashboard): ?>
        <a href="<?= htmlspecialchars($adminDashboardPath, ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-3 px-4 py-3 text-sm font-bold transition-colors <?= (!$inAdminTracking && !$inAdminPages && in_array($current_page, ['index.php', ''], true)) ? 'bg-white/10 text-white' : 'text-gray-400 hover:text-white hover:bg-white/5'; ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <rect x="3" y="3" width="7" height="7"></rect>
                <rect x="14" y="3" width="7" height="7"></rect>
                <rect x="14" y="14" width="7" height="7"></rect>
                <rect x="3" y="14" width="7" height="7"></rect>
            </svg>
            Dashboard
        </a>
        <?php endif; ?>

        <hr class="my-3 border-white/10">
        <div class="mb-2 px-4 text-[10px] font-black text-gray-500 uppercase tracking-widest">Website Content</div>

        <a href="<?= htmlspecialchars($adminPagesPath . 'home_sections.php', ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-3 px-4 py-3 text-sm font-bold transition-colors <?= $current_page === 'home_sections.php' ? 'bg-white/10 text-white' : 'text-gray-400 hover:text-white hover:bg-white/5'; ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="6"></rect><rect x="3" y="13" width="8" height="8"></rect><rect x="14" y="13" width="7" height="8"></rect></svg>
            Homepage Sections
        </a>

        <a href="<?= htmlspecialchars($adminPagesPath . 'announcements.php', ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-3 px-4 py-3 text-sm font-bold transition-colors <?= $current_page === 'announcements.php' ? 'bg-white/10 text-white' : 'text-gray-400 hover:text-white hover:bg-white/5'; ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
            Announcement Bar
        </a>

        <a href="<?= htmlspecialchars($adminPagesPath . 'reels.php', ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-3 px-4 py-3 text-sm font-bold transition-colors <?= $current_page === 'reels.php' ? 'bg-white/10 text-white' : 'text-gray-400 hover:text-white hover:bg-white/5'; ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="2" y="2" width="20" height="20" rx="2.18" ry="2.18"></rect><polygon points="10 8 16 12 10 16 10 8"></polygon></svg>
            Reels
        </a>

        <a href="<?= htmlspecialchars($adminPagesPath . 'projects.php', ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-3 px-4 py-3 text-sm font-bold transition-colors <?= $current_page === 'projects.php' ? 'bg-white/10 text-white' : 'text-gray-400 hover:text-white hover:bg-white/5'; ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path><polyline points="9 22 9 12 15 12 15 22"></polyline></svg>
            Real Walls, Real Spaces
        </a>

        <a href="<?= htmlspecialchars($adminPagesPath . 'before_after.php', ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-3 px-4 py-3 text-sm font-bold transition-colors <?= $current_page === 'before_after.php' ? 'bg-white/10 text-white' : 'text-gray-400 hover:text-white hover:bg-white/5'; ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="2"></rect><line x1="12" y1="3" x2="12" y2="21"></line></svg>
            Before &amp; After
        </a>

        <a href="<?= htmlspecialchars($adminPagesPath . 'media_library.php', ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-3 px-4 py-3 text-sm font-bold transition-colors <?= $current_page === 'media_library.php' ? 'bg-white/10 text-white' : 'text-gray-400 hover:text-white hover:bg-white/5'; ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><polyline points="21 15 16 10 5 21"></polyline></svg>
            Media Library
        </a>

        <a href="<?= htmlspecialchars($adminPagesPath . 'customization_requests.php', ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-3 px-4 py-3 text-sm font-bold transition-colors <?= $current_page === 'customization_requests.php' ? 'bg-white/10 text-white' : 'text-gray-400 hover:text-white hover:bg-white/5'; ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M12 20h9"></path><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"></path></svg>
            Customization Requests
        </a>

        <a href="<?= htmlspecialchars($adminPagesPath . 'contact_messages.php', ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-3 px-4 py-3 text-sm font-bold transition-colors <?= $current_page === 'contact_messages.php' ? 'bg-white/10 text-white' : 'text-gray-400 hover:text-white hover:bg-white/5'; ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path><polyline points="22,6 12,13 2,6"></polyline></svg>
            Contact Messages
        </a>

        <?php if ($has_basic_section): ?>
        <hr class="my-3 border-white/10">
        <div class="mb-2 px-4 text-[10px] font-black text-gray-500 uppercase tracking-widest">Store Management</div>

        <?php if ($show_orders): ?>
        <a href="<?= htmlspecialchars($adminPagesPath . 'orders.php', ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-3 px-4 py-3 text-sm font-bold transition-colors <?= $current_page === 'orders.php' ? 'bg-white/10 text-white' : 'text-gray-400 hover:text-white hover:bg-white/5'; ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <circle cx="9" cy="21" r="1"></circle>
                <circle cx="20" cy="21" r="1"></circle>
                <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>
            </svg>
            Orders
        </a>
        <?php endif; ?>

        <?php if ($show_products): ?>
        <a href="<?= htmlspecialchars($adminPagesPath . 'products.php', ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-3 px-4 py-3 text-sm font-bold transition-colors <?= $current_page === 'products.php' ? 'bg-white/10 text-white' : 'text-gray-400 hover:text-white hover:bg-white/5'; ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"></path>
                <line x1="7" y1="7" x2="7.01" y2="7"></line>
            </svg>
            Murals & Products
        </a>
        <?php endif; ?>

        <?php if ($show_categories): ?>
        <a href="<?= htmlspecialchars($adminPagesPath . 'categories.php', ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-3 px-4 py-3 text-sm font-bold transition-colors <?= $current_page === 'categories.php' ? 'bg-white/10 text-white' : 'text-gray-400 hover:text-white hover:bg-white/5'; ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"></path>
            </svg>
            Categories
        </a>
        <?php endif; ?>

        <a href="<?= htmlspecialchars($adminPaymentsPath, ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-3 px-4 py-3 text-sm font-bold transition-colors <?= $current_page === 'admin_payments.php' ? 'bg-white/10 text-white' : 'text-gray-400 hover:text-white hover:bg-white/5'; ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <rect x="2" y="5" width="20" height="14" rx="2"></rect>
                <line x1="2" y1="10" x2="22" y2="10"></line>
            </svg>
            Payments & Receipts
        </a>

        <?php if ($show_customers): ?>
        <a href="<?= htmlspecialchars($adminPagesPath . 'customers.php', ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-3 px-4 py-3 text-sm font-bold transition-colors <?= $current_page === 'customers.php' ? 'bg-white/10 text-white' : 'text-gray-400 hover:text-white hover:bg-white/5'; ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                <circle cx="9" cy="7" r="4"></circle>
                <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
            </svg>
            Customers
        </a>
        <?php endif; ?>

        <?php if ($show_reviews): ?>
        <a href="<?= htmlspecialchars($adminPagesPath . 'customer_reviews.php', ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-3 px-4 py-3 text-sm font-bold transition-colors <?= $current_page === 'customer_reviews.php' ? 'bg-white/10 text-white' : 'text-gray-400 hover:text-white hover:bg-white/5'; ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path>
            </svg>
            Customer Reviews
        </a>
        <?php endif; ?>

        <?php if ($show_shipping): ?>
        <a href="<?= htmlspecialchars($adminPagesPath . 'shipping.php', ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-3 px-4 py-3 text-sm font-bold transition-colors <?= $current_page === 'shipping.php' ? 'bg-white/10 text-white' : 'text-gray-400 hover:text-white hover:bg-white/5'; ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path d="M3 7h13v10H3z"></path>
                <path d="M16 10h3l2 3v4h-5z"></path>
                <circle cx="7" cy="17" r="2"></circle>
                <circle cx="18" cy="17" r="2"></circle>
            </svg>
            Shipping
        </a>
        <?php endif; ?>
        <?php endif; ?>

        <?php if ($has_marketing): ?>
        <hr class="my-3 border-white/10">
        <div class="mb-2 px-4 text-[10px] font-black text-gray-500 uppercase tracking-widest">Marketing & Communication</div>
        <?php if ($show_coupons): ?>
        <a href="<?= htmlspecialchars($adminPagesPath . 'coupons.php', ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-3 px-4 py-3 text-sm font-bold transition-colors <?= $current_page === 'coupons.php' ? 'bg-white/10 text-white' : 'text-gray-400 hover:text-white hover:bg-white/5'; ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"></path>
                <path d="M7 7h.01"></path>
            </svg>
            Coupons
        </a>
        <?php endif; ?>
        <?php if ($show_offers): ?>
        <a href="<?= htmlspecialchars($adminPagesPath . 'product_offers.php', ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-3 px-4 py-3 text-sm font-bold transition-colors <?= $current_page === 'product_offers.php' ? 'bg-white/10 text-white' : 'text-gray-400 hover:text-white hover:bg-white/5'; ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <polyline points="20 12 20 22 4 22 4 12"></polyline>
                <rect x="2" y="7" width="20" height="5"></rect>
                <line x1="12" y1="22" x2="12" y2="7"></line>
                <path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"></path>
                <path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"></path>
            </svg>
            Product Offers
        </a>
        <?php endif; ?>
        <?php if ($show_banners): ?>
        <a href="<?= htmlspecialchars($adminPagesPath . 'advertisements.php', ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-3 px-4 py-3 text-sm font-bold transition-colors <?= in_array($current_page, ['advertisements.php', 'banners.php'], true) ? 'bg-white/10 text-white' : 'text-gray-400 hover:text-white hover:bg-white/5'; ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"></path>
            </svg>
            Advertisements
        </a>
        <?php endif; ?>
        <?php if ($show_emails): ?>
        <a href="<?= htmlspecialchars($adminPagesPath . 'emails.php', ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-3 px-4 py-3 text-sm font-bold transition-colors <?= $current_page === 'emails.php' ? 'bg-white/10 text-white' : 'text-gray-400 hover:text-white hover:bg-white/5'; ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path>
                <polyline points="22,6 12,13 2,6"></polyline>
            </svg>
            Emails
        </a>
        <?php endif; ?>
        <?php if ($show_analytics): ?>
        <a href="<?= htmlspecialchars($adminPagesPath . 'analytics.php', ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-3 px-4 py-3 text-sm font-bold transition-colors <?= $current_page === 'analytics.php' ? 'bg-white/10 text-white' : 'text-gray-400 hover:text-white hover:bg-white/5'; ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline>
            </svg>
            Analytics
        </a>
        <?php endif; ?>
        <?php endif; ?>

        <?php if ($show_tracking): ?>
        <hr class="my-3 border-white/10">
        <div class="mb-2 px-4 text-[10px] font-black text-gray-500 uppercase tracking-widest">Tracking & Pixels</div>

        <a href="<?= htmlspecialchars($adminTrackingPath . 'index.php', ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-3 px-4 py-3 text-sm font-bold transition-colors <?= (($inAdminTracking && in_array($current_page, ['index.php', ''], true)) || ($inAdminPages && $current_page === 'tracking.php')) ? 'bg-white/10 text-white' : 'text-gray-400 hover:text-white hover:bg-white/5'; ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <circle cx="12" cy="12" r="2"></circle>
                <path d="M16.24 7.76a6 6 0 0 1 0 8.49m-8.48-.01a6 6 0 0 1 0-8.49m11.31-2.82a10 10 0 0 1 0 14.14m-14.14 0a10 10 0 0 1 0-14.14"></path>
            </svg>
            Tracking Overview
        </a>

        <a href="<?= htmlspecialchars($adminTrackingPath . 'settings.php', ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-3 px-4 py-3 text-sm font-bold transition-colors <?= (($inAdminTracking && $current_page === 'settings.php') || ($inAdminPages && $current_page === 'tracking_settings.php')) ? 'bg-white/10 text-white' : 'text-gray-400 hover:text-white hover:bg-white/5'; ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect>
                <line x1="8" y1="21" x2="16" y2="21"></line>
                <line x1="12" y1="17" x2="12" y2="21"></line>
            </svg>
            Pixel Management
        </a>

        <a href="<?= htmlspecialchars($adminTrackingPath . 'events.php', ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-3 px-4 py-3 text-sm font-bold transition-colors <?= (($inAdminTracking && $current_page === 'events.php') || ($inAdminPages && $current_page === 'tracking_events.php')) ? 'bg-white/10 text-white' : 'text-gray-400 hover:text-white hover:bg-white/5'; ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <polyline points="22 12 18 12 15 21 9 3 6 12 2 12"></polyline>
            </svg>
            Events Monitor
        </a>

        <a href="<?= htmlspecialchars($adminTrackingPath . 'test.php', ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-3 px-4 py-3 text-sm font-bold transition-colors <?= (($inAdminTracking && $current_page === 'test.php') || ($inAdminPages && $current_page === 'tracking_test.php')) ? 'bg-white/10 text-white' : 'text-gray-400 hover:text-white hover:bg-white/5'; ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon>
            </svg>
            Test Pixels & Events
        </a>

        <a href="<?= htmlspecialchars($adminTrackingPath . 'audit.php', ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-3 px-4 py-3 text-sm font-bold transition-colors <?= (($inAdminTracking && $current_page === 'audit.php') || ($inAdminPages && $current_page === 'tracking_audit.php')) ? 'bg-white/10 text-white' : 'text-gray-400 hover:text-white hover:bg-white/5'; ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                <polyline points="14 2 14 8 20 8"></polyline>
                <line x1="16" y1="13" x2="8" y2="13"></line>
                <line x1="16" y1="17" x2="8" y2="17"></line>
                <polyline points="10 9 9 9 8 9"></polyline>
            </svg>
            Website Tracking Audit
        </a>

        <a href="<?= htmlspecialchars($adminTrackingPath . 'purchases.php', ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-3 px-4 py-3 text-sm font-bold transition-colors <?= (($inAdminTracking && $current_page === 'purchases.php') || ($inAdminPages && $current_page === 'tracking_purchases.php')) ? 'bg-white/10 text-white' : 'text-gray-400 hover:text-white hover:bg-white/5'; ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <line x1="12" y1="1" x2="12" y2="23"></line>
                <path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path>
            </svg>
            Purchase Monitor
        </a>

        <a href="<?= htmlspecialchars($adminTrackingPath . 'errors.php', ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-3 px-4 py-3 text-sm font-bold transition-colors <?= (($inAdminTracking && $current_page === 'errors.php') || ($inAdminPages && $current_page === 'tracking_errors.php')) ? 'bg-white/10 text-white' : 'text-gray-400 hover:text-white hover:bg-white/5'; ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <circle cx="12" cy="12" r="10"></circle>
                <line x1="12" y1="8" x2="12" y2="12"></line>
                <line x1="12" y1="16" x2="12.01" y2="16"></line>
            </svg>
            Error Center
        </a>
        <?php endif; ?>

        <?php if ($has_settings): ?>
        <hr class="my-3 border-white/10">
        <div class="mb-2 px-4 text-[10px] font-black text-gray-500 uppercase tracking-widest">Content & Settings</div>

        <?php if ($show_admins): ?>
        <a href="<?= htmlspecialchars($adminPagesPath . 'site_settings.php', ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-3 px-4 py-3 text-sm font-bold transition-colors <?= $current_page === 'site_settings.php' ? 'bg-white/10 text-white' : 'text-gray-400 hover:text-white hover:bg-white/5'; ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>
            Website &amp; SEO Settings
        </a>
        <a href="<?= htmlspecialchars($adminPagesPath . 'activity_logs.php', ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-3 px-4 py-3 text-sm font-bold transition-colors <?= $current_page === 'activity_logs.php' ? 'bg-white/10 text-white' : 'text-gray-400 hover:text-white hover:bg-white/5'; ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
            Activity Logs
        </a>
        <a href="<?= htmlspecialchars($adminPagesPath . 'admins.php', ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-3 px-4 py-3 text-sm font-bold transition-colors <?= $current_page === 'admins.php' ? 'bg-white/10 text-white' : 'text-gray-400 hover:text-white hover:bg-white/5'; ?>">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                <circle cx="8.5" cy="7" r="4"></circle>
                <line x1="20" y1="8" x2="20" y2="14"></line>
                <line x1="23" y1="11" x2="17" y2="11"></line>
            </svg>
            Admins
        </a>
        <?php endif; ?>
        <?php endif; ?>

        <hr class="my-3 border-white/10">
        <a href="<?= htmlspecialchars($storeHomePath, ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-3 px-4 py-3 text-sm font-bold text-[#C19A6B] hover:text-white hover:bg-white/5 transition-colors">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path>
                <polyline points="15 3 21 3 21 9"></polyline>
                <line x1="10" y1="14" x2="21" y2="3"></line>
            </svg>
            View Storefront
        </a>
    </nav>
    <div class="p-4 border-t border-white/10">
        <a href="<?= htmlspecialchars($adminLogoutPath, ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-3 px-4 py-3 text-red-400 hover:text-red-300 hover:bg-white/5 text-sm font-bold transition-colors mt-2">
            <svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                <path d="M16 17l5-5-5-5"></path>
                <line x1="21" y1="12" x2="9" y2="12"></line>
            </svg>
            Logout
        </a>
    </div>
</aside>