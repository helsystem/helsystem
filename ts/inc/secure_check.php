<?php
if (!isset($secure_area)) {
    throw new InvalidArgumentException('secure_area must be defined before including secure_check.php.');
}

if (!isset($pdo) || !($pdo instanceof PDO)) {
    throw new RuntimeException('secure_check.php requires a valid PDO instance in $pdo.');
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (!function_exists('totpVerify')) {
    require_once __DIR__ . '/2fa.php';
}
if ((!function_exists('sendEmail') || !function_exists('sendSecurityCode')) && file_exists(__DIR__ . '/functions.php')) {
    require_once __DIR__ . '/functions.php';
}

$areaConfig = [
    'invoices' => [
        'flag' => 'invoice_verified',
        'title' => 'Rechnungszugang',
        'intro' => 'Der Zugang ist nur für berechtigte Personen freigegeben.',
        'roles' => ['view', 'buchhaltung', 'admin'],
    ],
    'profile' => [
        'flag' => 'profile_verified',
        'title' => 'Profilzugang – zusätzliche Verifikation erforderlich',
        'intro' => 'Bitte bestätigen Sie Ihren Zugang mit Ihrer E-Mail-Adresse und dem aktuellen Sicherheitscode.',
        'roles' => ['buchhaltung', 'admin'],
    ],
    'twofa' => [
        'flag' => 'twofa_verified',
        'title' => '2FA-Einstellungen – zusätzliche Verifikation erforderlich',
        'intro' => 'Bitte bestätigen Sie Ihren Zugang mit Ihrer E-Mail-Adresse und dem aktuellen Sicherheitscode.',
        'roles' => ['buchhaltung', 'admin'],
    ],
];

if (!isset($areaConfig[$secure_area])) {
    throw new InvalidArgumentException('Unknown secure area: ' . $secure_area);
}

$config = $areaConfig[$secure_area];
$sessionFlag = $config['flag'];

if (!isset($_SESSION['secure_access'])) {
    $_SESSION['secure_access'] = [];
}
if (!isset($_SESSION['pending_code'])) {
    $_SESSION['pending_code'] = [];
}

if (!empty($_SESSION[$sessionFlag]) && !empty($_SESSION['secure_access'][$secure_area]['record'])) {
    $existingRecord = $_SESSION['secure_access'][$secure_area]['record'];
    if (($existingRecord['access_type'] ?? 'rechnung') === 'rechnung') {
        return;
    }
    unset($_SESSION[$sessionFlag], $_SESSION['secure_access'][$secure_area]);
}

$globalAccess = null;
if (!empty($_SESSION['secure_access_global']) && is_array($_SESSION['secure_access_global'])) {
    $candidate = $_SESSION['secure_access_global'];
    $globalExpires = (int)($candidate['expires'] ?? 0);
    if ($globalExpires > 0 && $globalExpires > time() && (($candidate['record']['access_type'] ?? 'rechnung') === 'rechnung')) {
        $globalAccess = $candidate;
    } else {
        unset($_SESSION['secure_access_global']);
    }
}

if (!$globalAccess && !empty($_SESSION['secure_access'])) {
    $latest = null;
    foreach ($_SESSION['secure_access'] as $access) {
        if (!is_array($access) || empty($access['record'])) {
            continue;
        }
        if (($access['record']['access_type'] ?? 'rechnung') !== 'rechnung') {
            continue;
        }
        $verifiedAt = (int)($access['verified_at'] ?? 0);
        if ($verifiedAt + 3600 <= time()) {
            continue;
        }
        if ($latest === null || $verifiedAt > $latest['verified_at']) {
            $latest = [
                'email' => $access['email'] ?? '',
                'record' => $access['record'],
                'verified_at' => $verifiedAt,
                'method' => $access['record']['twofa_method'] ?? null,
                'expires' => $verifiedAt + 3600,
            ];
        }
    }
    if ($latest !== null) {
        $globalAccess = $latest;
        $_SESSION['secure_access_global'] = $latest;
    }
}

if (is_array($globalAccess) && !empty($globalAccess['record']) && ($globalAccess['method'] ?? '') === 'totp' && (($globalAccess['record']['access_type'] ?? 'rechnung') === 'rechnung')) {
    $role = trim((string)($globalAccess['record']['role'] ?? ''));
    if (in_array($role, $config['roles'], true)) {
        $_SESSION[$sessionFlag] = true;
        $_SESSION['secure_access'][$secure_area] = [
            'email' => $globalAccess['email'] ?? '',
            'record' => $globalAccess['record'],
            'verified_at' => $globalAccess['verified_at'] ?? time(),
        ];
        return;
    }
}
if (!empty($_SESSION[$sessionFlag]) && empty($_SESSION['secure_access'][$secure_area]['record'])) {
    unset($_SESSION[$sessionFlag], $_SESSION['secure_access'][$secure_area]);
}

$secureMessage = '';
$secureError = '';
$postedEmail = '';
$codeInput = '';
$action = 'verify';
$resolvedMethod = null;
$resolvedRecord = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['secure_area'] ?? '') === $secure_area) {
    $postedEmail = trim((string)($_POST['secure_email'] ?? ''));
    $codeInput = trim((string)($_POST['secure_code'] ?? ''));
    $action = $_POST['action'] ?? 'verify';

    if (!filter_var($postedEmail, FILTER_VALIDATE_EMAIL)) {
        $secureError = 'Bitte geben Sie eine gültige E-Mail-Adresse ein.';
    } else {
        try {
            $stmt = $pdo->prepare('SELECT * FROM invoice_access_emails WHERE email = :email AND is_active = 1 AND access_type = :type LIMIT 1');
            $stmt->execute(['email' => $postedEmail, 'type' => 'rechnung']);
            $resolvedRecord = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (PDOException $e) {
            $resolvedRecord = null;
        }

        if (!$resolvedRecord) {
            $secureError = 'Kein Zugriff für diese E-Mail-Adresse.';
        } else {
            $resolvedRecord['role'] = trim((string)($resolvedRecord['role'] ?? ''));
            if (($resolvedRecord['access_type'] ?? 'rechnung') !== 'rechnung') {
                $secureError = 'Kein Zugriff für diese E-Mail-Adresse.';
            } elseif (!in_array($resolvedRecord['role'], $config['roles'], true)) {
                $secureError = 'Kein Zugriff für diese E-Mail-Adresse.';
            } else {
                $normalizedMethod = strtolower((string)($resolvedRecord['twofa_method'] ?? ''));
                if ($normalizedMethod === 'totp' && empty($resolvedRecord['twofa_secret'])) {
                    $normalizedMethod = 'email';
                }
                if ($normalizedMethod !== 'totp') {
                    $normalizedMethod = 'email';
                }
                $resolvedMethod = $normalizedMethod;
                $resolvedRecord['twofa_method'] = $resolvedMethod;

                if ($action === 'send_code') {
                    if ($resolvedMethod === 'email') {
                        if (function_exists('sendSecurityCode') && sendSecurityCode($pdo, $postedEmail, $secure_area)) {
                            if (!isset($_SESSION['pending_code'][$secure_area]) || !is_array($_SESSION['pending_code'][$secure_area])) {
                                $_SESSION['pending_code'][$secure_area] = [];
                            }
                            $_SESSION['pending_code'][$secure_area]['email'] = $postedEmail;
                            $_SESSION['pending_code'][$secure_area]['method'] = 'email';
                            $_SESSION['pending_code'][$secure_area]['record'] = $resolvedRecord;
                            $_SESSION['pending_code'][$secure_area]['expires'] = time() + 300;
                            $_SESSION['pending_code'][$secure_area]['attempts'] = 0;
                            $secureMessage = 'Ein Sicherheitscode wurde an Ihre E-Mail-Adresse gesendet.';
                        } else {
                            unset($_SESSION['pending_code'][$secure_area]);
                            $secureError = 'Der Sicherheitscode konnte nicht gesendet werden.';
                        }
                    } else {
                        $currentAttempts = 0;
                        if (!empty($_SESSION['pending_code'][$secure_area]) && is_array($_SESSION['pending_code'][$secure_area]) && ($_SESSION['pending_code'][$secure_area]['method'] ?? '') === 'totp') {
                            $currentAttempts = (int)($_SESSION['pending_code'][$secure_area]['attempts'] ?? 0);
                        }
                        $_SESSION['pending_code'][$secure_area] = [
                            'method' => 'totp',
                            'email' => $postedEmail,
                            'attempts' => $currentAttempts,
                            'record' => $resolvedRecord,
                        ];
                        $secureMessage = 'Bitte öffnen Sie Ihre Authenticator-App und geben Sie den aktuellen Code ein.';
                    }
                } elseif ($action === 'verify') {
                    if ($resolvedMethod === 'totp') {
                        if (!isset($_SESSION['pending_code'][$secure_area]) || !is_array($_SESSION['pending_code'][$secure_area])) {
                            $_SESSION['pending_code'][$secure_area] = [];
                        }
                        $pending =& $_SESSION['pending_code'][$secure_area];
                        if (!is_array($pending) || strcasecmp((string)($pending['email'] ?? ''), $postedEmail) !== 0 || ($pending['method'] ?? '') !== 'totp') {
                            $pending = [
                                'method' => 'totp',
                                'email' => $postedEmail,
                                'attempts' => 0,
                                'record' => $resolvedRecord,
                            ];
                        } else {
                            $pending['record'] = $resolvedRecord;
                        }
                        $pending['email'] = $postedEmail;
                        $pending['method'] = 'totp';

                        if (($pending['attempts'] ?? 0) >= 3) {
                            $secureError = 'Zugriff vorübergehend gesperrt.';
                        } else {
                            $codeNormalized = preg_replace('/\s+/', '', $codeInput);
                            if ($codeNormalized === '') {
                                $secureError = 'Bitte geben Sie den Sicherheitscode ein.';
                            } elseif (!ctype_digit($codeNormalized)) {
                                $secureError = 'Ungültiger Code.';
                                $pending['attempts'] = ($pending['attempts'] ?? 0) + 1;
                            } else {
                                $secret = $resolvedRecord['twofa_secret'] ?? '';
                                if ($secret !== '' && totpVerify($secret, $codeNormalized)) {
                                    $verifiedAt = time();
                                    $_SESSION[$sessionFlag] = true;
                                    $_SESSION['secure_access'][$secure_area] = [
                                        'email' => $postedEmail,
                                        'record' => $resolvedRecord,
                                        'verified_at' => $verifiedAt,
                                    ];
                                    $_SESSION['email'] = $postedEmail;
                                    $_SESSION['benutzer_email'] = $postedEmail;
                                    if (!empty($resolvedRecord['kunde_id'])) {
                                        $_SESSION['kunde_id'] = (int) $resolvedRecord['kunde_id'];
                                    }

                                    $_SESSION['invoice_access'] = [
                                        'kunde_id' => (int)($resolvedRecord['kunde_id'] ?? 0),
                                        'email' => $postedEmail,
                                        'user_id' => (int)($resolvedRecord['id'] ?? 0),
                                        'role' => $resolvedRecord['role'],
                                        'access_type' => $resolvedRecord['access_type'] ?? 'rechnung',
                                        'expires' => $verifiedAt + 3600,
                                        'requires_2fa' => true,
                                        '2fa_ok' => true,
                                        'twofa_method' => 'totp',
                                    ];

                                    $_SESSION['secure_access_global'] = [
                                        'email' => $postedEmail,
                                        'record' => $resolvedRecord,
                                        'verified_at' => $verifiedAt,
                                        'method' => 'totp',
                                        'expires' => $verifiedAt + 3600,
                                    ];

                                    unset($_SESSION['pending_code'][$secure_area]);
                                    try {
                                        if (!empty($resolvedRecord['id'])) {
                                            $update = $pdo->prepare('UPDATE invoice_access_emails SET twofa_last_used_at = NOW() WHERE id = :id');
                                            $update->execute(['id' => $resolvedRecord['id']]);
                                        }
                                    } catch (PDOException $e) {
                                        // ignore
                                    }
                                    return;
                                }

                                $pending['attempts'] = ($pending['attempts'] ?? 0) + 1;
                                if ($pending['attempts'] >= 3) {
                                    $secureError = 'Zugriff vorübergehend gesperrt.';
                                } else {
                                    $secureError = 'Ungültiger Code.';
                                }
                            }
                        }
                    } else {
                        $pending = $_SESSION['pending_code'][$secure_area] ?? null;
                        if (!$pending || ($pending['expires'] ?? 0) < time()) {
                            unset($_SESSION['pending_code'][$secure_area]);
                            $secureError = 'Code ungültig oder abgelaufen.';
                        } elseif (strcasecmp($postedEmail, (string)($pending['email'] ?? '')) !== 0) {
                            $secureError = 'Code ungültig oder abgelaufen.';
                        } elseif (($pending['attempts'] ?? 0) >= 3) {
                            $secureError = 'Zugriff vorübergehend gesperrt.';
                        } elseif (!isset($pending['code'])) {
                            $secureError = 'Code ungültig oder abgelaufen.';
                        } else {
                            $codeNormalized = preg_replace('/\s+/', '', $codeInput);
                            if ($codeNormalized === '') {
                                $secureError = 'Bitte geben Sie den Sicherheitscode ein.';
                            } elseif (!ctype_digit($codeNormalized)) {
                                $_SESSION['pending_code'][$secure_area]['attempts'] = ($pending['attempts'] ?? 0) + 1;
                                $secureError = 'Ungültiger Code.';
                            } elseif (!hash_equals((string)$pending['code'], $codeNormalized)) {
                                $_SESSION['pending_code'][$secure_area]['attempts'] = ($pending['attempts'] ?? 0) + 1;
                                if ($_SESSION['pending_code'][$secure_area]['attempts'] >= 3) {
                                    $secureError = 'Zugriff vorübergehend gesperrt.';
                                } else {
                                    $secureError = 'Ungültiger Code.';
                                }
                            } else {
                                $verifiedAt = time();
                                $_SESSION[$sessionFlag] = true;
                                $_SESSION['secure_access'][$secure_area] = [
                                    'email' => $postedEmail,
                                    'record' => $resolvedRecord,
                                    'verified_at' => $verifiedAt,
                                ];
                                $_SESSION['email'] = $postedEmail;
                                $_SESSION['benutzer_email'] = $postedEmail;
                                if (!empty($resolvedRecord['kunde_id'])) {
                                    $_SESSION['kunde_id'] = (int) $resolvedRecord['kunde_id'];
                                }
                                $_SESSION['invoice_access'] = [
                                    'kunde_id' => (int)($resolvedRecord['kunde_id'] ?? 0),
                                    'email' => $postedEmail,
                                    'user_id' => (int)($resolvedRecord['id'] ?? 0),
                                    'role' => $resolvedRecord['role'],
                                    'access_type' => $resolvedRecord['access_type'] ?? 'rechnung',
                                    'expires' => $verifiedAt + 3600,
                                    'requires_2fa' => false,
                                    '2fa_ok' => true,
                                    'twofa_method' => 'email',
                                ];
                                $_SESSION['secure_access_global'] = [
                                    'email' => $postedEmail,
                                    'record' => $resolvedRecord,
                                    'verified_at' => $verifiedAt,
                                    'method' => 'email',
                                    'expires' => $verifiedAt + 3600,
                                ];
                                unset($_SESSION['pending_code'][$secure_area]);
                                try {
                                    if (!empty($resolvedRecord['id'])) {
                                        $update = $pdo->prepare('UPDATE invoice_access_emails SET twofa_last_used_at = NOW() WHERE id = :id');
                                        $update->execute(['id' => $resolvedRecord['id']]);
                                    }
                                } catch (PDOException $e) {
                                    // ignore
                                }
                                return;
                            }
                        }
                    }
                }
            }
        }
    }
}

$pending = $_SESSION['pending_code'][$secure_area] ?? null;
$locked = isset($pending['attempts']) && $pending['attempts'] >= 3;
$prefillEmail = $postedEmail !== '' ? $postedEmail : ($pending['email'] ?? '');
$activeMethod = $resolvedMethod ?? null;
if (!$activeMethod && is_array($pending)) {
    $activeMethod = $pending['method'] ?? null;
}
if (!$activeMethod && is_array($globalAccess)) {
    $activeMethod = $globalAccess['method'] ?? null;
}
$showEmailSendButton = !$locked && $activeMethod !== 'totp';

if ($locked && $secureError === '') {
    $secureError = 'Zugriff vorübergehend gesperrt.';
}

$secure_check_layout = $secure_check_layout ?? null;
$usePortalLayout = false;
$portalLayoutStart = null;
$portalLayoutEnd = null;
$portalRenderNav = null;

if ($secure_check_layout === 'customer_portal' && function_exists('customer_portal_layout_start')) {
    $usePortalLayout = true;
    $portalLayoutStart = 'customer_portal_layout_start';
    $portalLayoutEnd = 'customer_portal_layout_end';
    $portalRenderNav = function_exists('customer_portal_render_nav') ? 'customer_portal_render_nav' : null;
}

$secureCheckMarkup = function () use (
    $config,
    $secure_area,
    $secureMessage,
    $secureError,
    $prefillEmail,
    $codeInput,
    $locked,
    $showEmailSendButton
) {
    ob_start();
    ?>
    <section class="secure-check">
        <div class="secure-check__panel">
            <h1 class="secure-check__title"><?= htmlspecialchars($config['title'], ENT_QUOTES, 'UTF-8') ?></h1>
            <p class="secure-check__intro"><?= htmlspecialchars($config['intro'] ?? 'Bitte bestätigen Sie Ihren Zugang mit Ihrer E-Mail-Adresse und dem aktuellen Sicherheitscode.', ENT_QUOTES, 'UTF-8') ?></p>
            <?php if ($secureMessage): ?>
                <div class="secure-check__message secure-check__message--success"><?= htmlspecialchars($secureMessage, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>
            <?php if ($secureError): ?>
                <div class="secure-check__message secure-check__message--error"><?= htmlspecialchars($secureError, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>
            <form method="post" class="secure-form">
                <input type="hidden" name="secure_area" value="<?= htmlspecialchars($secure_area, ENT_QUOTES, 'UTF-8') ?>">
                <label for="secure-email" class="secure-check__label"><span class="secure-check__required">*</span>E-Mail-Adresse</label>
                <input type="email" id="secure-email" name="secure_email" value="<?= htmlspecialchars($prefillEmail, ENT_QUOTES, 'UTF-8') ?>" required <?= $locked ? 'disabled' : '' ?>>
                <label for="secure-code" class="secure-check__label">Sicherheitscode</label>
                <input type="text" id="secure-code" name="secure_code" value="<?= htmlspecialchars($locked ? '' : $codeInput, ENT_QUOTES, 'UTF-8') ?>" maxlength="12" <?= $locked ? 'disabled' : '' ?>>
                <div class="secure-form__actions">
                    <?php if ($showEmailSendButton): ?>
                        <button type="submit" name="action" value="send_code" <?= $locked ? 'disabled' : '' ?>>
                            <span class="material-symbols-outlined" aria-hidden="true">mail</span>
                            Code an E-Mail senden
                        </button>
                    <?php endif; ?>
                    <button type="submit" name="action" value="verify" <?= $locked ? 'disabled' : '' ?>>
                        <span class="material-symbols-outlined" aria-hidden="true">verified_user</span>
                        Verifizieren
                    </button>
                </div>
                <p class="secure-check__hint">Der Code ist 5 Minuten gültig. Nach drei Fehlversuchen wird der Zugriff vorübergehend gesperrt.</p>
            </form>
            <div class="secure-check__footer">
                <a href="/login.php" class="secure-check__back-link">
                    <span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>
                    Zurück zum Kundenportal
                </a>
            </div>
        </div>
    </section>
    <?php
    return ob_get_clean();
};

$secureContent = $secureCheckMarkup();

if ($usePortalLayout) {
    $defaultPortalStyles = <<<'HTML'
        <style>
            .secure-check {
                display: flex;
                justify-content: center;
                margin: 32px auto;
            }

            .secure-check__panel {
                width: min(540px, 100%);
                background: rgba(15, 23, 42, 0.82);
                border-radius: 20px;
                border: 1px solid rgba(148, 163, 184, 0.22);
                padding: 32px;
                display: grid;
                gap: 20px;
            }

            .secure-check__title {
                margin: 0;
                font-size: 1.6rem;
                font-weight: 500;
                color: #f8fafc;
            }

            .secure-check__intro {
                margin: 0;
                color: rgba(148, 163, 184, 0.85);
            }

            .secure-check__message {
                padding: 12px 16px;
                border-radius: 12px;
                font-size: 0.95rem;
            }

            .secure-check__message--success {
                background: rgba(34, 197, 94, 0.16);
                color: #bbf7d0;
                border: 1px solid rgba(34, 197, 94, 0.35);
            }

            .secure-check__message--error {
                background: rgba(248, 113, 113, 0.16);
                color: #fecaca;
                border: 1px solid rgba(248, 113, 113, 0.32);
            }

            .secure-form {
                display: grid;
                gap: 16px;
            }

            .secure-check__label {
                font-size: 0.82rem;
                letter-spacing: 0.08em;
                text-transform: uppercase;
                color: rgba(148, 163, 184, 0.75);
            }

            .secure-check__required {
                color: #38bdf8;
                margin-right: 6px;
            }

            .secure-form input {
                width: 100%;
                padding: 12px 14px;
                border-radius: 12px;
                border: 1px solid rgba(148, 163, 184, 0.22);
                background: rgba(15, 23, 42, 0.55);
                color: #e2e8f0;
            }

            .secure-form input:focus {
                border-color: rgba(56, 189, 248, 0.65);
                outline: none;
            }

            .secure-form__actions {
                display: flex;
                gap: 12px;
                flex-wrap: wrap;
            }

            .secure-form__actions button {
                display: inline-flex;
                align-items: center;
                gap: 10px;
                padding: 10px 18px;
                border-radius: 14px;
                border: 1px solid rgba(148, 163, 184, 0.24);
                background: rgba(15, 23, 42, 0.6);
                color: rgba(226, 232, 240, 0.85);
                font-weight: 600;
                cursor: pointer;
                transition: background 0.2s ease, color 0.2s ease, transform 0.2s ease;
            }

            .secure-form__actions button:hover:not(:disabled) {
                background: rgba(56, 189, 248, 0.12);
                color: #f8fafc;
                transform: translateY(-1px);
            }

            .secure-form__actions button:disabled {
                opacity: 0.5;
                cursor: not-allowed;
            }

            .secure-check__hint {
                margin: 0;
                color: rgba(148, 163, 184, 0.75);
                font-size: 0.9rem;
            }

            .secure-check__back-link {
                display: inline-flex;
                align-items: center;
                gap: 8px;
                color: rgba(148, 163, 184, 0.85);
                text-decoration: none;
                font-weight: 500;
            }

            .secure-check__back-link:hover {
                color: #f8fafc;
            }

            @media (max-width: 600px) {
                .secure-check__panel {
                    padding: 26px;
                }
            }
        </style>
    HTML;

    $portalPageTitle = $secure_check_page_title ?? ($config['title'] . ' – helsystem');
    $portalSubtitle = $secure_check_brand_subtitle ?? 'Kundenportal';
    $portalBodyClass = $secure_check_body_class ?? 'secure-check-page';
    $portalIcon = $secure_check_brand_icon ?? 'shield';
    $portalExtraHead = ($secure_check_extra_head ?? '') . $defaultPortalStyles;

    $portalLayoutStart(
        $portalPageTitle,
        $portalSubtitle,
        $secure_check_nav_actions ?? [],
        $portalExtraHead,
        $portalBodyClass,
        $portalIcon
    );

    if (!empty($secure_check_render_nav) && $portalRenderNav) {
        $portalRenderNav();
    }

    echo $secureContent;
    $portalLayoutEnd();
    exit;
}

echo $secureContent;
require_once __DIR__ . '/footer.php';
exit;
