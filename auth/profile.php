<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

header('Cache-Control: no-store, no-cache, must-revalidate, private');
header('Pragma: no-cache');

if (isset($_GET['logout'])) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
    header('Location: login.php');
    exit;
}

if (empty($_SESSION['gw_user']['id'])) {
    header('Location: login.php');
    exit;
}

$userId = (int)$_SESSION['gw_user']['id'];
$sessionId = session_id();
require_once __DIR__ . '/../includes/wishlist_service.php';
$wishlistCount = gwGetWishlistCount($pdo, $userId);

$uStmt = $pdo->prepare('SELECT id, full_name, email, phone, street_address, city, role, created_at, last_login_at FROM users WHERE id = ? LIMIT 1');
$uStmt->execute([$userId]);
$user = $uStmt->fetch();

if (!$user) {
    unset($_SESSION['gw_user']);
    header('Location: login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_profile') {
    header('Content-Type: application/json; charset=utf-8');

    $postedCsrf = (string)($_POST['csrf_token'] ?? '');
    if (!gwVerifyCsrf($postedCsrf)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'invalid_csrf'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $fullName = trim((string)($_POST['full_name'] ?? ''));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $phone = trim((string)($_POST['phone'] ?? ''));
    $streetAddress = trim((string)($_POST['street_address'] ?? ''));
    $city = trim((string)($_POST['city'] ?? ''));

    if ($fullName === '' || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['ok' => false, 'error' => 'invalid_input'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $dupStmt = $pdo->prepare('SELECT id FROM users WHERE LOWER(email) = ? AND id != ? LIMIT 1');
    $dupStmt->execute([$email, $userId]);
    if ($dupStmt->fetch()) {
        echo json_encode(['ok' => false, 'error' => 'email_exists'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $upd = $pdo->prepare('UPDATE users SET full_name = ?, email = ?, phone = ?, street_address = ?, city = ? WHERE id = ?');
    $upd->execute([
        $fullName,
        $email,
        $phone !== '' ? $phone : null,
        $streetAddress !== '' ? $streetAddress : null,
        $city !== '' ? $city : null,
        $userId,
    ]);

    $_SESSION['gw_user']['full_name'] = $fullName;
    $_SESSION['gw_user']['email'] = $email;

    echo json_encode([
        'ok' => true,
        'user' => [
            'full_name' => $fullName,
            'email' => $email,
            'phone' => $phone,
            'street_address' => $streetAddress,
            'city' => $city,
        ],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$cities = [
    ['val' => 'Cairo', 'en' => 'Cairo', 'ar' => 'القاهرة'],
    ['val' => 'New Cairo', 'en' => 'New Cairo', 'ar' => 'القاهرة الجديدة'],
    ['val' => 'Giza', 'en' => 'Giza', 'ar' => 'الجيزة'],
    ['val' => 'Sheikh Zayed', 'en' => 'Sheikh Zayed', 'ar' => 'الشيخ زايد'],
    ['val' => '6th of October', 'en' => '6th of October', 'ar' => 'السادس من أكتوبر'],
    ['val' => 'Alexandria', 'en' => 'Alexandria', 'ar' => 'الإسكندرية'],
    ['val' => 'Mansoura', 'en' => 'Mansoura', 'ar' => 'المنصورة'],
    ['val' => 'Tanta', 'en' => 'Tanta', 'ar' => 'طنطا'],
    ['val' => 'Hurghada', 'en' => 'Hurghada', 'ar' => 'الغردقة'],
    ['val' => 'Sharm El Sheikh', 'en' => 'Sharm El Sheikh', 'ar' => 'شرم الشيخ'],
    ['val' => 'Other', 'en' => 'Other', 'ar' => 'محافظة أخرى'],
];

$ordStmt = $pdo->prepare('
    SELECT o.*, pm.name_en AS pm_en, pm.name_ar AS pm_ar
    FROM orders o
    LEFT JOIN payment_methods pm ON pm.code = o.payment_method
    WHERE o.session_id = ? OR LOWER(o.email) = LOWER(?)
    ORDER BY o.id DESC
');
$ordStmt->execute([$sessionId, (string)$user['email']]);
$orders = $ordStmt->fetchAll();

$orderItemsMap = [];
$totalSpent = 0.0;
$totalPaidNow = 0.0;
$totalRemaining = 0.0;
$activeOrdersCount = 0;

if ($orders) {
    $orderIds = array_map(static fn($o) => (int)$o['id'], $orders);
    $inClause = implode(',', array_fill(0, count($orderIds), '?'));
    $oiStmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id IN ($inClause) ORDER BY id ASC");
    $oiStmt->execute($orderIds);
    foreach ($oiStmt->fetchAll() as $oi) {
        $orderItemsMap[(int)$oi['order_id']][] = $oi;
    }

    foreach ($orders as $o) {
        $totalSpent += (float)$o['grand_total'];
        $totalPaidNow += (float)$o['pay_now_amount'];
        $totalRemaining += (float)$o['remaining_amount'];
        if (($o['status'] ?? '') !== 'completed') {
            $activeOrdersCount++;
        }
    }
}

$statusLabels = [
    'pending_receipt_review' => ['en' => 'Receipt Under Review', 'ar' => 'مراجعة الإيصال'],
    'pending_proof'          => ['en' => 'Pending WhatsApp Proof', 'ar' => 'بانتظار بروفة واتساب'],
    'deposit_confirmed'      => ['en' => 'Deposit Confirmed', 'ar' => 'تم تأكيد الديبوزيت'],
    'in_production'          => ['en' => 'In Production', 'ar' => 'جاري الطباعة'],
    'shipped'                => ['en' => 'Shipped / Out for Install', 'ar' => 'تم الشحن / للتركيب'],
    'completed'              => ['en' => 'Completed', 'ar' => 'مكتمل'],
];

$initials = '';
$parts = preg_split('/\s+/u', trim((string)$user['full_name']));
if ($parts) {
    $initials .= mb_substr((string)$parts[0], 0, 1);
    if (count($parts) > 1) {
        $initials .= mb_substr((string)$parts[count($parts) - 1], 0, 1);
    }
}
if ($initials === '') {
    $initials = 'GW';
}
?>
<!doctype html>
<html lang="en" dir="ltr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>My Profile — Gray Walls</title>
<meta name="description" content="Manage your Gray Walls client profile, account details, and custom wall orders.">
<link rel="icon" href="../logo/gray-walls-G-charcoal.png">
<script src="https://cdn.tailwindcss.com"></script>
<script>
tailwind.config={theme:{extend:{colors:{charcoal:'#1E1E1C',umber:'#6A5F4E',taupe:'#8A8479',greige:'#B7B2A6',linen:'#E8E5DF',cream:'#F7F5F0',bronze:'#765338',lightbronze:'#C19A6B',ink:'#2B2A28'},fontFamily:{serif:['TM Serif','Georgia','serif'],sans:['TM Sans','Helvetica Neue','Arial','sans-serif']},letterSpacing:{label:'.2em'}}}}
</script>
<style>
@font-face{font-family:'TM Serif';src:url('../fonts/thmanyahserifdisplay-Regular.woff2') format('woff2');font-weight:400;font-display:swap}
@font-face{font-family:'TM Serif';src:url('../fonts/thmanyahserifdisplay-Medium.woff2') format('woff2');font-weight:500;font-display:swap}
@font-face{font-family:'TM Serif';src:url('../fonts/thmanyahserifdisplay-Bold.woff2') format('woff2');font-weight:700;font-display:swap}
@font-face{font-family:'TM Sans';src:url('../fonts/thmanyahsans-Regular.woff2') format('woff2');font-weight:400;font-display:swap}
@font-face{font-family:'TM Sans';src:url('../fonts/thmanyahsans-Medium.woff2') format('woff2');font-weight:500;font-display:swap}
@font-face{font-family:'TM Sans';src:url('../fonts/thmanyahsans-Bold.woff2') format('woff2');font-weight:700;font-display:swap}
html,body{overflow-x:clip;max-width:100%;background:#FFFFFF}
body{line-height:1.7;font-variant-numeric:tabular-nums;color:#1E1E1C}
[dir="rtl"] body{line-height:1.9}
[dir="rtl"] [class*="tracking-"],[dir="rtl"] .eyebrow{letter-spacing:0!important;text-transform:none!important}
[dir="rtl"] .arrow{display:inline-block;transform:scaleX(-1)}
:focus-visible{outline:2px solid #765338;outline-offset:3px}
img{display:block;max-width:100%}
.eyebrow{font-size:11px;letter-spacing:.24em;text-transform:uppercase;color:#765338;margin-bottom:8px;font-weight:500}
.logo-fb{font-family:'TM Serif',Georgia,serif;font-size:28px;line-height:1;white-space:nowrap;color:#1E1E1C}

.side-link{position:relative;display:flex;align-items:center;justify-content:space-between;width:100%;padding:13px 4px;border-bottom:1px solid #F1EFEA;font-size:14px;color:#8A8479;background:transparent;text-align:start;transition:color .22s;cursor:pointer;text-decoration:none}
.side-link:last-of-type{border-bottom:0}
.side-link:hover{color:#1E1E1C}
.side-link.on{color:#1E1E1C;font-weight:500}
.side-link.on:before{content:"";position:absolute;inset-inline-start:-24px;top:8px;bottom:8px;width:2px;background:#765338}
@media (max-width:1023px){.side-link.on:before{display:none}}
.side-count{font-family:'TM Serif',Georgia,serif;font-size:16px;color:#765338}

.pf-panel{display:none}
.pf-panel.on{display:block;animation:pfFade .32s cubic-bezier(.2,.7,.2,1)}
@keyframes pfFade{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:none}}

.inp-shell{position:relative;display:flex;align-items:center}
.inp-ico{position:absolute;inset-inline-start:16px;color:#8A8479;pointer-events:none;transition:color .2s;display:inline-flex;align-items:center;justify-content:center}
.field-in{display:block;width:100%;height:54px;background:#FFFFFF;border:1.5px solid #DFDBD2;border-radius:10px;padding-inline-start:46px;padding-inline-end:16px;font-size:14px;color:#1E1E1C;transition:border-color .2s}
.field-in:focus{outline:none;border-color:#1E1E1C}
.inp-shell:focus-within .inp-ico{color:#1E1E1C}
select.field-in{appearance:none;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%236A5F4E' stroke-width='1.8' stroke-linecap='round'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 16px center}
[dir="rtl"] select.field-in{background-position:left 16px center}

.cta-dark{height:52px;padding:0 28px;display:inline-flex;align-items:center;justify-content:center;gap:10px;background:#1E1E1C;color:#FFFFFF;font-size:12px;letter-spacing:.16em;text-transform:uppercase;font-weight:500;border-radius:10px;transition:background .22s;cursor:pointer}
.cta-dark:hover{background:#765338}
[dir="rtl"] .cta-dark{letter-spacing:0;text-transform:none}

.order-drawer{display:none}
.order-drawer.open{display:block;animation:pfFade .25s ease}
</style>
<?php require_once __DIR__ . "/../includes/tracking/Tracking.php"; GrayWallsTracking::init($pdo); echo GrayWallsTracking::renderHeadScripts("../"); ?>
</head>
<body class="bg-white text-charcoal font-sans antialiased min-h-screen flex flex-col">

<?php echo GrayWallsTracking::renderBodyNoScript(); require __DIR__ . "/../includes/navbar.php"; ?>

<main class="flex-1 max-w-[1440px] w-full mx-auto px-5 sm:px-8 py-10 sm:py-14">

  <div class="grid lg:grid-cols-12 gap-10 xl:gap-14 items-start">

    <aside class="lg:col-span-3 lg:sticky lg:top-10 lg:border-e border-linen lg:pe-6 space-y-6">
      <div class="flex items-center gap-4 pb-6 border-b border-linen">
        <div class="w-12 h-12 rounded-full bg-cream border border-linen flex items-center justify-center font-serif text-lg text-bronze shrink-0 select-none">
          <?= e($initials) ?>
        </div>
        <div class="min-w-0">
          <span class="text-[10px] uppercase tracking-[.2em] text-bronze block" data-ar="حساب العميل">CLIENT ACCOUNT</span>
          <b class="font-serif text-xl font-normal text-charcoal block truncate" id="sideUserName"><?= e((string)$user['full_name']) ?></b>
          <span class="text-xs text-taupe block truncate" dir="ltr"><?= e((string)$user['email']) ?></span>
        </div>
      </div>

      <nav id="sideMenu" aria-label="Account Menu">
        <button type="button" class="side-link on" data-panel="orders">
          <span class="inline-flex items-center gap-3">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
            <span data-ar="الطلبات">Orders</span>
          </span>
          <span class="side-count"><?= count($orders) ?></span>
        </button>

        <a href="../pages/wishlist.php" class="side-link">
          <span class="inline-flex items-center gap-3">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
            <span data-ar="المفضلة">Wishlist</span>
          </span>
          <span class="side-count" id="profileWishCount"><?= (int)$wishlistCount ?></span>
        </a>

        <button type="button" class="side-link" data-panel="account">
          <span class="inline-flex items-center gap-3">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21a8 8 0 0 0-16 0"/><circle cx="12" cy="8" r="4"/></svg>
            <span data-ar="حسابي">My Account</span>
          </span>
        </button>

        <button type="button" class="side-link" data-panel="details">
          <span class="inline-flex items-center gap-3">
            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-6.2 8-12a8 8 0 1 0-16 0c0 5.8 8 12 8 12z"/><circle cx="12" cy="10" r="3"/></svg>
            <span data-ar="تفاصيل الحساب">Account Details</span>
          </span>
        </button>

        <div class="pt-4 mt-2 border-t border-linen">
          <a href="profile.php?logout=1" class="side-link text-[#B3261E] hover:text-[#B3261E]">
            <span class="inline-flex items-center gap-3">
              <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
              <span data-ar="تسجيل الخروج">Sign Out</span>
            </span>
          </a>
        </div>
      </nav>
    </aside>

    <div class="lg:col-span-9 min-w-0">

      <section id="panel-orders" class="pf-panel on space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 pb-6 border-b border-charcoal">
          <div>
            <p class="eyebrow" data-ar="سجل الطلبات">ORDERS</p>
            <h1 class="font-serif font-medium text-[clamp(32px,3.8vw,46px)] leading-[1.08] text-charcoal" data-ar="طلباتي وحالات التنفيذ">My Orders</h1>
          </div>
          <div class="flex items-center gap-6 text-xs">
            <div><span class="text-taupe block" data-ar="نشطة">Active</span><b class="font-serif text-xl font-normal text-bronze"><?= $activeOrdersCount ?></b></div>
            <span class="w-px h-6 bg-linen"></span>
            <div><span class="text-taupe block" data-ar="الديبوزيت">Paid</span><b class="font-serif text-xl font-normal text-charcoal" dir="ltr"><?= number_format($totalPaidNow) ?> EGP</b></div>
            <span class="w-px h-6 bg-linen"></span>
            <div><span class="text-taupe block" data-ar="المتبقي">Remaining</span><b class="font-serif text-xl font-normal text-charcoal" dir="ltr"><?= number_format($totalRemaining) ?> EGP</b></div>
          </div>
        </div>

        <?php if (!$orders): ?>
          <?php
          require_once __DIR__ . '/../includes/components/empty-state.php';
          gwRenderEmptyState([
              'icon'       => 'orders',
              'eyebrow_en' => 'Order History',
              'eyebrow_ar' => 'سجل الطلبات',
              'title_en'   => 'No orders yet.',
              'title_ar'   => 'لا توجد طلبات حتى الآن.',
              'desc_en'    => 'Explore our collection and place your first made-to-measure wall mural order.',
              'desc_ar'    => 'استكشف مجموعتنا وابدأ طلبك الأول لورق الحائط المطبوع على مقاس جدارك.',
              'primary'    => [
                  'label_en' => 'Explore Products',
                  'label_ar' => 'تصفح المنتجات',
                  'href'     => gwUrl('pages/products.php'),
              ],
              'secondary'  => [
                  'label_en' => 'Design Your Wall',
                  'label_ar' => 'صمّم جدارك',
                  'href'     => gwUrl('pages/customize.php'),
              ],
          ]);
          ?>
        <?php else: ?>
          <div class="divide-y divide-linen border-b border-linen">
            <?php foreach ($orders as $ord): ?>
              <?php
                $oid = (int)$ord['id'];
                $itemsForOrder = $orderItemsMap[$oid] ?? [];
                $stKey = (string)($ord['status'] ?? 'pending_proof');
                $stEn = $statusLabels[$stKey]['en'] ?? $stKey;
                $stAr = $statusLabels[$stKey]['ar'] ?? $stKey;
                $pmEn = (string)($ord['pm_en'] ?: $ord['payment_method']);
                $pmAr = (string)($ord['pm_ar'] ?: $ord['payment_method']);
              ?>
              <article class="py-6">
                <div class="grid lg:grid-cols-12 gap-4 lg:gap-6 items-start">
                  <div class="lg:col-span-5">
                    <div class="flex flex-wrap items-center gap-3">
                      <b class="font-serif text-xl sm:text-2xl font-normal text-charcoal" dir="ltr"><?= e((string)$ord['order_number']) ?></b>
                      <span class="px-3 py-0.5 rounded-full bg-cream border border-linen text-[11px] font-medium text-bronze" data-ar="<?= e($stAr) ?>"><?= e($stEn) ?></span>
                    </div>
                    <p class="text-xs text-taupe mt-1" dir="ltr"><?= e((string)$ord['created_at']) ?> · <?= e((string)$ord['city']) ?>, <?= e((string)$ord['governorate']) ?></p>
                  </div>

                  <div class="lg:col-span-4 text-xs text-umber space-y-1">
                    <div><span data-ar="الدفع:">Payment:</span> <b class="font-medium text-charcoal" data-ar="<?= e($pmAr) ?>"><?= e($pmEn) ?></b> (<?= e((string)$ord['payment_option']) ?> · <?= (int)$ord['deposit_percent'] ?>%)</div>
                    <div dir="ltr"><span data-ar="المدفوع:">Paid:</span> <b class="text-bronze"><?= number_format((float)$ord['pay_now_amount']) ?> EGP</b> · <span data-ar="المتبقي:">Remaining:</span> <b class="text-charcoal"><?= number_format((float)$ord['remaining_amount']) ?> EGP</b></div>
                  </div>

                  <div class="lg:col-span-3 flex lg:flex-col lg:items-end justify-between gap-3">
                    <b class="font-serif text-2xl font-normal text-charcoal leading-none" dir="ltr"><?= number_format((float)$ord['grand_total']) ?> <span class="text-xs font-sans text-umber" data-ar="جنيه">EGP</span></b>
                    <div class="flex items-center gap-4 text-xs">
                      <button type="button" data-toggle-order="ord-<?= $oid ?>" class="font-medium text-charcoal underline underline-offset-4 hover:text-bronze transition-colors cursor-pointer" data-ar="تفاصيل الأوردر">Order Details</button>
                      <a href="<?= e(gwUrl('pages/order_receipt.php?order=' . rawurlencode((string)$ord['order_number']))) ?>" class="font-medium text-bronze underline underline-offset-4 hover:text-charcoal transition-colors" data-ar="الإيصال">Receipt</a>
                    </div>
                  </div>
                </div>

                <div id="ord-<?= $oid ?>" class="order-drawer mt-5 pt-5 border-t border-linen space-y-4">
                  <div class="overflow-x-auto">
                    <table class="w-full text-xs text-start border-collapse">
                      <thead>
                        <tr class="border-b border-linen text-taupe">
                          <th class="py-2.5 pe-3 font-medium text-start" data-ar="التصميم">Mural</th>
                          <th class="py-2.5 px-3 font-medium text-start" data-ar="اللون والخامة">Color & Material</th>
                          <th class="py-2.5 px-3 font-medium text-start" data-ar="المقاس والمساحة">Size & Area</th>
                          <th class="py-2.5 px-3 font-medium text-start" data-ar="الكمية">Qty</th>
                          <th class="py-2.5 ps-3 font-medium text-end" data-ar="الإجمالي">Total</th>
                        </tr>
                      </thead>
                      <tbody class="divide-y divide-linen">
                        <?php foreach ($itemsForOrder as $oi): ?>
                          <tr>
                            <td class="py-3 pe-3 font-medium text-charcoal" data-ar="<?= e((string)$oi['product_name_ar']) ?>"><?= e((string)$oi['product_name_en']) ?></td>
                            <td class="py-3 px-3 text-umber"><span data-ar="<?= e((string)$oi['tone_ar']) ?>"><?= e((string)$oi['tone_en']) ?></span> · <span data-ar="<?= e((string)$oi['material_ar']) ?>"><?= e((string)$oi['material_en']) ?></span></td>
                            <td class="py-3 px-3 text-charcoal" dir="ltr"><?= ($oi['item_type'] ?? 'wall') === 'wall' ? ((int)$oi['width_cm'] . '×' . (int)$oi['height_cm'] . ' cm · ' . number_format((float)$oi['bill_area'], 2) . ' m²') : 'Sample Kit' ?></td>
                            <td class="py-3 px-3 text-charcoal" dir="ltr">×<?= (int)$oi['quantity'] ?></td>
                            <td class="py-3 ps-3 text-end font-medium text-charcoal" dir="ltr"><?= number_format((float)$oi['line_total']) ?> EGP</td>
                          </tr>
                        <?php endforeach; ?>
                      </tbody>
                    </table>
                  </div>

                  <div class="flex flex-wrap items-center justify-between gap-3 pt-1 text-xs text-umber">
                    <span><span data-ar="عنوان التسليم:">Address:</span> <b class="font-medium text-charcoal"><?= e((string)$ord['street_address']) ?></b></span>
                    <?php if (!empty($ord['receipt_path'])): ?>
                      <a href="<?= e(gwUrl('api/receipt.php?order=' . rawurlencode((string)$ord['order_number']))) ?>" target="_blank" rel="noopener" class="text-bronze font-medium underline underline-offset-4" data-ar="عرض الإيصال المرفوع">Uploaded Receipt</a>
                    <?php endif; ?>
                  </div>
                </div>
              </article>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>

      <section id="panel-account" class="pf-panel space-y-8">
        <div class="pb-6 border-b border-charcoal">
          <p class="eyebrow" data-ar="ملف الحساب">MY ACCOUNT</p>
          <h2 class="font-serif text-[clamp(32px,3.8vw,46px)] leading-[1.08] text-charcoal" data-ar="ملخص الحساب">Account Overview</h2>
        </div>

        <div class="grid sm:grid-cols-2 lg:grid-cols-4 border-b border-linen divide-y sm:divide-y-0 sm:divide-x divide-linen">
          <div class="py-6 sm:pe-6">
            <span class="text-[10px] uppercase tracking-[.16em] text-taupe block" data-ar="إجمالي الطلبات">Orders</span>
            <b class="font-serif text-3xl font-normal text-charcoal mt-1 block"><?= count($orders) ?></b>
          </div>
          <div class="py-6 sm:px-6">
            <span class="text-[10px] uppercase tracking-[.16em] text-taupe block" data-ar="طلبات نشطة">Active</span>
            <b class="font-serif text-3xl font-normal text-bronze mt-1 block"><?= $activeOrdersCount ?></b>
          </div>
          <div class="py-6 sm:px-6">
            <span class="text-[10px] uppercase tracking-[.16em] text-taupe block" data-ar="الديبوزيت المدفوع">Paid Deposit</span>
            <b class="font-serif text-3xl font-normal text-charcoal mt-1 block" dir="ltr"><?= number_format($totalPaidNow) ?> <span class="text-xs font-sans text-umber" data-ar="جنيه">EGP</span></b>
          </div>
          <div class="py-6 sm:ps-6">
            <span class="text-[10px] uppercase tracking-[.16em] text-taupe block" data-ar="المتبقي">Remaining</span>
            <b class="font-serif text-3xl font-normal text-charcoal mt-1 block" dir="ltr"><?= number_format($totalRemaining) ?> <span class="text-xs font-sans text-umber" data-ar="جنيه">EGP</span></b>
          </div>
        </div>

        <div class="grid sm:grid-cols-2 gap-x-10 gap-y-2 text-sm max-w-3xl">
          <div class="py-3.5 border-b border-linen flex justify-between gap-4">
            <span class="text-umber" data-ar="الاسم الكامل">Full Name</span>
            <b class="font-medium text-charcoal" id="ovName"><?= e((string)$user['full_name']) ?></b>
          </div>
          <div class="py-3.5 border-b border-linen flex justify-between gap-4">
            <span class="text-umber" data-ar="البريد الإلكتروني">Email</span>
            <span class="text-charcoal" id="ovEmail" dir="ltr"><?= e((string)$user['email']) ?></span>
          </div>
          <div class="py-3.5 border-b border-linen flex justify-between gap-4">
            <span class="text-umber" data-ar="رقم الهاتف">Phone</span>
            <span class="text-charcoal" id="ovPhone" dir="ltr"><?= e((string)($user['phone'] ?: '—')) ?></span>
          </div>
          <div class="py-3.5 border-b border-linen flex justify-between gap-4">
            <span class="text-umber" data-ar="المدينة">City</span>
            <span class="text-charcoal" id="ovCity"><?= e((string)($user['city'] ?: '—')) ?></span>
          </div>
          <div class="sm:col-span-2 py-3.5 border-b border-linen flex justify-between gap-4">
            <span class="text-umber" data-ar="العنوان">Address</span>
            <span class="text-charcoal text-end" id="ovAddress"><?= e((string)($user['street_address'] ?: '—')) ?></span>
          </div>
        </div>
      </section>

      <section id="panel-details" class="pf-panel space-y-8">
        <div class="pb-6 border-b border-charcoal">
          <p class="eyebrow" data-ar="تعديل البيانات">ACCOUNT DETAILS</p>
          <h2 class="font-serif text-[clamp(32px,3.8vw,46px)] leading-[1.08] text-charcoal" data-ar="تفاصيل الحساب">Account Details</h2>
        </div>

        <form id="profileForm" class="space-y-5 max-w-2xl" novalidate>
          <div>
            <label for="pfName" class="block text-xs font-medium uppercase tracking-[.12em] text-umber mb-1.5" data-ar="الاسم الكامل *">Full Name*</label>
            <div class="inp-shell">
              <span class="inp-ico" aria-hidden="true">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21a8 8 0 0 0-16 0"/><circle cx="12" cy="8" r="4"/></svg>
              </span>
              <input id="pfName" name="full_name" type="text" value="<?= e((string)$user['full_name']) ?>" class="field-in" required>
            </div>
          </div>

          <div class="grid sm:grid-cols-2 gap-4">
            <div>
              <label for="pfEmail" class="block text-xs font-medium uppercase tracking-[.12em] text-umber mb-1.5" data-ar="البريد الإلكتروني *">Email Address*</label>
              <div class="inp-shell">
                <span class="inp-ico" aria-hidden="true">
                  <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg>
                </span>
                <input id="pfEmail" name="email" type="email" value="<?= e((string)$user['email']) ?>" class="field-in" dir="ltr" required>
              </div>
            </div>

            <div>
              <label for="pfPhone" class="block text-xs font-medium uppercase tracking-[.12em] text-umber mb-1.5" data-ar="رقم الهاتف">Phone</label>
              <div class="inp-shell">
                <span class="inp-ico" aria-hidden="true">
                  <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.12.81.37 1.6.72 2.34a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.74.35 1.53.6 2.34.72A2 2 0 0 1 22 16.92z"/></svg>
                </span>
                <input id="pfPhone" name="phone" type="tel" value="<?= e((string)($user['phone'] ?? '')) ?>" class="field-in" dir="ltr">
              </div>
            </div>
          </div>

          <div class="grid sm:grid-cols-2 gap-4">
            <div>
              <label for="pfAddress" class="block text-xs font-medium uppercase tracking-[.12em] text-umber mb-1.5" data-ar="عنوان الشارع">Street Address</label>
              <div class="inp-shell">
                <span class="inp-ico" aria-hidden="true">
                  <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-6.2 8-12a8 8 0 1 0-16 0c0 5.8 8 12 8 12z"/><circle cx="12" cy="10" r="3"/></svg>
                </span>
                <input id="pfAddress" name="street_address" type="text" value="<?= e((string)($user['street_address'] ?? '')) ?>" class="field-in">
              </div>
            </div>

            <div>
              <label for="pfCity" class="block text-xs font-medium uppercase tracking-[.12em] text-umber mb-1.5" data-ar="المدينة">City</label>
              <div class="inp-shell">
                <span class="inp-ico" aria-hidden="true">
                  <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21h18"/><path d="M5 21V7l7-4 7 4v14"/><path d="M9 10h2M13 10h2M9 14h2M13 14h2"/></svg>
                </span>
                <select id="pfCity" name="city" class="field-in">
                  <option value="" data-ar="اختر المدينة">Select city</option>
                  <?php foreach ($cities as $c): ?>
                    <option value="<?= e($c['val']) ?>" <?= (($user['city'] ?? '') === $c['val']) ? 'selected' : '' ?> data-ar="<?= e($c['ar']) ?>"><?= e($c['en']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>
          </div>

          <p id="pfMsg" class="text-xs min-h-[1.25rem]" role="status"></p>

          <button type="submit" class="cta-dark">
            <span data-ar="حفظ التعديلات">Save Changes</span>
            <span class="arrow">→</span>
          </button>
        </form>
      </section>

    </div>

  </div>

</main>

<script>
(function(){
var $=function(s,c){return(c||document).querySelector(s)};
var $$=function(s,c){return Array.prototype.slice.call((c||document).querySelectorAll(s))};

var lang='en';
$$('[data-ar]').forEach(function(el){el.setAttribute('data-en',el.innerHTML)});

$$('#sideMenu .side-link[data-panel]').forEach(function(btn){
  btn.addEventListener('click',function(){
    var targetId='panel-'+btn.getAttribute('data-panel');
    $$('#sideMenu .side-link[data-panel]').forEach(function(x){x.classList.toggle('on',x===btn)});
    $$('.pf-panel').forEach(function(p){p.classList.toggle('on',p.id===targetId)});
  });
});

$$('[data-toggle-order]').forEach(function(btn){
  btn.addEventListener('click',function(){
    var target=$('#'+btn.getAttribute('data-toggle-order'));
    if(target)target.classList.toggle('open');
  });
});

$('#profileForm').addEventListener('submit',function(e){
  e.preventDefault();
  var ar=lang==='ar';
  var msg=$('#pfMsg');
  var nameVal=$('#pfName').value.trim();
  var emailVal=$('#pfEmail').value.trim();

  if(!nameVal||!emailVal||!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailVal)){
    msg.textContent=ar?'يرجى إدخال الاسم الكامل وبريد إلكتروني صحيح.':'Please enter your full name and a valid email address.';
    msg.className='text-xs min-h-[1.25rem] text-[#B3261E]';
    return;
  }

  var fd=new FormData(e.target);
  fd.append('action','update_profile');
  fd.append('csrf_token',<?= json_encode(gwCsrfToken()) ?>);

  fetch(window.location.href,{method:'POST',body:fd})
    .then(function(r){return r.json()})
    .then(function(d){
      if(!d||!d.ok){
        msg.textContent=ar?(d&&d.error==='email_exists'?'هذا البريد الإلكتروني مستخدم بالفعل.':'تعذر حفظ التعديلات.'):(d&&d.error==='email_exists'?'Email is already in use.':'Could not update profile.');
        msg.className='text-xs min-h-[1.25rem] text-[#B3261E]';
        return;
      }
      if($('#sideUserName'))$('#sideUserName').textContent=d.user.full_name;
      if($('#ovName'))$('#ovName').textContent=d.user.full_name;
      if($('#ovEmail'))$('#ovEmail').textContent=d.user.email;
      if($('#ovPhone'))$('#ovPhone').textContent=d.user.phone||'—';
      if($('#ovCity'))$('#ovCity').textContent=d.user.city||'—';
      if($('#ovAddress'))$('#ovAddress').textContent=d.user.street_address||'—';
      msg.textContent=ar?'تم حفظ بياناتك بنجاح ✓':'Profile updated ✓';
      msg.className='text-xs min-h-[1.25rem] text-bronze font-medium';
    })
    .catch(function(){
      msg.textContent=ar?'حدث خطأ في الاتصال بالخادم.':'Network error. Please try again.';
      msg.className='text-xs min-h-[1.25rem] text-[#B3261E]';
    });
});

function setLang(l){
  lang=l;var ar=l==='ar';
  document.documentElement.lang=l;document.documentElement.dir=ar?'rtl':'ltr';
  $$('[data-ar]').forEach(function(el){el.innerHTML=el.getAttribute(ar?'data-ar':'data-en')});
}

var saved=null;try{saved=localStorage.getItem('gw-lang')}catch(e){}
if(saved==='ar')setLang('ar');
})();
</script>
<?php require __DIR__ . "/../includes/footer.php"; ?>
</body>
</html>