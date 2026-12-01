<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/tracking/Tracking.php';

GrayWallsTracking::init($pdo);

$gwSettings = gwGetSiteSettings($pdo);
$gwSiteName = $gwSettings['site_name'] ?? 'Gray Walls';
$gwPageTitle = isset($pageTitle) && trim((string)$pageTitle) !== ''
    ? (string)$pageTitle
    : ($gwSettings['seo_default_title'] ?? 'Gray Walls — Custom 3D Wallpaper & Wall Murals');
$gwPageDesc = isset($pageDescription) && trim((string)$pageDescription) !== ''
    ? (string)$pageDescription
    : ($gwSettings['seo_default_description'] ?? 'Art on your wall, made to measure. Premium custom 3D wall coverings printed to your exact size.');
$gwExtraHead = $extraHead ?? '';

$gwScheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$gwHost = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
$gwReqUri = (string)($_SERVER['REQUEST_URI'] ?? gwBasePath());
$gwCanonical = $gwScheme . '://' . $gwHost . strtok($gwReqUri, '?');
?>
<!doctype html>
<html lang="en" dir="ltr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($gwPageTitle) ?></title>
<meta name="description" content="<?= e($gwPageDesc) ?>">
<link rel="canonical" href="<?= e($gwCanonical) ?>">
<meta property="og:type" content="website">
<meta property="og:site_name" content="<?= e($gwSiteName) ?>">
<meta property="og:title" content="<?= e($gwPageTitle) ?>">
<meta property="og:description" content="<?= e($gwPageDesc) ?>">
<meta property="og:url" content="<?= e($gwCanonical) ?>">
<link rel="icon" href="<?= e(gwUrl('logo/gray-walls-G-charcoal.png')) ?>">
<script src="https://cdn.tailwindcss.com"></script>
<script>
tailwind.config={theme:{extend:{colors:{charcoal:'#222222',umber:'#6A5F4E',taupe:'#878073',greige:'#B7B2A6',linen:'#DCD6CB',cream:'#F4F0E9',bronze:'#765338',lightbronze:'#C19A6B',ink:'#2B2A28'},fontFamily:{serif:['TM Serif','Georgia','serif'],sans:['TM Sans','Helvetica Neue','Arial','sans-serif']},letterSpacing:{label:'.2em'}}}}
</script>
<style>
html{scroll-behavior:smooth;scroll-padding-top:90px}
html,body{overflow-x:clip;max-width:100%;background:#FFFFFF}
body{line-height:1.7}
[dir="rtl"] body{line-height:1.9}
[dir="rtl"] .arrow{display:inline-block;transform:scaleX(-1)}
img{display:block;max-width:100%}
</style>
<?= $gwExtraHead ?>
<?= GrayWallsTracking::renderHeadScripts(gwBasePath()) ?>
</head>
<body class="bg-white text-charcoal font-sans antialiased min-h-screen flex flex-col">
<?= GrayWallsTracking::renderBodyNoScript() ?>
<?php require __DIR__ . '/navbar.php'; ?>
