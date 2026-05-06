<?php
session_start();
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/functions.php';
require_once __DIR__ . '/inc/portal_layout.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

$fehler = '';

$stmt_firmen = $pdo->query('SELECT id, firmenname FROM firmen ORDER BY firmenname ASC');
$firmen = $stmt_firmen->fetchAll();


$firma_id = $_POST['firma_id'] ?? 0;
$ersteller_name = trim($_POST['ersteller_name'] ?? '');
$ersteller_email = trim($_POST['ersteller_email'] ?? '');
$telefon = trim($_POST['telefon'] ?? '');
$raum = trim($_POST['raum'] ?? '');
$pc_name = trim($_POST['pc_name'] ?? '');
$prioritaet = trim($_POST['prioritaet'] ?? '');
$kategorie = trim($_POST['kategorie'] ?? '');
$abrechnungsart = trim($_POST['abrechnungsart'] ?? '');
$beschreibung = trim($_POST['beschreibung'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $firma_id = (int) ($_POST['firma_id'] ?? 0);
    $ersteller_name = trim($_POST['ersteller_name'] ?? '');
    $ersteller_email = trim($_POST['ersteller_email'] ?? '');
    $telefon = trim($_POST['telefon'] ?? '');
    $raum = trim($_POST['raum'] ?? '');
    $pc_name = trim($_POST['pc_name'] ?? '');
    $prioritaet = trim($_POST['prioritaet'] ?? '');
    $kategorie = trim($_POST['kategorie'] ?? '');
    $abrechnungsart = trim($_POST['abrechnungsart'] ?? '');
    $beschreibung = trim($_POST['beschreibung'] ?? '');

    $gueltigeAbrechnungsarten = ['kulanz', 'wartungsvertrag', 'separat'];

    if (empty($firma_id) || $ersteller_name === '' || $ersteller_email === '' || $raum === '' || $prioritaet === '' || $kategorie === '' || $abrechnungsart === '' || $beschreibung === '') {
        $fehler = 'Bitte fülle alle Pflichtfelder aus.';
    } elseif (!filter_var($ersteller_email, FILTER_VALIDATE_EMAIL)) {
        $fehler = 'Bitte gib eine gültige E-Mail-Adresse für den Ersteller ein.';
    } elseif (!in_array($abrechnungsart, $gueltigeAbrechnungsarten, true)) {
        $fehler = 'Bitte wähle eine gültige Abrechnungsart.';
    } else {
        $stmt_insert = $pdo->prepare("INSERT INTO tickets (firma_id, ersteller_name, ersteller_email, telefon, raum, pc_name, kategorie, prioritaet, abrechnungsart, beschreibung, status, created_at, updated_at) VALUES (:firma_id, :ersteller_name, :ersteller_email, :telefon, :raum, :pc_name, :kategorie, :prioritaet, :abrechnungsart, :beschreibung, 'offen', NOW(), NOW())");

        if ($stmt_insert->execute([
            'firma_id'       => $firma_id,
            'ersteller_name' => $ersteller_name,
            'ersteller_email'=> $ersteller_email,
            'telefon'        => $telefon,
            'raum'           => $raum,
            'pc_name'        => $pc_name,
            'kategorie'      => $kategorie,
            'prioritaet'     => $prioritaet,
            'abrechnungsart' => $abrechnungsart,
            'beschreibung'   => $beschreibung,
        ])) {
            $ticket_id = $pdo->lastInsertId();

            $stmt_firma = $pdo->prepare('SELECT firmenname, login FROM firmen WHERE id = :id LIMIT 1');
            $stmt_firma->execute(['id' => $firma_id]);
            $firma_data = $stmt_firma->fetch(PDO::FETCH_ASSOC);

            $firmenname = $firma_data['firmenname'] ?? 'Unbekannte Firma';
            $kunden_login = $firma_data['login'] ?? '';
            $customerTicketUrl = rtrim((string) SITE_URL, '/') . '/ts/ticket_details.php?id=' . $ticket_id;
            $adminTicketUrl = rtrim((string) SITE_URL, '/') . '/ts/admin/ticket_manage.php?id=' . $ticket_id;

            $details = [
                'Firma: ' . $firmenname,
                'Kategorie: ' . $kategorie,
                'Priorität: ' . $prioritaet,
                'Abrechnungsart: ' . $abrechnungsart,
            ];
            if (!empty($telefon)) {
                $details[] = 'Telefon: ' . $telefon;
            }
            if (!empty($raum)) {
                $details[] = 'Raum: ' . $raum;
            }
            if (!empty($pc_name)) {
                $details[] = 'PC-Name: ' . $pc_name;
            }
            if ($kunden_login !== '') {
                $details[] = 'Kundennummer/Login: ' . $kunden_login;
            }

            $detailsHtml = '<ul>' . implode('', array_map(static function (string $detail): string {
                return '<li>' . htmlspecialchars($detail, ENT_QUOTES, 'UTF-8') . '</li>';
            }, $details)) . '</ul>';
            $detailsText = implode("\n", $details);

            notifyTicketStakeholders(
                (int) $ticket_id,
                'Ticket durch Admin erstellt',
                $kategorie,
                $beschreibung,
                'Offen',
                $_SESSION['admin_nutzer'] ?? 'Administrator',
                'Admin',
                $ersteller_email,
                $ersteller_name,
                $customerTicketUrl,
                $adminTicketUrl,
                $detailsHtml,
                $detailsText,
                true,
                true
            );

            $_SESSION['message'] = 'Ticket erfolgreich für den Kunden erstellt!';
            header('Location: dashboard.php');
            exit;
        } else {
            $fehler = 'Fehler beim Erstellen des Tickets.';
        }
    }
}

$page_title = 'Ticket für Kunden erstellen – helsystem';

$createStyles = '';

admin_portal_layout_start(
    $page_title,
    'Ticket erstellen',
    'Ticketverwaltung',
    [],
    $createStyles
);
?>
    <div class="portal-subnav">
        <?php include __DIR__ . '/inc/nav.php'; ?>
    </div>

    <?php if ($fehler): ?>
        <section class="panel">
            <div class="admin-alert admin-alert--error"><?= htmlspecialchars($fehler, ENT_QUOTES, 'UTF-8') ?></div>
        </section>
    <?php endif; ?>

    <section class="panel">
        <div class="panel-header__title">
            <?= portal_icon_svg('ticket', 'icon heading-icon') ?>
            <span>Ticket für Kunden erstellen</span>
        </div>

        <form method="post" class="ticket-form">
            <div class="ticket-form-grid">
                <div>
                    <label for="firma_id">Kunde</label>
                    <select name="firma_id" id="firma_id" required>
                        <option value="">Bitte wählen</option>
                        <?php foreach ($firmen as $firma): ?>
                            <option value="<?= (int) $firma['id'] ?>" <?= ((int) $firma_id === (int) $firma['id']) ? 'selected' : '' ?>><?= htmlspecialchars($firma['firmenname'], ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="ersteller_email">E-Mail des Erstellers</label>
                    <input type="email" name="ersteller_email" id="ersteller_email" value="<?= htmlspecialchars($ersteller_email, ENT_QUOTES, 'UTF-8') ?>" required list="ersteller_emails" autocomplete="off">
                    <datalist id="ersteller_emails"></datalist>
                </div>
                <div>
                    <label for="ersteller_name">Name des Erstellers</label>
                    <input type="text" name="ersteller_name" id="ersteller_name" value="<?= htmlspecialchars($ersteller_name, ENT_QUOTES, 'UTF-8') ?>" required list="ersteller_names" autocomplete="off">
                    <datalist id="ersteller_names"></datalist>
                </div>
                <div>
                    <label for="telefon">Telefon</label>
                    <input type="text" name="telefon" id="telefon" value="<?= htmlspecialchars($telefon, ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div>
                    <label for="raum">Raum</label>
                    <input type="text" name="raum" id="raum" value="<?= htmlspecialchars($raum, ENT_QUOTES, 'UTF-8') ?>" required>
                </div>
                <div>
                    <label for="pc_name">PC-Name (optional)</label>
                    <input type="text" name="pc_name" id="pc_name" value="<?= htmlspecialchars($pc_name, ENT_QUOTES, 'UTF-8') ?>">
                </div>
                <div>
                    <label for="prioritaet">Priorität</label>
                    <select name="prioritaet" id="prioritaet" required>
                        <option value="">Bitte wählen</option>
                        <?php foreach (['Niedrig', 'Mittel', 'Hoch', 'Kritisch'] as $option): ?>
                            <option value="<?= htmlspecialchars($option, ENT_QUOTES, 'UTF-8') ?>" <?= ($prioritaet === $option) ? 'selected' : '' ?>><?= htmlspecialchars($option, ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="abrechnungsart">Abrechnungsart</label>
                    <select name="abrechnungsart" id="abrechnungsart" required>
                        <option value="">Bitte wählen</option>
                        <?php foreach (['kulanz' => 'Kulanz', 'wartungsvertrag' => 'Wartungsvertrag', 'separat' => 'Separat'] as $value => $label): ?>
                            <option value="<?= htmlspecialchars($value, ENT_QUOTES, 'UTF-8') ?>" <?= ($abrechnungsart === $value) ? 'selected' : '' ?>><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="kategorie">Kategorie</label>
                    <select id="kategorie" name="kategorie" required>
                        <option value="">Bitte wählen</option>
                        <?php foreach (['Hardware', 'Software', 'Netzwerk', 'Zugang', 'Sonstiges'] as $option): ?>
                            <option value="<?= htmlspecialchars($option, ENT_QUOTES, 'UTF-8') ?>" <?= ($kategorie === $option) ? 'selected' : '' ?>><?= htmlspecialchars($option, ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field-full">
                    <label for="beschreibung">Problembeschreibung</label>
                    <textarea name="beschreibung" id="beschreibung" rows="8" required><?= htmlspecialchars($beschreibung, ENT_QUOTES, 'UTF-8') ?></textarea>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn-primary">
                    <?= portal_icon_svg('check', 'icon') ?>
                    <span>Ticket erstellen</span>
                </button>
                <a class="btn-ghost" href="dashboard.php">
                    <?= portal_icon_svg('arrow-left', 'icon') ?>
                    <span>Zurück</span>
                </a>
            </div>
        </form>
    </section>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const firmaSelect = document.getElementById('firma_id');
            const emailInput = document.getElementById('ersteller_email');
            const nameInput = document.getElementById('ersteller_name');
            const telefonInput = document.getElementById('telefon');
            const raumInput = document.getElementById('raum');
            const pcNameInput = document.getElementById('pc_name');
            const prioritaetSelect = document.getElementById('prioritaet');
            const kategorieSelect = document.getElementById('kategorie');
            const abrechnungsartSelect = document.getElementById('abrechnungsart');
            const emailList = document.getElementById('ersteller_emails');
            const nameList = document.getElementById('ersteller_names');

            const minQueryLength = 2;

            function currentFirmaId() {
                const value = parseInt(firmaSelect ? firmaSelect.value : '0', 10);
                return Number.isFinite(value) && value > 0 ? value : 0;
            }

            function clearSuggestions() {
                if (emailList) emailList.innerHTML = '';
                if (nameList) nameList.innerHTML = '';
            }

            async function fetchJson(url) {
                const response = await fetch(url, { credentials: 'same-origin' });
                if (!response.ok) {
                    return null;
                }
                return response.json();
            }

            function applyContact(data, trigger) {
                if (!data || typeof data !== 'object') {
                    return;
                }

                if (trigger === 'email' && data.ersteller_name) {
                    nameInput.value = data.ersteller_name;
                }

                if (trigger === 'name' && data.ersteller_email) {
                    emailInput.value = data.ersteller_email;
                }

                if (data.telefon) telefonInput.value = data.telefon;
                if (data.raum) raumInput.value = data.raum;
                if (data.pc_name) pcNameInput.value = data.pc_name;
                if (data.prioritaet) prioritaetSelect.value = data.prioritaet;
                if (data.kategorie) kategorieSelect.value = data.kategorie;
                if (data.abrechnungsart) abrechnungsartSelect.value = data.abrechnungsart;
            }

            async function loadEmailSuggestions(query) {
                const firmaId = currentFirmaId();
                if (!emailList) return;
                if (firmaId === 0 || query.length < minQueryLength) {
                    emailList.innerHTML = '';
                    return;
                }

                const data = await fetchJson('get_user_data.php?firma_id=' + encodeURIComponent(firmaId) + '&search_email=' + encodeURIComponent(query));
                emailList.innerHTML = '';
                if (Array.isArray(data)) {
                    data.forEach(item => {
                        if (item && item.email) {
                            const option = document.createElement('option');
                            option.value = item.email;
                            emailList.appendChild(option);
                        }
                    });
                }
            }

            async function loadNameSuggestions(query) {
                const firmaId = currentFirmaId();
                if (!nameList) return;
                if (firmaId === 0 || query.length < minQueryLength) {
                    nameList.innerHTML = '';
                    return;
                }

                const data = await fetchJson('get_user_data.php?firma_id=' + encodeURIComponent(firmaId) + '&search_name=' + encodeURIComponent(query));
                nameList.innerHTML = '';
                if (Array.isArray(data)) {
                    data.forEach(item => {
                        if (item && item.name) {
                            const option = document.createElement('option');
                            option.value = item.name;
                            nameList.appendChild(option);
                        }
                    });
                }
            }

            async function fillByEmail(email) {
                const firmaId = currentFirmaId();
                if (firmaId === 0 || email.length < 5 || !email.includes('@')) return;
                const data = await fetchJson('get_user_data.php?firma_id=' + encodeURIComponent(firmaId) + '&email=' + encodeURIComponent(email));
                applyContact(data, 'email');
            }

            async function fillByName(name) {
                const firmaId = currentFirmaId();
                if (firmaId === 0 || name.length < minQueryLength) return;
                const data = await fetchJson('get_user_data.php?firma_id=' + encodeURIComponent(firmaId) + '&name=' + encodeURIComponent(name));
                applyContact(data, 'name');
            }

            if (firmaSelect) {
                firmaSelect.addEventListener('change', () => {
                    clearSuggestions();
                    emailInput.value = '';
                    nameInput.value = '';
                    telefonInput.value = '';
                    raumInput.value = '';
                    pcNameInput.value = '';
                });
            }

            if (emailInput) {
                emailInput.addEventListener('input', (event) => loadEmailSuggestions(event.target.value.trim()));
                emailInput.addEventListener('change', (event) => fillByEmail(event.target.value.trim()));
                emailInput.addEventListener('blur', (event) => fillByEmail(event.target.value.trim()));
            }

            if (nameInput) {
                nameInput.addEventListener('input', (event) => loadNameSuggestions(event.target.value.trim()));
                nameInput.addEventListener('change', (event) => fillByName(event.target.value.trim()));
                nameInput.addEventListener('blur', (event) => fillByName(event.target.value.trim()));
            }

            if (emailInput && emailInput.value.trim() !== '') {
                fillByEmail(emailInput.value.trim());
            } else if (nameInput && nameInput.value.trim() !== '') {
                fillByName(nameInput.value.trim());
            }
        });
    </script>

<?php admin_portal_layout_end(); ?>
