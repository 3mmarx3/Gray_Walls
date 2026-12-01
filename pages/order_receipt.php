<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/custom_design_service.php';

header('Cache-Control: no-store, no-cache, must-revalidate, private');
header('Pragma: no-cache');

$orderRef = trim((string)($_GET['order'] ?? ''));

if ($orderRef !== '') {
    $stmt = $pdo->prepare('
        SELECT o.*, pm.name_en AS pm_en, pm.name_ar AS pm_ar, pm.account_value AS pm_account
        FROM orders o
        LEFT JOIN payment_methods pm ON pm.code = o.payment_method
        WHERE o.order_number = ?
        LIMIT 1
    ');
    $stmt->execute([$orderRef]);
} else {
    $stmt = $pdo->prepare('
        SELECT o.*, pm.name_en AS pm_en, pm.name_ar AS pm_ar, pm.account_value AS pm_account
        FROM orders o
        LEFT JOIN payment_methods pm ON pm.code = o.payment_method
        WHERE o.session_id = ?
        ORDER BY o.id DESC
        LIMIT 1
    ');
    $stmt->execute([session_id()]);
}

$order = $stmt->fetch();
if (!$order) {
    gwRenderErrorPage(404, 'Order receipt not found.', 'We could not locate an order matching this reference number. Please verify the order code or contact our studio.');
}

$curSession = session_id();
$ownedOrders = is_array($_SESSION['gw_owned_orders'] ?? null) ? $_SESSION['gw_owned_orders'] : [];
$sessUser = is_array($_SESSION['gw_user'] ?? null) ? $_SESSION['gw_user'] : [];
$sessRole = strtolower((string)($sessUser['role'] ?? ''));
$isOwner = false;
if (in_array($sessRole, ['admin', 'super_admin'], true)) {
    $isOwner = true;
} elseif (!empty($order['session_id']) && hash_equals((string)$order['session_id'], $curSession)) {
    $isOwner = true;
} elseif (in_array((string)$order['order_number'], $ownedOrders, true)) {
    $isOwner = true;
} elseif (!empty($sessUser['email']) && !empty($order['email']) && strcasecmp((string)$sessUser['email'], (string)$order['email']) === 0) {
    $isOwner = true;
}
if (!$isOwner) {
    gwRenderErrorPage(403, 'Access denied.', 'You do not have permission to view this order receipt. Please sign in with the account that placed the order.');
}

$itemStmt = $pdo->prepare('
    SELECT oi.*, p.detail_img,
           (SELECT pm.src FROM product_media pm WHERE pm.product_id = oi.product_id AND pm.media_type = "img" ORDER BY pm.sort_order ASC, pm.id ASC LIMIT 1) AS media_img
    FROM order_items oi
    LEFT JOIN products p ON p.id = oi.product_id
    WHERE oi.order_id = ?
    ORDER BY oi.id ASC
');
$itemStmt->execute([(int)$order['id']]);
$orderItems = $itemStmt->fetchAll();

$totalArea = 0.0;
$totalPanels = 0;
foreach ($orderItems as $oi) {
    $q = max(1, (int)$oi['quantity']);
    $totalArea += (float)$oi['bill_area'] * $q;
    $totalPanels += (int)$oi['panels'] * $q;
}

$pmEn = (string)($order['pm_en'] ?: $order['payment_method']);
$pmAr = (string)($order['pm_ar'] ?: $order['payment_method']);
$pmAccount = (string)($order['pm_account'] ?? '');
$receiptPath = (string)($order['receipt_path'] ?? '');
$receiptUrl = $receiptPath !== '' ? gwUrl('api/receipt.php?order=' . rawurlencode((string)$order['order_number'])) : '';
$isPdfReceipt = $receiptPath !== '' && strtolower(pathinfo($receiptPath, PATHINFO_EXTENSION)) === 'pdf';
$isDepositPlan = (($order['payment_option'] ?? 'deposit') === 'deposit');

$waTextAr = 'مرحباً Gray Walls، أرسل تأكيد الطلب رقم ' . $order['order_number']
    . ' - المدفوع الآن: ' . number_format((float)$order['pay_now_amount']) . ' جنيه'
    . ' - المتبقي: ' . number_format((float)$order['remaining_amount']) . ' جنيه'
    . ' - الاسم: ' . $order['full_name'] . ' (' . $order['phone'] . ').';

$waTextEn = 'Hello Gray Walls, confirming Order ' . $order['order_number']
    . ' - Paid Now: ' . number_format((float)$order['pay_now_amount']) . ' EGP'
    . ' - Remaining: ' . number_format((float)$order['remaining_amount']) . ' EGP'
    . ' - Name: ' . $order['full_name'] . ' (' . $order['phone'] . ').';
?>
<!doctype html>
<html lang="en" dir="ltr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Order Receipt <?= e((string)$order['order_number']) ?> — Gray Walls</title>
<meta name="description" content="Official order receipt, custom wall dimensions, deposit summary, and shipping details.">
<link rel="icon" href="logo/gray-walls-G-charcoal.png">
<script src="https://cdn.tailwindcss.com"></script>
<script>
tailwind.config={theme:{extend:{colors:{charcoal:'#1E1E1C',umber:'#6A5F4E',taupe:'#8A8479',greige:'#B7B2A6',linen:'#E8E5DF',cream:'#F7F5F0',bronze:'#765338',lightbronze:'#C19A6B',ink:'#2B2A28'},fontFamily:{serif:['TM Serif','Georgia','serif'],sans:['TM Sans','Helvetica Neue','Arial','sans-serif']},letterSpacing:{label:'.2em'}}}}
</script>
<style>
@font-face{font-family:'TM Serif';src:url('fonts/thmanyahserifdisplay-Regular.woff2') format('woff2');font-weight:400;font-display:swap}
@font-face{font-family:'TM Serif';src:url('fonts/thmanyahserifdisplay-Medium.woff2') format('woff2');font-weight:500;font-display:swap}
@font-face{font-family:'TM Serif';src:url('fonts/thmanyahserifdisplay-Bold.woff2') format('woff2');font-weight:700;font-display:swap}
@font-face{font-family:'TM Sans';src:url('fonts/thmanyahsans-Regular.woff2') format('woff2');font-weight:400;font-display:swap}
@font-face{font-family:'TM Sans';src:url('fonts/thmanyahsans-Medium.woff2') format('woff2');font-weight:500;font-display:swap}
@font-face{font-family:'TM Sans';src:url('fonts/thmanyahsans-Bold.woff2') format('woff2');font-weight:700;font-display:swap}
html{scroll-behavior:smooth}
html,body{overflow-x:clip;max-width:100%;background:#FFFFFF}
body{line-height:1.7;font-variant-numeric:tabular-nums;color:#1E1E1C}
[dir="rtl"] body{line-height:1.9}
[dir="rtl"] [class*="tracking-"],[dir="rtl"] .eyebrow{letter-spacing:0!important;text-transform:none!important}
[dir="rtl"] .arrow{display:inline-block;transform:scaleX(-1)}
:focus-visible{outline:2px solid #765338;outline-offset:3px}
img{display:block;max-width:100%}
.eyebrow{font-size:11px;letter-spacing:.24em;text-transform:uppercase;color:#765338;margin-bottom:8px;font-weight:500}
.cta-dark{display:inline-flex;align-items:center;justify-content:center;gap:10px;height:48px;padding:0 26px;background:#1E1E1C;color:#FFFFFF;font-size:12px;letter-spacing:.15em;text-transform:uppercase;font-weight:500;border-radius:8px;transition:background .22s;cursor:pointer}
.cta-dark:hover{background:#765338}
[dir="rtl"] .cta-dark{letter-spacing:0;text-transform:none}
@media print{
  .no-print{display:none!important}
  body{background:#FFFFFF!important}
}
</style>
<?php require_once __DIR__ . "/../includes/tracking/Tracking.php"; GrayWallsTracking::init($pdo); echo GrayWallsTracking::renderHeadScripts("../"); ?>
</head>
<body class="bg-white text-charcoal font-sans antialiased">
<?php echo GrayWallsTracking::renderBodyNoScript(); require __DIR__ . "/../includes/navbar.php"; ?>

<main class="max-w-[1440px] mx-auto px-5 sm:px-8 py-10 sm:py-14">

  <div class="no-print flex flex-wrap items-center justify-between gap-4 pb-7 border-b border-linen">
    <div class="flex items-center gap-3 text-xs">
      <a href="cart.php" class="inline-flex items-center gap-2 text-taupe hover:text-charcoal transition-colors">
        <span class="w-5 h-5 rounded-full bg-bronze text-white inline-flex items-center justify-center text-[10px]">✓</span>
        <span data-ar="السلة">Cart</span>
      </a>
      <span class="w-8 h-px bg-bronze"></span>
      <a href="checkout.php" class="inline-flex items-center gap-2 text-taupe hover:text-charcoal transition-colors">
        <span class="w-5 h-5 rounded-full bg-bronze text-white inline-flex items-center justify-center text-[10px]">✓</span>
        <span data-ar="الدفع والديبوزيت">Checkout & Deposit</span>
      </a>
      <span class="w-8 h-px bg-charcoal"></span>
      <span class="inline-flex items-center gap-2 font-medium text-charcoal">
        <span class="w-5 h-5 rounded-full bg-charcoal text-white inline-flex items-center justify-center text-[10px]">3</span>
        <span data-ar="إيصال الطلب">Receipt</span>
      </span>
    </div>

    <div class="flex items-center gap-2.5">
      <button type="button" onclick="window.print()" class="h-10 px-4 rounded-lg border border-charcoal bg-white text-xs font-medium text-charcoal hover:bg-charcoal hover:text-white transition-colors cursor-pointer" data-ar="طباعة الإيصال">Print Receipt</button>
      <a href="products.php" class="h-10 px-4 rounded-lg border border-linen text-xs font-medium text-umber hover:text-charcoal hover:border-charcoal inline-flex items-center transition-colors" data-ar="متابعة التسوّق">Continue Shopping</a>
    </div>
  </div>

  <div class="pt-9 pb-8 border-b border-charcoal flex flex-col lg:flex-row lg:items-end justify-between gap-6">
    <div>
      <span class="eyebrow" data-ar="إيصال طلب رسمي · GRAY WALLS">OFFICIAL ORDER RECEIPT · GRAY WALLS</span>
      <h1 class="font-serif font-medium text-[clamp(34px,4.5vw,54px)] leading-[1.05] text-charcoal" data-ar="إيصال تأكيد الطلب والديبوزيت">Order & Deposit Receipt</h1>
      <p class="mt-2.5 text-sm text-umber max-w-2xl" data-ar="تم تسجيل طلبك وإيصال الدفع. سنراجع التحويل ونرسل لك بروفة المقاس على واتساب قبل بدء الطباعة.">Your custom wall order and payment receipt are logged. We verify your transfer and send your scaled WhatsApp layout proof before printing begins.</p>
    </div>

    <div class="flex flex-wrap items-center gap-6 sm:gap-8 text-xs border-t lg:border-t-0 lg:border-s border-linen pt-4 lg:pt-0 lg:ps-8">
      <div>
        <span class="text-[10px] uppercase tracking-[.16em] text-taupe block" data-ar="رقم الطلب">Order Ref</span>
        <b class="font-serif text-xl text-charcoal mt-0.5 block" dir="ltr"><?= e((string)$order['order_number']) ?></b>
      </div>
      <span class="w-px h-8 bg-linen"></span>
      <div>
        <span class="text-[10px] uppercase tracking-[.16em] text-taupe block" data-ar="التاريخ">Date</span>
        <b class="font-normal text-sm text-charcoal mt-1 block" dir="ltr"><?= e((string)$order['created_at']) ?></b>
      </div>
      <span class="w-px h-8 bg-linen"></span>
      <div>
        <span class="text-[10px] uppercase tracking-[.16em] text-taupe block" data-ar="الحالة">Status</span>
        <b class="font-medium text-sm text-bronze mt-1 block" dir="ltr"><?= e((string)$order['status']) ?></b>
      </div>
    </div>
  </div>

  <div class="grid sm:grid-cols-3 border-b border-linen divide-y sm:divide-y-0 sm:divide-x divide-linen">
    <div class="py-6 sm:pe-8">
      <span class="text-[11px] uppercase tracking-[.16em] text-bronze font-semibold block" data-ar="<?= $isDepositPlan ? 'المدفوع الآن (ديبوزيت ' . (int)$order['deposit_percent'] . '٪)' : 'المدفوع الآن (سداد كامل)' ?>"><?= $isDepositPlan ? 'Paid Now (Deposit ' . (int)$order['deposit_percent'] . '%)' : 'Paid Now (Full)' ?></span>
      <b class="font-serif text-3xl sm:text-4xl font-medium text-charcoal mt-1.5 block" dir="ltr"><?= number_format((float)$order['pay_now_amount']) ?> <span class="text-sm font-sans text-umber" data-ar="جنيه">EGP</span></b>
      <span class="text-xs text-umber mt-1 block" data-ar="<?= e($pmAr) ?>"><?= e($pmEn) ?></span>
    </div>

    <div class="py-6 sm:px-8">
      <span class="text-[11px] uppercase tracking-[.16em] text-taupe block" data-ar="المبلغ المتبقي">Remaining Balance</span>
      <b class="font-serif text-3xl sm:text-4xl font-medium text-charcoal mt-1.5 block" dir="ltr"><?= number_format((float)$order['remaining_amount']) ?> <span class="text-sm font-sans text-umber" data-ar="جنيه">EGP</span></b>
      <span class="text-xs text-taupe mt-1 block" data-ar="يُسدّد عند الاستلام أو التركيب">Due upon delivery / install</span>
    </div>

    <div class="py-6 sm:ps-8">
      <span class="text-[11px] uppercase tracking-[.16em] text-taupe block" data-ar="إجمالي الطلب الكلي">Total Order Amount</span>
      <b class="font-serif text-3xl sm:text-4xl font-medium text-charcoal mt-1.5 block" dir="ltr"><?= number_format((float)$order['grand_total']) ?> <span class="text-sm font-sans text-umber" data-ar="جنيه">EGP</span></b>
      <span class="text-xs text-taupe mt-1 block" dir="ltr"><?= number_format($totalArea, 1) ?> m² · <?= $totalPanels ?> panels</span>
    </div>
  </div>

  <div class="grid lg:grid-cols-12 gap-10 lg:gap-14 py-9 border-b border-linen text-sm">
    <div class="lg:col-span-6 space-y-3">
      <h2 class="text-xs uppercase tracking-[.18em] text-bronze font-semibold pb-2 border-b border-linen" data-ar="بيانات العميل والتوصيل">Customer & Delivery Details</h2>
      <div class="flex justify-between gap-4 py-1"><span class="text-umber" data-ar="الاسم">Name</span><b class="font-medium text-charcoal"><?= e((string)$order['full_name']) ?></b></div>
      <div class="flex justify-between gap-4 py-1"><span class="text-umber" data-ar="الموبايل / واتساب">Phone</span><b class="font-medium text-charcoal" dir="ltr"><?= e((string)$order['phone']) ?></b></div>
      <?php if (!empty($order['email'])): ?>
        <div class="flex justify-between gap-4 py-1"><span class="text-umber" data-ar="البريد الإلكتروني">Email</span><span class="text-charcoal" dir="ltr"><?= e((string)$order['email']) ?></span></div>
      <?php endif; ?>
      <div class="flex justify-between gap-4 py-1"><span class="text-umber" data-ar="المحافظة والمدينة">Location</span><span class="text-charcoal"><?= e((string)$order['governorate']) ?> · <?= e((string)$order['city']) ?></span></div>
      <div class="flex justify-between gap-4 py-1"><span class="text-umber" data-ar="العنوان">Address</span><span class="text-charcoal text-end"><?= e((string)$order['street_address']) ?></span></div>
      <div class="flex justify-between gap-4 py-1"><span class="text-umber" data-ar="موعد البروفة">Proof Window</span><span class="text-charcoal" dir="ltr"><?= e((string)$order['preferred_time']) ?></span></div>
    </div>

    <div class="lg:col-span-6 space-y-3">
      <h2 class="text-xs uppercase tracking-[.18em] text-bronze font-semibold pb-2 border-b border-linen" data-ar="تفاصيل السداد والإيصال">Payment & Receipt Details</h2>
      <div class="flex justify-between gap-4 py-1"><span class="text-umber" data-ar="وسيلة الدفع">Payment Method</span><b class="font-medium text-charcoal" data-ar="<?= e($pmAr) ?>"><?= e($pmEn) ?></b></div>
      <?php if ($pmAccount !== ''): ?>
        <div class="flex justify-between gap-4 py-1"><span class="text-umber" data-ar="الحساب / المحفظة">Account / Wallet</span><span class="text-charcoal" dir="ltr"><?= e($pmAccount) ?></span></div>
      <?php endif; ?>
      <div class="flex justify-between gap-4 py-1"><span class="text-umber" data-ar="نظام الدفع">Payment Option</span><span class="text-charcoal" dir="ltr"><?= e((string)$order['payment_option']) ?> (<?= (int)$order['deposit_percent'] ?>%)</span></div>
      <?php if (!empty($order['promo_code'])): ?>
        <div class="flex justify-between gap-4 py-1"><span class="text-umber" data-ar="كود الخصم">Promo Code</span><span class="text-bronze font-medium" dir="ltr"><?= e((string)$order['promo_code']) ?></span></div>
      <?php endif; ?>
      <?php if (!empty($order['wall_notes'])): ?>
        <div class="flex justify-between gap-4 py-1"><span class="text-umber" data-ar="ملاحظات الجدار">Wall Notes</span><span class="text-charcoal text-end"><?= e((string)$order['wall_notes']) ?></span></div>
      <?php endif; ?>
      <?php if ($receiptUrl !== ''): ?>
        <div class="pt-2">
          <a href="<?= e($receiptUrl) ?>" target="_blank" rel="noopener" class="inline-flex items-center gap-2 text-xs font-medium text-bronze underline underline-offset-4" data-ar="فتح إيصال التحويل المرفوع">View Uploaded Payment Receipt</a>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="py-9 border-b border-linen">
    <h2 class="text-xs uppercase tracking-[.18em] text-bronze font-semibold mb-4" data-ar="المنتجات والمقاسات المطلوبة">Ordered Murals & Specifications</h2>
    <div class="overflow-x-auto">
      <table class="w-full text-sm text-start border-collapse">
        <thead>
          <tr class="border-b border-charcoal text-xs text-taupe">
            <th class="py-3 pe-4 font-medium text-start" data-ar="التصميم">Mural</th>
            <th class="py-3 px-4 font-medium text-start" data-ar="اللون والخامة">Color & Material</th>
            <th class="py-3 px-4 font-medium text-start" data-ar="المقاس والمساحة">Size & Area</th>
            <th class="py-3 px-4 font-medium text-start" data-ar="الكمية">Qty</th>
            <th class="py-3 ps-4 font-medium text-end" data-ar="الإجمالي">Total</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-linen">
          <?php foreach ($orderItems as $oi):
            $oiIsCustom = !empty($oi['is_custom_design']);
            $oiCfg = gwParseCustomConfig($oi['custom_config_json'] ?? null, $oi['item_note'] ?? null);
            $oiImg = gwResolveCustomPreviewImg($oi, 400);
            $oiFullImg = gwResolveCustomPreviewImg($oi, 1400);
            $oiHasUpload = !empty($oi['custom_image_path']) || !empty($oiCfg['is_uploaded_artwork']);
            $oiZoom = (int)($oiCfg['zoom_pct'] ?? 100);
            $oiCustomNote = trim((string)($oiCfg['notes'] ?? ''));
          ?>
            <tr>
              <td class="py-4 pe-4">
                <div class="flex items-start gap-3">
                  <a href="<?= e($oiFullImg) ?>" target="_blank" rel="noopener" class="w-12 h-14 rounded-lg overflow-hidden bg-cream border border-linen shrink-0 block">
                    <img src="<?= e($oiImg) ?>" alt="<?= e((string)$oi['product_name_en']) ?>" class="w-full h-full object-cover">
                  </a>
                  <div class="min-w-0">
                    <?php if ($oiIsCustom): ?>
                      <div class="flex flex-wrap items-center gap-1 mb-1">
                        <span class="inline-block px-2 py-0.5 rounded-full bg-bronze/15 text-bronze text-[9px] uppercase tracking-[.12em] font-semibold" data-ar="تصميم مخصص">Custom Wall Design</span>
                        <?php if (!empty($oi['custom_design_code'])): ?>
                          <span class="text-[10px] font-mono text-charcoal bg-cream border border-linen px-1.5 py-0.5 rounded" dir="ltr"><?= e((string)$oi['custom_design_code']) ?></span>
                        <?php endif; ?>
                      </div>
                    <?php endif; ?>
                    <b class="font-serif text-lg font-normal text-charcoal block" data-ar="<?= e((string)$oi['product_name_ar']) ?>"><?= e((string)$oi['product_name_en']) ?></b>
                    <span class="text-[11px] text-taupe block" dir="ltr"><?= e((string)$oi['sku']) ?><?= $oiHasUpload ? ' · Uploaded Artwork' : '' ?></span>
                    <?php if ($oiIsCustom && ($oiZoom !== 100 || $oiCustomNote !== '')): ?>
                      <span class="text-[11px] text-umber block mt-0.5">
                        <?= $oiZoom !== 100 ? ('Zoom: ' . $oiZoom . '%') : '' ?>
                        <?= ($oiZoom !== 100 && $oiCustomNote !== '') ? ' · ' : '' ?>
                        <?= $oiCustomNote !== '' ? ('Note: ' . e($oiCustomNote)) : '' ?>
                      </span>
                    <?php endif; ?>
                    <?php if (!empty($oi['offer_name']) && (float)($oi['offer_discount_amount'] ?? 0) > 0): ?>
                      <span class="inline-flex items-center px-2 py-0.5 mt-1 rounded-full bg-[#EEF7F1] border border-[#BFE2CC] text-[#1E6B43] text-[10px] font-semibold">
                        <?= e((string)$oi['offer_name']) ?> (−<?= number_format((float)$oi['offer_discount_amount']) ?> EGP)
                      </span>
                    <?php endif; ?>
                  </div>
                </div>
              </td>
              <td class="py-4 px-4 text-xs text-umber">
                <span data-ar="<?= e((string)$oi['tone_ar']) ?>"><?= e((string)$oi['tone_en']) ?></span> ·
                <span data-ar="<?= e((string)$oi['material_ar']) ?>"><?= e((string)$oi['material_en']) ?></span>
              </td>
              <td class="py-4 px-4 text-xs text-charcoal" dir="ltr">
                <?php if (($oi['item_type'] ?? 'wall') === 'wall'): ?>
                  <?= (int)$oi['width_cm'] ?>×<?= (int)$oi['height_cm'] ?> cm · <?= number_format((float)$oi['bill_area'], 2) ?> m² · <?= (int)$oi['panels'] ?> panels
                  <?= isset($oi['safety_margin']) ? (!empty($oi['safety_margin']) ? ' · +10% margin' : ' · Exact cut') : '' ?>
                  <?= !empty($oi['include_install']) ? ' · +Install' : '' ?>
                <?php else: ?>
                  Sample Kit
                <?php endif; ?>
              </td>
              <td class="py-4 px-4 text-xs text-charcoal" dir="ltr">×<?= (int)$oi['quantity'] ?></td>
              <td class="py-4 ps-4 text-end font-medium text-charcoal" dir="ltr">
                <?php if ((float)($oi['offer_discount_amount'] ?? 0) > 0 && (float)($oi['original_subtotal'] ?? 0) > 0): ?>
                  <s class="text-xs text-taupe block"><?= number_format((float)$oi['original_subtotal']) ?> EGP</s>
                <?php endif; ?>
                <?= number_format((float)$oi['line_total']) ?> <span class="text-xs text-umber" data-ar="جنيه">EGP</span>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="grid lg:grid-cols-12 gap-10 lg:gap-14 pt-9 items-start">
    <div class="lg:col-span-6 space-y-5">
      <div class="space-y-2 text-xs text-umber">
        <p data-ar="• الطباعة المخصصة تُنفّذ بعد مراجعة وتأكيد بروفة واتساب.">• Custom printing begins once your WhatsApp layout proof is approved.</p>
        <p data-ar="• التوصيل خلال ٣–٥ أيام عمل لجميع المحافظات داخل أنبوب مقوى.">• Delivery takes 3–5 business days nationwide in a protective tube.</p>
      </div>

      <?php if ($receiptUrl !== ''): ?>
        <div class="pt-2">
          <span class="text-xs uppercase tracking-[.16em] text-bronze font-semibold block mb-3" data-ar="إيصال التحويل المرفق">Uploaded Payment Receipt</span>
          <?php if ($isPdfReceipt): ?>
            <a href="<?= e($receiptUrl) ?>" target="_blank" rel="noopener" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-lg border border-charcoal text-xs font-medium text-charcoal hover:bg-charcoal hover:text-white transition-colors" data-ar="فتح ملف الإيصال (PDF)">Open Receipt PDF</a>
          <?php else: ?>
            <a href="<?= e($receiptUrl) ?>" target="_blank" rel="noopener" class="block max-w-xs overflow-hidden rounded-xl border border-linen bg-cream">
              <img src="<?= e($receiptUrl) ?>" alt="Payment Receipt" class="w-full h-auto object-contain">
            </a>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>

    <div class="lg:col-span-6 space-y-3 text-sm pt-2 border-t lg:border-t-0 lg:border-s border-linen lg:ps-10">
      <div class="flex justify-between">
        <span class="text-umber" data-ar="إجمالي الطباعة">Print Subtotal</span>
        <span class="text-charcoal" dir="ltr"><?= number_format((float)$order['subtotal']) ?> <span class="text-xs text-umber" data-ar="جنيه">EGP</span></span>
      </div>
      <?php if ((float)($order['offer_discount_total'] ?? 0) > 0): ?>
        <div class="flex justify-between text-[#1E6B43]">
          <span data-ar="خصم العروض التلقائي">Product Offers</span>
          <span dir="ltr">-<?= number_format((float)$order['offer_discount_total']) ?> <span class="text-xs" data-ar="جنيه">EGP</span></span>
        </div>
      <?php endif; ?>
      <div class="flex justify-between">
        <span class="text-umber" data-ar="مصاريف التركيب">Installation</span>
        <span class="text-charcoal" dir="ltr"><?= number_format((float)$order['install_total']) ?> <span class="text-xs text-umber" data-ar="جنيه">EGP</span></span>
      </div>
      <?php if ((float)$order['discount_total'] > 0): ?>
        <div class="flex justify-between text-bronze">
          <span data-ar="خصم الكود">Promo Discount</span>
          <span dir="ltr">-<?= number_format((float)$order['discount_total']) ?> <span class="text-xs" data-ar="جنيه">EGP</span></span>
        </div>
      <?php endif; ?>
      <div class="flex justify-between">
        <span class="text-umber" data-ar="مصاريف الشحن">Shipping Fees</span>
        <span class="text-bronze font-medium" data-ar="مجاني">Free</span>
      </div>
      <div class="flex justify-between pt-3 border-t border-linen">
        <span class="font-medium text-charcoal" data-ar="إجمالي الطلب">Grand Total</span>
        <b class="font-serif text-2xl text-charcoal" dir="ltr"><?= number_format((float)$order['grand_total']) ?> <span class="text-xs font-sans text-umber" data-ar="جنيه">EGP</span></b>
      </div>
      <div class="flex justify-between text-bronze font-medium">
        <span data-ar="الديبوزيت / المدفوع الآن">Paid Now (Deposit)</span>
        <span dir="ltr"><?= number_format((float)$order['pay_now_amount']) ?> <span class="text-xs" data-ar="جنيه">EGP</span></span>
      </div>
      <div class="flex justify-between text-umber">
        <span data-ar="المتبقي">Remaining Balance</span>
        <b class="text-charcoal" dir="ltr"><?= number_format((float)$order['remaining_amount']) ?> <span class="text-xs text-umber" data-ar="جنيه">EGP</span></b>
      </div>
    </div>
  </div>

<?php $gwWaRcpt = preg_replace('/[^0-9]/', '', gwSetting($pdo, 'whatsapp_number', '201000000000')) ?: '201000000000'; ?>
  <div class="no-print mt-10 pt-7 border-t border-linen flex flex-wrap items-center justify-between gap-4">
    <a id="waReceiptLink" href="https://wa.me/<?= e($gwWaRcpt) ?>?text=<?= rawurlencode($waTextEn) ?>" target="_blank" rel="noopener" class="cta-dark" data-ar="إرسال الإيصال وطلب البروفة على واتساب">Send Proof Request on WhatsApp</a>
    <a href="products.php" class="h-12 px-6 rounded-[8px] border border-charcoal text-xs uppercase tracking-[.15em] font-medium text-charcoal hover:bg-charcoal hover:text-white inline-flex items-center transition-colors" data-ar="العودة للتصاميم">Back to Murals</a>
  </div>

</main>

<script>
(function(){
var $=function(s,c){return(c||document).querySelector(s)};
var $$=function(s,c){return Array.prototype.slice.call((c||document).querySelectorAll(s))};

var waAr=<?= json_encode($waTextAr, JSON_UNESCAPED_UNICODE) ?>;
var waEn=<?= json_encode($waTextEn, JSON_UNESCAPED_UNICODE) ?>;

$$('[data-ar]').forEach(function(el){el.setAttribute('data-en',el.innerHTML)});

function setLang(l){
  var ar=l==='ar';
  document.documentElement.lang=l;document.documentElement.dir=ar?'rtl':'ltr';
  $$('[data-ar]').forEach(function(el){el.innerHTML=el.getAttribute(ar?'data-ar':'data-en')});
  if($('#waReceiptLink'))$('#waReceiptLink').href='https://wa.me/'+<?= json_encode($gwWaRcpt) ?>+'?text='+encodeURIComponent(ar?waAr:waEn);
}

var saved=null;try{saved=localStorage.getItem('gw-lang')}catch(e){}
if(saved==='ar')setLang('ar');
})();
</script>
<?php
$gwOrderStatusNorm = strtolower(trim((string)($order['status'] ?? '')));
$gwPurchaseEligible = !empty($order)
    && !in_array($gwOrderStatusNorm, ['cancelled', 'canceled', 'failed', 'refunded', 'rejected'], true)
    && !GrayWallsTracking::isPurchaseAlreadyTracked((int)($order['id'] ?? 0), (string)($order['order_number'] ?? ''));
$gwPurchaseEventId = !empty($order['order_number']) ? ('gw_purchase_' . (string)$order['order_number']) : '';
$gwPurchaseItems = [];
$gwPurchaseContentIds = [];
$gwPurchaseNumItems = 0;
if (!empty($orderItems) && is_array($orderItems)) {
    foreach ($orderItems as $poi) {
        $pidStr = (string)($poi['product_id'] ?? '');
        $pQty = max(1, (int)($poi['quantity'] ?? 1));
        $gwPurchaseNumItems += $pQty;
        if ($pidStr !== '') {
            $gwPurchaseContentIds[] = $pidStr;
        }
        $gwPurchaseItems[] = [
            'id' => $pidStr,
            'quantity' => $pQty,
            'item_price' => round((float)($poi['line_total'] ?? 0) / $pQty, 2),
        ];
    }
}
?>
<script>document.addEventListener("DOMContentLoaded",function(){if(typeof window.gwTrack==="function" && <?= $gwPurchaseEligible ? 'true' : 'false' ?>){window.gwTrack('purchase',{event_id:<?= json_encode($gwPurchaseEventId) ?>,transaction_id:<?= json_encode((string)($order['order_number'] ?? '')) ?>,order_id:<?= (int)($order['id'] ?? 0) ?>,value:<?= json_encode(round((float)($order['grand_total'] ?? 0), 2)) ?>,currency:'EGP',num_items:<?= (int)$gwPurchaseNumItems ?>,content_ids:<?= json_encode($gwPurchaseContentIds) ?>,items:<?= json_encode($gwPurchaseItems) ?>});}});</script>
<?php require __DIR__ . "/../includes/footer.php"; ?>
</body>
</html>