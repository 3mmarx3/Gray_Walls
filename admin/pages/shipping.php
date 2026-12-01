<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/session.php';
header('Cache-Control: no-store, no-cache, must-revalidate, private');
header('Pragma: no-cache');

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

$role = strtolower((string)($_SESSION['gw_user']['role'] ?? ''));
$isAdmin = !empty($_SESSION['gw_user']) && in_array($role, ['admin', 'super_admin'], true);
if (!$isAdmin) {
    header('Location: ../auth/login.php');
    exit;
}

if (empty($_SESSION['gw_csrf'])) {
    $_SESSION['gw_csrf'] = bin2hex(random_bytes(32));
}
$csrfToken = (string)$_SESSION['gw_csrf'];

$pdo->exec("
    CREATE TABLE IF NOT EXISTS shipping_rates (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        governorate VARCHAR(100) NOT NULL,
        shipping_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$shipCols = $pdo->query("SHOW COLUMNS FROM shipping_rates")->fetchAll(PDO::FETCH_COLUMN);
if (!in_array('created_at', $shipCols, true)) {
    $pdo->exec("ALTER TABLE shipping_rates ADD COLUMN created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP");
}

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_shipping'])) {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedToken)) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }

    $id = (int)($_POST['delete_shipping'] ?? 0);
    if ($id > 0) {
        $pdo->prepare('DELETE FROM shipping_rates WHERE id = ?')->execute([$id]);
    }
    header('Location: shipping.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_shipping'])) {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedToken)) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }

    $id = (int)($_POST['shipping_id'] ?? 0);
    $governorate = trim((string)($_POST['governorate'] ?? ''));
    $shippingFee = (float)($_POST['shipping_fee'] ?? 0);

    if ($governorate !== '' && $shippingFee >= 0) {
        if ($id > 0) {
            $stmt = $pdo->prepare('UPDATE shipping_rates SET governorate = ?, shipping_fee = ? WHERE id = ?');
            $stmt->execute([$governorate, $shippingFee, $id]);
            $message = 'updated';
        } else {
            $stmt = $pdo->prepare('INSERT INTO shipping_rates (governorate, shipping_fee) VALUES (?, ?)');
            $stmt->execute([$governorate, $shippingFee]);
            $message = 'added';
        }
    } else {
        $message = 'error';
    }

    header('Location: shipping.php?msg=' . rawurlencode($message));
    exit;
}

$stmt = $pdo->query('SELECT id, governorate, shipping_fee, created_at FROM shipping_rates ORDER BY governorate ASC');
$shippingRows = $stmt->fetchAll();

$egyptGovernorates = [
    'Cairo' => 'القاهرة',
    'Giza' => 'الجيزة',
    'Alexandria' => 'الإسكندرية',
    'Dakahlia' => 'الدقهلية',
    'Red Sea' => 'البحر الأحمر',
    'Beheira' => 'البحيرة',
    'Fayoum' => 'الفيوم',
    'Gharbia' => 'الغربية',
    'Ismailia' => 'الإسماعيلية',
    'Menofia' => 'المنوفية',
    'Minya' => 'المنيا',
    'Qaliubia' => 'القليوبية',
    'New Valley' => 'الوادي الجديد',
    'Suez' => 'السويس',
    'Aswan' => 'أسوان',
    'Asyut' => 'أسيوط',
    'Beni Suef' => 'بني سويف',
    'Port Said' => 'بورسعيد',
    'Damietta' => 'دمياط',
    'Sharkia' => 'الشرقية',
    'South Sinai' => 'جنوب سيناء',
    'Kafr El Sheikh' => 'كفر الشيخ',
    'Matrouh' => 'مطروح',
    'Luxor' => 'الأقصر',
    'Qena' => 'قنا',
    'Sohag' => 'سوهاج',
    'North Sinai' => 'شمال سيناء',
    'Helwan' => 'حلوان',
];

$feesList = array_map(static fn($r) => (float)($r['shipping_fee'] ?? 0), $shippingRows);
$lowestFee = $feesList !== [] ? min($feesList) : 0.0;
$highestFee = $feesList !== [] ? max($feesList) : 0.0;
$flash = (string)($_GET['msg'] ?? '');
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Shipping Rates — Gray Walls Admin</title>
<link rel="icon" href="../../logo/gray-walls-G-charcoal.png">
<script src="https://cdn.tailwindcss.com"></script>
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800;900&display=swap" rel="stylesheet">
<script>
tailwind.config = {
    theme: {
        extend: {
            fontFamily: {
                display: ['Cairo', 'sans-serif'],
                body: ['Cairo', 'sans-serif']
            }
        }
    }
}
</script>
<style>
body { font-family: 'Cairo', sans-serif; }
.font-display { font-family: 'Cairo', sans-serif; letter-spacing: 0; }
.field-input {
    width: 100%;
    height: 44px;
    border: 1px solid #e5e7eb;
    background: #f9f9f9;
    padding: 0 1rem;
    font-size: 0.875rem;
    font-weight: 600;
    color: #111827;
    outline: none;
    transition: border-color .2s, background .2s;
    font-family: 'Cairo', sans-serif;
    appearance: none;
}
.field-input:focus { border-color: #000; background: #fff; }
.field-label {
    display: block;
    margin-bottom: 6px;
    font-size: 0.72rem;
    font-weight: 800;
    color: #6b7280;
    text-transform: uppercase;
    letter-spacing: .08em;
}
.custom-scrollbar::-webkit-scrollbar { height: 5px; width: 5px; }
.custom-scrollbar::-webkit-scrollbar-track { background: #f5f3ef; }
.custom-scrollbar::-webkit-scrollbar-thumb { background: #d1d5db; }
</style>
</head>
<body class="bg-[#f5f3ef] text-black overflow-hidden flex h-screen">

<?php if (is_file(__DIR__ . '/../includes/aside.php')) { include __DIR__ . '/../includes/aside.php'; } ?>
<div id="sidebarOverlay" class="hidden fixed inset-0 bg-black/60 z-40 md:hidden"></div>

<div id="shippingModal" class="hidden fixed inset-0 z-[99999] flex items-center justify-center p-4">
    <div class="absolute inset-0 bg-black/50" onclick="closeModal()"></div>
    <div class="relative w-full max-w-md bg-white p-8 z-10">
        <div class="mb-6 flex items-center justify-between border-b border-gray-100 pb-5">
            <h4 class="font-display text-xl font-black text-black" id="modalTitle">Add Governorate</h4>
            <button type="button" onclick="closeModal()" class="w-8 h-8 flex items-center justify-center border border-gray-200 text-gray-400 hover:border-black hover:text-black transition-all cursor-pointer">
                <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
            </button>
        </div>

        <form method="POST" action="shipping.php" class="space-y-5">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="save_shipping" value="1">
            <input type="hidden" name="shipping_id" id="shipping_id" value="0">

            <div>
                <label class="field-label">Governorate</label>
                <div class="relative">
                    <select name="governorate" id="governorate" class="field-input" required>
                        <option value="">Select Governorate...</option>
                        <?php foreach ($egyptGovernorates as $en => $ar): ?>
                            <option value="<?= e($en) ?>"><?= e($en . ' - ' . $ar) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <span class="absolute top-1/2 -translate-y-1/2 right-4 pointer-events-none text-gray-400">
                        <svg width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><polyline points="6 9 12 15 18 9"></polyline></svg>
                    </span>
                </div>
            </div>

            <div>
                <label class="field-label">Shipping Fee</label>
                <input type="number" step="0.01" min="0" name="shipping_fee" id="shipping_fee" class="field-input" placeholder="0.00" required>
            </div>

            <div class="flex items-center justify-end gap-3 pt-2 border-t border-gray-100">
                <button type="button" onclick="closeModal()" class="px-5 py-2.5 border border-gray-200 text-xs tracking-[1px] font-bold text-gray-600 uppercase hover:border-black hover:text-black transition-all cursor-pointer">Cancel</button>
                <button type="submit" class="px-5 py-2.5 bg-black text-white text-xs tracking-[1px] font-bold uppercase hover:bg-gray-800 transition-colors cursor-pointer" id="saveBtn">Save</button>
            </div>
        </form>
    </div>
</div>

<main class="flex-1 flex flex-col h-full overflow-hidden">
<?php if (is_file(__DIR__ . '/../includes/header.php')) { include __DIR__ . '/../includes/header.php'; } ?>

<div class="flex-1 overflow-y-auto p-6 md:p-10">
    <div class="mb-10 flex flex-col md:flex-row md:items-end justify-between gap-4">
        <div>
            <h1 class="font-display text-4xl font-black text-black mb-1">Shipping Rates</h1>
            <p class="text-sm text-gray-500 font-bold">Manage Gray Walls shipping costs and rates for governorates</p>
        </div>
        <button type="button" onclick="openAddModal()" class="inline-flex items-center gap-2 px-5 py-2.5 bg-black text-white text-[10px] tracking-[2px] font-bold uppercase hover:bg-gray-800 transition-colors self-start md:self-auto cursor-pointer">
            <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
            Add Governorate
        </button>
    </div>

    <?php if ($flash === 'added'): ?>
        <div class="mb-6 flex items-center gap-3 bg-green-50 border border-green-200 px-5 py-4 text-green-700 font-bold text-sm">Governorate added successfully.</div>
    <?php elseif ($flash === 'updated'): ?>
        <div class="mb-6 flex items-center gap-3 bg-green-50 border border-green-200 px-5 py-4 text-green-700 font-bold text-sm">Shipping details updated successfully.</div>
    <?php elseif ($flash === 'error'): ?>
        <div class="mb-6 flex items-center gap-3 bg-red-50 border border-red-200 px-5 py-4 text-red-700 font-bold text-sm">An error occurred, please check the required fields.</div>
    <?php endif; ?>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-10">
        <div class="bg-white p-6 border border-gray-100">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-[10px] tracking-[1px] text-gray-500 font-bold uppercase">Total Governorates</h3>
                <span class="w-8 h-8 bg-[#f6f6f6] flex items-center justify-center"><i class="bi bi-truck"></i></span>
            </div>
            <p class="font-display text-3xl font-black text-black mb-2"><?= count($shippingRows) ?></p>
            <p class="text-xs text-gray-400 font-bold">Registered Governorates</p>
        </div>
        <div class="bg-black p-6 border border-black">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-[10px] tracking-[1px] text-gray-400 font-bold uppercase">Lowest Shipping Fee</h3>
                <span class="w-8 h-8 bg-white/10 text-white flex items-center justify-center"><i class="bi bi-cash"></i></span>
            </div>
            <p class="font-display text-3xl font-black text-white mb-2"><?= e(number_format($lowestFee, 2)) ?></p>
            <p class="text-xs text-gray-500 font-bold">EGP</p>
        </div>
        <div class="bg-white p-6 border border-gray-100">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-[10px] tracking-[1px] text-gray-500 font-bold uppercase">Highest Shipping Fee</h3>
                <span class="w-8 h-8 bg-[#f6f6f6] flex items-center justify-center"><i class="bi bi-graph-up-arrow"></i></span>
            </div>
            <p class="font-display text-3xl font-black text-black mb-2"><?= e(number_format($highestFee, 2)) ?></p>
            <p class="text-xs text-gray-400 font-bold">EGP</p>
        </div>
    </div>

    <div class="bg-white border border-gray-100">
        <div class="p-6 border-b border-gray-100 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <h2 class="font-display text-2xl font-black text-black">Registered Governorates</h2>
                <span class="inline-block border border-gray-200 px-2 py-0.5 text-[10px] tracking-[1px] font-bold text-gray-500 uppercase"><?= number_format(count($shippingRows)) ?> governorates</span>
            </div>
        </div>

        <div class="overflow-x-auto custom-scrollbar">
            <table class="w-full text-left border-collapse min-w-[700px]">
                <thead>
                    <tr class="bg-[#fcfcfc] border-b border-gray-100 text-[10px] tracking-[1px] text-gray-500 uppercase">
                        <th class="py-4 px-6 font-bold">#</th>
                        <th class="py-4 px-6 font-bold">Governorate</th>
                        <th class="py-4 px-6 font-bold">Shipping Fee</th>
                        <th class="py-4 px-6 font-bold">Date Added</th>
                        <th class="py-4 px-6 font-bold">Time Added</th>
                        <th class="py-4 px-6 font-bold text-center">Actions</th>
                    </tr>
                </thead>
                <tbody class="text-sm">
                    <?php if (!empty($shippingRows)): ?>
                        <?php foreach ($shippingRows as $row): ?>
                        <?php
                            $sid = (int)$row['id'];
                            $govEn = (string)$row['governorate'];
                            $govAr = $egyptGovernorates[$govEn] ?? '';
                            $createdRaw = (string)($row['created_at'] ?? '');
                            $ts = $createdRaw !== '' ? strtotime($createdRaw) : false;
                        ?>
                        <tr class="border-b border-gray-50 hover:bg-[#f6f6f6] transition-colors">
                            <td class="py-4 px-6">
                                <span class="font-black text-gray-400 text-xs"><?= e(str_pad((string)$sid, 3, '0', STR_PAD_LEFT)) ?></span>
                            </td>
                            <td class="py-4 px-6 font-bold text-black">
                                <?= e($govEn . ($govAr !== '' ? ' - ' . $govAr : '')) ?>
                            </td>
                            <td class="py-4 px-6 text-gray-700">
                                <?= e(number_format((float)$row['shipping_fee'], 2)) ?> EGP
                            </td>
                            <td class="py-4 px-6 text-gray-700">
                                <?= e($ts !== false ? date('Y-m-d', $ts) : '—') ?>
                            </td>
                            <td class="py-4 px-6 text-gray-700">
                                <?= e($ts !== false ? date('h:i A', $ts) : '—') ?>
                            </td>
                            <td class="py-4 px-6">
                                <div class="flex items-center justify-center gap-2">
                                    <button type="button"
                                            data-ship='<?= json_encode([
                                                'id' => $sid,
                                                'governorate' => $govEn,
                                                'shipping_fee' => (string)$row['shipping_fee'],
                                            ], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?>'
                                            onclick="openEditFromBtn(this)"
                                            class="w-8 h-8 flex items-center justify-center border border-gray-200 text-gray-400 hover:border-black hover:text-black transition-all cursor-pointer">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <form method="POST" action="shipping.php" class="inline-block m-0 p-0" onsubmit="return confirm('Are you sure you want to delete the shipping rate for this governorate?');">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                        <input type="hidden" name="delete_shipping" value="<?= $sid ?>">
                                        <button type="submit" title="Delete" class="w-8 h-8 flex items-center justify-center border border-gray-200 text-gray-400 hover:border-red-500 hover:text-red-500 transition-all bg-transparent cursor-pointer">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="py-16 text-center text-gray-400 font-bold text-sm">No shipping rates registered yet.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
</main>

<script>
const sidebar = document.getElementById('adminSidebar');
const overlay = document.getElementById('sidebarOverlay');
const openBtn = document.getElementById('mobileMenuBtn');
const closeBtn = document.getElementById('closeSidebarBtn');

function openSidebar() {
    if (!sidebar) return;
    sidebar.classList.remove('hidden');
    sidebar.classList.add('flex', 'fixed', 'inset-y-0', 'left-0', 'z-50');
    if (overlay) overlay.classList.remove('hidden');
    document.body.classList.add('overflow-hidden');
}
function closeSidebar() {
    if (!sidebar) return;
    sidebar.classList.add('hidden');
    sidebar.classList.remove('flex', 'fixed', 'inset-y-0', 'left-0', 'z-50');
    if (overlay) overlay.classList.add('hidden');
    document.body.classList.remove('overflow-hidden');
}
if (openBtn) openBtn.addEventListener('click', openSidebar);
if (closeBtn) closeBtn.addEventListener('click', closeSidebar);
if (overlay) overlay.addEventListener('click', closeSidebar);

function openAddModal() {
    document.getElementById('modalTitle').textContent = 'Add Governorate';
    document.getElementById('shipping_id').value = 0;
    document.getElementById('governorate').value = '';
    document.getElementById('shipping_fee').value = '';
    document.getElementById('shippingModal').classList.remove('hidden');
}
function openEditFromBtn(btn) {
    var s = JSON.parse(btn.getAttribute('data-ship') || '{}');
    document.getElementById('modalTitle').textContent = 'Edit Governorate';
    document.getElementById('shipping_id').value = s.id || 0;
    document.getElementById('governorate').value = s.governorate || '';
    document.getElementById('shipping_fee').value = s.shipping_fee || '';
    document.getElementById('shippingModal').classList.remove('hidden');
}
function closeModal() {
    document.getElementById('shippingModal').classList.add('hidden');
}
</script>

</body>
</html>