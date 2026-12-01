<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/page_access.php';
require_once __DIR__ . '/../../includes/tracking/DiagnosticService.php';

pommy_require_page_access($pdo, 'manage_tracking');
$health = GrayWallsDiagnosticService::runHealthCheck($pdo);

$page_title = 'Tracking Diagnostics';
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tracking Diagnostics — Gray Walls Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="icon" href="../../logo/gray-walls-G-charcoal.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <script>tailwind.config={theme:{extend:{fontFamily:{display:['Cairo','sans-serif'],body:['Cairo','sans-serif']}}}}</script>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800;900&display=swap" rel="stylesheet">
    <style>body{font-family:'Cairo',sans-serif}</style>
</head>
<body class="bg-[#f5f3ef] text-black overflow-hidden flex h-screen">
<?php include __DIR__ . '/../includes/aside.php'; ?>
<div id="sidebarOverlay" class="hidden fixed inset-0 bg-black/60 z-40 md:hidden"></div>
<main class="flex-1 flex flex-col h-full overflow-hidden">
    <?php include __DIR__ . '/../includes/header.php'; ?>
    <div class="flex-1 overflow-y-auto p-6 md:p-10 space-y-6">
        <div class="flex items-end justify-between gap-4">
            <div>
                <p class="text-xs font-bold uppercase tracking-widest text-[#765338]">Verification & Health Checks</p>
                <h2 class="font-display text-4xl font-black text-black">Tracking Diagnostics</h2>
                <p class="text-sm text-gray-500 mt-1">Verifies ID formats, enabled state, DataLayer presence, secret protection, and purchase conversion wiring.</p>
            </div>
            <a href="test.php" class="px-5 py-2.5 bg-black text-white text-xs font-bold uppercase hover:bg-gray-800 transition-colors">Re-run Diagnostics</a>
        </div>

        <?php include __DIR__ . '/../includes/tracking_nav.php'; ?>

        <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-4">
            <?php foreach ($health as $key => $res):
                $st = (string)($res['status'] ?? 'not_configured');
                switch ($st) {
                    case 'pass':
                        $badge = 'bg-emerald-100 text-emerald-800';
                        break;
                    case 'fail':
                        $badge = 'bg-red-100 text-red-800';
                        break;
                    case 'warning':
                        $badge = 'bg-amber-100 text-amber-800';
                        break;
                    default:
                        $badge = 'bg-gray-100 text-gray-600';
                        break;
                }
            ?>
            <div class="bg-white border border-gray-100 p-5 space-y-2">
                <div class="flex items-center justify-between">
                    <span class="font-black text-sm uppercase"><?= e(str_replace('_', ' ', (string)$key)) ?></span>
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold uppercase <?= $badge ?>"><?= e($st) ?></span>
                </div>
                <p class="text-xs text-gray-600 leading-relaxed"><?= e((string)($res['message'] ?? '')) ?></p>
                <div class="text-[10px] text-gray-400">Checked: <?= e((string)($res['checked_at'] ?? '')) ?></div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</main>
</body>
</html>
