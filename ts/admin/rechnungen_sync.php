<?php
session_start();
require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/inc/portal_layout.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

$token = bin2hex(random_bytes(16));
$_SESSION['rechnungen_sync_token'] = $token;

$page_title = 'Lexware-Rechnungen abrufen';
admin_portal_layout_start($page_title, 'helsystem Ticketsystem', 'Lexware-Rechnungen importieren');
?>
<div class="portal-subnav">
    <?php include __DIR__ . '/inc/nav.php'; ?>
</div>
<section class="panel">
    <h2>Manueller Import</h2>
    <p>Hier kannst du manuell das Rechnungs-Importskript starten. Es prüft Lexware auf neue Rechnungen und legt sie im Kundenordner ab.</p>
    <form method="post" action="rechnungen_sync_run.php">
        <input type="hidden" name="token" value="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
        <button class="btn-primary">Import jetzt starten</button>
    </form>
</section>
<?php admin_portal_layout_end(); ?>
