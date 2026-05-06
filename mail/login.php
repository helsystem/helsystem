<?php
session_start();
require_once __DIR__ . '/config.php';

function parseDomains(string $value): array
{
    $parts = preg_split('/[\s,]+/', $value) ?: [];
    $domains = [];
    foreach ($parts as $part) {
        $part = strtolower(trim($part));
        if ($part !== '' && !in_array($part, $domains, true)) {
            $domains[] = $part;
        }
    }
    return $domains;
}

$identifier = '';
$error      = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim((string)($_POST['identifier'] ?? ''));
    $password   = (string)($_POST['password'] ?? '');

    if ($identifier === '' || $password === '') {
        $error = 'Bitte Benutzername/E-Mail und Passwort eingeben.';
    } else {
        try {
            $pdo = mailGetPdo();
            $table = mailAdminTable();
            $stmt = $pdo->prepare(
                "SELECT id, username, password_hash, email, domains FROM {$table} WHERE username = :identifier OR email = :identifier LIMIT 1"
            );
            $stmt->execute(['identifier' => $identifier]);
            $admin = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (Throwable $e) {
            $admin = null;
            $error = 'Login ist derzeit nicht möglich. (' . $e->getMessage() . ')';
        }

        if (!$error) {
            $hash = (string)($admin['password_hash'] ?? '');
            if (!$admin || $hash === '' || !password_verify($password, $hash)) {
                $error = 'Falsche Zugangsdaten oder Konto nicht aktiv.';
            } else {
                $domains = parseDomains((string)$admin['domains']);
                if (empty($domains)) {
                    $error = 'Für dieses Konto sind keine Domains hinterlegt.';
                } else {
                    unset(
                        $_SESSION['mail_admin_id'],
                        $_SESSION['mail_admin_username'],
                        $_SESSION['mail_admin_domains'],
                        $_SESSION['mail_selected_domain'],
                        $_SESSION['mail_flash'],
                        $_SESSION['mail_selected_mailbox']
                    );

                    $_SESSION['mail_admin_id']       = (int)$admin['id'];
                    $_SESSION['mail_admin_username'] = (string)$admin['username'];
                    $_SESSION['mail_admin_domains']  = $domains;

                    if (count($domains) === 1) {
                        $_SESSION['mail_selected_domain'] = $domains[0];
                        header('Location: /mail/index.php');
                    } else {
                        header('Location: /mail/select_domain.php');
                    }
                    exit;
                }
            }
        }
    }
}
$page_title       = 'Mail-Login – helsystem';
$page_path_prefix = '/ts/';
$body_class       = ['admin-login-page', 'mail-portal-page'];
$suppress_nav     = true;
$hide_logo        = true;
$additional_css   = ['/design-preview2.css?v=1', '/auth-preview2.css?v=1'];

require_once __DIR__ . '/../ts/inc/header.php';
?>

    <div class="admin-dashboard admin-login-screen mail-login-screen">
        <h1 class="admin-heading admin-heading--login">
            <span class="material-symbols-outlined" aria-hidden="true">mail_lock</span>
            Mail-Login
        </h1>

        <div class="admin-login__card">
            <p class="admin-login__intro">
                Melde dich mit deinem Mail-Admin Benutzer oder deiner E-Mail-Adresse an, um die Postfächer deiner Domains zu verwalten.
            </p>

            <?php if ($error): ?>
                <div class="form-message form-message--error" role="alert">
                    <span class="material-symbols-outlined" aria-hidden="true">error</span>
                    <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <form method="post" class="admin-login__form" autocomplete="on">
                <label for="identifier">Benutzername oder E-Mail</label>
                <div class="admin-login__input-group">
                    <span class="material-symbols-outlined" aria-hidden="true">badge</span>
                    <input
                        type="text"
                        name="identifier"
                        id="identifier"
                        required
                        autofocus
                        autocomplete="username"
                        value="<?= htmlspecialchars($identifier, ENT_QUOTES, 'UTF-8') ?>"
                    >
                </div>

                <label for="password">Passwort</label>
                <div class="admin-login__input-group">
                    <span class="material-symbols-outlined" aria-hidden="true">key</span>
                    <input type="password" name="password" id="password" required autocomplete="current-password">
                </div>

                <button type="submit" class="btn admin-login__submit">
                    <span class="material-symbols-outlined" aria-hidden="true">login</span>
                    Anmelden
                </button>
            </form>
        </div>
    </div>

<?php require_once __DIR__ . '/../ts/inc/footer.php'; ?>
