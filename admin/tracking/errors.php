<?php
/**
 * GARBALIA Admin — Tracking Error Center & Failure Diagnostics
 * Centralized dashboard for inspecting tracking errors, API delivery exceptions,
 * and retrying failed server-side and queued events.
 */

require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/page_access.php';
require_once __DIR__ . '/../includes/csrf_helper.php';
require_once __DIR__ . '/../../includes/tracking/Tracking.php';

pommy_require_page_access($pdo, 'manage_tracking');
GarbaliaTracking::init($pdo);

// 1. Error Aggregations
$failedEventsCount = (int)$pdo->query("SELECT COUNT(*) FROM tracking_events_log WHERE delivery_status = 'failed'")->fetchColumn();
$failedPurchasesCount = (int)$pdo->query("SELECT COUNT(*) FROM tracking_purchase_deliveries WHERE purchase_event_status = 'failed' OR meta_status = 'failed' OR tiktok_status = 'failed' OR ga4_status = 'failed'")->fetchColumn();
$queueFailedCount = (int)$pdo->query("SELECT COUNT(*) FROM tracking_event_queue WHERE status = 'failed'")->fetchColumn();
$queuePendingCount = (int)$pdo->query("SELECT COUNT(*) FROM tracking_event_queue WHERE status = 'pending'")->fetchColumn();

// Platform specific errors
$metaErrors = (int)$pdo->query("SELECT COUNT(*) FROM tracking_purchase_deliveries WHERE meta_status = 'failed'")->fetchColumn();
$tiktokErrors = (int)$pdo->query("SELECT COUNT(*) FROM tracking_purchase_deliveries WHERE tiktok_status = 'failed'")->fetchColumn();
$ga4Errors = (int)$pdo->query("SELECT COUNT(*) FROM tracking_purchase_deliveries WHERE ga4_status = 'failed'")->fetchColumn();

// Fetch Recent Failed Events
$stmtFailedEvents = $pdo->query("
    SELECT id, event_id, event_name, event_source, page_url, transaction_id, order_id, error_details, created_at 
    FROM tracking_events_log 
    WHERE delivery_status = 'failed' OR error_details IS NOT NULL 
    ORDER BY id DESC 
    LIMIT 20
");
$recentFailedEvents = $stmtFailedEvents->fetchAll(PDO::FETCH_ASSOC);

// Fetch Failed / Retrying Queue Items
$stmtQueueFailed = $pdo->query("
    SELECT id, event_name, event_id, order_id, destination, status, attempts, max_attempts, last_error, scheduled_at, created_at 
    FROM tracking_event_queue 
    WHERE status IN ('failed', 'processing') OR attempts > 0 
    ORDER BY id DESC 
    LIMIT 20
");
$recentQueueFailed = $stmtQueueFailed->fetchAll(PDO::FETCH_ASSOC);

$csrfToken = pommy_csrf_token();
$page_title = 'Error Center';
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tracking Error Center — GARBALIA Admin</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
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
        .custom-scrollbar::-webkit-scrollbar { height: 5px; }
        .custom-scrollbar::-webkit-scrollbar-track { background: #f5f3ef; }
        .custom-scrollbar::-webkit-scrollbar-thumb { background: #d1d5db; }
    </style>
</head>
<body class="bg-[#f5f3ef] text-black overflow-hidden flex h-screen">

<?php include __DIR__ . '/../includes/aside.php'; ?>
<div id="sidebarOverlay" class="hidden fixed inset-0 bg-black/60 z-40 md:hidden"></div>

<main class="flex-1 flex flex-col h-full overflow-hidden">
    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="flex-1 overflow-y-auto p-6 md:p-10 custom-scrollbar">
        <!-- Header -->
        <div class="mb-8 flex flex-col md:flex-row md:items-end justify-between gap-4">
            <div>
                <div class="flex items-center gap-2 mb-1">
                    <span class="inline-block w-2.5 h-2.5 rounded-full <?= ($failedEventsCount > 0 || $queueFailedCount > 0) ? 'bg-red-500 animate-pulse' : 'bg-emerald-500' ?>"></span>
                    <span class="text-xs font-bold uppercase tracking-widest text-gray-500">Incident Diagnostics & Reliability</span>
                </div>
                <h2 class="font-display text-4xl font-black text-black">Tracking Error Center</h2>
                <p class="text-sm text-gray-500 font-bold mt-1">Detailed breakdown of delivery exceptions, failed API requests, and automated backoff retries</p>
            </div>

            <div class="flex items-center gap-3">
                <button onclick="processQueueNow(this)" class="px-5 py-2.5 bg-black text-white hover:bg-gray-800 text-xs font-bold uppercase tracking-wider transition-colors flex items-center gap-2">
                    <i class="bi bi-arrow-clockwise"></i> Retry All Queue Items
                </button>
            </div>
        </div>

        <!-- Sub Navigation Tabs -->
        <?php include __DIR__ . '/../includes/tracking_nav.php'; ?>

        <!-- Error Summary Metric Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-8">
            <div class="bg-white border border-gray-100 p-6">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-wider">Failed Logged Events</p>
                <div class="mt-3 flex items-end justify-between">
                    <h3 class="text-3xl font-black <?= $failedEventsCount > 0 ? 'text-red-600' : 'text-black' ?>"><?= $failedEventsCount ?></h3>
                    <span class="text-xs font-bold px-2 py-0.5 rounded <?= $failedEventsCount > 0 ? 'bg-red-50 text-red-700' : 'bg-gray-100 text-gray-500' ?>">
                        <?= $failedEventsCount > 0 ? 'Attention Needed' : 'Nominal' ?>
                    </span>
                </div>
                <p class="text-[11px] text-gray-400 mt-2">Browser & server dispatch errors</p>
            </div>

            <div class="bg-white border border-gray-100 p-6">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-wider">Failed CAPI Purchases</p>
                <div class="mt-3 flex items-end justify-between">
                    <h3 class="text-3xl font-black <?= $failedPurchasesCount > 0 ? 'text-amber-600' : 'text-black' ?>"><?= $failedPurchasesCount ?></h3>
                    <span class="text-xs font-bold px-2 py-0.5 rounded <?= $failedPurchasesCount > 0 ? 'bg-amber-50 text-amber-700' : 'bg-gray-100 text-gray-500' ?>">
                        Meta: <?= $metaErrors ?> | TT: <?= $tiktokErrors ?>
                    </span>
                </div>
                <p class="text-[11px] text-gray-400 mt-2">Server purchase delivery failures</p>
            </div>

            <div class="bg-white border border-gray-100 p-6">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-wider">Queue In Retry Backoff</p>
                <div class="mt-3 flex items-end justify-between">
                    <h3 class="text-3xl font-black <?= $queueFailedCount > 0 ? 'text-red-600' : 'text-black' ?>"><?= $queueFailedCount ?></h3>
                    <span class="text-xs font-bold px-2 py-0.5 rounded bg-blue-50 text-blue-700">
                        Pending: <?= $queuePendingCount ?>
                    </span>
                </div>
                <p class="text-[11px] text-gray-400 mt-2">Exponential backoff retry cycle</p>
            </div>

            <div class="bg-white border border-gray-100 p-6">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-wider">GTM Container Health</p>
                <div class="mt-3 flex items-end justify-between">
                    <h3 class="text-2xl font-black text-black"><?= GarbaliaTracking::isGtmContainerExpected() ? 'Verified' : 'Mismatch' ?></h3>
                    <span class="text-xs font-bold px-2 py-0.5 rounded <?= GarbaliaTracking::isGtmContainerExpected() ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' ?>">
                        <?= GarbaliaTracking::EXPECTED_GTM_CONTAINER_ID ?>
                    </span>
                </div>
                <p class="text-[11px] text-gray-400 mt-2">Central tag deployment container</p>
            </div>
        </div>

        <!-- Failure Tables Grid -->
        <div class="grid grid-cols-1 gap-8 mb-10">
            <!-- Table 1: Failed Logged Events -->
            <div class="bg-white border border-gray-100">
                <div class="p-6 border-b border-gray-100 flex items-center justify-between">
                    <div>
                        <h3 class="text-base font-black text-black uppercase tracking-wider flex items-center gap-2">
                            <i class="bi bi-shield-x text-red-600"></i> Event Dispatch Errors
                        </h3>
                        <p class="text-xs text-gray-500 font-bold mt-0.5">Events with error status or reported API rejection</p>
                    </div>
                </div>

                <?php if (empty($recentFailedEvents)): ?>
                    <div class="p-12 text-center text-gray-400">
                        <i class="bi bi-check-circle text-4xl text-emerald-500 mb-2 block"></i>
                        <p class="text-sm font-bold text-black">Zero Active Event Failures</p>
                        <p class="text-xs text-gray-500 mt-1">All browser and server-side tracking events have been delivered without uncaught exceptions.</p>
                    </div>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="border-b border-gray-100 bg-gray-50/50 text-[11px] font-black uppercase tracking-wider text-gray-500">
                                    <th class="py-3 px-6">Event ID</th>
                                    <th class="py-3 px-6">Name</th>
                                    <th class="py-3 px-6">Source</th>
                                    <th class="py-3 px-6">Error Reason</th>
                                    <th class="py-3 px-6">Timestamp</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 text-xs font-bold">
                                <?php foreach ($recentFailedEvents as $fe): ?>
                                    <tr class="hover:bg-gray-50/80 transition-colors">
                                        <td class="py-4 px-6 font-mono text-gray-600"><?= htmlspecialchars($fe['event_id']) ?></td>
                                        <td class="py-4 px-6 font-black text-black"><?= htmlspecialchars($fe['event_name']) ?></td>
                                        <td class="py-4 px-6">
                                            <span class="inline-block px-2 py-0.5 text-[10px] uppercase font-black tracking-wider bg-gray-100 text-gray-700">
                                                <?= htmlspecialchars($fe['event_source']) ?>
                                            </span>
                                        </td>
                                        <td class="py-4 px-6 text-red-600 font-mono text-[11px] max-w-md truncate">
                                            <?= htmlspecialchars($fe['error_details'] ?? 'Unspecified API failure') ?>
                                        </td>
                                        <td class="py-4 px-6 text-gray-400 whitespace-nowrap"><?= htmlspecialchars($fe['created_at']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Table 2: Queue Retries & Backoff Status -->
            <div class="bg-white border border-gray-100">
                <div class="p-6 border-b border-gray-100 flex items-center justify-between">
                    <div>
                        <h3 class="text-base font-black text-black uppercase tracking-wider flex items-center gap-2">
                            <i class="bi bi-clock-history text-amber-600"></i> Queue Reliability & Retry Backoff
                        </h3>
                        <p class="text-xs text-gray-500 font-bold mt-0.5">Asynchronous queue items currently undergoing exponential backoff retries</p>
                    </div>
                </div>

                <?php if (empty($recentQueueFailed)): ?>
                    <div class="p-12 text-center text-gray-400">
                        <i class="bi bi-inbox text-4xl text-gray-300 mb-2 block"></i>
                        <p class="text-sm font-bold text-black">Queue is Clear</p>
                        <p class="text-xs text-gray-500 mt-1">No items currently stalled or waiting in error retry backoff.</p>
                    </div>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="border-b border-gray-100 bg-gray-50/50 text-[11px] font-black uppercase tracking-wider text-gray-500">
                                    <th class="py-3 px-6">Queue ID</th>
                                    <th class="py-3 px-6">Event</th>
                                    <th class="py-3 px-6">Order ID</th>
                                    <th class="py-3 px-6">Attempts</th>
                                    <th class="py-3 px-6">Next Scheduled</th>
                                    <th class="py-3 px-6">Last Reported Error</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 text-xs font-bold">
                                <?php foreach ($recentQueueFailed as $qf): ?>
                                    <tr class="hover:bg-gray-50/80 transition-colors">
                                        <td class="py-4 px-6 font-mono text-gray-600">#<?= $qf['id'] ?></td>
                                        <td class="py-4 px-6 text-black"><?= htmlspecialchars($qf['event_name']) ?></td>
                                        <td class="py-4 px-6">
                                            <?= $qf['order_id'] ? '#' . str_pad($qf['order_id'], 5, '0', STR_PAD_LEFT) : '—' ?>
                                        </td>
                                        <td class="py-4 px-6">
                                            <span class="inline-block px-2 py-0.5 text-[10px] font-black <?= $qf['attempts'] >= $qf['max_attempts'] ? 'bg-red-100 text-red-800' : 'bg-amber-100 text-amber-800' ?>">
                                                <?= $qf['attempts'] ?> / <?= $qf['max_attempts'] ?>
                                            </span>
                                        </td>
                                        <td class="py-4 px-6 text-gray-600 font-mono text-[11px] whitespace-nowrap">
                                            <?= htmlspecialchars($qf['scheduled_at']) ?>
                                        </td>
                                        <td class="py-4 px-6 text-red-600 font-mono text-[11px] max-w-sm truncate">
                                            <?= htmlspecialchars($qf['last_error'] ?? 'Pending initial attempt') ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Troubleshooting Reference Guide -->
        <div class="bg-white border border-gray-100 p-8 mb-8">
            <h3 class="text-base font-black text-black uppercase tracking-wider mb-4 flex items-center gap-2">
                <i class="bi bi-journal-text text-gray-700"></i> Platform Error Resolution Guide
            </h3>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 text-xs">
                <div class="bg-gray-50 p-4 border border-gray-100">
                    <h5 class="font-bold text-black mb-1 flex items-center gap-1.5"><i class="bi bi-facebook text-indigo-600"></i> Meta CAPI (Code 100/190)</h5>
                    <p class="text-gray-600 leading-relaxed mb-2">Typically caused by expired System User access token or incorrect dataset/pixel ID.</p>
                    <span class="font-bold text-gray-900 block">Resolution:</span>
                    <span class="text-gray-500">Generate a fresh permanent token in Business Settings &gt; System Users and update Pixel Management.</span>
                </div>

                <div class="bg-gray-50 p-4 border border-gray-100">
                    <h5 class="font-bold text-black mb-1 flex items-center gap-1.5"><i class="bi bi-tiktok text-black"></i> TikTok Events API (40001)</h5>
                    <p class="text-gray-600 leading-relaxed mb-2">Occurs when pixel_code does not match the TikTok Ad Account or token has insufficient permissions.</p>
                    <span class="font-bold text-gray-900 block">Resolution:</span>
                    <span class="text-gray-500">Verify pixel code format (16 characters) and re-copy token from TikTok Events Manager.</span>
                </div>

                <div class="bg-gray-50 p-4 border border-gray-100">
                    <h5 class="font-bold text-black mb-1 flex items-center gap-1.5"><i class="bi bi-bar-chart-line text-amber-600"></i> GA4 Measurement Protocol</h5>
                    <p class="text-gray-600 leading-relaxed mb-2">Live endpoint returns 204 No Content. Debug endpoint validates missing client_id or invalid timestamps.</p>
                    <span class="font-bold text-gray-900 block">Resolution:</span>
                    <span class="text-gray-500">Ensure api_secret is valid under GA4 Admin &gt; Data Streams &gt; Measurement Protocol API secrets.</span>
                </div>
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
        sidebar.classList.add('flex','fixed','inset-y-0','left-0','z-50');
        if (overlay) overlay.classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
    }

    function closeSidebar() {
        if (!sidebar) return;
        sidebar.classList.add('hidden');
        sidebar.classList.remove('flex','fixed','inset-y-0','left-0','z-50');
        if (overlay) overlay.classList.add('hidden');
        document.body.classList.remove('overflow-hidden');
    }

    if (openBtn) openBtn.addEventListener('click', openSidebar);
    if (closeBtn) closeBtn.addEventListener('click', closeSidebar);
    if (overlay) overlay.addEventListener('click', closeSidebar);

    function processQueueNow(btn) {
        const orig = btn.innerHTML;
        btn.innerHTML = '<i class="bi bi-arrow-repeat animate-spin"></i> Processing...';
        btn.disabled = true;

        fetch('../api/tracking_api.php?action=process_queue', { method: 'POST' })
            .then(r => r.json())
            .then(d => {
                btn.innerHTML = orig;
                btn.disabled = false;
                if (d.ok) {
                    alert('Queue processing finished: ' + d.result.processed + ' processed, ' + d.result.success + ' succeeded, ' + d.result.failed + ' failed.');
                    window.location.reload();
                } else {
                    alert('Error: ' + (d.error || 'Failed to process queue'));
                }
            })
            .catch(err => {
                btn.innerHTML = orig;
                btn.disabled = false;
                alert('Connection failure: ' + err.message);
            });
    }
</script>
</body>
</html>
