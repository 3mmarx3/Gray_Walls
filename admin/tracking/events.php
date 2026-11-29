<?php
/**
 * GARBALIA Admin — Real-Time Events Monitor
 */

require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/page_access.php';
require_once __DIR__ . '/../includes/csrf_helper.php';
require_once __DIR__ . '/../../includes/tracking/Tracking.php';

pommy_require_page_access($pdo, 'manage_tracking');
GarbaliaTracking::init($pdo);

// Query Filters
$filterType   = trim((string)($_GET['type'] ?? 'all'));
$filterSource = trim((string)($_GET['source'] ?? 'all'));
$filterStatus = trim((string)($_GET['status'] ?? 'all'));
$filterSearch = trim((string)($_GET['q'] ?? ''));
$filterDate   = trim((string)($_GET['date'] ?? ''));

$limit = 25;
$page  = max(1, (int)($_GET['page'] ?? 1));
$offset= ($page - 1) * $limit;

$where = ["1=1"];
$params = [];

if ($filterType !== 'all') {
    switch ($filterType) {
        case 'purchases':
            $where[] = "event_name = 'purchase'";
            break;
        case 'ecommerce':
            $where[] = "event_name IN ('view_item', 'view_item_list', 'view_cart', 'add_to_cart', 'remove_from_cart', 'begin_checkout', 'purchase', 'add_shipping_info', 'add_payment_info')";
            break;
        case 'ga4':
            $where[] = "(event_name LIKE '%page_view%' OR destinations_json LIKE '%ga4%')";
            break;
        case 'meta':
            $where[] = "(destinations_json LIKE '%meta%' OR event_name = 'purchase')";
            break;
        case 'tiktok':
            $where[] = "(destinations_json LIKE '%tiktok%' OR event_name = 'purchase')";
            break;
        case 'google_ads':
            $where[] = "event_name = 'purchase'";
            break;
        case 'refunds':
            $where[] = "event_name LIKE '%refund%'";
            break;
    }
}

if ($filterSource !== 'all' && in_array($filterSource, ['browser', 'server', 'diagnostic'], true)) {
    $where[] = "event_source = ?";
    $params[] = $filterSource;
}

if ($filterStatus !== 'all') {
    $where[] = "delivery_status = ?";
    $params[] = $filterStatus;
}

if ($filterDate !== '') {
    $where[] = "DATE(created_at) = ?";
    $params[] = $filterDate;
}

if ($filterSearch !== '') {
    $where[] = "(event_name LIKE ? OR event_id LIKE ? OR transaction_id LIKE ? OR page_url LIKE ?)";
    $like = "%{$filterSearch}%";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$whereSql = implode(" AND ", $where);

// Total count
$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM tracking_events_log WHERE {$whereSql}");
$stmtCount->execute($params);
$totalRows = (int)$stmtCount->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $limit));

// Fetch rows
$stmtRows = $pdo->prepare("
    SELECT id, event_id, event_name, event_source, page_url, page_title, page_type, transaction_id, order_id, order_total, currency, client_ip, delivery_status, error_details, created_at 
    FROM tracking_events_log 
    WHERE {$whereSql} 
    ORDER BY id DESC 
    LIMIT {$limit} OFFSET {$offset}
");
$stmtRows->execute($params);
$events = $stmtRows->fetchAll(PDO::FETCH_ASSOC);

$page_title = 'Events Monitor';
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Events Monitor — GARBALIA Admin</title>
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
                    <span class="inline-block w-2.5 h-2.5 rounded-full bg-emerald-500 animate-pulse"></span>
                    <span class="text-xs font-bold uppercase tracking-widest text-gray-500">Telemetry Stream</span>
                </div>
                <h2 class="font-display text-4xl font-black text-black">Live Events Monitor</h2>
                <p class="text-sm text-gray-500 font-bold mt-1">Real-time inspection of browser and server tracking telemetries with PII masking</p>
            </div>

            <div class="flex items-center gap-2">
                <button onclick="window.location.reload()" class="px-4 py-2 bg-black text-white hover:bg-gray-800 text-xs font-bold uppercase tracking-wider transition-colors">
                    <i class="bi bi-arrow-clockwise"></i> Refresh Stream
                </button>
            </div>
        </div>

        <!-- Sub Navigation Tabs -->
        <?php include __DIR__ . '/../includes/tracking_nav.php'; ?>

        <!-- Filters Bar (Requirement 2.C) -->
        <div class="bg-white border border-gray-100 p-6 mb-6">
            <form method="GET" action="" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
                <div>
                    <label class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-1">Event Category</label>
                    <select name="type" class="w-full px-3 py-2 border border-gray-200 text-xs font-bold" onchange="this.form.submit()">
                        <option value="all" <?= $filterType === 'all' ? 'selected' : '' ?>>All Categories</option>
                        <option value="ecommerce" <?= $filterType === 'ecommerce' ? 'selected' : '' ?>>Ecommerce Events</option>
                        <option value="purchases" <?= $filterType === 'purchases' ? 'selected' : '' ?>>Purchases</option>
                        <option value="ga4" <?= $filterType === 'ga4' ? 'selected' : '' ?>>GA4 Events</option>
                        <option value="meta" <?= $filterType === 'meta' ? 'selected' : '' ?>>Meta Events</option>
                        <option value="tiktok" <?= $filterType === 'tiktok' ? 'selected' : '' ?>>TikTok Events</option>
                        <option value="google_ads" <?= $filterType === 'google_ads' ? 'selected' : '' ?>>Google Ads</option>
                        <option value="refunds" <?= $filterType === 'refunds' ? 'selected' : '' ?>>Refunds</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-1">Event Source</label>
                    <select name="source" class="w-full px-3 py-2 border border-gray-200 text-xs font-bold" onchange="this.form.submit()">
                        <option value="all" <?= $filterSource === 'all' ? 'selected' : '' ?>>All Sources</option>
                        <option value="browser" <?= $filterSource === 'browser' ? 'selected' : '' ?>>Browser (Client)</option>
                        <option value="server" <?= $filterSource === 'server' ? 'selected' : '' ?>>Server (Backend CAPI)</option>
                        <option value="diagnostic" <?= $filterSource === 'diagnostic' ? 'selected' : '' ?>>Diagnostic Test</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-1">Delivery Status</label>
                    <select name="status" class="w-full px-3 py-2 border border-gray-200 text-xs font-bold" onchange="this.form.submit()">
                        <option value="all" <?= $filterStatus === 'all' ? 'selected' : '' ?>>All Statuses</option>
                        <option value="success" <?= $filterStatus === 'success' ? 'selected' : '' ?>>Success</option>
                        <option value="failed" <?= $filterStatus === 'failed' ? 'selected' : '' ?>>Failed</option>
                        <option value="partial" <?= $filterStatus === 'partial' ? 'selected' : '' ?>>Partial</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-1">Date</label>
                    <input type="date" name="date" value="<?= htmlspecialchars($filterDate) ?>" class="w-full px-3 py-2 border border-gray-200 text-xs font-bold" onchange="this.form.submit()">
                </div>

                <div>
                    <label class="block text-xs font-bold text-gray-500 uppercase tracking-wider mb-1">Search Event / Tx ID</label>
                    <div class="flex gap-2">
                        <input type="text" name="q" value="<?= htmlspecialchars($filterSearch) ?>" placeholder="event_id, url..." class="w-full px-3 py-2 border border-gray-200 text-xs font-mono">
                        <button type="submit" class="px-4 py-2 bg-black text-white hover:bg-gray-800 text-xs font-bold uppercase"><i class="bi bi-search"></i></button>
                    </div>
                </div>
            </form>
        </div>

        <!-- Events Table -->
        <div class="bg-white border border-gray-100 shadow-sm overflow-hidden mb-6">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="bg-gray-50 border-b border-gray-100 text-gray-400 font-bold uppercase tracking-wider text-[10px]">
                            <th class="py-3 px-4">Event Name</th>
                            <th class="py-3 px-4">Event ID</th>
                            <th class="py-3 px-4">Source</th>
                            <th class="py-3 px-4">Page URL</th>
                            <th class="py-3 px-4">Tx ID / Value</th>
                            <th class="py-3 px-4">Timestamp</th>
                            <th class="py-3 px-4">Status</th>
                            <th class="py-3 px-4 text-right">Inspect</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <?php if (empty($events)): ?>
                            <tr>
                                <td colspan="8" class="py-12 text-center text-gray-400 font-bold">
                                    <i class="bi bi-inbox text-3xl block mb-2"></i>
                                    No tracking events matched your filters.
                                </td>
                            </tr>
                        <?php else: foreach ($events as $ev): 
                            $isSuccess = ($ev['delivery_status'] === 'success');
                            $isFail    = ($ev['delivery_status'] === 'failed');
                        ?>
                            <tr class="hover:bg-gray-50/70 transition-colors">
                                <td class="py-3 px-4 font-bold text-black">
                                    <span class="inline-flex items-center gap-1.5">
                                        <i class="bi <?= $ev['event_source'] === 'server' ? 'bi-hdd-network text-indigo-600' : 'bi-browser-chrome text-blue-500' ?>"></i>
                                        <?= htmlspecialchars($ev['event_name']) ?>
                                    </span>
                                </td>
                                <td class="py-3 px-4 font-mono text-[11px] text-gray-500 truncate max-w-[150px]" title="<?= htmlspecialchars($ev['event_id']) ?>">
                                    <?= htmlspecialchars($ev['event_id']) ?>
                                </td>
                                <td class="py-3 px-4">
                                    <span class="inline-flex px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider <?= $ev['event_source'] === 'server' ? 'bg-indigo-100 text-indigo-800' : ($ev['event_source'] === 'diagnostic' ? 'bg-purple-100 text-purple-800' : 'bg-blue-100 text-blue-800') ?>">
                                        <?= htmlspecialchars($ev['event_source']) ?>
                                    </span>
                                </td>
                                <td class="py-3 px-4 font-mono text-[11px] text-gray-600 truncate max-w-[200px]" title="<?= htmlspecialchars($ev['page_url']) ?>">
                                    <?= htmlspecialchars($ev['page_url'] ?: '/') ?>
                                </td>
                                <td class="py-3 px-4">
                                    <?php if (!empty($ev['transaction_id'])): ?>
                                        <div class="font-mono text-[11px] font-bold text-black"><?= htmlspecialchars($ev['transaction_id']) ?></div>
                                        <div class="text-[10px] text-gray-500"><?= number_format((float)$ev['order_total'], 2) ?> <?= htmlspecialchars($ev['currency']) ?></div>
                                    <?php else: ?>
                                        <span class="text-gray-300">—</span>
                                    <?php endif; ?>
                                </td>
                                <td class="py-3 px-4 text-gray-500 text-[11px] whitespace-nowrap">
                                    <?= htmlspecialchars($ev['created_at']) ?>
                                </td>
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-black uppercase tracking-wider <?= $isSuccess ? 'bg-emerald-100 text-emerald-800' : ($isFail ? 'bg-red-100 text-red-800' : 'bg-amber-100 text-amber-800') ?>">
                                        <i class="bi <?= $isSuccess ? 'bi-check2' : 'bi-exclamation' ?>"></i> <?= htmlspecialchars($ev['delivery_status']) ?>
                                    </span>
                                </td>
                                <td class="py-3 px-4 text-right">
                                    <button onclick="inspectEvent(<?= (int)$ev['id'] ?>)" class="px-3 py-1 bg-gray-100 hover:bg-black hover:text-white text-xs font-bold transition-colors">
                                        Inspect
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
                <div class="p-4 border-t border-gray-100 flex items-center justify-between text-xs font-bold text-gray-500">
                    <span>Showing page <?= $page ?> of <?= $totalPages ?> (<?= number_format($totalRows) ?> total events)</span>
                    <div class="flex items-center gap-1">
                        <?php if ($page > 1): ?>
                            <a href="?page=<?= $page - 1 ?>&type=<?= urlencode($filterType) ?>&source=<?= urlencode($filterSource) ?>&status=<?= urlencode($filterStatus) ?>&q=<?= urlencode($filterSearch) ?>&date=<?= urlencode($filterDate) ?>" class="px-3 py-1.5 bg-gray-100 hover:bg-black hover:text-white">Previous</a>
                        <?php endif; ?>
                        <?php if ($page < $totalPages): ?>
                            <a href="?page=<?= $page + 1 ?>&type=<?= urlencode($filterType) ?>&source=<?= urlencode($filterSource) ?>&status=<?= urlencode($filterStatus) ?>&q=<?= urlencode($filterSearch) ?>&date=<?= urlencode($filterDate) ?>" class="px-3 py-1.5 bg-gray-100 hover:bg-black hover:text-white">Next</a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>

    </div>
</main>

<!-- Inspection Modal -->
<div id="eventDetailModal" class="hidden fixed inset-0 bg-black/60 z-50 flex items-center justify-center p-4">
    <div class="bg-white max-w-2xl w-full p-6 border border-black shadow-2xl">
        <div class="flex items-center justify-between pb-3 border-b border-gray-100 mb-4">
            <h4 class="text-base font-black text-black uppercase tracking-wider flex items-center gap-2">
                <i class="bi bi-file-earmark-code"></i> Telemetry Payload Inspection
            </h4>
            <button onclick="closeInspectModal()" class="text-gray-400 hover:text-black"><i class="bi bi-x-lg"></i></button>
        </div>

        <div id="eventModalContent" class="space-y-4 text-xs font-mono overflow-auto max-h-[70vh]">
            <p class="text-gray-400">Loading payload...</p>
        </div>

        <div class="mt-6 pt-3 border-t border-gray-100 flex justify-between items-center text-[11px] text-gray-400">
            <span><i class="bi bi-shield-check text-emerald-600"></i> Customer PII strictly masked</span>
            <button onclick="closeInspectModal()" class="px-5 py-2 bg-black text-white hover:bg-gray-800 text-xs font-bold uppercase tracking-wider font-sans">Close</button>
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

    function inspectEvent(id) {
        document.getElementById('eventModalContent').innerHTML = '<p class="text-gray-400">Retrieving event record #' + id + '...</p>';
        document.getElementById('eventDetailModal').classList.remove('hidden');

        fetch('../api/tracking_api.php?action=get_event_details&id=' + id)
            .then(res => res.json())
            .then(data => {
                if (data.ok && data.event) {
                    const ev = data.event;
                    let html = `
                        <div class="grid grid-cols-2 gap-2 p-3 bg-gray-50 border border-gray-100 text-[11px] mb-3">
                            <div><strong>Event Name:</strong> ${ev.event_name}</div>
                            <div><strong>Source:</strong> ${ev.event_source}</div>
                            <div><strong>Event ID:</strong> ${ev.event_id}</div>
                            <div><strong>Transaction ID:</strong> ${ev.transaction_id || 'N/A'}</div>
                            <div><strong>Client IP:</strong> ${ev.client_ip || 'N/A'}</div>
                            <div><strong>Created At:</strong> ${ev.created_at}</div>
                        </div>
                        <div>
                            <div class="font-bold text-gray-700 uppercase tracking-wider text-[11px] mb-1">Sanitized Event Payload:</div>
                            <pre class="bg-gray-900 text-emerald-400 p-3 rounded text-[11px] overflow-auto max-h-48">${JSON.stringify(ev.payload || {}, null, 2)}</pre>
                        </div>
                        <div>
                            <div class="font-bold text-gray-700 uppercase tracking-wider text-[11px] mb-1">Destinations & Delivery:</div>
                            <pre class="bg-gray-100 text-gray-800 p-3 rounded text-[11px] overflow-auto max-h-48">${JSON.stringify(ev.destinations || {}, null, 2)}</pre>
                        </div>
                    `;
                    document.getElementById('eventModalContent').innerHTML = html;
                } else {
                    document.getElementById('eventModalContent').innerHTML = '<p class="text-red-500">Error: ' + (data.error || 'Failed to load event') + '</p>';
                }
            })
            .catch(err => {
                document.getElementById('eventModalContent').innerHTML = '<p class="text-red-500">Network failure: ' + err.message + '</p>';
            });
    }

    function closeInspectModal() {
        document.getElementById('eventDetailModal').classList.add('hidden');
    }
</script>

</body>
</html>
