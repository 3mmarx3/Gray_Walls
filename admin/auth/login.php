<?php
declare(strict_types=1);
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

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
    http_response_code(500);
    exit('Database configuration file not found.');
}

function e(?string $v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['gw_csrf'])) {
    $_SESSION['gw_csrf'] = bin2hex(random_bytes(32));
}
$csrfToken = (string)$_SESSION['gw_csrf'];

$error = '';

if (!isset($_SESSION['gw_admin_attempts'])) {
    $_SESSION['gw_admin_attempts'] = 0;
    $_SESSION['gw_admin_last_attempt'] = time();
}

if (time() - (int)$_SESSION['gw_admin_last_attempt'] > 900) {
    $_SESSION['gw_admin_attempts'] = 0;
    $_SESSION['gw_admin_last_attempt'] = time();
}

$isLocked = (int)$_SESSION['gw_admin_attempts'] >= 5;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($csrfToken, $postedToken)) {
        http_response_code(403);
        exit('Invalid CSRF token.');
    }

    if ($isLocked) {
        $error = 'Too many login attempts. Please wait 15 minutes before trying again.';
    } else {
        $email = strtolower(trim((string)($_POST['username_email'] ?? '')));
        $password = (string)($_POST['password'] ?? '');

        if ($email !== '' && $password !== '') {
            $stmt = $pdo->prepare('SELECT id, full_name, email, password_hash, role, is_active FROM users WHERE LOWER(email) = ? LIMIT 1');
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            $loginSuccess = false;
            if ($user && (int)$user['is_active'] === 1 && ($user['role'] ?? '') === 'admin') {
                if (password_verify($password, (string)$user['password_hash'])) {
                    $loginSuccess = true;
                } elseif (hash_equals((string)$user['password_hash'], $password)) {
                    $newHash = password_hash($password, PASSWORD_DEFAULT);
                    $updHash = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
                    $updHash->execute([$newHash, (int)$user['id']]);
                    $loginSuccess = true;
                }
            }

            if ($loginSuccess) {
                session_regenerate_id(true);
                $_SESSION['gw_csrf'] = bin2hex(random_bytes(32));
                $_SESSION['gw_user'] = [
                    'id' => (int)$user['id'],
                    'full_name' => (string)$user['full_name'],
                    'email' => (string)$user['email'],
                    'role' => 'admin',
                ];
                $_SESSION['admin_id'] = (int)$user['id'];
                $_SESSION['gw_admin_attempts'] = 0;

                $updLogin = $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?');
                $updLogin->execute([(int)$user['id']]);

                header('Location: ../index.php');
                exit;
            }

            $_SESSION['gw_admin_attempts'] = (int)$_SESSION['gw_admin_attempts'] + 1;
            $_SESSION['gw_admin_last_attempt'] = time();
            $remaining = max(0, 5 - (int)$_SESSION['gw_admin_attempts']);
            if ($remaining === 0) {
                $isLocked = true;
                $error = 'Login temporarily locked due to multiple incorrect attempts. Please wait 15 minutes.';
            } else {
                $error = 'Invalid admin credentials. Remaining attempts: ' . $remaining . '.';
            }
        } else {
            $error = 'Please fill in all required fields.';
        }
    }
}
?>
<!doctype html>
<html lang="en" dir="ltr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Login — Gray Walls</title>
<meta name="description" content="Gray Walls Store Admin Dashboard Login">
<link rel="icon" href="../../logo/gray-walls-G-charcoal.png">
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800;900&family=Fraunces:opsz,wght@9..144,600;800&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css" rel="stylesheet">
<script src="https://cdn.tailwindcss.com"></script>
<script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
<style>
body { font-family: 'Cairo', sans-serif; }
.font-brand { font-family: 'Fraunces', serif; }
</style>
</head>
<body class="bg-[#f5f3ef] text-[#222222] antialiased min-h-screen flex items-center justify-center py-12 px-4 relative">

<div class="w-full max-w-md relative z-10">
    <div class="text-center mb-8">
        <a href="../../index.php" class="inline-block mb-3">
            <img src="../../logo/gray-walls-logo-charcoal.svg" alt="Gray Walls" class="h-11 w-auto mx-auto" onerror="this.onerror=null;this.style.display='none';document.getElementById('admLogoFb').classList.remove('hidden')">
            <span id="admLogoFb" class="hidden font-brand text-3xl font-extrabold text-black">Gray Walls</span>
        </a>
        <h1 class="text-3xl font-black text-black">Admin Login</h1>
        <p class="text-sm text-gray-500 font-bold mt-2">Welcome back, please enter your Gray Walls admin credentials</p>
    </div>

    <div class="bg-white border border-gray-200 p-8 shadow-sm">
        <?php if ($error !== ''): ?>
        <div class="mb-6 bg-red-50 border border-red-200 text-red-700 px-4 py-3 text-sm font-bold flex items-center gap-2">
            <i class="bi bi-exclamation-triangle-fill text-base shrink-0"></i>
            <span><?= e($error) ?></span>
        </div>
        <?php endif; ?>

        <form method="POST" action="" class="space-y-5">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

            <div>
                <label class="block text-xs tracking-[1px] text-gray-600 font-bold uppercase mb-2">Email Address</label>
                <div class="relative">
                    <span class="absolute inset-y-0 left-0 flex items-center pl-4 text-gray-400">
                        <i class="bi bi-envelope-at"></i>
                    </span>
                    <input type="email" name="username_email" value="<?= e((string)($_POST['username_email'] ?? '')) ?>" required placeholder="admin@graywalls.com" class="w-full h-12 bg-[#fcfcfc] border border-gray-200 px-4 pl-11 text-sm font-bold outline-none focus:border-black transition-colors" <?= $isLocked ? 'disabled' : '' ?>>
                </div>
            </div>

            <div>
                <label class="block text-xs tracking-[1px] text-gray-600 font-bold uppercase mb-2">Password</label>
                <div x-data="{ showPassword: false }" class="relative">
                    <span class="absolute inset-y-0 left-0 flex items-center pl-4 text-gray-400">
                        <i class="bi bi-lock"></i>
                    </span>
                    <input :type="showPassword ? 'text' : 'password'" name="password" required placeholder="••••••••" class="w-full h-12 bg-[#fcfcfc] border border-gray-200 px-4 pl-11 pr-12 text-sm font-bold outline-none focus:border-black transition-colors" <?= $isLocked ? 'disabled' : '' ?>>
                    <button type="button" @click="showPassword = !showPassword" class="absolute inset-y-0 right-0 px-4 text-gray-400 hover:text-black">
                        <i class="bi" :class="showPassword ? 'bi-eye-slash' : 'bi-eye'"></i>
                    </button>
                </div>
            </div>

            <button type="submit" class="w-full h-12 bg-black text-white text-sm font-black hover:bg-neutral-800 transition-colors uppercase tracking-wider cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed" <?= $isLocked ? 'disabled' : '' ?>>
                Sign In
            </button>
        </form>
    </div>

    <div class="text-center mt-6">
        <a href="../../index.php" class="inline-flex items-center gap-2 text-sm font-bold text-gray-500 hover:text-black transition-colors">
            <i class="bi bi-arrow-left"></i>
            Back to Gray Walls Store
        </a>
    </div>
</div>

</body>
</html>