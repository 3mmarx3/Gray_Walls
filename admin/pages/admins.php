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

$currentAdminId = (int)($_SESSION['gw_user']['id'] ?? 0);

if (empty($_SESSION['gw_csrf'])) {
    $_SESSION['gw_csrf'] = bin2hex(random_bytes(32));
}
$csrfToken = (string)$_SESSION['gw_csrf'];

$englishPermissions = [
    'view_dashboard'         => ['name' => 'Dashboard & Reports', 'icon' => 'bi-speedometer2'],
    'manage_orders'          => ['name' => 'Manage Orders',       'icon' => 'bi-cart-check'],
    'manage_products'        => ['name' => 'Manage Murals',       'icon' => 'bi-box-seam'],
    'manage_categories'      => ['name' => 'Manage Categories',   'icon' => 'bi-tags'],
    'manage_customers'       => ['name' => 'Manage Customers',    'icon' => 'bi-people'],
    'manage_reviews'         => ['name' => 'Customer Reviews',    'icon' => 'bi-chat-left-quote'],
    'manage_shipping'        => ['name' => 'Manage Shipping',     'icon' => 'bi-truck'],
    'manage_coupons'         => ['name' => 'Manage Coupons',      'icon' => 'bi-ticket-perforated'],
    'manage_offers'          => ['name' => 'Product Offers',      'icon' => 'bi-gift'],
    'manage_banners'         => ['name' => 'Ads & Banners',       'icon' => 'bi-megaphone'],
    'manage_analytics'       => ['name' => 'Advanced Analytics',  'icon' => 'bi-graph-up-arrow'],
    'manage_top_bar'         => ['name' => 'Top Bar',             'icon' => 'bi-layout-text-window'],
    'manage_admins'          => ['name' => 'Manage Admins',       'icon' => 'bi-shield-lock'],
    'manage_tracking'        => ['name' => 'Tracking & Pixels',   'icon' => 'bi-broadcast-pin'],
];

$permissionsList = [];
$permIndex = 1;
foreach ($englishPermissions as $key => $info) {
    $permissionsList[] = [
        'id'           => $permIndex++,
        'name'         => $key,
        'display_name' => $info['name'],
        'icon'         => $info['icon'],
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_admin'])) {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedToken)) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }

    $fullName = trim((string)($_POST['full_name'] ?? ''));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $phone = trim((string)($_POST['phone'] ?? ''));
    $rawPass = (string)($_POST['password'] ?? '');

    if ($fullName === '' || $email === '' || $rawPass === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        exit('Please fill in all required fields with a valid email.');
    }

    $passwordHash = password_hash($rawPass, PASSWORD_DEFAULT);
    $isSuper = !empty($_POST['is_super_admin']) ? 1 : 0;
    $dbRole = $isSuper ? 'admin' : 'admin';

    $chk = $pdo->prepare('SELECT id FROM users WHERE LOWER(email) = ? LIMIT 1');
    $chk->execute([$email]);
    if ($chk->fetch()) {
        $upd = $pdo->prepare('UPDATE users SET full_name = ?, phone = ?, password_hash = ?, role = ?, is_active = 1 WHERE LOWER(email) = ?');
        $upd->execute([$fullName, $phone !== '' ? $phone : null, $passwordHash, $dbRole, $email]);
    } else {
        $ins = $pdo->prepare('INSERT INTO users (full_name, email, phone, password_hash, role, is_active) VALUES (?, ?, ?, ?, ?, 1)');
        $ins->execute([$fullName, $email, $phone !== '' ? $phone : null, $passwordHash, $dbRole]);
    }

    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_admin'])) {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedToken)) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }

    $id = (int)($_POST['admin_id'] ?? 0);
    $fullName = trim((string)($_POST['full_name'] ?? ''));
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $phone = trim((string)($_POST['phone'] ?? ''));
    $isActive = !empty($_POST['is_active']) ? 1 : 0;

    if ($id <= 0 || $fullName === '' || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        exit('Invalid admin data.');
    }

    if (!empty($_POST['password'])) {
        $passwordHash = password_hash((string)$_POST['password'], PASSWORD_DEFAULT);
        $stmt = $pdo->prepare('UPDATE users SET full_name = ?, email = ?, phone = ?, password_hash = ?, is_active = ? WHERE id = ? AND role = "admin"');
        $stmt->execute([$fullName, $email, $phone !== '' ? $phone : null, $passwordHash, $isActive, $id]);
    } else {
        $stmt = $pdo->prepare('UPDATE users SET full_name = ?, email = ?, phone = ?, is_active = ? WHERE id = ? AND role = "admin"');
        $stmt->execute([$fullName, $email, $phone !== '' ? $phone : null, $isActive, $id]);
    }

    if ($id === $currentAdminId) {
        $_SESSION['gw_user']['full_name'] = $fullName;
        $_SESSION['gw_user']['email'] = $email;
    }

    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_admin'])) {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedToken)) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }

    $id = (int)($_POST['delete_admin'] ?? 0);
    if ($id > 0 && $id !== $currentAdminId) {
        $stmt = $pdo->prepare('DELETE FROM users WHERE id = ? AND role = "admin"');
        $stmt->execute([$id]);
    }

    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

$stmtAdmins = $pdo->query("
    SELECT id, full_name, email, phone, city, role, is_active, created_at, last_login_at
    FROM users
    WHERE role = 'admin'
    ORDER BY id DESC
");
$adminsRaw = $stmtAdmins->fetchAll();

$admins = [];
$superCount = 0;
$customCount = 0;

foreach ($adminsRaw as $adm) {
    $activeFlag = (int)($adm['is_active'] ?? 1) === 1;
    $adm['is_super_admin'] = $activeFlag ? 1 : 0;
    if ($activeFlag) {
        $superCount++;
    } else {
        $customCount++;
    }
    $adm['perms'] = [];
    $adm['perm_ids'] = [];
    $admins[] = $adm;
}

$totalAdmins = count($admins);

$permsJson = json_encode(
    array_values($permissionsList),
    JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG
);
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Admins — Gray Walls</title>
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
                        body: ['Cairo', 'sans-serif'],
                    }
                }
            }
        }
    </script>
    <style>
        body { font-family: 'Cairo', sans-serif; }
        .custom-scrollbar::-webkit-scrollbar { height: 5px; width: 5px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: #f5f3ef; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #d1d5db; }
        .field-label {
            display: block;
            margin-bottom: 6px;
            font-size: 0.7rem;
            font-weight: 800;
            color: #6b7280;
            text-transform: uppercase;
            letter-spacing: .1em;
        }
        .field-input {
            width: 100%;
            height: 44px;
            border: 1px solid #e5e7eb;
            background: #f9f9f9;
            padding: 0 1rem;
            font-size: 0.875rem;
            font-weight: 600;
            color: #111;
            outline: none;
            transition: border-color .15s, background .15s;
            font-family: 'Cairo', sans-serif;
        }
        .field-input:focus { border-color: #111; background: #fff; }
    </style>
</head>
<body class="bg-[#f5f3ef] text-black overflow-hidden flex h-screen">

<?php if (is_file(__DIR__ . '/../includes/aside.php')) { include __DIR__ . '/../includes/aside.php'; } ?>
<div id="sidebarOverlay" class="hidden fixed inset-0 bg-black/60 z-40 md:hidden"></div>

<main class="flex-1 flex flex-col h-full overflow-hidden">
<?php if (is_file(__DIR__ . '/../includes/header.php')) { include __DIR__ . '/../includes/header.php'; } ?>

    <div class="flex-1 overflow-y-auto p-6 md:p-10">
        <div class="mb-10 flex flex-col md:flex-row md:items-end justify-between gap-4">
            <div>
                <h2 class="font-display text-4xl font-black text-black mb-1">Admins</h2>
                <p class="text-sm text-gray-500 font-bold">Manage Gray Walls admin accounts and access</p>
            </div>
            <button type="button" onclick="openAdd()" class="inline-flex items-center gap-2 px-5 py-2.5 bg-black text-white text-[10px] tracking-[2px] font-bold uppercase hover:bg-gray-800 transition-colors self-start md:self-auto cursor-pointer">
                <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                Add Admin
            </button>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-10">
            <div class="bg-white border border-gray-100 p-6">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-[1px]">Total Admins</p>
                <div class="mt-3 flex items-end justify-between">
                    <h3 class="text-3xl font-black text-black"><?= $totalAdmins ?></h3>
                    <div class="w-12 h-12 bg-[#f6f6f6] flex items-center justify-center text-black">
                        <i class="bi bi-people text-xl"></i>
                    </div>
                </div>
            </div>
            <div class="bg-white border border-gray-100 p-6">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-[1px]">Active Admins</p>
                <div class="mt-3 flex items-end justify-between">
                    <h3 class="text-3xl font-black text-black"><?= $superCount ?></h3>
                    <div class="w-12 h-12 bg-[#f6f6f6] flex items-center justify-center text-black">
                        <i class="bi bi-shield-lock text-xl"></i>
                    </div>
                </div>
            </div>
            <div class="bg-white border border-gray-100 p-6">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-[1px]">Inactive Accounts</p>
                <div class="mt-3 flex items-end justify-between">
                    <h3 class="text-3xl font-black text-black"><?= $customCount ?></h3>
                    <div class="w-12 h-12 bg-[#f6f6f6] flex items-center justify-center text-black">
                        <i class="bi bi-ui-checks text-xl"></i>
                    </div>
                </div>
            </div>
            <div class="bg-white border border-gray-100 p-6">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-[1px]">System Modules</p>
                <div class="mt-3 flex items-end justify-between">
                    <h3 class="text-3xl font-black text-black"><?= count($permissionsList) ?></h3>
                    <div class="w-12 h-12 bg-[#f6f6f6] flex items-center justify-center text-black">
                        <i class="bi bi-list-check text-xl"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="bg-white border border-gray-100">
            <div class="p-6 border-b border-gray-100 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <h3 class="font-display text-2xl font-black text-black">Admins List</h3>
                    <span class="inline-block border border-gray-200 px-2 py-0.5 text-[10px] tracking-[1px] font-bold text-gray-500 uppercase">
                        <?= $totalAdmins ?> Admin(s)
                    </span>
                </div>
            </div>

            <div class="overflow-x-auto custom-scrollbar">
                <table class="w-full text-left border-collapse min-w-[900px]">
                    <thead>
                        <tr class="bg-[#fcfcfc] border-b border-gray-100 text-[10px] tracking-[1px] text-gray-500 uppercase">
                            <th class="py-4 px-6 font-bold">Name</th>
                            <th class="py-4 px-6 font-bold">Contact Info</th>
                            <th class="py-4 px-6 font-bold">Status & Role</th>
                            <th class="py-4 px-6 font-bold text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="text-sm">
                        <?php if ($totalAdmins > 0): ?>
                            <?php foreach ($admins as $adm): ?>
                            <?php $isActiveRow = (int)($adm['is_active'] ?? 1) === 1; ?>
                            <tr class="border-b border-gray-50 hover:bg-[#f6f6f6] transition-colors">
                                <td class="py-4 px-6">
                                    <div class="flex items-center gap-3">
                                        <div class="w-12 h-12 bg-[#f6f6f6] border border-gray-100 flex items-center justify-center font-black text-black">
                                            <?= e(mb_substr((string)($adm['full_name'] ?? '?'), 0, 1, 'UTF-8')) ?>
                                        </div>
                                        <div>
                                            <p class="font-bold text-black"><?= e((string)($adm['full_name'] ?? '')) ?></p>
                                            <p class="text-xs text-gray-400">ID: #<?= (int)$adm['id'] ?></p>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-4 px-6">
                                    <p class="text-sm font-semibold text-gray-700 flex items-center gap-2">
                                        <i class="bi bi-envelope text-gray-400"></i>
                                        <?= e((string)($adm['email'] ?? '')) ?>
                                    </p>
                                    <?php if (!empty($adm['phone'])): ?>
                                    <p class="text-xs font-semibold text-gray-500 flex items-center gap-2 mt-1">
                                        <i class="bi bi-phone text-gray-400"></i>
                                        <?= e((string)$adm['phone']) ?>
                                    </p>
                                    <?php endif; ?>
                                </td>
                                <td class="py-4 px-6">
                                    <span class="inline-block border px-3 py-1 text-[10px] tracking-[1px] font-bold uppercase <?= $isActiveRow ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-red-200 bg-red-50 text-red-700' ?>">
                                        <?= $isActiveRow ? 'Active Admin' : 'Disabled' ?>
                                    </span>
                                </td>
                                <td class="py-4 px-6">
                                    <div class="flex items-center justify-center gap-2">
                                        <button type="button"
                                                onclick='openEdit(<?= json_encode($adm, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?>)'
                                                title="Edit"
                                                class="w-8 h-8 flex items-center justify-center border border-gray-200 text-gray-400 hover:border-black hover:text-black transition-all cursor-pointer">
                                            <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                                        </button>
                                        <?php if ((int)$adm['id'] !== $currentAdminId): ?>
                                        <form method="POST" action="<?= e((string)$_SERVER['PHP_SELF']) ?>" class="inline-block m-0 p-0" onsubmit="return confirm('Are you sure you want to delete this admin?');">
                                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="delete_admin" value="<?= (int)$adm['id'] ?>">
                                            <button type="submit" title="Delete" class="w-8 h-8 flex items-center justify-center border border-gray-200 text-gray-400 hover:border-red-500 hover:text-red-500 transition-all bg-transparent cursor-pointer">
                                                <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6l-1 14H6L5 6"></path><path d="M10 11v6"></path><path d="M14 11v6"></path><path d="M9 6V4h6v2"></path></svg>
                                            </button>
                                        </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="4" class="py-16 text-center text-gray-400 font-bold text-sm">
                                    No admin accounts registered yet.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</main>

<div id="adminModal" class="hidden fixed inset-0 z-[99999] flex items-center justify-center p-4 overflow-y-auto">
    <div class="absolute inset-0 bg-black/50" onclick="closeModal()"></div>
    <div class="relative w-full max-w-3xl bg-white p-8 z-10 my-8 max-h-[90vh] flex flex-col">
        <div class="mb-6 flex items-center justify-between border-b border-gray-100 pb-5 shrink-0">
            <div>
                <p id="modal-label" class="text-[10px] tracking-[2px] text-gray-400 font-bold uppercase mb-1">New Admin</p>
                <h4 id="modal-title" class="font-display text-2xl font-black text-black">Add Admin</h4>
            </div>
            <button type="button" onclick="closeModal()" class="w-8 h-8 flex items-center justify-center border border-gray-200 text-gray-400 hover:border-black hover:text-black transition-all cursor-pointer">
                <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
            </button>
        </div>

        <form method="POST" action="<?= e((string)$_SERVER['PHP_SELF']) ?>" id="adminForm" class="overflow-y-auto custom-scrollbar pr-1 flex-1">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="add_admin" id="field-add" value="1">
            <input type="hidden" name="update_admin" id="field-update" value="" disabled>
            <input type="hidden" name="admin_id" id="field-admin-id" value="">

            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 mb-6">
                <div>
                    <label class="field-label">Full Name</label>
                    <input type="text" name="full_name" id="field-full-name" required class="field-input">
                </div>
                <div>
                    <label class="field-label">Phone Number</label>
                    <input type="text" name="phone" id="field-phone" class="field-input">
                </div>
                <div>
                    <label class="field-label">Email Address</label>
                    <input type="email" name="email" id="field-email" required class="field-input">
                </div>
                <div>
                    <label class="field-label" id="pass-label">Password</label>
                    <input type="password" name="password" id="field-password" class="field-input placeholder-slate-400">
                </div>
            </div>

            <div class="mb-6 rounded-2xl border border-gray-100 bg-[#fcfcfc] p-5">
                <label class="flex cursor-pointer items-center gap-3">
                    <input type="checkbox" name="is_active" id="field-is-active" value="1" checked class="w-4 h-4 accent-black">
                    <div>
                        <span class="block text-sm font-bold text-black">Active Admin Account</span>
                        <span class="block text-xs text-gray-500 mt-0.5">Allows signing in to the Gray Walls admin panel</span>
                    </div>
                </label>
            </div>

            <div id="permissions-section" class="mb-6">
                <div class="flex items-center justify-between mb-4">
                    <h5 class="text-sm font-extrabold text-black">System Modules Overview</h5>
                    <div class="flex items-center gap-3 text-xs font-bold">
                        <button type="button" onclick="selectAllPerms(true)" class="text-black hover:underline cursor-pointer">Select All</button>
                        <span class="text-gray-300">|</span>
                        <button type="button" onclick="selectAllPerms(false)" class="text-gray-500 hover:text-black hover:underline cursor-pointer">Deselect All</button>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3" id="permissions-grid"></div>
            </div>

            <div class="flex items-center gap-3 mt-8 pt-4 border-t border-gray-100 sticky bottom-0 bg-white">
                <button type="button" onclick="closeModal()" class="flex-1 rounded-full border border-gray-200 bg-white py-3 text-sm font-bold text-gray-600 transition hover:bg-gray-50 cursor-pointer">
                    Cancel
                </button>
                <button type="submit" id="submit-btn" class="flex-1 rounded-full bg-black py-3 text-sm font-bold text-white shadow-md transition hover:bg-gray-800 cursor-pointer">
                    Save Admin
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    var PERMISSIONS = <?= $permsJson ?>;

    function buildPermissionsGrid(checkedIds) {
        var grid = document.getElementById('permissions-grid');
        grid.innerHTML = '';
        checkedIds = (checkedIds || []).map(function(id) { return parseInt(id, 10); });

        PERMISSIONS.forEach(function (perm) {
            var isChecked = checkedIds.includes(parseInt(perm.id, 10)) ? 'checked' : '';
            grid.innerHTML += `
                <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-gray-100 p-3 hover:bg-[#f6f6f6] transition">
                    <input type="checkbox" name="permissions[]" value="${perm.id}" ${isChecked} class="perm-checkbox w-4 h-4 accent-black">
                    <i class="bi ${perm.icon} text-black text-base shrink-0"></i>
                    <span class="text-xs font-bold text-slate-700 truncate">${perm.display_name}</span>
                </label>`;
        });
    }

    function selectAllPerms(status) {
        document.querySelectorAll('.perm-checkbox').forEach(function(cb) {
            cb.checked = status;
        });
    }

    function openAdd() {
        document.getElementById('modal-label').textContent = 'NEW ADMIN';
        document.getElementById('modal-title').textContent = 'Add Admin';
        document.getElementById('submit-btn').textContent = 'Save Admin';
        document.getElementById('pass-label').textContent = 'Password';
        document.getElementById('field-password').placeholder = '';
        document.getElementById('field-password').required = true;
        document.getElementById('field-full-name').value = '';
        document.getElementById('field-phone').value = '';
        document.getElementById('field-email').value = '';
        document.getElementById('field-password').value = '';
        document.getElementById('field-is-active').checked = true;

        document.getElementById('field-add').disabled = false;
        document.getElementById('field-add').value = '1';
        document.getElementById('field-update').disabled = true;
        document.getElementById('field-update').value = '';

        document.getElementById('field-admin-id').value = '';
        buildPermissionsGrid([]);
        document.getElementById('adminModal').classList.remove('hidden');
    }

    function openEdit(admin) {
        document.getElementById('modal-label').textContent = 'EDIT ADMIN';
        document.getElementById('modal-title').textContent = 'Edit Admin';
        document.getElementById('submit-btn').textContent = 'Save Changes';
        document.getElementById('pass-label').textContent = 'New Password (leave blank to keep current)';
        document.getElementById('field-password').placeholder = '••••••••';
        document.getElementById('field-password').required = false;
        document.getElementById('field-full-name').value = admin.full_name || '';
        document.getElementById('field-phone').value = admin.phone || '';
        document.getElementById('field-email').value = admin.email || '';
        document.getElementById('field-password').value = '';
        document.getElementById('field-is-active').checked = (parseInt(admin.is_active, 10) === 1);

        document.getElementById('field-add').disabled = true;
        document.getElementById('field-add').value = '';
        document.getElementById('field-update').disabled = false;
        document.getElementById('field-update').value = '1';

        document.getElementById('field-admin-id').value = admin.id || '';
        buildPermissionsGrid(admin.perm_ids || []);
        document.getElementById('adminModal').classList.remove('hidden');
    }

    function closeModal() {
        document.getElementById('adminModal').classList.add('hidden');
    }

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
</script>

</body>
</html>