<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$csrfToken = gwCsrfToken();
$settings = gwGetSiteSettings($pdo);
$contactEmail = trim((string)($settings['contact_email'] ?? 'hello@graywalls.com'));
$contactPhone = trim((string)($settings['contact_phone'] ?? '+20 100 000 0000'));
$whatsappNum = preg_replace('/[^0-9]/', '', (string)($settings['whatsapp_number'] ?? '201000000000'));
$hoursEn = trim((string)($settings['business_hours_en'] ?? 'Cairo · Daily 10am – 8pm'));
$hoursAr = trim((string)($settings['business_hours_ar'] ?? 'القاهرة · كل يوم ١٠ص – ٨م'));
$instaUrl = trim((string)($settings['instagram_url'] ?? ''));
$fbUrl = trim((string)($settings['facebook_url'] ?? ''));
$tiktokUrl = trim((string)($settings['tiktok_url'] ?? ''));

$studioVisualSrc = '';
try {
    $heroRow = $pdo->query("SELECT img_src FROM home_hero WHERE is_active = 1 AND TRIM(COALESCE(img_src, '')) <> '' ORDER BY id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    if ($heroRow && !empty($heroRow['img_src'])) {
        $studioVisualSrc = (string)$heroRow['img_src'];
    }
    if ($studioVisualSrc === '') {
        $projRow = $pdo->query("SELECT main_image FROM projects WHERE is_active = 1 AND TRIM(COALESCE(main_image, '')) <> '' ORDER BY is_featured DESC, display_order ASC, id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if ($projRow && !empty($projRow['main_image'])) {
            $studioVisualSrc = (string)$projRow['main_image'];
        }
    }
} catch (Throwable $e) {
}
$studioVisualUrl = gwImgUrl($studioVisualSrc !== '' ? $studioVisualSrc : '1618220179428-22790b461013', 1400);

$errors = [];
$sent = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $honeypot = trim((string)($_POST['company_website'] ?? ''));
    if ($honeypot !== '') {
        $sent = true;
    } elseif (!gwVerifyCsrf($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Security token expired. Please refresh and try again.';
    } elseif (!gwRateLimit('contact_submit', 6, 600)) {
        $errors[] = 'Too many messages sent recently. Please try again shortly.';
    } else {
        $name = trim((string)($_POST['full_name'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $subject = trim((string)($_POST['subject'] ?? ''));
        $message = trim((string)($_POST['message'] ?? ''));

        if ($name === '' || mb_strlen($name) < 2) {
            $errors[] = 'Please enter your full name.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }
        if ($message === '' || mb_strlen($message) < 8) {
            $errors[] = 'Please enter a message (at least 8 characters).';
        }

        if (!$errors) {
            $stmt = $pdo->prepare('INSERT INTO contact_messages (full_name, email, phone, subject, message, status, ip_address) VALUES (?, ?, ?, ?, ?, "new", ?)');
            $stmt->execute([$name, $email, $phone !== '' ? $phone : null, $subject !== '' ? $subject : null, $message, (string)($_SERVER['REMOTE_ADDR'] ?? '')]);
            $sent = true;
        }
    }
}

$pageTitle = 'Contact Us — Gray Walls';
$pageDescription = 'Reach the Gray Walls design studio for custom murals, trade quotes, material samples, and installation inquiries.';
$activeNav = 'contact';

require __DIR__ . '/../includes/storefront_header.php';
?>

<main class="flex-1 bg-white">
  <section class="border-b border-linen bg-white">
    <div class="max-w-[1360px] mx-auto px-5 sm:px-8 pt-12 sm:pt-16 pb-12 sm:pb-16">
      <div class="max-w-2xl">
        <p class="text-[11px] tracking-[.24em] uppercase text-bronze font-semibold mb-3" data-ar="تواصل مع الاستوديو">Design Studio Concierge</p>
        <h1 class="font-serif font-medium text-[clamp(36px,5vw,58px)] leading-[1.05] text-charcoal" data-ar="تواصل مع جراي وولز">Let’s talk about your wall.</h1>
        <p class="mt-4 text-sm sm:text-base text-umber leading-relaxed max-w-xl" data-ar="سواء كنت تخطط لجدار مميز في منزلك، أو مشروع فندقي أو تجاري، أو تحتاج استشارة حول الخامات والمقاسات، فريقنا جاهز لمساعدتك.">Whether you are planning a feature wall at home, specifying murals for a commercial project, or selecting European substrates, our Cairo studio is ready to assist.</p>
      </div>
    </div>
  </section>

  <section class="max-w-[1360px] mx-auto px-5 sm:px-8 py-12 sm:py-16 bg-white">
    <div class="grid lg:grid-cols-12 gap-8 lg:gap-12 items-stretch">
      <div class="lg:col-span-6 flex flex-col justify-between bg-white border border-linen rounded-2xl p-6 sm:p-10">
        <div>
          <p class="text-[11px] tracking-[.2em] uppercase text-bronze font-semibold mb-2" data-ar="معلومات التواصل المباشر">Studio Information</p>
          <h2 class="font-serif text-3xl sm:text-[34px] font-medium text-charcoal leading-tight" data-ar="قنوات التواصل وساعات العمل">Direct channels &amp; studio hours</h2>
          <p class="text-sm text-umber mt-2.5 leading-relaxed" data-ar="نرد على استفسارات المقاسات وبروفات التصميم بسرعة خلال ساعات العمل اليومية.">Reach our specialists directly by phone, email, or WhatsApp for layout proofs and tailored quotes.</p>

          <div class="mt-8 divide-y divide-linen border-y border-linen">
            <?php if ($contactPhone !== ''): ?>
            <div class="py-4 flex items-start gap-4">
              <span class="w-10 h-10 rounded-full bg-white border border-linen text-bronze flex items-center justify-center shrink-0">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
              </span>
              <div class="min-w-0">
                <span class="text-[11px] uppercase tracking-[.16em] text-taupe block" data-ar="الهاتف">Phone</span>
                <a href="tel:<?= e(preg_replace('/\s+/', '', $contactPhone)) ?>" class="text-base font-semibold text-charcoal hover:text-bronze transition-colors inline-block mt-0.5" dir="ltr"><?= e($contactPhone) ?></a>
              </div>
            </div>
            <?php endif; ?>

            <?php if ($contactEmail !== ''): ?>
            <div class="py-4 flex items-start gap-4">
              <span class="w-10 h-10 rounded-full bg-white border border-linen text-bronze flex items-center justify-center shrink-0">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg>
              </span>
              <div class="min-w-0">
                <span class="text-[11px] uppercase tracking-[.16em] text-taupe block" data-ar="البريد الإلكتروني">Email</span>
                <a href="mailto:<?= e($contactEmail) ?>" class="text-base font-semibold text-charcoal hover:text-bronze transition-colors break-all inline-block mt-0.5" dir="ltr"><?= e($contactEmail) ?></a>
              </div>
            </div>
            <?php endif; ?>

            <?php if ($whatsappNum !== ''): ?>
            <div class="py-4 flex items-start gap-4">
              <span class="w-10 h-10 rounded-full bg-white border border-linen text-[#25D366] flex items-center justify-center shrink-0">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M3 21l1.5-4.5A8.5 8.5 0 1112 20.5a8.5 8.5 0 01-4-1z"/><path d="M9 8.5c0 3.5 3 6.5 6.5 6.5l1-1.5-2-1-1 .7a4 4 0 01-2-2l.7-1-1-2z" fill="currentColor"/></svg>
              </span>
              <div class="min-w-0">
                <span class="text-[11px] uppercase tracking-[.16em] text-taupe block" data-ar="واتساب">WhatsApp</span>
                <a href="https://wa.me/<?= e($whatsappNum) ?>" target="_blank" rel="noopener" class="text-base font-semibold text-charcoal hover:text-bronze transition-colors inline-flex items-center gap-2 mt-0.5">
                  <span data-ar="تحدث معنا على واتساب">Chat with our studio</span>
                  <span class="arrow text-bronze">→</span>
                </a>
              </div>
            </div>
            <?php endif; ?>

            <?php if ($hoursEn !== ''): ?>
            <div class="py-4 flex items-start gap-4">
              <span class="w-10 h-10 rounded-full bg-white border border-linen text-bronze flex items-center justify-center shrink-0">
                <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
              </span>
              <div class="min-w-0">
                <span class="text-[11px] uppercase tracking-[.16em] text-taupe block" data-ar="الموقع وساعات العمل">Location &amp; Working Hours</span>
                <span class="text-base font-semibold text-charcoal block mt-0.5" data-ar="<?= e($hoursAr) ?>"><?= e($hoursEn) ?></span>
              </div>
            </div>
            <?php endif; ?>
          </div>
        </div>

        <div class="mt-8 pt-2 flex flex-wrap items-center justify-between gap-4">
          <span class="text-[11px] uppercase tracking-[.18em] text-umber font-medium" data-ar="تابعنا">Follow Gray Walls</span>
          <div class="flex items-center gap-2.5">
            <?php if ($instaUrl !== '' && $instaUrl !== '#'): ?>
            <a href="<?= e($instaUrl) ?>" target="_blank" rel="noopener" aria-label="Instagram" class="w-10 h-10 rounded-full border border-linen bg-white text-charcoal flex items-center justify-center hover:bg-charcoal hover:text-cream hover:border-charcoal transition-colors">
              <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r=".8" fill="currentColor"/></svg>
            </a>
            <?php endif; ?>
            <?php if ($fbUrl !== '' && $fbUrl !== '#'): ?>
            <a href="<?= e($fbUrl) ?>" target="_blank" rel="noopener" aria-label="Facebook" class="w-10 h-10 rounded-full border border-linen bg-white text-charcoal flex items-center justify-center hover:bg-charcoal hover:text-cream hover:border-charcoal transition-colors">
              <svg width="17" height="17" viewBox="0 0 24 24" fill="currentColor"><path d="M14 8V6.5c0-.8.3-1.2 1.3-1.2H17V2h-2.6C11.6 2 10 3.7 10 6.2V8H8v3.3h2V22h4V11.3h2.7L17 8z"/></svg>
            </a>
            <?php endif; ?>
            <?php if ($tiktokUrl !== '' && $tiktokUrl !== '#'): ?>
            <a href="<?= e($tiktokUrl) ?>" target="_blank" rel="noopener" aria-label="TikTok" class="w-10 h-10 rounded-full border border-linen bg-white text-charcoal flex items-center justify-center hover:bg-charcoal hover:text-cream hover:border-charcoal transition-colors">
              <svg width="17" height="17" viewBox="0 0 24 24" fill="currentColor"><path d="M16.5 2h-3.2v12.4a2.6 2.6 0 11-2.6-2.6c.3 0 .5 0 .8.1V8.6a5.8 5.8 0 105 5.8V8.2a7 7 0 004 1.3V6.3a4 4 0 01-4-4.3z"/></svg>
            </a>
            <?php endif; ?>
            <?php if ($whatsappNum !== ''): ?>
            <a href="https://wa.me/<?= e($whatsappNum) ?>" target="_blank" rel="noopener" aria-label="WhatsApp" class="w-10 h-10 rounded-full border border-linen bg-white text-charcoal flex items-center justify-center hover:bg-[#25D366] hover:text-white hover:border-[#25D366] transition-colors">
              <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M3 21l1.5-4.5A8.5 8.5 0 1112 20.5a8.5 8.5 0 01-4-1z"/><path d="M9 8.5c0 3.5 3 6.5 6.5 6.5l1-1.5-2-1-1 .7a4 4 0 01-2-2l.7-1-1-2z" fill="currentColor"/></svg>
            </a>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <div class="lg:col-span-6 relative rounded-2xl overflow-hidden border border-linen bg-cream min-h-[340px] sm:min-h-[460px]">
        <img src="<?= e($studioVisualUrl) ?>" alt="Gray Walls Architectural Interior" class="w-full h-full object-cover absolute inset-0">
        <div class="absolute inset-0 bg-gradient-to-t from-[#1E1E1C]/80 via-[#1E1E1C]/20 to-transparent"></div>
        <div class="relative z-10 h-full flex flex-col justify-end p-6 sm:p-10 text-cream">
          <span class="inline-flex items-center gap-2 text-[10px] uppercase tracking-[.2em] text-lightbronze font-semibold mb-2" data-ar="مطبوع بالسنتيمتر">Made-to-Measure Craft</span>
          <p class="font-serif text-2xl sm:text-3xl leading-snug max-w-md" data-ar="جداريات معمارية مخصصة على خامات أوروبية معتمدة مع بروفة رقمية قبل الطباعة.">Architectural murals printed on certified European substrates with complimentary digital proofs.</p>
          <div class="mt-5 flex flex-wrap gap-3">
            <a href="<?= e(gwUrl('pages/customize.php')) ?>" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-full bg-cream text-charcoal text-[11px] uppercase tracking-[.14em] font-medium hover:bg-lightbronze transition-colors" data-ar="جرّب الاستوديو التفاعلي">Try Wall Studio</a>
            <a href="<?= e(gwUrl('pages/products.php')) ?>" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-full border border-cream/60 text-cream text-[11px] uppercase tracking-[.14em] font-medium hover:bg-cream hover:text-charcoal transition-colors" data-ar="تصفح التصاميم">Explore Designs</a>
          </div>
        </div>
      </div>
    </div>
  </section>

  <section id="contact-form-section" class="border-t border-linen bg-white py-14 sm:py-20">
    <div class="max-w-[1000px] mx-auto px-5 sm:px-8">
      <div class="text-center max-w-xl mx-auto mb-10">
        <p class="text-[11px] tracking-[.22em] uppercase text-bronze font-semibold mb-2" data-ar="أرسل رسالة">Send a Message</p>
        <h2 class="font-serif text-3xl sm:text-4xl font-medium text-charcoal" data-ar="اكتب لنا تفاصيل مشروعك">Tell us about your space</h2>
        <p class="text-sm text-umber mt-2" data-ar="أرسل لنا أسئلتك حول الخامات، المقاسات، أو أسعار المشاريع وسنتواصل معك قريباً.">Share your wall inquiry, trade pricing request, or installation question and our studio team will reply promptly.</p>
      </div>

      <div class="bg-white border border-linen rounded-2xl p-6 sm:p-10">
        <?php if ($sent): ?>
          <div class="py-10 px-6 bg-white text-center space-y-3" role="status">
            <div class="w-14 h-14 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-700 flex items-center justify-center mx-auto">
              <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 13l4 4L19 7"/></svg>
            </div>
            <h3 class="font-serif text-3xl text-charcoal" data-ar="تم استلام رسالتك بنجاح">Message Received</h3>
            <p class="text-sm text-umber max-w-md mx-auto" data-ar="شكراً لتواصلك مع جراي وولز. تم حفظ رسالتك وسيتواصل معك فريق الاستوديو في أقرب وقت.">Thank you for contacting Gray Walls. Your message has been logged and our studio team will follow up shortly.</p>
            <div class="pt-4 flex flex-wrap justify-center gap-3">
              <a href="<?= e(gwUrl('pages/products.php')) ?>" class="px-6 py-3 rounded-full bg-charcoal text-cream text-xs uppercase tracking-[.14em] font-medium hover:bg-bronze transition-colors" data-ar="تصفح المنتجات">Explore Products</a>
              <a href="<?= e(gwUrl('pages/contact.php')) ?>" class="px-6 py-3 rounded-full border border-charcoal text-charcoal text-xs uppercase tracking-[.14em] font-medium hover:bg-charcoal hover:text-cream transition-colors" data-ar="إرسال رسالة أخرى">Send Another Message</a>
            </div>
          </div>
          <script>
            document.addEventListener('DOMContentLoaded', function(){
              if(typeof window.gwTrack === 'function'){ window.gwTrack('generate_lead', {lead_type:'contact_form'}); }
            });
          </script>
        <?php else: ?>
          <?php if ($errors): ?>
            <div class="mb-6 p-4 bg-red-50 border border-red-200 text-red-800 text-sm rounded-xl" role="alert">
              <ul class="list-disc ps-5 space-y-1">
                <?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?>
              </ul>
            </div>
          <?php endif; ?>

          <form method="POST" action="#contact-form-section" class="space-y-5" id="gwContactForm">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <input type="text" name="company_website" value="" tabindex="-1" autocomplete="off" class="hidden" aria-hidden="true">

            <div class="grid sm:grid-cols-2 gap-5">
              <div>
                <label for="cName" class="block text-[11px] font-semibold uppercase tracking-[.14em] text-umber mb-2" data-ar="الاسم الكامل *">Full Name *</label>
                <input id="cName" type="text" name="full_name" required value="<?= e((string)($_POST['full_name'] ?? ($_SESSION['gw_user']['full_name'] ?? ''))) ?>" placeholder="Your name" data-ar-ph="الاسم الكامل" class="w-full h-12 border border-linen rounded-xl px-4 text-sm text-charcoal bg-white outline-none focus:border-charcoal transition-colors">
              </div>
              <div>
                <label for="cEmail" class="block text-[11px] font-semibold uppercase tracking-[.14em] text-umber mb-2" data-ar="البريد الإلكتروني *">Email Address *</label>
                <input id="cEmail" type="email" name="email" required value="<?= e((string)($_POST['email'] ?? ($_SESSION['gw_user']['email'] ?? ''))) ?>" placeholder="you@example.com" class="w-full h-12 border border-linen rounded-xl px-4 text-sm text-charcoal bg-white outline-none focus:border-charcoal transition-colors" dir="ltr">
              </div>
            </div>

            <div class="grid sm:grid-cols-2 gap-5">
              <div>
                <label for="cPhone" class="block text-[11px] font-semibold uppercase tracking-[.14em] text-umber mb-2" data-ar="رقم الموبايل / واتساب">Phone / WhatsApp</label>
                <input id="cPhone" type="tel" name="phone" value="<?= e((string)($_POST['phone'] ?? '')) ?>" placeholder="+20 10..." class="w-full h-12 border border-linen rounded-xl px-4 text-sm text-charcoal bg-white outline-none focus:border-charcoal transition-colors" dir="ltr">
              </div>
              <div>
                <label for="cSubject" class="block text-[11px] font-semibold uppercase tracking-[.14em] text-umber mb-2" data-ar="الموضوع">Subject</label>
                <input id="cSubject" type="text" name="subject" value="<?= e((string)($_POST['subject'] ?? '')) ?>" placeholder="Custom mural inquiry, trade pricing..." data-ar-ph="استفسار عن تصميم مخصص أو تسعير مشاريع..." class="w-full h-12 border border-linen rounded-xl px-4 text-sm text-charcoal bg-white outline-none focus:border-charcoal transition-colors">
              </div>
            </div>

            <div>
              <label for="cMsg" class="block text-[11px] font-semibold uppercase tracking-[.14em] text-umber mb-2" data-ar="الرسالة *">Message *</label>
              <textarea id="cMsg" name="message" rows="5" required placeholder="Share your wall dimensions, preferred material, room type, or question..." data-ar-ph="شاركنا مقاسات الجدار أو الخامة المفضلة أو استفسارك..." class="w-full border border-linen rounded-xl p-4 text-sm text-charcoal bg-white outline-none focus:border-charcoal transition-colors"><?= e((string)($_POST['message'] ?? '')) ?></textarea>
            </div>

            <div class="pt-2 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
              <span class="text-xs text-taupe" data-ar="نحترم خصوصيتك ونرد عادةً خلال ٢٤ ساعة.">We respect your privacy and typically respond within 24 hours.</span>
              <button type="submit" id="cSubmitBtn" class="h-12 px-9 rounded-full bg-charcoal text-cream text-xs uppercase tracking-[.16em] font-medium hover:bg-bronze transition-colors cursor-pointer shrink-0" data-ar="إرسال الرسالة">Send Message</button>
            </div>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </section>
</main>

<?php require __DIR__ . '/../includes/storefront_footer.php'; ?>
