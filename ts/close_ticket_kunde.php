<?php
// close_ticket_kunde.php

// Debugging-Einstellungen für den Produktivbetrieb:
ini_set('display_errors', 0); // WICHTIG: Auf 0 setzen im Produktivbetrieb
ini_set('display_startup_errors', 0); // WICHTIG: Auf 0 setzen
error_reporting(E_ALL);

session_start();
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/functions.php'; // Für die E-Mail-Funktion

// Benutzer muss eingeloggt sein
if (!isset($_SESSION['firma_id'])) {
    $_SESSION['error'] = "Sie müssen eingeloggt sein, um diese Aktion durchzuführen."; // Angepasste Fehlermeldung
    header("Location: index.php");
    exit;
}

// Die Ticket-ID kommt per POST von dem Formular in ticket_details.php
$ticket_id = (int)($_POST['ticket_id'] ?? 0); // *** HIER WURDE VON $_GET AUF $_POST GEÄNDERT ***
$firma_id = $_SESSION['firma_id'];

// Initialisiere error/message, damit wir sie konsistent setzen können
$_SESSION['error'] = '';
$_SESSION['message'] = '';

if ($ticket_id > 0) {
    try {
        // Zuerst prüfen, ob das Ticket existiert und zur eingeloggten Firma gehört und "offen" oder "in_bearbeitung" ist
        $stmt_check_ticket = $pdo->prepare("SELECT id, status, ersteller_email, ersteller_name, beschreibung FROM tickets WHERE id = :ticket_id AND firma_id = :firma_id LIMIT 1");
        $stmt_check_ticket->execute(['ticket_id' => $ticket_id, 'firma_id' => $firma_id]);
        $ticket = $stmt_check_ticket->fetch(PDO::FETCH_ASSOC);

        if (!$ticket) {
            $_SESSION['error'] = "Ticket nicht gefunden oder keine Berechtigung zum Schließen.";
            header("Location: dashboard.php"); // Umleiten zum Dashboard, wenn Ticket nicht gefunden/berechtigt
            exit;
        }

        if ($ticket['status'] === 'offen' || $ticket['status'] === 'in_bearbeitung') {
            $stmt_update = $pdo->prepare("UPDATE tickets SET status = 'geschlossen', updated_at = NOW() WHERE id = :ticket_id");
            if ($stmt_update->execute(['ticket_id' => $ticket_id])) {
                $_SESSION['message'] = "Ticket #" . $ticket_id . " wurde erfolgreich geschlossen.";

                $customerTicketUrl = rtrim((string) SITE_URL, '/') . '/ts/ticket_details.php?id=' . $ticket_id;
                $adminTicketUrl = rtrim((string) SITE_URL, '/') . '/ts/admin/ticket_manage.php?id=' . $ticket_id;
                $detailsHtml = '<ul><li>Der Kunde hat das Ticket im Kundenportal geschlossen.</li></ul>';
                $detailsText = 'Der Kunde hat das Ticket im Kundenportal geschlossen.';
                $ticketTitle = trim((string) ($ticket['beschreibung'] ?? ''));
                if ($ticketTitle === '') {
                    $ticketTitle = 'Ticket';
                } elseif (function_exists('mb_substr')) {
                    $ticketTitle = mb_substr($ticketTitle, 0, 120);
                } else {
                    $ticketTitle = substr($ticketTitle, 0, 120);
                }

                notifyTicketStakeholders(
                    $ticket_id,
                    'Ticket durch Kunden geschlossen',
                    $ticketTitle,
                    (string) ($ticket['beschreibung'] ?? ''),
                    'Geschlossen',
                    (string) ($ticket['ersteller_name'] ?? ''),
                    'Kunde',
                    (string) ($ticket['ersteller_email'] ?? ''),
                    (string) ($ticket['ersteller_name'] ?? ''),
                    $customerTicketUrl,
                    $adminTicketUrl,
                    $detailsHtml,
                    $detailsText,
                    false, // Keine Bestätigungsmail an Kunden – er hat es selbst geschlossen
                    true
                );

            } else {
                $_SESSION['error'] = "Fehler beim Schließen des Tickets (Datenbank-Update fehlgeschlagen).";
            }
        } else {
            $_SESSION['error'] = "Dieses Ticket kann nicht geschlossen werden, da es den Status '" . htmlspecialchars(ucfirst(str_replace('_', ' ', $ticket['status']))) . "' hat.";
        }
    } catch (PDOException $e) {
        error_log("Fehler beim Schließen des Tickets: " . $e->getMessage());
        $_SESSION['error'] = "Ein Datenbankfehler ist aufgetreten: " . $e->getMessage();
    }
} else {
    // Dieser Block wird jetzt nur noch erreicht, wenn POST['ticket_id'] nicht übergeben wurde oder 0 ist
    $_SESSION['error'] = "Ungültige Ticket-ID zur Verarbeitung übermittelt."; // Angepasste Meldung
}

// Nach allen Aktionen IMMER zurück zur Ticket-Details-Seite mit der korrekten ID
// Oder zum Dashboard, wenn der Prozess komplett abgeschlossen ist und man keine Details mehr sehen will
header("Location: ticket_details.php?id=" . $ticket_id);
exit;
?>