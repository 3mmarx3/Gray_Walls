<?php
declare(strict_types=1);
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$dbCandidates = [
    __DIR__ . '/../config/db.php',
    __DIR__ . '/../../config/db.php',
    __DIR__ . '/../includes/config/db.php',
    __DIR__ . '/../../includes/config/db.php',
    __DIR__ . '/db.php',
];

$dbLoaded = false;
foreach ($dbCandidates as $dbFile) {
    if (is_file($dbFile)) {
        require_once $dbFile;
        $dbLoaded = true;
        break;
    }
}

if (!$dbLoaded || !isset($pdo)) {
    http_response_code(500);
    exit('Database configuration file not found.');
}

function e(?string $v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

$cities = [
    ['val' => 'Cairo', 'en' => 'Cairo', 'ar' => 'القاهرة'],
    ['val' => 'New Cairo', 'en' => 'New Cairo', 'ar' => 'القاهرة الجديدة'],
    ['val' => 'Giza', 'en' => 'Giza', 'ar' => 'الجيزة'],
    ['val' => 'Sheikh Zayed', 'en' => 'Sheikh Zayed', 'ar' => 'الشيخ زايد'],
    ['val' => '6th of October', 'en' => '6th of October', 'ar' => 'السادس من أكتوبر'],
    ['val' => 'Alexandria', 'en' => 'Alexandria', 'ar' => 'الإسكندرية'],
    ['val' => 'Mansoura', 'en' => 'Mansoura', 'ar' => 'المنصورة'],
    ['val' => 'Tanta', 'en' => 'Tanta', 'ar' => 'طنطا'],
    ['val' => 'Hurghada', 'en' => 'Hurghada', 'ar' => 'الغردقة'],
    ['val' => 'Sharm El Sheikh', 'en' => 'Sharm El Sheikh', 'ar' => 'شرم الشيخ'],
    ['val' => 'Other', 'en' => 'Other', 'ar' => 'محافظة أخرى'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'register') {
    header('Content-Type: application/json; charset=utf-8');

    $fullName = trim((string)($_POST['full_name'] ?? ''));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $phone = trim((string)($_POST['phone'] ?? ''));
    $streetAddress = trim((string)($_POST['street_address'] ?? ''));
    $city = trim((string)($_POST['city'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $agreed = !empty($_POST['agree_terms']);

    if ($fullName === '' || $email === '' || $password === '') {
        echo json_encode(['ok' => false, 'error' => 'missing_required'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['ok' => false, 'error' => 'invalid_email'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (strlen($password) < 8) {
        echo json_encode(['ok' => false, 'error' => 'weak_password'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if (!$agreed) {
        echo json_encode(['ok' => false, 'error' => 'terms_required'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $chk = $pdo->prepare('SELECT id FROM users WHERE LOWER(email) = ? LIMIT 1');
    $chk->execute([$email]);
    if ($chk->fetch()) {
        echo json_encode(['ok' => false, 'error' => 'email_exists'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);

    try {
        $ins = $pdo->prepare('
            INSERT INTO users (full_name, email, phone, street_address, city, password_hash, role, is_active)
            VALUES (?, ?, ?, ?, ?, ?, "customer", 1)
        ');
        $ins->execute([
            $fullName,
            $email,
            $phone !== '' ? $phone : null,
            $streetAddress !== '' ? $streetAddress : null,
            $city !== '' ? $city : null,
            $hash,
        ]);

        $newUserId = (int)$pdo->lastInsertId();
        session_regenerate_id(true);
        $_SESSION['gw_user'] = [
            'id' => $newUserId,
            'full_name' => $fullName,
            'email' => $email,
            'role' => 'customer',
        ];

        echo json_encode([
            'ok' => true,
            'redirect' => 'products.php',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    } catch (Throwable $ex) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'db_error'], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

if (!empty($_SESSION['gw_user'])) {
    $dest = (($_SESSION['gw_user']['role'] ?? '') === 'admin') ? 'admin_payments.php' : 'products.php';
    header('Location: ' . $dest);
    exit;
}
?>
<!doctype html>
<html lang="en" dir="ltr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Create Account — Gray Walls</title>
<meta name="description" content="Create your Gray Walls account to save wall sizes, delivery address, and get instant quotes.">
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
html,body{overflow-x:clip;max-width:100%;background:#FFFFFF}
body{line-height:1.7;color:#1E1E1C}
[dir="rtl"] body{line-height:1.9}
[dir="rtl"] [class*="tracking-"],[dir="rtl"] .eyebrow{letter-spacing:0!important;text-transform:none!important}
[dir="rtl"] .arrow{display:inline-block;transform:scaleX(-1)}
:focus-visible{outline:2px solid #765338;outline-offset:3px}
img{display:block;max-width:100%}
.eyebrow{font-size:12px;letter-spacing:.24em;text-transform:uppercase;color:#765338;margin-bottom:10px;font-weight:500}
.logo-fb{font-family:'TM Serif',Georgia,serif;font-size:28px;line-height:1;white-space:nowrap;color:#1E1E1C}
.auth-panel{position:relative;overflow:hidden;background:#1E1E1C;border-radius:18px;min-height:680px;height:100%}
.auth-panel>img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}
.auth-panel:before{content:"";position:absolute;inset:0;z-index:1;background:linear-gradient(180deg,rgba(24,23,21,.16) 0%,rgba(24,23,21,.42) 52%,rgba(24,23,21,.88) 100%)}
.inp-shell{position:relative;display:flex;align-items:center}
.inp-ico{position:absolute;inset-inline-start:18px;color:#8A8479;pointer-events:none;transition:color .2s;display:inline-flex;align-items:center;justify-content:center}
.field-in{display:block;width:100%;height:58px;background:#FFFFFF;border:1.5px solid #DFDBD2;border-radius:12px;padding-inline-start:50px;padding-inline-end:18px;font-size:15px;color:#1E1E1C;transition:border-color .2s,box-shadow .2s}
.field-in::placeholder{color:#8A8479}
.field-in:focus{outline:none;border-color:#1E1E1C;box-shadow:0 0 0 3px rgba(30,30,28,.07)}
.inp-shell:focus-within .inp-ico{color:#1E1E1C}
.field-in.pe-eye{padding-inline-end:52px}
select.field-in{appearance:none;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%236A5F4E' stroke-width='1.8' stroke-linecap='round'%3E%3Cpath d='M6 9l6 6 6-6'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 16px center}
[dir="rtl"] select.field-in{background-position:left 16px center}
.eye-btn{position:absolute;inset-inline-end:12px;width:38px;height:38px;display:inline-flex;align-items:center;justify-content:center;color:#6A5F4E;border-radius:8px;transition:color .2s,background .2s;cursor:pointer}
.eye-btn:hover{color:#1E1E1C;background:#F7F5F0}
.cta-dark{width:100%;height:58px;display:inline-flex;align-items:center;justify-content:center;gap:10px;background:#1E1E1C;color:#FFFFFF;font-size:13px;letter-spacing:.16em;text-transform:uppercase;font-weight:500;border-radius:12px;transition:background .22s;cursor:pointer}
.cta-dark:hover{background:#765338}
.cta-dark:disabled{opacity:.55;cursor:not-allowed}
[dir="rtl"] .cta-dark{letter-spacing:0;text-transform:none}
.soc-btn{height:52px;display:inline-flex;align-items:center;justify-content:center;gap:10px;width:100%;padding:0 16px;border:1.5px solid #DFDBD2;border-radius:12px;background:#FFFFFF;font-size:13px;font-weight:500;color:#1E1E1C;transition:all .2s;cursor:pointer}
.soc-btn:hover{border-color:#1E1E1C;background:#F7F5F0}
</style>
</head>
<body class="bg-white text-charcoal font-sans antialiased min-h-screen flex flex-col">

<header class="border-b border-linen bg-white">
  <div class="max-w-[1520px] mx-auto px-5 sm:px-8 h-[78px] flex items-center justify-between gap-4">
    <a href="index.php" class="shrink-0">
      <img id="logoFull" src="logo/gray-walls-logo-charcoal.svg" alt="Gray Walls" class="h-[46px] w-auto" onerror="this.onerror=null;this.style.display='none';document.getElementById('logoFb').classList.remove('hidden')">
      <span id="logoFb" class="logo-fb hidden">Gray Walls</span>
    </a>
    <a href="products.php" class="text-xs sm:text-sm font-medium text-umber hover:text-charcoal transition-colors inline-flex items-center gap-2">
      <span class="arrow">←</span>
      <span data-ar="العودة للتصاميم">Back to Murals</span>
    </a>
  </div>
</header>

<main class="flex-1 max-w-[1520px] w-full mx-auto px-5 sm:px-8 py-8 sm:py-12 grid lg:grid-cols-12 gap-8 lg:gap-12 items-stretch">

  <section class="auth-panel hidden lg:flex lg:col-span-6 flex-col justify-between p-10 xl:p-14 text-white">
    <img src="https://images.unsplash.com/photo-1618220179428-22790b461013?auto=format&fit=crop&w=1800&q=80" alt="Gray Walls Interior" onerror="this.onerror=null;this.src='assets/wall-art-hires.jpg'">
    <div class="relative z-10">
      <span class="inline-flex items-center gap-2.5 rounded-full bg-white/15 backdrop-blur-md border border-white/20 px-4 py-2 text-xs tracking-[.16em] uppercase text-white">
        <span class="w-2 h-2 rounded-full bg-lightbronze"></span>
        <span data-ar="جراي وولز">GRAY WALLS</span>
      </span>
    </div>
    <div class="relative z-10 max-w-lg">
      <p class="eyebrow !text-lightbronze mb-2.5" data-ar="طباعة مخصصة">MADE TO MEASURE</p>
      <h1 class="font-serif font-medium text-[clamp(40px,4.2vw,60px)] leading-[1.05]" data-ar="مساحة هادئة<br>مطبوعة على مقاسك.">Bespoke murals,<br>crafted to your wall.</h1>
      <p class="mt-5 text-base text-white/85 leading-relaxed" data-ar="احفظ مقاسات جدرانك وعناوين التوصيل واحصل على تسعير فوري ومراجعة تصميم قبل الطباعة.">Save your wall dimensions, delivery address, and get instant quotes with layout proof before print.</p>
    </div>
  </section>

  <section class="lg:col-span-6 flex items-center justify-center py-4 sm:py-6">
    <div class="w-full max-w-[490px]">
      <div class="mb-7">
        <p class="eyebrow" data-ar="حساب جديد">NEW ACCOUNT</p>
        <h2 class="font-serif font-medium text-4xl sm:text-[42px] leading-tight text-charcoal" data-ar="إنشاء حساب جديد">Create your account</h2>
        <p class="text-sm sm:text-base text-umber mt-2" data-ar="أدخل بياناتك لحفظ مقاسات جدرانك وعنوان التوصيل والحصول على تسعير فوري.">Enter your details to save your wall sizes, delivery address, and get instant quotes.</p>
      </div>

      <form id="registerForm" class="space-y-4" novalidate>
        <div>
          <label for="regName" class="block text-xs font-medium uppercase tracking-[.12em] text-umber mb-1.5" data-ar="الاسم الكامل *">Full Name*</label>
          <div class="inp-shell">
            <span class="inp-ico" aria-hidden="true">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21a8 8 0 0 0-16 0"/><circle cx="12" cy="8" r="4"/></svg>
            </span>
            <input id="regName" name="full_name" type="text" class="field-in" placeholder="Amr Khaled" data-ar-ph="الاسم الكامل" required>
          </div>
        </div>

        <div class="grid sm:grid-cols-2 gap-4">
          <div>
            <label for="regEmail" class="block text-xs font-medium uppercase tracking-[.12em] text-umber mb-1.5" data-ar="البريد الإلكتروني *">Email Address*</label>
            <div class="inp-shell">
              <span class="inp-ico" aria-hidden="true">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg>
              </span>
              <input id="regEmail" name="email" type="email" class="field-in" placeholder="you@email.com" dir="ltr" required>
            </div>
          </div>

          <div>
            <label for="regPhone" class="block text-xs font-medium uppercase tracking-[.12em] text-umber mb-1.5" data-ar="رقم الهاتف">Phone</label>
            <div class="inp-shell">
              <span class="inp-ico" aria-hidden="true">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.12.81.37 1.6.72 2.34a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.74.35 1.53.6 2.34.72A2 2 0 0 1 22 16.92z"/></svg>
              </span>
              <input id="regPhone" name="phone" type="tel" class="field-in" placeholder="+20 100 000 0000" data-ar-ph="٠١٠ ٠٠٠٠ ٠٠٠٠" dir="ltr">
            </div>
          </div>
        </div>

        <div class="grid sm:grid-cols-2 gap-4">
          <div>
            <label for="regAddress" class="block text-xs font-medium uppercase tracking-[.12em] text-umber mb-1.5" data-ar="عنوان الشارع">Street Address</label>
            <div class="inp-shell">
              <span class="inp-ico" aria-hidden="true">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-6.2 8-12a8 8 0 1 0-16 0c0 5.8 8 12 8 12z"/><circle cx="12" cy="10" r="3"/></svg>
              </span>
              <input id="regAddress" name="street_address" type="text" class="field-in" placeholder="Street, building, apt." data-ar-ph="الشارع، العقار، الشقة">
            </div>
          </div>

          <div>
            <label for="regCity" class="block text-xs font-medium uppercase tracking-[.12em] text-umber mb-1.5" data-ar="المدينة">City</label>
            <div class="inp-shell">
              <span class="inp-ico" aria-hidden="true">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21h18"/><path d="M5 21V7l7-4 7 4v14"/><path d="M9 10h2M13 10h2M9 14h2M13 14h2"/></svg>
              </span>
              <select id="regCity" name="city" class="field-in">
                <option value="" data-ar="اختر المدينة">Select city</option>
                <?php foreach ($cities as $c): ?>
                  <option value="<?= e($c['val']) ?>" data-ar="<?= e($c['ar']) ?>"><?= e($c['en']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
        </div>

        <div>
          <label for="regPass" class="block text-xs font-medium uppercase tracking-[.12em] text-umber mb-1.5" data-ar="كلمة المرور *">Password*</label>
          <div class="inp-shell">
            <span class="inp-ico" aria-hidden="true">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
            </span>
            <input id="regPass" name="password" type="password" class="field-in pe-eye" placeholder="Min. 8 characters" data-ar-ph="٨ أحرف على الأقل" dir="ltr" required>
            <button type="button" id="togglePassBtn" class="eye-btn" aria-label="Toggle password">
              <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/></svg>
            </button>
          </div>
        </div>

        <div class="pt-1">
          <label class="inline-flex items-center gap-2.5 text-xs text-umber cursor-pointer select-none">
            <input id="regAgree" name="agree_terms" type="checkbox" value="1" checked class="w-4 h-4 accent-[#1E1E1C] rounded">
            <span data-ar="أوافق على شروط الخدمة وسياسة الخصوصية الخاصة بـ Gray Walls.">I agree to Gray Walls' Terms of Service and Privacy Policy.</span>
          </label>
        </div>

        <p id="regMsg" class="text-xs min-h-[1.25rem]" role="status"></p>

        <button id="regSubmitBtn" type="submit" class="cta-dark">
          <span data-ar="إنشاء الحساب">CREATE ACCOUNT</span>
          <span class="arrow">→</span>
        </button>
      </form>

      <div class="mt-6 pt-5 border-t border-linen">
        <span class="block text-[11px] uppercase tracking-[.16em] text-taupe text-center mb-3" data-ar="أو إنشاء الحساب عبر">OR SIGN UP WITH</span>
        <div class="grid grid-cols-2 gap-3">
          <button type="button" class="soc-btn" data-social="Google">
            <svg width="18" height="18" viewBox="0 0 24 24"><path fill="#4285F4" d="M23.5 12.3c0-.8-.1-1.6-.2-2.3H12v4.5h6.5c-.3 1.5-1.1 2.8-2.4 3.6v3h3.9c2.3-2.1 3.5-5.2 3.5-8.8z"/><path fill="#34A853" d="M12 24c3.2 0 6-1.1 8-2.9l-3.9-3c-1.1.7-2.5 1.2-4.1 1.2-3.1 0-5.8-2.1-6.7-5H1.3v3.1C3.3 21.3 7.3 24 12 24z"/><path fill="#FBBC05" d="M5.3 14.3c-.2-.7-.4-1.5-.4-2.3s.1-1.6.4-2.3V6.6H1.3C.5 8.2 0 10 0 12s.5 3.8 1.3 5.4l4-3.1z"/><path fill="#EA4335" d="M12 4.8c1.8 0 3.3.6 4.6 1.8l3.4-3.4C18 1.2 15.2 0 12 0 7.3 0 3.3 2.7 1.3 6.6l4 3.1c.9-2.9 3.6-4.9 6.7-4.9z"/></svg>
            <span>Google</span>
          </button>
          <button type="button" class="soc-btn" data-social="Apple">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M16.365 1.43c0 1.14-.493 2.27-1.177 3.08-.744.9-1.99 1.57-2.987 1.57-.12 0-.23-.02-.3-.03-.01-.06-.04-.22-.04-.39 0-1.15.572-2.27 1.206-2.98.804-.94 2.142-1.64 3.248-1.68.03.13.05.28.05.43zm4.565 15.71c-.03.07-.463 1.58-1.518 3.12-.945 1.34-1.94 2.71-3.43 2.71-1.517 0-1.9-.88-3.63-.88-1.698 0-2.302.91-3.67.91-1.377 0-2.332-1.26-3.428-2.8-1.287-1.82-2.323-4.63-2.323-7.28 0-4.28 2.797-6.55 5.552-6.55 1.448 0 2.675.95 3.6.95.865 0 2.222-1.01 3.902-1.01.613 0 2.886.06 4.374 2.19-.13.09-2.383 1.37-2.383 4.19 0 3.26 2.854 4.42 2.955 4.45z"/></svg>
            <span>Apple</span>
          </button>
        </div>
      </div>

      <div class="mt-6 text-center text-sm text-umber">
        <span data-ar="لديك حساب بالفعل؟">Already have an account?</span>
        <a href="login.php" class="font-medium text-charcoal underline underline-offset-4 hover:text-bronze transition-colors ms-1" data-ar="تسجيل الدخول">Sign In</a>
      </div>
    </div>
  </section>

</main>

<script>
(function(){
var $=function(s,c){return(c||document).querySelector(s)};
var $$=function(s,c){return Array.prototype.slice.call((c||document).querySelectorAll(s))};

var lang='en';
$$('[data-ar]').forEach(function(el){el.setAttribute('data-en',el.innerHTML)});
$$('[data-ar-ph]').forEach(function(el){el.setAttribute('data-en-ph',el.getAttribute('placeholder'))});

$('#togglePassBtn').addEventListener('click',function(){
  var inp=$('#regPass');
  if(inp)inp.type=inp.type==='password'?'text':'password';
});

function setMsg(ok,txt){
  var m=$('#regMsg');
  m.textContent=txt;
  m.className='text-xs min-h-[1.25rem] '+(ok?'text-bronze font-medium':'text-[#B3261E]');
}

$$('[data-social]').forEach(function(btn){
  btn.addEventListener('click',function(){
    var provider=btn.getAttribute('data-social');
    setMsg(false,lang==='ar'?'الربط المباشر مع '+provider+' قيد الإعداد، استخدم البريد وكلمة المرور.':'Direct '+provider+' sign-up is being configured; please use email & password.');
  });
});

$('#registerForm').addEventListener('submit',function(e){
  e.preventDefault();
  var ar=lang==='ar';
  var nameVal=$('#regName').value.trim();
  var emailVal=$('#regEmail').value.trim();
  var passVal=$('#regPass').value;
  var agreed=$('#regAgree').checked;

  if(!nameVal||!emailVal||!passVal){
    setMsg(false,ar?'يرجى إدخال الاسم الكامل والبريد الإلكتروني وكلمة المرور.':'Please enter your full name, email address, and password.');
    return;
  }
  if(!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailVal)){
    setMsg(false,ar?'يرجى إدخال بريد إلكتروني صحيح.':'Please enter a valid email address.');
    return;
  }
  if(passVal.length<8){
    setMsg(false,ar?'كلمة المرور يجب ألا تقل عن ٨ أحرف.':'Password must be at least 8 characters.');
    return;
  }
  if(!agreed){
    setMsg(false,ar?'يجب الموافقة على الشروط والأحكام وسياسة الخصوصية.':'Please agree to the Terms of Service and Privacy Policy.');
    return;
  }

  var btn=$('#regSubmitBtn');
  btn.disabled=true;
  setMsg(true,'');

  var fd=new FormData(e.target);
  fd.append('action','register');

  fetch(window.location.href,{method:'POST',body:fd})
    .then(function(r){return r.json()})
    .then(function(d){
      if(!d||!d.ok){
        btn.disabled=false;
        var errEn='Could not create account.';
        var errAr='تعذر إنشاء الحساب.';
        if(d&&d.error==='email_exists'){
          errEn='This email address is already registered.';
          errAr='هذا البريد الإلكتروني مسجّل بالفعل.';
        }else if(d&&d.error==='weak_password'){
          errEn='Password must be at least 8 characters.';
          errAr='كلمة المرور يجب ألا تقل عن ٨ أحرف.';
        }
        setMsg(false,ar?errAr:errEn);
        return;
      }
      setMsg(true,ar?'تم إنشاء الحساب بنجاح، جاري التحويل...':'Account created successfully. Redirecting...');
      setTimeout(function(){window.location.href=d.redirect||'products.php';},500);
    })
    .catch(function(){
      btn.disabled=false;
      setMsg(false,ar?'حدث خطأ في الاتصال بالخادم.':'Network error. Please try again.');
    });
});

function setLang(l){
  lang=l;var ar=l==='ar';
  document.documentElement.lang=l;document.documentElement.dir=ar?'rtl':'ltr';
  $$('[data-ar]').forEach(function(el){el.innerHTML=el.getAttribute(ar?'data-ar':'data-en')});
  $$('[data-ar-ph]').forEach(function(el){el.setAttribute('placeholder',el.getAttribute(ar?'data-ar-ph':'data-en-ph'))});
}

var saved=null;try{saved=localStorage.getItem('gw-lang')}catch(e){}
if(saved==='ar')setLang('ar');
})();
</script>
</body>
</html>