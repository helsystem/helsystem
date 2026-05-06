<?php
session_start();
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/lexware.php';

ensureLexwareCustomerColumn($pdo);

function ensureCustomerContractColumns(PDO $pdo): void
{
    $columns = [
        'hat_vertrag' => "ALTER TABLE firmen ADD COLUMN hat_vertrag TINYINT(1) NOT NULL DEFAULT 0 AFTER passwort",
        'vertrag_name' => "ALTER TABLE firmen ADD COLUMN vertrag_name VARCHAR(100) NULL AFTER hat_vertrag",
    ];

    foreach ($columns as $column => $sql) {
        $stmt = $pdo->prepare('SHOW COLUMNS FROM firmen LIKE :column');
        $stmt->execute(['column' => $column]);
        if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
            $pdo->exec($sql);
        }
    }
}

ensureCustomerContractColumns($pdo);

if (!isset($_SESSION['admin_id'])) {
    header("Location: login.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $firmenname = trim($_POST['firmenname'] ?? '');
    $login = trim($_POST['login'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $lexware_customer_number = trim($_POST['lexware_customer_number'] ?? '');
    $passwort = $_POST['passwort'] ?? '';
    $hatVertrag = isset($_POST['hat_vertrag']) ? 1 : 0;

    if (empty($firmenname) || empty($login) || empty($email) || empty($passwort)) {
        header("Location: kunde_neu.php?fehler=Bitte+fülle+alle+Felder+aus.");
        exit;
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        header("Location: kunde_neu.php?fehler=Bitte+gib+eine+gültige+E-Mail-Adresse+ein.");
        exit;
    }

    // Passwort hashen (Empfehlung: password_hash() verwenden!)
    $hashed_passwort = password_hash($passwort, PASSWORD_DEFAULT); // Empfohlen!
    // Alternativ (wenn noch SHA256): $hashed_passwort = hash('sha256', $passwort);

    try {
        $stmt = $pdo->prepare("INSERT INTO firmen (firmenname, login, passwort, email, hat_vertrag, created_at) VALUES (:firmenname, :login, :passwort, :email, :hat_vertrag, NOW())");
        if ($stmt->execute([
            'firmenname' => $firmenname,
            'login' => $login,
            'passwort' => $hashed_passwort,
            'email' => $email,
            'hat_vertrag' => $hatVertrag
        ])) {
            header("Location: kunden_liste.php?meldung=Kunde+erfolgreich+angelegt.");
            exit;
        } else {
            header("Location: kunde_neu.php?fehler=Fehler+beim+Anlegen+des+Kunden.");
            exit;
        }
    } catch (PDOException $e) {
        // Überprüfen auf doppelten Eintrag (z.B. UNIQUE-Constraint auf Login oder Email)
        if ($e->getCode() == '23000') { // SQLSTATE for Integrity constraint violation
            header("Location: kunde_neu.php?fehler=Der+Login+oder+die+E-Mail-Adresse+existiert+bereits.");
        } else {
            header("Location: kunde_neu.php?fehler=Datenbankfehler:+{$e->getMessage()}");
        }
        exit;
    }
} else {
    header("Location: kunde_neu.php");
    exit;
}
?>