<?php
/**
 * GARBALIA Admin — Purchase Tracking Monitor
 */

require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/page_access.php';
require_once __DIR__ . '/../includes/csrf_helper.php';
require_once __DIR__ . '/../../includes/tracking/Tracking.php';

pommy_require_page_access($pdo, 'manage_tracking');
GarbaliaTracking::init($pdo);

// Filters
$filterStatus = trim((string)($_GET['status'] ?? 'all'));
$filterSearch = trim((string)($_GET['q'] ?? ''));

$limit = 25;
$page  = max(1, (int)($_GET['page'] ?? 1));
$offset= ($page - 1) * $limit;

$where = ["1=1"];
$params = [];

if ($filterStatus !== 'all') {
    if ($filterStatus === 'failed') {
        $where[] = "(purchase_event_status = 'failed' OR meta_status = 'failed' OR tiktok_status = 'failed' OR ga4_status = 'failed')";
    } elseif ($filterStatus === 'delivered') {
        $where[] = "purchase_event_status = 'dispatched'";
    } elseif ($filterStatus === 'pending') {
        $where[] = "purchase_event_status = 'pending'";
    }
}

if ($filterSearch !== '') {
    $where[] = "(transaction_id LIKE ? OR order_id = ? OR payment_method LIKE ?)";
    $like = "%{$filterSearch}%";
    $params[] = $like;
    $params[] = (int)$filterSearch;
    $params[] = $like;
}

$whereSql = implode(" AND ", $where);

// Total
$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM tracking_purchase_deliveries WHERE {$whereSql}");
$stmtCount->execute($params);
$totalRows = (int)$stmtCount->fetchColumn();
$totalPages = max(1, (int)ceil($totalRows / $limit));

// Fetch Rows
$stmtRows = $pdo->prepare("
    SELECT * FROM tracking_purchase_deliveries 
    WHERE {$whereSql} 
    ORDER BY order_id DESC 
    LIMIT {$limit} OFFSET {$offset}
");
$stmtRows->execute($params);
$purchases = $stmtRows->fetchAll(PDO::FETCH_ASSOC);

$csrfToken = pommy_csrf_token();
$page_title = 'Purchase Monitor';
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Purchase Tracking Monitor — GARBALIA Admin</title>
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
                    <span class="text-xs font-bold uppercase tracking-widest text-gray-500">Transaction Telemetry & Revenue Attribution</span>
                </div>
                <h2 class="font-display text-4xl font-black text-black">Purchase Tracking Monitor</h2>
                <p class="text-sm text-gray-500 font-bold mt-1">Multi-channel delivery status, deduplication protection, and safe delivery retry</p>
            </div>

            <div class="flex items-center gap-2">
                <button onclick="window.location.reload()" class="px-4 py-2 bg-black text-white hover:bg-gray-800 text-xs font-bold uppercase tracking-wider transition-colors">
                    <i class="bi bi-arrow-clockwise"></i> Refresh Telemetries
                </button>
            </div>
        </div>

        <!-- Sub Navigation Tabs -->
        <?php include __DIR__ . '/../includes/tracking_nav.php'; ?>

        <!-- Filters Bar (Requirement 2.F) -->
        <div class="bg-white border border-gray-100 p-6 mb-6">
            <form method="GET" action="" class="flex flex-col sm:flex-row items-center justify-between gap-4">
                <div class="flex items-center gap-3 w-full sm:w-auto">
                    <label class="text-xs font-bold text-gray-500 uppercase tracking-wider">Status:</label>
                    <select name="status" class="px-3 py-2 border border-gray-200 text-xs font-bold" onchange="this.form.submit()">
                        <option value="all" <?= $filterStatus === 'all' ? 'selected' : '' ?>>All Orders</option>
                        <option value="delivered" <?= $filterStatus === 'delivered' ? 'selected' : '' ?>>Successfully Dispatched</option>
                        <option value="failed" <?= $filterStatus === 'failed' ? 'selected' : '' ?>>Failed / Errors</option>
                        <option value="pending" <?= $filterStatus === 'pending' ? 'selected' : '' ?>>Pending Dispatch</option>
                    </select>
                </div>

                <div class="flex items-center gap-2 w-full sm:w-auto">
                    <input type="text" name="q" value="<?= htmlspecialchars($filterSearch) ?>" placeholder="Order #, GARB-ORD-..." class="px-3 py-2 border border-gray-200 text-xs font-mono w-full sm:w-64">
                    <button type="submit" class="px-4 py-2 bg-black text-white hover:bg-gray-800 text-xs font-bold uppercase"><i class="bi bi-search"></i></button>
                </div>
            </form>
        </div>

        <!-- Purchases Table -->
        <div class="bg-white border border-gray-100 shadow-sm overflow-hidden mb-6">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="bg-gray-50 border-b border-gray-100 text-gray-400 font-bold uppercase tracking-wider text-[10px]">
                            <th class="py-3 px-4">Order ID</th>
                            <th class="py-3 px-4">Transaction ID</th>
                            <th class="py-3 px-4">Order Value</th>
                            <th class="py-3 px-4">Payment Method</th>
                            <th class="py-3 px-4 text-center">GA4 MP</th>
                            <th class="py-3 px-4 text-center">Meta CAPI</th>
                            <th class="py-3 px-4 text-center">TikTok API</th>
                            <th class="py-3 px-4 text-center">Deduplication</th>
                            <th class="py-3 px-4">Last Attempt</th>
                            <th class="py-3 px-4 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <?php if (empty($purchases)): ?>
                            <tr>
                                <td colspan="10" class="py-12 text-center text-gray-400 font-bold">
                                    <i class="bi bi-bag-x text-3xl block mb-2"></i>
                                    No purchase delivery records found.
                                </td>
                            </tr>
                        <?php else: foreach ($purchases as $p): 
                            $gaPass = ($p['ga4_status'] === 'delivered');
                            $mePass = ($p['meta_status'] === 'delivered');
                            $ttPass = ($p['tiktok_status'] === 'delivered');
                            $isDispatched = ($p['purchase_event_status'] === 'dispatched');
                        ?>
                            <tr class="hover:bg-gray-50/70 transition-colors">
                                <td class="py-3.5 px-4 font-bold text-black">
                                    <a href="../pages/order_details.php?id=<?= (int)$p['order_id'] ?>" class="hover:underline flex items-center gap-1">
                                        #<?= (int)$p['order_id'] ?> <i class="bi bi-arrow-up-right text-[10px] text-gray-400"></i>
                                    </a>
                                    <span class="block text-[10px] text-gray-400 font-bold uppercase"><?= htmlspecialchars($p['order_status']) ?></span>
                                </td>
                                <td class="py-3.5 px-4 font-mono text-[11px] font-bold text-black">
                                    <?= htmlspecialchars($p['transaction_id']) ?>
                                </td>
                                <td class="py-3.5 px-4 font-bold text-black whitespace-nowrap">
                                    <?= number_format((float)$p['order_value'], 2) ?> <?= htmlspecialchars($p['currency']) ?>
                                </td>
                                <td class="py-3.5 px-4 text-gray-600">
                                    <?= htmlspecialchars($p['payment_method'] ?: 'COD') ?>
                                </td>
                                <td class="py-3.5 px-4 text-center">
                                    <span class="inline-flex px-2 py-0.5 rounded text-[10px] font-black uppercase tracking-wider <?= $gaPass ? 'bg-emerald-100 text-emerald-800' : ($p['ga4_status'] === 'disabled' ? 'bg-gray-100 text-gray-500' : 'bg-red-100 text-red-800') ?>">
                                        <?= strtoupper($p['ga4_status']) ?>
                                    </span>
                                </td>
                                <td class="py-3.5 px-4 text-center">
                                    <span class="inline-flex px-2 py-0.5 rounded text-[10px] font-black uppercase tracking-wider <?= $mePass ? 'bg-emerald-100 text-emerald-800' : ($p['meta_status'] === 'disabled' ? 'bg-gray-100 text-gray-500' : 'bg-red-100 text-red-800') ?>">
                                        <?= strtoupper($p['meta_status']) ?>
                                    </span>
                                </td>
                                <td class="py-3.5 px-4 text-center">
                                    <span class="inline-flex px-2 py-0.5 rounded text-[10px] font-black uppercase tracking-wider <?= $ttPass ? 'bg-emerald-100 text-emerald-800' : ($p['tiktok_status'] === 'disabled' ? 'bg-gray-100 text-gray-500' : 'bg-red-100 text-red-800') ?>">
                                        <?= strtoupper($p['tiktok_status']) ?>
                                    </span>
                                </td>
                                <td class="py-3.5 px-4 text-center">
                                    <span class="inline-flex items-center gap-1 font-mono text-[10px] text-gray-500" title="<?= htmlspecialchars($p['deduplication_key']) ?>">
                                        <i class="bi bi-shield-check text-emerald-600"></i> Locked
                                    </span>
                                </td>
                                <td class="py-3.5 px-4 text-[11px] text-gray-500 whitespace-nowrap">
                                    <?= htmlspecialchars($p['last_attempt_at'] ?: $p['created_at']) ?>
                                    <span class="block text-[10px] text-gray-400">Attempts: <?= (int)$p['attempts'] ?></span>
                                </td>
                                <td class="py-3.5 px-4 text-right">
                                    <div class="flex items-center justify-end gap-1.5">
                                        <button onclick="inspectPurchaseLogs(<?= (int)$p['order_id'] ?>)" class="px-2.5 py-1 bg-gray-100 hover:bg-black hover:text-white text-xs font-bold transition-colors">
                                            Logs
                                        </button>
                                        <button onclick="retryPurchaseDelivery(<?= (int)$p['order_id'] ?>, this)" class="px-2.5 py-1 bg-black text-white hover:bg-gray-800 text-xs font-bold transition-colors">
                                            Retry
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
                <div class="p-4 border-t border-gray-100 flex items-center justify-between text-xs font-bold text-gray-500">
                    <span>Showing page <?= $page ?> of <?= $totalPages ?> (<?= number_format($totalRows) ?> total orders)</span>
                    <div class="flex items-center gap-1">
                        <?php if ($page > 1): ?>
                            <a href="?page=<?= $page - 1 ?>&status=<?= urlencode($filterStatus) ?>&q=<?= urlencode($filterSearch) ?>" class="px-3 py-1.5 bg-gray-100 hover:bg-black hover:text-white">Previous</a>
                        <?php endif; ?>
                        <?php if ($page < $totalPages): ?>
                            <a href="?page=<?= $page + 1 ?>&status=<?= urlencode($filterStatus) ?>&q=<?= urlencode($filterSearch) ?>" class="px-3 py-1.5 bg-gray-100 hover:bg-black hover:text-white">Next</a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>

    </div>
</main>

<!-- Logs Modal -->
<div id="purchaseLogsModal" class="hidden fixed inset-0 bg-black/60 z-50 flex items-center justify-center p-4">
    <div class="bg-white max-w-xl w-full p-6 border border-black shadow-2xl">
        <div class="flex items-center justify-between pb-3 border-b border-gray-100 mb-4">
            <h4 id="purchaseModalTitle" class="text-base font-black text-black uppercase tracking-wider">Purchase Delivery Logs</h4>
            <button onclick="closeModal()" class="text-gray-400 hover:text-black"><i class="bi bi-x-lg"></i></button>
        </div>

        <div id="purchaseModalBody" class="space-y-4 text-xs font-mono max-h-[60vh] overflow-auto">
            <p class="text-gray-500">Loading delivery logs...</p>
        </div>

        <div class="mt-6 pt-3 border-t border-gray-100 flex justify-end">
            <button onclick="closeModal()" class="px-5 py-2 bg-black text-white hover:bg-gray-800 text-xs font-bold uppercase tracking-wider font-sans">Close</button>
        </div>
    </div>
</div>

<script>
    const csrfToken = '<?= $csrfToken ?>';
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

    function inspectPurchaseLogs(orderId) {
        document.getElementById('purchaseModalTitle').innerText = 'Order #' + orderId + ' — CAPI Delivery Logs';
        document.getElementById('purchaseModalBody').innerHTML = '<p class="text-gray-400">Loading...</p>';
        document.getElementById('purchaseLogsModal').classList.remove('hidden');

        fetch('../api/tracking_api.php?action=get_purchase_logs&order_id=' + orderId)
            .then(res => res.json())
            .then(data => {
                if (data.ok && data.delivery) {
                    const d = data.delivery;
                    let html = `
                        <div class="p-3 bg-gray-50 border border-gray-100 text-[11px] mb-3">
                            <p><strong>Order ID:</strong> #${d.order_id}</p>
                            <p><strong>Transaction ID:</strong> ${d.transaction_id}</p>
                            <p><strong>Value:</strong> ${d.order_value} ${d.currency}</p>
                            <p><strong>Deduplication Key:</strong> ${d.deduplication_key}</p>
                            <p><strong>Attempts:</strong> ${d.attempts}</p>
                            ${d.last_error ? `<p class="text-red-500"><strong>Last Error:</strong> ${d.last_error}</p>` : ''}
                        </div>
                        <div>
                            <strong class="text-gray-700 block mb-1">Raw API Responses:</strong>
                            <pre class="bg-gray-900 text-emerald-400 p-3 rounded text-[11px] overflow-auto max-h-56">${JSON.stringify(d.responses || {}, null, 2)}</pre>
                        </div>
                    `;
                    document.getElementById('purchaseModalBody').innerHTML = html;
                } else {
                    document.getElementById('purchaseModalBody').innerHTML = '<p class="text-red-500">Error: ' + (data.error || 'Failed to load logs') + '</p>';
                }
            })
            .catch(err => {
                document.getElementById('purchaseModalBody').innerHTML = '<p class="text-red-500">Network failure: ' + err.message + '</p>';
            });
    }

    function retryPurchaseDelivery(orderId, btn) {
        if (!confirm('Safely retry delivery for Order #' + orderId + '? Controlled deduplication guarantees ad platforms will not double-count.')) {
            return;
        }

        const origText = btn.innerText;
        btn.innerText = 'Retrying...';
        btn.disabled = true;

        const formData = new FormData();
        formData.append('action', 'retry_purchase');
        formData.append('order_id', orderId);
        formData.append('csrf_token', csrfToken);

        fetch('../api/tracking_api.php', {
            method: 'POST',
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            btn.innerText = origText;
            btn.disabled = false;
            if (data.ok) {
                alert('Delivery retry completed successfully!');
                window.location.reload();
            } else if (data.deduplicated) {
                alert('Notice: ' + data.message);
            } else {
                alert('Delivery failed: ' + (data.error || 'Unknown error'));
            }
        })
        .catch(err => {
            btn.innerText = origText;
            btn.disabled = false;
            alert('Connection failure: ' + err.message);
        });
    }

    function closeModal() {
        document.getElementById('purchaseLogsModal').classList.add('hidden');
    }
</script>

</body>
</html>
