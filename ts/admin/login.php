<?php
ob_start(); // Output Buffering starten, um Header-Fehler zu vermeiden
session_start();
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/2fa.php';

$fehler = '';
$nutzer = $_POST['nutzer'] ?? '';
$totp_code = trim($_POST['code'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $passwort = $_POST['passwort'] ?? '';

    // TODO: BITTE HIER AUF password_hash/verify UMSTELLEN!
    // Aktuell: SHA256 (NICHT SICHER für Passwörter)
    $hash = hash('sha256', $passwort);

    $stmt = $pdo->prepare("SELECT * FROM admins WHERE nutzer = :nutzer LIMIT 1");
    $stmt->execute(['nutzer' => $nutzer]);
    $admin = $stmt->fetch();

    if ($admin && $hash === $admin['passwort']) { // Hier auch password_verify() verwenden, wenn umgestellt
        if (!empty($admin['totp_enabled'])) {
            if ($totp_code === '') {
                $fehler = 'Bitte den 2FA-Code eingeben.';
            } elseif (!totpVerify($admin['totp_secret'], $totp_code)) {
                $fehler = 'Der 2FA-Code ist ungültig.';
            } else {
                $_SESSION['admin_id'] = $admin['id'];
                $_SESSION['admin_nutzer'] = $admin['nutzer'];
                $_SESSION['admin_2fa_ok'] = true;
                header('Location: dashboard.php');
                exit;
            }
        } else {
            $_SESSION['admin_id'] = $admin['id'];
            $_SESSION['admin_nutzer'] = $admin['nutzer'];
            $_SESSION['admin_2fa_ok'] = true;
            header('Location: dashboard.php');
            exit;
        }
    } else {
        $fehler = 'Login fehlgeschlagen. Bitte überprüfe deine Eingaben.';
    }
}

$page_title = 'Admin-Login – helsystem';
$page_path_prefix = '../';
$body_class = 'admin-login-page';
$suppress_nav = true;
$additional_css = ['/design-preview2.css?v=1', '/auth-preview2.css?v=1'];

require_once __DIR__ . '/../inc/header.php';
?>

    <div class="admin-dashboard admin-login-screen">
        <h1 class="admin-heading admin-heading--login">
            <span class="material-symbols-outlined" aria-hidden="true">lock</span>
            Admin Login
        </h1>

        <div class="admin-login__card">
            <p class="admin-login__intro">Melde dich mit deinen Administrator-Zugangsdaten an.</p>

            <?php if ($fehler): ?>
                <div class="form-message form-message--error">
                    <span class="material-symbols-outlined" aria-hidden="true">error</span>
                    <?= htmlspecialchars($fehler) ?>
                </div>
            <?php endif; ?>

            <form method="POST" class="admin-login__form">
                <label for="nutzer">Benutzername</label>
                <div class="admin-login__input-group">
                    <span class="material-symbols-outlined" aria-hidden="true">badge</span>
                    <input type="text" id="nutzer" name="nutzer" value="<?= htmlspecialchars($nutzer, ENT_QUOTES, 'UTF-8') ?>" required autocomplete="username">
                </div>

                <label for="passwort">Passwort</label>
                <div class="admin-login__input-group">
                    <span class="material-symbols-outlined" aria-hidden="true">key</span>
                    <input type="password" id="passwort" name="passwort" required autocomplete="current-password">
                </div>

                <label for="code">2FA-Code (falls aktiviert)</label>
                <div class="admin-login__input-group">
                    <span class="material-symbols-outlined" aria-hidden="true">shield_lock</span>
                    <input type="text" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" placeholder="6-stelliger Code" value="">
                </div>

                <button type="submit" class="btn admin-login__submit">
                    <span class="material-symbols-outlined" aria-hidden="true">login</span>
                    Anmelden
                </button>
            </form>
        </div>
    </div>

<?php require_once __DIR__ . '/../inc/footer.php'; ?>
<?php ob_end_flush(); ?>
