<?php
// receive_email.php - verarbeitet eingehende E-Mails und fügt sie als Kommentar hinzu

require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/functions.php';

$rawEmail = file_get_contents('php://stdin');
if (!$rawEmail) {
    error_log('Keine E-Mail-Daten gefunden.');
    exit;
}

// Header und Body trennen
list($headerText, $bodyText) = preg_split("/\r?\n\r?\n/", $rawEmail, 2);
$headers = [];
foreach (preg_split("/\r?\n/", $headerText) as $line) {
    if (preg_match('/^([^:]+):\s*(.*)$/', $line, $m)) {
        $name = strtolower(trim($m[1]));
        $value = trim($m[2]);
        if (isset($headers[$name])) {
            $headers[$name] .= ' ' . $value;
        } else {
            $headers[$name] = $value;
        }
    }
}

$subject = $headers['subject'] ?? '';
$from = $headers['from'] ?? '';

if (!preg_match('/Ticket\s*#(\d+)/i', $subject, $m)) {
    error_log('Keine Ticket-ID im Betreff gefunden: ' . $subject);
    exit;
}
$ticket_id = (int)$m[1];

// E-Mail-Adresse des Absenders extrahieren
if (preg_match('/<([^>]+)>/', $from, $m)) {
    $from_email = strtolower(trim($m[1]));
    $from_name = trim(str_replace($m[0], '', $from));
} else {
    $from_email = strtolower(trim($from));
    $from_name = $from_email;
}

// Nur den neuen Text vor Zitatblöcken herausfiltern
$body_lines = preg_split("/\r?\n/", $bodyText);
$new_lines = [];
foreach ($body_lines as $line) {
    if (preg_match('/^>/', $line) || preg_match('/^On .*wrote:/', $line)) {
        break;
    }
    if (trim($line) === '') {
        $new_lines[] = '';
    } else {
        $new_lines[] = $line;
    }
}
$comment_text = trim(implode("\n", $new_lines));
if ($comment_text === '') {
    error_log('Kein neuer Kommentartext gefunden.');
    exit;
}

// Ticketinformationen laden
$stmt = $pdo->prepare("SELECT beschreibung, ersteller_email, ersteller_name FROM tickets WHERE id = :id LIMIT 1");
$stmt->execute(['id' => $ticket_id]);
$ticket = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$ticket) {
    error_log('Ticket nicht gefunden: ' . $ticket_id);
    exit;
}

// Kommentar speichern
$stmt_comment = $pdo->prepare("INSERT INTO ticket_kommentare (ticket_id, autor, kommentar, erstellt_am) VALUES (:ticket_id, :autor, :kommentar, NOW())");
$stmt_comment->execute([
    'ticket_id' => $ticket_id,
    'autor' => $from_name,
    'kommentar' => $comment_text
]);

// Benachrichtigungen senden
notifyCommentChange(
    $ticket_id,
    $ticket['beschreibung'],
    $from_name,
    $comment_text,
    $ticket['ersteller_email'],
    $ticket['ersteller_name'],
    $from_email
);
?>
