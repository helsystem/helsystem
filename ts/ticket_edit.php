<?php
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);

session_start();
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/functions.php';
require_once __DIR__ . '/inc/customer_portal_layout.php';

if (!isset($_SESSION['firma_id'])) {
    header('Location: index.php');
    exit;
}

$ticket_id = (int)($_GET['id'] ?? 0);
$meldung = '';
$fehler = '';

try {
    $stmt = $pdo->prepare('SELECT * FROM tickets WHERE id = :id AND firma_id = :firma_id LIMIT 1');
    $stmt->execute(['id' => $ticket_id, 'firma_id' => $_SESSION['firma_id']]);
    $ticket = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log('Fehler beim Laden des Tickets in ticket_edit.php: ' . $e->getMessage());
    die('Ein Datenbankfehler ist aufgetreten. Bitte versuchen Sie es später erneut.');
}

if (!$ticket) {
    $_SESSION['error'] = 'Ticket nicht gefunden oder keine Berechtigung zum Bearbeiten.';
    header('Location: dashboard.php');
    exit;
}

if ($ticket['status'] !== 'offen') {
    $_SESSION['error'] = "Dieses Ticket kann nicht mehr bearbeitet werden, da es den Status '" . htmlspecialchars(ucfirst(str_replace('_', ' ', (string)$ticket['status'])), ENT_QUOTES, 'UTF-8') . "' hat.";
    header('Location: ticket_details.php?id=' . $ticket_id);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raum_neu = trim((string)($_POST['raum'] ?? ''));
    $pc_name_neu = trim((string)($_POST['pc_name'] ?? ''));
    $beschreibung_neu = trim((string)($_POST['beschreibung'] ?? ''));
    $prioritaet_neu = trim((string)($_POST['prioritaet'] ?? ''));
    $kategorie_neu = trim((string)($_POST['kategorie'] ?? ''));

    $changes_made = false;
    $changed_fields = [];
    if ($raum_neu !== (string)$ticket['raum']) { $changes_made = true; $changed_fields[] = 'Raum: ' . htmlspecialchars((string)$ticket['raum'], ENT_QUOTES, 'UTF-8') . ' → ' . htmlspecialchars($raum_neu, ENT_QUOTES, 'UTF-8'); }
    if ($pc_name_neu !== (string)$ticket['pc_name']) { $changes_made = true; $changed_fields[] = 'PC-Name: ' . htmlspecialchars((string)($ticket['pc_name'] ?? 'N/A'), ENT_QUOTES, 'UTF-8') . ' → ' . htmlspecialchars($pc_name_neu, ENT_QUOTES, 'UTF-8'); }
    if ($beschreibung_neu !== (string)$ticket['beschreibung']) {
        $changes_made = true;
        $changed_fields[] = 'Beschreibung aktualisiert';
    }
    if ($prioritaet_neu !== (string)$ticket['prioritaet']) { $changes_made = true; $changed_fields[] = 'Priorität: ' . htmlspecialchars((string)$ticket['prioritaet'], ENT_QUOTES, 'UTF-8') . ' → ' . htmlspecialchars($prioritaet_neu, ENT_QUOTES, 'UTF-8'); }
    if ($kategorie_neu !== (string)$ticket['kategorie']) { $changes_made = true; $changed_fields[] = 'Kategorie: ' . htmlspecialchars((string)$ticket['kategorie'], ENT_QUOTES, 'UTF-8') . ' → ' . htmlspecialchars($kategorie_neu, ENT_QUOTES, 'UTF-8'); }

    if ($raum_neu === '' || $beschreibung_neu === '' || $prioritaet_neu === '' || $kategorie_neu === '') {
        $fehler = 'Bitte füllen Sie alle Pflichtfelder (Raum, Beschreibung, Priorität, Kategorie) aus.';
    } else {
        $update_query = 'UPDATE tickets SET raum = :raum, pc_name = :pc_name, beschreibung = :beschreibung, prioritaet = :prioritaet, kategorie = :kategorie, updated_at = NOW()';
        $params = [
            'raum' => $raum_neu,
            'pc_name' => $pc_name_neu,
            'beschreibung' => $beschreibung_neu,
            'prioritaet' => $prioritaet_neu,
            'kategorie' => $kategorie_neu,
            'id' => $ticket_id,
            'firma_id' => $_SESSION['firma_id'],
        ];

        if (isset($_FILES['datei']) && (int)$_FILES['datei']['error'] === UPLOAD_ERR_OK) {
            $upload_dir = __DIR__ . '/uploads/';
            if (!is_dir($upload_dir) && !mkdir($upload_dir, 0777, true) && !is_dir($upload_dir)) {
                $fehler = 'Fehler: Upload-Verzeichnis konnte nicht erstellt werden.';
            }

            if ($fehler === '') {
                $dateityp = strtolower((string)pathinfo((string)$_FILES['datei']['name'], PATHINFO_EXTENSION));
                $erlaubte_typen = ['jpg', 'jpeg', 'png', 'pdf', 'doc', 'docx', 'xlsx'];

                if (!in_array($dateityp, $erlaubte_typen, true)) {
                    $fehler = 'Ungültiger Dateityp. Erlaubt sind: jpg, jpeg, png, pdf, doc, docx, xlsx.';
                } else {
                    $neuer_dateiname = uniqid('upload_', true) . '.' . $dateityp;
                    $upload_filepath = $upload_dir . $neuer_dateiname;

                    if (move_uploaded_file((string)$_FILES['datei']['tmp_name'], $upload_filepath)) {
                        if (!empty($ticket['dateianhang']) && file_exists($upload_dir . $ticket['dateianhang']) && $ticket['dateianhang'] !== $neuer_dateiname) {
                            unlink($upload_dir . $ticket['dateianhang']);
                        }
                        $update_query .= ', dateianhang = :dateianhang';
                        $params['dateianhang'] = $neuer_dateiname;
                        $meldung = 'Ticket erfolgreich aktualisiert und Datei hochgeladen!';
                        $changes_made = true;
                        $changed_fields[] = 'Neuer Anhang hinzugefügt: ' . htmlspecialchars($neuer_dateiname, ENT_QUOTES, 'UTF-8');
                    } else {
                        $fehler = 'Fehler beim Hochladen der Datei.';
                    }
                }
            }
        } elseif (isset($_FILES['datei']) && (int)$_FILES['datei']['error'] !== UPLOAD_ERR_NO_FILE) {
            switch ((int)$_FILES['datei']['error']) {
                case UPLOAD_ERR_INI_SIZE:
                case UPLOAD_ERR_FORM_SIZE:
                    $fehler = 'Die hochgeladene Datei ist zu groß.';
                    break;
                case UPLOAD_ERR_PARTIAL:
                    $fehler = 'Die Datei wurde nur teilweise hochgeladen.';
                    break;
                case UPLOAD_ERR_NO_TMP_DIR:
                    $fehler = 'Es fehlt ein temporäres Verzeichnis.';
                    break;
                case UPLOAD_ERR_CANT_WRITE:
                    $fehler = 'Fehler beim Schreiben der Datei auf die Festplatte.';
                    break;
                case UPLOAD_ERR_EXTENSION:
                    $fehler = 'Eine PHP-Erweiterung hat den Upload gestoppt.';
                    break;
                default:
                    $fehler = 'Unbekannter Fehler beim Dateiupload.';
            }
        }

        if ($fehler === '') {
            try {
                $stmt = $pdo->prepare($update_query . ' WHERE id = :id AND firma_id = :firma_id');
                if ($stmt->execute($params)) {
                    if ($stmt->rowCount() > 0 || $meldung !== '' || $changes_made) {
                        $_SESSION['message'] = $meldung !== '' ? $meldung : 'Ticket erfolgreich aktualisiert.';

                        if ($changes_made) {
                            $customerTicketUrl = rtrim((string) SITE_URL, '/') . '/ts/ticket_details.php?id=' . $ticket_id;
                            $adminTicketUrl = rtrim((string) SITE_URL, '/') . '/ts/admin/ticket_manage.php?id=' . $ticket_id;
                            $detailsHtml = '<ul>' . implode('', array_map(static function (string $field): string {
                                return '<li>' . $field . '</li>';
                            }, $changed_fields)) . '</ul>';
                            $detailsText = implode("\n", array_map(static function (string $field): string {
                                return trim(strip_tags(html_entity_decode($field, ENT_QUOTES, 'UTF-8')));
                            }, $changed_fields));

                            notifyTicketStakeholders(
                                $ticket_id,
                                'Ticket durch Kunden bearbeitet',
                                $kategorie_neu !== '' ? $kategorie_neu : (string) ($ticket['kategorie'] ?? 'Ticket'),
                                $beschreibung_neu,
                                'Offen',
                                (string) ($ticket['ersteller_name'] ?? ''),
                                'Kunde',
                                (string) ($ticket['ersteller_email'] ?? ''),
                                (string) ($ticket['ersteller_name'] ?? ''),
                                $customerTicketUrl,
                                $adminTicketUrl,
                                $detailsHtml,
                                $detailsText,
                                true,
                                true
                            );
                        }
                    } else {
                        $_SESSION['message'] = 'Keine Änderungen am Ticket vorgenommen.';
                    }
                    header('Location: dashboard.php');
                    exit;
                }

                $fehler = 'Fehler beim Speichern der Ticketdaten.';
                error_log('PDO Execute Fehler in ticket_edit.php: ' . implode(' - ', $stmt->errorInfo()));
            } catch (PDOException $e) {
                $fehler = 'Datenbankfehler beim Speichern der Ticketdaten.';
                error_log('PDO Exception in ticket_edit.php: ' . $e->getMessage() . ' - SQL: ' . $update_query);
            }
        }
    }

    $ticket['raum'] = $raum_neu;
    $ticket['pc_name'] = $pc_name_neu;
    $ticket['beschreibung'] = $beschreibung_neu;
    $ticket['prioritaet'] = $prioritaet_neu;
    $ticket['kategorie'] = $kategorie_neu;
}

if (isset($_SESSION['message'])) {
    $meldung = $_SESSION['message'];
    unset($_SESSION['message']);
}
if (isset($_SESSION['error'])) {
    $fehler = $_SESSION['error'];
    unset($_SESSION['error']);
}

$editStyles = <<<'HTML'
<style>
    .ticket-edit-page .ticket-form {
        display: grid;
        gap: 24px;
    }

    .ticket-edit-page .ticket-form-grid {
        display: grid;
        gap: 18px;
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .ticket-edit-page .ticket-form-grid .field-full {
        grid-column: 1 / -1;
    }

    .ticket-edit-page .ticket-form label {
        display: block;
        font-size: 0.82rem;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        color: rgba(148, 163, 184, 0.75);
        margin-bottom: 6px;
    }

    .ticket-edit-page .ticket-form input,
    .ticket-edit-page .ticket-form select,
    .ticket-edit-page .ticket-form textarea {
        width: 100%;
        padding: 12px 14px;
        border-radius: 12px;
        border: 1px solid rgba(148, 163, 184, 0.22);
        background: rgba(15, 23, 42, 0.55);
        color: #e2e8f0;
    }

    .ticket-edit-page .ticket-form textarea {
        min-height: 220px;
        resize: vertical;
    }

    .ticket-edit-page .panel-header__title {
        text-shadow: 0 0 18px rgba(255, 212, 59, 0.16);
    }

    .ticket-edit-page .ticket-form input:focus,
    .ticket-edit-page .ticket-form select:focus,
    .ticket-edit-page .ticket-form textarea:focus {
        border-color: rgba(255, 212, 59, 0.48);
        box-shadow: 0 0 0 1px rgba(255, 212, 59, 0.16), 0 0 18px rgba(255, 183, 3, 0.14);
        outline: none;
    }

    .ticket-edit-page .current-attachment {
        display: flex;
        flex-wrap: wrap;
        gap: 12px;
        align-items: center;
        color: var(--portal-muted);
    }

    .ticket-edit-page .form-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 12px;
    }

    @media (max-width: 820px) {
        .ticket-edit-page .ticket-form-grid {
            grid-template-columns: 1fr;
        }
    }
</style>
HTML;

customer_portal_layout_start(
    'Ticket bearbeiten – helsystem',
    'Kundenportal',
    [],
    $editStyles,
    'ticket-edit-page',
    'edit'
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
    <div class="panel-header">
        <h1 class="panel-header__title"><?= portal_icon_svg('edit', 'icon heading-icon') ?><span>Ticket #<?= htmlspecialchars((string)$ticket['id'], ENT_QUOTES, 'UTF-8') ?> bearbeiten</span></h1>
        <p>Offene Tickets lassen sich hier strukturiert aktualisieren, inklusive Datei-Anhang und Benachrichtigung an den Support.</p>
    </div>

    <form method="post" enctype="multipart/form-data" class="ticket-form">
        <div class="ticket-form-grid">
            <div>
                <label for="raum">Raum</label>
                <input type="text" name="raum" id="raum" value="<?= htmlspecialchars((string)($ticket['raum'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" required>
            </div>
            <div>
                <label for="pc_name">PC-Name (optional)</label>
                <input type="text" name="pc_name" id="pc_name" value="<?= htmlspecialchars((string)($ticket['pc_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" placeholder="z.B. WS14 oder BZ07">
            </div>
            <div>
                <label for="kategorie">Kategorie</label>
                <select id="kategorie" name="kategorie" required>
                    <?php foreach (['Hardware', 'Software', 'Netzwerk', 'Zugang', 'Sonstiges'] as $option): ?>
                        <option value="<?= htmlspecialchars($option, ENT_QUOTES, 'UTF-8') ?>" <?= (($ticket['kategorie'] ?? '') === $option) ? 'selected' : '' ?>><?= htmlspecialchars($option, ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="prioritaet">Priorität</label>
                <select id="prioritaet" name="prioritaet" required>
                    <?php foreach (['Niedrig', 'Mittel', 'Hoch', 'Kritisch'] as $option): ?>
                        <option value="<?= htmlspecialchars($option, ENT_QUOTES, 'UTF-8') ?>" <?= (($ticket['prioritaet'] ?? '') === $option) ? 'selected' : '' ?>><?= htmlspecialchars($option, ENT_QUOTES, 'UTF-8') ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="field-full">
                <label for="beschreibung">Beschreibung</label>
                <textarea name="beschreibung" id="beschreibung" rows="10" required><?= htmlspecialchars((string)($ticket['beschreibung'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
            </div>
            <div class="field-full">
                <label for="datei">Neue Datei hochladen (optional)</label>
                <input type="file" name="datei" id="datei">
                <?php if (!empty($ticket['dateianhang'])): ?>
                    <div class="current-attachment">
                        <span>Aktueller Anhang:</span>
                        <a class="btn-outline" href="uploads/<?= urlencode((string)$ticket['dateianhang']) ?>" target="_blank" rel="noopener"><?= portal_icon_svg('download') ?><span><?= htmlspecialchars((string)$ticket['dateianhang'], ENT_QUOTES, 'UTF-8') ?></span></a>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn-primary"><?= portal_icon_svg('save') ?><span>Änderungen speichern</span></button>
            <a href="dashboard.php" class="btn-ghost"><?= portal_icon_svg('arrow-left') ?><span>Zurück zum Dashboard</span></a>
        </div>
    </form>
</section>
<?php
customer_portal_layout_end();
