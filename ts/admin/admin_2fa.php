<?php
session_start();
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/totp.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit;
}

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare("SELECT * FROM admins WHERE id = :id LIMIT 1");
$stmt->execute(['id' => $id]);
$admin = $stmt->fetch();

if (!$admin) {
    header("Location: admin_liste.php?fehler=Administrator+nicht+gefunden.");
    exit;
}

$secret = $admin['totp_secret'];
if (!$secret) {
    $secret = generate_totp_secret();
    $upd = $pdo->prepare("UPDATE admins SET totp_secret = :secret WHERE id = :id");
    $upd->execute(['secret' => $secret, 'id' => $id]);
}

$qr = get_totp_qr_url($secret, $admin['nutzer'], 'helsystem');

$page_title = '2FA für Admin – helsystem';
$page_path_prefix = '../';
$suppress_nav = true;
require_once __DIR__ . '/../inc/header.php';
?>

    <h1>2FA für <?= htmlspecialchars($admin['nutzer']) ?></h1>
    <?php include __DIR__ . '/inc/nav.php'; ?>
    <p>Scanne diesen QR-Code mit deiner Authenticator-App.</p>
    <img src="<?= htmlspecialchars($qr) ?>" alt="QR-Code">
    <p>Secret: <code><?= htmlspecialchars($secret) ?></code></p>
    <p><a href="admin_liste.php" class="button" style="background-color:#555;">
        <span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>
        Zurück
    </a></p>

<?php require_once __DIR__ . '/../inc/footer.php'; ?>

