<?php
session_start();
require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/lexware.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}

header('Content-Type: application/json; charset=utf-8');

$path = trim((string) ($_GET['path'] ?? ''));
$withMeta = ($_GET['with_meta'] ?? '') === '1';
if (!lexware_is_configured()) {
    http_response_code(500);
    echo json_encode(['error' => 'Lexware Office ist nicht konfiguriert.'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($path === '') {
    http_response_code(400);
    echo json_encode(
        [
            'error' => 'Pfad fehlt.',
            'example' => 'lexware_raw.php?path=contacts?searchTerm=10000&with_meta=1',
        ],
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE
    );
    exit;
}

$response = lexware_request('GET', $path);
$status = (int) ($response['status'] ?? 500);
http_response_code($status);
$data = $response['decoded'] ?? $response['body'] ?? null;
if ($withMeta) {
    $base = defined('LEXWARE_API_BASE') ? LEXWARE_API_BASE : 'https://api.lexware.io';
    $data = [
        'requested_url' => rtrim($base, '/') . '/' . ltrim($path, '/'),
        'status' => $status,
        'data' => $data,
    ];
}
echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
