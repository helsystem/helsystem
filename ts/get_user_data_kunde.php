<?php
// get_user_data_kunde.php (im Root-Verzeichnis, direkt neben ticket_erstellen.php)

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();
require_once __DIR__ . '/inc/db.php'; // Pfad anpassen

header('Content-Type: application/json'); // Ausgabe als JSON

// **WICHTIGSTE SICHERHEITSPRÜFUNG FÜR DIE KUNDENSEITE**
// Hole die Firma_ID des eingeloggten Kunden direkt aus der Session
$firma_id_session = $_SESSION['firma_id'] ?? 0;

if ($firma_id_session === 0) {
    http_response_code(403); // Forbidden
    echo json_encode(['error' => 'Nicht autorisiert oder keine Firma-ID in Session.']);
    exit;
}

// Für alle Abfragen wird IMMER die firma_id aus der Session verwendet,
// niemals die aus $_GET, um Manipulation zu verhindern.
$firma_id_to_query = $firma_id_session;


// Fall 1: E-Mail-Vorschläge für Datalist
if (isset($_GET['search_email'])) {
    $raw = trim((string) $_GET['search_email']);
    if (mb_strlen($raw, 'UTF-8') < 2) {
        echo json_encode([]);
        exit;
    }

    try {
        $stmt = $pdo->prepare("SELECT DISTINCT ersteller_email AS email FROM tickets WHERE firma_id = :firma_id AND ersteller_email <> '' AND ersteller_email LIKE :search_email ORDER BY ersteller_email ASC LIMIT 10");
        $stmt->execute(['firma_id' => $firma_id_to_query, 'search_email' => '%' . $raw . '%']);
        $emails = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode($emails);
    } catch (PDOException $e) {
        error_log('DB-Fehler bei Kunden-Email-Suche: ' . $e->getMessage());
        echo json_encode(['error' => 'Datenbankfehler.']);
    }
    exit;
}

if (isset($_GET['search_name'])) {
    $raw = trim((string) $_GET['search_name']);
    if (mb_strlen($raw, 'UTF-8') < 2) {
        echo json_encode([]);
        exit;
    }

    try {
        $stmt = $pdo->prepare("SELECT DISTINCT ersteller_name AS name FROM tickets WHERE firma_id = :firma_id AND ersteller_name <> '' AND ersteller_name LIKE :search_name ORDER BY ersteller_name ASC LIMIT 10");
        $stmt->execute(['firma_id' => $firma_id_to_query, 'search_name' => '%' . $raw . '%']);
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
    } catch (PDOException $e) {
        error_log('DB-Fehler bei Kunden-Name-Suche: ' . $e->getMessage());
        echo json_encode(['error' => 'Datenbankfehler.']);
    }
    exit;
}

// Fall 2: Autofill-Daten für eine spezifische E-Mail
if (isset($_GET['email'])) {
    $email = trim((string) $_GET['email']);
    if ($email === '') {
        echo json_encode(null);
        exit;
    }

    try {
        $stmt = $pdo->prepare("SELECT ersteller_name, ersteller_email, telefon, raum, pc_name, prioritaet, kategorie, abrechnungsart FROM tickets WHERE firma_id = :firma_id AND ersteller_email = :email ORDER BY created_at DESC LIMIT 1");
        $stmt->execute(['firma_id' => $firma_id_to_query, 'email' => $email]);
        $userData = $stmt->fetch(PDO::FETCH_ASSOC);
        echo json_encode($userData ?: null);
    } catch (PDOException $e) {
        error_log('DB-Fehler bei Kunden-Autofill-Daten über E-Mail: ' . $e->getMessage());
        echo json_encode(['error' => 'Datenbankfehler.']);
    }
    exit;
}

if (isset($_GET['name'])) {
    $name = trim((string) $_GET['name']);
    if ($name === '') {
        echo json_encode(null);
        exit;
    }

    try {
        $stmt = $pdo->prepare("SELECT ersteller_name, ersteller_email, telefon, raum, pc_name, prioritaet, kategorie, abrechnungsart FROM tickets WHERE firma_id = :firma_id AND ersteller_name = :name ORDER BY created_at DESC LIMIT 1");
        $stmt->execute(['firma_id' => $firma_id_to_query, 'name' => $name]);
        $userData = $stmt->fetch(PDO::FETCH_ASSOC);
        echo json_encode($userData ?: null);
    } catch (PDOException $e) {
        error_log('DB-Fehler bei Kunden-Autofill-Daten über Name: ' . $e->getMessage());
        echo json_encode(['error' => 'Datenbankfehler.']);
    }
    exit;
}

echo json_encode([]); // Standardfall: nichts gefunden oder falsche Anfrage
?>