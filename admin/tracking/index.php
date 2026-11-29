<?php
/**
 * GARBALIA Admin — Tracking & Pixels Control Center (Overview)
 */

require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/page_access.php';
require_once __DIR__ . '/../includes/csrf_helper.php';
require_once __DIR__ . '/../../includes/tracking/Tracking.php';
require_once __DIR__ . '/../../includes/tracking/DiagnosticService.php';

pommy_require_page_access($pdo, 'manage_tracking');
GarbaliaTracking::init($pdo);

$current_admin_id = (int)($_SESSION['admin_id'] ?? 0);
$is_super_admin   = pommy_is_super_admin($pdo, $current_admin_id);

// Stats
$totalEventsToday = (int)$pdo->query("SELECT COUNT(*) FROM tracking_events_log WHERE created_at >= CURDATE()")->fetchColumn();
$totalEventsAll   = (int)$pdo->query("SELECT COUNT(*) FROM tracking_events_log")->fetchColumn();
$totalPurchases   = (int)$pdo->query("SELECT COUNT(*) FROM tracking_purchase_deliveries WHERE purchase_event_status = 'dispatched'")->fetchColumn();
$failedEvents     = (int)$pdo->query("SELECT COUNT(*) FROM tracking_events_log WHERE delivery_status = 'failed'")->fetchColumn();
$queuePending     = (int)$pdo->query("SELECT COUNT(*) FROM tracking_event_queue WHERE status = 'pending'")->fetchColumn();
$queueFailed      = (int)$pdo->query("SELECT COUNT(*) FROM tracking_event_queue WHERE status = 'failed'")->fetchColumn();

// Fetch Integrations
$stmtIntegrations = $pdo->query("SELECT * FROM tracking_integrations ORDER BY id ASC");
$integrations = $stmtIntegrations->fetchAll(PDO::FETCH_ASSOC);

// Health Check
$healthCheck = GarbaliaDiagnosticService::runHealthCheck($pdo);

$page_title = 'Tracking & Pixels';
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tracking & Pixels — GARBALIA Admin</title>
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
        <!-- Header & Tabs -->
        <div class="mb-8 flex flex-col md:flex-row md:items-end justify-between gap-4">
            <div>
                <div class="flex items-center gap-2 mb-1">
                    <span class="inline-block w-2.5 h-2.5 rounded-full bg-emerald-500 animate-pulse"></span>
                    <span class="text-xs font-bold uppercase tracking-widest text-gray-500">Telemetry & Analytics Architecture</span>
                </div>
                <h2 class="font-display text-4xl font-black text-black">Tracking & Pixels Control Center</h2>
                <p class="text-sm text-gray-500 font-bold mt-1">Unified monitoring and diagnostic management for all advertising & analytics tags</p>
            </div>

            <div class="flex items-center gap-3">
                <a href="test.php" class="inline-flex items-center gap-2 px-5 py-2.5 bg-black text-white hover:bg-gray-800 text-xs font-bold uppercase tracking-wider transition-colors rounded-none">
                    <i class="bi bi-play-circle"></i> Run Diagnostics
                </a>
                <a href="audit.php" class="inline-flex items-center gap-2 px-5 py-2.5 bg-white border border-black text-black hover:bg-gray-50 text-xs font-bold uppercase tracking-wider transition-colors rounded-none">
                    <i class="bi bi-clipboard2-check"></i> Audit Website
                </a>
            </div>
        </div>

        <!-- Sub Navigation Tabs -->
        <?php include __DIR__ . '/../includes/tracking_nav.php'; ?>

        <?php if (!GarbaliaTracking::isGtmContainerExpected()): ?>
            <div class="mb-6 p-5 bg-amber-50 border-l-4 border-amber-500 text-amber-950 text-sm">
                <div class="font-black flex items-center gap-2 mb-1.5 text-base">
                    <i class="bi bi-exclamation-triangle-fill text-amber-600 text-lg"></i> GTM Container Discrepancy Notice
                </div>
                <p class="text-xs text-amber-900 leading-relaxed font-medium">
                    The verified expected GTM container for Garbalia is <strong><?= GarbaliaTracking::EXPECTED_GTM_CONTAINER_ID ?></strong> (with live published Google Egypt rules & tags). The active container is configured as <strong><?= htmlspecialchars(GarbaliaTracking::getSetting('gtm_container_id', '')) ?></strong>. Please verify this in your GTM account before activating live production traffic.
                </p>
            </div>
        <?php endif; ?>

        <!-- Queue Status Banner -->
        <?php if ($queuePending > 0 || $queueFailed > 0): ?>
            <div class="mb-6 p-4 bg-white border border-gray-200 flex flex-col sm:flex-row items-center justify-between gap-4">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-full bg-blue-50 flex items-center justify-center text-blue-600 font-bold">
                        <i class="bi bi-arrow-repeat <?= $queuePending > 0 ? 'animate-spin' : '' ?>"></i>
                    </div>
                    <div>
                        <h4 class="text-sm font-black text-black">Asynchronous Tracking Queue</h4>
                        <p class="text-xs text-gray-500 font-bold">
                            <span class="text-blue-600"><?= $queuePending ?> pending events</span>
                            <?php if ($queueFailed > 0): ?>
                                &bull; <span class="text-red-600"><?= $queueFailed ?> retry backoff items</span>
                            <?php endif; ?>
                        </p>
                    </div>
                </div>
                <button onclick="processQueueNow(this)" class="px-4 py-2 bg-black text-white hover:bg-gray-800 text-xs font-bold uppercase tracking-wider transition-colors">
                    <i class="bi bi-lightning-charge"></i> Process Queue Now
                </button>
            </div>
        <?php endif; ?>

        <!-- Telemetry Stats Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4 mb-8">
            <div class="bg-white border border-gray-100 p-6">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-[1px]">Tracking Health Score</p>
                <div class="mt-3 flex items-end justify-between">
                    <h3 class="text-3xl font-black text-black"><?= $healthCheck['score'] ?>%</h3>
                    <span class="inline-flex items-center px-2 py-0.5 text-xs font-bold bg-emerald-100 text-emerald-800 rounded">
                        <?= $healthCheck['health'] ?>
                    </span>
                </div>
                <p class="text-[11px] text-gray-400 mt-2">12 automated health checks verified</p>
            </div>

            <div class="bg-white border border-gray-100 p-6">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-[1px]">Today's Events</p>
                <div class="mt-3 flex items-end justify-between">
                    <h3 class="text-3xl font-black text-black"><?= number_format($totalEventsToday) ?></h3>
                    <span class="text-xs font-bold text-gray-400">Total: <?= number_format($totalEventsAll) ?></span>
                </div>
                <p class="text-[11px] text-emerald-600 font-bold mt-2"><i class="bi bi-broadcast"></i> Live customer telemetries</p>
            </div>

            <div class="bg-white border border-gray-100 p-6">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-[1px]">Server-Side Deliveries</p>
                <div class="mt-3 flex items-end justify-between">
                    <h3 class="text-3xl font-black text-black"><?= number_format($totalPurchases) ?></h3>
                    <span class="inline-flex items-center px-2 py-0.5 text-xs font-bold bg-blue-100 text-blue-800 rounded">CAPI + MP</span>
                </div>
                <p class="text-[11px] text-gray-400 mt-2">Deduplicated purchase events</p>
            </div>

            <div class="bg-white border border-gray-100 p-6">
                <p class="text-xs font-bold text-gray-500 uppercase tracking-[1px]">Failed Events</p>
                <div class="mt-3 flex items-end justify-between">
                    <h3 class="text-3xl font-black text-black"><?= number_format($failedEvents) ?></h3>
                    <span class="inline-flex items-center px-2 py-0.5 text-xs font-bold <?= $failedEvents > 0 ? 'bg-red-100 text-red-800' : 'bg-gray-100 text-gray-600' ?> rounded">
                        <?= $failedEvents > 0 ? 'Requires Action' : 'Zero Errors' ?>
                    </span>
                </div>
                <p class="text-[11px] text-gray-400 mt-2">Dispatched with fallback safety</p>
            </div>
        </div>

        <!-- Integrations Grid (Requirement 2.A) -->
        <div class="mb-10">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-lg font-black text-black uppercase tracking-wider flex items-center gap-2">
                    <i class="bi bi-grid-3x3-gap"></i> Connected Tracking Integrations
                </h3>
                <span class="text-xs text-gray-500 font-bold">Never displays connected simply because an ID exists</span>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-6">
                <?php foreach ($integrations as $int): 
                    $isConfigured = (bool)$int['is_configured'];
                    $isEnabled    = (bool)$int['is_enabled'];
                    $codeInst     = (bool)$int['code_installed'];
                    $browserDet   = (bool)$int['browser_detected'];
                    $serverDel    = (bool)$int['server_delivered'];
                    $platVer      = (bool)$int['platform_verified'];
                    $testStatus   = $int['test_status'] ?? 'untested';
                ?>
                <div class="bg-white border border-gray-100 p-6 flex flex-col justify-between shadow-sm hover:border-gray-300 transition-colors">
                    <div>
                        <div class="flex items-start justify-between gap-4 mb-4">
                            <div>
                                <h4 class="text-base font-black text-black"><?= htmlspecialchars($int['name']) ?></h4>
                                <span class="text-xs text-gray-400 font-mono tracking-tight"><?= htmlspecialchars($int['integration_key']) ?></span>
                            </div>
                            <div class="flex flex-col items-end gap-1">
                                <?php if ($isEnabled): ?>
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-black bg-emerald-100 text-emerald-800 uppercase tracking-wider">
                                        Enabled
                                    </span>
                                <?php else: ?>
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-black bg-gray-100 text-gray-600 uppercase tracking-wider">
                                        Disabled
                                    </span>
                                <?php endif; ?>

                                <?php if ($isConfigured): ?>
                                    <span class="text-[10px] text-gray-500 font-bold">Configured</span>
                                <?php else: ?>
                                    <span class="text-[10px] text-red-500 font-bold">Not Configured</span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Distinct Verification Stages (Requirement 2.A) -->
                        <div class="space-y-2 py-3 border-y border-gray-100 my-4 text-xs">
                            <div class="flex items-center justify-between">
                                <span class="text-gray-500">ID Configured:</span>
                                <span class="font-bold <?= $isConfigured ? 'text-emerald-600' : 'text-gray-400' ?>">
                                    <i class="bi <?= $isConfigured ? 'bi-check-circle-fill' : 'bi-dash-circle' ?>"></i> <?= $isConfigured ? 'Yes' : 'No' ?>
                                </span>
                            </div>
                            <div class="flex items-center justify-between">
                                <span class="text-gray-500">Code Installed:</span>
                                <span class="font-bold <?= $codeInst ? 'text-emerald-600' : 'text-gray-400' ?>">
                                    <i class="bi <?= $codeInst ? 'bi-check-circle-fill' : 'bi-dash-circle' ?>"></i> <?= $codeInst ? 'Active in Storefront' : 'Pending' ?>
                                </span>
                            </div>
                            <div class="flex items-center justify-between">
                                <span class="text-gray-500">Browser Event Detected:</span>
                                <span class="font-bold <?= $browserDet ? 'text-emerald-600' : 'text-gray-400' ?>">
                                    <i class="bi <?= $browserDet ? 'bi-check-circle-fill' : 'bi-dash-circle' ?>"></i> <?= $browserDet ? 'Detected' : 'Awaiting Visitors' ?>
                                </span>
                            </div>
                            <div class="flex items-center justify-between">
                                <span class="text-gray-500">Server Event Delivered:</span>
                                <span class="font-bold <?= $serverDel ? 'text-emerald-600' : 'text-gray-400' ?>">
                                    <i class="bi <?= $serverDel ? 'bi-check-circle-fill' : 'bi-dash-circle' ?>"></i> <?= $serverDel ? 'Delivered (200 OK)' : 'N/A or Pending' ?>
                                </span>
                            </div>
                            <div class="flex items-center justify-between">
                                <span class="text-gray-500">External Platform Verified:</span>
                                <span class="font-bold <?= $platVer ? 'text-emerald-600' : 'text-amber-500' ?>">
                                    <i class="bi <?= $platVer ? 'bi-patch-check-fill' : 'bi-exclamation-circle' ?>"></i> <?= $platVer ? 'Verified' : 'Unverified' ?>
                                </span>
                            </div>
                        </div>

                        <!-- Timestamp Details -->
                        <div class="space-y-1 text-[11px] text-gray-500 mb-4">
                            <p><strong>Last Verification:</strong> <?= $int['last_verified_at'] ?: 'Never verified' ?></p>
                            <p><strong>Last Received Event:</strong> <?= $int['last_event_at'] ?: 'No events recorded' ?></p>
                            <?php if (!empty($int['last_error'])): ?>
                                <p class="text-red-500 font-bold truncate" title="<?= htmlspecialchars($int['last_error']) ?>">
                                    <strong>Last Error:</strong> <?= htmlspecialchars($int['last_error']) ?>
                                </p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Actions -->
                    <div class="pt-2 border-t border-gray-100 flex items-center justify-between gap-2">
                        <span class="text-[11px] font-bold uppercase tracking-wider px-2 py-0.5 rounded <?= $testStatus === 'passed' ? 'bg-emerald-50 text-emerald-700' : ($testStatus === 'failed' ? 'bg-red-50 text-red-700' : 'bg-gray-50 text-gray-500') ?>">
                            Test: <?= ucfirst($testStatus) ?>
                        </span>
                        <div class="flex items-center gap-2">
                            <button onclick="runDirectTest('<?= $int['integration_key'] ?>', this)" class="px-3 py-1 bg-gray-100 hover:bg-black hover:text-white text-xs font-bold transition-colors">
                                Test Now
                            </button>
                            <a href="settings.php" class="px-2 py-1 text-gray-400 hover:text-black text-xs font-bold">
                                Configure
                            </a>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- 12-Point Automated Tracking Health Check (Requirement 3) -->
        <div class="bg-white border border-gray-100 p-6 md:p-8 mb-10">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-6 pb-4 border-b border-gray-100">
                <div>
                    <h3 class="text-lg font-black text-black uppercase tracking-wider flex items-center gap-2">
                        <i class="bi bi-shield-check text-emerald-600"></i> Automated Tracking Health Diagnostic (12 Criteria)
                    </h3>
                    <p class="text-xs text-gray-500 font-bold mt-1">Real-time health assessment inspecting GTM, DataLayer, deduplication, currency, and credentials</p>
                </div>
                <div class="flex items-center gap-3">
                    <span class="text-xs font-bold text-gray-400">Verified at: <?= htmlspecialchars($healthCheck['verified_at']) ?></span>
                    <button onclick="window.location.reload()" class="px-4 py-2 bg-black text-white hover:bg-gray-800 text-xs font-bold uppercase tracking-wider transition-colors">
                        Re-evaluate
                    </button>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <?php foreach ($healthCheck['checks'] as $chk): 
                    $isPass = ($chk['status'] === 'passed');
                    $isWarn = ($chk['status'] === 'warning');
                ?>
                <div class="p-4 border <?= $isPass ? 'border-gray-100 bg-gray-50/50' : ($isWarn ? 'border-amber-200 bg-amber-50/40' : 'border-red-200 bg-red-50/40') ?> flex items-start gap-3">
                    <div class="mt-0.5">
                        <?php if ($isPass): ?>
                            <i class="bi bi-check-circle-fill text-emerald-600 text-base"></i>
                        <?php elseif ($isWarn): ?>
                            <i class="bi bi-exclamation-triangle-fill text-amber-500 text-base"></i>
                        <?php else: ?>
                            <i class="bi bi-x-circle-fill text-red-600 text-base"></i>
                        <?php endif; ?>
                    </div>
                    <div class="flex-1">
                        <div class="flex items-center justify-between">
                            <h5 class="text-xs font-black text-black"><?= htmlspecialchars($chk['name']) ?></h5>
                            <span class="text-[10px] font-bold uppercase tracking-wider px-1.5 py-0.5 rounded <?= $isPass ? 'bg-emerald-100 text-emerald-800' : ($isWarn ? 'bg-amber-100 text-amber-800' : 'bg-red-100 text-red-800') ?>">
                                <?= strtoupper($chk['status']) ?>
                            </span>
                        </div>
                        <p class="text-xs text-gray-600 mt-1"><?= htmlspecialchars($chk['detail']) ?></p>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

    </div>
</main>

<!-- Test Modal -->
<div id="testResultModal" class="hidden fixed inset-0 bg-black/60 z-50 flex items-center justify-center p-4">
    <div class="bg-white max-w-xl w-full p-6 border border-black shadow-2xl">
        <div class="flex items-center justify-between pb-3 border-b border-gray-100 mb-4">
            <h4 id="modalTestTitle" class="text-base font-black text-black uppercase tracking-wider">Diagnostic Results</h4>
            <button onclick="closeTestModal()" class="text-gray-400 hover:text-black"><i class="bi bi-x-lg"></i></button>
        </div>
        <div id="modalTestContent" class="space-y-3 text-xs">
            <p class="text-gray-500">Executing diagnostic...</p>
        </div>
        <div class="mt-6 pt-3 border-t border-gray-100 flex justify-end">
            <button onclick="closeTestModal()" class="px-5 py-2 bg-black text-white hover:bg-gray-800 text-xs font-bold uppercase tracking-wider">Close</button>
        </div>
    </div>
</div>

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

    function runDirectTest(key, btn) {
        const origText = btn.innerText;
        btn.innerText = 'Testing...';
        btn.disabled = true;

        fetch('../api/tracking_api.php?action=test_single&test=' + encodeURIComponent(key))
            .then(res => res.json())
            .then(data => {
                btn.innerText = origText;
                btn.disabled = false;
                if (data.ok && data.result) {
                    showTestModal(data.result);
                } else {
                    alert('Error: ' + (data.error || 'Diagnostic test failed'));
                }
            })
            .catch(err => {
                btn.innerText = origText;
                btn.disabled = false;
                alert('Connection failure: ' + err.message);
            });
    }

    function showTestModal(result) {
        document.getElementById('modalTestTitle').innerText = result.title || 'Diagnostic Test Result';
        const isPass = result.status === 'passed';
        const isWarn = result.status === 'warning';
        const badgeClass = isPass ? 'bg-emerald-100 text-emerald-800' : (isWarn ? 'bg-amber-100 text-amber-800' : 'bg-red-100 text-red-800');

        let html = `
            <div class="flex items-center gap-2 mb-3">
                <span class="inline-flex px-2 py-0.5 rounded text-[11px] font-black uppercase tracking-wider ${badgeClass}">
                    ${result.status.toUpperCase()}
                </span>
                <span class="text-xs font-bold text-gray-700">${result.message || ''}</span>
            </div>
            <div class="bg-gray-50 border border-gray-100 p-3 rounded font-mono text-[11px] overflow-auto max-h-60">
                <pre>${JSON.stringify(result.evidence || {}, null, 2)}</pre>
            </div>
        `;
        document.getElementById('modalTestContent').innerHTML = html;
        document.getElementById('testResultModal').classList.remove('hidden');
    }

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
                    alert('Queue processed: ' + d.result.processed + ' items, Succeeded: ' + d.result.success + ', Failed: ' + d.result.failed);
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

    function closeTestModal() {
        document.getElementById('testResultModal').classList.add('hidden');
    }
</script>

</body>
</html>
