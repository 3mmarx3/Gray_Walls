<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/components/custom-wall-designer.php';

$siteSettings = gwGetSiteSettings($pdo);
$studioCatalog = gwLoadCustomDesignerCatalog($pdo, 12);

$preProductId = (int)($_GET['product_id'] ?? 0);
$preWidth = (int)($_GET['w'] ?? 350);
$preHeight = (int)($_GET['h'] ?? 260);
$preMaterialId = (int)($_GET['material_id'] ?? 0);

$pageTitle = 'Custom Wall Design Studio — Gray Walls';
$pageDescription = 'Measure and estimate your custom 3D wall mural, upload your own artwork, preview it live on your wall, and order directly to your cart.';
$activeNav = 'customize';

require __DIR__ . '/../includes/storefront_header.php';
?>

<main class="flex-1 bg-white">
  <?php
  gwRenderCustomWallDesigner($pdo, [
      'source'          => 'customize_page',
      'designs'         => $studioCatalog['designs'],
      'materials'       => $studioCatalog['materials'],
      'heading_tag'     => 'h1',
      'section_id'      => 'calculator',
      'pre_product_id'  => $preProductId,
      'pre_width'       => $preWidth,
      'pre_height'      => $preHeight,
      'pre_material_id' => $preMaterialId,
      'whatsapp_phone'  => (string)($siteSettings['whatsapp_number'] ?? '201000000000'),
  ]);
  ?>
</main>

<script>
(function(){
  var langToggleBtns = [document.getElementById('langBtn'), document.getElementById('gwMobLangBtn')];
  langToggleBtns.forEach(function(b) {
    if (b) {
      b.addEventListener('click', function() {
        setTimeout(function() {
          if (typeof window.gwCustomStudioRefreshLang === 'function') {
            window.gwCustomStudioRefreshLang();
          }
        }, 40);
      });
    }
  });
})();
</script>

<?php require __DIR__ . '/../includes/storefront_footer.php'; ?>
