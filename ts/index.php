<?php
session_start();
require_once __DIR__ . '/inc/db.php';

if (!defined('SITE_URL')) {
    define('SITE_URL', 'https://helsystem.de');
}

if (!defined('SITE_NAME')) {
    define('SITE_NAME', 'helsystem');
}

if (!function_exists('generateTemporaryPassword')) {
    function generateTemporaryPassword(int $length = 12): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789@$!%*?&';
        $password = '';
        $maxIndex = strlen($alphabet) - 1;

        for ($i = 0; $i < $length; $i++) {
            $password .= $alphabet[random_int(0, $maxIndex)];
        }

        return $password;
    }
}

$loginError = '';
$loginInfo = '';
$resetError = '';
$resetMessage = '';
$changeError = '';
$showPasswordChangeForm = isset($_SESSION['pw_change_kundennummer']);

$prefillKundennummer = isset($_GET['login']) ? trim((string)$_GET['login']) : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'login';

    switch ($action) {
        case 'login':
            $kundennummer = trim($_POST['kundennummer'] ?? '');
            $passwort = $_POST['passwort'] ?? '';
            $prefillKundennummer = $kundennummer;

            if ($kundennummer === '' || $passwort === '') {
                $loginError = 'Bitte Kundennummer und Passwort eingeben.';
                unset(
                    $_SESSION['pw_change_kundennummer'],
                    $_SESSION['pw_change_firma_id'],
                    $_SESSION['pw_change_firmenname'],
                    $_SESSION['pw_change_email'],
                    $_SESSION['email'],
                    $_SESSION['benutzer_email'],
                    $_SESSION['kunde_id']
                );
                $showPasswordChangeForm = false;
                break;
            }

            try {
                $stmt = $pdo->prepare('SELECT id, firmenname, login, email, passwort, pw_must_change FROM firmen WHERE login = :login LIMIT 1');
                $stmt->execute(['login' => $kundennummer]);
                $firma = $stmt->fetch();
            } catch (PDOException $e) {
                $loginError = 'Der Login ist aktuell nicht möglich. Bitte versuchen Sie es später erneut.';
                break;
            }

            if (!$firma) {
                $loginError = 'Kundennummer nicht bekannt.';
                unset(
                    $_SESSION['pw_change_kundennummer'],
                    $_SESSION['pw_change_firma_id'],
                    $_SESSION['pw_change_firmenname'],
                    $_SESSION['pw_change_email'],
                    $_SESSION['email'],
                    $_SESSION['benutzer_email'],
                    $_SESSION['kunde_id']
                );
                $showPasswordChangeForm = false;
                break;
            }

            if (empty($firma['passwort']) || !password_verify($passwort, $firma['passwort'])) {
                $loginError = 'Login fehlgeschlagen. Bitte überprüfe deine Eingaben.';
                unset(
                    $_SESSION['pw_change_kundennummer'],
                    $_SESSION['pw_change_firma_id'],
                    $_SESSION['pw_change_firmenname'],
                    $_SESSION['pw_change_email'],
                    $_SESSION['email'],
                    $_SESSION['benutzer_email'],
                    $_SESSION['kunde_id']
                );
                $showPasswordChangeForm = false;
                break;
            }

            $firmaLogin = $firma['login'] ?? $kundennummer;
            $firmaEmail = trim((string)($firma['email'] ?? ''));

            if ((int)$firma['pw_must_change'] === 0) {
                unset(
                    $_SESSION['pw_change_kundennummer'],
                    $_SESSION['pw_change_firma_id'],
                    $_SESSION['pw_change_firmenname'],
                    $_SESSION['pw_change_email']
                );
                $_SESSION['firma_id'] = $firma['id'];
                $_SESSION['kunde_id'] = $firma['id'];
                $_SESSION['firma_name'] = $firma['firmenname'] ?? '';
                $_SESSION['firma_login'] = $firmaLogin;
                if ($firmaEmail !== '') {
                    $_SESSION['email'] = $firmaEmail;
                    $_SESSION['benutzer_email'] = $firmaEmail;
                } else {
                    unset($_SESSION['email']);
                    unset($_SESSION['benutzer_email']);
                }
                header('Location: dashboard.php');
                exit;
            }

            $_SESSION['pw_change_kundennummer'] = $firmaLogin;
            $_SESSION['pw_change_firma_id'] = $firma['id'];
            $_SESSION['pw_change_firmenname'] = $firma['firmenname'] ?? '';
            $_SESSION['pw_change_email'] = $firmaEmail;
            unset($_SESSION['email']);
            unset($_SESSION['benutzer_email']);
            unset($_SESSION['kunde_id']);
            $showPasswordChangeForm = true;
            $loginInfo = 'Bitte ändern Sie Ihr Passwort, bevor Sie fortfahren.';
            break;

        case 'request_reset':
            $kundennummerReset = trim($_POST['reset_kundennummer'] ?? '');
            $prefillKundennummer = $kundennummerReset;

            if ($kundennummerReset === '') {
                $resetError = 'Bitte geben Sie Ihre Kundennummer ein.';
                break;
            }

            try {
                $stmt = $pdo->prepare('SELECT id, firmenname, login, email, passwort FROM firmen WHERE login = :login LIMIT 1');
                $stmt->execute(['login' => $kundennummerReset]);
                $firma = $stmt->fetch();
            } catch (PDOException $e) {
                $resetError = 'Die Passwort-Anforderung ist fehlgeschlagen. Bitte versuchen Sie es später erneut.';
                break;
            }

            if (!$firma) {
                $resetError = 'Kundennummer nicht bekannt.';
                break;
            }

            if (!empty($firma['passwort'])) {
                $resetMessage = 'Für Ihre Kundennummer ist bereits ein Passwort hinterlegt.';
                break;
            }

            $email = trim($firma['email'] ?? '');

            if ($email === '') {
                $resetError = 'Für diese Kundennummer ist keine E-Mail-Adresse gespeichert.';
                break;
            }

            try {
                $plainPassword = generateTemporaryPassword();
            } catch (Exception $e) {
                $resetError = 'Das Passwort konnte nicht generiert werden. Bitte versuchen Sie es erneut.';
                break;
            }

            $hashedPassword = password_hash($plainPassword, PASSWORD_DEFAULT);

            try {
                $update = $pdo->prepare('UPDATE firmen SET passwort = :passwort, pw_must_change = 1 WHERE login = :login');
                $update->execute([
                    'passwort' => $hashedPassword,
                    'login' => $kundennummerReset,
                ]);
            } catch (PDOException $e) {
                $resetError = 'Das Passwort konnte nicht gespeichert werden. Bitte wenden Sie sich an den Support.';
                break;
            }

            $firmenname = $firma['firmenname'] ?? '';

            if (!function_exists('sendEmail')) {
                require_once __DIR__ . '/inc/functions.php';
            }

            $recipientName = $firmenname !== '' ? $firmenname : 'Kundin/Kunde';
            $escapedName = htmlspecialchars($recipientName, ENT_QUOTES, 'UTF-8');
            $subject = 'Ihr temporäres Passwort für das helsystem Kunden-Dashboard';
            $bodyHtml = "<p>Hallo {$escapedName},</p>" .
                '<p>Ihr neues Passwort lautet: <strong>' . htmlspecialchars($plainPassword, ENT_QUOTES, 'UTF-8') . '</strong></p>' .
                '<p>Bitte ändern Sie dieses Passwort nach dem ersten Login in Ihrem Dashboard.</p>' .
                '<p>Freundliche Grüße<br>Ihr helsystem Team</p>';
            $bodyText = "Hallo {$recipientName},\n\n" .
                "Ihr neues Passwort lautet: {$plainPassword}\n\n" .
                "Bitte ändern Sie dieses Passwort nach dem ersten Login in Ihrem Dashboard.\n\n" .
                "Freundliche Grüße\nIhr helsystem Team";

            if (function_exists('sendEmail')) {
                sendEmail($email, $recipientName, $subject, $bodyHtml, $bodyText);
            }

            $resetMessage = 'Ein Passwort wurde an Ihre E-Mail-Adresse gesendet. Bitte ändern Sie dieses beim ersten Login.';
            break;

        case 'change_password':
            $showPasswordChangeForm = true;
            $newPassword = $_POST['new_password'] ?? '';
            $newPasswordRepeat = $_POST['new_password_repeat'] ?? '';

            $kundennummerSession = $_SESSION['pw_change_kundennummer'] ?? '';
            $firmaEmail = trim((string)($_SESSION['pw_change_email'] ?? ''));
            if ($kundennummerSession === '') {
                $changeError = 'Ihre Sitzung ist abgelaufen. Bitte melden Sie sich erneut an.';
                $showPasswordChangeForm = false;
                break;
            }

            if ($newPassword === '' || $newPasswordRepeat === '') {
                $changeError = 'Bitte füllen Sie beide Passwortfelder aus.';
                break;
            }

            if ($newPassword !== $newPasswordRepeat) {
                $changeError = 'Die Passwörter stimmen nicht überein.';
                break;
            }

            $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);

            try {
                $stmt = $pdo->prepare('UPDATE firmen SET passwort = :passwort, pw_must_change = 0 WHERE login = :login');
                $stmt->execute([
                    'passwort' => $hashedPassword,
                    'login' => $kundennummerSession,
                ]);
            } catch (PDOException $e) {
                $changeError = 'Das Passwort konnte nicht gespeichert werden. Bitte versuchen Sie es erneut.';
                break;
            }

            $firmaId = $_SESSION['pw_change_firma_id'] ?? null;
            $firmenname = $_SESSION['pw_change_firmenname'] ?? '';

            if ($firmaId === null || $firmaEmail === '') {
                try {
                    $stmt = $pdo->prepare('SELECT id, firmenname, login, email FROM firmen WHERE login = :login LIMIT 1');
                    $stmt->execute(['login' => $kundennummerSession]);
                    $firmaData = $stmt->fetch();
                    if ($firmaData) {
                        $firmaId = $firmaData['id'];
                        $firmenname = $firmaData['firmenname'] ?? '';
                        $kundennummerSession = $firmaData['login'] ?? $kundennummerSession;
                        if ($firmaEmail === '') {
                            $firmaEmail = trim((string)($firmaData['email'] ?? ''));
                        }
                    }
                } catch (PDOException $e) {
                    // Falls die Daten nicht erneut abgefragt werden können, bleibt die Anmeldung aus.
                }
            }

            if ($firmaId !== null) {
                $_SESSION['firma_id'] = $firmaId;
                $_SESSION['kunde_id'] = $firmaId;
            }

            $_SESSION['firma_name'] = $firmenname;
            $_SESSION['firma_login'] = $kundennummerSession;
            $_SESSION['message'] = 'Ihr Passwort wurde erfolgreich geändert.';

            if ($firmaEmail !== '') {
                $_SESSION['email'] = $firmaEmail;
                $_SESSION['benutzer_email'] = $firmaEmail;
            } else {
                unset($_SESSION['email']);
                unset($_SESSION['benutzer_email']);
            }

            unset($_SESSION['pw_change_kundennummer'], $_SESSION['pw_change_firma_id'], $_SESSION['pw_change_firmenname'], $_SESSION['pw_change_email']);

            header('Location: dashboard.php');
            exit;

        default:
            break;
    }
}

if ($showPasswordChangeForm && $loginInfo === '') {
    $loginInfo = 'Bitte ändern Sie Ihr Passwort, bevor Sie fortfahren.';
}

$messages = [];
if ($loginError !== '') {
    $messages[] = ['type' => 'error', 'text' => $loginError];
}
if ($loginInfo !== '') {
    $messages[] = ['type' => 'info', 'text' => $loginInfo];
}
if ($showPasswordChangeForm && $changeError !== '') {
    $messages[] = ['type' => 'error', 'text' => $changeError];
}
if ($resetError !== '') {
    $messages[] = ['type' => 'error', 'text' => $resetError];
}
if ($resetMessage !== '') {
    $messages[] = ['type' => 'success', 'text' => $resetMessage];
}

if (!function_exists('icon_svg')) {
    function icon_svg(string $name, string $class = 'icon'): string
    {
        static $icons = [
            'dashboard' => '<rect x="3" y="3" width="8" height="8" rx="1.5"></rect><rect x="13" y="3" width="8" height="5" rx="1.5"></rect><rect x="13" y="10" width="8" height="11" rx="1.5"></rect><rect x="3" y="13" width="8" height="8" rx="1.5"></rect>',
            'login'     => '<path d="M15 3h4a2 2 0 012 2v14a2 2 0 01-2 2h-4"></path><path d="M10 17l5-5-5-5"></path><path d="M15 12H3"></path>',
            'mail'      => '<rect x="3" y="5" width="18" height="14" rx="2"></rect><path d="M3 7l9 6 9-6"></path>',
        ];

        if (!isset($icons[$name])) {
            $name = 'dashboard';
        }

        $classAttr = htmlspecialchars($class, ENT_QUOTES, 'UTF-8');

        return '<svg class="' . $classAttr . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $icons[$name] . '</svg>';
    }
}

require_once __DIR__ . '/../inc/page-shell.php';
helsystem_render_page_start('Ticketsystem Login - helsystem', 'page-ticket-login', 'ticketsystem');
?>
    <style>
        .ticket-login-shell .inner {
            display: grid;
            grid-template-columns: minmax(0, 1.1fr) minmax(360px, 0.9fr);
            gap: 28px;
            align-items: start;
        }

        .ticket-login-copy {
            display: grid;
            gap: 18px;
        }

        .ticket-login-copy h1 {
            margin: 0;
            max-width: 14ch;
            font-size: clamp(2rem, 4.4vw, 3.2rem);
            line-height: 1.08;
            color: var(--yellow);
            text-shadow: 0 0 8px rgba(255, 212, 59, .85), 0 0 22px rgba(255, 123, 0, .35);
        }

        .ticket-login-copy p {
            margin: 0;
            max-width: 62ch;
            color: var(--muted);
        }

        .ticket-login-notes {
            display: grid;
            gap: 12px;
            margin-top: 6px;
        }

        .ticket-login-note {
            padding: 16px 18px;
            border: 1px solid rgba(255,255,255,.06);
            background: linear-gradient(180deg, rgba(21, 25, 37, .96), rgba(11, 14, 22, .88));
            clip-path: polygon(0 0, 94% 0, 100% 20%, 100% 100%, 6% 100%, 0 80%);
        }

        .ticket-login-note strong {
            display: block;
            margin-bottom: 6px;
            color: var(--text);
        }

        .ticket-auth-panel {
            position: relative;
            overflow: hidden;
            display: grid;
            gap: 22px;
            padding: 32px 30px;
            background: linear-gradient(180deg, rgba(17, 20, 30, 0.96), rgba(10, 12, 20, 0.92));
            border: 1px solid var(--line);
            box-shadow: 0 0 0 1px rgba(255,255,255,.02) inset, var(--shadow);
            clip-path: polygon(0 0, 97% 0, 100% 13%, 100% 100%, 3% 100%, 0 87%);
        }

        .ticket-auth-panel::before {
            content: "";
            position: absolute;
            inset: 0;
            pointer-events: none;
            background: linear-gradient(135deg, rgba(255,255,255,.03), transparent 34%, transparent 70%, rgba(0,229,255,.035));
        }

        .ticket-auth-panel > * {
            position: relative;
            z-index: 1;
        }

        .ticket-auth-header {
            display: grid;
            gap: 12px;
        }

        .ticket-auth-header h2 {
            margin: 0;
            display: inline-flex;
            align-items: center;
            gap: 12px;
            font-family: "Orbitron", sans-serif;
            font-size: clamp(1.45rem, 3vw, 1.95rem);
            text-transform: uppercase;
            letter-spacing: .05em;
            color: var(--text);
        }

        .ticket-auth-header .icon {
            width: 1.3em;
            height: 1.3em;
            color: var(--cyan);
        }

        .ticket-auth-header p {
            margin: 0;
            color: var(--muted);
        }

        .ticket-auth-panel .flash {
            padding: 14px 16px;
            border-radius: 14px;
            border: 1px solid rgba(148, 163, 184, 0.16);
            background: rgba(15, 23, 42, 0.72);
            font-size: 0.94rem;
        }

        .ticket-auth-panel .flash.error {
            border-color: rgba(255, 77, 109, 0.35);
            background: rgba(127, 29, 29, 0.24);
            color: #fecdd3;
        }

        .ticket-auth-panel .flash.success {
            border-color: rgba(255, 212, 59, 0.32);
            background: rgba(120, 53, 15, 0.24);
            color: #fde68a;
        }

        .ticket-auth-panel .flash.info {
            border-color: rgba(0, 229, 255, 0.24);
            background: rgba(8, 47, 73, 0.28);
            color: #bae6fd;
        }

        .ticket-auth-panel .auth-form {
            display: grid;
            gap: 18px;
        }

        .ticket-auth-panel .input-group {
            display: grid;
            gap: 8px;
        }

        .ticket-auth-panel .input-group span {
            font-size: .76rem;
            font-weight: 500;
            letter-spacing: .14em;
            text-transform: uppercase;
            color: var(--steel);
        }

        .ticket-auth-panel .input-group input {
            width: 100%;
            padding: 14px 16px;
            border-radius: 14px;
            border: 1px solid rgba(148, 163, 184, 0.18);
            background: rgba(9, 12, 20, 0.92);
            color: var(--text);
            box-shadow: inset 0 0 0 1px rgba(255,255,255,.02);
        }

        .ticket-auth-panel .input-group input:focus {
            outline: none;
            border-color: rgba(255, 196, 0, 0.34);
            box-shadow: 0 0 0 3px rgba(255, 196, 0, 0.08);
        }

        .ticket-auth-panel .action-row {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
        }

        .ticket-auth-panel .action-row .btn-primary,
        .ticket-auth-panel .action-row .btn-secondary,
        .ticket-auth-panel .auth-form .btn-primary {
            flex: 1 1 190px;
            justify-content: center;
            min-height: 48px;
        }

        .ticket-auth-panel .btn-secondary {
            border-color: rgba(0, 229, 255, 0.18);
            color: var(--cyan);
        }

        .ticket-auth-panel .auth-hints {
            display: grid;
            gap: 10px;
            padding-top: 8px;
            border-top: 1px solid rgba(148, 163, 184, 0.12);
            color: var(--steel);
            font-size: .92rem;
        }

        .ticket-auth-panel .auth-hints p {
            margin: 0;
        }

        @media (max-width: 980px) {
            .ticket-login-shell .inner {
                grid-template-columns: 1fr;
            }

            .ticket-login-copy h1 {
                max-width: none;
            }
        }

        @media (max-width: 720px) {
            .ticket-auth-panel {
                padding: 26px 22px;
                clip-path: none;
                border-radius: 20px;
            }

            .ticket-login-note {
                clip-path: none;
                border-radius: 16px;
            }
        }
    </style>

    <section class="section card ticket-login-shell">
      <div class="inner">
        <div class="ticket-login-copy">
          <div>
            <span class="eyebrow">Ticketsystem</span>
            <h1>Direkt ins Kunden-Dashboard.</h1>
          </div>
          <p>Hier melden Sie sich mit Ihrer Kundennummer und Ihrem Passwort an, sehen laufende Vorgänge ein und starten bei Bedarf direkt ein neues Support-Ticket.</p>
          <div class="ticket-login-notes">
            <div class="ticket-login-note">
              <strong>Bestehende Kunden</strong>
              <span>Nutzen Sie Ihre bekannte Kundennummer und das zugehörige Passwort für den direkten Zugang.</span>
            </div>
            <div class="ticket-login-note">
              <strong>Erster Zugang</strong>
              <span>Falls noch kein Passwort gesetzt ist, können Sie sich direkt auf dieser Seite ein temporäres Passwort anfordern.</span>
            </div>
          </div>
        </div>

        <div class="ticket-auth-panel" id="kunden-login">
          <div class="ticket-auth-header">
            <h2><?= icon_svg('dashboard', 'icon') ?><span>Ticketsystem Login</span></h2>
            <p>
              <?php if ($showPasswordChangeForm): ?>
                Setzen Sie jetzt ein neues Passwort, um auf Ihr Kunden-Dashboard zuzugreifen.
              <?php else: ?>
                Nutzen Sie Ihre Kundennummer und Ihr Passwort, um das Kunden-Dashboard aufzurufen.
              <?php endif; ?>
            </p>
          </div>

          <?php foreach ($messages as $message): ?>
            <div class="flash <?= htmlspecialchars($message['type'], ENT_QUOTES, 'UTF-8') ?>">
              <?= htmlspecialchars($message['text'], ENT_QUOTES, 'UTF-8') ?>
            </div>
          <?php endforeach; ?>

          <?php if ($showPasswordChangeForm): ?>
            <form method="post" class="auth-form" autocomplete="new-password">
              <input type="hidden" name="action" value="change_password">
              <label class="input-group">
                <span>Neues Passwort</span>
                <input type="password" id="new_password" name="new_password" required autocomplete="new-password">
              </label>
              <label class="input-group">
                <span>Neues Passwort wiederholen</span>
                <input type="password" id="new_password_repeat" name="new_password_repeat" required autocomplete="new-password">
              </label>
              <div class="action-row">
                <button type="submit" class="btn-primary">
                  <?= icon_svg('login') ?><span>Passwort ändern</span>
                </button>
              </div>
            </form>
          <?php else: ?>
            <form method="post" class="auth-form" id="login-form" autocomplete="on">
              <input type="hidden" name="action" value="login">
              <label class="input-group">
                <span>Kundennummer</span>
                <input type="text" id="kundennummer" name="kundennummer" required autocomplete="username" value="<?= htmlspecialchars($prefillKundennummer, ENT_QUOTES, 'UTF-8') ?>">
              </label>
              <label class="input-group">
                <span>Passwort</span>
                <input type="password" id="passwort" name="passwort" required autocomplete="current-password">
              </label>
            </form>

            <form method="post" class="auth-form" id="reset-form" autocomplete="off">
              <input type="hidden" name="action" value="request_reset">
              <input type="hidden" name="reset_kundennummer" id="reset_kundennummer_hidden" value="<?= htmlspecialchars($prefillKundennummer, ENT_QUOTES, 'UTF-8') ?>">
            </form>

            <div class="action-row">
              <button form="login-form" type="submit" class="btn-primary">
                <?= icon_svg('login') ?><span>Login</span>
              </button>
              <button form="reset-form" type="submit" class="btn-secondary">
                <?= icon_svg('mail') ?><span>Passwort anfordern</span>
              </button>
            </div>
          <?php endif; ?>

          <div class="auth-hints">
            <p>Falls Sie noch kein Passwort haben, können Sie ein temporäres Passwort zuschicken lassen und es anschließend direkt im Dashboard ändern.</p>
            <p>Für Kundennummern mit bereits gesetztem Passwort ist keine neue Anforderung möglich.</p>
            <p>Der Login ist ausschließlich für Bestandskunden verfügbar.</p>
          </div>
        </div>
      </div>
    </section>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const loginInput = document.getElementById('kundennummer');
            const resetHidden = document.getElementById('reset_kundennummer_hidden');
            const resetForm = document.getElementById('reset-form');

            if (loginInput && resetHidden && resetForm) {
                const syncResetValue = () => {
                    resetHidden.value = loginInput.value.trim();
                };

                loginInput.addEventListener('input', syncResetValue);
                resetForm.addEventListener('submit', function (event) {
                    syncResetValue();
                    if (resetHidden.value === '') {
                        event.preventDefault();
                        loginInput.focus();
                    }
                });

                syncResetValue();
            }
        });
    </script>
<?php helsystem_render_page_end(); ?>
