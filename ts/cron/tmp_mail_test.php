<?php

declare(strict_types=1);

// Upload as /ts/cron/tmp_mail_test.php and call via web (browser) to test SMTP.

if (!defined('HEL_SECURE_CONFIG_LOADER')) {
    define('HEL_SECURE_CONFIG_LOADER', true);
}

require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/functions.php';

$to = 'info@helsystem.de';
$subject = 'TEST ticketsystem mail ' . date('c');
$html = '<p>Testmail vom Ticketsystem. Zeit: <strong>' . htmlspecialchars(date('c'), ENT_QUOTES, 'UTF-8') . '</strong></p>';
$text = 'Testmail vom Ticketsystem. Zeit: ' . date('c');

// No header() calls here because some includes may output before PHP opening tag.
// We only output plain text.

// Hard time limits so the request can't spin forever
@set_time_limit(15);
@ini_set('default_socket_timeout', '8');

try {
    $ok = sendEmail($to, 'Admin', $subject, $html, $text);
    echo $ok ? "OK\n" : "FAIL\n";
} catch (Throwable $e) {
    echo "EXCEPTION\n";
    echo $e->getMessage() . "\n";
}

