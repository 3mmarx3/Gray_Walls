<?php
/**
 * GARBALIA Admin — Test Pixels & Events Diagnostic Laboratory
 */

require_once __DIR__ . '/../../includes/session.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/page_access.php';
require_once __DIR__ . '/../includes/csrf_helper.php';
require_once __DIR__ . '/../../includes/tracking/Tracking.php';
require_once __DIR__ . '/../../includes/tracking/DiagnosticService.php';

pommy_require_page_access($pdo, 'manage_tracking');
GarbaliaTracking::init($pdo);

$page_title = 'Test Pixels & Events';
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Test Pixels & Events — GARBALIA Admin</title>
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
                    <span class="inline-block w-2.5 h-2.5 rounded-full bg-purple-500 animate-pulse"></span>
                    <span class="text-xs font-bold uppercase tracking-widest text-gray-500">Live Diagnostic Laboratory</span>
                </div>
                <h2 class="font-display text-4xl font-black text-black">Test Pixels & Events</h2>
                <p class="text-sm text-gray-500 font-bold mt-1">Execute real API verifications and payload inspections across all channels</p>
            </div>

            <button onclick="runAllTests()" id="runAllBtn" class="px-6 py-3 bg-black text-white hover:bg-gray-800 text-xs font-bold uppercase tracking-wider transition-colors flex items-center gap-2">
                <i class="bi bi-play-fill text-sm"></i> Run Full Diagnostic Suite (All 8 Tests)
            </button>
        </div>

        <!-- Sub Navigation Tabs -->
        <?php include __DIR__ . '/../includes/tracking_nav.php'; ?>

        <!-- 8 Diagnostic Tools Grid (Requirement 2.D) -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-10">
            <!-- Test 1: GTM Installation -->
            <div class="bg-white border border-gray-100 p-6 flex flex-col justify-between shadow-sm">
                <div>
                    <div class="w-10 h-10 rounded-full bg-blue-50 text-blue-600 flex items-center justify-center text-lg mb-4">
                        <i class="bi bi-tag-fill"></i>
                    </div>
                    <h4 class="text-sm font-black text-black uppercase tracking-wider mb-1">GTM Container</h4>
                    <p class="text-xs text-gray-500 mb-4">Verify container script, ID format, and live status on Google CDN.</p>
                </div>
                <div>
                    <div id="status_gtm" class="mb-3 text-[11px] font-bold text-gray-400">Untested</div>
                    <button onclick="runSingleTest('gtm', this)" class="w-full py-2 bg-black text-white hover:bg-gray-800 text-xs font-bold uppercase tracking-wider transition-colors">
                        Test GTM Installation
                    </button>
                </div>
            </div>

            <!-- Test 2: GA4 -->
            <div class="bg-white border border-gray-100 p-6 flex flex-col justify-between shadow-sm">
                <div>
                    <div class="w-10 h-10 rounded-full bg-amber-50 text-amber-600 flex items-center justify-center text-lg mb-4">
                        <i class="bi bi-bar-chart-fill"></i>
                    </div>
                    <h4 class="text-sm font-black text-black uppercase tracking-wider mb-1">Google Analytics 4</h4>
                    <p class="text-xs text-gray-500 mb-4">Transmit payload to GA4 validation debug endpoint and detect errors.</p>
                </div>
                <div>
                    <div id="status_ga4" class="mb-3 text-[11px] font-bold text-gray-400">Untested</div>
                    <button onclick="runSingleTest('ga4', this)" class="w-full py-2 bg-black text-white hover:bg-gray-800 text-xs font-bold uppercase tracking-wider transition-colors">
                        Test GA4
                    </button>
                </div>
            </div>

            <!-- Test 3: Meta Pixel -->
            <div class="bg-white border border-gray-100 p-6 flex flex-col justify-between shadow-sm">
                <div>
                    <div class="w-10 h-10 rounded-full bg-indigo-50 text-indigo-600 flex items-center justify-center text-lg mb-4">
                        <i class="bi bi-facebook"></i>
                    </div>
                    <h4 class="text-sm font-black text-black uppercase tracking-wider mb-1">Meta Pixel & CAPI</h4>
                    <p class="text-xs text-gray-500 mb-4">Send test event to Meta Graph API and record response with test code.</p>
                </div>
                <div>
                    <div id="status_meta" class="mb-3 text-[11px] font-bold text-gray-400">Untested</div>
                    <button onclick="runSingleTest('meta', this)" class="w-full py-2 bg-black text-white hover:bg-gray-800 text-xs font-bold uppercase tracking-wider transition-colors">
                        Test Meta Pixel
                    </button>
                </div>
            </div>

            <!-- Test 4: TikTok Pixel -->
            <div class="bg-white border border-gray-100 p-6 flex flex-col justify-between shadow-sm">
                <div>
                    <div class="w-10 h-10 rounded-full bg-gray-100 text-black flex items-center justify-center text-lg mb-4">
                        <i class="bi bi-tiktok"></i>
                    </div>
                    <h4 class="text-sm font-black text-black uppercase tracking-wider mb-1">TikTok Pixel & Events</h4>
                    <p class="text-xs text-gray-500 mb-4">Transmit test payload to TikTok Business Open API and record status.</p>
                </div>
                <div>
                    <div id="status_tiktok" class="mb-3 text-[11px] font-bold text-gray-400">Untested</div>
                    <button onclick="runSingleTest('tiktok', this)" class="w-full py-2 bg-black text-white hover:bg-gray-800 text-xs font-bold uppercase tracking-wider transition-colors">
                        Test TikTok Pixel
                    </button>
                </div>
            </div>

            <!-- Test 5: Google Ads -->
            <div class="bg-white border border-gray-100 p-6 flex flex-col justify-between shadow-sm">
                <div>
                    <div class="w-10 h-10 rounded-full bg-red-50 text-red-600 flex items-center justify-center text-lg mb-4">
                        <i class="bi bi-google"></i>
                    </div>
                    <h4 class="text-sm font-black text-black uppercase tracking-wider mb-1">Google Ads</h4>
                    <p class="text-xs text-gray-500 mb-4">Verify Conversion ID, Label format, and GTM trigger deployment.</p>
                </div>
                <div>
                    <div id="status_google_ads" class="mb-3 text-[11px] font-bold text-gray-400">Untested</div>
                    <button onclick="runSingleTest('google_ads', this)" class="w-full py-2 bg-black text-white hover:bg-gray-800 text-xs font-bold uppercase tracking-wider transition-colors">
                        Test Google Ads
                    </button>
                </div>
            </div>

            <!-- Test 6: DataLayer -->
            <div class="bg-white border border-gray-100 p-6 flex flex-col justify-between shadow-sm">
                <div>
                    <div class="w-10 h-10 rounded-full bg-emerald-50 text-emerald-600 flex items-center justify-center text-lg mb-4">
                        <i class="bi bi-layers-fill"></i>
                    </div>
                    <h4 class="text-sm font-black text-black uppercase tracking-wider mb-1">DataLayer Schema</h4>
                    <p class="text-xs text-gray-500 mb-4">Inspect dataLayer object, GA4 schema, and currency enforcement.</p>
                </div>
                <div>
                    <div id="status_datalayer" class="mb-3 text-[11px] font-bold text-gray-400">Untested</div>
                    <button onclick="runSingleTest('datalayer', this)" class="w-full py-2 bg-black text-white hover:bg-gray-800 text-xs font-bold uppercase tracking-wider transition-colors">
                        Test DataLayer
                    </button>
                </div>
            </div>

            <!-- Test 7: Purchase Event -->
            <div class="bg-white border border-gray-100 p-6 flex flex-col justify-between shadow-sm">
                <div>
                    <div class="w-10 h-10 rounded-full bg-purple-50 text-purple-600 flex items-center justify-center text-lg mb-4">
                        <i class="bi bi-bag-check-fill"></i>
                    </div>
                    <h4 class="text-sm font-black text-black uppercase tracking-wider mb-1">Purchase Pipeline</h4>
                    <p class="text-xs text-gray-500 mb-4">Validate deduplication key, hashing, and multi-channel payload pipeline.</p>
                </div>
                <div>
                    <div id="status_purchase" class="mb-3 text-[11px] font-bold text-gray-400">Untested</div>
                    <button onclick="runSingleTest('purchase', this)" class="w-full py-2 bg-black text-white hover:bg-gray-800 text-xs font-bold uppercase tracking-wider transition-colors">
                        Test Purchase Event
                    </button>
                </div>
            </div>

            <!-- Test 8: Server-Side Delivery -->
            <div class="bg-white border border-gray-100 p-6 flex flex-col justify-between shadow-sm">
                <div>
                    <div class="w-10 h-10 rounded-full bg-cyan-50 text-cyan-600 flex items-center justify-center text-lg mb-4">
                        <i class="bi bi-hdd-network-fill"></i>
                    </div>
                    <h4 class="text-sm font-black text-black uppercase tracking-wider mb-1">Server-Side Delivery</h4>
                    <p class="text-xs text-gray-500 mb-4">Inspect outbound cURL latency, SSL handshake, and connectivity.</p>
                </div>
                <div>
                    <div id="status_server_side" class="mb-3 text-[11px] font-bold text-gray-400">Untested</div>
                    <button onclick="runSingleTest('server_side', this)" class="w-full py-2 bg-black text-white hover:bg-gray-800 text-xs font-bold uppercase tracking-wider transition-colors">
                        Test Server Delivery
                    </button>
                </div>
            </div>
        </div>

        <!-- Diagnostic Log Console -->
        <div class="bg-white border border-gray-100 p-6">
            <div class="flex items-center justify-between pb-3 border-b border-gray-100 mb-4">
                <h4 class="text-sm font-black text-black uppercase tracking-wider flex items-center gap-2">
                    <i class="bi bi-terminal"></i> Diagnostic Inspection Output & Evidence
                </h4>
                <button onclick="clearConsole()" class="text-xs text-gray-400 hover:text-black font-bold uppercase">Clear Output</button>
            </div>

            <div id="diagnosticConsole" class="bg-gray-900 text-emerald-400 font-mono text-xs p-4 rounded min-h-[220px] max-h-[400px] overflow-auto">
                <p class="text-gray-500">// Ready to execute diagnostic tests. Select any test above to begin.</p>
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

    function logToConsole(title, status, message, evidence) {
        const c = document.getElementById('diagnosticConsole');
        const time = new Date().toLocaleTimeString();
        const color = status === 'passed' ? 'text-emerald-400' : (status === 'warning' ? 'text-amber-400' : 'text-red-400');
        
        const block = `
            <div class="mb-4 pb-3 border-b border-gray-800">
                <div class="flex items-center justify-between mb-1">
                    <span class="font-bold text-white">[${time}] ${title}</span>
                    <span class="${color} font-black uppercase">[${status.toUpperCase()}]</span>
                </div>
                <div class="text-gray-300 mb-2">${message || ''}</div>
                <pre class="bg-black/50 text-gray-300 p-2 rounded text-[11px] overflow-auto max-h-48">${JSON.stringify(evidence || {}, null, 2)}</pre>
            </div>
        `;
        c.innerHTML = block + c.innerHTML;
    }

    function clearConsole() {
        document.getElementById('diagnosticConsole').innerHTML = '<p class="text-gray-500">// Diagnostic console cleared.</p>';
    }

    function runSingleTest(key, btn) {
        const origText = btn.innerText;
        btn.innerText = 'Testing...';
        btn.disabled = true;

        const st = document.getElementById('status_' + key);
        if (st) st.innerHTML = '<span class="text-blue-500">Executing...</span>';

        fetch('../api/tracking_api.php?action=test_single&test=' + encodeURIComponent(key))
            .then(res => res.json())
            .then(data => {
                btn.innerText = origText;
                btn.disabled = false;
                if (data.ok && data.result) {
                    const r = data.result;
                    if (st) {
                        const col = r.status === 'passed' ? 'text-emerald-600' : (r.status === 'warning' ? 'text-amber-500' : 'text-red-500');
                        st.innerHTML = `<span class="${col} font-black uppercase"><i class="bi bi-check2"></i> ${r.status}</span>`;
                    }
                    logToConsole(r.title, r.status, r.message, r.evidence);
                } else {
                    if (st) st.innerHTML = '<span class="text-red-500 font-bold">Failed</span>';
                    logToConsole('Test Error (' + key + ')', 'failed', data.error || 'Test failed', null);
                }
            })
            .catch(err => {
                btn.innerText = origText;
                btn.disabled = false;
                if (st) st.innerHTML = '<span class="text-red-500 font-bold">Error</span>';
                logToConsole('Connection Error (' + key + ')', 'failed', err.message, null);
            });
    }

    async function runAllTests() {
        const tests = ['gtm', 'ga4', 'meta', 'tiktok', 'google_ads', 'datalayer', 'purchase', 'server_side'];
        const btn = document.getElementById('runAllBtn');
        btn.disabled = true;
        btn.innerHTML = '<i class="bi bi-arrow-repeat animate-spin"></i> Executing Diagnostic Suite...';

        for (const t of tests) {
            const b = document.querySelector(`button[onclick*="'${t}'"]`);
            if (b) {
                b.click();
                await new Promise(r => setTimeout(r, 800));
            }
        }

        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-play-fill text-sm"></i> Run Full Diagnostic Suite (All 8 Tests)';
    }
</script>

</body>
</html>
