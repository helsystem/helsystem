<?php
session_start();
require_once __DIR__ . '/../inc/db.php';

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nutzer   = trim($_POST['nutzer'] ?? '');
    $passwort = $_POST['passwort'] ?? '';

    if (empty($nutzer) || empty($passwort)) {
        header("Location: admin_neu.php?fehler=Bitte+fülle+alle+Felder+aus.");
        exit;
    }

    $hashed_passwort = password_hash($passwort, PASSWORD_DEFAULT);

    try {
        $stmt = $pdo->prepare("INSERT INTO admins (nutzer, passwort) VALUES (:nutzer, :passwort)");
        if ($stmt->execute(['nutzer' => $nutzer, 'passwort' => $hashed_passwort])) {
            header("Location: admin_liste.php?meldung=Administrator+angelegt.");
            exit;
        } else {
            header("Location: admin_neu.php?fehler=Fehler+beim+Anlegen.");
            exit;
        }
    } catch (PDOException $e) {
        if ($e->getCode() == '23000') {
            header("Location: admin_neu.php?fehler=Benutzername+existiert+bereits.");
        } else {
            header("Location: admin_neu.php?fehler=Datenbankfehler:+{$e->getMessage()}");
        }
        exit;
    }
} else {
    header("Location: admin_neu.php");
    exit;
}

