<?php
declare(strict_types=1);
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$dbCandidates = [
    __DIR__ . '/../config/db.php',
    __DIR__ . '/config/db.php',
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

function imgUrl(string $src, int $w = 1200): string {
    if (strpos($src, 'http://') === 0 || strpos($src, 'https://') === 0 || strpos($src, '/') !== false) {
        return $src;
    }
    return 'https://images.unsplash.com/photo-' . $src . '?auto=format&fit=crop&w=' . $w . '&q=70';
}

function vidUrl(string $src): string {
    if (strpos($src, 'http://') === 0 || strpos($src, 'https://') === 0 || strpos($src, '/') !== false) {
        return $src;
    }
    return 'assets/videos/' . ltrim($src, '/');
}

$sessionId = session_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = (string)$_POST['action'];

    if ($action === 'add_to_cart') {
        $pid = (int)($_POST['product_id'] ?? 0);
        $cid = (int)($_POST['colorway_id'] ?? 0) ?: null;
        $mid = (int)($_POST['material_id'] ?? 0) ?: null;
        $w = max(50, min(1500, (int)($_POST['width_cm'] ?? 350)));
        $h = max(50, min(800, (int)($_POST['height_cm'] ?? 260)));
        $margin = isset($_POST['safety_margin']) ? (!empty($_POST['safety_margin']) ? 1 : 0) : 1;
        $install = !empty($_POST['include_install']) ? 1 : 0;

        if ($pid <= 0) {
            $firstP = $pdo->query('SELECT id, base_price FROM products WHERE is_active = 1 ORDER BY id ASC LIMIT 1')->fetch();
            $pid = $firstP ? (int)$firstP['id'] : 0;
        } else {
            $pStmt = $pdo->prepare('SELECT id, base_price FROM products WHERE id = ? AND is_active = 1 LIMIT 1');
            $pStmt->execute([$pid]);
            $firstP = $pStmt->fetch();
        }

        if (!$firstP) {
            echo json_encode(['ok' => false]);
            exit;
        }

        if (!$cid) {
            $cwFirst = $pdo->prepare('SELECT id FROM product_colorways WHERE product_id = ? ORDER BY sort_order ASC, id ASC LIMIT 1');
            $cwFirst->execute([$pid]);
            $cid = $cwFirst->fetchColumn() ?: null;
        }

        $unitPrice = (float)$firstP['base_price'];
        if ($mid) {
            $mStmt = $pdo->prepare('SELECT price_per_m2 FROM materials WHERE id = ? LIMIT 1');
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
        $totalPrice = round($billArea * $unitPrice + ($install ? $billArea * 120 : 0), 2);

        $ins = $pdo->prepare('INSERT INTO cart_items (session_id, product_id, colorway_id, material_id, item_type, width_cm, height_cm, safety_margin, include_install, quantity, unit_price, total_price) VALUES (?, ?, ?, ?, "wall", ?, ?, ?, ?, 1, ?, ?)');
        $ins->execute([$sessionId, $pid, $cid, $mid, $w, $h, $margin, $install, $unitPrice, $totalPrice]);

        $cntStmt = $pdo->prepare('SELECT COALESCE(SUM(quantity), 0) FROM cart_items WHERE session_id = ?');
        $cntStmt->execute([$sessionId]);
        $cartCount = (int)$cntStmt->fetchColumn();

        echo json_encode(['ok' => true, 'cart_count' => $cartCount]);
        exit;
    }

    if ($action === 'subscribe_newsletter') {
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['ok' => false, 'error' => 'invalid_email']);
            exit;
        }
        $ins = $pdo->prepare('INSERT IGNORE INTO newsletter_subscribers (email) VALUES (?)');
        $ins->execute([$email]);
        echo json_encode(['ok' => true]);
        exit;
    }

    echo json_encode(['ok' => false]);
    exit;
}

$cntStmt = $pdo->prepare('SELECT COALESCE(SUM(quantity), 0) FROM cart_items WHERE session_id = ?');
$cntStmt->execute([$sessionId]);
$initialCartCount = (int)$cntStmt->fetchColumn();

$banners = [];
foreach ($pdo->query('SELECT * FROM home_banners WHERE is_active = 1')->fetchAll() as $b) {
    $banners[(string)$b['banner_key']] = $b;
}

$topBar = $banners['top_bar'] ?? [
    'text_en' => 'Delivery across Egypt · Printed to your size · We confirm before printing',
    'text_ar' => 'شحن لكل مكان · مقاسك بالسنتيمتر · نؤكد معاك قبل الطباعة',
];
$seasonOffer = $banners['season_offer'] ?? [
    'text_en' => 'Season offer · 25% off selected designs',
    'text_ar' => 'عرض نهاية الموسم · خصم ٢٥٪ على التصاميم المختارة',
    'countdown_end' => '2026-12-01T23:59:59+02:00',
];

$hero = $pdo->query('SELECT * FROM home_hero WHERE is_active = 1 ORDER BY id ASC LIMIT 1')->fetch() ?: [
    'pill_en' => '25% off selected designs',
    'pill_ar' => 'خصم ٢٥٪ على تصاميم مختارة',
    'title_en' => 'Art on your wall,<br>made to measure.',
    'title_ar' => 'فن على جدارك،<br>على مقاسك.',
    'subtitle_en' => 'Choose from our collections or upload your own artwork. Printed to the centimetre on the material you select.',
    'subtitle_ar' => 'اختار من مجموعاتنا أو ارفع تصميمك، ونطبعه بالسنتيمتر على الخامة اللي تناسبك.',
    'img_src' => '1618220179428-22790b461013',
    'video_src' => 'assets/videos/hero.mp4',
];

$topCats = $pdo->query('SELECT * FROM home_top_categories ORDER BY sort_order ASC, id ASC LIMIT 2')->fetchAll();

$topSellers = $pdo->query('
    SELECT p.*, c.slug AS cat_slug,
           (SELECT pm.src FROM product_media pm WHERE pm.product_id = p.id AND pm.media_type = "img" ORDER BY pm.sort_order ASC, pm.id ASC LIMIT 1) AS main_img
    FROM products p
    JOIN categories c ON c.id = p.category_id
    WHERE p.is_active = 1
    ORDER BY p.discount_pct DESC, p.id ASC
    LIMIT 4
')->fetchAll();

$catProducts = $pdo->query('
    SELECT p.*, c.slug AS cat_slug, c.name_en AS cat_en, c.name_ar AS cat_ar,
           (SELECT pm.src FROM product_media pm WHERE pm.product_id = p.id AND pm.media_type = "img" ORDER BY pm.sort_order ASC, pm.id ASC LIMIT 1) AS main_img
    FROM products p
    JOIN categories c ON c.id = p.category_id
    WHERE p.is_active = 1
    ORDER BY p.id ASC
    LIMIT 8
')->fetchAll();

$allSwatches = [];
foreach ($pdo->query('SELECT product_id, swatch_hex FROM product_colorways ORDER BY sort_order ASC, id ASC')->fetchAll() as $sw) {
    $allSwatches[(int)$sw['product_id']][] = (string)$sw['swatch_hex'];
}

$promoAds = $pdo->query('SELECT * FROM home_promo_ads ORDER BY sort_order ASC, id ASC')->fetchAll();
$reviews = $pdo->query('SELECT * FROM home_reviews ORDER BY sort_order ASC, id ASC')->fetchAll();
$materialCards = $pdo->query('SELECT * FROM home_material_cards ORDER BY sort_order ASC, id ASC LIMIT 4')->fetchAll();
$beforeAfterList = $pdo->query('SELECT * FROM home_before_after ORDER BY sort_order ASC, id ASC LIMIT 2')->fetchAll();
$projectTiles = $pdo->query('SELECT * FROM home_project_tiles ORDER BY sort_order ASC, id ASC')->fetchAll();
$reelsList = $pdo->query('SELECT * FROM home_reels ORDER BY sort_order ASC, id ASC')->fetchAll();

$calcDesigns = $pdo->query('
    SELECT p.id, p.name_en, p.name_ar, p.detail_img,
           (SELECT pm.src FROM product_media pm WHERE pm.product_id = p.id AND pm.media_type = "img" ORDER BY pm.sort_order ASC, pm.id ASC LIMIT 1) AS main_img
    FROM products p
    WHERE p.is_active = 1
    ORDER BY p.id ASC
    LIMIT 6
')->fetchAll();

$calcMaterials = $pdo->query('SELECT id, name_en, name_ar, price_per_m2 FROM materials ORDER BY sort_order ASC, id ASC LIMIT 4')->fetchAll();
$defaultCalcMat = $calcMaterials[0] ?? ['id' => 1, 'name_en' => 'Non-woven', 'name_ar' => 'نان وفن', 'price_per_m2' => 690];
$defaultCalcDes = $calcDesigns[0] ?? ['id' => 1, 'name_en' => 'Misty Forest', 'name_ar' => 'غابة ضبابية', 'main_img' => '1448375240586-882707db888b', 'detail_img' => '1448375240586-882707db888b'];
$defaultCalcImg = imgUrl((string)($defaultCalcDes['main_img'] ?: $defaultCalcDes['detail_img']), 1000);

$tilesBySlot = [];
foreach ($projectTiles as $pt) {
    $tilesBySlot[(string)$pt['layout_slot']][] = $pt;
}
$heroTallTile = $tilesBySlot['hero_tall'][0] ?? ($projectTiles[0] ?? null);
$col2Top = $tilesBySlot['col2_top'][0] ?? ($projectTiles[1] ?? null);
$col2Bot = $tilesBySlot['col2_bot'][0] ?? ($projectTiles[2] ?? null);
$col3Top = $tilesBySlot['col3_top'][0] ?? ($projectTiles[3] ?? null);
$col3Bot = $tilesBySlot['col3_bot'][0] ?? ($projectTiles[4] ?? null);
?>
<!doctype html>
<html lang="en" dir="ltr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Gray Walls — Custom 3D Wallpaper</title>
<meta name="description" content="Art on your wall, made to measure. Premium custom 3D wall coverings printed to your exact size.">
<link rel="icon" href="logo/gray-walls-G-charcoal.png">
<script src="https://cdn.tailwindcss.com"></script>
<script>
tailwind.config={theme:{extend:{colors:{charcoal:'#222222',umber:'#6A5F4E',taupe:'#878073',greige:'#B7B2A6',linen:'#DCD6CB',cream:'#F4F0E9',bronze:'#765338',lightbronze:'#C19A6B',ink:'#2B2A28'},fontFamily:{serif:['TM Serif','Georgia','serif'],sans:['TM Sans','Helvetica Neue','Arial','sans-serif']},letterSpacing:{label:'.2em'}}}}
</script>
<style>
@font-face{font-family:'TM Serif';src:url('fonts/thmanyahserifdisplay-Regular.woff2') format('woff2');font-weight:400;font-display:swap}
@font-face{font-family:'TM Serif';src:url('fonts/thmanyahserifdisplay-Medium.woff2') format('woff2');font-weight:500;font-display:swap}
@font-face{font-family:'TM Serif';src:url('fonts/thmanyahserifdisplay-Bold.woff2') format('woff2');font-weight:700;font-display:swap}
@font-face{font-family:'TM Sans';src:url('fonts/thmanyahsans-Regular.woff2') format('woff2');font-weight:400;font-display:swap}
@font-face{font-family:'TM Sans';src:url('fonts/thmanyahsans-Medium.woff2') format('woff2');font-weight:500;font-display:swap}
@font-face{font-family:'TM Sans';src:url('fonts/thmanyahsans-Bold.woff2') format('woff2');font-weight:700;font-display:swap}
html{scroll-behavior:smooth;scroll-padding-top:90px}
html,body{overflow-x:clip;max-width:100%}
body{line-height:1.7}
[dir="rtl"] body{line-height:1.9}
[dir="rtl"] [class*="tracking-"],[dir="rtl"] .eyebrow,[dir="rtl"] .foot-h{letter-spacing:0!important;text-transform:none!important}
[dir="rtl"] .arrow{display:inline-block;transform:scaleX(-1)}
:focus-visible{outline:2px solid #765338;outline-offset:3px}
img{display:block;max-width:100%}
main>section,footer{overflow-x:clip}
main>section{position:relative;isolation:isolate}
.ph{width:100%;height:100%;object-fit:cover;background:#B7B2A6;transition:transform 1s ease-out}
.zoom:hover .ph{transform:scale(1.05)}
.eyebrow{font-size:12px;letter-spacing:.24em;text-transform:uppercase;color:#765338;margin-bottom:12px}
.hero{background:#222}
.hero:before{content:"";position:absolute;inset:0;z-index:1;background:linear-gradient(180deg,rgba(34,34,34,.45),rgba(34,34,34,.35) 50%,rgba(34,34,34,.85))}
.hero-img,.hero video{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;z-index:0}
.hero-img{animation:kb 20s ease-out forwards}
.hero video{opacity:0;transition:opacity 1s}
.hero video.on{opacity:1}
@keyframes kb{from{transform:scale(1.12)}to{transform:scale(1)}}
.hero .rv>*{opacity:0;transform:translateY(26px);animation:hin 1s cubic-bezier(.2,.7,.2,1) forwards}
.hero .rv>*:nth-child(2){animation-delay:.12s}.hero .rv>*:nth-child(3){animation-delay:.24s}.hero .rv>*:nth-child(4){animation-delay:.36s}.hero .rv>*:nth-child(5){animation-delay:.48s}
@keyframes hin{to{opacity:1;transform:none}}
.glass{background:rgba(244,240,233,.14);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);border:1px solid rgba(244,240,233,.28)}
.cue{width:26px;height:42px;border:1.5px solid rgba(244,240,233,.7);border-radius:99px;position:relative}
.cue:after{content:"";position:absolute;top:8px;left:50%;width:3px;height:8px;margin-left:-1.5px;background:#F4F0E9;border-radius:3px;animation:cue 1.8s ease-in-out infinite}
@keyframes cue{0%{opacity:0;transform:translateY(0)}30%{opacity:1}100%{opacity:0;transform:translateY(14px)}}
.badge{position:absolute;top:0;inset-inline-end:8%;width:70px;height:104px;background:#222;color:#F4F0E9;font-family:'TM Serif',Georgia,serif;font-size:22px;display:flex;align-items:center;justify-content:center;padding-bottom:16px;border-radius:0 0 999px 999px;z-index:2}
.badge.sm{width:52px;height:78px;font-size:17px;padding-bottom:12px;inset-inline-end:9%}
.nav-link{position:relative;padding:30px 0;display:inline-block}
.nav-link:after{content:"";position:absolute;inset-inline:0;bottom:22px;height:2px;background:#765338;transform:scaleX(0);transition:transform .3s}
.has-mega:hover .nav-link:after,.has-mega:focus-within .nav-link:after,.nav-link:hover:after{transform:scaleX(1)}
.mega{position:absolute;inset-inline:0;top:100%;background:#fff;border-top:1px solid #DCD6CB;opacity:0;visibility:hidden;transform:translateY(10px);transition:all .25s ease-out;box-shadow:0 20px 40px rgba(0,0,0,.08)}
.has-mega:hover .mega,.has-mega:focus-within .mega{opacity:1;visibility:visible;transform:none}
.mega a.ml{display:block;padding:5px 0;font-size:14px;color:#6A5F4E;text-transform:none;letter-spacing:0;font-weight:400;transition:color .2s,padding .2s}
.mega a.ml:hover{color:#765338;padding-inline-start:6px}
.mega h4{font-family:'TM Serif',Georgia,serif;font-size:18px;margin-bottom:8px;text-transform:none;letter-spacing:0}
.shrunk{height:68px!important}
.shrunk .nav-link{padding:22px 0}
.shrunk .nav-link:after{bottom:14px}
.shrunk-logo{height:38px!important}
.ico{width:40px;height:40px;display:inline-flex;align-items:center;justify-content:center;position:relative;border-radius:50%;transition:background .2s;cursor:pointer}
.ico:hover{background:#DCD6CB}
.ico svg{width:22px;height:22px}
.cnt{position:absolute;top:2px;inset-inline-end:0;background:#765338;color:#fff;font-size:10px;min-width:16px;height:16px;border-radius:99px;display:flex;align-items:center;justify-content:center}
#search{position:fixed;inset:0;z-index:80;background:rgba(34,34,34,.92);display:none;align-items:flex-start;justify-content:center;padding:14vh 20px}
#search.open{display:flex}
.chip{border:1px solid #B7B2A6;padding:8px 14px;font-size:13px;border-radius:2px;background:#fff;transition:all .2s}
.chip:hover{border-color:#222}
.field{display:block;width:100%;border:1px solid #4a4640;background:transparent;padding:14px 16px;font-size:15px;color:#F4F0E9;border-radius:2px;transition:border-color .2s}
.field::placeholder{color:#878073}
.field:focus{outline:none;border-color:#C19A6B}
.cta-h{position:relative;overflow:hidden;isolation:isolate;display:inline-flex;align-items:center;gap:10px;background:#222;color:#F4F0E9;padding:13px 20px;font-size:11px;letter-spacing:.14em;text-transform:uppercase;font-weight:500;border-radius:2px}
.cta-h:before{content:"";position:absolute;inset:0;background:#765338;transform:translateY(101%);transition:transform .45s cubic-bezier(.2,.7,.2,1);z-index:-1}
.cta-h:hover:before{transform:none}
.cta-h svg{width:16px;height:16px;flex:none;transition:transform .3s}
[dir="rtl"] .cta-h{letter-spacing:0}
[dir="rtl"] .cta-h svg{transform:scaleX(-1)}
.ov{position:absolute;inset:auto 0 0 0;padding:22px;background:linear-gradient(0deg,rgba(34,34,34,.8),transparent);color:#F4F0E9;display:flex;justify-content:space-between;align-items:center;font-family:'TM Serif',Georgia,serif;font-size:22px;z-index:1}
.addc{position:absolute;bottom:14px;inset-inline-end:14px;width:46px;height:46px;border-radius:50%;background:#fff;display:flex;align-items:center;justify-content:center;z-index:2;cursor:pointer;transition:transform .3s,background .2s,opacity .3s}
.addc:hover{background:#222;color:#fff;transform:scale(1.08)}
.addc svg{width:20px;height:20px}
@media (hover:hover){.addc{opacity:0;transform:translateY(10px)}.zoom:hover .addc{opacity:1;transform:none}}
.alt{position:absolute;inset:0;opacity:0;transition:opacity .6s}
.zoom:hover .alt{opacity:1}
.sw{display:inline-flex;gap:5px;margin-inline-start:8px;vertical-align:middle}
.sw i{width:11px;height:11px;border-radius:50%;border:1px solid rgba(0,0,0,.2)}
.reveal{opacity:0;transform:translateY(24px);transition:opacity .85s cubic-bezier(.2,.7,.2,1),transform .85s cubic-bezier(.2,.7,.2,1);transition-delay:calc(var(--i,0)*85ms)}
.reveal.in{opacity:1;transform:none}
.reveal .ph{transform:scale(1.12);transition:transform 1.5s cubic-bezier(.2,.7,.2,1)}
.reveal.in .ph{transform:scale(1)}
.zoom:hover .ph,.reveal.in.zoom:hover .ph{transform:scale(1.05);transition-duration:.9s}
.reveal .badge{transform:translateY(-110%);transition:transform .9s cubic-bezier(.3,1.4,.5,1) .45s}
.reveal.in .badge{transform:none}
.tile{position:relative;overflow:hidden;background:#B7B2A6;display:block;color:#fff}
.tile .ph{position:absolute;inset:0}
.tile video{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;opacity:0;transition:opacity .6s;z-index:1}
.tile.vis video{opacity:1}
.tile .sh{position:absolute;inset:0;z-index:2;pointer-events:none;background:linear-gradient(180deg,rgba(0,0,0,.4),transparent 28%,transparent 72%,rgba(0,0,0,.35))}
.tile .hd{position:absolute;top:16px;inset-inline-start:18px;z-index:4;font-size:15px;text-shadow:0 1px 8px rgba(0,0,0,.4)}
.tile .pp{position:absolute;top:10px;inset-inline-end:12px;z-index:5;width:40px;height:40px;display:flex;align-items:center;justify-content:center}
.tile .pp svg{width:22px;height:22px}
.tile .pp .i-pause{display:none}.tile.pl .pp .i-pause{display:block}.tile.pl .pp .i-play{display:none}
.tile .shop{position:absolute;inset:0;z-index:3;display:flex;align-items:center;justify-content:center;font-size:15px;letter-spacing:.08em;text-transform:uppercase;background:rgba(0,0,0,.42);opacity:0;transition:opacity .35s}
.tile:hover .shop{opacity:1}
@media (hover:none){.tile .shop{inset:auto 12px 12px 12px;padding:9px;font-size:11px;opacity:1;background:rgba(34,34,34,.72);border-radius:2px}}
[dir="rtl"] .tile .shop{letter-spacing:0}
.tnav{width:48px;height:48px;border:1px solid #222;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;transition:all .25s;cursor:pointer}
.tnav:hover{background:#222;color:#F4F0E9;transform:scale(1.06)}
[dir="rtl"] .tnav svg{transform:scaleX(-1)}
.foot-h{display:block;color:#F4F0E9;font-weight:500;margin-bottom:16px;font-size:12px;letter-spacing:.16em;text-transform:uppercase}
.foot-a{display:block;padding:5px 0;transition:color .2s,padding .2s}
.foot-a:hover{color:#F4F0E9;padding-inline-start:4px}
.soc{width:42px;height:42px;border:1px solid #4a4640;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;color:#DCD6CB;transition:all .2s}
.soc:hover{background:#C19A6B;border-color:#C19A6B;color:#222}
.soc svg{width:18px;height:18px}
.top{width:44px;height:44px;border:1px solid #4a4640;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;color:#DCD6CB;transition:all .2s}
.top:hover{background:#C19A6B;border-color:#C19A6B;color:#222;transform:translateY(-3px)}
.fab{width:54px;height:54px;border-radius:50%;display:flex;align-items:center;justify-content:center;transition:transform .3s}
.fab:hover{transform:scale(1.08)}
.fab svg{width:24px;height:24px}
#floatCta.show{opacity:1;pointer-events:auto;transform:none}
.logo-fb{font-family:'TM Serif',Georgia,serif;font-size:30px;line-height:1;white-space:nowrap}
.stars{display:flex;gap:3px}
.stars svg{width:15px;height:15px}
.ba{position:relative;overflow:hidden;aspect-ratio:4/3;user-select:none;background:#B7B2A6;border-radius:2px;touch-action:pan-y}
.ba img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}
.ba-b{position:absolute;inset:0;clip-path:inset(0 50% 0 0)}
.ba-b img{filter:grayscale(.85) brightness(1.08) contrast(.85)}
.ba-h{position:absolute;top:0;bottom:0;left:50%;width:2px;background:#F4F0E9;z-index:3;pointer-events:none}
.ba-h:after{content:"\2194";position:absolute;top:50%;left:50%;width:46px;height:46px;margin:-23px;border-radius:50%;background:#F4F0E9;color:#222;display:flex;align-items:center;justify-content:center;font-size:20px;box-shadow:0 2px 14px rgba(0,0,0,.3)}
.ba input{position:absolute;inset:0;width:100%;height:100%;opacity:0;cursor:ew-resize;z-index:4;margin:0}
.ba .lb{position:absolute;top:14px;z-index:3;background:rgba(34,34,34,.7);color:#F4F0E9;font-size:11px;letter-spacing:.14em;text-transform:uppercase;padding:5px 12px;border-radius:99px;pointer-events:none}
.fphoto{position:relative;min-height:460px;overflow:hidden;background:#222}
.fphoto>img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}
.fphoto:before{content:"";position:absolute;inset:0;z-index:1;background:linear-gradient(180deg,rgba(34,34,34,.35),rgba(34,34,34,.88))}
.fphoto>div{position:relative;z-index:2}
.fphoto .field{background:rgba(244,240,233,.12);border-color:rgba(244,240,233,.4)}

.ad-wrap{position:relative;overflow:hidden;border-radius:4px;background:#222;min-height:300px}
.ad-slide{position:absolute;inset:0;opacity:0;visibility:hidden;transition:opacity .7s ease,transform .9s ease;transform:scale(1.03);display:flex;align-items:center}
.ad-slide.on{position:relative;opacity:1;visibility:visible;transform:scale(1)}
.ad-slide>img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;z-index:0}
.ad-slide:before{content:"";position:absolute;inset:0;z-index:1;background:linear-gradient(90deg,rgba(26,25,23,.88) 0%,rgba(26,25,23,.55) 55%,rgba(26,25,23,.25) 100%)}
[dir="rtl"] .ad-slide:before{background:linear-gradient(270deg,rgba(26,25,23,.88) 0%,rgba(26,25,23,.55) 55%,rgba(26,25,23,.25) 100%)}
.ad-dot{width:28px;height:3px;background:rgba(244,240,233,.35);border-radius:99px;transition:all .3s;cursor:pointer}
.ad-dot.on{width:48px;background:#C19A6B}

.cat-tab{padding:10px 20px;border:1px solid #DCD6CB;border-radius:99px;font-size:13px;font-weight:500;color:#6A5F4E;background:#fff;transition:all .25s;cursor:pointer}
.cat-tab:hover{border-color:#222;color:#222}
.cat-tab.on{background:#222;color:#F4F0E9;border-color:#222}
.cat-item{transition:opacity .35s ease,transform .35s ease}
.cat-item.hide{display:none}
.cat-item.pop{animation:catPop .45s cubic-bezier(.2,.7,.2,1) both}
@keyframes catPop{from{opacity:0;transform:translateY(14px) scale(.97)}to{opacity:1;transform:none}}

.rev-sec{background:linear-gradient(180deg,#1F1E1C 0%,#262421 55%,#1D1C1A 100%);position:relative;overflow:hidden}
.rev-glow{position:absolute;width:620px;height:620px;border-radius:50%;background:radial-gradient(circle,rgba(193,154,107,.16),transparent 65%);pointer-events:none;top:-180px;inset-inline-end:-140px}
.rev-glow-2{position:absolute;width:520px;height:520px;border-radius:50%;background:radial-gradient(circle,rgba(118,83,56,.18),transparent 65%);pointer-events:none;bottom:-180px;inset-inline-start:-120px}
.rev-marquee{position:relative;overflow:hidden;mask-image:linear-gradient(90deg,transparent,#000 6%,#000 94%,transparent);-webkit-mask-image:linear-gradient(90deg,transparent,#000 6%,#000 94%,transparent)}
.rev-track{display:flex;gap:22px;width:max-content;padding:18px 0 28px;animation:revLtr 42s linear infinite}
[dir="rtl"] .rev-track{animation-name:revRtl}
.rev-marquee:hover .rev-track,.rev-marquee:focus-within .rev-track{animation-play-state:paused}
@keyframes revLtr{0%{transform:translateX(0)}100%{transform:translateX(-50%)}}
@keyframes revRtl{0%{transform:translateX(0)}100%{transform:translateX(50%)}}
.rev-card{flex:none;width:min(84vw,400px);position:relative;padding:30px;border-radius:14px;background:linear-gradient(160deg,rgba(244,240,233,.08),rgba(244,240,233,.02));border:1px solid rgba(244,240,233,.12);backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px);display:flex;flex-direction:column;justify-content:space-between;min-height:310px;transition:transform .45s cubic-bezier(.2,.7,.2,1),border-color .4s,box-shadow .45s}
.rev-card:before{content:"";position:absolute;top:0;inset-inline:28px;height:2px;background:linear-gradient(90deg,transparent,#C19A6B,transparent);opacity:.4;transition:opacity .4s,inset .4s}
.rev-card:hover{transform:translateY(-10px) scale(1.015);border-color:rgba(193,154,107,.55);box-shadow:0 26px 60px rgba(0,0,0,.45)}
.rev-card:hover:before{opacity:1;inset-inline:12px}
.rev-card .qm{font-family:'TM Serif',Georgia,serif;font-size:66px;line-height:.7;color:#C19A6B;opacity:.75;display:block;margin-bottom:8px}
.rev-card q{quotes:none;font-family:'TM Serif',Georgia,serif;font-size:21px;line-height:1.55;color:#F4F0E9;display:block}
.rev-av{width:46px;height:46px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-family:'TM Serif',Georgia,serif;font-size:19px;background:linear-gradient(135deg,#C19A6B,#765338);color:#222;font-weight:700;flex:none;box-shadow:0 0 0 3px rgba(193,154,107,.2)}
.rev-tag{display:inline-flex;align-items:center;gap:6px;font-size:11px;letter-spacing:.1em;text-transform:uppercase;color:#C19A6B;border:1px solid rgba(193,154,107,.35);border-radius:99px;padding:4px 12px;background:rgba(193,154,107,.08)}
[dir="rtl"] .rev-tag{letter-spacing:0;text-transform:none}
.rev-pulse{width:7px;height:7px;border-radius:50%;background:#C19A6B;box-shadow:0 0 0 0 rgba(193,154,107,.7);animation:rpulse 2.2s infinite}
@keyframes rpulse{0%{box-shadow:0 0 0 0 rgba(193,154,107,.7)}70%{box-shadow:0 0 0 8px rgba(193,154,107,0)}100%{box-shadow:0 0 0 0 rgba(193,154,107,0)}}

.calc-sec{background:radial-gradient(ellipse at 20% 0%,#FAF7F2 0%,#EFE9DF 100%);position:relative;overflow:hidden}
.studio-shell{background:#FFFFFF;border:1px solid #E2DBD0;border-radius:22px;overflow:hidden;box-shadow:0 32px 80px rgba(34,34,34,.09)}
.wall-stage{background:radial-gradient(ellipse at 50% 15%,#F4EFE6 0%,#E2D9CB 100%);position:relative;overflow:hidden;min-height:460px;display:flex;align-items:center;justify-content:center;padding:34px 28px 60px 62px;user-select:none;touch-action:none}
.wall-stage:before{content:"";position:absolute;inset:0;background:radial-gradient(circle at 50% 0%,rgba(255,255,255,.65),transparent 55%);pointer-events:none}
.arch-room{position:relative;display:flex;flex-direction:column;align-items:center}
.wall-box{position:relative;background:#D3C4AE;box-shadow:0 22px 50px rgba(34,34,34,.18),0 0 0 1px rgba(34,34,34,.06);transition:width .16s ease-out,height .16s ease-out;overflow:visible}
.wall-box.dragging{transition:none;box-shadow:0 26px 60px rgba(118,83,56,.32)}
.wall-frame{position:absolute;inset:0;overflow:hidden;background:#D3C4AE}
.wall-bg{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;pointer-events:none;transition:opacity .35s ease}
.wall-strips{position:absolute;inset:0;pointer-events:none;background-image:repeating-linear-gradient(90deg,transparent 0 60px,rgba(34,34,34,.12) 60px 61px);mix-blend-mode:multiply;opacity:.45}
.wall-spot{position:absolute;inset:0;pointer-events:none;background:radial-gradient(ellipse at 50% -10%,rgba(255,252,245,.32),transparent 62%),linear-gradient(180deg,rgba(0,0,0,.05) 0%,transparent 18%,transparent 82%,rgba(0,0,0,.22) 100%)}
.wall-baseboard{position:absolute;left:0;right:0;bottom:0;height:8px;background:linear-gradient(180deg,#F7F3EC,#DDD5C8);border-top:1px solid rgba(0,0,0,.08);z-index:2;pointer-events:none}
.arch-floor{height:36px;width:calc(100% + 44px);background:repeating-linear-gradient(90deg,rgba(118,83,56,.08) 0 42px,rgba(34,34,34,.08) 42px 43px),linear-gradient(180deg,#A59078 0%,#C2B09B 100%);clip-path:polygon(22px 0,calc(100% - 22px) 0,100% 100%,0 100%);position:relative;z-index:2;box-shadow:0 12px 26px rgba(34,34,34,.12)}
.arch-sofa{position:absolute;bottom:-14px;left:50%;transform:translateX(-50%);z-index:4;pointer-events:none;transition:width .2s ease-out;filter:drop-shadow(0 12px 16px rgba(24,22,20,.32))}

.dim-v{position:absolute;top:0;bottom:0;left:-34px;width:14px;display:flex;align-items:center;justify-content:center;pointer-events:none}
.dim-v:before{content:"";position:absolute;top:0;bottom:0;left:50%;width:1.5px;background:#765338;transform:translateX(-50%)}
.dim-v:after{content:"";position:absolute;top:0;bottom:0;left:0;right:0;border-top:1.5px solid #765338;border-bottom:1.5px solid #765338}
.dim-v-lbl{position:relative;z-index:2;background:#EAE2D6;color:#222;font-size:12px;font-weight:600;padding:3px 10px;border-radius:99px;border:1px solid rgba(118,83,56,.25);white-space:nowrap;transform:rotate(-90deg)}

.dim-h{position:absolute;left:0;right:0;bottom:-40px;height:14px;display:flex;align-items:center;justify-content:center;pointer-events:none}
.dim-h:before{content:"";position:absolute;left:0;right:0;top:50%;height:1.5px;background:#765338;transform:translateY(-50%)}
.dim-h:after{content:"";position:absolute;left:0;right:0;top:0;bottom:0;border-left:1.5px solid #765338;border-right:1.5px solid #765338}
.dim-h-lbl{position:relative;z-index:2;background:#EAE2D6;color:#222;font-size:12px;font-weight:600;padding:2px 12px;border-radius:99px;border:1px solid rgba(118,83,56,.25);white-space:nowrap}

.drag-h,.drag-w{position:absolute;z-index:10;display:flex;align-items:center;justify-content:center;background:#222;color:#F4F0E9;border:2px solid #F4F0E9;box-shadow:0 6px 18px rgba(0,0,0,.28);transition:transform .2s,background .2s;touch-action:none}
.drag-h{top:-15px;left:50%;transform:translateX(-50%);width:40px;height:28px;border-radius:99px;cursor:ns-resize}
.drag-w{right:-15px;top:50%;transform:translateY(-50%);width:28px;height:40px;border-radius:99px;cursor:ew-resize}
.drag-h:hover,.drag-w:hover,.wall-box.dragging .drag-h,.wall-box.dragging .drag-w{background:#765338}
.drag-h:hover{transform:translateX(-50%) scale(1.1)}
.drag-w:hover{transform:translateY(-50%) scale(1.1)}

.calc-range{-webkit-appearance:none;appearance:none;width:100%;height:4px;background:#E2DBD0;border-radius:99px;outline:none}
.calc-range::-webkit-slider-thumb{-webkit-appearance:none;appearance:none;width:18px;height:18px;border-radius:50%;background:#765338;border:3px solid #FFF;box-shadow:0 2px 8px rgba(34,34,34,.28);cursor:pointer;transition:transform .2s}
.calc-range::-webkit-slider-thumb:hover{transform:scale(1.18)}
.preset-btn{padding:6px 12px;border-radius:99px;border:1px solid #E2DBD0;background:#FAF7F2;font-size:11px;font-weight:500;color:#6A5F4E;transition:all .2s;cursor:pointer}
.preset-btn:hover,.preset-btn.on{background:#222;color:#F4F0E9;border-color:#222}
.mat-opt{border:1.5px solid #E6DFD5;border-radius:12px;padding:13px 14px;text-align:start;background:#FAF8F5;transition:all .25s;cursor:pointer;position:relative}
.mat-opt:hover{border-color:#B7B2A6;background:#FFF}
.mat-opt.on{border-color:#765338;background:#FFF;box-shadow:0 8px 22px rgba(118,83,56,.12)}
.mat-opt.on:after{content:"✓";position:absolute;top:10px;inset-inline-end:12px;width:20px;height:20px;border-radius:50%;background:#765338;color:#fff;font-size:11px;display:flex;align-items:center;justify-content:center}
.des-opt{position:relative;border-radius:10px;overflow:hidden;border:2px solid transparent;aspect-ratio:1/1;cursor:pointer;transition:all .25s;background:#222;padding:0}
.des-opt img{width:100%;height:100%;object-fit:cover;transition:transform .4s}
.des-opt:hover img{transform:scale(1.1)}
.des-opt.on{border-color:#765338;box-shadow:0 0 0 2px rgba(118,83,56,.22),0 8px 18px rgba(0,0,0,.16)}
.des-opt span{position:absolute;inset:auto 0 0 0;padding:4px 5px;font-size:10px;color:#F4F0E9;background:linear-gradient(0deg,rgba(20,20,18,.9),transparent);text-align:center;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}

.sw-toggle{position:relative;width:42px;height:24px;flex:none}
.sw-toggle input{opacity:0;width:0;height:0}
.sw-slider{position:absolute;inset:0;background:#DCD6CB;border-radius:99px;transition:.25s;cursor:pointer}
.sw-slider:before{content:"";position:absolute;width:18px;height:18px;left:3px;top:3px;background:#fff;border-radius:50%;transition:.25s;box-shadow:0 1px 4px rgba(0,0,0,.2)}
.sw-toggle input:checked+.sw-slider{background:#765338}
.sw-toggle input:checked+.sw-slider:before{transform:translateX(18px)}

.reels-sec{background:radial-gradient(circle at 50% 20%,#2E2A25 0%,#1B1A18 70%);position:relative;overflow:hidden}
.reels-stage{position:relative;perspective:1200px}
.rl-s{display:flex;gap:26px;overflow-x:auto;overflow-y:hidden;scroll-snap-type:x mandatory;scrollbar-width:none;padding:34px calc(50% - min(68vw,310px)/2) 48px;overscroll-behavior-x:contain}
.rl-s::-webkit-scrollbar{display:none}
.reel{flex:none;width:min(68vw,310px);aspect-ratio:9/16;scroll-snap-align:center;position:relative;border-radius:30px;overflow:hidden;background:#2B2A28;border:1px solid rgba(244,240,233,.16);transform:scale(.84);opacity:.48;filter:brightness(.75);cursor:pointer;transition:transform .65s cubic-bezier(.2,.7,.2,1),opacity .6s,filter .6s,box-shadow .6s,border-color .6s;color:#F4F0E9}
.reel.act{transform:scale(1.03);opacity:1;filter:brightness(1);border-color:rgba(193,154,107,.75);box-shadow:0 34px 80px rgba(0,0,0,.65),0 0 0 1px rgba(193,154,107,.35)}
.reel .ph,.reel video{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}
.reel video{opacity:0;transition:opacity .6s;z-index:1}
.reel.vis video{opacity:1}
.rsh{position:absolute;inset:0;z-index:2;pointer-events:none;background:linear-gradient(180deg,rgba(0,0,0,.52),transparent 25%,transparent 55%,rgba(0,0,0,.85))}
.rpg{position:absolute;top:10px;inset-inline:14px;height:2px;background:rgba(244,240,233,.3);z-index:4;border-radius:2px;overflow:hidden}
.rpg i{display:block;height:100%;width:0;background:#F4F0E9}
.rtop{position:absolute;top:22px;inset-inline:14px;z-index:4;display:flex;align-items:center;gap:10px;font-size:14px}
.rav{width:36px;height:36px;border-radius:50%;padding:2px;background:conic-gradient(#C19A6B,#765338,#F4F0E9,#C19A6B);flex:none}
.rav i{display:block;width:100%;height:100%;border-radius:50%;background:#222 url(logo/gray-walls-G-charcoal.png) center/60% no-repeat;border:2px solid #222}
.rf{margin-inline-start:auto;border:1px solid rgba(244,240,233,.7);border-radius:99px;padding:3px 12px;font-size:12px}
.rbot{position:absolute;bottom:0;inset-inline:0;z-index:4;padding:18px}
.rshop{display:inline-flex;gap:6px;align-items:center;margin-top:10px;background:#F4F0E9;color:#222;border-radius:99px;padding:8px 16px;font-size:12px;letter-spacing:.08em;text-transform:uppercase;transition:background .2s}
.rshop:hover{background:#C19A6B}
[dir="rtl"] .rshop{letter-spacing:0}
.reel .pi{position:absolute;inset:0;z-index:3;display:flex;align-items:center;justify-content:center;pointer-events:none;opacity:0;transition:opacity .3s}
.reel:not(.pl) .pi{opacity:.9}
.reel.act:not(.pl) .pi svg{width:56px;height:56px}
.reel .pi svg{width:44px;height:44px;filter:drop-shadow(0 2px 10px rgba(0,0,0,.5))}
.rglow{position:absolute;left:50%;top:56%;width:min(92vw,760px);aspect-ratio:1;transform:translate(-50%,-50%);background:radial-gradient(circle,rgba(193,154,107,.24),transparent 65%);pointer-events:none}
.r-side-btn{position:absolute;top:50%;transform:translateY(-50%);z-index:10;width:54px;height:54px;border-radius:50%;background:rgba(34,34,34,.75);border:1px solid rgba(244,240,233,.35);color:#F4F0E9;display:flex;align-items:center;justify-content:center;backdrop-filter:blur(10px);transition:all .25s;cursor:pointer}
.r-side-btn:hover{background:#C19A6B;border-color:#C19A6B;color:#222;transform:translateY(-50%) scale(1.08)}
.r-dot{width:8px;height:8px;border-radius:99px;background:rgba(244,240,233,.28);transition:all .3s;cursor:pointer}
.r-dot.on{width:30px;background:#C19A6B}
@media (prefers-reduced-motion:reduce){html{scroll-behavior:auto}.hero .rv>*{opacity:1!important;transform:none!important}.reveal{opacity:1;transform:none}.rev-track{animation:none!important;flex-wrap:wrap;width:auto;justify-content:center}*{animation:none!important;transition:none!important}}
</style>
</head>
<body class="bg-cream text-charcoal font-sans antialiased">
<div id="sp" style="position:fixed;top:0;inset-inline:0;height:3px;background:#C19A6B;transform:scaleX(0);transform-origin:left;z-index:90;pointer-events:none"></div>

<div class="bg-bronze text-cream text-center text-[11px] tracking-label uppercase py-2 px-4" data-ar="<?= e((string)$topBar['text_ar']) ?>"><?= e((string)$topBar['text_en']) ?></div>

<header id="header" class="sticky top-0 z-50 bg-cream/95 backdrop-blur border-b border-linen">
  <div class="max-w-[1400px] mx-auto px-5 flex items-center justify-between gap-6 h-[84px] transition-all" id="headerInner">
    <a href="#top" class="shrink-0"><img id="logoFull" src="logo/gray-walls-logo-charcoal.svg" alt="Gray Walls" class="h-[56px] w-auto transition-all"></a>
    <nav class="hidden lg:flex items-center gap-9 text-[12px] tracking-[.12em] uppercase font-medium self-stretch" aria-label="Main">
      <div class="has-mega self-stretch flex items-center">
        <a class="nav-link" href="#collections" data-ar="المجموعات">Collections</a>
        <div class="mega"><div class="max-w-[1400px] mx-auto px-5 py-8 grid grid-cols-2 lg:grid-cols-5 gap-8">
          <div><h4 data-ar="نباتي وزهور">Botanical & Floral</h4><a class="ml" href="#by-category" data-ar="نباتات">Botanical</a><a class="ml" href="#by-category" data-ar="زهور">Flowers</a><a class="ml" href="#by-category" data-ar="أوراق شجر">Leaves</a><a class="ml" href="#by-category" data-ar="استوائي">Tropical</a></div>
          <div><h4 data-ar="طبيعة ومناظر">Landscapes & Nature</h4><a class="ml" href="#by-category" data-ar="غابات">Forest</a><a class="ml" href="#by-category" data-ar="جبال">Mountain</a><a class="ml" href="#by-category" data-ar="بحر">Ocean</a><a class="ml" href="#by-category" data-ar="صحراء وكثبان">Desert & Dunes</a></div>
          <div><h4 data-ar="فن وتجريد">Art & Abstract</h4><a class="ml" href="#by-category" data-ar="تجريدي">Abstract</a><a class="ml" href="#by-category" data-ar="آرت ديكو">Art Deco</a><a class="ml" href="#by-category" data-ar="رخام">Marble</a><a class="ml" href="#by-category" data-ar="خط عربي">Arabic Calligraphy</a></div>
          <div><h4 data-ar="حسب الغرفة">By Room</h4><a class="ml" href="#by-category" data-ar="غرفة معيشة">Living room</a><a class="ml" href="#by-category" data-ar="غرفة نوم">Bedroom</a><a class="ml" href="#by-category" data-ar="غرف الأطفال">Kids room</a><a class="ml" href="#by-category" data-ar="فنادق ومطاعم">Hotels & Restaurants</a></div>
          <div class="flex flex-col gap-3">
            <a href="categories.php" class="block relative h-[170px] overflow-hidden rounded-sm zoom"><img class="ph" data-u="1448375240586-882707db888b" alt=""><span class="ov" style="font-size:18px" data-ar="المجموعات">Collections</span></a>
          </div>
        </div></div>
      </div>
      <div class="self-stretch flex items-center"><a class="nav-link" href="#reviews" data-ar="آراء العملاء">Reviews</a></div>
      <div class="self-stretch flex items-center"><a class="nav-link" href="#calculator" data-ar="حاسبة السعر">Calculator</a></div>
      <div class="self-stretch flex items-center"><a class="nav-link" href="#materials" data-ar="الخامات">Materials</a></div>
      <div class="self-stretch flex items-center"><a class="nav-link" href="#projects" data-ar="أعمالنا">Projects</a></div>
      <div class="self-stretch flex items-center"><a class="nav-link" href="#contact" data-ar="تواصل معنا">Contact</a></div>
    </nav>
    <div class="flex items-center gap-1">
      <button id="searchBtn" class="ico" aria-label="Search"><svg viewBox="0 0 24 24" fill="none" stroke="#222" stroke-width="1.5" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg></button>
      <button id="cartBtn" class="ico" aria-label="Cart"><svg viewBox="0 0 24 24" fill="none" stroke="#222" stroke-width="1.5" stroke-linejoin="round"><path d="M5 8h14l-1 12H6z"/><path d="M9 8V6a3 3 0 016 0v2"/></svg><b class="cnt" id="cartCnt"><?= $initialCartCount ?></b></button>
      <button id="langBtn" class="ico" aria-label="Change language / تغيير اللغة"><svg viewBox="0 0 24 24" fill="none" stroke="#222" stroke-width="1.5" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"/></svg></button>
      <a href="product.php" class="cta-h hidden xl:inline-flex"><span data-ar="صمّم جدارك">Design your wall</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg></a>
      <button id="menuBtn" class="lg:hidden p-1" aria-label="Menu" aria-expanded="false"><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="#222" stroke-width="1.5"><path d="M3 7h18M3 12h18M3 17h18"/></svg></button>
    </div>
  </div>
  <div id="mobileMenu" class="hidden lg:hidden border-t border-linen bg-cream">
    <div class="px-5 py-4 flex flex-col text-[13px] tracking-[.12em] uppercase font-medium">
      <a class="py-3 border-b border-linen" href="#collections" data-ar="المجموعات">Collections</a>
      <a class="py-3 border-b border-linen" href="#reviews" data-ar="آراء العملاء">Reviews</a>
      <a class="py-3 border-b border-linen" href="#calculator" data-ar="حاسبة السعر">Calculator</a>
      <a class="py-3 border-b border-linen" href="#materials" data-ar="الخامات">Materials</a>
      <a class="py-3 border-b border-linen" href="#projects" data-ar="أعمالنا">Projects</a>
      <a class="py-3" href="#contact" data-ar="تواصل معنا">Contact</a>
    </div>
  </div>
</header>

<div id="search" role="dialog" aria-label="Search">
  <div class="w-full max-w-2xl">
    <div class="flex items-center gap-3 border-b border-greige pb-3"><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="#F4F0E9" stroke-width="1.5"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg><input id="searchIn" class="flex-1 bg-transparent text-cream text-2xl font-serif outline-none placeholder:text-greige" placeholder="Search designs, styles, materials" data-ar-ph="ابحث عن تصميم أو أسلوب أو خامة"><button id="searchX" class="text-cream text-3xl" aria-label="Close">×</button></div>
    <div class="mt-6 flex flex-wrap gap-2 text-sm"><a href="search.php?category=nature" class="chip">Botanical</a><a href="search.php?category=nature" class="chip">Forest</a><a href="search.php?category=abstract" class="chip">Abstract</a><a href="#materials" class="chip">Vinyl</a><a href="#materials" class="chip">Peel & stick</a></div>
  </div>
</div>

<div class="bg-charcoal text-cream">
  <div class="max-w-[1400px] mx-auto px-5 py-3 grid grid-cols-1 sm:grid-cols-2 items-center gap-3 sm:gap-0">
    <p class="text-center font-serif text-xl sm:border-e sm:border-taupe/60" data-ar="<?= e((string)$seasonOffer['text_ar']) ?>"><?= e((string)$seasonOffer['text_en']) ?></p>
    <div class="flex justify-center gap-6 text-center" id="countdown" data-end="<?= e((string)($seasonOffer['countdown_end'] ?? '2026-12-01T23:59:59+02:00')) ?>">
      <div><b class="block font-serif text-3xl font-medium leading-none" id="cdD">00</b><span class="text-[11px] tracking-[.16em] uppercase text-greige" data-ar="يوم">days</span></div>
      <div><b class="block font-serif text-3xl font-medium leading-none" id="cdH">00</b><span class="text-[11px] tracking-[.16em] uppercase text-greige" data-ar="ساعة">hours</span></div>
      <div><b class="block font-serif text-3xl font-medium leading-none" id="cdM">00</b><span class="text-[11px] tracking-[.16em] uppercase text-greige" data-ar="دقيقة">minutes</span></div>
      <div><b class="block font-serif text-3xl font-medium leading-none" id="cdS">00</b><span class="text-[11px] tracking-[.16em] uppercase text-greige" data-ar="ثانية">seconds</span></div>
    </div>
  </div>
</div>

<main id="top">

<section class="hero relative min-h-[min(92vh,860px)] flex items-center justify-center text-center text-cream px-5 pt-10 pb-32 overflow-hidden">
  <img class="hero-img" src="<?= e(imgUrl((string)$hero['img_src'], 2000)) ?>" loading="eager" alt=""><?php if (!empty($hero['video_src'])): ?><video id="heroVid" muted loop playsinline autoplay preload="metadata"><source src="<?= e(vidUrl((string)$hero['video_src'])) ?>" type="video/mp4"></video><?php endif; ?>
  <div class="relative z-10 max-w-3xl rv">
    <a href="#collections" class="glass inline-flex items-center gap-2 rounded-full px-4 py-2 text-[12px] tracking-[.14em] uppercase mb-6"><span class="w-2 h-2 rounded-full bg-lightbronze"></span><span data-ar="<?= e((string)$hero['pill_ar']) ?>"><?= e((string)$hero['pill_en']) ?></span></a>
    <h1 class="font-serif font-medium text-[clamp(44px,8vw,100px)] leading-[1.05]" data-ar="<?= (string)$hero['title_ar'] ?>"><?= (string)$hero['title_en'] ?></h1>
    <p class="mt-6 text-lg text-linen max-w-xl mx-auto" data-ar="<?= e((string)$hero['subtitle_ar']) ?>"><?= e((string)$hero['subtitle_en']) ?></p>
    <div class="mt-9 flex flex-wrap justify-center gap-3">
      <a href="product.php" class="bg-cream text-charcoal text-[12px] tracking-[.16em] uppercase font-medium px-8 py-4 rounded-sm hover:bg-linen transition-colors" data-ar="صمّم جدارك">Design your wall</a>
      <a href="#calculator" class="border border-cream text-cream text-[12px] tracking-[.16em] uppercase font-medium px-8 py-4 rounded-sm hover:bg-cream hover:text-charcoal transition-colors" data-ar="احسب تكلفة جدارك">Calculate wall cost</a>
    </div>
  </div>
  <a href="#collections" class="absolute z-10 bottom-8 inset-x-0 mx-auto w-fit hidden sm:block" aria-label="Scroll down"><span class="cue block"></span></a>
  <?php if (!empty($hero['video_src'])): ?>
    <button id="heroPP" class="glass absolute z-10 bottom-8 end-6 w-12 h-12 rounded-full flex items-center justify-center" aria-label="Pause video"><svg class="i-pause w-5 h-5" viewBox="0 0 24 24" fill="currentColor"><path d="M6 4h4v16H6zM14 4h4v16h-4z"/></svg><svg class="i-play w-5 h-5 hidden" viewBox="0 0 24 24" fill="currentColor"><path d="M7 4.5v15l13-7.5z"/></svg></button>
  <?php endif; ?>
</section>

<section id="collections" class="py-14 px-5 max-w-[1500px] mx-auto">
  <h2 class="font-serif font-medium text-[clamp(32px,4vw,48px)] mb-6 reveal" data-ar="أشهر الأقسام">Top Categories</h2>
  <div class="grid md:grid-cols-2 gap-5">
    <?php foreach ($topCats as $tc): ?>
      <a href="search.php?category=<?= e((string)$tc['category_slug']) ?>" class="reveal zoom block">
        <div class="relative aspect-[4/5] overflow-hidden">
          <img class="ph" src="<?= e(imgUrl((string)$tc['img_src'], 1400)) ?>" loading="lazy" alt="<?= e((string)$tc['label_en']) ?>">
          <?php if ((int)$tc['discount_pct'] > 0): ?>
            <span class="badge"><?= (int)$tc['discount_pct'] ?>%</span>
          <?php endif; ?>
        </div>
        <div class="flex justify-between items-center pt-4 text-lg"><span data-ar="<?= e((string)$tc['label_ar']) ?>"><?= e((string)$tc['label_en']) ?></span><span class="arrow text-2xl">→</span></div>
      </a>
    <?php endforeach; ?>
  </div>

  <div class="flex items-end justify-between mt-16 mb-6 reveal"><h2 class="font-serif font-medium text-[clamp(32px,4vw,48px)]" data-ar="الأكثر مبيعًا">Top Sellers</h2><a href="search.php" class="text-lg"><span data-ar="عرض الكل">Show all</span> <span class="arrow">→</span></a></div>
  <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-5">
    <?php foreach ($topSellers as $ts): ?>
      <?php
        $tsId = (int)$ts['id'];
        $tsImg = (string)($ts['main_img'] ?: $ts['detail_img']);
        $tsAlt = (string)($ts['alt_img'] ?: $tsImg);
        $tsSw = $allSwatches[$tsId] ?? [];
      ?>
      <div class="reveal zoom">
        <div class="relative aspect-[4/5] overflow-hidden">
          <a href="product.php?slug=<?= e((string)$ts['slug']) ?>&id=<?= $tsId ?>" class="block w-full h-full">
            <img class="ph" src="<?= e(imgUrl($tsImg, 800)) ?>" loading="lazy" alt="<?= e((string)$ts['name_en']) ?>">
            <img class="ph alt" src="<?= e(imgUrl($tsAlt, 800)) ?>" loading="lazy" alt="">
          </a>
          <?php if ((int)$ts['discount_pct'] > 0): ?>
            <span class="badge sm"><?= (int)$ts['discount_pct'] ?>%</span>
          <?php endif; ?>
          <button class="addc" data-add="<?= $tsId ?>" aria-label="Add to cart"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"><path d="M5 8h14l-1 12H6z"/><path d="M9 8V6a3 3 0 016 0v2"/></svg></button>
        </div>
        <a href="product.php?slug=<?= e((string)$ts['slug']) ?>&id=<?= $tsId ?>" class="block pt-4">
          <span class="font-serif text-xl" data-ar="<?= e((string)$ts['name_ar']) ?>"><?= e((string)$ts['name_en']) ?></span>
          <?php if ($tsSw): ?>
            <span class="sw">
              <?php foreach ($tsSw as $hex): ?><i style="background:<?= e($hex) ?>"></i><?php endforeach; ?>
            </span>
          <?php endif; ?>
          <br>
          <?php if (!empty($ts['old_price'])): ?>
            <b class="font-normal text-[#B3261E]"><?= (int)round((float)$ts['base_price']) ?> <span data-ar="جنيه/م²">EGP/m²</span></b> <s class="text-taupe text-sm">(<?= (int)round((float)$ts['old_price']) ?>)</s>
          <?php else: ?>
            <b class="font-normal text-charcoal"><?= (int)round((float)$ts['base_price']) ?> <span data-ar="جنيه/م²">EGP/m²</span></b>
          <?php endif; ?>
        </a>
      </div>
    <?php endforeach; ?>
  </div>

  <?php if ($promoAds): ?>
  <div id="promoAd" class="ad-wrap mt-14 reveal">
    <?php foreach ($promoAds as $idx => $ad): ?>
      <div class="ad-slide<?= $idx === 0 ? ' on' : '' ?>">
        <img src="<?= e(imgUrl((string)$ad['img_src'], 1800)) ?>" loading="lazy" alt="<?= e((string)$ad['title_en']) ?>">
        <div class="relative z-10 w-full px-7 sm:px-14 py-12 sm:py-16 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-6 text-cream">
          <div class="max-w-xl">
            <span class="inline-flex items-center gap-2 text-[11px] tracking-[.2em] uppercase text-lightbronze border border-lightbronze/50 rounded-full px-3.5 py-1 mb-4" data-ar="<?= e((string)$ad['badge_ar']) ?>"><?= e((string)$ad['badge_en']) ?></span>
            <h3 class="font-serif font-medium text-[clamp(28px,4vw,46px)] leading-[1.1]" data-ar="<?= e((string)$ad['title_ar']) ?>"><?= e((string)$ad['title_en']) ?></h3>
            <p class="mt-3 text-linen/90 text-base sm:text-lg" data-ar="<?= e((string)$ad['desc_ar']) ?>"><?= e((string)$ad['desc_en']) ?></p>
          </div>
          <div class="shrink-0 flex flex-wrap gap-3">
            <a href="<?= e((string)$ad['btn1_href']) ?>" class="bg-cream text-charcoal text-[12px] tracking-[.16em] uppercase font-medium px-8 py-4 rounded-sm hover:bg-lightbronze transition-colors" data-ar="<?= e((string)$ad['btn1_ar']) ?>"><?= e((string)$ad['btn1_en']) ?></a>
            <?php if (!empty($ad['btn2_en']) && !empty($ad['btn2_href'])): ?>
              <a href="<?= e((string)$ad['btn2_href']) ?>" class="border border-cream/70 text-cream text-[12px] tracking-[.16em] uppercase font-medium px-7 py-4 rounded-sm hover:bg-cream hover:text-charcoal transition-colors" data-ar="<?= e((string)$ad['btn2_ar']) ?>"><?= e((string)$ad['btn2_en']) ?></a>
            <?php endif; ?>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
    <div class="absolute bottom-4 inset-x-0 z-10 flex items-center justify-center gap-2" id="adDots">
      <?php foreach ($promoAds as $idx => $_): ?>
        <button class="ad-dot<?= $idx === 0 ? ' on' : '' ?>" data-ad="<?= $idx ?>" aria-label="Slide <?= $idx + 1 ?>"></button>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

  <div id="by-category" class="mt-16">
    <div class="flex flex-col md:flex-row md:items-end justify-between gap-5 mb-7 reveal">
      <div>
        <p class="eyebrow" data-ar="تسوّق حسب التصنيف">Shop by Category</p>
        <h2 class="font-serif font-medium text-[clamp(30px,4vw,46px)] leading-[1.1]" data-ar="منتجاتنا حسب التصنيف">Browse by Collection</h2>
      </div>
      <div class="flex flex-wrap gap-2" id="catTabs">
        <button class="cat-tab on" data-cat="all" data-ar="الكل">All</button>
        <button class="cat-tab" data-cat="nature" data-ar="طبيعة ونباتات">Nature</button>
        <button class="cat-tab" data-cat="abstract" data-ar="فن وتجريدي">Abstract</button>
        <button class="cat-tab" data-cat="kids" data-ar="غرف الأطفال">Kids</button>
        <button class="cat-tab" data-cat="marble" data-ar="رخام وفخامة">Marble</button>
      </div>
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-5" id="catGrid">
      <?php foreach ($catProducts as $cp): ?>
        <?php
          $cpId = (int)$cp['id'];
          $cpImg = (string)($cp['main_img'] ?: $cp['detail_img']);
          $cpAlt = (string)($cp['alt_img'] ?: $cpImg);
          $cpSw = $allSwatches[$cpId] ?? [];
        ?>
        <div class="cat-item reveal zoom" data-cat="<?= e((string)$cp['cat_slug']) ?>">
          <div class="relative aspect-[4/5] overflow-hidden">
            <a href="product.php?slug=<?= e((string)$cp['slug']) ?>&id=<?= $cpId ?>" class="block w-full h-full">
              <img class="ph" src="<?= e(imgUrl($cpImg, 800)) ?>" loading="lazy" alt="<?= e((string)$cp['name_en']) ?>">
              <img class="ph alt" src="<?= e(imgUrl($cpAlt, 800)) ?>" loading="lazy" alt="">
            </a>
            <?php if ((int)$cp['discount_pct'] > 0): ?>
              <span class="badge sm"><?= (int)$cp['discount_pct'] ?>%</span>
            <?php endif; ?>
            <button class="addc" data-add="<?= $cpId ?>" aria-label="Add to cart"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"><path d="M5 8h14l-1 12H6z"/><path d="M9 8V6a3 3 0 016 0v2"/></svg></button>
          </div>
          <a href="product.php?slug=<?= e((string)$cp['slug']) ?>&id=<?= $cpId ?>" class="block pt-4">
            <span class="text-[11px] uppercase tracking-[.14em] text-bronze" data-ar="<?= e((string)$cp['cat_ar']) ?>"><?= e((string)$cp['cat_en']) ?></span><br>
            <span class="font-serif text-xl" data-ar="<?= e((string)$cp['name_ar']) ?>"><?= e((string)$cp['name_en']) ?></span>
            <?php if ($cpSw): ?>
              <span class="sw">
                <?php foreach ($cpSw as $hex): ?><i style="background:<?= e($hex) ?>"></i><?php endforeach; ?>
              </span>
            <?php endif; ?>
            <br>
            <?php if (!empty($cp['old_price'])): ?>
              <b class="font-normal text-[#B3261E]"><?= (int)round((float)$cp['base_price']) ?> <span data-ar="جنيه/م²">EGP/m²</span></b> <s class="text-taupe text-sm">(<?= (int)round((float)$cp['old_price']) ?>)</s>
            <?php else: ?>
              <b class="font-normal text-charcoal"><?= (int)round((float)$cp['base_price']) ?> <span data-ar="جنيه/م²">EGP/m²</span></b>
            <?php endif; ?>
          </a>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section id="reviews" class="rev-sec py-20 text-cream">
  <div class="rev-glow"></div>
  <div class="rev-glow-2"></div>
  <div class="relative max-w-[1400px] mx-auto px-5 mb-10 flex flex-col md:flex-row md:items-end justify-between gap-6 reveal">
    <div>
      <p class="eyebrow !text-lightbronze" data-ar="آراء العملاء">Client Stories</p>
      <h2 class="font-serif font-medium text-[clamp(34px,5vw,56px)] leading-[1.08]" data-ar="اللي قالوه عننا">What clients say</h2>
    </div>
    <div class="glass rounded-full px-5 py-3 inline-flex items-center gap-4 self-start md:self-auto">
      <span class="rev-pulse"></span>
      <div class="flex items-center gap-2">
        <b class="font-serif text-2xl text-cream">4.9</b>
        <span class="stars text-lightbronze"></span>
      </div>
      <span class="text-xs text-linen/80 border-s border-linen/20 ps-3" data-ar="+٢٥٠ جدار منفذ">250+ Custom Walls</span>
    </div>
  </div>

  <div class="rev-marquee relative">
    <div class="rev-track" id="revTrack">
      <?php foreach ($reviews as $rv): ?>
        <figure class="rev-card">
          <div>
            <div class="flex items-center justify-between mb-4"><span class="stars text-lightbronze"></span><span class="rev-tag" data-ar="<?= e((string)$rv['material_ar']) ?>"><?= e((string)$rv['material_en']) ?></span></div>
            <span class="qm">“</span>
            <q data-ar="<?= e((string)$rv['quote_ar']) ?>"><?= e((string)$rv['quote_en']) ?></q>
          </div>
          <figcaption class="flex items-center gap-3.5 mt-7 pt-5 border-t border-cream/10">
            <span class="rev-av"><?= e((string)$rv['avatar_char']) ?></span>
            <span class="leading-tight"><b class="block font-medium text-cream" data-ar="<?= e((string)$rv['author_ar']) ?>"><?= e((string)$rv['author_en']) ?></b><span class="text-xs text-greige" data-ar="عميل موثّق ✓">Verified Client ✓</span></span>
          </figcaption>
        </figure>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section id="calculator" class="calc-sec py-20 border-b border-linen">
  <div class="max-w-[1400px] mx-auto px-5">
    <div class="reveal mb-10 flex flex-col md:flex-row md:items-end justify-between gap-4">
      <div class="max-w-2xl">
        <p class="eyebrow" data-ar="استوديو المقاس والتكلفة">Wall Size & Cost Studio</p>
        <h2 class="font-serif font-medium text-[clamp(34px,4.8vw,56px)] leading-[1.08]" data-ar="عاين التصميم على جدارك واحسب التكلفة">Measure & estimate your wall</h2>
        <p class="mt-3 text-umber" data-ar="اختار التصميم أو ارفع صورتك، اسحب الأسهم لتعديل العرض والارتفاع وشوف الشكل الواقعي والتكلفة فوراً.">Pick a mural or upload your own, drag the handles to resize the wall, and preview it behind the sofa.</p>
      </div>
      <div class="inline-flex items-center gap-2 text-xs text-bronze bg-white border border-linen px-4 py-2 rounded-full self-start md:self-auto shadow-sm">
        <span class="w-2 h-2 rounded-full bg-bronze animate-pulse"></span>
        <span data-ar="معاينة استوديو تفاعلية">Live interactive room preview</span>
      </div>
    </div>

    <div class="studio-shell reveal">
      <div class="grid lg:grid-cols-12">
        <div class="lg:col-span-7 flex flex-col border-b lg:border-b-0 lg:border-e border-linen">
          <div class="wall-stage flex-1" id="wallStage" dir="ltr">
            <div class="arch-room">
              <div class="wall-box" id="wallBox" style="width:440px;height:290px">
                <div class="dim-v"><span class="dim-v-lbl" id="pillH">260 cm</span></div>
                <div class="wall-frame">
                  <img id="wallBg" class="wall-bg" src="<?= e($defaultCalcImg) ?>" alt="">
                  <div class="wall-strips"></div>
                  <div class="wall-spot"></div>
                  <div class="wall-baseboard"></div>
                </div>
                <button type="button" class="drag-h" id="dragH" aria-label="Drag to resize height" title="Drag up/down for height">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 4v16M8 8l4-4 4 4M8 16l4 4 4-4"/></svg>
                </button>
                <button type="button" class="drag-w" id="dragW" aria-label="Drag to resize width" title="Drag left/right for width">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12h16M8 8l-4 4 4 4M16 8l4 4-4 4"/></svg>
                </button>
                <svg id="archSofa" class="arch-sofa" style="width:54%" viewBox="0 0 360 136" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                  <defs>
                    <linearGradient id="sofaBack" x1="180" y1="14" x2="180" y2="90" gradientUnits="userSpaceOnUse"><stop stop-color="#FCF9F5"/><stop offset="1" stop-color="#E4DCD0"/></linearGradient>
                    <linearGradient id="sofaBase" x1="180" y1="66" x2="180" y2="118" gradientUnits="userSpaceOnUse"><stop stop-color="#EFE8DC"/><stop offset="1" stop-color="#CFC2AF"/></linearGradient>
                    <linearGradient id="sofaArm" x1="0" y1="50" x2="0" y2="116" gradientUnits="userSpaceOnUse"><stop stop-color="#F5EFE6"/><stop offset="1" stop-color="#D5C8B5"/></linearGradient>
                    <linearGradient id="sofaSeat" x1="180" y1="58" x2="180" y2="98" gradientUnits="userSpaceOnUse"><stop stop-color="#FFFFFF"/><stop offset="1" stop-color="#EAE2D6"/></linearGradient>
                    <linearGradient id="pillow" x1="0" y1="0" x2="1" y2="1"><stop stop-color="#C19A6B"/><stop offset="1" stop-color="#765338"/></linearGradient>
                  </defs>
                  <ellipse cx="180" cy="128" rx="148" ry="7" fill="rgba(25,22,18,.24)"/>
                  <rect x="46" y="114" width="7" height="15" rx="2" fill="#3B352F"/>
                  <rect x="307" y="114" width="7" height="15" rx="2" fill="#3B352F"/>
                  <rect x="42" y="16" width="276" height="76" rx="20" fill="url(#sofaBack)" stroke="#B8AA96" stroke-width="1.4"/>
                  <path d="M180 18V84" stroke="#D5CBB9" stroke-width="1.4"/>
                  <rect x="20" y="50" width="36" height="68" rx="12" fill="url(#sofaArm)" stroke="#B8AA96" stroke-width="1.4"/>
                  <rect x="304" y="50" width="36" height="68" rx="12" fill="url(#sofaArm)" stroke="#B8AA96" stroke-width="1.4"/>
                  <rect x="50" y="68" width="260" height="50" rx="10" fill="url(#sofaBase)" stroke="#B8AA96" stroke-width="1.4"/>
                  <rect x="54" y="58" width="124" height="36" rx="10" fill="url(#sofaSeat)" stroke="#CBC0AE" stroke-width="1.2"/>
                  <rect x="182" y="58" width="124" height="36" rx="10" fill="url(#sofaSeat)" stroke="#CBC0AE" stroke-width="1.2"/>
                  <rect x="60" y="34" width="34" height="34" rx="8" transform="rotate(-10 60 34)" fill="url(#pillow)" opacity=".92"/>
                  <rect x="266" y="34" width="34" height="34" rx="8" transform="rotate(10 266 34)" fill="#6A5F4E" opacity=".9"/>
                </svg>
              </div>
              <div class="arch-floor"></div>
              <div class="dim-h"><span class="dim-h-lbl" id="pillW">350 cm</span></div>
            </div>
          </div>

          <div class="bg-charcoal text-cream px-6 sm:px-8 py-6 flex flex-col gap-5">
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-sm border-b border-ink pb-4">
              <div><span class="text-[11px] uppercase tracking-[.12em] text-greige block" data-ar="التصميم">Design</span><b id="resDesign" class="text-base text-lightbronze" data-ar="<?= e((string)$defaultCalcDes['name_ar']) ?>"><?= e((string)$defaultCalcDes['name_en']) ?></b></div>
              <div><span class="text-[11px] uppercase tracking-[.12em] text-greige block" data-ar="مساحة الطباعة">Print Area</span><b id="resBillArea" class="text-base" dir="ltr">10.01 m²</b></div>
              <div><span class="text-[11px] uppercase tracking-[.12em] text-greige block" data-ar="الخامة">Material</span><b id="resMat" class="text-base" data-ar="<?= e((string)$defaultCalcMat['name_ar']) ?>"><?= e((string)$defaultCalcMat['name_en']) ?></b></div>
              <div><span class="text-[11px] uppercase tracking-[.12em] text-greige block" data-ar="سعر المتر">Rate / m²</span><b id="resRate" class="text-base" dir="ltr"><?= (int)round((float)$defaultCalcMat['price_per_m2']) ?> EGP</b></div>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-4">
              <div>
                <span class="text-[11px] tracking-[.16em] uppercase text-lightbronze block" data-ar="التكلفة التقديرية الإجمالية">Estimated Total</span>
                <p class="font-serif text-4xl sm:text-5xl font-medium mt-1 leading-none"><span id="resTotal">6,907</span> <span class="text-lg text-greige" data-ar="جنيه">EGP</span></p>
                <p id="resInstallRow" class="text-xs text-lightbronze mt-1.5" style="display:none"><span data-ar="شامل التركيب:">Includes installation:</span> <b id="resInstallCost" dir="ltr">0 EGP</b></p>
              </div>
              <div class="flex flex-wrap gap-2.5">
                <a id="calcWaBtn" href="https://wa.me/20000000000" target="_blank" rel="noopener" class="bg-[#25D366] text-white text-[12px] tracking-[.12em] uppercase font-medium px-6 py-3.5 rounded-md hover:opacity-90 transition-opacity" data-ar="اطلب واتساب">Order WhatsApp</a>
                <button type="button" id="calcContinueBtn" class="bg-cream text-charcoal text-[12px] tracking-[.12em] uppercase font-medium px-6 py-3.5 rounded-md hover:bg-lightbronze transition-colors cursor-pointer" data-ar="اكمل للسلة">Continue to Cart</button>
              </div>
            </div>
          </div>
        </div>

        <div class="lg:col-span-5 p-6 sm:p-8 flex flex-col justify-between gap-6 bg-white">
          <div>
            <div class="flex items-center justify-between mb-3">
              <p class="text-sm font-semibold text-charcoal" data-ar="١. اختار التصميم">1. Select Mural</p>
              <label class="inline-flex items-center gap-1.5 text-xs text-bronze font-medium cursor-pointer bg-bronze/10 px-3 py-1.5 rounded-full hover:bg-bronze hover:text-white transition-colors">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 16V4M7 9l5-5 5 5M4 20h16"/></svg>
                <span data-ar="ارفع صورتك">Upload yours</span>
                <input id="calcUpload" type="file" accept="image/*" class="hidden">
              </label>
            </div>
            <div class="grid grid-cols-3 sm:grid-cols-6 lg:grid-cols-3 gap-2.5" id="desOpts">
              <?php foreach ($calcDesigns as $idx => $cd): ?>
                <?php $cdSrc = (string)($cd['main_img'] ?: $cd['detail_img']); ?>
                <button type="button" class="des-opt<?= $idx === 0 ? ' on' : '' ?>" data-id="<?= (int)$cd['id'] ?>" data-url="<?= e(imgUrl($cdSrc, 1000)) ?>" data-name-en="<?= e((string)$cd['name_en']) ?>" data-name-ar="<?= e((string)$cd['name_ar']) ?>">
                  <img src="<?= e(imgUrl($cdSrc, 300)) ?>" loading="lazy" alt="<?= e((string)$cd['name_en']) ?>">
                  <span data-ar="<?= e((string)$cd['name_ar']) ?>"><?= e((string)$cd['name_en']) ?></span>
                </button>
              <?php endforeach; ?>
            </div>
          </div>

          <div class="pt-4 border-t border-linen/80">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
              <p class="text-sm font-semibold text-charcoal" data-ar="٢. مقاسات الجدار">2. Wall Dimensions</p>
              <div class="flex gap-1.5" id="sizePresets" dir="ltr">
                <button type="button" class="preset-btn" data-w="300" data-h="260">300×260</button>
                <button type="button" class="preset-btn on" data-w="350" data-h="260">350×260</button>
                <button type="button" class="preset-btn" data-w="450" data-h="280">450×280</button>
              </div>
            </div>
            <div class="grid grid-cols-2 gap-4">
              <div class="bg-cream/50 border border-linen rounded-xl p-3.5">
                <div class="flex justify-between items-baseline mb-1.5">
                  <label for="calcW" class="text-xs font-medium text-umber" data-ar="العرض">Width</label>
                  <span class="font-serif text-xl text-bronze"><b id="calcWVal">350</b> <span class="text-[11px] font-sans text-umber">cm</span></span>
                </div>
                <input id="calcWNum" type="number" min="50" max="1500" value="350" class="w-full bg-white border border-linen px-3 py-2 rounded-md text-sm mb-2.5 focus:outline-none focus:border-bronze" dir="ltr">
                <input id="calcW" type="range" min="50" max="1000" value="350" class="calc-range" dir="ltr">
              </div>
              <div class="bg-cream/50 border border-linen rounded-xl p-3.5">
                <div class="flex justify-between items-baseline mb-1.5">
                  <label for="calcH" class="text-xs font-medium text-umber" data-ar="الارتفاع">Height</label>
                  <span class="font-serif text-xl text-bronze"><b id="calcHVal">260</b> <span class="text-[11px] font-sans text-umber">cm</span></span>
                </div>
                <input id="calcHNum" type="number" min="50" max="800" value="260" class="w-full bg-white border border-linen px-3 py-2 rounded-md text-sm mb-2.5 focus:outline-none focus:border-bronze" dir="ltr">
                <input id="calcH" type="range" min="50" max="600" value="260" class="calc-range" dir="ltr">
              </div>
            </div>
          </div>

          <div class="pt-4 border-t border-linen/80">
            <p class="text-sm font-semibold text-charcoal mb-3" data-ar="٣. اختار الخامة">3. Choose Material</p>
            <div class="grid grid-cols-2 gap-2.5" id="matOpts">
              <?php foreach ($calcMaterials as $idx => $cm): ?>
                <button type="button" class="mat-opt<?= $idx === 0 ? ' on' : '' ?>" data-id="<?= (int)$cm['id'] ?>" data-price="<?= (int)round((float)$cm['price_per_m2']) ?>" data-name-en="<?= e((string)$cm['name_en']) ?>" data-name-ar="<?= e((string)$cm['name_ar']) ?>">
                  <span class="block font-serif text-base font-medium" data-ar="<?= e((string)$cm['name_ar']) ?>"><?= e((string)$cm['name_en']) ?></span>
                  <span class="text-xs text-umber"><?= (int)round((float)$cm['price_per_m2']) ?> <span data-ar="جنيه/م²">EGP/m²</span></span>
                </button>
              <?php endforeach; ?>
            </div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 pt-4 border-t border-linen/80">
            <label class="flex items-center justify-between gap-3 bg-cream/40 border border-linen rounded-xl p-3 cursor-pointer">
              <span class="text-xs"><b class="block font-semibold text-charcoal" data-ar="إضافة التركيب">Add Installation</b><span class="text-umber" data-ar="+١٢٠ جنيه / م²">+120 EGP / m²</span></span>
              <span class="sw-toggle"><input id="calcInstall" type="checkbox"><span class="sw-slider"></span></span>
            </label>
            <label class="flex items-center justify-between gap-3 bg-cream/40 border border-linen rounded-xl p-3 cursor-pointer">
              <span class="text-xs"><b class="block font-semibold text-charcoal" data-ar="هامش قص (+١٠٪)">Safety Margin (+10%)</b><span class="text-umber" data-ar="للجدران غير المستوية">For uneven walls</span></span>
              <span class="sw-toggle"><input id="calcMargin" type="checkbox" checked><span class="sw-slider"></span></span>
            </label>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<section id="materials" class="py-14 bg-cream">
  <div class="max-w-[1400px] mx-auto px-5 mb-8 reveal"><p class="eyebrow" data-ar="خاماتنا">Materials</p><h2 class="font-serif font-medium text-[clamp(32px,4.5vw,52px)] leading-[1.1]" data-ar="منتجاتنا">Our Products</h2></div>
  <div class="grid grid-cols-2 lg:grid-cols-4 gap-1">
    <?php foreach ($materialCards as $mc): ?>
      <a href="product.php" class="zoom block bg-white">
        <div class="h-[300px] lg:h-[440px] overflow-hidden"><img class="ph" src="<?= e(imgUrl((string)$mc['img_src'], 900)) ?>" loading="lazy" alt="<?= e((string)$mc['title_en']) ?>"></div>
        <div class="p-5">
          <div class="flex justify-between"><span class="font-serif text-xl" data-ar="<?= e((string)$mc['title_ar']) ?>"><?= e((string)$mc['title_en']) ?></span><span class="arrow text-bronze">→</span></div>
          <p class="text-sm text-umber" data-ar="<?= e((string)$mc['desc_ar']) ?>"><?= e((string)$mc['desc_en']) ?></p>
        </div>
      </a>
    <?php endforeach; ?>
  </div>
</section>

<section id="before-after" class="py-14 bg-cream">
  <div class="max-w-[1400px] mx-auto px-5">
    <div class="reveal mb-8"><p class="eyebrow" data-ar="قبل وبعد">Before & After</p><h2 class="font-serif font-medium text-[clamp(34px,5vw,56px)] leading-[1.1]" data-ar="اسحب وشوف الفرق">Drag to see the difference</h2></div>
    <div class="grid md:grid-cols-2 gap-5">
      <?php foreach ($beforeAfterList as $ba): ?>
        <div class="reveal">
          <div class="ba" dir="ltr">
            <img src="<?= e(imgUrl((string)$ba['after_img'], 1200)) ?>" loading="lazy" alt="<?= e((string)$ba['caption_en']) ?>">
            <div class="ba-b"><img src="<?= e(imgUrl((string)$ba['before_img'], 1200)) ?>" loading="lazy" alt=""></div>
            <span class="lb" style="left:14px">Before</span><span class="lb" style="right:14px">After</span><span class="ba-h"></span><input type="range" min="0" max="100" value="50" aria-label="Before and after">
          </div>
          <p class="mt-3 font-serif text-xl" data-ar="<?= e((string)$ba['caption_ar']) ?>"><?= e((string)$ba['caption_en']) ?></p>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section id="projects" class="py-14 bg-white">
  <div class="max-w-[1600px] mx-auto px-5">
    <div class="reveal mb-8"><p class="eyebrow" data-ar="أعمالنا">Projects</p><h2 class="font-serif font-medium text-[clamp(34px,5vw,56px)] leading-[1.1]" data-ar="جدران حقيقية، عملاء حقيقيين">Real walls, real spaces</h2><p class="text-umber mt-2" data-ar="صور وفيديوهات من بيوت عملائنا.">Photos and videos from our clients' homes.</p></div>
    <div class="grid grid-cols-2 lg:grid-cols-[1.7fr_1fr_1fr] gap-4 lg:gap-5">
      <?php if ($heroTallTile): ?>
        <figure class="tile reveal col-span-2 lg:col-span-1 aspect-square lg:aspect-auto lg:h-[1000px]"<?= !empty($heroTallTile['video_src']) ? ' data-src="' . e(vidUrl((string)$heroTallTile['video_src'])) . '"' : '' ?>>
          <img class="ph" src="<?= e(imgUrl((string)$heroTallTile['img_src'], 1600)) ?>" loading="lazy" alt="">
          <?php if (!empty($heroTallTile['video_src'])): ?><video muted loop playsinline preload="none"></video><?php endif; ?>
          <span class="sh"></span><span class="hd"><?= e((string)$heroTallTile['handle_label']) ?></span>
          <?php if (!empty($heroTallTile['video_src'])): ?><button class="pp" aria-label="Play or pause"><svg class="i-pause" viewBox="0 0 24 24" fill="currentColor"><path d="M6 4h4v16H6zM14 4h4v16h-4z"/></svg><svg class="i-play" viewBox="0 0 24 24" fill="currentColor"><path d="M7 4.5v15l13-7.5z"/></svg></button><?php endif; ?>
          <a href="product.php" class="shop" data-ar="تسوّق هذا الورق">Shop this wallpaper</a>
        </figure>
      <?php endif; ?>

      <div class="contents lg:grid lg:grid-rows-[5fr_6fr] lg:gap-5 lg:h-[1000px]">
        <?php foreach ([$col2Top, $col2Bot] as $t2): ?>
          <?php if ($t2): ?>
            <figure class="tile reveal aspect-[4/5] lg:aspect-auto"<?= !empty($t2['video_src']) ? ' data-src="' . e(vidUrl((string)$t2['video_src'])) . '"' : '' ?>>
              <img class="ph" src="<?= e(imgUrl((string)$t2['img_src'], 900)) ?>" loading="lazy" alt="">
              <?php if (!empty($t2['video_src'])): ?><video muted loop playsinline preload="none"></video><?php endif; ?>
              <span class="sh"></span><span class="hd"><?= e((string)$t2['handle_label']) ?></span>
              <?php if (!empty($t2['video_src'])): ?><button class="pp" aria-label="Play or pause"><svg class="i-pause" viewBox="0 0 24 24" fill="currentColor"><path d="M6 4h4v16H6zM14 4h4v16h-4z"/></svg><svg class="i-play" viewBox="0 0 24 24" fill="currentColor"><path d="M7 4.5v15l13-7.5z"/></svg></button><?php endif; ?>
              <a href="product.php" class="shop" data-ar="تسوّق هذا الورق">Shop this wallpaper</a>
            </figure>
          <?php endif; ?>
        <?php endforeach; ?>
      </div>

      <div class="contents lg:grid lg:grid-rows-[7fr_5fr] lg:gap-5 lg:h-[1000px]">
        <?php foreach ([$col3Top, $col3Bot] as $t3): ?>
          <?php if ($t3): ?>
            <figure class="tile reveal aspect-[4/5] lg:aspect-auto"<?= !empty($t3['video_src']) ? ' data-src="' . e(vidUrl((string)$t3['video_src'])) . '"' : '' ?>>
              <img class="ph" src="<?= e(imgUrl((string)$t3['img_src'], 900)) ?>" loading="lazy" alt="">
              <?php if (!empty($t3['video_src'])): ?><video muted loop playsinline preload="none"></video><?php endif; ?>
              <span class="sh"></span><span class="hd"><?= e((string)$t3['handle_label']) ?></span>
              <?php if (!empty($t3['video_src'])): ?><button class="pp" aria-label="Play or pause"><svg class="i-pause" viewBox="0 0 24 24" fill="currentColor"><path d="M6 4h4v16H6zM14 4h4v16h-4z"/></svg><svg class="i-play" viewBox="0 0 24 24" fill="currentColor"><path d="M7 4.5v15l13-7.5z"/></svg></button><?php endif; ?>
              <a href="product.php" class="shop" data-ar="تسوّق هذا الورق">Shop this wallpaper</a>
            </figure>
          <?php endif; ?>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</section>

<section id="reels" class="reels-sec py-20 text-cream">
  <div class="rglow"></div>
  <div class="relative max-w-[1400px] mx-auto px-5 text-center reveal">
    <p class="eyebrow !text-lightbronze" data-ar="تابعنا على انستجرام">Follow us on Instagram</p>
    <h2 class="font-serif font-medium text-[clamp(40px,6vw,78px)] leading-[1.04]">@graywalls</h2>
    <p class="text-greige mt-2 max-w-lg mx-auto" data-ar="فيديوهات التركيب وجدران عملائنا. اسحب يمين وشمال وشوف.">Installation videos and client walls. Swipe left or right to watch.</p>
    <div class="mt-6 inline-flex items-center gap-3">
      <a href="https://instagram.com/graywalls" target="_blank" rel="noopener" class="cta-h !bg-cream !text-charcoal"><svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r=".8" fill="currentColor"/></svg><span data-ar="تابعنا">Follow</span></a>
      <button class="tnav !border-cream/40 !text-cream hover:!bg-cream hover:!text-charcoal" id="rmute" aria-label="Sound"><svg class="m-off" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M4 9v6h4l5 4V5L8 9zM17 9l4 6M21 9l-4 6"/></svg><svg class="m-on hidden" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M4 9v6h4l5 4V5L8 9zM16.500 8.500a5 5 0 010 7M19 6a8.500 8.500 0 010 12"/></svg></button>
    </div>
  </div>

  <div class="reels-stage mt-4">
    <button class="r-side-btn start-4 sm:start-8 hidden md:flex" id="rPrev" aria-label="Previous"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M19 12H5M11 6l-6 6 6 6"/></svg></button>
    <button class="r-side-btn end-4 sm:end-8 hidden md:flex" id="rNext" aria-label="Next"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg></button>

    <div class="rl-s relative" id="rs">
      <?php foreach ($reelsList as $rl): ?>
        <article class="reel" data-src="<?= e(vidUrl((string)$rl['video_src'])) ?>">
          <img class="ph" src="<?= e(imgUrl((string)$rl['poster_src'], 600)) ?>" loading="lazy" alt="">
          <video muted loop playsinline preload="none"></video>
          <span class="rsh"></span><span class="rpg"><i></i></span>
          <div class="rtop"><span class="rav"><i></i></span><b class="font-medium"><?= e((string)$rl['handle_label']) ?></b><span class="rf" data-ar="تابع">Follow</span></div>
          <span class="pi"><svg viewBox="0 0 24 24" fill="#F4F0E9"><path d="M7 4.5v15l13-7.5z"/></svg></span>
          <div class="rbot"><p class="font-serif text-xl leading-snug" data-ar="<?= e((string)$rl['title_ar']) ?>"><?= e((string)$rl['title_en']) ?></p><a href="product.php" class="rshop"><span data-ar="تسوّق هذا الورق">Shop this wallpaper</span><span class="arrow">→</span></a></div>
        </article>
      <?php endforeach; ?>
    </div>

    <div class="flex justify-center gap-2 mt-2" id="rDots"></div>
  </div>
</section>

</main>

<footer id="contact" class="bg-charcoal text-greige">
  <div class="grid lg:grid-cols-2">
    <div class="fphoto flex items-end p-8 sm:p-12 text-cream">
      <img src="<?= e(imgUrl('1616486338812-3dadae4b4ace', 1400)) ?>" loading="lazy" alt="">
      <div class="w-full max-w-lg">
        <h2 class="font-serif font-medium text-[clamp(30px,4vw,48px)] leading-[1.1]" data-ar="خلينا نبدأ جدارك الجاي">Let's begin your next wall</h2>
        <p class="mt-3 text-linen" data-ar="سيب إيميلك ونبعتلك مجموعاتنا الجديدة وأفكار للتصميم. من غير إزعاج.">Leave your email for new collections and design ideas. Never noisy.</p>
        <form id="newsForm" class="mt-6 flex flex-col sm:flex-row gap-3" novalidate>
          <label for="email" class="sr-only">Email</label>
          <input id="email" type="email" placeholder="you@email.com" data-ar-ph="إيميلك" class="field flex-1" dir="ltr">
          <button type="submit" class="bg-cream text-charcoal text-[12px] tracking-[.16em] uppercase font-medium px-7 py-4 rounded-sm hover:bg-lightbronze transition-colors cursor-pointer" data-ar="اشترك">Subscribe</button>
        </form>
        <p id="newsMsg" class="mt-3 text-sm text-lightbronze min-h-[1.25rem]" role="status"></p>
      </div>
    </div>
    <div class="px-8 sm:px-12 py-12 flex flex-col justify-between gap-10 text-sm">
      <div class="grid gap-5">
        <div class="flex items-center gap-4"><svg class="w-7 h-7 text-lightbronze shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4"><path d="M3 7h11v9H3zM14 10h4l3 3v3h-7z"/><circle cx="7" cy="17.5" r="1.5"/><circle cx="17" cy="17.5" r="1.5"/></svg><div><b class="block text-cream font-medium" data-ar="توصيل لكل مصر">Delivery across Egypt</b><span data-ar="لحد باب البيت">Right to your door</span></div></div>
        <div class="flex items-center gap-4"><svg class="w-7 h-7 text-lightbronze shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4"><path d="M3 17L17 3l4 4L7 21z"/></svg><div><b class="block text-cream font-medium" data-ar="مطبوع على مقاسك">Made to measure</b><span data-ar="بالسنتيمتر">To the centimetre</span></div></div>
        <div class="flex items-center gap-4"><svg class="w-7 h-7 text-lightbronze shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4"><path d="M4 5h16v11H9l-5 4z"/></svg><div><b class="block text-cream font-medium" data-ar="دعم على الواتساب">WhatsApp support</b><span data-ar="نرد عليك بسرعة">We reply fast</span></div></div>
      </div>
      <div class="grid grid-cols-2 sm:grid-cols-3 gap-8 pt-8 border-t border-ink">
        <div><b class="foot-h" data-ar="تسوّق">Shop</b><a class="foot-a" href="categories.php" data-ar="المجموعات">Collections</a><a class="foot-a" href="#materials" data-ar="الخامات">Materials</a><a class="foot-a" href="#calculator" data-ar="حاسبة السعر">Calculator</a><a class="foot-a" href="product.php" data-ar="صمّم جدارك">Custom Design</a></div>
        <div><b class="foot-h" data-ar="الشركة">Company</b><a class="foot-a" href="#projects" data-ar="أعمالنا">Projects</a><a class="foot-a" href="#reviews" data-ar="آراء العملاء">Reviews</a><a class="foot-a" href="profile.php" data-ar="حسابي">My Profile</a></div>
        <div class="col-span-2 sm:col-span-1"><b class="foot-h" data-ar="تواصل معنا">Contact</b><a class="foot-a" href="mailto:hello@graywalls.com" dir="ltr" style="text-align:start">hello@graywalls.com</a><a class="foot-a" href="tel:+20000000000" dir="ltr" style="text-align:start">+20 000 000 0000</a><span class="foot-a" data-ar="القاهرة · كل يوم ١٠ص – ٨م">Cairo · Daily 10am – 8pm</span></div>
      </div>
    </div>
  </div>
  <div class="border-t border-ink">
    <div class="max-w-[1400px] mx-auto px-5 py-5 flex flex-col md:flex-row justify-between items-center gap-4 text-[12px] text-taupe">
      <img src="logo/gray-walls-logo-cream.svg" alt="Gray Walls" class="h-10 w-auto">
      <div class="flex gap-3">
        <a class="soc" href="https://instagram.com/graywalls" target="_blank" rel="noopener" aria-label="Instagram"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r=".8" fill="currentColor"/></svg></a>
        <a class="soc" href="#" aria-label="Facebook"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M14 8V6.5c0-.8.3-1.2 1.3-1.2H17V2h-2.6C11.6 2 10 3.7 10 6.2V8H8v3.3h2V22h4V11.3h2.7L17 8z"/></svg></a>
        <a class="soc" href="#" aria-label="TikTok"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M16.5 2h-3.2v12.4a2.6 2.6 0 11-2.6-2.6c.3 0 .5 0 .8.1V8.6a5.8 5.8 0 105 5.8V8.2a7 7 0 004 1.3V6.3a4 4 0 01-4-4.3z"/></svg></a>
        <a class="soc" href="https://wa.me/20000000000" aria-label="WhatsApp"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M3 21l1.5-4.5A8.5 8.5 0 1112 20.5a8.5 8.5 0 01-4-1z"/><path d="M9 8.5c0 3.5 3 6.5 6.5 6.5l1-1.5-2-1-1 .7a4 4 0 01-2-2l.7-1-1-2z" fill="currentColor"/></svg></a>
      </div>
      <span class="flex items-center gap-5">© <span id="year"></span> Gray Walls<a href="#" class="hover:text-cream" data-ar="الخصوصية">Privacy</a><a href="#" class="hover:text-cream" data-ar="الشروط">Terms</a><a href="#top" class="top" aria-label="Back to top"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M12 19V5M5 12l7-7 7 7"/></svg></a></span>
    </div>
  </div>
</footer>

<div id="floatCta" class="fixed bottom-5 end-5 z-40 flex flex-col gap-3 opacity-0 pointer-events-none translate-y-3 transition-all">
  <a href="https://wa.me/20000000000" class="fab bg-[#25D366] text-white" aria-label="WhatsApp"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M3 21l1.5-4.5A8.5 8.5 0 1112 20.5a8.5 8.5 0 01-4-1z"/><path d="M9 8.5c0 3.5 3 6.5 6.5 6.5l1-1.5-2-1-1 .7a4 4 0 01-2-2l.7-1-1-2z" fill="currentColor"/></svg></a>
  <a href="product.php" class="fab bg-charcoal text-cream" aria-label="Design your wall"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M3 17L17 3l4 4L7 21z"/><path d="M7 13l2 2M10 10l2 2M13 7l2 2"/></svg></a>
</div>

<script>
(function(){
var $=function(s,c){return(c||document).querySelector(s)};
var $$=function(s,c){return Array.prototype.slice.call((c||document).querySelectorAll(s))};

$$('img').forEach(function(im){
  im.addEventListener('error',function(){im.onerror=null;im.src='assets/wall-art-hires.jpg'});
});

var revTrack=$('#revTrack');
if(revTrack){
  var origCards=revTrack.innerHTML;
  revTrack.innerHTML=origCards+origCards;
}

var header=$('#header'),inner=$('#headerInner'),logo=$('#logoFull'),floatCta=$('#floatCta');
var fullLogo='logo/gray-walls-logo-charcoal.svg',monoLogo='logo/gray-walls-G-charcoal.png',isMono=false;
function onScroll(){
  var y=window.scrollY||0,small=y>80;
  inner.classList.toggle('shrunk',small);
  header.classList.toggle('shrunk',small);
  if(small!==isMono){isMono=small;if(logo){logo.src=small?monoLogo:fullLogo;logo.classList.toggle('shrunk-logo',small)}}
  floatCta.classList.toggle('show',y>600);
}
window.addEventListener('scroll',onScroll,{passive:true});onScroll();

var menuBtn=$('#menuBtn'),menu=$('#mobileMenu');
menuBtn.addEventListener('click',function(){var open=menu.classList.toggle('hidden')===false;menuBtn.setAttribute('aria-expanded',String(open))});
$$('a',menu).forEach(function(a){a.addEventListener('click',function(){menu.classList.add('hidden');menuBtn.setAttribute('aria-expanded','false')})});

var sr=$('#search'),si=$('#searchIn');
function openS(){sr.classList.add('open');setTimeout(function(){si.focus()},50)}
function closeS(){sr.classList.remove('open')}
$('#searchBtn').addEventListener('click',openS);$('#searchX').addEventListener('click',closeS);
sr.addEventListener('click',function(e){if(e.target===sr)closeS()});
$$('a',sr).forEach(function(a){a.addEventListener('click',closeS)});
si.addEventListener('keydown',function(e){
  if(e.key==='Enter'){
    e.preventDefault();
    var q=si.value.trim();
    location.href=q?('search.php?q='+encodeURIComponent(q)):'search.php';
  }
});
document.addEventListener('keydown',function(e){if(e.key==='Escape')closeS()});

var cc=$('#cartCnt');
$('#cartBtn').addEventListener('click',function(){location.href='cart.php'});

function postHome(payload,cb){
  var fd=new FormData();
  Object.keys(payload).forEach(function(k){fd.append(k,payload[k])});
  fetch(window.location.href,{method:'POST',body:fd})
    .then(function(r){return r.json()})
    .then(function(d){if(cb)cb(d)})
    .catch(function(){});
}

$$('[data-add]').forEach(function(b){
  b.addEventListener('click',function(e){
    e.preventDefault();e.stopPropagation();
    var pid=Number(b.getAttribute('data-add'))||0;
    postHome({action:'add_to_cart',product_id:pid},function(d){
      if(d&&d.ok&&cc){
        cc.textContent=d.cart_count;
        cc.animate([{transform:'scale(1)'},{transform:'scale(1.5)'},{transform:'scale(1)'}],{duration:350});
      }
    });
  });
});

var cd=$('#countdown'),endStr=cd?cd.getAttribute('data-end'):'',end=endStr?new Date(endStr).getTime():0;
var cdEls={D:$('#cdD'),H:$('#cdH'),M:$('#cdM'),S:$('#cdS')};
var timer=null;
function pad(n){return n<10?'0'+n:''+n}
function tick(){
  if(!cd||!end)return;
  var d=Math.max(0,end-Date.now()),s=Math.floor(d/1000);
  cdEls.D.textContent=pad(Math.floor(s/86400));cdEls.H.textContent=pad(Math.floor(s%86400/3600));
  cdEls.M.textContent=pad(Math.floor(s%3600/60));cdEls.S.textContent=pad(s%60);
  if(d===0){cd.parentNode.parentNode.style.display='none';clearInterval(timer)}
}
if(end){timer=setInterval(tick,1000);tick()}

var adSlides=$$('.ad-slide'),adDots=$$('.ad-dot'),adIdx=0,adTimer=null;
function showAd(i){
  adIdx=(i+adSlides.length)%adSlides.length;
  adSlides.forEach(function(s,k){s.classList.toggle('on',k===adIdx)});
  adDots.forEach(function(d,k){d.classList.toggle('on',k===adIdx)});
}
if(adSlides.length>1){
  adDots.forEach(function(d){d.addEventListener('click',function(){showAd(Number(d.getAttribute('data-ad')));clearInterval(adTimer);adTimer=setInterval(function(){showAd(adIdx+1)},5500)})});
  adTimer=setInterval(function(){showAd(adIdx+1)},5500);
}

var catTabs=$$('.cat-tab'),catItems=$$('.cat-item');
function filterCat(c){
  catTabs.forEach(function(t){t.classList.toggle('on',t.getAttribute('data-cat')===c)});
  catItems.forEach(function(it){
    var match=c==='all'||it.getAttribute('data-cat')===c;
    it.classList.toggle('hide',!match);
    it.classList.remove('pop');
    if(match){void it.offsetWidth;it.classList.add('pop')}
  });
}
catTabs.forEach(function(t){t.addEventListener('click',function(){filterCat(t.getAttribute('data-cat'))})});

var lang='en',langBtn=$('#langBtn');
$$('[data-ar]').forEach(function(el){el.setAttribute('data-en',el.innerHTML)});
$$('[data-ar-ph]').forEach(function(el){el.setAttribute('data-en-ph',el.getAttribute('placeholder'))});

var calcW=$('#calcW'),calcWNum=$('#calcWNum'),calcWVal=$('#calcWVal');
var calcH=$('#calcH'),calcHNum=$('#calcHNum'),calcHVal=$('#calcHVal');
var calcInstall=$('#calcInstall'),calcMargin=$('#calcMargin');
var matOpts=$$('.mat-opt');
var firstMat=matOpts[0];
var curMat={
  id:firstMat?Number(firstMat.getAttribute('data-id')):1,
  price:firstMat?Number(firstMat.getAttribute('data-price')):690,
  en:firstMat?firstMat.getAttribute('data-name-en'):'Non-woven',
  ar:firstMat?firstMat.getAttribute('data-name-ar'):'نان وفن'
};
var desOpts=$$('.des-opt');
var firstDes=desOpts[0];
var curDes={
  id:firstDes?Number(firstDes.getAttribute('data-id')):1,
  en:firstDes?firstDes.getAttribute('data-name-en'):'Misty Forest',
  ar:firstDes?firstDes.getAttribute('data-name-ar'):'غابة ضبابية'
};
var presetBtns=$$('.preset-btn');
var wallBox=$('#wallBox'),wallBg=$('#wallBg'),archSofa=$('#archSofa'),dragH=$('#dragH'),dragW=$('#dragW');
var shownTotal=6907,totalAnim=0;

function animateTotal(target){
  cancelAnimationFrame(totalAnim);
  var start=shownTotal,diff=target-start,t0=performance.now(),dur=260;
  function step(t){
    var p=Math.min(1,(t-t0)/dur);
    var ease=1-Math.pow(1-p,3);
    shownTotal=Math.round(start+diff*ease);
    $('#resTotal').textContent=shownTotal.toLocaleString();
    if(p<1)totalAnim=requestAnimationFrame(step);
  }
  totalAnim=requestAnimationFrame(step);
}

function updateCalc(){
  var w=Math.max(50,Math.min(1500,Math.round(Number(calcWNum.value)||350)));
  var h=Math.max(50,Math.min(800,Math.round(Number(calcHNum.value)||260)));
  calcWVal.textContent=w;calcHVal.textContent=h;
  calcW.value=Math.min(1000,w);calcH.value=Math.min(600,h);
  presetBtns.forEach(function(b){b.classList.toggle('on',Number(b.getAttribute('data-w'))===w&&Number(b.getAttribute('data-h'))===h)});
  var net=(w*h)/10000;
  var bill=calcMargin.checked?net*1.1:net;
  var matCost=bill*curMat.price;
  var instCost=calcInstall.checked?bill*120:0;
  var total=Math.round(matCost+instCost);
  var ar=lang==='ar';
  var cur=ar?'جنيه':'EGP';
  var dName=ar?curDes.ar:curDes.en;
  $('#resDesign').textContent=dName;
  $('#pillW').textContent=w+' cm';
  $('#pillH').textContent=h+' cm';
  $('#resBillArea').textContent=bill.toFixed(2)+' m²';
  $('#resMat').textContent=ar?curMat.ar:curMat.en;
  $('#resRate').textContent=curMat.price+' '+cur;
  $('#resInstallRow').style.display=calcInstall.checked?'block':'none';
  $('#resInstallCost').textContent=Math.round(instCost).toLocaleString()+' '+cur;
  animateTotal(total);

  var stage=$('#wallStage');
  var maxW=Math.min(580,Math.max(240,stage.clientWidth-105));
  var maxH=Math.min(360,Math.max(260,stage.clientHeight-115));
  var minW=Math.min(maxW,220);
  var minH=Math.min(maxH,175);
  var bw=Math.max(minW,Math.min(maxW,minW+(w/1000)*(maxW-minW)));
  var bh=Math.max(minH,Math.min(maxH,minH+(h/600)*(maxH-minH)));
  wallBox.style.width=Math.round(bw)+'px';
  wallBox.style.height=Math.round(bh)+'px';
  if(archSofa){
    var sofaPct=Math.max(32,Math.min(72,(215/w)*100));
    archSofa.style.width=sofaPct.toFixed(1)+'%';
  }

  var msg=ar
    ?'مرحباً Gray Walls، أريد طلب ورق حائط - التصميم: '+curDes.ar+' - المقاس: '+w+'×'+h+' سم ('+bill.toFixed(2)+' م²) - الخامة: '+curMat.ar+(calcInstall.checked?' مع التركيب':'')+' - التكلفة التقديرية: '+total.toLocaleString()+' جنيه.'
    :'Hello Gray Walls, I would like to order wallpaper - Design: '+curDes.en+' - Size: '+w+'x'+h+' cm ('+bill.toFixed(2)+' m²) - Material: '+curMat.en+(calcInstall.checked?' + Installation':'')+' - Estimated total: '+total.toLocaleString()+' EGP.';
  $('#calcWaBtn').href='https://wa.me/20000000000?text='+encodeURIComponent(msg);
}

$('#calcContinueBtn').addEventListener('click',function(){
  var w=Math.max(50,Math.min(1500,Math.round(Number(calcWNum.value)||350)));
  var h=Math.max(50,Math.min(800,Math.round(Number(calcHNum.value)||260)));
  postHome({
    action:'add_to_cart',
    product_id:curDes.id,
    material_id:curMat.id,
    width_cm:w,
    height_cm:h,
    safety_margin:calcMargin.checked?1:0,
    include_install:calcInstall.checked?1:0
  },function(d){
    if(d&&d.ok){
      window.location.href='cart.php';
    }
  });
});

presetBtns.forEach(function(b){
  b.addEventListener('click',function(){
    calcWNum.value=b.getAttribute('data-w');
    calcHNum.value=b.getAttribute('data-h');
    updateCalc();
  });
});

desOpts.forEach(function(btn){
  btn.addEventListener('click',function(){
    desOpts.forEach(function(b){b.classList.remove('on')});
    btn.classList.add('on');
    curDes={
      id:Number(btn.getAttribute('data-id'))||1,
      en:btn.getAttribute('data-name-en'),
      ar:btn.getAttribute('data-name-ar')
    };
    wallBg.style.opacity='.2';
    setTimeout(function(){
      wallBg.src=btn.getAttribute('data-url');
      wallBg.style.opacity='1';
    },120);
    updateCalc();
  });
});

$('#calcUpload').addEventListener('change',function(e){
  var f=e.target.files&&e.target.files[0];
  if(!f)return;
  var r=new FileReader();
  r.onload=function(ev){
    desOpts.forEach(function(b){b.classList.remove('on')});
    wallBg.src=ev.target.result;
    curDes={id:curDes.id,en:'Custom Upload',ar:'تصميمك الخاص'};
    updateCalc();
  };
  r.readAsDataURL(f);
});

var dragMode=null,startX=0,startY=0,startW=350,startH=260;
function startDrag(mode,e){
  e.preventDefault();
  dragMode=mode;
  startX=e.clientX;startY=e.clientY;
  startW=Number(calcWNum.value)||350;
  startH=Number(calcHNum.value)||260;
  wallBox.classList.add('dragging');
  window.addEventListener('pointermove',onDrag);
  window.addEventListener('pointerup',endDrag);
  window.addEventListener('pointercancel',endDrag);
}
function onDrag(e){
  if(!dragMode)return;
  if(dragMode==='w'){
    var dx=e.clientX-startX;
    var nw=Math.max(50,Math.min(1000,Math.round((startW+dx*3)/5)*5));
    calcWNum.value=nw;
  }else if(dragMode==='h'){
    var dy=startY-e.clientY;
    var nh=Math.max(50,Math.min(600,Math.round((startH+dy*2.5)/5)*5));
    calcHNum.value=nh;
  }
  updateCalc();
}
function endDrag(){
  dragMode=null;
  wallBox.classList.remove('dragging');
  window.removeEventListener('pointermove',onDrag);
  window.removeEventListener('pointerup',endDrag);
  window.removeEventListener('pointercancel',endDrag);
}
if(dragW)dragW.addEventListener('pointerdown',function(e){startDrag('w',e)});
if(dragH)dragH.addEventListener('pointerdown',function(e){startDrag('h',e)});

calcW.addEventListener('input',function(){calcWNum.value=calcW.value;updateCalc()});
calcWNum.addEventListener('input',updateCalc);
calcH.addEventListener('input',function(){calcHNum.value=calcH.value;updateCalc()});
calcHNum.addEventListener('input',updateCalc);
calcInstall.addEventListener('change',updateCalc);
calcMargin.addEventListener('change',updateCalc);
matOpts.forEach(function(btn){
  btn.addEventListener('click',function(){
    matOpts.forEach(function(b){b.classList.remove('on')});
    btn.classList.add('on');
    curMat={
      id:Number(btn.getAttribute('data-id'))||1,
      price:Number(btn.getAttribute('data-price')),
      en:btn.getAttribute('data-name-en'),
      ar:btn.getAttribute('data-name-ar')
    };
    updateCalc();
  });
});

function setLang(l){
  lang=l;var ar=l==='ar';
  document.documentElement.lang=l;document.documentElement.dir=ar?'rtl':'ltr';
  $$('[data-ar]').forEach(function(el){el.innerHTML=el.getAttribute(ar?'data-ar':'data-en')});
  $$('[data-ar-ph]').forEach(function(el){el.setAttribute('placeholder',el.getAttribute(ar?'data-ar-ph':'data-en-ph'))});
  if(langBtn)langBtn.setAttribute('title',ar?'English':'عربي');
  updateCalc();
  try{localStorage.setItem('gw-lang',l)}catch(e){}
}
if(langBtn)langBtn.addEventListener('click',function(){setLang(lang==='en'?'ar':'en')});
updateCalc();
window.addEventListener('resize',updateCalc);

var io='IntersectionObserver' in window?new IntersectionObserver(function(es){es.forEach(function(e){if(e.isIntersecting){e.target.classList.add('in');io.unobserve(e.target)}})},{threshold:.1}):null;
$$('.reveal').forEach(function(el){io?io.observe(el):el.classList.add('in')});
$$('.reveal').forEach(function(el){var i=Array.prototype.indexOf.call(el.parentNode.children,el);el.style.setProperty('--i',Math.min(i,6))});

$('#newsForm').addEventListener('submit',function(e){
  e.preventDefault();
  var v=$('#email').value.trim(),ar=lang==='ar',m=$('#newsMsg');
  if(!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)){m.textContent=ar?'اكتب إيميل صحيح.':'Please enter a valid email.';return}
  postHome({action:'subscribe_newsletter',email:v},function(d){
    if(d&&d.ok){
      m.textContent=ar?'شكرًا. تم الاشتراك.':'Thank you. You are subscribed.';
      e.target.reset();
    }else{
      m.textContent=ar?'اكتب إيميل صحيح.':'Please enter a valid email.';
    }
  });
});

var tiles=$$('.tile[data-src]');
function vPlay(t){var v=t.querySelector('video');if(!v)return;if(!v.src){v.src=t.getAttribute('data-src');v.onerror=function(){v.removeAttribute('src')}}var pr=v.play();if(pr&&pr.then)pr.then(function(){t.classList.add('vis','pl')}).catch(function(){})}
function vPause(t){var v=t.querySelector('video');if(v&&v.src)v.pause();t.classList.remove('pl')}
var vio='IntersectionObserver' in window?new IntersectionObserver(function(es){es.forEach(function(e){var t=e.target;if(e.isIntersecting){if(!t._m)vPlay(t)}else vPause(t)})},{threshold:.5}):null;
tiles.forEach(function(t){vio&&vio.observe(t);var b=t.querySelector('.pp');b&&b.addEventListener('click',function(){if(t.classList.contains('pl')){t._m=true;vPause(t)}else{t._m=false;vPlay(t)}})});

var hv=$('#heroVid'),hp=$('#heroPP');
if(hv){
  hv.addEventListener('playing',function(){hv.classList.add('on')});
  hv.addEventListener('error',function(){hv.remove();hp&&hp.remove()},true);
  var rm=window.matchMedia&&window.matchMedia('(prefers-reduced-motion:reduce)').matches;
  if(rm){hv.removeAttribute('autoplay');hv.pause()}
  var hpUI=function(){if(!hp)return;var pl=!hv.paused;$('.i-pause',hp).classList.toggle('hidden',!pl);$('.i-play',hp).classList.toggle('hidden',pl)};
  if(hp)hp.addEventListener('click',function(){if(hv.paused)hv.play();else hv.pause();hpUI()});
  hv.addEventListener('pause',hpUI);hv.addEventListener('play',hpUI);
}

var STAR='<svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9z"/></svg>';
$$('.stars').forEach(function(el){el.innerHTML=new Array(6).join(STAR)});
$$('.ba').forEach(function(b){var r=$('input',b),bf=$('.ba-b',b),h=$('.ba-h',b);function u(){var v=r.value;bf.style.clipPath='inset(0 '+(100-v)+'% 0 0)';h.style.left=v+'%'}r.addEventListener('input',u);u()});

var pm=window.matchMedia&&window.matchMedia('(prefers-reduced-motion:reduce)').matches;
var spb=$('#sp'),hc=$('.hero .rv'),spT=0;
function spU(){spT=0;var y=window.scrollY||0,h=document.documentElement.scrollHeight-innerHeight;spb.style.transform='scaleX('+(h>0?y/h:0)+')';if(hc&&!pm&&y<1000){hc.style.transform='translateY('+(y*.18)+'px)';hc.style.opacity=Math.max(0,1-y/650)}}
window.addEventListener('scroll',function(){if(!spT)spT=requestAnimationFrame(spU)},{passive:true});spU();

var rs=$('#rs'),rDots=$('#rDots');
if(rs){
  var reels=$$('.reel',rs),rIn=false,rMuted=true,ract=null,rT=0,dots=[];
  reels.forEach(function(c,idx){
    var d=document.createElement('button');
    d.className='r-dot';d.setAttribute('aria-label','Reel '+(idx+1));
    d.addEventListener('click',function(){c.scrollIntoView({behavior:'smooth',inline:'center',block:'nearest'})});
    rDots.appendChild(d);dots.push(d);
  });
  function rplay(c){var v=$('video',c);if(!v)return;if(!v.src){v.src=c.getAttribute('data-src');v.onerror=function(){v.removeAttribute('src')};v.addEventListener('timeupdate',function(){if(v.duration)$('.rpg i',c).style.width=(v.currentTime/v.duration*100)+'%'})}v.muted=rMuted;var pr=v.play();if(pr&&pr.then)pr.then(function(){c.classList.add('vis','pl')}).catch(function(){})}
  function rpause(c){var v=$('video',c);if(v&&v.src)v.pause();c.classList.remove('pl')}
  function rpick(){
    rT=0;var m=rs.getBoundingClientRect(),mid=m.left+m.width/2,best=null,bd=1e9,bi=0;
    reels.forEach(function(c,idx){var b=c.getBoundingClientRect(),d=Math.abs(b.left+b.width/2-mid);if(d<bd){bd=d;best=c;bi=idx}});
    if(best&&best!==ract){
      ract=best;
      reels.forEach(function(c){c.classList.toggle('act',c===best);if(c!==best){rpause(c);c._m=false}});
      dots.forEach(function(d,i){d.classList.toggle('on',i===bi)});
      if(rIn&&!best._m)rplay(best);
    }
  }
  rs.addEventListener('scroll',function(){if(!rT)rT=requestAnimationFrame(rpick)},{passive:true});
  window.addEventListener('resize',rpick);
  if('IntersectionObserver' in window){new IntersectionObserver(function(es){es.forEach(function(e){rIn=e.isIntersecting;if(rIn){if(ract&&!ract._m)rplay(ract)}else reels.forEach(rpause)})},{threshold:.35}).observe(rs)}
  reels.forEach(function(c){c.addEventListener('click',function(e){
    if(e.target.closest('a'))return;
    if(c!==ract){c.scrollIntoView({behavior:'smooth',inline:'center',block:'nearest'});return}
    if(c.classList.contains('pl')){c._m=true;rpause(c)}else{c._m=false;rplay(c)}
  })});
  function rgo(d){var k=document.documentElement.dir==='rtl'?-1:1;rs.scrollBy({left:d*k*(reels[0].offsetWidth+26),behavior:'smooth'})}
  $('#rPrev').addEventListener('click',function(){rgo(-1)});$('#rNext').addEventListener('click',function(){rgo(1)});
  $('#rmute').addEventListener('click',function(){
    rMuted=!rMuted;var v=ract&&$('video',ract);if(v)v.muted=rMuted;
    $('.m-off',this).classList.toggle('hidden',!rMuted);$('.m-on',this).classList.toggle('hidden',rMuted);
  });
  setTimeout(function(){
    var midIdx=Math.floor(reels.length/2)-1;
    if(reels[midIdx])reels[midIdx].scrollIntoView({behavior:'auto',inline:'center',block:'nearest'});
    rpick();
  },60);
}

function fb(im){var sp=document.createElement('span');sp.className='logo-fb';sp.textContent='Gray Walls';if(im.closest('footer'))sp.style.color='#F4F0E9';im.replaceWith(sp)}
$$('img[src^="logo/"]').forEach(function(im){
  if(im.classList.contains('hidden'))return;
  im.addEventListener('error',function(){if(im.id==='logoFull'){logo=null;isMono=true}fb(im)});
  if(im.complete&&im.naturalWidth===0){if(im.id==='logoFull')logo=null;fb(im)}
});

$('#year').textContent=new Date().getFullYear();
var saved=null;try{saved=localStorage.getItem('gw-lang')}catch(e){}
if(saved==='ar')setLang('ar');
})();
</script>
</body>
</html>