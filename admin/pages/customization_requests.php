<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/page_access.php';
require_once __DIR__ . '/../includes/csrf_helper.php';

pommy_require_page_access($pdo, 'manage_customers');

$statuses = [
    'new' => ['label' => 'New', 'cls' => 'bg-blue-100 text-blue-800'],
    'reviewing' => ['label' => 'Reviewing', 'cls' => 'bg-indigo-100 text-indigo-800'],
    'contacted' => ['label' => 'Contacted', 'cls' => 'bg-amber-100 text-amber-800'],
    'quoted' => ['label' => 'Quoted', 'cls' => 'bg-purple-100 text-purple-800'],
    'approved' => ['label' => 'Approved', 'cls' => 'bg-teal-100 text-teal-800'],
    'in_production' => ['label' => 'In Production', 'cls' => 'bg-orange-100 text-orange-800'],
    'completed' => ['label' => 'Completed', 'cls' => 'bg-emerald-100 text-emerald-800'],
    'cancelled' => ['label' => 'Cancelled', 'cls' => 'bg-red-100 text-red-800'],
];

$successMsg = '';
$errorMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    pommy_require_csrf('POST');
    $act = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);

    if ($act === 'update_request' && $id > 0) {
        $newStatus = isset($statuses[$_POST['status'] ?? '']) ? (string)$_POST['status'] : 'new';
        $notes = trim((string)($_POST['admin_notes'] ?? ''));
        $pdo->prepare('UPDATE customization_requests SET status = ?, admin_notes = ? WHERE id = ?')->execute([$newStatus, $notes ?: null, $id]);
        gwLogActivity($pdo, 'update_customization_request', 'customization_requests', (string)$id, 'Status: ' . $newStatus);
        $successMsg = 'Request #' . $id . ' updated.';
    } elseif ($act === 'delete' && $id > 0) {
        $pdo->prepare('DELETE FROM customization_requests WHERE id = ?')->execute([$id]);
        gwLogActivity($pdo, 'delete_customization_request', 'customization_requests', (string)$id);
        $successMsg = 'Request deleted.';
    }
}

$q = trim((string)($_GET['q'] ?? ''));
$statusFilter = trim((string)($_GET['status'] ?? ''));
$dateFrom = trim((string)($_GET['date_from'] ?? ''));
$dateTo = trim((string)($_GET['date_to'] ?? ''));

$sql = 'SELECT * FROM customization_requests WHERE 1=1';
$params = [];
if ($q !== '') {
    $sql .= ' AND (request_code LIKE ? OR customer_name LIKE ? OR email LIKE ? OR phone LIKE ? OR product_name LIKE ?)';
    for ($i = 0; $i < 5; $i++) $params[] = "%{$q}%";
}
if ($statusFilter !== '' && isset($statuses[$statusFilter])) {
    $sql .= ' AND status = ?';
    $params[] = $statusFilter;
}
if ($dateFrom !== '') {
    $sql .= ' AND DATE(created_at) >= ?';
    $params[] = $dateFrom;
}
if ($dateTo !== '') {
    $sql .= ' AND DATE(created_at) <= ?';
    $params[] = $dateTo;
}
$sql .= ' ORDER BY id DESC LIMIT 200';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$requests = $stmt->fetchAll(PDO::FETCH_ASSOC);

// CSV export
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="graywalls_customization_requests_' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['ID', 'Code', 'Customer', 'Email', 'Phone', 'Product', 'Room', 'Width', 'Height', 'Unit', 'Status', 'Created At', 'Admin Notes']);
    foreach ($requests as $r) {
        fputcsv($out, [
            $r['id'], $r['request_code'], $r['customer_name'], $r['email'], $r['phone'],
            $r['product_name'], $r['room_type'], $r['wall_width'], $r['wall_height'], $r['measurement_unit'],
            $r['status'], $r['created_at'], $r['admin_notes'],
        ]);
    }
    fclose($out);
    exit;
}

$viewId = (int)($_GET['view'] ?? 0);
$viewing = null;
foreach ($requests as $r) {
    if ((int)$r['id'] === $viewId) {
        $viewing = $r;
        break;
    }
}

$page_title = 'Customization Requests';
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customization Requests — Gray Walls Admin</title>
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
        <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
            <div>
                <p class="text-xs font-bold uppercase tracking-widest text-[#765338]">Customer Bespoke Workflow</p>
                <h2 class="font-display text-4xl font-black text-black">Customization Requests (<?= count($requests) ?>)</h2>
            </div>
            <div class="flex gap-2">
                <a href="?<?= e(http_build_query(array_merge($_GET, ['export' => 'csv']))) ?>" class="px-4 py-2.5 bg-white border border-gray-300 text-xs font-bold uppercase rounded hover:bg-gray-50"><i class="bi bi-download"></i> Export CSV</a>
            </div>
        </div>

        <?php if ($successMsg): ?><div class="p-4 bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-bold rounded"><?= e($successMsg) ?></div><?php endif; ?>

        <form method="GET" class="bg-white border border-gray-100 p-4 grid sm:grid-cols-5 gap-3">
            <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search name, phone, code, product..." class="sm:col-span-2 border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-xs">
            <select name="status" class="border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-xs bg-white">
                <option value="">All Statuses</option>
                <?php foreach ($statuses as $k => $st): ?>
                    <option value="<?= e($k) ?>" <?= $statusFilter === $k ? 'selected' : '' ?>><?= e($st['label']) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="date" name="date_from" value="<?= e($dateFrom) ?>" class="border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-xs">
            <div class="flex gap-2">
                <input type="date" name="date_to" value="<?= e($dateTo) ?>" class="border border-gray-300 rounded px-2 py-2 text-xs w-full">
                <button type="submit" class="px-4 py-2 bg-black text-white text-[10px] tracking-[2px] hover:bg-gray-800 transition-colors font-bold uppercase cursor-pointer">Filter</button>
            </div>
        </form>

        <?php if ($viewing): ?>
        <div class="bg-white border-2 border-black p-6 space-y-5">
            <div class="flex items-start justify-between border-b pb-3">
                <div>
                    <span class="text-xs font-mono font-bold text-[#765338]"><?= e((string)$viewing['request_code']) ?></span>
                    <h3 class="text-xl font-black"><?= e((string)$viewing['customer_name']) ?> — <?= e((string)($viewing['product_name'] ?: 'Custom Design')) ?></h3>
                    <p class="text-xs text-gray-500">Submitted <?= e((string)$viewing['created_at']) ?></p>
                </div>
                <a href="customization_requests.php" class="text-xs font-bold text-gray-500 hover:text-black">Close ✕</a>
            </div>
            <div class="grid md:grid-cols-3 gap-6 text-sm">
                <div class="space-y-1.5">
                    <div class="text-xs font-bold uppercase text-gray-400">Customer Contact</div>
                    <div><b>Email:</b> <a href="mailto:<?= e((string)$viewing['email']) ?>" class="text-[#765338] underline"><?= e((string)$viewing['email']) ?></a></div>
                    <div><b>Phone:</b> <a href="tel:<?= e((string)$viewing['phone']) ?>" class="underline"><?= e((string)$viewing['phone']) ?></a></div>
                    <div class="pt-2">
                        <a href="https://wa.me/<?= e(preg_replace('/[^0-9]/', '', (string)$viewing['phone'])) ?>" target="_blank" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-[#25D366] text-white rounded text-xs font-bold"><i class="bi bi-whatsapp"></i> WhatsApp Customer</a>
                    </div>
                </div>
                <div class="space-y-1.5">
                    <div class="text-xs font-bold uppercase text-gray-400">Wall & Design Specs</div>
                    <div><b>Room Type:</b> <?= e((string)$viewing['room_type']) ?></div>
                    <div><b>Dimensions:</b> <?= e((string)$viewing['wall_width']) ?> × <?= e((string)$viewing['wall_height']) ?> <?= strtoupper(e((string)$viewing['measurement_unit'])) ?></div>
                    <?php if (!empty($viewing['preferred_design'])): ?><div><b>Preferred Design:</b> <?= e((string)$viewing['preferred_design']) ?></div><?php endif; ?>
                    <?php if (!empty($viewing['additional_info'])): ?><div><b>Additional Info:</b> <?= e((string)$viewing['additional_info']) ?></div><?php endif; ?>
                </div>
                <div class="space-y-2">
                    <div class="text-xs font-bold uppercase text-gray-400">Reference Image</div>
                    <?php if (!empty($viewing['reference_image'])): ?>
                        <img src="<?= e(gwUrl((string)$viewing['reference_image'])) ?>" class="w-full max-h-44 object-cover rounded border" alt="Reference">
                        <a href="<?= e(gwUrl((string)$viewing['reference_image'])) ?>" download class="inline-block text-xs font-bold text-[#765338] underline"><i class="bi bi-download"></i> Download Reference Image</a>
                    <?php else: ?>
                        <p class="text-xs text-gray-400">No reference image uploaded.</p>
                    <?php endif; ?>
                </div>
            </div>
            <div class="bg-gray-50 p-4 rounded border text-sm">
                <div class="text-xs font-bold uppercase text-gray-400 mb-1">Customer Description</div>
                <p class="whitespace-pre-line"><?= e((string)$viewing['description']) ?></p>
            </div>
            <form method="POST" class="grid md:grid-cols-3 gap-4 pt-3 border-t">
                <?= pommy_csrf_input() ?>
                <input type="hidden" name="action" value="update_request">
                <input type="hidden" name="id" value="<?= (int)$viewing['id'] ?>">
                <div>
                    <label class="block text-xs font-bold uppercase text-gray-500 mb-1">Request Status</label>
                    <select name="status" class="w-full border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm bg-white">
                        <?php foreach ($statuses as $k => $st): ?>
                            <option value="<?= e($k) ?>" <?= $viewing['status'] === $k ? 'selected' : '' ?>><?= e($st['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="md:col-span-2">
                    <label class="block text-xs font-bold uppercase text-gray-500 mb-1">Internal Admin Notes</label>
                    <div class="flex gap-2">
                        <input type="text" name="admin_notes" value="<?= e((string)($viewing['admin_notes'] ?? '')) ?>" placeholder="Quote sent, waiting for layout approval..." class="flex-1 border border-gray-200 bg-[#f9f9f9] px-3 py-2 font-bold outline-none focus:border-black focus:bg-white transition-colors text-sm">
                        <button type="submit" class="px-5 py-2 bg-black text-white text-[10px] tracking-[2px] hover:bg-gray-800 transition-colors font-bold uppercase cursor-pointer">Save Update</button>
                    </div>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <div class="bg-white border border-gray-100 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-[#fcfcfc] text-[10px] tracking-[1px] uppercase tracking-wider text-gray-500 border-b">
                        <tr>
                            <th class="px-4 py-3">Request</th>
                            <th class="px-4 py-3">Customer</th>
                            <th class="px-4 py-3">Product & Room</th>
                            <th class="px-4 py-3">Dimensions</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Date</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <?php if (!$requests): ?>
                            <tr><td colspan="7" class="px-4 py-10 text-center text-gray-500">No customization requests match your filters yet.</td></tr>
                        <?php else: foreach ($requests as $r):
                            $stMeta = $statuses[$r['status']] ?? ['label' => ucfirst((string)$r['status']), 'cls' => 'bg-gray-100 text-gray-700'];
                        ?>
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-3 font-mono text-xs font-bold text-[#765338]"><?= e((string)$r['request_code']) ?></td>
                            <td class="px-4 py-3">
                                <div class="font-bold"><?= e((string)$r['customer_name']) ?></div>
                                <div class="text-xs text-gray-500"><?= e((string)$r['phone']) ?> · <?= e((string)$r['email']) ?></div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-bold"><?= e((string)($r['product_name'] ?: 'Custom')) ?></div>
                                <div class="text-xs text-gray-500"><?= e((string)$r['room_type']) ?></div>
                            </td>
                            <td class="px-4 py-3 text-xs font-bold whitespace-nowrap"><?= e((string)$r['wall_width']) ?> × <?= e((string)$r['wall_height']) ?> <?= strtoupper(e((string)$r['measurement_unit'])) ?></td>
                            <td class="px-4 py-3"><span class="px-2.5 py-1 rounded-full text-[11px] font-bold <?= $stMeta['cls'] ?>"><?= e($stMeta['label']) ?></span></td>
                            <td class="px-4 py-3 text-xs text-gray-500 whitespace-nowrap"><?= e((string)$r['created_at']) ?></td>
                            <td class="px-4 py-3 text-right space-x-1.5 whitespace-nowrap">
                                <a href="?view=<?= (int)$r['id'] ?>" class="px-3 py-1.5 bg-black text-white text-[10px] tracking-[2px] hover:bg-gray-800 transition-colors font-bold">Details</a>
                                <form method="POST" class="inline" onsubmit="return confirm('Delete this request?')">
                                    <?= pommy_csrf_input() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                    <button type="submit" class="px-2.5 py-1.5 bg-red-50 text-red-700 rounded text-xs font-bold cursor-pointer">Delete</button>
                                </form>
                            </td>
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
