<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../admin/includes/upload_helper.php';

$csrfToken = gwCsrfToken();
$products = $pdo->query("
    SELECT p.id, p.name_en, p.name_ar, p.sku, p.detail_img,
           (SELECT pm.src FROM product_media pm WHERE pm.product_id = p.id AND pm.media_type = 'img' ORDER BY pm.sort_order ASC, pm.id ASC LIMIT 1) AS main_img
    FROM products p
    WHERE p.is_active = 1
    ORDER BY p.name_en ASC
")->fetchAll(PDO::FETCH_ASSOC);

$productsById = [];
foreach ($products as $p) {
    $productsById[(int)$p['id']] = $p;
}

$preProductId = (int)($_GET['product_id'] ?? ($_POST['product_id'] ?? 0));
$preWidth = (string)($_GET['w'] ?? ($_POST['wall_width'] ?? '350'));
$preHeight = (string)($_GET['h'] ?? ($_POST['wall_height'] ?? '260'));

$roomTypes = ['Living Room', 'Bedroom', 'Kids Room', 'Office', 'Hotel', 'Commercial Space', 'Restaurant', 'Dining Room', 'Hallway', 'Other'];
$units = ['cm', 'm', 'in', 'ft'];

$errors = [];
$submittedCode = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!gwVerifyCsrf($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Security token expired. Please refresh and submit again.';
    } elseif (!gwRateLimit('customize_submit', 8, 600)) {
        $errors[] = 'Too many requests submitted recently. Please wait a few minutes.';
    } else {
        $productId = (int)($_POST['product_id'] ?? 0) ?: null;
        $selectedProd = $productId && isset($productsById[$productId]) ? $productsById[$productId] : null;
        $productName = $selectedProd ? (string)$selectedProd['name_en'] : trim((string)($_POST['preferred_design'] ?? 'Custom Design'));
        $selectedImg = $selectedProd ? (string)($selectedProd['main_img'] ?: $selectedProd['detail_img']) : null;

        $customerName = trim((string)($_POST['customer_name'] ?? ''));
        $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $phone = trim((string)($_POST['phone'] ?? ''));
        $roomType = in_array($_POST['room_type'] ?? '', $roomTypes, true) ? (string)$_POST['room_type'] : 'Living Room';
        $wallWidth = (float)($_POST['wall_width'] ?? 0);
        $wallHeight = (float)($_POST['wall_height'] ?? 0);
        $unit = in_array($_POST['measurement_unit'] ?? '', $units, true) ? (string)$_POST['measurement_unit'] : 'cm';
        $preferredDesign = trim((string)($_POST['preferred_design'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));
        $additionalInfo = trim((string)($_POST['additional_info'] ?? ''));

        if ($customerName === '' || mb_strlen($customerName) < 2) $errors[] = 'Please enter your full name.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email address.';
        if ($phone === '' || strlen(preg_replace('/[^0-9+]/', '', $phone)) < 8) $errors[] = 'Please enter a valid phone / WhatsApp number.';
        if ($wallWidth <= 0 || $wallHeight <= 0) $errors[] = 'Please enter valid wall width and height measurements.';
        if ($description === '' || mb_strlen($description) < 10) $errors[] = 'Please describe your customization request (at least 10 characters).';

        $refImagePath = null;
        if (!$errors && !empty($_FILES['reference_image']['name']) && (int)$_FILES['reference_image']['error'] === UPLOAD_ERR_OK) {
            $up = pommy_secure_upload_image($_FILES['reference_image'], gwProjectRoot() . '/uploads/customizations', 'cust_', 10485760);
            if ($up['success']) {
                $refImagePath = 'uploads/customizations/' . $up['filename'];
            } else {
                $errors[] = 'Reference image error: ' . $up['error'];
            }
        }

        if (!$errors) {
            $subHash = hash('sha256', strtolower($email . '|' . $phone . '|' . $productId . '|' . $wallWidth . 'x' . $wallHeight . '|' . $description));
            $dupStmt = $pdo->prepare('SELECT request_code FROM customization_requests WHERE submission_hash = ? AND created_at >= (NOW() - INTERVAL 10 MINUTE) LIMIT 1');
            $dupStmt->execute([$subHash]);
            $existingCode = $dupStmt->fetchColumn();

            if ($existingCode) {
                $submittedCode = (string)$existingCode;
            } else {
                $requestCode = 'GW-CUST-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
                $ins = $pdo->prepare('
                    INSERT INTO customization_requests
                    (request_code, product_id, product_name, selected_image, customer_name, email, phone, room_type, wall_width, wall_height, measurement_unit, preferred_design, description, reference_image, additional_info, status, submission_hash, ip_address)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "new", ?, ?)
                ');
                $ins->execute([
                    $requestCode, $productId, $productName, $selectedImg,
                    $customerName, $email, $phone, $roomType,
                    $wallWidth, $wallHeight, $unit, $preferredDesign ?: null,
                    $description, $refImagePath, $additionalInfo ?: null,
                    $subHash, (string)($_SERVER['REMOTE_ADDR'] ?? ''),
                ]);
                $submittedCode = $requestCode;
            }
        }
    }
}

$pageTitle = 'Customize Your Wallpaper — Gray Walls';
$pageDescription = 'Request a bespoke wall mural printed to your exact dimensions. Upload a reference image and select your preferred design.';
$activeNav = 'customize';

require __DIR__ . '/../includes/storefront_header.php';
?>

<main class="max-w-[1160px] mx-auto px-5 py-12">
  <div class="mb-10 text-center max-w-2xl mx-auto">
    <p class="text-xs tracking-[.22em] uppercase text-bronze mb-2" data-ar="تخصيص حسب المقاس">Bespoke Wall Studio</p>
    <h1 class="font-serif text-[clamp(32px,5vw,52px)] leading-tight text-charcoal" data-ar="صمّم ورق حائط على مقاس جدارك">Customize Your Wallpaper</h1>
    <p class="text-umber mt-3" data-ar="اختر تصميماً من مجموعتنا أو ارفع صورتك المرجعية مع مقاسات الجدار، وسيتواصل معك فريق التصميم بمعاينة قبل الطباعة.">Select a wallpaper design or share your own inspiration with your wall measurements. Our design team will prepare a layout proof before printing.</p>
  </div>

  <?php if ($submittedCode !== ''): ?>
    <div class="max-w-xl mx-auto bg-white border border-emerald-200 rounded-xl p-8 text-center shadow-sm">
      <div class="w-14 h-14 rounded-full bg-emerald-100 text-emerald-700 flex items-center justify-center mx-auto mb-4 text-2xl">✓</div>
      <h2 class="font-serif text-3xl text-charcoal mb-2" data-ar="تم استلام طلب التخصيص بنجاح">Customization Request Received</h2>
      <p class="text-umber text-sm mb-4">Your request has been saved to our design studio queue. Reference code:</p>
      <div class="inline-block bg-cream border border-linen px-6 py-3 rounded font-mono text-lg font-bold text-charcoal mb-6"><?= e($submittedCode) ?></div>
      <div class="flex flex-wrap justify-center gap-3">
        <a href="<?= e(gwUrl('pages/products.php')) ?>" class="px-6 py-3 bg-charcoal text-cream text-xs uppercase tracking-widest rounded-sm hover:bg-bronze transition-colors">Browse More Designs</a>
        <a href="<?= e(gwUrl('index.php')) ?>" class="px-6 py-3 border border-charcoal text-charcoal text-xs uppercase tracking-widest rounded-sm hover:bg-charcoal hover:text-cream transition-colors">Back to Home</a>
      </div>
    </div>
    <script>
      document.addEventListener('DOMContentLoaded', function(){
        if(typeof window.gwTrack === 'function'){
          window.gwTrack('generate_lead', {lead_type:'customization_request', request_code: <?= json_encode($submittedCode) ?>});
          window.gwTrack('customize_product', {request_code: <?= json_encode($submittedCode) ?>});
        }
      });
    </script>
  <?php else: ?>

    <?php if ($errors): ?>
      <div class="mb-6 p-4 bg-red-50 border border-red-200 text-red-800 rounded-lg text-sm">
        <ul class="list-disc pl-5 space-y-1">
          <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data" class="bg-white border border-linen rounded-xl p-6 sm:p-10 shadow-sm space-y-8" id="custForm">
      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

      <div class="grid md:grid-cols-12 gap-6 items-start">
        <div class="md:col-span-8 space-y-5">
          <div>
            <label class="block text-xs font-bold uppercase tracking-wider text-umber mb-1.5" for="product_id">Select Wallpaper / Product (Optional)</label>
            <select name="product_id" id="product_id" class="w-full border border-linen rounded-md px-3.5 py-2.5 text-sm bg-white focus:outline-none focus:border-bronze">
              <option value="">— Custom Artwork / Not Listed —</option>
              <?php foreach ($products as $p):
                  $pImg = gwImgUrl((string)($p['main_img'] ?: $p['detail_img']), 500);
              ?>
                <option value="<?= (int)$p['id'] ?>" data-img="<?= e($pImg) ?>" <?= $preProductId === (int)$p['id'] ? 'selected' : '' ?>><?= e((string)$p['name_en']) ?> (<?= e((string)$p['sku']) ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="grid sm:grid-cols-3 gap-4">
            <div>
              <label class="block text-xs font-bold uppercase tracking-wider text-umber mb-1.5">Full Name *</label>
              <input type="text" name="customer_name" required value="<?= e((string)($_POST['customer_name'] ?? ($_SESSION['gw_user']['full_name'] ?? ''))) ?>" class="w-full border border-linen rounded-md px-3.5 py-2.5 text-sm">
            </div>
            <div>
              <label class="block text-xs font-bold uppercase tracking-wider text-umber mb-1.5">Email Address *</label>
              <input type="email" name="email" required value="<?= e((string)($_POST['email'] ?? ($_SESSION['gw_user']['email'] ?? ''))) ?>" class="w-full border border-linen rounded-md px-3.5 py-2.5 text-sm">
            </div>
            <div>
              <label class="block text-xs font-bold uppercase tracking-wider text-umber mb-1.5">Phone / WhatsApp *</label>
              <input type="tel" name="phone" required value="<?= e((string)($_POST['phone'] ?? '')) ?>" placeholder="+20 10..." class="w-full border border-linen rounded-md px-3.5 py-2.5 text-sm">
            </div>
          </div>

          <div class="grid sm:grid-cols-4 gap-4">
            <div>
              <label class="block text-xs font-bold uppercase tracking-wider text-umber mb-1.5">Room Type *</label>
              <select name="room_type" class="w-full border border-linen rounded-md px-3 py-2.5 text-sm bg-white">
                <?php foreach ($roomTypes as $rt): ?>
                  <option value="<?= e($rt) ?>" <?= ($_POST['room_type'] ?? 'Living Room') === $rt ? 'selected' : '' ?>><?= e($rt) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div>
              <label class="block text-xs font-bold uppercase tracking-wider text-umber mb-1.5">Wall Width *</label>
              <input type="number" step="0.01" min="1" name="wall_width" required value="<?= e($preWidth) ?>" class="w-full border border-linen rounded-md px-3 py-2.5 text-sm">
            </div>
            <div>
              <label class="block text-xs font-bold uppercase tracking-wider text-umber mb-1.5">Wall Height *</label>
              <input type="number" step="0.01" min="1" name="wall_height" required value="<?= e($preHeight) ?>" class="w-full border border-linen rounded-md px-3 py-2.5 text-sm">
            </div>
            <div>
              <label class="block text-xs font-bold uppercase tracking-wider text-umber mb-1.5">Unit *</label>
              <select name="measurement_unit" class="w-full border border-linen rounded-md px-3 py-2.5 text-sm bg-white">
                <?php foreach ($units as $u): ?>
                  <option value="<?= e($u) ?>" <?= ($_POST['measurement_unit'] ?? 'cm') === $u ? 'selected' : '' ?>><?= strtoupper(e($u)) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <div>
            <label class="block text-xs font-bold uppercase tracking-wider text-umber mb-1.5">Preferred Design / Color Tone</label>
            <input type="text" name="preferred_design" value="<?= e((string)($_POST['preferred_design'] ?? '')) ?>" placeholder="e.g., Warm neutral botanicals, sage green accents, textured canvas..." class="w-full border border-linen rounded-md px-3.5 py-2.5 text-sm">
          </div>

          <div>
            <label class="block text-xs font-bold uppercase tracking-wider text-umber mb-1.5">Customization Description *</label>
            <textarea name="description" rows="4" required placeholder="Tell us about your wall (doors, windows, lighting, preferred material, color adjustments)..." class="w-full border border-linen rounded-md px-3.5 py-2.5 text-sm"><?= e((string)($_POST['description'] ?? '')) ?></textarea>
          </div>

          <div class="grid sm:grid-cols-2 gap-4">
            <div>
              <label class="block text-xs font-bold uppercase tracking-wider text-umber mb-1.5">Reference Image (Wall Photo or Inspiration)</label>
              <input type="file" name="reference_image" accept="image/jpeg,image/png,image/webp" class="w-full text-xs border border-linen rounded-md p-2 bg-cream/30">
              <p class="text-[11px] text-taupe mt-1">JPG, PNG, or WEBP up to 10MB.</p>
            </div>
            <div>
              <label class="block text-xs font-bold uppercase tracking-wider text-umber mb-1.5">Additional Notes (Optional)</label>
              <input type="text" name="additional_info" value="<?= e((string)($_POST['additional_info'] ?? '')) ?>" placeholder="Preferred delivery city or installation request" class="w-full border border-linen rounded-md px-3.5 py-2.5 text-sm">
            </div>
          </div>
        </div>

        <div class="md:col-span-4 bg-cream/60 border border-linen rounded-xl p-5 space-y-4">
          <p class="text-xs font-bold uppercase tracking-wider text-bronze">Selected Wallpaper Preview</p>
          <div class="aspect-[4/3] rounded-lg overflow-hidden bg-linen border border-linen">
            <?php
              $initPreview = ($preProductId && isset($productsById[$preProductId]))
                  ? gwImgUrl((string)($productsById[$preProductId]['main_img'] ?: $productsById[$preProductId]['detail_img']), 600)
                  : gwImgUrl('1618220179428-22790b461013', 600);
            ?>
            <img id="prodPreviewImg" src="<?= e($initPreview) ?>" alt="Selected wallpaper" class="w-full h-full object-cover">
          </div>
          <ul class="text-xs text-umber space-y-2 pt-2">
            <li>• Exact-to-centimetre scaling without distortion</li>
            <li>• Free digital layout proof before printing</li>
            <li>• European Non-woven, Vinyl, Peel & Stick, Canvas</li>
            <li>• Dedicated specialist response within 24 hours</li>
          </ul>
        </div>
      </div>

      <div class="flex justify-end pt-4 border-t border-linen">
        <button type="submit" id="custSubmitBtn" class="bg-charcoal text-cream text-xs tracking-[.16em] uppercase font-medium px-8 py-4 rounded-sm hover:bg-bronze transition-colors cursor-pointer">Submit Customization Request</button>
      </div>
    </form>
    <script>
      (function(){
        var sel = document.getElementById('product_id'), img = document.getElementById('prodPreviewImg');
        if(sel && img){
          sel.addEventListener('change', function(){
            var opt = sel.options[sel.selectedIndex];
            if(opt && opt.dataset.img) img.src = opt.dataset.img;
          });
        }
        var form = document.getElementById('custForm'), btn = document.getElementById('custSubmitBtn');
        if(form && btn){
          form.addEventListener('submit', function(){ btn.disabled = true; btn.textContent = 'Submitting...'; });
        }
      })();
    </script>
  <?php endif; ?>
</main>

<?php require __DIR__ . '/../includes/storefront_footer.php'; ?>
