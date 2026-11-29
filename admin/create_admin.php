<?php
declare(strict_types=1);

$dbCandidates = [
    __DIR__ . '/../config/db.php',
    __DIR__ . '/config/db.php',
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
    exit('Database configuration file not found.');
}

$adminEmail = 'admin@graywalls.com';
$adminPass  = 'admin123456';
$adminName  = 'Amr Khaled';
$hash       = password_hash($adminPass, PASSWORD_DEFAULT);

$check = $pdo->prepare('SELECT id FROM users WHERE LOWER(email) = ? LIMIT 1');
$check->execute([strtolower($adminEmail)]);
$existingId = $check->fetchColumn();

if ($existingId) {
    $upd = $pdo->prepare('UPDATE users SET full_name = ?, password_hash = ?, role = "admin", is_active = 1 WHERE id = ?');
    $upd->execute([$adminName, $hash, $existingId]);
    $msg = 'Admin account updated successfully!';
} else {
    $ins = $pdo->prepare('INSERT INTO users (full_name, email, phone, street_address, city, password_hash, role, is_active) VALUES (?, ?, "+201000000000", "HQ Office", "Cairo", ?, "admin", 1)');
    $ins->execute([$adminName, $adminEmail, $hash]);
    $msg = 'Admin account created successfully!';
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Admin Ready — Gray Walls</title>
<script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-[#f5f3ef] min-h-screen flex items-center justify-center p-6 text-[#1E1E1C] font-sans">
  <div class="bg-white border border-gray-200 p-8 max-w-md w-full text-center shadow-sm">
    <div class="w-12 h-12 bg-black text-white rounded-full flex items-center justify-center mx-auto mb-4 text-xl">✓</div>
    <h1 class="text-2xl font-bold mb-2"><?= htmlspecialchars($msg) ?></h1>
    <p class="text-sm text-gray-500 mb-6">You can now sign in to your admin dashboard directly.</p>
    <div class="bg-gray-50 p-4 text-start text-xs space-y-1.5 border border-gray-100 mb-6">
      <div><b>Email:</b> <span class="select-all">admin@graywalls.com</span></div>
      <div><b>Password:</b> <span class="select-all">admin123456</span></div>
      <div><b>Role:</b> <span>admin</span></div>
    </div>
    <a href="admin_login.php" class="block w-full py-3.5 bg-black text-white text-xs uppercase tracking-wider font-bold hover:bg-neutral-800 transition-colors">
      Go to Admin Login →
    </a>
  </div>
</body>
</html>