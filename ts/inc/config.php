<?php

declare(strict_types=1);

require_once __DIR__ . '/../../login/credentials.php';

// Datenbank
if (!defined('DB_HOST')) {
    define('DB_HOST', CRED_DB_HOST);
}
if (!defined('DB_NAME')) {
    define('DB_NAME', CRED_DB_NAME);
}
if (!defined('DB_USER')) {
    define('DB_USER', CRED_DB_USER);
}
if (!defined('DB_PASS')) {
    define('DB_PASS', CRED_DB_PASS);
}

// Allgemein
if (!defined('SUPPORT_EMAIL')) {
    define('SUPPORT_EMAIL', 'ticket@helsystem.com');
}
if (!defined('SITE_NAME')) {
    define('SITE_NAME', 'helsystem Ticketsystem');
}
if (!defined('SITE_URL')) {
    define('SITE_URL', 'https://www.helsystem.de');
}

date_default_timezone_set('Europe/Berlin');

// SMTP
if (!defined('SMTP_HOST')) {
    define('SMTP_HOST', CRED_SMTP_HOST);
}
if (!defined('SMTP_PORT')) {
    define('SMTP_PORT', (int) CRED_SMTP_PORT);
}
if (!defined('SMTP_USERNAME')) {
    define('SMTP_USERNAME', CRED_SMTP_USERNAME);
}
if (!defined('SMTP_PASSWORD')) {
    define('SMTP_PASSWORD', CRED_SMTP_PASSWORD);
}
if (!defined('SMTP_ENCRYPTION')) {
    define('SMTP_ENCRYPTION', CRED_SMTP_ENCRYPTION);
}

if (!defined('MAIL_FROM_EMAIL')) {
    define('MAIL_FROM_EMAIL', 'ticket@helsystem.com');
}
if (!defined('MAIL_FROM_NAME')) {
    define('MAIL_FROM_NAME', 'helsystem Ticketsystem');
}
if (!defined('ADMIN_EMAIL')) {
    define('ADMIN_EMAIL', 'ticket@helsystem.com');
}

// Lexware
if (!defined('LEXWARE_LOGIN')) {
    define('LEXWARE_LOGIN', CRED_LEXWARE_LOGIN);
}
if (!defined('LEXWARE_API_KEY')) {
    define('LEXWARE_API_KEY', CRED_LEXWARE_API_KEY);
}

if (!defined('DEBUG_MODE')) {
    define('DEBUG_MODE', false);
}

// IMAP
if (!defined('IMAP_HOST')) {
    define('IMAP_HOST', CRED_IMAP_HOST);
}
if (!defined('IMAP_PORT')) {
    define('IMAP_PORT', (int) CRED_IMAP_PORT);
}
if (!defined('IMAP_ENCRYPTION')) {
    define('IMAP_ENCRYPTION', CRED_IMAP_ENCRYPTION);
}
if (!defined('IMAP_USERNAME')) {
    define('IMAP_USERNAME', CRED_IMAP_USERNAME);
}
if (!defined('IMAP_PASSWORD')) {
    define('IMAP_PASSWORD', CRED_IMAP_PASSWORD);
}
if (!defined('IMAP_FOLDER')) {
    define('IMAP_FOLDER', CRED_IMAP_FOLDER);
}
if (!defined('IMAP_PROCESSED_FOLDER')) {
    define('IMAP_PROCESSED_FOLDER', CRED_IMAP_PROCESSED_FOLDER);
}
if (!defined('IMAP_MARK_SEEN')) {
    define('IMAP_MARK_SEEN', (bool) CRED_IMAP_MARK_SEEN);
}
if (!defined('IMAP_MAX_PER_RUN')) {
    define('IMAP_MAX_PER_RUN', (int) CRED_IMAP_MAX_PER_RUN);
}
