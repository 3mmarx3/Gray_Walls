<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/page_access.php';
require_once __DIR__ . '/../includes/csrf_helper.php';

pommy_require_page_access($pdo, 'manage_customers');

$successMsg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    pommy_require_csrf('POST');
    $act = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    if ($act === 'update' && $id > 0) {
        $status = in_array($_POST['status'] ?? '', ['new', 'read', 'replied', 'archived'], true) ? (string)$_POST['status'] : 'read';
        $notes = trim((string)($_POST['admin_notes'] ?? ''));
        $pdo->prepare('UPDATE contact_messages SET status = ?, admin_notes = ? WHERE id = ?')->execute([$status, $notes ?: null, $id]);
        gwLogActivity($pdo, 'update_contact_message', 'contact_messages', (string)$id, $status);
        $successMsg = 'Message updated.';
    } elseif ($act === 'delete' && $id > 0) {
        $pdo->prepare('DELETE FROM contact_messages WHERE id = ?')->execute([$id]);
        $successMsg = 'Message deleted.';
    }
}

$statusFilter = trim((string)($_GET['status'] ?? ''));
$sql = 'SELECT * FROM contact_messages';
$params = [];
if ($statusFilter !== '') {
    $sql .= ' WHERE status = ?';
    $params[] = $statusFilter;
}
$sql .= ' ORDER BY id DESC LIMIT 100';
$st = $pdo->prepare($sql);
$st->execute($params);
$messages = $st->fetchAll(PDO::FETCH_ASSOC);

$page_title = 'Contact Messages';
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contact Messages — Gray Walls Admin</title>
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
        <div class="flex items-end justify-between gap-4">
            <div>
                <p class="text-xs font-bold uppercase tracking-widest text-[#765338]">Customer Inquiries</p>
                <h2 class="font-display text-4xl font-black text-black">Contact Messages (<?= count($messages) ?>)</h2>
            </div>
            <form method="GET" class="flex gap-2">
                <select name="status" onchange="this.form.submit()" class="border border-gray-300 bg-white rounded px-3 py-2 text-xs font-bold">
                    <option value="">All Statuses</option>
                    <?php foreach (['new','read','replied','archived'] as $s): ?>
                        <option value="<?= $s ?>" <?= $statusFilter === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
                    <?php endforeach; ?>
                </select>
            </form>
        </div>

        <?php if ($successMsg): ?><div class="p-4 bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-bold rounded"><?= e($successMsg) ?></div><?php endif; ?>

        <?php if (!$messages): ?>
            <div class="bg-white border border-gray-100 p-12 text-center text-gray-500 text-sm">No contact messages yet. Submissions from the public Contact page appear here automatically.</div>
        <?php else: ?>
        <div class="space-y-4">
            <?php foreach ($messages as $m): ?>
            <div class="bg-white border border-gray-100 p-5">
                <div class="flex flex-wrap items-start justify-between gap-3 mb-3">
                    <div>
                        <span class="font-black text-base"><?= e((string)$m['full_name']) ?></span>
                        <span class="text-xs text-gray-500 ml-2"><?= e((string)$m['email']) ?><?php if (!empty($m['phone'])): ?> · <?= e((string)$m['phone']) ?><?php endif; ?></span>
                        <?php if (!empty($m['subject'])): ?><div class="text-xs font-bold text-[#765338] mt-0.5">Subject: <?= e((string)$m['subject']) ?></div><?php endif; ?>
                    </div>
                    <span class="text-xs text-gray-400"><?= e((string)$m['created_at']) ?></span>
                </div>
                <p class="text-sm text-gray-700 bg-gray-50 p-3 rounded border border-gray-100 whitespace-pre-line"><?= e((string)$m['message']) ?></p>
                <form method="POST" class="mt-3 flex flex-wrap items-center gap-2">
                    <?= pommy_csrf_input() ?>
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                    <select name="status" class="border border-gray-300 rounded px-2.5 py-1.5 text-xs font-bold bg-white">
                        <?php foreach (['new','read','replied','archived'] as $s): ?>
                            <option value="<?= $s ?>" <?= $m['status'] === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <input type="text" name="admin_notes" value="<?= e((string)($m['admin_notes'] ?? '')) ?>" placeholder="Internal note..." class="border border-gray-300 rounded px-3 py-1.5 text-xs flex-1 min-w-[180px]">
                    <button type="submit" class="px-4 py-1.5 bg-black text-white text-[10px] tracking-[2px] hover:bg-gray-800 transition-colors font-bold cursor-pointer">Save</button>
                    <a href="mailto:<?= e((string)$m['email']) ?>" class="px-3 py-1.5 bg-gray-100 hover:bg-gray-200 rounded text-xs font-bold">Reply Email</a>
                </form>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</main>
</body>
</html>
