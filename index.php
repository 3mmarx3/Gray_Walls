<?php
require_once __DIR__ . '/includes/session.php';
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

require_once __DIR__ . '/includes/home_service.php';
require_once __DIR__ . '/includes/components/product-card.php';
require_once __DIR__ . '/includes/components/custom-wall-designer.php';




if (class_exists('GrayWallsTracking') && isset($pdo)) {
    GrayWallsTracking::init($pdo);
}

if (!function_exists('imgUrl')) {
    function imgUrl(string $src, int $w = 1200): string {
        return function_exists('gwImgUrl') ? (string)gwImgUrl($src, $w) : $src;
    }
}

if (!function_exists('vidUrl')) {
    function vidUrl(string $src): string {
        return function_exists('gwVidUrl') ? (string)gwVidUrl($src) : $src;
    }
}

if (!function_exists('e')) {
    function e($v): string {
        return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    }
}

$sessionId = session_id();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action = (string)$_POST['action'];

    if ($action === 'add_to_cart') {
        try {
            $pid = (int)($_POST['product_id'] ?? 0);
            $cid = (int)($_POST['colorway_id'] ?? 0) ?: null;
            $mid = (int)($_POST['material_id'] ?? 0) ?: null;
            $w = max(50, min(1500, (int)($_POST['width_cm'] ?? 350)));
            $h = max(50, min(800, (int)($_POST['height_cm'] ?? 260)));
            $margin = isset($_POST['safety_margin']) ? (!empty($_POST['safety_margin']) ? 1 : 0) : 1;
            $install = !empty($_POST['include_install']) ? 1 : 0;
            $fromCalculator = !empty($_POST['from_calculator']);
            $customNote = trim((string)($_POST['note'] ?? ''));
            $designName = trim((string)($_POST['design_name'] ?? ''));

            if ($pid <= 0) {
                $firstP = $pdo->query('SELECT id, category_id, sku, name_en, base_price FROM products WHERE is_active = 1 ORDER BY id ASC LIMIT 1')->fetch();
                $pid = $firstP ? (int)$firstP['id'] : 0;
            } else {
                $pStmt = $pdo->prepare('SELECT id, category_id, sku, name_en, base_price FROM products WHERE id = ? AND is_active = 1 LIMIT 1');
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
            $matName = 'Non-woven';
            if ($mid) {
                $mStmt = $pdo->prepare('SELECT name_en, price_per_m2 FROM materials WHERE id = ? LIMIT 1');
                $mStmt->execute([$mid]);
                $matRow = $mStmt->fetch();
                if ($matRow) {
                    $unitPrice = (float)$matRow['price_per_m2'];
                    $matName = (string)$matRow['name_en'];
                }
            } else {
                $mFirst = $pdo->query('SELECT id, name_en, price_per_m2 FROM materials ORDER BY sort_order ASC, id ASC LIMIT 1')->fetch();
                if ($mFirst) {
                    $mid = (int)$mFirst['id'];
                    $unitPrice = (float)$mFirst['price_per_m2'];
                    $matName = (string)$mFirst['name_en'];
                }
            }

            $savedCustomPath = null;
            if (!empty($_FILES['custom_image']) && ($_FILES['custom_image']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                $tmp = (string)$_FILES['custom_image']['tmp_name'];
                $fsize = (int)($_FILES['custom_image']['size'] ?? 0);
                if ($tmp !== '' && is_uploaded_file($tmp) && $fsize > 0 && $fsize <= 10485760) {
                    $finfo = finfo_open(FILEINFO_MIME_TYPE);
                    $mime = $finfo ? (string)finfo_file($finfo, $tmp) : '';
                    if ($finfo) {
                        finfo_close($finfo);
                    }
                    $allowed = [
                        'image/jpeg' => 'jpg',
                        'image/png'  => 'png',
                        'image/webp' => 'webp',
                    ];
                    if (isset($allowed[$mime]) && @getimagesize($tmp) !== false) {
                        $customDir = __DIR__ . '/uploads/custom/';
                        if (!is_dir($customDir)) {
                            @mkdir($customDir, 0755, true);
                        }
                        if (function_exists('pommy_protect_upload_directory')) {
                            pommy_protect_upload_directory($customDir);
                        }
                        $fname = 'wall_' . date('Ymd_His') . '_' . bin2hex(random_bytes(5)) . '.' . $allowed[$mime];
                        if (move_uploaded_file($tmp, $customDir . $fname)) {
                            @chmod($customDir . $fname, 0644);
                            $savedCustomPath = 'uploads/custom/' . $fname;
                            $customNote = 'Custom Image: ' . $savedCustomPath . ($customNote !== '' ? ' | ' . $customNote : '');
                        }
                    }
                }
            }

            $netArea = ($w * $h) / 10000;
            $billArea = $margin ? $netArea * 1.1 : $netArea;
            $offerEval = gwOfferEvaluateWallItem(
                $pdo,
                (int)$firstP['id'],
                (int)($firstP['category_id'] ?? 0),
                (string)($firstP['sku'] ?? ''),
                $unitPrice,
                $billArea,
                1
            );
            $installCost = $install ? round($billArea * 120.0, 2) : 0.0;
            $totalPrice = round($offerEval['final_subtotal'] + $installCost, 2);

            $ins = $pdo->prepare('INSERT INTO cart_items (session_id, product_id, colorway_id, material_id, item_type, width_cm, height_cm, safety_margin, include_install, quantity, unit_price, total_price, note) VALUES (?, ?, ?, ?, "wall", ?, ?, ?, ?, 1, ?, ?, ?)');
            $ins->execute([$sessionId, $pid, $cid, $mid, $w, $h, $margin, $install, $unitPrice, $totalPrice, $customNote !== '' ? $customNote : null]);

            if ($fromCalculator && $savedCustomPath !== null) {
                try {
                    $uSess = $_SESSION['gw_user'] ?? [];
                    $cName = trim((string)($uSess['full_name'] ?? '')) ?: 'Wall Calculator Customer';
                    $cEmail = trim((string)($uSess['email'] ?? '')) ?: 'calculator@graywalls.com';
                    $cPhone = trim((string)($uSess['phone'] ?? '')) ?: '-';
                    $reqCode = 'CALC-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
                    $descText = 'Wall Calculator Custom Upload | Size: ' . $w . 'x' . $h . ' cm | Material: ' . $matName . ' | Margin: ' . ($margin ? 'Yes' : 'No') . ' | Install: ' . ($install ? 'Yes' : 'No') . ' | Est. Total: ' . number_format($totalPrice, 2) . ' EGP' . ($customNote !== '' ? ' | ' . $customNote : '');
                    $ipAddr = (string)($_SERVER['REMOTE_ADDR'] ?? '');

                    $reqStmt = $pdo->prepare('INSERT INTO customization_requests (request_code, product_id, product_name, selected_image, customer_name, email, phone, room_type, wall_width, wall_height, measurement_unit, preferred_design, description, reference_image, additional_info, status, ip_address) VALUES (?, ?, ?, ?, ?, ?, ?, "Living Room", ?, ?, "cm", ?, ?, ?, ?, "new", ?)');
                    $reqStmt->execute([
                        $reqCode,
                        $pid,
                        $designName !== '' ? $designName : (string)($firstP['name_en'] ?? 'Custom Mural'),
                        $savedCustomPath,
                        $cName,
                        $cEmail,
                        $cPhone,
                        $w,
                        $h,
                        'Custom Upload (' . $matName . ')',
                        $descText,
                        $savedCustomPath,
                        'Session: ' . $sessionId,
                        $ipAddr,
                    ]);
                } catch (Throwable $e) {
                }
            }

            $cntStmt = $pdo->prepare('SELECT COALESCE(SUM(quantity), 0) FROM cart_items WHERE session_id = ?');
            $cntStmt->execute([$sessionId]);
            $cartCount = (int)$cntStmt->fetchColumn();

            echo json_encode(['ok' => true, 'cart_count' => $cartCount, 'custom_image' => $savedCustomPath]);
            exit;
        } catch (Throwable $e) {
            echo json_encode(['ok' => false]);
            exit;
        }
    }

    if ($action === 'subscribe_newsletter') {
        try {
            $email = strtolower(trim((string)($_POST['email'] ?? '')));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                echo json_encode(['ok' => false, 'error' => 'invalid_email']);
                exit;
            }
            $ins = $pdo->prepare('INSERT IGNORE INTO newsletter_subscribers (email) VALUES (?)');
            $ins->execute([$email]);
            echo json_encode(['ok' => true]);
            exit;
        } catch (Throwable $e) {
            echo json_encode(['ok' => false]);
            exit;
        }
    }

    echo json_encode(['ok' => false]);
    exit;
}

$initialCartCount = 0;
try {
    $cntStmt = $pdo->prepare('SELECT COALESCE(SUM(quantity), 0) FROM cart_items WHERE session_id = ?');
    $cntStmt->execute([$sessionId]);
    $initialCartCount = (int)$cntStmt->fetchColumn();
} catch (Throwable $e) {
    $initialCartCount = 0;
}

$homeData = gwLoadHomepageData($pdo);
$sectionsByKey   = $homeData['sectionsByKey'] ?? [];
$secEnabled      = is_callable($homeData['secEnabled'] ?? null) ? $homeData['secEnabled'] : static fn(string $k): bool => true;
$secOrder        = is_callable($homeData['secOrder'] ?? null) ? $homeData['secOrder'] : static fn(string $k, int $d = 0): int => $d;
$secVisClass     = is_callable($homeData['secVisClass'] ?? null) ? $homeData['secVisClass'] : static fn(string $k): string => '';
$banners         = $homeData['banners'] ?? [];
$hero            = $homeData['hero'] ?? [];
$topCats         = $homeData['topCats'] ?? [];
$topSellers      = $homeData['topSellers'] ?? [];
$catProducts     = $homeData['catProducts'] ?? [];
$allSwatches     = $homeData['allSwatches'] ?? [];
$promoAds        = $homeData['promoAds'] ?? [];
$reviews         = $homeData['reviews'] ?? [];
$materialCards   = $homeData['materialCards'] ?? [];
$beforeAfterList = $homeData['beforeAfterList'] ?? [];
$projectTiles    = $homeData['projectTiles'] ?? [];
$reelsList       = $homeData['reelsList'] ?? [];
$calcDesigns     = $homeData['calcDesigns'] ?? [];
$calcMaterials   = $homeData['calcMaterials'] ?? [];

$homeCatAds = [];
try {
    $stCatAds = $pdo->query("
        SELECT a.*, c.name_en AS cat_name_en, c.name_ar AS cat_name_ar, c.slug AS cat_slug
        FROM advertisements a
        LEFT JOIN categories c ON a.category_id = c.id
        WHERE a.is_active = 1
          AND (a.ad_type = 'category_banner' OR (a.ad_type = 'main_banner' AND a.target_page = 'home'))
        ORDER BY a.display_order ASC, a.id DESC
    ");
    $homeCatAds = $stCatAds ? $stCatAds->fetchAll() : [];
} catch (Throwable $e) {
    $homeCatAds = [];
}

$gwFixAdMedia = static function (string $p, int $w = 1800, bool $isVideo = false): string {
    $p = trim($p);
    if ($p === '') {
        return $isVideo ? '' : 'assets/wall-art-hires.jpg';
    }
    if (preg_match('/^(https?:\/\/|\/|uploads\/|assets\/|logo\/)/i', $p)) {
        return $p;
    }
    return $isVideo ? vidUrl($p) : imgUrl($p, $w);
};

$gwFixImgKeys = static function (array $rows): array {
    foreach ($rows as $i => $r) {
        if (!is_array($r)) {
            continue;
        }
        $r['detail_img'] = $r['detail_img'] ?? '';
        $r['main_img'] = $r['main_img'] ?? $r['detail_img'];
        $rows[$i] = $r;
    }
    return $rows;
};
$topSellers  = $gwFixImgKeys($topSellers);
$catProducts = $gwFixImgKeys($catProducts);
$calcDesigns = $gwFixImgKeys($calcDesigns);

$topBar = $banners['top_bar'] ?? [
    'text_en' => 'Delivery across Egypt · Printed to your size · We confirm before printing',
    'text_ar' => 'شحن لكل مكان · مقاسك بالسنتيمتر · نؤكد معاك قبل الطباعة',
];
$seasonOffer = $banners['season_offer'] ?? [
    'text_en' => 'Season offer · 25% off selected designs',
    'text_ar' => 'عرض نهاية الموسم · خصم ٢٥٪ على التصاميم المختارة',
    'countdown_end' => '2026-12-01T23:59:59+02:00',
];

$defaultCalcMat = $calcMaterials[0] ?? ['id' => 1, 'name_en' => 'Non-woven', 'name_ar' => 'نان وفن', 'price_per_m2' => 690];
$defaultCalcDes = $calcDesigns[0] ?? ['id' => 1, 'name_en' => 'Misty Forest', 'name_ar' => 'غابة ضبابية', 'main_img' => '1448375240586-882707db888b', 'detail_img' => '1448375240586-882707db888b'];
$defaultCalcImg = imgUrl((string)(($defaultCalcDes['main_img'] ?? '') ?: ($defaultCalcDes['detail_img'] ?? '')), 1000);

$tilesBySlot = [];
foreach ($projectTiles as $pt) {
    $tilesBySlot[(string)($pt['layout_slot'] ?? 'sub_1')][] = $pt;
}
$heroTallTile = $tilesBySlot['hero_tall'][0] ?? ($projectTiles[0] ?? null);
$col2Top = $tilesBySlot['col2_top'][0] ?? ($projectTiles[1] ?? null);
$col2Bot = $tilesBySlot['col2_bot'][0] ?? ($projectTiles[2] ?? null);
$col3Top = $tilesBySlot['col3_top'][0] ?? ($projectTiles[3] ?? null);
$col3Bot = $tilesBySlot['col3_bot'][0] ?? ($projectTiles[4] ?? null);

$gwTrackHead = (class_exists('GrayWallsTracking') && function_exists('gwBasePath'))
    ? GrayWallsTracking::renderHeadScripts(gwBasePath())
    : '';
$gwTrackBody = class_exists('GrayWallsTracking')
    ? GrayWallsTracking::renderBodyNoScript()
    : '';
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
html,body{overflow-x:clip;max-width:100%;background:#FFFFFF}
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
@media (max-width:639px){.badge{width:46px;height:68px;font-size:15px;padding-bottom:10px}}
.shrunk{height:68px!important}
.shrunk .nav-link{padding:22px 0}
.shrunk .nav-link:after{bottom:14px}
.shrunk-logo{height:38px!important}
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

.gw-slider{display:flex;gap:14px;overflow-x:auto;scroll-snap-type:x mandatory;scrollbar-width:none;-webkit-overflow-scrolling:touch;padding-bottom:8px;scroll-behavior:smooth}
.gw-slider::-webkit-scrollbar{display:none}
.gw-slider>*{flex:0 0 calc(50% - 7px);scroll-snap-align:start;min-width:0}
@media (min-width:640px){.gw-slider{gap:18px}.gw-slider>*{flex:0 0 calc(33.333% - 12px)}}
@media (min-width:1024px){.gw-slider{gap:20px}.gw-slider>*{flex:0 0 calc(25% - 15px)}}

.gw-cat-slider{display:flex;gap:12px;overflow-x:auto;scroll-snap-type:x mandatory;scrollbar-width:none;-webkit-overflow-scrolling:touch;padding-bottom:8px;scroll-behavior:smooth}
.gw-cat-slider::-webkit-scrollbar{display:none}
.gw-cat-slider>*{flex:0 0 calc(50% - 6px);scroll-snap-align:start;min-width:0}
@media (min-width:768px){.gw-cat-slider{gap:20px}.gw-cat-slider>*{flex:0 0 calc(50% - 10px)}}

.s-nav{width:40px;height:40px;border-radius:999px;border:1px solid #DCD6CB;background:#fff;color:#222;display:inline-flex;align-items:center;justify-content:center;transition:all .2s;cursor:pointer;flex:none}
.s-nav:hover{background:#222;color:#F4F0E9;border-color:#222}
[dir="rtl"] .s-nav svg{transform:scaleX(-1)}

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
.ad-slide>img,.ad-slide>picture,.ad-slide>video{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;z-index:0}
.ad-slide>picture>img{width:100%;height:100%;object-fit:cover}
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
<?= $gwTrackHead ?>
</head>
<body class="bg-white text-charcoal font-sans antialiased">
<?= $gwTrackBody ?>
<script>window.__gwHomeHandlesLang = true;</script>
<?php require __DIR__ . '/includes/navbar.php'; ?>

<div class="bg-charcoal text-cream">
  <div class="max-w-[1400px] mx-auto px-5 py-3 grid grid-cols-1 sm:grid-cols-2 items-center gap-3 sm:gap-0">
    <p class="text-center font-serif text-xl sm:border-e sm:border-taupe/60" data-ar="<?= e((string)($seasonOffer['text_ar'] ?? '')) ?>"><?= e((string)($seasonOffer['text_en'] ?? '')) ?></p>
    <div class="flex justify-center gap-6 text-center" id="countdown" data-end="<?= e((string)($seasonOffer['countdown_end'] ?? '2026-12-01T23:59:59+02:00')) ?>">
      <div><b class="block font-serif text-3xl font-medium leading-none" id="cdD">00</b><span class="text-[11px] tracking-[.16em] uppercase text-greige" data-ar="يوم">days</span></div>
      <div><b class="block font-serif text-3xl font-medium leading-none" id="cdH">00</b><span class="text-[11px] tracking-[.16em] uppercase text-greige" data-ar="ساعة">hours</span></div>
      <div><b class="block font-serif text-3xl font-medium leading-none" id="cdM">00</b><span class="text-[11px] tracking-[.16em] uppercase text-greige" data-ar="دقيقة">minutes</span></div>
      <div><b class="block font-serif text-3xl font-medium leading-none" id="cdS">00</b><span class="text-[11px] tracking-[.16em] uppercase text-greige" data-ar="ثانية">seconds</span></div>
    </div>
  </div>
</div>

<main id="top" class="flex flex-col bg-white">

<?php if ($secEnabled('hero')): ?>
<section style="order:<?= (int)$secOrder('hero', 1) ?>" class="hero relative min-h-[min(92vh,860px)] flex items-center justify-center text-center text-cream px-5 pt-10 pb-32 overflow-hidden <?= e($secVisClass('hero')) ?>">
  <img class="hero-img" src="<?= e(imgUrl((string)($hero['img_src'] ?? ''), 2000)) ?>" loading="eager" alt=""><?php if (!empty($hero['video_src'])): ?><video id="heroVid" muted loop playsinline autoplay preload="metadata"><source src="<?= e(vidUrl((string)$hero['video_src'])) ?>" type="video/mp4"></video><?php endif; ?>
  <div class="relative z-10 max-w-3xl rv">
    <a href="#collections" class="glass inline-flex items-center gap-2 rounded-full px-4 py-2 text-[12px] tracking-[.14em] uppercase mb-6"><span class="w-2 h-2 rounded-full bg-lightbronze"></span><span data-ar="<?= e((string)($hero['pill_ar'] ?? '')) ?>"><?= e((string)($hero['pill_en'] ?? '')) ?></span></a>
    <h1 class="font-serif font-medium text-[clamp(44px,8vw,100px)] leading-[1.05]" data-ar="<?= (string)($hero['title_ar'] ?? '') ?>"><?= (string)($hero['title_en'] ?? '') ?></h1>
    <p class="mt-6 text-lg text-linen max-w-xl mx-auto" data-ar="<?= e((string)($hero['subtitle_ar'] ?? '')) ?>"><?= e((string)($hero['subtitle_en'] ?? '')) ?></p>
    <div class="mt-9 flex flex-wrap justify-center gap-3">
      <a href="customize.php" class="bg-cream text-charcoal text-[12px] tracking-[.16em] uppercase font-medium px-8 py-4 rounded-sm hover:bg-linen transition-colors" data-ar="صمّم جدارك">Design your wall</a>
      <a href="#calculator" class="border border-cream text-cream text-[12px] tracking-[.16em] uppercase font-medium px-8 py-4 rounded-sm hover:bg-cream hover:text-charcoal transition-colors" data-ar="احسب تكلفة جدارك">Calculate wall cost</a>
    </div>
  </div>
  <a href="#collections" class="absolute z-10 bottom-8 inset-x-0 mx-auto w-fit hidden sm:block" aria-label="Scroll down"><span class="cue block"></span></a>
  <?php if (!empty($hero['video_src'])): ?>
    <button id="heroPP" class="glass absolute z-10 bottom-8 end-6 w-12 h-12 rounded-full flex items-center justify-center" aria-label="Pause video"><svg class="i-pause w-5 h-5" viewBox="0 0 24 24" fill="currentColor"><path d="M6 4h4v16H6zM14 4h4v16h-4z"/></svg><svg class="i-play w-5 h-5 hidden" viewBox="0 0 24 24" fill="currentColor"><path d="M7 4.5v15l13-7.5z"/></svg></button>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($secEnabled('top_categories') || $secEnabled('top_sellers') || $secEnabled('catalog_browse') || ($secEnabled('promo_banners') && !empty($promoAds)) || !empty($homeCatAds)): ?>
<section id="collections" style="order:<?= (int)$secOrder('top_categories', 2) ?>" class="py-14 px-5 max-w-[1500px] mx-auto w-full bg-white <?= e($secVisClass('top_categories')) ?>">
  <div class="flex items-end justify-between gap-4 mb-6 reveal">
    <h2 class="font-serif font-medium text-[clamp(30px,4vw,48px)]" data-ar="أشهر الأقسام">Top Categories</h2>
    <div class="hidden sm:flex items-center gap-2">
      <button type="button" class="s-nav" data-slide-target="#topCatsTrack" data-slide-dir="-1" aria-label="Previous"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M15 18l-6-6 6-6"/></svg></button>
      <button type="button" class="s-nav" data-slide-target="#topCatsTrack" data-slide-dir="1" aria-label="Next"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M9 18l6-6-6-6"/></svg></button>
    </div>
  </div>
  <div id="topCatsTrack" class="gw-cat-slider">
    <?php foreach ($topCats as $tc): ?>
      <a href="search.php?category=<?= e((string)($tc['category_slug'] ?? '')) ?>" class="reveal zoom block">
        <div class="relative aspect-[4/5] overflow-hidden">
          <img class="ph" src="<?= e(imgUrl((string)($tc['img_src'] ?? ''), 1400)) ?>" loading="lazy" alt="<?= e((string)($tc['label_en'] ?? '')) ?>">
          <?php if ((int)($tc['discount_pct'] ?? 0) > 0): ?>
            <span class="badge"><?= (int)$tc['discount_pct'] ?>%</span>
          <?php endif; ?>
        </div>
        <div class="flex justify-between items-center pt-3 sm:pt-4 text-sm sm:text-lg"><span class="truncate" data-ar="<?= e((string)($tc['label_ar'] ?? '')) ?>"><?= e((string)($tc['label_en'] ?? '')) ?></span><span class="arrow text-lg sm:text-2xl shrink-0">→</span></div>
      </a>
    <?php endforeach; ?>
  </div>

  <?php if (!empty($homeCatAds)): ?>
  <div id="catAdsBanner" class="ad-wrap mt-12 reveal">
    <?php foreach ($homeCatAds as $idx => $ad):
        $isVid = (($ad['media_type'] ?? 'image') === 'video') && !empty($ad['video_url']);
        $deskSrc = $gwFixAdMedia((string)($ad['image_url'] ?? ''), 1800, false);
        $mobRaw  = trim((string)($ad['mobile_image_url'] ?? ''));
        $mobSrc  = $mobRaw !== '' ? $gwFixAdMedia($mobRaw, 900, false) : $deskSrc;
        $postSrc = $gwFixAdMedia((string)(($ad['poster_url'] ?? '') ?: ($ad['image_url'] ?? '')), 1800, false);
        $vidSrc  = $gwFixAdMedia((string)($ad['video_url'] ?? ''), 1800, true);
        $tEn = trim((string)($ad['title_en'] ?? ''));
        $tAr = trim((string)($ad['title_ar'] ?? '')) ?: $tEn;
        $sEn = trim((string)($ad['sub_title_en'] ?? ''));
        $sAr = trim((string)($ad['sub_title_ar'] ?? '')) ?: $sEn;
        $bEn = trim((string)($ad['btn_text_en'] ?? '')) ?: 'Explore';
        $bAr = trim((string)($ad['btn_text_ar'] ?? '')) ?: 'استكشف';
        $catEn = trim((string)($ad['cat_name_en'] ?? ''));
        $catAr = trim((string)($ad['cat_name_ar'] ?? '')) ?: $catEn;
        $href = trim((string)($ad['redirect_url'] ?? ''));
        if ($href === '') {
            $href = !empty($ad['cat_slug']) ? ('search.php?category=' . rawurlencode((string)$ad['cat_slug'])) : 'categories.php';
        }
    ?>
      <div class="ad-slide<?= $idx === 0 ? ' on' : '' ?>">
        <?php if ($isVid): ?>
          <video muted loop playsinline autoplay poster="<?= e($postSrc) ?>">
            <source src="<?= e($vidSrc) ?>" type="video/mp4">
          </video>
        <?php else: ?>
          <picture>
            <source media="(max-width: 639px)" srcset="<?= e($mobSrc) ?>">
            <img src="<?= e($deskSrc) ?>" loading="lazy" alt="<?= e($tEn) ?>">
          </picture>
        <?php endif; ?>
        <div class="relative z-10 w-full px-7 sm:px-14 py-12 sm:py-16 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-6 text-cream">
          <div class="max-w-xl">
            <?php if ($catEn !== ''): ?>
              <span class="inline-flex items-center gap-2 text-[11px] tracking-[.2em] uppercase text-lightbronze border border-lightbronze/50 rounded-full px-3.5 py-1 mb-4" data-ar="<?= e($catAr) ?>"><?= e($catEn) ?></span>
            <?php endif; ?>
            <?php if ($tEn !== ''): ?>
              <h3 class="font-serif font-medium text-[clamp(28px,4vw,46px)] leading-[1.1]" data-ar="<?= e($tAr) ?>"><?= e($tEn) ?></h3>
            <?php endif; ?>
            <?php if ($sEn !== ''): ?>
              <p class="mt-3 text-linen/90 text-base sm:text-lg" data-ar="<?= e($sAr) ?>"><?= e($sEn) ?></p>
            <?php endif; ?>
          </div>
          <div class="shrink-0 flex flex-wrap gap-3">
            <a href="<?= e($href) ?>" class="bg-cream text-charcoal text-[12px] tracking-[.16em] uppercase font-medium px-8 py-4 rounded-sm hover:bg-lightbronze transition-colors" data-ar="<?= e($bAr) ?>"><?= e($bEn) ?></a>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
    <?php if (count($homeCatAds) > 1): ?>
      <div class="absolute bottom-4 inset-x-0 z-10 flex items-center justify-center gap-2">
        <?php foreach ($homeCatAds as $idx => $_): ?>
          <button type="button" class="ad-dot<?= $idx === 0 ? ' on' : '' ?>" data-ad="<?= $idx ?>" aria-label="Slide <?= $idx + 1 ?>"></button>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <div class="flex items-end justify-between gap-4 mt-16 mb-6 reveal">
    <h2 class="font-serif font-medium text-[clamp(30px,4vw,48px)]" data-ar="الأكثر مبيعًا">Top Sellers</h2>
    <div class="flex items-center gap-3">
      <div class="hidden sm:flex items-center gap-2">
        <button type="button" class="s-nav" data-slide-target="#topSellersTrack" data-slide-dir="-1" aria-label="Previous"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M15 18l-6-6 6-6"/></svg></button>
        <button type="button" class="s-nav" data-slide-target="#topSellersTrack" data-slide-dir="1" aria-label="Next"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M9 18l6-6-6-6"/></svg></button>
      </div>
      <a href="search.php" class="text-sm sm:text-lg whitespace-nowrap"><span data-ar="عرض الكل">Show all</span> <span class="arrow">→</span></a>
    </div>
  </div>
  <div id="topSellersTrack" class="gw-slider">
    <?php foreach ($topSellers as $ts): ?>
      <?php gwRenderProductCard($ts, ['swatches' => $allSwatches[(int)$ts['id']] ?? [], 'show_category' => false]); ?>
    <?php endforeach; ?>
  </div>

  <?php if ($promoAds): ?>
  <div id="promoAd" class="ad-wrap mt-14 reveal">
    <?php foreach ($promoAds as $idx => $ad): ?>
      <div class="ad-slide<?= $idx === 0 ? ' on' : '' ?>">
        <img src="<?= e(imgUrl((string)($ad['img_src'] ?? ''), 1800)) ?>" loading="lazy" alt="<?= e((string)($ad['title_en'] ?? '')) ?>">
        <div class="relative z-10 w-full px-7 sm:px-14 py-12 sm:py-16 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-6 text-cream">
          <div class="max-w-xl">
            <span class="inline-flex items-center gap-2 text-[11px] tracking-[.2em] uppercase text-lightbronze border border-lightbronze/50 rounded-full px-3.5 py-1 mb-4" data-ar="<?= e((string)($ad['badge_ar'] ?? '')) ?>"><?= e((string)($ad['badge_en'] ?? '')) ?></span>
            <h3 class="font-serif font-medium text-[clamp(28px,4vw,46px)] leading-[1.1]" data-ar="<?= e((string)($ad['title_ar'] ?? '')) ?>"><?= e((string)($ad['title_en'] ?? '')) ?></h3>
            <p class="mt-3 text-linen/90 text-base sm:text-lg" data-ar="<?= e((string)($ad['desc_ar'] ?? '')) ?>"><?= e((string)($ad['desc_en'] ?? '')) ?></p>
          </div>
          <div class="shrink-0 flex flex-wrap gap-3">
            <a href="<?= e((string)($ad['btn1_href'] ?? '#')) ?>" class="bg-cream text-charcoal text-[12px] tracking-[.16em] uppercase font-medium px-8 py-4 rounded-sm hover:bg-lightbronze transition-colors" data-ar="<?= e((string)($ad['btn1_ar'] ?? '')) ?>"><?= e((string)($ad['btn1_en'] ?? '')) ?></a>
            <?php if (!empty($ad['btn2_en']) && !empty($ad['btn2_href'])): ?>
              <a href="<?= e((string)$ad['btn2_href']) ?>" class="border border-cream/70 text-cream text-[12px] tracking-[.16em] uppercase font-medium px-7 py-4 rounded-sm hover:bg-cream hover:text-charcoal transition-colors" data-ar="<?= e((string)($ad['btn2_ar'] ?? '')) ?>"><?= e((string)$ad['btn2_en']) ?></a>
            <?php endif; ?>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
    <div class="absolute bottom-4 inset-x-0 z-10 flex items-center justify-center gap-2" id="adDots">
      <?php foreach ($promoAds as $idx => $_): ?>
        <button type="button" class="ad-dot<?= $idx === 0 ? ' on' : '' ?>" data-ad="<?= $idx ?>" aria-label="Slide <?= $idx + 1 ?>"></button>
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
      <div class="flex flex-wrap items-center gap-3">
        <div class="flex flex-wrap gap-2" id="catTabs">
          <button class="cat-tab on" data-cat="all" data-ar="الكل">All</button>
          <button class="cat-tab" data-cat="nature" data-ar="طبيعة ونباتات">Nature</button>
          <button class="cat-tab" data-cat="abstract" data-ar="فن وتجريدي">Abstract</button>
          <button class="cat-tab" data-cat="kids" data-ar="غرف الأطفال">Kids</button>
          <button class="cat-tab" data-cat="marble" data-ar="رخام وفخامة">Marble</button>
        </div>
        <div class="hidden sm:flex items-center gap-2">
          <button type="button" class="s-nav" data-slide-target="#catGrid" data-slide-dir="-1" aria-label="Previous"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M15 18l-6-6 6-6"/></svg></button>
          <button type="button" class="s-nav" data-slide-target="#catGrid" data-slide-dir="1" aria-label="Next"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M9 18l6-6-6-6"/></svg></button>
        </div>
      </div>
    </div>

    <div class="gw-slider" id="catGrid">
      <?php foreach ($catProducts as $cp): ?>
        <?php gwRenderProductCard($cp, ['swatches' => $allSwatches[(int)$cp['id']] ?? [], 'show_category' => true, 'class' => 'cat-item']); ?>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if ($secEnabled('reviews') && !empty($reviews)): ?>
<section id="reviews" style="order:<?= (int)$secOrder('reviews', 6) ?>" class="rev-sec py-20 text-cream <?= e($secVisClass('reviews')) ?>">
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
            <div class="flex items-center justify-between mb-4"><span class="stars text-lightbronze"></span><span class="rev-tag" data-ar="<?= e((string)($rv['material_ar'] ?? '')) ?>"><?= e((string)($rv['material_en'] ?? '')) ?></span></div>
            <span class="qm">“</span>
            <q data-ar="<?= e((string)($rv['quote_ar'] ?? '')) ?>"><?= e((string)($rv['quote_en'] ?? '')) ?></q>
          </div>
          <figcaption class="flex items-center gap-3.5 mt-7 pt-5 border-t border-cream/10">
            <span class="rev-av"><?= e((string)($rv['avatar_char'] ?? 'G')) ?></span>
            <span class="leading-tight"><b class="block font-medium text-cream" data-ar="<?= e((string)($rv['author_ar'] ?? '')) ?>"><?= e((string)($rv['author_en'] ?? '')) ?></b><span class="text-xs text-greige" data-ar="عميل موثّق ✓">Verified Client ✓</span></span>
          </figcaption>
        </figure>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if ($secEnabled('wall_calculator') && !empty($calcDesigns) && !empty($calcMaterials)): ?>
<?php
gwRenderCustomWallDesigner($pdo, [
    'source'         => 'homepage',
    'designs'        => $calcDesigns,
    'materials'      => $calcMaterials,
    'heading_tag'    => 'h2',
    'section_id'     => 'calculator',
    'section_style'  => 'order:' . (int)$secOrder('wall_calculator', 7),
    'section_class'  => (string)$secVisClass('wall_calculator'),
    'whatsapp_phone' => (string)($homeData['siteSettings']['whatsapp_number'] ?? '201000000000'),
]);
?>
<?php endif; ?>

<?php if ($secEnabled('materials') && !empty($materialCards)): ?>
<section id="materials" style="order:<?= (int)$secOrder('materials', 8) ?>" class="py-14 bg-white <?= e($secVisClass('materials')) ?>">
  <div class="max-w-[1400px] mx-auto px-5">
    <div class="flex items-end justify-between gap-4 mb-8 reveal">
      <div>
        <p class="eyebrow" data-ar="خاماتنا">Materials</p>
        <h2 class="font-serif font-medium text-[clamp(32px,4.5vw,52px)] leading-[1.1]" data-ar="منتجاتنا">Our Products</h2>
      </div>
      <div class="hidden sm:flex items-center gap-2">
        <button type="button" class="s-nav" data-slide-target="#materialsTrack" data-slide-dir="-1" aria-label="Previous"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M15 18l-6-6 6-6"/></svg></button>
        <button type="button" class="s-nav" data-slide-target="#materialsTrack" data-slide-dir="1" aria-label="Next"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M9 18l6-6-6-6"/></svg></button>
      </div>
    </div>
    <div id="materialsTrack" class="gw-slider">
      <?php foreach ($materialCards as $mc): ?>
        <a href="<?= e(gwUrl('pages/products.php')) ?>" class="zoom block bg-white">
          <div class="h-[260px] sm:h-[340px] lg:h-[420px] overflow-hidden"><img class="ph" src="<?= e(imgUrl((string)($mc['img_src'] ?? ''), 900)) ?>" loading="lazy" alt="<?= e((string)($mc['title_en'] ?? '')) ?>"></div>
          <div class="pt-4">
            <div class="flex justify-between items-center gap-2"><span class="font-serif text-lg sm:text-xl truncate" data-ar="<?= e((string)($mc['title_ar'] ?? '')) ?>"><?= e((string)($mc['title_en'] ?? '')) ?></span><span class="arrow text-bronze shrink-0">→</span></div>
            <p class="text-xs sm:text-sm text-umber mt-1" data-ar="<?= e((string)($mc['desc_ar'] ?? '')) ?>"><?= e((string)($mc['desc_en'] ?? '')) ?></p>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if ($secEnabled('before_after') && !empty($beforeAfterList)): ?>
<section id="before-after" style="order:<?= (int)$secOrder('before_after', 9) ?>" class="py-14 bg-white <?= e($secVisClass('before_after')) ?>">
  <div class="max-w-[1400px] mx-auto px-5">
    <div class="reveal mb-8"><p class="eyebrow" data-ar="قبل وبعد">Before & After</p><h2 class="font-serif font-medium text-[clamp(34px,5vw,56px)] leading-[1.1]" data-ar="اسحب وشوف الفرق">Drag to see the difference</h2></div>
    <div class="grid md:grid-cols-2 gap-5">
      <?php foreach ($beforeAfterList as $ba): ?>
        <div class="reveal">
          <div class="ba" dir="ltr">
            <img src="<?= e(imgUrl((string)($ba['after_img'] ?? ''), 1200)) ?>" loading="lazy" alt="<?= e((string)($ba['caption_en'] ?? '')) ?>">
            <div class="ba-b"><img src="<?= e(imgUrl((string)($ba['before_img'] ?? ''), 1200)) ?>" loading="lazy" alt=""></div>
            <span class="lb" style="left:14px">Before</span><span class="lb" style="right:14px">After</span><span class="ba-h"></span><input type="range" min="0" max="100" value="50" aria-label="Before and after">
          </div>
          <p class="mt-3 font-serif text-xl" data-ar="<?= e((string)($ba['caption_ar'] ?? '')) ?>"><?= e((string)($ba['caption_en'] ?? '')) ?></p>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if ($secEnabled('projects') && !empty($projectTiles)): ?>
<section id="projects" style="order:<?= (int)$secOrder('projects', 10) ?>" class="py-14 bg-white <?= e($secVisClass('projects')) ?>">
  <div class="max-w-[1600px] mx-auto px-5">
    <div class="reveal mb-8"><p class="eyebrow" data-ar="أعمالنا">Projects</p><h2 class="font-serif font-medium text-[clamp(34px,5vw,56px)] leading-[1.1]" data-ar="جدران حقيقية، عملاء حقيقيين">Real walls, real spaces</h2><p class="text-umber mt-2" data-ar="صور وفيديوهات من بيوت عملائنا.">Photos and videos from our clients' homes.</p></div>
    <div class="grid grid-cols-2 lg:grid-cols-[1.7fr_1fr_1fr] gap-4 lg:gap-5">
      <?php if ($heroTallTile): ?>
        <figure class="tile reveal col-span-2 lg:col-span-1 aspect-square lg:aspect-auto lg:h-[1000px]"<?= !empty($heroTallTile['video_src']) ? ' data-src="' . e(vidUrl((string)$heroTallTile['video_src'])) . '"' : '' ?>>
          <img class="ph" src="<?= e(imgUrl((string)($heroTallTile['img_src'] ?? ''), 1600)) ?>" loading="lazy" alt="">
          <?php if (!empty($heroTallTile['video_src'])): ?><video muted loop playsinline preload="none"></video><?php endif; ?>
          <span class="sh"></span><span class="hd"><?= e((string)($heroTallTile['handle_label'] ?? '')) ?></span>
          <?php if (!empty($heroTallTile['video_src'])): ?><button class="pp" aria-label="Play or pause"><svg class="i-pause" viewBox="0 0 24 24" fill="currentColor"><path d="M6 4h4v16H6zM14 4h4v16h-4z"/></svg><svg class="i-play" viewBox="0 0 24 24" fill="currentColor"><path d="M7 4.5v15l13-7.5z"/></svg></button><?php endif; ?>
          <a href="product.php" class="shop" data-ar="تسوّق هذا الورق">Shop this wallpaper</a>
        </figure>
      <?php endif; ?>

      <div class="contents lg:grid lg:grid-rows-[5fr_6fr] lg:gap-5 lg:h-[1000px]">
        <?php foreach ([$col2Top, $col2Bot] as $t2): ?>
          <?php if ($t2): ?>
            <figure class="tile reveal aspect-[4/5] lg:aspect-auto"<?= !empty($t2['video_src']) ? ' data-src="' . e(vidUrl((string)$t2['video_src'])) . '"' : '' ?>>
              <img class="ph" src="<?= e(imgUrl((string)($t2['img_src'] ?? ''), 900)) ?>" loading="lazy" alt="">
              <?php if (!empty($t2['video_src'])): ?><video muted loop playsinline preload="none"></video><?php endif; ?>
              <span class="sh"></span><span class="hd"><?= e((string)($t2['handle_label'] ?? '')) ?></span>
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
              <img class="ph" src="<?= e(imgUrl((string)($t3['img_src'] ?? ''), 900)) ?>" loading="lazy" alt="">
              <?php if (!empty($t3['video_src'])): ?><video muted loop playsinline preload="none"></video><?php endif; ?>
              <span class="sh"></span><span class="hd"><?= e((string)($t3['handle_label'] ?? '')) ?></span>
              <?php if (!empty($t3['video_src'])): ?><button class="pp" aria-label="Play or pause"><svg class="i-pause" viewBox="0 0 24 24" fill="currentColor"><path d="M6 4h4v16H6zM14 4h4v16h-4z"/></svg><svg class="i-play" viewBox="0 0 24 24" fill="currentColor"><path d="M7 4.5v15l13-7.5z"/></svg></button><?php endif; ?>
              <a href="product.php" class="shop" data-ar="تسوّق هذا الورق">Shop this wallpaper</a>
            </figure>
          <?php endif; ?>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if ($secEnabled('reels') && !empty($reelsList)): ?>
<section id="reels" style="order:<?= (int)$secOrder('reels', 11) ?>" class="reels-sec py-20 text-cream <?= e($secVisClass('reels')) ?>">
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
      <?php foreach ($reelsList as $rl):
          $rVid = trim((string)($rl['external_video_url'] ?? '')) !== '' ? (string)$rl['external_video_url'] : vidUrl((string)($rl['video_src'] ?? ''));
          $rHref = trim((string)($rl['cta_url'] ?? '')) !== '' ? (string)$rl['cta_url'] : (!empty($rl['prod_slug']) ? ('product.php?slug=' . rawurlencode((string)$rl['prod_slug'])) : 'product.php');
          $rCtaEn = trim((string)($rl['cta_text_en'] ?? '')) ?: 'Shop this wallpaper';
          $rCtaAr = trim((string)($rl['cta_text_ar'] ?? '')) ?: 'تسوّق هذا الورق';
      ?>
        <article class="reel" data-src="<?= e($rVid) ?>">
          <img class="ph" src="<?= e(imgUrl((string)($rl['poster_src'] ?? ''), 600)) ?>" loading="lazy" alt="">
          <video muted loop playsinline preload="none"></video>
          <span class="rsh"></span><span class="rpg"><i></i></span>
          <div class="rtop"><span class="rav"><i></i></span><b class="font-medium"><?= e((string)($rl['handle_label'] ?? '')) ?></b><span class="rf" data-ar="تابع">Follow</span></div>
          <span class="pi"><svg viewBox="0 0 24 24" fill="#F4F0E9"><path d="M7 4.5v15l13-7.5z"/></svg></span>
          <div class="rbot"><p class="font-serif text-xl leading-snug" data-ar="<?= e((string)($rl['title_ar'] ?? '')) ?>"><?= e((string)($rl['title_en'] ?? '')) ?></p><a href="<?= e($rHref) ?>" class="rshop"><span data-ar="<?= e($rCtaAr) ?>"><?= e($rCtaEn) ?></span><span class="arrow">→</span></a></div>
        </article>
      <?php endforeach; ?>
    </div>

    <div class="flex justify-center gap-2 mt-2" id="rDots"></div>
  </div>
</section>
<?php endif; ?>

</main>

<?php require __DIR__ . '/includes/footer.php'; ?>

<script>
(function(){
var $=function(s,c){return(c||document).querySelector(s)};
var $$=function(s,c){return Array.prototype.slice.call((c||document).querySelectorAll(s))};

$$('img').forEach(function(im){
  im.addEventListener('error',function(){im.onerror=null;im.src='assets/wall-art-hires.jpg'});
});

$$('[data-slide-target]').forEach(function(btn){
  btn.addEventListener('click',function(){
    var track=$(btn.getAttribute('data-slide-target'));
    if(!track)return;
    var dir=Number(btn.getAttribute('data-slide-dir'))||1;
    var rtl=document.documentElement.dir==='rtl'?-1:1;
    var step=Math.max(260,Math.round(track.clientWidth*0.75));
    track.scrollBy({left:dir*rtl*step,behavior:'smooth'});
  });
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
  if(inner)inner.classList.toggle('shrunk',small);
  if(header)header.classList.toggle('shrunk',small);
  if(small!==isMono){isMono=small;if(logo){logo.src=small?monoLogo:fullLogo;logo.classList.toggle('shrunk-logo',small)}}
  if(floatCta)floatCta.classList.toggle('show',y>600);
}
window.addEventListener('scroll',onScroll,{passive:true});onScroll();

var menuBtn=$('#menuBtn'),menu=$('#mobileMenu');
if(!window.__gwNavbarDrawersBound && menuBtn && menu){
  menuBtn.addEventListener('click',function(){var open=menu.classList.toggle('hidden')===false;menuBtn.setAttribute('aria-expanded',String(open))});
  $$('a',menu).forEach(function(a){a.addEventListener('click',function(){menu.classList.add('hidden');menuBtn.setAttribute('aria-expanded','false')})});
}

var cc=$('#cartCnt');

function postHome(payload,cb){
  var fd=new FormData();
  Object.keys(payload).forEach(function(k){fd.append(k,payload[k])});
  fetch(window.location.href,{method:'POST',body:fd})
    .then(function(r){return r.json()})
    .then(function(d){if(cb)cb(d)})
    .catch(function(){if(cb)cb({ok:false})});
}

$$('[data-add]').forEach(function(b){
  b.addEventListener('click',function(e){
    e.preventDefault();e.stopPropagation();
    var pid=Number(b.getAttribute('data-add'))||0;
    postHome({action:'add_to_cart',product_id:pid},function(d){
      if(d&&d.ok&&cc){
        cc.textContent=d.cart_count;
        var dc=document.getElementById('gwDrawerCartCount');if(dc)dc.textContent=d.cart_count;
        cc.animate([{transform:'scale(1)'},{transform:'scale(1.5)'},{transform:'scale(1)'}],{duration:350});
        if(typeof window.gwTrack==='function'){window.gwTrack('add_to_cart',{item_id:pid});}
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

$$('.ad-wrap').forEach(function(wrap){
  var slides=$$('.ad-slide',wrap),dots=$$('.ad-dot',wrap),idx=0,tm=null;
  function show(i){
    idx=(i+slides.length)%slides.length;
    slides.forEach(function(s,k){s.classList.toggle('on',k===idx)});
    dots.forEach(function(d,k){d.classList.toggle('on',k===idx)});
  }
  if(slides.length>1){
    dots.forEach(function(d){
      d.addEventListener('click',function(){
        show(Number(d.getAttribute('data-ad')));
        clearInterval(tm);
        tm=setInterval(function(){show(idx+1)},5500);
      });
    });
    tm=setInterval(function(){show(idx+1)},5500);
  }
});

var catTabs=$$('.cat-tab'),catItems=$$('.cat-item');
function filterCat(c){
  catTabs.forEach(function(t){t.classList.toggle('on',t.getAttribute('data-cat')===c)});
  catItems.forEach(function(it){
    var match=c==='all'||it.getAttribute('data-cat')===c;
    it.classList.toggle('hide',!match);
    it.classList.remove('pop');
    if(match){void it.offsetWidth;it.classList.add('pop')}
  });
  var cg=$('#catGrid');
  if(cg)cg.scrollTo({left:0,behavior:'smooth'});
}
catTabs.forEach(function(t){t.addEventListener('click',function(){filterCat(t.getAttribute('data-cat'))})});

var lang='en',langBtn=$('#langBtn');
$$('[data-ar]').forEach(function(el){el.setAttribute('data-en',el.innerHTML)});
$$('[data-ar-ph]').forEach(function(el){el.setAttribute('data-en-ph',el.getAttribute('placeholder'))});

function setLang(l){
  lang=l;var ar=l==='ar';
  document.documentElement.lang=l;document.documentElement.dir=ar?'rtl':'ltr';
  $$('[data-ar]').forEach(function(el){el.innerHTML=el.getAttribute(ar?'data-ar':'data-en')});
  $$('[data-ar-ph]').forEach(function(el){el.setAttribute('placeholder',el.getAttribute(ar?'data-ar-ph':'data-en-ph'))});
  if(langBtn)langBtn.setAttribute('title',ar?'English':'عربي');
  if(typeof window.gwCustomStudioRefreshLang==='function'){window.gwCustomStudioRefreshLang();}
  try{localStorage.setItem('gw-lang',l)}catch(e){}
}
if(langBtn)langBtn.addEventListener('click',function(){setLang(lang==='en'?'ar':'en')});

var io='IntersectionObserver' in window?new IntersectionObserver(function(es){es.forEach(function(e){if(e.isIntersecting){e.target.classList.add('in');io.unobserve(e.target)}})},{threshold:.1}):null;
$$('.reveal').forEach(function(el){io?io.observe(el):el.classList.add('in')});
$$('.reveal').forEach(function(el){var i=Array.prototype.indexOf.call(el.parentNode.children,el);el.style.setProperty('--i',Math.min(i,6))});

var newsForm=$('#newsForm');
if(newsForm)newsForm.addEventListener('submit',function(e){
  e.preventDefault();
  var v=$('#email').value.trim(),ar=lang==='ar',m=$('#newsMsg');
  if(!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)){m.textContent=ar?'اكتب إيميل صحيح.':'Please enter a valid email.';return}
  postHome({action:'subscribe_newsletter',email:v},function(d){
    if(d&&d.ok){
      m.textContent=ar?'شكرًا. تم الاشتراك.':'Thank you. You are subscribed.';
      e.target.reset();
      if(typeof window.gwTrack==='function'){window.gwTrack('form_submit',{form_name:'newsletter'});}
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
function spU(){spT=0;var y=window.scrollY||0,h=document.documentElement.scrollHeight-innerHeight;if(spb)spb.style.transform='scaleX('+(h>0?y/h:0)+')';if(hc&&!pm&&y<1000){hc.style.transform='translateY('+(y*.18)+'px)';hc.style.opacity=Math.max(0,1-y/650)}}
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

var yr=$('#year');if(yr)yr.textContent=new Date().getFullYear();
var saved=null;try{saved=localStorage.getItem('gw-lang')}catch(e){}
if(saved==='ar')setLang('ar');
})();
</script>
</body>
</html>