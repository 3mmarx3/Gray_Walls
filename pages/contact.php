<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$csrfToken = gwCsrfToken();
$errors = [];
$sent = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!gwVerifyCsrf($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Security token expired. Please refresh and try again.';
    } elseif (!gwRateLimit('contact_submit', 6, 600)) {
        $errors[] = 'Too many messages sent recently. Please try again shortly.';
    } else {
        $name = trim((string)($_POST['full_name'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $subject = trim((string)($_POST['subject'] ?? ''));
        $message = trim((string)($_POST['message'] ?? ''));

        if ($name === '' || mb_strlen($name) < 2) $errors[] = 'Please enter your name.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email address.';
        if ($message === '' || mb_strlen($message) < 8) $errors[] = 'Please enter a message (at least 8 characters).';

        if (!$errors) {
            $stmt = $pdo->prepare('INSERT INTO contact_messages (full_name, email, phone, subject, message, status, ip_address) VALUES (?, ?, ?, ?, ?, "new", ?)');
            $stmt->execute([$name, $email, $phone ?: null, $subject ?: null, $message, (string)($_SERVER['REMOTE_ADDR'] ?? '')]);
            $sent = true;
        }
    }
}

$pageTitle = 'Contact Us — Gray Walls';
$pageDescription = 'Reach the Gray Walls design studio for custom murals, trade quotes, and installation inquiries.';
$activeNav = 'contact';

require __DIR__ . '/../includes/storefront_header.php';
?>
<main class="max-w-[1100px] mx-auto px-5 py-14">
  <div class="grid lg:grid-cols-12 gap-10">
    <div class="lg:col-span-5 space-y-6">
      <div>
        <p class="text-xs tracking-[.22em] uppercase text-bronze mb-2">Get in Touch</p>
        <h1 class="font-serif text-4xl text-charcoal">Contact Gray Walls</h1>
        <p class="text-umber text-sm mt-3">Questions about materials, custom sizes, trade pricing, or installation? Send us a message and our team will respond promptly.</p>
      </div>
      <div class="bg-white border border-linen rounded-xl p-6 space-y-4 text-sm">
        <div><span class="text-xs uppercase text-taupe block">Email</span><a href="mailto:<?= e(gwSetting($pdo, 'contact_email', 'hello@graywalls.com')) ?>" class="font-bold text-charcoal"><?= e(gwSetting($pdo, 'contact_email', 'hello@graywalls.com')) ?></a></div>
        <div><span class="text-xs uppercase text-taupe block">Phone</span><a href="tel:<?= e(preg_replace('/\s+/', '', gwSetting($pdo, 'contact_phone', '+201000000000'))) ?>" class="font-bold text-charcoal"><?= e(gwSetting($pdo, 'contact_phone', '+20 100 000 0000')) ?></a></div>
        <div><span class="text-xs uppercase text-taupe block">Hours</span><span class="font-bold text-charcoal"><?= e(gwSetting($pdo, 'business_hours_en', 'Cairo · Daily 10am – 8pm')) ?></span></div>
      </div>
    </div>

    <div class="lg:col-span-7 bg-white border border-linen rounded-xl p-6 sm:p-8 shadow-sm">
      <?php if ($sent): ?>
        <div class="p-6 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-lg text-center space-y-2">
          <div class="text-3xl">✓</div>
          <h2 class="font-serif text-2xl">Message Received</h2>
          <p class="text-sm">Thank you for contacting Gray Walls. Your message has been saved and our team will follow up shortly.</p>
        </div>
        <script>
          document.addEventListener('DOMContentLoaded', function(){
            if(typeof window.gwTrack === 'function'){ window.gwTrack('generate_lead', {lead_type:'contact_form'}); }
          });
        </script>
      <?php else: ?>
        <?php if ($errors): ?>
          <div class="mb-5 p-4 bg-red-50 border border-red-200 text-red-800 text-sm rounded">
            <ul class="list-disc pl-5"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul>
          </div>
        <?php endif; ?>
        <form method="POST" class="space-y-4">
          <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
          <div class="grid sm:grid-cols-2 gap-4">
            <div>
              <label class="block text-xs font-bold uppercase text-umber mb-1">Full Name *</label>
              <input type="text" name="full_name" required value="<?= e((string)($_POST['full_name'] ?? '')) ?>" class="w-full border border-linen rounded px-3.5 py-2.5 text-sm">
            </div>
            <div>
              <label class="block text-xs font-bold uppercase text-umber mb-1">Email *</label>
              <input type="email" name="email" required value="<?= e((string)($_POST['email'] ?? '')) ?>" class="w-full border border-linen rounded px-3.5 py-2.5 text-sm">
            </div>
          </div>
          <div class="grid sm:grid-cols-2 gap-4">
            <div>
              <label class="block text-xs font-bold uppercase text-umber mb-1">Phone / WhatsApp</label>
              <input type="tel" name="phone" value="<?= e((string)($_POST['phone'] ?? '')) ?>" class="w-full border border-linen rounded px-3.5 py-2.5 text-sm">
            </div>
            <div>
              <label class="block text-xs font-bold uppercase text-umber mb-1">Subject</label>
              <input type="text" name="subject" value="<?= e((string)($_POST['subject'] ?? '')) ?>" placeholder="Custom mural inquiry, trade pricing..." class="w-full border border-linen rounded px-3.5 py-2.5 text-sm">
            </div>
          </div>
          <div>
            <label class="block text-xs font-bold uppercase text-umber mb-1">Message *</label>
            <textarea name="message" rows="5" required class="w-full border border-linen rounded px-3.5 py-2.5 text-sm"><?= e((string)($_POST['message'] ?? '')) ?></textarea>
          </div>
          <button type="submit" class="bg-charcoal text-cream text-xs uppercase tracking-[.16em] font-medium px-8 py-3.5 rounded-sm hover:bg-bronze transition-colors cursor-pointer">Send Message</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</main>
<?php require __DIR__ . '/../includes/storefront_footer.php'; ?>
