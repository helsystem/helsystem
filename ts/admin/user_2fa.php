<?php
session_start();
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/2fa.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit;
}

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare("SELECT e.*, f.firmenname FROM invoice_access_emails e JOIN firmen f ON e.kunde_id=f.id WHERE e.id=:id LIMIT 1");
$stmt->execute(['id' => $id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    header("Location: admin_liste.php?fehler=Benutzer+nicht+gefunden.");
    exit;
}

if (($user['access_type'] ?? 'rechnung') !== 'rechnung') {
    header("Location: admin_liste.php?fehler=2FA+nicht+für+Mailzugriff+verfügbar.");
    exit;
}

$reset = isset($_GET['reset']);
// Rechnungszugriff: Kunden 2FA über invoice_access_emails
$secret = $user['twofa_secret'];
if ($reset || !$secret) {
    $secret = totpGenerateSecret();
    $upd = $pdo->prepare("UPDATE invoice_access_emails SET twofa_secret=:s, twofa_enabled=1, twofa_method='totp', twofa_confirmed_at=NULL WHERE id=:id");
    $upd->execute(['s' => $secret, 'id' => $id]);
    $user['twofa_secret'] = $secret;
    $user['twofa_enabled'] = 1;
}

$uri = totpBuildOtpAuthUri('helsystem', $user['email'], $secret);
$_SESSION['otpauth_uri'] = $uri; // 2FA: für QR-Ausgabe

$page_title = '2FA für Benutzer – helsystem';
$page_path_prefix = '../';
$suppress_nav = true;
require_once __DIR__ . '/../inc/header.php';
?>

    <h1>2FA für <?= htmlspecialchars($user['email']) ?> (<?= htmlspecialchars($user['firmenname']) ?>)</h1>
    <?php include __DIR__ . '/inc/nav.php'; ?>
    <p>Scanne diesen QR-Code mit deiner Authenticator-App.</p>
    <img src="2fa_qr.php" alt="QR-Code">
    <p>Secret: <code><?= htmlspecialchars($secret) ?></code></p>
    <p><a href="admin_liste.php" class="neon-link">Zurück</a></p>

<?php require_once __DIR__ . '/../inc/footer.php'; ?>
