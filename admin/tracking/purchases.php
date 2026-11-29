<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/page_access.php';
require_once __DIR__ . '/../../includes/tracking/Tracking.php';

pommy_require_page_access($pdo, 'manage_tracking');
GrayWallsTracking::init($pdo);

$orders = $pdo->query("
    SELECT o.id, o.order_number, o.full_name, o.grand_total, o.status, o.created_at,
           (SELECT COUNT(*) FROM tracking_events_log tel WHERE tel.event_name = 'purchase' AND (tel.order_id = o.id OR tel.order_number = o.order_number)) AS tracked_count
    FROM orders o
    ORDER BY o.id DESC
    LIMIT 50
")->fetchAll(PDO::FETCH_ASSOC);

$page_title = 'Conversion Tracking';
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Conversion Tracking — Gray Walls Admin</title>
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
            <p class="text-xs font-bold uppercase tracking-widest text-[#765338]">Purchase & Lead Attribution</p>
            <h2 class="font-display text-4xl font-black text-black">Conversion Tracking Monitor</h2>
            <p class="text-sm text-gray-500 mt-1">Purchase conversions are dispatched strictly after order confirmation on <code>pages/order_receipt.php</code> with event deduplication IDs.</p>
        </div>

        <?php include __DIR__ . '/../includes/tracking_nav.php'; ?>

        <div class="bg-white border border-gray-100 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-[#fcfcfc] text-[10px] tracking-[1px] uppercase tracking-wider text-gray-500 border-b">
                        <tr>
                            <th class="px-4 py-3">Order #</th>
                            <th class="px-4 py-3">Customer</th>
                            <th class="px-4 py-3">Total (EGP)</th>
                            <th class="px-4 py-3">Order Status</th>
                            <th class="px-4 py-3">Purchase Event Tracked</th>
                            <th class="px-4 py-3">Date</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <?php foreach ($orders as $o): ?>
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3 font-mono font-bold text-xs"><?= e((string)$o['order_number']) ?></td>
                            <td class="px-4 py-3 font-bold"><?= e((string)$o['full_name']) ?></td>
                            <td class="px-4 py-3 font-bold"><?= number_format((float)$o['grand_total'], 2) ?></td>
                            <td class="px-4 py-3 text-xs"><?= e((string)$o['status']) ?></td>
                            <td class="px-4 py-3">
                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold <?= (int)$o['tracked_count'] > 0 ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-100 text-gray-500' ?>">
                                    <?= (int)$o['tracked_count'] > 0 ? ('Tracked (' . (int)$o['tracked_count'] . ')') : 'Not Tracked' ?>
                                </span>
                            </td>
                            <td class="px-4 py-3 text-xs text-gray-400"><?= e((string)$o['created_at']) ?></td>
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
