<?php
declare(strict_types=1);

require_once __DIR__ . '/../custom_design_service.php';

/**
 * Shared Custom Wall Designer Studio Component.
 * Used identically on index.php (#calculator) and pages/customize.php.
 *
 * Options:
 *   'source'         => 'homepage' | 'customize_page'
 *   'designs'        => array (optional, loads automatically if empty)
 *   'materials'      => array (optional, loads automatically if empty)
 *   'heading_tag'    => 'h2' | 'h1'
 *   'section_id'     => 'calculator'
 *   'section_style'  => string (e.g. 'order:7')
 *   'section_class'  => string (extra visibility/spacing classes)
 *   'pre_product_id' => int
 *   'pre_width'      => int
 *   'pre_height'     => int
 *   'pre_material_id'=> int
 *   'whatsapp_phone' => string
 */
function gwRenderCustomWallDesigner(PDO $pdo, array $opts = []): void
{
    $source = (string)($opts['source'] ?? 'homepage');
    $headingTag = ($opts['heading_tag'] ?? 'h2') === 'h1' ? 'h1' : 'h2';
    $sectionId = (string)($opts['section_id'] ?? 'calculator');
    $sectionStyle = (string)($opts['section_style'] ?? '');
    $sectionClass = (string)($opts['section_class'] ?? '');
    $waPhone = preg_replace('/[^0-9]/', '', (string)($opts['whatsapp_phone'] ?? gwSetting($pdo, 'whatsapp_number', '201000000000')));
    if ($waPhone === '') {
        $waPhone = '201000000000';
    }

    $designs = isset($opts['designs']) && is_array($opts['designs']) ? $opts['designs'] : [];
    $materials = isset($opts['materials']) && is_array($opts['materials']) ? $opts['materials'] : [];
    if (!$designs || !$materials) {
        $cat = gwLoadCustomDesignerCatalog($pdo, $source === 'customize_page' ? 12 : 6);
        if (!$designs) {
            $designs = $cat['designs'];
        }
        if (!$materials) {
            $materials = $cat['materials'];
        }
    }

    if (!$designs || !$materials) {
        return;
    }

    $preProductId = (int)($opts['pre_product_id'] ?? 0);
    if ($preProductId > 0) {
        $foundInList = false;
        foreach ($designs as $dRow) {
            if ((int)$dRow['id'] === $preProductId) {
                $foundInList = true;
                break;
            }
        }
        if (!$foundInList) {
            $extraStmt = $pdo->prepare("
                SELECT p.id, p.category_id, p.sku, p.slug, p.name_en, p.name_ar, p.detail_img,
                       (SELECT pm.src FROM product_media pm WHERE pm.product_id = p.id AND pm.media_type = 'img' ORDER BY pm.sort_order ASC, pm.id ASC LIMIT 1) AS main_img
                FROM products p
                WHERE p.id = ? AND p.is_active = 1
                LIMIT 1
            ");
            $extraStmt->execute([$preProductId]);
            $extraRow = $extraStmt->fetch(PDO::FETCH_ASSOC);
            if ($extraRow) {
                array_unshift($designs, $extraRow);
            }
        }
    }

    $selectedDesignIdx = 0;
    if ($preProductId > 0) {
        foreach ($designs as $idx => $dRow) {
            if ((int)$dRow['id'] === $preProductId) {
                $selectedDesignIdx = $idx;
                break;
            }
        }
    }
    $defaultDes = $designs[$selectedDesignIdx];
    $defaultImgSrc = (string)(($defaultDes['main_img'] ?? '') ?: ($defaultDes['detail_img'] ?? ''));
    $defaultImgUrl = gwImgUrl($defaultImgSrc, 1200);

    $preMatId = (int)($opts['pre_material_id'] ?? 0);
    $selectedMatIdx = 0;
    if ($preMatId > 0) {
        foreach ($materials as $idx => $mRow) {
            if ((int)$mRow['id'] === $preMatId) {
                $selectedMatIdx = $idx;
                break;
            }
        }
    }
    $defaultMat = $materials[$selectedMatIdx];

    $initW = max(GW_CUSTOM_MIN_WIDTH_CM, min(GW_CUSTOM_MAX_WIDTH_CM, (int)($opts['pre_width'] ?? 350)));
    $initH = max(GW_CUSTOM_MIN_HEIGHT_CM, min(GW_CUSTOM_MAX_HEIGHT_CM, (int)($opts['pre_height'] ?? 260)));
    $designerPricing = gwGetCustomDesignerPricingConfig($pdo);
    $initRateMeta = gwResolveCustomDesignerRatePerM2($pdo, (float)$defaultMat['price_per_m2']);
    $initEffectiveRate = (float)$initRateMeta['rate_per_m2'];
    $initPricing = gwCalculateCustomWallPricing($initW, $initH, $initEffectiveRate, true, false, 1);

    $offersByDesign = [];
    foreach ($designs as $dRow) {
        $did = (int)$dRow['id'];
        $meta = gwOfferResolveProductMeta($pdo, $did, (int)($dRow['category_id'] ?? 0), (string)($dRow['sku'] ?? ''));
        $offersByDesign[(string)$did] = gwOfferGetActiveOffersForProduct($pdo, $did, (int)$meta['category_id'], (string)$meta['sku']);
    }
    $fallbackUploadOffers = [];
    foreach (gwOfferGetActiveOffers($pdo) as $ao) {
        if ((string)$ao['scope_type'] === 'all') {
            $fallbackUploadOffers[] = gwOfferSerializeForClient($ao);
        }
    }
    $initMeta = gwOfferResolveProductMeta($pdo, (int)$defaultDes['id'], (int)($defaultDes['category_id'] ?? 0), (string)($defaultDes['sku'] ?? ''));
    $initExactBill = (($initW * $initH) / 10000.0) * GW_CUSTOM_MARGIN_MULTIPLIER;
    $initOfferEval = gwOfferEvaluateWallItem($pdo, (int)$defaultDes['id'], (int)$initMeta['category_id'], (string)$initMeta['sku'], $initEffectiveRate, $initExactBill, 1);
    $initPricing['total_price'] = $initOfferEval['final_subtotal'];

    $csrfToken = gwCsrfToken();
    $apiUrl = gwUrl('api/custom_wall_cart.php');
    $cartUrl = gwUrl('pages/cart.php');
    $checkoutUrl = gwUrl('pages/checkout.php');
    $isStandalone = ($source === 'customize_page');
    $revealClass = $isStandalone ? '' : 'reveal';
    $topPadClass = $isStandalone ? 'pt-10 sm:pt-14' : 'pt-24';

    if (!defined('GW_CUSTOM_STUDIO_CSS_EMITTED')) {
        define('GW_CUSTOM_STUDIO_CSS_EMITTED', true);
        ?>
<style id="gwCustomStudioStyles">
.calc-sec{background:#FFFFFF;position:relative;overflow:hidden}
.calc-sec .eyebrow{font-size:11px;letter-spacing:.26em;text-transform:uppercase;color:#765338;margin-bottom:10px;font-weight:500}
[dir="rtl"] .calc-sec .eyebrow{letter-spacing:0;text-transform:none}
.wall-stage{background:radial-gradient(ellipse at 50% 15%,#F4EFE6 0%,#E2D9CB 100%);position:relative;overflow:hidden;min-height:460px;display:flex;align-items:center;justify-content:center;padding:34px 28px 60px 62px;user-select:none;touch-action:none}
.wall-stage:before{content:"";position:absolute;inset:0;background:radial-gradient(circle at 50% 0%,rgba(255,255,255,.65),transparent 55%);pointer-events:none}
.arch-room{position:relative;display:flex;flex-direction:column;align-items:center}
.wall-box{position:relative;background:#D3C4AE;box-shadow:0 22px 50px rgba(34,34,34,.18),0 0 0 1px rgba(34,34,34,.06);transition:width .16s ease-out,height .16s ease-out;overflow:visible}
.wall-box.dragging{transition:none;box-shadow:0 26px 60px rgba(118,83,56,.32)}
.wall-frame{position:absolute;inset:0;overflow:hidden;background:#D3C4AE}
.wall-bg{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;pointer-events:none;transition:opacity .35s ease}
.wall-strips{position:absolute;inset:0;pointer-events:none;background-image:repeating-linear-gradient(90deg,transparent 0 60px,rgba(34,34,34,.12) 60px 61px);mix-blend-mode:multiply;opacity:.45}
.wall-spot{position:absolute;inset:0;pointer-events:none;background:radial-gradient(ellipse at 50% -10%,rgba(255,252,245,.32),transparent 62%),linear-gradient(180deg,rgba(0,0,0,.05) 0%,transparent 18%,transparent 82%,rgba(0,0,0,.22) 100%)}
.wall-baseboard{position:absolute;left:0;right:0;bottom:0;height:8px;background:linear-gradient(180deg,#F7F3EC,#DDD5C8);border-top:1px solid rgba(0,0,0,.08);z-index:2;pointer-events:none}
.arch-floor{height:36px;width:calc(100% + 44px);background:repeating-linear-gradient(90deg,rgba(118,83,56,.08) 0 42px,rgba(34,34,34,.08) 42px 43px),linear-gradient(180deg,#A59078 0%,#C2B09B 100%);clip-path:polygon(22px 0,calc(100% - 22px) 0,100% 100%,0 100%);position:relative;z-index:2;box-shadow:0 12px 26px rgba(34,34,34,.12)}
.arch-sofa{position:absolute;bottom:-14px;left:50%;transform:translateX(-50%);z-index:4;pointer-events:none;transition:width .2s ease-out;filter:drop-shadow(0 12px 16px rgba(24,22,20,.32))}
.dim-v{position:absolute;top:0;bottom:0;left:-34px;width:14px;display:flex;align-items:center;justify-content:center;pointer-events:none}
.dim-v:before{content:"";position:absolute;top:0;bottom:0;left:50%;width:1.5px;background:#765338;transform:translateX(-50%)}
.dim-v:after{content:"";position:absolute;top:0;bottom:0;left:0;right:0;border-top:1.5px solid #765338;border-bottom:1.5px solid #765338}
.dim-v-lbl{position:relative;z-index:2;background:#EAE2D6;color:#222;font-size:12px;font-weight:600;padding:3px 10px;border-radius:99px;border:1px solid rgba(118,83,56,.25);white-space:nowrap;transform:rotate(-90deg)}
.dim-h{position:absolute;left:0;right:0;bottom:-40px;height:14px;display:flex;align-items:center;justify-content:center;pointer-events:none}
.dim-h:before{content:"";position:absolute;left:0;right:0;top:50%;height:1.5px;background:#765338;transform:translateY(-50%)}
.dim-h:after{content:"";position:absolute;left:0;right:0;top:0;bottom:0;border-left:1.5px solid #765338;border-right:1.5px solid #765338}
.dim-h-lbl{position:relative;z-index:2;background:#EAE2D6;color:#222;font-size:12px;font-weight:600;padding:2px 12px;border-radius:99px;border:1px solid rgba(118,83,56,.25);white-space:nowrap}
.drag-h,.drag-w{position:absolute;z-index:10;display:flex;align-items:center;justify-content:center;background:#222;color:#F4F0E9;border:2px solid #F4F0E9;box-shadow:0 6px 18px rgba(0,0,0,.28);transition:transform .2s,background .2s;touch-action:none}
.drag-h{top:-15px;left:50%;transform:translateX(-50%);width:40px;height:28px;border-radius:99px;cursor:ns-resize}
.drag-w{right:-15px;top:50%;transform:translateY(-50%);width:28px;height:40px;border-radius:99px;cursor:ew-resize}
.drag-h:hover,.drag-w:hover,.wall-box.dragging .drag-h,.wall-box.dragging .drag-w{background:#765338}
.drag-h:hover{transform:translateX(-50%) scale(1.1)}
.drag-w:hover{transform:translateY(-50%) scale(1.1)}
.calc-range{-webkit-appearance:none;appearance:none;width:100%;height:4px;background:#E2DBD0;border-radius:99px;outline:none}
.calc-range::-webkit-slider-thumb{-webkit-appearance:none;appearance:none;width:18px;height:18px;border-radius:50%;background:#765338;border:3px solid #FFF;box-shadow:0 2px 8px rgba(34,34,34,.28);cursor:pointer;transition:transform .2s}
.calc-range::-webkit-slider-thumb:hover{transform:scale(1.18)}
.preset-btn{padding:6px 12px;border-radius:99px;border:1px solid #E2DBD0;background:#FAF7F2;font-size:11px;font-weight:500;color:#6A5F4E;transition:all .2s;cursor:pointer}
.preset-btn:hover,.preset-btn.on{background:#222;color:#F4F0E9;border-color:#222}
.calc-sec .mat-opt{border:1.5px solid #E6DFD5;border-radius:16px;padding:13px 14px;text-align:start;background:#FAF8F5;transition:all .25s;cursor:pointer;position:relative}
.calc-sec .mat-opt:hover{border-color:#B7B2A6;background:#FFF}
.calc-sec .mat-opt.on{border-color:#765338;background:#FFF;box-shadow:0 8px 22px rgba(118,83,56,.12)}
.calc-sec .mat-opt::before,.calc-sec .mat-opt::after{display:none!important;content:none!important}
.calc-sec .des-opt{position:relative;cursor:pointer;transition:all .25s;background:transparent;border:0;padding:0}
.calc-sec .des-opt img{width:100%;height:100%;object-fit:cover;transition:transform .4s}
.calc-sec .des-opt:hover img{transform:scale(1.08)}
.sw-toggle{position:relative;width:42px;height:24px;flex:none;display:inline-block}
.sw-toggle input{opacity:0;width:0;height:0}
.sw-slider{position:absolute;inset:0;background:#DCD6CB;border-radius:99px;transition:.25s;cursor:pointer}
.sw-slider:before{content:"";position:absolute;width:18px;height:18px;left:3px;top:3px;background:#fff;border-radius:50%;transition:.25s;box-shadow:0 1px 4px rgba(0,0,0,.2)}
.sw-toggle input:checked+.sw-slider{background:#765338}
.sw-toggle input:checked+.sw-slider:before{transform:translateX(18px)}
@media (max-width:639px){
  .wall-stage{padding:64px 18px 56px 46px;min-height:380px}
  .dim-v{left:-28px}
}
</style>
        <?php
    }
    ?>
<section id="<?= e($sectionId) ?>"<?= $sectionStyle !== '' ? ' style="' . e($sectionStyle) . '"' : '' ?> class="calc-sec <?= $topPadClass ?> border-b border-linen bg-white <?= e($sectionClass) ?>" data-gw-custom-studio="1" data-source="<?= e($source) ?>">
  <div class="max-w-[1400px] mx-auto px-5">
    <div class="<?= $revealClass ?> mb-14 flex flex-col lg:flex-row lg:items-end justify-between gap-8">
      <div class="max-w-2xl">
        <div class="inline-flex items-center gap-3 mb-4">
          <span class="w-9 h-9 rounded-full border border-bronze/40 text-bronze flex items-center justify-center">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.27 6.96 12 12.01 20.73 6.96"/><line x1="12" y1="22.08" x2="12" y2="12"/></svg>
          </span>
          <p class="eyebrow !mb-0" data-ar="استوديو المقاس والتكلفة">Wall Size &amp; Cost Studio</p>
        </div>
        <<?= $headingTag ?> class="font-serif font-medium text-[clamp(36px,5vw,60px)] leading-[1.04] tracking-[-0.01em] text-charcoal" data-ar="عاين التصميم على جدارك واحسب التكلفة">Measure &amp; estimate your wall</<?= $headingTag ?>>
      </div>
      <div class="max-w-sm lg:text-end flex flex-col lg:items-end gap-3">
        <p class="text-sm text-umber leading-relaxed" data-ar="اختار التصميم أو ارفع صورتك، اسحب الأسهم لتعديل العرض والارتفاع وحرك الخلفية لضبط مكانها بدقة.">Pick a mural or upload your own, drag the handles to resize the wall, and pan or zoom the artwork to crop it perfectly.</p>
        <div class="inline-flex items-center gap-2.5 text-[11px] uppercase tracking-[.14em] font-medium text-bronze">
          <span class="relative flex h-2 w-2">
            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-bronze opacity-75"></span>
            <span class="relative inline-flex rounded-full h-2 w-2 bg-bronze"></span>
          </span>
          <span data-ar="معاينة استوديو تفاعلية">Live interactive room preview</span>
        </div>
      </div>
    </div>
  </div>

  <div class="<?= $revealClass ?> w-full border-y border-linen bg-[#F7F2EA] relative overflow-hidden">
    <div class="max-w-[1400px] mx-auto px-5 relative">
      <div class="flex flex-wrap items-center justify-between gap-3 absolute top-4 sm:top-6 inset-x-5 z-20 pointer-events-none">
        <div class="hidden sm:inline-flex items-center gap-2.5 text-[11px] font-medium text-umber">
          <span class="w-8 h-8 rounded-full border border-umber/20 bg-white/80 backdrop-blur-sm flex items-center justify-center">
            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M5 9l-3 3 3 3M9 5l3-3 3 3M19 9l3 3-3 3M15 19l-3 3-3-3M2 12h20M12 2v20"/></svg>
          </span>
          <span data-ar="اسحب الصورة لتحريكها أو الأسهم لتغيير المقاس">Drag artwork to crop · Drag handles to resize</span>
        </div>

        <div class="pointer-events-auto inline-flex items-center gap-1 bg-white/90 backdrop-blur-md border border-linen rounded-full p-1 ms-auto" dir="ltr">
          <button type="button" id="cropZoomOut" class="w-8 h-8 rounded-full flex items-center justify-center text-charcoal hover:bg-cream transition-colors cursor-pointer" aria-label="Zoom out" title="Zoom out">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><line x1="5" y1="12" x2="19" y2="12"/></svg>
          </button>
          <span id="cropZoomLbl" class="text-[11px] font-semibold text-charcoal px-2 min-w-[44px] text-center select-none">100%</span>
          <button type="button" id="cropZoomIn" class="w-8 h-8 rounded-full flex items-center justify-center text-charcoal hover:bg-cream transition-colors cursor-pointer" aria-label="Zoom in" title="Zoom in">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
          </button>
          <span class="w-px h-4 bg-linen mx-0.5"></span>
          <button type="button" id="cropReset" class="h-8 px-3 rounded-full text-[11px] font-medium text-bronze hover:bg-bronze hover:text-white transition-colors cursor-pointer" data-ar="إعادة ضبط">Reset</button>
        </div>
      </div>

      <div class="wall-stage w-full min-h-[420px] sm:min-h-[520px] flex items-center justify-center pt-16 pb-12 sm:py-12" id="wallStage" dir="ltr">
        <div class="arch-room">
          <div class="wall-box" id="wallBox" style="width:440px;height:290px">
            <div class="dim-v"><span class="dim-v-lbl" id="pillH"><?= $initH ?> cm</span></div>
            <div class="wall-frame" id="wallFrame" style="overflow:hidden;cursor:grab;touch-action:none;">
              <img id="wallBg" class="wall-bg" src="<?= e($defaultImgUrl) ?>" alt="<?= e((string)($defaultDes['name_en'] ?? 'Wall preview')) ?>" draggable="false" style="user-select:none;will-change:transform;transform-origin:center center;object-position:50% 50%;">
              <div class="wall-strips pointer-events-none"></div>
              <div class="wall-spot pointer-events-none"></div>
              <div class="wall-baseboard pointer-events-none"></div>
            </div>
            <button type="button" class="drag-h" id="dragH" aria-label="Drag to resize height" title="Drag up/down for height">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 4v16M8 8l4-4 4 4M8 16l4 4 4-4"/></svg>
            </button>
            <button type="button" class="drag-w" id="dragW" aria-label="Drag to resize width" title="Drag left/right for width">
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12h16M8 8l-4 4 4 4M16 8l4 4-4 4"/></svg>
            </button>
            <svg id="archSofa" class="arch-sofa pointer-events-none" style="width:54%" viewBox="0 0 360 136" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
              <defs>
                <linearGradient id="sofaBack" x1="180" y1="14" x2="180" y2="90" gradientUnits="userSpaceOnUse"><stop stop-color="#FCF9F5"/><stop offset="1" stop-color="#E4DCD0"/></linearGradient>
                <linearGradient id="sofaBase" x1="180" y1="66" x2="180" y2="118" gradientUnits="userSpaceOnUse"><stop stop-color="#EFE8DC"/><stop offset="1" stop-color="#CFC2AF"/></linearGradient>
                <linearGradient id="sofaArm" x1="0" y1="50" x2="0" y2="116" gradientUnits="userSpaceOnUse"><stop stop-color="#F5EFE6"/><stop offset="1" stop-color="#D5C8B5"/></linearGradient>
                <linearGradient id="sofaSeat" x1="180" y1="58" x2="180" y2="98" gradientUnits="userSpaceOnUse"><stop stop-color="#FFFFFF"/><stop offset="1" stop-color="#EAE2D6"/></linearGradient>
                <linearGradient id="pillow" x1="0" y1="0" x2="1" y2="1"><stop stop-color="#C19A6B"/><stop offset="1" stop-color="#765338"/></linearGradient>
              </defs>
              <ellipse cx="180" cy="128" rx="148" ry="7" fill="rgba(25,22,18,.24)"/>
              <rect x="46" y="114" width="7" height="15" rx="2" fill="#3B352F"/>
              <rect x="307" y="114" width="7" height="15" rx="2" fill="#3B352F"/>
              <rect x="42" y="16" width="276" height="76" rx="20" fill="url(#sofaBack)" stroke="#B8AA96" stroke-width="1.4"/>
              <path d="M180 18V84" stroke="#D5CBB9" stroke-width="1.4"/>
              <rect x="20" y="50" width="36" height="68" rx="12" fill="url(#sofaArm)" stroke="#B8AA96" stroke-width="1.4"/>
              <rect x="304" y="50" width="36" height="68" rx="12" fill="url(#sofaArm)" stroke="#B8AA96" stroke-width="1.4"/>
              <rect x="50" y="68" width="260" height="50" rx="10" fill="url(#sofaBase)" stroke="#B8AA96" stroke-width="1.4"/>
              <rect x="54" y="58" width="124" height="36" rx="10" fill="url(#sofaSeat)" stroke="#CBC0AE" stroke-width="1.2"/>
              <rect x="182" y="58" width="124" height="36" rx="10" fill="url(#sofaSeat)" stroke="#CBC0AE" stroke-width="1.2"/>
              <rect x="60" y="34" width="34" height="34" rx="8" transform="rotate(-10 60 34)" fill="url(#pillow)" opacity=".92"/>
              <rect x="266" y="34" width="34" height="34" rx="8" transform="rotate(10 266 34)" fill="#6A5F4E" opacity=".9"/>
            </svg>
          </div>
          <div class="arch-floor"></div>
          <div class="dim-h"><span class="dim-h-lbl" id="pillW"><?= $initW ?> cm</span></div>
        </div>
      </div>
    </div>
  </div>

  <div class="max-w-[1400px] mx-auto px-5 <?= $revealClass ?> bg-white">
    <div class="py-10 border-b border-linen flex flex-col lg:flex-row lg:items-center justify-between gap-8">
      <div class="flex items-center gap-4 shrink-0">
        <span class="w-12 h-12 rounded-full bg-charcoal text-cream flex items-center justify-center shrink-0">
          <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg>
        </span>
        <div>
          <span class="text-[10px] uppercase tracking-[.18em] text-bronze font-semibold block" data-ar="٠١ — التصميم">01 — Mural</span>
          <p class="font-serif text-2xl text-charcoal leading-tight" data-ar="اختار التصميم أو ارفع صورتك">Choose or upload artwork</p>
          <div id="calcUploadMeta" class="hidden mt-1.5 inline-flex items-center gap-2 text-[11px] bg-cream border border-linen rounded-full px-3 py-0.5 text-bronze font-medium">
            <span id="calcUploadFileName" class="max-w-[180px] truncate"></span>
            <button type="button" id="calcUploadClear" class="text-charcoal hover:text-[#B3261E] font-bold cursor-pointer" aria-label="Remove uploaded image">×</button>
          </div>
        </div>
      </div>

      <div class="flex items-center gap-4 sm:gap-6 overflow-x-auto pb-2 lg:pb-0 flex-1 lg:justify-end" id="desOpts">
        <label class="group flex flex-col items-center gap-2.5 cursor-pointer shrink-0">
          <span id="calcUploadRing" class="w-[68px] h-[68px] sm:w-[74px] sm:h-[74px] rounded-full border border-dashed border-bronze/60 text-bronze flex items-center justify-center group-hover:bg-bronze group-hover:text-white group-hover:border-solid transition-all">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M12 16V4M7 9l5-5 5 5M4 20h16"/></svg>
          </span>
          <span class="text-[11px] font-medium text-bronze" data-ar="ارفع صورتك">Upload yours</span>
          <input id="calcUpload" type="file" accept="image/jpeg,image/png,image/webp,image/gif,image/avif" class="hidden">
        </label>

        <?php foreach ($designs as $idx => $cd): ?>
          <?php $cdSrc = (string)(($cd['main_img'] ?? '') ?: ($cd['detail_img'] ?? '')); ?>
          <button type="button" class="des-opt<?= $idx === $selectedDesignIdx ? ' on' : '' ?> group flex flex-col items-center gap-2.5 bg-transparent border-0 p-0 text-center cursor-pointer shrink-0 w-[78px]" data-id="<?= (int)$cd['id'] ?>" data-url="<?= e(gwImgUrl($cdSrc, 1200)) ?>" data-name-en="<?= e((string)($cd['name_en'] ?? '')) ?>" data-name-ar="<?= e((string)($cd['name_ar'] ?? '')) ?>">
            <div class="w-[68px] h-[68px] sm:w-[74px] sm:h-[74px] rounded-full p-1 border border-linen group-hover:border-bronze/60 group-[.on]:border-bronze group-[.on]:scale-105 transition-all">
              <img src="<?= e(gwImgUrl($cdSrc, 300)) ?>" loading="lazy" alt="<?= e((string)($cd['name_en'] ?? '')) ?>" class="w-full h-full object-cover rounded-full">
            </div>
            <span class="text-[11px] font-medium text-umber group-[.on]:text-charcoal group-[.on]:font-semibold line-clamp-1 transition-colors" data-ar="<?= e((string)($cd['name_ar'] ?? '')) ?>"><?= e((string)($cd['name_en'] ?? '')) ?></span>
          </button>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="grid lg:grid-cols-12 lg:divide-x lg:divide-linen rtl:lg:divide-x-reverse">
      <div class="lg:col-span-6 py-10 lg:pe-12">
        <div class="flex flex-wrap items-center justify-between gap-4 mb-8">
          <div class="flex items-center gap-4">
            <span class="w-12 h-12 rounded-full border border-charcoal/20 text-charcoal flex items-center justify-center shrink-0">
              <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M21.3 15.3a2.4 2.4 0 0 1 0 3.4l-2.6 2.6a2.4 2.4 0 0 1-3.4 0L2.7 8.7a2.41 2.41 0 0 1 0-3.4l2.6-2.6a2.41 2.41 0 0 1 3.4 0Z"/><path d="m14.5 12.5 2-2"/><path d="m11.5 9.5 2-2"/><path d="m8.5 6.5 2-2"/><path d="m17.5 15.5 2-2"/></svg>
            </span>
            <div>
              <span class="text-[10px] uppercase tracking-[.18em] text-bronze font-semibold block" data-ar="٠٢ — المقاسات">02 — Dimensions</span>
              <p class="font-serif text-2xl text-charcoal leading-tight" data-ar="مقاسات الجدار">Wall Dimensions</p>
            </div>
          </div>
          <div class="flex gap-1.5" id="sizePresets" dir="ltr">
            <button type="button" class="preset-btn<?= ($initW === 300 && $initH === 260) ? ' on' : '' ?> rounded-full px-3.5 py-1.5 text-xs font-medium" data-w="300" data-h="260">300×260</button>
            <button type="button" class="preset-btn<?= ($initW === 350 && $initH === 260) ? ' on' : '' ?> rounded-full px-3.5 py-1.5 text-xs font-medium" data-w="350" data-h="260">350×260</button>
            <button type="button" class="preset-btn<?= ($initW === 450 && $initH === 280) ? ' on' : '' ?> rounded-full px-3.5 py-1.5 text-xs font-medium" data-w="450" data-h="280">450×280</button>
          </div>
        </div>

        <div class="grid sm:grid-cols-2 gap-8 sm:gap-10">
          <div>
            <div class="flex items-end justify-between mb-3">
              <label for="calcW" class="inline-flex items-center gap-2 text-xs uppercase tracking-[.14em] font-semibold text-umber">
                <span class="w-6 h-6 rounded-full border border-bronze/40 text-bronze inline-flex items-center justify-center">
                  <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M4 12h16M8 8l-4 4 4 4M16 8l4 4-4 4"/></svg>
                </span>
                <span data-ar="العرض">Width</span>
              </label>
              <span class="font-serif text-3xl text-charcoal leading-none"><b id="calcWVal" class="font-medium"><?= $initW ?></b> <span class="text-xs font-sans text-umber">cm</span></span>
            </div>
            <input id="calcW" type="range" min="50" max="1000" value="<?= min(1000, $initW) ?>" class="calc-range w-full mb-4" dir="ltr">
            <div class="flex items-center justify-between border-b border-linen pb-1.5 focus-within:border-bronze transition-colors">
              <span class="text-[11px] text-umber" data-ar="إدخال دقيق (سم)">Exact input (cm)</span>
              <input id="calcWNum" type="number" min="50" max="1500" value="<?= $initW ?>" class="w-20 bg-transparent text-end text-sm font-semibold text-charcoal focus:outline-none" dir="ltr">
            </div>
          </div>

          <div>
            <div class="flex items-end justify-between mb-3">
              <label for="calcH" class="inline-flex items-center gap-2 text-xs uppercase tracking-[.14em] font-semibold text-umber">
                <span class="w-6 h-6 rounded-full border border-bronze/40 text-bronze inline-flex items-center justify-center">
                  <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M12 4v16M8 8l4-4 4 4M8 16l4 4 4-4"/></svg>
                </span>
                <span data-ar="الارتفاع">Height</span>
              </label>
              <span class="font-serif text-3xl text-charcoal leading-none"><b id="calcHVal" class="font-medium"><?= $initH ?></b> <span class="text-xs font-sans text-umber">cm</span></span>
            </div>
            <input id="calcH" type="range" min="50" max="600" value="<?= min(600, $initH) ?>" class="calc-range w-full mb-4" dir="ltr">
            <div class="flex items-center justify-between border-b border-linen pb-1.5 focus-within:border-bronze transition-colors">
              <span class="text-[11px] text-umber" data-ar="إدخال دقيق (سم)">Exact input (cm)</span>
              <input id="calcHNum" type="number" min="50" max="800" value="<?= $initH ?>" class="w-20 bg-transparent text-end text-sm font-semibold text-charcoal focus:outline-none" dir="ltr">
            </div>
          </div>
        </div>

        <div class="mt-8 pt-6 border-t border-linen flex flex-wrap items-center justify-between gap-4">
          <div class="flex items-center gap-4 text-xs text-umber">
            <span><span data-ar="المساحة الصافية:">Net area:</span> <b id="resNetArea" class="text-charcoal" dir="ltr"><?= number_format($initPricing['net_area_m2'], 2) ?> m²</b></span>
            <span class="text-linen">|</span>
            <span><span data-ar="عدد الشرائح:">Panels:</span> <b id="resPanels" class="text-charcoal" dir="ltr"><?= (int)$initPricing['panels'] ?></b></span>
          </div>
          <div class="flex items-center gap-3">
            <span class="text-[11px] uppercase tracking-[.14em] text-umber font-semibold" data-ar="الكمية">Qty</span>
            <div class="inline-flex items-center border border-linen rounded-full bg-cream/50" dir="ltr">
              <button type="button" id="calcQtyDec" class="w-8 h-8 flex items-center justify-center text-charcoal hover:text-bronze cursor-pointer" aria-label="Decrease quantity">−</button>
              <input id="calcQty" type="number" min="1" max="20" value="1" class="w-10 text-center bg-transparent text-xs font-semibold text-charcoal focus:outline-none" aria-label="Quantity">
              <button type="button" id="calcQtyInc" class="w-8 h-8 flex items-center justify-center text-charcoal hover:text-bronze cursor-pointer" aria-label="Increase quantity">+</button>
            </div>
          </div>
        </div>
      </div>

      <div class="lg:col-span-6 py-10 lg:ps-12 border-t lg:border-t-0 border-linen">
        <div class="flex items-center gap-4 mb-8">
          <span class="w-12 h-12 rounded-full border border-charcoal/20 text-charcoal flex items-center justify-center shrink-0">
            <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/></svg>
          </span>
          <div>
            <span class="text-[10px] uppercase tracking-[.18em] text-bronze font-semibold block" data-ar="٠٣ — الخامة والإضافات">03 — Material &amp; Finish</span>
            <p class="font-serif text-2xl text-charcoal leading-tight" data-ar="اختار الخامة والإضافات">Material &amp; Options</p>
          </div>
        </div>

        <div class="grid grid-cols-2 gap-3 mb-8" id="matOpts">
          <?php foreach ($materials as $idx => $cm):
            $matDisplayPrice = !empty($designerPricing['enabled']) ? (float)$designerPricing['price_per_m2'] : (float)$cm['price_per_m2'];
          ?>
            <button type="button" class="mat-opt<?= $idx === $selectedMatIdx ? ' on' : '' ?> group flex items-center justify-between gap-2.5 w-full rounded-2xl px-4 py-3.5 border border-linen bg-white hover:border-bronze/50 transition-all text-start cursor-pointer" data-id="<?= (int)$cm['id'] ?>" data-price="<?= e(number_format((float)$cm['price_per_m2'], 2, '.', '')) ?>" data-name-en="<?= e((string)($cm['name_en'] ?? '')) ?>" data-name-ar="<?= e((string)($cm['name_ar'] ?? '')) ?>">
              <span class="min-w-0">
                <span class="block font-serif text-[16px] sm:text-[17px] font-medium text-charcoal leading-snug truncate" data-ar="<?= e((string)($cm['name_ar'] ?? '')) ?>"><?= e((string)($cm['name_en'] ?? '')) ?></span>
                <span class="text-[11px] text-umber mt-0.5 block"><?= rtrim(rtrim(number_format($matDisplayPrice, 2, '.', ''), '0'), '.') ?> <span data-ar="جنيه/م²"><?= e($designerPricing['currency']) ?>/m²</span></span>
              </span>
              <span class="w-5 h-5 rounded-full border border-umber/35 group-[.on]:border-bronze group-[.on]:bg-bronze flex items-center justify-center shrink-0 transition-all">
                <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="#ffffff" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" class="opacity-0 group-[.on]:opacity-100 transition-opacity"><polyline points="20 6 9 17 4 12"/></svg>
              </span>
            </button>
          <?php endforeach; ?>
        </div>

        <div class="grid sm:grid-cols-2 gap-6 pt-6 border-t border-linen">
          <label class="flex items-center justify-between gap-3 cursor-pointer">
            <span class="flex items-center gap-3">
              <span class="w-9 h-9 rounded-full border border-linen text-bronze flex items-center justify-center shrink-0">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></svg>
              </span>
              <span class="text-xs"><b class="block font-semibold text-charcoal" data-ar="إضافة التركيب">Add Installation</b><span class="text-umber" data-ar="+١٢٠ جنيه / م²">+120 EGP / m²</span></span>
            </span>
            <span class="sw-toggle"><input id="calcInstall" type="checkbox"><span class="sw-slider"></span></span>
          </label>

          <label class="flex items-center justify-between gap-3 cursor-pointer">
            <span class="flex items-center gap-3">
              <span class="w-9 h-9 rounded-full border border-linen text-bronze flex items-center justify-center shrink-0">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
              </span>
              <span class="text-xs"><b class="block font-semibold text-charcoal" data-ar="هامش قص (+١٠٪)">Safety Margin (+10%)</b><span class="text-umber" data-ar="للجدران غير المستوية">For uneven walls</span></span>
            </span>
            <span class="sw-toggle"><input id="calcMargin" type="checkbox" checked><span class="sw-slider"></span></span>
          </label>
        </div>

        <div class="mt-6 pt-5 border-t border-linen">
          <div class="flex items-center justify-between border-b border-linen pb-1.5 focus-within:border-bronze transition-colors gap-3">
            <label for="calcCustomNote" class="text-[11px] text-umber shrink-0" data-ar="ملاحظة للتصميم (اختياري)">Design note (optional)</label>
            <input id="calcCustomNote" type="text" maxlength="220" placeholder="e.g. Door on left, lighter warm tone..." data-ar-ph="مثال: يوجد باب على اليسار أو درجة أفتح..." class="w-full bg-transparent text-end text-xs font-medium text-charcoal placeholder:text-taupe focus:outline-none">
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="w-full bg-charcoal text-cream border-t border-ink">
    <div class="max-w-[1400px] mx-auto px-5 py-8">
      <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-8">
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-6 sm:gap-8 flex-1">
          <div class="flex items-center gap-3.5">
            <span class="w-10 h-10 rounded-full border border-white/15 text-lightbronze flex items-center justify-center shrink-0">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg>
            </span>
            <div class="min-w-0">
              <span class="text-[10px] uppercase tracking-[.15em] text-greige block" data-ar="التصميم">Design</span>
              <b id="resDesign" class="text-sm text-lightbronze truncate block" data-ar="<?= e((string)($defaultDes['name_ar'] ?? '')) ?>"><?= e((string)($defaultDes['name_en'] ?? '')) ?></b>
            </div>
          </div>

          <div class="flex items-center gap-3.5">
            <span class="w-10 h-10 rounded-full border border-white/15 text-lightbronze flex items-center justify-center shrink-0">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="3" width="18" height="18" rx="2" stroke-dasharray="4 2"/></svg>
            </span>
            <div>
              <span class="text-[10px] uppercase tracking-[.15em] text-greige block" data-ar="مساحة الطباعة">Print Area</span>
              <b id="resBillArea" class="text-sm block" dir="ltr"><?= number_format($initPricing['bill_area_m2'], 2) ?> m²</b>
            </div>
          </div>

          <div class="flex items-center gap-3.5">
            <span class="w-10 h-10 rounded-full border border-white/15 text-lightbronze flex items-center justify-center shrink-0">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/></svg>
            </span>
            <div class="min-w-0">
              <span class="text-[10px] uppercase tracking-[.15em] text-greige block" data-ar="الخامة">Material</span>
              <b id="resMat" class="text-sm truncate block" data-ar="<?= e((string)($defaultMat['name_ar'] ?? '')) ?>"><?= e((string)($defaultMat['name_en'] ?? '')) ?></b>
            </div>
          </div>

          <div class="flex items-center gap-3.5">
            <span class="w-10 h-10 rounded-full border border-white/15 text-lightbronze flex items-center justify-center shrink-0">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>
            </span>
            <div>
              <span class="text-[10px] uppercase tracking-[.15em] text-greige block" data-ar="سعر المتر">Rate / m²</span>
              <b id="resRate" class="text-sm block" dir="ltr"><?= rtrim(rtrim(number_format($initEffectiveRate, 2, '.', ''), '0'), '.') ?> <?= e($designerPricing['currency']) ?></b>
            </div>
          </div>
        </div>

        <div class="hidden xl:block w-px h-14 bg-white/15"></div>

        <div class="flex flex-col sm:flex-row sm:items-center justify-between xl:justify-end gap-5 sm:gap-6 pt-6 xl:pt-0 border-t xl:border-t-0 border-white/10">
          <div>
            <span class="text-[10px] tracking-[.18em] uppercase text-lightbronze block" data-ar="التكلفة التقديرية الإجمالية">Estimated Total</span>
            <div class="flex items-baseline gap-2.5 mt-0.5">
              <p class="font-serif text-4xl sm:text-5xl font-medium leading-none"><span id="resTotal"><?= number_format((int)round($initPricing['total_price'])) ?></span> <span class="text-base text-greige" data-ar="جنيه">EGP</span></p>
              <s id="resOrigTotal" class="hidden text-sm text-greige"></s>
            </div>
            <p id="resOfferRow" class="hidden text-[11px] text-emerald-300 font-medium mt-1.5"></p>
            <p id="resInstallRow" class="text-[11px] text-lightbronze mt-1.5" style="display:none"><span data-ar="شامل التركيب:">Includes installation:</span> <b id="resInstallCost" dir="ltr">0 EGP</b></p>
          </div>

          <div class="grid grid-cols-2 sm:flex sm:items-center gap-2.5 sm:gap-3 w-full sm:w-auto">
            <a id="calcWaBtn" href="https://wa.me/<?= e($waPhone) ?>" target="_blank" rel="noopener" class="inline-flex items-center justify-center gap-1.5 sm:gap-2.5 bg-[#25D366] text-white text-[11px] sm:text-[12px] tracking-[.08em] sm:tracking-[.12em] uppercase font-medium px-3 sm:px-6 py-3.5 sm:py-4 rounded-full hover:opacity-90 transition-opacity whitespace-nowrap">
              <svg width="14" height="14" class="shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/></svg>
              <span data-ar="اطلب واتساب">Order WhatsApp</span>
            </a>
            <button type="button" id="calcContinueBtn" class="inline-flex items-center justify-center gap-1.5 sm:gap-2.5 bg-cream text-charcoal text-[11px] sm:text-[12px] tracking-[.08em] sm:tracking-[.12em] uppercase font-medium px-3 sm:px-7 py-3.5 sm:py-4 rounded-full hover:bg-lightbronze transition-colors cursor-pointer whitespace-nowrap disabled:opacity-50">
              <span id="calcContinueLabel" data-ar="أضف للسلة">Add to Cart</span>
              <svg width="13" height="13" class="shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M12 5l7 7-7 7"/></svg>
            </button>
          </div>
        </div>
      </div>

      <div id="calcStatusBanner" class="hidden mt-5 pt-4 border-t border-white/10 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
        <div class="flex items-center gap-2.5">
          <span id="calcStatusDot" class="w-2.5 h-2.5 rounded-full bg-emerald-400 shrink-0"></span>
          <p id="calcStatusText" class="text-cream"></p>
        </div>
        <div id="calcStatusActions" class="hidden flex items-center gap-2.5 shrink-0">
          <a href="<?= e($cartUrl) ?>" class="px-4 py-2 rounded-full bg-cream text-charcoal font-semibold uppercase tracking-[.1em] text-[11px] hover:bg-lightbronze transition-colors" data-ar="عرض السلة">View Cart</a>
          <a href="<?= e($checkoutUrl) ?>" class="px-4 py-2 rounded-full border border-lightbronze/60 text-lightbronze font-semibold uppercase tracking-[.1em] text-[11px] hover:bg-lightbronze hover:text-charcoal transition-colors" data-ar="إتمام الطلب">Checkout</a>
        </div>
      </div>
    </div>
  </div>
</section>
<script>
(function(){
  var root = document.getElementById(<?= json_encode($sectionId) ?>);
  if (!root || root.dataset.gwStudioBound === '1') return;
  root.dataset.gwStudioBound = '1';

  var q = function(sel) { return root.querySelector(sel); };
  var qa = function(sel) { return Array.prototype.slice.call(root.querySelectorAll(sel)); };

  var CONFIG = {
    csrfToken: <?= json_encode($csrfToken) ?>,
    apiUrl: <?= json_encode($apiUrl) ?>,
    cartUrl: <?= json_encode($cartUrl) ?>,
    checkoutUrl: <?= json_encode($checkoutUrl) ?>,
    source: <?= json_encode($source) ?>,
    waPhone: <?= json_encode($waPhone) ?>,
    customPricing: {
      enabled: <?= !empty($designerPricing['enabled']) ? 'true' : 'false' ?>,
      pricePerM2: <?= json_encode((float)$designerPricing['price_per_m2']) ?>,
      currency: <?= json_encode((string)$designerPricing['currency']) ?>
    },
    offersByDesign: <?= json_encode($offersByDesign, JSON_UNESCAPED_UNICODE) ?>,
    fallbackUploadOffers: <?= json_encode($fallbackUploadOffers, JSON_UNESCAPED_UNICODE) ?>
  };

  function evalStudioOffers(designId, isUpload, originalSubtotal, totalAreaM2) {
    var list = isUpload
      ? (Array.isArray(CONFIG.fallbackUploadOffers) ? CONFIG.fallbackUploadOffers : [])
      : (CONFIG.offersByDesign && Array.isArray(CONFIG.offersByDesign[String(designId)]) ? CONFIG.offersByDesign[String(designId)] : []);
    var best = null, bestDisc = 0, nextUnlock = null;
    if (!list.length || originalSubtotal <= 0 || totalAreaM2 <= 0) {
      return { applied: null, discount: 0, nextUnlock: null };
    }
    list.forEach(function(o) {
      var minArea = Number(o.min_area_m2 || 0);
      var minOrder = Number(o.min_order_amount || 0);
      if (minArea > 0 && (totalAreaM2 + 0.0001) < minArea) {
        var missing = Math.max(0, minArea - totalAreaM2);
        if (!nextUnlock || missing < nextUnlock.missing) {
          nextUnlock = { offer: o, missing: missing };
        }
        return;
      }
      if (minOrder > 0 && (originalSubtotal + 0.0001) < minOrder) {
        return;
      }
      var val = Number(o.discount_value || 0);
      if (val <= 0) return;
      var disc = o.discount_type === 'fixed' ? val : (originalSubtotal * Math.min(100, val)) / 100;
      var cap = o.max_discount_amount !== null && o.max_discount_amount !== undefined ? Number(o.max_discount_amount) : 0;
      if (cap > 0 && disc > cap) disc = cap;
      disc = Math.min(originalSubtotal, Math.round(disc * 100) / 100);
      if (disc <= 0) return;
      var better = !best || disc > bestDisc + 0.005 || (Math.abs(disc - bestDisc) <= 0.005 && (minArea < Number(best.min_area_m2 || 0) - 0.0001 || (Math.abs(minArea - Number(best.min_area_m2 || 0)) <= 0.0001 && Number(o.id) > Number(best.id))));
      if (better) {
        best = o;
        bestDisc = disc;
      }
    });
    return { applied: best, discount: bestDisc, nextUnlock: nextUnlock };
  }

  var frame = q('#wallFrame');
  var wallBg = q('#wallBg');
  var zoomInBtn = q('#cropZoomIn');
  var zoomOutBtn = q('#cropZoomOut');
  var resetBtn = q('#cropReset');
  var zoomLbl = q('#cropZoomLbl');

  var scale = 1, tx = 0, ty = 0, posX = 50, posY = 50;
  var cropDragging = false, cStartX = 0, cStartY = 0, cStartTx = 0, cStartTy = 0, cStartPosX = 50, cStartPosY = 50;

  function clamp(v, mn, mx) { return Math.min(mx, Math.max(mn, v)); }
  function isAr() { return document.documentElement.lang === 'ar' || document.documentElement.dir === 'rtl'; }

  function applyTransform() {
    if (!frame || !wallBg) return;
    var maxTx = (frame.clientWidth * (scale - 1)) / 2;
    var maxTy = (frame.clientHeight * (scale - 1)) / 2;
    tx = clamp(tx, -maxTx, maxTx);
    ty = clamp(ty, -maxTy, maxTy);
    wallBg.style.objectPosition = posX + '% ' + posY + '%';
    wallBg.style.transform = 'translate3d(' + tx + 'px,' + ty + 'px,0) scale(' + scale + ')';
    if (zoomLbl) zoomLbl.textContent = Math.round(scale * 100) + '%';
  }

  function resetCrop() {
    scale = 1; tx = 0; ty = 0; posX = 50; posY = 50;
    applyTransform();
  }

  if (frame && wallBg) {
    frame.addEventListener('pointerdown', function(e) {
      if (e.button !== 0 && e.pointerType === 'mouse') return;
      cropDragging = true;
      cStartX = e.clientX; cStartY = e.clientY;
      cStartTx = tx; cStartTy = ty;
      cStartPosX = posX; cStartPosY = posY;
      frame.style.cursor = 'grabbing';
      if (frame.setPointerCapture) frame.setPointerCapture(e.pointerId);
    });

    frame.addEventListener('pointermove', function(e) {
      if (!cropDragging) return;
      var dx = e.clientX - cStartX;
      var dy = e.clientY - cStartY;
      if (scale > 1) {
        tx = cStartTx + dx;
        ty = cStartTy + dy;
      } else {
        var fw = frame.clientWidth || 1;
        var fh = frame.clientHeight || 1;
        posX = clamp(cStartPosX - (dx / fw) * 100, 0, 100);
        posY = clamp(cStartPosY - (dy / fh) * 100, 0, 100);
      }
      applyTransform();
    });

    var stopCrop = function(e) {
      if (!cropDragging) return;
      cropDragging = false;
      frame.style.cursor = 'grab';
      if (e && frame.hasPointerCapture && frame.hasPointerCapture(e.pointerId)) {
        frame.releasePointerCapture(e.pointerId);
      }
    };
    frame.addEventListener('pointerup', stopCrop);
    frame.addEventListener('pointercancel', stopCrop);

    frame.addEventListener('wheel', function(e) {
      e.preventDefault();
      var delta = e.deltaY < 0 ? 0.15 : -0.15;
      scale = clamp(+(scale + delta).toFixed(2), 1, 3);
      applyTransform();
    }, { passive: false });

    if (zoomInBtn) zoomInBtn.addEventListener('click', function() { scale = clamp(+(scale + 0.25).toFixed(2), 1, 3); applyTransform(); });
    if (zoomOutBtn) zoomOutBtn.addEventListener('click', function() { scale = clamp(+(scale - 0.25).toFixed(2), 1, 3); applyTransform(); });
    if (resetBtn) resetBtn.addEventListener('click', resetCrop);
  }

  var calcW = q('#calcW'), calcWNum = q('#calcWNum'), calcWVal = q('#calcWVal');
  var calcH = q('#calcH'), calcHNum = q('#calcHNum'), calcHVal = q('#calcHVal');
  var calcInstall = q('#calcInstall'), calcMargin = q('#calcMargin');
  var calcQty = q('#calcQty'), calcQtyDec = q('#calcQtyDec'), calcQtyInc = q('#calcQtyInc');
  var calcCustomNote = q('#calcCustomNote');
  var matOpts = qa('.mat-opt');
  var desOpts = qa('.des-opt');
  var presetBtns = qa('.preset-btn');
  var wallBox = q('#wallBox'), archSofa = q('#archSofa'), dragH = q('#dragH'), dragW = q('#dragW');
  var uplInput = q('#calcUpload'), uplMeta = q('#calcUploadMeta'), uplName = q('#calcUploadFileName'), uplClear = q('#calcUploadClear'), uplRing = q('#calcUploadRing');

  var activeMatBtn = q('.mat-opt.on') || matOpts[0];
  var curMat = {
    id: activeMatBtn ? Number(activeMatBtn.getAttribute('data-id')) : 1,
    price: activeMatBtn ? Number(activeMatBtn.getAttribute('data-price')) : 690,
    en: activeMatBtn ? activeMatBtn.getAttribute('data-name-en') : 'Non-woven',
    ar: activeMatBtn ? activeMatBtn.getAttribute('data-name-ar') : 'نان وفن'
  };

  var activeDesBtn = q('.des-opt.on') || desOpts[0];
  var curDes = {
    id: activeDesBtn ? Number(activeDesBtn.getAttribute('data-id')) : 1,
    en: activeDesBtn ? activeDesBtn.getAttribute('data-name-en') : 'Wall Mural',
    ar: activeDesBtn ? activeDesBtn.getAttribute('data-name-ar') : 'تصميم جدار',
    url: activeDesBtn ? activeDesBtn.getAttribute('data-url') : (wallBg ? wallBg.src : ''),
    isCustomUpload: false
  };

  var shownTotal = <?= (int)round($initPricing['total_price']) ?>, totalAnim = 0;

  function animateTotal(target) {
    cancelAnimationFrame(totalAnim);
    var resTotal = q('#resTotal');
    if (!resTotal) return;
    var start = shownTotal, diff = target - start, t0 = performance.now(), dur = 240;
    function step(t) {
      var p = Math.min(1, (t - t0) / dur);
      var ease = 1 - Math.pow(1 - p, 3);
      shownTotal = Math.round(start + diff * ease);
      resTotal.textContent = shownTotal.toLocaleString();
      if (p < 1) totalAnim = requestAnimationFrame(step);
    }
    totalAnim = requestAnimationFrame(step);
  }

  function showStatus(type, text, showLinks) {
    var banner = q('#calcStatusBanner');
    var dot = q('#calcStatusDot');
    var txt = q('#calcStatusText');
    var acts = q('#calcStatusActions');
    if (!banner || !txt) return;
    banner.classList.remove('hidden');
    txt.textContent = text;
    if (dot) {
      dot.className = 'w-2.5 h-2.5 rounded-full shrink-0 ' + (type === 'error' ? 'bg-red-400' : 'bg-emerald-400');
    }
    if (acts) {
      acts.classList.toggle('hidden', !showLinks);
    }
  }

  function updateCalc() {
    if (!calcWNum || !calcHNum) return;
    var w = clamp(Math.round(Number(calcWNum.value) || 350), 50, 1500);
    var h = clamp(Math.round(Number(calcHNum.value) || 260), 50, 800);
    var qty = calcQty ? clamp(Math.round(Number(calcQty.value) || 1), 1, 20) : 1;
    if (calcQty) calcQty.value = qty;

    if (calcWVal) calcWVal.textContent = w;
    if (calcHVal) calcHVal.textContent = h;
    if (calcW) calcW.value = Math.min(1000, w);
    if (calcH) calcH.value = Math.min(600, h);

    presetBtns.forEach(function(b) {
      b.classList.toggle('on', Number(b.getAttribute('data-w')) === w && Number(b.getAttribute('data-h')) === h);
    });

    var net = (w * h) / 10000;
    var bill = (calcMargin && calcMargin.checked) ? net * 1.1 : net;
    var totalAreaM2 = bill * qty;
    var panels = Math.max(1, Math.ceil(w / 95));
    var activeRate = (CONFIG.customPricing && CONFIG.customPricing.enabled && Number(CONFIG.customPricing.pricePerM2) > 0)
      ? Number(CONFIG.customPricing.pricePerM2)
      : curMat.price;
    var matCost = Math.round(bill * activeRate * qty * 100) / 100;
    var offerRes = evalStudioOffers(curDes.id, !!curDes.isCustomUpload, matCost, totalAreaM2);
    var offerDisc = offerRes.discount || 0;
    var discountedMatCost = Math.max(0, Math.round((matCost - offerDisc) * 100) / 100);
    var instCost = (calcInstall && calcInstall.checked) ? Math.round(bill * 120 * qty * 100) / 100 : 0;
    var origTotal = Math.round(matCost + instCost);
    var total = Math.round(discountedMatCost + instCost);

    var ar = isAr();
    var cur = ar ? 'جنيه' : ((CONFIG.customPricing && CONFIG.customPricing.currency) ? CONFIG.customPricing.currency : 'EGP');
    var dName = ar ? curDes.ar : curDes.en;

    if (q('#resDesign')) q('#resDesign').textContent = dName;
    if (q('#pillW')) q('#pillW').textContent = w + ' cm';
    if (q('#pillH')) q('#pillH').textContent = h + ' cm';
    if (q('#resNetArea')) q('#resNetArea').textContent = net.toFixed(2) + ' m²';
    if (q('#resPanels')) q('#resPanels').textContent = panels;
    if (q('#resBillArea')) q('#resBillArea').textContent = bill.toFixed(2) + ' m²';
    if (q('#resMat')) q('#resMat').textContent = ar ? curMat.ar : curMat.en;
    if (q('#resRate')) q('#resRate').textContent = (Math.round(activeRate * 100) / 100) + ' ' + cur;

    var origEl = q('#resOrigTotal');
    var offerRow = q('#resOfferRow');
    if (offerDisc > 0 && offerRes.applied) {
      if (origEl) {
        origEl.textContent = origTotal.toLocaleString() + ' ' + cur;
        origEl.classList.remove('hidden');
      }
      if (offerRow) {
        offerRow.className = 'text-[11px] text-emerald-300 font-medium mt-1.5';
        offerRow.textContent = ar
          ? (offerRes.applied.badge.short_ar + ' (' + offerRes.applied.name + ') · وفر ' + Math.round(offerDisc).toLocaleString() + ' ' + cur)
          : (offerRes.applied.badge.short_en + ' (' + offerRes.applied.name + ') · Save ' + Math.round(offerDisc).toLocaleString() + ' ' + cur);
      }
    } else {
      if (origEl) origEl.classList.add('hidden');
      if (offerRow) {
        if (offerRes.nextUnlock && offerRes.nextUnlock.offer) {
          offerRow.className = 'text-[11px] text-lightbronze font-medium mt-1.5';
          offerRow.textContent = ar
            ? ('أضف ' + offerRes.nextUnlock.missing.toFixed(2) + ' م² إضافية للحصول على ' + offerRes.nextUnlock.offer.badge.short_ar)
            : ('Add ' + offerRes.nextUnlock.missing.toFixed(2) + ' m² more for ' + offerRes.nextUnlock.offer.badge.short_en);
        } else {
          offerRow.className = 'hidden';
        }
      }
    }

    var instRow = q('#resInstallRow');
    if (instRow) instRow.style.display = (calcInstall && calcInstall.checked) ? 'block' : 'none';
    if (q('#resInstallCost')) q('#resInstallCost').textContent = Math.round(instCost).toLocaleString() + ' ' + cur;
    animateTotal(total);

    var stage = q('#wallStage');
    if (stage && wallBox) {
      var maxW = Math.min(580, Math.max(200, stage.clientWidth - 96));
      var maxH = Math.min(360, Math.max(220, stage.clientHeight - 115));
      var minW = Math.min(maxW, 200);
      var minH = Math.min(maxH, 165);
      var bw = clamp(minW + (w / 1000) * (maxW - minW), minW, maxW);
      var bh = clamp(minH + (h / 600) * (maxH - minH), minH, maxH);
      wallBox.style.width = Math.round(bw) + 'px';
      wallBox.style.height = Math.round(bh) + 'px';
      if (archSofa) {
        var sofaPct = clamp((215 / w) * 100, 32, 72);
        archSofa.style.width = sofaPct.toFixed(1) + '%';
      }
    }

    var waBtn = q('#calcWaBtn');
    if (waBtn) {
      var msg = ar
        ? 'مرحباً Gray Walls، أريد طلب ورق حائط - التصميم: ' + curDes.ar + ' - المقاس: ' + w + '×' + h + ' سم (' + bill.toFixed(2) + ' م²) - الخامة: ' + curMat.ar + (qty > 1 ? ' - الكمية: ' + qty : '') + (calcInstall && calcInstall.checked ? ' مع التركيب' : '') + ' - التكلفة التقديرية: ' + total.toLocaleString() + ' جنيه.'
        : 'Hello Gray Walls, I would like to order wallpaper - Design: ' + curDes.en + ' - Size: ' + w + 'x' + h + ' cm (' + bill.toFixed(2) + ' m²) - Material: ' + curMat.en + (qty > 1 ? ' - Qty: ' + qty : '') + (calcInstall && calcInstall.checked ? ' + Installation' : '') + ' - Estimated total: ' + total.toLocaleString() + ' EGP.';
      waBtn.href = 'https://wa.me/' + CONFIG.waPhone + '?text=' + encodeURIComponent(msg);
    }
  }

  presetBtns.forEach(function(b) {
    b.addEventListener('click', function() {
      if (calcWNum) calcWNum.value = b.getAttribute('data-w');
      if (calcHNum) calcHNum.value = b.getAttribute('data-h');
      updateCalc();
    });
  });

  function selectCatalogDesign(btn) {
    desOpts.forEach(function(b) { b.classList.remove('on'); });
    btn.classList.add('on');
    if (uplInput) uplInput.value = '';
    if (uplMeta) uplMeta.classList.add('hidden');
    if (uplRing) uplRing.classList.remove('bg-bronze', 'text-white', 'border-solid');
    curDes = {
      id: Number(btn.getAttribute('data-id')) || 1,
      en: btn.getAttribute('data-name-en') || 'Wall Mural',
      ar: btn.getAttribute('data-name-ar') || 'تصميم جدار',
      url: btn.getAttribute('data-url') || '',
      isCustomUpload: false
    };
    resetCrop();
    if (wallBg) {
      wallBg.style.opacity = '.2';
      setTimeout(function() {
        wallBg.src = curDes.url;
        wallBg.style.opacity = '1';
      }, 110);
    }
    updateCalc();
  }

  desOpts.forEach(function(btn) {
    btn.addEventListener('click', function() { selectCatalogDesign(btn); });
  });

  if (uplInput) {
    uplInput.addEventListener('change', function(e) {
      var f = e.target.files && e.target.files[0];
      if (!f) return;
      if (f.size > 10 * 1024 * 1024) {
        showStatus('error', isAr() ? 'حجم الصورة يجب ألا يتجاوز 10 ميجابايت.' : 'Uploaded image must be 10MB or smaller.', false);
        uplInput.value = '';
        return;
      }
      var r = new FileReader();
      r.onload = function(ev) {
        desOpts.forEach(function(b) { b.classList.remove('on'); });
        if (wallBg) wallBg.src = ev.target.result;
        resetCrop();
        curDes.en = 'Custom Upload';
        curDes.ar = 'تصميمك الخاص';
        curDes.isCustomUpload = true;
        if (uplName) uplName.textContent = f.name;
        if (uplMeta) uplMeta.classList.remove('hidden');
        if (uplRing) uplRing.classList.add('bg-bronze', 'text-white', 'border-solid');
        updateCalc();
      };
      r.readAsDataURL(f);
    });
  }

  if (uplClear) {
    uplClear.addEventListener('click', function() {
      if (desOpts[0]) selectCatalogDesign(desOpts[0]);
    });
  }

  var dragMode = null, dStartX = 0, dStartY = 0, dStartW = 350, dStartH = 260;
  function onDrag(e) {
    if (!dragMode) return;
    if (dragMode === 'w') {
      var nw = clamp(Math.round((dStartW + (e.clientX - dStartX) * 3) / 5) * 5, 50, 1000);
      if (calcWNum) calcWNum.value = nw;
    } else if (dragMode === 'h') {
      var nh = clamp(Math.round((dStartH + (dStartY - e.clientY) * 2.5) / 5) * 5, 50, 600);
      if (calcHNum) calcHNum.value = nh;
    }
    updateCalc();
  }
  function endDrag() {
    dragMode = null;
    if (wallBox) wallBox.classList.remove('dragging');
    window.removeEventListener('pointermove', onDrag);
    window.removeEventListener('pointerup', endDrag);
    window.removeEventListener('pointercancel', endDrag);
  }
  function startDrag(mode, e) {
    e.preventDefault();
    dragMode = mode;
    dStartX = e.clientX; dStartY = e.clientY;
    dStartW = Number(calcWNum ? calcWNum.value : 350) || 350;
    dStartH = Number(calcHNum ? calcHNum.value : 260) || 260;
    if (wallBox) wallBox.classList.add('dragging');
    window.addEventListener('pointermove', onDrag);
    window.addEventListener('pointerup', endDrag);
    window.addEventListener('pointercancel', endDrag);
  }
  if (dragW) dragW.addEventListener('pointerdown', function(e) { startDrag('w', e); });
  if (dragH) dragH.addEventListener('pointerdown', function(e) { startDrag('h', e); });

  if (calcW) calcW.addEventListener('input', function() { if (calcWNum) calcWNum.value = calcW.value; updateCalc(); });
  if (calcWNum) calcWNum.addEventListener('input', updateCalc);
  if (calcH) calcH.addEventListener('input', function() { if (calcHNum) calcHNum.value = calcH.value; updateCalc(); });
  if (calcHNum) calcHNum.addEventListener('input', updateCalc);
  if (calcInstall) calcInstall.addEventListener('change', updateCalc);
  if (calcMargin) calcMargin.addEventListener('change', updateCalc);
  if (calcQty) calcQty.addEventListener('input', updateCalc);
  if (calcQtyDec) calcQtyDec.addEventListener('click', function() { if (calcQty) { calcQty.value = clamp((Number(calcQty.value) || 1) - 1, 1, 20); updateCalc(); } });
  if (calcQtyInc) calcQtyInc.addEventListener('click', function() { if (calcQty) { calcQty.value = clamp((Number(calcQty.value) || 1) + 1, 1, 20); updateCalc(); } });

  matOpts.forEach(function(btn) {
    btn.addEventListener('click', function() {
      matOpts.forEach(function(b) { b.classList.remove('on'); });
      btn.classList.add('on');
      curMat = {
        id: Number(btn.getAttribute('data-id')) || 1,
        price: Number(btn.getAttribute('data-price')) || 690,
        en: btn.getAttribute('data-name-en') || 'Non-woven',
        ar: btn.getAttribute('data-name-ar') || 'نان وفن'
      };
      updateCalc();
    });
  });

  var contBtn = q('#calcContinueBtn');
  var contLbl = q('#calcContinueLabel');
  if (contBtn) {
    contBtn.addEventListener('click', function() {
      var ar = isAr();
      var rawW = Number(calcWNum ? calcWNum.value : 0);
      var rawH = Number(calcHNum ? calcHNum.value : 0);
      if (!rawW || rawW < 50 || rawW > 1500) {
        showStatus('error', ar ? 'يرجى إدخال عرض صحيح بين 50 و 1500 سم.' : 'Please enter a valid wall width between 50 and 1500 cm.', false);
        return;
      }
      if (!rawH || rawH < 50 || rawH > 800) {
        showStatus('error', ar ? 'يرجى إدخال ارتفاع صحيح بين 50 و 800 سم.' : 'Please enter a valid wall height between 50 and 800 cm.', false);
        return;
      }

      var qty = calcQty ? clamp(Math.round(Number(calcQty.value) || 1), 1, 20) : 1;
      var origLabel = contLbl ? contLbl.textContent : 'Add to Cart';
      contBtn.disabled = true;
      if (contLbl) contLbl.textContent = ar ? 'جاري الإضافة...' : 'Adding...';

      var fd = new FormData();
      fd.append('csrf_token', CONFIG.csrfToken);
      fd.append('source', CONFIG.source);
      fd.append('product_id', String(curDes.id));
      fd.append('design_name', curDes.isCustomUpload ? 'Custom Upload' : curDes.en);
      fd.append('material_id', String(curMat.id));
      fd.append('width_cm', String(Math.round(rawW)));
      fd.append('height_cm', String(Math.round(rawH)));
      fd.append('unit', 'cm');
      fd.append('quantity', String(qty));
      fd.append('safety_margin', (calcMargin && calcMargin.checked) ? '1' : '0');
      fd.append('include_install', (calcInstall && calcInstall.checked) ? '1' : '0');
      fd.append('zoom_pct', String(Math.round(scale * 100)));
      fd.append('crop_pos_x', String(Math.round(posX * 10) / 10));
      fd.append('crop_pos_y', String(Math.round(posY * 10) / 10));
      fd.append('crop_tx', String(Math.round(tx)));
      fd.append('crop_ty', String(Math.round(ty)));
      if (calcCustomNote && calcCustomNote.value.trim() !== '') {
        fd.append('custom_note', calcCustomNote.value.trim());
      }
      if (uplInput && uplInput.files && uplInput.files[0]) {
        fd.append('custom_image', uplInput.files[0]);
      }

      fetch(CONFIG.apiUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
        .then(function(r) { return r.json().catch(function() { return { ok: false, message: 'Invalid server response.' }; }); })
        .then(function(d) {
          contBtn.disabled = false;
          if (contLbl) contLbl.textContent = origLabel;
          if (!d || !d.ok) {
            showStatus('error', (d && d.message) ? d.message : (ar ? 'تعذر إضافة التصميم إلى السلة.' : 'Could not add custom wall design to cart.'), false);
            return;
          }

          var nextCnt = Number(d.cart_count || 0);
          ['cartCnt', 'gwMobCartCnt', 'gwDrawerCartCount'].forEach(function(id) {
            var el = document.getElementById(id);
            if (el) el.textContent = String(nextCnt);
          });

          var code = d.custom_design_code || '';
          var tot = d.pricing && d.pricing.total_price ? Number(d.pricing.total_price).toLocaleString() : '';
          var msg = ar
            ? ('تمت إضافة التصميم المخصص (' + code + ') إلى السلة بنجاح' + (tot ? ' — ' + tot + ' جنيه' : '') + '.')
            : ('Custom wall design (' + code + ') added to cart' + (tot ? ' — ' + tot + ' EGP' : '') + '.');
          showStatus('success', msg, true);

          if (typeof window.gwTrack === 'function') {
            window.gwTrack('add_to_cart', {
              item_id: curDes.id,
              item_name: d.custom_design_name || curDes.en,
              custom_design_code: code,
              value: d.pricing ? Number(d.pricing.total_price || 0) : 0,
              currency: 'EGP'
            });
          }
        })
        .catch(function() {
          contBtn.disabled = false;
          if (contLbl) contLbl.textContent = origLabel;
          showStatus('error', ar ? 'حدث خطأ في الاتصال. حاول مرة أخرى.' : 'Network error. Please try again.', false);
        });
    });
  }

  window.gwCustomStudioRefreshLang = updateCalc;
  updateCalc();
  window.addEventListener('resize', updateCalc);
})();
</script>
    <?php
}
