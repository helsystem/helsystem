<?php
$current = basename($_SERVER['PHP_SELF'] ?? '');

$menuItems = [
    'dashboard.php' => [
        'url'   => '/ts/admin/dashboard.php',
        'icon'  => 'dashboard',
        'label' => 'Dashboard',
        'class' => 'dashboard menu-tone-cyan',
        'tone'  => '#00e5ff',
    ],
    'kunden_verwalten.php' => [
        'url'   => '/ts/admin/kunden_verwalten.php',
        'icon'  => 'groups',
        'label' => 'Kunden verwalten',
        'class' => 'kunden menu-tone-yellow',
        'tone'  => '#ffd43b',
    ],
    'ticket_admin_erstellen.php' => [
        'url'   => '/ts/admin/ticket_admin_erstellen.php',
        'icon'  => 'add_circle',
        'label' => 'Ticket erstellen',
        'class' => 'ticket menu-tone-lime',
        'tone'  => '#a3e635',
    ],
    'abrechnung.php' => [
        'url'   => '/ts/admin/abrechnung.php',
        'icon'  => 'request_quote',
        'label' => 'Offene Rechnungen',
        'class' => 'rechnungen menu-tone-orange',
        'tone'  => '#ff7b00',
    ],
    'kunden_rechnungszugriff.php' => [
        'url'   => '/ts/admin/kunden_rechnungszugriff.php',
        'icon'  => 'receipt_long',
        'label' => 'Rechnungsverwaltung',
        'class' => 'rechnung menu-tone-violet',
        'tone'  => '#8b5cf6',
    ],
    'mail_admins.php' => [
        'url'   => '/ts/admin/mail_admins.php',
        'icon'  => 'mail_lock',
        'label' => 'Mail-Admins',
        'class' => 'mail-admins menu-tone-pink',
        'tone'  => '#ec4899',
    ],
    'logout.php' => [
        'url'   => '/ts/admin/logout.php',
        'icon'  => 'logout',
        'label' => 'Abmelden',
        'class' => 'logout menu-tone-red',
        'tone'  => '#ff4d6d',
    ],
];
?>
<nav class="admin-menu-bar" aria-label="Admin Navigation">
    <?php foreach ($menuItems as $file => $item): ?>
        <?php $isActive = ($current === $file || $current === basename($item['url'])); ?>
        <a href="<?= htmlspecialchars($item['url'], ENT_QUOTES, 'UTF-8') ?>" class="admin-menu-item <?= htmlspecialchars($item['class'], ENT_QUOTES, 'UTF-8') ?><?= $isActive ? ' is-active' : '' ?>"<?= $isActive ? ' aria-current="page"' : '' ?> style="--menu-tone: <?= htmlspecialchars($item['tone'], ENT_QUOTES, 'UTF-8') ?>; color: <?= htmlspecialchars($item['tone'], ENT_QUOTES, 'UTF-8') ?>; text-shadow: 0 0 10px <?= htmlspecialchars($item['tone'], ENT_QUOTES, 'UTF-8') ?>55;">
            <span class="material-symbols-outlined" aria-hidden="true"><?= htmlspecialchars($item['icon'], ENT_QUOTES, 'UTF-8') ?></span>
            <?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?>
        </a>
    <?php endforeach; ?>
</nav>
