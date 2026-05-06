<?php
session_start();
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/2fa.php';

$access = $_SESSION['invoice_access'] ?? null;
if (!$access || empty($access['requires_2fa']) || (($access['access_type'] ?? 'rechnung') !== 'rechnung')) {
    header('Location: index.php');
    exit;
}

if (!empty($access['email'])) {
    $_SESSION['email'] = $access['email'];
}

$user_id = $access['user_id'] ?? 0;
$stmt = $pdo->prepare("SELECT twofa_secret FROM invoice_access_emails WHERE id=:id AND twofa_enabled=1 AND access_type = 'rechnung'");
$stmt->execute(['id' => $user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$user || empty($user['twofa_secret'])) {
    $_SESSION['invoice_access']['2fa_ok'] = true;
    header('Location: index.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $code = trim($_POST['code'] ?? '');
    if (totpVerify($user['twofa_secret'], $code)) {
        $_SESSION['invoice_access']['2fa_ok'] = true;
        $upd = $pdo->prepare('UPDATE invoice_access_emails SET twofa_last_used_at=NOW(), twofa_confirmed_at=COALESCE(twofa_confirmed_at,NOW()) WHERE id=:id');
        $upd->execute(['id' => $user_id]);
        header('Location: index.php');
        exit;
    }
    $error = 'Code ungültig.';
}

$page_title = '2FA bestätigen – helsystem';
$page_path_prefix = '../';
require_once __DIR__ . '/../inc/header.php';
?>

    <h1>2FA bestätigen</h1>
    <?php if ($error): ?><p class="error"><?= htmlspecialchars($error) ?></p><?php endif; ?>
    <form method="post">
        <label>Code:<br><input type="text" name="code" required></label>
        <button type="submit" class="btn btn--success">
            <span class="material-symbols-outlined" aria-hidden="true">verified</span>
            Bestätigen
        </button>
    </form>
    <p><a href="index.php" class="btn">Abbrechen</a></p>

<?php require_once __DIR__ . '/../inc/footer.php'; ?>
