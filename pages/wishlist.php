<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/wishlist_service.php';
require_once __DIR__ . '/../includes/components/product-card.php';
require_once __DIR__ . '/../includes/components/empty-state.php';

$userId = gwCurrentCustomerId();
$isLoggedIn = $userId > 0;
$wishlistProducts = $isLoggedIn ? gwGetWishlistProducts($pdo, $userId) : [];

$pageTitle = 'My Wishlist — Gray Walls';
$pageDescription = 'View and manage your saved Gray Walls custom 3D wallpapers and murals.';

require __DIR__ . '/../includes/storefront_header.php';
?>

<main class="flex-1 max-w-[1400px] w-full mx-auto px-5 py-12 sm:py-16">
  <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 pb-8 border-b border-linen mb-10">
    <div>
      <p class="text-xs tracking-[.22em] uppercase text-bronze mb-2" data-ar="قائمة المفضلة">Saved Collection</p>
      <h1 class="font-serif text-[clamp(32px,5vw,52px)] leading-tight text-charcoal" data-ar="المفضلة">My Wishlist</h1>
      <?php if ($isLoggedIn): ?>
        <p class="text-sm text-umber mt-2">
          <span id="wishPageCount" class="font-semibold text-charcoal"><?= count($wishlistProducts) ?></span>
          <span data-ar="تصميم محفوظ في حسابك">saved design(s) in your account</span>
        </p>
      <?php endif; ?>
    </div>
    <div class="flex flex-wrap gap-3">
      <a href="<?= e(gwUrl('pages/products.php')) ?>" class="px-6 py-3 bg-charcoal text-cream text-xs uppercase tracking-[.16em] font-medium rounded-sm hover:bg-bronze transition-colors" data-ar="تصفح كل التصاميم">Explore Wallpapers</a>
      <?php if ($isLoggedIn): ?>
        <a href="<?= e(gwUrl('auth/profile.php')) ?>" class="px-6 py-3 border border-charcoal text-charcoal text-xs uppercase tracking-[.16em] font-medium rounded-sm hover:bg-charcoal hover:text-cream transition-colors" data-ar="حسابي">My Profile</a>
      <?php endif; ?>
    </div>
  </div>

  <?php if (!$isLoggedIn): ?>
    <?php
    gwRenderEmptyState([
        'class'      => 'my-8 max-w-2xl mx-auto',
        'icon'       => 'wishlist',
        'eyebrow_en' => 'Saved Collection',
        'eyebrow_ar' => 'قائمة المفضلة',
        'title_en'   => 'Sign in to view your saved designs.',
        'title_ar'   => 'سجّل دخولك لعرض تصاميمك المفضلة.',
        'desc_en'    => 'Save your favorite designs and keep everything you love in one place across devices.',
        'desc_ar'    => 'احفظ تصاميمك المفضلة واجمع كل ما يعجبك في مكان واحد من أي جهاز.',
        'primary'    => [
            'label_en' => 'Sign In',
            'label_ar' => 'تسجيل الدخول',
            'href'     => gwUrl('auth/login.php?next=' . rawurlencode(gwUrl('pages/wishlist.php'))),
        ],
        'secondary'  => [
            'label_en' => 'Discover Designs',
            'label_ar' => 'اكتشف التصاميم',
            'href'     => gwUrl('pages/products.php'),
        ],
    ]);
    ?>
  <?php else: ?>
    <?php
    gwRenderEmptyState([
        'id'         => 'wishEmptyState',
        'hidden'     => !empty($wishlistProducts),
        'class'      => 'my-8 max-w-2xl mx-auto',
        'icon'       => 'wishlist',
        'eyebrow_en' => 'Saved Collection',
        'eyebrow_ar' => 'قائمة المفضلة',
        'title_en'   => 'Your wishlist is looking a little empty.',
        'title_ar'   => 'قائمة المفضلة فارغة حالياً.',
        'desc_en'    => 'Save your favorite designs and keep everything you love in one place.',
        'desc_ar'    => 'احفظ تصاميمك المفضلة واجمع كل ما يعجبك في مكان واحد.',
        'primary'    => [
            'label_en' => 'Discover Designs',
            'label_ar' => 'اكتشف التصاميم',
            'href'     => gwUrl('pages/products.php'),
        ],
        'secondary'  => [
            'label_en' => 'Custom Wall Studio',
            'label_ar' => 'استوديو التصميم المخصص',
            'href'     => gwUrl('pages/customize.php'),
        ],
    ]);
    ?>

    <?php if (!empty($wishlistProducts)): ?>
      <div id="wishGrid" class="grid grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-6">
        <?php foreach ($wishlistProducts as $wp): ?>
          <div class="wish-card-wrap" data-wish-card="<?= (int)$wp['id'] ?>">
            <?php gwRenderProductCard($wp, ['swatches' => $wp['swatches'] ?? [], 'show_category' => true]); ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <script>
    document.addEventListener('DOMContentLoaded', function(){
      if (typeof window.gwTrack === 'function') {
        window.gwTrack('view_wishlist', {item_count: <?= count($wishlistProducts) ?>});
      }

      // Quick Add to Cart from Wishlist page
      document.addEventListener('click', function(e){
        var b = e.target && e.target.closest ? e.target.closest('[data-add]') : null;
        if (!b) return;
        e.preventDefault(); e.stopPropagation();
        var pid = Number(b.getAttribute('data-add')) || 0;
        if (!pid) return;
        var fd = new FormData();
        fd.append('action', 'add_to_cart');
        fd.append('product_id', String(pid));
        fetch(<?= json_encode(gwUrl('index.php')) ?>, {method:'POST', body:fd})
          .then(function(r){ return r.json(); })
          .then(function(d){
            if (d && d.ok) {
              var cc = document.getElementById('cartCnt');
              if (cc) cc.textContent = String(d.cart_count);
              if (typeof window.gwShowToast === 'function') window.gwShowToast('Added to cart', false);
              if (typeof window.gwTrack === 'function') window.gwTrack('add_to_cart', {item_id: pid, value: d.value || 0, currency: 'EGP'});
            }
          }).catch(function(){});
      });

      // Live card removal when unfavorited on Wishlist page
      document.addEventListener('gw:wishlistchange', function(ev){
        var det = ev.detail || {};
        var cntEl = document.getElementById('wishPageCount');
        if (cntEl && typeof det.count === 'number') cntEl.textContent = String(det.count);
        if (!det.saved && det.product_id) {
          var wrap = document.querySelector('[data-wish-card="' + det.product_id + '"]');
          if (wrap) {
            wrap.style.transition = 'opacity .25s, transform .25s';
            wrap.style.opacity = '0';
            wrap.style.transform = 'scale(.96)';
            setTimeout(function(){
              wrap.remove();
              var grid = document.getElementById('wishGrid');
              var empty = document.getElementById('wishEmptyState');
              if (grid && grid.children.length === 0 && empty) {
                grid.remove();
                empty.classList.remove('hidden');
              }
            }, 250);
          }
        }
      });
    });
    </script>
  <?php endif; ?>
</main>

<?php require __DIR__ . '/../includes/storefront_footer.php'; ?>
