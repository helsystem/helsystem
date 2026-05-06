<?php
session_start();
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/2fa.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/_auth_2fa_guard.php';

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
}
$csrf = $_SESSION['csrf_token'];

$stmt = $pdo->prepare('SELECT * FROM admins WHERE id = :id');
$stmt->execute(['id' => $_SESSION['admin_id']]);
$admin = $stmt->fetch(PDO::FETCH_ASSOC);

$secretPending = $_SESSION['2fa_secret'] ?? null;
$recoveryPending = $_SESSION['2fa_recovery'] ?? null;
$otpauth = $_SESSION['otpauth_uri'] ?? null;
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, $_POST['csrf'] ?? '')) {
        $message = 'Ungültiges CSRF-Token';
    } else {
        if (!$admin['totp_enabled'] && isset($_POST['start'])) {
            $secret = totpGenerateSecret();
            $codes = generateRecoveryCodes();
            $_SESSION['2fa_secret'] = $secret;
            $_SESSION['2fa_recovery'] = $codes;
            $_SESSION['otpauth_uri'] = totpBuildOtpAuthUri('helsystem', $admin['nutzer'], $secret);
            header('Location: 2fa_settings.php');
            exit;
        }
        if (!$admin['totp_enabled'] && isset($_POST['confirm']) && $secretPending) {
            $code = $_POST['code'] ?? '';
            if (totpVerify($secretPending, $code)) {
                $hashes = array_map(fn($c) => password_hash($c, PASSWORD_DEFAULT), $recoveryPending);
                $upd = $pdo->prepare('UPDATE admins SET totp_enabled=1, totp_secret=:s, totp_recovery_codes=:c WHERE id=:id');
                $upd->execute(['s' => $secretPending, 'c' => json_encode($hashes), 'id' => $admin['id']]);
                unset($_SESSION['2fa_secret'], $_SESSION['2fa_recovery'], $_SESSION['otpauth_uri']);
                $message = '2FA aktiviert.';
                $admin['totp_enabled'] = 1;
            } else {
                $message = 'Code ungültig';
            }
        }
        if ($admin['totp_enabled'] && isset($_POST['regen'])) {
            $codes = generateRecoveryCodes();
            $hashes = array_map(fn($c) => password_hash($c, PASSWORD_DEFAULT), $codes);
            $upd = $pdo->prepare('UPDATE admins SET totp_recovery_codes=:c WHERE id=:id');
            $upd->execute(['c' => json_encode($hashes), 'id' => $admin['id']]);
            $recoveryPending = $codes;
            $message = 'Neue Recovery-Codes erstellt.';
        }
        if ($admin['totp_enabled'] && isset($_POST['disable'])) {
            $pass = $_POST['password'] ?? '';
            $hash = hash('sha256', $pass);
            if ($hash === $admin['passwort']) {
                $upd = $pdo->prepare('UPDATE admins SET totp_enabled=0, totp_secret=NULL, totp_recovery_codes=NULL WHERE id=:id');
                $upd->execute(['id' => $admin['id']]);
                $admin['totp_enabled'] = 0;
                $message = '2FA deaktiviert.';
            } else {
                $message = 'Passwort falsch.';
            }
        }
    }
}

$page_title = '2FA-Einstellungen';
$page_path_prefix = '../';
$suppress_nav = true;
require_once __DIR__ . '/../inc/header.php';
?>
<div class="form-wrapper">
    <h1>2FA-Einstellungen</h1>
    <?php include __DIR__ . '/inc/nav.php'; ?>
    <?php if ($message): ?><div class="info"><?= htmlspecialchars($message) ?></div><?php endif; ?>
    <?php if (!$admin['totp_enabled']): ?>
        <?php if ($secretPending): ?>
            <p>QR-Code scannen:</p>
            <img src="2fa_qr.php" alt="QR">
            <p>Secret: <code><?= htmlspecialchars($secretPending) ?></code></p>
            <p>Recovery-Codes:</p>
            <ul>
                <?php foreach ($recoveryPending as $c): ?><li><code><?= htmlspecialchars($c) ?></code></li><?php endforeach; ?>
            </ul>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= $csrf ?>">
                <label>6-stelliger Code:<input type="text" name="code" required></label>
                <button type="submit" name="confirm">
                    <span class="material-symbols-outlined" aria-hidden="true">check_circle</span>
                    Bestätigen
                </button>
            </form>
        <?php else: ?>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= $csrf ?>">
                <button type="submit" name="start">
                    <span class="material-symbols-outlined" aria-hidden="true">lock_open_right</span>
                    2FA aktivieren
                </button>
            </form>
        <?php endif; ?>
    <?php else: ?>
        <p>Zuletzt eingeloggt mit 2FA: <?= $admin['last_totp_login'] ? htmlspecialchars($admin['last_totp_login']) : 'nie' ?></p>
        <?php if ($recoveryPending): ?>
            <p>Neue Recovery-Codes:</p>
            <ul>
                <?php foreach ($recoveryPending as $c): ?><li><code><?= htmlspecialchars($c) ?></code></li><?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <form method="post" style="margin-top:1em;">
            <input type="hidden" name="csrf" value="<?= $csrf ?>">
            <button type="submit" name="regen">
                <span class="material-symbols-outlined" aria-hidden="true">autorenew</span>
                Neue Recovery-Codes generieren
            </button>
        </form>
        <form method="post" style="margin-top:1em;">
            <input type="hidden" name="csrf" value="<?= $csrf ?>">
            <label>Passwort:<input type="password" name="password" required></label>
            <button type="submit" name="disable">
                <span class="material-symbols-outlined" aria-hidden="true">block</span>
                2FA deaktivieren
            </button>
        </form>
    <?php endif; ?>
</div>
<?php require_once __DIR__ . '/../inc/footer.php'; ?>
