<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/offer_service.php';

function imgUrl(string $src, int $w = 1200): string {
    return gwImgUrl($src, $w);
}

function vidUrl(string $src): string {
    return gwVidUrl($src);
}

$sessionId = session_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = (string)$_POST['action'];

    if ($action === 'toggle_favorite') {
        $pid = (int)($_POST['product_id'] ?? 0);
        if ($pid <= 0) {
            echo json_encode(['ok' => false]);
            exit;
        }
        $chk = $pdo->prepare('SELECT id FROM favorites WHERE session_id = ? AND product_id = ?');
        $chk->execute([$sessionId, $pid]);
        if ($chk->fetch()) {
            $del = $pdo->prepare('DELETE FROM favorites WHERE session_id = ? AND product_id = ?');
            $del->execute([$sessionId, $pid]);
            echo json_encode(['ok' => true, 'saved' => false]);
        } else {
            $ins = $pdo->prepare('INSERT INTO favorites (session_id, product_id) VALUES (?, ?)');
            $ins->execute([$sessionId, $pid]);
            echo json_encode(['ok' => true, 'saved' => true]);
        }
        exit;
    }

    if ($action === 'add_to_cart') {
        $pid = (int)($_POST['product_id'] ?? 0);
        $cid = (int)($_POST['colorway_id'] ?? 0) ?: null;
        $mid = (int)($_POST['material_id'] ?? 0) ?: null;
        $w = max(50, min(1500, (int)($_POST['width_cm'] ?? 350)));
        $h = max(50, min(800, (int)($_POST['height_cm'] ?? 260)));
        $margin = !empty($_POST['safety_margin']) ? 1 : 0;
        $install = !empty($_POST['include_install']) ? 1 : 0;

        $pStmt = $pdo->prepare('SELECT id, category_id, sku, base_price FROM products WHERE id = ? AND is_active = 1');
        $pStmt->execute([$pid]);
        $prod = $pStmt->fetch();
        if (!$prod) {
            echo json_encode(['ok' => false]);
            exit;
        }

        if (!$cid) {
            $cwFirst = $pdo->prepare('SELECT id FROM product_colorways WHERE product_id = ? ORDER BY sort_order ASC, id ASC LIMIT 1');
            $cwFirst->execute([$pid]);
            $cid = $cwFirst->fetchColumn() ?: null;
        }

        $unitPrice = (float)$prod['base_price'];
        if ($mid) {
            $mStmt = $pdo->prepare('SELECT price_per_m2 FROM materials WHERE id = ?');
            $mStmt->execute([$mid]);
            $matRow = $mStmt->fetch();
            if ($matRow) {
                $unitPrice = (float)$matRow['price_per_m2'];
            }
        } else {
            $mFirst = $pdo->query('SELECT id, price_per_m2 FROM materials ORDER BY sort_order ASC, id ASC LIMIT 1')->fetch();
            if ($mFirst) {
                $mid = (int)$mFirst['id'];
                $unitPrice = (float)$mFirst['price_per_m2'];
            }
        }

        $netArea = ($w * $h) / 10000;
        $billArea = $margin ? $netArea * 1.1 : $netArea;
        $offerEval = gwOfferEvaluateWallItem(
            $pdo,
            (int)$prod['id'],
            (int)($prod['category_id'] ?? 0),
            (string)($prod['sku'] ?? ''),
            $unitPrice,
            $billArea,
            1
        );
        $installCost = $install ? round($billArea * 120.0, 2) : 0.0;
        $totalPrice = round($offerEval['final_subtotal'] + $installCost, 2);

        $ins = $pdo->prepare('INSERT INTO cart_items (session_id, product_id, colorway_id, material_id, width_cm, height_cm, safety_margin, include_install, quantity, unit_price, total_price) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?)');
        $ins->execute([$sessionId, $pid, $cid, $mid, $w, $h, $margin, $install, $unitPrice, $totalPrice]);

        $cntStmt = $pdo->prepare('SELECT COALESCE(SUM(quantity), 0) FROM cart_items WHERE session_id = ?');
        $cntStmt->execute([$sessionId]);
        $cartCount = (int)$cntStmt->fetchColumn();

        echo json_encode([
            'ok'             => true,
            'cart_count'     => $cartCount,
            'offer_discount' => $offerEval['discount_amount'],
            'applied_offer'  => $offerEval['applied_offer'],
        ]);
        exit;
    }

    echo json_encode(['ok' => false]);
    exit;
}

$slug = trim((string)($_GET['slug'] ?? ''));
$idParam = (int)($_GET['id'] ?? 0);

if ($slug !== '') {
    $stmt = $pdo->prepare('SELECT p.*, c.name_en AS cat_en, c.name_ar AS cat_ar, c.slug AS cat_slug FROM products p JOIN categories c ON c.id = p.category_id WHERE p.slug = ? AND p.is_active = 1 LIMIT 1');
    $stmt->execute([$slug]);
} elseif ($idParam > 0) {
    $stmt = $pdo->prepare('SELECT p.*, c.name_en AS cat_en, c.name_ar AS cat_ar, c.slug AS cat_slug FROM products p JOIN categories c ON c.id = p.category_id WHERE p.id = ? AND p.is_active = 1 LIMIT 1');
    $stmt->execute([$idParam]);
} else {
    $stmt = $pdo->query('SELECT p.*, c.name_en AS cat_en, c.name_ar AS cat_ar, c.slug AS cat_slug FROM products p JOIN categories c ON c.id = p.category_id WHERE p.is_active = 1 ORDER BY p.id ASC LIMIT 1');
}

$product = $stmt->fetch();
if (!$product) {
    require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/offer_service.php';
    gwRenderErrorPage(404, 'This mural design could not be found.', 'The wallpaper you are looking for may be unavailable or moved. Explore our curated collections below.');
}

$pid = (int)$product['id'];

$mediaStmt = $pdo->prepare('SELECT * FROM product_media WHERE product_id = ? ORDER BY sort_order ASC, id ASC');
$mediaStmt->execute([$pid]);
$mediaList = $mediaStmt->fetchAll();

$cwStmt = $pdo->prepare('SELECT * FROM product_colorways WHERE product_id = ? ORDER BY sort_order ASC, id ASC');
$cwStmt->execute([$pid]);
$colorways = $cwStmt->fetchAll();

$materials = $pdo->query('SELECT * FROM materials ORDER BY sort_order ASC, id ASC')->fetchAll();

$specStmt = $pdo->prepare('SELECT * FROM product_specs WHERE product_id = ? ORDER BY sort_order ASC, id ASC');
$specStmt->execute([$pid]);
$specs = $specStmt->fetchAll();

$reelStmt = $pdo->prepare('SELECT * FROM product_reels WHERE product_id = ? ORDER BY sort_order ASC, id ASC');
$reelStmt->execute([$pid]);
$reels = $reelStmt->fetchAll();

$baStmt = $pdo->prepare('SELECT * FROM product_before_after WHERE product_id = ? ORDER BY sort_order ASC, id ASC');
$baStmt->execute([$pid]);
$beforeAfter = $baStmt->fetchAll();

$relStmt = $pdo->prepare('SELECT p.*, (SELECT m.src FROM product_media m WHERE m.product_id = p.id AND m.media_type = "img" ORDER BY m.sort_order ASC LIMIT 1) AS main_img FROM products p WHERE p.id != ? AND p.is_active = 1 ORDER BY (p.category_id = ?) DESC, p.id ASC LIMIT 4');
$relStmt->execute([$pid, (int)$product['category_id']]);
$related = $relStmt->fetchAll();

$relSwatches = [];
if ($related) {
    $relIds = array_map(static fn($r) => (int)$r['id'], $related);
    $inClause = implode(',', array_fill(0, count($relIds), '?'));
    $swStmt = $pdo->prepare("SELECT product_id, swatch_hex FROM product_colorways WHERE product_id IN ($inClause) ORDER BY sort_order ASC");
    $swStmt->execute($relIds);
    foreach ($swStmt->fetchAll() as $swRow) {
        $relSwatches[(int)$swRow['product_id']][] = $swRow['swatch_hex'];
    }
}

require_once __DIR__ . '/../includes/wishlist_service.php';
$isFavorite = in_array($pid, gwGetWishlistProductIds($pdo), true);

$cntStmt = $pdo->prepare('SELECT COALESCE(SUM(quantity), 0) FROM cart_items WHERE session_id = ?');
$cntStmt->execute([$sessionId]);
$initialCartCount = (int)$cntStmt->fetchColumn();
$productOffers = gwOfferGetActiveOffersForProduct($pdo, $pid, (int)$product['category_id'], (string)($product['sku'] ?? ''));

$mainImgSrc = $mediaList ? $mediaList[0]['src'] : ($colorways[0]['image_src'] ?? ($product['detail_img'] ?? ''));
$firstVidSrc = '';
foreach ($mediaList as $m) {
    if ($m['media_type'] === 'vid') {
        $firstVidSrc = vidUrl((string)$m['src']);
        break;
    }
}

$defaultMat = $materials[0] ?? [
    'id' => 1,
    'name_en' => 'Non-woven',
    'name_ar' => 'نان وفن',
    'price_per_m2' => $product['base_price'],
    'old_price_per_m2' => $product['old_price'] ?: $product['base_price']
];
$reqMatCode = strtolower(trim((string)($_GET['material'] ?? '')));
if ($reqMatCode !== '' && $materials) {
    foreach ($materials as $mItem) {
        if (strtolower((string)($mItem['code'] ?? '')) === $reqMatCode) {
            $defaultMat = $mItem;
            break;
        }
    }
}

$defaultCw = $colorways[0] ?? null;
$hasStory = trim((string)($product['story_title_en'] ?? '')) !== ''
    || trim((string)($product['story_title_ar'] ?? '')) !== ''
    || trim((string)($product['story_desc_en'] ?? '')) !== ''
    || trim((string)($product['story_desc_ar'] ?? '')) !== '';
?>
<!doctype html>
<html lang="en" dir="ltr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e((string)$product['name_en']) ?> — Gray Walls Custom 3D Wallpaper</title>
<meta name="description" content="<?= e((string)($product['short_desc_en'] ?? '')) ?>">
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
html{scroll-behavior:smooth;scroll-padding-top:90px}
html,body{overflow-x:clip;max-width:100%;background:#FFFFFF}
body{line-height:1.7;color:#1E1E1C}
[dir="rtl"] body{line-height:1.9}
[dir="rtl"] [class*="tracking-"],[dir="rtl"] .eyebrow{letter-spacing:0!important;text-transform:none!important}
[dir="rtl"] .arrow{display:inline-block;transform:scaleX(-1)}
:focus-visible{outline:2px solid #765338;outline-offset:3px}
img{display:block;max-width:100%}
main>section{overflow-x:clip;position:relative;isolation:isolate}
.ph{width:100%;height:100%;object-fit:cover;background:#EFECE6;transition:transform 1s ease-out}
.zoom:hover .ph{transform:scale(1.05)}
.eyebrow{font-size:12px;letter-spacing:.24em;text-transform:uppercase;color:#765338;margin-bottom:12px}
.badge{position:absolute;top:0;inset-inline-end:8%;width:70px;height:104px;background:#1E1E1C;color:#FFFFFF;font-family:'TM Serif',Georgia,serif;font-size:22px;display:flex;align-items:center;justify-content:center;padding-bottom:16px;border-radius:0 0 999px 999px;z-index:2}
.badge.sm{width:52px;height:78px;font-size:17px;padding-bottom:12px;inset-inline-end:9%}
.addc{position:absolute;bottom:14px;inset-inline-end:14px;width:46px;height:46px;border-radius:50%;background:#FFFFFF;display:flex;align-items:center;justify-content:center;border:1px solid #E8E5DF;z-index:2;transition:transform .3s,background .2s,color .2s,border-color .2s,opacity .3s}
.addc:hover{background:#1E1E1C;color:#FFFFFF;border-color:#1E1E1C;transform:scale(1.08)}
.addc svg{width:20px;height:20px}
@media (hover:hover){.addc{opacity:0;transform:translateY(10px)}.zoom:hover .addc{opacity:1;transform:none}}
.alt{position:absolute;inset:0;opacity:0;transition:opacity .6s}
.zoom:hover .alt{opacity:1}
.sw{display:inline-flex;gap:5px;margin-inline-start:8px;vertical-align:middle}
.sw i{width:11px;height:11px;border-radius:50%;border:1px solid rgba(0,0,0,.2)}
.reveal{opacity:0;transform:translateY(24px);transition:opacity .85s cubic-bezier(.2,.7,.2,1),transform .85s cubic-bezier(.2,.7,.2,1);transition-delay:calc(var(--i,0)*85ms)}
.reveal.in{opacity:1;transform:none}
.fab{width:54px;height:54px;border-radius:50%;display:flex;align-items:center;justify-content:center;transition:transform .3s}
.fab:hover{transform:scale(1.08)}
.fab svg{width:24px;height:24px}
#floatCta.show{opacity:1;pointer-events:auto;transform:none}

.pg-main{position:relative;aspect-ratio:4/5;overflow:hidden;border-radius:14px;background:#F3F0EA;cursor:zoom-in}
.pg-main img,.pg-main video{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;transition:opacity .35s ease,transform .5s ease}
.pg-main:hover img.pg-img{transform:scale(1.04)}
.pg-thumb{position:relative;aspect-ratio:1/1;border-radius:10px;overflow:hidden;border:2px solid transparent;cursor:pointer;background:#F3F0EA;transition:all .25s;padding:0}
.pg-thumb img{width:100%;height:100%;object-fit:cover;transition:transform .4s}
.pg-thumb:hover img{transform:scale(1.08)}
.pg-thumb.on{border-color:#1E1E1C}
.pg-thumb .vbadge{position:absolute;inset:0;background:rgba(30,30,28,.35);display:flex;align-items:center;justify-content:center;color:#FFFFFF}

.cw-btn{width:54px;height:54px;border-radius:50%;padding:3px;border:1.5px solid transparent;background:transparent;cursor:pointer;transition:border-color .22s,transform .22s;display:inline-flex;align-items:center;justify-content:center}
.cw-btn img{width:100%;height:100%;border-radius:50%;object-fit:cover}
.cw-btn:hover{border-color:#B7B2A6}
.cw-btn.on{border-color:#1E1E1C;transform:scale(1.04)}

.fav-btn{width:40px;height:40px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;color:#1E1E1C;transition:background .2s,color .2s;cursor:pointer}
.fav-btn:hover{background:#F7F5F0}
.fav-btn.on svg,.fav-btn.is-saved svg{fill:#765338;stroke:#765338}
.fav-btn.is-loading{opacity:.5;pointer-events:none}

.dim-box{display:flex;align-items:center;border:1px solid #1E1E1C;border-radius:8px;padding:0 14px;height:52px;background:#FFFFFF;transition:border-color .2s}
.dim-box:focus-within{border-color:#765338}
.dim-box input{width:100%;min-width:0;border:0;outline:none;background:transparent;font-size:17px;font-weight:500;color:#1E1E1C}
.dim-box span{font-size:13px;color:#6A5F4E;margin-inline-start:8px;flex:none}

.preset-btn{padding:5px 11px;border-radius:99px;border:1px solid #E5E2DC;background:#FFFFFF;font-size:11px;font-weight:500;color:#6A5F4E;transition:all .2s;cursor:pointer}
.preset-btn:hover,.preset-btn.on{background:#1E1E1C;color:#FFFFFF;border-color:#1E1E1C}

.mat-pill{border:1px solid #E5E2DC;border-radius:8px;padding:11px 13px;text-align:start;background:#FFFFFF;cursor:pointer;transition:border-color .2s,background .2s}
.mat-pill:hover{border-color:#B7B2A6}
.mat-pill.on{border-color:#1E1E1C;background:#F7F5F0}

.sw-toggle{position:relative;width:38px;height:20px;flex:none}
.sw-toggle input{opacity:0;width:0;height:0}
.sw-slider{position:absolute;inset:0;background:#E2DFD9;border-radius:99px;transition:.22s;cursor:pointer}
.sw-slider:before{content:"";position:absolute;width:14px;height:14px;left:3px;top:3px;background:#FFFFFF;border-radius:50%;transition:.22s}
.sw-toggle input:checked+.sw-slider{background:#1E1E1C}
.sw-toggle input:checked+.sw-slider:before{transform:translateX(18px)}

.cta-dark{display:inline-flex;align-items:center;justify-content:center;gap:10px;width:100%;height:52px;background:#1E1E1C;color:#FFFFFF;font-size:12px;letter-spacing:.16em;text-transform:uppercase;font-weight:500;border-radius:6px;transition:background .22s;cursor:pointer}
.cta-dark:hover{background:#765338}
[dir="rtl"] .cta-dark{letter-spacing:0;text-transform:none}

.dnav-btn{display:flex;align-items:center;justify-content:space-between;width:100%;padding:18px 0;border-bottom:1px solid #E8E5DF;text-align:start;color:#8A8479;transition:color .22s,border-color .22s,padding .22s;cursor:pointer;background:transparent}
.dnav-btn:first-child{border-top:1px solid #E8E5DF}
.dnav-btn:hover{color:#1E1E1C}
.dnav-btn.on{color:#1E1E1C;border-bottom-color:#1E1E1C}
.dnav-btn .dnum{font-size:11px;letter-spacing:.18em;color:#B7B2A6;transition:color .22s;margin-inline-end:14px}
.dnav-btn.on .dnum{color:#765338;font-weight:500}
.dnav-btn .darr{opacity:0;transform:translateX(-6px);transition:all .25s}
[dir="rtl"] .dnav-btn .darr{transform:translateX(6px)}
.dnav-btn.on .darr{opacity:1;transform:none}
.tab-panel{display:none}
.tab-panel.on{display:block;animation:fadeUp .38s cubic-bezier(.2,.7,.2,1)}
@keyframes fadeUp{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:none}}

.reel-track{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:20px}
@media (max-width:1023px){
  .reel-track{display:flex;gap:14px;overflow-x:auto;scroll-snap-type:x mandatory;padding-bottom:8px;scrollbar-width:none}
  .reel-track::-webkit-scrollbar{display:none}
  .reel-card{flex:0 0 74vw;max-width:300px;scroll-snap-align:start}
}
.reel-media{position:relative;aspect-ratio:9/16;overflow:hidden;border-radius:14px;background:#1E1E1C;cursor:pointer}
.reel-media img,.reel-media video{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;transition:transform .7s cubic-bezier(.2,.7,.2,1),opacity .4s ease}
.reel-media:hover img{transform:scale(1.04)}
.reel-media video{opacity:0;z-index:1}
.reel-card.vis .reel-media video{opacity:1}
.reel-grad{position:absolute;inset:0;z-index:2;background:linear-gradient(180deg,rgba(30,30,28,.32) 0%,transparent 28%,transparent 58%,rgba(30,30,28,.82) 100%);pointer-events:none}
.reel-top{position:absolute;top:14px;inset-inline:14px;z-index:3;display:flex;align-items:center;justify-content:space-between;pointer-events:none}
.reel-tag{font-size:10px;letter-spacing:.14em;text-transform:uppercase;color:#FFFFFF;background:rgba(30,30,28,.45);backdrop-filter:blur(8px);padding:5px 10px;border-radius:99px}
.reel-dur{font-size:11px;color:rgba(255,255,255,.9);font-variant-numeric:tabular-nums}
.reel-play{position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);z-index:3;width:54px;height:54px;border-radius:50%;background:rgba(255,255,255,.92);color:#1E1E1C;display:flex;align-items:center;justify-content:center;transition:transform .25s,background .22s,color .22s,opacity .25s}
.reel-media:hover .reel-play{background:#FFFFFF;transform:translate(-50%,-50%) scale(1.08)}
.reel-card.pl .reel-play{opacity:0;pointer-events:none}
.reel-card.pl .reel-media:hover .reel-play{opacity:1;background:rgba(30,30,28,.65);color:#FFFFFF}
.reel-play .i-pause{display:none}
.reel-card.pl .reel-play .i-pause{display:block}
.reel-card.pl .reel-play .i-play{display:none}
.reel-bot{position:absolute;bottom:0;inset-inline:0;z-index:3;padding:18px 16px;color:#FFFFFF;pointer-events:none}
.reel-prog{position:absolute;bottom:0;inset-inline:0;height:2px;background:rgba(255,255,255,.22);z-index:4}
.reel-prog i{display:block;height:100%;width:0;background:#C19A6B;transition:width .15s linear}

.ba{position:relative;overflow:hidden;aspect-ratio:16/10;user-select:none;background:#EFECE6;border-radius:14px;touch-action:pan-y}
.ba img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}
.ba-b{position:absolute;inset:0;clip-path:inset(0 50% 0 0)}
.ba-b img{filter:grayscale(.85) brightness(1.08) contrast(.85)}
.ba-h{position:absolute;top:0;bottom:0;left:50%;width:2px;background:#FFFFFF;z-index:3;pointer-events:none}
.ba-h:after{content:"\2194";position:absolute;top:50%;left:50%;width:48px;height:48px;margin:-24px;border-radius:50%;background:#FFFFFF;color:#1E1E1C;display:flex;align-items:center;justify-content:center;font-size:20px}
.ba input{position:absolute;inset:0;width:100%;height:100%;opacity:0;cursor:ew-resize;z-index:4;margin:0}
.ba .lb{position:absolute;top:16px;z-index:3;background:rgba(30,30,28,.75);color:#FFFFFF;font-size:11px;letter-spacing:.14em;text-transform:uppercase;padding:6px 14px;border-radius:99px;pointer-events:none;backdrop-filter:blur(6px)}

#lightbox{position:fixed;inset:0;z-index:95;background:rgba(20,19,18,.94);display:none;align-items:center;justify-content:center;padding:24px}
#lightbox.open{display:flex}
#lightbox img{max-height:88vh;max-width:92vw;border-radius:8px;object-fit:contain}

.toast{position:fixed;bottom:24px;left:50%;transform:translateX(-50%) translateY(20px);background:#1E1E1C;color:#FFFFFF;padding:13px 24px;border-radius:99px;font-size:13px;z-index:90;opacity:0;pointer-events:none;transition:all .35s}
.toast.show{opacity:1;transform:translateX(-50%) translateY(0)}
</style>
<?php require_once __DIR__ . "/../includes/tracking/Tracking.php"; GrayWallsTracking::init($pdo); echo GrayWallsTracking::renderHeadScripts("../"); ?>
</head>
<body class="bg-white text-charcoal font-sans antialiased">
<?php echo GrayWallsTracking::renderBodyNoScript(); require __DIR__ . "/../includes/navbar.php"; ?>
<div id="sp" style="position:fixed;top:0;inset-inline:0;height:3px;background:#C19A6B;transform:scaleX(0);transform-origin:left;z-index:90;pointer-events:none"></div>

<main id="top" class="bg-white">

<section class="pt-8 pb-16 px-5 max-w-[1400px] mx-auto">
  <nav class="flex flex-wrap items-center gap-2 text-xs text-taupe mb-8" aria-label="Breadcrumb">
    <a href="../index.php" class="hover:text-charcoal transition-colors" data-ar="الرئيسية">Home</a>
    <span>/</span>
    <a href="products.php?category=<?= e((string)$product['cat_slug']) ?>" class="hover:text-charcoal transition-colors" data-ar="<?= e((string)$product['cat_ar']) ?>"><?= e((string)$product['cat_en']) ?></a>
    <span>/</span>
    <span class="text-charcoal font-medium" data-ar="<?= e((string)$product['name_ar']) ?>"><?= e((string)$product['name_en']) ?></span>
  </nav>

  <div class="grid lg:grid-cols-12 gap-10 lg:gap-14 items-start">
    <div class="lg:col-span-6 lg:sticky lg:top-24">
      <div class="pg-main" id="pgMain">
        <?php if ((int)($product['discount_pct'] ?? 0) > 0): ?>
          <span class="badge sm"><?= (int)$product['discount_pct'] ?>%</span>
        <?php endif; ?>
        <img id="pgImg" class="pg-img" src="<?= e(imgUrl((string)$mainImgSrc, 1400)) ?>" loading="eager" alt="<?= e((string)$product['name_en']) ?>" onerror="this.onerror=null;this.src='assets/wall-art-hires.jpg'">
        <video id="pgVid" class="hidden" muted loop playsinline controls preload="metadata"><?php if ($firstVidSrc !== ''): ?><source src="<?= e($firstVidSrc) ?>" type="video/mp4"><?php endif; ?></video>
        <button id="zoomBtn" type="button" class="absolute bottom-4 end-4 z-10 bg-white/90 text-charcoal w-11 h-11 rounded-full flex items-center justify-center border border-linen hover:bg-charcoal hover:text-white transition-colors" aria-label="Zoom image">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4M11 8v6M8 11h6"/></svg>
        </button>
      </div>

      <?php if ($mediaList): ?>
      <div class="grid grid-cols-5 gap-2.5 mt-3.5" id="pgThumbs">
        <?php foreach ($mediaList as $idx => $m): ?>
          <?php if ($m['media_type'] === 'vid'): ?>
            <button type="button" class="pg-thumb<?= $idx === 0 ? ' on' : '' ?>" data-type="vid" data-src="<?= e(vidUrl((string)$m['src'])) ?>">
              <img src="<?= e(imgUrl((string)($m['poster'] ?: $mainImgSrc), 300)) ?>" loading="lazy" alt="<?= e((string)($m['alt_en'] ?? '')) ?>" onerror="this.onerror=null;this.src='assets/wall-art-hires.jpg'">
              <span class="vbadge"><svg width="22" height="22" viewBox="0 0 24 24" fill="currentColor"><path d="M7 4.5v15l13-7.5z"/></svg></span>
            </button>
          <?php else: ?>
            <button type="button" class="pg-thumb<?= $idx === 0 ? ' on' : '' ?>" data-type="img" data-url="<?= e(imgUrl((string)$m['src'], 1400)) ?>">
              <img src="<?= e(imgUrl((string)$m['src'], 300)) ?>" loading="lazy" alt="<?= e((string)($m['alt_en'] ?? '')) ?>" onerror="this.onerror=null;this.src='assets/wall-art-hires.jpg'">
            </button>
          <?php endif; ?>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>

    <div class="lg:col-span-6">
      <div class="flex items-start justify-between gap-4">
        <div>
          <?php if (!empty($product['sku'])): ?>
            <span class="text-xs text-taupe tracking-[.12em] uppercase block"><?= e((string)$product['sku']) ?></span>
          <?php endif; ?>
          <h1 class="font-serif font-medium text-[clamp(32px,4vw,46px)] leading-[1.08] mt-1 text-charcoal" data-ar="<?= e((string)$product['name_ar']) ?>"><?= e((string)$product['name_en']) ?></h1>
        </div>
        <button id="favBtn" type="button" data-wish-id="<?= (int)$product['id'] ?>" aria-pressed="<?= $isFavorite ? 'true' : 'false' ?>" class="fav-btn shrink-0 mt-1<?= $isFavorite ? ' on is-saved' : '' ?>" aria-label="<?= $isFavorite ? 'Remove from wishlist' : 'Add to wishlist' ?>">
          <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"><path d="M12 3l2.8 5.7 6.2.9-4.5 4.4 1.1 6.2L12 17.3 6.4 20.2l1.1-6.2L3 9.6l6.2-.9z"/></svg>
        </button>
      </div>

      <?php if (!empty($product['short_desc_en']) || !empty($product['short_desc_ar'])): ?>
        <p class="mt-2.5 text-sm text-umber leading-relaxed max-w-xl" data-ar="<?= e((string)($product['short_desc_ar'] ?? '')) ?>"><?= e((string)($product['short_desc_en'] ?? '')) ?></p>
      <?php endif; ?>

      <?php if ($colorways): ?>
      <div class="mt-5">
        <div class="flex items-center gap-2 text-sm mb-2.5">
          <span class="text-charcoal font-medium" data-ar="الألوان المتاحة">Colorways</span>
          <span class="text-taupe">·</span>
          <span class="text-umber" id="toneLabel" data-ar="<?= e((string)($defaultCw['name_ar'] ?? '')) ?>"><?= e((string)($defaultCw['name_en'] ?? '')) ?></span>
        </div>
        <div class="flex items-center gap-3" id="toneOpts">
          <?php foreach ($colorways as $idx => $cw): ?>
            <button type="button" class="cw-btn<?= $idx === 0 ? ' on' : '' ?>" data-id="<?= (int)$cw['id'] ?>" data-en="<?= e((string)$cw['name_en']) ?>" data-ar="<?= e((string)$cw['name_ar']) ?>" data-url="<?= e(imgUrl((string)$cw['image_src'], 1400)) ?>" aria-label="<?= e((string)$cw['name_en']) ?>">
              <img src="<?= e(imgUrl((string)$cw['image_src'], 160)) ?>" loading="lazy" alt="<?= e((string)$cw['name_en']) ?>" onerror="this.onerror=null;this.src='assets/wall-art-hires.jpg'">
            </button>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>

      <div class="mt-5 pb-6 border-b border-linen flex flex-wrap items-baseline gap-2.5">
        <span class="text-sm text-umber" data-ar="ابتداءً من">From</span>
        <b class="text-xl font-medium text-[#B3261E]"><span id="unitPrice"><?= (int)$defaultMat['price_per_m2'] ?></span> <span class="text-sm" data-ar="جنيه">EGP</span></b>
        <?php if (!empty($defaultMat['old_price_per_m2'])): ?>
          <s class="text-base text-taupe" id="unitOld"><?= (int)$defaultMat['old_price_per_m2'] ?></s>
        <?php endif; ?>
        <?php if ((int)($product['discount_pct'] ?? 0) > 0): ?>
          <span class="text-sm font-medium text-[#B3261E]">-<?= (int)$product['discount_pct'] ?>%</span>
        <?php endif; ?>
        <span class="text-xs text-taupe" data-ar="(للمتر المربع)">(per m²)</span>
      </div>

      <?php if (!empty($productOffers)): ?>
      <div class="mt-4 p-4 rounded-xl bg-[#FAF8F4] border border-linen space-y-2" id="productOffersBox">
        <p class="text-[10px] uppercase tracking-[.18em] font-semibold text-bronze" data-ar="العروض النشطة على هذا التصميم">Active Offers on This Mural</p>
        <div class="space-y-1.5">
          <?php foreach ($productOffers as $po): ?>
          <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
            <div class="flex items-center gap-2 min-w-0">
              <span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-charcoal text-cream text-[10px] font-semibold shrink-0" data-ar="<?= e($po['badge']['short_ar']) ?>"><?= e($po['badge']['short_en']) ?></span>
              <span class="font-medium text-charcoal truncate"><?= e($po['name']) ?></span>
            </div>
            <?php if (!empty($po['badge']['condition_en'])): ?>
              <span class="text-[11px] font-medium text-bronze" data-ar="<?= e($po['badge']['condition_ar']) ?>"><?= e($po['badge']['condition_en']) ?></span>
            <?php endif; ?>
          </div>
          <?php if (!empty($po['description'])): ?>
            <p class="text-[11px] text-umber leading-relaxed"><?= e($po['description']) ?></p>
          <?php endif; ?>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>

      <div class="mt-6">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
          <h2 class="font-serif text-2xl font-medium tracking-[.03em] text-charcoal" data-ar="أدخل مقاس الجدار">ENTER WALL SIZE</h2>
          <div class="flex items-center gap-1.5" id="sizePresets" dir="ltr">
            <button type="button" class="preset-btn" data-w="300" data-h="260">300×260</button>
            <button type="button" class="preset-btn on" data-w="350" data-h="260">350×260</button>
            <button type="button" class="preset-btn" data-w="450" data-h="280">450×280</button>
          </div>
        </div>

        <div class="grid grid-cols-[1fr_auto_1fr] items-end gap-3">
          <div>
            <label for="pW" class="block text-sm text-charcoal mb-1.5" data-ar="العرض">Width</label>
            <div class="dim-box" dir="ltr">
              <input id="pW" type="number" min="50" max="1500" value="350">
              <span>cm</span>
            </div>
          </div>
          <span class="pb-3.5 text-taupe text-lg select-none">×</span>
          <div>
            <label for="pH" class="block text-sm text-charcoal mb-1.5" data-ar="الارتفاع">Height</label>
            <div class="dim-box" dir="ltr">
              <input id="pH" type="number" min="50" max="800" value="260">
              <span>cm</span>
            </div>
          </div>
        </div>

        <p class="mt-3 text-xs text-umber leading-relaxed">
          <span data-ar="يُفضل إضافة ١٠ سم للعرض والارتفاع لمرونة التركيب على الجدران غير المستوية.">Please make sure to add 10 cm to both the width and height to have some flexibility during installation.</span>
          <a href="#product-details" class="underline underline-offset-2 text-charcoal ms-1" data-ar="طريقة القياس">How to Measure</a>
        </p>

        <?php if ($materials): ?>
        <div class="mt-5 pt-5 border-t border-linen">
          <span class="block text-xs font-medium text-charcoal mb-2.5" data-ar="اختار الخامة">Select Material</span>
          <div class="grid grid-cols-2 gap-2.5" id="matOpts">
            <?php foreach ($materials as $idx => $mat): ?>
              <button type="button" class="mat-pill<?= $idx === 0 ? ' on' : '' ?>" data-id="<?= (int)$mat['id'] ?>" data-price="<?= (int)$mat['price_per_m2'] ?>" data-old="<?= (int)$mat['old_price_per_m2'] ?>" data-en="<?= e((string)$mat['name_en']) ?>" data-ar="<?= e((string)$mat['name_ar']) ?>">
                <b class="block text-sm font-medium text-charcoal" data-ar="<?= e((string)$mat['name_ar']) ?>"><?= e((string)$mat['name_en']) ?></b>
                <span class="text-xs text-umber"><?= (int)$mat['price_per_m2'] ?> <span data-ar="جنيه/م²">EGP/m²</span></span>
              </button>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endif; ?>

        <div class="mt-4 pt-4 border-t border-linen flex flex-wrap items-center justify-between gap-3 text-xs">
          <label class="inline-flex items-center gap-2.5 cursor-pointer">
            <span class="sw-toggle"><input id="pInstall" type="checkbox"><span class="sw-slider"></span></span>
            <span class="text-charcoal" data-ar="إضافة التركيب (+١٢٠ ج/م²)">Add Installation (+120 EGP/m²)</span>
          </label>
          <label class="inline-flex items-center gap-2.5 cursor-pointer">
            <span class="sw-toggle"><input id="pMargin" type="checkbox" checked><span class="sw-slider"></span></span>
            <span class="text-charcoal" data-ar="هامش قص (+١٠٪)">Safety Margin (+10%)</span>
          </label>
        </div>

        <div class="mt-5 pt-4 border-t border-linen space-y-2.5">
          <div id="pOfferStatus" class="hidden text-xs px-3.5 py-2 rounded-lg border"></div>
          <div class="flex items-end justify-between gap-4">
            <div>
              <span class="text-[11px] uppercase tracking-[.16em] text-umber block" data-ar="الإجمالي التقديري">Estimated Total</span>
              <div class="flex items-baseline gap-2.5 mt-1">
                <p class="font-serif text-4xl font-medium leading-none text-charcoal"><span id="pTotal">6,907</span> <span class="text-base text-umber" data-ar="جنيه">EGP</span></p>
                <s id="pOrigTotal" class="hidden text-base text-taupe"></s>
              </div>
              <p id="pOfferSavingsLine" class="hidden text-xs font-medium text-[#1E6B43] mt-1"></p>
            </div>
            <div class="text-end text-xs text-umber leading-relaxed">
              <div><span data-ar="مساحة الطباعة:">Print Area:</span> <b class="text-charcoal" id="pArea" dir="ltr">10.01 m²</b></div>
              <div><span data-ar="الشرائح:">Panels:</span> <b class="text-charcoal" id="pPanels">4</b> · <span data-ar="٣–٥ أيام">3–5 days</span></div>
            </div>
          </div>
        </div>

<?php
$gwWaProd = preg_replace('/[^0-9]/', '', gwSetting($pdo, 'whatsapp_number', '201000000000'));
if ($gwWaProd === '') {
    $gwWaProd = '201000000000';
}
?>
        <div class="mt-5 grid sm:grid-cols-2 gap-2.5">
          <button id="addCartBtn" type="button" class="cta-dark" data-ar="أضف إلى السلة">Add to Cart</button>
          <a id="waOrderBtn" href="https://wa.me/<?= e($gwWaProd) ?>" target="_blank" rel="noopener" class="h-[52px] inline-flex items-center justify-center gap-2 border border-charcoal text-charcoal text-[12px] tracking-[.15em] uppercase font-medium rounded-[6px] hover:bg-[#25D366] hover:border-[#25D366] hover:text-white transition-colors" data-ar="اطلب عبر واتساب">Order via WhatsApp</a>
        </div>
      </div>

      <ul class="mt-6 pt-5 border-t border-linen space-y-2 text-sm text-charcoal">
        <li class="flex items-center gap-2.5">
          <svg class="w-4 h-4 text-bronze shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M5 13l4 4L19 7"/></svg>
          <span data-ar="خامات أوروبية فائقة الجودة وأحبار آمنة بدون رائحة">Premium quality European wallpapers & eco inks</span>
        </li>
        <li class="flex items-center gap-2.5">
          <svg class="w-4 h-4 text-bronze shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M5 13l4 4L19 7"/></svg>
          <span data-ar="سهل التركيب مع شرائح مرقّمة ومقاس دقيق بالسنتيمتر">Easy to install with numbered made-to-measure strips</span>
        </li>
        <li class="flex items-center gap-2.5">
          <svg class="w-4 h-4 text-bronze shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M5 13l4 4L19 7"/></svg>
          <span data-ar="مراجعة التصميم والألوان معك على واتساب قبل الطباعة">Free WhatsApp layout proof before printing</span>
        </li>
      </ul>
    </div>
  </div>
</section>

<section id="product-details" class="py-20 bg-white border-y border-linen">
  <div class="max-w-[1400px] mx-auto px-5">
    <div class="grid lg:grid-cols-12 gap-12 lg:gap-16 items-start">
      <div class="lg:col-span-4 lg:sticky lg:top-24">
        <p class="eyebrow" data-ar="تفاصيل التصميم">Mural Dossier</p>
        <h2 class="font-serif font-medium text-[clamp(30px,3.6vw,44px)] leading-[1.08] text-charcoal" data-ar="مصمم ومطبوع على مقاس جدارك">Crafted to your exact wall</h2>
        <p class="mt-3 text-sm text-umber leading-relaxed" data-ar="كل طلب يُجهّز رقمياً ويُطبع بخامات أوروبية معتمدة مع مراجعة كاملة قبل التنفيذ.">Every mural is digitally scaled, proofed on WhatsApp, and printed on certified European substrates.</p>

        <div class="mt-8" id="detailTabs">
          <button type="button" class="dnav-btn on" data-tab="desc">
            <span class="flex items-center"><span class="dnum">01</span><span class="font-serif text-xl" data-ar="عن التصميم">Overview</span></span>
            <span class="darr arrow text-sm">→</span>
          </button>
          <?php if ($specs): ?>
          <button type="button" class="dnav-btn" data-tab="specs">
            <span class="flex items-center"><span class="dnum">02</span><span class="font-serif text-xl" data-ar="المواصفات الفنية">Specifications</span></span>
            <span class="darr arrow text-sm">→</span>
          </button>
          <?php endif; ?>
          <?php if ($materials): ?>
          <button type="button" class="dnav-btn" data-tab="care">
            <span class="flex items-center"><span class="dnum">03</span><span class="font-serif text-xl" data-ar="الخامات والعناية">Materials & Care</span></span>
            <span class="darr arrow text-sm">→</span>
          </button>
          <?php endif; ?>
          <button type="button" class="dnav-btn" data-tab="ship">
            <span class="flex items-center"><span class="dnum">04</span><span class="font-serif text-xl" data-ar="الشحن والتركيب">Shipping & Install</span></span>
            <span class="darr arrow text-sm">→</span>
          </button>
        </div>
      </div>

      <div class="lg:col-span-8 lg:ps-8 lg:border-s border-linen">
        <div class="tab-panel on" id="tab-desc">
          <?php if ($hasStory || !empty($product['detail_img'])): ?>
          <div class="grid sm:grid-cols-12 gap-8 items-center pb-10 border-b border-linen">
            <div class="<?= !empty($product['detail_img']) ? 'sm:col-span-7' : 'sm:col-span-12' ?>">
              <span class="text-[11px] uppercase tracking-[.18em] text-bronze block mb-2" data-ar="٠١ · الرؤية الفنية">01 · Design Story</span>
              <h3 class="font-serif text-3xl leading-snug text-charcoal" data-ar="<?= e((string)($product['story_title_ar'] ?? '')) ?>"><?= e((string)($product['story_title_en'] ?? '')) ?></h3>
              <p class="mt-4 text-sm text-umber leading-relaxed" data-ar="<?= e((string)($product['story_desc_ar'] ?? '')) ?>"><?= e((string)($product['story_desc_en'] ?? '')) ?></p>
            </div>
            <?php if (!empty($product['detail_img'])): ?>
            <div class="sm:col-span-5">
              <div class="overflow-hidden aspect-[4/5] rounded-xl bg-cream">
                <img class="ph" src="<?= e(imgUrl((string)$product['detail_img'], 900)) ?>" loading="lazy" alt="<?= e((string)$product['name_en']) ?>" onerror="this.onerror=null;this.src='assets/wall-art-hires.jpg'">
              </div>
            </div>
            <?php endif; ?>
          </div>
          <?php endif; ?>

          <div class="grid sm:grid-cols-2 gap-x-10 pt-2">
            <div class="py-6 border-b border-linen">
              <span class="text-xs text-bronze font-medium" data-ar="أمان صحي">Eco Certified</span>
              <h4 class="font-serif text-xl text-charcoal mt-1" data-ar="أحبار لاتكس آمنة بدون رائحة">Odourless Latex Inks</h4>
              <p class="text-xs text-umber mt-1.5 leading-relaxed" data-ar="أحبار مائية معتمدة صحياً ومناسبة لغرف النوم والأطفال بدون أي انبعاثات.">Water-based GREENGUARD Gold inks safe for bedrooms and nurseries with zero VOCs.</p>
            </div>
            <div class="py-6 border-b border-linen">
              <span class="text-xs text-bronze font-medium" data-ar="ثبات ألوان">Long-Lasting</span>
              <h4 class="font-serif text-xl text-charcoal mt-1" data-ar="مقاوم للأشعة فوق البنفسجية">UV-Resistant Pigments</h4>
              <p class="text-xs text-umber mt-1.5 leading-relaxed" data-ar="ألوان مستقرة لا تبهت مع الإضاءة الطبيعية أو المباشرة طوال سنوات.">Fade-resistant pigments calibrated for bright sunlit living spaces.</p>
            </div>
            <div class="py-6 border-b border-linen sm:border-b-0">
              <span class="text-xs text-bronze font-medium" data-ar="تركيب دقيق">Precision Fit</span>
              <h4 class="font-serif text-xl text-charcoal mt-1" data-ar="شرائح مرقّمة بدقة">Numbered Seamless Strips</h4>
              <p class="text-xs text-umber mt-1.5 leading-relaxed" data-ar="كل شريحة مرقّمة بالترتيب لضمان تطابق مثالي أثناء التركيب.">Every panel arrives clearly numbered for seamless edge-to-edge alignment.</p>
            </div>
            <div class="py-6">
              <span class="text-xs text-bronze font-medium" data-ar="قبل الطباعة">WhatsApp Proof</span>
              <h4 class="font-serif text-xl text-charcoal mt-1" data-ar="معاينة مجانية قبل التنفيذ">Complimentary Layout Proof</h4>
              <p class="text-xs text-umber mt-1.5 leading-relaxed" data-ar="معاينة رقمية على واتساب لتأكيد القص والألوان قبل بدء الطباعة.">Scaled WhatsApp layout approval before your mural enters production.</p>
            </div>
          </div>
        </div>

        <?php if ($specs): ?>
        <div class="tab-panel" id="tab-specs">
          <span class="text-[11px] uppercase tracking-[.18em] text-bronze block mb-2" data-ar="٠٢ · البيانات الفنية">02 · Technical Sheet</span>
          <h3 class="font-serif text-3xl text-charcoal mb-6" data-ar="المواصفات القياسية للطباعة">Production & Material Standards</h3>
          <div class="border-t border-linen">
            <?php foreach ($specs as $sp): ?>
              <div class="flex items-center justify-between py-4 border-b border-linen text-sm">
                <span class="text-umber" data-ar="<?= e((string)$sp['label_ar']) ?>"><?= e((string)$sp['label_en']) ?></span>
                <b class="font-medium text-charcoal" data-ar="<?= e((string)$sp['value_ar']) ?>"><?= e((string)$sp['value_en']) ?></b>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endif; ?>

        <?php if ($materials): ?>
        <div class="tab-panel" id="tab-care">
          <span class="text-[11px] uppercase tracking-[.18em] text-bronze block mb-2" data-ar="٠٣ · مقارنة الخامات">03 · Substrate Guide</span>
          <h3 class="font-serif text-3xl text-charcoal mb-6" data-ar="اختار الخامة المناسبة لمساحتك">European Finishes</h3>
          <div class="border-t border-linen">
            <?php foreach ($materials as $mat): ?>
              <div class="grid sm:grid-cols-12 gap-3 py-6 border-b border-linen items-baseline">
                <div class="sm:col-span-4">
                  <span class="text-[11px] tracking-[.16em] text-bronze block" data-ar="<?= e((string)($mat['tag_ar'] ?? '')) ?>"><?= e((string)($mat['tag_en'] ?? '')) ?></span>
                  <h4 class="font-serif text-2xl text-charcoal" data-ar="<?= e((string)$mat['name_ar']) ?>"><?= e((string)$mat['name_en']) ?></h4>
                </div>
                <p class="sm:col-span-8 text-sm text-umber leading-relaxed" data-ar="<?= e((string)($mat['desc_ar'] ?? '')) ?>"><?= e((string)($mat['desc_en'] ?? '')) ?></p>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endif; ?>

        <div class="tab-panel" id="tab-ship">
          <span class="text-[11px] uppercase tracking-[.18em] text-bronze block mb-2" data-ar="٠٤ · خطوات التنفيذ">04 · Delivery & Fit</span>
          <h3 class="font-serif text-3xl text-charcoal mb-6" data-ar="من تأكيد المقاس حتى التركيب">From Approval to Installed Wall</h3>
          <div class="border-t border-linen">
            <div class="grid sm:grid-cols-12 gap-3 py-6 border-b border-linen items-baseline">
              <div class="sm:col-span-4"><span class="text-xs text-bronze font-medium" data-ar="خلال ٢٤ ساعة">Within 24 hours</span><h4 class="font-serif text-2xl text-charcoal mt-0.5" data-ar="١. معاينة التصميم">1. Layout Proof</h4></div>
              <p class="sm:col-span-8 text-sm text-umber leading-relaxed" data-ar="نبعتلك معاينة دقيقة على واتساب خلال ٢٤ ساعة لتأكيد القص والألوان قبل الطباعة.">We send a scaled preview on WhatsApp to confirm crop and color tone before printing.</p>
            </div>
            <div class="grid sm:grid-cols-12 gap-3 py-6 border-b border-linen items-baseline">
              <div class="sm:col-span-4"><span class="text-xs text-bronze font-medium" data-ar="٣–٥ أيام عمل">3–5 business days</span><h4 class="font-serif text-2xl text-charcoal mt-0.5" data-ar="٢. الطباعة والشحن">2. Print & Delivery</h4></div>
              <p class="sm:col-span-8 text-sm text-umber leading-relaxed" data-ar="يُطبع في القاهرة ويُشحن داخل أنبوب مقوى خلال ٣–٥ أيام عمل لجميع محافظات مصر.">Printed in Cairo and shipped in a reinforced protective tube across all Egyptian governorates.</p>
            </div>
            <div class="grid sm:grid-cols-12 gap-3 py-6 border-b border-linen items-baseline">
              <div class="sm:col-span-4"><span class="text-xs text-bronze font-medium" data-ar="أقل من ساعتين">Under 2 hours</span><h4 class="font-serif text-2xl text-charcoal mt-0.5" data-ar="٣. التركيب الاحترافي">3. Installation</h4></div>
              <p class="sm:col-span-8 text-sm text-umber leading-relaxed" data-ar="متاح فريق تركيب متخصص داخل القاهرة والجيزة والإسكندرية، أو دليل تركيب مصور سهل.">Dedicated installers available in Cairo, Giza & Alexandria, or follow our numbered DIY guide.</p>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<?php if ($reels): ?>
<section id="product-videos" class="py-20 bg-white border-b border-linen">
  <div class="max-w-[1400px] mx-auto px-5">
    <div class="flex flex-col md:flex-row md:items-end justify-between gap-4 mb-10 reveal">
      <div>
        <p class="eyebrow" data-ar="ريلز المنتج · @graywalls">Product Reels · @graywalls</p>
        <h2 class="font-serif font-medium text-[clamp(30px,4vw,46px)] leading-[1.08]" data-ar="شوف التصميم والتركيب على الطبيعة">Watch <?= e((string)$product['name_en']) ?> in real spaces</h2>
      </div>
      <a href="https://instagram.com/graywalls" target="_blank" rel="noopener" class="text-sm text-charcoal border-b border-charcoal pb-1 self-start md:self-auto hover:text-bronze hover:border-bronze transition-colors">
        <span data-ar="تابعنا على إنستجرام">Follow @graywalls</span> <span class="arrow">→</span>
      </a>
    </div>

    <div class="reel-track reveal">
      <?php foreach ($reels as $rl): ?>
      <article class="reel-card" data-src="<?= e(vidUrl((string)$rl['video_src'])) ?>">
        <div class="reel-media">
          <img src="<?= e(imgUrl((string)$rl['poster_src'], 700)) ?>" loading="lazy" alt="<?= e((string)$rl['title_en']) ?>" onerror="this.onerror=null;this.src='assets/wall-art-hires.jpg'">
          <video muted loop playsinline preload="none"></video>
          <span class="reel-grad"></span>
          <div class="reel-top">
            <span class="reel-tag" data-ar="<?= e((string)$rl['tag_ar']) ?>"><?= e((string)$rl['tag_en']) ?></span>
            <span class="reel-dur"><?= e((string)$rl['duration']) ?></span>
          </div>
          <button type="button" class="reel-play" aria-label="Play reel">
            <svg class="i-play w-5 h-5" viewBox="0 0 24 24" fill="currentColor"><path d="M7 4.5v15l13-7.5z"/></svg>
            <svg class="i-pause w-5 h-5" viewBox="0 0 24 24" fill="currentColor"><path d="M6 4h4v16H6zM14 4h4v16h-4z"/></svg>
          </button>
          <div class="reel-bot">
            <h3 class="font-serif text-xl leading-snug" data-ar="<?= e((string)$rl['title_ar']) ?>"><?= e((string)$rl['title_en']) ?></h3>
            <?php if (!empty($rl['subtitle_en']) || !empty($rl['subtitle_ar'])): ?>
              <p class="text-xs text-white/80 mt-1" data-ar="<?= e((string)($rl['subtitle_ar'] ?? '')) ?>"><?= e((string)($rl['subtitle_en'] ?? '')) ?></p>
            <?php endif; ?>
          </div>
          <span class="reel-prog"><i></i></span>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if ($beforeAfter): ?>
<section id="before-after" class="py-16 bg-white border-b border-linen">
  <div class="max-w-[1400px] mx-auto px-5">
    <div class="reveal mb-8 flex flex-col md:flex-row md:items-end justify-between gap-4">
      <div>
        <p class="eyebrow" data-ar="قبل وبعد">Before & After</p>
        <h2 class="font-serif font-medium text-[clamp(32px,4.5vw,52px)] leading-[1.08]" data-ar="اسحب وشوف التحوّل الفوري">Drag to see the transformation</h2>
      </div>
      <p class="text-sm text-umber max-w-md" data-ar="نفس الغرفة ونفس الأثاث — الفرق الوحيد هو الجدار المطبوع على المقاس.">Same room, same furniture — the only change is a custom-sized mural.</p>
    </div>

    <div class="grid md:grid-cols-2 gap-6">
      <?php foreach ($beforeAfter as $ba): ?>
      <div class="reveal">
        <div class="ba" dir="ltr">
          <img src="<?= e(imgUrl((string)$ba['after_src'], 1200)) ?>" loading="lazy" alt="<?= e((string)$ba['title_en']) ?>" onerror="this.onerror=null;this.src='assets/wall-art-hires.jpg'">
          <div class="ba-b"><img src="<?= e(imgUrl((string)$ba['before_src'], 1200)) ?>" loading="lazy" alt="<?= e((string)$ba['title_en']) ?>" onerror="this.onerror=null;this.src='assets/wall-art-hires.jpg'"></div>
          <span class="lb" style="left:16px" data-ar="قبل">Before</span>
          <span class="lb" style="right:16px" data-ar="بعد">After</span>
          <span class="ba-h"></span>
          <input type="range" min="0" max="100" value="50" aria-label="<?= e((string)$ba['title_en']) ?>">
        </div>
        <div class="flex items-center justify-between mt-3">
          <p class="font-serif text-xl" data-ar="<?= e((string)$ba['title_ar']) ?>"><?= e((string)$ba['title_en']) ?></p>
          <?php if (!empty($ba['material_en']) || !empty($ba['material_ar'])): ?>
            <span class="text-xs text-bronze uppercase tracking-[.12em]" data-ar="<?= e((string)($ba['material_ar'] ?? '')) ?>"><?= e((string)($ba['material_en'] ?? '')) ?></span>
          <?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if ($related): ?>
<section class="py-16 px-5 max-w-[1400px] mx-auto bg-white">
  <div class="flex items-end justify-between mb-8 reveal">
    <div>
      <p class="eyebrow" data-ar="تصاميم مشابهة">You May Also Like</p>
      <h2 class="font-serif font-medium text-[clamp(30px,4vw,44px)] leading-[1.1]" data-ar="منتجات ذات صلة">Related Murals</h2>
    </div>
    <a href="products.php" class="text-base"><span data-ar="عرض الكل">Show all</span> <span class="arrow">→</span></a>
  </div>
  <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-5">
    <?php
      require_once __DIR__ . '/../includes/components/product-card.php';
      foreach ($related as $rel):
        gwRenderProductCard($rel, ['swatches' => $relSwatches[(int)$rel['id']] ?? [], 'show_category' => false]);
      endforeach;
    ?>
  </div>
</section>
<?php endif; ?>

</main>

<div id="lightbox" role="dialog" aria-label="Image preview">
  <button id="lbClose" class="fixed top-6 end-6 text-white text-4xl leading-none" aria-label="Close">×</button>
  <img id="lbImg" src="" alt="">
</div>

<div id="toast" class="toast" role="status"></div>

<div id="floatCta" class="fixed bottom-5 end-5 z-40 flex flex-col gap-3 opacity-0 pointer-events-none translate-y-3 transition-all">
  <a href="https://wa.me/<?= e($gwWaProd) ?>" target="_blank" rel="noopener" class="fab bg-[#25D366] text-white" aria-label="WhatsApp"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M3 21l1.5-4.5A8.5 8.5 0 1112 20.5a8.5 8.5 0 01-4-1z"/><path d="M9 8.5c0 3.5 3 6.5 6.5 6.5l1-1.5-2-1-1 .7a4 4 0 01-2-2l.7-1-1-2z" fill="currentColor"/></svg></a>
</div>

<script>
(function(){
var $=function(s,c){return(c||document).querySelector(s)};
var $$=function(s,c){return Array.prototype.slice.call((c||document).querySelectorAll(s))};

var productId=<?= $pid ?>;
var productSku=<?= json_encode((string)($product['sku'] ?? ''), JSON_UNESCAPED_UNICODE) ?>;
var productNameEn=<?= json_encode((string)$product['name_en'], JSON_UNESCAPED_UNICODE) ?>;
var productNameAr=<?= json_encode((string)$product['name_ar'], JSON_UNESCAPED_UNICODE) ?>;
var initialCartCount=<?= $initialCartCount ?>;
var productOffers=<?= json_encode($productOffers, JSON_UNESCAPED_UNICODE) ?>;

function evaluateProductOffersClient(offers, originalSubtotal, areaM2){
  var best=null,bestDisc=0,nextUnlock=null;
  if(!Array.isArray(offers)||originalSubtotal<=0||areaM2<=0){
    return {applied:null,discount:0,nextUnlock:null};
  }
  offers.forEach(function(o){
    var minArea=Number(o.min_area_m2||0);
    var minOrder=Number(o.min_order_amount||0);
    if(minArea>0 && (areaM2+0.0001)<minArea){
      var missing=Math.max(0,minArea-areaM2);
      if(!nextUnlock||missing<nextUnlock.missing){
        nextUnlock={offer:o,missing:missing};
      }
      return;
    }
    if(minOrder>0 && (originalSubtotal+0.0001)<minOrder){
      return;
    }
    var val=Number(o.discount_value||0);
    if(val<=0)return;
    var disc=o.discount_type==='fixed'?val:(originalSubtotal*Math.min(100,val))/100;
    var cap=o.max_discount_amount!==null&&o.max_discount_amount!==undefined?Number(o.max_discount_amount):0;
    if(cap>0&&disc>cap)disc=cap;
    disc=Math.min(originalSubtotal,Math.round(disc*100)/100);
    if(disc<=0)return;
    var better=!best||disc>bestDisc+0.005||(Math.abs(disc-bestDisc)<=0.005&&(minArea<Number(best.min_area_m2||0)-0.0001||(Math.abs(minArea-Number(best.min_area_m2||0))<=0.0001&&Number(o.id)>Number(best.id))));
    if(better){best=o;bestDisc=disc;}
  });
  return {applied:best,discount:bestDisc,nextUnlock:nextUnlock};
}

if(document.getElementById('cartCnt')&&initialCartCount>0){
  document.getElementById('cartCnt').textContent=initialCartCount;
}

var floatCta=$('#floatCta'),spb=$('#sp');
function onScroll(){
  var y=window.scrollY||0,h=document.documentElement.scrollHeight-innerHeight;
  if(floatCta)floatCta.classList.toggle('show',y>400);
  if(spb)spb.style.transform='scaleX('+(h>0?y/h:0)+')';
}
window.addEventListener('scroll',onScroll,{passive:true});onScroll();

var pgImg=$('#pgImg'),pgVid=$('#pgVid'),thumbs=$$('.pg-thumb'),lb=$('#lightbox'),lbImg=$('#lbImg');
function showMainImg(url){
  if(pgVid){pgVid.pause();pgVid.classList.add('hidden')}
  pgImg.classList.remove('hidden');
  pgImg.style.opacity='.25';
  setTimeout(function(){
    pgImg.src=url;
    pgImg.style.opacity='1';
  },110);
}
thumbs.forEach(function(t){
  t.addEventListener('click',function(){
    thumbs.forEach(function(x){x.classList.remove('on')});
    t.classList.add('on');
    if(t.getAttribute('data-type')==='vid'&&pgVid){
      pgImg.classList.add('hidden');
      pgVid.src=t.getAttribute('data-src');
      pgVid.classList.remove('hidden');
      pgVid.play().catch(function(){});
    }else{
      showMainImg(t.getAttribute('data-url'));
    }
  });
});

function openLB(){if(!pgImg.classList.contains('hidden')){lbImg.src=pgImg.src;lb.classList.add('open')}}
function closeLB(){lb.classList.remove('open')}
$('#zoomBtn').addEventListener('click',openLB);
pgImg.addEventListener('click',openLB);
$('#lbClose').addEventListener('click',closeLB);
lb.addEventListener('click',function(e){if(e.target===lb)closeLB()});
document.addEventListener('keydown',function(e){if(e.key==='Escape')closeLB()});

var lang='en';
$$('[data-ar]').forEach(function(el){el.setAttribute('data-en',el.innerHTML)});

var pW=$('#pW'),pH=$('#pH'),pInstall=$('#pInstall'),pMargin=$('#pMargin');
var matOpts=$$('.mat-pill'),presetBtns=$$('.preset-btn'),toneOpts=$$('.cw-btn');
var curMat={
  id:<?= (int)$defaultMat['id'] ?>,
  price:<?= (int)$defaultMat['price_per_m2'] ?>,
  old:<?= (int)($defaultMat['old_price_per_m2'] ?? $defaultMat['price_per_m2']) ?>,
  en:<?= json_encode((string)$defaultMat['name_en'], JSON_UNESCAPED_UNICODE) ?>,
  ar:<?= json_encode((string)$defaultMat['name_ar'], JSON_UNESCAPED_UNICODE) ?>
};
var curTone={
  id:<?= (int)($defaultCw['id'] ?? 0) ?>,
  en:<?= json_encode((string)($defaultCw['name_en'] ?? 'Default'), JSON_UNESCAPED_UNICODE) ?>,
  ar:<?= json_encode((string)($defaultCw['name_ar'] ?? 'افتراضي'), JSON_UNESCAPED_UNICODE) ?>
};

function updatePrice(){
  var w=Math.max(50,Math.min(1500,Math.round(Number(pW.value)||350)));
  var h=Math.max(50,Math.min(800,Math.round(Number(pH.value)||260)));
  presetBtns.forEach(function(b){b.classList.toggle('on',Number(b.getAttribute('data-w'))===w&&Number(b.getAttribute('data-h'))===h)});
  var net=(w*h)/10000;
  var bill=pMargin.checked?net*1.1:net;
  var printBase=Math.round(bill*curMat.price*100)/100;
  var installCost=pInstall.checked?Math.round(bill*120*100)/100:0;
  var offerRes=evaluateProductOffersClient(productOffers,printBase,bill);
  var offerDisc=offerRes.discount||0;
  var origTotal=Math.round(printBase+installCost);
  var total=Math.round(Math.max(0,printBase-offerDisc)+installCost);
  var panels=Math.max(1,Math.ceil(w/95));
  var ar=lang==='ar';
  var effRate=bill>0?Math.round(Math.max(0,printBase-offerDisc)/bill):curMat.price;
  $('#unitPrice').textContent=offerDisc>0?effRate:curMat.price;
  if($('#unitOld'))$('#unitOld').textContent=offerDisc>0?curMat.price:curMat.old;
  if($('#toneLabel'))$('#toneLabel').textContent=ar?curTone.ar:curTone.en;
  $('#pArea').textContent=bill.toFixed(2)+' m²';
  $('#pPanels').textContent=panels;
  $('#pTotal').textContent=total.toLocaleString();
  var origEl=$('#pOrigTotal'),saveEl=$('#pOfferSavingsLine'),statEl=$('#pOfferStatus');
  if(offerDisc>0&&offerRes.applied){
    if(origEl){origEl.textContent=origTotal.toLocaleString()+' '+(ar?'جنيه':'EGP');origEl.classList.remove('hidden');}
    if(saveEl){
      saveEl.textContent=ar
        ?('تم تطبيق عرض: '+offerRes.applied.name+' (−'+Math.round(offerDisc).toLocaleString()+' جنيه)')
        :('Offer applied: '+offerRes.applied.name+' (−'+Math.round(offerDisc).toLocaleString()+' EGP)');
      saveEl.classList.remove('hidden');
    }
    if(statEl){
      statEl.className='text-xs px-3.5 py-2 rounded-lg border bg-[#EEF7F1] border-[#BFE2CC] text-[#1E6B43] font-medium';
      statEl.textContent=ar
        ?(offerRes.applied.badge.pill_ar+' — تم تفعيل الخصم تلقائياً لمساحة '+bill.toFixed(2)+' م²')
        :(offerRes.applied.badge.pill_en+' — Applied automatically for '+bill.toFixed(2)+' m²');
    }
  }else{
    if(origEl)origEl.classList.add('hidden');
    if(saveEl)saveEl.classList.add('hidden');
    if(statEl){
      if(offerRes.nextUnlock&&offerRes.nextUnlock.offer){
        var uo=offerRes.nextUnlock.offer;
        var need=offerRes.nextUnlock.missing.toFixed(2);
        statEl.className='text-xs px-3.5 py-2 rounded-lg border bg-[#FAF8F4] border-linen text-bronze font-medium';
        statEl.textContent=ar
          ?('أضف '+need+' م² إضافية للحصول على '+uo.badge.short_ar+' ('+uo.name+')')
          :('Add '+need+' m² more to unlock '+uo.badge.short_en+' ('+uo.name+')');
      }else{
        statEl.className='hidden';
      }
    }
  }
  var offerMsgEn=offerDisc>0&&offerRes.applied?(' - Offer: '+offerRes.applied.name+' (-'+Math.round(offerDisc).toLocaleString()+' EGP)'):'';
  var offerMsgAr=offerDisc>0&&offerRes.applied?(' - العرض: '+offerRes.applied.name+' (-'+Math.round(offerDisc).toLocaleString()+' جنيه)'):'';
  var msg=ar
    ?'مرحباً Gray Walls، أريد طلب تصميم '+productNameAr+' ('+productSku+') - اللون: '+curTone.ar+' - المقاس: '+w+'×'+h+' سم ('+bill.toFixed(2)+' م²) - الخامة: '+curMat.ar+(pInstall.checked?' مع التركيب':'')+offerMsgAr+' - الإجمالي: '+total.toLocaleString()+' جنيه.'
    :'Hello Gray Walls, I would like to order '+productNameEn+' ('+productSku+') - Tone: '+curTone.en+' - Size: '+w+'x'+h+' cm ('+bill.toFixed(2)+' m²) - Material: '+curMat.en+(pInstall.checked?' + Installation':'')+offerMsgEn+' - Total: '+total.toLocaleString()+' EGP.';
  $('#waOrderBtn').href='https://wa.me/'+<?= json_encode($gwWaProd) ?>+'?text='+encodeURIComponent(msg);
}

toneOpts.forEach(function(b){
  b.addEventListener('click',function(){
    toneOpts.forEach(function(x){x.classList.remove('on')});
    b.classList.add('on');
    curTone={id:Number(b.getAttribute('data-id')),en:b.getAttribute('data-en'),ar:b.getAttribute('data-ar')};
    showMainImg(b.getAttribute('data-url'));
    updatePrice();
  });
});

presetBtns.forEach(function(b){
  b.addEventListener('click',function(){pW.value=b.getAttribute('data-w');pH.value=b.getAttribute('data-h');updatePrice()});
});

matOpts.forEach(function(b){
  b.addEventListener('click',function(){
    matOpts.forEach(function(x){x.classList.remove('on')});
    b.classList.add('on');
    curMat={id:Number(b.getAttribute('data-id')),price:Number(b.getAttribute('data-price')),old:Number(b.getAttribute('data-old')),en:b.getAttribute('data-en'),ar:b.getAttribute('data-ar')};
    updatePrice();
  });
});

pW.addEventListener('input',updatePrice);
pH.addEventListener('input',updatePrice);
pInstall.addEventListener('change',updatePrice);
pMargin.addEventListener('change',updatePrice);

var toast=$('#toast'),toastT=null;
function showToast(txt){
  toast.textContent=txt;toast.classList.add('show');
  clearTimeout(toastT);toastT=setTimeout(function(){toast.classList.remove('show')},2600);
}

function postAction(payload,cb){
  var fd=new FormData();
  Object.keys(payload).forEach(function(k){fd.append(k,payload[k])});
  fetch(window.location.href,{method:'POST',body:fd})
    .then(function(r){return r.json()})
    .then(function(d){if(cb)cb(d)})
    .catch(function(){});
}

/* Wishlist toggle for #favBtn is handled by the global [data-wish-id] controller in includes/footer.php */

function addCart(pid,isMain){
  var payload={
    action:'add_to_cart',
    product_id:pid,
    colorway_id:isMain?curTone.id:0,
    material_id:isMain?curMat.id:<?= (int)$defaultMat['id'] ?>,
    width_cm:isMain?(Number(pW.value)||350):350,
    height_cm:isMain?(Number(pH.value)||260):260,
    safety_margin:isMain?(pMargin.checked?1:0):1,
    include_install:isMain?(pInstall.checked?1:0):0
  };
  postAction(payload,function(d){
    if(!d||!d.ok)return;
    var cc=$('#cartCnt');
    if(cc){
      cc.textContent=d.cart_count;
      cc.animate([{transform:'scale(1)'},{transform:'scale(1.5)'},{transform:'scale(1)'}],{duration:350});
    }
    if(typeof window.gwTrack==='function'){
      var addVal=isMain?(Number(String($('#pTotal')?$('#pTotal').textContent:'0').replace(/[^0-9.]/g,''))||0):0;
      window.gwTrack('add_to_cart',{
        item_id:pid,
        item_name:isMain?productNameEn:'',
        value:addVal,
        quantity:1,
        currency:'EGP'
      });
    }
    showToast(lang==='ar'?'تمت إضافة التصميم إلى السلة ✓':'Added to cart ✓');
  });
}

$('#addCartBtn').addEventListener('click',function(){addCart(productId,true)});
$$('[data-add]').forEach(function(b){
  b.addEventListener('click',function(e){
    e.preventDefault();e.stopPropagation();
    addCart(Number(b.getAttribute('data-add')),false);
  });
});

$$('.dnav-btn').forEach(function(b){
  b.addEventListener('click',function(){
    var id=b.getAttribute('data-tab');
    $$('.dnav-btn').forEach(function(x){x.classList.toggle('on',x===b)});
    $$('.tab-panel').forEach(function(p){p.classList.toggle('on',p.id==='tab-'+id)});
  });
});

var reels=$$('.reel-card');
reels.forEach(function(card){
  var v=$('video',card),bar=$('.reel-prog i',card);
  v.addEventListener('timeupdate',function(){
    if(v.duration)bar.style.width=(v.currentTime/v.duration*100)+'%';
  });
  card.addEventListener('click',function(){
    var playing=card.classList.contains('pl');
    reels.forEach(function(other){
      if(other!==card){
        var ov=$('video',other);
        if(ov)ov.pause();
        other.classList.remove('pl');
      }
    });
    if(playing){
      v.pause();
      card.classList.remove('pl');
    }else{
      if(!v.src){
        v.src=card.getAttribute('data-src');
        v.onerror=function(){v.removeAttribute('src')};
      }
      v.play().then(function(){card.classList.add('vis','pl')}).catch(function(){});
    }
  });
});

$$('.ba').forEach(function(b){
  var r=$('input',b),bf=$('.ba-b',b),h=$('.ba-h',b);
  function u(){var v=r.value;bf.style.clipPath='inset(0 '+(100-v)+'% 0 0)';h.style.left=v+'%'}
  r.addEventListener('input',u);u();
});

var io='IntersectionObserver' in window?new IntersectionObserver(function(es){es.forEach(function(e){if(e.isIntersecting){e.target.classList.add('in');io.unobserve(e.target)}})},{threshold:.1}):null;
$$('.reveal').forEach(function(el){io?io.observe(el):el.classList.add('in')});

function setLang(l){
  lang=l;var ar=l==='ar';
  document.documentElement.lang=l;document.documentElement.dir=ar?'rtl':'ltr';
  $$('[data-ar]').forEach(function(el){el.innerHTML=el.getAttribute(ar?'data-ar':'data-en')});
  updatePrice();
}
updatePrice();
var saved=null;try{saved=localStorage.getItem('gw-lang')}catch(e){}
if(saved==='ar')setLang('ar');
})();
</script>
<script>document.addEventListener("DOMContentLoaded",function(){if(typeof window.gwTrack==="function" && <?php echo !empty($product) ? "true" : "false"; ?>){window.gwTrack('view_item',{item_id:<?php echo (int)($product['id'] ?? 0); ?>,item_name:<?php echo json_encode((string)($product['name_en'] ?? '')); ?>,value:<?php echo (float)($product['base_price'] ?? 0); ?>,currency:'EGP'});}});</script>
<?php require __DIR__ . "/../includes/footer.php"; ?>
</body>
</html>