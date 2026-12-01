<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/offer_service.php';

function imgUrl(string $src, int $w = 1200): string {
    return gwImgUrl($src, $w);
}

$catRows = $pdo->query('
    SELECT c.id, c.slug, c.name_en, c.name_ar,
           COUNT(p.id) AS prod_count,
           MIN(p.base_price) AS min_price,
           (SELECT pm.src
            FROM products p2
            JOIN product_media pm ON pm.product_id = p2.id AND pm.media_type = "img"
            WHERE p2.category_id = c.id AND p2.is_active = 1
            ORDER BY p2.id ASC, pm.sort_order ASC, pm.id ASC
            LIMIT 1) AS first_media_img,
           (SELECT p3.detail_img
            FROM products p3
            WHERE p3.category_id = c.id AND p3.is_active = 1
            ORDER BY p3.id ASC
            LIMIT 1) AS first_detail_img,
           (SELECT p4.alt_img
            FROM products p4
            WHERE p4.category_id = c.id AND p4.is_active = 1
            ORDER BY p4.id ASC
            LIMIT 1) AS first_alt_img,
           (SELECT p5.short_desc_en
            FROM products p5
            WHERE p5.category_id = c.id AND p5.is_active = 1
            ORDER BY p5.id ASC
            LIMIT 1) AS sample_desc_en,
           (SELECT p6.short_desc_ar
            FROM products p6
            WHERE p6.category_id = c.id AND p6.is_active = 1
            ORDER BY p6.id ASC
            LIMIT 1) AS sample_desc_ar
    FROM categories c
    INNER JOIN products p ON p.category_id = c.id AND p.is_active = 1
    WHERE c.is_active = 1
    GROUP BY c.id, c.slug, c.name_en, c.name_ar
    HAVING COUNT(p.id) > 0
    ORDER BY c.display_order ASC, c.id ASC
')->fetchAll();

$categories = [];
foreach ($catRows as $idx => $r) {
    $slug = (string)$r['slug'];
    $nameEn = (string)$r['name_en'];
    $nameAr = (string)$r['name_ar'];
    $primaryRaw = (string)($r['first_media_img'] ?: ($r['first_detail_img'] ?: '1618220179428-22790b461013'));
    $altRaw = (string)($r['first_alt_img'] ?: $primaryRaw);
    $minPrice = !empty($r['min_price']) ? (int)round((float)$r['min_price']) : 0;
    $count = (int)$r['prod_count'];

    $descEn = trim((string)($r['sample_desc_en'] ?? ''));
    if ($descEn === '') {
        $descEn = $nameEn . ' wall murals printed custom to your exact dimensions.';
    }

    $descAr = trim((string)($r['sample_desc_ar'] ?? ''));
    if ($descAr === '') {
        $descAr = 'تصاميم ' . $nameAr . ' مطبوعة حسب مقاس جدارك بدقة عالية.';
    }

    $catOffer = gwOfferGetCategoryDisplaySummary($pdo, (int)$r['id']);

    $categories[] = [
        'id' => (int)$r['id'],
        'num' => sprintf('%02d', $idx + 1),
        'slug' => $slug,
        'nameEn' => $nameEn,
        'nameAr' => $nameAr,
        'descEn' => $descEn,
        'descAr' => $descAr,
        'count' => $count,
        'minPrice' => $minPrice,
        'offerBadgeEn' => $catOffer ? (string)$catOffer['badge']['pill_en'] : '',
        'offerBadgeAr' => $catOffer ? (string)$catOffer['badge']['pill_ar'] : '',
        'img' => imgUrl($primaryRaw, 1200),
        'alt' => imgUrl($altRaw, 1200),
        'url' => 'search.php?category=' . rawurlencode($slug),
    ];
}

$heroCat = $categories[0] ?? [
    'num' => '01',
    'slug' => 'nature',
    'nameEn' => 'Nature & Botanical',
    'nameAr' => 'طبيعة ونباتات',
    'descEn' => 'Made-to-measure wall designs printed on certified European substrates.',
    'descAr' => 'تصاميم مطبوعة حسب مقاس جدارك بخامات أوروبية معتمدة.',
    'count' => 0,
    'minPrice' => 640,
    'img' => imgUrl('1616486338812-3dadae4b4ace', 1400),
    'alt' => imgUrl('1540518614846-7eded433c457', 1400),
    'url' => 'search.php',
];

$otherCategories = count($categories) > 1 ? array_slice($categories, 1) : [];
?>
<!doctype html>
<html lang="en" dir="ltr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Categories — Gray Walls Custom 3D Wallpaper</title>
<meta name="description" content="Explore Gray Walls custom wallpaper categories printed to your exact wall dimensions.">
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
body{line-height:1.7;font-variant-numeric:tabular-nums;color:#1E1E1C}
[dir="rtl"] body{line-height:1.9}
[dir="rtl"] [class*="tracking-"],[dir="rtl"] .eyebrow{letter-spacing:0!important;text-transform:none!important}
[dir="rtl"] .arrow{display:inline-block;transform:scaleX(-1)}
:focus-visible{outline:2px solid #765338;outline-offset:3px}
img{display:block;max-width:100%}
.eyebrow{font-size:11px;letter-spacing:.24em;text-transform:uppercase;color:#765338;margin-bottom:8px;font-weight:500}
.logo-fb{font-family:'TM Serif',Georgia,serif;font-size:28px;line-height:1;white-space:nowrap;color:#1E1E1C}

.cat-hero{position:relative;overflow:hidden;border-radius:16px;background:#1E1E1C;min-height:420px}
.cat-hero img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;transition:transform 1.1s cubic-bezier(.2,.7,.2,1)}
.cat-hero:hover img{transform:scale(1.04)}
.cat-hero:before{content:"";position:absolute;inset:0;z-index:1;background:linear-gradient(90deg,rgba(24,23,21,.78) 0%,rgba(24,23,21,.44) 55%,rgba(24,23,21,.18) 100%)}
[dir="rtl"] .cat-hero:before{background:linear-gradient(270deg,rgba(24,23,21,.78) 0%,rgba(24,23,21,.44) 55%,rgba(24,23,21,.18) 100%)}

.cat-card{display:block;text-decoration:none;color:inherit}
.cat-frame{position:relative;aspect-ratio:4/5;overflow:hidden;border-radius:14px;background:#F7F5F0}
.cat-frame img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;transition:transform .9s cubic-bezier(.2,.7,.2,1),opacity .55s ease}
.cat-frame img.alt{opacity:0}
.cat-card:hover .cat-frame img.main{transform:scale(1.05)}
.cat-card:hover .cat-frame img.alt{opacity:1;transform:scale(1.04)}
.cat-arrow{display:inline-flex;align-items:center;justify-content:center;width:36px;height:36px;border-radius:50%;border:1px solid #E8E5DF;color:#1E1E1C;transition:background .2s,color .2s,border-color .2s}
.cat-card:hover .cat-arrow{background:#1E1E1C;color:#FFFFFF;border-color:#1E1E1C}
</style>
<?php require_once __DIR__ . "/../includes/tracking/Tracking.php"; GrayWallsTracking::init($pdo); echo GrayWallsTracking::renderHeadScripts("../"); ?>
</head>
<body class="bg-white text-charcoal font-sans antialiased min-h-screen flex flex-col">
<?php echo GrayWallsTracking::renderBodyNoScript(); require __DIR__ . "/../includes/navbar.php"; ?>



<main id="categoriesPage" class="flex-1 max-w-[1480px] w-full mx-auto px-5 sm:px-8 py-10 sm:py-14 space-y-12">

  <section class="flex flex-col lg:flex-row lg:items-end justify-between gap-6 pb-8 border-b border-charcoal">
    <div>
      <p class="eyebrow" data-ar="مجموعات جراي وولز">GRAY WALLS COLLECTIONS</p>
      <h1 class="font-serif font-medium text-[clamp(36px,4.8vw,58px)] leading-[1.05] text-charcoal" data-ar="تصنيفات ورق الحائط">Categories</h1>
      <p class="mt-2.5 text-sm sm:text-base text-umber max-w-2xl" data-ar="تصفح مجموعات التصاميم حسب الفئة والغرفة والخامة، وكل تصميم يُطبع حسب مقاس جدارك.">Browse collections dynamically from our catalog — every mural is printed custom to your exact wall size.</p>
    </div>

    <div class="flex items-center gap-7 text-xs">
      <div>
        <span class="text-[10px] uppercase tracking-[.16em] text-taupe block" data-ar="عدد التصنيفات">Categories</span>
        <b class="font-serif text-2xl sm:text-3xl font-normal text-charcoal mt-0.5 block"><?= count($categories) ?></b>
      </div>
      <span class="w-px h-8 bg-linen"></span>
      <a href="search.php" class="text-xs font-medium text-charcoal underline underline-offset-4 hover:text-bronze transition-colors">
        <span data-ar="عرض جميع التصاميم">View All Designs</span> <span class="arrow">→</span>
      </a>
    </div>
  </section>

  <?php if (!$categories): ?>
    <?php
    require_once __DIR__ . '/../includes/components/empty-state.php';
    gwRenderEmptyState([
        'icon'       => 'products',
        'eyebrow_en' => 'Collections',
        'eyebrow_ar' => 'المجموعات',
        'title_en'   => 'No collections available right now.',
        'title_ar'   => 'لا توجد تصنيفات متاحة حالياً.',
        'desc_en'    => 'Explore our full catalog or design a custom wall mural in our studio.',
        'desc_ar'    => 'استكشف الكتالوج الكامل أو صمّم جدارك في الاستوديو التفاعلي.',
        'primary'    => [
            'label_en' => 'Explore Products',
            'label_ar' => 'تصفح المنتجات',
            'href'     => gwUrl('pages/products.php'),
        ],
        'secondary'  => [
            'label_en' => 'Custom Wall Studio',
            'label_ar' => 'استوديو التصميم المخصص',
            'href'     => gwUrl('pages/customize.php'),
        ],
    ]);
    ?>
  <?php else: ?>

    <section>
      <a href="<?= e($heroCat['url']) ?>" class="cat-hero block text-white">
        <img loading="eager" src="<?= e($heroCat['img']) ?>" alt="<?= e($heroCat['nameEn']) ?>" onerror="this.onerror=null;this.src='assets/wall-art-hires.jpg'">
        <div class="relative z-10 p-7 sm:p-12 lg:p-14 flex flex-col justify-end min-h-[420px] max-w-2xl">
          <div class="flex flex-wrap items-center gap-2.5 mb-2">
            <span class="text-[11px] uppercase tracking-[.2em] text-lightbronze font-medium" dir="ltr"><?= e($heroCat['num']) ?> · FEATURED</span>
            <?php if (!empty($heroCat['offerBadgeEn'])): ?>
              <span class="inline-flex items-center px-3 py-1 rounded-full bg-lightbronze text-charcoal text-[11px] font-semibold" data-ar="<?= e($heroCat['offerBadgeAr']) ?>"><?= e($heroCat['offerBadgeEn']) ?></span>
            <?php endif; ?>
          </div>
          <h2 class="font-serif font-medium text-[clamp(32px,4vw,52px)] leading-[1.08]" data-ar="<?= e($heroCat['nameAr']) ?>"><?= e($heroCat['nameEn']) ?></h2>
          <p class="mt-3 text-sm sm:text-base text-white/85 leading-relaxed" data-ar="<?= e($heroCat['descAr']) ?>"><?= e($heroCat['descEn']) ?></p>
          <div class="mt-6 flex flex-wrap items-center gap-5 text-xs text-white/90">
            <span><b class="text-white font-semibold"><?= (int)$heroCat['count'] ?></b> <span data-ar="تصميم">designs</span></span>
            <?php if ($heroCat['minPrice'] > 0): ?>
              <span dir="ltr"><span data-ar="ابتداءً من">From</span> <b class="text-lightbronze font-semibold"><?= (int)$heroCat['minPrice'] ?></b> <span data-ar="جنيه/م²">EGP/m²</span></span>
            <?php endif; ?>
            <span class="inline-flex items-center gap-2 font-medium text-white underline underline-offset-4">
              <span data-ar="استكشف التصنيف">Explore Category</span> <span class="arrow">→</span>
            </span>
          </div>
        </div>
      </a>
    </section>

    <?php if ($otherCategories): ?>
      <section class="pt-2">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-x-6 gap-y-12">
          <?php foreach ($otherCategories as $cat): ?>
            <a href="<?= e($cat['url']) ?>" class="cat-card group">
              <div class="cat-frame">
                <img class="main" loading="lazy" src="<?= e($cat['img']) ?>" alt="<?= e($cat['nameEn']) ?>" onerror="this.onerror=null;this.src='assets/wall-art-hires.jpg'">
                <img class="alt" loading="lazy" src="<?= e($cat['alt']) ?>" alt="" onerror="this.onerror=null;this.src='assets/wall-art-hires.jpg'">
                <?php if (!empty($cat['offerBadgeEn'])): ?>
                  <span class="absolute top-3 end-3 z-10 px-3 py-1 rounded-full bg-charcoal text-cream text-[11px] font-semibold shadow-sm" data-ar="<?= e($cat['offerBadgeAr']) ?>"><?= e($cat['offerBadgeEn']) ?></span>
                <?php endif; ?>
              </div>

              <div class="pt-4 flex items-start justify-between gap-4">
                <div class="min-w-0">
                  <span class="text-[11px] uppercase tracking-[.16em] text-bronze font-medium block" dir="ltr"><?= e($cat['num']) ?></span>
                  <h2 class="font-serif text-2xl sm:text-[28px] font-medium leading-snug text-charcoal mt-0.5 group-hover:text-bronze transition-colors" data-ar="<?= e($cat['nameAr']) ?>"><?= e($cat['nameEn']) ?></h2>
                  <p class="text-xs text-umber mt-1 line-clamp-2" data-ar="<?= e($cat['descAr']) ?>"><?= e($cat['descEn']) ?></p>
                </div>

                <span class="cat-arrow shrink-0 mt-1">
                  <span class="arrow">→</span>
                </span>
              </div>

              <div class="mt-3 pt-3 border-t border-linen flex items-center justify-between text-xs text-taupe">
                <span>
                  <b class="text-charcoal font-medium"><?= (int)$cat['count'] ?></b>
                  <span data-ar="تصميم">designs</span>
                </span>
                <?php if ($cat['minPrice'] > 0): ?>
                  <span dir="ltr">
                    <span data-ar="ابتداءً من">From</span>
                    <b class="text-charcoal font-medium"><?= (int)$cat['minPrice'] ?></b>
                    <span data-ar="جنيه/م²">EGP/m²</span>
                  </span>
                <?php else: ?>
                  <span data-ar="قريباً">Coming soon</span>
                <?php endif; ?>
              </div>
            </a>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endif; ?>

  <?php endif; ?>

</main>

<script>
(function(){
var $=function(s,c){return(c||document).querySelector(s)};
var $$=function(s,c){return Array.prototype.slice.call((c||document).querySelectorAll(s))};

var lang=document.documentElement.lang==='ar'?'ar':'en';
try{if(localStorage.getItem('gw-lang')==='ar'){lang='ar';document.documentElement.lang='ar';document.documentElement.dir='rtl'}}catch(e){}

$$('[data-ar]').forEach(function(el){el.setAttribute('data-en',el.innerHTML)});

function applyLang(){
  var ar=lang==='ar';
  document.documentElement.lang=lang;
  document.documentElement.dir=ar?'rtl':'ltr';
  $$('[data-ar]').forEach(function(el){
    var v=el.getAttribute(ar?'data-ar':'data-en');
    if(v!==null)el.innerHTML=v;
  });
}

if('MutationObserver' in window){
  new MutationObserver(function(){
    var next=document.documentElement.lang==='ar'?'ar':'en';
    if(next!==lang){lang=next;applyLang()}
  }).observe(document.documentElement,{attributes:true,attributeFilter:['lang','dir']});
}

applyLang();
})();
</script>
<?php require __DIR__ . "/../includes/footer.php"; ?>
</body>
</html>