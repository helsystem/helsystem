<?php
// ============================================================================
// helsystem - Synology Webhook → automatisches Ticketsystem
// ============================================================================
// Empfängt Systemwarnungen, Statusmeldungen und Ereignisse von Synology NAS
// Geräten und erstellt automatisch Tickets im helsystem-Ticketsystem.
// Zusätzlich wird eine E-Mail-Benachrichtigung an info@helsystem.de gesendet.
// ============================================================================

require_once __DIR__ . '/db.php';
header('Content-Type: application/json');

// ============================================================================
// 1. Sicherheit: API-Key prüfen
// ============================================================================
$shared_key = 'H3lSystemWebhook2025!'; // <-- deinen Key hier einsetzen

if (!isset($_GET['key']) || $_GET['key'] !== $shared_key) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Ungültiger oder fehlender API-Key']);
    exit;
}

// ============================================================================
// 2. Parameter aus URL lesen
// ============================================================================
$firma_param = $_GET['firma'] ?? null;
$nas_name    = $_GET['nas_name'] ?? 'Synology NAS';

// ============================================================================
// 3. JSON-Daten vom POST-Body lesen
// ============================================================================
$input = file_get_contents('php://input');
$data = json_decode($input, true);

$meldung   = trim($data['text'] ?? '');
$severity  = ucfirst(strtolower($data['severity'] ?? 'Unbekannt'));
$ereignis  = $data['event'] ?? 'Allgemeine Systemmeldung';
$kategorie = $data['category'] ?? 'System';
$zeit      = $data['time'] ?? date('Y-m-d H:i:s');
$hostname  = $data['host'] ?? $nas_name;

if ($meldung === '') {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Keine Meldung im Webhook enthalten.']);
    exit;
}

// ============================================================================
// 4. Kunde anhand firmenname ermitteln
// ============================================================================
$firma_id = null;
if ($firma_param) {
    $stmt = $pdo->prepare("SELECT id FROM firmen WHERE firmenname = ?");
    $stmt->execute([$firma_param]);
    $firma_id = $stmt->fetchColumn();
}

if (!$firma_id) {
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => 'Firma nicht gefunden: ' . $firma_param]);
    exit;
}

// ============================================================================
// 5. Ticketbeschreibung aufbauen
// ============================================================================
$beschreibung = <<<EOT
Ereignis: $ereignis
Schweregrad: $severity
Kategorie: $kategorie
Zeit: $zeit
NAS: $hostname

Meldung:
$meldung
EOT;

// ============================================================================
// 6. Ticket speichern
// ============================================================================
try {
    $insert = $pdo->prepare("
        INSERT INTO tickets 
        (firma_id, ersteller_name, ersteller_email, raum, pc_name, beschreibung, status, prioritaet, created_at)
        VALUES 
        (:firma_id, 'Synology NAS', '', '', :pc_name, :beschreibung, 'offen', 'hoch', NOW())
    ");
    $insert->execute([
        ':firma_id'     => $firma_id,
        ':pc_name'      => $hostname,
        ':beschreibung' => $beschreibung
    ]);
    $ticket_id = $pdo->lastInsertId();

    // Kommentar hinzufügen
    $kommentar = $pdo->prepare("
        INSERT INTO ticket_kommentare (ticket_id, autor, kommentar, erstellt_am)
        VALUES (:ticket_id, 'System', 'Ticket automatisch erstellt durch Synology Webhook', NOW())
    ");
    $kommentar->execute([':ticket_id' => $ticket_id]);

    // ========================================================================
    // 7. E-Mail-Benachrichtigung an info@helsystem.de
    // ========================================================================
    $to = "info@helsystem.de";
    $subject = "[Synology Warnung] $ereignis ($severity)";
    $body = "Neue Systemmeldung von $firma_param\n\n" .
            "NAS: $hostname\n" .
            "Schweregrad: $severity\n" .
            "Kategorie: $kategorie\n" .
            "Zeit: $zeit\n\n" .
            "Meldung:\n$meldung\n\n" .
            "Dieses Ereignis wurde automatisch als Ticket #$ticket_id im System angelegt.";

    $headers = "From: system@helsystem.com\r\n" .
               "Reply-To: noreply@helsystem.com\r\n" .
               "X-Mailer: helsystem webhook\r\n";

    @mail($to, $subject, $body, $headers);

    // ========================================================================
    // 8. Logging
    // ========================================================================
    $logFile = __DIR__ . '/../logs/synology_webhook.log';
    if (!file_exists(dirname($logFile))) mkdir(dirname($logFile), 0777, true);
    file_put_contents(
        $logFile,
        sprintf("[%s] Firma: %s | NAS: %s | Ereignis: %s | Schweregrad: %s | Ticket-ID: %s\n",
            date('Y-m-d H:i:s'), $firma_param, $hostname, $ereignis, $severity, $ticket_id),
        FILE_APPEND
    );

    echo json_encode(['status' => 'success', 'ticket_id' => $ticket_id]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Fehler: ' . $e->getMessage()]);
}
?>
