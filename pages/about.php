<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$materials = $pdo->query('SELECT * FROM materials ORDER BY sort_order ASC, id ASC')->fetchAll(PDO::FETCH_ASSOC);
$projectCount = (int)$pdo->query('SELECT COUNT(*) FROM projects WHERE is_active = 1')->fetchColumn();
$productCount = (int)$pdo->query('SELECT COUNT(*) FROM products WHERE is_active = 1')->fetchColumn();

$pageTitle = 'About Gray Walls — Custom 3D Wallpaper Studio';
$pageDescription = gwSetting($pdo, 'footer_about_en', 'Bespoke architectural wall murals printed to your exact centimetre on certified European materials.');
$activeNav = 'about';

require __DIR__ . '/../includes/storefront_header.php';
?>
<main class="max-w-[1200px] mx-auto px-5 py-14 space-y-16">
  <section class="grid lg:grid-cols-2 gap-10 items-center">
    <div>
      <p class="text-xs tracking-[.22em] uppercase text-bronze mb-3" data-ar="قصتنا">Our Story</p>
      <h1 class="font-serif text-[clamp(34px,5vw,56px)] leading-[1.08] text-charcoal" data-ar="فن معماري مطبوع على مقاس جدارك">Architectural wall murals, tailored to the centimetre.</h1>
      <p class="mt-5 text-umber text-base leading-relaxed" data-ar="<?= e(gwSetting($pdo, 'footer_about_ar')) ?>"><?= e(gwSetting($pdo, 'footer_about_en')) ?></p>
      <div class="mt-8 grid grid-cols-3 gap-4 border-t border-linen pt-6">
        <div><b class="font-serif text-3xl text-charcoal block"><?= $productCount ?>+</b><span class="text-xs text-umber uppercase tracking-wider">Curated Designs</span></div>
        <div><b class="font-serif text-3xl text-charcoal block"><?= count($materials) ?></b><span class="text-xs text-umber uppercase tracking-wider">European Substrates</span></div>
        <div><b class="font-serif text-3xl text-charcoal block"><?= $projectCount ?>+</b><span class="text-xs text-umber uppercase tracking-wider">Featured Spaces</span></div>
      </div>
    </div>
    <div class="aspect-[4/3] rounded-lg overflow-hidden bg-linen">
      <img src="<?= e(gwImgUrl('1618220179428-22790b461013', 1200)) ?>" alt="Gray Walls Studio" class="w-full h-full object-cover">
    </div>
  </section>

  <?php if ($materials): ?>
  <section>
    <p class="text-xs tracking-[.22em] uppercase text-bronze mb-2">Substrates & Quality</p>
    <h2 class="font-serif text-3xl text-charcoal mb-6">Certified European Materials</h2>
    <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-5">
      <?php foreach ($materials as $m): ?>
      <div class="bg-white border border-linen rounded-lg p-5">
        <span class="text-[10px] font-bold uppercase tracking-widest text-bronze"><?= e((string)$m['tag_en']) ?></span>
        <h3 class="font-serif text-xl mt-1 text-charcoal" data-ar="<?= e((string)$m['name_ar']) ?>"><?= e((string)$m['name_en']) ?></h3>
        <p class="text-xs text-umber mt-2 leading-relaxed" data-ar="<?= e((string)$m['desc_ar']) ?>"><?= e((string)$m['desc_en']) ?></p>
        <div class="mt-4 pt-3 border-t border-linen text-sm font-bold text-charcoal"><?= (int)round((float)$m['price_per_m2']) ?> EGP / m²</div>
      </div>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <section class="bg-charcoal text-cream rounded-xl p-8 sm:p-12 flex flex-col md:flex-row md:items-center justify-between gap-6">
    <div>
      <h2 class="font-serif text-3xl">Ready to transform your wall?</h2>
      <p class="text-linen/85 text-sm mt-2">Share your room photo and dimensions for a complimentary digital layout proof.</p>
    </div>
    <div class="flex gap-3 shrink-0">
      <a href="<?= e(gwUrl('pages/customize.php')) ?>" class="px-6 py-3.5 bg-cream text-charcoal text-xs uppercase tracking-widest font-medium rounded-sm hover:bg-lightbronze transition-colors">Customize Wall</a>
      <a href="<?= e(gwUrl('pages/contact.php')) ?>" class="px-6 py-3.5 border border-cream text-cream text-xs uppercase tracking-widest font-medium rounded-sm hover:bg-cream hover:text-charcoal transition-colors">Contact Us</a>
    </div>
  </section>
</main>
<?php require __DIR__ . '/../includes/storefront_footer.php'; ?>
