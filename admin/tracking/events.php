<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/page_access.php';
require_once __DIR__ . '/../includes/csrf_helper.php';
require_once __DIR__ . '/../../includes/tracking/Tracking.php';

pommy_require_page_access($pdo, 'manage_tracking');
GrayWallsTracking::init($pdo);

$successMsg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_event') {
    pommy_require_csrf('POST');
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0) {
        $pdo->prepare('UPDATE tracking_events SET is_enabled = IF(is_enabled=1, 0, 1) WHERE id = ?')->execute([$id]);
        gwLogActivity($pdo, 'toggle_tracking_event', 'tracking_events', (string)$id);
        $successMsg = 'Event status updated.';
    }
}

$events = $pdo->query('SELECT * FROM tracking_events ORDER BY id ASC')->fetchAll(PDO::FETCH_ASSOC);
$recentLog = $pdo->query('SELECT * FROM tracking_events_log ORDER BY id DESC LIMIT 30')->fetchAll(PDO::FETCH_ASSOC);

$page_title = 'Events Manager';
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Events Manager — Gray Walls Admin</title>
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
            <p class="text-xs font-bold uppercase tracking-widest text-[#765338]">Event Controls</p>
            <h2 class="font-display text-4xl font-black text-black">Events Manager</h2>
            <p class="text-sm text-gray-500 mt-1">Enable or disable individual storefront events across GTM, GA4, Meta, TikTok, Google Ads, and Pinterest.</p>
        </div>

        <?php include __DIR__ . '/../includes/tracking_nav.php'; ?>
        <?php if ($successMsg): ?><div class="p-4 bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-bold rounded"><?= e($successMsg) ?></div><?php endif; ?>

        <div class="bg-white border border-gray-100 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-[#fcfcfc] text-[10px] tracking-[1px] uppercase tracking-wider text-gray-500 border-b">
                        <tr>
                            <th class="px-4 py-3">Event Name</th>
                            <th class="px-4 py-3">Category</th>
                            <th class="px-4 py-3">Trigger</th>
                            <th class="px-4 py-3">Destinations</th>
                            <th class="px-4 py-3">Count / Last Fired</th>
                            <th class="px-4 py-3 text-right">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <?php foreach ($events as $ev): ?>
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3 font-mono font-bold text-xs text-black"><?= e((string)$ev['event_name']) ?></td>
                            <td class="px-4 py-3 text-xs uppercase text-gray-500"><?= e((string)$ev['event_category']) ?></td>
                            <td class="px-4 py-3 text-xs text-gray-600"><?= e((string)$ev['trigger_description']) ?></td>
                            <td class="px-4 py-3 text-xs font-mono text-[#765338]"><?= e((string)$ev['destinations']) ?></td>
                            <td class="px-4 py-3 text-xs">
                                <b><?= (int)$ev['trigger_count'] ?></b>
                                <span class="text-gray-400 block"><?= e((string)($ev['last_triggered_at'] ?? 'Never')) ?></span>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <form method="POST" class="inline">
                                    <?= pommy_csrf_input() ?>
                                    <input type="hidden" name="action" value="toggle_event">
                                    <input type="hidden" name="id" value="<?= (int)$ev['id'] ?>">
                                    <button type="submit" class="px-3 py-1 rounded-full text-xs font-bold cursor-pointer <?= (int)$ev['is_enabled'] === 1 ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-200 text-gray-600' ?>"><?= (int)$ev['is_enabled'] === 1 ? 'Enabled' : 'Disabled' ?></button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white border border-gray-100 overflow-hidden">
            <div class="px-6 py-4 border-b font-black text-sm uppercase tracking-wider">Recent Recorded Events (<?= count($recentLog) ?>)</div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-gray-50 text-gray-500 uppercase border-b">
                        <tr>
                            <th class="px-4 py-2.5">Event ID</th>
                            <th class="px-4 py-2.5">Event</th>
                            <th class="px-4 py-2.5">Source</th>
                            <th class="px-4 py-2.5">Value</th>
                            <th class="px-4 py-2.5">URL</th>
                            <th class="px-4 py-2.5">Time</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <?php if (!$recentLog): ?>
                            <tr><td colspan="6" class="px-4 py-8 text-center text-gray-400">No storefront events recorded yet.</td></tr>
                        <?php else: foreach ($recentLog as $rl): ?>
                        <tr>
                            <td class="px-4 py-2.5 font-mono text-gray-500"><?= e((string)$rl['event_id']) ?></td>
                            <td class="px-4 py-2.5 font-mono font-bold"><?= e((string)$rl['event_name']) ?></td>
                            <td class="px-4 py-2.5"><?= e((string)$rl['source']) ?> / <?= e((string)$rl['platform']) ?></td>
                            <td class="px-4 py-2.5"><?= $rl['event_value'] !== null ? e((string)$rl['event_value']) . ' ' . e((string)$rl['currency']) : '—' ?></td>
                            <td class="px-4 py-2.5 truncate max-w-xs"><?= e((string)($rl['page_url'] ?? '')) ?></td>
                            <td class="px-4 py-2.5 text-gray-400"><?= e((string)$rl['created_at']) ?></td>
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
