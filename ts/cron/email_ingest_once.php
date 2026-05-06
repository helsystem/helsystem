<?php
require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/email_ingest.php';

$result = ingestTicketEmails($pdo);

echo json_encode($result);

$logFile = __DIR__ . '/email_ingest_debug.log';
file_put_contents($logFile, date('[Y-m-d H:i:s] ') . json_encode($result) . PHP_EOL, FILE_APPEND);
