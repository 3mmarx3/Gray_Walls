<?php
declare(strict_types=1);

if (!defined('GW_FOOTER_RENDERED')) {
    define('GW_FOOTER_RENDERED', true);
} else {
    return;
}

require_once __DIR__ . '/bootstrap.php';

$gwNavScript = basename((string)($_SERVER['SCRIPT_NAME'] ?? 'index.php'));
$gwIsHome = ($gwNavScript === 'index.php' && strpos((string)($_SERVER['SCRIPT_NAME'] ?? ''), '/pages/') === false);
$gwHomePrefix = $gwIsHome ? '' : gwUrl('index.php');

$gwSet = gwGetSiteSettings($pdo);
$gwContactEmail = $gwSet['contact_email'] ?? 'hello@graywalls.com';
$gwContactPhone = $gwSet['contact_phone'] ?? '+20 100 000 0000';
$gwWhatsappNum = preg_replace('/[^0-9]/', '', (string)($gwSet['whatsapp_number'] ?? '201000000000'));
$gwHoursEn = $gwSet['business_hours_en'] ?? 'Cairo · Daily 10am – 8pm';
$gwHoursAr = $gwSet['business_hours_ar'] ?? 'القاهرة · كل يوم ١٠ص – ٨م';
$gwInsta = $gwSet['instagram_url'] ?? 'https://instagram.com/graywalls';
$gwFb = $gwSet['facebook_url'] ?? '#';
$gwTiktok = $gwSet['tiktok_url'] ?? '#';
?>
<style id="gwGlobalFootStyles">
.fphoto{position:relative;min-height:460px;overflow:hidden;background:#222}
.fphoto>img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}
.fphoto:before{content:"";position:absolute;inset:0;z-index:1;background:linear-gradient(180deg,rgba(34,34,34,.35),rgba(34,34,34,.88))}
.fphoto>div{position:relative;z-index:2}
.fphoto .field{background:rgba(244,240,233,.12);border-color:rgba(244,240,233,.4);display:block;width:100%;border-width:1px;border-style:solid;padding:14px 16px;font-size:15px;color:#F4F0E9;border-radius:2px;transition:border-color .2s}
.fphoto .field::placeholder{color:#B7B2A6}
.fphoto .field:focus{outline:none;border-color:#C19A6B}
.foot-h{display:block;color:#F4F0E9;font-weight:500;margin-bottom:16px;font-size:12px;letter-spacing:.16em;text-transform:uppercase}
.foot-a{display:block;padding:5px 0;transition:color .2s,padding .2s}
.foot-a:hover{color:#F4F0E9;padding-inline-start:4px}
.soc{width:42px;height:42px;border:1px solid #4a4640;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;color:#DCD6CB;transition:all .2s}
.soc:hover{background:#C19A6B;border-color:#C19A6B;color:#222}
.soc svg{width:18px;height:18px}
.top{width:44px;height:44px;border:1px solid #4a4640;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;color:#DCD6CB;transition:all .2s}
.top:hover{background:#C19A6B;border-color:#C19A6B;color:#222;transform:translateY(-3px)}
.fab{width:54px;height:54px;border-radius:50%;display:flex;align-items:center;justify-content:center;transition:transform .3s}
.fab:hover{transform:scale(1.08)}
.fab svg{width:24px;height:24px}
#floatCta.show{opacity:1;pointer-events:auto;transform:none}
</style>

<footer id="contact" class="bg-[#222222] text-[#B7B2A6]">
  <div class="grid lg:grid-cols-2">
    <div class="fphoto flex items-end p-8 sm:p-12 text-[#F4F0E9]">
      <img src="<?= e(gwImgUrl('1616486338812-3dadae4b4ace', 1400)) ?>" loading="lazy" alt="Gray Walls Interior">
      <div class="w-full max-w-lg">
        <h2 class="font-serif font-medium text-[clamp(30px,4vw,48px)] leading-[1.1]" data-ar="خلينا نبدأ جدارك الجاي">Let's begin your next wall</h2>
        <p class="mt-3 text-[#DCD6CB]" data-ar="سيب إيميلك ونبعتلك مجموعاتنا الجديدة وأفكار للتصميم. من غير إزعاج.">Leave your email for new collections and design ideas. Never noisy.</p>
        <form id="newsForm" class="mt-6 flex flex-col sm:flex-row gap-3" novalidate>
          <label for="gwFootEmail" class="sr-only">Email</label>
          <input id="gwFootEmail" type="email" placeholder="you@email.com" data-ar-ph="إيميلك" class="field flex-1" dir="ltr">
          <button type="submit" class="bg-[#F4F0E9] text-[#222222] text-[12px] tracking-[.16em] uppercase font-medium px-7 py-4 rounded-sm hover:bg-[#C19A6B] transition-colors cursor-pointer" data-ar="اشترك">Subscribe</button>
        </form>
        <p id="newsMsg" class="mt-3 text-sm text-[#C19A6B] min-h-[1.25rem]" role="status"></p>
      </div>
    </div>
    <div class="px-8 sm:px-12 py-12 flex flex-col justify-between gap-10 text-sm">
      <div class="grid gap-5">
        <div class="flex items-center gap-4"><svg class="w-7 h-7 text-[#C19A6B] shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4"><path d="M3 7h11v9H3zM14 10h4l3 3v3h-7z"/><circle cx="7" cy="17.5" r="1.5"/><circle cx="17" cy="17.5" r="1.5"/></svg><div><b class="block text-[#F4F0E9] font-medium" data-ar="توصيل لكل مصر">Delivery across Egypt</b><span data-ar="لحد باب البيت">Right to your door</span></div></div>
        <div class="flex items-center gap-4"><svg class="w-7 h-7 text-[#C19A6B] shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4"><path d="M3 17L17 3l4 4L7 21z"/></svg><div><b class="block text-[#F4F0E9] font-medium" data-ar="مطبوع على مقاسك">Made to measure</b><span data-ar="بالسنتيمتر">To the centimetre</span></div></div>
        <div class="flex items-center gap-4"><svg class="w-7 h-7 text-[#C19A6B] shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4"><path d="M4 5h16v11H9l-5 4z"/></svg><div><b class="block text-[#F4F0E9] font-medium" data-ar="دعم على الواتساب">WhatsApp support</b><span data-ar="نرد عليك بسرعة">We reply fast</span></div></div>
      </div>
      <div class="grid grid-cols-2 sm:grid-cols-3 gap-8 pt-8 border-t border-[#2B2A28]">
        <div>
          <b class="foot-h" data-ar="تسوّق">Shop</b>
          <a class="foot-a" href="<?= e(gwUrl('pages/categories.php')) ?>" data-ar="المجموعات">Collections</a>
          <a class="foot-a" href="<?= e(gwUrl('pages/products.php')) ?>" data-ar="المنتجات">Products</a>
          <a class="foot-a" href="<?= e($gwHomePrefix . '#materials') ?>" data-ar="الخامات">Materials</a>
          <a class="foot-a" href="<?= e($gwHomePrefix . '#calculator') ?>" data-ar="حاسبة السعر">Calculator</a>
          <a class="foot-a" href="<?= e(gwUrl('pages/customize.php')) ?>" data-ar="صمّم جدارك">Custom Design</a>
        </div>
        <div>
          <b class="foot-h" data-ar="الشركة">Company</b>
          <a class="foot-a" href="<?= e(gwUrl('pages/about.php')) ?>" data-ar="عن جراي وولز">About Us</a>
          <a class="foot-a" href="<?= e($gwHomePrefix . '#projects') ?>" data-ar="أعمالنا">Projects</a>
          <a class="foot-a" href="<?= e(gwUrl('pages/contact.php')) ?>" data-ar="تواصل معنا">Contact Us</a>
          <a class="foot-a" href="<?= e(gwUrl('auth/profile.php')) ?>" data-ar="حسابي">My Profile</a>
        </div>
        <div class="col-span-2 sm:col-span-1">
          <b class="foot-h" data-ar="تواصل معنا">Contact</b>
          <a class="foot-a" href="mailto:<?= e($gwContactEmail) ?>" dir="ltr" style="text-align:start"><?= e($gwContactEmail) ?></a>
          <a class="foot-a" href="tel:<?= e(preg_replace('/\s+/', '', $gwContactPhone)) ?>" dir="ltr" style="text-align:start"><?= e($gwContactPhone) ?></a>
          <span class="foot-a" data-ar="<?= e($gwHoursAr) ?>"><?= e($gwHoursEn) ?></span>
        </div>
      </div>
    </div>
  </div>
  <div class="border-t border-[#2B2A28]">
    <div class="max-w-[1400px] mx-auto px-5 py-5 flex flex-col md:flex-row justify-between items-center gap-4 text-[12px] text-[#878073]">
      <img src="<?= e(gwUrl('logo/gray-walls-logo-cream.svg')) ?>" alt="Gray Walls" class="h-10 w-auto">
      <div class="flex gap-3">
        <?php if (trim((string)$gwInsta) !== '' && trim((string)$gwInsta) !== '#'): ?>
        <a class="soc" href="<?= e($gwInsta) ?>" target="_blank" rel="noopener" aria-label="Instagram"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r=".8" fill="currentColor"/></svg></a>
        <?php endif; ?>
        <?php if (trim((string)$gwFb) !== '' && trim((string)$gwFb) !== '#'): ?>
        <a class="soc" href="<?= e($gwFb) ?>" target="_blank" rel="noopener" aria-label="Facebook"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M14 8V6.5c0-.8.3-1.2 1.3-1.2H17V2h-2.6C11.6 2 10 3.7 10 6.2V8H8v3.3h2V22h4V11.3h2.7L17 8z"/></svg></a>
        <?php endif; ?>
        <?php if (trim((string)$gwTiktok) !== '' && trim((string)$gwTiktok) !== '#'): ?>
        <a class="soc" href="<?= e($gwTiktok) ?>" target="_blank" rel="noopener" aria-label="TikTok"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M16.5 2h-3.2v12.4a2.6 2.6 0 11-2.6-2.6c.3 0 .5 0 .8.1V8.6a5.8 5.8 0 105 5.8V8.2a7 7 0 004 1.3V6.3a4 4 0 01-4-4.3z"/></svg></a>
        <?php endif; ?>
        <?php if ($gwWhatsappNum !== ''): ?>
        <a class="soc" href="https://wa.me/<?= e($gwWhatsappNum) ?>" target="_blank" rel="noopener" aria-label="WhatsApp"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M3 21l1.5-4.5A8.5 8.5 0 1112 20.5a8.5 8.5 0 01-4-1z"/><path d="M9 8.5c0 3.5 3 6.5 6.5 6.5l1-1.5-2-1-1 .7a4 4 0 01-2-2l.7-1-1-2z" fill="currentColor"/></svg></a>
        <?php endif; ?>
      </div>
      <span class="flex items-center gap-5">© <span id="year"><?= date('Y') ?></span> Gray Walls<a href="<?= e(gwUrl('pages/about.php')) ?>" class="hover:text-[#F4F0E9]" data-ar="الخصوصية">Privacy</a><a href="<?= e(gwUrl('pages/contact.php')) ?>" class="hover:text-[#F4F0E9]" data-ar="الشروط">Terms</a><a href="#top" class="top" aria-label="Back to top"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><path d="M12 19V5M5 12l7-7 7 7"/></svg></a></span>
    </div>
  </div>
</footer>

<div id="floatCta" class="fixed bottom-5 end-5 z-40 flex flex-col gap-3 opacity-0 pointer-events-none translate-y-3 transition-all">
  <a href="https://wa.me/<?= e($gwWhatsappNum) ?>" target="_blank" rel="noopener" class="fab bg-[#25D366] text-white" aria-label="WhatsApp"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M3 21l1.5-4.5A8.5 8.5 0 1112 20.5a8.5 8.5 0 01-4-1z"/><path d="M9 8.5c0 3.5 3 6.5 6.5 6.5l1-1.5-2-1-1 .7a4 4 0 01-2-2l.7-1-1-2z" fill="currentColor"/></svg></a>
  <a href="<?= e(gwUrl('pages/customize.php')) ?>" class="fab bg-[#222222] text-[#F4F0E9]" aria-label="Design your wall"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M3 17L17 3l4 4L7 21z"/><path d="M7 13l2 2M10 10l2 2M13 7l2 2"/></svg></a>
</div>

<script>
(function(){
  if (window.__gwGlobalShellBound) return;
  window.__gwGlobalShellBound = true;
  var $=function(s,c){return(c||document).querySelector(s)};
  var $$=function(s,c){return Array.prototype.slice.call((c||document).querySelectorAll(s))};

  var header=$('#header'), inner=$('#headerInner'), logo=$('#logoFull'), floatCta=$('#floatCta'), spb=$('#sp');
  var fullLogo=<?= json_encode(gwUrl('logo/gray-walls-logo-charcoal.svg')) ?>;
  var monoLogo=<?= json_encode(gwUrl('logo/gray-walls-G-charcoal.png')) ?>;
  var isMono=false;
  function onScroll(){
    var y=window.scrollY||0, small=y>80;
    if(inner) inner.classList.toggle('shrunk', small);
    if(header) header.classList.toggle('shrunk', small);
    if(small!==isMono){
      isMono=small;
      if(logo){ logo.src=small?monoLogo:fullLogo; logo.classList.toggle('shrunk-logo', small); }
    }
    if(floatCta) floatCta.classList.toggle('show', y>500);
    if(spb){
      var h=document.documentElement.scrollHeight-window.innerHeight;
      spb.style.transform='scaleX('+(h>0?y/h:0)+')';
    }
  }
  window.addEventListener('scroll', onScroll, {passive:true});
  onScroll();

  var menuBtn=$('#menuBtn'), menu=$('#mobileMenu');
  if(!window.__gwNavbarDrawersBound && menuBtn && menu){
    menuBtn.addEventListener('click', function(){
      var open = menu.classList.toggle('hidden') === false;
      menuBtn.setAttribute('aria-expanded', String(open));
    });
    $$('a', menu).forEach(function(a){ a.addEventListener('click', function(){ menu.classList.add('hidden'); menuBtn.setAttribute('aria-expanded','false'); }); });
  }

  var sr=$('#search'), si=$('#searchIn'), sb=$('#searchBtn'), sx=$('#searchX');
  if (!window.__gwNavbarDrawersBound) {
    function openS(){ if(!sr)return; sr.classList.add('open'); setTimeout(function(){ if(si)si.focus(); }, 50); }
    function closeS(){ if(!sr)return; sr.classList.remove('open'); }
    if(sb) sb.addEventListener('click', openS);
    if(sx) sx.addEventListener('click', closeS);
    if(sr) sr.addEventListener('click', function(e){ if(e.target===sr) closeS(); });
    document.addEventListener('keydown', function(e){ if(e.key==='Escape') closeS(); });
    var cartBtn=$('#cartBtn');
    if(cartBtn){
      cartBtn.addEventListener('click', function(){ location.href = <?= json_encode(gwUrl('pages/cart.php')) ?>; });
    }
  }
  if(si) si.addEventListener('keydown', function(e){
    if(e.key==='Enter'){
      e.preventDefault();
      var q=si.value.trim();
      var base=<?= json_encode(gwUrl('pages/search.php')) ?>;
      location.href = q ? (base + '?q=' + encodeURIComponent(q)) : base;
    }
  });

  function fb(im){
    var sp=document.createElement('span'); sp.className='logo-fb'; sp.textContent='Gray Walls';
    if(im.closest('footer')) sp.style.color='#F4F0E9';
    im.replaceWith(sp);
  }
  $$('img[src*="gray-walls-logo"]').forEach(function(im){
    im.addEventListener('error', function(){ if(im.id==='logoFull'){ logo=null; isMono=true; } fb(im); });
    if(im.complete && im.naturalWidth===0){ if(im.id==='logoFull') logo=null; fb(im); }
  });

  var langBtn=$('#langBtn');
  if(langBtn && !window.__gwHomeHandlesLang){
    var lang='en';
    $$('[data-ar]').forEach(function(el){ if(!el.hasAttribute('data-en')) el.setAttribute('data-en', el.innerHTML); });
    $$('[data-ar-ph]').forEach(function(el){ if(!el.hasAttribute('data-en-ph')) el.setAttribute('data-en-ph', el.getAttribute('placeholder') || ''); });
    function setL(l){
      lang=l; var ar=(l==='ar');
      document.documentElement.lang=l; document.documentElement.dir=ar?'rtl':'ltr';
      $$('[data-ar]').forEach(function(el){ el.innerHTML=el.getAttribute(ar?'data-ar':'data-en'); });
      $$('[data-ar-ph]').forEach(function(el){ el.setAttribute('placeholder', el.getAttribute(ar?'data-ar-ph':'data-en-ph')||''); });
      try{ localStorage.setItem('gw-lang', l); }catch(e){}
    }
    langBtn.addEventListener('click', function(){ setL(lang==='en'?'ar':'en'); });
    try{ if(localStorage.getItem('gw-lang')==='ar') setL('ar'); }catch(e){}
  }

  var nf=$('#newsForm');
  if(nf && !nf.dataset.gwBound){
    nf.dataset.gwBound='1';
    nf.addEventListener('submit', function(e){
      e.preventDefault();
      var inp=$('#gwFootEmail')||$('#email'), m=$('#newsMsg'), v=(inp?inp.value:'').trim();
      var ar=document.documentElement.lang==='ar';
      if(!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)){ if(m) m.textContent=ar?'اكتب إيميل صحيح.':'Please enter a valid email.'; return; }
      var fd=new FormData(); fd.append('action','subscribe_newsletter'); fd.append('email',v);
      fetch(<?= json_encode(gwUrl('index.php')) ?>, {method:'POST', body:fd})
        .then(function(r){ return r.json(); })
        .then(function(d){
          if(d && d.ok){
            if(m) m.textContent=ar?'شكرًا. تم الاشتراك.':'Thank you. You are subscribed.';
            nf.reset();
            if(typeof window.gwTrack==='function'){ window.gwTrack('form_submit', {form_name:'newsletter'}); }
          } else if(m){
            m.textContent=ar?'اكتب إيميل صحيح.':'Please enter a valid email.';
          }
        }).catch(function(){});
    });
  }

  // Centralized Wishlist Toggle, Multi-Card Sync, Counter & Toast
  if (!window.__gwWishlistBound) {
    window.__gwWishlistBound = true;
    var toastTimer = null;
    window.gwShowToast = function(msg, isError) {
      var el = document.getElementById('gwGlobalToast');
      if (!el) {
        el = document.createElement('div');
        el.id = 'gwGlobalToast';
        el.setAttribute('role', 'status');
        el.style.cssText = 'position:fixed;bottom:24px;inset-inline-start:24px;z-index:120;padding:12px 18px;font-size:13px;font-weight:600;border-radius:4px;box-shadow:0 12px 32px rgba(0,0,0,.22);transition:opacity .25s,transform .25s;max-width:320px';
        document.body.appendChild(el);
      }
      el.style.background = isError ? '#991B1B' : '#222222';
      el.style.color = '#F4F0E9';
      el.textContent = msg;
      el.style.opacity = '1';
      el.style.transform = 'translateY(0)';
      clearTimeout(toastTimer);
      toastTimer = setTimeout(function(){ el.style.opacity = '0'; el.style.transform = 'translateY(8px)'; }, 2800);
    };

    function syncWishUI(pid, saved, count) {
      var ids = Array.isArray(window.__GW_WISHLIST_IDS) ? window.__GW_WISHLIST_IDS : [];
      var idx = ids.indexOf(pid);
      if (saved && idx === -1) ids.push(pid);
      if (!saved && idx !== -1) ids.splice(idx, 1);
      window.__GW_WISHLIST_IDS = ids;

      document.querySelectorAll('[data-wish-id="' + pid + '"]').forEach(function(b){
        b.classList.toggle('is-saved', !!saved);
        b.setAttribute('aria-pressed', saved ? 'true' : 'false');
        b.setAttribute('aria-label', saved ? 'Remove from wishlist' : 'Add to wishlist');
      });

      var cntEl = document.getElementById('wishCnt');
      if (cntEl && typeof count === 'number') {
        cntEl.textContent = String(count);
        cntEl.classList.toggle('hidden', count <= 0);
      }
    }

    document.addEventListener('click', function(e){
      var btn = e.target && e.target.closest ? e.target.closest('[data-wish-id]') : null;
      if (!btn) return;
      e.preventDefault();
      e.stopPropagation();
      if (btn.dataset.loading === '1') return;

      var pid = Number(btn.getAttribute('data-wish-id')) || 0;
      if (!pid) return;

      var ar = document.documentElement.lang === 'ar';
      var wasSaved = btn.classList.contains('is-saved');
      btn.dataset.loading = '1';
      btn.classList.add('is-loading');

      fetch(window.__GW_WISHLIST_API || <?= json_encode(gwUrl('api/wishlist.php')) ?>, {
        method: 'POST',
        headers: {'Content-Type': 'application/json', 'X-CSRF-Token': window.__GW_WISHLIST_CSRF || ''},
        body: JSON.stringify({
          action: 'toggle',
          product_id: pid,
          csrf_token: window.__GW_WISHLIST_CSRF || '',
          next: location.pathname + location.search
        })
      })
      .then(function(r){ return r.json().then(function(d){ return {status:r.status, data:d}; }); })
      .then(function(res){
        btn.dataset.loading = '0';
        btn.classList.remove('is-loading');
        var d = res.data || {};
        if (res.status === 401 || d.auth_required) {
          window.gwShowToast(ar ? 'يرجى تسجيل الدخول لحفظ المفضلة' : 'Please sign in to save items to your wishlist.', false);
          setTimeout(function(){ if (d.login_url) location.href = d.login_url; }, 650);
          return;
        }
        if (d.ok) {
          syncWishUI(pid, !!d.saved, Number(d.count || 0));
          window.gwShowToast(
            d.saved
              ? (ar ? 'تمت الإضافة إلى المفضلة' : 'Added to your wishlist')
              : (ar ? 'تمت الإزالة من المفضلة' : 'Removed from your wishlist'),
            false
          );
          if (typeof window.gwTrack === 'function') {
            window.gwTrack(d.saved ? 'add_to_wishlist' : 'remove_from_wishlist', {
              item_id: pid,
              item_name: d.product_name || '',
              value: d.product_price || 0,
              currency: 'EGP'
            });
          }
          document.dispatchEvent(new CustomEvent('gw:wishlistchange', {detail: {product_id: pid, saved: !!d.saved, count: Number(d.count || 0)}}));
        } else {
          syncWishUI(pid, wasSaved);
          window.gwShowToast(ar ? 'تعذر تحديث المفضلة' : 'Could not update wishlist.', true);
        }
      })
      .catch(function(){
        btn.dataset.loading = '0';
        btn.classList.remove('is-loading');
        syncWishUI(pid, wasSaved);
        window.gwShowToast(ar ? 'حدث خطأ في الاتصال' : 'Network error updating wishlist.', true);
      });
    });
  }
})();
</script>
