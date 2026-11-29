<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/page_access.php';
require_once __DIR__ . '/../../includes/tracking/Tracking.php';

pommy_require_page_access($pdo, 'manage_tracking');
$logs = $pdo->query('SELECT * FROM tracking_logs ORDER BY id DESC LIMIT 100')->fetchAll(PDO::FETCH_ASSOC);

$page_title = 'Tracking Logs';
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tracking Logs — Gray Walls Admin</title>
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
        <div>
            <p class="text-xs font-bold uppercase tracking-widest text-[#765338]">Diagnostics & Error History</p>
            <h2 class="font-display text-4xl font-black text-black">Tracking Logs</h2>
            <p class="text-sm text-gray-500 mt-1">All secrets, API tokens, and sensitive payment/customer fields are automatically redacted before logging.</p>
        </div>

        <?php include __DIR__ . '/../includes/tracking_nav.php'; ?>

        <div class="bg-white border border-gray-100 overflow-hidden">
            <table class="w-full text-left text-sm">
                <thead class="bg-[#fcfcfc] text-[10px] tracking-[1px] uppercase tracking-wider text-gray-500 border-b">
                    <tr>
                        <th class="px-4 py-3">Timestamp</th>
                        <th class="px-4 py-3">Integration</th>
                        <th class="px-4 py-3">Event</th>
                        <th class="px-4 py-3">Type</th>
                        <th class="px-4 py-3">Message</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php if (!$logs): ?>
                        <tr><td colspan="5" class="px-4 py-10 text-center text-gray-400">No tracking errors logged.</td></tr>
                    <?php else: foreach ($logs as $l): ?>
                    <tr class="hover:bg-gray-50">
                        <td class="px-4 py-3 text-xs text-gray-500 whitespace-nowrap"><?= e((string)$l['created_at']) ?></td>
                        <td class="px-4 py-3 font-bold text-xs uppercase"><?= e((string)$l['integration_key']) ?></td>
                        <td class="px-4 py-3 font-mono text-xs"><?= e((string)($l['event_name'] ?? '—')) ?></td>
                        <td class="px-4 py-3 text-xs"><span class="px-2 py-0.5 rounded font-bold <?= $l['severity'] === 'error' ? 'bg-red-100 text-red-800' : 'bg-amber-100 text-amber-800' ?>"><?= e((string)$l['error_type']) ?></span></td>
                        <td class="px-4 py-3 text-xs text-gray-700"><?= e((string)$l['message']) ?></td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>
</body>
</html>
