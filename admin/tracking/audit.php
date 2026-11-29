<?php
/**
 * GARBALIA Admin — Website Tracking Audit
 */

require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/page_access.php';
require_once __DIR__ . '/../includes/csrf_helper.php';
require_once __DIR__ . '/../../includes/tracking/Tracking.php';
require_once __DIR__ . '/../../includes/tracking/AuditService.php';

pommy_require_page_access($pdo, 'manage_tracking');
GarbaliaTracking::init($pdo);

// Get audit rows from DB
$auditRows = GarbaliaAuditService::getAuditTable($pdo);

// Calculate totals
$totalPagesScanned = count($auditRows);
$passedPages = count(array_filter($auditRows, fn($r) => $r['gtm_status'] === 'passed' && $r['datalayer_status'] === 'passed' && $r['page_view_status'] === 'passed'));
$failedPages = $totalPagesScanned - $passedPages;

$page_title = 'Website Tracking Audit';
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Website Tracking Audit — GARBALIA Admin</title>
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
                    <span class="text-xs font-bold uppercase tracking-widest text-gray-500">Route Verification</span>
                </div>
                <h2 class="font-display text-4xl font-black text-black">Website Tracking Audit</h2>
                <p class="text-sm text-gray-500 font-bold mt-1">Automated route crawler checking GTM container, DataLayer, and Ecommerce integrity</p>
            </div>

            <!-- Actions Bar (Requirement 2.E) -->
            <div class="flex flex-wrap items-center gap-2">
                <button onclick="triggerScan(false, this)" id="scanAllBtn" class="px-5 py-2.5 bg-black text-white hover:bg-gray-800 text-xs font-bold uppercase tracking-wider transition-colors flex items-center gap-2">
                    <i class="bi bi-play-circle"></i> Scan All Pages
                </button>
                <button onclick="triggerScan(true, this)" class="px-4 py-2.5 bg-white border border-gray-300 text-black hover:bg-gray-50 text-xs font-bold uppercase tracking-wider transition-colors">
                    Recheck Failed Pages
                </button>
                <a href="../api/tracking_api.php?action=export_audit_csv" class="px-4 py-2.5 bg-white border border-gray-300 text-black hover:bg-gray-50 text-xs font-bold uppercase tracking-wider transition-colors flex items-center gap-2">
                    <i class="bi bi-download"></i> Export Audit Report
                </a>
            </div>
        </div>

        <!-- Sub Navigation Tabs -->
        <?php include __DIR__ . '/../includes/tracking_nav.php'; ?>

        <!-- Summary Metrics -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-8">
            <div class="bg-white border border-gray-100 p-5">
                <span class="text-xs font-bold text-gray-400 uppercase tracking-wider">Discovered Storefront Routes</span>
                <div class="text-2xl font-black text-black mt-2"><?= $totalPagesScanned ?> Public Pages</div>
            </div>
            <div class="bg-white border border-gray-100 p-5">
                <span class="text-xs font-bold text-gray-400 uppercase tracking-wider">100% Tracking Verified</span>
                <div class="text-2xl font-black text-emerald-600 mt-2"><?= $passedPages ?> Passed</div>
            </div>
            <div class="bg-white border border-gray-100 p-5">
                <span class="text-xs font-bold text-gray-400 uppercase tracking-wider">Pages with Errors</span>
                <div class="text-2xl font-black <?= $failedPages > 0 ? 'text-red-600' : 'text-gray-400' ?> mt-2"><?= $failedPages ?> Failed</div>
            </div>
        </div>

        <!-- Audit Table (Requirement 2.E) -->
        <div class="bg-white border border-gray-100 shadow-sm overflow-hidden mb-10">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="bg-gray-50 border-b border-gray-100 text-gray-400 font-bold uppercase tracking-wider text-[10px]">
                            <th class="py-3 px-4">Page Name</th>
                            <th class="py-3 px-4">Route Path</th>
                            <th class="py-3 px-4 text-center">GTM Container</th>
                            <th class="py-3 px-4 text-center">DataLayer</th>
                            <th class="py-3 px-4 text-center">Page View</th>
                            <th class="py-3 px-4 text-center">Ecommerce Event</th>
                            <th class="py-3 px-4">Tracking Errors</th>
                            <th class="py-3 px-4 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <?php foreach ($auditRows as $r): 
                            $gtmPass = ($r['gtm_status'] === 'passed');
                            $dlPass  = ($r['datalayer_status'] === 'passed');
                            $pvPass  = ($r['page_view_status'] === 'passed');
                            $ecPass  = ($r['ecommerce_status'] === 'passed');
                            $ecNa    = ($r['ecommerce_status'] === 'not_applicable');
                            $hasErr  = !empty($r['errors']);
                        ?>
                        <tr class="hover:bg-gray-50/70 transition-colors">
                            <td class="py-3.5 px-4 font-bold text-black">
                                <?= htmlspecialchars($r['page_name']) ?>
                                <span class="block text-[10px] text-gray-400 font-mono"><?= htmlspecialchars($r['page_type']) ?></span>
                            </td>
                            <td class="py-3.5 px-4 font-mono text-[11px] text-gray-600">
                                <a href="<?= htmlspecialchars($r['route_path']) ?>" target="_blank" class="hover:underline flex items-center gap-1">
                                    <?= htmlspecialchars($r['route_path']) ?> <i class="bi bi-box-arrow-up-right text-[9px] text-gray-400"></i>
                                </a>
                            </td>
                            <td class="py-3.5 px-4 text-center">
                                <span class="inline-flex px-2 py-0.5 rounded text-[10px] font-black uppercase tracking-wider <?= $gtmPass ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800' ?>">
                                    <?= strtoupper($r['gtm_status']) ?>
                                </span>
                            </td>
                            <td class="py-3.5 px-4 text-center">
                                <span class="inline-flex px-2 py-0.5 rounded text-[10px] font-black uppercase tracking-wider <?= $dlPass ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800' ?>">
                                    <?= strtoupper($r['datalayer_status']) ?>
                                </span>
                            </td>
                            <td class="py-3.5 px-4 text-center">
                                <span class="inline-flex px-2 py-0.5 rounded text-[10px] font-black uppercase tracking-wider <?= $pvPass ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800' ?>">
                                    <?= strtoupper($r['page_view_status']) ?>
                                </span>
                            </td>
                            <td class="py-3.5 px-4 text-center">
                                <?php if ($ecNa): ?>
                                    <span class="text-gray-300 font-bold text-[10px]">N/A</span>
                                <?php elseif ($ecPass): ?>
                                    <span class="inline-flex px-2 py-0.5 rounded text-[10px] font-black uppercase tracking-wider bg-emerald-100 text-emerald-800">
                                        PASSED
                                    </span>
                                <?php else: ?>
                                    <span class="inline-flex px-2 py-0.5 rounded text-[10px] font-black uppercase tracking-wider bg-amber-100 text-amber-800">
                                        <?= strtoupper($r['ecommerce_status']) ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="py-3.5 px-4">
                                <?php if ($hasErr): ?>
                                    <span class="text-red-600 font-bold text-[11px] truncate max-w-[200px] block" title="<?= htmlspecialchars(implode('; ', $r['errors'])) ?>">
                                        <?= htmlspecialchars(implode('; ', $r['errors'])) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-emerald-600 font-bold text-[11px] flex items-center gap-1">
                                        <i class="bi bi-check2"></i> Zero Errors
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="py-3.5 px-4 text-right">
                                <button onclick='viewDetails(<?= json_encode($r, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="px-3 py-1 bg-gray-100 hover:bg-black hover:text-white text-xs font-bold transition-colors">
                                    View Details
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</main>

<!-- Details Modal -->
<div id="auditDetailModal" class="hidden fixed inset-0 bg-black/60 z-50 flex items-center justify-center p-4">
    <div class="bg-white max-w-xl w-full p-6 border border-black shadow-2xl">
        <div class="flex items-center justify-between pb-3 border-b border-gray-100 mb-4">
            <h4 id="auditModalTitle" class="text-base font-black text-black uppercase tracking-wider">Page Tracking Evidence</h4>
            <button onclick="closeModal()" class="text-gray-400 hover:text-black"><i class="bi bi-x-lg"></i></button>
        </div>

        <div id="auditModalBody" class="space-y-4 text-xs font-mono max-h-[60vh] overflow-auto">
            <p class="text-gray-500">Loading diagnostic evidence...</p>
        </div>

        <div class="mt-6 pt-3 border-t border-gray-100 flex justify-end">
            <button onclick="closeModal()" class="px-5 py-2 bg-black text-white hover:bg-gray-800 text-xs font-bold uppercase tracking-wider font-sans">Close</button>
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

    function viewDetails(data) {
        document.getElementById('auditModalTitle').innerText = data.page_name + ' — Diagnostic Evidence';
        let html = `
            <div class="p-3 bg-gray-50 border border-gray-100 text-[11px] mb-3">
                <p><strong>Route:</strong> ${data.route_path}</p>
                <p><strong>Page Type:</strong> ${data.page_type}</p>
                <p><strong>HTTP Status:</strong> ${data.http_status}</p>
                <p><strong>Last Scanned:</strong> ${data.last_scanned_at || 'Just now'}</p>
            </div>
            <div>
                <strong class="text-gray-700 block mb-1">Diagnostic Evidence:</strong>
                <pre class="bg-gray-900 text-emerald-400 p-3 rounded text-[11px] overflow-auto max-h-40">${JSON.stringify(data.evidence || {}, null, 2)}</pre>
            </div>
            <div>
                <strong class="text-gray-700 block mb-1">Errors & Warnings:</strong>
                <pre class="bg-gray-100 text-red-600 p-3 rounded text-[11px] overflow-auto max-h-32">${JSON.stringify(data.errors || [], null, 2)}</pre>
            </div>
        `;
        document.getElementById('auditModalBody').innerHTML = html;
        document.getElementById('auditDetailModal').classList.remove('hidden');
    }

    function closeModal() {
        document.getElementById('auditDetailModal').classList.add('hidden');
    }

    function triggerScan(onlyFailed, btn) {
        const origText = btn.innerText;
        btn.innerText = 'Scanning...';
        btn.disabled = true;

        fetch('../api/tracking_api.php?action=scan_audit' + (onlyFailed ? '&only_failed=1' : ''))
            .then(res => res.json())
            .then(data => {
                btn.innerText = origText;
                btn.disabled = false;
                if (data.ok) {
                    alert('Audit scan complete! Scanned ' + data.total + ' pages.');
                    window.location.reload();
                } else {
                    alert('Scan error: ' + (data.error || 'Failed to scan'));
                }
            })
            .catch(err => {
                btn.innerText = origText;
                btn.disabled = false;
                alert('Scan connection failure: ' + err.message);
            });
    }
</script>

</body>
</html>
