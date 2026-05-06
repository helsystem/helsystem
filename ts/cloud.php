<?php
session_start();

$errorMessage = $_SESSION['cloud_error'] ?? '';
$infoMessage = $_SESSION['cloud_info'] ?? '';
$prefillLogin = $_SESSION['cloud_prefill_login'] ?? '';

unset($_SESSION['cloud_error'], $_SESSION['cloud_info']);

$cloudAuthHead = '';

$messages = [];
if ($errorMessage !== '') {
    $messages[] = ['type' => 'error', 'text' => $errorMessage];
}
if ($infoMessage !== '') {
    $messages[] = ['type' => 'info', 'text' => $infoMessage];
}

require_once __DIR__ . '/admin/inc/portal_layout.php';

portal_auth_layout_start(
    'Cloud-Server Login – helsystem',
    'Cloud-Server Login',
    'Melden Sie sich mit Ihren Ticket-Zugangsdaten an, um die Cloud-Server-Übersicht zu öffnen.',
    $cloudAuthHead,
    'cloud-login-page',
    'Cloud-Portal',
    'cloud'
);

foreach ($messages as $message) {
    echo '<div class="admin-alert admin-alert--' . htmlspecialchars((string)($message['type'] ?? 'info'), ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars((string)($message['text'] ?? ''), ENT_QUOTES, 'UTF-8') . '</div>';
}
?>
<form action="/server/auth.php" method="post" class="portal-auth-form">
    <label>
        <span>Kundennummer / Login</span>
        <input
            type="text"
            id="cloud-login"
            name="login"
            value="<?= htmlspecialchars($prefillLogin, ENT_QUOTES, 'UTF-8') ?>"
            required
            autocomplete="username"
        >
    </label>

    <label>
        <span>Passwort</span>
        <input
            type="password"
            id="cloud-password"
            name="passwort"
            required
            autocomplete="current-password"
        >
    </label>

    <div class="portal-auth-actions">
        <button type="submit" class="btn-primary">
            <?= portal_icon_svg('cloud') ?><span>Cloud-Login starten</span>
        </button>
        <a class="btn-link" href="/login.php">
            <?= portal_icon_svg('arrow-left') ?><span>Zurück</span>
        </a>
    </div>
</form>
<div class="admin-note-card">
    <p>Kein Zugang? Bitte wenden Sie sich an das helsystem Support-Team, um einen Cloud-Server zu buchen oder den Zugriff zu aktivieren.</p>
</div>
<?php
portal_auth_layout_end();
?>
