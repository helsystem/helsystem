<?php
session_start();
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/customer_portal_layout.php';
require_once __DIR__ . '/inc/functions.php';

if (!isset($_SESSION['firma_id'])) {
    header('Location: index.php');
    exit;
}

$firmaId = (int) $_SESSION['firma_id'];
$firmaNameSession = trim((string) ($_SESSION['firma_name'] ?? ''));
$firmaNameDb = '';

if ($firmaId > 0) {
    try {
        $firmaStmt = $pdo->prepare('SELECT firmenname FROM firmen WHERE id = :id LIMIT 1');
        $firmaStmt->execute(['id' => $firmaId]);
        $firmaNameDb = trim((string) $firmaStmt->fetchColumn());
    } catch (PDOException $e) {
        $firmaNameDb = '';
        error_log('Firmenname konnte nicht geladen werden: ' . $e->getMessage());
    }
}

$firmaName = $firmaNameDb !== '' ? $firmaNameDb : $firmaNameSession;

$meldung = '';
$fehler = '';

$prioritaeten = ['niedrig', 'mittel', 'hoch'];
$kategorien = ['Allgemein', 'Hardware', 'Software', 'Netzwerk', 'E-Mail', 'Sicherheit'];

$erstellerName = trim((string)($_POST['ersteller_name'] ?? $firmaName));
$erstellerEmail = trim((string)($_POST['ersteller_email'] ?? ($_SESSION['benutzer_email'] ?? '')));
$telefon = trim((string)($_POST['telefon'] ?? ''));
$raum = trim((string)($_POST['raum'] ?? ''));
$pcName = trim((string)($_POST['pc_name'] ?? ''));
$prioritaet = isset($_POST['prioritaet']) ? trim((string) $_POST['prioritaet']) : 'mittel';
$kategorie = trim((string)($_POST['kategorie'] ?? 'Allgemein'));
$beschreibung = trim((string)($_POST['beschreibung'] ?? ''));
$hochgeladeneDatei = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($erstellerName === '' || $erstellerEmail === '' || $raum === '' || $beschreibung === '') {
        $fehler = 'Bitte füllen Sie alle Pflichtfelder aus.';
    } elseif (!filter_var($erstellerEmail, FILTER_VALIDATE_EMAIL)) {
        $fehler = 'Bitte geben Sie eine gültige E-Mail-Adresse ein.';
    } elseif ($prioritaet !== '' && !in_array($prioritaet, $prioritaeten, true)) {
        $fehler = 'Bitte wählen Sie eine gültige Priorität.';
    } elseif (!in_array($kategorie, $kategorien, true)) {
        $fehler = 'Bitte wählen Sie eine gültige Kategorie.';
    } else {
        if (!empty($_FILES['datei']['name'])) {
            $uploadVerzeichnis = __DIR__ . '/uploads/';
            if (!is_dir($uploadVerzeichnis)) {
                if (!mkdir($uploadVerzeichnis, 0775, true) && !is_dir($uploadVerzeichnis)) {
                    $fehler = 'Upload-Verzeichnis konnte nicht erstellt werden.';
                }
            }

            if ($fehler === '') {
                $dateiFehler = (int) ($_FILES['datei']['error'] ?? UPLOAD_ERR_OK);
                $dateiTmpPfad = $_FILES['datei']['tmp_name'] ?? '';
                $originalName = $_FILES['datei']['name'] ?? '';
                $dateiGroesse = (int) ($_FILES['datei']['size'] ?? 0);

                if ($dateiFehler === UPLOAD_ERR_OK && is_uploaded_file($dateiTmpPfad)) {
                    $dateiErweiterung = strtolower((string) pathinfo($originalName, PATHINFO_EXTENSION));
                    $erlaubteEndungen = ['jpg','jpeg','png','gif','pdf','zip','rar','7z','txt','log','csv','doc','docx','xls','xlsx','ppt','pptx'];
                    if ($dateiErweiterung !== '' && !in_array($dateiErweiterung, $erlaubteEndungen, true)) {
                        $fehler = 'Dieser Dateityp ist nicht erlaubt.';
                    }

                    if ($fehler === '') {
                        try {
                            $sichererName = bin2hex(random_bytes(8));
                        } catch (Exception $e) {
                            $sichererName = str_replace('.', '', uniqid('upload_', true));
                        }
                        $zieldateiName = $sichererName . ($dateiErweiterung ? '.' . $dateiErweiterung : '');
                        $zielPfad = $uploadVerzeichnis . $zieldateiName;

                        if ($dateiGroesse > 15 * 1024 * 1024) {
                            $fehler = 'Die Datei darf maximal 15 MB groß sein.';
                        } elseif (!move_uploaded_file($dateiTmpPfad, $zielPfad)) {
                            $fehler = 'Die Datei konnte nicht hochgeladen werden.';
                        } else {
                            $hochgeladeneDatei = 'uploads/' . $zieldateiName;
                        }
                    }
                } elseif ($dateiFehler !== UPLOAD_ERR_NO_FILE) {
                    $fehler = 'Die Datei konnte nicht hochgeladen werden (Fehlercode: ' . $dateiFehler . ').';
                }
            }
        }

        if ($fehler === '') {
            $prioritaetWert = $prioritaet !== '' ? $prioritaet : null;
            try {
                $stmt = $pdo->prepare("INSERT INTO tickets (firma_id, ersteller_name, ersteller_email, telefon, raum, pc_name, kategorie, prioritaet, datei, beschreibung, status, created_at, updated_at) VALUES (:firma_id, :ersteller_name, :ersteller_email, :telefon, :raum, :pc_name, :kategorie, :prioritaet, :datei, :beschreibung, 'offen', NOW(), NOW())");
                $stmt->execute([
                    'firma_id'       => $firmaId,
                    'ersteller_name' => $erstellerName,
                    'ersteller_email'=> $erstellerEmail,
                    'telefon'        => $telefon,
                    'raum'           => $raum,
                    'pc_name'        => $pcName,
                    'kategorie'      => $kategorie,
                    'prioritaet'     => $prioritaetWert,
                    'datei'          => $hochgeladeneDatei,
                    'beschreibung'   => $beschreibung,
                ]);

                $ticketId = (int) $pdo->lastInsertId();
                $ticketLink = rtrim((string) SITE_URL, '/') . '/ts/ticket_details.php?id=' . $ticketId;
                $adminTicketLink = rtrim((string) SITE_URL, '/') . '/ts/admin/ticket_manage.php?id=' . $ticketId;

                $details = [
                    'Firma: ' . ($firmaName !== '' ? $firmaName : ('#' . $firmaId)),
                    'Ersteller: ' . $erstellerName . ' <' . $erstellerEmail . '>',
                    'Kategorie: ' . $kategorie,
                ];
                if ($prioritaetWert) {
                    $details[] = 'Priorität: ' . $prioritaetWert;
                }
                if ($telefon !== '') {
                    $details[] = 'Telefon: ' . $telefon;
                }
                if ($raum !== '') {
                    $details[] = 'Raum: ' . $raum;
                }
                if ($pcName !== '') {
                    $details[] = 'PC-Name: ' . $pcName;
                }
                if ($hochgeladeneDatei !== null) {
                    $details[] = 'Anhang: ' . $hochgeladeneDatei;
                }

                $detailsHtml = '<ul>' . implode('', array_map(static function (string $detail): string {
                    return '<li>' . htmlspecialchars($detail, ENT_QUOTES, 'UTF-8') . '</li>';
                }, $details)) . '</ul>';
                $detailsText = implode("\n", $details);

                notifyTicketStakeholders(
                    $ticketId,
                    'Ticket erstellt',
                    $kategorie,
                    $beschreibung,
                    'Offen',
                    $erstellerName,
                    'Kunde',
                    $erstellerEmail,
                    $erstellerName,
                    $ticketLink,
                    $adminTicketLink,
                    $detailsHtml,
                    $detailsText,
                    true,
                    true
                );

                $_SESSION['message'] = 'Ticket wurde erfolgreich erstellt.';
                header('Location: dashboard.php');
                exit;
            } catch (PDOException $e) {
                $fehler = 'Das Ticket konnte nicht gespeichert werden. Bitte versuchen Sie es erneut.';
            }
        }
    }
}

$isFirmNameUsed = $firmaName !== '' && strcasecmp($erstellerName, $firmaName) === 0;

$ticketStyles = <<<'HTML'
    <style>
        .ticket-create-page .panel-header__title span {
            display: inline-flex;
            flex-direction: column;
        }

        .ticket-create-page .panel-header__title strong {
            font-size: clamp(1.4rem, 2.6vw, 1.9rem);
            font-weight: 500;
            text-shadow: 0 0 18px rgba(255, 212, 59, 0.16);
        }

        .ticket-create-page .panel-header__title small {
            color: rgba(148, 163, 184, 0.75);
            font-size: 0.95rem;
        }

        .ticket-create-page .helper-text {
            color: rgba(148, 163, 184, 0.78);
        }

        .ticket-create-page .ticket-form textarea {
            min-height: 180px;
        }

        .ticket-create-page .ticket-form .form-note {
            font-size: 0.85rem;
            color: rgba(148, 163, 184, 0.75);
        }

        .ticket-create-page .ticket-form .form-note--warning {
            color: #fca5a5;
            font-weight: 600;
        }

        .ticket-create-page .ticket-form .input-warning {
            border-color: rgba(248, 113, 113, 0.6);
            background: rgba(248, 113, 113, 0.12);
            color: #fee2e2;
        }

        .ticket-create-page .btn-secondary {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 10px 18px;
            border-radius: 14px;
            border: 1px solid rgba(148, 163, 184, 0.24);
            color: rgba(226, 232, 240, 0.85);
            text-decoration: none;
            transition: background 0.2s ease, color 0.2s ease;
        }

        .ticket-create-page .btn-secondary:hover {
            background: rgba(255, 212, 59, 0.1);
            color: #f8fafc;
        }
    </style>
HTML;

customer_portal_layout_start(
    'Neues Ticket – helsystem',
    'Kundenportal',
    [],
    $ticketStyles,
    'ticket-create-page',
    'ticket'
);

customer_portal_render_nav();

if ($meldung !== '') {
    echo '<section class="panel"><div class="admin-alert admin-alert--success">' . htmlspecialchars($meldung, ENT_QUOTES, 'UTF-8') . '</div></section>';
}

if ($fehler !== '') {
    echo '<section class="panel"><div class="admin-alert admin-alert--error">' . htmlspecialchars($fehler, ENT_QUOTES, 'UTF-8') . '</div></section>';
}
?>
<section class="panel">
    <div class="panel-header panel-header--stacked">
        <h1 class="panel-header__title">
            <?= portal_icon_svg('ticket', 'icon heading-icon') ?>
            <span>
                <strong>Neues Ticket erfassen</strong>
                <small>Beschreiben Sie Ihr Anliegen für den Support</small>
            </span>
        </h1>
        <p class="helper-text">Je genauer Ihre Beschreibung, desto schneller können wir reagieren. Pflichtfelder sind markiert.</p>
    </div>
    <form method="post" class="ticket-form" enctype="multipart/form-data" novalidate>
        <div class="ticket-form-grid">
            <div>
                <label for="ersteller_email">Kontakt-E-Mail *</label>
                <input type="email" id="ersteller_email" name="ersteller_email" value="<?= htmlspecialchars($erstellerEmail, ENT_QUOTES, 'UTF-8') ?>" list="email_suggestions" required>
                <datalist id="email_suggestions"></datalist>
            </div>
            <div>
                <label for="ersteller_name">Ihr Name *</label>
                <input type="text" id="ersteller_name" name="ersteller_name" value="<?= htmlspecialchars($erstellerName, ENT_QUOTES, 'UTF-8') ?>" data-firm-name="<?= htmlspecialchars($firmaName, ENT_QUOTES, 'UTF-8') ?>" list="name_suggestions" <?= $isFirmNameUsed ? 'class="input-warning"' : '' ?> required>
                <datalist id="name_suggestions"></datalist>
                <p class="form-note form-note--warning" data-firm-warning <?= $isFirmNameUsed ? '' : 'hidden' ?>>Bitte nicht den Firmennamen eingeben!</p>
            </div>
            <div>
                <label for="telefon">Telefon</label>
                <input type="text" id="telefon" name="telefon" value="<?= htmlspecialchars($telefon, ENT_QUOTES, 'UTF-8') ?>" placeholder="Optional">
            </div>
            <div>
                <label for="raum">Standort / Raum *</label>
                <input type="text" id="raum" name="raum" value="<?= htmlspecialchars($raum, ENT_QUOTES, 'UTF-8') ?>" required>
            </div>
            <div>
                <label for="pc_name">Gerät / PC-Name</label>
                <input type="text" id="pc_name" name="pc_name" value="<?= htmlspecialchars($pcName, ENT_QUOTES, 'UTF-8') ?>" placeholder="z. B. PC-23 oder Laptop Marketing">
            </div>
            <div>
                <label for="prioritaet">Priorität</label>
                <select id="prioritaet" name="prioritaet">
                    <option value="" <?= $prioritaet === '' ? 'selected' : '' ?>>Keine Angabe</option>
                    <?php foreach ($prioritaeten as $wert): ?>
                        <option value="<?= htmlspecialchars($wert, ENT_QUOTES, 'UTF-8') ?>" <?= $prioritaet === $wert ? 'selected' : '' ?>><?= ucfirst($wert) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="kategorie">Kategorie *</label>
                <select id="kategorie" name="kategorie" required>
                    <?php foreach ($kategorien as $wert): ?>
                        <option value="<?= htmlspecialchars($wert, ENT_QUOTES, 'UTF-8') ?>" <?= $kategorie === $wert ? 'selected' : '' ?>><?= htmlspecialchars($wert, ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field-full">
                <label for="beschreibung">Problembeschreibung *</label>
                <textarea id="beschreibung" name="beschreibung" required><?= htmlspecialchars($beschreibung, ENT_QUOTES, 'UTF-8') ?></textarea>
                <p class="form-note">Bitte nennen Sie betroffene Personen, Systeme und sichtbare Fehlermeldungen.</p>
            </div>
            <div class="field-full">
                <label for="datei">Dateianhang</label>
                <input type="file" id="datei" name="datei" accept=".jpg,.jpeg,.png,.gif,.pdf,.zip,.rar,.7z,.txt,.log,.csv,.doc,.docx,.xls,.xlsx,.ppt,.pptx">
                <p class="form-note">Fügen Sie bei Bedarf Screenshots oder Dokumente hinzu (max. 15&nbsp;MB).</p>
            </div>
        </div>
        <div class="form-actions">
            <button type="submit">
                <?= portal_icon_svg('send') ?>
                <span>Ticket einreichen</span>
            </button>
            <a href="dashboard.php" class="btn-secondary">
                <?= portal_icon_svg('arrow-left') ?>
                <span>Zurück zum Dashboard</span>
            </a>
        </div>
    </form>
</section>

<script>
    document.addEventListener('DOMContentLoaded', () => {
        const emailInput = document.getElementById('ersteller_email');
        const nameInput = document.getElementById('ersteller_name');
        const telefonInput = document.getElementById('telefon');
        const raumInput = document.getElementById('raum');
        const pcInput = document.getElementById('pc_name');
        const emailList = document.getElementById('email_suggestions');
        const nameList = document.getElementById('name_suggestions');
        const firmName = nameInput ? (nameInput.getAttribute('data-firm-name') || '').trim().toLowerCase() : '';
        let warningNote = null;
        if (nameInput) {
            const nameFieldContainer = nameInput.closest('div');
            if (nameFieldContainer) {
                warningNote = nameFieldContainer.querySelector('[data-firm-warning]');
            }
        }

        function updateNameWarning() {
            if (!nameInput || !firmName) {
                return;
            }

            const isFirmName = nameInput.value.trim().toLowerCase() === firmName;
            nameInput.classList.toggle('input-warning', isFirmName);

            if (warningNote) {
                if (isFirmName) {
                    warningNote.removeAttribute('hidden');
                } else {
                    warningNote.setAttribute('hidden', '');
                }
            }
        }

        if (firmName && nameInput) {
            updateNameWarning();
            nameInput.addEventListener('input', updateNameWarning);
            nameInput.addEventListener('change', updateNameWarning);
        }

        async function loadEmailSuggestions(query) {
            if (!query || query.length < 2) {
                emailList.innerHTML = '';
                return;
            }
            try {
                const response = await fetch('get_user_data_kunde.php?search_email=' + encodeURIComponent(query));
                if (!response.ok) {
                    return;
                }
                const data = await response.json();
                emailList.innerHTML = '';
                if (Array.isArray(data)) {
                    data.forEach(item => {
                        if (item.email) {
                            const option = document.createElement('option');
                            option.value = item.email;
                            emailList.appendChild(option);
                        }
                    });
                }
            } catch (error) {
                console.warn('Vorschläge konnten nicht geladen werden.', error);
            }
        }

        async function loadNameSuggestions(query) {
            if (!nameList || !query || query.length < 2) {
                if (nameList) {
                    nameList.innerHTML = '';
                }
                return;
            }
            try {
                const response = await fetch('get_user_data_kunde.php?search_name=' + encodeURIComponent(query));
                if (!response.ok) {
                    return;
                }
                const data = await response.json();
                nameList.innerHTML = '';
                if (Array.isArray(data)) {
                    data.forEach(item => {
                        if (item.name) {
                            const option = document.createElement('option');
                            option.value = item.name;
                            nameList.appendChild(option);
                        }
                    });
                }
            } catch (error) {
                console.warn('Namensvorschläge konnten nicht geladen werden.', error);
            }
        }

        async function fillContactDetailsByEmail(email) {
            if (!email) {
                return;
            }
            try {
                const response = await fetch('get_user_data_kunde.php?email=' + encodeURIComponent(email));
                if (!response.ok) {
                    return;
                }
                const data = await response.json();
                if (data) {
                    if (data.ersteller_name && nameInput && !nameInput.value) {
                        nameInput.value = data.ersteller_name;
                        updateNameWarning();
                    }
                    if (data.telefon && !telefonInput.value) {
                        telefonInput.value = data.telefon;
                    }
                    if (data.raum && !raumInput.value) {
                        raumInput.value = data.raum;
                    }
                    if (data.pc_name && !pcInput.value) {
                        pcInput.value = data.pc_name;
                    }
                }
            } catch (error) {
                console.warn('Kontaktdaten konnten nicht geladen werden.', error);
            }
        }

        async function fillContactDetailsByName(name) {
            if (!name) {
                return;
            }
            try {
                const response = await fetch('get_user_data_kunde.php?name=' + encodeURIComponent(name));
                if (!response.ok) {
                    return;
                }
                const data = await response.json();
                if (data) {
                    if (data.ersteller_email && emailInput && !emailInput.value) {
                        emailInput.value = data.ersteller_email;
                    }
                    if (data.telefon && !telefonInput.value) {
                        telefonInput.value = data.telefon;
                    }
                    if (data.raum && !raumInput.value) {
                        raumInput.value = data.raum;
                    }
                    if (data.pc_name && !pcInput.value) {
                        pcInput.value = data.pc_name;
                    }
                }
            } catch (error) {
                console.warn('Kontaktdaten über Name konnten nicht geladen werden.', error);
            }
        }

        emailInput.addEventListener('input', (event) => {
            loadEmailSuggestions(event.target.value.trim());
        });

        emailInput.addEventListener('change', (event) => {
            fillContactDetailsByEmail(event.target.value.trim());
        });

        if (nameInput) {
            nameInput.addEventListener('input', (event) => {
                const value = event.target.value.trim();
                loadNameSuggestions(value);
                updateNameWarning();
            });
            nameInput.addEventListener('change', (event) => {
                fillContactDetailsByName(event.target.value.trim());
                updateNameWarning();
            });
        }
    });
</script>

<?php customer_portal_layout_end();
