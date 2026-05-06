<?php
// admin/ticket_manage.php

session_start();
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/functions.php';
require_once __DIR__ . '/inc/portal_layout.php';

if (!isset($_SESSION['admin_id'])) {
    $_SESSION['error'] = 'Sie müssen als Administrator angemeldet sein, um diese Seite zu sehen.';
    header("Location: login.php");
    exit;
}

$ticket_id = (int)($_GET['id'] ?? 0);
$meldung = '';
$fehler = '';

// Meldungen aus Session holen
if (isset($_SESSION['message'])) {
    $meldung = $_SESSION['message'];
    unset($_SESSION['message']);
}
if (isset($_SESSION['error'])) {
    $fehler = $_SESSION['error'];
    unset($_SESSION['error']);
}

// Ticket inkl. Firmenname und Login laden
try {
    $stmt = $pdo->prepare("
        SELECT t.*, f.firmenname, f.login AS kunden_login
        FROM tickets t
        JOIN firmen f ON t.firma_id = f.id
        WHERE t.id = :id LIMIT 1
    ");
    $stmt->execute(['id' => $ticket_id]);
    $ticket = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Fehler beim Laden des Tickets: " . $e->getMessage());
    $_SESSION['error'] = "Fehler beim Laden des Tickets.";
    header("Location: dashboard.php");
    exit;
}

if (!$ticket) {
    $_SESSION['error'] = "Ticket nicht gefunden.";
    header("Location: dashboard.php");
    exit;
}

$billingTypeOptions = [
    'wartungsvertrag' => 'Wartungsvertrag',
    'separat' => 'Separat',
    'kulanz' => 'Kulanz',
];
$currentBillingType = $ticket['abrechnungsart'] ?? 'separat';
if (!array_key_exists($currentBillingType, $billingTypeOptions)) {
    $currentBillingType = 'separat';
}

// Verarbeitung
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $admin_nutzer = $_SESSION['admin_nutzer'] ?? 'Unbekannter Admin';
    $neuer_status = $_POST['status'] ?? $ticket['status'];
    $kommentar_inhalt = trim($_POST['kommentar'] ?? '');
    $bearbeitungszeit = isset($_POST['bearbeitungszeit']) ? (int)$_POST['bearbeitungszeit'] : null;
    $current_status = $ticket['status'];

    $selectedBillingType = $_POST['abrechnungsart'] ?? $currentBillingType;
    if (!array_key_exists($selectedBillingType, $billingTypeOptions)) {
        $selectedBillingType = $currentBillingType;
    }

    $billingStatus = $ticket['abrechnung_status'] ?? 'offen';
    $billingLocked = ($billingStatus === 'abgerechnet');

    $pdo->beginTransaction();
    try {
        if (in_array($neuer_status, ['offen', 'in_bearbeitung', 'geschlossen'])) {
            $markForBilling = isset($_POST['abrechnung_mark']);
            $targetBillingStatus = $billingStatus;

            $update_sql = "UPDATE tickets SET status = :status, updated_at = NOW(), abrechnungsart = :abrechnungsart";
            $update_params = [
                'status' => $neuer_status,
                'abrechnungsart' => $selectedBillingType,
                'id' => $ticket_id
            ];

            if (!$billingLocked) {
                $targetBillingStatus = $markForBilling ? 'abzurechnen' : 'offen';
                $update_sql .= ", abrechnung_status = :abrechnung_status, abrechnung_bearbeiter = :abrechnung_bearbeiter, abrechnung_updated_at = :abrechnung_updated_at";
                $update_params['abrechnung_status'] = $targetBillingStatus;
                $update_params['abrechnung_bearbeiter'] = $markForBilling ? $admin_nutzer : null;
                $update_params['abrechnung_updated_at'] = $markForBilling ? date('Y-m-d H:i:s') : null;
            }
            if ($neuer_status === 'geschlossen' && $bearbeitungszeit !== null) {
                $update_sql .= ", bearbeitungszeit_min = :bearbeitungszeit";
                $update_params['bearbeitungszeit'] = $bearbeitungszeit;
            }
            $update_sql .= " WHERE id = :id";
            $stmt_update = $pdo->prepare($update_sql);
            $stmt_update->execute($update_params);

            if ($neuer_status !== $current_status) {
                $log_stmt = $pdo->prepare("INSERT INTO ticket_logs (ticket_id, von_status, nach_status, kommentar, bearbeiter, zeitpunkt)
                    VALUES (:ticket_id, :von, :nach, :kommentar, :bearbeiter, NOW())");
                $log_text = 'Status geändert zu: ' . ucfirst(str_replace('_', ' ', $neuer_status));
                if ($neuer_status === 'geschlossen' && $bearbeitungszeit !== null) {
                    $log_text .= ' - Bearbeitungszeit: ' . $bearbeitungszeit . ' Minuten';
                }
                if (!empty($kommentar_inhalt)) {
                    $log_text .= ' - ' . $kommentar_inhalt;
                }
                $log_stmt->execute([
                    'ticket_id' => $ticket_id,
                    'von' => $current_status,
                    'nach' => $neuer_status,
                    'kommentar' => $log_text,
                    'bearbeiter' => $admin_nutzer
                ]);

                // --- E-MAIL-BENACHRICHTIGUNG MIT LOGIN ---
                $subject_status = "Status-Update für Ihr Ticket #" . $ticket['id'] . " - " . SITE_NAME;
                $login = urlencode($ticket['kunden_login'] ?? '');
                $ticket_link = SITE_URL . "/ts/ticket_details.php?id=" . $ticket['id'] . "&login=" . $login;

                $statusLabelMail = ucfirst(str_replace('_', ' ', $neuer_status));
                $beschreibungHtml = nl2br(htmlspecialchars((string) $ticket['beschreibung'], ENT_QUOTES, 'UTF-8'));
                $statusDetails = [];
                if (!empty($kommentar_inhalt)) {
                    $statusDetails[] = 'Kommentar vom Support: ' . trim($kommentar_inhalt);
                }
                if (!empty($ticket['kunden_login'])) {
                    $statusDetails[] = 'Kundennummer/Login: ' . (string) $ticket['kunden_login'];
                }
                $statusDetailsHtml = '<ul>' . implode('', array_map(static function (string $detail): string {
                    return '<li>' . nl2br(htmlspecialchars($detail, ENT_QUOTES, 'UTF-8')) . '</li>';
                }, $statusDetails)) . '</ul>';
                $statusDetailsText = implode("\n", $statusDetails);
                $body_status_html = buildTicketMailHtml(
                    'Status-Update zu Ihrem Ticket #' . $ticket['id'],
                    'Der aktuelle Stand Ihres Tickets wurde aktualisiert. Die wichtigste Änderung steht direkt oben, Zusatzinfos finden Sie weiter unten kompakt zusammengefasst.',
                    [
                        ['icon' => '🎫', 'label' => 'Ticket', 'value' => '#' . $ticket['id']],
                        ['icon' => '🏷️', 'label' => 'Betreff', 'value' => trim((string) ($ticket['pc_name'] ?? '')) !== '' ? (string) $ticket['pc_name'] : 'Support-Anfrage'],
                        ['icon' => '🚦', 'label' => 'Neuer Status', 'value' => $statusLabelMail],
                        ['icon' => '🔐', 'label' => 'Kundennummer', 'value' => (string) ($ticket['kunden_login'] ?? '')],
                    ],
                    $beschreibungHtml,
                    $statusDetailsHtml,
                    $ticket_link,
                    'Ticket im Kundenportal öffnen',
                    'Kundenportal',
                    $statusLabelMail,
                    'Bitte antworten Sie nicht direkt auf diese E-Mail. Für Rückmeldungen nutzen Sie bitte das Ticketsystem.'
                );
                $body_status_text = 'Status-Update für Ihr Ticket #' . $ticket['id'] . "\n\n"
                    . 'Neuer Status: ' . $statusLabelMail . "\n"
                    . 'Betreff: ' . (trim((string) ($ticket['pc_name'] ?? '')) !== '' ? (string) $ticket['pc_name'] : 'Support-Anfrage') . "\n"
                    . (!empty($ticket['kunden_login']) ? 'Kundennummer/Login: ' . (string) $ticket['kunden_login'] . "\n" : '')
                    . "\nBeschreibung:\n" . (string) $ticket['beschreibung'] . "\n\n"
                    . ($statusDetailsText !== '' ? $statusDetailsText . "\n\n" : '')
                    . 'Ticket-Link: ' . $ticket_link . "\n\n"
                    . 'Bitte antworten Sie nicht direkt auf diese E-Mail. Für Rückmeldungen nutzen Sie bitte das Ticketsystem.' . "\n\n"
                    . 'Mit freundlichen Grüßen' . "\n" . SITE_NAME;

                sendEmail($ticket['ersteller_email'], $ticket['ersteller_name'], $subject_status, $body_status_html, $body_status_text);
                // --- ENDE MAIL ---
            }

            $meldung = "Ticket-Status gespeichert.";
            if (!$billingLocked && $targetBillingStatus !== $billingStatus) {
                $meldung .= $targetBillingStatus === 'abzurechnen'
                    ? ' Ticket zur Abrechnung vorgemerkt.'
                    : ' Ticket aus der Abrechnungsliste entfernt.';
            }
        } else {
            throw new Exception("Ungültiger Status.");
        }

        if (!empty($kommentar_inhalt) && $neuer_status === $current_status) {
            $kommentar_stmt = $pdo->prepare("INSERT INTO ticket_kommentare (ticket_id, autor, kommentar, erstellt_am)
                VALUES (:ticket_id, :autor, :kommentar, NOW())");
            $kommentar_stmt->execute([
                'ticket_id' => $ticket_id,
                'autor' => $admin_nutzer . ' (Admin)',
                'kommentar' => $kommentar_inhalt
            ]);
            notifyCommentChange(
                $ticket_id,
                $ticket['beschreibung'],
                $admin_nutzer . ' (Admin)',
                $kommentar_inhalt,
                $ticket['ersteller_email'],
                $ticket['ersteller_name'],
                ADMIN_EMAIL
            );
            $meldung .= " Kommentar gespeichert.";
        } elseif (!empty($kommentar_inhalt)) {
            // Kommentar nur im Status-Log, trotzdem Benachrichtigung senden
            notifyCommentChange(
                $ticket_id,
                $ticket['beschreibung'],
                $admin_nutzer . ' (Admin)',
                $kommentar_inhalt,
                $ticket['ersteller_email'],
                $ticket['ersteller_name'],
                ADMIN_EMAIL
            );
        }

        $pdo->commit();
        $_SESSION['message'] = $meldung;
        header("Location: ticket_manage.php?id=" . $ticket_id);
        exit;

    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("Fehler bei Verarbeitung: " . $e->getMessage());
        $_SESSION['error'] = "Fehler: " . $e->getMessage();
        header("Location: ticket_manage.php?id=" . $ticket_id);
        exit;
    }
}

// Historie laden
$historie = [];
try {
    $stmt_kommentare = $pdo->prepare("SELECT 'kommentar' as type, autor, kommentar, erstellt_am as zeitpunkt FROM ticket_kommentare WHERE ticket_id = :ticket_id");
    $stmt_kommentare->execute(['ticket_id' => $ticket_id]);
    $historie = array_merge($historie, $stmt_kommentare->fetchAll(PDO::FETCH_ASSOC));

    $stmt_logs = $pdo->prepare("SELECT 'log' as type, bearbeiter, von_status, nach_status, kommentar, zeitpunkt FROM ticket_logs WHERE ticket_id = :ticket_id");
    $stmt_logs->execute(['ticket_id' => $ticket_id]);
    $historie = array_merge($historie, $stmt_logs->fetchAll(PDO::FETCH_ASSOC));

    usort($historie, fn($a, $b) => strtotime($a['zeitpunkt']) - strtotime($b['zeitpunkt']));
} catch (PDOException $e) {
    $fehler = "Fehler beim Laden der Historie.";
    error_log($fehler . ' ' . $e->getMessage());
}

$statusChipMap = [
    'offen' => ['class' => 'status-chip--offen', 'label' => 'Offen'],
    'in_bearbeitung' => ['class' => 'status-chip--inbearbeitung', 'label' => 'Bearbeitung'],
    'geschlossen' => ['class' => 'status-chip--erledigt', 'label' => 'Fertig'],
    'geschlossen_kunde' => ['class' => 'status-chip--erledigt', 'label' => 'Fertig'],
];

$statusValue = is_string($ticket['status']) ? $ticket['status'] : '';
$currentStatusChip = $statusChipMap[$statusValue] ?? [
    'class' => 'status-chip--erledigt',
    'label' => $statusValue !== '' ? ucfirst(str_replace('_', ' ', $statusValue)) : 'Unbekannt',
];

$formatDateTime = static function ($value): string {
    if ($value instanceof DateTimeInterface) {
        return $value->format('d.m.Y H:i') . ' Uhr';
    }
    if (is_numeric($value)) {
        return date('d.m.Y H:i', (int) $value) . ' Uhr';
    }
    if (is_string($value) && trim($value) !== '') {
        $timestamp = strtotime($value);
        if ($timestamp !== false) {
            return date('d.m.Y H:i', $timestamp) . ' Uhr';
        }
    }

    return 'Keine Angabe';
};

$priorityValue = trim((string) ($ticket['prioritaet'] ?? ''));
$priorityLabel = $priorityValue !== '' ? ucfirst($priorityValue) : 'Nicht gesetzt';

$categoryValue = trim((string) ($ticket['kategorie'] ?? ''));
$categoryLabel = $categoryValue !== '' ? $categoryValue : 'Nicht gesetzt';

$createdAtFormatted = $formatDateTime($ticket['created_at'] ?? null);
$updatedAtFormatted = $formatDateTime($ticket['updated_at'] ?? null);

$bearbeitungszeit = $ticket['bearbeitungszeit_min'] ?? null;
$bearbeitungszeitFormatted = $bearbeitungszeit !== null ? number_format((int) $bearbeitungszeit, 0, ',', '.') . ' Min.' : 'Noch nicht angegeben';

$billingStatus = $ticket['abrechnung_status'] ?? 'offen';
$billingStatus = $billingStatus !== '' ? $billingStatus : 'offen';
$billingStatusMap = [
    'offen' => ['label' => 'Offen', 'class' => 'billing-tag--open'],
    'abzurechnen' => ['label' => 'Zur Abrechnung', 'class' => 'billing-tag--pending'],
    'abgerechnet' => ['label' => 'Abgerechnet', 'class' => 'billing-tag--done'],
];
$billingChip = $billingStatusMap[$billingStatus] ?? [
    'label' => ucfirst(str_replace('_', ' ', $billingStatus)),
    'class' => 'billing-tag--open',
];

$billingUpdatedAtRaw = $formatDateTime($ticket['abrechnung_updated_at'] ?? null);
$billingUpdatedAt = $billingUpdatedAtRaw !== 'Keine Angabe' ? $billingUpdatedAtRaw : null;
$billingHandler = trim((string) ($ticket['abrechnung_bearbeiter'] ?? ''));
$billingNote = trim((string) ($ticket['abrechnung_notiz'] ?? ''));

$currentBillingTypeLabel = $billingTypeOptions[$currentBillingType] ?? ucfirst($currentBillingType);

$ticketAttachments = array_values(array_filter([
    $ticket['dateianhang'] ?? '',
    $ticket['datei'] ?? '',
], static fn($value) => is_string($value) && trim($value) !== ''));

$ticketStyles = <<<'HTML'
    <style>
        .ticket-manage-page .portal-subnav {
            margin-bottom: 12px;
        }

        .ticket-manage-page .ticket-back-link {
            margin-top: -8px;
        }

        .ticket-manage-page .ticket-back-link .btn-ghost {
            gap: 10px;
        }

        .ticket-manage-page .panel-header__title span {
            display: inline-flex;
            flex-direction: column;
        }

        .ticket-manage-page .panel-header__title {
            text-shadow: 0 0 18px rgba(255, 212, 59, 0.16);
        }

        .ticket-manage-page .ticket-meta-grid {
            display: grid;
            gap: 18px;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            margin-bottom: 12px;
        }

        .ticket-manage-page .ticket-meta {
            padding: 18px;
            border-radius: 16px;
            background: rgba(15, 23, 42, 0.65);
            border: 1px solid rgba(148, 163, 184, 0.18);
            display: flex;
            flex-direction: column;
            gap: 10px;
            min-height: 120px;
        }

        .ticket-manage-page .ticket-meta--compact {
            min-height: auto;
        }

        .ticket-manage-page .ticket-meta__label {
            font-size: 0.78rem;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: rgba(148, 163, 184, 0.78);
        }

        .ticket-manage-page .ticket-meta__value {
            font-size: 1.05rem;
            font-weight: 500;
            color: #f8fafc;
            display: inline-flex;
            flex-wrap: wrap;
            gap: 8px;
            align-items: center;
        }

        .ticket-manage-page .ticket-meta__value a {
            color: #f6c453;
            text-decoration: none;
        }

        .ticket-manage-page .ticket-meta__value a:hover {
            color: #fff7db;
            text-decoration: underline;
        }

        .ticket-manage-page .ticket-meta__hint {
            font-size: 0.85rem;
            color: rgba(148, 163, 184, 0.75);
            display: inline-flex;
            gap: 6px;
            flex-wrap: wrap;
        }

        .ticket-manage-page .ticket-description {
            margin-top: 24px;
            padding: 22px;
            border-radius: 18px;
            background: rgba(15, 23, 42, 0.55);
            border: 1px solid rgba(148, 163, 184, 0.18);
            line-height: 1.6;
            color: rgba(226, 232, 240, 0.92);
        }

        .ticket-manage-page .ticket-description h2 {
            margin: 0 0 12px;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            font-size: clamp(1.1rem, 2vw, 1.4rem);
        }

        .ticket-manage-page .ticket-description p {
            margin: 0;
            white-space: pre-wrap;
        }

        .ticket-manage-page .ticket-description__note {
            margin-top: 16px;
            font-size: 0.9rem;
            color: rgba(148, 163, 184, 0.8);
        }

        .ticket-manage-page .ticket-attachments {
            margin-top: 16px;
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
        }

        .ticket-manage-page .ticket-attachment {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 10px 16px;
            border-radius: 14px;
            background: rgba(30, 41, 59, 0.72);
            border: 1px solid rgba(148, 163, 184, 0.2);
            color: rgba(226, 232, 240, 0.9);
            text-decoration: none;
        }

        .ticket-manage-page .ticket-attachment:hover {
            border-color: rgba(255, 212, 59, 0.34);
            background: rgba(255, 212, 59, 0.08);
            color: #f8fafc;
        }

        .ticket-manage-page .ticket-action-form {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .ticket-manage-page .ticket-action-form .form-grid {
            display: grid;
            gap: 18px;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        }

        .ticket-manage-page .ticket-action-form label {
            font-size: 0.8rem;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: rgba(148, 163, 184, 0.78);
            display: block;
            margin-bottom: 6px;
        }

        .ticket-manage-page .ticket-action-form select,
        .ticket-manage-page .ticket-action-form input[type='number'],
        .ticket-manage-page .ticket-action-form textarea {
            width: 100%;
            padding: 12px 14px;
            border-radius: 12px;
            border: 1px solid rgba(148, 163, 184, 0.24);
            background: rgba(15, 23, 42, 0.55);
            color: #e2e8f0;
        }

        .ticket-manage-page .ticket-action-form textarea {
            min-height: 140px;
            resize: vertical;
        }

        .ticket-manage-page .ticket-action-form select:focus,
        .ticket-manage-page .ticket-action-form input[type='number']:focus,
        .ticket-manage-page .ticket-action-form textarea:focus {
            outline: none;
            border-color: rgba(255, 212, 59, 0.48);
            box-shadow: 0 0 0 3px rgba(255, 212, 59, 0.16);
        }

        .ticket-manage-page .ticket-action-form .form-field--full {
            grid-column: 1 / -1;
        }

        .ticket-manage-page .form-checkbox {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 12px 14px;
            border-radius: 12px;
            background: rgba(15, 23, 42, 0.45);
            border: 1px solid rgba(148, 163, 184, 0.2);
        }

        .ticket-manage-page .form-checkbox input[type='checkbox'] {
            width: 20px;
            height: 20px;
            accent-color: #f59e0b;
        }

        .ticket-manage-page .form-note {
            font-size: 0.85rem;
            color: rgba(148, 163, 184, 0.75);
            margin-top: 8px;
        }

        .ticket-manage-page .form-actions {
            display: flex;
            justify-content: flex-end;
            gap: 12px;
        }

        .ticket-manage-page .billing-tag {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 6px 14px;
            border-radius: 999px;
            font-size: 0.78rem;
            text-transform: uppercase;
            letter-spacing: 0.1em;
        }

        .ticket-manage-page .billing-tag--open {
            background: rgba(148, 163, 184, 0.22);
            color: #e2e8f0;
        }

        .ticket-manage-page .billing-tag--pending {
            background: rgba(250, 204, 21, 0.22);
            color: #fef3c7;
        }

        .ticket-manage-page .billing-tag--done {
            background: rgba(34, 197, 94, 0.22);
            color: #bbf7d0;
        }

        .ticket-manage-page .ticket-history {
            display: grid;
            gap: 18px;
        }

        .ticket-manage-page .ticket-history__item {
            padding: 20px 22px;
            border-radius: 16px;
            background: rgba(15, 23, 42, 0.55);
            border: 1px solid rgba(148, 163, 184, 0.18);
            display: flex;
            flex-direction: column;
            gap: 14px;
        }

        .ticket-manage-page .ticket-history__meta {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            align-items: center;
            justify-content: space-between;
        }

        .ticket-manage-page .ticket-history__time {
            font-size: 0.85rem;
            color: rgba(148, 163, 184, 0.75);
        }

        .ticket-manage-page .ticket-history__badge {
            font-size: 0.72rem;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            padding: 6px 10px;
            border-radius: 999px;
        }

        .ticket-manage-page .ticket-history__badge--log {
            background: rgba(255, 212, 59, 0.16);
            color: #fde68a;
        }

        .ticket-manage-page .ticket-history__badge--comment {
            background: rgba(148, 163, 184, 0.2);
            color: #e2e8f0;
        }

        .ticket-manage-page .ticket-history__title {
            margin: 0;
            font-size: 1rem;
            font-weight: 500;
            color: #f8fafc;
        }

        .ticket-manage-page .ticket-history__body {
            margin: 0;
            color: rgba(226, 232, 240, 0.9);
            white-space: pre-wrap;
        }

        .ticket-manage-page .status-change {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .ticket-manage-page .status-change__arrow {
            color: rgba(148, 163, 184, 0.65);
            font-size: 0.9rem;
        }

        .ticket-manage-page .history-note {
            font-size: 0.9rem;
            color: rgba(226, 232, 240, 0.9);
            white-space: pre-wrap;
        }

        .ticket-manage-page .ticket-overview .panel-header p {
            color: rgba(148, 163, 184, 0.78);
        }

        @media (max-width: 720px) {
            .ticket-manage-page .ticket-meta {
                min-height: auto;
            }

            .ticket-manage-page .form-actions {
                justify-content: stretch;
            }

            .ticket-manage-page .form-actions .btn-primary {
                width: 100%;
                justify-content: center;
            }
        }
    </style>
HTML;

$formBillingStatus = $ticket['abrechnung_status'] ?? 'offen';
$formBillingLocked = ($formBillingStatus === 'abgerechnet');
$formBillingChecked = ($formBillingStatus === 'abzurechnen');

admin_portal_layout_start(
    'Ticket verwalten – helsystem',
    'helsystem Ticketsystem',
    'Ticketverwaltung',
    [],
    $ticketStyles,
    'ticket-manage-page',
    'ticket'
);
?>
    <div class="portal-subnav">
        <?php include __DIR__ . '/inc/nav.php'; ?>
    </div>

    <section class="panel panel--flat ticket-back-link">
        <a class="btn-ghost" href="dashboard.php">
            <?= portal_icon_svg('arrow-left', 'icon') ?>
            <span>Zurück zur Übersicht</span>
        </a>
    </section>

    <?php if ($meldung): ?>
        <section class="panel">
            <div class="admin-alert admin-alert--success"><?= htmlspecialchars($meldung, ENT_QUOTES, 'UTF-8') ?></div>
        </section>
    <?php endif; ?>

    <?php if ($fehler): ?>
        <section class="panel">
            <div class="admin-alert admin-alert--error"><?= htmlspecialchars($fehler, ENT_QUOTES, 'UTF-8') ?></div>
        </section>
    <?php endif; ?>

    <section class="panel ticket-overview">
        <header class="panel-header">
            <h1 class="panel-header__title">
                <?= portal_icon_svg('ticket', 'heading-icon') ?>
                <span>Ticket #<?= htmlspecialchars($ticket['id'], ENT_QUOTES, 'UTF-8') ?> bearbeiten</span>
            </h1>
            <p>Erstellt von <?= htmlspecialchars($ticket['ersteller_name'], ENT_QUOTES, 'UTF-8') ?> für <?= htmlspecialchars($ticket['firmenname'], ENT_QUOTES, 'UTF-8') ?>.</p>
        </header>

        <div class="ticket-meta-grid">
            <div class="ticket-meta">
                <span class="ticket-meta__label">Status</span>
                <span class="ticket-meta__value">
                    <span class="status-chip <?= htmlspecialchars($currentStatusChip['class'], ENT_QUOTES, 'UTF-8') ?>">
                        <?= htmlspecialchars($currentStatusChip['label'], ENT_QUOTES, 'UTF-8') ?>
                    </span>
                </span>
                <span class="ticket-meta__hint">Zuletzt aktualisiert: <?= htmlspecialchars($updatedAtFormatted, ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <div class="ticket-meta">
                <span class="ticket-meta__label">Priorität</span>
                <span class="ticket-meta__value"><?= htmlspecialchars($priorityLabel, ENT_QUOTES, 'UTF-8') ?></span>
                <?php if ($categoryValue !== ''): ?>
                    <span class="ticket-meta__hint">Kategorie: <?= htmlspecialchars($categoryLabel, ENT_QUOTES, 'UTF-8') ?></span>
                <?php endif; ?>
            </div>
            <div class="ticket-meta">
                <span class="ticket-meta__label">Abrechnungsart</span>
                <span class="ticket-meta__value"><?= htmlspecialchars($currentBillingTypeLabel, ENT_QUOTES, 'UTF-8') ?></span>
                <span class="ticket-meta__hint">Bearbeitungszeit: <?= htmlspecialchars($bearbeitungszeitFormatted, ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <div class="ticket-meta">
                <span class="ticket-meta__label">Abrechnungsstatus</span>
                <span class="ticket-meta__value">
                    <span class="billing-tag <?= htmlspecialchars($billingChip['class'], ENT_QUOTES, 'UTF-8') ?>">
                        <?= htmlspecialchars($billingChip['label'], ENT_QUOTES, 'UTF-8') ?>
                    </span>
                </span>
                <?php if ($billingUpdatedAt): ?>
                    <span class="ticket-meta__hint">
                        <?= $billingHandler !== '' ? 'Bearbeiter: ' . htmlspecialchars($billingHandler, ENT_QUOTES, 'UTF-8') . ' · ' : '' ?><?= htmlspecialchars($billingUpdatedAt, ENT_QUOTES, 'UTF-8') ?>
                    </span>
                <?php endif; ?>
            </div>
            <div class="ticket-meta">
                <span class="ticket-meta__label">Erstellt am</span>
                <span class="ticket-meta__value"><?= htmlspecialchars($createdAtFormatted, ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <div class="ticket-meta">
                <span class="ticket-meta__label">Kontakt</span>
                <span class="ticket-meta__value"><?= htmlspecialchars($ticket['ersteller_name'], ENT_QUOTES, 'UTF-8') ?></span>
                <span class="ticket-meta__hint">
                    <a href="mailto:<?= htmlspecialchars($ticket['ersteller_email'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($ticket['ersteller_email'], ENT_QUOTES, 'UTF-8') ?></a>
                    <?php if (!empty($ticket['telefon'])): ?>
                        <span>· <?= htmlspecialchars($ticket['telefon'], ENT_QUOTES, 'UTF-8') ?></span>
                    <?php endif; ?>
                </span>
            </div>
            <div class="ticket-meta">
                <span class="ticket-meta__label">Firma</span>
                <span class="ticket-meta__value"><?= htmlspecialchars($ticket['firmenname'], ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <div class="ticket-meta ticket-meta--compact">
                <span class="ticket-meta__label">Raum</span>
                <span class="ticket-meta__value"><?= htmlspecialchars($ticket['raum'], ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <div class="ticket-meta ticket-meta--compact">
                <span class="ticket-meta__label">PC-Name</span>
                <span class="ticket-meta__value"><?= htmlspecialchars($ticket['pc_name'], ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        </div>

        <?php if (!empty($ticketAttachments)): ?>
            <div class="ticket-attachments" role="list">
                <?php foreach ($ticketAttachments as $attachment): ?>
                    <span class="ticket-attachment" role="listitem">
                        <?= portal_icon_svg('file', 'icon') ?>
                        <span><?= htmlspecialchars($attachment, ENT_QUOTES, 'UTF-8') ?></span>
                    </span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="ticket-description">
            <h2><?= portal_icon_svg('file-text', 'heading-icon') ?><span>Beschreibung</span></h2>
            <p><?= nl2br(htmlspecialchars($ticket['beschreibung'], ENT_QUOTES, 'UTF-8')) ?></p>
            <?php if ($billingNote !== ''): ?>
                <p class="ticket-description__note">Abrechnungsnotiz: <?= nl2br(htmlspecialchars($billingNote, ENT_QUOTES, 'UTF-8')) ?></p>
            <?php endif; ?>
        </div>
    </section>

    <section class="panel ticket-actions">
        <header class="panel-header">
            <h2 class="panel-header__title">
                <?= portal_icon_svg('edit', 'heading-icon') ?>
                <span>Ticket aktualisieren</span>
            </h2>
            <p>Status, Abrechnung und interne Notizen für dieses Ticket anpassen.</p>
        </header>

        <form method="POST" class="ticket-action-form">
            <div class="form-grid">
                <div class="form-field">
                    <label for="abrechnungsart">Abrechnungsart</label>
                    <select name="abrechnungsart" id="abrechnungsart" required>
                        <?php foreach ($billingTypeOptions as $value => $label): ?>
                            <option value="<?= htmlspecialchars($value, ENT_QUOTES, 'UTF-8') ?>" <?= ($currentBillingType === $value) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-field">
                    <label for="status">Status</label>
                    <select name="status" id="status" required>
                        <option value="offen" <?= ($ticket['status'] === 'offen') ? 'selected' : '' ?>>Offen</option>
                        <option value="in_bearbeitung" <?= ($ticket['status'] === 'in_bearbeitung') ? 'selected' : '' ?>>Bearbeitung</option>
                        <option value="geschlossen" <?= ($ticket['status'] === 'geschlossen') ? 'selected' : '' ?>>Fertig</option>
                    </select>
                </div>

                <div class="form-field form-field--full">
                    <label class="form-checkbox" for="abrechnung_mark">
                        <input type="checkbox" name="abrechnung_mark" id="abrechnung_mark" value="1" <?= $formBillingChecked ? 'checked' : '' ?> <?= $formBillingLocked ? 'disabled' : '' ?>>
                        <span>Zur Abrechnung markieren<?= $formBillingLocked ? ' (bereits abgerechnet)' : '' ?></span>
                    </label>
                    <?php if ($formBillingLocked): ?>
                        <p class="form-note">Dieses Ticket ist bereits abgerechnet und kann nicht erneut vorgemerkt werden.</p>
                    <?php else: ?>
                        <p class="form-note">Markiert das Ticket für die Rechnungsfreigabe in der Abrechnungsliste.</p>
                    <?php endif; ?>
                </div>

                <div class="form-field form-field--full">
                    <label for="kommentar">Kommentar / Notiz</label>
                    <textarea name="kommentar" id="kommentar" rows="4"></textarea>
                    <p class="form-note">Optionaler Hinweis für die Historie – wird dem Kunden per E-Mail mitgeteilt.</p>
                </div>

                <div class="form-field">
                    <label for="bearbeitungszeit">Bearbeitungszeit (Minuten)</label>
                    <input type="number" name="bearbeitungszeit" id="bearbeitungszeit" step="30" min="0" value="<?= htmlspecialchars($ticket['bearbeitungszeit_min'] ?? '', ENT_QUOTES, 'UTF-8') ?>">
                    <p class="form-note">Wird beim Abschluss des Tickets gespeichert.</p>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn-primary">
                    <?= portal_icon_svg('save', 'icon') ?>
                    <span>Speichern &amp; aktualisieren</span>
                </button>
            </div>
        </form>
    </section>

    <section class="panel ticket-history-panel">
        <header class="panel-header">
            <h2 class="panel-header__title">
                <?= portal_icon_svg('clock', 'heading-icon') ?>
                <span>Ticket-Historie</span>
            </h2>
            <p>Chronologisch sortierte Kommentare und Statusänderungen.</p>
        </header>

        <?php if (count($historie)): ?>
            <div class="ticket-history">
                <?php foreach ($historie as $eintrag): ?>
                    <?php
                    $timestamp = $formatDateTime($eintrag['zeitpunkt'] ?? null);
                    $isLogEntry = ($eintrag['type'] ?? '') === 'log';
                    ?>
                    <article class="ticket-history__item" data-type="<?= htmlspecialchars($eintrag['type'], ENT_QUOTES, 'UTF-8') ?>">
                        <div class="ticket-history__meta">
                            <span class="ticket-history__time"><?= htmlspecialchars($timestamp, ENT_QUOTES, 'UTF-8') ?></span>
                            <span class="ticket-history__badge <?= $isLogEntry ? 'ticket-history__badge--log' : 'ticket-history__badge--comment' ?>">
                                <?= $isLogEntry ? 'Statusänderung' : 'Kommentar' ?>
                            </span>
                        </div>

                        <?php if ($isLogEntry): ?>
                            <?php
                            $fromStatus = is_string($eintrag['von_status'] ?? '') ? $eintrag['von_status'] : '';
                            $toStatus = is_string($eintrag['nach_status'] ?? '') ? $eintrag['nach_status'] : '';
                            $fromChip = $statusChipMap[$fromStatus] ?? [
                                'class' => 'status-chip--erledigt',
                                'label' => $fromStatus !== '' ? ucfirst(str_replace('_', ' ', $fromStatus)) : 'Unbekannt',
                            ];
                            $toChip = $statusChipMap[$toStatus] ?? [
                                'class' => 'status-chip--erledigt',
                                'label' => $toStatus !== '' ? ucfirst(str_replace('_', ' ', $toStatus)) : 'Unbekannt',
                            ];
                            ?>
                            <h3 class="ticket-history__title">Aktualisiert von <?= htmlspecialchars($eintrag['bearbeiter'] ?? 'Unbekannt', ENT_QUOTES, 'UTF-8') ?></h3>
                            <div class="status-change">
                                <span class="status-chip <?= htmlspecialchars($fromChip['class'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($fromChip['label'], ENT_QUOTES, 'UTF-8') ?></span>
                                <span class="status-change__arrow">→</span>
                                <span class="status-chip <?= htmlspecialchars($toChip['class'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($toChip['label'], ENT_QUOTES, 'UTF-8') ?></span>
                            </div>
                            <?php if (!empty($eintrag['kommentar'])): ?>
                                <p class="history-note"><?= nl2br(htmlspecialchars($eintrag['kommentar'], ENT_QUOTES, 'UTF-8')) ?></p>
                            <?php endif; ?>
                        <?php else: ?>
                            <h3 class="ticket-history__title">Kommentar von <?= htmlspecialchars($eintrag['autor'] ?? 'Unbekannt', ENT_QUOTES, 'UTF-8') ?></h3>
                            <p class="ticket-history__body"><?= nl2br(htmlspecialchars($eintrag['kommentar'] ?? '', ENT_QUOTES, 'UTF-8')) ?></p>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="empty-state">Keine Historie vorhanden.</p>
        <?php endif; ?>
    </section>
<?php admin_portal_layout_end(); ?>

