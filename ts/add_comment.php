<?php
// add_comment.php
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);

session_start();
require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/config.php'; // config.php muss für E-Mail-Konstanten geladen werden
require_once __DIR__ . '/inc/functions.php'; // functions.php für sendEmail() laden

// Nur eingeloggte Benutzer dürfen Kommentare hinzufügen
if (!isset($_SESSION['firma_id'])) {
    $_SESSION['error'] = "Sie müssen eingeloggt sein, um Kommentare hinzuzufügen.";
    header("Location: index.php");
    exit;
}

// Prüfen, ob das Formular gesendet wurde und die notwendigen Daten vorhanden sind
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['ticket_id']) && isset($_POST['comment_text'])) {
    $ticket_id = (int)$_POST['ticket_id'];
    $comment_text = trim($_POST['comment_text']); // trim entfernt Leerzeichen am Anfang/Ende
    $firma_id = $_SESSION['firma_id']; // Die Firma des aktuell eingeloggten Benutzers

    // Stellen Sie sicher, dass der Kommentar nicht leer ist
    if (empty($comment_text)) {
        $_SESSION['error'] = "Der Kommentar darf nicht leer sein.";
        header("Location: ticket_details.php?id=" . $ticket_id);
        exit;
    }

    try {
        // Zuerst prüfen, ob das Ticket existiert und zur eingeloggten Firma gehört
        // Auch die beschreibung, ersteller_email und ersteller_name laden für die E-Mail
        $stmt_check_ticket = $pdo->prepare("SELECT id, ersteller_email, ersteller_name, beschreibung FROM tickets WHERE id = :ticket_id AND firma_id = :firma_id");
        $stmt_check_ticket->execute(['ticket_id' => $ticket_id, 'firma_id' => $firma_id]);
        $ticket_data = $stmt_check_ticket->fetch(PDO::FETCH_ASSOC);

        if (!$ticket_data) {
            $_SESSION['error'] = "Ticket nicht gefunden oder keine Berechtigung, einen Kommentar hinzuzufügen.";
            header("Location: dashboard.php");
            exit;
        }

        // Kommentar in die Datenbank einfügen
        $stmt_insert_comment = $pdo->prepare(
            "INSERT INTO ticket_kommentare (ticket_id, autor, kommentar, erstellt_am) 
             VALUES (:ticket_id, :autor, :kommentar, NOW())" // NOW() für den aktuellen Zeitstempel
        );

        // Bestimme den Autor des Kommentars.
        // Der Name des eingeloggten Benutzers ist hier passend.
        $autor = $_SESSION['user_name'] ?? 'Kunde'; // Standard auf 'Kunde', falls kein Name in Session
        $user_email = $_SESSION['user_email'] ?? ''; // E-Mail des eingeloggten Benutzers

        $stmt_insert_comment->execute([
            'ticket_id' => $ticket_id,
            'autor' => $autor,
            'kommentar' => $comment_text
        ]);

        $_SESSION['message'] = "Kommentar erfolgreich hinzugefügt.";

        // E-Mail-Benachrichtigung an Admin und Ticketersteller
        notifyCommentChange(
            $ticket_id,
            $ticket_data['beschreibung'],
            $autor,
            $comment_text,
            $ticket_data['ersteller_email'],
            $ticket_data['ersteller_name'],
            $user_email
        );

    } catch (PDOException $e) {
        error_log("Fehler beim Hinzufügen des Kommentars: " . $e->getMessage());
        $_SESSION['error'] = "Beim Hinzufügen des Kommentars ist ein Fehler aufgetreten.";
    }

    // Immer zurück zur Ticketdetails-Seite leiten
    header("Location: ticket_details.php?id=" . $ticket_id);
    exit;

} else {
    // Wenn das Formular nicht korrekt gesendet wurde
    $_SESSION['error'] = "Ungültige Anfrage zum Hinzufügen eines Kommentars.";
    header("Location: dashboard.php"); // Oder eine Fehlerseite
    exit;
}
?>