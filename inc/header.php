<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?> - helsystem.de</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Orbitron:wght@500;700&family=Ubuntu:wght@300;400;500;700&display=swap">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@24,400,0,0">
    <link rel="stylesheet" href="/ts/css/dark.css">
    <link rel="stylesheet" href="/style.css">
    <link rel="stylesheet" href="/design-preview2.css?v=1">
    <link rel="stylesheet" href="/auth-preview2.css?v=1">
    <?php if (!empty($additional_css) && is_array($additional_css)): ?>
        <?php foreach ($additional_css as $css_file): ?>
            <link rel="stylesheet" href="<?= htmlspecialchars((string) $css_file, ENT_QUOTES, 'UTF-8') ?>">
        <?php endforeach; ?>
    <?php endif; ?>
    <?php if (!empty($additional_head_html)): ?>
        <?php
        $trimmedAdditionalHead = trim((string) $additional_head_html);
        if ($trimmedAdditionalHead !== '') {
            if (str_contains($trimmedAdditionalHead, '<')) {
                echo $trimmedAdditionalHead;
            } else {
                echo '<style>' . $trimmedAdditionalHead . '</style>';
            }
        }
        ?>
    <?php endif; ?>
</head>
<body class="<?php echo isset($body_class) ? htmlspecialchars($body_class, ENT_QUOTES, 'UTF-8') : 'site-portal'; ?>">
    <?php if (empty($suppress_nav)): ?>
    <header class="site-header">
        <nav class="portal-navbar" aria-label="Hauptnavigation">
            <div class="nav-brand">
                <svg class="icon brand-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M12 2l9 4v6c0 6-4 10-9 10S3 18 3 12V6z"></path>
                    <path d="m9.5 12.5 2.5 2.5 4-5"></path>
                </svg>
                <div class="brand-label">
                    <span class="brand-title-text"><span class="brand-word-hel">hel</span><span class="brand-word-system">system</span></span>
                    <small>your IT Support</small>
                </div>
            </div>
            <ul class="site-nav" role="list">
                <li><a class="nav-item nav-home" href="/index.php">Home</a></li>
                <li><a class="nav-item nav-services" href="/leistungen.php">Leistungen</a></li>
                <li><a class="nav-item nav-downloads" href="/downloads.php">Downloads</a></li>
                <li><a class="nav-item nav-contact" href="/kontakt.php">Kontakt</a></li>
                <li><a class="nav-item nav-ticket" href="/ts/index.php">Ticketsystem</a></li>
            </ul>
            <div class="nav-actions">
                <a href="/login.php" class="btn-link btn-link--accent">
                    <span class="material-symbols-outlined" aria-hidden="true">lock_open</span>
                    <span>Kunden-Login</span>
                </a>
            </div>
        </nav>
    </header>
    <?php endif; ?>
    <main class="wrapper site-wrapper">
