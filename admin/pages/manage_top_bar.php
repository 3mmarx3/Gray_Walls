<?php
require_once '../config/db.php';
require_once '../includes/page_access.php';
require_once '../includes/csrf_helper.php';

pommy_require_super_admin($pdo);

$current_admin_id = $_SESSION['admin_id'] ?? 0;
$is_super_admin = pommy_is_super_admin($pdo, $current_admin_id);
$success_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['top_bar_announcement'])) {
    pommy_require_csrf('POST');
    $announcement = trim($_POST['top_bar_announcement']);
    $stmt_update = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('top_bar_announcement', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
    $stmt_update->execute([$announcement, $announcement]);
    $success_message = 'تم حفظ الإعدادات بنجاح.';
}

$stmt_get = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'top_bar_announcement'");
$stmt_get->execute();
$current_announcement = $stmt_get->fetchColumn();

if (!$current_announcement) {
    $current_announcement = 'اشتري اتنين واحصل على شحن مجاني من Poomy Kids';
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>إدارة الشريط العلوي — GARBALIA</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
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

<?php include '../includes/aside.php'; ?>
<div id="sidebarOverlay" class="hidden fixed inset-0 bg-black/60 z-40 md:hidden"></div>

<main class="flex-1 flex flex-col h-full overflow-hidden">
    
    <?php include '../includes/header.php'; ?>

    <div class="flex-1 overflow-y-auto p-6 md:p-10 custom-scrollbar">
        <div class="mb-10 flex flex-col md:flex-row md:items-end justify-between gap-4">
            <div>
                <h2 class="font-display text-4xl font-black text-black mb-1">الإعدادات العامة</h2>
                <p class="text-sm text-gray-500 font-bold">إدارة رسالة شريط الإعلانات العلوي في المتجر</p>
            </div>
        </div>

        <?php if ($success_message): ?>
            <div class="mb-6 bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded text-sm font-bold flex items-center gap-3">
                <i class="bi bi-check-circle-fill text-lg"></i>
                <?php echo htmlspecialchars($success_message); ?>
            </div>
        <?php endif; ?>

        <div class="bg-white border border-gray-100">
            <div class="p-6 md:p-8 border-b border-gray-100 flex items-center justify-between">
                <div>
                    <p class="text-[10px] tracking-[2px] text-gray-400 font-bold uppercase mb-1">Top Bar</p>
                    <h3 class="font-display text-2xl font-black text-black">شريط الإعلانات العلوي</h3>
                </div>
            </div>

            <div class="p-6 md:p-8">
                <form method="POST" action="manage_top_bar.php" class="space-y-6">
                    <?php echo pommy_csrf_input(); ?>
                    <div>
                        <label for="top_bar_announcement" class="field-label">نص الإعلان للعملاء</label>
                        <input type="text" id="top_bar_announcement" name="top_bar_announcement" value="<?php echo htmlspecialchars($current_announcement); ?>" class="field-input" required>
                    </div>

                    <div class="flex items-center justify-end pt-4 border-t border-gray-100">
                        <button type="submit" class="px-8 py-3 bg-black text-white text-xs tracking-[1px] font-bold uppercase hover:bg-gray-800 transition-colors">
                            حفظ التغييرات
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</main>

<script>
    const sidebar  = document.getElementById('adminSidebar');
    const overlay  = document.getElementById('sidebarOverlay');
    const openBtn  = document.getElementById('mobileMenuBtn');
    const closeBtn = document.getElementById('closeSidebarBtn');

    function openSidebar() {
        if (!sidebar) return;
        sidebar.classList.remove('hidden');
        sidebar.classList.add('flex','fixed','inset-y-0','right-0','z-50');
        if (overlay) overlay.classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
    }

    function closeSidebar() {
        if (!sidebar) return;
        sidebar.classList.add('hidden');
        sidebar.classList.remove('flex','fixed','inset-y-0','right-0','z-50');
        if (overlay) overlay.classList.add('hidden');
        document.body.classList.remove('overflow-hidden');
    }

    if (openBtn) openBtn.addEventListener('click', openSidebar);
    if (closeBtn) closeBtn.addEventListener('click', closeSidebar);
    if (overlay) overlay.addEventListener('click', closeSidebar);
</script>

</body>
</html>