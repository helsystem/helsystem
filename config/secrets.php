<?php
/**
 * Zentrale, nicht öffentlich ausliefernbare Geheimnis-Datei.
 *
 * Lädt Werte bevorzugt aus Umgebungsvariablen bzw. einer lokalen .env-Datei.
 * Die eigentlichen Secrets gehören nicht ins Repository.
 */

declare(strict_types=1);

if (!defined('HEL_SECURE_CONFIG_LOADER')) {
    http_response_code(403);
    exit('Forbidden');
}

$envFiles = [
    dirname(__DIR__) . '/.env',
    __DIR__ . '/.env',
];

foreach ($envFiles as $envFile) {
    if (!is_file($envFile) || !is_readable($envFile)) {
        continue;
    }

    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        continue;
    }

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }

        if (str_starts_with($line, 'export ')) {
            $line = trim(substr($line, 7));
        }

        $parts = explode('=', $line, 2);
        if (count($parts) !== 2) {
            continue;
        }

        $name = trim($parts[0]);
        $value = trim($parts[1]);
        if ($name === '') {
            continue;
        }

        if ((str_starts_with($value, '"') && str_ends_with($value, '"')) || (str_starts_with($value, "'") && str_ends_with($value, "'"))) {
            $value = substr($value, 1, -1);
        }

        if (getenv($name) === false) {
            putenv($name . '=' . $value);
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }
    }
}

/**
 * @return mixed
 */
function helsystem_secret_env(string $name, $default = null)
{
    $value = getenv($name);
    if ($value !== false) {
        return $value;
    }

    if (array_key_exists($name, $_ENV)) {
        return $_ENV[$name];
    }

    if (array_key_exists($name, $_SERVER)) {
        return $_SERVER[$name];
    }

    return $default;
}

$required = [
    'WS_DB_HOST',
    'WS_DB_NAME',
    'WS_DB_USER',
    'WS_DB_PASS',
    'WS_SMTP_HOST',
    'WS_SMTP_PORT',
    'WS_SMTP_USERNAME',
    'WS_SMTP_PASSWORD',
    'WS_SMTP_ENCRYPTION',
    'WS_MAILCOW_URL',
    'WS_MAILCOW_API_KEY',
    'WS_LEXWARE_LOGIN',
    'WS_LEXWARE_API_KEY',
];

$imapHost = (string) helsystem_secret_env('WS_IMAP_HOST', (string) helsystem_secret_env('WS_SMTP_HOST', ''));
$imapPort = (int) helsystem_secret_env('WS_IMAP_PORT', 993);
$imapEncryption = (string) helsystem_secret_env('WS_IMAP_ENCRYPTION', 'ssl');
$imapUsername = (string) helsystem_secret_env('WS_IMAP_USERNAME', (string) helsystem_secret_env('WS_SMTP_USERNAME', ''));
$imapPassword = (string) helsystem_secret_env('WS_IMAP_PASSWORD', (string) helsystem_secret_env('WS_SMTP_PASSWORD', ''));
$imapFolder = (string) helsystem_secret_env('WS_IMAP_FOLDER', 'INBOX');
$imapProcessedFolder = (string) helsystem_secret_env('WS_IMAP_PROCESSED_FOLDER', 'INBOX.Processed');
$imapMarkSeen = filter_var(helsystem_secret_env('WS_IMAP_MARK_SEEN', true), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
$imapMaxPerRun = (int) helsystem_secret_env('WS_IMAP_MAX_PER_RUN', 100);

$missing = [];
foreach ($required as $name) {
    $value = helsystem_secret_env($name);
    if ($value === null || $value === false || trim((string) $value) === '') {
        $missing[] = $name;
    }
}

if ($missing !== []) {
    throw new RuntimeException('Fehlende Ticketsystem-Secrets: ' . implode(', ', $missing));
}

return [
    'database' => [
        'host' => (string) helsystem_secret_env('WS_DB_HOST'),
        'name' => (string) helsystem_secret_env('WS_DB_NAME'),
        'user' => (string) helsystem_secret_env('WS_DB_USER'),
        'pass' => (string) helsystem_secret_env('WS_DB_PASS'),
    ],
    'smtp' => [
        'host'       => (string) helsystem_secret_env('WS_SMTP_HOST'),
        'port'       => (int) helsystem_secret_env('WS_SMTP_PORT'),
        'username'   => (string) helsystem_secret_env('WS_SMTP_USERNAME'),
        'password'   => (string) helsystem_secret_env('WS_SMTP_PASSWORD'),
        'encryption' => (string) helsystem_secret_env('WS_SMTP_ENCRYPTION'),
    ],
    'imap' => [
        'host'             => $imapHost,
        'port'             => $imapPort,
        'encryption'       => $imapEncryption,
        'username'         => $imapUsername,
        'password'         => $imapPassword,
        'folder'           => $imapFolder,
        'processed_folder' => $imapProcessedFolder,
        'mark_seen'        => $imapMarkSeen ?? true,
        'max_per_run'      => $imapMaxPerRun > 0 ? $imapMaxPerRun : 100,
    ],
    'mailcow' => [
        'url'     => (string) helsystem_secret_env('WS_MAILCOW_URL'),
        'api_key' => (string) helsystem_secret_env('WS_MAILCOW_API_KEY'),
    ],
    'lexware' => [
        'login'  => (string) helsystem_secret_env('WS_LEXWARE_LOGIN'),
        'apiKey' => (string) helsystem_secret_env('WS_LEXWARE_API_KEY'),
    ],
];
