<?php
session_start();

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/../ts/admin/inc/portal_layout.php';

$messages = [];

if (!empty($_SESSION['mail_flash']) && is_array($_SESSION['mail_flash'])) {
    $messages = array_merge($messages, $_SESSION['mail_flash']);
    unset($_SESSION['mail_flash']);
}

try {
    require_once __DIR__ . '/../login/credentials.php';

    $pdo = new PDO(
        'mysql:host=' . CRED_DB_HOST . ';dbname=' . CRED_DB_NAME . ';charset=utf8mb4',
        CRED_DB_USER,
        CRED_DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
} catch (Throwable $e) {
    http_response_code(500);
    echo 'Verbindungsfehler zur Datenbank: ' . htmlspecialchars($e->getMessage());
    exit;
}

const MAX_FAILED_ATTEMPTS = 5;
const LOCK_TIME_MINUTES = 15;
const LOGIN_CODE_TTL = 300; // 5 Minuten

if (!function_exists('hash_equals')) {
    function hash_equals($knownString, $userString)
    {
        if (!is_string($knownString) || !is_string($userString)) {
            return false;
        }

        if (strlen($knownString) !== strlen($userString)) {
            return false;
        }

        $res = $knownString ^ $userString;
        $ret = 0;
        for ($i = strlen($res) - 1; $i >= 0; $i--) {
            $ret |= ord($res[$i]);
        }

        return $ret === 0;
    }
}

function send_login_code(string $email, string $username, string $code): bool
{
    if ($email === '') {
        return false;
    }

    $subject = 'Ihr Anmeldecode für den Mail-Admin';
    $body = "Hallo {$username},\n\n"
        . "Ihr Sicherheitscode für den Login lautet: {$code}.\n"
        . "Der Code ist fünf Minuten gültig.\n\n"
        . "Viele Grüße\nhelsystem IT Support";

    $headers = "From: helsystem Mail-Admin <no-reply@mail.helsystem.de>\r\n";
    $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";

    return @mail($email, $subject, $body, $headers);
}

function send_delete_code(string $email, string $username, string $mailbox, string $code): bool
{
    if ($email === '') {
        return false;
    }

    $subject = 'Bestätigung der Postfach-Löschung';
    $body = "Hallo {$username},\n\n"
        . "Sie haben die Löschung des Postfachs {$mailbox} angefordert.\n"
        . "Ihr Sicherheitscode lautet: {$code}.\n"
        . "Der Code ist fünf Minuten gültig.\n\n"
        . "Falls Sie diese Aktion nicht ausgelöst haben, ignorieren Sie diese Nachricht bitte.\n\n"
        . "Viele Grüße\nhelsystem IT Support";

    $headers = "From: helsystem Mail-Admin <no-reply@mail.helsystem.de>\r\n";
    $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";

    return @mail($email, $subject, $body, $headers);
}

function mask_email(string $email): string
{
    if (!str_contains($email, '@')) {
        return $email;
    }

    [$local, $domain] = explode('@', $email, 2);
    $localLength = strlen($local);

    if ($localLength <= 2) {
        $maskedLocal = substr($local, 0, 1) . '*';
    } else {
        $maskedLocal = substr($local, 0, 1)
            . str_repeat('*', max(1, $localLength - 2))
            . substr($local, -1);
    }

    return $maskedLocal . '@' . $domain;
}

function register_failed_login(PDO $pdo, int $adminId, int $currentAttempts): void
{
    $currentAttempts++;
    $lockUntil = null;

    if ($currentAttempts >= MAX_FAILED_ATTEMPTS) {
        $lockUntil = (new DateTime(sprintf('+%d minutes', LOCK_TIME_MINUTES)))->format('Y-m-d H:i:s');
    }

    $stmt = $pdo->prepare('UPDATE mail_admin SET failed_attempts = ?, locked_until = ? WHERE id = ?');
    $stmt->execute([$currentAttempts, $lockUntil, $adminId]);
}

function reset_login_state(PDO $pdo, int $adminId): void
{
    $stmt = $pdo->prepare('UPDATE mail_admin SET failed_attempts = 0, locked_until = NULL, last_login = NOW() WHERE id = ?');
    $stmt->execute([$adminId]);
}

function fetch_admin(PDO $pdo, int $adminId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM mail_admin WHERE id = ? LIMIT 1');
    $stmt->execute([$adminId]);
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);

    return $admin ?: null;
}

function fetch_admin_by_username(PDO $pdo, string $username): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM mail_admin WHERE username = ? LIMIT 1');
    $stmt->execute([$username]);
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);

    return $admin ?: null;
}

function log_mail_action(PDO $pdo, int $adminId, string $action, string $details): void
{
    try {
        $stmt = $pdo->prepare('INSERT INTO mail_logs (firma_id, aktion, details) VALUES (?, ?, ?)');
        $stmt->execute([$adminId, $action, $details]);
    } catch (Throwable $e) {
        error_log('Mail-Log Fehler: ' . $e->getMessage());
    }
}

if (isset($_GET['logout'])) {
    session_unset();
    session_destroy();
    header('Location: /mail/index.php');
    exit;
}

if (empty($_SESSION['mail_login_csrf'])) {
    $_SESSION['mail_login_csrf'] = bin2hex(random_bytes(16));
}

$pendingChallenge = $_SESSION['pending_2fa'] ?? null;
if (is_array($pendingChallenge) && (($pendingChallenge['expires'] ?? 0) < time())) {
    unset($_SESSION['pending_2fa']);
    $pendingChallenge = null;
}

$currentAdmin = null;

if (isset($_SESSION['mail_admin_id'])) {
    $currentAdmin = fetch_admin($pdo, (int)$_SESSION['mail_admin_id']);

    if (!$currentAdmin || (int)$currentAdmin['is_active'] !== 1) {
        session_unset();
        session_destroy();
        $currentAdmin = null;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'login') {
    if (!isset($_POST['csrf']) || !hash_equals($_SESSION['mail_login_csrf'], (string)$_POST['csrf'])) {
        $messages[] = ['status' => 'error', 'message' => 'Sicherheits-Token ungültig. Bitte versuchen Sie es erneut.'];
    } else {
        $username = trim((string)($_POST['username'] ?? ''));
        $password = (string)($_POST['password'] ?? '');

        if ($username === '' || $password === '') {
            $messages[] = ['status' => 'error', 'message' => 'Bitte Benutzername und Passwort eingeben.'];
        } else {
            $admin = fetch_admin_by_username($pdo, $username);

            if (!$admin) {
                $messages[] = ['status' => 'error', 'message' => 'Anmeldung fehlgeschlagen.'];
            } else {
                $adminId = (int)$admin['id'];

                if ((int)$admin['is_active'] !== 1) {
                    $messages[] = ['status' => 'error', 'message' => 'Ihr Zugang ist deaktiviert. Bitte wenden Sie sich an den Support.'];
                } elseif (!empty($admin['locked_until']) && strtotime($admin['locked_until']) > time()) {
                    $messages[] = ['status' => 'error', 'message' => 'Ihr Zugang ist vorübergehend gesperrt. Bitte versuchen Sie es später erneut.'];
                } elseif (!password_verify($password, $admin['password_hash'])) {
                    register_failed_login($pdo, $adminId, (int)$admin['failed_attempts']);
                    $messages[] = ['status' => 'error', 'message' => 'Anmeldung fehlgeschlagen.'];
                } else {
                    try {
                        $loginCode = (string)random_int(100000, 999999);
                    } catch (Throwable $e) {
                        $loginCode = str_pad((string)mt_rand(0, 999999), 6, '0', STR_PAD_LEFT);
                    }

                    $pendingData = [
                        'admin_id'  => $adminId,
                        'username'  => $admin['username'],
                        'email'     => $admin['email'],
                        'code_hash' => password_hash($loginCode, PASSWORD_DEFAULT),
                        'expires'   => time() + LOGIN_CODE_TTL,
                        'attempts'  => 0,
                    ];

                    if (!send_login_code((string)$admin['email'], (string)$admin['username'], $loginCode)) {
                        $messages[] = ['status' => 'error', 'message' => 'Der Sicherheitscode konnte nicht versendet werden. Bitte wenden Sie sich an den Support.'];
                    } else {
                        $_SESSION['pending_2fa'] = $pendingData;
                        $pendingChallenge = $pendingData;

                        $messages[] = ['status' => 'success', 'message' => 'Ein Sicherheitscode wurde an ' . mask_email((string)$admin['email']) . ' gesendet.'];
                        $messages[] = ['status' => 'info', 'message' => 'Bitte geben Sie den sechsstelligen Code ein, um den Login abzuschließen.'];
                    }
                }
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'verify_login_code') {
    if (!isset($_POST['csrf']) || !hash_equals($_SESSION['mail_login_csrf'], (string)$_POST['csrf'])) {
        $messages[] = ['status' => 'error', 'message' => 'Sicherheits-Token ungültig. Bitte versuchen Sie es erneut.'];
    } else {
        $pending = $_SESSION['pending_2fa'] ?? null;

        if (!is_array($pending) || empty($pending['admin_id'])) {
            $messages[] = ['status' => 'error', 'message' => 'Die Sitzung ist nicht mehr gültig. Bitte melden Sie sich erneut an.'];
        } else {
            $codeDigits = $_POST['code'] ?? [];

            if (!is_array($codeDigits)) {
                $codeDigits = [$codeDigits];
            }

            $codeInput = preg_replace('/\D+/', '', implode('', $codeDigits));

            if (strlen($codeInput) !== 6) {
                $messages[] = ['status' => 'error', 'message' => 'Bitte geben Sie den vollständigen sechsstelligen Code ein.'];
            } else {
                $adminId = (int)$pending['admin_id'];
                $admin = fetch_admin($pdo, $adminId);

                if (!$admin) {
                    unset($_SESSION['pending_2fa']);
                    $pendingChallenge = null;
                    $messages[] = ['status' => 'error', 'message' => 'Der Zugang ist nicht mehr verfügbar. Bitte wenden Sie sich an den Support.'];
                } elseif ((int)$admin['is_active'] !== 1) {
                    unset($_SESSION['pending_2fa']);
                    $pendingChallenge = null;
                    $messages[] = ['status' => 'error', 'message' => 'Ihr Zugang ist deaktiviert. Bitte wenden Sie sich an den Support.'];
                } elseif (!empty($admin['locked_until']) && strtotime($admin['locked_until']) > time()) {
                    unset($_SESSION['pending_2fa']);
                    $pendingChallenge = null;
                    $messages[] = ['status' => 'error', 'message' => 'Ihr Zugang ist vorübergehend gesperrt. Bitte versuchen Sie es später erneut.'];
                } elseif (($pending['expires'] ?? 0) < time()) {
                    unset($_SESSION['pending_2fa']);
                    $pendingChallenge = null;
                    $messages[] = ['status' => 'error', 'message' => 'Der Sicherheitscode ist abgelaufen. Bitte melden Sie sich erneut an.'];
                } elseif (!password_verify($codeInput, (string)$pending['code_hash'])) {
                    register_failed_login($pdo, $adminId, (int)$admin['failed_attempts']);
                    $admin = fetch_admin($pdo, $adminId);

                    $attempts = (int)($pending['attempts'] ?? 0) + 1;

                    if ($admin && !empty($admin['locked_until']) && strtotime($admin['locked_until']) > time()) {
                        unset($_SESSION['pending_2fa']);
                        $pendingChallenge = null;
                        $messages[] = ['status' => 'error', 'message' => 'Ihr Zugang ist vorübergehend gesperrt. Bitte versuchen Sie es später erneut.'];
                    } elseif ($attempts >= MAX_FAILED_ATTEMPTS) {
                        unset($_SESSION['pending_2fa']);
                        $pendingChallenge = null;
                        $messages[] = ['status' => 'error', 'message' => 'Zu viele ungültige Eingaben. Bitte melden Sie sich erneut an.'];
                    } else {
                        $_SESSION['pending_2fa']['attempts'] = $attempts;
                        $pendingChallenge = $_SESSION['pending_2fa'];
                        $messages[] = ['status' => 'error', 'message' => 'Der eingegebene Sicherheitscode ist ungültig.'];
                    }
                } else {
                    reset_login_state($pdo, $adminId);
                    $_SESSION['mail_admin_id'] = $adminId;
                    $_SESSION['mail_admin_username'] = $admin['username'];
                    $_SESSION['mail_admin_domains'] = $admin['domains'];
                    $_SESSION['mail_admin_email'] = $admin['email'];

                    unset($_SESSION['pending_2fa']);
                    $pendingChallenge = null;
                    $currentAdmin = fetch_admin($pdo, $adminId);

                    $_SESSION['mail_flash'] = isset($_SESSION['mail_flash']) && is_array($_SESSION['mail_flash'])
                        ? $_SESSION['mail_flash']
                        : [];
                    $_SESSION['mail_flash'][] = ['status' => 'success', 'message' => 'Anmeldung erfolgreich.'];

                    header('Location: /mail/index.php');
                    exit;
                }
            }
        }
    }
}

if (!$currentAdmin) {
    $showCodeForm = is_array($pendingChallenge) && !empty($pendingChallenge['admin_id']);
    $maskedEmail = $showCodeForm ? mask_email((string)($pendingChallenge['email'] ?? '')) : '';

    portal_auth_layout_start(
        'Mail Admin – Anmeldung',
        'Mail Admin',
        $showCodeForm
            ? 'Sicherheitscode an ' . $maskedEmail . ' gesendet. Bitte geben Sie den Code unten ein.'
            : 'Bitte melden Sie sich mit Ihren Zugangsdaten an.',
        '',
        'mail-admin-auth',
        'Mail-Portal',
        'mail'
    );

    foreach ($messages as $message) {
        echo '<div class="admin-alert admin-alert--' . htmlspecialchars((string)($message['status'] ?? 'info'), ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars((string)($message['message'] ?? ''), ENT_QUOTES, 'UTF-8') . '</div>';
    }

    echo '<div class="portal-auth-shell">';

    if ($showCodeForm) {
        ?>
        <form method="post" class="portal-auth-form portal-auth-form--otp" autocomplete="off">
            <input type="hidden" name="action" value="verify_login_code">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['mail_login_csrf'] ?? '') ?>">

            <p class="portal-auth-hint">Der Code wurde an <?= htmlspecialchars($maskedEmail) ?> geschickt und ist fünf Minuten gültig.</p>

            <div class="portal-auth-code-inputs">
                <?php for ($i = 0; $i < 6; $i++): ?>
                    <input type="text"
                           name="code[]"
                           class="portal-auth-code-input"
                           inputmode="numeric"
                           pattern="[0-9]"
                           maxlength="1"
                           autocomplete="one-time-code"
                           required>
                <?php endfor; ?>
            </div>

            <button type="submit" class="btn-primary"><?= icon_svg('login') ?><span>Anmeldung abschließen</span></button>
        </form>
        <script>
        document.addEventListener('DOMContentLoaded', function () {
            const inputs = Array.from(document.querySelectorAll('.portal-auth-code-input'));

            if (!inputs.length) {
                return;
            }

            inputs.forEach(function (input, index) {
                input.addEventListener('input', function () {
                    const value = this.value.replace(/\D/g, '');
                    this.value = value.slice(0, 1);

                    if (this.value && index < inputs.length - 1) {
                        inputs[index + 1].focus();
                    }

                    if (inputs.every(function (field) { return field.value.length === 1; })) {
                        this.form.submit();
                    }
                });

                input.addEventListener('keydown', function (event) {
                    if (event.key === 'Backspace' && !this.value && index > 0) {
                        inputs[index - 1].focus();
                    }
                });
            });

            inputs[0].focus();
        });
        </script>
        <?php
    } else {
        ?>
        <form method="post" class="portal-auth-form">
            <input type="hidden" name="action" value="login">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['mail_login_csrf'] ?? '') ?>">

            <label>
                <span>Benutzername</span>
                <input type="text" name="username" autocomplete="username" required>
            </label>

            <label>
                <span>Passwort</span>
                <input type="password" name="password" autocomplete="current-password" required>
            </label>

            <button type="submit" class="btn-primary"><?= icon_svg('login') ?><span>Anmelden</span></button>
        </form>
        <?php
    }

    echo '</div>';
    portal_auth_layout_end();
    exit;
}

$allowedDomains = array_values(array_filter(array_map('trim', explode(',', (string)($currentAdmin['domains'] ?? '')))));
$domainLookup = array_flip(array_map('strtolower', $allowedDomains));
$primaryDomain = $allowedDomains[0] ?? '';
$hasDomainAccess = !empty($domainLookup);
$actionDisabledAttr = $hasDomainAccess ? '' : ' disabled';

if (!isset($_SESSION['mailbox_delete_challenges']) || !is_array($_SESSION['mailbox_delete_challenges'])) {
    $_SESSION['mailbox_delete_challenges'] = [];
}

$adminId = (int)$currentAdmin['id'];
$deleteChallenges = $_SESSION['mailbox_delete_challenges'][$adminId] ?? [];

foreach ($deleteChallenges as $challengeKey => $challengeData) {
    if (!is_array($challengeData) || (($challengeData['expires'] ?? 0) < time())) {
        unset($deleteChallenges[$challengeKey]);
    }
}

if ($deleteChallenges) {
    $_SESSION['mailbox_delete_challenges'][$adminId] = $deleteChallenges;
} else {
    unset($_SESSION['mailbox_delete_challenges'][$adminId]);
}

if (empty($_SESSION['mail_csrf'])) {
    $_SESSION['mail_csrf'] = bin2hex(random_bytes(16));
}
$csrfToken = $_SESSION['mail_csrf'];

function address_has_allowed_domain(string $address, array $domainLookup): bool
{
    if (empty($domainLookup)) {
        return false;
    }

    $address = strtolower($address);
    foreach ($domainLookup as $domain => $_) {
        if (str_ends_with($address, '@' . $domain) || str_ends_with($address, $domain)) {
            return true;
        }
    }

    return false;
}

if (!function_exists('str_ends_with')) {
    function str_ends_with(string $haystack, string $needle): bool
    {
        $needleLength = strlen($needle);
        if ($needleLength === 0) {
            return true;
        }

        return substr($haystack, -$needleLength) === $needle;
    }
}

if (!function_exists('str_contains')) {
    function str_contains(string $haystack, string $needle): bool
    {
        return $needle === '' || strpos($haystack, $needle) !== false;
    }
}

function split_mail_address(string $address): array
{
    $address = trim(strtolower($address));
    if ($address === '' || !str_contains($address, '@')) {
        return ['', ''];
    }

    [$local, $domain] = explode('@', $address, 2);

    return [$local, $domain];
}

function ensure_domain_allowed(string $domain, array $domainLookup): bool
{
    return isset($domainLookup[strtolower($domain)]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf']) || !hash_equals($csrfToken, (string)$_POST['csrf'])) {
        $messages[] = ['status' => 'error', 'message' => 'Sicherheits-Token ungültig. Bitte Seite neu laden.'];
    } else {
        $action = $_POST['action'] ?? '';
        $adminId = (int)$currentAdmin['id'];

        switch ($action) {
            case 'create_mailbox':
                $localPart    = strtolower(trim((string)($_POST['local_part'] ?? '')));
                $domain       = strtolower(trim((string)($_POST['domain'] ?? '')));
                $name         = trim((string)($_POST['display_name'] ?? ''));
                $password     = (string)($_POST['password'] ?? '');
                $quotaGBInput = (float)($_POST['quota_gb'] ?? 0);

                if ($localPart === '' || $domain === '' || $password === '') {
                    $messages[] = ['status' => 'error', 'message' => 'Bitte alle Pflichtfelder für das neue Postfach ausfüllen.'];
                    break;
                }

                if (str_contains($localPart, '@')) {
                    $messages[] = ['status' => 'error', 'message' => 'Bitte nur den lokalen Teil ohne @-Zeichen angeben.'];
                    break;
                }

                if (!ensure_domain_allowed($domain, $domainLookup)) {
                    $messages[] = ['status' => 'error', 'message' => 'Die Domain des Postfachs ist nicht Ihrer Verwaltung zugewiesen.'];
                    break;
                }

                if ($quotaGBInput <= 0) {
                    $messages[] = ['status' => 'error', 'message' => 'Bitte eine gültige Quota (GB) angeben.'];
                    break;
                }

                $quotaMB = parse_gb_to_mb($quotaGBInput);

                $payload = [
                    'domain'      => $domain,
                    'local_part'  => $localPart,
                    'name'        => $name,
                    'quota'       => $quotaMB,
                    'password'    => $password,
                    'password2'   => $password,
                    'active'      => 1,
                ];

                $response = mailcow_api('/api/v1/add/mailbox', $payload, 'POST');
                $messages[] = normalize_response($response, 'Postfach wurde angelegt.');

                if (($messages[array_key_last($messages)]['status'] ?? '') === 'success') {
                    $messages[] = ['status' => 'info', 'message' => 'Hinweis: Änderungen können wenige Minuten dauern.'];
                    log_mail_action($pdo, $adminId, 'Mailbox erstellt', $localPart . '@' . $domain . ' (' . format_decimal($quotaMB / 1024) . ' GB)');
                }
                break;

            case 'change_password':
                $mailbox = trim((string)($_POST['mailbox'] ?? ''));
                $newPw   = (string)($_POST['newpw'] ?? '');

                if ($mailbox === '' || $newPw === '') {
                    $messages[] = ['status' => 'error', 'message' => 'Bitte Postfach und neues Passwort ausfüllen.'];
                    break;
                }

                if (!address_has_allowed_domain($mailbox, $domainLookup)) {
                    $messages[] = ['status' => 'error', 'message' => 'Postfach gehört nicht zu Ihren verwalteten Domains.'];
                    break;
                }

                $payload = [
                    'items' => [$mailbox],
                    'attr'  => ['password' => $newPw, 'password2' => $newPw],
                ];
                $response = mailcow_api('/api/v1/edit/mailbox', $payload, 'POST');
                $messages[] = normalize_response($response, 'Passwort erfolgreich aktualisiert.');

                if (($messages[array_key_last($messages)]['status'] ?? '') === 'success') {
                    log_mail_action($pdo, $adminId, 'Passwort geändert', 'Mailbox: ' . $mailbox);
                }
                break;

            case 'update_mailbox_quota':
                $mailbox      = trim((string)($_POST['mailbox'] ?? ''));
                $quotaGBInput = (float)($_POST['quota_gb'] ?? 0);

                if ($mailbox === '' || $quotaGBInput <= 0) {
                    $messages[] = ['status' => 'error', 'message' => 'Bitte gültiges Postfach und eine Quota in GB angeben.'];
                    break;
                }

                if (!address_has_allowed_domain($mailbox, $domainLookup)) {
                    $messages[] = ['status' => 'error', 'message' => 'Postfach gehört nicht zu Ihren verwalteten Domains.'];
                    break;
                }

                $quotaMB = parse_gb_to_mb($quotaGBInput);

                $payload = [
                    'items' => [$mailbox],
                    'attr'  => ['quota' => $quotaMB],
                ];
                $response = mailcow_api('/api/v1/edit/mailbox', $payload, 'POST');
                $messages[] = normalize_response($response, 'Quota wurde aktualisiert.');

                if (($messages[array_key_last($messages)]['status'] ?? '') === 'success') {
                    log_mail_action($pdo, $adminId, 'Quota angepasst', 'Mailbox: ' . $mailbox . ' → ' . format_decimal($quotaMB / 1024) . ' GB');
                }
                break;

            case 'delete_mailbox':
                $mailbox = trim((string)($_POST['mailbox'] ?? ''));
                $mailboxKey = strtolower($mailbox);
                $deleteCodeInput = preg_replace('/\D+/', '', (string)($_POST['delete_code'] ?? ''));
                $adminEmail = (string)($currentAdmin['email'] ?? '');
                $adminUsername = (string)($currentAdmin['username'] ?? '');
                $adminChallenges = $_SESSION['mailbox_delete_challenges'][$adminId] ?? [];
                $existingChallenge = $adminChallenges[$mailboxKey] ?? null;

                if ($mailbox === '') {
                    $messages[] = ['status' => 'error', 'message' => 'Postfach konnte nicht ermittelt werden.'];
                    break;
                }

                if (!address_has_allowed_domain($mailbox, $domainLookup)) {
                    $messages[] = ['status' => 'error', 'message' => 'Postfach gehört nicht zu Ihren verwalteten Domains.'];
                    break;
                }

                if ($deleteCodeInput === '') {
                    try {
                        $deleteCode = (string)random_int(100000, 999999);
                    } catch (Throwable $e) {
                        $deleteCode = str_pad((string)mt_rand(0, 999999), 6, '0', STR_PAD_LEFT);
                    }

                    $challengeData = [
                        'code_hash' => password_hash($deleteCode, PASSWORD_DEFAULT),
                        'expires'   => time() + LOGIN_CODE_TTL,
                        'attempts'  => 0,
                        'mailbox'   => $mailbox,
                    ];

                    if (!send_delete_code($adminEmail, $adminUsername, $mailbox, $deleteCode)) {
                        $messages[] = ['status' => 'error', 'message' => 'Sicherheitscode konnte nicht gesendet werden.'];
                        break;
                    }

                    $adminChallenges[$mailboxKey] = $challengeData;
                    $_SESSION['mailbox_delete_challenges'][$adminId] = $adminChallenges;
                    $deleteChallenges = $adminChallenges;

                    $messages[] = ['status' => 'success', 'message' => 'Sicherheitscode zur Bestätigung wurde an ' . mask_email($adminEmail) . ' gesendet.'];
                    $messages[] = ['status' => 'info', 'message' => 'Bitte geben Sie den sechsstelligen Code beim Postfach ein, um die Löschung abzuschließen.'];
                    break;
                }

                if (!is_array($existingChallenge)) {
                    $messages[] = ['status' => 'error', 'message' => 'Es ist kein gültiger Sicherheitscode für dieses Postfach aktiv. Bitte fordern Sie einen neuen Code an.'];
                    unset($_SESSION['mailbox_delete_challenges'][$adminId][$mailboxKey]);
                    if (empty($_SESSION['mailbox_delete_challenges'][$adminId])) {
                        unset($_SESSION['mailbox_delete_challenges'][$adminId]);
                    }
                    $deleteChallenges = $_SESSION['mailbox_delete_challenges'][$adminId] ?? [];
                    break;
                }

                if (($existingChallenge['expires'] ?? 0) < time()) {
                    unset($_SESSION['mailbox_delete_challenges'][$adminId][$mailboxKey]);
                    if (empty($_SESSION['mailbox_delete_challenges'][$adminId])) {
                        unset($_SESSION['mailbox_delete_challenges'][$adminId]);
                    }
                    $deleteChallenges = $_SESSION['mailbox_delete_challenges'][$adminId] ?? [];
                    $messages[] = ['status' => 'error', 'message' => 'Der Sicherheitscode ist abgelaufen. Bitte fordern Sie einen neuen Code an.'];
                    break;
                }

                if (strlen($deleteCodeInput) !== 6 || !password_verify($deleteCodeInput, (string)$existingChallenge['code_hash'])) {
                    $attempts = (int)($existingChallenge['attempts'] ?? 0) + 1;

                    if ($attempts >= MAX_FAILED_ATTEMPTS) {
                        unset($_SESSION['mailbox_delete_challenges'][$adminId][$mailboxKey]);
                        if (empty($_SESSION['mailbox_delete_challenges'][$adminId])) {
                            unset($_SESSION['mailbox_delete_challenges'][$adminId]);
                        }
                        $deleteChallenges = $_SESSION['mailbox_delete_challenges'][$adminId] ?? [];
                        $messages[] = ['status' => 'error', 'message' => 'Zu viele ungültige Eingaben. Bitte fordern Sie einen neuen Sicherheitscode an.'];
                        break;
                    }

                    $_SESSION['mailbox_delete_challenges'][$adminId][$mailboxKey]['attempts'] = $attempts;
                    $deleteChallenges = $_SESSION['mailbox_delete_challenges'][$adminId];
                    $messages[] = ['status' => 'error', 'message' => 'Der eingegebene Sicherheitscode ist ungültig.'];
                    break;
                }

                unset($_SESSION['mailbox_delete_challenges'][$adminId][$mailboxKey]);
                if (empty($_SESSION['mailbox_delete_challenges'][$adminId])) {
                    unset($_SESSION['mailbox_delete_challenges'][$adminId]);
                }
                $deleteChallenges = $_SESSION['mailbox_delete_challenges'][$adminId] ?? [];

                $response = mailcow_api('/api/v1/delete/mailbox', [$mailbox], 'POST');
                $messages[] = normalize_response($response, 'Postfach wurde gelöscht.');

                if (($messages[array_key_last($messages)]['status'] ?? '') === 'success') {
                    log_mail_action($pdo, $adminId, 'Mailbox gelöscht', 'Mailbox: ' . $mailbox);
                }
                break;

            case 'set_mailbox_limits':
                $mailbox = trim((string)($_POST['mailbox'] ?? ''));
                $mailboxActive = isset($_POST['mailbox_active']) ? 1 : 0;
                $imapActive    = isset($_POST['imap_access']) ? 1 : 0;
                $smtpActive    = isset($_POST['smtp_access']) ? 1 : 0;
                $sieveActive   = isset($_POST['sieve_access']) ? 1 : 0;

                if ($mailbox === '') {
                    $messages[] = ['status' => 'error', 'message' => 'Postfach konnte nicht ermittelt werden.'];
                    break;
                }

                if (!address_has_allowed_domain($mailbox, $domainLookup)) {
                    $messages[] = ['status' => 'error', 'message' => 'Postfach gehört nicht zu Ihren verwalteten Domains.'];
                    break;
                }

                $payload = [
                    'items' => [$mailbox],
                    'attr'  => [
                        'active'       => (string)$mailboxActive,
                        'imap_access'  => (string)$imapActive,
                        'smtp_access'  => (string)$smtpActive,
                        'sieve_access' => (string)$sieveActive,
                    ],
                ];

                $response = mailcow_api('/api/v1/edit/mailbox', $payload, 'POST');
                $messages[] = normalize_response($response, 'Zugriffseinstellungen wurden gespeichert.');

                if (($messages[array_key_last($messages)]['status'] ?? '') === 'success') {
                    log_mail_action(
                        $pdo,
                        $adminId,
                        'Mailbox-Zugriff aktualisiert',
                        'Mailbox: ' . $mailbox . ' → active:' . $mailboxActive . ', IMAP:' . $imapActive . ', SMTP:' . $smtpActive . ', Exchange:' . $sieveActive
                    );
                }
                break;

            case 'set_forwarding':
                $mailbox    = trim((string)($_POST['mailbox'] ?? ''));
                $forwardRaw = trim((string)($_POST['forward_to'] ?? ''));
                $forwarding = array_values(array_filter(array_map('trim', explode(',', $forwardRaw))));

                if ($mailbox === '') {
                    $messages[] = ['status' => 'error', 'message' => 'Postfach konnte nicht ermittelt werden.'];
                    break;
                }

                if (!address_has_allowed_domain($mailbox, $domainLookup)) {
                    $messages[] = ['status' => 'error', 'message' => 'Postfach gehört nicht zu Ihren verwalteten Domains.'];
                    break;
                }

                $payload = [
                    'items' => [$mailbox],
                    'attr'  => [
                        'target_address'        => $forwarding ? implode(',', $forwarding) : '',
                        'target_address_active' => $forwarding ? 1 : 0,
                        'target_address_only'   => 0,
                    ],
                ];

                $response = mailcow_api('/api/v1/edit/mailbox', $payload, 'POST');
                $messages[] = normalize_response($response, 'Weiterleitung wurde gespeichert.');

                if (($messages[array_key_last($messages)]['status'] ?? '') === 'success') {
                    log_mail_action($pdo, $adminId, 'Weiterleitung gesetzt', 'Mailbox: ' . $mailbox . ' → ' . ($forwardRaw ?: 'keine'));
                }
                break;

            case 'add_alias':
                $alias  = trim((string)($_POST['alias'] ?? ''));
                $target = trim((string)($_POST['target'] ?? ''));

                if ($alias === '' || $target === '') {
                    $messages[] = ['status' => 'error', 'message' => 'Alias und Zieladresse dürfen nicht leer sein.'];
                    break;
                }

                if (!address_has_allowed_domain($alias, $domainLookup)) {
                    $messages[] = ['status' => 'error', 'message' => 'Alias muss zu einer Ihrer Domains gehören.'];
                    break;
                }

                $payload = [
                    'address'  => $alias,
                    'goto'     => array_values(array_filter(array_map('trim', explode(',', $target)))),
                    'active'   => 1,
                    'is_list'  => 0,
                ];
                $response = mailcow_api('/api/v1/add/alias', $payload, 'POST');
                $messages[] = normalize_response($response, 'Alias wurde angelegt.');

                if (($messages[array_key_last($messages)]['status'] ?? '') === 'success') {
                    log_mail_action($pdo, $adminId, 'Alias erstellt', 'Alias: ' . $alias . ' → ' . $target);
                }
                break;

            case 'add_mailing_list':
                $listAddress = trim((string)($_POST['list_address'] ?? ''));
                $membersRaw  = trim((string)($_POST['members'] ?? ''));
                $members     = array_values(array_filter(array_map('trim', explode(',', $membersRaw))));

                if ($listAddress === '' || empty($members)) {
                    $messages[] = ['status' => 'error', 'message' => 'Bitte Verteileradresse und mindestens ein Mitglied angeben.'];
                    break;
                }

                if (!address_has_allowed_domain($listAddress, $domainLookup)) {
                    $messages[] = ['status' => 'error', 'message' => 'Die Verteileradresse gehört nicht zu Ihren Domains.'];
                    break;
                }

                $payload = [
                    'address' => $listAddress,
                    'goto'    => $members,
                    'active'  => 1,
                    'is_list' => 1,
                    'islist'  => 1,
                ];

                $response = mailcow_api('/api/v1/add/alias', $payload, 'POST');
                $messages[] = normalize_response($response, 'Verteilerliste wurde angelegt.');

                if (($messages[array_key_last($messages)]['status'] ?? '') === 'success') {
                    log_mail_action($pdo, $adminId, 'Verteiler erstellt', $listAddress . ' (' . implode(', ', $members) . ')');
                }
                break;

            case 'delete_mailing_list':
                $listAddress = trim((string)($_POST['list_address'] ?? ''));

                if ($listAddress === '') {
                    $messages[] = ['status' => 'error', 'message' => 'Verteiler konnte nicht ermittelt werden.'];
                    break;
                }

                if (!address_has_allowed_domain($listAddress, $domainLookup)) {
                    $messages[] = ['status' => 'error', 'message' => 'Die Verteileradresse gehört nicht zu Ihren Domains.'];
                    break;
                }

                $response = mailcow_api('/api/v1/delete/alias', [$listAddress], 'POST');
                $messages[] = normalize_response($response, 'Verteilerliste wurde entfernt.');

                if (($messages[array_key_last($messages)]['status'] ?? '') === 'success') {
                    log_mail_action($pdo, $adminId, 'Verteiler gelöscht', $listAddress);
                }
                break;

            case 'delete_alias':
                $alias = trim((string)($_POST['alias'] ?? ''));

                if ($alias === '') {
                    $messages[] = ['status' => 'error', 'message' => 'Alias konnte nicht ermittelt werden.'];
                    break;
                }

                if (!address_has_allowed_domain($alias, $domainLookup)) {
                    $messages[] = ['status' => 'error', 'message' => 'Alias gehört nicht zu Ihren verwalteten Domains.'];
                    break;
                }

                $response = mailcow_api('/api/v1/delete/alias', [$alias], 'POST');
                $messages[] = normalize_response($response, 'Alias wurde entfernt.');

                if (($messages[array_key_last($messages)]['status'] ?? '') === 'success') {
                    log_mail_action($pdo, $adminId, 'Alias gelöscht', 'Alias: ' . $alias);
                }
                break;

            case 'set_vacation':
                $mailbox = trim((string)($_POST['mailbox'] ?? ''));
                $message = trim((string)($_POST['message'] ?? ''));

                if ($mailbox === '' || $message === '') {
                    $messages[] = ['status' => 'error', 'message' => 'Bitte Postfach und Nachricht für die Abwesenheit angeben.'];
                    break;
                }

                if (!address_has_allowed_domain($mailbox, $domainLookup)) {
                    $messages[] = ['status' => 'error', 'message' => 'Postfach gehört nicht zu Ihren verwalteten Domains.'];
                    break;
                }

                $payload = [
                    'items' => [$mailbox],
                    'attr'  => [
                        'kind'    => 'vacation',
                        'active'  => 1,
                        'subject' => 'Automatische Antwort',
                        'body'    => $message,
                    ],
                ];
                $response = mailcow_api('/api/v1/edit/mailbox', $payload, 'POST');
                $messages[] = normalize_response($response, 'Abwesenheitsnotiz gespeichert.');

                if (($messages[array_key_last($messages)]['status'] ?? '') === 'success') {
                    log_mail_action($pdo, $adminId, 'Abwesenheitsnotiz gesetzt', 'Mailbox: ' . $mailbox);
                }
                break;

            case 'update_domain_defaults':
                $domainName        = strtolower(trim((string)($_POST['domain'] ?? '')));
                $defaultQuotaGBInput = (float)($_POST['default_quota_gb'] ?? 0);
                $maxQuotaGBInput     = (float)($_POST['max_quota_gb'] ?? 0);
                $description       = trim((string)($_POST['description'] ?? ''));

                if ($domainName === '') {
                    $messages[] = ['status' => 'error', 'message' => 'Domain konnte nicht ermittelt werden.'];
                    break;
                }

                if (!ensure_domain_allowed($domainName, $domainLookup)) {
                    $messages[] = ['status' => 'error', 'message' => 'Sie können nur zugewiesene Domains bearbeiten.'];
                    break;
                }

                $defaultQuotaMB = $defaultQuotaGBInput > 0 ? parse_gb_to_mb($defaultQuotaGBInput) : 0;
                $maxQuotaMB     = $maxQuotaGBInput > 0 ? parse_gb_to_mb($maxQuotaGBInput) : 0;

                $payload = [
                    'items' => [$domainName],
                    'attr'  => [
                        'defquota'    => $defaultQuotaMB,
                        'maxquota'    => $maxQuotaMB,
                        'description' => $description,
                    ],
                ];

                $response = mailcow_api('/api/v1/edit/domain', $payload, 'POST');
                $messages[] = normalize_response($response, 'Domain-Einstellungen gespeichert.');

                if (($messages[array_key_last($messages)]['status'] ?? '') === 'success') {
                    log_mail_action($pdo, $adminId, 'Domain aktualisiert', $domainName);
                }
                break;

            default:
                $messages[] = ['status' => 'warning', 'message' => 'Die angeforderte Aktion ist unbekannt.'];
        }
    }
}

$mailboxesData = mailcow_api('/api/v1/get/mailbox/all');
$aliasesData   = mailcow_api('/api/v1/get/alias/all');
$domainsData   = mailcow_api('/api/v1/get/domain/all');

$mailboxes = [];
$aliases   = [];
$mailingLists = [];
$domains   = [];
$domainQuotaMB = 0.0;
$domainUsedMB  = 0.0;
$mailboxCountsByDomain = [];
$domainDnsRecords = [];

if ($hasDomainAccess && is_array($mailboxesData)) {
    foreach ($mailboxesData as $box) {
        if (!is_array($box)) {
            continue;
        }

        $domain = strtolower((string)($box['domain'] ?? ''));
        if (!empty($domainLookup) && !isset($domainLookup[$domain])) {
            continue;
        }

        $mailboxes[] = $box;

        if ($domain !== '') {
            $mailboxCountsByDomain[$domain] = ($mailboxCountsByDomain[$domain] ?? 0) + 1;
        }
    }
}

if ($hasDomainAccess && is_array($aliasesData)) {
    foreach ($aliasesData as $alias) {
        if (!is_array($alias)) {
            continue;
        }

        $address = (string)($alias['address'] ?? '');
        if ($address === '') {
            continue;
        }

        if (!address_has_allowed_domain($address, $domainLookup)) {
            continue;
        }

        if (!empty($alias['is_list'])) {
            $mailingLists[] = $alias;
        } else {
            $aliases[] = $alias;
        }
    }
}

if ($hasDomainAccess && is_array($domainsData)) {
    foreach ($domainsData as $domainRow) {
        if (!is_array($domainRow)) {
            continue;
        }

        $domainName = strtolower((string)($domainRow['domain_name'] ?? ''));
        if (!empty($domainLookup) && !isset($domainLookup[$domainName])) {
            continue;
        }

        $domainQuotaMB += (float)(($domainRow['max_quota_for_domain'] ?? 0) / 1048576);
        $domainUsedMB  += (float)(($domainRow['quota_used_in_domain'] ?? 0) / 1048576);
        $domains[] = $domainRow;
    }
}

if ($hasDomainAccess && $allowedDomains) {
    foreach ($allowedDomains as $dnsDomain) {
        $dnsDomain = strtolower(trim((string)$dnsDomain));
        if ($dnsDomain === '') {
            continue;
        }

        $domainDetails = mailcow_api('/api/v1/get/domain/' . rawurlencode($dnsDomain));
        if (!is_array($domainDetails)) {
            continue;
        }

        if (isset($domainDetails['type']) && $domainDetails['type'] === 'error') {
            continue;
        }

        $recordData = null;
        if (isset($domainDetails['domain_name'])) {
            $recordData = $domainDetails;
        } elseif (isset($domainDetails[0]) && is_array($domainDetails[0])) {
            $recordData = $domainDetails[0];
        }

        if (!$recordData) {
            continue;
        }

        $domainDnsRecords[$dnsDomain] = [
            'spf'   => (string)($recordData['spf_record'] ?? ''),
            'dkim'  => (string)($recordData['dkim_record'] ?? ''),
            'dmarc' => (string)($recordData['dmarc_record'] ?? ''),
        ];
    }
}

$mailboxCount      = count($mailboxes);
$aliasCount        = count($aliases);
$mailingListCount  = count($mailingLists);
$mailboxQuotaMB = 0.0;
$mailboxUsedMB  = 0.0;

foreach ($mailboxes as $mailbox) {
    $mailboxQuotaMB += get_mailbox_quota_mb($mailbox);
    $mailboxUsedMB  += get_mailbox_used_mb($mailbox);
}

$quotaPercent = $domainQuotaMB > 0 ? min(100, max(0, ($domainUsedMB / $domainQuotaMB) * 100)) : 0;
$overallQuotaPercent = $mailboxQuotaMB > 0 ? min(100, max(0, ($mailboxUsedMB / $mailboxQuotaMB) * 100)) : 0;

function format_decimal(float $value, int $maxDecimals = 2): string
{
    $rounded = round($value, $maxDecimals);
    $formatted = number_format($rounded, $maxDecimals, ',', '.');

    if (str_contains($formatted, ',')) {
        $formatted = rtrim(rtrim($formatted, '0'), ',');
    }

    if ($formatted === '') {
        return '0';
    }

    return $formatted;
}

function format_storage(float $valueMB): string
{
    $valueMB = max(0.0, $valueMB);

    if ($valueMB < 1024) {
        return format_decimal($valueMB) . ' MB';
    }

    $valueGB = $valueMB / 1024;

    return format_decimal($valueGB) . ' GB';
}

function format_percentage(float $value): string
{
    return format_decimal($value) . ' %';
}

function format_input_gb($valueMB): string
{
    $valueGB = max(0.0, (float)$valueMB) / 1024;

    if ($valueGB <= 0) {
        return '0';
    }

    $formatted = number_format($valueGB, 2, '.', '');

    return rtrim(rtrim($formatted, '0'), '.');
}

function parse_gb_to_mb(float $valueGB): int
{
    if ($valueGB <= 0) {
        return 0;
    }

    $valueMB = $valueGB * 1024;

    if ($valueMB > PHP_INT_MAX) {
        $valueMB = PHP_INT_MAX;
    }

    $rounded = (int)round($valueMB);

    return max(1, $rounded);
}

function icon_svg(string $name, string $class = 'icon'): string
{
    static $icons = [
        'dashboard' => '<rect x="3" y="3" width="8" height="8" rx="1.5"></rect><rect x="13" y="3" width="8" height="5" rx="1.5"></rect><rect x="13" y="10" width="8" height="11" rx="1.5"></rect><rect x="3" y="13" width="8" height="8" rx="1.5"></rect>',
        'domain'    => '<circle cx="12" cy="12" r="9"></circle><path d="M3 12h18"></path><path d="M12 3a15 15 0 010 18"></path><path d="M12 3a15 15 0 000 18"></path>',
        'inbox'     => '<rect x="3" y="5" width="18" height="14" rx="2"></rect><path d="M3 7l9 6 9-6"></path>',
        'plus'      => '<path d="M12 5v14"></path><path d="M5 12h14"></path>',
        'login'     => '<path d="M15 3h4a2 2 0 012 2v14a2 2 0 01-2 2h-4"></path><path d="M10 17l5-5-5-5"></path><path d="M15 12H3"></path>',
        'logout'    => '<path d="M9 3H5a2 2 0 00-2 2v14a2 2 0 002 2h4"></path><path d="M16 17l5-5-5-5"></path><path d="M21 12H9"></path>',
        'save'      => '<path d="M5 5h14l2 2v12a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2z"></path><path d="M9 5v4h6V5"></path><path d="M12 15h.01"></path>',
        'settings'  => '<path d="M6 6h12"></path><path d="M6 12h12"></path><path d="M6 18h12"></path><circle cx="9" cy="6" r="1.5"></circle><circle cx="15" cy="12" r="1.5"></circle><circle cx="9" cy="18" r="1.5"></circle>',
        'password'  => '<circle cx="9" cy="12" r="3"></circle><path d="M12 12h9"></path><path d="M18 9v6"></path>',
        'quota'     => '<path d="M21 15a9 9 0 10-18 0"></path><path d="M12 12l3-3"></path><path d="M7.5 16a5.5 5.5 0 019 0"></path>',
        'forward'   => '<path d="M13 7l5 5-5 5"></path><path d="M4 12h14"></path>',
        'shield'    => '<path d="M12 3l8 4v5c0 5-3.5 9-8 9s-8-4-8-9V7l8-4z"></path><path d="M9.5 12.5l2.5 2.5 4-5"></path>',
        'trash'     => '<path d="M4 7h16"></path><path d="M10 11v6"></path><path d="M14 11v6"></path><path d="M6 7V5h12v2"></path><path d="M7 7v11a2 2 0 002 2h6a2 2 0 002-2V7"></path>',
        'vacation'  => '<circle cx="12" cy="12" r="3.5"></circle><path d="M12 4V2"></path><path d="M12 22v-2"></path><path d="M4 12H2"></path><path d="M22 12h-2"></path><path d="M5.6 5.6L4.2 4.2"></path><path d="M18.4 18.4l1.4 1.4"></path><path d="M5.6 18.4L4.2 19.8"></path><path d="M18.4 5.6l1.4-1.4"></path>',
        'alias'     => '<path d="M10.5 13.5a3.5 3.5 0 110-3"></path><path d="M13.5 10.5a3.5 3.5 0 110 3"></path><path d="M12 7.5v-3"></path><path d="M12 19.5v-3"></path>',
        'list'      => '<path d="M9 6h13"></path><path d="M9 12h13"></path><path d="M9 18h13"></path><path d="M4 6h.01"></path><path d="M4 12h.01"></path><path d="M4 18h.01"></path>',
        'activity'  => '<path d="M4 19h16"></path><path d="M6 15l4-9 4 6 4-3"></path>',
        'mail'      => '<rect x="3" y="5" width="18" height="14" rx="2"></rect><path d="M3 7l9 6 9-6"></path>',
        'user-plus' => '<circle cx="9" cy="11" r="3"></circle><path d="M9 14c-2.5 0-4 1.2-4 3v2"></path><path d="M16 11v6"></path><path d="M13 14h6"></path>',
        'logout-alt'=> '<path d="M9 3H5a2 2 0 00-2 2v14a2 2 0 002 2h4"></path><path d="M16 17l5-5-5-5"></path><path d="M21 12H9"></path>',
    ];

    if (!isset($icons[$name])) {
        $name = 'mail';
    }

    $classAttr = htmlspecialchars($class, ENT_QUOTES, 'UTF-8');

    return '<svg class="' . $classAttr . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $icons[$name] . '</svg>';
}

function get_mailbox_quota_mb(array $mailbox): float
{
    if (isset($mailbox['quota_bytes'])) {
        return (float)$mailbox['quota_bytes'] / 1048576;
    }

    if (isset($mailbox['quota'])) {
        $quota = (float)$mailbox['quota'];

        if ($quota <= 0) {
            return 0.0;
        }

        if ($quota >= 1048576) {
            return $quota / 1048576;
        }

        return $quota;
    }

    return 0.0;
}

function normalize_usage_to_mb(float $value, array $mailbox): float
{
    if ($value <= 0) {
        return 0.0;
    }

    $valueMB = $value / 1048576;

    if ($value >= 1048576) {
        return $valueMB;
    }

    if ($valueMB < 0.001 && isset($mailbox['bytes'])) {
        return (float)$mailbox['bytes'] / 1048576;
    }

    $quotaMB = get_mailbox_quota_mb($mailbox);

    if ($quotaMB > 0 && $value > $quotaMB * 1.2) {
        return $valueMB;
    }

    return $value;
}

function get_mailbox_used_mb(array $mailbox): float
{
    if (isset($mailbox['bytes'])) {
        return (float)$mailbox['bytes'] / 1048576;
    }

    if (isset($mailbox['used_quota'])) {
        return normalize_usage_to_mb((float)$mailbox['used_quota'], $mailbox);
    }

    if (isset($mailbox['quota_used'])) {
        return normalize_usage_to_mb((float)$mailbox['quota_used'], $mailbox);
    }

    return 0.0;
}

function format_bool($value): string
{
    return ((int)$value) === 1 ? 'Aktiv' : 'Inaktiv';
}

function mailcow_api(string $endpoint, ?array $payload = null, string $method = 'GET')
{
    global $MAILCOW_URL, $MAILCOW_API_KEY;

    $method = strtoupper($method);
    $ch = curl_init($MAILCOW_URL . $endpoint);

    $options = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 25,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'X-API-Key: ' . $MAILCOW_API_KEY,
        ],
    ];

    if ($method === 'POST' && $payload !== null) {
        $options[CURLOPT_POSTFIELDS] = json_encode($payload);
    } elseif ($method !== 'GET') {
        $options[CURLOPT_CUSTOMREQUEST] = $method;
        if ($payload !== null) {
            $options[CURLOPT_POSTFIELDS] = json_encode($payload);
        }
    }

    curl_setopt_array($ch, $options);

    $response = curl_exec($ch);
    if ($response === false) {
        $error = curl_error($ch);
        curl_close($ch);
        return ['type' => 'error', 'msg' => $error];
    }

    $status  = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);

    $decoded = json_decode($response, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        return ['type' => 'error', 'msg' => 'invalid_json_response', 'status' => $status, 'raw' => $response];
    }

    if ($status >= 400) {
        return ['type' => 'error', 'msg' => 'http_' . $status, 'response' => $decoded];
    }

    return $decoded;
}

function normalize_response($apiResponse, string $successMessage): array
{
    if (!is_array($apiResponse)) {
        return ['status' => 'error', 'message' => 'Unbekannte Antwort vom Mailserver.'];
    }

    if (isset($apiResponse['type']) && $apiResponse['type'] === 'error') {
        $details = $apiResponse['msg'] ?? 'Aktion fehlgeschlagen.';
        return ['status' => 'error', 'message' => is_string($details) ? $details : json_encode($details)];
    }

    $first = $apiResponse[0] ?? null;
    if (is_array($first) && isset($first['type'])) {
        if ($first['type'] === 'success') {
            return ['status' => 'success', 'message' => $successMessage];
        }

        if ($first['type'] === 'error') {
            $msg = $first['msg'] ?? 'Aktion fehlgeschlagen.';
            return ['status' => 'error', 'message' => is_string($msg) ? $msg : json_encode($msg)];
        }
    }

    return ['status' => 'success', 'message' => $successMessage];
}

$logEntries = [];
try {
    $stmt = $pdo->prepare('SELECT aktion, details, created_at FROM mail_logs WHERE firma_id = ? ORDER BY created_at DESC LIMIT 20');
    $stmt->execute([(int)$currentAdmin['id']]);
    $logEntries = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
    $logEntries = [];
}

admin_portal_layout_start(
    'Mailverwaltung – ' . ($primaryDomain ?: 'Ihre Domains'),
    'helsystem Mail-Admin',
    (string)$currentAdmin['username'],
    [
        ['href' => '/login.php', 'label' => 'Kundenportal', 'icon' => 'dashboard'],
        ['href' => '?logout=1', 'label' => 'Abmelden', 'icon' => 'arrow-left'],
    ],
    '',
    'mail-admin-app',
    'mail',
    'helsystem IT Support · Mail-Portal.',
    ['/mail/assets/app.css?v=1']
);
?>
        <section class="panel">
            <div class="panel-header">
                <h1 class="with-icon"><?= icon_svg('dashboard', 'icon heading-icon') ?><span>Mailverwaltung</span></h1>
                <p>
                    Administrator: <strong><?= htmlspecialchars((string)$currentAdmin['username']) ?></strong>
                    &nbsp;·&nbsp; E-Mail: <strong><?= htmlspecialchars((string)$currentAdmin['email']) ?></strong>
                    &nbsp;·&nbsp; Domains: <strong><?= $allowedDomains ? htmlspecialchars(implode(', ', $allowedDomains)) : 'Keine Domains hinterlegt' ?></strong>
                </p>
            </div>

            <?php foreach ($messages as $message): ?>
                <?php
                    $messageStatus = (string)($message['status'] ?? '');
                    $alertClass = $messageStatus === 'success'
                        ? 'admin-alert--success'
                        : ($messageStatus === 'warning' ? 'admin-alert--warning' : 'admin-alert--error');
                ?>
                <div class="admin-alert <?= $alertClass ?>">
                    <?= htmlspecialchars($message['message'] ?? '') ?>
                </div>
            <?php endforeach; ?>

            <?php if (!$allowedDomains): ?>
                <div class="admin-alert admin-alert--warning">
                    Es sind keine Domains für Ihren Zugang hinterlegt. Bitte wenden Sie sich an den Support.
                </div>
            <?php endif; ?>

            <div class="summary-grid">
                <div class="summary-card">
                    <span class="label">Postfächer</span>
                    <span class="value"><?= $mailboxCount ?></span>
                    <span class="trend">Gesamtquota: <?= format_storage($mailboxUsedMB) ?> / <?= format_storage($mailboxQuotaMB) ?></span>
                </div>
                <div class="summary-card">
                    <span class="label">Aliasse</span>
                    <span class="value"><?= $aliasCount ?></span>
                    <span class="trend">Weiterleitungen &amp; Zusatzadressen</span>
                </div>
                <div class="summary-card">
                    <span class="label">Verteilerlisten</span>
                    <span class="value"><?= $mailingListCount ?></span>
                    <span class="trend">aktive Mailinglisten</span>
                </div>
                <div class="summary-card">
                    <span class="label">Domain-Quota</span>
                    <span class="value">
                        <?= $domainQuotaMB > 0 ? format_storage($domainUsedMB) . ' / ' . format_storage($domainQuotaMB) : 'Keine Angabe' ?>
                    </span>
                    <span class="trend">Auslastung: <?= format_percentage($quotaPercent) ?></span>
                </div>
                <div class="summary-card">
                    <span class="label">Aktive Sitzung</span>
                    <span class="value"><?= htmlspecialchars((string)$currentAdmin['username']) ?></span>
                    <span class="trend">Zuletzt angemeldet: <?= htmlspecialchars($currentAdmin['last_login'] ? date('d.m.Y H:i', strtotime($currentAdmin['last_login'])) : '–') ?></span>
                </div>
            </div>

            <?php if ($domainQuotaMB > 0): ?>
                <div class="quota-progress">
                    <div class="quota-progress__header">
                        <span>Domain-Quota</span>
                        <span><?= format_storage($domainUsedMB) ?> / <?= format_storage($domainQuotaMB) ?></span>
                    </div>
                    <div class="quota-progress__bar">
                        <div class="quota-progress__fill" style="width: <?= htmlspecialchars(number_format($quotaPercent, 2, '.', '')) ?>%;"></div>
                    </div>
                </div>
            <?php elseif ($mailboxQuotaMB > 0): ?>
                <div class="quota-progress">
                    <div class="quota-progress__header">
                        <span>Gesamtquota-Auslastung</span>
                        <span><?= format_storage($mailboxUsedMB) ?> / <?= format_storage($mailboxQuotaMB) ?></span>
                    </div>
                    <div class="quota-progress__bar">
                        <div class="quota-progress__fill" style="width: <?= htmlspecialchars(number_format($overallQuotaPercent, 2, '.', '')) ?>%;"></div>
                    </div>
                </div>
            <?php endif; ?>
        </section>

        <section class="panel">
            <div class="panel-header">
                <h2 class="with-icon"><?= icon_svg('domain', 'icon heading-icon') ?><span>Domains</span></h2>
                <p>Verwalten Sie nur die Ihnen zugewiesenen Domains.</p>
            </div>

            <div class="portal-table-wrapper">
                <table class="portal-table">
                    <thead>
                        <tr>
                            <th>Domain</th>
                            <th>Status</th>
                            <th>Postfächer</th>
                            <th>Aliasse</th>
                            <th>Quota (genutzt / max)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$domains): ?>
                            <tr>
                                <td colspan="5">Keine Domains verfügbar.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($domains as $domainRow): ?>
                                <?php
                                $domainNameRaw       = (string)($domainRow['domain_name'] ?? '');
                                $domainNameLower     = strtolower($domainNameRaw);
                                $domainName          = htmlspecialchars($domainNameRaw);
                                $hasQuotaUsed        = isset($domainRow['quota_used_in_domain']);
                                $hasQuotaMax         = isset($domainRow['max_quota_for_domain']);
                                $quotaUsedMB         = $hasQuotaUsed ? (float)$domainRow['quota_used_in_domain'] / 1048576 : 0.0;
                                $quotaMaxMB          = $hasQuotaMax ? (float)$domainRow['max_quota_for_domain'] / 1048576 : 0.0;
                                $quotaUsed           = $hasQuotaUsed ? format_storage($quotaUsedMB) : '–';
                                $quotaMax            = $hasQuotaMax && $quotaMaxMB > 0 ? format_storage($quotaMaxMB) : '–';
                                $defaultQuotaMB      = (float)($domainRow['defquota'] ?? 0);
                                $maxQuotaMB          = (float)($domainRow['maxquota'] ?? 0);
                                $defaultQuotaLabel   = $defaultQuotaMB > 0 ? format_storage($defaultQuotaMB) : null;
                                $maxQuotaLabel       = $maxQuotaMB > 0 ? format_storage($maxQuotaMB) : null;
                                $mailboxCount        = $mailboxCountsByDomain[$domainNameLower] ?? (int)($domainRow['mailboxes_in_domain'] ?? 0);
                                ?>
                                <tr>
                                    <td data-label="Domain"><?= $domainName ?></td>
                                <td data-label="Status"><?= format_bool($domainRow['active'] ?? 0) ?></td>
                                <td data-label="Postfächer"><?= (int)$mailboxCount ?></td>
                                <td data-label="Aliasse"><?= (int)($domainRow['aliases_in_domain'] ?? 0) ?></td>
                                <td data-label="Quota">
                                    <?= $quotaUsed ?> / <?= $quotaMax ?>
                                    <?php if ($defaultQuotaLabel !== null || $maxQuotaLabel !== null): ?>
                                        <div class="quota-meta">
                                            <?php if ($defaultQuotaLabel !== null): ?>
                                                <span>Standard: <?= htmlspecialchars($defaultQuotaLabel) ?></span>
                                            <?php endif; ?>
                                            <?php if ($maxQuotaLabel !== null): ?>
                                                <span>Max: <?= htmlspecialchars($maxQuotaLabel) ?></span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="panel">
            <div class="panel-header">
                <h2 class="with-icon"><?= icon_svg('inbox', 'icon heading-icon') ?><span>Postfächer</span></h2>
                <p>Verwalten Sie Passwörter und Abwesenheitsnotizen Ihrer Postfächer.</p>
            </div>

            <div class="mailbox-grid">
                <section class="mailbox-card highlight">
                    <div class="card-header with-icon">
                        <?= icon_svg('user-plus', 'icon heading-icon') ?>
                        <div>
                            <h3>Neues Postfach anlegen</h3>
                            <p>Erstelle ein weiteres Postfach für deine zugewiesenen Domains.</p>
                        </div>
                    </div>
                    <form method="post" class="create-mailbox-form">
                        <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken) ?>">
                        <input type="hidden" name="action" value="create_mailbox">
                        <label class="input-group">
                            <span>Benutzername</span>
                            <input type="text" name="display_name" placeholder="Max Mustermann"<?= $actionDisabledAttr ?>>
                        </label>
                        <label class="input-group">
                            <span>Lokaler Teil</span>
                            <input type="text" name="local_part" placeholder="name" required<?= $actionDisabledAttr ?>>
                        </label>
                        <label class="input-group">
                            <span>Domain</span>
                            <select name="domain" required<?= $actionDisabledAttr ?>>
                                <option value="">Domain wählen</option>
                                <?php foreach ($allowedDomains as $domainOption): ?>
                                    <option value="<?= htmlspecialchars(strtolower($domainOption)) ?>"><?= htmlspecialchars($domainOption) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="input-group">
                            <span>Quota (GB)</span>
                            <input type="number" name="quota_gb" min="0.01" step="0.01" value="1" required<?= $actionDisabledAttr ?>>
                        </label>
                        <label class="input-group full">
                            <span>Passwort</span>
                            <div class="password-field">
                                <input type="password" name="password" id="create-mailbox-password" placeholder="Sicheres Passwort" required<?= $actionDisabledAttr ?>>
                                <label class="password-toggle">
                                    <input type="checkbox" data-password-toggle="create-mailbox-password"<?= $actionDisabledAttr ?>> Passwort anzeigen
                                </label>
                            </div>
                        </label>
                        <button type="submit" class="btn-primary"<?= $actionDisabledAttr ?>><?= icon_svg('user-plus') ?><span>Postfach erstellen</span></button>
                    </form>
                </section>

                <?php $adminMaskedEmail = mask_email((string)($currentAdmin['email'] ?? '')); ?>
                <?php if (!$mailboxes): ?>
                    <section class="mailbox-card">
                        <div class="mailbox-card-header">
                            <div class="identity">
                                <h3>Keine Postfächer gefunden</h3>
                                <p>Lege ein Postfach an, um hier Einstellungen vorzunehmen.</p>
                            </div>
                        </div>
                    </section>
                <?php else: ?>
                    <?php foreach ($mailboxes as $mailboxIndex => $mailbox): ?>
                        <?php
                        $mailboxUsername   = (string)($mailbox['username'] ?? '');
                        $displayName       = (string)($mailbox['name'] ?? '');
                        $quotaTotalMB      = get_mailbox_quota_mb($mailbox);
                        $quotaUsedMB       = get_mailbox_used_mb($mailbox);
                        $quotaDisplay      = format_storage($quotaUsedMB) . ' / ' . format_storage($quotaTotalMB);
                        $usagePercent      = $quotaTotalMB > 0 ? min(100, ($quotaUsedMB / $quotaTotalMB) * 100) : 0;
                        $quotaInputValue   = format_input_gb($quotaTotalMB);
                        $sanitizedId       = preg_replace('/[^a-z0-9]+/i', '_', strtolower($mailboxUsername));
                        $passwordInputId   = 'pw_' . $mailboxIndex . '_' . ($sanitizedId !== '' ? $sanitizedId : 'mailbox');
                        $passwordInputId   = substr($passwordInputId, 0, 60);
                        if ($passwordInputId === '') {
                            $passwordInputId = 'pw_' . $mailboxIndex;
                        }
                        $usageWidth = number_format($usagePercent, 2, '.', '');
                        $mailboxKey = strtolower($mailboxUsername);
                        $deleteChallenge = $deleteChallenges[$mailboxKey] ?? null;
                        ?>
                        <section class="mailbox-card">
                            <div class="mailbox-card-header">
                                <div class="identity">
                                    <h3 class="mailbox-address"><?= htmlspecialchars($mailboxUsername) ?></h3>
                                    <?php if ($displayName !== ''): ?>
                                        <p><?= htmlspecialchars($displayName) ?></p>
                                    <?php endif; ?>
                                </div>
                                <?php if ($deleteChallenge): ?>
                                    <form method="post" class="delete-form confirm" onsubmit="return confirm('Postfach wirklich löschen?');">
                                        <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken) ?>">
                                        <input type="hidden" name="action" value="delete_mailbox">
                                        <input type="hidden" name="mailbox" value="<?= htmlspecialchars($mailboxUsername) ?>">
                                        <div class="delete-hint">Code gesendet an <?= htmlspecialchars($adminMaskedEmail) ?>.</div>
                                        <div class="delete-confirm">
                                            <input type="text"
                                                   name="delete_code"
                                                   inputmode="numeric"
                                                   pattern="[0-9]{6}"
                                                   maxlength="6"
                                                   placeholder="123456"
                                                   autocomplete="one-time-code"
                                                   required<?= $actionDisabledAttr ?>>
                                            <button type="submit" class="btn-danger"<?= $actionDisabledAttr ?>><?= icon_svg('trash') ?><span>Löschung bestätigen</span></button>
                                        </div>
                                        <button type="submit" name="resend" value="1" class="btn-secondary" formnovalidate<?= $actionDisabledAttr ?>><?= icon_svg('mail') ?><span>Code erneut senden</span></button>
                                    </form>
                                <?php else: ?>
                                    <form method="post" class="delete-form">
                                        <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken) ?>">
                                        <input type="hidden" name="action" value="delete_mailbox">
                                        <input type="hidden" name="mailbox" value="<?= htmlspecialchars($mailboxUsername) ?>">
                                        <button type="submit" class="btn-danger"<?= $actionDisabledAttr ?>><?= icon_svg('trash') ?><span>Löschen</span></button>
                                    </form>
                                <?php endif; ?>
                            </div>
                            <div class="mailbox-usage">
                                <div class="quota"><?= htmlspecialchars($quotaDisplay) ?></div>
                                <div class="meta">
                                    <span>Auslastung</span>
                                    <span><?= htmlspecialchars(format_percentage($usagePercent)) ?></span>
                                </div>
                                <div class="progress"><span style="width: <?= htmlspecialchars($usageWidth) ?>%;"></span></div>
                            </div>
                            <div class="mailbox-actions-grid">
                                <form method="post" class="inline-form">
                                    <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken) ?>">
                                    <input type="hidden" name="action" value="change_password">
                                    <input type="hidden" name="mailbox" value="<?= htmlspecialchars($mailboxUsername) ?>">
                                    <div class="password-inline">
                                        <input type="password" name="newpw" id="<?= htmlspecialchars($passwordInputId) ?>" placeholder="Neues Passwort" required<?= $actionDisabledAttr ?>>
                                        <label class="password-toggle">
                                            <input type="checkbox" data-password-toggle="<?= htmlspecialchars($passwordInputId) ?>"<?= $actionDisabledAttr ?>> anzeigen
                                        </label>
                                    </div>
                                    <button type="submit" class="btn-primary"<?= $actionDisabledAttr ?>><?= icon_svg('password') ?><span>Passwort</span></button>
                                </form>
                                <form method="post" class="inline-form">
                                    <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken) ?>">
                                    <input type="hidden" name="action" value="update_mailbox_quota">
                                    <input type="hidden" name="mailbox" value="<?= htmlspecialchars($mailboxUsername) ?>">
                                    <input type="number" min="0.01" step="0.01" name="quota_gb" value="<?= htmlspecialchars($quotaInputValue) ?>" required<?= $actionDisabledAttr ?>>
                                    <button type="submit" class="btn-secondary"<?= $actionDisabledAttr ?>><?= icon_svg('quota') ?><span>Quota</span></button>
                                </form>
                                <form method="post" class="inline-form">
                                    <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken) ?>">
                                    <input type="hidden" name="action" value="set_forwarding">
                                    <input type="hidden" name="mailbox" value="<?= htmlspecialchars($mailboxUsername) ?>">
                                    <input type="text" name="forward_to" placeholder="Weiterleitung (Komma getrennt)" value="<?= htmlspecialchars(is_array($mailbox['target_address'] ?? null) ? implode(', ', (array)$mailbox['target_address']) : (string)($mailbox['target_address'] ?? '')) ?>"<?= $actionDisabledAttr ?>>
                                    <button type="submit" class="btn-secondary"<?= $actionDisabledAttr ?>><?= icon_svg('forward') ?><span>Weiterleitung</span></button>
                                </form>
                                <form method="post" class="inline-form limits">
                                    <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken) ?>">
                                    <input type="hidden" name="action" value="set_mailbox_limits">
                                    <input type="hidden" name="mailbox" value="<?= htmlspecialchars($mailboxUsername) ?>">
                                    <div class="limit-checks">
                                        <label><input type="checkbox" name="mailbox_active" value="1"<?= ((int)($mailbox['active'] ?? 1)) === 1 ? ' checked' : '' ?><?= $actionDisabledAttr ?>>Postfach aktiv</label>
                                        <label><input type="checkbox" name="imap_access" value="1"<?= ((int)($mailbox['imap_access'] ?? 1)) === 1 ? ' checked' : '' ?><?= $actionDisabledAttr ?>>IMAP</label>
                                        <label><input type="checkbox" name="smtp_access" value="1"<?= ((int)($mailbox['smtp_access'] ?? 1)) === 1 ? ' checked' : '' ?><?= $actionDisabledAttr ?>>SMTP</label>
                                        <label><input type="checkbox" name="sieve_access" value="1"<?= ((int)($mailbox['sieve_access'] ?? 1)) === 1 ? ' checked' : '' ?><?= $actionDisabledAttr ?>>Exchange</label>
                                    </div>
                                    <button type="submit" class="btn-secondary"<?= $actionDisabledAttr ?>><?= icon_svg('shield') ?><span>Zugriff</span></button>
                                </form>
                            </div>
                        </section>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <div class="vacation-form">
                <form method="post">
                    <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken) ?>">
                    <input type="hidden" name="action" value="set_vacation">
                    <div class="grid-2">
                        <label class="input-group">
                            <span>Postfach</span>
                            <input type="email" name="mailbox" list="mailbox-list" placeholder="name@domain.tld" required<?= $actionDisabledAttr ?>>
                            <datalist id="mailbox-list">
                                <?php foreach ($mailboxes as $mailbox): ?>
                                    <option value="<?= htmlspecialchars((string)($mailbox['username'] ?? '')) ?>">
                                <?php endforeach; ?>
                            </datalist>
                        </label>
                        <label class="input-group">
                            <span>Nachricht</span>
                            <textarea name="message" rows="3" placeholder="Ich bin derzeit nicht erreichbar …" required<?= $actionDisabledAttr ?>></textarea>
                        </label>
                    </div>
                    <button type="submit" class="btn-primary"<?= $actionDisabledAttr ?>><?= icon_svg('vacation') ?><span>Abwesenheitsnotiz speichern</span></button>
                </form>
            </div>

            <?php if ($domainDnsRecords): ?>
                <div class="dns-info">
                    <h3>DNS-Informationen</h3>
                    <div class="portal-table-wrapper">
                        <table class="portal-table">
                            <thead>
                                <tr>
                                    <th>Domain</th>
                                    <th>SPF</th>
                                    <th>DKIM</th>
                                    <th>DMARC</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($domainDnsRecords as $domainName => $records): ?>
                                    <tr>
                                        <td data-label="Domain"><?= htmlspecialchars($domainName) ?></td>
                                        <td data-label="SPF"><?= htmlspecialchars($records['spf'] ?: '–') ?></td>
                                        <td data-label="DKIM"><?= htmlspecialchars($records['dkim'] ?: '–') ?></td>
                                        <td data-label="DMARC"><?= htmlspecialchars($records['dmarc'] ?: '–') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>
        </section>

        <section class="panel">
            <div class="panel-header">
                <h2 class="with-icon"><?= icon_svg('alias', 'icon heading-icon') ?><span>Aliasse &amp; Weiterleitungen</span></h2>
                <p>Pflegen Sie zusätzliche E-Mail-Adressen und Weiterleitungen.</p>
            </div>

            <div class="portal-table-wrapper">
                <table class="portal-table">
                    <thead>
                        <tr>
                            <th>Alias</th>
                            <th>Ziel</th>
                            <th>Status</th>
                            <th>Aktionen</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$aliases): ?>
                            <tr>
                                <td colspan="4">Keine Aliasse vorhanden.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($aliases as $alias): ?>
                                <tr>
                                    <td data-label="Alias"><?= htmlspecialchars((string)($alias['address'] ?? '')) ?></td>
                                    <td data-label="Ziel"><?= htmlspecialchars(is_array($alias['goto'] ?? null) ? implode(', ', $alias['goto']) : (string)($alias['goto'] ?? '')) ?></td>
                                    <td data-label="Status"><?= ((int)($alias['active'] ?? 0)) === 1 ? 'Aktiv' : 'Inaktiv' ?></td>
                                    <td data-label="Aktionen">
                                        <form method="post" class="inline-form">
                                            <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken) ?>">
                                            <input type="hidden" name="action" value="delete_alias">
                                            <input type="hidden" name="alias" value="<?= htmlspecialchars((string)($alias['address'] ?? '')) ?>">
                                            <button type="submit" class="btn-danger"<?= $actionDisabledAttr ?>><?= icon_svg('trash') ?><span>Löschen</span></button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="alias-form">
                <form method="post">
                    <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken) ?>">
                    <input type="hidden" name="action" value="add_alias">
                    <div class="grid-2">
                        <label class="input-group">
                            <span>Alias</span>
                            <input type="email" name="alias" placeholder="info@domain.tld" required<?= $actionDisabledAttr ?>>
                        </label>
                        <label class="input-group">
                            <span>Zieladresse(n)</span>
                            <input type="text" name="target" placeholder="name@ziel.tld, weiteres@ziel.tld" required<?= $actionDisabledAttr ?>>
                        </label>
                    </div>
                    <button type="submit" class="btn-primary"<?= $actionDisabledAttr ?>><?= icon_svg('alias') ?><span>Alias anlegen</span></button>
                </form>
            </div>
        </section>

        <section class="panel">
            <div class="panel-header">
                <h2 class="with-icon"><?= icon_svg('list', 'icon heading-icon') ?><span>Verteilerlisten</span></h2>
                <p>Mailinglisten für Teams und Gruppen verwalten.</p>
            </div>

            <div class="portal-table-wrapper">
                <table class="portal-table">
                    <thead>
                        <tr>
                            <th>Verteiler</th>
                            <th>Mitglieder</th>
                            <th>Status</th>
                            <th>Aktionen</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$mailingLists): ?>
                            <tr>
                                <td colspan="4">Keine Verteilerlisten vorhanden.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($mailingLists as $list): ?>
                                <tr>
                                    <td data-label="Verteiler"><?= htmlspecialchars((string)($list['address'] ?? '')) ?></td>
                                    <td data-label="Mitglieder"><?= htmlspecialchars(is_array($list['goto'] ?? null) ? implode(', ', $list['goto']) : (string)($list['goto'] ?? '')) ?></td>
                                    <td data-label="Status"><?= format_bool($list['active'] ?? 0) ?></td>
                                    <td data-label="Aktionen">
                                        <form method="post" class="inline-form">
                                            <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken) ?>">
                                            <input type="hidden" name="action" value="delete_mailing_list">
                                            <input type="hidden" name="list_address" value="<?= htmlspecialchars((string)($list['address'] ?? '')) ?>">
                                            <button type="submit" class="btn-danger"<?= $actionDisabledAttr ?>><?= icon_svg('trash') ?><span>Löschen</span></button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="alias-form">
                <form method="post">
                    <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken) ?>">
                    <input type="hidden" name="action" value="add_mailing_list">
                    <div class="grid-2">
                        <label class="input-group">
                            <span>Verteileradresse</span>
                            <input type="email" name="list_address" placeholder="team@domain.tld" required<?= $actionDisabledAttr ?>>
                        </label>
                        <label class="input-group">
                            <span>Mitglieder</span>
                            <input type="text" name="members" placeholder="mitglied1@domain.tld, mitglied2@domain.tld" required<?= $actionDisabledAttr ?>>
                        </label>
                    </div>
                    <button type="submit" class="btn-primary"<?= $actionDisabledAttr ?>><?= icon_svg('list') ?><span>Verteiler anlegen</span></button>
                </form>
            </div>
        </section>

        <section class="panel">
            <div class="panel-header">
                <h2 class="with-icon"><?= icon_svg('activity', 'icon heading-icon') ?><span>Aktivitäten</span></h2>
                <p>Letzte Änderungen und Statusmeldungen.</p>
            </div>

            <div class="portal-table-wrapper">
                <table class="portal-table">
                    <thead>
                        <tr>
                            <th>Zeitpunkt</th>
                            <th>Aktion</th>
                            <th>Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$logEntries): ?>
                            <tr>
                                <td colspan="3">Noch keine Aktivitäten protokolliert.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($logEntries as $log): ?>
                                <tr>
                                    <td data-label="Zeitpunkt"><?= htmlspecialchars($log['created_at'] ? date('d.m.Y H:i', strtotime((string)$log['created_at'])) : '–') ?></td>
                                    <td data-label="Aktion"><?= htmlspecialchars((string)($log['aktion'] ?? '')) ?></td>
                                    <td data-label="Details"><?= htmlspecialchars((string)($log['details'] ?? '')) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

    <script>
        (() => {
            const toggles = document.querySelectorAll('[data-password-toggle]');
            toggles.forEach((toggle) => {
                const targetId = toggle.getAttribute('data-password-toggle');
                if (!targetId) {
                    return;
                }

                const target = document.getElementById(targetId);
                if (!target) {
                    return;
                }

                const updateVisibility = () => {
                    target.type = toggle.checked ? 'text' : 'password';
                };

                toggle.addEventListener('change', updateVisibility);
                updateVisibility();
            });
        })();
    </script>
<?php admin_portal_layout_end(); ?>
