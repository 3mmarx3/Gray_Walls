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
$gwHomePrefix = $gwIsHome ? '' : gwUrl('index.php');

$gwSessionId = session_id();
$gwInitialCartCount = 0;
try {
    $cSt = $pdo->prepare('SELECT COALESCE(SUM(quantity), 0) FROM cart_items WHERE session_id = ?');
    $cSt->execute([$gwSessionId]);
    $gwInitialCartCount = (int)$cSt->fetchColumn();
} catch (Throwable $e) {
}

$gwTopBarRow = null;
try {
    $gwTopBarRow = $pdo->query("SELECT * FROM home_banners WHERE banner_key = 'top_bar' AND is_active = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: null;
} catch (Throwable $e) {
}
$gwTopBar = $gwTopBarRow ?: [
    'text_en' => 'Delivery across Egypt · Printed to your size · We confirm before printing',
    'text_ar' => 'شحن لكل مكان · مقاسك بالسنتيمتر · نؤكد معاك قبل الطباعة',
];
?>
<style id="gwGlobalNavStyles">
.nav-link{position:relative;padding:30px 0;display:inline-block}
.nav-link:after{content:"";position:absolute;inset-inline:0;bottom:22px;height:2px;background:#765338;transform:scaleX(0);transition:transform .3s}
.has-mega:hover .nav-link:after,.has-mega:focus-within .nav-link:after,.nav-link:hover:after,.nav-link.active:after{transform:scaleX(1)}
.mega{position:absolute;inset-inline:0;top:100%;background:#fff;border-top:1px solid #DCD6CB;opacity:0;visibility:hidden;transform:translateY(10px);transition:all .25s ease-out;box-shadow:0 20px 40px rgba(0,0,0,.08);z-index:60}
.has-mega:hover .mega,.has-mega:focus-within .mega{opacity:1;visibility:visible;transform:none}
.mega a.ml{display:block;padding:5px 0;font-size:14px;color:#6A5F4E;text-transform:none;letter-spacing:0;font-weight:400;transition:color .2s,padding .2s}
.mega a.ml:hover{color:#765338;padding-inline-start:6px}
.mega h4{font-family:'TM Serif',Georgia,serif;font-size:18px;margin-bottom:8px;text-transform:none;letter-spacing:0;color:#222}
.shrunk{height:68px!important}
.shrunk .nav-link{padding:22px 0}
.shrunk .nav-link:after{bottom:14px}
.shrunk-logo{height:38px!important}
.ico{width:40px;height:40px;display:inline-flex;align-items:center;justify-content:center;position:relative;border-radius:50%;transition:background .2s;cursor:pointer}
.ico:hover{background:#DCD6CB}
.ico svg{width:22px;height:22px}
.cnt{position:absolute;top:2px;inset-inline-end:0;background:#765338;color:#fff;font-size:10px;min-width:16px;height:16px;border-radius:99px;display:flex;align-items:center;justify-content:center;padding:0 3px}
#search{position:fixed;inset:0;z-index:80;background:rgba(34,34,34,.92);display:none;align-items:flex-start;justify-content:center;padding:14vh 20px}
#search.open{display:flex}
.chip{border:1px solid #B7B2A6;padding:8px 14px;font-size:13px;border-radius:2px;background:#fff;color:#222;transition:all .2s}
.chip:hover{border-color:#222}
.cta-h{position:relative;overflow:hidden;isolation:isolate;display:inline-flex;align-items:center;gap:10px;background:#222;color:#F4F0E9;padding:13px 20px;font-size:11px;letter-spacing:.14em;text-transform:uppercase;font-weight:500;border-radius:2px}
.cta-h:before{content:"";position:absolute;inset:0;background:#765338;transform:translateY(101%);transition:transform .45s cubic-bezier(.2,.7,.2,1);z-index:-1}
.cta-h:hover:before{transform:none}
.cta-h svg{width:16px;height:16px;flex:none;transition:transform .3s}
[dir="rtl"] .cta-h{letter-spacing:0}
[dir="rtl"] .cta-h svg{transform:scaleX(-1)}
.logo-fb{font-family:'TM Serif',Georgia,serif;font-size:30px;line-height:1;white-space:nowrap;color:#222}
</style>

<div id="sp" style="position:fixed;top:0;inset-inline:0;height:3px;background:#C19A6B;transform:scaleX(0);transform-origin:left;z-index:90;pointer-events:none"></div>

<?php gwRenderAnnouncementBar($pdo); ?>

<header id="header" class="sticky top-0 z-50 bg-[#F4F0E9]/95 backdrop-blur border-b border-[#DCD6CB] text-[#222222]">
  <div class="max-w-[1400px] mx-auto px-5 flex items-center justify-between gap-6 h-[84px] transition-all" id="headerInner">
    <a href="<?= e(gwUrl('index.php')) ?>" class="shrink-0"><img id="logoFull" src="<?= e(gwUrl('logo/gray-walls-logo-charcoal.svg')) ?>" alt="Gray Walls" class="h-[56px] w-auto transition-all"></a>
    <nav class="hidden lg:flex items-center gap-9 text-[12px] tracking-[.12em] uppercase font-medium self-stretch" aria-label="Main">
      <div class="has-mega self-stretch flex items-center">
        <a class="nav-link<?= in_array($gwNavScript, ['categories.php', 'products.php'], true) ? ' active' : '' ?>" href="<?= e(gwUrl('pages/categories.php')) ?>" data-ar="المجموعات">Collections</a>
        <div class="mega"><div class="max-w-[1400px] mx-auto px-5 py-8 grid grid-cols-2 lg:grid-cols-5 gap-8">
          <div><h4 data-ar="نباتي وزهور">Botanical &amp; Floral</h4><a class="ml" href="<?= e(gwUrl('pages/search.php?category=nature')) ?>" data-ar="نباتات">Botanical</a><a class="ml" href="<?= e(gwUrl('pages/search.php?category=nature')) ?>" data-ar="زهور">Flowers</a><a class="ml" href="<?= e(gwUrl('pages/search.php?category=nature')) ?>" data-ar="أوراق شجر">Leaves</a><a class="ml" href="<?= e(gwUrl('pages/search.php?category=nature')) ?>" data-ar="استوائي">Tropical</a></div>
          <div><h4 data-ar="طبيعة ومناظر">Landscapes &amp; Nature</h4><a class="ml" href="<?= e(gwUrl('pages/search.php?category=nature')) ?>" data-ar="غابات">Forest</a><a class="ml" href="<?= e(gwUrl('pages/search.php?category=nature')) ?>" data-ar="جبال">Mountain</a><a class="ml" href="<?= e(gwUrl('pages/search.php?category=nature')) ?>" data-ar="بحر">Ocean</a><a class="ml" href="<?= e(gwUrl('pages/search.php?category=nature')) ?>" data-ar="صحراء وكثبان">Desert &amp; Dunes</a></div>
          <div><h4 data-ar="فن وتجريد">Art &amp; Abstract</h4><a class="ml" href="<?= e(gwUrl('pages/search.php?category=abstract')) ?>" data-ar="تجريدي">Abstract</a><a class="ml" href="<?= e(gwUrl('pages/search.php?category=abstract')) ?>" data-ar="آرت ديكو">Art Deco</a><a class="ml" href="<?= e(gwUrl('pages/search.php?category=marble')) ?>" data-ar="رخام">Marble</a><a class="ml" href="<?= e(gwUrl('pages/search.php?category=arabic')) ?>" data-ar="خط عربي">Arabic Calligraphy</a></div>
          <div><h4 data-ar="حسب الغرفة">By Room</h4><a class="ml" href="<?= e(gwUrl('pages/products.php')) ?>" data-ar="غرفة معيشة">Living room</a><a class="ml" href="<?= e(gwUrl('pages/products.php')) ?>" data-ar="غرفة نوم">Bedroom</a><a class="ml" href="<?= e(gwUrl('pages/search.php?category=kids')) ?>" data-ar="غرف الأطفال">Kids room</a><a class="ml" href="<?= e(gwUrl('pages/products.php')) ?>" data-ar="فنادق ومطاعم">Hotels &amp; Restaurants</a></div>
          <div class="flex flex-col gap-3">
            <a href="<?= e(gwUrl('pages/categories.php')) ?>" class="block relative h-[170px] overflow-hidden rounded-sm zoom"><img class="w-full h-full object-cover" src="<?= e(gwImgUrl('1448375240586-882707db888b', 700)) ?>" alt="Collections"><span class="absolute inset-x-0 bottom-0 p-4 text-[#F4F0E9] font-serif text-lg" style="background:linear-gradient(0deg,rgba(34,34,34,.8),transparent)" data-ar="المجموعات">Collections</span></a>
          </div>
        </div></div>
      </div>
      <div class="self-stretch flex items-center"><a class="nav-link<?= $gwNavScript === 'products.php' ? ' active' : '' ?>" href="<?= e(gwUrl('pages/products.php')) ?>" data-ar="المنتجات">Products</a></div>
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

<div id="search" role="dialog" aria-label="Search">
  <div class="w-full max-w-2xl">
    <div class="flex items-center gap-3 border-b border-[#B7B2A6] pb-3"><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="#F4F0E9" stroke-width="1.5"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/></svg><input id="searchIn" class="flex-1 bg-transparent text-[#F4F0E9] text-2xl font-serif outline-none placeholder:text-[#B7B2A6]" placeholder="Search designs, styles, materials" data-ar-ph="ابحث عن تصميم أو أسلوب أو خامة"><button id="searchX" type="button" class="text-[#F4F0E9] text-3xl" aria-label="Close">×</button></div>
    <div class="mt-6 flex flex-wrap gap-2 text-sm">
      <a href="<?= e(gwUrl('pages/search.php?category=nature')) ?>" class="chip">Botanical</a>
      <a href="<?= e(gwUrl('pages/search.php?category=nature')) ?>" class="chip">Forest</a>
      <a href="<?= e(gwUrl('pages/search.php?category=abstract')) ?>" class="chip">Abstract</a>
      <a href="<?= e(gwUrl('pages/search.php?category=marble')) ?>" class="chip">Marble</a>
      <a href="<?= e(gwUrl('pages/search.php?category=kids')) ?>" class="chip">Kids</a>
    </div>
  </div>
</div>
