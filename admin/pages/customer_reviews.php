<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/session.php';
header('Cache-Control: no-store, no-cache, must-revalidate, private');
header('Pragma: no-cache');

$dbCandidates = [
    __DIR__ . '/../config/db.php',
    __DIR__ . '/../../config/db.php',
    __DIR__ . '/../includes/config/db.php',
    __DIR__ . '/../../includes/config/db.php',
    __DIR__ . '/db.php',
];

$dbLoaded = false;
foreach ($dbCandidates as $dbFile) {
    if (is_file($dbFile)) {
        require_once $dbFile;
        $dbLoaded = true;
        break;
    }
}

if (!$dbLoaded || !isset($pdo)) {
    http_response_code(500);
    exit('Database configuration file not found.');
}

function e(?string $v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function gwReviewImgSrc(string $src): string {
    if ($src === '') {
        return '';
    }
    if (strpos($src, 'http://') === 0 || strpos($src, 'https://') === 0 || strpos($src, '/') === 0) {
        return $src;
    }
    if (strpos($src, 'uploads/') === 0) {
        return '../../' . $src;
    }
    return 'https://images.unsplash.com/photo-' . $src . '?auto=format&fit=crop&w=300&q=75';
}

$role = strtolower((string)($_SESSION['gw_user']['role'] ?? ''));
$isAdmin = !empty($_SESSION['gw_user']) && in_array($role, ['admin', 'super_admin'], true);
if (!$isAdmin) {
    header('Location: ../auth/login.php');
    exit;
}

if (empty($_SESSION['gw_csrf'])) {
    $_SESSION['gw_csrf'] = bin2hex(random_bytes(32));
}
$csrfToken = (string)$_SESSION['gw_csrf'];

$pdo->exec("
    CREATE TABLE IF NOT EXISTS home_reviews (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        author_en VARCHAR(150) NOT NULL DEFAULT '',
        author_ar VARCHAR(150) NOT NULL DEFAULT '',
        quote_en TEXT NOT NULL,
        quote_ar TEXT NOT NULL,
        material_en VARCHAR(100) NOT NULL DEFAULT 'Non-woven',
        material_ar VARCHAR(100) NOT NULL DEFAULT 'نان وفن',
        avatar_char VARCHAR(10) NOT NULL DEFAULT 'G',
        review_date DATE DEFAULT NULL,
        review_time VARCHAR(20) DEFAULT NULL,
        customer_image VARCHAR(255) DEFAULT NULL,
        sort_order INT NOT NULL DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$revCols = $pdo->query("SHOW COLUMNS FROM home_reviews")->fetchAll(PDO::FETCH_COLUMN);
if (!in_array('review_date', $revCols, true)) {
    $pdo->exec("ALTER TABLE home_reviews ADD COLUMN review_date DATE DEFAULT NULL");
}
if (!in_array('review_time', $revCols, true)) {
    $pdo->exec("ALTER TABLE home_reviews ADD COLUMN review_time VARCHAR(20) DEFAULT NULL");
}
if (!in_array('customer_image', $revCols, true)) {
    $pdo->exec("ALTER TABLE home_reviews ADD COLUMN customer_image VARCHAR(255) DEFAULT NULL");
}
if (!in_array('created_at', $revCols, true)) {
    $pdo->exec("ALTER TABLE home_reviews ADD COLUMN created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP");
}

$uploadDir = __DIR__ . '/../../uploads/reviews/';
if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0755, true);
}

function gwUploadReviewFile(array $file, string $targetDir): ?string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return null;
    }
    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return null;
    }
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? (string)finfo_file($finfo, $tmp) : '';
    if ($finfo) {
        finfo_close($finfo);
    }
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];
    if (!isset($allowed[$mime])) {
        return null;
    }
    $ext = $allowed[$mime];
    $filename = 'rev_' . bin2hex(random_bytes(8)) . '.' . $ext;
    $dest = rtrim($targetDir, '/') . '/' . $filename;
    if (move_uploaded_file($tmp, $dest)) {
        return 'uploads/reviews/' . $filename;
    }
    return null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_review'])) {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedToken)) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }
    $id = (int)($_POST['delete_review'] ?? 0);
    if ($id > 0) {
        $stmtImg = $pdo->prepare('SELECT customer_image FROM home_reviews WHERE id = ?');
        $stmtImg->execute([$id]);
        $oldImg = (string)$stmtImg->fetchColumn();

        $stmt = $pdo->prepare('DELETE FROM home_reviews WHERE id = ?');
        $stmt->execute([$id]);

        if ($oldImg !== '' && strpos($oldImg, 'uploads/reviews/') === 0 && is_file(__DIR__ . '/../../' . $oldImg)) {
            @unlink(__DIR__ . '/../../' . $oldImg);
        }
    }
    header('Location: customer_reviews.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_review'])) {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedToken)) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }

    $id = (int)($_POST['review_id'] ?? 0);
    $customerName = trim((string)($_POST['customer_name'] ?? ''));
    $customerNameAr = trim((string)($_POST['customer_name_ar'] ?? ''));
    if ($customerNameAr === '') {
        $customerNameAr = $customerName;
    }
    $reviewDate = trim((string)($_POST['review_date'] ?? ''));
    if ($reviewDate === '') {
        $reviewDate = date('Y-m-d');
    }
    $reviewTime = trim((string)($_POST['review_time'] ?? ''));
    if ($reviewTime === '') {
        $reviewTime = date('H:i');
    }
    $comment = trim((string)($_POST['comment'] ?? ''));
    $commentAr = trim((string)($_POST['comment_ar'] ?? ''));
    if ($commentAr === '') {
        $commentAr = $comment;
    }
    $materialEn = trim((string)($_POST['material_en'] ?? 'Non-woven'));
    if ($materialEn === '') {
        $materialEn = 'Non-woven';
    }
    $materialAr = trim((string)($_POST['material_ar'] ?? 'نان وفن'));
    if ($materialAr === '') {
        $materialAr = 'نان وفن';
    }
    $avatarChar = mb_strtoupper(mb_substr($customerName !== '' ? $customerName : 'G', 0, 1, 'UTF-8'), 'UTF-8');

    $customerImage = !empty($_FILES['customer_image']) ? gwUploadReviewFile($_FILES['customer_image'], $uploadDir) : null;

    if ($customerName !== '' && $comment !== '') {
        if ($id > 0) {
            if ($customerImage !== null) {
                $stmtOld = $pdo->prepare('SELECT customer_image FROM home_reviews WHERE id = ?');
                $stmtOld->execute([$id]);
                $prevImg = (string)$stmtOld->fetchColumn();
                if ($prevImg !== '' && strpos($prevImg, 'uploads/reviews/') === 0 && is_file(__DIR__ . '/../../' . $prevImg)) {
                    @unlink(__DIR__ . '/../../' . $prevImg);
                }

                $stmt = $pdo->prepare('UPDATE home_reviews SET author_en = ?, author_ar = ?, quote_en = ?, quote_ar = ?, material_en = ?, material_ar = ?, avatar_char = ?, review_date = ?, review_time = ?, customer_image = ? WHERE id = ?');
                $stmt->execute([$customerName, $customerNameAr, $comment, $commentAr, $materialEn, $materialAr, $avatarChar, $reviewDate, $reviewTime, $customerImage, $id]);
            } else {
                $stmt = $pdo->prepare('UPDATE home_reviews SET author_en = ?, author_ar = ?, quote_en = ?, quote_ar = ?, material_en = ?, material_ar = ?, avatar_char = ?, review_date = ?, review_time = ? WHERE id = ?');
                $stmt->execute([$customerName, $customerNameAr, $comment, $commentAr, $materialEn, $materialAr, $avatarChar, $reviewDate, $reviewTime, $id]);
            }
        } else {
            $maxSort = (int)$pdo->query('SELECT COALESCE(MAX(sort_order), 0) FROM home_reviews')->fetchColumn();
            $stmt = $pdo->prepare('INSERT INTO home_reviews (author_en, author_ar, quote_en, quote_ar, material_en, material_ar, avatar_char, review_date, review_time, customer_image, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $stmt->execute([$customerName, $customerNameAr, $comment, $commentAr, $materialEn, $materialAr, $avatarChar, $reviewDate, $reviewTime, $customerImage, $maxSort + 1]);
        }
    }

    header('Location: customer_reviews.php');
    exit;
}

$stmt = $pdo->query('SELECT * FROM home_reviews ORDER BY id DESC');
$rawReviews = $stmt->fetchAll();

$reviews = [];
foreach ($rawReviews as $r) {
    $authorEn = trim((string)($r['author_en'] ?? ''));
    $authorAr = trim((string)($r['author_ar'] ?? ''));
    $quoteEn  = trim((string)($r['quote_en'] ?? ''));
    $quoteAr  = trim((string)($r['quote_ar'] ?? ''));
    $rDate    = trim((string)($r['review_date'] ?? ''));
    if ($rDate === '' && !empty($r['created_at'])) {
        $rDate = date('Y-m-d', strtotime((string)$r['created_at']));
    }
    $rTime = trim((string)($r['review_time'] ?? ''));
    if ($rTime === '' && !empty($r['created_at'])) {
        $rTime = date('H:i', strtotime((string)$r['created_at']));
    }

    $reviews[] = [
        'id'             => (int)$r['id'],
        'customer_name'  => $authorEn !== '' ? $authorEn : $authorAr,
        'author_ar'      => $authorAr !== '' ? $authorAr : $authorEn,
        'review_date'    => $rDate,
        'review_time'    => $rTime,
        'customer_image' => (string)($r['customer_image'] ?? ''),
        'comment'        => $quoteEn !== '' ? $quoteEn : $quoteAr,
        'quote_ar'       => $quoteAr !== '' ? $quoteAr : $quoteEn,
        'material_en'    => (string)($r['material_en'] ?? 'Non-woven'),
        'material_ar'    => (string)($r['material_ar'] ?? 'نان وفن'),
    ];
}

$reviewsCount = count($reviews);
$withImageCount = count(array_filter($reviews, static fn($r) => !empty($r['customer_image'])));
?>
<!DOCTYPE html>
<html lang="en" dir="ltr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Customer Reviews — Gray Walls Admin</title>
<link rel="icon" href="../../logo/gray-walls-G-charcoal.png">
<script src="https://cdn.tailwindcss.com"></script>
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800;900&display=swap" rel="stylesheet">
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
.field-input {
    width: 100%;
    height: 44px;
    border: 1px solid #e5e7eb;
    background: #f9f9f9;
    padding: 0 1rem;
    font-size: 0.875rem;
    font-weight: 600;
    color: #111;
    outline: none;
    transition: border-color .2s, background .2s;
    font-family: 'Cairo', sans-serif;
    appearance: none;
}
.field-input:focus { border-color: #000; background: #fff; }
.field-label {
    display: block;
    margin-bottom: 6px;
    font-size: 0.72rem;
    font-weight: 800;
    color: #6b7280;
    text-transform: uppercase;
    letter-spacing: .08em;
}
.custom-scrollbar::-webkit-scrollbar { height: 5px; width: 5px; }
.custom-scrollbar::-webkit-scrollbar-track { background: #f5f3ef; }
.custom-scrollbar::-webkit-scrollbar-thumb { background: #d1d5db; }
.circle-img {
    width: 42px;
    height: 42px;
    border-radius: 9999px;
    object-fit: cover;
    border: 1px solid #e5e7eb;
    background: #f3f4f6;
}
.upload-box {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 8px;
    height: 110px;
    border: 1px dashed #d1d5db;
    background: #fcfcfc;
    cursor: pointer;
    transition: border-color .2s, background .2s;
}
.upload-box:hover {
    border-color: #000;
    background: #f6f6f6;
}
.upload-box span {
    font-size: 0.72rem;
    font-weight: 700;
    color: #6b7280;
    text-align: center;
}
</style>
</head>
<body class="bg-[#f5f3ef] text-black overflow-hidden flex h-screen">

<?php if (is_file(__DIR__ . '/../includes/aside.php')) { include __DIR__ . '/../includes/aside.php'; } ?>
<div id="sidebarOverlay" class="hidden fixed inset-0 bg-black/60 z-40 md:hidden"></div>

<div id="reviewModal" class="hidden fixed inset-0 z-[99999] flex items-center justify-center p-4">
    <div class="absolute inset-0 bg-black/50" onclick="closeModal()"></div>
    <div class="relative w-full max-w-md bg-white p-8 z-10 overflow-y-auto max-h-[90vh] custom-scrollbar">
        <div class="mb-6 flex items-center justify-between border-b border-gray-100 pb-5">
            <h4 class="font-display text-xl font-black text-black" id="modalTitle">Add New Review</h4>
            <button type="button" onclick="closeModal()" class="w-8 h-8 flex items-center justify-center border border-gray-200 text-gray-400 hover:border-black hover:text-black transition-all cursor-pointer">
                <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
            </button>
        </div>

        <form method="POST" action="customer_reviews.php" enctype="multipart/form-data" class="space-y-4">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="save_review" value="1">
            <input type="hidden" name="review_id" id="review_id" value="0">

            <div>
                <label class="field-label">Customer Name (English)</label>
                <input type="text" name="customer_name" id="customer_name" class="field-input" required>
            </div>

            <div>
                <label class="field-label">Customer Name (Arabic)</label>
                <input type="text" name="customer_name_ar" id="customer_name_ar" class="field-input">
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="field-label">Date</label>
                    <input type="date" name="review_date" id="review_date" value="<?= e(date('Y-m-d')) ?>" class="field-input" required>
                </div>

                <div>
                    <label class="field-label">Time</label>
                    <input type="time" name="review_time" id="review_time" value="<?= e(date('H:i')) ?>" class="field-input" required>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-4">
                <div>
                    <label class="field-label">Material (EN)</label>
                    <input type="text" name="material_en" id="material_en" value="Non-woven" class="field-input">
                </div>
                <div>
                    <label class="field-label">Material (AR)</label>
                    <input type="text" name="material_ar" id="material_ar" value="نان وفن" class="field-input">
                </div>
            </div>

            <div>
                <label class="field-label">Customer Image <span class="text-xs text-gray-400 font-normal lowercase">(Optional)</span></label>
                <label class="upload-box">
                    <span>Upload / Replace image</span>
                    <input type="file" name="customer_image" id="customer_image" accept="image/*" class="hidden" onchange="previewImg(this, 'customer_img_preview')">
                </label>
                <img id="customer_img_preview" class="hidden w-20 h-20 object-cover rounded-full mt-3 border border-gray-100 mx-auto" alt="">
            </div>

            <div>
                <label class="field-label">Comment / Review (English)</label>
                <textarea name="comment" id="comment" rows="3" class="field-input h-auto py-3" style="height:90px;" required></textarea>
            </div>

            <div>
                <label class="field-label">Comment / Review (Arabic)</label>
                <textarea name="comment_ar" id="comment_ar" rows="3" class="field-input h-auto py-3" style="height:90px;"></textarea>
            </div>

            <div class="flex items-center justify-end gap-3 pt-2 border-t border-gray-100">
                <button type="button" onclick="closeModal()" class="px-5 py-2.5 border border-gray-200 text-xs tracking-[1px] font-bold text-gray-600 uppercase hover:border-black hover:text-black transition-all cursor-pointer">Cancel</button>
                <button type="submit" class="px-5 py-2.5 bg-black text-white text-xs tracking-[1px] font-bold uppercase hover:bg-gray-800 transition-colors cursor-pointer">Save</button>
            </div>
        </form>
    </div>
</div>

<main class="flex-1 flex flex-col h-full overflow-hidden">
<?php if (is_file(__DIR__ . '/../includes/header.php')) { include __DIR__ . '/../includes/header.php'; } ?>

<div class="flex-1 overflow-y-auto p-6 md:p-10">
    <div class="mb-10 flex flex-col md:flex-row md:items-end justify-between gap-4">
        <div>
            <h1 class="font-display text-4xl font-black text-black mb-1">Customer Reviews</h1>
            <p class="text-sm text-gray-500 font-bold">Manage and view Gray Walls customer testimonials</p>
        </div>
        <button type="button" onclick="openAddModal()" class="inline-flex items-center gap-2 px-5 py-2.5 bg-black text-white text-[10px] tracking-[2px] font-bold uppercase hover:bg-gray-800 transition-colors self-start md:self-auto cursor-pointer">
            <svg width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
            Add Review
        </button>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-10">
        <div class="bg-white p-6 border border-gray-100">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-[10px] tracking-[1px] text-gray-500 font-bold uppercase">Total Reviews</h3>
                <span class="w-8 h-8 bg-[#f6f6f6] flex items-center justify-center"><i class="bi bi-chat-left-text"></i></span>
            </div>
            <p class="font-display text-3xl font-black text-black mb-2"><?= $reviewsCount ?></p>
            <p class="text-xs text-gray-400 font-bold">Total number of reviews</p>
        </div>
        <div class="bg-black p-6 border border-black">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-[10px] tracking-[1px] text-gray-400 font-bold uppercase">Latest Review</h3>
                <span class="w-8 h-8 bg-white/10 text-white flex items-center justify-center"><i class="bi bi-clock"></i></span>
            </div>
            <p class="font-display text-3xl font-black text-white mb-2"><?= ($reviewsCount > 0 && $reviews[0]['review_date'] !== '') ? e((string)$reviews[0]['review_date']) : '--' ?></p>
            <p class="text-xs text-gray-500 font-bold"><?= ($reviewsCount > 0 && $reviews[0]['review_time'] !== '') ? e((string)$reviews[0]['review_time']) : 'No data' ?></p>
        </div>
        <div class="bg-white p-6 border border-gray-100">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-[10px] tracking-[1px] text-gray-500 font-bold uppercase">Reviews With Image</h3>
                <span class="w-8 h-8 bg-[#f6f6f6] flex items-center justify-center"><i class="bi bi-image"></i></span>
            </div>
            <p class="font-display text-3xl font-black text-black mb-2"><?= $withImageCount ?></p>
            <p class="text-xs text-gray-400 font-bold">Contains customer image</p>
        </div>
    </div>

    <div class="bg-white border border-gray-100">
        <div class="p-6 border-b border-gray-100 flex items-center justify-between">
            <div class="flex items-center gap-3">
                <h2 class="font-display text-2xl font-black text-black">Reviews List</h2>
                <span class="inline-block border border-gray-200 px-2 py-0.5 text-[10px] tracking-[1px] font-bold text-gray-500 uppercase"><?= $reviewsCount ?> Review(s)</span>
            </div>
        </div>

        <div class="overflow-x-auto custom-scrollbar">
            <table class="w-full text-left border-collapse min-w-[900px]">
                <thead>
                    <tr class="bg-[#fcfcfc] border-b border-gray-100 text-[10px] tracking-[1px] text-gray-500 uppercase">
                        <th class="py-4 px-6 font-bold">#</th>
                        <th class="py-4 px-6 font-bold">Image</th>
                        <th class="py-4 px-6 font-bold">Name</th>
                        <th class="py-4 px-6 font-bold">Date</th>
                        <th class="py-4 px-6 font-bold">Time</th>
                        <th class="py-4 px-6 font-bold">Comment / Review</th>
                        <th class="py-4 px-6 font-bold text-center">Actions</th>
                    </tr>
                </thead>
                <tbody class="text-sm">
                    <?php if (!empty($reviews)): ?>
                        <?php foreach ($reviews as $row): ?>
                        <?php
                            $rid = (int)$row['id'];
                            $rawImg = (string)($row['customer_image'] ?? '');
                            $imgSrc = gwReviewImgSrc($rawImg);
                        ?>
                        <tr class="border-b border-gray-50 hover:bg-[#f6f6f6] transition-colors">
                            <td class="py-4 px-6">
                                <span class="font-black text-gray-400 text-xs"><?= e(str_pad((string)$rid, 3, '0', STR_PAD_LEFT)) ?></span>
                            </td>
                            <td class="py-4 px-6">
                                <?php if ($imgSrc !== ''): ?>
                                    <img src="<?= e($imgSrc) ?>" alt="<?= e((string)$row['customer_name']) ?>" class="circle-img" onerror="this.onerror=null;this.src='../../assets/wall-art-hires.jpg'">
                                <?php else: ?>
                                    <span class="text-xs text-gray-400 font-bold">No Image</span>
                                <?php endif; ?>
                            </td>
                            <td class="py-4 px-6 font-bold text-black"><?= e((string)$row['customer_name']) ?></td>
                            <td class="py-4 px-6 text-gray-700"><?= e((string)$row['review_date']) ?></td>
                            <td class="py-4 px-6 text-gray-700"><?= e((string)$row['review_time']) ?></td>
                            <td class="py-4 px-6 text-gray-700 max-w-[320px]">
                                <div class="truncate" title="<?= e((string)$row['comment']) ?>"><?= e((string)$row['comment']) ?></div>
                            </td>
                            <td class="py-4 px-6">
                                <div class="flex items-center justify-center gap-2">
                                    <button type="button"
                                            data-review='<?= json_encode([
                                                'id' => $rid,
                                                'customer_name' => (string)$row['customer_name'],
                                                'author_ar' => (string)$row['author_ar'],
                                                'review_date' => (string)$row['review_date'],
                                                'review_time' => (string)$row['review_time'],
                                                'comment' => (string)$row['comment'],
                                                'quote_ar' => (string)$row['quote_ar'],
                                                'material_en' => (string)$row['material_en'],
                                                'material_ar' => (string)$row['material_ar'],
                                                'customer_image' => $rawImg,
                                            ], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?>'
                                            onclick="openEditFromBtn(this)"
                                            class="w-8 h-8 flex items-center justify-center border border-gray-200 text-gray-400 hover:border-black hover:text-black transition-all cursor-pointer">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <form method="POST" action="customer_reviews.php" class="inline-block m-0 p-0" onsubmit="return confirm('Are you sure you want to delete this review?');">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                        <input type="hidden" name="delete_review" value="<?= $rid ?>">
                                        <button type="submit" title="Delete" class="w-8 h-8 flex items-center justify-center border border-gray-200 text-gray-400 hover:border-red-500 hover:text-red-500 transition-all bg-transparent cursor-pointer">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="py-16 text-center text-gray-400 font-bold text-sm">No reviews registered yet.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
</main>

<script>
const sidebar = document.getElementById('adminSidebar');
const overlay = document.getElementById('sidebarOverlay');
const openBtn = document.getElementById('mobileMenuBtn');
const closeBtn = document.getElementById('closeSidebarBtn');

function openSidebar() {
    if (!sidebar) return;
    sidebar.classList.remove('hidden');
    sidebar.classList.add('flex', 'fixed', 'inset-y-0', 'left-0', 'z-50');
    if (overlay) overlay.classList.remove('hidden');
    document.body.classList.add('overflow-hidden');
}
function closeSidebar() {
    if (!sidebar) return;
    sidebar.classList.add('hidden');
    sidebar.classList.remove('flex', 'fixed', 'inset-y-0', 'left-0', 'z-50');
    if (overlay) overlay.classList.add('hidden');
    document.body.classList.remove('overflow-hidden');
}
if (openBtn) openBtn.addEventListener('click', openSidebar);
if (closeBtn) closeBtn.addEventListener('click', closeSidebar);
if (overlay) overlay.addEventListener('click', closeSidebar);

function reviewMediaUrl(val) {
    if (!val) return '';
    if (val.indexOf('http://') === 0 || val.indexOf('https://') === 0 || val.indexOf('/') === 0) return val;
    if (val.indexOf('uploads/') === 0) return '../../' + val;
    return 'https://images.unsplash.com/photo-' + val + '?auto=format&fit=crop&w=300&q=75';
}

function previewImg(input, targetId) {
    const img = document.getElementById(targetId);
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(ev) {
            img.src = ev.target.result;
            img.classList.remove('hidden');
        };
        reader.readAsDataURL(input.files[0]);
    }
}

function openAddModal() {
    document.getElementById('modalTitle').textContent = 'Add New Review';
    document.getElementById('review_id').value = 0;
    document.getElementById('customer_name').value = '';
    document.getElementById('customer_name_ar').value = '';
    document.getElementById('comment').value = '';
    document.getElementById('comment_ar').value = '';
    document.getElementById('material_en').value = 'Non-woven';
    document.getElementById('material_ar').value = 'نان وفن';
    document.getElementById('customer_image').value = '';
    document.getElementById('customer_img_preview').classList.add('hidden');
    document.getElementById('customer_img_preview').src = '';
    document.getElementById('reviewModal').classList.remove('hidden');
}

function openEditFromBtn(btn) {
    var r = JSON.parse(btn.getAttribute('data-review') || '{}');
    document.getElementById('modalTitle').textContent = 'Edit Review';
    document.getElementById('review_id').value = r.id || 0;
    document.getElementById('customer_name').value = r.customer_name || '';
    document.getElementById('customer_name_ar').value = r.author_ar || '';
    document.getElementById('review_date').value = r.review_date || '';
    document.getElementById('review_time').value = r.review_time || '';
    document.getElementById('comment').value = r.comment || '';
    document.getElementById('comment_ar').value = r.quote_ar || '';
    document.getElementById('material_en').value = r.material_en || 'Non-woven';
    document.getElementById('material_ar').value = r.material_ar || 'نان وفن';
    document.getElementById('customer_image').value = '';

    var previewImgElement = document.getElementById('customer_img_preview');
    var resolved = reviewMediaUrl(r.customer_image || '');
    if (resolved !== '') {
        previewImgElement.src = resolved;
        previewImgElement.classList.remove('hidden');
    } else {
        previewImgElement.src = '';
        previewImgElement.classList.add('hidden');
    }

    document.getElementById('reviewModal').classList.remove('hidden');
}

function closeModal() {
    document.getElementById('reviewModal').classList.add('hidden');
}
</script>

</body>
</html>