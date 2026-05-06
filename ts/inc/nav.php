<?php

declare(strict_types=1);

$current = basename($_SERVER['PHP_SELF'] ?? '');

$menuItems = [
    'dashboard.php' => [
        'url' => '/ts/dashboard.php',
        'icon' => 'dashboard',
        'label' => 'Dashboard',
        'class' => 'dashboard',
    ],
    'ticket_erstellen.php' => [
        'url' => '/ts/ticket_erstellen.php',
        'icon' => 'ticket',
        'label' => 'Neues Ticket',
        'class' => 'ticket',
    ],
    'profile.php' => [
        'url' => '/ts/profile.php',
        'icon' => 'users',
        'label' => 'Profil',
        'class' => 'kunden',
    ],
    'logout.php' => [
        'url' => '/ts/logout.php',
        'icon' => 'arrow-left',
        'label' => 'Abmelden',
        'class' => 'logout',
    ],
];
?>
<nav class="admin-menu-bar" aria-label="Kundenportal Navigation">
    <?php foreach ($menuItems as $file => $item): ?>
        <?php if ($current === $file || $current === basename($item['url'])) { continue; } ?>
        <a href="<?= htmlspecialchars($item['url'], ENT_QUOTES, 'UTF-8') ?>" class="admin-menu-item <?= htmlspecialchars($item['class'], ENT_QUOTES, 'UTF-8') ?>">
            <?= portal_icon_svg($item['icon']) ?>
            <?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?>
        </a>
    <?php endforeach; ?>
</nav>
