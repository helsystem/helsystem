<?php
declare(strict_types=1);

// Lädt alle sensiblen Zugangsdaten zentral aus config/secrets.php und stellt sie
// weiterhin als CRED_* Konstanten bereit, damit der bestehende Code funktioniert.
if (!defined('HEL_SECURE_CONFIG_LOADER')) {
    define('HEL_SECURE_CONFIG_LOADER', true);
}

$helsystemSecrets = require __DIR__ . '/../config/secrets.php';

$secretMap = [
    'database' => [
        'host' => 'CRED_DB_HOST',
        'name' => 'CRED_DB_NAME',
        'user' => 'CRED_DB_USER',
        'pass' => 'CRED_DB_PASS',
    ],
    'smtp' => [
        'host'       => 'CRED_SMTP_HOST',
        'port'       => 'CRED_SMTP_PORT',
        'username'   => 'CRED_SMTP_USERNAME',
        'password'   => 'CRED_SMTP_PASSWORD',
        'encryption' => 'CRED_SMTP_ENCRYPTION',
    ],
    'imap' => [
        'host'             => 'CRED_IMAP_HOST',
        'port'             => 'CRED_IMAP_PORT',
        'encryption'       => 'CRED_IMAP_ENCRYPTION',
        'username'         => 'CRED_IMAP_USERNAME',
        'password'         => 'CRED_IMAP_PASSWORD',
        'folder'           => 'CRED_IMAP_FOLDER',
        'processed_folder' => 'CRED_IMAP_PROCESSED_FOLDER',
        'mark_seen'        => 'CRED_IMAP_MARK_SEEN',
        'max_per_run'      => 'CRED_IMAP_MAX_PER_RUN',
    ],
    'mailcow' => [
        'url'     => 'CRED_MAILCOW_URL',
        'api_key' => 'CRED_MAILCOW_API_KEY',
    ],
    'lexware' => [
        'login'  => 'CRED_LEXWARE_LOGIN',
        'apiKey' => 'CRED_LEXWARE_API_KEY',
    ],
];

foreach ($secretMap as $group => $mapping) {
    if (!isset($helsystemSecrets[$group])) {
        throw new RuntimeException(sprintf('Secret-Gruppe "%s" fehlt in config/secrets.php', $group));
    }

    foreach ($mapping as $key => $constant) {
        if (!array_key_exists($key, $helsystemSecrets[$group])) {
            throw new RuntimeException(sprintf('Schlüssel "%s" fehlt in Secret-Gruppe "%s"', $key, $group));
        }

        if (!defined($constant)) {
            define($constant, $helsystemSecrets[$group][$key]);
        }
    }
}
