<?php
// ts/admin/kunden_verwalten.php
session_start();
require_once __DIR__ . '/../inc/db.php';

// Wenn eine ID mitkommt: Bearbeitungsseite laden, sonst Liste anzeigen
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id > 0) {
    // Reiche id an die Bearbeitungsseite weiter
    $_GET['id'] = $id;
    require __DIR__ . '/kunde_bearbeiten.php';
} else {
    // Liste anzeigen – keine Fehlermeldung mehr „Kunden-ID fehlt.“
    require __DIR__ . '/kunden_liste.php';
}
