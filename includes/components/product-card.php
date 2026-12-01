<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/wishlist_service.php';
require_once dirname(__DIR__) . '/offer_service.php';

if (!function_exists('gwRenderProductCardStyles')) {
    function gwRenderProductCardStyles(): void
    {
        if (defined('GW_PRODUCT_CARD_STYLES')) {
            return;
        }
        define('GW_PRODUCT_CARD_STYLES', true);
        ?>
<style id="gwUniversalProductCardStyles">
.gw-pcard{display:flex;flex-direction:column;position:relative}
.gw-pcard-media{position:relative;aspect-ratio:4/5;width:100%;overflow:hidden;background:#F4F0E9}
.gw-pcard-img{width:100%;height:100%;object-fit:cover;display:block;transition:transform 1s ease-out}
.gw-pcard-alt{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;opacity:0;transition:opacity .6s ease,transform 1s ease-out}
.gw-pcard:hover .gw-pcard-img{transform:scale(1.05)}
.gw-pcard:hover .gw-pcard-alt{opacity:1;transform:scale(1.05)}
.gw-pcard-badge{position:absolute;top:0;inset-inline-end:9%;width:52px;height:78px;background:#222222;color:#F4F0E9;font-family:'TM Serif',Georgia,serif;font-size:17px;display:flex;align-items:center;justify-content:center;padding-bottom:12px;border-radius:0 0 999px 999px;z-index:2;pointer-events:none}
.gw-pcard-new{position:absolute;top:58px;inset-inline-start:12px;background:#F4F0E9;color:#222222;font-size:10px;letter-spacing:.14em;text-transform:uppercase;font-weight:600;padding:4px 10px;border-radius:2px;z-index:2;pointer-events:none}
.gw-pcard-actions{position:absolute;bottom:12px;inset-inline:12px;display:flex;align-items:center;justify-content:flex-end;gap:8px;z-index:3}
.gw-pcard-btn{width:42px;height:42px;border-radius:50%;background:#ffffff;color:#222222;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;border:none;flex:none;box-shadow:0 4px 14px rgba(0,0,0,.14);transition:transform .25s,background .2s,color .2s,opacity .25s}
.gw-pcard-btn:hover{background:#222222;color:#ffffff;transform:scale(1.08)}
.gw-pcard-btn svg{width:18px;height:18px}
.gw-pcard-buy{height:42px;padding:0 15px;border-radius:999px;background:#765338;color:#F4F0E9;font-size:11px;letter-spacing:.12em;text-transform:uppercase;font-weight:600;display:inline-flex;align-items:center;justify-content:center;gap:6px;cursor:pointer;border:none;white-space:nowrap;box-shadow:0 4px 14px rgba(0,0,0,.18);transition:transform .25s,background .2s,opacity .25s}
.gw-pcard-buy:hover{background:#222222;transform:translateY(-1px)}
.gw-pcard-buy svg{width:14px;height:14px;flex:none}
.gw-pcard-buy.is-loading,.gw-pcard-btn.is-loading{opacity:.6;pointer-events:none}
[dir="rtl"] .gw-pcard-buy{letter-spacing:0;text-transform:none;font-size:12px}
@media (max-width:639px){.gw-pcard-actions{bottom:8px;inset-inline:8px;gap:6px}.gw-pcard-btn{width:36px;height:36px}.gw-pcard-btn svg{width:16px;height:16px}.gw-pcard-buy{height:36px;padding:0 11px;font-size:10px}}
.gw-pcard-wish{position:absolute;top:12px;inset-inline-start:12px;width:38px;height:38px;border-radius:50%;background:rgba(255,255,255,.92);color:#222222;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;border:none;z-index:4;box-shadow:0 3px 12px rgba(0,0,0,.1);transition:transform .2s,background .2s,color .2s,opacity .2s}
.gw-pcard-wish:hover{background:#222222;color:#ffffff;transform:scale(1.08)}
.gw-pcard-wish svg{width:18px;height:18px;fill:none;stroke:currentColor;stroke-width:1.7;transition:fill .2s,stroke .2s}
.gw-pcard-wish.is-saved{background:#222222;color:#C19A6B}
.gw-pcard-wish.is-saved svg{fill:#C19A6B;stroke:#C19A6B}
.gw-pcard-wish.is-loading{opacity:.55;pointer-events:none}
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
.gw-pcard-offer-pill{position:absolute;top:12px;inset-inline-end:12px;max-width:calc(100% - 72px);background:#222222;color:#F4F0E9;font-size:10px;letter-spacing:.08em;text-transform:uppercase;font-weight:600;padding:5px 10px;border-radius:999px;z-index:3;pointer-events:none;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;box-shadow:0 4px 12px rgba(0,0,0,.16)}
[dir="rtl"] .gw-pcard-offer-pill{letter-spacing:0;text-transform:none;font-size:11px}
.gw-pcard-offer-note{display:inline-flex;align-items:center;gap:5px;margin-top:6px;padding:3px 9px;border-radius:999px;background:#F7F5F0;border:1px solid #E5DFD5;color:#765338;font-size:11px;font-weight:600;line-height:1.3}
</style>
<script>
(function(){
  if(window.__gwProductCardBuyBound) return;
  window.__gwProductCardBuyBound = true;
  var addUrl = <?= json_encode(gwUrl('index.php')) ?>;
  var checkoutUrl = <?= json_encode(gwUrl('pages/checkout.php')) ?>;

  document.addEventListener('click', function(e){
    var btn = e.target && e.target.closest ? e.target.closest('[data-buy-now]') : null;
    if(!btn) return;
    e.preventDefault();
    e.stopPropagation();
    if(btn.classList.contains('is-loading')) return;
    var pid = Number(btn.getAttribute('data-buy-now')) || 0;
    if(!pid) return;
    btn.classList.add('is-loading');

    var fd = new FormData();
    fd.append('action', 'add_to_cart');
    fd.append('product_id', String(pid));

    fetch(addUrl, { method: 'POST', body: fd })
      .then(function(r){ return r.json(); })
      .then(function(d){
        if(d && d.ok){
          var cc = document.getElementById('cartCnt');
          if(cc && typeof d.cart_count !== 'undefined') cc.textContent = d.cart_count;
          var dc = document.getElementById('gwDrawerCartCount');
          if(dc && typeof d.cart_count !== 'undefined') dc.textContent = d.cart_count;
          if(typeof window.gwTrack === 'function'){
            window.gwTrack('add_to_cart', { item_id: pid });
            window.gwTrack('begin_checkout', { item_id: pid });
          }
          window.location.href = checkoutUrl;
        } else {
          btn.classList.remove('is-loading');
        }
      })
      .catch(function(){
        btn.classList.remove('is-loading');
      });
  });
})();
</script>
        <?php
    }
}

if (!function_exists('gwRenderProductCard')) {
    function gwRenderProductCard(array $product, array $options = []): void
    {
        gwRenderProductCardStyles();

        $id = (int)($product['id'] ?? 0);
        $slug = (string)($product['slug'] ?? '');
        $nameEn = (string)($product['name_en'] ?? 'Wallpaper');
        $nameAr = (string)($product['name_ar'] ?? $nameEn);
        $catEn = (string)($product['cat_en'] ?? '');
        $catAr = (string)($product['cat_ar'] ?? $catEn);
        $catSlug = (string)($product['cat_slug'] ?? '');
        $mainImg = (string)(($product['main_img'] ?? '') ?: ($product['detail_img'] ?? ''));
        $altImg = (string)(($product['alt_img'] ?? '') ?: $mainImg);
        $basePrice = (int)round((float)($product['sale_price'] ?: ($product['base_price'] ?? 0)));
        $oldPrice = !empty($product['old_price']) ? (int)round((float)$product['old_price']) : 0;
        $discount = (int)($product['discount_pct'] ?? 0);
        $isNew = !empty($product['is_new']);
        $swatches = is_array($options['swatches'] ?? null) ? $options['swatches'] : [];
        $showCategory = !empty($options['show_category']);
        $quickView = !empty($options['quick_view']);
        $extraClass = trim((string)($options['class'] ?? ''));
        $url = !empty($options['url']) ? (string)$options['url'] : gwUrl('pages/product.php?slug=' . rawurlencode($slug) . '&id=' . $id);
        $dataCatAttr = $catSlug !== '' ? ' data-cat="' . e($catSlug) . '"' : '';
        global $pdo;
        $savedIds = isset($pdo) && $pdo instanceof PDO ? gwGetWishlistProductIds($pdo) : [];
        $isSaved = in_array($id, $savedIds, true);
        $offerSummary = ['has_offer' => false, 'has_immediate_discount' => false];
        if (isset($pdo) && $pdo instanceof PDO && $id > 0) {
            $meta = gwOfferResolveProductMeta($pdo, $id, (int)($product['category_id'] ?? 0), (string)($product['sku'] ?? ''));
            $offerSummary = gwOfferGetProductDisplaySummary($pdo, $id, (int)$meta['category_id'], (string)$meta['sku'], (float)$basePrice);
        }
        $displayPrice = $basePrice;
        $displayOldPrice = $oldPrice;
        if (!empty($offerSummary['has_immediate_discount'])) {
            $discPrice = (int)round((float)$offerSummary['discounted_unit_price']);
            if ($discPrice < $displayPrice) {
                if ($displayOldPrice <= $displayPrice) {
                    $displayOldPrice = $displayPrice;
                }
                $displayPrice = $discPrice;
            }
        }
        $hasDbOffer = !empty($offerSummary['has_offer']);
        $offerBadgeEn = (string)($offerSummary['badge_en'] ?? '');
        $offerBadgeAr = (string)($offerSummary['badge_ar'] ?? $offerBadgeEn);
        $offerShortEn = (string)($offerSummary['short_en'] ?? '');
        $offerShortAr = (string)($offerSummary['short_ar'] ?? $offerShortEn);
        ?>
<article class="gw-pcard reveal zoom <?= e($extraClass) ?>"<?= $dataCatAttr ?> data-product-id="<?= $id ?>">
  <div class="gw-pcard-media">
    <a href="<?= e($url) ?>" class="block w-full h-full">
      <img class="gw-pcard-img" src="<?= e(gwImgUrl($mainImg, 800)) ?>" loading="lazy" alt="<?= e($nameEn) ?>">
      <img class="gw-pcard-alt" src="<?= e(gwImgUrl($altImg, 800)) ?>" loading="lazy" alt="">
    </a>
    <button type="button" class="gw-pcard-wish<?= $isSaved ? ' is-saved' : '' ?>" data-wish-id="<?= $id ?>" aria-pressed="<?= $isSaved ? 'true' : 'false' ?>" aria-label="<?= $isSaved ? 'Remove from wishlist' : 'Add to wishlist' ?>" title="<?= $isSaved ? 'Remove from wishlist' : 'Add to wishlist' ?>">
      <svg viewBox="0 0 24 24"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
    </button>
    <?php if ($hasDbOffer && $offerShortEn !== ''): ?>
      <span class="gw-pcard-offer-pill" data-ar="<?= e($offerShortAr) ?>"><?= e($offerShortEn) ?></span>
    <?php elseif ($discount > 0): ?>
      <span class="gw-pcard-badge"><?= $discount ?>%</span>
    <?php endif; ?>
    <?php if ($isNew && $discount <= 0 && !$hasDbOffer): ?>
      <span class="gw-pcard-new" data-ar="جديد">New</span>
    <?php endif; ?>
    <div class="gw-pcard-actions">
      <button type="button" class="gw-pcard-buy" data-buy-now="<?= $id ?>" aria-label="Buy now">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
        <span data-ar="اطلب الآن">Buy Now</span>
      </button>
      <?php if ($quickView): ?>
        <button type="button" class="gw-pcard-btn" data-qv="<?= $id ?>" aria-label="Quick preview" title="Quick preview">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
        </button>
      <?php endif; ?>
      <button type="button" class="gw-pcard-btn" data-add-id="<?= $id ?>" data-add="<?= $id ?>" aria-label="Add to cart" title="Add to cart">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"><path d="M5 8h14l-1 12H6z"/><path d="M9 8V6a3 3 0 016 0v2"/></svg>
      </button>
    </div>
  </div>
  <a href="<?= e($url) ?>" class="gw-pcard-body">
    <?php if ($showCategory && $catEn !== ''): ?>
      <span class="gw-pcard-cat" data-ar="<?= e($catAr) ?>"><?= e($catEn) ?></span>
    <?php endif; ?>
    <div class="gw-pcard-title-row">
      <span class="gw-pcard-title" data-ar="<?= e($nameAr) ?>"><?= e($nameEn) ?></span>
      <?php if ($swatches): ?>
        <span class="gw-pcard-sw">
          <?php foreach ($swatches as $hex): ?><i style="background:<?= e((string)$hex) ?>"></i><?php endforeach; ?>
        </span>
      <?php endif; ?>
    </div>
    <div class="gw-pcard-price">
      <?php if ($displayOldPrice > 0 && $displayOldPrice > $displayPrice): ?>
        <b class="gw-pcard-price-sale"><?= $displayPrice ?> <span data-ar="جنيه/م²">EGP/m²</span></b>
        <s class="gw-pcard-price-old">(<?= $displayOldPrice ?>)</s>
      <?php else: ?>
        <b class="gw-pcard-price-regular"><?= $displayPrice ?> <span data-ar="جنيه/م²">EGP/m²</span></b>
      <?php endif; ?>
    </div>
    <?php if ($hasDbOffer && $offerBadgeEn !== ''): ?>
      <span class="gw-pcard-offer-note" data-ar="<?= e($offerBadgeAr) ?>"><?= e($offerBadgeEn) ?></span>
    <?php endif; ?>
  </a>
</article>
        <?php
    }
}

if (!function_exists('gwRenderProductCardJsHelper')) {
    function gwRenderProductCardJsHelper(): void
    {
        gwRenderProductCardStyles();
        if (defined('GW_PRODUCT_CARD_JS')) {
            return;
        }
        define('GW_PRODUCT_CARD_JS', true);
        ?>
<script>
window.gwRenderProductCard = function(p, opts) {
  opts = opts || {};
  var ar = !!opts.ar;
  var unit = ar ? 'جنيه/م²' : 'EGP/m²';
  var rawName = ar ? (p.nameAr || p.nameEn || '') : (p.nameEn || '');
  var rawCat = ar ? (p.catAr || p.catEn || '') : (p.catEn || '');
  var esc = function(s){ return String(s==null?'':s).replace(/[&<>"']/g,function(m){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m];}); };
  var fmt = typeof opts.highlight === 'function' ? opts.highlight : esc;
  var sw = (Array.isArray(p.swatches) ? p.swatches : []).map(function(c){ return '<i style="background:'+esc(c)+'"></i>'; }).join('');
  var priceHtml = p.oldPrice
    ? '<b class="gw-pcard-price-sale">'+esc(p.price)+' '+unit+'</b><s class="gw-pcard-price-old">('+esc(p.oldPrice)+')</s>'
    : '<b class="gw-pcard-price-regular">'+esc(p.price)+' '+unit+'</b>';
  var delay = opts.delayMs ? (' style="animation-delay:'+opts.delayMs+'ms"') : '';
  var wishIds = Array.isArray(window.__GW_WISHLIST_IDS) ? window.__GW_WISHLIST_IDS : [];
  var isSaved = wishIds.indexOf(Number(p.id)) !== -1;
  var hasOffer = !!p.offerHas;
  var offerShort = ar ? (p.offerShortAr || p.offerShortEn || '') : (p.offerShortEn || '');
  var offerBadge = ar ? (p.offerBadgeAr || p.offerBadgeEn || '') : (p.offerBadgeEn || '');
  var topBadgeHtml = hasOffer && offerShort
    ? '<span class="gw-pcard-offer-pill">'+esc(offerShort)+'</span>'
    : (p.discount ? '<span class="gw-pcard-badge">'+esc(p.discount)+'%</span>' : '');
  var newBadgeHtml = (p.isNew && !p.discount && !hasOffer) ? '<span class="gw-pcard-new">'+(ar?'جديد':'New')+'</span>' : '';
  var offerNoteHtml = (hasOffer && offerBadge) ? '<span class="gw-pcard-offer-note">'+esc(offerBadge)+'</span>' : '';
  return '<article class="gw-pcard gw-grid-card gw-zoom" data-product-id="'+esc(p.id)+'"'+delay+'>'+
    '<div class="gw-pcard-media">'+
      '<a href="'+esc(p.url)+'" class="block w-full h-full">'+
        '<img class="gw-pcard-img" loading="lazy" src="'+esc(p.img)+'" alt="'+esc(rawName)+'">'+
        '<img class="gw-pcard-alt" loading="lazy" src="'+esc(p.alt || p.img)+'" alt="">'+
      '</a>'+
      '<button type="button" class="gw-pcard-wish'+(isSaved?' is-saved':'')+'" data-wish-id="'+esc(p.id)+'" aria-pressed="'+(isSaved?'true':'false')+'" aria-label="'+(isSaved?'Remove from wishlist':'Add to wishlist')+'"><svg viewBox="0 0 24 24"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg></button>'+
      topBadgeHtml+
      newBadgeHtml+
      '<div class="gw-pcard-actions">'+
        '<button type="button" class="gw-pcard-buy" data-buy-now="'+esc(p.id)+'" aria-label="Buy now"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg><span>'+(ar?'اطلب الآن':'Buy Now')+'</span></button>'+
        (opts.quickView !== false ? '<button type="button" class="gw-pcard-btn" data-qv="'+esc(p.id)+'" aria-label="Quick preview"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg></button>' : '')+
        '<button type="button" class="gw-pcard-btn" data-add-id="'+esc(p.id)+'" data-add="'+esc(p.id)+'" aria-label="Add to cart"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><path d="M5 8h14l-1 12H6z"/><path d="M9 8V6a3 3 0 016 0v2"/></svg></button>'+
      '</div>'+
    '</div>'+
    '<a href="'+esc(p.url)+'" class="gw-pcard-body">'+
      (rawCat ? '<span class="gw-pcard-cat">'+fmt(rawCat)+'</span>' : '')+
      '<div class="gw-pcard-title-row"><span class="gw-pcard-title">'+fmt(rawName)+'</span>'+(sw ? '<span class="gw-pcard-sw">'+sw+'</span>' : '')+'</div>'+
      '<div class="gw-pcard-price">'+priceHtml+'</div>'+
      offerNoteHtml+
    '</a>'+
  '</article>';
};
</script>
        <?php
    }
}