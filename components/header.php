<?php

$pageTitle = $pageTitle ?? 'PEERS — Peer Education and Resource Sharing';

$docRoot     = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? ''));
$projectRoot = str_replace('\\', '/', dirname(__DIR__));
$base        = $docRoot ? str_replace($docRoot, '', $projectRoot) : '';

if (!function_exists('peers_asset_ver')) {
    function peers_asset_ver(string $relativePath): string
    {
        $fullPath = dirname(__DIR__) . '/' . ltrim($relativePath, '/');
        return is_file($fullPath) ? (string) filemtime($fullPath) : '1';
    }
}

$cssFiles = [
    'assets/css/variables.css',
    'assets/css/global.css',
    'assets/css/public.css',
    'assets/css/auth.css',
    'assets/css/dashboard.css',
    'assets/css/forms.css',
    'assets/css/tables.css',
    'assets/css/responsive.css',
    'assets/css/peers-theme.css',
];
?>
<!DOCTYPE html>
<html lang="id" data-theme="light">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8'); ?></title>

    <meta name="description" content="PEERS adalah platform arsip materi kuliah dan tutoring sebaya untuk mendukung pembelajaran mahasiswa.">

    <!-- Favicon -->
    <link rel="icon" type="image/svg+xml" href="<?= $base; ?>/assets/images/favicon.svg">

    <!-- Google Fonts: Poppins + Nunito Sans (matching landing page) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&family=Nunito+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">

    <!-- CSS Modules (auto cache-busted by filemtime) -->
    <?php foreach ($cssFiles as $css): ?>
        <link rel="stylesheet" href="<?= $base; ?>/<?= $css; ?>?v=<?= peers_asset_ver($css); ?>">
    <?php endforeach; ?>
</head>

<body>
    <div id="preloader" class="hide" aria-hidden="true">
        <div class="preload-ring"><i class="bi bi-mortarboard-fill preload-heart"></i></div>
        <div class="preload-text">MEMUAT PEERS&hellip;</div>
    </div>
    <?php require_once __DIR__ . '/navbar.php'; ?>

    <main class="main-content">
        <div class="container">
            <?php require_once __DIR__ . '/alerts.php'; ?>
        </div>