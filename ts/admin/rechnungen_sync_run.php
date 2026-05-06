<?php
session_start();
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/lexware.php';
require_once __DIR__ . '/inc/lexware_invoice_importer.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: kunden_rechnungszugriff.php');
    exit;
}

$token = $_POST['token'] ?? '';
if (empty($_SESSION['lexware_sync_token']) || !hash_equals($_SESSION['lexware_sync_token'], $token)) {
    $_SESSION['lexware_sync_status'] = [
        'status' => 'error',
        'message' => 'Ungültiger Import-Token. Bitte Seite neu laden.',
        'details' => [],
    ];
    header('Location: kunden_rechnungszugriff.php');
    exit;
}

$returnTo = $_POST['return_to'] ?? 'kunden_rechnungszugriff.php';
set_time_limit(0);

try {
    $importer = new LexwareInvoiceImporter($pdo);
    $result = $importer->run();
    $details = [];
    $details[] = sprintf('Geprüft: %d', $result['checked']);
    $details[] = sprintf('Neu gespeichert: %d', $result['downloaded']);
    $details[] = sprintf('Übersprungen: %d', $result['skipped']);
    $details[] = sprintf('Rechnungsentwürfe ohne PDF: %d', (int) ($result['draftWithoutPdf'] ?? 0));
    $details[] = sprintf('Ohne PDF (nicht Entwurf): %d', (int) ($result['withoutPdf'] ?? 0));
    if (!empty($result['errors'])) {
        $details = array_merge($details, array_slice($result['errors'], 0, 10));
    }

    $debug = [];
    foreach (array_slice((array) ($result['log'] ?? []), 0, 30) as $line) {
        $debug[] = '[LOG] ' . $line;
    }
    foreach (array_slice((array) ($result['errors'] ?? []), 0, 30) as $line) {
        $debug[] = '[ERR] ' . $line;
    }

    $_SESSION['lexware_sync_status'] = [
        'status' => empty($result['errors']) ? 'ok' : 'warn',
        'message' => empty($result['errors']) ? 'Lexware-Import abgeschlossen.' : 'Import abgeschlossen, aber mit Hinweisen.',
        'details' => $details,
        'debug' => $debug,
    ];
} catch (Throwable $e) {
    $_SESSION['lexware_sync_status'] = [
        'status' => 'error',
        'message' => 'Lexware-Import fehlgeschlagen: ' . $e->getMessage(),
        'details' => [],
        'debug' => ['[EXCEPTION] ' . $e->getMessage()],
    ];
}

header('Location: ' . $returnTo);
exit;
