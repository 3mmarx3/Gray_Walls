<?php
declare(strict_types=1);

function gwErrorBasePath(): string
{
    if (function_exists('gwBasePath')) {
        return gwBasePath();
    }
    $uri = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    foreach (['/includes/errors/', '/pages/', '/auth/', '/admin/', '/api/'] as $marker) {
        $pos = strpos($uri, $marker);
        if ($pos !== false) {
            return rtrim(substr($uri, 0, $pos), '/') . '/';
        }
    }
    $dir = rtrim(dirname($uri), '/');
    return ($dir === '' || $dir === '.') ? '/' : ($dir . '/');
}

function gwEscError(?string $v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function gwOutputBrandedError(int $code, ?string $customTitleEn = null, ?string $customDescEn = null): void
{
    if (!headers_sent()) {
        http_response_code($code);
        header('Content-Type: text/html; charset=utf-8');
    }

    $map = [
        404 => [
            'eyebrow_en' => 'Page Not Found',
            'eyebrow_ar' => 'الصفحة غير موجودة',
            'title_en'   => 'This wall could not be found.',
            'title_ar'   => 'لم نتمكن من العثور على هذه الصفحة.',
            'desc_en'    => 'The page you requested may have moved, been removed, or the address may be incorrect.',
            'desc_ar'    => 'قد تكون الصفحة التي تبحث عنها قد نُقلت أو حُذفت أو أن الرابط غير صحيح.',
            'svg'        => '<svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.35" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 10l6 6M15 10l-6 6"/></svg>',
        ],
        403 => [
            'eyebrow_en' => 'Access Restricted',
            'eyebrow_ar' => 'وصول غير مصرح به',
            'title_en'   => 'You do not have permission to view this page.',
            'title_ar'   => 'ليس لديك صلاحية للوصول إلى هذه الصفحة.',
            'desc_en'    => 'This area is restricted. Return to the storefront or sign in with an authorized account.',
            'desc_ar'    => 'هذه المنطقة محمية. يمكنك العودة للمتجر أو تسجيل الدخول بحساب مصرح له.',
            'svg'        => '<svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.35" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/><circle cx="12" cy="16" r="1"/></svg>',
        ],
        500 => [
            'eyebrow_en' => 'Unexpected Error',
            'eyebrow_ar' => 'خطأ غير متوقع',
            'title_en'   => 'Something went wrong on our end.',
            'title_ar'   => 'حدث خطأ غير متوقع في الخادم.',
            'desc_en'    => 'We encountered an unexpected issue while preparing this page. Please try again shortly or return home.',
            'desc_ar'    => 'واجهنا مشكلة غير متوقعة أثناء تحميل الصفحة. يرجى المحاولة مرة أخرى بعد قليل.',
            'svg'        => '<svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.35" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 8v5"/><circle cx="12" cy="16.5" r=".6" fill="currentColor"/></svg>',
        ],
    ];

    $meta = $map[$code] ?? $map[500];
    if ($customTitleEn !== null && trim($customTitleEn) !== '') {
        $meta['title_en'] = $customTitleEn;
    }
    if ($customDescEn !== null && trim($customDescEn) !== '') {
        $meta['desc_en'] = $customDescEn;
    }

    $base = gwErrorBasePath();
    $homeUrl = $base . 'index.php';
    $shopUrl = $base . 'pages/products.php';
    $customUrl = $base . 'pages/customize.php';
    $contactUrl = $base . 'pages/contact.php';
    $logoUrl = $base . 'logo/gray-walls-logo-charcoal.svg';
    ?>
<!doctype html>
<html lang="en" dir="ltr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= (int)$code ?> — <?= gwEscError($meta['eyebrow_en']) ?> | Gray Walls</title>
<meta name="robots" content="noindex,nofollow">
<style>
*,*::before,*::after{box-sizing:border-box}
html,body{margin:0;padding:0;max-width:100%;overflow-x:clip;background:#FFFFFF;color:#222222;font-family:'TM Sans','Helvetica Neue',Arial,sans-serif;line-height:1.65;-webkit-font-smoothing:antialiased}
body{min-height:100vh;display:flex;flex-direction:column}
.gw-err-top{background:#FFFFFF;border-bottom:1px solid #DCD6CB;padding:20px 24px}
.gw-err-top-in{max-width:1280px;margin:0 auto;display:flex;align-items:center;justify-content:space-between;gap:16px}
.gw-err-brand{text-decoration:none;color:#222222;display:inline-flex;align-items:center;gap:10px}
.gw-err-brand img{height:38px;width:auto;display:block}
.gw-err-wordmark{font-family:'TM Serif',Georgia,serif;font-size:26px;font-weight:500;letter-spacing:-0.01em;color:#222222}
.gw-err-nav{display:flex;align-items:center;gap:18px;font-size:12px;letter-spacing:.14em;text-transform:uppercase}
.gw-err-nav a{color:#6A5F4E;text-decoration:none;transition:color .2s}
.gw-err-nav a:hover{color:#222222}
.gw-err-main{flex:1;display:flex;align-items:center;justify-content:center;padding:56px 20px;background:#FFFFFF}
.gw-err-card{width:100%;max-width:620px;background:transparent;border:0;border-radius:0;padding:24px 12px;text-align:center;box-shadow:none}
.gw-err-medallion{margin:0 auto 22px;color:#765338;opacity:.85;display:inline-flex;align-items:center;justify-content:center}
.gw-err-code{font-family:'TM Serif',Georgia,serif;font-size:clamp(54px,9vw,92px);line-height:.95;font-weight:500;color:#765338;margin:0 0 10px;letter-spacing:-0.02em}
.gw-err-eyebrow{font-size:11px;letter-spacing:.24em;text-transform:uppercase;color:#878073;font-weight:600;margin:0 0 14px}
.gw-err-title{font-family:'TM Serif',Georgia,serif;font-size:clamp(26px,4vw,38px);line-height:1.15;font-weight:500;color:#222222;margin:0 auto;max-width:520px}
.gw-err-desc{font-size:15px;color:#6A5F4E;margin:14px auto 0;max-width:460px;line-height:1.7}
.gw-err-actions{margin-top:32px;display:flex;flex-wrap:wrap;align-items:center;justify-content:center;gap:12px}
.gw-err-btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:48px;padding:0 28px;border-radius:999px;font-size:12px;letter-spacing:.15em;text-transform:uppercase;font-weight:500;text-decoration:none;transition:all .22s}
.gw-err-btn-primary{background:#222222;color:#F4F0E9;border:1px solid #222222}
.gw-err-btn-primary:hover{background:#765338;border-color:#765338}
.gw-err-btn-secondary{background:transparent;color:#222222;border:1px solid #222222}
.gw-err-btn-secondary:hover{background:#222222;color:#F4F0E9}
.gw-err-foot{border-top:1px solid #DCD6CB;padding:18px 24px;text-align:center;font-size:12px;color:#878073}
.gw-err-foot a{color:#765338;text-decoration:none}
.gw-err-foot a:hover{text-decoration:underline}
[dir="rtl"] .gw-err-eyebrow,[dir="rtl"] .gw-err-btn,[dir="rtl"] .gw-err-nav{letter-spacing:0;text-transform:none}
@media (max-width:600px){
  .gw-err-card{padding:40px 22px;border-radius:18px}
  .gw-err-nav{display:none}
  .gw-err-btn{width:100%}
}
</style>
</head>
<body>
<header class="gw-err-top">
  <div class="gw-err-top-in">
    <a href="<?= gwEscError($homeUrl) ?>" class="gw-err-brand" aria-label="Gray Walls">
      <img src="<?= gwEscError($logoUrl) ?>" alt="Gray Walls" onerror="this.style.display='none';document.getElementById('gwErrWordmark').style.display='inline';">
      <span id="gwErrWordmark" class="gw-err-wordmark" style="display:none">Gray Walls</span>
    </a>
    <nav class="gw-err-nav" aria-label="Primary">
      <a href="<?= gwEscError($shopUrl) ?>" data-ar="المنتجات">Products</a>
      <a href="<?= gwEscError($customUrl) ?>" data-ar="صمّم جدارك">Customize</a>
      <a href="<?= gwEscError($contactUrl) ?>" data-ar="تواصل معنا">Contact</a>
    </nav>
  </div>
</header>

<main class="gw-err-main">
  <section class="gw-err-card" role="alert">
    <div class="gw-err-medallion" aria-hidden="true"><?= $meta['svg'] ?></div>
    <p class="gw-err-code" dir="ltr"><?= (int)$code ?></p>
    <p class="gw-err-eyebrow" data-ar="<?= gwEscError($meta['eyebrow_ar']) ?>"><?= gwEscError($meta['eyebrow_en']) ?></p>
    <h1 class="gw-err-title" data-ar="<?= gwEscError($meta['title_ar']) ?>"><?= gwEscError($meta['title_en']) ?></h1>
    <p class="gw-err-desc" data-ar="<?= gwEscError($meta['desc_ar']) ?>"><?= gwEscError($meta['desc_en']) ?></p>
    <div class="gw-err-actions">
      <a href="<?= gwEscError($homeUrl) ?>" class="gw-err-btn gw-err-btn-primary" data-ar="العودة للرئيسية">Back to Home</a>
      <a href="<?= gwEscError($shopUrl) ?>" class="gw-err-btn gw-err-btn-secondary" data-ar="متابعة التسوّق">Continue Shopping</a>
    </div>
  </section>
</main>

<footer class="gw-err-foot">
  © <?= date('Y') ?> Gray Walls · <a href="<?= gwEscError($contactUrl) ?>" data-ar="هل تحتاج مساعدة؟ تواصل معنا">Need help? Contact our studio</a>
</footer>

<script>
(function(){
  var saved=null;
  try{saved=localStorage.getItem('gw-lang')}catch(e){}
  if(saved==='ar'){
    document.documentElement.lang='ar';
    document.documentElement.dir='rtl';
    Array.prototype.slice.call(document.querySelectorAll('[data-ar]')).forEach(function(el){
      el.textContent=el.getAttribute('data-ar');
    });
  }
})();
</script>
</body>
</html>
    <?php
    exit;
}
