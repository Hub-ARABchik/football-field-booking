<?php require_once __DIR__.'/../config.php'; require_once __DIR__.'/profile_helpers.php'; require_once __DIR__.'/i18n.php'; i18n_start(); $u = user(); $currentPage = basename($_SERVER['SCRIPT_NAME'] ?? ''); $currentScript = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? ''); $currentAdminPage = strpos($currentScript, '/admin/') !== false ? $currentPage : ''; ?>
<!doctype html>
<html lang="tg">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title<?= isset($titleLang) ? ' lang="' . e($titleLang) . '"' : '' ?>><?= e($title ?? 'Арена') ?> · Футбол Арена</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Noto+Sans:wght@400;500;600;700;800&display=swap"
        rel="stylesheet">
    <meta name="theme-color" content="#0B2B1E">
    <link rel="icon" href="<?= BASE ?>/assets/favicon.svg" type="image/svg+xml">
    <link rel="icon" href="<?= BASE ?>/assets/icons/favicon-32.png" type="image/png" sizes="32x32">
    <link rel="icon" href="<?= BASE ?>/assets/icons/favicon-16.png" type="image/png" sizes="16x16">
    <link rel="shortcut icon" href="<?= BASE ?>/favicon.ico" sizes="any">
    <link rel="apple-touch-icon" href="<?= BASE ?>/assets/icons/apple-touch-icon.png">
    <link rel="manifest" href="<?= BASE ?>/site.webmanifest">
    <script>document.documentElement.className += " js";
    try { var th = localStorage.getItem('theme'); if (!th) th = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'; document.documentElement.setAttribute('data-theme', th); } catch (e) {}</script>
    <link rel="stylesheet" href="<?= BASE ?>/assets/style.css">
</head>

<body>
    <a class="skip-link" href="#main">Гузаштан ба мазмун</a>
    <header class="nav">
        <div class="wrap nav-in">
            <a class="logo" href="<?= BASE ?>/index.php"><span class="ball" aria-hidden="true"></span>Арена</a>
            <button type="button" class="nav-toggle" aria-expanded="false" aria-controls="siteMenu" aria-label="Меню">
                <span class="nav-toggle__bars" aria-hidden="true"></span>
            </button>
            <div class="nav-menu" id="siteMenu">
            <nav class="links" aria-label="Навигация">
                <a href="<?= BASE ?>/catalog.php" <?= in_array($currentPage, array('catalog.php','field.php'), true) ? 'aria-current="page"' : '' ?>>Майдончаҳо</a>
                <?php if ($u && $u['role']==='client'): ?><a href="<?= BASE ?>/my.php">Бандҳои ман</a><?php endif; ?>
                <?php if ($u && $u['role']==='owner'): ?><a href="<?= BASE ?>/owner/index.php">Кабинети соҳиб</a><?php endif; ?>
                <?php if ($u && $u['role']==='admin'): ?>
                <a href="<?= BASE ?>/admin/index.php" <?= $currentAdminPage === 'index.php' ? 'aria-current="page"' : '' ?>>Панел</a>
                <a href="<?= BASE ?>/admin/fields.php" <?= $currentAdminPage === 'fields.php' ? 'aria-current="page"' : '' ?>>Идоракунӣ</a>
                <a href="<?= BASE ?>/admin/report.php" <?= $currentAdminPage === 'report.php' ? 'aria-current="page"' : '' ?>>Ҳисобот</a>
                <?php endif; ?>
            </nav>
            <div class="who">
                <a class="lang-switch" href="<?= BASE ?>/lang.php?set=<?= ui_lang() === 'ru' ? 'tg' : 'ru' ?>&amp;back=<?= e(rawurlencode($_SERVER['REQUEST_URI'] ?? '/')) ?>" hreflang="<?= ui_lang() === 'ru' ? 'tg' : 'ru' ?>" aria-label="<?= ui_lang() === 'ru' ? 'Тоҷикӣ' : 'Русский' ?>" title="<?= ui_lang() === 'ru' ? 'Тоҷикӣ' : 'Русский' ?>"><?= ui_lang() === 'ru' ? 'ТҶ' : 'РУ' ?></a>
                <button type="button" class="theme-toggle" id="themeToggle" aria-label="Тема: светлая / тёмная" aria-pressed="false"><span class="ico-moon" aria-hidden="true">☾</span><span class="ico-sun" aria-hidden="true">☀</span></button>
                <?php if ($u): ?>
                <a class="hi hi--profile" href="<?= BASE ?>/profile.php" <?= $currentPage === 'profile.php' ? 'aria-current="page"' : '' ?> aria-label="<?= ui_lang() === 'ru' ? 'Профиль' : 'Профил' ?>"><?= avatar_html($u, 'avatar--xs') ?><span><?= e($u['full_name']) ?></span></a>

                <form method="POST" action="<?= BASE ?>/logout.php" style="display:inline">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn ghost sm">Баромад</button>
                </form>
                <?php else: ?><a class="btn ghost sm" href="<?= BASE ?>/login.php">Ворид</a><a class="btn sm"
                    href="<?= BASE ?>/register.php">Сабти ном</a><?php endif; ?>
            </div>
            </div>
        </div>
    </header>
    <main class="wrap<?= $currentPage === 'index.php' && $currentAdminPage === '' && strpos($currentScript, '/owner/') === false ? ' wrap--home' : '' ?>" id="main">
        <?php foreach ($_SESSION['flash'] ?? [] as [$t, $m]): ?><div class="flash <?= e($t) ?>"><?= e($m) ?></div>
        <?php endforeach; unset($_SESSION['flash']); ?>
