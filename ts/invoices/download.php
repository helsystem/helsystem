<?php
session_start();

require_once __DIR__ . '/../inc/invoices_fs.php';
require_once __DIR__ . '/../inc/db.php';

$access = $_SESSION['invoice_access'] ?? null;
if (!$access || empty($access['2fa_ok'])) {
    http_response_code(403);
    exit('Zugriff verweigert.');
}

if (!empty($access['expires']) && (int) $access['expires'] < time()) {
    http_response_code(403);
    exit('Sitzung abgelaufen.');
}

$requested = $_GET['file'] ?? '';
if ($requested === '') {
    http_response_code(400);
    exit('Datei nicht angegeben.');
}

$filename = basename($requested);
if ($filename !== $requested) {
    http_response_code(400);
    exit('Ungültiger Dateiname.');
}

$kundennummer = $access['login'] ?? '';
$kundeId = (int)($access['kunde_id'] ?? 0);

if ($kundennummer === '' && $kundeId > 0) {
    try {
        $stmt = $pdo->prepare('SELECT login FROM firmen WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $kundeId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $kundennummer = trim((string)($row['login'] ?? ''));
            $_SESSION['invoice_access']['login'] = $kundennummer;
        }
    } catch (PDOException $e) {
        $kundennummer = '';
    }
}

if ($kundennummer === '') {
    http_response_code(403);
    exit('Zugriff verweigert.');
}

$baseDir = safeCustomerFolder($kundennummer);
$fullPath = $baseDir . $filename;

if (!is_file($fullPath) || !is_readable($fullPath)) {
    http_response_code(404);
    exit('Datei nicht gefunden.');
}

$_SESSION['invoice_access']['expires'] = time() + 1800;

$mime = 'application/pdf';
$size = filesize($fullPath);

header('Content-Type: ' . $mime);
header('Content-Length: ' . $size);
header('Content-Disposition: attachment; filename="' . rawurlencode($filename) . '"');
header('X-Content-Type-Options: nosniff');

readfile($fullPath);
exit;
