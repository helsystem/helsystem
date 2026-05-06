<?php
session_start();
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/2fa.php';
require_once __DIR__ . '/../inc/customer_portal_layout.php';

$page_title = '2FA verwalten – helsystem';
$secure_area = 'twofa';

$secure_check_layout = 'customer_portal';
$secure_check_page_title = 'Sicherheitsprüfung – helsystem';
$secure_check_brand_subtitle = 'Sicherheitsprüfung';
$secure_check_body_class = 'twofa-secure-check';
$secure_check_render_nav = false;

require_once __DIR__ . '/../inc/secure_check.php';

if (!empty($_SESSION['invoice_access'])) {
    $_SESSION['invoice_access']['expires'] = time() + 3600;
}

$renderTwofaError = static function (string $message) use ($page_title): void {
    $errorStyles = <<<'HTML'
        <style>
            .twofa-page .panel {
                max-width: 640px;
                margin: 40px auto;
            }
        </style>
    HTML;

    customer_portal_layout_start(
        $page_title,
        'Kundenportal',
        [],
        $errorStyles,
        'twofa-page',
        'shield'
    );

    if (function_exists('customer_portal_render_nav')) {
        customer_portal_render_nav();
    }

    echo '<section class="panel"><div class="admin-alert admin-alert--error">' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</div></section>';
    customer_portal_layout_end();
    exit;
};

$secureData = $_SESSION['secure_access']['twofa'] ?? null;
$record = $secureData['record'] ?? null;
if (!$record || (($record['access_type'] ?? 'rechnung') !== 'rechnung')) {
    $renderTwofaError('Verifizierung erforderlich.');
}

$user_id = (int)($record['id'] ?? 0);
if ($user_id <= 0) {
    $renderTwofaError('Verifizierung erforderlich.');
}

$sessionAccess = $_SESSION['invoice_access'] ?? [];
$sessionAccess['kunde_id'] = (int)($record['kunde_id'] ?? ($sessionAccess['kunde_id'] ?? 0));
$sessionAccess['email'] = $record['email'] ?? ($sessionAccess['email'] ?? '');
$sessionAccess['user_id'] = $user_id;
$sessionAccess['role'] = $record['role'] ?? ($sessionAccess['role'] ?? null);
$sessionAccess['access_type'] = $record['access_type'] ?? ($sessionAccess['access_type'] ?? 'rechnung');
$sessionAccess['expires'] = time() + 3600;
$sessionAccess['requires_2fa'] = (($record['twofa_method'] ?? '') === 'totp' && !empty($record['twofa_secret']));
$sessionAccess['2fa_ok'] = true;
$sessionAccess['twofa_method'] = $record['twofa_method'] ?? 'email';
$_SESSION['invoice_access'] = $sessionAccess;
$access = $sessionAccess;

$stmt = $pdo->prepare("SELECT email, twofa_enabled, twofa_secret, twofa_method FROM invoice_access_emails WHERE id=:id AND access_type = 'rechnung'");
$stmt->execute(['id' => $user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$user) {
    $renderTwofaError('Verifizierung erforderlich.');
}

$normalizedMethod = strtolower($user['twofa_method'] ?? '');
if ($normalizedMethod !== 'totp') {
    $normalizedMethod = 'email';
}
$user['twofa_method'] = $normalizedMethod;

$sessionAreas = ['twofa', 'invoices', 'profile'];
foreach ($sessionAreas as $areaKey) {
    if (!empty($_SESSION['secure_access'][$areaKey]['record']) && (int)($_SESSION['secure_access'][$areaKey]['record']['id'] ?? 0) === $user_id) {
        $_SESSION['secure_access'][$areaKey]['record']['twofa_secret'] = $user['twofa_secret'];
        $_SESSION['secure_access'][$areaKey]['record']['twofa_method'] = $normalizedMethod;
        $_SESSION['secure_access'][$areaKey]['record']['twofa_enabled'] = (int)$user['twofa_enabled'];
    }
}

$_SESSION['invoice_access']['requires_2fa'] = ($normalizedMethod === 'totp' && !empty($user['twofa_secret']));
$_SESSION['invoice_access']['twofa_method'] = $normalizedMethod;
$_SESSION['invoice_access']['2fa_ok'] = true;

$meldung = '';
$fehler = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'enable' && empty($user['twofa_enabled'])) {
        $secret = totpGenerateSecret();
        $pdo->prepare("UPDATE invoice_access_emails SET twofa_secret=:s, twofa_enabled=1, twofa_method='totp', twofa_confirmed_at=NOW() WHERE id=:id")
            ->execute([
                's' => $secret,
                'id' => $user_id,
            ]);
        $user['twofa_secret'] = $secret;
        $user['twofa_enabled'] = 1;
        $user['twofa_method'] = 'totp';
        $_SESSION['invoice_access']['requires_2fa'] = 1;
        $_SESSION['invoice_access']['twofa_method'] = 'totp';
        $_SESSION['invoice_access']['2fa_ok'] = true;
        foreach ($sessionAreas as $areaKey) {
            if (!empty($_SESSION['secure_access'][$areaKey]['record']) && (int)($_SESSION['secure_access'][$areaKey]['record']['id'] ?? 0) === $user_id) {
                $_SESSION['secure_access'][$areaKey]['record']['twofa_secret'] = $secret;
                $_SESSION['secure_access'][$areaKey]['record']['twofa_method'] = 'totp';
                $_SESSION['secure_access'][$areaKey]['record']['twofa_enabled'] = 1;
            }
        }
        $meldung = '2FA aktiviert. Scan den QR-Code.';
    } elseif ($action === 'disable' && !empty($user['twofa_enabled'])) {
        $pdo->prepare('UPDATE invoice_access_emails SET twofa_enabled=0, twofa_method=NULL, twofa_secret=NULL, twofa_confirmed_at=NULL, twofa_last_used_at=NULL WHERE id=:id')
            ->execute(['id' => $user_id]);
        $user['twofa_secret'] = null;
        $user['twofa_enabled'] = 0;
        $user['twofa_method'] = 'email';
        $_SESSION['invoice_access']['requires_2fa'] = 0;
        $_SESSION['invoice_access']['twofa_method'] = 'email';
        $_SESSION['invoice_access']['2fa_ok'] = true;
        foreach ($sessionAreas as $areaKey) {
            if (!empty($_SESSION['secure_access'][$areaKey]['record']) && (int)($_SESSION['secure_access'][$areaKey]['record']['id'] ?? 0) === $user_id) {
                $_SESSION['secure_access'][$areaKey]['record']['twofa_secret'] = null;
                $_SESSION['secure_access'][$areaKey]['record']['twofa_method'] = 'email';
                $_SESSION['secure_access'][$areaKey]['record']['twofa_enabled'] = 0;
            }
        }
        $meldung = '2FA deaktiviert.';
    }
}

if (!empty($user['twofa_secret'])) {
    $uri = totpBuildOtpAuthUri('helsystem', $user['email'], $user['twofa_secret']);
    $_SESSION['otpauth_uri'] = $uri;
}

$twofaStyles = <<<'HTML'
    <style>
        .twofa-page .panel-header__title span {
            display: inline-flex;
            flex-direction: column;
        }

        .twofa-page .panel-header__title strong {
            font-size: clamp(1.4rem, 2.8vw, 1.8rem);
            font-weight: 500;
        }

        .twofa-page .panel-header__title small {
            color: rgba(148, 163, 184, 0.75);
            font-size: 0.95rem;
            letter-spacing: 0.05em;
        }

        .twofa-page .panel ol {
            margin: 0;
            padding-left: 1.2rem;
            color: rgba(226, 232, 240, 0.82);
        }

        .twofa-steps {
            display: grid;
            gap: 8px;
        }

        .twofa-actions {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            align-items: center;
        }

        .twofa-actions form {
            margin: 0;
        }

        .twofa-actions .btn-primary,
        .twofa-actions .btn-danger,
        .twofa-actions .btn-outline {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 10px 18px;
            border-radius: 14px;
        }

        .twofa-card {
            display: grid;
            gap: 24px;
        }

        .twofa-card p {
            margin: 0;
            color: rgba(226, 232, 240, 0.82);
        }

        .twofa-card code {
            display: inline-block;
            padding: 6px 12px;
            border-radius: 10px;
            background: rgba(56, 189, 248, 0.16);
            border: 1px solid rgba(56, 189, 248, 0.35);
        }

        .twofa-card img {
            width: 200px;
            max-width: 100%;
            border-radius: 16px;
            box-shadow: 0 18px 32px rgba(56, 189, 248, 0.18);
        }

        .twofa-card__grid {
            display: grid;
            gap: 24px;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            align-items: start;
        }

        .twofa-card__actions {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
        }

        .twofa-card__actions form {
            margin: 0;
        }

        .twofa-back {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            font-weight: 600;
            color: rgba(148, 163, 184, 0.85);
            transition: color 0.2s ease;
        }

        .twofa-back:hover {
            color: #f8fafc;
        }

        @media (max-width: 640px) {
            .twofa-card__grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
HTML;

customer_portal_layout_start(
    $page_title,
    'Kundenportal',
    [],
    $twofaStyles,
    'twofa-page',
    'shield'
);

customer_portal_render_nav();

if ($meldung): ?>
    <section class="panel">
        <div class="admin-alert admin-alert--success"><?= htmlspecialchars($meldung, ENT_QUOTES, 'UTF-8') ?></div>
    </section>
<?php endif; ?>

<?php if ($fehler): ?>
    <section class="panel">
        <div class="admin-alert admin-alert--error"><?= htmlspecialchars($fehler, ENT_QUOTES, 'UTF-8') ?></div>
    </section>
<?php endif; ?>

<section class="panel">
    <div class="panel-header panel-header--stacked">
        <h1 class="panel-header__title">
            <?= portal_icon_svg('shield', 'icon heading-icon') ?>
            <span>
                <strong>2FA verwalten</strong>
                <small>Zusatzauthentifizierung für Ihr Rechnungsportal</small>
            </span>
        </h1>
        <p>Schützen Sie Ihren Zugang mit einer Authenticator-App. Aktivieren Sie Zwei-Faktor-Authentifizierung, um kritische Rechnungsdaten abzusichern.</p>
    </div>

    <div class="twofa-card">
        <p>Installieren Sie eine Authenticator-App wie <strong>Google Authenticator</strong>, <strong>Microsoft Authenticator</strong> oder <strong>Authy</strong> auf Ihrem Smartphone und folgen Sie diesen Schritten:</p>
        <ol class="twofa-steps">
            <li>Wählen Sie unten „2FA aktivieren“.</li>
            <li>Scannen Sie den angezeigten QR-Code mit der App.</li>
            <li>Sichern Sie das Secret. Beim nächsten Login geben Sie den 6-stelligen Code der App ein.</li>
        </ol>

        <?php if (!empty($user['twofa_secret']) && $user['twofa_enabled']): ?>
            <div class="twofa-card__grid">
                <div class="qr-block">
                    <img src="2fa_qr.php" alt="QR-Code für Authenticator">
                    <div class="qr-info">
                        <h3>Authenticator-Code</h3>
                        <p>Scannen Sie den Code erneut, falls Sie ein neues Gerät verwenden.</p>
                        <code><?= htmlspecialchars($user['twofa_secret'], ENT_QUOTES, 'UTF-8') ?></code>
                    </div>
                </div>
                <div class="twofa-card__actions">
                    <form method="post">
                        <input type="hidden" name="action" value="disable">
                        <button type="submit" class="btn-danger">
                            <?= portal_icon_svg('unlock') ?>
                            <span>2FA deaktivieren</span>
                        </button>
                    </form>
                    <a href="index.php" class="twofa-back">
                        <?= portal_icon_svg('arrow-left') ?>
                        <span>Zurück zur Übersicht</span>
                    </a>
                </div>
            </div>
        <?php else: ?>
            <div class="twofa-actions">
                <form method="post">
                    <input type="hidden" name="action" value="enable">
                    <button type="submit" class="btn-primary">
                        <?= portal_icon_svg('check-shield') ?>
                        <span>2FA aktivieren</span>
                    </button>
                </form>
                <a href="index.php" class="twofa-back">
                    <?= portal_icon_svg('arrow-left') ?>
                    <span>Zurück zur Übersicht</span>
                </a>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php customer_portal_layout_end();
