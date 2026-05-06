<?php
session_start();
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/customer_portal_layout.php';

if (!isset($_SESSION['firma_id'])) {
    header('Location: index.php');
    exit;
}

$firmaId = (int) $_SESSION['firma_id'];
$meldung = '';
$fehler = '';

try {
    $stmtFirma = $pdo->prepare('SELECT id, firmenname, login, email, hat_vertrag, vertrag_name, mail_service, created_at FROM firmen WHERE id = :id LIMIT 1');
    $stmtFirma->execute(['id' => $firmaId]);
    $firma = $stmtFirma->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $firma = null;
}

if (!$firma) {
    customer_portal_layout_start('Profil – helsystem', 'Kundenportal');
    customer_portal_render_nav();
    echo '<section class="panel"><div class="admin-alert admin-alert--error">Firmendaten konnten nicht geladen werden.</div></section>';
    customer_portal_layout_end();
    exit;
}

$kontaktEmail = trim((string)($firma['email'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $kontaktEmail = trim((string)($_POST['kontakt_email'] ?? ''));

    if ($kontaktEmail === '' || !filter_var($kontaktEmail, FILTER_VALIDATE_EMAIL)) {
        $fehler = 'Bitte geben Sie eine gültige Kontakt-E-Mail-Adresse ein.';
    } else {
        try {
            $update = $pdo->prepare('UPDATE firmen SET email = :email WHERE id = :id');
            $update->execute([
                'email' => $kontaktEmail,
                'id'    => $firmaId,
            ]);
            $firma['email'] = $kontaktEmail;
            $_SESSION['email'] = $kontaktEmail;
            $_SESSION['benutzer_email'] = $kontaktEmail;
            $meldung = 'Kontaktadresse erfolgreich aktualisiert.';
        } catch (PDOException $e) {
            $fehler = 'Die Kontaktadresse konnte nicht gespeichert werden.';
        }
    }
}

try {
    $stmtAccess = $pdo->prepare('SELECT email, role, twofa_enabled, twofa_method, updated_at FROM invoice_access_emails WHERE kunde_id = :id AND is_active = 1 ORDER BY email');
    $stmtAccess->execute(['id' => $firmaId]);
    $zugriffe = $stmtAccess->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $zugriffe = [];
}

$hasContract = ((int) ($firma['hat_vertrag'] ?? 0) === 1);
$vertragStatus = $hasContract ? 'Aktiver Wartungsvertrag' : 'Kein Wartungsvertrag';
$vertragHinweis = $firma['vertrag_name'] ? $firma['vertrag_name'] : ($hasContract ? 'Individuelle Vereinbarung' : 'Standardabrechnung');
$hasMailService = (($firma['mail_service'] ?? 'nein') === 'ja');
$mailService = $hasMailService ? 'Mailservice aktiv' : 'Mailservice inaktiv';
$mitgliedSeit = $firma['created_at'] ? (new DateTimeImmutable($firma['created_at']))->format('d.m.Y') : 'unbekannt';

$profileStyles = <<<'HTML'
    <style>
        .profile-page .panel-header__title span {
            display: inline-flex;
            flex-direction: column;
        }

        .profile-page .panel-header__title strong {
            font-size: clamp(1.4rem, 2.4vw, 1.8rem);
            font-weight: 500;
            text-shadow: 0 0 18px rgba(255, 212, 59, 0.16);
        }

        .profile-page .panel-header__title small {
            color: rgba(148, 163, 184, 0.75);
            font-size: 0.95rem;
            letter-spacing: 0.05em;
        }

        .profile-summary .summary-card .value {
            font-size: 1.3rem;
        }

        .profile-summary .summary-card--highlight {
            border-color: rgba(255, 212, 59, 0.28);
            background: linear-gradient(135deg, rgba(255, 212, 59, 0.12), rgba(15, 23, 42, 0.8));
        }

        .profile-summary .summary-card--negative {
            border-color: rgba(248, 113, 113, 0.32);
            background: linear-gradient(135deg, rgba(248, 113, 113, 0.16), rgba(69, 10, 10, 0.32) 24%, rgba(15, 23, 42, 0.82));
            box-shadow: 0 0 24px rgba(248, 113, 113, 0.14);
        }

        .profile-summary .summary-card--negative .value,
        .profile-summary .summary-card--negative .card-icon,
        .profile-summary .summary-card--negative .label {
            color: #fca5a5;
            text-shadow: 0 0 10px rgba(248, 113, 113, 0.16);
        }

        .profile-form {
            display: grid;
            gap: 20px;
        }

        .profile-form .form-grid {
            display: grid;
            gap: 18px;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
        }

        .profile-form label {
            display: block;
            font-size: 0.82rem;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: rgba(148, 163, 184, 0.75);
            margin-bottom: 6px;
        }

        .profile-form input {
            width: 100%;
            padding: 12px 14px;
            border-radius: 12px;
            border: 1px solid rgba(148, 163, 184, 0.22);
            background: rgba(15, 23, 42, 0.55);
            color: #e2e8f0;
        }

        .profile-form input:focus {
            border-color: rgba(255, 212, 59, 0.48);
            box-shadow: 0 0 0 1px rgba(255, 212, 59, 0.16), 0 0 18px rgba(255, 183, 3, 0.14);
            outline: none;
        }

        .profile-form .form-actions {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
        }

        .profile-form .form-actions button {
            padding: 10px 18px;
            border-radius: 14px;
            border: none;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            background: linear-gradient(135deg, rgba(255, 212, 59, 0.95), rgba(255, 123, 0, 0.94));
            color: #111827;
            box-shadow: 0 18px 40px rgba(255, 183, 3, 0.2);
            transition: transform 0.2s ease;
        }

        .profile-form .form-actions button:hover {
            transform: translateY(-1px);
        }

        .profile-form .form-actions a {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            color: rgba(148, 163, 184, 0.85);
            text-decoration: none;
            font-weight: 600;
        }

        .profile-form .form-actions a:hover {
            color: #f8fafc;
        }

        .profile-table th:nth-child(3),
        .profile-table td:nth-child(3) {
            white-space: nowrap;
        }
    </style>
HTML;

customer_portal_layout_start(
    'Profil – helsystem',
    'Kundenportal',
    [],
    $profileStyles,
    'profile-page',
    'users'
);

customer_portal_render_nav();

if ($meldung !== '') {
    echo '<section class="panel"><div class="admin-alert admin-alert--success">' . htmlspecialchars($meldung, ENT_QUOTES, 'UTF-8') . '</div></section>';
}

if ($fehler !== '') {
    echo '<section class="panel"><div class="admin-alert admin-alert--error">' . htmlspecialchars($fehler, ENT_QUOTES, 'UTF-8') . '</div></section>';
}

$summaryCards = [
    [
        'icon' => 'business',
        'label' => 'Firma',
        'value' => $firma['firmenname'] ?? '',
        'trend' => 'Mitglied seit ' . $mitgliedSeit,
        'class' => 'summary-card--highlight',
    ],
    [
        'icon' => 'shield',
        'label' => 'Kundennummer',
        'value' => $firma['login'] ?? '',
        'trend' => 'Nutzen Sie diese Nummer für den Login',
        'class' => '',
    ],
    [
        'icon' => 'file-text',
        'label' => 'Vertragsstatus',
        'value' => $vertragStatus,
        'trend' => $vertragHinweis,
        'class' => $hasContract ? '' : 'summary-card--negative',
    ],
    [
        'icon' => 'mail',
        'label' => 'Mailservice',
        'value' => $mailService,
        'trend' => 'Aktuelle Zusatzdienste',
        'class' => $hasMailService ? '' : 'summary-card--negative',
    ],
];
?>
<section class="panel panel--flat portal-summary profile-summary">
    <div class="panel-header panel-header--stacked">
        <h1 class="panel-header__title">
            <?= portal_icon_svg('users', 'icon heading-icon') ?>
            <span>
                <strong>Profil &amp; Kundendaten</strong>
                <small>Ihre Stammdaten im Überblick</small>
            </span>
        </h1>
    </div>
    <div class="summary-grid">
        <?php foreach ($summaryCards as $card): ?>
            <div class="summary-card <?= htmlspecialchars($card['class'], ENT_QUOTES, 'UTF-8') ?>">
                <div class="card-header">
                    <?= portal_icon_svg($card['icon'], 'icon card-icon') ?>
                    <span class="label"><?= htmlspecialchars($card['label'], ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <span class="value"><?= htmlspecialchars($card['value'], ENT_QUOTES, 'UTF-8') ?></span>
                <span class="trend"><?= htmlspecialchars($card['trend'], ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<section class="panel">
    <div class="panel-header panel-header--stacked">
        <h2 class="panel-header__title">
            <?= portal_icon_svg('mail', 'icon heading-icon') ?>
            <span>Kontaktadresse aktualisieren</span>
        </h2>
        <p>Passen Sie die E-Mail-Adresse an, die wir für Rückfragen und Benachrichtigungen verwenden.</p>
    </div>
    <form method="post" class="profile-form">
        <div class="form-grid">
            <div>
                <label for="kontakt_email">Kontakt-E-Mail</label>
                <input type="email" id="kontakt_email" name="kontakt_email" value="<?= htmlspecialchars($kontaktEmail, ENT_QUOTES, 'UTF-8') ?>" required>
            </div>
            <div>
                <label>Firmenname</label>
                <input type="text" value="<?= htmlspecialchars($firma['firmenname'] ?? '', ENT_QUOTES, 'UTF-8') ?>" disabled>
            </div>
            <div>
                <label>Kundennummer</label>
                <input type="text" value="<?= htmlspecialchars($firma['login'] ?? '', ENT_QUOTES, 'UTF-8') ?>" disabled>
            </div>
        </div>
        <div class="form-actions">
            <button type="submit">
                <?= portal_icon_svg('save') ?>
                <span>Änderungen speichern</span>
            </button>
            <a href="invoices/2fa_settings.php">
                <?= portal_icon_svg('shield') ?>
                <span>2FA verwalten</span>
            </a>
        </div>
    </form>
</section>

<section class="panel">
    <div class="panel-header">
        <h2 class="panel-header__title">
            <?= portal_icon_svg('mail-lock', 'icon heading-icon') ?>
            <span>Autorisierte Rechnungszugänge</span>
        </h2>
    </div>
    <div class="portal-table-wrapper">
        <table class="portal-table profile-table">
            <thead>
                <tr>
                    <th>E-Mail</th>
                    <th>Rolle</th>
                    <th>2FA-Status</th>
                    <th>Aktualisiert</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($zugriffe): ?>
                    <?php foreach ($zugriffe as $zugriff): ?>
                        <?php
                            $zweiFA = ((int)($zugriff['twofa_enabled'] ?? 0) === 1)
                                ? (($zugriff['twofa_method'] ?? '') === 'totp' ? 'Aktiv (App)' : 'Aktiv (E-Mail)')
                                : 'Nicht aktiviert';
                            $updatedAt = $zugriff['updated_at'] ?? null;
                            if ($updatedAt) {
                                try {
                                    $updatedAt = (new DateTimeImmutable($updatedAt))->format('d.m.Y H:i');
                                } catch (Exception $e) {
                                    $updatedAt = $zugriff['updated_at'];
                                }
                            } else {
                                $updatedAt = '–';
                            }
                        ?>
                        <tr>
                            <td><?= htmlspecialchars($zugriff['email'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars(ucfirst($zugriff['role'] ?? 'view'), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($zweiFA, ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars($updatedAt, ENT_QUOTES, 'UTF-8') ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="4">Keine zusätzlichen Rechnungszugänge hinterlegt.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php customer_portal_layout_end();
