<?php
session_start();

require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/functions.php';
require_once __DIR__ . '/inc/portal_layout.php';
require_once __DIR__ . '/_auth_2fa_guard.php';

if (empty($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

$messages = [
    'success' => [],
    'error'   => [],
];
$pendingTotp = null;
$activeEditId = null;

function normalizeDomains(string $input): array
{
    $segments = preg_split('/[\s,;]+/', strtolower($input), -1, PREG_SPLIT_NO_EMPTY);
    $domains  = [];
    foreach ($segments as $segment) {
        $domain = trim($segment);
        $domain = preg_replace('#^https?://#i', '', $domain);
        $domain = trim($domain, "/ ");
        if ($domain === '') {
            continue;
        }
        if (strlen($domain) > 191) {
            throw new InvalidArgumentException('Domain ist zu lang (max. 191 Zeichen).');
        }
        if (!preg_match('/^(?!-)(?:[a-z0-9-]{1,63}\.)+[a-z]{2,}$/i', $domain)) {
            throw new InvalidArgumentException('Ungültige Domain: ' . $domain);
        }
        $domains[] = strtolower($domain);
    }
    $domains = array_values(array_unique($domains));
    if (!$domains) {
        throw new InvalidArgumentException('Bitte mindestens eine Domain angeben.');
    }
    return $domains;
}

function formatDomainsForStorage(array $domains): string
{
    return implode(', ', $domains);
}

function base32Encode(string $data): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $binary   = '';
    foreach (str_split($data) as $char) {
        $binary .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
    }

    $chunks = str_split($binary, 5);
    $output = '';
    foreach ($chunks as $chunk) {
        if (strlen($chunk) < 5) {
            $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
        }
        $output .= $alphabet[bindec($chunk)];
    }

    $padding = (8 - (strlen($output) % 8)) % 8;
    if ($padding) {
        $output .= str_repeat('=', $padding);
    }

    return $output;
}

function generateTotpSecret(int $length = 32): string
{
    $bytes = random_bytes((int) ceil($length * 5 / 8));
    $secret = rtrim(base32Encode($bytes), '=');
    return substr($secret, 0, $length);
}

function buildOtpAuthUri(string $label, string $secret, string $issuer = 'TicketSystem'): string
{
    $labelEncoded  = rawurlencode($label);
    $issuerEncoded = rawurlencode($issuer);
    $secretEncoded = rawurlencode($secret);

    return sprintf('otpauth://totp/%s?secret=%s&issuer=%s', $labelEncoded, $secretEncoded, $issuerEncoded);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrfToken, (string) ($_POST['csrf'] ?? ''))) {
        $messages['error'][] = 'Ungültiges CSRF-Token.';
    } else {
        $action = $_POST['action'] ?? '';
        try {
            switch ($action) {
                case 'create_admin':
                    $username = trim((string) ($_POST['username'] ?? ''));
                    $email    = trim((string) ($_POST['email'] ?? ''));
                    $password = (string) ($_POST['password'] ?? '');
                    $domainIn = trim((string) ($_POST['domain'] ?? ''));

                    if ($username === '' || $email === '' || $password === '' || $domainIn === '') {
                        throw new InvalidArgumentException('Bitte alle Felder ausfüllen.');
                    }
                    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        throw new InvalidArgumentException('Ungültige E-Mail-Adresse.');
                    }
                    if (strlen($password) < 8) {
                        throw new InvalidArgumentException('Passwort muss mindestens 8 Zeichen lang sein.');
                    }

                    $domains = normalizeDomains($domainIn);
                    $hash    = password_hash($password, PASSWORD_DEFAULT);

                    $stmt = $pdo->prepare('INSERT INTO mail_admin (username, email, password_hash, domains, is_active, twofa_active, failed_attempts, created_at) VALUES (:username, :email, :hash, :domains, 1, "nein", 0, NOW())');
                    $stmt->execute([
                        'username' => $username,
                        'email'    => $email,
                        'hash'     => $hash,
                        'domains'  => formatDomainsForStorage($domains),
                    ]);

                    $messages['success'][] = 'Mail-Admin wurde angelegt.';
                    break;

                case 'update_admin':
                    $adminId  = (int) ($_POST['admin_id'] ?? 0);
                    $username = trim((string) ($_POST['username'] ?? ''));
                    $email    = trim((string) ($_POST['email'] ?? ''));
                    $domainIn = trim((string) ($_POST['domain'] ?? ''));

                    if ($adminId <= 0) {
                        throw new InvalidArgumentException('Ungültiger Administrator.');
                    }
                    if ($username === '' || $email === '' || $domainIn === '') {
                        throw new InvalidArgumentException('Bitte alle Felder ausfüllen.');
                    }
                    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                        throw new InvalidArgumentException('Ungültige E-Mail-Adresse.');
                    }

                    $domains = normalizeDomains($domainIn);

                    $stmt = $pdo->prepare('UPDATE mail_admin SET username = :username, email = :email, domains = :domains WHERE id = :id');
                    $stmt->execute([
                        'username' => $username,
                        'email'    => $email,
                        'domains'  => formatDomainsForStorage($domains),
                        'id'       => $adminId,
                    ]);

                    $activeEditId = $adminId;
                    $messages['success'][] = 'Mail-Admin wurde aktualisiert.';
                    break;

                case 'change_password':
                    $adminId = (int) ($_POST['admin_id'] ?? 0);
                    $password = (string) ($_POST['password'] ?? '');

                    if ($adminId <= 0) {
                        throw new InvalidArgumentException('Ungültiger Administrator.');
                    }
                    if (strlen($password) < 8) {
                        throw new InvalidArgumentException('Passwort muss mindestens 8 Zeichen lang sein.');
                    }

                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare('UPDATE mail_admin SET password_hash = :hash WHERE id = :id');
                    $stmt->execute([
                        'hash' => $hash,
                        'id'   => $adminId,
                    ]);

                    $activeEditId = $adminId;
                    $messages['success'][] = 'Passwort wurde aktualisiert.';
                    break;

                case 'toggle_active':
                    $adminId = (int) ($_POST['admin_id'] ?? 0);
                    if ($adminId <= 0) {
                        throw new InvalidArgumentException('Ungültiger Administrator.');
                    }

                    $stmt = $pdo->prepare('UPDATE mail_admin SET is_active = 1 - is_active WHERE id = :id');
                    $stmt->execute(['id' => $adminId]);

                    $activeEditId = $adminId;
                    $messages['success'][] = 'Status wurde aktualisiert.';
                    break;

                case 'enable_2fa':
                    $adminId = (int) ($_POST['admin_id'] ?? 0);
                    if ($adminId <= 0) {
                        throw new InvalidArgumentException('Ungültiger Administrator.');
                    }

                    $secret = generateTotpSecret();
                    $stmt = $pdo->prepare('UPDATE mail_admin SET twofa_active = "ja", twofa_secret = :secret WHERE id = :id');
                    $stmt->execute([
                        'secret' => $secret,
                        'id'     => $adminId,
                    ]);

                    $adminStmt = $pdo->prepare('SELECT username, email FROM mail_admin WHERE id = :id');
                    $adminStmt->execute(['id' => $adminId]);
                    if ($admin = $adminStmt->fetch(PDO::FETCH_ASSOC)) {
                        $label = $admin['username'] ?: $admin['email'];
                        $pendingTotp = [
                            'secret' => $secret,
                            'uri'    => buildOtpAuthUri($label, $secret),
                            'admin'  => $admin,
                        ];
                    }

                    $activeEditId = $adminId;
                    $messages['success'][] = '2FA wurde aktiviert. Bitte QR-Code scannen.';
                    break;

                case 'disable_2fa':
                    $adminId = (int) ($_POST['admin_id'] ?? 0);
                    if ($adminId <= 0) {
                        throw new InvalidArgumentException('Ungültiger Administrator.');
                    }

                    $stmt = $pdo->prepare('UPDATE mail_admin SET twofa_active = "nein", twofa_secret = NULL WHERE id = :id');
                    $stmt->execute(['id' => $adminId]);

                    $activeEditId = $adminId;
                    $messages['success'][] = '2FA wurde deaktiviert.';
                    break;

                case 'delete_admin':
                    $adminId = (int) ($_POST['admin_id'] ?? 0);
                    $confirm = (string) ($_POST['confirm'] ?? '');
                    if ($adminId <= 0 || $confirm !== 'yes') {
                        throw new InvalidArgumentException('Löschen wurde nicht bestätigt.');
                    }

                    $stmt = $pdo->prepare('DELETE FROM mail_admin WHERE id = :id');
                    $stmt->execute(['id' => $adminId]);

                    $messages['success'][] = 'Mail-Admin wurde gelöscht.';
                    if ($activeEditId === $adminId) {
                        $activeEditId = null;
                    }
                    break;

                default:
                    $messages['error'][] = 'Unbekannte Aktion.';
            }
        } catch (InvalidArgumentException $e) {
            $messages['error'][] = $e->getMessage();
        } catch (PDOException $e) {
            $messages['error'][] = 'Datenbankfehler: ' . $e->getMessage();
        }
    }
}

// Daten für Übersicht laden
try {
    $adminStmt = $pdo->query('SELECT * FROM mail_admin ORDER BY username, email');
    $admins = $adminStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $admins = [];
    $messages['error'][] = 'Mail-Admins konnten nicht geladen werden: ' . $e->getMessage();
}

$editAdmin = null;
$editId = $activeEditId ?? (isset($_GET['edit']) ? (int) $_GET['edit'] : null);
if ($editId) {
    foreach ($admins as $candidate) {
        if ((int) $candidate['id'] === (int) $editId) {
            $editAdmin = $candidate;
            break;
        }
    }
    if ($editAdmin === null) {
        $messages['error'][] = 'Ausgewählter Admin wurde nicht gefunden.';
    }
}

function renderDomains(array $domains): string
{
    return implode(', ', array_map('htmlspecialchars', $domains));
}

function extractDomains(?string $domainString): array
{
    if ($domainString === null || $domainString === '') {
        return [];
    }
    $parts = preg_split('/[\s,;]+/', strtolower($domainString), -1, PREG_SPLIT_NO_EMPTY);
    $clean = [];
    foreach ($parts as $part) {
        $clean[] = trim($part);
    }
    return array_values(array_unique($clean));
}

foreach ($admins as &$adminRow) {
    $adminRow['domain_list'] = extractDomains($adminRow['domains'] ?? '');
}
unset($adminRow);

if ($editAdmin) {
    $editAdmin['domains'] = $editAdmin['domains'] ?? '';
}
$page_title = 'Mail-Admins verwalten – helsystem';

$headExtras = <<<'HTML'
<style>
    .mail-admin-page .portal-subnav {
        margin-bottom: 12px;
    }

    .mail-admin-page .mail-alerts {
        display: grid;
        gap: 12px;
    }

    .mail-admin-page .panel-header__title {
        display: inline-flex;
        align-items: center;
        gap: 12px;
        margin-bottom: 16px;
        text-shadow: 0 0 18px rgba(255, 212, 59, 0.14);
    }

    .mail-admin-page .mail-grid {
        display: grid;
        gap: 18px;
    }

    .mail-admin-page .mail-grid--two {
        grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
    }

    .mail-admin-page .mail-field {
        display: flex;
        flex-direction: column;
        gap: 8px;
    }

    .mail-admin-page .mail-field label {
        font-size: 0.8rem;
        letter-spacing: 0.08em;
        text-transform: uppercase;
        color: rgba(148, 163, 184, 0.78);
    }

    .mail-admin-page .mail-input,
    .mail-admin-page .mail-textarea {
        width: 100%;
        border-radius: 12px;
        border: 1px solid rgba(255, 212, 59, 0.18);
        background: rgba(15, 23, 42, 0.58);
        color: #e2e8f0;
        padding: 12px 14px;
        box-shadow: inset 0 1px 0 rgba(255,255,255,0.02);
    }

    .mail-admin-page .mail-input:focus,
    .mail-admin-page .mail-textarea:focus {
        outline: none;
        border-color: rgba(255, 212, 59, 0.48);
        box-shadow: 0 0 0 3px rgba(255, 212, 59, 0.16);
    }

    .mail-admin-page .mail-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 12px;
        align-items: center;
    }

    .mail-admin-page .btn-primary {
        box-shadow: 0 18px 40px rgba(255, 183, 3, 0.2);
    }

    .mail-admin-page .mail-chip {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 6px 12px;
        border-radius: 999px;
        font-size: 0.76rem;
        letter-spacing: 0.08em;
        text-transform: uppercase;
    }

    .mail-admin-page .mail-chip--active {
        background: rgba(34, 197, 94, 0.18);
        color: #bbf7d0;
    }

    .mail-admin-page .mail-chip--inactive,
    .mail-admin-page .mail-chip--muted {
        background: rgba(148, 163, 184, 0.18);
        color: rgba(226, 232, 240, 0.82);
    }

    .mail-admin-page .table-action {
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }

    .mail-admin-page .qr-block {
        margin-top: 24px;
        display: grid;
        grid-template-columns: minmax(180px, 220px) minmax(0, 1fr);
        gap: 20px;
        align-items: center;
        padding: 20px;
        border-radius: 18px;
        background: linear-gradient(135deg, rgba(255, 212, 59, 0.1), rgba(15, 23, 42, 0.78));
        border: 1px solid rgba(255, 212, 59, 0.18);
    }

    .mail-admin-page .qr-block img {
        width: 100%;
        max-width: 220px;
        border-radius: 16px;
        background: #fff;
        padding: 12px;
    }

    .mail-admin-page .qr-info h3 {
        margin: 0 0 10px;
        color: #f8fafc;
    }

    .mail-admin-page .qr-info p {
        margin: 0 0 8px;
        color: rgba(226, 232, 240, 0.82);
    }

    .mail-admin-page .qr-info code {
        display: inline-block;
        padding: 6px 10px;
        border-radius: 10px;
        background: rgba(15, 23, 42, 0.75);
        color: #fde68a;
    }

    @media (max-width: 720px) {
        .mail-admin-page .qr-block {
            grid-template-columns: 1fr;
        }
    }
</style>
HTML;

admin_portal_layout_start(
    $page_title,
    'helsystem Ticketsystem',
    'Mail-Administration',
    [],
    $headExtras,
    'mail-admin-page'
);
?>
    <div class="portal-subnav">
        <?php include __DIR__ . '/inc/nav.php'; ?>
    </div>

    <?php if (!empty($messages['success']) || !empty($messages['error'])): ?>
        <section class="panel">
            <div class="mail-alerts">
                <?php foreach ($messages['success'] as $success): ?>
                    <div class="admin-alert admin-alert--success"><?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?></div>
                <?php endforeach; ?>
                <?php foreach ($messages['error'] as $error): ?>
                    <div class="admin-alert admin-alert--error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <section class="panel">
        <div class="panel-header__title">
            <?= portal_icon_svg('mail-lock', 'icon heading-icon') ?>
            <span>Mail-Admin Übersicht</span>
        </div>
        <div class="portal-table-wrapper">
            <table class="portal-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Username</th>
                        <th>E-Mail</th>
                        <th>Domain(s)</th>
                        <th>Status</th>
                        <th>2FA</th>
                        <th>Erstellt</th>
                        <th>Letzter Login</th>
                        <th>Aktion</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$admins): ?>
                        <tr>
                            <td colspan="9">Keine Mail-Admins angelegt.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($admins as $admin): ?>
                            <tr>
                                <td><?= (int) $admin['id'] ?></td>
                                <td><?= htmlspecialchars($admin['username'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($admin['email'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($admin['domains'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                                <td>
                                    <?php $isActive = (int) ($admin['is_active'] ?? 0) === 1; ?>
                                    <span class="mail-chip <?= $isActive ? 'mail-chip--active' : 'mail-chip--inactive' ?>">
                                        <?= $isActive ? 'Aktiv' : 'Inaktiv' ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if (($admin['twofa_active'] ?? 'nein') === 'ja'): ?>
                                        <span class="mail-chip mail-chip--active">Aktiv</span>
                                    <?php else: ?>
                                        <span class="mail-chip mail-chip--muted">Aus</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($admin['created_at'] ?? '–', ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= htmlspecialchars($admin['last_login'] ?? '–', ENT_QUOTES, 'UTF-8') ?></td>
                                <td>
                                    <a class="table-action" href="?edit=<?= (int) $admin['id'] ?>#edit">
                                        <?= portal_icon_svg('edit', 'icon') ?>
                                        <span>Bearbeiten</span>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel" id="create">
        <div class="panel-header__title">
            <?= portal_icon_svg('user-plus', 'icon heading-icon') ?>
            <span>Neuen Mail-Admin anlegen</span>
        </div>
        <form method="post" class="mail-grid mail-grid--two">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="create_admin">
            <div class="mail-field">
                <label for="create-username">Username</label>
                <input type="text" id="create-username" name="username" class="mail-input" required>
            </div>
            <div class="mail-field">
                <label for="create-email">E-Mail</label>
                <input type="email" id="create-email" name="email" class="mail-input" required>
            </div>
            <div class="mail-field">
                <label for="create-domain">Domain(s)</label>
                <input type="text" id="create-domain" name="domain" class="mail-input" placeholder="z. B. example.de oder example.de, example.com" required>
            </div>
            <div class="mail-field">
                <label for="create-password">Passwort</label>
                <input type="password" id="create-password" name="password" class="mail-input" required>
            </div>
            <div class="mail-actions" style="grid-column: 1 / -1;">
                <button class="btn-primary" type="submit">
                    <?= portal_icon_svg('check', 'icon') ?>
                    <span>Mail-Admin erstellen</span>
                </button>
            </div>
        </form>
    </section>

    <?php if ($editAdmin): ?>
        <section class="panel" id="edit">
            <div class="panel-header__title">
                <?= portal_icon_svg('edit', 'icon heading-icon') ?>
                <span>Mail-Admin bearbeiten: <?= htmlspecialchars($editAdmin['username'], ENT_QUOTES, 'UTF-8') ?></span>
            </div>

            <form method="post" class="mail-grid mail-grid--two">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="update_admin">
                <input type="hidden" name="admin_id" value="<?= (int) $editAdmin['id'] ?>">
                <div class="mail-field">
                    <label for="edit-username">Username</label>
                    <input type="text" id="edit-username" name="username" class="mail-input" value="<?= htmlspecialchars($editAdmin['username'], ENT_QUOTES, 'UTF-8') ?>" required>
                </div>
                <div class="mail-field">
                    <label for="edit-email">E-Mail</label>
                    <input type="email" id="edit-email" name="email" class="mail-input" value="<?= htmlspecialchars($editAdmin['email'], ENT_QUOTES, 'UTF-8') ?>" required>
                </div>
                <div class="mail-field" style="grid-column: 1 / -1;">
                    <label for="edit-domain">Domain(s)</label>
                    <textarea id="edit-domain" name="domain" rows="2" class="mail-textarea" required><?= htmlspecialchars($editAdmin['domains'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                </div>
                <div class="mail-actions" style="grid-column: 1 / -1;">
                    <button class="btn-primary" type="submit">
                        <?= portal_icon_svg('save', 'icon') ?>
                        <span>Änderungen speichern</span>
                    </button>
                </div>
            </form>

            <form method="post" class="mail-grid" style="margin-top: 20px;">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="change_password">
                <input type="hidden" name="admin_id" value="<?= (int) $editAdmin['id'] ?>">
                <div class="mail-field">
                    <label for="edit-password">Neues Passwort</label>
                    <input type="password" id="edit-password" name="password" class="mail-input" required>
                </div>
                <div class="mail-actions">
                    <button class="btn-ghost" type="submit">
                        <?= portal_icon_svg('unlock', 'icon') ?>
                        <span>Passwort aktualisieren</span>
                    </button>
                </div>
            </form>

            <div class="mail-actions" style="margin-top: 24px;">
                <form method="post">
                    <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="toggle_active">
                    <input type="hidden" name="admin_id" value="<?= (int) $editAdmin['id'] ?>">
                    <button class="btn-outline" type="submit">
                        <?= ((int) ($editAdmin['is_active'] ?? 0) === 1) ? 'Deaktivieren' : 'Aktivieren' ?>
                    </button>
                </form>

                <?php if (($editAdmin['twofa_active'] ?? 'nein') === 'ja'): ?>
                    <form method="post">
                        <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="disable_2fa">
                        <input type="hidden" name="admin_id" value="<?= (int) $editAdmin['id'] ?>">
                        <button class="btn-outline" type="submit">2FA deaktivieren</button>
                    </form>
                <?php else: ?>
                    <form method="post">
                        <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="enable_2fa">
                        <input type="hidden" name="admin_id" value="<?= (int) $editAdmin['id'] ?>">
                        <button class="btn-outline" type="submit">2FA aktivieren</button>
                    </form>
                <?php endif; ?>
            </div>

            <form method="post" class="mail-grid" onsubmit="return confirm('Wirklich löschen?');" style="margin-top: 18px;">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="delete_admin">
                <input type="hidden" name="admin_id" value="<?= (int) $editAdmin['id'] ?>">
                <input type="hidden" name="confirm" value="yes">
                <div class="mail-actions">
                    <button class="btn-danger" type="submit">
                        <?= portal_icon_svg('trash', 'icon') ?>
                        <span>Admin löschen</span>
                    </button>
                </div>
            </form>

            <?php if ($pendingTotp && (int) $editAdmin['id'] === (int) ($activeEditId ?? $editAdmin['id'])): ?>
                <div class="qr-block">
                    <img src="https://chart.googleapis.com/chart?cht=qr&amp;chs=220x220&amp;chl=<?= htmlspecialchars(urlencode($pendingTotp['uri']), ENT_QUOTES, 'UTF-8') ?>" alt="QR-Code für 2FA">
                    <div class="qr-info">
                        <h3>2FA-Setup</h3>
                        <p>Scanne den QR-Code oder nutze den Schlüssel:</p>
                        <p><code><?= htmlspecialchars($pendingTotp['secret'], ENT_QUOTES, 'UTF-8') ?></code></p>
                        <p>Account: <?= htmlspecialchars($pendingTotp['admin']['email'] ?? $pendingTotp['admin']['username'], ENT_QUOTES, 'UTF-8') ?></p>
                    </div>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

<?php admin_portal_layout_end(); ?>
