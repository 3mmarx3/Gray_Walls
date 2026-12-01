<?php
if (!defined('GW_NAVBAR_RENDERED')) {
    define('GW_NAVBAR_RENDERED', true);
} else {
    return;
}

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/components/announcement-bar.php';
require_once __DIR__ . '/wishlist_service.php';

$gwNavScript = basename((string)($_SERVER['SCRIPT_NAME'] ?? 'index.php'));
$gwIsHome = ($gwNavScript === 'index.php' && strpos((string)($_SERVER['SCRIPT_NAME'] ?? ''), '/pages/') === false);
$gwIsCartPage = ($gwNavScript === 'cart.php');
$gwHomePrefix = $gwIsHome ? '' : gwUrl('index.php');

$gwResolveImg = static function (?string $img, string $fallbackId = '1618220179428-22790b461013', int $width = 700): string {
    $img = trim((string)$img);
    if ($img === '') {
        return gwImgUrl($fallbackId, $width);
    }
    if (preg_match('#^https?://#i', $img)) {
        return $img;
    }
    if (strpos($img, '/') === false && strpos($img, '.') === false) {
        return gwImgUrl($img, $width);
    }
    return gwUrl(ltrim($img, '/'));
};

$gwSessionId = session_id();
$gwInitialCartCount = 0;
$gwCartItems = [];
$gwCartSubtotal = 0.0;

try {
    $cSt = $pdo->prepare('SELECT COALESCE(SUM(quantity), 0) FROM cart_items WHERE session_id = ?');
    $cSt->execute([$gwSessionId]);
    $gwInitialCartCount = (int)$cSt->fetchColumn();

    $ciSt = $pdo->prepare(
        'SELECT ci.*,
                p.name_en AS p_name_en,
                p.name_ar AS p_name_ar,
                p.slug AS p_slug,
                p.detail_img AS p_detail_img,
                p.base_price AS p_base_price,
                cw.name_en AS color_en,
                cw.name_ar AS color_ar,
                cw.image_src AS color_img,
                m.name_en AS mat_en,
                m.name_ar AS mat_ar
         FROM cart_items ci
         LEFT JOIN products p ON p.id = ci.product_id
         LEFT JOIN product_colorways cw ON cw.id = ci.colorway_id
         LEFT JOIN materials m ON m.id = ci.material_id
         WHERE ci.session_id = ?
         ORDER BY ci.id DESC LIMIT 20'
    );
    $ciSt->execute([$gwSessionId]);
    $gwCartItems = $ciSt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    foreach ($gwCartItems as $ci) {
        $lineTotal = (float)($ci['total_price'] ?? 0);
        if ($lineTotal <= 0) {
            $unitPrice = (float)($ci['unit_price'] ?? $ci['p_base_price'] ?? 0);
            $qty = max(1, (int)($ci['quantity'] ?? 1));
            $lineTotal = $unitPrice * $qty;
        }
        $gwCartSubtotal += $lineTotal;
    }
} catch (Throwable $e) {
}

$gwProductCardPath = __DIR__ . '/components/product-card.php';
$gwProductCardFn = null;
$gwProductCardIsPartial = false;

if (is_file($gwProductCardPath)) {
    require_once $gwProductCardPath;
    if (function_exists('gwRenderProductCard')) {
        $gwProductCardFn = 'gwRenderProductCard';
    } else {
        $gwProductCardIsPartial = true;
    }
}

$gwRenderProductCard = static function (array $row) use ($gwProductCardFn, $gwProductCardIsPartial, $gwProductCardPath): string {
    if ($gwProductCardFn !== null) {
        ob_start();
        try {
            $gwProductCardFn($row);
        } catch (Throwable $e) {
            ob_end_clean();
            return '';
        }
        return (string)ob_get_clean();
    }
    if ($gwProductCardIsPartial) {
        ob_start();
        try {
            $product = $row;
            $p = $row;
            $item = $row;
            include $gwProductCardPath;
        } catch (Throwable $e) {
            ob_end_clean();
            return '';
        }
        return (string)ob_get_clean();
    }
    return '';
};

$gwMegaCategories = [];
$gwAllSearchProducts = [];
$gwLatestProductRows = [];

try {
    $gwNavCatRows = $pdo->query("SELECT * FROM categories WHERE is_active = 1 ORDER BY display_order ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $gwNavProdSql = "SELECT p.*, c.slug AS category_slug, c.name_en AS category_name_en, c.name_ar AS category_name_ar
                FROM products p
                LEFT JOIN categories c ON c.id = p.category_id
                WHERE p.is_active = 1
                ORDER BY p.is_featured DESC, p.is_new DESC, p.id DESC";
    $gwNavProdRows = $pdo->query($gwNavProdSql)->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $gwProductsByCatId = [];
    foreach ($gwNavProdRows as $pr) {
        $pId = (int)$pr['id'];
        $catId = (int)$pr['category_id'];
        $pSlug = (string)$pr['slug'];
        $pNameEn = (string)$pr['name_en'];
        $pNameAr = (string)$pr['name_ar'];
        $pPrice = (float)($pr['sale_price'] ?: $pr['base_price']);
        $pImgUrl = $gwResolveImg((string)($pr['detail_img'] ?? ''), '1618220179428-22790b461013', 600);
        $pUrl = gwUrl('pages/product.php?slug=' . urlencode($pSlug) . '&id=' . $pId);

        $pr['resolved_image'] = $pImgUrl;
        $pr['product_url'] = $pUrl;
        $pr['main_img'] = $pr['main_img'] ?? ($pr['detail_img'] ?? '');
        $pr['alt_img'] = $pr['alt_img'] ?? $pr['main_img'];
        $pr['cat_en'] = $pr['cat_en'] ?? ($pr['category_name_en'] ?? '');
        $pr['cat_ar'] = $pr['cat_ar'] ?? ($pr['category_name_ar'] ?? '');
        $pr['cat_slug'] = $pr['cat_slug'] ?? ($pr['category_slug'] ?? '');

        $gwProductsByCatId[$catId][] = $pr;

        $gwAllSearchProducts[] = [
            'id' => $pId,
            'sku' => (string)($pr['sku'] ?? ''),
            'title_en' => $pNameEn,
            'title_ar' => $pNameAr,
            'cat_en' => (string)($pr['category_name_en'] ?? ''),
            'cat_ar' => (string)($pr['category_name_ar'] ?? ''),
            'desc_en' => (string)($pr['short_desc_en'] ?? ''),
            'desc_ar' => (string)($pr['short_desc_ar'] ?? ''),
            'color' => (string)($pr['color_key'] ?? ''),
            'price' => $pPrice,
            'image' => $pImgUrl,
            'url' => $pUrl,
        ];
    }

    $gwLatestProductRows = array_slice($gwNavProdRows, 0, 4);
    foreach ($gwLatestProductRows as $idx => $lr) {
        $gwLatestProductRows[$idx]['main_img'] = $lr['main_img'] ?? ($lr['detail_img'] ?? '');
        $gwLatestProductRows[$idx]['alt_img'] = $lr['alt_img'] ?? $gwLatestProductRows[$idx]['main_img'];
        $gwLatestProductRows[$idx]['cat_en'] = $lr['cat_en'] ?? ($lr['category_name_en'] ?? '');
        $gwLatestProductRows[$idx]['cat_ar'] = $lr['cat_ar'] ?? ($lr['category_name_ar'] ?? '');
        $gwLatestProductRows[$idx]['cat_slug'] = $lr['cat_slug'] ?? ($lr['category_slug'] ?? '');
    }

    foreach ($gwNavCatRows as $cr) {
        $cId = (int)$cr['id'];
        $cSlug = (string)$cr['slug'];
        $catProducts = $gwProductsByCatId[$cId] ?? [];
        if (empty($catProducts)) {
            continue;
        }
        $firstProdImg = $catProducts[0]['resolved_image'];
        $cThumb = !empty($cr['image']) ? $gwResolveImg((string)$cr['image'], '1448375240586-882707db888b', 300) : $firstProdImg;
        $cFeatured = !empty($cr['secondary_image']) ? $gwResolveImg((string)$cr['secondary_image'], '1448375240586-882707db888b', 700) : $firstProdImg;

        $gwMegaCategories[] = [
            'id' => $cId,
            'slug' => $cSlug,
            'name_en' => (string)$cr['name_en'],
            'name_ar' => (string)$cr['name_ar'],
            'thumb' => $cThumb,
            'featured_img' => $cFeatured,
            'count' => count($catProducts),
            'url' => gwUrl('pages/products.php?category=' . urlencode($cSlug)),
            'products' => array_slice($catProducts, 0, 3),
        ];
    }
} catch (Throwable $e) {
}

$gwRecommendations = array_slice($gwAllSearchProducts, 0, 6);
$gwNavBootData = [
    'searchCatalog' => $gwAllSearchProducts,
    'recItems' => $gwRecommendations,
    'searchPageUrl' => gwUrl('pages/search.php'),
    'cartPageUrl' => gwUrl('pages/cart.php'),
    'isCartPage' => $gwIsCartPage,
];
?>
<style id="gwGlobalNavStyles">
.nav-link{position:relative;padding:30px 0;display:inline-flex;align-items:center;gap:5px;white-space:nowrap}
.nav-link:after{content:"";position:absolute;inset-inline:0;bottom:22px;height:2px;background:#765338;transform:scaleX(0);transition:transform .28s ease}
.has-mega.is-open .nav-link:after,.nav-link:hover:after,.nav-link.active:after{transform:scaleX(1)}
.gw-nav-chev{width:12px;height:12px;transition:transform .24s ease;flex:none;opacity:.7}
.has-mega.is-open .gw-nav-chev{transform:rotate(180deg);opacity:1;color:#765338}

.mega{
  position:absolute;inset-inline:0;top:100%;
  background:#FFFFFF;
  border-top:1px solid #DCD6CB;
  border-radius:0 0 28px 28px;
  opacity:0;visibility:hidden;pointer-events:none;transform:translateY(8px);
  transition:opacity .22s cubic-bezier(.2,.7,.2,1),transform .22s cubic-bezier(.2,.7,.2,1),visibility 0s linear .22s;
  box-shadow:0 24px 60px rgba(34,34,34,.14);
  z-index:60;
  text-transform:none;letter-spacing:0;
}
.has-mega.is-open .mega{
  opacity:1;visibility:visible;pointer-events:auto;transform:none;
  transition:opacity .22s cubic-bezier(.2,.7,.2,1),transform .22s cubic-bezier(.2,.7,.2,1),visibility 0s linear 0s;
}
.gw-mega-cat{
  display:flex;align-items:center;gap:12px;width:100%;text-align:start;
  padding:9px 6px;border-bottom:1px solid transparent;border-radius:10px;
  color:#6A5F4E;transition:color .2s,background .2s,border-color .2s;cursor:pointer;background:transparent;text-decoration:none;
}
.gw-mega-cat:hover,.gw-mega-cat.is-active{color:#222222;background:rgba(220,214,203,.32);border-bottom-color:#765338}
.gw-mega-cat img{width:40px;height:40px;border-radius:8px;object-fit:cover;flex:none;border:1px solid #DCD6CB;transition:transform .25s}
.gw-mega-cat.is-active img{transform:scale(1.04);border-color:#765338}
.gw-mega-cat-title{font-family:'TM Serif',Georgia,serif;font-size:17px;line-height:1.25;font-weight:400;flex:1;min-width:0}

.gw-pill-btn{
  display:inline-flex;align-items:center;justify-content:center;gap:6px;
  border:1px solid #222222;border-radius:999px;padding:7px 14px;
  font-size:12px;font-weight:500;color:#222222;background:transparent;
  transition:all .22s;cursor:pointer;text-decoration:none;
}
.gw-pill-btn:hover{background:#222222;color:#F4F0E9}
.gw-pill-btn-primary{
  display:inline-flex;align-items:center;justify-content:center;gap:8px;
  border:1px solid #765338;border-radius:999px;padding:12px 18px;
  font-size:13px;font-weight:500;color:#F4F0E9;background:#765338;
  transition:all .22s;cursor:pointer;text-decoration:none;
}
.gw-pill-btn-primary:hover{background:#222222;border-color:#222222}

.shrunk{height:68px!important}
.shrunk .nav-link{padding:22px 0}
.shrunk .nav-link:after{bottom:14px}
.shrunk-logo{height:38px!important}
.ico{width:40px;height:40px;display:inline-flex;align-items:center;justify-content:center;position:relative;border-radius:50%;transition:background .2s;cursor:pointer;flex:none}
.ico:hover{background:#DCD6CB}
.ico svg{width:22px;height:22px}
.cnt{position:absolute;top:2px;inset-inline-end:0;background:#765338;color:#fff;font-size:10px;min-width:16px;height:16px;border-radius:99px;display:flex;align-items:center;justify-content:center;padding:0 3px}
.cta-h{position:relative;overflow:hidden;isolation:isolate;display:inline-flex;align-items:center;gap:10px;background:#222;color:#F4F0E9;padding:13px 20px;font-size:11px;letter-spacing:.14em;text-transform:uppercase;font-weight:500;border-radius:2px}
.cta-h:before{content:"";position:absolute;inset:0;background:#765338;transform:translateY(101%);transition:transform .45s cubic-bezier(.2,.7,.2,1);z-index:-1}
.cta-h:hover:before{transform:none}
.cta-h svg{width:16px;height:16px;flex:none;transition:transform .3s}
[dir="rtl"] .cta-h{letter-spacing:0}
[dir="rtl"] .cta-h svg{transform:scaleX(-1)}
.logo-fb{font-family:'TM Serif',Georgia,serif;font-size:28px;line-height:1;white-space:nowrap;color:#222}
#menuBtn{width:38px;height:38px;display:inline-flex;align-items:center;justify-content:center;border-radius:999px;color:#222222;transition:background .2s;cursor:pointer;flex:none}
#menuBtn:hover{background:#DCD6CB}
@media (min-width:1024px) and (max-width:1279px){
  .logo-fb{font-size:22px}
  .ico{width:36px;height:36px}
  .ico svg{width:20px;height:20px}
}
@media (min-width:1024px){#menuBtn{display:none!important}}
@media (max-width:639px){
  .logo-fb{font-size:20px}
  .ico{width:34px;height:34px}
  .ico svg{width:19px;height:19px}
  #menuBtn{width:34px;height:34px}
}
@media (max-width:359px){
  .logo-fb{font-size:17px}
  .ico{width:30px;height:30px}
  .ico svg{width:17px;height:17px}
  #menuBtn{width:30px;height:30px}
}

#search.gw-drawer-backdrop,
#gwCartDrawer.gw-drawer-backdrop{
  position:fixed!important;
  inset:0!important;
  top:0!important;right:0!important;bottom:0!important;left:0!important;
  z-index:9999!important;
  padding:0!important;
  margin:0!important;
  background:rgba(34,34,34,.48)!important;
  backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px);
  display:flex!important;
  flex-direction:row!important;
  justify-content:flex-end!important;
  align-items:stretch!important;
  opacity:0;
  visibility:hidden;
  pointer-events:none;
  transition:opacity .28s ease, visibility .28s ease;
}
[dir="rtl"] #search.gw-drawer-backdrop,
[dir="rtl"] #gwCartDrawer.gw-drawer-backdrop{
  justify-content:flex-start!important;
}
#search.gw-drawer-backdrop.open,
#gwCartDrawer.gw-drawer-backdrop.open{
  opacity:1!important;
  visibility:visible!important;
  pointer-events:auto!important;
}
.gw-drawer-panel{
  width:100%!important;
  max-width:460px!important;
  height:100vh!important;
  height:100dvh!important;
  background:#FFFFFF;
  color:#222222;
  border-radius:28px 0 0 28px;
  box-shadow:-16px 0 50px rgba(34,34,34,.18);
  display:flex;
  flex-direction:column;
  overflow:hidden;
  transform:translateX(100%);
  transition:transform .34s cubic-bezier(.22,1,.36,1);
}
[dir="rtl"] .gw-drawer-panel{
  border-radius:0 28px 28px 0;
  box-shadow:16px 0 50px rgba(34,34,34,.18);
  transform:translateX(-100%);
}
#search.gw-drawer-backdrop.open .gw-drawer-panel,
#gwCartDrawer.gw-drawer-backdrop.open .gw-drawer-panel{
  transform:translateX(0)!important;
}

/* Premium Editorial Mobile Side Drawer */
#gwMobileDrawer.gw-mob-backdrop{
  position:fixed!important;
  inset:0!important;
  z-index:9999!important;
  background:rgba(28,27,25,.48)!important;
  backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px);
  display:flex!important;
  flex-direction:row!important;
  justify-content:flex-start!important;
  align-items:stretch!important;
  opacity:0;
  visibility:hidden;
  pointer-events:none;
  transition:opacity .3s ease, visibility .3s ease;
}
[dir="rtl"] #gwMobileDrawer.gw-mob-backdrop{
  justify-content:flex-end!important;
}
#gwMobileDrawer.gw-mob-backdrop.open{
  opacity:1!important;
  visibility:visible!important;
  pointer-events:auto!important;
}
.gw-mob-panel{
  width:min(88vw, 390px);
  max-width:100%;
  height:100vh;
  height:100dvh;
  background:#FFFFFF;
  color:#222222;
  border-radius:0 28px 28px 0;
  box-shadow:18px 0 54px rgba(24,23,21,.2);
  display:flex;
  flex-direction:column;
  overflow:hidden;
  transform:translateX(-100%);
  transition:transform .36s cubic-bezier(.22,1,.36,1);
}
[dir="rtl"] .gw-mob-panel{
  border-radius:28px 0 0 28px;
  box-shadow:-18px 0 54px rgba(24,23,21,.2);
  transform:translateX(100%);
}
#gwMobileDrawer.gw-mob-backdrop.open .gw-mob-panel{
  transform:translateX(0)!important;
}
.gw-mob-panel .logo-fb{font-size:22px}
.gw-mob-head{
  padding:18px 22px 16px;
  background:#FFFFFF;
  border-bottom:1px solid #E6E0D6;
  display:flex;align-items:center;justify-content:space-between;gap:12px;
  flex:none;
}
.gw-mob-eyebrow{
  font-size:10px;letter-spacing:.22em;text-transform:uppercase;color:#765338;font-weight:600;display:block;margin-bottom:3px;
}
[dir="rtl"] .gw-mob-eyebrow{letter-spacing:0;text-transform:none}
.gw-mob-body{
  flex:1;overflow-y:auto;overscroll-behavior:contain;
  padding:18px 22px 24px;
  -webkit-overflow-scrolling:touch;
}
.gw-mob-search-btn{
  width:100%;display:flex;align-items:center;gap:10px;
  background:#FFFFFF;border:1px solid #DFD9CE;border-radius:12px;
  padding:11px 14px;color:#6A5F4E;font-size:13.5px;text-align:start;
  transition:border-color .2s,color .2s;cursor:pointer;margin-bottom:18px;
}
.gw-mob-search-btn:hover{border-color:#222222;color:#222222}
.gw-mob-group-label{
  font-size:10px;letter-spacing:.22em;text-transform:uppercase;color:#8A8479;font-weight:600;
  margin:22px 0 8px;display:block;
}
[dir="rtl"] .gw-mob-group-label{letter-spacing:0;text-transform:none}
.gw-mob-row{
  border-bottom:1px solid #EAE4DA;
}
.gw-mob-row-head{
  display:flex;align-items:center;justify-content:space-between;gap:8px;min-height:52px;
}
.gw-mob-link{
  flex:1;min-width:0;display:flex;align-items:center;justify-content:space-between;gap:10px;
  padding:13px 0;font-family:'TM Serif',Georgia,serif;font-size:21px;line-height:1.2;color:#222222;
  text-decoration:none;transition:color .2s;
}
.gw-mob-link:hover,.gw-mob-link.is-current{color:#765338}
.gw-mob-link-sm{
  display:flex;align-items:center;justify-content:space-between;gap:10px;
  padding:11px 0;font-size:14.5px;font-weight:500;color:#2B2A28;text-decoration:none;transition:color .2s;
}
.gw-mob-link-sm:hover,.gw-mob-link-sm.is-current{color:#765338}
.gw-mob-acc-btn{
  width:38px;height:38px;border-radius:999px;border:1px solid #E6E0D6;background:#FFFFFF;
  color:#222222;display:inline-flex;align-items:center;justify-content:center;
  cursor:pointer;flex:none;transition:background .2s,border-color .2s,color .2s;
}
.gw-mob-acc-btn:hover{border-color:#222222}
.gw-mob-acc-btn[aria-expanded="true"]{background:#222222;border-color:#222222;color:#F4F0E9}
.gw-mob-acc-btn svg{width:15px;height:15px;transition:transform .28s cubic-bezier(.22,1,.36,1)}
.gw-mob-acc-btn[aria-expanded="true"] svg{transform:rotate(180deg)}
.gw-mob-acc-panel{
  display:grid;grid-template-rows:0fr;transition:grid-template-rows .3s cubic-bezier(.22,1,.36,1);
}
.gw-mob-acc-panel.is-open{grid-template-rows:1fr}
.gw-mob-acc-inner{overflow:hidden}
.gw-mob-sublist{
  padding:4px 0 14px;display:flex;flex-direction:column;gap:4px;
}
.gw-mob-sublink{
  display:flex;align-items:center;gap:11px;padding:8px 10px;border-radius:10px;
  font-size:14px;color:#5B5244;text-decoration:none;transition:background .18s,color .18s;
}
.gw-mob-sublink:hover{background:#EFEAE1;color:#222222}
.gw-mob-sublink img{width:32px;height:32px;border-radius:7px;object-fit:cover;border:1px solid #DCD6CB;flex:none}
.gw-mob-count{
  margin-inline-start:auto;font-size:11px;color:#765338;background:#F0EAE0;padding:2px 8px;border-radius:999px;font-weight:500;
}
.gw-mob-foot{
  padding:14px 22px calc(16px + env(safe-area-inset-bottom));
  background:#FFFFFF;border-top:1px solid #E6E0D6;flex:none;
}
.gw-mob-actions-grid{
  display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px;
}
.gw-mob-act{
  display:flex;align-items:center;gap:8px;padding:10px 12px;border-radius:12px;
  border:1px solid #E6E0D6;background:#FAF8F4;color:#222222;font-size:12.5px;font-weight:500;
  text-decoration:none;cursor:pointer;transition:border-color .2s,background .2s;min-width:0;
}
.gw-mob-act:hover{border-color:#222222;background:#F4F0E9}
.gw-mob-act svg{width:16px;height:16px;flex:none;color:#765338}
.gw-mob-act-badge{
  margin-inline-start:auto;background:#765338;color:#FFFFFF;font-size:10px;font-weight:600;
  min-width:18px;height:18px;border-radius:999px;display:inline-flex;align-items:center;justify-content:center;padding:0 5px;
}
@media (min-width:1024px){
  #gwMobileDrawer.gw-mob-backdrop{display:none!important}
}

.gw-circle-x{
  width:38px;height:38px;border-radius:999px;
  border:1px solid #DCD6CB;background:#FFFFFF;color:#222222;
  display:inline-flex;align-items:center;justify-content:center;
  cursor:pointer;transition:all .2s;font-size:18px;line-height:1;flex:none;
}
.gw-circle-x:hover{background:#222222;color:#F4F0E9;border-color:#222222}
.gw-search-input-wrap{
  display:flex;align-items:center;gap:10px;
  border:1.5px solid #222222;border-radius:12px;
  background:#FFFFFF;padding:11px 14px;
  transition:border-color .2s, box-shadow .2s;
}
.gw-search-input-wrap:focus-within{border-color:#765338;box-shadow:0 0 0 3px rgba(118,83,56,.12)}
#searchIn::-webkit-search-cancel-button,
#searchIn::-webkit-search-decoration{-webkit-appearance:none;appearance:none;display:none}
.gw-nav-circle{
  width:32px;height:32px;border-radius:999px;border:1px solid #DCD6CB;
  background:#FFFFFF;color:#222222;display:inline-flex;align-items:center;justify-content:center;
  cursor:pointer;transition:all .2s;
}
.gw-nav-circle:hover{border-color:#222222;background:#222222;color:#F4F0E9}
</style>

<div id="sp" style="position:fixed;top:0;inset-inline:0;height:3px;background:#C19A6B;transform:scaleX(0);transform-origin:left;z-index:90;pointer-events:none"></div>

<?php gwRenderAnnouncementBar($pdo); ?>

<header id="header" class="sticky top-0 z-50 bg-white/95 backdrop-blur border-b border-[#DCD6CB] text-[#222222]">
  <div class="max-w-[1400px] mx-auto px-3 sm:px-5 flex items-center justify-between gap-2 sm:gap-3 xl:gap-6 h-[72px] sm:h-[84px] transition-all" id="headerInner">
    <a href="<?= e(gwUrl('index.php')) ?>" class="shrink-0">
      <img id="logoFull" src="<?= e(gwUrl('logo/gray-walls-logo-charcoal.svg')) ?>" alt="Gray Walls" class="h-[44px] sm:h-[50px] xl:h-[56px] w-auto transition-all">
    </a>

    <nav class="hidden lg:flex items-center lg:gap-4 xl:gap-8 text-[11px] xl:text-[12px] tracking-[.08em] xl:tracking-[.12em] uppercase font-medium self-stretch" aria-label="Main">
      <div class="has-mega self-stretch flex items-center" data-mega-container="collections">
        <a class="nav-link<?= $gwNavScript === 'categories.php' ? ' active' : '' ?>" href="<?= e(gwUrl('pages/categories.php')) ?>" data-mega-trigger="gwMegaMenu" aria-haspopup="true" aria-expanded="false" aria-controls="gwMegaMenu"><span data-ar="الأقسام">Categories</span><svg class="gw-nav-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></a>

        <?php if (!empty($gwMegaCategories)): ?>
        <div class="mega" id="gwMegaMenu" aria-hidden="true">
          <div class="max-w-[1400px] mx-auto px-7 py-8 grid grid-cols-12 gap-7">
            <div class="col-span-3 flex flex-col justify-between border-e border-[#DCD6CB] pe-6">
              <div>
                <div class="flex items-center justify-between mb-4">
                  <p class="font-serif text-[19px] text-[#222222]" data-ar="الأقسام والمجموعات">Collections</p>
                  <a href="<?= e(gwUrl('pages/categories.php')) ?>" class="text-[11px] uppercase tracking-[.12em] text-[#765338] hover:text-[#222222] transition-colors" data-ar="كل الأقسام">All →</a>
                </div>
                <div class="flex flex-col gap-1" id="gwMegaCatList">
                  <?php foreach ($gwMegaCategories as $idx => $cat): ?>
                    <a
                      href="<?= e($cat['url']) ?>"
                      class="gw-mega-cat<?= $idx === 0 ? ' is-active' : '' ?>"
                      data-mega-idx="<?= $idx ?>"
                    >
                      <img src="<?= e($cat['thumb']) ?>" alt="<?= e($cat['name_en']) ?>">
                      <span class="gw-mega-cat-title" data-ar="<?= e($cat['name_ar']) ?>"><?= e($cat['name_en']) ?></span>
                      <span class="text-[11px] text-[#8A8479] font-sans">(<?= (int)$cat['count'] ?>)</span>
                    </a>
                  <?php endforeach; ?>
                </div>
              </div>
              <a href="<?= e(gwUrl('pages/products.php')) ?>" class="mt-6 pt-4 border-t border-[#DCD6CB] flex items-center justify-between text-[14px] font-medium text-[#222222] hover:text-[#765338] transition-colors">
                <span data-ar="عرض كل المنتجات">View all products</span>
                <span aria-hidden="true">→</span>
              </a>
            </div>

            <div class="col-span-9">
              <?php foreach ($gwMegaCategories as $idx => $cat): ?>
                <div class="gw-mega-panel grid grid-cols-9 gap-7<?= $idx === 0 ? '' : ' hidden' ?>" data-panel-idx="<?= $idx ?>">
                  <div class="col-span-6 flex flex-col">
                    <div class="flex items-center justify-between mb-4">
                      <span class="text-[11px] tracking-[.16em] uppercase text-[#6A5F4E] font-medium" data-ar="الأكثر طلباً">MOST POPULAR</span>
                      <a href="<?= e($cat['url']) ?>" class="font-serif text-[16px] text-[#222222] hover:text-[#765338] transition-colors flex items-center gap-1.5">
                        <span data-ar="كل <?= e($cat['name_ar']) ?> (<?= (int)$cat['count'] ?>)">All <?= e($cat['name_en']) ?> (<?= (int)$cat['count'] ?>)</span>
                        <span aria-hidden="true">→</span>
                      </a>
                    </div>
                    <div class="grid grid-cols-3 gap-4 flex-1 items-stretch">
                      <?php foreach ($cat['products'] as $pRow): ?>
                        <?= $gwRenderProductCard($pRow) ?>
                      <?php endforeach; ?>
                    </div>
                  </div>

                  <div class="col-span-3">
                    <a href="<?= e($cat['url']) ?>" class="block relative h-full min-h-[300px] rounded-2xl overflow-hidden group">
                      <img src="<?= e($cat['featured_img']) ?>" alt="<?= e($cat['name_en']) ?>" class="w-full h-full object-cover transition-transform duration-500 group-hover:scale-105">
                      <span class="absolute top-4 start-4 bg-[#765338] text-[#F4F0E9] text-[11px] font-medium px-3.5 py-1.5 rounded-full shadow" data-ar="الأفضل مبيعاً">Best Product</span>
                      <div class="absolute inset-x-0 bottom-0 p-5 text-[#F4F0E9]" style="background:linear-gradient(0deg,rgba(34,34,34,.85) 0%,rgba(34,34,34,.35) 55%,transparent 100%)">
                        <p class="font-serif text-[22px] leading-tight" data-ar="أفضل <?= e($cat['name_ar']) ?>">Best <?= e($cat['name_en']) ?></p>
                        <div class="flex items-center justify-between mt-2 text-[11px] tracking-[.12em] uppercase text-[#DCD6CB]">
                          <span>In GRAY WALLS</span>
                          <span>→</span>
                        </div>
                      </div>
                    </a>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
        <?php endif; ?>
      </div>

      <div class="has-mega self-stretch flex items-center" data-mega-container="products">
        <a class="nav-link<?= $gwNavScript === 'products.php' ? ' active' : '' ?>" href="<?= e(gwUrl('pages/products.php')) ?>" data-mega-trigger="gwProductsMegaMenu" aria-haspopup="true" aria-expanded="false" aria-controls="gwProductsMegaMenu"><span data-ar="المنتجات">Products</span><svg class="gw-nav-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg></a>

        <?php if (!empty($gwLatestProductRows)): ?>
        <div class="mega" id="gwProductsMegaMenu" aria-hidden="true">
          <div class="max-w-[1400px] mx-auto px-7 py-8">
            <div class="flex flex-wrap items-center justify-between gap-4 mb-5">
              <div class="flex items-center gap-3">
                <span class="text-[11px] tracking-[.16em] uppercase text-[#6A5F4E] font-medium" data-ar="تصفح سريع">FEATURED PRODUCTS</span>
                <span class="w-px h-4 bg-[#DCD6CB]"></span>
                <a href="<?= e(gwUrl('pages/products.php?sale=1')) ?>" class="text-[12px] text-[#765338] hover:text-[#222222] transition-colors font-medium" data-ar="خصومات الموسم">Season Offer</a>
                <a href="<?= e(gwUrl('pages/products.php?new=1')) ?>" class="text-[12px] text-[#6A5F4E] hover:text-[#222222] transition-colors" data-ar="وصل حديثاً">New Arrivals</a>
                <a href="<?= e(gwUrl('pages/customize.php')) ?>" class="text-[12px] text-[#6A5F4E] hover:text-[#222222] transition-colors" data-ar="تصميم مخصص">Custom Design</a>
              </div>
              <a href="<?= e(gwUrl('pages/products.php')) ?>" class="font-serif text-[16px] text-[#222222] hover:text-[#765338] transition-colors flex items-center gap-1.5">
                <span data-ar="عرض كل المنتجات">View all products</span>
                <span aria-hidden="true">→</span>
              </a>
            </div>
            <div class="grid grid-cols-4 gap-5">
              <?php foreach ($gwLatestProductRows as $pRow): ?>
                <?= $gwRenderProductCard($pRow) ?>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
        <?php endif; ?>
      </div>

      <div class="gw-nav-plain self-stretch flex items-center"><a class="nav-link" href="<?= e($gwHomePrefix . '#calculator') ?>" data-ar="حاسبة السعر">Calculator</a></div>
      <div class="gw-nav-plain self-stretch flex items-center"><a class="nav-link" href="<?= e($gwHomePrefix . '#materials') ?>" data-ar="الخامات">Materials</a></div>
      <div class="gw-nav-plain self-stretch flex items-center"><a class="nav-link" href="<?= e($gwHomePrefix . '#projects') ?>" data-ar="أعمالنا">Projects</a></div>
      <div class="gw-nav-plain self-stretch flex items-center"><a class="nav-link<?= $gwNavScript === 'about.php' ? ' active' : '' ?>" href="<?= e(gwUrl('pages/about.php')) ?>" data-ar="عن جراي وولز">About</a></div>
      <div class="gw-nav-plain self-stretch flex items-center"><a class="nav-link<?= $gwNavScript === 'contact.php' ? ' active' : '' ?>" href="<?= e(gwUrl('pages/contact.php')) ?>" data-ar="تواصل معنا">Contact</a></div>
    </nav>

    <div class="flex items-center gap-0.5 sm:gap-1 shrink-0">
      <button id="searchBtn" type="button" class="ico" aria-label="Search"><svg viewBox="0 0 24 24" fill="none" stroke="#222" stroke-width="1.5" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg></button>
      <?php
        $gwAuthUser = $_SESSION['gw_user'] ?? null;
        $gwIsLoggedIn = !empty($gwAuthUser['id']);
        $gwAccountHref = gwUrl($gwIsLoggedIn ? 'auth/profile.php' : 'auth/login.php');
        $gwAccountTitle = $gwIsLoggedIn ? ('My Profile (' . (string)($gwAuthUser['full_name'] ?? '') . ')') : 'Sign In / Create Account';
        $gwWishIds = gwGetWishlistProductIds($pdo);
        $gwWishCount = count($gwWishIds);
        $gwWishHref = gwUrl('pages/wishlist.php');
      ?>
      <script>
        window.__GW_WISHLIST_IDS = <?= json_encode(array_values($gwWishIds)) ?>;
        window.__GW_WISHLIST_CSRF = <?= json_encode(gwCsrfToken()) ?>;
        window.__GW_WISHLIST_API = <?= json_encode(gwUrl('api/wishlist.php')) ?>;
        window.__GW_LOGGED_IN = <?= $gwIsLoggedIn ? 'true' : 'false' ?>;
        window.__GW_IS_CART_PAGE = <?= $gwIsCartPage ? 'true' : 'false' ?>;
      </script>
      <a id="accountBtn" href="<?= e($gwAccountHref) ?>" class="ico" aria-label="<?= e($gwAccountTitle) ?>" title="<?= e($gwAccountTitle) ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="#222" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/></svg>
        <?php if ($gwIsLoggedIn): ?><span class="absolute top-1.5 inset-inline-end-1.5 w-2 h-2 rounded-full bg-[#765338]" aria-hidden="true"></span><?php endif; ?>
      </a>
      <a id="wishBtn" href="<?= e($gwWishHref) ?>" class="ico" aria-label="Wishlist" title="My Wishlist">
        <svg viewBox="0 0 24 24" fill="none" stroke="#222" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
        <b class="cnt<?= $gwWishCount > 0 ? '' : ' hidden' ?>" id="wishCnt"><?= $gwWishCount ?></b>
      </a>
      <button id="cartBtn" type="button" class="ico" aria-label="Cart"><svg viewBox="0 0 24 24" fill="none" stroke="#222" stroke-width="1.5" stroke-linejoin="round"><path d="M5 8h14l-1 12H6z"/><path d="M9 8V6a3 3 0 016 0v2"/></svg><b class="cnt" id="cartCnt"><?= $gwInitialCartCount ?></b></button>
      <button id="langBtn" type="button" class="ico" aria-label="Change language / تغيير اللغة"><svg viewBox="0 0 24 24" fill="none" stroke="#222" stroke-width="1.5" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"/></svg></button>
      <button id="menuBtn" type="button" class="lg:hidden" aria-label="Open navigation menu" aria-expanded="false" aria-controls="gwMobileDrawer"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h11"/></svg></button>
    </div>
  </div>
</header>

<div id="gwMobileDrawer" class="gw-mob-backdrop" role="dialog" aria-modal="true" aria-label="Navigation Menu" aria-hidden="true">
  <div class="gw-mob-panel">
    <div class="gw-mob-head">
      <a href="<?= e(gwUrl('index.php')) ?>" class="min-w-0 block text-decoration-none" data-mob-nav-link>
        <span class="gw-mob-eyebrow" data-ar="القائمة الرئيسية">Navigation</span>
        <img src="<?= e(gwUrl('logo/gray-walls-logo-charcoal.svg')) ?>" alt="Gray Walls" class="h-[34px] w-auto">
      </a>
      <button type="button" id="gwMobileClose" class="gw-circle-x" aria-label="Close navigation menu">×</button>
    </div>

    <div class="gw-mob-body">
      <button type="button" id="gwMobSearchTrigger" class="gw-mob-search-btn">
        <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
        <span data-ar="ابحث عن ورق حائط أو لون أو خامة...">Search wallpapers, colors, styles...</span>
      </button>

      <nav aria-label="Mobile Navigation">
        <div class="gw-mob-row">
          <div class="gw-mob-row-head">
            <a href="<?= e(gwUrl('index.php')) ?>" class="gw-mob-link<?= $gwIsHome ? ' is-current' : '' ?>" data-mob-nav-link>
              <span data-ar="الرئيسية">Home</span>
              <span class="text-[#B7B2A6] text-base font-sans" aria-hidden="true">→</span>
            </a>
          </div>
        </div>

        <div class="gw-mob-row">
          <div class="gw-mob-row-head">
            <a href="<?= e(gwUrl('pages/products.php')) ?>" class="gw-mob-link<?= $gwNavScript === 'products.php' ? ' is-current' : '' ?>" data-mob-nav-link>
              <span data-ar="المنتجات">Products</span>
            </a>
            <button type="button" class="gw-mob-acc-btn" data-mob-acc="products" aria-expanded="false" aria-controls="gwMobSubProducts" aria-label="Expand Products menu">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M6 9l6 6 6-6"/></svg>
            </button>
          </div>
          <div id="gwMobSubProducts" class="gw-mob-acc-panel">
            <div class="gw-mob-acc-inner">
              <div class="gw-mob-sublist">
                <a href="<?= e(gwUrl('pages/products.php')) ?>" class="gw-mob-sublink" data-mob-nav-link>
                  <span data-ar="جميع المنتجات">All Products</span>
                </a>
                <a href="<?= e(gwUrl('pages/products.php?sale=1')) ?>" class="gw-mob-sublink" data-mob-nav-link>
                  <span data-ar="خصومات الموسم (٢٥٪)">Season Offer (25% Off)</span>
                </a>
                <a href="<?= e(gwUrl('pages/products.php?new=1')) ?>" class="gw-mob-sublink" data-mob-nav-link>
                  <span data-ar="وصل حديثاً">New Arrivals</span>
                </a>
                <a href="<?= e(gwUrl('pages/customize.php')) ?>" class="gw-mob-sublink" data-mob-nav-link>
                  <span data-ar="صمّم جدارك بمقاسك">Custom Wall Design</span>
                </a>
              </div>
            </div>
          </div>
        </div>

        <div class="gw-mob-row">
          <div class="gw-mob-row-head">
            <a href="<?= e(gwUrl('pages/categories.php')) ?>" class="gw-mob-link<?= $gwNavScript === 'categories.php' ? ' is-current' : '' ?>" data-mob-nav-link>
              <span data-ar="الأقسام والمجموعات">Categories</span>
            </a>
            <?php if (!empty($gwMegaCategories)): ?>
            <button type="button" class="gw-mob-acc-btn" data-mob-acc="categories" aria-expanded="false" aria-controls="gwMobSubCategories" aria-label="Expand Categories menu">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M6 9l6 6 6-6"/></svg>
            </button>
            <?php endif; ?>
          </div>
          <?php if (!empty($gwMegaCategories)): ?>
          <div id="gwMobSubCategories" class="gw-mob-acc-panel">
            <div class="gw-mob-acc-inner">
              <div class="gw-mob-sublist">
                <a href="<?= e(gwUrl('pages/categories.php')) ?>" class="gw-mob-sublink font-medium !text-[#765338]" data-mob-nav-link>
                  <span data-ar="عرض جميع الأقسام">All Categories →</span>
                </a>
                <?php foreach ($gwMegaCategories as $mCat): ?>
                  <a href="<?= e($mCat['url']) ?>" class="gw-mob-sublink" data-mob-nav-link>
                    <img src="<?= e($mCat['thumb']) ?>" alt="<?= e($mCat['name_en']) ?>" loading="lazy">
                    <span class="truncate" data-ar="<?= e($mCat['name_ar']) ?>"><?= e($mCat['name_en']) ?></span>
                    <span class="gw-mob-count"><?= (int)$mCat['count'] ?></span>
                  </a>
                <?php endforeach; ?>
              </div>
            </div>
          </div>
          <?php endif; ?>
        </div>

        <span class="gw-mob-group-label" data-ar="استكشف جراي وولز">Studio &amp; Explore</span>

        <div class="gw-mob-row">
          <a href="<?= e(gwUrl('pages/customize.php')) ?>" class="gw-mob-link-sm<?= $gwNavScript === 'customize.php' ? ' is-current' : '' ?>" data-mob-nav-link>
            <span data-ar="صمّم جدارك">Design Your Wall</span>
            <span class="text-[#B7B2A6]" aria-hidden="true">→</span>
          </a>
        </div>
        <div class="gw-mob-row">
          <a href="<?= e($gwHomePrefix . '#calculator') ?>" class="gw-mob-link-sm" data-mob-nav-link>
            <span data-ar="حاسبة المقاس والسعر">Wall Calculator</span>
            <span class="text-[#B7B2A6]" aria-hidden="true">→</span>
          </a>
        </div>
        <div class="gw-mob-row">
          <a href="<?= e($gwHomePrefix . '#materials') ?>" class="gw-mob-link-sm" data-mob-nav-link>
            <span data-ar="الخامات الأوروبية">Materials</span>
            <span class="text-[#B7B2A6]" aria-hidden="true">→</span>
          </a>
        </div>
        <div class="gw-mob-row">
          <a href="<?= e($gwHomePrefix . '#projects') ?>" class="gw-mob-link-sm" data-mob-nav-link>
            <span data-ar="أعمالنا ومشاريعنا">Projects</span>
            <span class="text-[#B7B2A6]" aria-hidden="true">→</span>
          </a>
        </div>
        <div class="gw-mob-row">
          <a href="<?= e(gwUrl('pages/about.php')) ?>" class="gw-mob-link-sm<?= $gwNavScript === 'about.php' ? ' is-current' : '' ?>" data-mob-nav-link>
            <span data-ar="عن جراي وولز">About Us</span>
            <span class="text-[#B7B2A6]" aria-hidden="true">→</span>
          </a>
        </div>
        <div class="gw-mob-row">
          <a href="<?= e(gwUrl('pages/contact.php')) ?>" class="gw-mob-link-sm<?= $gwNavScript === 'contact.php' ? ' is-current' : '' ?>" data-mob-nav-link>
            <span data-ar="تواصل معنا">Contact</span>
            <span class="text-[#B7B2A6]" aria-hidden="true">→</span>
          </a>
        </div>
      </nav>
    </div>

    <div class="gw-mob-foot">
      <div class="gw-mob-actions-grid">
        <a href="<?= e($gwAccountHref) ?>" class="gw-mob-act" data-mob-nav-link>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/></svg>
          <span class="truncate" data-ar="<?= $gwIsLoggedIn ? 'حسابي' : 'تسجيل الدخول' ?>"><?= $gwIsLoggedIn ? 'My Profile' : 'Sign In' ?></span>
        </a>
        <a href="<?= e($gwWishHref) ?>" class="gw-mob-act" data-mob-nav-link>
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
          <span data-ar="المفضلة">Wishlist</span>
          <span id="gwMobWishCnt" class="gw-mob-act-badge<?= $gwWishCount > 0 ? '' : ' hidden' ?>"><?= $gwWishCount ?></span>
        </a>
        <button type="button" id="gwMobCartTrigger" class="gw-mob-act">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><path d="M5 8h14l-1 12H6z"/><path d="M9 8V6a3 3 0 016 0v2"/></svg>
          <span data-ar="السلة">Cart</span>
          <span id="gwMobCartCnt" class="gw-mob-act-badge"><?= $gwInitialCartCount ?></span>
        </button>
        <button type="button" id="gwMobLangBtn" class="gw-mob-act">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3 3 15 0 18M12 3c-3 3-3 15 0 18"/></svg>
          <span data-ar="English">العربية</span>
        </button>
      </div>
    </div>
  </div>
</div>

<div id="search" class="gw-drawer-backdrop" role="dialog" aria-modal="true" aria-label="Search">
  <div class="gw-drawer-panel">
    <div class="px-7 py-6 border-b border-[#DCD6CB] flex items-center justify-between bg-[#FFFFFF]">
      <h2 class="font-serif text-[26px] text-[#222222]" data-ar="البحث">Search</h2>
      <button id="searchX" type="button" class="gw-circle-x" aria-label="Close">×</button>
    </div>

    <div class="p-7 flex-1 overflow-y-auto flex flex-col gap-5">
      <form id="gwSearchForm" action="<?= e(gwUrl('pages/search.php')) ?>" method="get">
        <div class="gw-search-input-wrap">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#6A5F4E" stroke-width="1.8" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg>
          <input id="searchIn" name="q" type="search" autocomplete="off" class="flex-1 bg-transparent text-[#222222] text-[15px] outline-none placeholder:text-[#8E8577]" placeholder="Search for..." data-ar-ph="ابحث عن...">
        </div>
      </form>

      <div id="gwSearchResults" class="flex flex-col gap-0"></div>
    </div>
  </div>
</div>

<?php if (!$gwIsCartPage): ?>
<div id="gwCartDrawer" class="gw-drawer-backdrop" role="dialog" aria-modal="true" aria-label="Shopping Bag">
  <div class="gw-drawer-panel">
    <div class="px-7 py-6 border-b border-[#DCD6CB] flex items-center justify-between bg-[#FFFFFF]">
      <h2 class="font-serif text-[25px] text-[#222222] flex items-start gap-1">
        <span data-ar="سلة التسوق">Your Shopping Bag</span>
        <sup id="gwDrawerCartCount" class="text-[13px] font-sans text-[#765338] font-semibold mt-1"><?= $gwInitialCartCount ?></sup>
      </h2>
      <button id="gwCartClose" type="button" class="gw-circle-x" aria-label="Close">×</button>
    </div>

    <div class="flex-1 overflow-y-auto px-7 py-6 flex flex-col justify-between gap-6">
      <div id="gwCartItemsWrap">
        <?php if (empty($gwCartItems)): ?>
          <div class="py-16 px-4 text-center">
            <div class="text-[#765338] flex items-center justify-center mx-auto mb-5 opacity-85">
              <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.25" stroke-linecap="round" stroke-linejoin="round"><path d="M5 8h14l-1.2 11.2a2 2 0 0 1-2 1.8H8.2a2 2 0 0 1-2-1.8L5 8z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/></svg>
            </div>
            <p class="font-serif text-[22px] leading-snug text-[#222222]" data-ar="سلتك بانتظار تصميم استثنائي.">Your cart is waiting for something beautiful.</p>
            <p class="text-[13px] text-[#6A5F4E] mt-2.5 leading-relaxed max-w-xs mx-auto" data-ar="استكشف مجموعتنا واختر التصميم المثالي لمساحتك.">Explore our collection and find the perfect design for your space.</p>
            <a href="<?= e(gwUrl('pages/products.php')) ?>" class="gw-pill-btn mt-6" data-ar="تصفح المنتجات">Explore Products</a>
          </div>
        <?php else: ?>
          <div class="flex flex-col gap-3.5">
            <?php foreach ($gwCartItems as $ci):
              $ciIsCustom = !empty($ci['is_custom_design']);
              $ciCustomName = trim((string)($ci['custom_design_name'] ?? ''));
              $ciCustomCode = trim((string)($ci['custom_design_code'] ?? ''));
              $ciHasUpload = trim((string)($ci['custom_image_path'] ?? '')) !== '';
              $ciTitleEn = ($ciIsCustom && $ciHasUpload && $ciCustomName !== '') ? $ciCustomName : (string)($ci['p_name_en'] ?? 'Custom Wall Mural');
              $ciTitleAr = ($ciIsCustom && $ciHasUpload) ? 'تصميمك الخاص المرفوع' : (string)($ci['p_name_ar'] ?? $ciTitleEn);
              $ciSlug = (string)($ci['p_slug'] ?? '');
              $ciProdId = (int)($ci['product_id'] ?? 0);
              $ciUrl = $ciIsCustom
                  ? gwUrl('pages/cart.php')
                  : ($ciSlug !== '' ? gwUrl('pages/product.php?slug=' . urlencode($ciSlug) . '&id=' . $ciProdId) : gwUrl('pages/cart.php'));
              $ciTotal = (float)($ci['total_price'] ?? 0);
              if ($ciTotal <= 0) {
                  $ciTotal = (float)($ci['unit_price'] ?? $ci['p_base_price'] ?? 0) * max(1, (int)($ci['quantity'] ?? 1));
              }
              $ciQty = max(1, (int)($ci['quantity'] ?? 1));
              $ciRawImg = $ciHasUpload
                  ? (string)$ci['custom_image_path']
                  : (!empty($ci['color_img']) ? (string)$ci['color_img'] : (string)($ci['p_detail_img'] ?? ''));
              $ciImg = $gwResolveImg($ciRawImg, '1618220179428-22790b461013', 300);
              $ciMetaParts = [];
              if ($ciCustomCode !== '') {
                  $ciMetaParts[] = $ciCustomCode;
              } elseif (!empty($ci['color_en'])) {
                  $ciMetaParts[] = (string)$ci['color_en'];
              }
              if (!empty($ci['mat_en'])) {
                  $ciMetaParts[] = (string)$ci['mat_en'];
              }
              if (!empty($ci['width_cm']) && !empty($ci['height_cm']) && ($ci['item_type'] ?? 'wall') === 'wall') {
                  $ciMetaParts[] = $ci['width_cm'] . '×' . $ci['height_cm'] . ' cm';
              }
            ?>
              <a href="<?= e($ciUrl) ?>" class="flex items-center gap-3.5 bg-[#FFFFFF] p-3 rounded-2xl border border-[#ECE7DF] hover:border-[#765338] transition-colors">
                <img src="<?= e($ciImg) ?>" alt="<?= e($ciTitleEn) ?>" class="w-16 h-16 rounded-xl object-cover shrink-0 bg-[#F4F0E9]">
                <div class="flex-1 min-w-0">
                  <?php if ($ciIsCustom): ?>
                    <span class="inline-block text-[9px] uppercase tracking-[.12em] font-semibold text-[#765338] bg-[#F4F0E9] px-2 py-0.5 rounded-full mb-1" data-ar="تصميم مخصص">Custom Wall Design</span>
                  <?php endif; ?>
                  <div class="flex items-center justify-between gap-2">
                    <p class="text-[14px] font-medium text-[#222222] truncate" data-ar="<?= e($ciTitleAr) ?>"><?= e($ciTitleEn) ?></p>
                    <span class="text-[11px] bg-[#F4F0E9] text-[#6A5F4E] px-2 py-0.5 rounded-full shrink-0">×<?= $ciQty ?></span>
                  </div>
                  <?php if (!empty($ciMetaParts)): ?>
                    <p class="text-[12px] text-[#6A5F4E] truncate mt-0.5"><?= e(implode(' · ', $ciMetaParts)) ?></p>
                  <?php endif; ?>
                  <p class="text-[13px] text-[#765338] font-semibold mt-1">EGP <?= number_format($ciTotal, 2) ?></p>
                </div>
              </a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <?php if (!empty($gwRecommendations)): ?>
      <div class="border-t border-[#DCD6CB] pt-5">
        <div class="flex items-center justify-between mb-3.5">
          <h3 class="font-serif text-[19px] text-[#222222]" data-ar="قد يعجبك أيضاً">You may also like</h3>
          <div class="flex items-center gap-1.5">
            <button type="button" id="gwRecPrev" class="gw-nav-circle" aria-label="Previous">‹</button>
            <button type="button" id="gwRecNext" class="gw-nav-circle" aria-label="Next">›</button>
          </div>
        </div>
        <div id="gwRecCard" class="flex items-center gap-3.5 bg-[#FFFFFF] p-3 rounded-2xl border border-[#ECE7DF]">
          <img id="gwRecImg" src="<?= e($gwRecommendations[0]['image']) ?>" alt="<?= e($gwRecommendations[0]['title_en']) ?>" class="w-16 h-16 rounded-xl object-cover shrink-0 bg-[#F4F0E9]">
          <div class="flex-1 min-w-0">
            <p id="gwRecTitle" class="text-[14px] font-medium text-[#222222] leading-snug line-clamp-2" data-ar="<?= e($gwRecommendations[0]['title_ar']) ?>"><?= e($gwRecommendations[0]['title_en']) ?></p>
            <p id="gwRecPrice" class="text-[12px] text-[#6A5F4E] mt-1">EGP <?= number_format((float)$gwRecommendations[0]['price'], 2) ?></p>
          </div>
          <a id="gwRecLink" href="<?= e($gwRecommendations[0]['url']) ?>" class="gw-pill-btn shrink-0" data-ar="عرض">View</a>
        </div>
      </div>
      <?php endif; ?>
    </div>

    <div class="border-t border-[#DCD6CB] bg-[#FFFFFF]">
      <div class="px-7 py-3.5 border-b border-[#ECE7DF]">
        <button type="button" id="gwDiscountToggle" class="w-full flex items-center justify-center gap-2 text-[13px] text-[#222222] hover:text-[#765338] transition-colors cursor-pointer">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="12" cy="12" r="9"/><path d="M9 15l6-6M9.5 9.5h.01M14.5 14.5h.01"/></svg>
          <span data-ar="كود الخصم">Coupon Code</span>
        </button>
        <div id="gwDiscountBox" class="hidden mt-3 flex gap-2">
          <input type="text" id="gwDiscountInput" value="" autocomplete="off" class="flex-1 border border-[#DCD6CB] rounded-full px-4 py-2 text-[13px] uppercase outline-none focus:border-[#765338]" placeholder="Enter coupon code" data-ar-ph="أدخل كود الخصم" dir="ltr">
          <button type="button" id="gwDiscountApply" class="gw-pill-btn" data-ar="تطبيق">Apply</button>
        </div>
        <p id="gwDiscountFeedback" class="text-[11px] text-[#765338] mt-1.5 text-center hidden"></p>
      </div>

      <div class="px-7 py-5 bg-[#F4F0E9]/60">
        <div class="flex items-start justify-between gap-4 mb-4">
          <p class="text-[12px] text-[#6A5F4E] leading-relaxed max-w-[190px]" data-ar="يتم حساب الشحن والضرائب عند إتمام الطلب">Taxes and shipping calculated at checkout</p>
          <div class="text-end">
            <p class="text-[12px] text-[#6A5F4E]" data-ar="الإجمالي">Subtotal</p>
            <p id="gwCartSubtotal" class="font-serif text-[21px] text-[#222222] font-semibold">EGP <?= number_format($gwCartSubtotal, 2) ?></p>
          </div>
        </div>
        <div class="grid grid-cols-2 gap-3">
          <a href="<?= e(gwUrl('pages/checkout.php')) ?>" class="gw-pill-btn-primary">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
            <span data-ar="إتمام الطلب">Check out</span>
          </a>
          <a href="<?= e(gwUrl('pages/cart.php')) ?>" class="gw-pill-btn py-3 text-[13px]" data-ar="عرض السلة">View cart</a>
        </div>
      </div>
    </div>
  </div>
</div>
<?php endif; ?>

<script id="gwNavBoot" type="application/json"><?= json_encode($gwNavBootData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>

<script>
(function () {
  window.__gwNavbarDrawersBound = true;
  var navBootEl = document.getElementById('gwNavBoot');
  var navBoot = { searchCatalog: [], recItems: [], searchPageUrl: '', cartPageUrl: '', isCartPage: false };
  try {
    if (navBootEl && navBootEl.textContent) {
      navBoot = JSON.parse(navBootEl.textContent);
    }
  } catch (e) {}

  var searchCatalog = Array.isArray(navBoot.searchCatalog) ? navBoot.searchCatalog : [];
  var recItems = Array.isArray(navBoot.recItems) ? navBoot.recItems : [];
  var isCartPage = !!navBoot.isCartPage;

  function isAr() { return document.documentElement.dir === 'rtl' || document.documentElement.lang === 'ar'; }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (m) {
      if (m === '&') return '&amp;';
      if (m === '<') return '&lt;';
      if (m === '>') return '&gt;';
      if (m === '"') return '&quot;';
      return '&#39;';
    });
  }
  function fmtEgp(n) {
    return 'EGP ' + Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  // =========================================================================
  // 1. DESKTOP HOVER MEGA-MENU CONTROLLER (Desktop-only, non-blocking links)
  // =========================================================================
  var megaContainers = Array.prototype.slice.call(document.querySelectorAll('#header .has-mega'));
  var plainNavItems = Array.prototype.slice.call(document.querySelectorAll('#header .gw-nav-plain'));
  var megaCloseTimer = null;

  function isDesktopNavMode() {
    return window.innerWidth >= 1024;
  }

  function clearMegaTimer() {
    if (megaCloseTimer) {
      clearTimeout(megaCloseTimer);
      megaCloseTimer = null;
    }
  }

  function closeAllMegas(exceptContainer) {
    clearMegaTimer();
    megaContainers.forEach(function (box) {
      if (exceptContainer && box === exceptContainer) return;
      box.classList.remove('is-open');
      var trig = box.querySelector('[data-mega-trigger]');
      var panel = box.querySelector('.mega');
      if (trig) trig.setAttribute('aria-expanded', 'false');
      if (panel) panel.setAttribute('aria-hidden', 'true');
    });
  }

  function openMega(box) {
    if (!box || !isDesktopNavMode()) return;
    clearMegaTimer();
    closeAllMegas(box);
    box.classList.add('is-open');
    var trig = box.querySelector('[data-mega-trigger]');
    var panel = box.querySelector('.mega');
    if (trig) trig.setAttribute('aria-expanded', 'true');
    if (panel) panel.setAttribute('aria-hidden', 'false');
  }

  function scheduleCloseMega(box) {
    clearMegaTimer();
    megaCloseTimer = setTimeout(function () {
      if (box) {
        box.classList.remove('is-open');
        var trig = box.querySelector('[data-mega-trigger]');
        var panel = box.querySelector('.mega');
        if (trig) trig.setAttribute('aria-expanded', 'false');
        if (panel) panel.setAttribute('aria-hidden', 'true');
      }
      megaCloseTimer = null;
    }, 130);
  }

  megaContainers.forEach(function (box) {
    var trig = box.querySelector('[data-mega-trigger]');
    var panel = box.querySelector('.mega');
    if (!trig || !panel) return;

    // True desktop hover: pointerenter opens immediately, pointerleave closes cleanly
    box.addEventListener('pointerenter', function (e) {
      if (e.pointerType === 'touch' || !isDesktopNavMode()) return;
      openMega(box);
    });

    box.addEventListener('pointerleave', function (e) {
      if (e.pointerType === 'touch' || !isDesktopNavMode()) return;
      var toEl = e.relatedTarget;
      if (toEl instanceof Element && box.contains(toEl)) return;
      scheduleCloseMega(box);
    });

    // Keyboard accessibility: ArrowDown opens dropdown & focuses first link; focusout closes when leaving box
    trig.addEventListener('keydown', function (e) {
      if (!isDesktopNavMode()) return;
      if (e.key === 'ArrowDown') {
        e.preventDefault();
        openMega(box);
        var firstFocusable = panel.querySelector('a[href], button:not([disabled])');
        if (firstFocusable) firstFocusable.focus();
      } else if (e.key === 'Escape') {
        closeAllMegas();
      }
    });

    box.addEventListener('focusout', function (e) {
      var nextFocus = e.relatedTarget;
      if (!nextFocus || !(nextFocus instanceof Node) || !box.contains(nextFocus)) {
        if (!box.matches(':hover')) {
          box.classList.remove('is-open');
          trig.setAttribute('aria-expanded', 'false');
          panel.setAttribute('aria-hidden', 'true');
        }
      }
    });
  });

  // Entering unrelated plain nav items immediately closes any open dropdown
  plainNavItems.forEach(function (item) {
    item.addEventListener('pointerenter', function (e) {
      if (e.pointerType === 'touch' || !isDesktopNavMode()) return;
      closeAllMegas();
    });
  });

  // Category preview switching inside the open Collections mega-menu (clicking navigates via native href)
  var catButtons = document.querySelectorAll('#gwMegaCatList .gw-mega-cat');
  var megaPanels = document.querySelectorAll('#gwMegaMenu .gw-mega-panel');

  function activateMegaCategory(idx) {
    catButtons.forEach(function (b, i) { b.classList.toggle('is-active', i === idx); });
    megaPanels.forEach(function (p, i) { p.classList.toggle('hidden', i !== idx); });
  }

  catButtons.forEach(function (link) {
    var idx = Number(link.dataset.megaIdx || 0);
    link.addEventListener('pointerenter', function (e) {
      if (e.pointerType === 'touch') return;
      var parentMega = link.closest('.has-mega');
      if (parentMega && parentMega.classList.contains('is-open')) {
        activateMegaCategory(idx);
      }
    });
    link.addEventListener('focus', function () { activateMegaCategory(idx); });
  });

  // =========================================================================
  // 2. UNIFIED DRAWER & SCROLL-LOCK STATE (Mobile Drawer, Search, Cart)
  // =========================================================================
  var mobDrawer = document.getElementById('gwMobileDrawer');
  var mobClose = document.getElementById('gwMobileClose');
  var menuBtn = document.getElementById('menuBtn');

  var searchBackdrop = document.getElementById('search');
  var searchX = document.getElementById('searchX');
  var searchIn = document.getElementById('searchIn');
  var searchResults = document.getElementById('gwSearchResults');

  var cartBackdrop = document.getElementById('gwCartDrawer');
  var cartClose = document.getElementById('gwCartClose');

  function syncBodyScrollLock() {
    var anyOpen = (mobDrawer && mobDrawer.classList.contains('open'))
      || (searchBackdrop && searchBackdrop.classList.contains('open'))
      || (cartBackdrop && cartBackdrop.classList.contains('open'));
    document.body.style.overflow = anyOpen ? 'hidden' : '';
  }

  function closeMobileDrawer(restoreFocus) {
    if (!mobDrawer) return;
    mobDrawer.classList.remove('open');
    mobDrawer.setAttribute('aria-hidden', 'true');
    if (menuBtn) menuBtn.setAttribute('aria-expanded', 'false');
    syncBodyScrollLock();
    if (restoreFocus && menuBtn) menuBtn.focus();
  }

  function openMobileDrawer() {
    if (!mobDrawer) return;
    closeAllMegas();
    if (searchBackdrop) searchBackdrop.classList.remove('open');
    if (cartBackdrop) cartBackdrop.classList.remove('open');
    mobDrawer.classList.add('open');
    mobDrawer.setAttribute('aria-hidden', 'false');
    if (menuBtn) menuBtn.setAttribute('aria-expanded', 'true');
    syncBodyScrollLock();
    if (mobClose) setTimeout(function () { mobClose.focus(); }, 180);
  }

  function closeCart() {
    if (cartBackdrop) cartBackdrop.classList.remove('open');
    syncBodyScrollLock();
  }
  function openCart() {
    if (isCartPage || !cartBackdrop) return;
    closeAllMegas();
    closeMobileDrawer(false);
    if (searchBackdrop) searchBackdrop.classList.remove('open');
    cartBackdrop.classList.add('open');
    syncBodyScrollLock();
  }
  function closeSearch() {
    if (searchBackdrop) searchBackdrop.classList.remove('open');
    syncBodyScrollLock();
  }
  function openSearch() {
    closeAllMegas();
    closeMobileDrawer(false);
    if (cartBackdrop) cartBackdrop.classList.remove('open');
    if (searchBackdrop) searchBackdrop.classList.add('open');
    syncBodyScrollLock();
    setTimeout(function () { if (searchIn) searchIn.focus(); }, 180);
  }

  // Mobile drawer accordion toggles (dedicated buttons separate from navigation links)
  var mobAccBtns = Array.prototype.slice.call(document.querySelectorAll('#gwMobileDrawer [data-mob-acc]'));
  mobAccBtns.forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      var ctrlId = btn.getAttribute('aria-controls');
      var panel = ctrlId ? document.getElementById(ctrlId) : null;
      if (!panel) return;
      var willOpen = !panel.classList.contains('is-open');
      panel.classList.toggle('is-open', willOpen);
      btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
    });
  });

  // Mobile drawer navigation links close the drawer cleanly while letting the browser navigate natively
  var mobNavLinks = Array.prototype.slice.call(document.querySelectorAll('#gwMobileDrawer [data-mob-nav-link]'));
  mobNavLinks.forEach(function (a) {
    a.addEventListener('click', function () {
      closeMobileDrawer(false);
    });
  });

  // Mobile drawer utility buttons (Search, Cart, Language)
  var mobSearchBtn = document.getElementById('gwMobSearchTrigger');
  if (mobSearchBtn) {
    mobSearchBtn.addEventListener('click', function () { openSearch(); });
  }
  var mobCartBtn = document.getElementById('gwMobCartTrigger');
  if (mobCartBtn) {
    mobCartBtn.addEventListener('click', function () {
      closeMobileDrawer(false);
      if (isCartPage) {
        window.scrollTo({ top: 0, behavior: 'smooth' });
      } else {
        openCart();
      }
    });
  }
  var mobLangBtn = document.getElementById('gwMobLangBtn');
  if (mobLangBtn) {
    mobLangBtn.addEventListener('click', function () {
      var topLang = document.getElementById('langBtn');
      if (topLang) topLang.click();
    });
  }

  // Keep mobile wishlist counter synchronized with global wishlist events
  document.addEventListener('gw:wishlistchange', function (ev) {
    var det = ev.detail || {};
    var mobWish = document.getElementById('gwMobWishCnt');
    if (mobWish && typeof det.count === 'number') {
      mobWish.textContent = String(det.count);
      mobWish.classList.toggle('hidden', det.count <= 0);
    }
  });

  if (mobClose) mobClose.addEventListener('click', function () { closeMobileDrawer(true); });
  if (mobDrawer) mobDrawer.addEventListener('click', function (e) { if (e.target === mobDrawer) closeMobileDrawer(true); });

  document.addEventListener('click', function (e) {
    var target = e.target;
    if (!(target instanceof Element)) return;

    if (target.closest('#menuBtn')) {
      e.preventDefault();
      e.stopImmediatePropagation();
      if (mobDrawer && mobDrawer.classList.contains('open')) {
        closeMobileDrawer(true);
      } else {
        openMobileDrawer();
      }
      return;
    }

    if (target.closest('#searchBtn')) {
      e.preventDefault();
      e.stopImmediatePropagation();
      openSearch();
      return;
    }

    if (target.closest('#cartBtn')) {
      e.preventDefault();
      e.stopImmediatePropagation();
      if (isCartPage) {
        window.scrollTo({ top: 0, behavior: 'smooth' });
        return;
      }
      openCart();
      return;
    }

    if (!target.closest('#header .has-mega')) {
      closeAllMegas();
    }
  }, true);

  window.addEventListener('resize', function () {
    if (isDesktopNavMode()) {
      closeMobileDrawer(false);
    } else {
      closeAllMegas();
    }
  });

  if (searchX) searchX.addEventListener('click', closeSearch);
  if (searchBackdrop) searchBackdrop.addEventListener('click', function (e) { if (e.target === searchBackdrop) closeSearch(); });

  if (cartClose) cartClose.addEventListener('click', closeCart);
  if (cartBackdrop) cartBackdrop.addEventListener('click', function (e) { if (e.target === cartBackdrop) closeCart(); });

  function renderLiveSearch() {
    if (!searchIn || !searchResults) return;
    var raw = searchIn.value.trim();
    var q = raw.toLowerCase();
    if (!q) {
      searchResults.innerHTML = '';
      return;
    }

    var tokens = q.split(/\s+/).filter(Boolean);
    var matches = searchCatalog.filter(function (p) {
      var hay = [p.title_en, p.title_ar, p.sku, p.cat_en, p.cat_ar, p.desc_en, p.desc_ar, p.color]
        .join(' ')
        .toLowerCase();
      return tokens.every(function (tk) { return hay.indexOf(tk) !== -1; });
    });

    if (!matches.length) {
      searchResults.innerHTML = '<p class="text-[14px] text-[#6A5F4E] py-6 text-center">' + (isAr() ? 'لا توجد نتائج مطابقة لـ' : 'No matching products for') + ' "' + esc(raw) + '"</p>';
      return;
    }

    var searchUrl = (navBoot.searchPageUrl || 'pages/search.php') + '?q=' + encodeURIComponent(raw);
    var head = '<div class="flex items-center justify-between mb-2">' +
      '<p class="text-[12px] tracking-[.14em] uppercase text-[#765338] font-medium">' + (isAr() ? 'منتجات مطابقة' : 'Matching products') + ' (' + matches.length + ')</p>' +
      '<a href="' + esc(searchUrl) + '" class="text-[12px] underline underline-offset-4 text-[#222222] hover:text-[#765338]">' + (isAr() ? 'عرض كل النتائج →' : 'View all →') + '</a>' +
      '</div>';

    var items = matches.slice(0, 8).map(function (p) {
      var title = isAr() ? (p.title_ar || p.title_en) : p.title_en;
      var cat = isAr() ? (p.cat_ar || p.cat_en) : p.cat_en;
      return '<a href="' + esc(p.url) + '" class="flex items-center gap-4 py-3 px-2 rounded-xl hover:bg-[#F4F0E9] transition-colors">' +
        '<img src="' + esc(p.image) + '" alt="' + esc(title) + '" class="w-[72px] h-[72px] rounded-xl object-cover shrink-0 bg-[#F4F0E9]">' +
        '<div class="flex-1 min-w-0">' +
          (cat ? '<p class="text-[11px] tracking-[.08em] uppercase text-[#8E8577] truncate">' + esc(cat) + '</p>' : '') +
          '<p class="text-[15px] text-[#222222] leading-snug">' + esc(title) + '</p>' +
          '<p class="text-[14px] font-semibold text-[#222222] mt-0.5">' + Number(p.price).toFixed(2) + ' EGP</p>' +
        '</div>' +
        '<span class="text-[#B7B2A6] text-xl px-1">' + (isAr() ? '‹' : '›') + '</span>' +
      '</a>';
    }).join('');

    searchResults.innerHTML = head + items;
  }

  if (searchIn) searchIn.addEventListener('input', renderLiveSearch);

  var recIdx = 0;
  var recImg = document.getElementById('gwRecImg');
  var recTitle = document.getElementById('gwRecTitle');
  var recPrice = document.getElementById('gwRecPrice');
  var recLink = document.getElementById('gwRecLink');

  function renderRec(i) {
    if (!recItems.length || !recImg) return;
    recIdx = (i + recItems.length) % recItems.length;
    var item = recItems[recIdx];
    var title = isAr() ? (item.title_ar || item.title_en) : item.title_en;
    recImg.src = item.image;
    recImg.alt = title;
    if (recTitle) recTitle.textContent = title;
    if (recPrice) recPrice.textContent = fmtEgp(item.price);
    if (recLink) recLink.href = item.url;
  }
  var prevBtn = document.getElementById('gwRecPrev');
  var nextBtn = document.getElementById('gwRecNext');
  if (prevBtn) prevBtn.addEventListener('click', function () { renderRec(recIdx - 1); });
  if (nextBtn) nextBtn.addEventListener('click', function () { renderRec(recIdx + 1); });

  var discToggle = document.getElementById('gwDiscountToggle');
  var discBox = document.getElementById('gwDiscountBox');
  var discInput = document.getElementById('gwDiscountInput');
  var discApply = document.getElementById('gwDiscountApply');
  var discFeedback = document.getElementById('gwDiscountFeedback');
  if (discToggle) discToggle.addEventListener('click', function () { if (discBox) discBox.classList.toggle('hidden'); });
  if (discApply && discInput) {
    discApply.addEventListener('click', function () {
      var code = discInput.value.trim();
      var fd = new FormData();
      fd.append('action', 'apply_promo');
      fd.append('code', code);
      fetch(navBoot.cartPageUrl || 'pages/cart.php', { method: 'POST', body: fd })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (!discFeedback) return;
          discFeedback.classList.remove('hidden');
          if (d && d.promoStatus === 'valid') {
            discFeedback.style.color = '#15803d';
            discFeedback.textContent = isAr() ? (d.promoMessageAr || ('تم تطبيق الكود ' + d.promoCode)) : (d.promoMessageEn || ('Coupon ' + d.promoCode + ' applied'));
            discInput.value = '';
            var subEl = document.getElementById('gwCartSubtotal');
            if (subEl && typeof d.printSubtotal === 'number') {
              var nextSub = Math.max(0, Number(d.printSubtotal) - Number(d.discountAmount || 0));
              subEl.textContent = fmtEgp(nextSub);
            }
          } else if (d && (d.promoStatus === 'empty' || d.promoStatus === 'removed')) {
            discFeedback.style.color = '#6A5F4E';
            discFeedback.textContent = isAr() ? (d.promoMessageAr || 'يرجى إدخال كود الخصم') : (d.promoMessageEn || 'Please enter a coupon code');
          } else {
            discFeedback.style.color = '#B3261E';
            discFeedback.textContent = isAr() ? (d && d.promoMessageAr ? d.promoMessageAr : 'كود الخصم غير صالح') : (d && d.promoMessageEn ? d.promoMessageEn : 'Invalid coupon code');
          }
        })
        .catch(function () {});
    });
  }

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      var activeMega = document.querySelector('#header .has-mega.is-open');
      if (activeMega) {
        var wasInside = document.activeElement && activeMega.contains(document.activeElement);
        var trig = activeMega.querySelector('[data-mega-trigger]');
        closeAllMegas();
        if (wasInside && trig) trig.focus();
      }
      if (mobDrawer && mobDrawer.classList.contains('open')) {
        closeMobileDrawer(true);
      }
      closeSearch();
      closeCart();
    }
  });
})();
</script>