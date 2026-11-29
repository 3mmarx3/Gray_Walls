<?php
declare(strict_types=1);
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$dbCandidates = [
    __DIR__ . '/../config/db.php',
    __DIR__ . '/../../config/db.php',
    __DIR__ . '/../includes/config/db.php',
    __DIR__ . '/../../includes/config/db.php',
    __DIR__ . '/db.php',
];

$dbLoaded = false;
foreach ($dbCandidates as $dbFile) {
    if (is_file($dbFile)) {
        require_once $dbFile;
        $dbLoaded = true;
        break;
    }
}

if (!$dbLoaded || !isset($pdo)) {
    http_response_code(500);
    exit('Database configuration file not found.');
}

function e(?string $v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function imgUrl(string $src, int $w = 800): string {
    if (strpos($src, 'http://') === 0 || strpos($src, 'https://') === 0 || strpos($src, '/') !== false) {
        return $src;
    }
    return 'https://images.unsplash.com/photo-' . $src . '?auto=format&fit=crop&w=' . $w . '&q=75';
}

$sessionId = session_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_to_cart') {
    header('Content-Type: application/json; charset=utf-8');
    $pid = (int)($_POST['product_id'] ?? 0);
    if ($pid <= 0) {
        echo json_encode(['ok' => false]);
        exit;
    }

    $pStmt = $pdo->prepare('SELECT id, base_price FROM products WHERE id = ? AND is_active = 1 LIMIT 1');
    $pStmt->execute([$pid]);
    $prod = $pStmt->fetch();
    if (!$prod) {
        echo json_encode(['ok' => false]);
        exit;
    }

    $cwFirst = $pdo->prepare('SELECT id FROM product_colorways WHERE product_id = ? ORDER BY sort_order ASC, id ASC LIMIT 1');
    $cwFirst->execute([$pid]);
    $cid = $cwFirst->fetchColumn() ?: null;

    $mFirst = $pdo->query('SELECT id, price_per_m2 FROM materials ORDER BY sort_order ASC, id ASC LIMIT 1')->fetch();
    $mid = $mFirst ? (int)$mFirst['id'] : null;
    $unitPrice = $mFirst ? (float)$mFirst['price_per_m2'] : (float)$prod['base_price'];

    $w = 350;
    $h = 260;
    $netArea = ($w * $h) / 10000;
    $billArea = $netArea * 1.1;
    $totalPrice = round($billArea * $unitPrice, 2);

    $ins = $pdo->prepare('INSERT INTO cart_items (session_id, product_id, colorway_id, material_id, item_type, width_cm, height_cm, safety_margin, include_install, quantity, unit_price, total_price) VALUES (?, ?, ?, ?, "wall", ?, ?, 1, 0, 1, ?, ?)');
    $ins->execute([$sessionId, $pid, $cid, $mid, $w, $h, $unitPrice, $totalPrice]);

    $cntStmt = $pdo->prepare('SELECT COALESCE(SUM(quantity), 0) FROM cart_items WHERE session_id = ?');
    $cntStmt->execute([$sessionId]);
    $cartCount = (int)$cntStmt->fetchColumn();

    echo json_encode(['ok' => true, 'cart_count' => $cartCount], JSON_UNESCAPED_UNICODE);
    exit;
}

$cntStmt = $pdo->prepare('SELECT COALESCE(SUM(quantity), 0) FROM cart_items WHERE session_id = ?');
$cntStmt->execute([$sessionId]);
$initialCartCount = (int)$cntStmt->fetchColumn();

$catRows = $pdo->query('SELECT slug, name_en, name_ar FROM categories ORDER BY id ASC')->fetchAll();

$prodRows = $pdo->query('
    SELECT p.*, c.slug AS cat_slug, c.name_en AS cat_en, c.name_ar AS cat_ar,
           (SELECT pm.src FROM product_media pm WHERE pm.product_id = p.id AND pm.media_type = "img" ORDER BY pm.sort_order ASC, pm.id ASC LIMIT 1) AS main_img
    FROM products p
    JOIN categories c ON c.id = p.category_id
    WHERE p.is_active = 1
    ORDER BY p.id ASC
')->fetchAll();

$swatchesByProd = [];
if ($prodRows) {
    $pids = array_map(static fn($r) => (int)$r['id'], $prodRows);
    $inClause = implode(',', array_fill(0, count($pids), '?'));
    $swStmt = $pdo->prepare("SELECT product_id, swatch_hex FROM product_colorways WHERE product_id IN ($inClause) ORDER BY sort_order ASC, id ASC");
    $swStmt->execute($pids);
    foreach ($swStmt->fetchAll() as $sw) {
        $swatchesByProd[(int)$sw['product_id']][] = (string)$sw['swatch_hex'];
    }
}

$maxCatalogPrice = 900;
$catalogItems = [];
foreach ($prodRows as $p) {
    $pid = (int)$p['id'];
    $price = (int)round((float)$p['base_price']);
    if ($price > $maxCatalogPrice) {
        $maxCatalogPrice = $price;
    }
    $oldPrice = !empty($p['old_price']) ? (int)round((float)$p['old_price']) : null;
    $roomsRaw = array_filter(array_map('trim', explode(',', (string)($p['rooms'] ?? ''))));
    $mainSrc = (string)($p['main_img'] ?: $p['detail_img']);
    $altSrc = (string)($p['alt_img'] ?: $mainSrc);
    $swList = $swatchesByProd[$pid] ?? [];
    if (!$swList) {
        $swList = ['#6A5F4E', '#B7B2A6', '#1E1E1C'];
    }

    $catalogItems[] = [
        'id' => $pid,
        'slug' => (string)$p['slug'],
        'url' => 'product.php?slug=' . rawurlencode((string)$p['slug']) . '&id=' . $pid,
        'nameEn' => (string)$p['name_en'],
        'nameAr' => (string)$p['name_ar'],
        'cat' => (string)$p['cat_slug'],
        'catEn' => (string)$p['cat_en'],
        'catAr' => (string)$p['cat_ar'],
        'rooms' => array_values($roomsRaw),
        'color' => (string)($p['color_key'] ?? ''),
        'price' => $price,
        'oldPrice' => $oldPrice,
        'discount' => (int)($p['discount_pct'] ?? 0),
        'isNew' => !empty($p['is_new']),
        'img' => imgUrl($mainSrc, 800),
        'thumb' => imgUrl($mainSrc, 160),
        'qvImg' => imgUrl($mainSrc, 1000),
        'alt' => imgUrl($altSrc, 800),
        'swatches' => $swList,
        'descEn' => (string)$p['short_desc_en'],
        'descAr' => (string)$p['short_desc_ar'],
    ];
}

$minPriceSlider = 500;
$maxPriceSlider = max(900, (int)(ceil($maxCatalogPrice / 50) * 50));
?>
<!doctype html>
<html lang="en" dir="ltr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Search — Gray Walls Custom 3D Wallpaper</title>
<meta name="description" content="Search Gray Walls custom 3D wallpaper catalog by design, colour, room, or motif.">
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
body{line-height:1.65;color:#1E1E1C}
[dir="rtl"] body{line-height:1.85}
[dir="rtl"] [class*="tracking-"],[dir="rtl"] .gw-eyebrow,[dir="rtl"] .gw-track{letter-spacing:0!important;text-transform:none!important}
[dir="rtl"] .arrow{display:inline-block;transform:scaleX(-1)}
:focus-visible{outline:2px solid #765338;outline-offset:3px}
img{display:block;max-width:100%}

.gw-eyebrow{font-size:11px;letter-spacing:.24em;text-transform:uppercase;color:#765338;margin-bottom:10px;font-weight:500}

.gw-overlay{position:fixed;inset:0;z-index:40;background:rgba(244,240,233,.74);backdrop-filter:blur(3px);-webkit-backdrop-filter:blur(3px);opacity:0;visibility:hidden;transition:opacity .28s ease,visibility .28s ease}
.gw-overlay.open{opacity:1;visibility:visible}

.gw-search-wrap{position:relative;z-index:45;max-width:720px;margin:0 auto}
.gw-search-bar{display:flex;align-items:center;gap:12px;background:#F7F5F0;border:1px solid #E8E5DF;border-radius:2px;padding:14px 18px;transition:background .22s,border-color .22s}
.gw-search-wrap.active .gw-search-bar{background:#FFFFFF;border-color:#1E1E1C}
.gw-search-input{flex:1;min-width:0;background:transparent;border:0;outline:none;font-size:15.5px;color:#1E1E1C}
.gw-search-input::placeholder{color:#9B958B}
.gw-clear-text{font-size:12px;letter-spacing:.12em;text-transform:uppercase;color:#6A5F4E;background:transparent;border:0;cursor:pointer;white-space:nowrap;transition:color .18s}
[dir="rtl"] .gw-clear-text{letter-spacing:0;text-transform:none}
.gw-clear-text:hover{color:#1E1E1C}

.gw-dropdown{position:absolute;top:calc(100% + 10px);inset-inline:0;background:#FFFFFF;border:1px solid #E8E5DF;border-radius:2px;opacity:0;visibility:hidden;transform:translateY(-8px);transition:opacity .26s ease,transform .26s cubic-bezier(.22,1,.36,1),visibility .26s ease;overflow:hidden}
.gw-dropdown.open{opacity:1;visibility:visible;transform:none}
.gw-dd-list{max-height:390px;overflow-y:auto}
.gw-dd-item{display:flex;align-items:center;gap:16px;padding:13px 20px;border-bottom:1px solid #F2EFEA;transition:background .16s;text-decoration:none;color:inherit}
.gw-dd-item:last-child{border-bottom:0}
.gw-dd-item:hover{background:#F7F5F0}
.gw-dd-thumb{width:54px;height:66px;border-radius:2px;overflow:hidden;background:#EFECE6;flex:none}
.gw-dd-thumb img{width:100%;height:100%;object-fit:cover}
.gw-hl{background:rgba(193,154,107,.24);color:#1E1E1C;padding:0 2px;border-radius:1px}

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

.gw-opt-row{display:flex;align-items:center;justify-content:space-between;width:100%;padding:8px 2px;font-size:13.5px;color:#6A5F4E;background:transparent;text-align:start;cursor:pointer;transition:color .18s}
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

.gw-ph{width:100%;height:100%;object-fit:cover;background:#EFECE6;transition:transform 1.1s cubic-bezier(.2,.7,.2,1)}
.gw-zoom:hover .gw-ph{transform:scale(1.045)}
.gw-alt{position:absolute;inset:0;opacity:0;transition:opacity .55s ease}
.gw-zoom:hover .gw-alt{opacity:1}
.gw-badge{position:absolute;top:0;inset-inline-end:8%;width:48px;height:70px;background:#1E1E1C;color:#FFFFFF;font-family:'TM Serif',Georgia,serif;font-size:16px;display:flex;align-items:center;justify-content:center;padding-bottom:10px;border-radius:0 0 999px 999px;z-index:3}
.gw-new{position:absolute;top:12px;inset-inline-start:12px;background:#FFFFFF;color:#1E1E1C;font-size:10px;letter-spacing:.16em;text-transform:uppercase;padding:4px 10px;border-radius:1px;z-index:3;font-weight:500}
[dir="rtl"] .gw-new{letter-spacing:0;text-transform:none}
.gw-actions{position:absolute;bottom:14px;inset-inline-end:14px;display:flex;gap:8px;z-index:3}
.gw-act-btn{width:42px;height:42px;border-radius:50%;background:#FFFFFF;color:#1E1E1C;display:flex;align-items:center;justify-content:center;border:1px solid #E8E5DF;transition:transform .25s,background .2s,color .2s,border-color .2s;cursor:pointer}
.gw-act-btn:hover{background:#1E1E1C;color:#FFFFFF;border-color:#1E1E1C;transform:scale(1.06)}
.gw-act-btn svg{width:18px;height:18px}
@media (hover:hover){.gw-actions{opacity:0;transform:translateY(8px);transition:opacity .28s,transform .28s}.gw-zoom:hover .gw-actions,.gw-zoom:focus-within .gw-actions{opacity:1;transform:none}}
.gw-sw{display:inline-flex;gap:5px;margin-inline-start:8px;vertical-align:middle}
.gw-sw i{width:10px;height:10px;border-radius:50%;border:1px solid rgba(0,0,0,.16)}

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

.gw-grid-card{animation:gwFade .36s cubic-bezier(.2,.7,.2,1) both}
@keyframes gwFade{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:none}}

.gw-qv-bg{position:fixed;inset:0;z-index:80;background:rgba(20,20,18,.68);display:none;align-items:center;justify-content:center;padding:20px}
.gw-qv-bg.open{display:flex}

.gw-view-btn{width:36px;height:36px;display:inline-flex;align-items:center;justify-content:center;border:1px solid #E8E5DF;border-radius:2px;color:#8A8479;background:#FFFFFF;transition:all .2s;cursor:pointer}
.gw-view-btn.on,.gw-view-btn:hover{border-color:#1E1E1C;color:#1E1E1C}

.gw-toast{position:fixed;bottom:24px;inset-inline-start:50%;transform:translate(-50%,16px);background:#1E1E1C;color:#FFFFFF;padding:12px 22px;border-radius:99px;font-size:13px;z-index:90;opacity:0;pointer-events:none;transition:opacity .25s,transform .25s}
[dir="rtl"] .gw-toast{transform:translate(50%,16px)}
.gw-toast.show{opacity:1;transform:translate(-50%,0)}
[dir="rtl"] .gw-toast.show{transform:translate(50%,0)}
@media (prefers-reduced-motion:reduce){html{scroll-behavior:auto}*{animation:none!important;transition:none!important}}
</style>
</head>
<body class="bg-white text-charcoal font-sans antialiased">

<div id="gwOverlay" class="gw-overlay" aria-hidden="true"></div>

<main id="searchPage" class="min-h-screen bg-white text-charcoal font-sans">

  <section class="max-w-[1520px] mx-auto px-5 pt-10 pb-9">
    <nav class="text-xs text-taupe mb-6 flex items-center justify-center gap-2" aria-label="Breadcrumb">
      <a href="index.php" class="hover:text-charcoal transition-colors" data-ar="الرئيسية">Home</a>
      <span>/</span>
      <a href="products.php" class="hover:text-charcoal transition-colors" data-ar="المنتجات">Products</a>
      <span>/</span>
      <span class="text-charcoal font-medium" data-ar="البحث">Search</span>
    </nav>

    <div class="text-center mb-7">
      <p class="gw-eyebrow" data-ar="أرشيف جراي وولز">Gray Walls Archive</p>
      <h1 class="font-serif font-medium text-[clamp(36px,4.8vw,60px)] leading-[1.06] text-charcoal" data-ar="البحث في الكتالوج">Catalog Search</h1>
    </div>

    <div id="gwSearchWrap" class="gw-search-wrap">
      <div class="gw-search-bar">
        <svg class="w-5 h-5 text-umber shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
        <input id="gwSearchInput" type="search" autocomplete="off" placeholder="Search for a wallpaper..." data-ar-ph="ابحث عن ورق حائط..." class="gw-search-input">
        <button type="button" id="gwClearSearch" class="gw-clear-text hidden" data-ar="مسح البحث">Clear Search</button>
      </div>

      <div id="gwDropdown" class="gw-dropdown" role="listbox" aria-label="Search suggestions">
        <div class="px-5 pt-4 pb-2.5 border-b border-linen flex items-center justify-between">
          <span class="gw-track text-[11px] uppercase tracking-[.18em] text-bronze font-medium" data-ar="المنتجات">PRODUCTS</span>
          <span id="gwDdCount" class="text-xs text-taupe"></span>
        </div>
        <div id="gwDdList" class="gw-dd-list"></div>
      </div>
    </div>
  </section>

  <section class="gw-toolbar">
    <div class="max-w-[1520px] mx-auto px-5 py-3.5 flex flex-wrap items-center justify-between gap-3">
      <div class="flex items-center gap-4">
        <button type="button" id="gwToggleFilter" class="gw-toggle-btn">
          <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M4 6h16M4 12h16M4 18h16"/><circle cx="9" cy="6" r="2" fill="currentColor"/><circle cx="15" cy="12" r="2" fill="currentColor"/><circle cx="10" cy="18" r="2" fill="currentColor"/></svg>
          <span id="gwToggleLabel">Hide Filter & Sort</span>
          <b id="gwFilterBadge" class="hidden bg-bronze text-white text-[10px] min-w-[18px] h-[18px] rounded-full inline-flex items-center justify-center px-1">0</b>
        </button>
        <p class="text-sm text-taupe" id="gwResultSummary"></p>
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
  </section>

  <section class="max-w-[1520px] mx-auto px-5 pt-7 pb-24">
    <div class="gw-layout">

      <div id="gwSheetBg" class="gw-sheet-bg" aria-hidden="true"></div>

      <aside id="gwSidebar" class="gw-sidebar-wrap" aria-label="Filter and Sort">
        <div class="gw-sheet-head">
          <span class="gw-sheet-handle"></span>
          <div class="flex items-center justify-between">
            <h2 class="font-serif text-2xl font-medium" data-ar="التصفية والترتيب">Filter & Sort</h2>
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
              <button type="button" class="gw-opt-row on" data-sort="featured"><span data-ar="الأكثر صلة">Relevance</span><span class="gw-opt-check"></span></button>
              <button type="button" class="gw-opt-row" data-sort="price-asc"><span data-ar="السعر: من الأقل للأعلى">Price: Low to High</span><span class="gw-opt-check"></span></button>
              <button type="button" class="gw-opt-row" data-sort="price-desc"><span data-ar="السعر: من الأعلى للأقل">Price: High to Low</span><span class="gw-opt-check"></span></button>
              <button type="button" class="gw-opt-row" data-sort="discount"><span data-ar="أكبر خصم">Biggest Discount</span><span class="gw-opt-check"></span></button>
              <button type="button" class="gw-opt-row" data-sort="newest"><span data-ar="الأحدث">Newest</span><span class="gw-opt-check"></span></button>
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
                <button type="button" class="gw-color-btn" data-color="green"><span class="gw-color-label"><span class="gw-color-swatch" style="background:#3E5A44"></span><span class="gw-color-name" data-ar="أخضر">Green</span></span><span class="gw-opt-check"></span></button>
                <button type="button" class="gw-color-btn" data-color="sand"><span class="gw-color-label"><span class="gw-color-swatch" style="background:#D8C3A5"></span><span class="gw-color-name" data-ar="رملي">Sand</span></span><span class="gw-opt-check"></span></button>
                <button type="button" class="gw-color-btn" data-color="bronze"><span class="gw-color-label"><span class="gw-color-swatch" style="background:#9A6B46"></span><span class="gw-color-name" data-ar="برونزي">Bronze</span></span><span class="gw-opt-check"></span></button>
                <button type="button" class="gw-color-btn" data-color="charcoal"><span class="gw-color-label"><span class="gw-color-swatch" style="background:#2B2A28"></span><span class="gw-color-name" data-ar="فحمي">Charcoal</span></span><span class="gw-opt-check"></span></button>
                <button type="button" class="gw-color-btn" data-color="blush"><span class="gw-color-label"><span class="gw-color-swatch" style="background:#E6C2B5"></span><span class="gw-color-name" data-ar="وردي">Blush</span></span><span class="gw-opt-check"></span></button>
                <button type="button" class="gw-color-btn" data-color="blue"><span class="gw-color-label"><span class="gw-color-swatch" style="background:#7A93A1"></span><span class="gw-color-name" data-ar="أزرق">Blue</span></span><span class="gw-opt-check"></span></button>
              </div>
            </div></div></div>
          </div>

          <div class="gw-acc-item">
            <button type="button" class="gw-acc-btn" data-acc>
              <span data-ar="الغرفة">Room</span>
              <span class="gw-acc-meta" id="gwMetaRoom"></span>
              <svg class="gw-acc-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M6 9l6 6 6-6"/></svg>
            </button>
            <div class="gw-acc-panel"><div class="gw-acc-inner"><div class="gw-acc-body" id="gwRoomFilter">
              <button type="button" class="gw-opt-row" data-room="living"><span data-ar="غرفة المعيشة">Living Room</span><span class="gw-opt-check"></span></button>
              <button type="button" class="gw-opt-row" data-room="bedroom"><span data-ar="غرفة النوم">Bedroom</span><span class="gw-opt-check"></span></button>
              <button type="button" class="gw-opt-row" data-room="kids"><span data-ar="غرفة الأطفال">Kids Room</span><span class="gw-opt-check"></span></button>
              <button type="button" class="gw-opt-row" data-room="commercial"><span data-ar="فنادق ومكاتب">Hotels & Offices</span><span class="gw-opt-check"></span></button>
            </div></div></div>
          </div>

          <div class="gw-acc-item">
            <button type="button" class="gw-acc-btn" data-acc>
              <span data-ar="التصنيف والنمط">Motif & Style</span>
              <span class="gw-acc-meta" id="gwMetaCat"></span>
              <svg class="gw-acc-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M6 9l6 6 6-6"/></svg>
            </button>
            <div class="gw-acc-panel"><div class="gw-acc-inner"><div class="gw-acc-body" id="gwCatFilter">
              <button type="button" class="gw-opt-row on" data-cat="all"><span data-ar="جميع التصاميم">All Motifs</span><span class="gw-opt-check"></span></button>
              <?php foreach ($catRows as $cr): ?>
                <button type="button" class="gw-opt-row" data-cat="<?= e((string)$cr['slug']) ?>"><span data-ar="<?= e((string)$cr['name_ar']) ?>"><?= e((string)$cr['name_en']) ?></span><span class="gw-opt-check"></span></button>
              <?php endforeach; ?>
            </div></div></div>
          </div>

          <div class="gw-acc-item">
            <button type="button" class="gw-acc-btn" data-acc>
              <span data-ar="العروض والحالة">Offers & Status</span>
              <svg class="gw-acc-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M6 9l6 6 6-6"/></svg>
            </button>
            <div class="gw-acc-panel"><div class="gw-acc-inner"><div class="gw-acc-body">
              <label class="gw-toggle-row">
                <span data-ar="خصومات الموسم">Season Offer</span>
                <span class="gw-switch"><input id="gwFilterSale" type="checkbox"><span></span></span>
              </label>
              <label class="gw-toggle-row">
                <span data-ar="وصل حديثاً">New Arrivals</span>
                <span class="gw-switch"><input id="gwFilterNew" type="checkbox"><span></span></span>
              </label>
            </div></div></div>
          </div>

          <div class="gw-acc-item">
            <button type="button" class="gw-acc-btn" data-acc>
              <span data-ar="السعر للمتر المربع">Price / m²</span>
              <svg class="gw-acc-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M6 9l6 6 6-6"/></svg>
            </button>
            <div class="gw-acc-panel"><div class="gw-acc-inner"><div class="gw-acc-body">
              <div class="flex items-center justify-between text-xs text-taupe mb-3">
                <span data-ar="الحد الأقصى">Max price</span>
                <b class="font-serif text-base text-charcoal" dir="ltr"><span id="gwPriceLabel"><?= $maxPriceSlider ?></span> <span class="text-xs font-sans text-taupe" data-ar="جنيه">EGP</span></b>
              </div>
              <input id="gwPriceRange" type="range" min="<?= $minPriceSlider ?>" max="<?= $maxPriceSlider ?>" step="10" value="<?= $maxPriceSlider ?>" class="gw-range" dir="ltr">
              <div class="flex justify-between text-[11px] text-taupe mt-2.5" dir="ltr">
                <span><?= $minPriceSlider ?></span>
                <span><?= (int)round(($minPriceSlider + $maxPriceSlider) / 2) ?></span>
                <span><?= $maxPriceSlider ?></span>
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

        <div id="gwProductGrid" class="grid grid-cols-2 lg:grid-cols-3 gap-x-4 gap-y-10 sm:gap-x-6 sm:gap-y-12"></div>

        <div id="gwEmptyState" class="hidden py-20 text-center border border-linen bg-cream/40 rounded-sm">
          <p class="font-serif text-3xl text-charcoal" data-ar="لا توجد تصاميم مطابقة للبحث">No matching murals found</p>
          <p class="text-umber text-sm mt-2" data-ar="جرّب إزالة بعض الفلاتر أو البحث بكلمة أخرى.">Try clearing some filters or searching with another keyword.</p>
          <button type="button" id="gwEmptyReset" class="gw-track mt-6 bg-charcoal text-white text-xs uppercase tracking-[.16em] px-7 py-3.5 rounded-sm hover:bg-bronze transition-colors" data-ar="إعادة ضبط الكل">Reset All Filters</button>
        </div>
      </div>

    </div>
  </section>

  <div id="gwQvModal" class="gw-qv-bg" role="dialog" aria-modal="true" aria-label="Quick Preview">
    <div class="bg-white border border-linen w-full max-w-4xl grid md:grid-cols-2 overflow-hidden rounded-sm relative">
      <button type="button" id="gwQvClose" class="absolute top-3 end-3 z-10 w-10 h-10 rounded-full bg-white/90 text-charcoal flex items-center justify-center text-2xl hover:bg-charcoal hover:text-white transition-colors" aria-label="Close">×</button>
      <div class="aspect-[4/5] md:aspect-auto bg-cream overflow-hidden">
        <img id="gwQvImg" src="" alt="" class="w-full h-full object-cover" onerror="this.onerror=null;this.src='assets/wall-art-hires.jpg'">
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
        <div class="flex flex-col sm:flex-row gap-3">
          <a id="gwQvCustomizeLink" href="product.php" class="gw-track flex-1 text-center bg-charcoal text-white text-xs uppercase tracking-[.15em] font-medium py-4 px-5 rounded-sm hover:bg-bronze transition-colors" data-ar="تخصيص المقاس والطلب">Customize Size</a>
          <button type="button" id="gwQvAdd" class="gw-track flex-1 border border-charcoal text-charcoal text-xs uppercase tracking-[.15em] font-medium py-4 px-5 rounded-sm hover:bg-charcoal hover:text-white transition-colors" data-ar="أضف للحقيبة">Add to Bag</button>
        </div>
      </div>
    </div>
  </div>

  <div id="gwToast" class="gw-toast" role="status" aria-live="polite"></div>

</main>

<script>
(function(){
  var $=function(s,c){return(c||document).querySelector(s)};
  var $$=function(s,c){return Array.prototype.slice.call((c||document).querySelectorAll(s))};

  var PRODUCTS=<?= json_encode($catalogItems, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
  var maxPriceBound=<?= (int)$maxPriceSlider ?>;
  var initialCartCount=<?= (int)$initialCartCount ?>;

  var ccInit=document.getElementById('cartCnt');
  if(ccInit&&initialCartCount>0){ccInit.textContent=initialCartCount}

  var state={query:'',cat:'all',room:null,color:null,saleOnly:false,newOnly:false,maxPrice:maxPriceBound,sort:'featured',cols:3,sidebarOpen:true};
  var lang=document.documentElement.lang==='ar'?'ar':'en';
  try{if(localStorage.getItem('gw-lang')==='ar'){lang='ar';document.documentElement.lang='ar';document.documentElement.dir='rtl'}}catch(e){}

  try{
    var params=new URLSearchParams(window.location.search);
    if(params.get('q'))state.query=params.get('q');
    if(params.get('category'))state.cat=params.get('category');
    if(params.get('color'))state.color=params.get('color');
    if(params.get('room'))state.room=params.get('room');
  }catch(e){}

  $$('[data-ar]',$('#searchPage')).forEach(function(el){el.setAttribute('data-en',el.innerHTML)});
  $$('[data-ar-ph]',$('#searchPage')).forEach(function(el){el.setAttribute('data-en-ph',el.getAttribute('placeholder'))});

  function isDesktop(){return window.innerWidth>=1024}

  function esc(s){
    var d=document.createElement('div');
    d.textContent=s;
    return d.innerHTML;
  }

  function hl(text,q){
    if(!q)return esc(text);
    var lower=text.toLowerCase();
    var ql=q.toLowerCase();
    var idx=lower.indexOf(ql);
    if(idx===-1)return esc(text);
    var out='';
    var pos=0;
    while(idx!==-1){
      out+=esc(text.slice(pos,idx))+'<mark class="gw-hl">'+esc(text.slice(idx,idx+q.length))+'</mark>';
      pos=idx+q.length;
      idx=lower.indexOf(ql,pos);
    }
    out+=esc(text.slice(pos));
    return out;
  }

  function updateToggleLabel(){
    var ar=lang==='ar';
    var lbl=$('#gwToggleLabel');
    if(!isDesktop()){
      lbl.textContent=ar?'التصفية والترتيب':'Filter & Sort';
    }else{
      lbl.textContent=state.sidebarOpen?(ar?'إخفاء الفلتر والترتيب':'Hide Filter & Sort'):(ar?'إظهار الفلتر والترتيب':'Show Filter & Sort');
    }
  }

  function applyStaticLang(){
    var ar=lang==='ar';
    $$('[data-ar]',$('#searchPage')).forEach(function(el){
      var v=el.getAttribute(ar?'data-ar':'data-en');
      if(v!==null)el.innerHTML=v;
    });
    $$('[data-ar-ph]',$('#searchPage')).forEach(function(el){
      var v=el.getAttribute(ar?'data-ar-ph':'data-en-ph');
      if(v!==null)el.setAttribute('placeholder',v);
    });
    updateToggleLabel();
  }

  function showToast(msg){
    var t=$('#gwToast');
    t.textContent=msg;
    t.classList.add('show');
    clearTimeout(t._tm);
    t._tm=setTimeout(function(){t.classList.remove('show')},2200);
  }

  function addToCart(product){
    var fd=new FormData();
    fd.append('action','add_to_cart');
    fd.append('product_id',product.id);
    fetch(window.location.href,{method:'POST',body:fd})
      .then(function(r){return r.json()})
      .then(function(d){
        if(d&&d.ok){
          var cc=document.getElementById('cartCnt');
          if(cc){
            cc.textContent=d.cart_count;
            cc.animate([{transform:'scale(1)'},{transform:'scale(1.45)'},{transform:'scale(1)'}],{duration:320});
          }
        }
      })
      .catch(function(){});
    var name=lang==='ar'?product.nameAr:product.nameEn;
    showToast(lang==='ar'?'تمت إضافة "'+name+'" إلى الحقيبة':'"'+name+'" added to your bag');
  }

  function matchQuery(p,q){
    if(!q)return true;
    var hay=(p.nameEn+' '+p.nameAr+' '+p.catEn+' '+p.catAr+' '+p.descEn+' '+p.descAr).toLowerCase();
    return hay.indexOf(q.toLowerCase())!==-1;
  }

  function getFiltered(){
    var q=state.query.trim();
    var list=PRODUCTS.filter(function(p){
      if(state.cat!=='all'&&p.cat!==state.cat)return false;
      if(state.room&&p.rooms.indexOf(state.room)===-1)return false;
      if(state.color&&p.color!==state.color)return false;
      if(state.saleOnly&&!p.discount)return false;
      if(state.newOnly&&!p.isNew)return false;
      if(p.price>state.maxPrice)return false;
      if(!matchQuery(p,q))return false;
      return true;
    });

    if(state.sort==='price-asc')list.sort(function(a,b){return a.price-b.price});
    else if(state.sort==='price-desc')list.sort(function(a,b){return b.price-a.price});
    else if(state.sort==='discount')list.sort(function(a,b){return b.discount-a.discount||a.price-b.price});
    else if(state.sort==='newest')list.sort(function(a,b){return(b.isNew?1:0)-(a.isNew?1:0)||b.id-a.id});
    return list;
  }

  function openSearchOverlay(){
    $('#gwSearchWrap').classList.add('active');
    $('#gwOverlay').classList.add('open');
    if(state.query.trim().length>0){
      renderDropdown();
      $('#gwDropdown').classList.add('open');
    }else{
      $('#gwDropdown').classList.remove('open');
    }
  }

  function closeSearchOverlay(){
    $('#gwSearchWrap').classList.remove('active');
    $('#gwOverlay').classList.remove('open');
    $('#gwDropdown').classList.remove('open');
  }

  function renderDropdown(){
    var ar=lang==='ar';
    var q=state.query.trim();
    var unit=ar?'جنيه/م²':'EGP/m²';
    var matches=PRODUCTS.filter(function(p){return matchQuery(p,q)});
    $('#gwDdCount').textContent=matches.length+' '+(ar?'نتيجة':'results');

    if(!matches.length){
      $('#gwDdList').innerHTML='<div class="py-10 px-5 text-center text-sm text-umber">'+(ar?'لا توجد منتجات مطابقة':'No matching murals')+'</div>';
      return;
    }

    $('#gwDdList').innerHTML=matches.slice(0,6).map(function(p){
      var name=ar?p.nameAr:p.nameEn;
      var cat=ar?p.catAr:p.catEn;
      var price=p.oldPrice
        ?'<b class="font-medium text-[#B3261E]">'+p.price+' '+unit+'</b> <s class="text-taupe text-xs ms-1">('+p.oldPrice+')</s>'
        :'<b class="font-medium text-charcoal">'+p.price+' '+unit+'</b>';
      return '<a href="'+p.url+'" class="gw-dd-item">'+
        '<span class="gw-dd-thumb"><img src="'+p.thumb+'" alt="'+esc(name)+'" onerror="this.onerror=null;this.src=\'assets/wall-art-hires.jpg\'"></span>'+
        '<span class="min-w-0 flex-1">'+
          '<span class="gw-track text-[10px] uppercase tracking-[.15em] text-bronze block">'+hl(cat,q)+'</span>'+
          '<span class="block font-serif text-lg text-charcoal truncate">'+hl(name,q)+'</span>'+
          '<span class="block text-xs mt-0.5">'+price+'</span>'+
        '</span>'+
        '<span class="arrow text-taupe text-lg shrink-0">→</span>'+
      '</a>';
    }).join('');
  }

  function countActiveFilters(){
    var n=0;
    if(state.cat!=='all')n++;
    if(state.room)n++;
    if(state.color)n++;
    if(state.saleOnly)n++;
    if(state.newOnly)n++;
    if(state.maxPrice<maxPriceBound)n++;
    return n;
  }

  function updateAccMeta(){
    var sortEl=$('#gwSortList [data-sort="'+state.sort+'"] span');
    $('#gwMetaSort').textContent=state.sort!=='featured'&&sortEl?sortEl.textContent:'';
    var colEl=state.color?$('#gwColorFilter [data-color="'+state.color+'"] .gw-color-name'):null;
    $('#gwMetaColor').textContent=colEl?colEl.textContent:'';
    var roomEl=state.room?$('#gwRoomFilter [data-room="'+state.room+'"] span'):null;
    $('#gwMetaRoom').textContent=roomEl?roomEl.textContent:'';
    var catEl=state.cat!=='all'?$('#gwCatFilter [data-cat="'+state.cat+'"] span'):null;
    $('#gwMetaCat').textContent=catEl?catEl.textContent:'';
  }

  function renderChips(){
    var wrap=$('#gwActiveChips'),ar=lang==='ar',chips=[];
    if(state.query.trim())chips.push({k:'search',lbl:'"'+state.query.trim()+'"'});
    if(state.cat!=='all'){
      var cb=$('#gwCatFilter [data-cat="'+state.cat+'"] span');
      chips.push({k:'cat',lbl:cb?cb.textContent:state.cat});
    }
    if(state.room){
      var rb=$('#gwRoomFilter [data-room="'+state.room+'"] span');
      chips.push({k:'room',lbl:rb?rb.textContent:state.room});
    }
    if(state.color){
      var cl=$('#gwColorFilter [data-color="'+state.color+'"] .gw-color-name');
      chips.push({k:'color',lbl:cl?cl.textContent.trim():state.color});
    }
    if(state.saleOnly)chips.push({k:'sale',lbl:ar?'خصومات الموسم':'Season Offer'});
    if(state.newOnly)chips.push({k:'new',lbl:ar?'وصل حديثاً':'New Arrivals'});
    if(state.maxPrice<maxPriceBound)chips.push({k:'price',lbl:(ar?'حتى ':'Up to ')+state.maxPrice+(ar?' جنيه':' EGP')});

    var badge=$('#gwFilterBadge'),fc=countActiveFilters();
    badge.textContent=fc;
    badge.classList.toggle('hidden',fc===0);
    updateAccMeta();

    if(!chips.length){wrap.innerHTML='';return}
    var html=chips.map(function(c){
      return '<button type="button" class="gw-chip-active" data-rm="'+c.k+'"><span>'+esc(c.lbl)+'</span><span class="text-taupe">×</span></button>';
    }).join('');
    html+='<button type="button" id="gwClearAllChips" class="text-xs text-bronze underline underline-offset-4 ms-1">'+(ar?'مسح الكل':'Clear all')+'</button>';
    wrap.innerHTML=html;

    $$('[data-rm]',wrap).forEach(function(b){
      b.addEventListener('click',function(){
        var k=b.getAttribute('data-rm');
        if(k==='cat')state.cat='all';
        if(k==='room')state.room=null;
        if(k==='color')state.color=null;
        if(k==='sale')state.saleOnly=false;
        if(k==='new')state.newOnly=false;
        if(k==='price')state.maxPrice=maxPriceBound;
        if(k==='search'){state.query='';$('#gwSearchInput').value=''}
        syncControls();render();
      });
    });
    var ca=$('#gwClearAllChips');
    if(ca)ca.addEventListener('click',resetAll);
  }

  function render(){
    var ar=lang==='ar';
    var q=state.query.trim();
    var filtered=getFiltered();
    var grid=$('#gwProductGrid');

    $('#gwClearSearch').classList.toggle('hidden',!q);

    if(q){
      $('#gwResultSummary').innerHTML=ar
        ?'<b class="text-charcoal font-medium">'+filtered.length+'</b> نتيجة لـ "'+esc(q)+'"'
        :'<b class="text-charcoal font-medium">'+filtered.length+'</b> results for "'+esc(q)+'"';
    }else{
      $('#gwResultSummary').innerHTML=ar
        ?'<b class="text-charcoal font-medium">'+filtered.length+'</b> نتيجة'
        :'<b class="text-charcoal font-medium">'+filtered.length+'</b> results';
    }

    grid.className='grid grid-cols-2 '+(state.cols===3?'lg:grid-cols-3':'lg:grid-cols-4')+' gap-x-4 gap-y-10 sm:gap-x-6 sm:gap-y-12';

    if(!filtered.length){
      grid.innerHTML='';
      $('#gwEmptyState').classList.remove('hidden');
      renderChips();
      return;
    }

    $('#gwEmptyState').classList.add('hidden');
    var unit=ar?'جنيه/م²':'EGP/m²';

    grid.innerHTML=filtered.map(function(p,idx){
      var name=ar?p.nameAr:p.nameEn;
      var cat=ar?p.catAr:p.catEn;
      var sw=p.swatches.map(function(c){return '<i style="background:'+c+'"></i>'}).join('');
      var priceHtml=p.oldPrice
        ?'<b class="font-medium text-[#B3261E]">'+p.price+' '+unit+'</b> <s class="text-taupe text-xs ms-1">('+p.oldPrice+')</s>'
        :'<b class="font-medium text-charcoal">'+p.price+' '+unit+'</b>';

      return '<article class="gw-grid-card gw-zoom" style="animation-delay:'+Math.min(idx*35,240)+'ms">'+
        '<div class="relative aspect-[4/5] overflow-hidden bg-cream">'+
          '<a href="'+p.url+'" class="block w-full h-full">'+
            '<img class="gw-ph" loading="lazy" src="'+p.img+'" alt="'+esc(name)+'" onerror="this.onerror=null;this.src=\'assets/wall-art-hires.jpg\'">'+
            '<img class="gw-ph gw-alt" loading="lazy" src="'+p.alt+'" alt="" onerror="this.onerror=null;this.src=\'assets/wall-art-hires.jpg\'">'+
          '</a>'+
          (p.discount?'<span class="gw-badge">'+p.discount+'%</span>':'')+
          (p.isNew?'<span class="gw-new">'+(ar?'جديد':'New')+'</span>':'')+
          '<div class="gw-actions">'+
            '<button type="button" class="gw-act-btn" data-qv="'+p.id+'" aria-label="Quick preview"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg></button>'+
            '<button type="button" class="gw-act-btn" data-add-id="'+p.id+'" aria-label="Add to bag"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><path d="M5 8h14l-1 12H6z"/><path d="M9 8V6a3 3 0 016 0v2"/></svg></button>'+
          '</div>'+
        '</div>'+
        '<a href="'+p.url+'" class="block pt-3.5">'+
          '<span class="gw-track text-[10.5px] uppercase tracking-[.16em] text-bronze">'+hl(cat,q)+'</span>'+
          '<div class="mt-0.5"><span class="font-serif text-xl text-charcoal">'+hl(name,q)+'</span><span class="gw-sw">'+sw+'</span></div>'+
          '<div class="mt-1 text-sm">'+priceHtml+'</div>'+
        '</a>'+
      '</article>';
    }).join('');

    $$('[data-add-id]',grid).forEach(function(b){
      b.addEventListener('click',function(e){
        e.preventDefault();e.stopPropagation();
        var id=Number(b.getAttribute('data-add-id'));
        var prod=PRODUCTS.find(function(x){return x.id===id});
        if(prod)addToCart(prod);
      });
    });

    $$('[data-qv]',grid).forEach(function(b){
      b.addEventListener('click',function(e){
        e.preventDefault();e.stopPropagation();
        var id=Number(b.getAttribute('data-qv'));
        var prod=PRODUCTS.find(function(x){return x.id===id});
        if(prod)openQuickView(prod);
      });
    });

    renderChips();
  }

  var curQvProd=null;
  function openQuickView(p){
    curQvProd=p;
    var ar=lang==='ar',unit=ar?'جنيه/م²':'EGP/m²';
    $('#gwQvImg').src=p.qvImg;
    $('#gwQvImg').alt=ar?p.nameAr:p.nameEn;
    $('#gwQvCat').textContent=ar?p.catAr:p.catEn;
    $('#gwQvTitle').textContent=ar?p.nameAr:p.nameEn;
    $('#gwQvDesc').textContent=ar?p.descAr:p.descEn;
    $('#gwQvCustomizeLink').href=p.url;
    $('#gwQvPrice').innerHTML=p.oldPrice
      ?'<b class="font-medium text-[#B3261E]">'+p.price+' '+unit+'</b> <s class="text-taupe text-base ms-2">('+p.oldPrice+')</s>'
      :'<b class="font-medium text-charcoal">'+p.price+' '+unit+'</b>';
    $('#gwQvSwatches').innerHTML=p.swatches.map(function(c){
      return '<span class="w-6 h-6 rounded-full border border-charcoal/20" style="background:'+c+'"></span>';
    }).join('');
    $('#gwQvModal').classList.add('open');
  }
  function closeQuickView(){$('#gwQvModal').classList.remove('open')}
  $('#gwQvClose').addEventListener('click',closeQuickView);
  $('#gwQvModal').addEventListener('click',function(e){if(e.target===$('#gwQvModal'))closeQuickView()});
  $('#gwQvAdd').addEventListener('click',function(){if(curQvProd){addToCart(curQvProd);closeQuickView()}});

  function syncControls(){
    $('#gwSearchInput').value=state.query;
    $$('#gwSortList [data-sort]').forEach(function(b){b.classList.toggle('on',b.getAttribute('data-sort')===state.sort)});
    $$('#gwCatFilter [data-cat]').forEach(function(b){b.classList.toggle('on',b.getAttribute('data-cat')===state.cat)});
    $$('#gwRoomFilter [data-room]').forEach(function(b){b.classList.toggle('on',b.getAttribute('data-room')===state.room)});
    $$('#gwColorFilter [data-color]').forEach(function(b){b.classList.toggle('on',b.getAttribute('data-color')===state.color)});
    $('#gwFilterSale').checked=state.saleOnly;
    $('#gwFilterNew').checked=state.newOnly;
    $('#gwPriceRange').value=state.maxPrice;
    $('#gwPriceLabel').textContent=state.maxPrice;
  }

  function resetAll(){
    state.query='';state.cat='all';state.room=null;state.color=null;state.saleOnly=false;state.newOnly=false;state.maxPrice=maxPriceBound;state.sort='featured';
    syncControls();render();closeSearchOverlay();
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

  var searchInput=$('#gwSearchInput');
  searchInput.addEventListener('focus',openSearchOverlay);
  searchInput.addEventListener('input',function(e){
    state.query=e.target.value;
    render();
    openSearchOverlay();
  });
  searchInput.addEventListener('keydown',function(e){
    if(e.key==='Enter'){closeSearchOverlay();searchInput.blur()}
  });

  $('#gwClearSearch').addEventListener('click',function(){
    state.query='';
    searchInput.value='';
    render();
    openSearchOverlay();
    searchInput.focus();
  });

  $('#gwOverlay').addEventListener('click',closeSearchOverlay);

  $('#gwToggleFilter').addEventListener('click',function(){
    if(isDesktop()){
      state.sidebarOpen=!state.sidebarOpen;
      $('#gwSidebar').classList.toggle('collapsed',!state.sidebarOpen);
      updateToggleLabel();
    }else{
      openMobileSheet();
    }
  });
  $('#gwSheetClose').addEventListener('click',closeMobileSheet);
  $('#gwSheetBg').addEventListener('click',closeMobileSheet);
  $('#gwMobileApply').addEventListener('click',closeMobileSheet);
  $('#gwMobileReset').addEventListener('click',resetAll);
  $('#gwDesktopReset').addEventListener('click',resetAll);
  $('#gwEmptyReset').addEventListener('click',resetAll);

  $$('[data-acc]').forEach(function(btn){
    btn.addEventListener('click',function(){
      btn.closest('.gw-acc-item').classList.toggle('open');
    });
  });

  $$('#gwSortList [data-sort]').forEach(function(b){
    b.addEventListener('click',function(){
      state.sort=b.getAttribute('data-sort');
      syncControls();render();
    });
  });

  $$('#gwCatFilter [data-cat]').forEach(function(b){
    b.addEventListener('click',function(){
      state.cat=b.getAttribute('data-cat');
      syncControls();render();
    });
  });

  $$('#gwRoomFilter [data-room]').forEach(function(b){
    b.addEventListener('click',function(){
      var r=b.getAttribute('data-room');
      state.room=state.room===r?null:r;
      syncControls();render();
    });
  });

  $$('#gwColorFilter [data-color]').forEach(function(b){
    b.addEventListener('click',function(){
      var c=b.getAttribute('data-color');
      state.color=state.color===c?null:c;
      syncControls();render();
    });
  });

  $('#gwFilterSale').addEventListener('change',function(e){state.saleOnly=e.target.checked;render()});
  $('#gwFilterNew').addEventListener('change',function(e){state.newOnly=e.target.checked;render()});
  $('#gwPriceRange').addEventListener('input',function(e){
    state.maxPrice=Number(e.target.value);
    $('#gwPriceLabel').textContent=state.maxPrice;
    render();
  });

  $$('.gw-view-btn').forEach(function(b){
    b.addEventListener('click',function(){
      $$('.gw-view-btn').forEach(function(x){x.classList.remove('on')});
      b.classList.add('on');
      state.cols=Number(b.getAttribute('data-cols'));
      render();
    });
  });

  window.addEventListener('resize',function(){
    if(isDesktop())closeMobileSheet();
    updateToggleLabel();
  });

  document.addEventListener('keydown',function(e){
    if(e.key==='Escape'){closeSearchOverlay();closeMobileSheet();closeQuickView()}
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
</body>
</html>