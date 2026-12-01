<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/bootstrap.php';

header('Cache-Control: no-store, no-cache, must-revalidate, private');
header('Pragma: no-cache');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
    header('Content-Type: application/json; charset=utf-8');

    $postedCsrf = (string)($_POST['csrf_token'] ?? '');
    if (!gwVerifyCsrf($postedCsrf)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'invalid_csrf'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $loginInput = trim((string)($_POST['login'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($loginInput === '' || $password === '') {
        echo json_encode(['ok' => false, 'error' => 'empty'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $rateKey = 'cust_login_' . hash('sha256', (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0') . '|' . strtolower($loginInput));
    if (!gwRateLimit($rateKey, 10, 900)) {
        http_response_code(429);
        echo json_encode(['ok' => false, 'error' => 'rate_limited'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $stmt = $pdo->prepare('
        SELECT id, full_name, email, phone, password_hash, role, is_active
        FROM users
        WHERE (LOWER(email) = LOWER(?) OR phone = ?)
        LIMIT 1
    ');
    $stmt->execute([$loginInput, $loginInput]);
    $user = $stmt->fetch();

    if (!$user || empty($user['is_active']) || !password_verify($password, (string)$user['password_hash'])) {
        echo json_encode(['ok' => false, 'error' => 'invalid'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    session_regenerate_id(true);
    $_SESSION['gw_user'] = [
        'id' => (int)$user['id'],
        'full_name' => (string)$user['full_name'],
        'email' => (string)$user['email'],
        'role' => (string)$user['role'],
    ];

    $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([(int)$user['id']]);

    $nextRaw = trim((string)($_POST['next'] ?? ($_GET['next'] ?? '')));
    $safeNext = ($nextRaw !== '' && strpos($nextRaw, '://') === false && strpos($nextRaw, '//') !== 0 && strpos($nextRaw, "\n") === false) ? $nextRaw : '';
    $redirect = (($user['role'] ?? '') === 'admin') ? '../admin/index.php' : ($safeNext !== '' ? $safeNext : 'profile.php');
    echo json_encode([
        'ok' => true,
        'redirect' => $redirect,
        'user_name' => (string)$user['full_name'],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if (!empty($_SESSION['gw_user'])) {
    $dest = (($_SESSION['gw_user']['role'] ?? '') === 'admin') ? '../admin/index.php' : 'profile.php';
    header('Location: ' . $dest);
    exit;
}
?>
<!doctype html>
<html lang="en" dir="ltr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Sign In — Gray Walls</title>
<meta name="description" content="Sign in to your Gray Walls account.">
<link rel="icon" href="../logo/gray-walls-G-charcoal.png">
<script src="https://cdn.tailwindcss.com"></script>
<script>
tailwind.config={theme:{extend:{colors:{charcoal:'#1E1E1C',umber:'#6A5F4E',taupe:'#8A8479',greige:'#B7B2A6',linen:'#E8E5DF',cream:'#F7F5F0',bronze:'#765338',lightbronze:'#C19A6B',ink:'#2B2A28'},fontFamily:{serif:['TM Serif','Georgia','serif'],sans:['TM Sans','Helvetica Neue','Arial','sans-serif']},letterSpacing:{label:'.2em'}}}}
</script>
<style>
@font-face{font-family:'TM Serif';src:url('../fonts/thmanyahserifdisplay-Regular.woff2') format('woff2');font-weight:400;font-display:swap}
@font-face{font-family:'TM Serif';src:url('../fonts/thmanyahserifdisplay-Medium.woff2') format('woff2');font-weight:500;font-display:swap}
@font-face{font-family:'TM Serif';src:url('../fonts/thmanyahserifdisplay-Bold.woff2') format('woff2');font-weight:700;font-display:swap}
@font-face{font-family:'TM Sans';src:url('../fonts/thmanyahsans-Regular.woff2') format('woff2');font-weight:400;font-display:swap}
@font-face{font-family:'TM Sans';src:url('../fonts/thmanyahsans-Medium.woff2') format('woff2');font-weight:500;font-display:swap}
@font-face{font-family:'TM Sans';src:url('../fonts/thmanyahsans-Bold.woff2') format('woff2');font-weight:700;font-display:swap}
html,body{overflow-x:clip;max-width:100%;background:#FFFFFF}
body{line-height:1.7;color:#1E1E1C}
[dir="rtl"] body{line-height:1.9}
[dir="rtl"] [class*="tracking-"],[dir="rtl"] .eyebrow{letter-spacing:0!important;text-transform:none!important}
[dir="rtl"] .arrow{display:inline-block;transform:scaleX(-1)}
:focus-visible{outline:2px solid #765338;outline-offset:3px}
img{display:block;max-width:100%}
.eyebrow{font-size:12px;letter-spacing:.24em;text-transform:uppercase;color:#765338;margin-bottom:10px;font-weight:500}
.logo-fb{font-family:'TM Serif',Georgia,serif;font-size:28px;line-height:1;white-space:nowrap;color:#1E1E1C}
.auth-panel{position:relative;overflow:hidden;background:#1E1E1C;border-radius:18px;min-height:680px}
.auth-panel>img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}
.auth-panel:before{content:"";position:absolute;inset:0;z-index:1;background:linear-gradient(180deg,rgba(24,23,21,.16) 0%,rgba(24,23,21,.42) 52%,rgba(24,23,21,.88) 100%)}
.inp-shell{position:relative;display:flex;align-items:center}
.inp-ico{position:absolute;inset-inline-start:18px;color:#8A8479;pointer-events:none;transition:color .2s;display:inline-flex;align-items:center;justify-content:center}
.field-in{display:block;width:100%;height:58px;background:#FFFFFF;border:1.5px solid #DFDBD2;border-radius:12px;padding-inline-start:50px;padding-inline-end:18px;font-size:15px;color:#1E1E1C;transition:border-color .2s,box-shadow .2s}
.field-in::placeholder{color:#8A8479}
.field-in:focus{outline:none;border-color:#1E1E1C;box-shadow:0 0 0 3px rgba(30,30,28,.07)}
.inp-shell:focus-within .inp-ico{color:#1E1E1C}
.field-in.pe-eye{padding-inline-end:52px}
.eye-btn{position:absolute;inset-inline-end:12px;width:38px;height:38px;display:inline-flex;align-items:center;justify-content:center;color:#6A5F4E;border-radius:8px;transition:color .2s,background .2s;cursor:pointer}
.eye-btn:hover{color:#1E1E1C;background:#F7F5F0}
.cta-dark{width:100%;height:58px;display:inline-flex;align-items:center;justify-content:center;gap:10px;background:#1E1E1C;color:#FFFFFF;font-size:13px;letter-spacing:.16em;text-transform:uppercase;font-weight:500;border-radius:12px;transition:background .22s;cursor:pointer}
.cta-dark:hover{background:#765338}
.cta-dark:disabled{opacity:.55;cursor:not-allowed}
[dir="rtl"] .cta-dark{letter-spacing:0;text-transform:none}
</style>
<?php require_once __DIR__ . "/../includes/tracking/Tracking.php"; GrayWallsTracking::init($pdo); echo GrayWallsTracking::renderHeadScripts("../"); ?>
</head>
<body class="bg-white text-charcoal font-sans antialiased min-h-screen flex flex-col">

<?php echo GrayWallsTracking::renderBodyNoScript(); require __DIR__ . "/../includes/navbar.php"; ?>

<main class="flex-1 max-w-[1520px] w-full mx-auto px-5 sm:px-8 py-8 sm:py-12 grid lg:grid-cols-12 gap-10 xl:gap-16 items-stretch">

  <section class="auth-panel hidden lg:flex lg:col-span-7 flex-col justify-between p-12 xl:p-16 text-white">
    <img src="https://images.unsplash.com/photo-1618220179428-22790b461013?auto=format&fit=crop&w=1800&q=80" alt="Gray Walls Interior" onerror="this.onerror=null;this.src='../assets/wall-art-hires.jpg'">
    <div class="relative z-10">
      <span class="inline-flex items-center gap-2.5 rounded-full bg-white/15 backdrop-blur-md border border-white/20 px-4 py-2 text-xs tracking-[.16em] uppercase text-white">
        <span class="w-2 h-2 rounded-full bg-lightbronze"></span>
        <span data-ar="جراي وولز">GRAY WALLS</span>
      </span>
    </div>
    <div class="relative z-10 max-w-xl">
      <p class="eyebrow !text-lightbronze mb-2.5" data-ar="طباعة مخصصة">MADE TO MEASURE</p>
      <h1 class="font-serif font-medium text-[clamp(42px,4.4vw,64px)] leading-[1.05]" data-ar="مساحة هادئة<br>مطبوعة على مقاسك.">Bespoke murals,<br>crafted to your wall.</h1>
      <p class="mt-5 text-base text-white/85 leading-relaxed max-w-lg" data-ar="دخول آمن لمتابعة طلبات الطباعة المخصصة وبروفات التصميم والديبوزيت.">Access your account to manage custom wall orders, deposit receipts, and layout proofs.</p>
    </div>
  </section>

  <section class="lg:col-span-5 flex items-center justify-center py-4 sm:py-8">
    <div class="w-full max-w-[460px]">
      <div class="mb-8">
        <p class="eyebrow" data-ar="تسجيل الدخول">SIGN IN</p>
        <h2 class="font-serif font-medium text-4xl sm:text-[42px] leading-tight text-charcoal" data-ar="أهلاً بك من جديد">Welcome back</h2>
        <p class="text-sm sm:text-base text-umber mt-2" data-ar="أدخل بيانات الحساب للمتابعة.">Enter your account credentials to continue.</p>
      </div>

      <form id="loginForm" class="space-y-5" novalidate>
        <div>
          <label for="loginInput" class="block text-xs font-medium uppercase tracking-[.12em] text-umber mb-2" data-ar="البريد الإلكتروني أو رقم الهاتف">Email or Phone</label>
          <div class="inp-shell">
            <span class="inp-ico" aria-hidden="true">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21a8 8 0 0 0-16 0"/><circle cx="12" cy="8" r="4"/></svg>
            </span>
            <input id="loginInput" name="login" type="text" class="field-in" placeholder="you@email.com or +20 100 000 0000" data-ar-ph="البريد الإلكتروني أو رقم الهاتف" dir="ltr" required>
          </div>
        </div>

        <div>
          <label for="loginPass" class="block text-xs font-medium uppercase tracking-[.12em] text-umber mb-2" data-ar="كلمة المرور">Password</label>
          <div class="inp-shell">
            <span class="inp-ico" aria-hidden="true">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
            </span>
            <input id="loginPass" name="password" type="password" class="field-in pe-eye" placeholder="••••••••" dir="ltr" required>
            <button type="button" id="togglePassBtn" class="eye-btn" aria-label="Toggle password">
              <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/><circle cx="12" cy="12" r="3"/></svg>
            </button>
          </div>
        </div>

        <p id="loginMsg" class="text-xs min-h-[1.25rem]" role="status"></p>

        <button id="loginSubmitBtn" type="submit" class="cta-dark">
          <span data-ar="تسجيل الدخول">Sign In</span>
          <span class="arrow">→</span>
        </button>
      </form>

      <div class="mt-7 pt-6 border-t border-linen text-center text-sm text-umber">
        <span data-ar="ليس لديك حساب بعد؟">Don't have an account yet?</span>
        <a href="register.php" class="font-medium text-charcoal underline underline-offset-4 hover:text-bronze transition-colors ms-1" data-ar="إنشاء حساب جديد">Create an account</a>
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
  var inp=$('#loginPass');
  if(inp)inp.type=inp.type==='password'?'text':'password';
});

function setMsg(ok,txt){
  var m=$('#loginMsg');
  m.textContent=txt;
  m.className='text-xs min-h-[1.25rem] '+(ok?'text-bronze font-medium':'text-[#B3261E]');
}

$('#loginForm').addEventListener('submit',function(e){
  e.preventDefault();
  var ar=lang==='ar';
  var loginVal=$('#loginInput').value.trim();
  var passVal=$('#loginPass').value;

  if(!loginVal||!passVal){
    setMsg(false,ar?'يرجى إدخال البريد الإلكتروني أو الهاتف وكلمة المرور.':'Please enter your email/phone and password.');
    return;
  }

  var btn=$('#loginSubmitBtn');
  btn.disabled=true;
  setMsg(true,'');

  var fd=new FormData();
  fd.append('action','login');
  fd.append('csrf_token',<?= json_encode(gwCsrfToken()) ?>);
  fd.append('login',loginVal);
  fd.append('password',passVal);
  var nextParam=new URLSearchParams(window.location.search).get('next');
  if(nextParam)fd.append('next',nextParam);

  fetch(window.location.href,{method:'POST',body:fd})
    .then(function(r){return r.json()})
    .then(function(d){
      if(!d||!d.ok){
        btn.disabled=false;
        setMsg(false,ar?'بيانات الدخول غير صحيحة.':'Invalid credentials.');
        return;
      }
      setMsg(true,ar?'تم تسجيل الدخول بنجاح، جاري التحويل...':'Signed in successfully. Redirecting...');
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
<?php require __DIR__ . "/../includes/footer.php"; ?>
</body>
</html>