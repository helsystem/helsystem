<?php
require __DIR__ . '/login/credentials.php';
$pdo = new PDO(
    'mysql:host=' . CRED_DB_HOST . ';dbname=' . CRED_DB_NAME . ';charset=utf8mb4',
    CRED_DB_USER,
    CRED_DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
$stmt = $pdo->query('SELECT id, firmenname, login, email FROM firmen ORDER BY id ASC LIMIT 20');
echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
