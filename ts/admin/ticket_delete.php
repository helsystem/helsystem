<?php
session_start();
require_once __DIR__ . '/../inc/db.php'; // Pfad zur Datenbankverbindung

// Überprüfen, ob der Admin angemeldet ist
if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit;
}

// Überprüfen, ob eine Ticket-ID übergeben wurde
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    $_SESSION['error_message'] = 'Ungültige Ticket-ID.';
    header("Location: dashboard.php");
    exit;
}

$ticket_id = $_GET['id'];

try {
    // Optional: Überprüfen, ob das Ticket existiert, bevor es gelöscht wird
    $stmt_check = $pdo->prepare("SELECT id FROM tickets WHERE id = ?");
    $stmt_check->execute([$ticket_id]);
    if ($stmt_check->rowCount() === 0) {
        $_SESSION['error_message'] = 'Ticket mit dieser ID wurde nicht gefunden.';
        header("Location: dashboard.php");
        exit;
    }

    // Löschen des Tickets aus der Datenbank
    $stmt_delete = $pdo->prepare("DELETE FROM tickets WHERE id = ?");
    $stmt_delete->execute([$ticket_id]);

    $_SESSION['success_message'] = 'Ticket #' . htmlspecialchars($ticket_id) . ' wurde erfolgreich gelöscht.';
    header("Location: dashboard.php");
    exit;

} catch (PDOException $e) {
    // Fehlerbehandlung
    $_SESSION['error_message'] = 'Fehler beim Löschen des Tickets: ' . $e->getMessage();
    error_log("Fehler beim Löschen von Ticket {$ticket_id}: " . $e->getMessage()); // Für interne Logs
    header("Location: dashboard.php");
    exit;
}
?>