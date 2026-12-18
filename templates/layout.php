<?php

declare(strict_types=1);

use VoxDroid\EMS\Security;

/** @var string $appName */
/** @var string $content */
/** @var string $csrfToken */
/** @var array<string, mixed>|null $user */
/** @var array{type: string, text: string}|null $flash */
$currentPath = '/' . trim((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH), '/');
?>
<!DOCTYPE html>
<html lang="en" data-theme="graphite">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= Security::escape($appName) ?></title>
    <link rel="icon" type="image/png" href="/assets/icons/ems-logo.png">
    <link rel="preload" href="/assets/fonts/JetBrainsMonoNerdFont-Regular.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="/assets/fonts/JetBrainsMonoNerdFont-Bold.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body>
<header class="topbar">
    <div class="topbar-inner">
        <a href="/" class="brand">
            <img src="/assets/icons/ems-logo.png" alt="EMS Logo">
            <span>EMS</span>
            <span class="brand-tag">v2.1</span>
        </a>

        <nav class="nav-links" aria-label="Primary Navigation">
            <a class="nav-link <?= $currentPath === '/' ? 'active' : '' ?>" href="/">
                <span class="ems-icon ems-icon-home" aria-hidden="true"></span>Events
            </a>
            <a class="nav-link <?= $currentPath === '/calendar' ? 'active' : '' ?>" href="/calendar">
                <span class="ems-icon ems-icon-calendar" aria-hidden="true"></span>Calendar
            </a>
            <?php if ($user !== null): ?>
                <a class="nav-link <?= $currentPath === '/request' ? 'active' : '' ?>" href="/request">
                    <span class="ems-icon ems-icon-plus" aria-hidden="true"></span>Request
                </a>
                <a class="nav-link <?= $currentPath === '/my-requests' ? 'active' : '' ?>" href="/my-requests">
                    <span class="ems-icon ems-icon-list" aria-hidden="true"></span>My Requests
                </a>
                <?php if (($user['role'] ?? '') === 'admin'): ?>
                    <a class="nav-link <?= $currentPath === '/admin' ? 'active' : '' ?>" href="/admin">
                        <span class="ems-icon ems-icon-shield" aria-hidden="true"></span>Admin
                    </a>
                <?php endif; ?>
            <?php endif; ?>
        </nav>

        <div class="topbar-actions">
            <div class="theme-group" role="group" aria-label="Theme Switcher">
                <button type="button" class="theme-btn active" data-theme-pick="graphite">Graphite</button>
                <button type="button" class="theme-btn" data-theme-pick="paper">Paper</button>
                <button type="button" class="theme-btn" data-theme-pick="nordic">Nordic</button>
            </div>

            <?php if ($user !== null): ?>
                <a class="btn btn-sm" href="/profile">
                    <span class="ems-icon ems-icon-sm ems-icon-user" aria-hidden="true"></span><?= Security::escape((string) $user['username']) ?>
                </a>
                <form method="post" action="/logout" class="inline-form">
                    <input type="hidden" name="csrf_token" value="<?= Security::escape($csrfToken) ?>">
                    <button type="submit" class="btn btn-sm" title="Sign Out">
                        <span class="ems-icon ems-icon-sm ems-icon-logout" aria-hidden="true"></span>Sign Out
                    </button>
                </form>
            <?php else: ?>
                <a class="btn btn-sm btn-primary" href="/login">
                    <span class="ems-icon ems-icon-sm ems-icon-login" aria-hidden="true"></span>Sign In
                </a>
            <?php endif; ?>
        </div>
    </div>
</header>

<main class="container">
    <?php if (is_array($flash)): ?>
        <div class="alert alert-<?= $flash['type'] === 'error' ? 'error' : 'success' ?>">
            <span class="ems-icon <?= $flash['type'] === 'error' ? 'ems-icon-close' : 'ems-icon-check' ?>" aria-hidden="true"></span>
            <span><?= Security::escape((string) $flash['text']) ?></span>
        </div>
    <?php endif; ?>

    <?= $content ?>
</main>

<footer class="footer">
    <div class="footer-inner">
        <span>EMS v2.1.0 — Event &amp; Facility Management System (MIT License)</span>
        <span>PHP 8.2+ / PDO (SQLite, MySQL, PostgreSQL) / Self-Hosted JetBrainsMono Nerd Font</span>
    </div>
</footer>
<script src="/assets/js/app.js" defer></script>
</body>
</html>
