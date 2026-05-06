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

$extraHead = <<<'HTML'
<style>
    .admin-create-page .helper-note {
        margin: 0;
        padding: 14px 16px;
        border-radius: 14px;
        border: 1px solid rgba(250, 204, 21, 0.2);
        background: rgba(250, 204, 21, 0.08);
        color: rgba(255, 248, 214, 0.9);
    }

    .admin-create-page .ticket-form {
        display: grid;
        gap: 24px;
    }
</style>
HTML;

admin_portal_layout_start(
    'Neuen Administrator anlegen – helsystem',
    'helsystem Ticketsystem',
    'Administrationsbereich',
    [],
    $extraHead,
    'admin-create-page',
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
            <?= portal_icon_svg('user-plus', 'icon heading-icon') ?>
            <span>
                <strong>Neuen Administrator anlegen</strong>
                <small>Zugang vorbereiten, danach 2FA einrichten</small>
            </span>
        </h1>
        <p>Das Formular ist jetzt auf derselben Preview-2-Fläche wie der Rest des Backends statt auf einem losen Alt-Formular.</p>
    </div>

    <div class="summary-grid">
        <article class="summary-card summary-card--highlight">
            <div class="card-header"><?= portal_icon_svg('user-plus', 'icon card-icon') ?><span class="label">Schritt 1</span></div>
            <span class="value">Account</span>
            <span class="trend">Benutzername und Passwort anlegen</span>
        </article>
        <article class="summary-card">
            <div class="card-header"><?= portal_icon_svg('check-shield', 'icon card-icon') ?><span class="label">Schritt 2</span></div>
            <span class="value">2FA</span>
            <span class="trend">Danach QR-Code über die Admin-Liste aktivieren</span>
        </article>
    </div>
</section>

<section class="panel">
    <div class="panel-header panel-header--stacked">
        <h2 class="panel-header__title">
            <?= portal_icon_svg('shield', 'icon heading-icon') ?>
            <span>
                <strong>Admin-Zugang erfassen</strong>
                <small>Speichert direkt nach <code>admin_speichern.php</code></small>
            </span>
        </h2>
        <p>Die Funktion bleibt absichtlich schlicht: Zugang anlegen, danach in der Übersicht 2FA fertig machen.</p>
    </div>

    <form method="post" action="admin_speichern.php" class="ticket-form">
        <div class="ticket-form-grid">
            <div>
                <label for="nutzer">Benutzername</label>
                <input type="text" id="nutzer" name="nutzer" required autocomplete="username">
            </div>
            <div>
                <label for="passwort">Passwort</label>
                <input type="password" id="passwort" name="passwort" required autocomplete="new-password" minlength="8">
            </div>
            <div class="field-full">
                <p class="helper-note">Nach dem Anlegen landest du wieder in der Admin-Liste und kannst dort direkt den QR-Code für 2FA aufsetzen.</p>
            </div>
        </div>

        <div class="portal-actions">
            <button type="submit" class="btn-primary">
                <?= portal_icon_svg('user-plus', 'icon') ?>
                <span>Admin anlegen</span>
            </button>
            <a href="admin_liste.php" class="btn-ghost">
                <?= portal_icon_svg('arrow-left', 'icon') ?>
                <span>Zurück zur Liste</span>
            </a>
        </div>
    </form>
</section>

<?php admin_portal_layout_end();
