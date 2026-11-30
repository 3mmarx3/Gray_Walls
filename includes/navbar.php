<?php
declare(strict_types=1);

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
    $cardSource = (string)@file_get_contents($gwProductCardPath);
    if (preg_match('/function\s+([a-zA-Z0-9_]+)\s*\(/', $cardSource, $m)) {
        require_once $gwProductCardPath;
        if (function_exists($m[1])) {
            $gwProductCardFn = $m[1];
        }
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
    $catRows = $pdo->query("SELECT * FROM categories WHERE is_active = 1 ORDER BY display_order ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $prodSql = "SELECT p.*, c.slug AS category_slug, c.name_en AS category_name_en, c.name_ar AS category_name_ar
                FROM products p
                LEFT JOIN categories c ON c.id = p.category_id
                WHERE p.is_active = 1
                ORDER BY p.is_featured DESC, p.is_new DESC, p.id DESC";
    $prodRows = $pdo->query($prodSql)->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $productsByCatId = [];
    foreach ($prodRows as $pr) {
        $pId = (int)$pr['id'];
        $catId = (int)$pr['category_id'];
        $pSlug = (string)$pr['slug'];
        $pNameEn = (string)$pr['name_en'];
        $pNameAr = (string)$pr['name_ar'];
        $pPrice = (float)($pr['sale_price'] ?: $pr['base_price']);
        $pImgUrl = $gwResolveImg((string)$pr['detail_img'], '1618220179428-22790b461013', 600);
        $pUrl = gwUrl('pages/product.php?slug=' . urlencode($pSlug) . '&id=' . $pId);

        $pr['resolved_image'] = $pImgUrl;
        $pr['product_url'] = $pUrl;

        $productsByCatId[$catId][] = $pr;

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

    $gwLatestProductRows = array_slice($prodRows, 0, 4);

    foreach ($catRows as $cr) {
        $cId = (int)$cr['id'];
        $cSlug = (string)$cr['slug'];
        $catProducts = $productsByCatId[$cId] ?? [];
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
            'url' => gwUrl('pages/search.php?category=' . urlencode($cSlug)),
            'products' => array_slice($catProducts, 0, 3),
        ];
    }
} catch (Throwable $e) {
}

$gwRecommendations = array_slice($gwAllSearchProducts, 0, 6);
?>
<style id="gwGlobalNavStyles">
.nav-link{position:relative;padding:30px 0;display:inline-block}
.nav-link:after{content:"";position:absolute;inset-inline:0;bottom:22px;height:2px;background:#765338;transform:scaleX(0);transition:transform .3s}
.has-mega:hover .nav-link:after,.has-mega:focus-within .nav-link:after,.nav-link:hover:after,.nav-link.active:after{transform:scaleX(1)}

.mega{
  position:absolute;inset-inline:0;top:100%;
  background:#FAF8F4;
  border-top:1px solid #DCD6CB;
  border-radius:0 0 28px 28px;
  opacity:0;visibility:hidden;transform:translateY(10px);
  transition:all .28s cubic-bezier(.2,.7,.2,1);
  box-shadow:0 24px 60px rgba(34,34,34,.14);
  z-index:60;
  text-transform:none;letter-spacing:0;
}
.has-mega:hover .mega,.has-mega:focus-within .mega{opacity:1;visibility:visible;transform:none}
.gw-mega-cat{
  display:flex;align-items:center;gap:12px;width:100%;text-align:start;
  padding:10px 4px;border-bottom:1px solid transparent;
  color:#6A5F4E;transition:all .2s;cursor:pointer;background:transparent;
}
.gw-mega-cat:hover,.gw-mega-cat.is-active{color:#222222;border-bottom-color:#765338}
.gw-mega-cat img{width:42px;height:42px;border-radius:8px;object-fit:cover;flex:none;border:1px solid #DCD6CB;transition:transform .25s}
.gw-mega-cat.is-active img{transform:scale(1.04);border-color:#765338}
.gw-mega-cat-title{font-family:'TM Serif',Georgia,serif;font-size:17px;line-height:1.25;font-weight:400}

.gw-pill-btn{
  display:inline-flex;align-items:center;justify-content:center;gap:6px;
  border:1px solid #222222;border-radius:999px;padding:7px 14px;
  font-size:12px;font-weight:500;color:#222222;background:transparent;
  transition:all .22s;cursor:pointer;
}
.gw-pill-btn:hover{background:#222222;color:#F4F0E9}
.gw-pill-btn-primary{
  display:inline-flex;align-items:center;justify-content:center;gap:8px;
  border:1px solid #765338;border-radius:999px;padding:12px 18px;
  font-size:13px;font-weight:500;color:#F4F0E9;background:#765338;
  transition:all .22s;cursor:pointer;
}
.gw-pill-btn-primary:hover{background:#222222;border-color:#222222}

.shrunk{height:68px!important}
.shrunk .nav-link{padding:22px 0}
.shrunk .nav-link:after{bottom:14px}
.shrunk-logo{height:38px!important}
.ico{width:40px;height:40px;display:inline-flex;align-items:center;justify-content:center;position:relative;border-radius:50%;transition:background .2s;cursor:pointer}
.ico:hover{background:#DCD6CB}
.ico svg{width:22px;height:22px}
.cnt{position:absolute;top:2px;inset-inline-end:0;background:#765338;color:#fff;font-size:10px;min-width:16px;height:16px;border-radius:99px;display:flex;align-items:center;justify-content:center;padding:0 3px}
.cta-h{position:relative;overflow:hidden;isolation:isolate;display:inline-flex;align-items:center;gap:10px;background:#222;color:#F4F0E9;padding:13px 20px;font-size:11px;letter-spacing:.14em;text-transform:uppercase;font-weight:500;border-radius:2px}
.cta-h:before{content:"";position:absolute;inset:0;background:#765338;transform:translateY(101%);transition:transform .45s cubic-bezier(.2,.7,.2,1);z-index:-1}
.cta-h:hover:before{transform:none}
.cta-h svg{width:16px;height:16px;flex:none;transition:transform .3s}
[dir="rtl"] .cta-h{letter-spacing:0}
[dir="rtl"] .cta-h svg{transform:scaleX(-1)}
.logo-fb{font-family:'TM Serif',Georgia,serif;font-size:30px;line-height:1;white-space:nowrap;color:#222}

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
  background:#FAF8F4;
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
.gw-circle-x{
  width:38px;height:38px;border-radius:999px;
  border:1px solid #DCD6CB;background:#FFFFFF;color:#222222;
  display:inline-flex;align-items:center;justify-content:center;
  cursor:pointer;transition:all .2s;font-size:18px;line-height:1;
}
.gw-circle-x:hover{background:#222222;color:#F4F0E9;border-color:#222222}
.gw-search-input-wrap{
  display:flex;align-items:center;gap:10px;
  border:1.5px solid #222222;border-radius:12px;
  background:#FFFFFF;padding:11px 14px;
  transition:border-color .2s, box-shadow .2s;
}
.gw-search-input-wrap:focus-within{border-color:#765338;box-shadow:0 0 0 3px rgba(118,83,56,.12)}
.gw-nav-circle{
  width:32px;height:32px;border-radius:999px;border:1px solid #DCD6CB;
  background:#FFFFFF;color:#222222;display:inline-flex;align-items:center;justify-content:center;
  cursor:pointer;transition:all .2s;
}
.gw-nav-circle:hover{border-color:#222222;background:#222222;color:#F4F0E9}
</style>

<div id="sp" style="position:fixed;top:0;inset-inline:0;height:3px;background:#C19A6B;transform:scaleX(0);transform-origin:left;z-index:90;pointer-events:none"></div>

<?php gwRenderAnnouncementBar($pdo); ?>

<header id="header" class="sticky top-0 z-50 bg-[#F4F0E9]/95 backdrop-blur border-b border-[#DCD6CB] text-[#222222]">
  <div class="max-w-[1400px] mx-auto px-5 flex items-center justify-between gap-6 h-[84px] transition-all" id="headerInner">
    <a href="<?= e(gwUrl('index.php')) ?>" class="shrink-0">
      <img id="logoFull" src="<?= e(gwUrl('logo/gray-walls-logo-charcoal.svg')) ?>" alt="Gray Walls" class="h-[56px] w-auto transition-all">
    </a>

    <nav class="hidden lg:flex items-center gap-9 text-[12px] tracking-[.12em] uppercase font-medium self-stretch" aria-label="Main">
      <div class="has-mega self-stretch flex items-center">
        <a class="nav-link<?= $gwNavScript === 'categories.php' ? ' active' : '' ?>" href="<?= e(gwUrl('pages/categories.php')) ?>" data-ar="المجموعات">Collections</a>

        <?php if (!empty($gwMegaCategories)): ?>
        <div class="mega" id="gwMegaMenu">
          <div class="max-w-[1400px] mx-auto px-7 py-8 grid grid-cols-12 gap-7">
            <div class="col-span-3 flex flex-col justify-between border-e border-[#DCD6CB] pe-6">
              <div>
                <p class="font-serif text-[19px] text-[#222222] mb-4" data-ar="المجموعات">Collections</p>
                <div class="flex flex-col gap-1" id="gwMegaCatList">
                  <?php foreach ($gwMegaCategories as $idx => $cat): ?>
                    <button
                      type="button"
                      class="gw-mega-cat<?= $idx === 0 ? ' is-active' : '' ?>"
                      data-mega-idx="<?= $idx ?>"
                      data-url="<?= e($cat['url']) ?>"
                    >
                      <img src="<?= e($cat['thumb']) ?>" alt="<?= e($cat['name_en']) ?>">
                      <span class="gw-mega-cat-title" data-ar="<?= e($cat['name_ar']) ?>"><?= e($cat['name_en']) ?></span>
                    </button>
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

      <div class="has-mega self-stretch flex items-center">
        <a class="nav-link<?= $gwNavScript === 'products.php' ? ' active' : '' ?>" href="<?= e(gwUrl('pages/products.php')) ?>" data-ar="المنتجات">Products</a>

        <?php if (!empty($gwLatestProductRows)): ?>
        <div class="mega" id="gwProductsMegaMenu">
          <div class="max-w-[1400px] mx-auto px-7 py-8">
            <div class="flex items-center justify-between mb-5">
              <span class="text-[11px] tracking-[.16em] uppercase text-[#6A5F4E] font-medium" data-ar="أحدث التصاميم">FEATURED PRODUCTS</span>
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

      <div class="self-stretch flex items-center"><a class="nav-link" href="<?= e($gwHomePrefix . '#calculator') ?>" data-ar="حاسبة السعر">Calculator</a></div>
      <div class="self-stretch flex items-center"><a class="nav-link" href="<?= e($gwHomePrefix . '#materials') ?>" data-ar="الخامات">Materials</a></div>
      <div class="self-stretch flex items-center"><a class="nav-link" href="<?= e($gwHomePrefix . '#projects') ?>" data-ar="أعمالنا">Projects</a></div>
      <div class="self-stretch flex items-center"><a class="nav-link<?= $gwNavScript === 'about.php' ? ' active' : '' ?>" href="<?= e(gwUrl('pages/about.php')) ?>" data-ar="عن جراي وولز">About</a></div>
      <div class="self-stretch flex items-center"><a class="nav-link<?= $gwNavScript === 'contact.php' ? ' active' : '' ?>" href="<?= e(gwUrl('pages/contact.php')) ?>" data-ar="تواصل معنا">Contact</a></div>
    </nav>

    <div class="flex items-center gap-1">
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
      <a href="<?= e(gwUrl('pages/customize.php')) ?>" class="cta-h hidden xl:inline-flex"><span data-ar="صمّم جدارك">Design your wall</span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg></a>
      <button id="menuBtn" type="button" class="lg:hidden p-1" aria-label="Menu" aria-expanded="false"><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="#222" stroke-width="1.5"><path d="M3 7h18M3 12h18M3 17h18"/></svg></button>
    </div>
  </div>

  <div id="mobileMenu" class="hidden lg:hidden border-t border-[#DCD6CB] bg-[#F4F0E9]">
    <div class="px-5 py-4 flex flex-col text-[13px] tracking-[.12em] uppercase font-medium">
      <a class="py-3 border-b border-[#DCD6CB]" href="<?= e(gwUrl('pages/categories.php')) ?>" data-ar="المجموعات">Collections</a>
      <a class="py-3 border-b border-[#DCD6CB]" href="<?= e(gwUrl('pages/products.php')) ?>" data-ar="المنتجات">Products</a>
      <a class="py-3 border-b border-[#DCD6CB]" href="<?= e(gwUrl('pages/customize.php')) ?>" data-ar="صمّم جدارك">Design your wall</a>
      <a class="py-3 border-b border-[#DCD6CB]" href="<?= e($gwHomePrefix . '#calculator') ?>" data-ar="حاسبة السعر">Calculator</a>
      <a class="py-3 border-b border-[#DCD6CB]" href="<?= e($gwHomePrefix . '#materials') ?>" data-ar="الخامات">Materials</a>
      <a class="py-3 border-b border-[#DCD6CB]" href="<?= e($gwHomePrefix . '#projects') ?>" data-ar="أعمالنا">Projects</a>
      <a class="py-3 border-b border-[#DCD6CB]" href="<?= e(gwUrl('pages/about.php')) ?>" data-ar="عن جراي وولز">About</a>
      <a class="py-3 border-b border-[#DCD6CB]" href="<?= e(gwUrl('pages/contact.php')) ?>" data-ar="تواصل معنا">Contact</a>
      <a class="py-3 border-b border-[#DCD6CB]" href="<?= e($gwWishHref) ?>" data-ar="المفضلة">Wishlist (<?= $gwWishCount ?>)</a>
      <a class="py-3" href="<?= e($gwAccountHref) ?>" data-ar="<?= $gwIsLoggedIn ? 'حسابي' : 'تسجيل الدخول' ?>"><?= $gwIsLoggedIn ? 'My Profile' : 'Sign In / Account' ?></a>
    </div>
  </div>
</header>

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

      <div id="gwSearchResults" class="flex flex-col gap-3"></div>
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
          <div class="py-12 text-center">
            <p class="font-serif text-[18px] text-[#6A5F4E]" data-ar="سلة التسوق فارغة حالياً">Your shopping bag is empty</p>
            <a href="<?= e(gwUrl('pages/products.php')) ?>" class="gw-pill-btn mt-4" data-ar="تصفح التصاميم">Explore Designs</a>
          </div>
        <?php else: ?>
          <div class="flex flex-col gap-3.5">
            <?php foreach ($gwCartItems as $ci):
              $ciTitleEn = (string)($ci['p_name_en'] ?? 'Custom Wall Mural');
              $ciTitleAr = (string)($ci['p_name_ar'] ?? $ciTitleEn);
              $ciSlug = (string)($ci['p_slug'] ?? '');
              $ciProdId = (int)($ci['product_id'] ?? 0);
              $ciUrl = $ciSlug !== '' ? gwUrl('pages/product.php?slug=' . urlencode($ciSlug) . '&id=' . $ciProdId) : gwUrl('pages/cart.php');
              $ciTotal = (float)($ci['total_price'] ?? 0);
              if ($ciTotal <= 0) {
                  $ciTotal = (float)($ci['unit_price'] ?? $ci['p_base_price'] ?? 0) * max(1, (int)($ci['quantity'] ?? 1));
              }
              $ciQty = max(1, (int)($ci['quantity'] ?? 1));
              $ciRawImg = !empty($ci['color_img']) ? (string)$ci['color_img'] : (string)($ci['p_detail_img'] ?? '');
              $ciImg = $gwResolveImg($ciRawImg, '1618220179428-22790b461013', 300);
              $ciMetaParts = [];
              if (!empty($ci['color_en'])) {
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
          <span data-ar="كود الخصم">Discount</span>
        </button>
        <div id="gwDiscountBox" class="hidden mt-3 flex gap-2">
          <input type="text" id="gwDiscountInput" class="flex-1 border border-[#DCD6CB] rounded-full px-4 py-2 text-[13px] outline-none focus:border-[#765338]" placeholder="Enter promo code" data-ar-ph="أدخل كود الخصم">
          <button type="button" id="gwDiscountApply" class="gw-pill-btn" data-ar="تطبيق">Apply</button>
        </div>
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

<script>
(function () {
  const searchCatalog = <?= json_encode($gwAllSearchProducts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
  const recItems = <?= json_encode($gwRecommendations, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
  const searchPageUrl = <?= json_encode(gwUrl('pages/search.php')) ?>;
  const isCartPage = <?= $gwIsCartPage ? 'true' : 'false' ?>;

  const isAr = () => document.documentElement.dir === 'rtl' || document.documentElement.lang === 'ar';
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, m => ({'&':'&','<':'<','>':'>','"':'"',"'":'''}[m]));
  const fmtEgp = (n) => 'EGP ' + Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

  const catButtons = document.querySelectorAll('#gwMegaCatList .gw-mega-cat');
  const megaPanels = document.querySelectorAll('#gwMegaMenu .gw-mega-panel');

  function activateMegaCategory(idx) {
    catButtons.forEach((b, i) => b.classList.toggle('is-active', i === idx));
    megaPanels.forEach((p, i) => p.classList.toggle('hidden', i !== idx));
  }

  catButtons.forEach((btn) => {
    const idx = Number(btn.dataset.megaIdx || 0);
    btn.addEventListener('mouseenter', () => activateMegaCategory(idx));
    btn.addEventListener('focus', () => activateMegaCategory(idx));
    btn.addEventListener('click', () => {
      if (btn.classList.contains('is-active') && btn.dataset.url) {
        window.location.href = btn.dataset.url;
      } else {
        activateMegaCategory(idx);
      }
    });
  });

  const searchBackdrop = document.getElementById('search');
  const searchX = document.getElementById('searchX');
  const searchIn = document.getElementById('searchIn');
  const searchResults = document.getElementById('gwSearchResults');

  const cartBackdrop = document.getElementById('gwCartDrawer');
  const cartClose = document.getElementById('gwCartClose');

  function closeCart() {
    cartBackdrop?.classList.remove('open');
    document.body.style.overflow = '';
  }
  function openCart() {
    if (isCartPage || !cartBackdrop) return;
    closeSearch();
    cartBackdrop.classList.add('open');
    document.body.style.overflow = 'hidden';
  }
  function closeSearch() {
    searchBackdrop?.classList.remove('open');
    document.body.style.overflow = '';
  }
  function openSearch() {
    closeCart();
    searchBackdrop?.classList.add('open');
    document.body.style.overflow = 'hidden';
    setTimeout(() => searchIn?.focus(), 180);
  }

  document.addEventListener('click', (e) => {
    const target = e.target;
    if (!(target instanceof Element)) return;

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
    }
  }, true);

  searchX?.addEventListener('click', closeSearch);
  searchBackdrop?.addEventListener('click', (e) => { if (e.target === searchBackdrop) closeSearch(); });

  cartClose?.addEventListener('click', closeCart);
  cartBackdrop?.addEventListener('click', (e) => { if (e.target === cartBackdrop) closeCart(); });

  function renderLiveSearch() {
    if (!searchIn || !searchResults) return;
    const raw = searchIn.value.trim();
    const q = raw.toLowerCase();
    if (!q) {
      searchResults.innerHTML = '';
      return;
    }

    const matches = searchCatalog.filter(p => {
      const hay = [p.title_en, p.title_ar, p.sku, p.cat_en, p.cat_ar, p.desc_en, p.desc_ar, p.color]
        .join(' ')
        .toLowerCase();
      return hay.includes(q);
    });

    if (!matches.length) {
      searchResults.innerHTML = `<p class="text-[14px] text-[#6A5F4E] py-6 text-center">${isAr() ? 'لا توجد نتائج مطابقة لـ' : 'No matching designs found for'} "${esc(raw)}"</p>`;
      return;
    }

    const shown = matches.slice(0, 8);
    const itemsHtml = shown.map(p => {
      const title = isAr() ? (p.title_ar || p.title_en) : p.title_en;
      const cat = isAr() ? (p.cat_ar || p.cat_en) : p.cat_en;
      return `
        <a href="${esc(p.url)}" class="flex items-center gap-3.5 p-2.5 rounded-2xl bg-[#FFFFFF] border border-[#ECE7DF] hover:border-[#765338] transition-colors">
          <img src="${esc(p.image)}" alt="${esc(title)}" class="w-16 h-16 rounded-xl object-cover shrink-0 bg-[#F4F0E9]">
          <div class="flex-1 min-w-0">
            <p class="text-[14px] font-medium text-[#222222] truncate">${esc(title)}</p>
            ${cat ? `<p class="text-[11px] text-[#6A5F4E] truncate">${esc(cat)}</p>` : ''}
            <p class="text-[12px] text-[#765338] font-medium mt-0.5">${fmtEgp(p.price)}</p>
          </div>
          <span class="text-[#6A5F4E] text-sm px-2">→</span>
        </a>
      `;
    }).join('');

    const viewAllHref = searchPageUrl + '?q=' + encodeURIComponent(raw);
    const viewAllText = isAr()
      ? `عرض كل النتائج (${matches.length})`
      : `View all results (${matches.length})`;

    searchResults.innerHTML = itemsHtml + `
      <a href="${esc(viewAllHref)}" class="gw-pill-btn w-full mt-2 py-2.5">${viewAllText}</a>
    `;
  }

  searchIn?.addEventListener('input', renderLiveSearch);
  searchIn?.addEventListener('keyup', renderLiveSearch);

  let recIdx = 0;
  const recImg = document.getElementById('gwRecImg');
  const recTitle = document.getElementById('gwRecTitle');
  const recPrice = document.getElementById('gwRecPrice');
  const recLink = document.getElementById('gwRecLink');

  function renderRec(i) {
    if (!recItems.length || !recImg) return;
    recIdx = (i + recItems.length) % recItems.length;
    const item = recItems[recIdx];
    const title = isAr() ? (item.title_ar || item.title_en) : item.title_en;
    recImg.src = item.image;
    recImg.alt = title;
    recTitle.textContent = title;
    recPrice.textContent = fmtEgp(item.price);
    recLink.href = item.url;
  }
  document.getElementById('gwRecPrev')?.addEventListener('click', () => renderRec(recIdx - 1));
  document.getElementById('gwRecNext')?.addEventListener('click', () => renderRec(recIdx + 1));

  const discToggle = document.getElementById('gwDiscountToggle');
  const discBox = document.getElementById('gwDiscountBox');
  discToggle?.addEventListener('click', () => discBox?.classList.toggle('hidden'));

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') { closeSearch(); closeCart(); }
  });
})();
</script>