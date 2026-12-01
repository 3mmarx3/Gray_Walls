<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/catalog_service.php';
require_once __DIR__ . '/../includes/wishlist_service.php';
require_once __DIR__ . '/../includes/components/product-card.php';

$sessionId = session_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_to_cart') {
    header('Content-Type: application/json; charset=utf-8');
    $pid = (int)($_POST['product_id'] ?? 0);
    $pStmt = $pdo->prepare('SELECT id, sku, base_price FROM products WHERE id = ? AND is_active = 1 LIMIT 1');
    $pStmt->execute([$pid]);
    $prod = $pStmt->fetch();
    if (!$prod) {
        echo json_encode(['ok' => false]);
        exit;
    }

    $isKit = ((string)($prod['sku'] ?? '') === 'GW-KIT');
    $type = $isKit ? 'kit' : 'wall';

    $cwStmt = $pdo->prepare('SELECT id FROM product_colorways WHERE product_id = ? ORDER BY sort_order ASC, id ASC LIMIT 1');
    $cwStmt->execute([$pid]);
    $cid = $cwStmt->fetchColumn() ?: null;

    $mRow = $pdo->query('SELECT id, price_per_m2 FROM materials ORDER BY sort_order ASC, id ASC LIMIT 1')->fetch();
    $mid = $mRow ? (int)$mRow['id'] : null;
    $unitPrice = $isKit ? (float)$prod['base_price'] : ($mRow ? (float)$mRow['price_per_m2'] : (float)$prod['base_price']);
    $w = $isKit ? 0 : 350;
    $h = $isKit ? 0 : 260;
    $billArea = (($w * $h) / 10000) * 1.1;
    $totalPrice = $isKit ? round($unitPrice, 2) : round($billArea * $unitPrice, 2);

    $ins = $pdo->prepare('INSERT INTO cart_items (session_id, product_id, colorway_id, material_id, item_type, width_cm, height_cm, safety_margin, include_install, quantity, unit_price, total_price) VALUES (?, ?, ?, ?, ?, ?, ?, 1, 0, 1, ?, ?)');
    $ins->execute([$sessionId, $pid, $cid, $mid, $type, $w, $h, $unitPrice, $totalPrice]);

    $cntStmt = $pdo->prepare('SELECT COALESCE(SUM(quantity), 0) FROM cart_items WHERE session_id = ?');
    $cntStmt->execute([$sessionId]);
    $cartCount = (int)$cntStmt->fetchColumn();

    echo json_encode(['ok' => true, 'cart_count' => $cartCount]);
    exit;
}

$facets = gwCatalogGetFacets($pdo);
$defaultPerPage = 9;
$queryInput = $_GET;
if (!isset($queryInput['per_page'])) {
    $queryInput['per_page'] = $defaultPerPage;
}
$result = gwCatalogQuery($pdo, $queryInput, $facets);

if (isset($_GET['ajax']) && (string)$_GET['ajax'] === '1') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$categories = $facets['categories'];
$materials = $facets['materials'];
$materialsCount = count($materials);
$maxDiscount = (int)$facets['maxDiscount'];
$minPriceBound = (int)$facets['minPriceBound'];
$maxPriceBound = (int)$facets['maxPriceBound'];
$totalCatalog = (int)$facets['totalCatalog'];

$applied = $result['applied'];
$initialItems = $result['items'];
$initialTotal = (int)$result['total'];
$initialPage = (int)$result['page'];
$initialTotalPages = (int)$result['totalPages'];
$savedWishIds = gwGetWishlistProductIds($pdo);

$bootPayload = [
    'endpoint' => gwUrl('pages/products.php'),
    'checkoutUrl' => gwUrl('pages/checkout.php'),
    'initial' => $result,
    'bounds' => [
        'minPrice' => $minPriceBound,
        'maxPrice' => $maxPriceBound,
        'totalCatalog' => $totalCatalog,
    ],
    'perPage' => $defaultPerPage,
];
?>
<!doctype html>
<html lang="en" dir="ltr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Products — Gray Walls Custom 3D Wallpaper</title>
<meta name="description" content="Explore Gray Walls custom 3D wallpaper collections. Printed to your exact centimetre on European materials.">
<link rel="icon" href="<?= e(gwUrl('logo/gray-walls-G-charcoal.png')) ?>">
<script src="https://cdn.tailwindcss.com"></script>
<script>
tailwind.config={theme:{extend:{colors:{charcoal:'#1E1E1C',umber:'#6A5F4E',taupe:'#8A8479',greige:'#B7B2A6',linen:'#E8E5DF',cream:'#F7F5F0',bronze:'#765338',lightbronze:'#C19A6B',ink:'#2B2A28'},fontFamily:{serif:['TM Serif','Georgia','serif'],sans:['TM Sans','Helvetica Neue','Arial','sans-serif']},letterSpacing:{label:'.2em'}}}}
</script>
<style>
@font-face{font-family:'TM Serif';src:url('<?= e(gwUrl('fonts/thmanyahserifdisplay-Regular.woff2')) ?>') format('woff2');font-weight:400;font-display:swap}
@font-face{font-family:'TM Serif';src:url('<?= e(gwUrl('fonts/thmanyahserifdisplay-Medium.woff2')) ?>') format('woff2');font-weight:500;font-display:swap}
@font-face{font-family:'TM Serif';src:url('<?= e(gwUrl('fonts/thmanyahserifdisplay-Bold.woff2')) ?>') format('woff2');font-weight:700;font-display:swap}
@font-face{font-family:'TM Sans';src:url('<?= e(gwUrl('fonts/thmanyahsans-Regular.woff2')) ?>') format('woff2');font-weight:400;font-display:swap}
@font-face{font-family:'TM Sans';src:url('<?= e(gwUrl('fonts/thmanyahsans-Medium.woff2')) ?>') format('woff2');font-weight:500;font-display:swap}
@font-face{font-family:'TM Sans';src:url('<?= e(gwUrl('fonts/thmanyahsans-Bold.woff2')) ?>') format('woff2');font-weight:700;font-display:swap}
html{scroll-behavior:smooth}
html,body{overflow-x:clip;max-width:100%;background:#FFFFFF}
body{line-height:1.65;color:#1E1E1C}
[dir="rtl"] body{line-height:1.85}
[dir="rtl"] [class*="tracking-"],[dir="rtl"] .gw-eyebrow,[dir="rtl"] .gw-track{letter-spacing:0!important;text-transform:none!important}
[dir="rtl"] .arrow{display:inline-block;transform:scaleX(-1)}
:focus-visible{outline:2px solid #765338;outline-offset:3px}
img{display:block;max-width:100%}

.gw-eyebrow{font-size:11px;letter-spacing:.24em;text-transform:uppercase;color:#765338;margin-bottom:10px;font-weight:500}
.gw-ad-wrap{position:relative;overflow:hidden;border-radius:2px;background:#1E1E1C;min-height:240px}
.gw-ad-slide{position:absolute;inset:0;opacity:0;visibility:hidden;transition:opacity .7s ease,transform .9s ease;transform:scale(1.025);display:flex;align-items:center}
.gw-ad-slide.on{position:relative;opacity:1;visibility:visible;transform:scale(1)}
.gw-ad-slide>img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;z-index:0}
.gw-ad-slide:before{content:"";position:absolute;inset:0;z-index:1;background:linear-gradient(90deg,rgba(22,21,19,.88) 0%,rgba(22,21,19,.52) 55%,rgba(22,21,19,.18) 100%)}
[dir="rtl"] .gw-ad-slide:before{background:linear-gradient(270deg,rgba(22,21,19,.88) 0%,rgba(22,21,19,.52) 55%,rgba(22,21,19,.18) 100%)}
.gw-ad-dot{width:24px;height:2.5px;background:rgba(255,255,255,.35);border-radius:99px;transition:all .3s;cursor:pointer}
.gw-ad-dot.on{width:44px;background:#C19A6B}

.gw-toolbar{position:sticky;top:0;z-index:35;background:rgba(255,255,255,.94);backdrop-filter:blur(12px);-webkit-backdrop-filter:blur(12px);border-top:1px solid #EBE8E2;border-bottom:1px solid #EBE8E2}
.gw-toggle-btn{display:inline-flex;align-items:center;gap:10px;padding:10px 18px;border:1px solid #1E1E1C;background:#FFFFFF;color:#1E1E1C;font-size:13px;font-weight:500;border-radius:2px;transition:all .2s;cursor:pointer}
.gw-toggle-btn:hover{background:#1E1E1C;color:#FFFFFF}

.gw-layout{display:flex;align-items:flex-start}
.gw-sidebar-wrap{width:292px;flex:none;padding-inline-end:30px;margin-inline-end:36px;border-inline-end:1px solid #E8E5DF;position:sticky;top:86px;max-height:calc(100vh - 106px);overflow-y:auto;scrollbar-width:none;transition:width .36s cubic-bezier(.22,1,.36,1),margin .36s cubic-bezier(.22,1,.36,1),padding .36s cubic-bezier(.22,1,.36,1),border-color .25s ease,opacity .25s ease}
.gw-sidebar-wrap::-webkit-scrollbar{display:none}
.gw-sidebar-wrap.collapsed{width:0;padding-inline-end:0;margin-inline-end:0;border-inline-end-color:transparent;opacity:0;pointer-events:none;overflow:hidden}
.gw-catalog-main{flex:1;min-width:0}

.gw-acc-item{border-bottom:1px solid #ECEAE4}
.gw-acc-btn{width:100%;display:flex;align-items:center;justify-content:space-between;padding:17px 0;font-size:14.5px;font-weight:500;color:#1E1E1C;background:transparent;text-align:start;cursor:pointer;transition:color .18s}
.gw-acc-btn:hover{color:#765338}
.gw-acc-meta{font-size:11px;color:#765338;font-weight:500;margin-inline-start:auto;margin-inline-end:10px}
.gw-acc-chev{width:15px;height:15px;color:#6A5F4E;transition:transform .28s cubic-bezier(.22,1,.36,1);flex:none}
.gw-acc-item.open .gw-acc-chev{transform:rotate(180deg);color:#1E1E1C}
.gw-acc-panel{display:grid;grid-template-rows:0fr;transition:grid-template-rows .3s cubic-bezier(.22,1,.36,1)}
.gw-acc-item.open .gw-acc-panel{grid-template-rows:1fr}
.gw-acc-inner{overflow:hidden}
.gw-acc-body{padding:2px 0 16px}

.gw-opt-row{display:flex;align-items:center;justify-content:space-between;width:100%;padding:8px 2px;font-size:13.5px;color:#6A5F4E;background:transparent;text-align:start;cursor:pointer;transition:color .18s;gap:8px}
.gw-opt-row:hover{color:#1E1E1C}
.gw-opt-row.on{color:#1E1E1C;font-weight:500}
.gw-opt-check{width:16px;height:16px;border-radius:50%;border:1px solid #CFCAC0;display:inline-flex;align-items:center;justify-content:center;flex:none;transition:all .2s}
.gw-opt-row.on .gw-opt-check,.gw-color-btn.on .gw-opt-check{border-color:#1E1E1C;background:#1E1E1C}
.gw-opt-row.on .gw-opt-check:after,.gw-color-btn.on .gw-opt-check:after{content:"";width:5px;height:5px;border-radius:50%;background:#FFFFFF}

.gw-color-list{display:flex;flex-direction:column}
.gw-color-btn{display:flex;align-items:center;justify-content:space-between;width:100%;padding:10px 2px;border:0;border-bottom:1px solid #F2EFEA;background:transparent;font-size:13.5px;color:#6A5F4E;text-align:start;transition:color .18s;cursor:pointer}
.gw-color-btn:last-child{border-bottom:0}
.gw-color-btn:hover{color:#1E1E1C}
.gw-color-btn.on{color:#1E1E1C;font-weight:500}
.gw-color-label{display:inline-flex;align-items:center;gap:11px}
.gw-color-swatch{width:17px;height:17px;border-radius:50%;border:1px solid rgba(0,0,0,.16);flex:none;transition:transform .2s}
.gw-color-btn:hover .gw-color-swatch{transform:scale(1.1)}
.gw-color-btn.on .gw-color-swatch{outline:2px solid #1E1E1C;outline-offset:2px}

.gw-toggle-row{display:flex;align-items:center;justify-content:space-between;padding:8px 0;font-size:13.5px;color:#1E1E1C;cursor:pointer}
.gw-switch{position:relative;width:36px;height:20px;flex:none}
.gw-switch input{opacity:0;width:0;height:0}
.gw-switch span{position:absolute;inset:0;background:#E2DFD9;border-radius:99px;transition:.22s}
.gw-switch span:before{content:"";position:absolute;width:14px;height:14px;left:3px;top:3px;background:#FFFFFF;border-radius:50%;transition:.22s}
.gw-switch input:checked+span{background:#1E1E1C}
.gw-switch input:checked+span:before{transform:translateX(16px)}

.gw-range{-webkit-appearance:none;appearance:none;width:100%;height:2px;background:#E2DFD9;border-radius:99px;outline:none}
.gw-range::-webkit-slider-thumb{-webkit-appearance:none;appearance:none;width:16px;height:16px;border-radius:50%;background:#1E1E1C;border:3px solid #FFFFFF;outline:1px solid #1E1E1C;cursor:pointer}
.gw-price-in{width:100%;border:1px solid #E2DFD9;border-radius:2px;padding:6px 8px;font-size:12.5px;color:#1E1E1C;background:#FFFFFF;outline:none;transition:border-color .2s}
.gw-price-in:focus{border-color:#1E1E1C}

.gw-sheet-bg,.gw-sheet-head,.gw-sheet-foot{display:none}

@media (max-width:1023px){
  .gw-layout{display:block}
  .gw-sheet-bg{display:block;position:fixed;inset:0;z-index:70;background:rgba(20,20,18,.5);backdrop-filter:blur(4px);-webkit-backdrop-filter:blur(4px);opacity:0;visibility:hidden;transition:opacity .32s ease,visibility .32s ease}
  .gw-sheet-bg.open{opacity:1;visibility:visible}
  .gw-sidebar-wrap{position:fixed;inset-inline:0;bottom:0;top:auto;width:100%!important;margin:0!important;padding:0!important;border-inline-end:0!important;max-height:85vh;z-index:75;background:#FFFFFF;border-top:1px solid #E8E5DF;border-radius:20px 20px 0 0;display:flex;flex-direction:column;overflow:hidden;opacity:1!important;pointer-events:auto!important;transform:translateY(105%);transition:transform .44s cubic-bezier(.22,1,.36,1)}
  .gw-sidebar-wrap.mobile-open{transform:translateY(0)}
  .gw-sheet-head{display:flex;flex-direction:column;padding:10px 20px 14px;border-bottom:1px solid #ECEAE4;background:#FFFFFF;flex:none}
  .gw-sheet-handle{width:40px;height:4px;border-radius:99px;background:#D6D2CA;margin:0 auto 12px}
  .gw-sidebar-scroll{flex:1;overflow-y:auto;padding:4px 20px 20px}
  .gw-sheet-foot{display:flex;gap:10px;padding:14px 20px calc(14px + env(safe-area-inset-bottom));border-top:1px solid #ECEAE4;background:#FFFFFF;flex:none}
}

.gw-chip-active{display:inline-flex;align-items:center;gap:8px;padding:5px 12px;border:1px solid #E2DFD9;background:#F7F5F0;border-radius:99px;font-size:12px;color:#1E1E1C;transition:border-color .2s;cursor:pointer}
.gw-chip-active:hover{border-color:#1E1E1C}

.gw-pcard,.gw-pcard.reveal{display:flex!important;flex-direction:column;position:relative;opacity:1!important;transform:none!important;visibility:visible!important}
.gw-pcard-media{position:relative;aspect-ratio:4/5;width:100%;overflow:hidden;background:#F4F0E9}
.gw-pcard-img{width:100%;height:100%;object-fit:cover;display:block;transition:transform 1s ease-out}
.gw-pcard-alt{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;opacity:0;transition:opacity .6s ease,transform 1s ease-out}
.gw-pcard:hover .gw-pcard-img{transform:scale(1.05)}
.gw-pcard:hover .gw-pcard-alt{opacity:1;transform:scale(1.05)}
.gw-pcard-badge{position:absolute;top:0;inset-inline-end:9%;width:52px;height:78px;background:#222222;color:#F4F0E9;font-family:'TM Serif',Georgia,serif;font-size:17px;display:flex;align-items:center;justify-content:center;padding-bottom:12px;border-radius:0 0 999px 999px;z-index:2;pointer-events:none}
.gw-pcard-offer-pill{position:absolute;top:12px;inset-inline-end:12px;max-width:calc(100% - 72px);background:#222222;color:#F4F0E9;font-size:10px;letter-spacing:.08em;text-transform:uppercase;font-weight:600;padding:5px 10px;border-radius:999px;z-index:3;pointer-events:none;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;box-shadow:0 4px 12px rgba(0,0,0,.16)}
[dir="rtl"] .gw-pcard-offer-pill{letter-spacing:0;text-transform:none;font-size:11px}
.gw-pcard-offer-note{display:inline-flex;align-items:center;gap:5px;margin-top:6px;padding:3px 9px;border-radius:999px;background:#F7F5F0;border:1px solid #E5DFD5;color:#765338;font-size:11px;font-weight:600;line-height:1.3}
.gw-pcard-new{position:absolute;top:58px;inset-inline-start:12px;background:#F4F0E9;color:#222222;font-size:10px;letter-spacing:.14em;text-transform:uppercase;font-weight:600;padding:4px 10px;border-radius:2px;z-index:2;pointer-events:none}
.gw-pcard-actions{position:absolute;bottom:12px;inset-inline:12px;display:flex;align-items:center;justify-content:flex-end;gap:8px;z-index:3}
.gw-pcard-btn{width:42px;height:42px;border-radius:50%;background:#ffffff;color:#222222;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;border:none;flex:none;box-shadow:0 4px 14px rgba(0,0,0,.14);transition:transform .25s,background .2s,color .2s,opacity .25s}
.gw-pcard-btn:hover{background:#222222;color:#ffffff;transform:scale(1.08)}
.gw-pcard-btn svg{width:18px;height:18px}
.gw-pcard-buy{height:42px;padding:0 15px;border-radius:999px;background:#765338;color:#F4F0E9;font-size:11px;letter-spacing:.12em;text-transform:uppercase;font-weight:600;display:inline-flex;align-items:center;justify-content:center;gap:6px;cursor:pointer;border:none;white-space:nowrap;box-shadow:0 4px 14px rgba(0,0,0,.18);transition:transform .25s,background .2s,opacity .25s}
.gw-pcard-buy:hover{background:#222222;transform:translateY(-1px)}
.gw-pcard-buy svg{width:14px;height:14px;flex:none}
[dir="rtl"] .gw-pcard-buy{letter-spacing:0;text-transform:none;font-size:12px}
.gw-pcard-wish{position:absolute;top:12px;inset-inline-start:12px;width:38px;height:38px;border-radius:50%;background:rgba(255,255,255,.92);color:#222222;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;border:none;z-index:4;box-shadow:0 3px 12px rgba(0,0,0,.1);transition:transform .2s,background .2s,color .2s,opacity .2s}
.gw-pcard-wish:hover{background:#222222;color:#ffffff;transform:scale(1.08)}
.gw-pcard-wish svg{width:18px;height:18px;fill:none;stroke:currentColor;stroke-width:1.7}
.gw-pcard-wish.is-saved{background:#222222;color:#C19A6B}
.gw-pcard-wish.is-saved svg{fill:#C19A6B;stroke:#C19A6B}
@media (hover:hover){.gw-pcard-actions{opacity:0;transform:translateY(8px);transition:opacity .25s,transform .25s}.gw-pcard:hover .gw-pcard-actions,.gw-pcard:focus-within .gw-pcard-actions{opacity:1;transform:none}}
.gw-pcard-body{display:block;padding-top:14px}
.gw-pcard-cat{display:block;font-size:10.5px;letter-spacing:.16em;text-transform:uppercase;color:#765338;margin-bottom:2px}
.gw-pcard-title-row{display:flex;align-items:center;flex-wrap:wrap;gap:6px}
.gw-pcard-title{font-family:'TM Serif',Georgia,serif;font-size:20px;line-height:1.25;color:#222222}
.gw-pcard-sw{display:inline-flex;gap:5px;align-items:center}
.gw-pcard-sw i{width:11px;height:11px;border-radius:50%;border:1px solid rgba(0,0,0,.2);display:inline-block}
.gw-pcard-price{margin-top:4px;font-size:14px;line-height:1.4}
.gw-pcard-price-sale{font-weight:500;color:#B3261E}
.gw-pcard-price-regular{font-weight:500;color:#222222}
.gw-pcard-price-old{color:#878073;font-size:13px;margin-inline-start:6px}

.gw-grid-loading{opacity:.48;pointer-events:none;transition:opacity .18s ease}
.gw-page-btn{min-width:40px;height:40px;padding:0 13px;display:inline-flex;align-items:center;justify-content:center;border:1px solid #E8E5DF;border-radius:2px;background:#FFFFFF;color:#1E1E1C;font-size:13px;font-weight:500;cursor:pointer;transition:all .18s}
.gw-page-btn:hover:not(:disabled){border-color:#1E1E1C;background:#F7F5F0}
.gw-page-btn.is-active{background:#1E1E1C;border-color:#1E1E1C;color:#FFFFFF}
.gw-page-btn:disabled{opacity:.4;cursor:not-allowed}

.gw-qv-bg{position:fixed;inset:0;z-index:80;background:rgba(20,20,18,.68);display:none;align-items:center;justify-content:center;padding:20px}
.gw-qv-bg.open{display:flex}

.gw-inline-ad{position:relative;overflow:hidden;border-radius:2px;background:#1E1E1C;min-height:230px}
.gw-inline-ad>img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;opacity:.52}
.gw-inline-ad:before{content:"";position:absolute;inset:0;background:linear-gradient(90deg,rgba(24,23,21,.9),rgba(24,23,21,.42));z-index:1}
[dir="rtl"] .gw-inline-ad:before{background:linear-gradient(270deg,rgba(24,23,21,.9),rgba(24,23,21,.42))}

.gw-view-btn{width:36px;height:36px;display:inline-flex;align-items:center;justify-content:center;border:1px solid #E8E5DF;border-radius:2px;color:#8A8479;background:#FFFFFF;transition:all .2s;cursor:pointer}
.gw-view-btn.on,.gw-view-btn:hover{border-color:#1E1E1C;color:#1E1E1C}

.gw-toast{position:fixed;bottom:24px;inset-inline-start:50%;transform:translate(-50%,16px);background:#1E1E1C;color:#FFFFFF;padding:12px 22px;border-radius:99px;font-size:13px;z-index:90;opacity:0;pointer-events:none;transition:opacity .25s,transform .25s}
[dir="rtl"] .gw-toast{transform:translate(50%,16px)}
.gw-toast.show{opacity:1;transform:translate(-50%,0)}
[dir="rtl"] .gw-toast.show{transform:translate(50%,0)}
@media (prefers-reduced-motion:reduce){html{scroll-behavior:auto}*{animation:none!important;transition:none!important}}
</style>
<?php
require_once __DIR__ . "/../includes/tracking/Tracking.php";
GrayWallsTracking::init($pdo);
echo GrayWallsTracking::renderHeadScripts(gwBasePath());
?>
</head>
<body class="bg-white text-charcoal font-sans antialiased">
<?php echo GrayWallsTracking::renderBodyNoScript(); require __DIR__ . "/../includes/navbar.php"; ?>

<main id="productsPage" class="bg-white text-charcoal font-sans">

  <section class="max-w-[1520px] mx-auto px-5 pt-10 pb-8">
    <nav class="text-xs text-taupe mb-5 flex items-center gap-2" aria-label="Breadcrumb">
      <a href="<?= e(gwUrl('index.php')) ?>" class="hover:text-charcoal transition-colors" data-ar="الرئيسية">Home</a>
      <span>/</span>
      <span class="text-charcoal font-medium" data-ar="جميع المنتجات">All Wallpapers</span>
    </nav>

    <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-6">
      <div class="max-w-2xl">
        <p class="gw-eyebrow" data-ar="مجموعة جراي وولز الكاملة">Gray Walls Full Collection</p>
        <h1 class="font-serif font-medium text-[clamp(36px,4.8vw,60px)] leading-[1.05]" data-ar="تصاميم ورق حائط<br>تُطبع على مقاسك.">Made-to-measure<br>wall murals.</h1>
        <p class="mt-3.5 text-umber text-base max-w-xl" data-ar="تصفّح جميع مجموعاتنا المختارة. كل تصميم يُطبع بالسنتيمتر على الخامة التي تختارها مع مراجعة التصميم قبل الطباعة.">Explore our complete archive of bespoke murals. Printed to your exact centimetre on your chosen material, with artwork confirmation before print.</p>
      </div>
      <div class="flex items-center gap-7 border-t lg:border-t-0 lg:border-s border-linen pt-4 lg:pt-0 lg:ps-8 text-sm">
        <div>
          <b class="block font-serif text-3xl text-charcoal leading-none" id="gwTotalCatalog"><?= $totalCatalog ?></b>
          <span class="text-xs text-taupe mt-1 block" data-ar="تصميم متاح">Curated Murals</span>
        </div>
        <div class="h-8 w-px bg-linen"></div>
        <div>
          <b class="block font-serif text-3xl text-bronze leading-none"><?= $maxDiscount ?>%</b>
          <span class="text-xs text-taupe mt-1 block" data-ar="خصم الموسم">Season Offer</span>
        </div>
        <div class="h-8 w-px bg-linen"></div>
        <div>
          <b class="block font-serif text-3xl text-charcoal leading-none"><?= $materialsCount ?: 4 ?></b>
          <span class="text-xs text-taupe mt-1 block" data-ar="خامات أوروبية">Materials</span>
        </div>
      </div>
    </div>

    <div id="gwPromoAd" class="gw-ad-wrap mt-8">
      <div class="gw-ad-slide on">
        <img src="https://images.unsplash.com/photo-1600210492486-724fe5c67fb0?auto=format&fit=crop&w=1800&q=75" alt="Season Campaign">
        <div class="relative z-10 w-full px-6 sm:px-12 py-9 sm:py-11 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-6 text-white">
          <div class="max-w-xl">
            <span class="gw-track inline-flex items-center gap-2 text-[11px] tracking-[.2em] uppercase text-lightbronze border border-lightbronze/50 rounded-full px-3.5 py-1 mb-3" data-ar="عرض خاص · لفترة محدودة">Featured Campaign · Limited Time</span>
            <h2 class="font-serif font-medium text-[clamp(24px,3.4vw,40px)] leading-[1.12]" data-ar="اطلب جدارين واحصل على تركيب مجاني داخل القاهرة والجيزة">Order 2 Walls &amp; Get Free Installation</h2>
            <p class="mt-2 text-white/80 text-sm sm:text-base" data-ar="استخدم كود GRAY25 للحصول على خصم إضافي على التصاميم المختارة مع مراجعة ألوان مجانية.">Apply code GRAY25 on selected murals with complimentary colour proofing before printing.</p>
          </div>
          <div class="shrink-0 flex flex-wrap gap-3">
            <button type="button" id="gwAdFilterSale" class="gw-track bg-white text-charcoal text-[12px] tracking-[.15em] uppercase font-medium px-7 py-3.5 rounded-sm hover:bg-lightbronze hover:text-charcoal transition-colors" data-ar="عرض منتجات الخصم">Shop 25% Off</button>
            <a href="<?= e(gwUrl('pages/customize.php')) ?>" class="gw-track border border-white/60 text-white text-[12px] tracking-[.15em] uppercase font-medium px-7 py-3.5 rounded-sm hover:bg-white hover:text-charcoal transition-colors" data-ar="صمّم جدارك">Custom Size</a>
          </div>
        </div>
      </div>
      <div class="gw-ad-slide">
        <img src="https://images.unsplash.com/photo-1631679706909-1844bbd07221?auto=format&fit=crop&w=1800&q=75" alt="Trade Program">
        <div class="relative z-10 w-full px-6 sm:px-12 py-9 sm:py-11 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-6 text-white">
          <div class="max-w-xl">
            <span class="gw-track inline-flex items-center gap-2 text-[11px] tracking-[.2em] uppercase text-lightbronze border border-lightbronze/50 rounded-full px-3.5 py-1 mb-3" data-ar="للمهندسين والفنادق والمشاريع">Architects &amp; Commercial Spaces</span>
            <h2 class="font-serif font-medium text-[clamp(24px,3.4vw,40px)] leading-[1.12]" data-ar="أسعار خاصة للمشاريع فوق ٥٠ متر مربع وعينات خامات مجانية">Trade Pricing for 50+ m² Projects</h2>
            <p class="mt-2 text-white/80 text-sm sm:text-base" data-ar="نوفر بوكس عينات للخامات الأوروبية الأربعة للمكاتب والكافيهات والفنادق في جميع المحافظات.">Complimentary material swatch kits and custom colour matching for hospitality and offices.</p>
          </div>
          <div class="shrink-0">
            <?php $gwWaTrade = preg_replace('/[^0-9]/', '', gwSetting($pdo, 'whatsapp_number', '201000000000')) ?: '201000000000'; ?>
            <a href="https://wa.me/<?= e($gwWaTrade) ?>" target="_blank" rel="noopener" class="gw-track bg-lightbronze text-charcoal text-[12px] tracking-[.15em] uppercase font-medium px-7 py-3.5 rounded-sm hover:bg-white transition-colors inline-block" data-ar="تواصل مع فريق المشاريع">WhatsApp Trade Team</a>
          </div>
        </div>
      </div>
      <div class="absolute bottom-3.5 inset-x-0 z-10 flex items-center justify-center gap-2" id="gwAdDots">
        <button type="button" class="gw-ad-dot on" data-ad="0" aria-label="Slide 1"></button>
        <button type="button" class="gw-ad-dot" data-ad="1" aria-label="Slide 2"></button>
      </div>
    </div>
  </section>

  <section class="gw-toolbar">
    <div class="max-w-[1520px] mx-auto px-5 py-3.5 flex flex-wrap items-center justify-between gap-3">
      <div class="flex items-center gap-4">
        <button type="button" id="gwToggleFilter" class="gw-toggle-btn">
          <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M4 6h16M4 12h16M4 18h16"/><circle cx="9" cy="6" r="2" fill="currentColor"/><circle cx="15" cy="12" r="2" fill="currentColor"/><circle cx="10" cy="18" r="2" fill="currentColor"/></svg>
          <span id="gwToggleLabel">Hide Filter &amp; Sort</span>
          <b id="gwFilterBadge" class="hidden bg-bronze text-white text-[10px] min-w-[18px] h-[18px] rounded-full inline-flex items-center justify-center px-1">0</b>
        </button>
        <p class="text-sm text-taupe hidden sm:block">
          <span data-ar="عرض">Showing</span> <b id="gwCountShown" class="text-charcoal font-medium"><?= count($initialItems) ?></b> <span data-ar="من">of</span> <b id="gwCountTotal" class="text-charcoal font-medium"><?= $initialTotal ?></b> <span data-ar="تصميم">murals</span>
        </p>
      </div>

      <div class="flex items-center gap-2.5 flex-1 sm:flex-none justify-end">
        <div class="relative flex-1 sm:w-[240px] max-w-[280px]">
          <svg class="w-4 h-4 text-taupe absolute top-1/2 -translate-y-1/2 start-3 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
          <input id="gwSearchInput" type="search" value="<?= e((string)$applied['q']) ?>" placeholder="Search murals..." data-ar-ph="ابحث عن تصميم..." class="w-full bg-white border border-linen rounded-sm py-2 ps-9 pe-3 text-sm text-charcoal placeholder:text-taupe focus:outline-none focus:border-charcoal transition-colors">
        </div>

        <div class="hidden xl:flex items-center gap-1" id="gwGridToggle">
          <button type="button" class="gw-view-btn on" data-cols="3" aria-label="3 columns">
            <svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor"><rect x="1" y="2" width="3.5" height="12" rx=".5"/><rect x="6.25" y="2" width="3.5" height="12" rx=".5"/><rect x="11.5" y="2" width="3.5" height="12" rx=".5"/></svg>
          </button>
          <button type="button" class="gw-view-btn" data-cols="4" aria-label="4 columns">
            <svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor"><rect x="1" y="2" width="2.5" height="12" rx=".5"/><rect x="4.8" y="2" width="2.5" height="12" rx=".5"/><rect x="8.6" y="2" width="2.5" height="12" rx=".5"/><rect x="12.5" y="2" width="2.5" height="12" rx=".5"/></svg>
          </button>
        </div>
      </div>
    </div>
  </section>

  <section class="max-w-[1520px] mx-auto px-5 pt-7 pb-24">
    <div class="gw-layout">

      <div id="gwSheetBg" class="gw-sheet-bg" aria-hidden="true"></div>

      <aside id="gwSidebar" class="gw-sidebar-wrap" aria-label="Filter and Sort">
        <div class="gw-sheet-head">
          <span class="gw-sheet-handle"></span>
          <div class="flex items-center justify-between">
            <h2 class="font-serif text-2xl font-medium" data-ar="التصفية والترتيب">Filter &amp; Sort</h2>
            <button type="button" id="gwSheetClose" class="w-9 h-9 rounded-full border border-linen flex items-center justify-center text-xl hover:border-charcoal transition-colors" aria-label="Close">×</button>
          </div>
        </div>

        <div class="gw-sidebar-scroll">
          <div class="gw-acc-item open">
            <button type="button" class="gw-acc-btn" data-acc>
              <span data-ar="الترتيب حسب">Sort by</span>
              <span class="gw-acc-meta" id="gwMetaSort"></span>
              <svg class="gw-acc-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M6 9l6 6 6-6"/></svg>
            </button>
            <div class="gw-acc-panel"><div class="gw-acc-inner"><div class="gw-acc-body" id="gwSortList">
              <button type="button" class="gw-opt-row<?= $applied['sort'] === 'featured' ? ' on' : '' ?>" data-sort="featured"><span data-ar="الأكثر رواجاً">Featured</span><span class="gw-opt-check"></span></button>
              <button type="button" class="gw-opt-row<?= $applied['sort'] === 'price-asc' ? ' on' : '' ?>" data-sort="price-asc"><span data-ar="السعر: من الأقل للأعلى">Price: Low to High</span><span class="gw-opt-check"></span></button>
              <button type="button" class="gw-opt-row<?= $applied['sort'] === 'price-desc' ? ' on' : '' ?>" data-sort="price-desc"><span data-ar="السعر: من الأعلى للأقل">Price: High to Low</span><span class="gw-opt-check"></span></button>
              <button type="button" class="gw-opt-row<?= $applied['sort'] === 'discount' ? ' on' : '' ?>" data-sort="discount"><span data-ar="أكبر خصم">Biggest Discount</span><span class="gw-opt-check"></span></button>
              <button type="button" class="gw-opt-row<?= $applied['sort'] === 'newest' ? ' on' : '' ?>" data-sort="newest"><span data-ar="الأحدث">Newest</span><span class="gw-opt-check"></span></button>
            </div></div></div>
          </div>

          <div class="gw-acc-item open">
            <button type="button" class="gw-acc-btn" data-acc>
              <span data-ar="التصنيف والنمط">Motif &amp; Style</span>
              <span class="gw-acc-meta" id="gwMetaCat"></span>
              <svg class="gw-acc-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M6 9l6 6 6-6"/></svg>
            </button>
            <div class="gw-acc-panel"><div class="gw-acc-inner"><div class="gw-acc-body" id="gwCatFilter">
              <button type="button" class="gw-opt-row<?= empty($applied['categories']) ? ' on' : '' ?>" data-cat="all"><span data-ar="جميع التصاميم">All Motifs</span><span class="gw-opt-check"></span></button>
              <?php foreach ($categories as $cat): ?>
                <button type="button" class="gw-opt-row<?= in_array(strtolower((string)$cat['slug']), $applied['categories'], true) ? ' on' : '' ?>" data-cat="<?= e((string)$cat['slug']) ?>">
                  <span class="flex items-center gap-1.5"><span data-ar="<?= e((string)$cat['name_ar']) ?>"><?= e((string)$cat['name_en']) ?></span><small class="text-[11px] text-taupe">(<?= (int)$cat['prod_count'] ?>)</small></span>
                  <span class="gw-opt-check"></span>
                </button>
              <?php endforeach; ?>
            </div></div></div>
          </div>

          <div class="gw-acc-item open">
            <button type="button" class="gw-acc-btn" data-acc>
              <span data-ar="الألوان">Color</span>
              <span class="gw-acc-meta" id="gwMetaColor"></span>
              <svg class="gw-acc-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M6 9l6 6 6-6"/></svg>
            </button>
            <div class="gw-acc-panel"><div class="gw-acc-inner"><div class="gw-acc-body">
              <div class="gw-color-list" id="gwColorFilter">
                <button type="button" class="gw-color-btn<?= in_array('green', $applied['colors'], true) ? ' on' : '' ?>" data-color="green"><span class="gw-color-label"><span class="gw-color-swatch" style="background:#3E5A44"></span><span class="gw-color-name" data-ar="أخضر">Green</span></span><span class="gw-opt-check"></span></button>
                <button type="button" class="gw-color-btn<?= in_array('sand', $applied['colors'], true) ? ' on' : '' ?>" data-color="sand"><span class="gw-color-label"><span class="gw-color-swatch" style="background:#D8C3A5"></span><span class="gw-color-name" data-ar="رملي">Sand</span></span><span class="gw-opt-check"></span></button>
                <button type="button" class="gw-color-btn<?= in_array('bronze', $applied['colors'], true) ? ' on' : '' ?>" data-color="bronze"><span class="gw-color-label"><span class="gw-color-swatch" style="background:#9A6B46"></span><span class="gw-color-name" data-ar="برونزي">Bronze</span></span><span class="gw-opt-check"></span></button>
                <button type="button" class="gw-color-btn<?= in_array('charcoal', $applied['colors'], true) ? ' on' : '' ?>" data-color="charcoal"><span class="gw-color-label"><span class="gw-color-swatch" style="background:#2B2A28"></span><span class="gw-color-name" data-ar="فحمي">Charcoal</span></span><span class="gw-opt-check"></span></button>
                <button type="button" class="gw-color-btn<?= in_array('blush', $applied['colors'], true) ? ' on' : '' ?>" data-color="blush"><span class="gw-color-label"><span class="gw-color-swatch" style="background:#E6C2B5"></span><span class="gw-color-name" data-ar="وردي">Blush</span></span><span class="gw-opt-check"></span></button>
                <button type="button" class="gw-color-btn<?= in_array('blue', $applied['colors'], true) ? ' on' : '' ?>" data-color="blue"><span class="gw-color-label"><span class="gw-color-swatch" style="background:#7A93A1"></span><span class="gw-color-name" data-ar="أزرق">Blue</span></span><span class="gw-opt-check"></span></button>
              </div>
            </div></div></div>
          </div>

          <?php if (!empty($materials)): ?>
          <div class="gw-acc-item">
            <button type="button" class="gw-acc-btn" data-acc>
              <span data-ar="الخامة">Material</span>
              <span class="gw-acc-meta" id="gwMetaMat"></span>
              <svg class="gw-acc-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M6 9l6 6 6-6"/></svg>
            </button>
            <div class="gw-acc-panel"><div class="gw-acc-inner"><div class="gw-acc-body" id="gwMatFilter">
              <?php foreach ($materials as $mat): ?>
                <button type="button" class="gw-opt-row<?= in_array(strtolower((string)$mat['code']), $applied['materials'], true) ? ' on' : '' ?>" data-mat="<?= e(strtolower((string)$mat['code'])) ?>">
                  <span class="flex items-center gap-1.5"><span class="gw-mat-name" data-ar="<?= e((string)$mat['name_ar']) ?>"><?= e((string)$mat['name_en']) ?></span><small class="text-[11px] text-taupe" dir="ltr"><?= (int)round((float)$mat['price_per_m2']) ?> EGP</small></span>
                  <span class="gw-opt-check"></span>
                </button>
              <?php endforeach; ?>
            </div></div></div>
          </div>
          <?php endif; ?>

          <div class="gw-acc-item">
            <button type="button" class="gw-acc-btn" data-acc>
              <span data-ar="الغرفة">Room</span>
              <span class="gw-acc-meta" id="gwMetaRoom"></span>
              <svg class="gw-acc-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M6 9l6 6 6-6"/></svg>
            </button>
            <div class="gw-acc-panel"><div class="gw-acc-inner"><div class="gw-acc-body" id="gwRoomFilter">
              <button type="button" class="gw-opt-row<?= in_array('living', $applied['rooms'], true) ? ' on' : '' ?>" data-room="living"><span data-ar="غرفة المعيشة">Living Room</span><span class="gw-opt-check"></span></button>
              <button type="button" class="gw-opt-row<?= in_array('bedroom', $applied['rooms'], true) ? ' on' : '' ?>" data-room="bedroom"><span data-ar="غرفة النوم">Bedroom</span><span class="gw-opt-check"></span></button>
              <button type="button" class="gw-opt-row<?= in_array('kids', $applied['rooms'], true) ? ' on' : '' ?>" data-room="kids"><span data-ar="غرفة الأطفال">Kids Room</span><span class="gw-opt-check"></span></button>
              <button type="button" class="gw-opt-row<?= in_array('commercial', $applied['rooms'], true) ? ' on' : '' ?>" data-room="commercial"><span data-ar="فنادق ومكاتب">Hotels &amp; Offices</span><span class="gw-opt-check"></span></button>
            </div></div></div>
          </div>

          <div class="gw-acc-item">
            <button type="button" class="gw-acc-btn" data-acc>
              <span data-ar="العروض والحالة">Offers &amp; Status</span>
              <svg class="gw-acc-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M6 9l6 6 6-6"/></svg>
            </button>
            <div class="gw-acc-panel"><div class="gw-acc-inner"><div class="gw-acc-body">
              <label class="gw-toggle-row">
                <span data-ar="خصم ٢٥٪ فقط">25% Season Offer</span>
                <span class="gw-switch"><input id="gwFilterSale" type="checkbox"<?= !empty($applied['sale']) ? ' checked' : '' ?>><span></span></span>
              </label>
              <label class="gw-toggle-row">
                <span data-ar="وصل حديثاً">New Arrivals</span>
                <span class="gw-switch"><input id="gwFilterNew" type="checkbox"<?= !empty($applied['new']) ? ' checked' : '' ?>><span></span></span>
              </label>
            </div></div></div>
          </div>

          <div class="gw-acc-item open">
            <button type="button" class="gw-acc-btn" data-acc>
              <span data-ar="السعر للمتر المربع">Price / m²</span>
              <span class="gw-acc-meta" id="gwMetaPrice"></span>
              <svg class="gw-acc-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M6 9l6 6 6-6"/></svg>
            </button>
            <div class="gw-acc-panel"><div class="gw-acc-inner"><div class="gw-acc-body">
              <div class="grid grid-cols-2 gap-2.5 mb-3" dir="ltr">
                <div>
                  <label for="gwMinPriceInput" class="block text-[11px] text-taupe mb-1" data-ar="الحد الأدنى">Min (EGP)</label>
                  <input id="gwMinPriceInput" type="number" min="<?= $minPriceBound ?>" max="<?= $maxPriceBound ?>" step="10" value="<?= (int)$applied['minPrice'] ?>" class="gw-price-in">
                </div>
                <div>
                  <label for="gwMaxPriceInput" class="block text-[11px] text-taupe mb-1" data-ar="الحد الأقصى">Max (EGP)</label>
                  <input id="gwMaxPriceInput" type="number" min="<?= $minPriceBound ?>" max="<?= $maxPriceBound ?>" step="10" value="<?= (int)$applied['maxPrice'] ?>" class="gw-price-in">
                </div>
              </div>
              <div class="flex items-center justify-between text-xs text-taupe mb-2">
                <span data-ar="الحد الأقصى">Max price</span>
                <b class="font-serif text-base text-charcoal" dir="ltr"><span id="gwPriceLabel"><?= (int)$applied['maxPrice'] ?></span> <span class="text-xs font-sans text-taupe" data-ar="جنيه">EGP</span></b>
              </div>
              <input id="gwPriceRange" type="range" min="<?= $minPriceBound ?>" max="<?= $maxPriceBound ?>" step="10" value="<?= (int)$applied['maxPrice'] ?>" class="gw-range" dir="ltr">
              <div class="flex justify-between text-[11px] text-taupe mt-2.5" dir="ltr">
                <span><?= $minPriceBound ?></span>
                <span><?= (int)round(($minPriceBound + $maxPriceBound) / 2) ?></span>
                <span><?= $maxPriceBound ?></span>
              </div>
            </div></div></div>
          </div>

          <div class="pt-5 hidden lg:block">
            <button type="button" id="gwDesktopReset" class="gw-track w-full border border-linen text-umber text-xs uppercase tracking-[.14em] py-3 rounded-sm hover:border-charcoal hover:text-charcoal transition-colors" data-ar="إعادة ضبط الكل">Reset All Filters</button>
          </div>
        </div>

        <div class="gw-sheet-foot">
          <button type="button" id="gwMobileReset" class="gw-track flex-1 border border-linen text-charcoal text-xs uppercase tracking-[.14em] font-medium py-3.5 rounded-sm" data-ar="مسح الكل">Clear All</button>
          <button type="button" id="gwMobileApply" class="gw-track flex-1 bg-charcoal text-white text-xs uppercase tracking-[.14em] font-medium py-3.5 rounded-sm hover:bg-bronze transition-colors" data-ar="عرض النتائج">Show Results</button>
        </div>
      </aside>

      <div class="gw-catalog-main">
        <div id="gwActiveChips" class="flex flex-wrap items-center gap-2 mb-5 empty:mb-0"></div>

        <div id="gwProductGrid" class="grid grid-cols-2 lg:grid-cols-3 gap-x-4 gap-y-10 sm:gap-x-6 sm:gap-y-12">
          <?php foreach ($initialItems as $p):
            $isSaved = in_array((int)$p['id'], $savedWishIds, true);
          ?>
            <article class="gw-pcard gw-zoom" data-product-id="<?= (int)$p['id'] ?>">
              <div class="gw-pcard-media">
                <a href="<?= e($p['url']) ?>" class="block w-full h-full">
                  <img class="gw-pcard-img" loading="lazy" src="<?= e($p['img']) ?>" alt="<?= e($p['nameEn']) ?>">
                  <img class="gw-pcard-alt" loading="lazy" src="<?= e($p['alt']) ?>" alt="">
                </a>
                <button type="button" class="gw-pcard-wish<?= $isSaved ? ' is-saved' : '' ?>" data-wish-id="<?= (int)$p['id'] ?>" aria-pressed="<?= $isSaved ? 'true' : 'false' ?>" aria-label="<?= $isSaved ? 'Remove from wishlist' : 'Add to wishlist' ?>">
                  <svg viewBox="0 0 24 24"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
                </button>
                <?php if (!empty($p['offerHas']) && !empty($p['offerShortEn'])): ?>
                  <span class="gw-pcard-offer-pill" data-ar="<?= e((string)($p['offerShortAr'] ?: $p['offerShortEn'])) ?>"><?= e((string)$p['offerShortEn']) ?></span>
                <?php elseif ($p['discount'] > 0): ?>
                  <span class="gw-pcard-badge"><?= (int)$p['discount'] ?>%</span>
                <?php elseif ($p['isNew']): ?>
                  <span class="gw-pcard-new" data-ar="جديد">New</span>
                <?php endif; ?>
                <div class="gw-pcard-actions">
                  <button type="button" class="gw-pcard-buy" data-buy-now="<?= (int)$p['id'] ?>" aria-label="Buy now">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
                    <span data-ar="اطلب الآن">Buy Now</span>
                  </button>
                  <button type="button" class="gw-pcard-btn" data-qv="<?= (int)$p['id'] ?>" aria-label="Quick preview">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                  </button>
                  <button type="button" class="gw-pcard-btn" data-add-id="<?= (int)$p['id'] ?>" data-add="<?= (int)$p['id'] ?>" aria-label="Add to cart">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><path d="M5 8h14l-1 12H6z"/><path d="M9 8V6a3 3 0 016 0v2"/></svg>
                  </button>
                </div>
              </div>
              <a href="<?= e($p['url']) ?>" class="gw-pcard-body">
                <span class="gw-pcard-cat" data-ar="<?= e($p['catAr']) ?>"><?= e($p['catEn']) ?></span>
                <div class="gw-pcard-title-row">
                  <span class="gw-pcard-title" data-ar="<?= e($p['nameAr']) ?>"><?= e($p['nameEn']) ?></span>
                  <?php if (!empty($p['swatches'])): ?>
                    <span class="gw-pcard-sw"><?php foreach ($p['swatches'] as $hex): ?><i style="background:<?= e((string)$hex) ?>"></i><?php endforeach; ?></span>
                  <?php endif; ?>
                </div>
                <div class="gw-pcard-price">
                  <?php if ($p['oldPrice']): ?>
                    <b class="gw-pcard-price-sale"><?= (int)$p['price'] ?> <span data-ar="جنيه/م²">EGP/m²</span></b>
                    <s class="gw-pcard-price-old">(<?= (int)$p['oldPrice'] ?>)</s>
                  <?php else: ?>
                    <b class="gw-pcard-price-regular"><?= (int)$p['price'] ?> <span data-ar="جنيه/م²">EGP/m²</span></b>
                  <?php endif; ?>
                </div>
                <?php if (!empty($p['offerHas']) && !empty($p['offerBadgeEn'])): ?>
                  <span class="gw-pcard-offer-note" data-ar="<?= e((string)($p['offerBadgeAr'] ?: $p['offerBadgeEn'])) ?>"><?= e((string)$p['offerBadgeEn']) ?></span>
                <?php endif; ?>
              </a>
            </article>
          <?php endforeach; ?>
        </div>

        <?php
        require_once __DIR__ . '/../includes/components/empty-state.php';
        gwRenderEmptyState([
            'id'         => 'gwEmptyState',
            'hidden'     => !empty($initialItems),
            'icon'       => 'products',
            'eyebrow_en' => 'Curated Catalog',
            'eyebrow_ar' => 'الكتالوج',
            'title_en'   => 'No designs found.',
            'title_ar'   => 'لم يتم العثور على تصاميم.',
            'desc_en'    => 'Try another keyword or reset your filters to explore our available collections.',
            'desc_ar'    => 'جرّب كلمة أخرى أو أعد ضبط الفلاتر لاستكشاف مجموعاتنا المتاحة.',
            'primary'    => [
                'button_id' => 'gwEmptyReset',
                'label_en'  => 'Reset All Filters',
                'label_ar'  => 'إعادة ضبط الفلاتر',
            ],
            'secondary'  => [
                'label_en' => 'Custom Wall Studio',
                'label_ar' => 'استوديو التصميم المخصص',
                'href'     => gwUrl('pages/customize.php'),
            ],
        ]);
        ?>

        <nav id="gwPagination" class="mt-14 flex flex-wrap items-center justify-center gap-2<?= $initialTotalPages <= 1 ? ' hidden' : '' ?>" aria-label="Pagination"></nav>
      </div>

    </div>
  </section>

  <div id="gwQvModal" class="gw-qv-bg" role="dialog" aria-modal="true" aria-label="Quick Preview">
    <div class="bg-white border border-linen w-full max-w-4xl grid md:grid-cols-2 overflow-hidden rounded-sm relative">
      <button type="button" id="gwQvClose" class="absolute top-3 end-3 z-10 w-10 h-10 rounded-full bg-white/90 text-charcoal flex items-center justify-center text-2xl hover:bg-charcoal hover:text-white transition-colors" aria-label="Close">×</button>
      <div class="aspect-[4/5] md:aspect-auto bg-cream overflow-hidden">
        <img id="gwQvImg" src="" alt="" class="w-full h-full object-cover">
      </div>
      <div class="p-7 sm:p-9 flex flex-col justify-between gap-6">
        <div>
          <p id="gwQvCat" class="gw-eyebrow"></p>
          <h3 id="gwQvTitle" class="font-serif text-3xl sm:text-4xl font-medium leading-tight"></h3>
          <div id="gwQvPrice" class="mt-3 text-lg"></div>
          <p id="gwQvDesc" class="mt-4 text-sm text-umber leading-relaxed"></p>
          <div class="mt-5 pt-5 border-t border-linen">
            <span class="text-xs text-taupe block mb-2" data-ar="لوحة الألوان">Palette</span>
            <div id="gwQvSwatches" class="flex items-center gap-2"></div>
          </div>
          <div class="mt-5 grid grid-cols-2 gap-3 text-xs text-umber">
            <div class="border border-linen bg-cream/40 p-3 rounded-sm"><b class="block text-charcoal mb-0.5" data-ar="مطبوع على مقاسك">Made to Measure</b><span data-ar="بالسنتيمتر">To the centimetre</span></div>
            <div class="border border-linen bg-cream/40 p-3 rounded-sm"><b class="block text-charcoal mb-0.5" data-ar="٤ خامات فاخرة">4 Materials</b><span data-ar="نان وفن · فينيل · كانفاس">Non-woven · Vinyl · Canvas</span></div>
          </div>
        </div>
        <div class="flex flex-col gap-2.5">
          <button type="button" id="gwQvBuy" class="gw-track w-full bg-bronze text-white text-xs uppercase tracking-[.15em] font-medium py-4 px-5 rounded-sm hover:bg-charcoal transition-colors" data-ar="اطلب الآن">Buy Now</button>
          <div class="flex flex-col sm:flex-row gap-2.5">
            <a id="gwQvLink" href="<?= e(gwUrl('pages/product.php')) ?>" class="gw-track flex-1 text-center bg-charcoal text-white text-xs uppercase tracking-[.15em] font-medium py-3.5 px-5 rounded-sm hover:bg-bronze transition-colors" data-ar="تخصيص المقاس">Customize Size</a>
            <button type="button" id="gwQvAdd" class="gw-track flex-1 border border-charcoal text-charcoal text-xs uppercase tracking-[.15em] font-medium py-3.5 px-5 rounded-sm hover:bg-charcoal hover:text-white transition-colors" data-ar="أضف للحقيبة">Add to Bag</button>
          </div>
        </div>
      </div>
    </div>
  </div>

  <div id="gwToast" class="gw-toast" role="status" aria-live="polite"></div>

</main>

<script id="gwCatalogBoot" type="application/json"><?= json_encode($bootPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>

<script>
(function(){
  var $=function(s,c){return(c||document).querySelector(s)};
  var $$=function(s,c){return Array.prototype.slice.call((c||document).querySelectorAll(s))};

  var bootEl=document.getElementById('gwCatalogBoot');
  var boot={endpoint:'',checkoutUrl:'checkout.php',initial:{items:[],total:0,page:1,totalPages:1,applied:{}},bounds:{minPrice:250,maxPrice:900,totalCatalog:0},perPage:9};
  try{
    if(bootEl&&bootEl.textContent){
      boot=JSON.parse(bootEl.textContent);
    }
  }catch(e){}

  var ENDPOINT=boot.endpoint||window.location.pathname;
  var CHECKOUT_URL=boot.checkoutUrl||'checkout.php';
  var MIN_BOUND=Number(boot.bounds&&boot.bounds.minPrice)||0;
  var MAX_BOUND=Number(boot.bounds&&boot.bounds.maxPrice)||900;
  var PER_PAGE=Number(boot.perPage)||9;
  var initRes=boot.initial||{items:[],total:0,page:1,totalPages:1,applied:{}};
  var initApplied=initRes.applied||{};

  var currentItems=Array.isArray(initRes.items)?initRes.items:[];
  var currentTotal=Number(initRes.total)||0;
  var currentTotalPages=Number(initRes.totalPages)||1;
  var reqSeq=0;
  var debounceTimer=null;

  var state={
    categories:Array.isArray(initApplied.categories)?initApplied.categories.slice():[],
    materials:Array.isArray(initApplied.materials)?initApplied.materials.slice():[],
    rooms:Array.isArray(initApplied.rooms)?initApplied.rooms.slice():[],
    colors:Array.isArray(initApplied.colors)?initApplied.colors.slice():[],
    saleOnly:!!initApplied.sale,
    newOnly:!!initApplied.new,
    minPrice:typeof initApplied.minPrice==='number'?initApplied.minPrice:MIN_BOUND,
    maxPrice:typeof initApplied.maxPrice==='number'?initApplied.maxPrice:MAX_BOUND,
    search:String(initApplied.q||''),
    sort:String(initApplied.sort||'featured'),
    page:Number(initRes.page)||1,
    cols:3,
    sidebarOpen:true
  };

  var lang=document.documentElement.lang==='ar'?'ar':'en';
  try{if(localStorage.getItem('gw-lang')==='ar'){lang='ar';document.documentElement.lang='ar';document.documentElement.dir='rtl'}}catch(e){}

  var pageRoot=$('#productsPage');
  if(!pageRoot)return;

  document.addEventListener('error',function(e){
    var img=e.target;
    if(img&&img.tagName==='IMG'&&!img.dataset.fbDone&&img.closest('#productsPage')){
      img.dataset.fbDone='1';
      img.src='https://images.unsplash.com/photo-1618220179428-22790b461013?auto=format&fit=crop&w=800&q=75';
    }
  },true);

  $$('[data-ar]',pageRoot).forEach(function(el){el.setAttribute('data-en',el.innerHTML)});
  $$('[data-ar-ph]',pageRoot).forEach(function(el){el.setAttribute('data-en-ph',el.getAttribute('placeholder'))});

  function isDesktop(){return window.innerWidth>=1024}

  function escHtml(s){
    return String(s==null?'':s).replace(/[&<>"']/g,function(m){
      if(m==='&')return '&amp;';
      if(m==='<')return '&lt;';
      if(m==='>')return '&gt;';
      if(m==='"')return '&quot;';
      return '&#39;';
    });
  }

  function toggleInArray(arr,val){
    var idx=arr.indexOf(val);
    if(idx===-1)arr.push(val);
    else arr.splice(idx,1);
  }

  function updateToggleLabel(){
    var ar=lang==='ar';
    var lbl=$('#gwToggleLabel');
    if(!lbl)return;
    if(!isDesktop()){
      lbl.textContent=ar?'التصفية والترتيب':'Filter & Sort';
    }else{
      lbl.textContent=state.sidebarOpen?(ar?'إخفاء الفلتر والترتيب':'Hide Filter & Sort'):(ar?'إظهار الفلتر والترتيب':'Show Filter & Sort');
    }
  }

  function applyStaticLang(){
    var ar=lang==='ar';
    $$('[data-ar]',pageRoot).forEach(function(el){
      var v=el.getAttribute(ar?'data-ar':'data-en');
      if(v!==null)el.innerHTML=v;
    });
    $$('[data-ar-ph]',pageRoot).forEach(function(el){
      var v=el.getAttribute(ar?'data-ar-ph':'data-en-ph');
      if(v!==null)el.setAttribute('placeholder',v);
    });
    updateToggleLabel();
  }

  function showToast(msg){
    var t=$('#gwToast');
    if(!t)return;
    t.textContent=msg;
    t.classList.add('show');
    clearTimeout(t._tm);
    t._tm=setTimeout(function(){t.classList.remove('show')},2200);
  }

  function addToCart(product,redirectUrl){
    var fd=new FormData();
    fd.append('action','add_to_cart');
    fd.append('product_id',String(product.id));
    fetch(ENDPOINT,{method:'POST',body:fd})
      .then(function(r){return r.json()})
      .then(function(d){
        if(!d||!d.ok)return;
        var cc=document.getElementById('cartCnt');
        if(cc){
          cc.textContent=d.cart_count;
          cc.animate([{transform:'scale(1)'},{transform:'scale(1.45)'},{transform:'scale(1)'}],{duration:320});
        }
        var dc=document.getElementById('gwDrawerCartCount');
        if(dc)dc.textContent=d.cart_count;
        if(typeof window.gwTrack==='function'){
          window.gwTrack('add_to_cart',{item_id:product.id});
          if(redirectUrl)window.gwTrack('begin_checkout',{item_id:product.id});
        }
        if(redirectUrl){
          window.location.href=redirectUrl;
          return;
        }
        var name=lang==='ar'?product.nameAr:product.nameEn;
        showToast(lang==='ar'?'تمت إضافة "'+name+'" إلى الحقيبة':'"'+name+'" added to your bag');
      })
      .catch(function(){});
  }

  function buildCardHtml(p,ar){
    var unit=ar?'جنيه/م²':'EGP/m²';
    var rawName=ar?(p.nameAr||p.nameEn||''):(p.nameEn||'');
    var rawCat=ar?(p.catAr||p.catEn||''):(p.catEn||'');
    var sw=(Array.isArray(p.swatches)?p.swatches:[]).map(function(c){return '<i style="background:'+escHtml(c)+'"></i>'}).join('');
    var priceHtml=p.oldPrice
      ?'<b class="gw-pcard-price-sale">'+escHtml(p.price)+' '+unit+'</b><s class="gw-pcard-price-old">('+escHtml(p.oldPrice)+')</s>'
      :'<b class="gw-pcard-price-regular">'+escHtml(p.price)+' '+unit+'</b>';
    var wishIds=Array.isArray(window.__GW_WISHLIST_IDS)?window.__GW_WISHLIST_IDS:[];
    var isSaved=wishIds.indexOf(Number(p.id))!==-1;
    var hasOffer=!!p.offerHas;
    var offerShort=ar?(p.offerShortAr||p.offerShortEn||''):(p.offerShortEn||'');
    var offerBadge=ar?(p.offerBadgeAr||p.offerBadgeEn||''):(p.offerBadgeEn||'');
    var topBadgeHtml=hasOffer&&offerShort
      ?'<span class="gw-pcard-offer-pill">'+escHtml(offerShort)+'</span>'
      :(p.discount?'<span class="gw-pcard-badge">'+escHtml(p.discount)+'%</span>':'');
    var newBadgeHtml=(p.isNew&&!p.discount&&!hasOffer)?'<span class="gw-pcard-new">'+(ar?'جديد':'New')+'</span>':'';
    var offerNoteHtml=(hasOffer&&offerBadge)?'<span class="gw-pcard-offer-note">'+escHtml(offerBadge)+'</span>':'';
    return '<article class="gw-pcard gw-zoom" data-product-id="'+escHtml(p.id)+'">'+
      '<div class="gw-pcard-media">'+
        '<a href="'+escHtml(p.url)+'" class="block w-full h-full">'+
          '<img class="gw-pcard-img" loading="lazy" src="'+escHtml(p.img)+'" alt="'+escHtml(rawName)+'">'+
          '<img class="gw-pcard-alt" loading="lazy" src="'+escHtml(p.alt||p.img)+'" alt="">'+
        '</a>'+
        '<button type="button" class="gw-pcard-wish'+(isSaved?' is-saved':'')+'" data-wish-id="'+escHtml(p.id)+'" aria-pressed="'+(isSaved?'true':'false')+'" aria-label="'+(isSaved?'Remove from wishlist':'Add to wishlist')+'"><svg viewBox="0 0 24 24"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg></button>'+
        topBadgeHtml+
        newBadgeHtml+
        '<div class="gw-pcard-actions">'+
          '<button type="button" class="gw-pcard-buy" data-buy-now="'+escHtml(p.id)+'" aria-label="Buy now"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg><span>'+(ar?'اطلب الآن':'Buy Now')+'</span></button>'+
          '<button type="button" class="gw-pcard-btn" data-qv="'+escHtml(p.id)+'" aria-label="Quick preview"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg></button>'+
          '<button type="button" class="gw-pcard-btn" data-add-id="'+escHtml(p.id)+'" data-add="'+escHtml(p.id)+'" aria-label="Add to cart"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><path d="M5 8h14l-1 12H6z"/><path d="M9 8V6a3 3 0 016 0v2"/></svg></button>'+
        '</div>'+
      '</div>'+
      '<a href="'+escHtml(p.url)+'" class="gw-pcard-body">'+
        (rawCat?'<span class="gw-pcard-cat">'+escHtml(rawCat)+'</span>':'')+
        '<div class="gw-pcard-title-row"><span class="gw-pcard-title">'+escHtml(rawName)+'</span>'+(sw?'<span class="gw-pcard-sw">'+sw+'</span>':'')+'</div>'+
        '<div class="gw-pcard-price">'+priceHtml+'</div>'+
        offerNoteHtml+
      '</a>'+
    '</article>';
  }

  function buildParams(includeAjax){
    var params=new URLSearchParams();
    if(state.categories.length)params.set('category',state.categories.join(','));
    if(state.materials.length)params.set('material',state.materials.join(','));
    if(state.rooms.length)params.set('room',state.rooms.join(','));
    if(state.colors.length)params.set('color',state.colors.join(','));
    if(state.saleOnly)params.set('sale','1');
    if(state.newOnly)params.set('new','1');
    if(state.minPrice>MIN_BOUND)params.set('min_price',String(state.minPrice));
    if(state.maxPrice<MAX_BOUND)params.set('max_price',String(state.maxPrice));
    if(state.search.trim())params.set('q',state.search.trim());
    if(state.sort&&state.sort!=='featured')params.set('sort',state.sort);
    if(state.page>1)params.set('page',String(state.page));
    if(includeAjax){
      params.set('per_page',String(PER_PAGE));
      params.set('ajax','1');
    }
    return params;
  }

  function syncUrl(push){
    try{
      var params=buildParams(false);
      var qs=params.toString();
      var nextUrl=window.location.pathname+(qs?'?'+qs:'');
      if(push&&window.history&&window.history.pushState){
        window.history.pushState({gwProducts:true},'',nextUrl);
      }else if(window.history&&window.history.replaceState){
        window.history.replaceState({gwProducts:true},'',nextUrl);
      }
    }catch(e){}
  }

  function countActiveFilters(){
    var n=0;
    n+=state.categories.length;
    n+=state.materials.length;
    n+=state.rooms.length;
    n+=state.colors.length;
    if(state.saleOnly)n++;
    if(state.newOnly)n++;
    if(state.minPrice>MIN_BOUND||state.maxPrice<MAX_BOUND)n++;
    return n;
  }

  function updateAccMeta(){
    var sortEl=$('#gwSortList [data-sort="'+state.sort+'"] span');
    if($('#gwMetaSort'))$('#gwMetaSort').textContent=state.sort!=='featured'&&sortEl?sortEl.textContent:'';
    if($('#gwMetaColor'))$('#gwMetaColor').textContent=state.colors.length?String(state.colors.length):'';
    if($('#gwMetaRoom'))$('#gwMetaRoom').textContent=state.rooms.length?String(state.rooms.length):'';
    if($('#gwMetaCat'))$('#gwMetaCat').textContent=state.categories.length?String(state.categories.length):'';
    if($('#gwMetaMat'))$('#gwMetaMat').textContent=state.materials.length?String(state.materials.length):'';
    if($('#gwMetaPrice'))$('#gwMetaPrice').textContent=(state.minPrice>MIN_BOUND||state.maxPrice<MAX_BOUND)?(state.minPrice+'–'+state.maxPrice):'';
  }

  function renderChips(){
    var wrap=$('#gwActiveChips'),ar=lang==='ar',chips=[];
    state.categories.forEach(function(slug){
      var cb=$('#gwCatFilter [data-cat="'+slug+'"] [data-ar]');
      chips.push({k:'cat',v:slug,lbl:cb?cb.textContent:slug});
    });
    state.materials.forEach(function(code){
      var mb=$('#gwMatFilter [data-mat="'+code+'"] .gw-mat-name');
      chips.push({k:'mat',v:code,lbl:mb?mb.textContent:code});
    });
    state.rooms.forEach(function(rm){
      var rb=$('#gwRoomFilter [data-room="'+rm+'"] span');
      chips.push({k:'room',v:rm,lbl:rb?rb.textContent:rm});
    });
    state.colors.forEach(function(col){
      var cl=$('#gwColorFilter [data-color="'+col+'"] .gw-color-name');
      chips.push({k:'color',v:col,lbl:cl?cl.textContent.trim():col});
    });
    if(state.saleOnly)chips.push({k:'sale',v:'1',lbl:ar?'خصم ٢٥٪':'25% Off'});
    if(state.newOnly)chips.push({k:'new',v:'1',lbl:ar?'وصل حديثاً':'New Arrivals'});
    if(state.minPrice>MIN_BOUND||state.maxPrice<MAX_BOUND){
      chips.push({k:'price',v:'1',lbl:state.minPrice+' – '+state.maxPrice+(ar?' جنيه':' EGP')});
    }
    if(state.search.trim())chips.push({k:'search',v:'1',lbl:'"'+state.search.trim()+'"'});

    var badge=$('#gwFilterBadge'),fc=countActiveFilters();
    if(badge){
      badge.textContent=fc;
      badge.classList.toggle('hidden',fc===0);
    }
    updateAccMeta();

    if(!wrap)return;
    if(!chips.length){wrap.innerHTML='';return}
    var html=chips.map(function(c){
      return '<button type="button" class="gw-chip-active" data-rm="'+escHtml(c.k)+'" data-val="'+escHtml(c.v)+'"><span>'+escHtml(c.lbl)+'</span><span class="text-taupe">×</span></button>';
    }).join('');
    html+='<button type="button" id="gwClearAllChips" class="text-xs text-bronze underline underline-offset-4 ms-1 cursor-pointer">'+(ar?'مسح الكل':'Clear all')+'</button>';
    wrap.innerHTML=html;

    $$('[data-rm]',wrap).forEach(function(b){
      b.addEventListener('click',function(){
        var k=b.getAttribute('data-rm');
        var v=b.getAttribute('data-val');
        if(k==='cat')state.categories=state.categories.filter(function(x){return x!==v});
        if(k==='mat')state.materials=state.materials.filter(function(x){return x!==v});
        if(k==='room')state.rooms=state.rooms.filter(function(x){return x!==v});
        if(k==='color')state.colors=state.colors.filter(function(x){return x!==v});
        if(k==='sale')state.saleOnly=false;
        if(k==='new')state.newOnly=false;
        if(k==='price'){state.minPrice=MIN_BOUND;state.maxPrice=MAX_BOUND}
        if(k==='search'){state.search='';if($('#gwSearchInput'))$('#gwSearchInput').value=''}
        state.page=1;
        syncControls();
        fetchCatalog(false);
      });
    });
    var ca=$('#gwClearAllChips');
    if(ca)ca.addEventListener('click',resetAll);
  }

  function inlineAdHTML(){
    var ar=lang==='ar';
    return '<div class="gw-inline-ad col-span-2 '+(state.cols===3?'lg:col-span-3':'lg:col-span-4')+' my-2">'+
      '<img src="https://images.unsplash.com/photo-1555041469-a586c61ea9bc?auto=format&fit=crop&w=1600&q=70" alt="Swatch Kit">'+
      '<div class="relative z-10 px-6 sm:px-10 py-8 sm:py-10 flex flex-col md:flex-row md:items-center justify-between gap-6 text-white">'+
        '<div class="max-w-xl">'+
          '<span class="gw-track text-[11px] uppercase tracking-[.2em] text-lightbronze block mb-2">'+(ar?'إعلان · عينة الخامات':'Material Swatch Kit')+'</span>'+
          '<h3 class="font-serif text-2xl sm:text-4xl font-medium leading-tight">'+(ar?'محتار بين الخامات؟ اطلب بوكس العينات لحد باب البيت':'Unsure which texture fits your light?')+'</h3>'+
          '<p class="text-white/80 text-sm sm:text-base mt-2">'+(ar?'جرّب خامات النان وفن والفينيل والاستيكر والكانفاس في إضاءة غرفتك قبل الطباعة.':'Experience Non-woven, Vinyl, Peel & Stick, and Textured Canvas directly on your wall.')+'</p>'+
        '</div>'+
        '<div class="shrink-0 flex flex-wrap gap-3">'+
          '<a href="<?= e(gwUrl('pages/product.php?slug=material-swatch-kit&id=13')) ?>" class="gw-track bg-white text-charcoal text-xs uppercase tracking-[.15em] font-medium px-7 py-3.5 rounded-sm hover:bg-lightbronze transition-colors">'+(ar?'اطلب بوكس العينات':'Order Swatch Kit')+'</a>'+
          '<a href="<?= e(gwUrl('index.php')) ?>#calculator" class="gw-track border border-white/60 text-white text-xs uppercase tracking-[.15em] font-medium px-6 py-3.5 rounded-sm hover:bg-white hover:text-charcoal transition-colors">'+(ar?'احسب تكلفة جدارك':'Wall Calculator')+'</a>'+
        '</div>'+
      '</div>'+
    '</div>';
  }

  function renderPagination(){
    var nav=$('#gwPagination');
    if(!nav)return;
    var ar=lang==='ar';
    if(currentTotalPages<=1||currentTotal===0){
      nav.innerHTML='';
      nav.classList.add('hidden');
      return;
    }
    nav.classList.remove('hidden');
    var html='';
    html+='<button type="button" class="gw-page-btn" data-page="'+(state.page-1)+'"'+(state.page<=1?' disabled':'')+'>'+(ar?'السابق':'Prev')+'</button>';
    for(var i=1;i<=currentTotalPages;i++){
      html+='<button type="button" class="gw-page-btn'+(i===state.page?' is-active':'')+'" data-page="'+i+'"'+(i===state.page?' aria-current="page"':'')+'>'+i+'</button>';
    }
    html+='<button type="button" class="gw-page-btn" data-page="'+(state.page+1)+'"'+(state.page>=currentTotalPages?' disabled':'')+'>'+(ar?'التالي':'Next')+'</button>';
    nav.innerHTML=html;

    $$('[data-page]',nav).forEach(function(btn){
      btn.addEventListener('click',function(){
        var targetPage=Number(btn.getAttribute('data-page'))||1;
        if(targetPage<1||targetPage>currentTotalPages||targetPage===state.page)return;
        state.page=targetPage;
        fetchCatalog(true,true);
      });
    });
  }

  function render(){
    var ar=lang==='ar';
    var grid=$('#gwProductGrid');
    if(!grid)return;

    if($('#gwCountTotal'))$('#gwCountTotal').textContent=currentTotal;
    if($('#gwCountShown'))$('#gwCountShown').textContent=currentItems.length;

    grid.className='grid grid-cols-2 '+(state.cols===3?'lg:grid-cols-3':'lg:grid-cols-4')+' gap-x-4 gap-y-10 sm:gap-x-6 sm:gap-y-12';

    if(!currentItems.length){
      grid.innerHTML='';
      if($('#gwEmptyState'))$('#gwEmptyState').classList.remove('hidden');
      renderPagination();
      renderChips();
      return;
    }

    if($('#gwEmptyState'))$('#gwEmptyState').classList.add('hidden');
    var html='';
    var adIndex=state.cols===3?6:8;

    currentItems.forEach(function(p,idx){
      if(idx===adIndex&&currentItems.length>=adIndex){
        html+=inlineAdHTML();
      }
      html+=buildCardHtml(p,ar);
    });

    grid.innerHTML=html;
    renderPagination();
    renderChips();
  }

  function fetchCatalog(pushHistory,scrollToGrid){
    var mySeq=++reqSeq;
    var grid=$('#gwProductGrid');
    if(grid)grid.classList.add('gw-grid-loading');
    syncUrl(!!pushHistory);

    var url=ENDPOINT+'?'+buildParams(true).toString();
    fetch(url,{headers:{'Accept':'application/json'}})
      .then(function(r){return r.json()})
      .then(function(d){
        if(mySeq!==reqSeq)return;
        if(grid)grid.classList.remove('gw-grid-loading');
        if(d&&d.ok){
          currentItems=Array.isArray(d.items)?d.items:[];
          currentTotal=Number(d.total)||0;
          currentTotalPages=Number(d.totalPages)||1;
          state.page=Number(d.page)||1;
          render();
          if(scrollToGrid&&grid){
            grid.scrollIntoView({behavior:'smooth',block:'start'});
          }
        }
      })
      .catch(function(){
        if(mySeq!==reqSeq)return;
        if(grid)grid.classList.remove('gw-grid-loading');
      });
  }

  var gridEl=$('#gwProductGrid');
  if(gridEl){
    gridEl.addEventListener('click',function(e){
      var addBtn=e.target&&e.target.closest?e.target.closest('[data-add-id],[data-add]'):null;
      if(addBtn){
        e.preventDefault();e.stopPropagation();
        var aid=Number(addBtn.getAttribute('data-add-id')||addBtn.getAttribute('data-add'))||0;
        var prod=currentItems.find(function(x){return x.id===aid});
        if(prod)addToCart(prod);
        return;
      }
      var buyBtn=e.target&&e.target.closest?e.target.closest('[data-buy-now]'):null;
      if(buyBtn){
        e.preventDefault();e.stopPropagation();
        var bid=Number(buyBtn.getAttribute('data-buy-now'))||0;
        var bprod=currentItems.find(function(x){return x.id===bid});
        if(bprod)addToCart(bprod,CHECKOUT_URL);
        return;
      }
      var qvBtn=e.target&&e.target.closest?e.target.closest('[data-qv]'):null;
      if(qvBtn){
        e.preventDefault();e.stopPropagation();
        var qid=Number(qvBtn.getAttribute('data-qv'))||0;
        var qprod=currentItems.find(function(x){return x.id===qid});
        if(qprod)openQuickView(qprod);
      }
    });
  }

  var curQvProd=null;
  function openQuickView(p){
    curQvProd=p;
    var ar=lang==='ar',unit=ar?'جنيه/م²':'EGP/m²';
    $('#gwQvImg').src=p.imgLg||p.img;
    $('#gwQvImg').alt=ar?p.nameAr:p.nameEn;
    $('#gwQvCat').textContent=ar?p.catAr:p.catEn;
    $('#gwQvTitle').textContent=ar?p.nameAr:p.nameEn;
    $('#gwQvDesc').textContent=ar?p.descAr:p.descEn;
    $('#gwQvLink').href=p.url;
    $('#gwQvPrice').innerHTML=p.oldPrice
      ?'<b class="font-medium text-[#B3261E]">'+escHtml(p.price)+' '+unit+'</b> <s class="text-taupe text-base ms-2">('+escHtml(p.oldPrice)+')</s>'
      :'<b class="font-medium text-charcoal">'+escHtml(p.price)+' '+unit+'</b>';
    $('#gwQvSwatches').innerHTML=(p.swatches||[]).map(function(c){
      return '<span class="w-6 h-6 rounded-full border border-charcoal/20" style="background:'+escHtml(c)+'"></span>';
    }).join('');
    $('#gwQvModal').classList.add('open');
  }
  function closeQuickView(){if($('#gwQvModal'))$('#gwQvModal').classList.remove('open')}
  if($('#gwQvClose'))$('#gwQvClose').addEventListener('click',closeQuickView);
  if($('#gwQvModal'))$('#gwQvModal').addEventListener('click',function(e){if(e.target===$('#gwQvModal'))closeQuickView()});
  if($('#gwQvAdd'))$('#gwQvAdd').addEventListener('click',function(){if(curQvProd){addToCart(curQvProd);closeQuickView()}});
  if($('#gwQvBuy'))$('#gwQvBuy').addEventListener('click',function(){if(curQvProd){addToCart(curQvProd,CHECKOUT_URL)}});

  function syncControls(){
    $$('#gwSortList [data-sort]').forEach(function(b){b.classList.toggle('on',b.getAttribute('data-sort')===state.sort)});
    $$('#gwCatFilter [data-cat]').forEach(function(b){
      var v=b.getAttribute('data-cat');
      b.classList.toggle('on',v==='all'?state.categories.length===0:state.categories.indexOf(v)!==-1);
    });
    $$('#gwMatFilter [data-mat]').forEach(function(b){b.classList.toggle('on',state.materials.indexOf(b.getAttribute('data-mat'))!==-1)});
    $$('#gwRoomFilter [data-room]').forEach(function(b){b.classList.toggle('on',state.rooms.indexOf(b.getAttribute('data-room'))!==-1)});
    $$('#gwColorFilter [data-color]').forEach(function(b){b.classList.toggle('on',state.colors.indexOf(b.getAttribute('data-color'))!==-1)});
    if($('#gwFilterSale'))$('#gwFilterSale').checked=state.saleOnly;
    if($('#gwFilterNew'))$('#gwFilterNew').checked=state.newOnly;
    if($('#gwMinPriceInput'))$('#gwMinPriceInput').value=state.minPrice;
    if($('#gwMaxPriceInput'))$('#gwMaxPriceInput').value=state.maxPrice;
    if($('#gwPriceRange'))$('#gwPriceRange').value=state.maxPrice;
    if($('#gwPriceLabel'))$('#gwPriceLabel').textContent=state.maxPrice;
    if($('#gwSearchInput'))$('#gwSearchInput').value=state.search;
  }

  function resetAll(){
    state.categories=[];
    state.materials=[];
    state.rooms=[];
    state.colors=[];
    state.saleOnly=false;
    state.newOnly=false;
    state.minPrice=MIN_BOUND;
    state.maxPrice=MAX_BOUND;
    state.search='';
    state.sort='featured';
    state.page=1;
    syncControls();
    fetchCatalog(false);
  }

  function openMobileSheet(){
    $('#gwSidebar').classList.add('mobile-open');
    $('#gwSheetBg').classList.add('open');
    document.body.style.overflow='hidden';
  }
  function closeMobileSheet(){
    $('#gwSidebar').classList.remove('mobile-open');
    $('#gwSheetBg').classList.remove('open');
    document.body.style.overflow='';
  }

  if($('#gwToggleFilter'))$('#gwToggleFilter').addEventListener('click',function(){
    if(isDesktop()){
      state.sidebarOpen=!state.sidebarOpen;
      $('#gwSidebar').classList.toggle('collapsed',!state.sidebarOpen);
      updateToggleLabel();
    }else{
      openMobileSheet();
    }
  });
  if($('#gwSheetClose'))$('#gwSheetClose').addEventListener('click',closeMobileSheet);
  if($('#gwSheetBg'))$('#gwSheetBg').addEventListener('click',closeMobileSheet);
  if($('#gwMobileApply'))$('#gwMobileApply').addEventListener('click',closeMobileSheet);
  if($('#gwMobileReset'))$('#gwMobileReset').addEventListener('click',resetAll);
  if($('#gwDesktopReset'))$('#gwDesktopReset').addEventListener('click',resetAll);
  if($('#gwEmptyReset'))$('#gwEmptyReset').addEventListener('click',resetAll);

  $$('[data-acc]').forEach(function(btn){
    btn.addEventListener('click',function(){
      btn.closest('.gw-acc-item').classList.toggle('open');
    });
  });

  $$('#gwSortList [data-sort]').forEach(function(b){
    b.addEventListener('click',function(){
      state.sort=b.getAttribute('data-sort')||'featured';
      state.page=1;
      syncControls();
      fetchCatalog(false);
    });
  });

  $$('#gwCatFilter [data-cat]').forEach(function(b){
    b.addEventListener('click',function(){
      var v=b.getAttribute('data-cat');
      if(v==='all')state.categories=[];
      else toggleInArray(state.categories,v);
      state.page=1;
      syncControls();
      fetchCatalog(false);
    });
  });

  $$('#gwMatFilter [data-mat]').forEach(function(b){
    b.addEventListener('click',function(){
      toggleInArray(state.materials,b.getAttribute('data-mat'));
      state.page=1;
      syncControls();
      fetchCatalog(false);
    });
  });

  $$('#gwRoomFilter [data-room]').forEach(function(b){
    b.addEventListener('click',function(){
      toggleInArray(state.rooms,b.getAttribute('data-room'));
      state.page=1;
      syncControls();
      fetchCatalog(false);
    });
  });

  $$('#gwColorFilter [data-color]').forEach(function(b){
    b.addEventListener('click',function(){
      toggleInArray(state.colors,b.getAttribute('data-color'));
      state.page=1;
      syncControls();
      fetchCatalog(false);
    });
  });

  if($('#gwFilterSale'))$('#gwFilterSale').addEventListener('change',function(e){state.saleOnly=e.target.checked;state.page=1;fetchCatalog(false)});
  if($('#gwFilterNew'))$('#gwFilterNew').addEventListener('change',function(e){state.newOnly=e.target.checked;state.page=1;fetchCatalog(false)});

  function schedulePriceFetch(){
    clearTimeout(debounceTimer);
    debounceTimer=setTimeout(function(){
      state.page=1;
      fetchCatalog(false);
    },180);
  }

  if($('#gwPriceRange'))$('#gwPriceRange').addEventListener('input',function(e){
    var v=Number(e.target.value);
    state.maxPrice=isNaN(v)?MAX_BOUND:v;
    if(state.minPrice>state.maxPrice){
      state.minPrice=state.maxPrice;
      if($('#gwMinPriceInput'))$('#gwMinPriceInput').value=state.minPrice;
    }
    if($('#gwMaxPriceInput'))$('#gwMaxPriceInput').value=state.maxPrice;
    if($('#gwPriceLabel'))$('#gwPriceLabel').textContent=state.maxPrice;
    schedulePriceFetch();
  });

  if($('#gwMinPriceInput'))$('#gwMinPriceInput').addEventListener('input',function(e){
    var raw=e.target.value.trim();
    var v=raw===''?MIN_BOUND:Math.max(MIN_BOUND,Math.min(MAX_BOUND,Number(raw)||MIN_BOUND));
    state.minPrice=v;
    schedulePriceFetch();
  });

  if($('#gwMaxPriceInput'))$('#gwMaxPriceInput').addEventListener('input',function(e){
    var raw=e.target.value.trim();
    var v=raw===''?MAX_BOUND:Math.max(MIN_BOUND,Math.min(MAX_BOUND,Number(raw)||MAX_BOUND));
    state.maxPrice=v;
    if($('#gwPriceRange'))$('#gwPriceRange').value=v;
    if($('#gwPriceLabel'))$('#gwPriceLabel').textContent=v;
    schedulePriceFetch();
  });

  if($('#gwSearchInput'))$('#gwSearchInput').addEventListener('input',function(e){
    state.search=e.target.value;
    clearTimeout(debounceTimer);
    debounceTimer=setTimeout(function(){
      state.page=1;
      fetchCatalog(false);
    },220);
  });

  if($('#gwAdFilterSale'))$('#gwAdFilterSale').addEventListener('click',function(){
    state.saleOnly=true;
    state.page=1;
    syncControls();
    fetchCatalog(false,true);
  });

  $$('.gw-view-btn').forEach(function(b){
    b.addEventListener('click',function(){
      $$('.gw-view-btn').forEach(function(x){x.classList.remove('on')});
      b.classList.add('on');
      state.cols=Number(b.getAttribute('data-cols'));
      render();
    });
  });

  var adSlides=$$('.gw-ad-slide',$('#gwPromoAd')),adDots=$$('.gw-ad-dot',$('#gwPromoAd')),adIdx=0,adTimer=null;
  function showAd(i){
    adIdx=(i+adSlides.length)%adSlides.length;
    adSlides.forEach(function(s,k){s.classList.toggle('on',k===adIdx)});
    adDots.forEach(function(d,k){d.classList.toggle('on',k===adIdx)});
  }
  if(adSlides.length>1){
    adDots.forEach(function(d){
      d.addEventListener('click',function(){
        showAd(Number(d.getAttribute('data-ad')));
        clearInterval(adTimer);
        adTimer=setInterval(function(){showAd(adIdx+1)},5500);
      });
    });
    adTimer=setInterval(function(){showAd(adIdx+1)},5500);
  }

  window.addEventListener('resize',function(){
    if(isDesktop())closeMobileSheet();
    updateToggleLabel();
  });

  document.addEventListener('keydown',function(e){
    if(e.key==='Escape'){closeMobileSheet();closeQuickView()}
  });

  if('MutationObserver' in window){
    new MutationObserver(function(){
      var next=document.documentElement.lang==='ar'?'ar':'en';
      if(next!==lang){lang=next;applyStaticLang();render()}
    }).observe(document.documentElement,{attributes:true,attributeFilter:['lang','dir']});
  }

  applyStaticLang();
  syncControls();
  render();
})();
</script>
<script>document.addEventListener('DOMContentLoaded',function(){if(typeof window.gwTrack==='function'){window.gwTrack('view_item_list',{page_path:location.pathname});}});</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
<script>document.addEventListener('click',function(e){var a=e.target&&e.target.closest?e.target.closest('a[href*="product.php"]'):null;if(a&&typeof window.gwTrack==='function'){window.gwTrack('select_item',{item_url:a.getAttribute('href')});}});</script>
</body>
</html>
