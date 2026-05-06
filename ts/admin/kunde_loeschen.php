<?php
session_start();
require_once __DIR__ . '/../inc/db.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit;
}

$firma_id = (int)($_GET['id'] ?? 0);

if ($firma_id === 0) {
    die("Kunden-ID fehlt.");
}

try {
    // Transaktion starten, um Datenintegrität zu gewährleisten
    $pdo->beginTransaction();

    // Zuerst zugehörige Tickets löschen
    $stmt_tickets = $pdo->prepare("DELETE FROM tickets WHERE firma_id = :firma_id");
    $stmt_tickets->execute(['firma_id' => $firma_id]);

    // Dann den Kunden löschen
    $stmt_firma = $pdo->prepare("DELETE FROM firmen WHERE id = :firma_id LIMIT 1");
    $stmt_firma->execute(['firma_id' => $firma_id]);

    $pdo->commit();

    header("Location: kunden_liste.php?meldung=Kunde+und+zugehörige+Tickets+erfolgreich+gelöscht.");
    exit;

} catch (PDOException $e) {
    $pdo->rollBack();
    header("Location: kunden_liste.php?fehler=Fehler+beim+Löschen+des+Kunden:+{$e->getMessage()}");
    exit;
}
?>