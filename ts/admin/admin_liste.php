<?php

declare(strict_types=1);

session_start();
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/inc/portal_layout.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

$meldung = trim((string) ($_GET['meldung'] ?? ''));
$fehler = trim((string) ($_GET['fehler'] ?? ''));

$stmt = $pdo->query('SELECT id, nutzer, totp_secret FROM admins ORDER BY nutzer ASC');
$admins = $stmt->fetchAll(PDO::FETCH_ASSOC);

$adminCount = count($admins);
$withTwoFaCount = 0;
foreach ($admins as $admin) {
    if (trim((string) ($admin['totp_secret'] ?? '')) !== '') {
        $withTwoFaCount++;
    }
}
$withoutTwoFaCount = $adminCount - $withTwoFaCount;

$extraHead = <<<'HTML'
<style>
    .admin-list-page .page-toolbar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 16px;
        flex-wrap: wrap;
        margin-bottom: 22px;
    }

    .admin-list-page .status-cell {
        display: inline-flex;
        align-items: center;
        gap: 10px;
    }

    .admin-list-page .empty-state {
        padding: 32px 24px;
        text-align: center;
        color: rgba(226, 232, 240, 0.82);
    }
</style>
HTML;

admin_portal_layout_start(
    'Administratoren verwalten – helsystem',
    'helsystem Ticketsystem',
    'Administrationsbereich',
    [],
    $extraHead,
    'admin-list-page',
    'shield',
    'helsystem IT Support · Interner Administrationsbereich.'
);
?>
<div class="portal-subnav">
    <?php include __DIR__ . '/inc/nav.php'; ?>
</div>

<?php if ($meldung !== ''): ?>
    <section class="panel">
        <div class="admin-alert admin-alert--success"><?= htmlspecialchars($meldung, ENT_QUOTES, 'UTF-8') ?></div>
    </section>
<?php endif; ?>

<?php if ($fehler !== ''): ?>
    <section class="panel">
        <div class="admin-alert admin-alert--error"><?= htmlspecialchars($fehler, ENT_QUOTES, 'UTF-8') ?></div>
    </section>
<?php endif; ?>

<section class="panel panel--flat portal-summary">
    <div class="panel-header panel-header--stacked">
        <h1 class="panel-header__title">
            <?= portal_icon_svg('users', 'icon heading-icon') ?>
            <span>
                <strong>Administratoren</strong>
                <small>Zugänge, QR-Setup und 2FA-Status</small>
            </span>
        </h1>
        <p>Die Admin-Verwaltung sitzt jetzt auch innen sauber im Preview-2-Rahmen statt im alten Tabellen-Flatscreen.</p>
    </div>

    <div class="summary-grid">
        <article class="summary-card summary-card--highlight">
            <div class="card-header"><?= portal_icon_svg('users', 'icon card-icon') ?><span class="label">Admins</span></div>
            <span class="value"><?= $adminCount ?></span>
            <span class="trend">Aktuell angelegte Administratoren</span>
        </article>
        <article class="summary-card">
            <div class="card-header"><?= portal_icon_svg('check-shield', 'icon card-icon') ?><span class="label">2FA aktiv</span></div>
            <span class="value"><?= $withTwoFaCount ?></span>
            <span class="trend">Bereits mit TOTP geschützt</span>
        </article>
        <article class="summary-card">
            <div class="card-header"><?= portal_icon_svg('unlock', 'icon card-icon') ?><span class="label">Offen</span></div>
            <span class="value"><?= $withoutTwoFaCount ?></span>
            <span class="trend">Noch ohne hinterlegtes TOTP-Secret</span>
        </article>
    </div>
</section>

<section class="panel">
    <div class="page-toolbar">
        <div class="panel-header panel-header--stacked">
            <h2 class="panel-header__title">
                <?= portal_icon_svg('shield', 'icon heading-icon') ?>
                <span>
                    <strong>Admin-Zugänge</strong>
                    <small>Direktzugriff auf 2FA-Setup</small>
                </span>
            </h2>
            <p>QR-Code-Setup bleibt unverändert funktional, nur die Oberfläche ist endlich kein Unfall mehr.</p>
        </div>
        <a href="admin_neu.php" class="btn-primary">
            <?= portal_icon_svg('user-plus', 'icon') ?>
            <span>Neuen Admin anlegen</span>
        </a>
    </div>

    <?php if ($adminCount > 0): ?>
        <div class="portal-table-wrapper">
            <table class="portal-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Benutzername</th>
                        <th>2FA-Status</th>
                        <th>Aktion</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($admins as $admin): ?>
                        <?php $hasTwoFa = trim((string) ($admin['totp_secret'] ?? '')) !== ''; ?>
                        <tr>
                            <td>#<?= (int) ($admin['id'] ?? 0) ?></td>
                            <td><?= htmlspecialchars((string) ($admin['nutzer'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            <td>
                                <span class="mail-chip <?= $hasTwoFa ? 'mail-chip--active' : 'mail-chip--inactive' ?>">
                                    <?= $hasTwoFa ? 'Aktiv' : 'Offen' ?>
                                </span>
                            </td>
                            <td>
                                <a class="btn-ghost" href="admin_2fa.php?id=<?= (int) ($admin['id'] ?? 0) ?>">
                                    <?= portal_icon_svg('check-shield', 'icon') ?>
                                    <span><?= $hasTwoFa ? '2FA verwalten' : '2FA einrichten' ?></span>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="empty-state">Keine Administratoren gefunden.</div>
    <?php endif; ?>
</section>

<?php admin_portal_layout_end();
