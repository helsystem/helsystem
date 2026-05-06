<?php
@set_time_limit(40);
define('HEL_SECURE_CONFIG_LOADER', true);
require dirname(__DIR__, 2) . '/ts/inc/db.php';
require dirname(__DIR__, 2) . '/ts/inc/config.php';
require dirname(__DIR__, 2) . '/ts/inc/functions.php';
require dirname(__DIR__, 2) . '/ts/inc/ticket_mail.php';
$ok = sendTicketSystemEmail('info@helsystem.de', 'Test', 'Queue Single Test ' . date('c'), '<p>Queue Single Test</p>', 'Queue Single Test');
echo 'RESULT=' . ($ok ? 'OK' : 'FAIL') . PHP_EOL;
