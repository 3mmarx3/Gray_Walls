<?php
declare(strict_types=1);

function gwEmptyStateSvg(string $icon): string
{
    if ($icon === 'cart') {
        return '<svg width="42" height="42" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 8h14l-1.2 11.2a2 2 0 0 1-2 1.8H8.2a2 2 0 0 1-2-1.8L5 8z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/><path d="M9.5 13.5h5"/></svg>';
    }
    if ($icon === 'wishlist') {
        return '<svg width="42" height="42" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>';
    }
    if ($icon === 'search') {
        return '<svg width="42" height="42" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="M20 20l-4.2-4.2"/><path d="M8.5 11h5"/></svg>';
    }
    if ($icon === 'orders') {
        return '<svg width="42" height="42" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8l-9-5-9 5v8l9 5 9-5V8z"/><path d="M3.3 7.4L12 12.2l8.7-4.8"/><path d="M12 22V12.2"/></svg>';
    }
    return '<svg width="42" height="42" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="1.5"/><path d="M21 16l-5.5-5.5L6 20"/></svg>';
}

function gwRenderEmptyState(array $opts): void
{
    if (!defined('GW_EMPTY_STATE_CSS')) {
        define('GW_EMPTY_STATE_CSS', true);
        echo '<style id="gwEmptyStateStyles">.gw-empty-state{width:100%;max-width:600px;margin:0 auto;padding:72px 20px;text-align:center;background:transparent;border:0;border-radius:0;box-shadow:none;animation:gwEmptyFade .32s ease}.gw-empty-icon{color:#765338;opacity:.85;display:inline-flex;align-items:center;justify-content:center;margin:0 auto 22px}.gw-empty-eyebrow{font-size:11px;letter-spacing:.24em;text-transform:uppercase;color:#765338;font-weight:500;margin-bottom:10px}[dir="rtl"] .gw-empty-eyebrow{letter-spacing:0;text-transform:none}.gw-empty-btn-primary{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:48px;padding:0 30px;border-radius:999px;background:#222222;color:#FFFFFF;font-size:12px;letter-spacing:.14em;text-transform:uppercase;font-weight:500;transition:background .22s,transform .22s;cursor:pointer;text-decoration:none}.gw-empty-btn-primary:hover{background:#765338;transform:translateY(-1px)}.gw-empty-btn-secondary{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:48px;padding:0 26px;border-radius:999px;border:1px solid #222222;background:transparent;color:#222222;font-size:12px;letter-spacing:.14em;text-transform:uppercase;font-weight:500;transition:background .22s,color .22s;cursor:pointer;text-decoration:none}.gw-empty-btn-secondary:hover{background:#222222;color:#FFFFFF}[dir="rtl"] .gw-empty-btn-primary,[dir="rtl"] .gw-empty-btn-secondary{letter-spacing:0;text-transform:none}@media (max-width:639px){.gw-empty-state{padding:52px 16px}}@keyframes gwEmptyFade{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:none}}</style>';
    }

    $id = trim((string)($opts['id'] ?? ''));
    $hidden = !empty($opts['hidden']);
    $extraClass = trim((string)($opts['class'] ?? ''));
    $icon = (string)($opts['icon'] ?? 'products');
    $eyebrowEn = (string)($opts['eyebrow_en'] ?? '');
    $eyebrowAr = (string)($opts['eyebrow_ar'] ?? $eyebrowEn);
    $titleEn = (string)($opts['title_en'] ?? '');
    $titleAr = (string)($opts['title_ar'] ?? $titleEn);
    $descEn = (string)($opts['desc_en'] ?? '');
    $descAr = (string)($opts['desc_ar'] ?? $descEn);
    $primary = isset($opts['primary']) && is_array($opts['primary']) ? $opts['primary'] : null;
    $secondary = isset($opts['secondary']) && is_array($opts['secondary']) ? $opts['secondary'] : null;
    $tertiary = isset($opts['tertiary']) && is_array($opts['tertiary']) ? $opts['tertiary'] : null;

    $classes = 'gw-empty-state';
    if ($hidden) {
        $classes .= ' hidden';
    }
    if ($extraClass !== '') {
        $classes .= ' ' . $extraClass;
    }
    ?>
<div<?= $id !== '' ? ' id="' . e($id) . '"' : '' ?> class="<?= e($classes) ?>">
  <div class="gw-empty-icon" aria-hidden="true"><?= gwEmptyStateSvg($icon) ?></div>
  <?php if ($eyebrowEn !== ''): ?>
    <p class="gw-empty-eyebrow" data-ar="<?= e($eyebrowAr) ?>"><?= e($eyebrowEn) ?></p>
  <?php endif; ?>
  <h2 class="font-serif font-medium text-[clamp(28px,3.8vw,42px)] leading-[1.12] text-charcoal max-w-xl mx-auto" data-ar="<?= e($titleAr) ?>"><?= e($titleEn) ?></h2>
  <?php if ($descEn !== ''): ?>
    <p class="mt-3.5 text-sm sm:text-[15px] text-umber leading-relaxed max-w-md mx-auto" data-ar="<?= e($descAr) ?>"><?= e($descEn) ?></p>
  <?php endif; ?>
  <?php if ($primary || $secondary || $tertiary): ?>
    <div class="mt-8 flex flex-wrap items-center justify-center gap-3">
      <?php if ($primary): ?>
        <?php if (!empty($primary['button_id'])): ?>
          <button type="button" id="<?= e((string)$primary['button_id']) ?>" class="gw-empty-btn-primary<?= !empty($primary['hidden']) ? ' hidden' : '' ?>" data-ar="<?= e((string)($primary['label_ar'] ?? $primary['label_en'])) ?>"><?= e((string)$primary['label_en']) ?></button>
        <?php else: ?>
          <a href="<?= e((string)($primary['href'] ?? '#')) ?>" class="gw-empty-btn-primary" data-ar="<?= e((string)($primary['label_ar'] ?? $primary['label_en'])) ?>"><?= e((string)$primary['label_en']) ?></a>
        <?php endif; ?>
      <?php endif; ?>
      <?php if ($secondary): ?>
        <?php if (!empty($secondary['button_id'])): ?>
          <button type="button" id="<?= e((string)$secondary['button_id']) ?>" class="gw-empty-btn-secondary<?= !empty($secondary['hidden']) ? ' hidden' : '' ?>" data-ar="<?= e((string)($secondary['label_ar'] ?? $secondary['label_en'])) ?>"><?= e((string)$secondary['label_en']) ?></button>
        <?php else: ?>
          <a href="<?= e((string)($secondary['href'] ?? '#')) ?>" class="gw-empty-btn-secondary" data-ar="<?= e((string)($secondary['label_ar'] ?? $secondary['label_en'])) ?>"><?= e((string)$secondary['label_en']) ?></a>
        <?php endif; ?>
      <?php endif; ?>
      <?php if ($tertiary): ?>
        <a href="<?= e((string)($tertiary['href'] ?? '#')) ?>" class="gw-empty-btn-secondary" data-ar="<?= e((string)($tertiary['label_ar'] ?? $tertiary['label_en'])) ?>"><?= e((string)$tertiary['label_en']) ?></a>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</div>
    <?php
}
