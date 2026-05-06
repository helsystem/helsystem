<?php

declare(strict_types=1);

if (!defined('HEL_SECURE_CONFIG_LOADER')) {
    define('HEL_SECURE_CONFIG_LOADER', true);
}

$credentialCandidates = [
    __DIR__ . '/../../login/credentials.php',
    __DIR__ . '/../../config/credentials.php',
];

foreach ($credentialCandidates as $candidate) {
    if (is_file($candidate)) {
        require_once $candidate;
        break;
    }
}

if (!defined('LEXWARE_API_BASE')) {
    define('LEXWARE_API_BASE', 'https://api.lexoffice.io/v1');
}

if (!defined('LEXWARE_API_KEY') && defined('CRED_LEXWARE_API_KEY')) {
    define('LEXWARE_API_KEY', (string) CRED_LEXWARE_API_KEY);
}

function lexware_is_configured(): bool
{
    if (!defined('LEXWARE_API_KEY')) {
        return false;
    }

    $apiKey = trim((string) LEXWARE_API_KEY);
    if ($apiKey === '' || str_starts_with($apiKey, 'CRED_')) {
        return false;
    }

    return true;
}

function lexware_request(string $method, string $path, ?array $payload = null): array
{
    if (!lexware_is_configured()) {
        return [
            'status' => 500,
            'body' => null,
            'decoded' => ['error' => 'Lexware Office ist nicht konfiguriert.'],
        ];
    }

    $method = strtoupper(trim($method));
    $url = rtrim(LEXWARE_API_BASE, '/') . '/' . ltrim($path, '/');

    $ch = curl_init($url);
    if ($ch === false) {
        return ['status' => 500, 'body' => null, 'decoded' => ['error' => 'cURL konnte nicht initialisiert werden.']];
    }

    $headers = [
        'Authorization: Bearer ' . LEXWARE_API_KEY,
        'Accept: application/json',
        'Content-Type: application/json',
    ];

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_CONNECTTIMEOUT => 10,
    ]);

    if ($payload !== null) {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json !== false) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
        }
    }

    $responseBody = curl_exec($ch);
    $statusCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($responseBody === false) {
        return [
            'status' => 500,
            'body' => null,
            'decoded' => ['error' => 'Lexware Request fehlgeschlagen: ' . $curlError],
        ];
    }

    $decoded = json_decode((string) $responseBody, true);

    return [
        'status' => $statusCode,
        'body' => $responseBody,
        'decoded' => is_array($decoded) ? $decoded : null,
    ];
}

function ensureLexwareCustomerColumn(PDO $pdo): void
{
    $stmt = $pdo->prepare("SHOW COLUMNS FROM firmen LIKE 'lexware_customer_number'");
    $stmt->execute();
    if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
        $pdo->exec('ALTER TABLE firmen ADD COLUMN lexware_customer_number VARCHAR(64) NULL AFTER login');
        $pdo->exec('ALTER TABLE firmen ADD UNIQUE KEY uniq_firmen_lexware_customer_number (lexware_customer_number)');
    }
}

function ensureLexwareSyncStateTable(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS lexware_sync_state (
'
        . 'state_key VARCHAR(100) NOT NULL PRIMARY KEY,
'
        . 'state_value TEXT NULL,
'
        . 'updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
'
        . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );

    $columns = [];
    $stmt = $pdo->query('SHOW COLUMNS FROM lexware_sync_state');
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $columns[(string) ($row['Field'] ?? '')] = true;
    }

    if (!isset($columns['state_key'])) {
        $pdo->exec('ALTER TABLE lexware_sync_state ADD COLUMN state_key VARCHAR(100) NULL FIRST');
    }
    if (!isset($columns['state_value'])) {
        $pdo->exec('ALTER TABLE lexware_sync_state ADD COLUMN state_value TEXT NULL AFTER state_key');
    }
    if (!isset($columns['updated_at'])) {
        $pdo->exec('ALTER TABLE lexware_sync_state ADD COLUMN updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER state_value');
    }

    // Falls Legacy-Spalten vorhanden sind, Inhalte übernehmen.
    if (isset($columns['state']) && !isset($columns['state_key'])) {
        $pdo->exec('UPDATE lexware_sync_state SET state_key = state WHERE state_key IS NULL OR state_key = ""');
    }
    if (isset($columns['value']) && !isset($columns['state_value'])) {
        $pdo->exec('UPDATE lexware_sync_state SET state_value = `value` WHERE state_value IS NULL');
    }

    $keyInfo = $pdo->query('SHOW INDEX FROM lexware_sync_state WHERE Key_name = "PRIMARY"')->fetch(PDO::FETCH_ASSOC);
    if (!$keyInfo) {
        $pdo->exec('ALTER TABLE lexware_sync_state MODIFY state_key VARCHAR(100) NOT NULL');
        $pdo->exec('ALTER TABLE lexware_sync_state ADD PRIMARY KEY (state_key)');
    }
}

function getLexwareSyncState(PDO $pdo, string $key): ?string
{
    $stmt = $pdo->prepare('SELECT state_value FROM lexware_sync_state WHERE state_key = :state_key LIMIT 1');
    $stmt->execute(['state_key' => $key]);
    $value = $stmt->fetchColumn();
    return $value !== false ? (string) $value : null;
}

function setLexwareSyncState(PDO $pdo, string $key, string $value): void
{
    $stmt = $pdo->prepare('INSERT INTO lexware_sync_state (state_key, state_value) VALUES (:state_key, :state_value) ON DUPLICATE KEY UPDATE state_value = VALUES(state_value)');
    $stmt->execute(['state_key' => $key, 'state_value' => $value]);
}

function getLexwareCustomerMap(PDO $pdo): array
{
    ensureLexwareCustomerColumn($pdo);

    $stmt = $pdo->query('SELECT id, firmenname, login, lexware_customer_number FROM firmen');
    $map = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $login = trim((string) ($row['login'] ?? ''));
        $lexwareNo = trim((string) ($row['lexware_customer_number'] ?? ''));

        if ($login !== '' && !isset($map[$login])) {
            $map[$login] = $row;
        }

        if ($lexwareNo !== '' && !isset($map[$lexwareNo])) {
            $map[$lexwareNo] = $row;
        }
    }
    return $map;
}
