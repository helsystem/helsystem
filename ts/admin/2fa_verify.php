<?php
session_start();
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/2fa.php';
require_once __DIR__ . '/../inc/mail.php';
require_once __DIR__ . '/inc/portal_layout.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(16));
}
$csrf = $_SESSION['csrf_token'];

$stmt = $pdo->prepare('SELECT * FROM admins WHERE id=:id');
$stmt->execute(['id'=>$_SESSION['admin_id']]);
$admin = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$admin || !$admin['totp_enabled']) {
    $_SESSION['admin_2fa_ok'] = true;
    header('Location: dashboard.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, $_POST['csrf'] ?? '')) {
        $error = 'Ungültiges CSRF-Token';
    } elseif (!rateLimit('2fa_try_' . $_SESSION['admin_id'], 5)) {
        $error = 'Zu viele Versuche. Bitte später erneut.';
    } else {
        $code = trim($_POST['code'] ?? '');
        if (totpVerify($admin['totp_secret'], $code)) {
            $_SESSION['admin_2fa_ok'] = true;
            $upd = $pdo->prepare('UPDATE admins SET last_totp_login = NOW() WHERE id=:id');
            $upd->execute(['id'=>$admin['id']]);
            header('Location: dashboard.php');
            exit;
        } elseif (consumeEmailCode($pdo, $admin['id'], $code)) {
            $_SESSION['admin_2fa_ok'] = true;
            header('Location: dashboard.php');
            exit;
        } elseif (verifyAndConsumeRecoveryCode($pdo, $admin['id'], $code)) {
            $_SESSION['admin_2fa_ok'] = true;
            header('Location: dashboard.php');
            exit;
        } else {
            $error = 'Code ungültig.';
        }
    }
}

$page_title = '2FA-Verifizierung – helsystem';
$usingRecovery = isset($_GET['recovery']);

$authStyles = <<<'HTML'
    <style>
        .portal-subnav {
            margin-bottom: 18px;
        }

        .portal-auth-panel {
            max-width: 520px;
            margin: 0 auto;
            display: flex;
            flex-direction: column;
            gap: 24px;
        }

        .portal-auth-panel .panel-header {
            gap: 12px;
        }

        .portal-auth-panel .panel-header p {
            margin: 6px 0 0;
            color: rgba(148, 163, 184, 0.82);
        }

        .portal-auth-form {
            display: flex;
            flex-direction: column;
            gap: 18px;
        }

        .portal-auth-form label {
            display: flex;
            flex-direction: column;
            gap: 8px;
            font-size: 0.88rem;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: rgba(148, 163, 184, 0.82);
        }

        .portal-auth-form input[type='text'] {
            border-radius: 14px;
            border: 1px solid rgba(148, 163, 184, 0.28);
            background: rgba(15, 23, 42, 0.78);
            color: #f8fafc;
            padding: 14px 16px;
            font-size: 1.05rem;
            letter-spacing: 0.3em;
            text-transform: uppercase;
            text-align: center;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }

        .portal-auth-form input[type='text']:focus {
            outline: none;
            border-color: rgba(56, 189, 248, 0.6);
            box-shadow: 0 0 0 3px rgba(56, 189, 248, 0.18);
        }

        .portal-auth-form .btn-primary {
            align-self: flex-start;
        }

        .auth-links {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .auth-link {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            color: #7dd3fc;
            text-decoration: none;
            font-weight: 600;
            letter-spacing: 0.03em;
        }

        .auth-link:hover {
            color: #e0f2fe;
        }

        @media (max-width: 640px) {
            .portal-auth-panel {
                padding: 0;
            }

            .portal-auth-form input[type='text'] {
                letter-spacing: 0.2em;
            }
        }
    </style>
HTML;

admin_portal_layout_start(
    $page_title,
    'helsystem Ticketsystem',
    'Sicherer Admin-Zugang',
    [],
    $authStyles,
    '',
    'shield'
);
?>
    <div class="portal-subnav">
        <?php include __DIR__ . '/inc/nav.php'; ?>
    </div>

    <section class="panel portal-auth-panel">
        <div class="panel-header">
            <div class="panel-header__title">
                <?= portal_icon_svg('shield', 'icon heading-icon') ?>
                <span><?= $usingRecovery ? 'Recovery-Code bestätigen' : 'Zweiten Faktor bestätigen' ?></span>
            </div>
            <p>
                <?= $usingRecovery
                    ? 'Geben Sie einen Ihrer einmaligen Recovery-Codes ein, um den Zugriff wiederherzustellen.'
                    : 'Bitte geben Sie den aktuellen 2FA-Code aus Ihrer Authenticator-App ein, um das Dashboard zu öffnen.'
                ?>
            </p>
        </div>

        <?php if ($error): ?>
            <div class="admin-alert admin-alert--error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <form method="post" class="portal-auth-form">
            <input type="hidden" name="csrf" value="<?= $csrf ?>">
            <label for="code">
                <?= $usingRecovery ? 'Recovery-Code' : 'Sicherheitscode' ?>
                <input type="text" id="code" name="code" autocomplete="one-time-code" inputmode="numeric" required>
            </label>
            <button type="submit" class="btn-primary">
                <?= portal_icon_svg('check-shield', 'icon') ?>
                <span>Bestätigen</span>
            </button>
        </form>

        <div class="auth-links">
            <a class="auth-link" href="2fa_email_send.php">
                <?= portal_icon_svg('mail-lock', 'icon') ?>
                <span>Keinen Zugriff auf die App? Code per E-Mail senden.</span>
            </a>
            <?php if ($usingRecovery): ?>
                <a class="auth-link" href="2fa_verify.php">
                    <?= portal_icon_svg('dashboard', 'icon') ?>
                    <span>Lieber wieder App-Code verwenden</span>
                </a>
            <?php else: ?>
                <a class="auth-link" href="2fa_verify.php?recovery=1">
                    <?= portal_icon_svg('unlock', 'icon') ?>
                    <span>Stattdessen Recovery-Code eingeben</span>
                </a>
            <?php endif; ?>
        </div>
    </section>

<?php admin_portal_layout_end(); ?>
