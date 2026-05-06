<?php
session_start();
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/2fa.php';
require_once __DIR__ . '/../inc/mail.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

if (rateLimit('email_code_' . $_SESSION['admin_id'], 3)) {
    issueEmailCode($pdo, $_SESSION['admin_id']);
}

$page_title = 'Code gesendet';
$page_path_prefix = '../';
$suppress_nav = true;
require_once __DIR__ . '/../inc/header.php';
?>
<div class="form-wrapper">
    <h1>Code gesendet</h1>
    <?php include __DIR__ . '/inc/nav.php'; ?>
    <p>Wenn erlaubt, haben wir Ihnen einen Code gesendet.</p>
    <p><a href="2fa_verify.php">Zurück</a></p>
</div>
<?php require_once __DIR__ . '/../inc/footer.php'; ?>
