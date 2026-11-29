<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/page_access.php';
require_once __DIR__ . '/../../includes/tracking/Tracking.php';

pommy_require_page_access($pdo, 'manage_tracking');
GrayWallsTracking::init($pdo);

$integrations = $pdo->query('SELECT * FROM tracking_integrations ORDER BY id ASC')->fetchAll(PDO::FETCH_ASSOC);
$enabledCount = 0;
$configuredCount = 0;
foreach ($integrations as $int) {
    if ((int)$int['is_enabled'] === 1) $enabledCount++;
    if ((int)$int['is_configured'] === 1) $configuredCount++;
}

$eventsEnabled = (int)$pdo->query('SELECT COUNT(*) FROM tracking_events WHERE is_enabled = 1')->fetchColumn();
$eventsLogged = (int)$pdo->query('SELECT COUNT(*) FROM tracking_events_log')->fetchColumn();
$errorLogs = (int)$pdo->query("SELECT COUNT(*) FROM tracking_logs WHERE severity = 'error'")->fetchColumn();

$page_title = 'Tracking Overview';
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tracking Overview — Gray Walls Admin</title>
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
        <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
            <div>
                <p class="text-xs font-bold uppercase tracking-widest text-[#765338]">Marketing & Analytics Infrastructure</p>
                <h2 class="font-display text-4xl font-black text-black">Tracking & Pixels Overview</h2>
                <p class="text-sm text-gray-500 mt-1">All pixel integrations are prepared and ready for your live IDs and server tokens. No credentials are hardcoded.</p>
            </div>
            <a href="settings.php" class="px-5 py-2.5 bg-black text-white text-xs font-bold uppercase hover:bg-gray-800 transition-colors">Configure Pixels →</a>
        </div>

        <?php include __DIR__ . '/../includes/tracking_nav.php'; ?>

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-white border border-gray-100 p-5">
                <div class="text-xs font-bold uppercase text-gray-400">Configured Integrations</div>
                <div class="font-display text-4xl font-black text-black mt-1"><?= $configuredCount ?> / <?= count($integrations) ?></div>
            </div>
            <div class="bg-white border border-gray-100 p-5">
                <div class="text-xs font-bold uppercase text-gray-400">Active Integrations</div>
                <div class="font-display text-4xl font-black text-black mt-1 text-emerald-700"><?= $enabledCount ?></div>
            </div>
            <div class="bg-white border border-gray-100 p-5">
                <div class="text-xs font-bold uppercase text-gray-400">Enabled Events</div>
                <div class="font-display text-4xl font-black text-black mt-1"><?= $eventsEnabled ?></div>
            </div>
            <div class="bg-white border border-gray-100 p-5">
                <div class="text-xs font-bold uppercase text-gray-400">Recorded Events / Errors</div>
                <div class="font-display text-4xl font-black text-black mt-1"><?= $eventsLogged ?> <span class="text-sm font-bold text-red-600">/ <?= $errorLogs ?></span></div>
            </div>
        </div>

        <div class="bg-white border border-gray-100 overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100 font-black text-sm uppercase tracking-wider">Integration Status</div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-[#fcfcfc] text-[10px] tracking-[1px] uppercase tracking-wider text-gray-500 border-b">
                        <tr>
                            <th class="px-4 py-3">Integration</th>
                            <th class="px-4 py-3">Category</th>
                            <th class="px-4 py-3">Configured</th>
                            <th class="px-4 py-3">Enabled</th>
                            <th class="px-4 py-3">Last Tested</th>
                            <th class="px-4 py-3 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <?php foreach ($integrations as $int): ?>
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3 font-bold"><?= e((string)$int['name']) ?></td>
                            <td class="px-4 py-3 text-xs uppercase text-gray-500"><?= e((string)$int['category']) ?></td>
                            <td class="px-4 py-3"><span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold <?= (int)$int['is_configured'] === 1 ? 'bg-blue-100 text-blue-800' : 'bg-gray-100 text-gray-500' ?>"><?= (int)$int['is_configured'] === 1 ? 'Configured' : 'Awaiting ID' ?></span></td>
                            <td class="px-4 py-3"><span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold <?= (int)$int['is_enabled'] === 1 ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-100 text-gray-500' ?>"><?= (int)$int['is_enabled'] === 1 ? 'Enabled' : 'Disabled' ?></span></td>
                            <td class="px-4 py-3 text-xs text-gray-500"><?= e((string)($int['last_tested_at'] ?? 'Not tested yet')) ?></td>
                            <td class="px-4 py-3 text-right"><a href="settings.php" class="text-xs font-bold text-[#765338] hover:underline">Configure</a></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</main>
</body>
</html>
