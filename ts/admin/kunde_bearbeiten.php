<?php

declare(strict_types=1);

session_start();
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/lexware.php';
require_once __DIR__ . '/inc/portal_layout.php';

ensureLexwareCustomerColumn($pdo);

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

function ensureCustomerContactColumns(PDO $pdo): void
{
    $columns = [
        'strasse_hausnummer' => "ALTER TABLE firmen ADD COLUMN strasse_hausnummer VARCHAR(190) NULL AFTER email",
        'plz' => "ALTER TABLE firmen ADD COLUMN plz VARCHAR(20) NULL AFTER strasse_hausnummer",
        'ort' => "ALTER TABLE firmen ADD COLUMN ort VARCHAR(120) NULL AFTER plz",
        'telefon' => "ALTER TABLE firmen ADD COLUMN telefon VARCHAR(50) NULL AFTER ort",
    ];

    foreach ($columns as $column => $sql) {
        $stmt = $pdo->prepare('SHOW COLUMNS FROM firmen LIKE :column');
        $stmt->execute(['column' => $column]);
        if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
            $pdo->exec($sql);
        }
    }
}

function ensureCustomerContractColumns(PDO $pdo): void
{
    $columns = [
        'hat_vertrag' => "ALTER TABLE firmen ADD COLUMN hat_vertrag TINYINT(1) NOT NULL DEFAULT 0 AFTER passwort",
        'vertrag_name' => "ALTER TABLE firmen ADD COLUMN vertrag_name VARCHAR(100) NULL AFTER hat_vertrag",
    ];

    foreach ($columns as $column => $sql) {
        $stmt = $pdo->prepare('SHOW COLUMNS FROM firmen LIKE :column');
        $stmt->execute(['column' => $column]);
        if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
            $pdo->exec($sql);
        }
    }
}

function lexwareReadValue(array $source, array $paths): string
{
    foreach ($paths as $path) {
        $cursor = $source;
        $valid = true;
        foreach ($path as $segment) {
            if (!is_array($cursor) || !array_key_exists($segment, $cursor)) {
                $valid = false;
                break;
            }
            $cursor = $cursor[$segment];
        }

        if ($valid && is_scalar($cursor)) {
            $value = trim((string) $cursor);
            if ($value !== '') {
                return $value;
            }
        }
    }

    return '';
}

function lexwareExtractCustomerNumber(array $contact): string
{
    return lexwareReadValue($contact, [
        ['roles', 'customer', 'number'],
        ['customerNumber'],
        ['company', 'customerNumber'],
        ['organization', 'customerNumber'],
    ]);
}

function lexwarePayloadContacts(array $payload): array
{
    if (isset($payload['content']) && is_array($payload['content'])) {
        return $payload['content'];
    }
    if (array_is_list($payload)) {
        return $payload;
    }
    return isset($payload['id']) ? [$payload] : [];
}

function lexwareNormalizeMatchValue(string $value): string
{
    $value = trim($value);
    if ($value === '') {
        return '';
    }

    $value = preg_replace('/\s+/u', ' ', $value) ?? $value;
    $value = mb_strtolower($value, 'UTF-8');
    $value = str_replace(['ä', 'ö', 'ü', 'ß'], ['ae', 'oe', 'ue', 'ss'], $value);
    $value = preg_replace('/[^\p{L}\p{N}]+/u', '', $value) ?? $value;

    return $value;
}

function lexwareExtractContactName(array $contact): string
{
    $companyName = lexwareReadValue($contact, [['company', 'name'], ['organization', 'name'], ['name']]);
    if ($companyName !== '') {
        return $companyName;
    }

    $firstName = lexwareReadValue($contact, [['person', 'firstName']]);
    $lastName = lexwareReadValue($contact, [['person', 'lastName']]);
    return trim($firstName . ' ' . $lastName);
}

function lexwareFindContactByCustomerNumber(array $payload, string $kundennummer): ?array
{
    $target = trim($kundennummer);
    if ($target === '') {
        return null;
    }

    foreach (lexwarePayloadContacts($payload) as $contact) {
        if (!is_array($contact)) {
            continue;
        }

        $number = lexwareExtractCustomerNumber($contact);
        if ($number !== '' && strcasecmp($number, $target) === 0) {
            return $contact;
        }
    }

    return null;
}

function lexwareFindContactByCompanyName(array $payload, string $companyName): ?array
{
    $target = lexwareNormalizeMatchValue($companyName);
    if ($target === '') {
        return null;
    }

    $matches = [];
    foreach (lexwarePayloadContacts($payload) as $contact) {
        if (!is_array($contact)) {
            continue;
        }

        $candidate = lexwareNormalizeMatchValue(lexwareExtractContactName($contact));
        if ($candidate !== '' && $candidate === $target) {
            $matches[] = $contact;
        }
    }

    return count($matches) === 1 ? $matches[0] : null;
}

ensureCustomerContactColumns($pdo);
ensureCustomerContractColumns($pdo);

$firma_id = (int) ($_GET['id'] ?? 0);
$meldung = '';
$meldungTyp = 'success';

if ($firma_id === 0) {
    header('Location: kunden_liste.php?fehler=' . urlencode('Kunden-ID fehlt.'));
    exit;
}

$stmt = $pdo->prepare('SELECT * FROM firmen WHERE id = :id LIMIT 1');
$stmt->execute(['id' => $firma_id]);
$firma = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$firma) {
    header('Location: kunden_liste.php?fehler=' . urlencode('Kunde nicht gefunden.'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $firmenname = trim((string) ($_POST['firmenname'] ?? ''));
    $kundennummer = trim((string) ($_POST['kundennummer'] ?? ''));
    $lexwareCustomerNumber = trim((string) ($_POST['lexware_customer_number'] ?? ''));
    $lexwareLookupNumber = $lexwareCustomerNumber !== '' ? $lexwareCustomerNumber : $kundennummer;
    $email = trim((string) ($_POST['email'] ?? ''));
    $strasse = trim((string) ($_POST['strasse_hausnummer'] ?? ''));
    $plz = trim((string) ($_POST['plz'] ?? ''));
    $ort = trim((string) ($_POST['ort'] ?? ''));
    $telefon = trim((string) ($_POST['telefon'] ?? ''));
    $neues_passwort = trim((string) ($_POST['passwort'] ?? ''));
    $mail_service = isset($_POST['mail_service']) && $_POST['mail_service'] === 'ja' ? 'ja' : 'nein';
    $hatVertrag = isset($_POST['hat_vertrag']) ? 1 : 0;

    if (isset($_POST['lexware_fetch'])) {
        if ($lexwareLookupNumber === '') {
            $meldung = 'Bitte zuerst eine Lexware-Kundennummer oder Kundennummer eintragen.';
            $meldungTyp = 'error';
        } elseif (!lexware_is_configured()) {
            $meldung = 'Lexware Office ist nicht konfiguriert.';
            $meldungTyp = 'error';
        } else {
            $response = lexware_request('GET', 'contacts');
            $status = (int) ($response['status'] ?? 500);
            $payload = (array) ($response['decoded'] ?? []);
            $contact = lexwareFindContactByCustomerNumber($payload, $lexwareLookupNumber);
            $matchedByName = false;

            if (!is_array($contact)) {
                $companyLookup = $firmenname !== '' ? $firmenname : (string) ($firma['firmenname'] ?? '');
                $contact = lexwareFindContactByCompanyName($payload, $companyLookup);
                $matchedByName = is_array($contact);
            }

            if ($status === 429) {
                $meldung = 'Lexware Office blockt gerade kurz wegen Rate-Limit. Bitte in 10–20 Sekunden erneut versuchen.';
                $meldungTyp = 'error';
            } elseif ($status >= 200 && $status < 300 && is_array($contact)) {
                $resolvedLexwareNumber = lexwareExtractCustomerNumber($contact);
                $firma['firmenname'] = lexwareReadValue($contact, [['company', 'name'], ['organization', 'name'], ['name']]) ?: (string) ($firma['firmenname'] ?? '');
                $firma['email'] = lexwareReadValue($contact, [['emailAddresses', 'business', 0], ['emailAddresses', 'office', 0], ['emailAddresses', 'private', 0], ['emailAddress']]) ?: (string) ($firma['email'] ?? '');
                $firma['telefon'] = lexwareReadValue($contact, [['phoneNumbers', 'business', 0], ['phoneNumbers', 'office', 0], ['phoneNumbers', 'private', 0], ['phoneNumber']]) ?: (string) ($firma['telefon'] ?? '');
                $firma['strasse_hausnummer'] = lexwareReadValue($contact, [['addresses', 'billing', 0, 'street'], ['billingAddress', 'street'], ['address', 'street']]) ?: (string) ($firma['strasse_hausnummer'] ?? '');
                $firma['plz'] = lexwareReadValue($contact, [['addresses', 'billing', 0, 'zip'], ['billingAddress', 'zip'], ['address', 'zip']]) ?: (string) ($firma['plz'] ?? '');
                $firma['ort'] = lexwareReadValue($contact, [['addresses', 'billing', 0, 'city'], ['billingAddress', 'city'], ['address', 'city']]) ?: (string) ($firma['ort'] ?? '');
                $firma['login'] = $kundennummer !== '' ? $kundennummer : (string) ($firma['login'] ?? $lexwareLookupNumber);
                $firma['lexware_customer_number'] = $resolvedLexwareNumber !== '' ? $resolvedLexwareNumber : $lexwareLookupNumber;
                $meldung = $matchedByName && $resolvedLexwareNumber !== '' && strcasecmp($resolvedLexwareNumber, $lexwareLookupNumber) !== 0
                    ? 'Kundendaten aus Lexware geladen. Die Lexware-Kundennummer wurde auf ' . $resolvedLexwareNumber . ' korrigiert – bitte speichern.'
                    : 'Kundendaten aus Lexware geladen. Bitte speichern.';
                $meldungTyp = 'success';
            } else {
                $meldung = 'Kein passender Lexware-Kunde gefunden – weder über Kundennummer noch über Firmennamen.';
                $meldungTyp = 'error';
            }
        }
    } else {
        if ($firmenname === '' || $kundennummer === '' || $email === '') {
            $meldung = 'Bitte fülle alle Pflichtfelder aus.';
            $meldungTyp = 'error';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $meldung = 'Ungültige E-Mail-Adresse.';
            $meldungTyp = 'error';
        } else {
            $sql = 'UPDATE firmen SET firmenname = :firmenname, login = :login, lexware_customer_number = :lexware_customer_number, email = :email, strasse_hausnummer = :strasse_hausnummer, plz = :plz, ort = :ort, telefon = :telefon, mail_service = :mail_service, hat_vertrag = :hat_vertrag';
            $params = [
                'firmenname' => $firmenname,
                'login' => $kundennummer,
                'lexware_customer_number' => $lexwareCustomerNumber !== '' ? $lexwareCustomerNumber : null,
                'email' => $email,
                'strasse_hausnummer' => $strasse !== '' ? $strasse : null,
                'plz' => $plz !== '' ? $plz : null,
                'ort' => $ort !== '' ? $ort : null,
                'telefon' => $telefon !== '' ? $telefon : null,
                'mail_service' => $mail_service,
                'hat_vertrag' => $hatVertrag,
                'id' => $firma_id,
            ];

            if ($neues_passwort !== '') {
                $sql .= ', passwort = :passwort';
                $params['passwort'] = password_hash($neues_passwort, PASSWORD_DEFAULT);
            }
            $sql .= ' WHERE id = :id';

            try {
                $updateStmt = $pdo->prepare($sql);
                if ($updateStmt->execute($params)) {
                    $meldung = 'Kundeninformationen erfolgreich aktualisiert.';
                    $meldungTyp = 'success';
                    $stmt = $pdo->prepare('SELECT * FROM firmen WHERE id = :id LIMIT 1');
                    $stmt->execute(['id' => $firma_id]);
                    $firma = $stmt->fetch(PDO::FETCH_ASSOC) ?: $firma;
                } else {
                    $meldung = 'Fehler beim Aktualisieren der Kundeninformationen.';
                    $meldungTyp = 'error';
                }
            } catch (PDOException $e) {
                $meldung = $e->getCode() === '23000'
                    ? 'Kundennummer, Lexware-Kundennummer oder E-Mail wird bereits verwendet.'
                    : 'Datenbankfehler beim Speichern.';
                $meldungTyp = 'error';
            }
        }
    }
}

$page_title = 'Kunde bearbeiten – helsystem';
$formStyles = <<<'HTML'
<style>
    .customer-edit-page .summary-grid {
        margin-top: 8px;
    }

    .customer-edit-page .summary-card--highlight {
        border-color: rgba(250, 204, 21, 0.28);
        background: linear-gradient(135deg, rgba(250, 204, 21, 0.12), rgba(15, 23, 42, 0.82));
    }

    .customer-edit-page .customer-form {
        display: grid;
        gap: 24px;
    }

    .customer-edit-page .customer-form-grid {
        display: grid;
        gap: 18px;
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .customer-edit-page .field-full,
    .customer-edit-page .field-actions {
        grid-column: 1 / -1;
    }

    .customer-edit-page .customer-form label {
        display: block;
        margin-bottom: 6px;
        font-size: 0.82rem;
        letter-spacing: 0.08em;
        text-transform: uppercase;
        color: #fde68a;
        text-shadow: 0 0 6px rgba(250, 204, 21, 0.18);
    }

    .customer-edit-page .customer-form input[type="text"],
    .customer-edit-page .customer-form input[type="email"],
    .customer-edit-page .customer-form input[type="password"] {
        width: 100%;
        padding: 12px 14px;
        border-radius: 12px;
        border: 1px solid rgba(94, 234, 212, 0.22);
        background: rgba(8, 12, 24, 0.74);
        color: #f8fafc;
        box-shadow: inset 0 1px 0 rgba(255,255,255,0.02);
    }

    .customer-edit-page .customer-form input[type="text"]:focus,
    .customer-edit-page .customer-form input[type="email"]:focus,
    .customer-edit-page .customer-form input[type="password"]:focus {
        border-color: rgba(56, 189, 248, 0.72);
        outline: none;
        box-shadow: 0 0 0 1px rgba(56, 189, 248, 0.18), 0 0 18px rgba(56, 189, 248, 0.16);
    }

    .customer-edit-page .field-hint {
        margin: 8px 0 0;
        color: rgba(226, 232, 240, 0.72);
        font-size: 0.9rem;
    }

    .customer-edit-page .checkbox-label {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        font-size: 0.92rem;
        color: #e2e8f0;
    }

    .customer-edit-page .checkbox-label input {
        width: 18px;
        height: 18px;
        accent-color: #38bdf8;
    }

    .customer-edit-page .form-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 12px;
        margin-top: 8px;
    }

    .customer-edit-page .btn-lexware {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        padding: 10px 18px;
        border-radius: 14px;
        border: 1px solid rgba(250, 204, 21, 0.24);
        background: rgba(250, 204, 21, 0.08);
        color: #fde68a;
        cursor: pointer;
        font-weight: 600;
    }

    .customer-edit-page .btn-lexware:hover {
        background: rgba(250, 204, 21, 0.14);
    }

    @media (max-width: 900px) {
        .customer-edit-page .customer-form-grid {
            grid-template-columns: 1fr;
        }
    }
</style>
HTML;

admin_portal_layout_start(
    $page_title,
    'helsystem Ticketsystem',
    'Kundenverwaltung',
    [],
    $formStyles,
    'customer-edit-page',
    'business'
);
?>
<div class="portal-subnav"><?php include __DIR__ . '/inc/nav.php'; ?></div>

<?php if ($meldung !== ''): ?>
    <section class="panel">
        <div class="admin-alert admin-alert--<?= $meldungTyp === 'error' ? 'error' : 'success' ?>"><?= htmlspecialchars($meldung, ENT_QUOTES, 'UTF-8') ?></div>
    </section>
<?php endif; ?>

<section class="panel panel--flat portal-summary">
    <div class="panel-header panel-header--stacked">
        <h1 class="panel-header__title">
            <?= portal_icon_svg('business', 'icon heading-icon') ?>
            <span>
                <strong><?= htmlspecialchars((string) ($firma['firmenname'] ?? 'Kunde'), ENT_QUOTES, 'UTF-8') ?></strong>
                <small>Kunde bearbeiten · Lexware Office · Zugangsdaten</small>
            </span>
        </h1>
        <p>Hier pflegen Sie Login, Kontakt- und Lexware-Daten auf einer gemeinsamen Preview-2-Fläche statt im alten Formular-Matsch.</p>
    </div>
    <div class="summary-grid">
        <div class="summary-card summary-card--highlight">
            <div class="card-header"><?= portal_icon_svg('shield', 'icon card-icon') ?><span class="label">Kundennummer</span></div>
            <span class="value"><?= htmlspecialchars((string) ($firma['login'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></span>
            <span class="trend">Portal-Login des Kunden</span>
        </div>
        <div class="summary-card">
            <div class="card-header"><?= portal_icon_svg('domain', 'icon card-icon') ?><span class="label">Lexware</span></div>
            <span class="value"><?= htmlspecialchars((string) (($firma['lexware_customer_number'] ?? '') !== '' ? $firma['lexware_customer_number'] : 'Nicht verknüpft'), ENT_QUOTES, 'UTF-8') ?></span>
            <span class="trend">Externe Kundennummer für den Datenabgleich</span>
        </div>
        <div class="summary-card">
            <div class="card-header"><?= portal_icon_svg('mail', 'icon card-icon') ?><span class="label">Kontakt</span></div>
            <span class="value"><?= htmlspecialchars((string) ($firma['email'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></span>
            <span class="trend">Primäre Ansprechpartner-Adresse</span>
        </div>
        <div class="summary-card">
            <div class="card-header"><?= portal_icon_svg('activity', 'icon card-icon') ?><span class="label">Mail-Service</span></div>
            <span class="value"><?= (($firma['mail_service'] ?? 'nein') === 'ja') ? 'Aktiv' : 'Inaktiv' ?></span>
            <span class="trend">Zusatzleistung für den Kunden</span>
        </div>
    </div>
</section>

<section class="panel">
    <div class="panel-header panel-header--stacked">
        <h2 class="panel-header__title">
            <?= portal_icon_svg('edit', 'icon heading-icon') ?>
            <span>
                <strong>Stammdaten &amp; Verknüpfungen</strong>
                <small>Lexware-Abruf wieder angebunden</small>
            </span>
        </h2>
        <p>Die Lexware-Nummer bleibt separat gespeichert. Der Abruf sucht zuerst per Lexware-/Portal-Kundennummer und fällt bei veralteten Zuordnungen zusätzlich auf den Firmennamen zurück.</p>
    </div>

    <form method="post" class="customer-form">
        <div class="customer-form-grid">
            <div>
                <label for="firmenname">Firmenname</label>
                <input type="text" id="firmenname" name="firmenname" value="<?= htmlspecialchars((string) ($firma['firmenname'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
            </div>
            <div>
                <label for="kundennummer">Portal-Kundennummer</label>
                <input type="text" id="kundennummer" name="kundennummer" value="<?= htmlspecialchars((string) ($firma['login'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
            </div>
            <div>
                <label for="lexware_customer_number">Lexware-Kundennummer</label>
                <input type="text" id="lexware_customer_number" name="lexware_customer_number" value="<?= htmlspecialchars((string) ($firma['lexware_customer_number'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="z. B. 10000">
                <p class="field-hint">Diese Nummer wird für den Lexware-Office-Abgleich verwendet.</p>
            </div>
            <div class="field-actions">
                <button type="submit" name="lexware_fetch" value="1" class="btn-lexware" formnovalidate>
                    <?= portal_icon_svg('refresh-cw', 'icon') ?>
                    <span>Kundendaten aus Lexware abrufen</span>
                </button>
            </div>
            <div>
                <label for="email">E-Mail</label>
                <input type="email" id="email" name="email" value="<?= htmlspecialchars((string) ($firma['email'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
            </div>
            <div>
                <label for="telefon">Telefon</label>
                <input type="text" id="telefon" name="telefon" value="<?= htmlspecialchars((string) ($firma['telefon'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div>
                <label for="strasse_hausnummer">Straße &amp; Hausnummer</label>
                <input type="text" id="strasse_hausnummer" name="strasse_hausnummer" value="<?= htmlspecialchars((string) ($firma['strasse_hausnummer'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div>
                <label for="plz">PLZ</label>
                <input type="text" id="plz" name="plz" value="<?= htmlspecialchars((string) ($firma['plz'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div>
                <label for="ort">Ort</label>
                <input type="text" id="ort" name="ort" value="<?= htmlspecialchars((string) ($firma['ort'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
            </div>
            <div>
                <label for="passwort">Neues Passwort (optional)</label>
                <input type="password" id="passwort" name="passwort" autocomplete="new-password">
            </div>
            <div class="field-full">
                <label class="checkbox-label" for="mail_service">
                    <input type="checkbox" id="mail_service" name="mail_service" value="ja" <?= (($firma['mail_service'] ?? 'nein') === 'ja') ? 'checked' : '' ?>>
                    Mail-Service aktiv
                </label>
            </div>
            <div class="field-full">
                <label class="checkbox-label" for="hat_vertrag">
                    <input type="checkbox" id="hat_vertrag" name="hat_vertrag" value="1" <?= ((int) ($firma['hat_vertrag'] ?? 0) === 1) ? 'checked' : '' ?>>
                    Wartungsvertrag aktiv
                </label>
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn-primary">
                <?= portal_icon_svg('save', 'icon') ?>
                <span>Änderungen speichern</span>
            </button>
            <a class="btn-ghost" href="kunden_liste.php">
                <?= portal_icon_svg('arrow-left', 'icon') ?>
                <span>Zurück zur Übersicht</span>
            </a>
        </div>
    </form>
</section>

<?php admin_portal_layout_end();
