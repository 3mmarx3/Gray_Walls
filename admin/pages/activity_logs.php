<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/page_access.php';

pommy_require_page_access($pdo, 'manage_admins');

$logs = $pdo->query('SELECT * FROM admin_activity_logs ORDER BY id DESC LIMIT 150')->fetchAll(PDO::FETCH_ASSOC);
$page_title = 'Activity Logs';
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Activity Logs — Gray Walls Admin</title>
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
            <p class="text-xs font-bold uppercase tracking-widest text-[#765338]">Security & Audit Trail</p>
            <h2 class="font-display text-4xl font-black text-black">Admin Activity Logs</h2>
        </div>

        <div class="bg-white border border-gray-100 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-[#fcfcfc] text-[10px] tracking-[1px] uppercase tracking-wider text-gray-500 border-b">
                        <tr>
                            <th class="px-4 py-3">Timestamp</th>
                            <th class="px-4 py-3">Admin</th>
                            <th class="px-4 py-3">Action</th>
                            <th class="px-4 py-3">Entity</th>
                            <th class="px-4 py-3">Details</th>
                            <th class="px-4 py-3">IP</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <?php if (!$logs): ?>
                            <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">No activity logged yet.</td></tr>
                        <?php else: foreach ($logs as $l): ?>
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3 text-xs text-gray-500 whitespace-nowrap"><?= e((string)$l['created_at']) ?></td>
                            <td class="px-4 py-3 font-bold"><?= e((string)($l['admin_name'] ?: 'System')) ?></td>
                            <td class="px-4 py-3 font-mono text-xs text-[#765338]"><?= e((string)$l['action']) ?></td>
                            <td class="px-4 py-3 text-xs"><?= e((string)($l['entity_type'] ?? '—')) ?><?= !empty($l['entity_id']) ? ' #' . e((string)$l['entity_id']) : '' ?></td>
                            <td class="px-4 py-3 text-xs text-gray-600"><?= e((string)($l['details'] ?? '')) ?></td>
                            <td class="px-4 py-3 text-xs text-gray-400 font-mono"><?= e((string)($l['ip_address'] ?? '')) ?></td>
                        </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</main>
</body>
</html>
