<?php

declare(strict_types=1);

session_start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /ts/cloud.php');
    exit;
}

require_once __DIR__ . '/../ts/inc/db.php';

$login = trim((string)($_POST['login'] ?? ''));
$password = (string)($_POST['passwort'] ?? '');

$_SESSION['cloud_prefill_login'] = $login;

$redirectToLogin = static function (string $message): void {
    $_SESSION['cloud_error'] = $message;
    header('Location: /ts/cloud.php');
    exit;
};

if ($login === '' || $password === '') {
    $redirectToLogin('Bitte geben Sie Ihren Login und das Passwort ein.');
}

try {
    $stmt = $pdo->prepare('SELECT id, firmenname, login, email, passwort, server_api FROM firmen WHERE login = :login LIMIT 1');
    $stmt->execute(['login' => $login]);
    $firma = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $redirectToLogin('Die Anmeldung ist aktuell nicht möglich. Bitte versuchen Sie es später erneut.');
}

if (!$firma) {
    $redirectToLogin('Login fehlgeschlagen. Bitte prüfen Sie Ihre Eingaben.');
}

$hash = (string)($firma['passwort'] ?? '');
if ($hash === '' || !password_verify($password, $hash)) {
    $redirectToLogin('Login fehlgeschlagen. Bitte prüfen Sie Ihre Eingaben.');
}

$serverApi = trim((string)($firma['server_api'] ?? ''));
if ($serverApi === '') {
    unset($_SESSION['cloud_server_api']);
    $_SESSION['cloud_info'] = 'Kein Zugriff möglich – für Ihren Account ist kein Cloud-Server hinterlegt.';
    header('Location: /ts/cloud.php');
    exit;
}

session_regenerate_id(true);

$firmaId = (int)($firma['id'] ?? 0);
$_SESSION['kunde_id'] = $firmaId;
$_SESSION['firma_id'] = $firmaId;
$_SESSION['firma_name'] = $firma['firmenname'] ?? '';
$_SESSION['firma_login'] = $firma['login'] ?? $login;

$email = trim((string)($firma['email'] ?? ''));
if ($email !== '') {
    $_SESSION['email'] = $email;
    $_SESSION['benutzer_email'] = $email;
} else {
    unset($_SESSION['email'], $_SESSION['benutzer_email']);
}

$_SESSION['cloud_server_api'] = $serverApi;
unset($_SESSION['cloud_error']);

header('Location: /server/index.php');
exit;
