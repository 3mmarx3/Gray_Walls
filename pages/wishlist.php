<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/wishlist_service.php';
require_once __DIR__ . '/../includes/components/product-card.php';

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
    <div class="max-w-lg mx-auto bg-white border border-linen rounded-sm p-10 text-center space-y-5 my-8">
      <div class="w-14 h-14 rounded-full bg-cream text-bronze flex items-center justify-center mx-auto">
        <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
      </div>
      <h2 class="font-serif text-3xl text-charcoal" data-ar="سجّل دخولك لعرض المفضلة">Sign in to view your Wishlist</h2>
      <p class="text-sm text-umber leading-relaxed" data-ar="احفظ تصاميم ورق الحائط المفضلة لديك وارجع إليها من أي جهاز في أي وقت.">Save your favorite wall murals to your Gray Walls account and access them anytime across devices.</p>
      <div class="flex flex-wrap justify-center gap-3 pt-2">
        <a href="<?= e(gwUrl('auth/login.php?next=' . rawurlencode(gwUrl('pages/wishlist.php')))) ?>" class="px-7 py-3.5 bg-charcoal text-cream text-xs uppercase tracking-[.16em] font-medium rounded-sm hover:bg-bronze transition-colors" data-ar="تسجيل الدخول">Sign In</a>
        <a href="<?= e(gwUrl('auth/register.php')) ?>" class="px-7 py-3.5 border border-charcoal text-charcoal text-xs uppercase tracking-[.16em] font-medium rounded-sm hover:bg-charcoal hover:text-cream transition-colors" data-ar="إنشاء حساب">Create Account</a>
      </div>
    </div>
  <?php else: ?>
    <div id="wishEmptyState" class="<?= empty($wishlistProducts) ? '' : 'hidden ' ?>max-w-lg mx-auto bg-white border border-linen rounded-sm p-10 text-center space-y-5 my-8">
      <div class="w-14 h-14 rounded-full bg-cream text-umber flex items-center justify-center mx-auto">
        <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
      </div>
      <h2 class="font-serif text-3xl text-charcoal" data-ar="قائمة المفضلة فارغة">Your Wishlist is empty</h2>
      <p class="text-sm text-umber leading-relaxed" data-ar="اضغط على أيقونة القلب على أي تصميم ورق حائط لحفظه هنا والرجوع إليه لاحقاً.">Tap the heart icon on any wallpaper mural to save it here for quick comparison and custom sizing.</p>
      <div class="pt-2">
        <a href="<?= e(gwUrl('pages/products.php')) ?>" class="inline-block px-8 py-3.5 bg-charcoal text-cream text-xs uppercase tracking-[.16em] font-medium rounded-sm hover:bg-bronze transition-colors" data-ar="تصفح المتجر">Browse Shop</a>
      </div>
    </div>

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
