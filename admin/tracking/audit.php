<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/page_access.php';
require_once __DIR__ . '/../../includes/tracking/AuditService.php';

pommy_require_page_access($pdo, 'manage_tracking');
$results = GrayWallsAuditService::scanAll($pdo, false);

$page_title = 'Tracking Audit';
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tracking Audit — Gray Walls Admin</title>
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
                <p class="text-xs font-bold uppercase tracking-widest text-[#765338]">Storefront Coverage</p>
                <h2 class="font-display text-4xl font-black text-black">Website Tracking Route Audit</h2>
            </div>
            <a href="../api/tracking_api.php?action=export_audit_csv" class="px-4 py-2 bg-white border border-gray-300 text-xs font-bold uppercase rounded">Export CSV</a>
        </div>

        <?php include __DIR__ . '/../includes/tracking_nav.php'; ?>

        <div class="bg-white border border-gray-100 overflow-hidden">
            <table class="w-full text-left text-sm">
                <thead class="bg-[#fcfcfc] text-[10px] tracking-[1px] uppercase tracking-wider text-gray-500 border-b">
                    <tr>
                        <th class="px-4 py-3">Route</th>
                        <th class="px-4 py-3">Page</th>
                        <th class="px-4 py-3">Expected Events</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Notes</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php foreach ($results as $r): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3 font-mono text-xs"><?= e((string)$r['route']) ?></td>
                        <td class="px-4 py-3 font-bold"><?= e((string)$r['label']) ?></td>
                        <td class="px-4 py-3 font-mono text-xs text-[#765338]"><?= e((string)$r['expected_events']) ?></td>
                        <td class="px-4 py-3"><span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold uppercase <?= $r['status'] === 'pass' ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800' ?>"><?= e((string)$r['status']) ?></span></td>
                        <td class="px-4 py-3 text-xs text-gray-600"><?= e((string)$r['notes']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>
</body>
</html>
