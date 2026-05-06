<?php
// admin/get_user_data.php

session_start();
require_once __DIR__ . '/../inc/db.php';

// Sicherheit: Nur Admins dürfen diese Daten abrufen
if (!isset($_SESSION['admin_id'])) {
    http_response_code(403); // Forbidden
    echo json_encode(['error' => 'Nicht autorisiert.']);
    exit;
}

header('Content-Type: application/json'); // Ausgabe als JSON

$firma_id = (int)($_GET['firma_id'] ?? 0);

if ($firma_id <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Keine gültige Firma-ID bereitgestellt.']);
    exit;
}

if (isset($_GET['search_email'])) {
    $raw = trim((string) $_GET['search_email']);
    if (mb_strlen($raw, 'UTF-8') < 2) {
        echo json_encode([]);
        exit;
    }

    try {
        $stmt = $pdo->prepare("SELECT DISTINCT ersteller_email AS email FROM tickets WHERE firma_id = :firma_id AND ersteller_email <> '' AND ersteller_email LIKE :search_email ORDER BY ersteller_email ASC LIMIT 15");
        $stmt->execute(['firma_id' => $firma_id, 'search_email' => '%' . $raw . '%']);
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
    } catch (PDOException $e) {
        error_log('DB-Fehler bei Email-Suche (admin/get_user_data.php): ' . $e->getMessage());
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
        $stmt = $pdo->prepare("SELECT DISTINCT ersteller_name AS name FROM tickets WHERE firma_id = :firma_id AND ersteller_name <> '' AND ersteller_name LIKE :search_name ORDER BY ersteller_name ASC LIMIT 15");
        $stmt->execute(['firma_id' => $firma_id, 'search_name' => '%' . $raw . '%']);
        echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
    } catch (PDOException $e) {
        error_log('DB-Fehler bei Name-Suche (admin/get_user_data.php): ' . $e->getMessage());
        echo json_encode(['error' => 'Datenbankfehler.']);
    }
    exit;
}

if (isset($_GET['email'])) {
    $email = trim((string) $_GET['email']);
    if ($email === '') {
        echo json_encode(null);
        exit;
    }

    try {
        $stmt = $pdo->prepare("SELECT ersteller_name, ersteller_email, telefon, raum, pc_name, prioritaet, kategorie, abrechnungsart FROM tickets WHERE firma_id = :firma_id AND ersteller_email = :email ORDER BY created_at DESC LIMIT 1");
        $stmt->execute(['firma_id' => $firma_id, 'email' => $email]);
        echo json_encode($stmt->fetch(PDO::FETCH_ASSOC) ?: null);
    } catch (PDOException $e) {
        error_log('DB-Fehler bei Autofill über E-Mail (admin/get_user_data.php): ' . $e->getMessage());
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
        $stmt->execute(['firma_id' => $firma_id, 'name' => $name]);
        echo json_encode($stmt->fetch(PDO::FETCH_ASSOC) ?: null);
    } catch (PDOException $e) {
        error_log('DB-Fehler bei Autofill über Name (admin/get_user_data.php): ' . $e->getMessage());
        echo json_encode(['error' => 'Datenbankfehler.']);
    }
    exit;
}

echo json_encode([]);
?>