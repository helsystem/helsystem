<?php
// admin/ticket_admin_speichern.php

session_start();
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/config.php';   // NEU: Konfigurationsdatei laden
require_once __DIR__ . '/../inc/functions.php'; // NEU: E-Mail-Funktionen laden

if (!isset($_SESSION['admin_id'])) {
    $_SESSION['error'] = 'Sie müssen als Administrator angemeldet sein.';
    header("Location: login.php");
    exit;
}

// ... Dein bestehender PHP-Code zur Verarbeitung des Formulars und zur Validierung ...

// Annahme: Diese Variablen sind aus deinem Formular verfügbar
$firma_id = (int)($_POST['firma_id'] ?? 0);
$ersteller_name = trim($_POST['ersteller_name'] ?? '');
$ersteller_email = trim($_POST['ersteller_email'] ?? '');
$telefon = trim($_POST['telefon'] ?? '');
$raum = trim($_POST['raum'] ?? '');
$pc_name = trim($_POST['pc_name'] ?? '');
$beschreibung = trim($_POST['beschreibung'] ?? '');
$prioritaet = trim($_POST['prioritaet'] ?? 'normal');
$kategorie = trim($_POST['kategorie'] ?? 'allgemein');
// Für den Dateianhang: Annahme, dass du das Dateiupload bereits verwaltest
$dateianhang = ''; // Setze dies auf den Dateinamen, wenn ein Anhang hochgeladen wurde

// Hole den Firmennamen für die E-Mail
$firmenname = 'Unbekannte Firma';
$kundenLogin = '';
try {
    $stmt_firma = $pdo->prepare("SELECT firmenname, login FROM firmen WHERE id = :id LIMIT 1");
    $stmt_firma->execute(['id' => $firma_id]);
    $firma_data = $stmt_firma->fetch(PDO::FETCH_ASSOC);
    if ($firma_data) {
        $firmenname = $firma_data['firmenname'];
        $kundenLogin = $firma_data['login'] ?? '';
    }
} catch (PDOException $e) {
    error_log("Fehler beim Laden des Firmennamens für E-Mail (admin/ticket_admin_speichern.php): " . $e->getMessage());
}


// --- HIER BEGINNT DER BEREICH, WO DAS TICKET GESPEICHERT WIRD ---
// Dies ist ein Beispiel-INSERT-Statement. Passe es an dein tatsächliches Statement an.
try {
    $stmt = $pdo->prepare("INSERT INTO tickets (firma_id, ersteller_name, ersteller_email, telefon, raum, pc_name, beschreibung, status, created_at, updated_at, prioritaet, kategorie, dateianhang) VALUES (:firma_id, :ersteller_name, :ersteller_email, :telefon, :raum, :pc_name, :beschreibung, 'offen', NOW(), NOW(), :prioritaet, :kategorie, :dateianhang)");

    if ($stmt->execute([
        'firma_id' => $firma_id,
        'ersteller_name' => $ersteller_name,
        'ersteller_email' => $ersteller_email,
        'telefon' => $telefon,
        'raum' => $raum,
        'pc_name' => $pc_name,
        'beschreibung' => $beschreibung,
        'prioritaet' => $prioritaet,
        'kategorie' => $kategorie,
        'dateianhang' => $dateianhang // Stelle sicher, dass dies den tatsächlichen Dateinamen enthält
    ])) {
        $ticket_id = $pdo->lastInsertId(); // ID des neu erstellten Tickets

        // --- E-MAIL-BENACHRICHTIGUNGEN (NEU HINZUGEFÜGT) ---

        // 1. Admin-Benachrichtigung
        $subject_admin = 'Neues Ticket #' . $ticket_id . ' - ' . $firmenname . ' (Admin-Erstellt)';
        $adminTicketLink = rtrim(SITE_URL, '/') . '/ts/admin/ticket_manage.php?id=' . $ticket_id;
        $kundenTicketLink = rtrim(SITE_URL, '/') . '/ts/ticket_details.php?id=' . $ticket_id;
        $beschreibungHtml = nl2br(htmlspecialchars($beschreibung, ENT_QUOTES, 'UTF-8'));
        $adminDetails = [];
        if ($ersteller_email !== '') {
            $adminDetails[] = 'E-Mail: ' . $ersteller_email;
        }
        if ($telefon !== '') {
            $adminDetails[] = 'Telefon: ' . $telefon;
        }
        if ($raum !== '') {
            $adminDetails[] = 'Raum: ' . $raum;
        }
        if ($pc_name !== '') {
            $adminDetails[] = 'PC-Name: ' . $pc_name;
        }
        $adminDetails[] = 'Kategorie: ' . ucfirst($kategorie);
        $adminDetailsHtml = '<ul>' . implode('', array_map(static function (string $detail): string {
            return '<li>' . htmlspecialchars($detail, ENT_QUOTES, 'UTF-8') . '</li>';
        }, $adminDetails)) . '</ul>';
        $adminDetailsText = implode("\n", $adminDetails);
        $body_admin_html = buildTicketMailHtml(
            'Neues Ticket eingegangen',
            'Ein Administrator hat gerade ein neues Support-Ticket angelegt. Die wichtigsten Informationen stehen direkt oben, die ergänzenden Details weiter unten etwas kompakter.',
            [
                ['icon' => '🎫', 'label' => 'Ticket', 'value' => '#' . $ticket_id],
                ['icon' => '🏢', 'label' => 'Firma', 'value' => $firmenname],
                ['icon' => '👤', 'label' => 'Ersteller', 'value' => $ersteller_name],
                ['icon' => '⚡', 'label' => 'Priorität', 'value' => ucfirst($prioritaet)],
            ],
            $beschreibungHtml,
            $adminDetailsHtml,
            $adminTicketLink,
            'Ticket im Adminbereich öffnen',
            'Admin-Benachrichtigung',
            'Offen',
            'Bitte antworten Sie nicht direkt auf diese E-Mail. Nutzen Sie stattdessen das Ticketsystem.'
        );
        $body_admin_text = 'Neues Ticket eingegangen (Admin erstellt)' . "\n\n"
            . 'Ticket-ID: #' . $ticket_id . "\n"
            . 'Firma: ' . $firmenname . "\n"
            . 'Ersteller: ' . $ersteller_name . "\n"
            . 'Priorität: ' . ucfirst($prioritaet) . "\n"
            . 'Status: Offen' . "\n\n"
            . 'Beschreibung:' . "\n" . $beschreibung . "\n\n"
            . $adminDetailsText . "\n\n"
            . 'Admin-Link: ' . $adminTicketLink . "\n\n"
            . 'Bitte antworten Sie nicht direkt auf diese E-Mail. Nutzen Sie stattdessen das Ticketsystem.' . "\n\n"
            . 'Mit freundlichen Grüßen' . "\n" . SITE_NAME;
        sendEmail(ADMIN_EMAIL, 'Admin', $subject_admin, $body_admin_html, $body_admin_text);

        // 2. Bestätigungs-E-Mail an Ticket-Ersteller
        $subject_user = 'Bestätigung: Ihr Ticket #' . $ticket_id . ' wurde erstellt (durch Admin)';
        $customerDetails = [];
        if ($pc_name !== '') {
            $customerDetails[] = 'PC-Name: ' . $pc_name;
        }
        $customerDetails[] = 'Kategorie: ' . ucfirst($kategorie);
        if ($kundenLogin !== '') {
            $customerDetails[] = 'Kundennummer/Login: ' . $kundenLogin;
        }
        $customerDetailsHtml = '<ul>' . implode('', array_map(static function (string $detail): string {
            return '<li>' . htmlspecialchars($detail, ENT_QUOTES, 'UTF-8') . '</li>';
        }, $customerDetails)) . '</ul>';
        $customerDetailsText = implode("\n", $customerDetails);
        $body_user_html = buildTicketMailHtml(
            'Ihr Ticket #' . $ticket_id . ' wurde für Sie angelegt',
            'Unser Support-Team hat Ihre Anfrage bereits im Ticketsystem angelegt. Die wichtigsten Infos sehen Sie direkt oben; weitere Angaben finden Sie weiter unten kompakt zusammengefasst.',
            [
                ['icon' => '🎫', 'label' => 'Ticket', 'value' => '#' . $ticket_id],
                ['icon' => '🏢', 'label' => 'Firma', 'value' => $firmenname],
                ['icon' => '🚦', 'label' => 'Status', 'value' => 'Offen'],
                ['icon' => '⚡', 'label' => 'Priorität', 'value' => ucfirst($prioritaet)],
            ],
            $beschreibungHtml,
            $customerDetailsHtml,
            $kundenTicketLink,
            'Status im Kundenportal prüfen',
            'Kundenportal',
            'Offen',
            'Bitte antworten Sie nicht direkt auf diese E-Mail. Für Rückmeldungen nutzen Sie bitte das Ticketsystem.'
        );
        $body_user_text = 'Bestätigung: Ihr Ticket #' . $ticket_id . ' wurde erstellt (durch Admin)' . "\n\n"
            . 'Firma: ' . $firmenname . "\n"
            . 'Status: Offen' . "\n"
            . 'Priorität: ' . ucfirst($prioritaet) . "\n\n"
            . 'Beschreibung:' . "\n" . $beschreibung . "\n\n"
            . $customerDetailsText . "\n\n"
            . 'Ticket-Link: ' . $kundenTicketLink . "\n\n"
            . 'Bitte antworten Sie nicht direkt auf diese E-Mail. Für Rückmeldungen nutzen Sie bitte das Ticketsystem.' . "\n\n"
            . 'Mit freundlichen Grüßen' . "\n" . SITE_NAME;
        sendEmail($ersteller_email, $ersteller_name, $subject_user, $body_user_html, $body_user_text);

        // --- ENDE E-MAIL-BENACHRICHTIGUNGEN ---

        $_SESSION['message'] = "Ticket erfolgreich erstellt! Ticket-ID: " . $ticket_id;
        header("Location: dashboard.php"); // Oder eine Erfolgsseite im Admin-Bereich
        exit;

    } else {
        $_SESSION['error'] = "Fehler beim Erstellen des Tickets.";
        header("Location: admin/ticket_admin_erstellen.php"); // Zurück zum Formular
        exit;
    }
} catch (PDOException $e) {
    error_log("DB-Fehler beim Erstellen des Tickets (admin/ticket_admin_speichern.php): " . $e->getMessage());
    $_SESSION['error'] = "Datenbankfehler beim Erstellen des Tickets.";
    header("Location: admin/ticket_admin_erstellen.php");
    exit;
}
?>