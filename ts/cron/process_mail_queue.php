<?php

declare(strict_types=1);

$root = dirname(__DIR__);

if (!defined('HEL_SECURE_CONFIG_LOADER')) {
    define('HEL_SECURE_CONFIG_LOADER', true);
}

require_once $root . '/inc/db.php';
require_once $root . '/inc/config.php';
require_once $root . '/inc/functions.php';
require_once $root . '/inc/ticket_mail.php';
require_once $root . '/inc/mail_queue.php';

$batchSize = 20;
$maxAttempts = 5;

try {
    ensureMailQueueTable($pdo);
    $jobs = fetchAndMarkMailQueueBatch($pdo, $batchSize, $maxAttempts);
} catch (Throwable $e) {
    error_log('Mail-Queue Worker Startfehler: ' . $e->getMessage());
    exit(1);
}

if (!$jobs) {
    exit(0);
}

error_log('Mail-Queue Worker: Starte Versand von ' . count($jobs) . ' Einträgen.');

foreach ($jobs as $job) {
    $id = (int)($job['id'] ?? 0);
    if ($id <= 0) {
        continue;
    }

    $to = (string)($job['recipient_email'] ?? '');
    $name = (string)($job['recipient_name'] ?? '');
    $subject = (string)($job['subject'] ?? '');
    $html = (string)($job['body_html'] ?? '');
    $text = (string)($job['body_text'] ?? '');

    try {
        $ok = sendTicketSystemEmail($to, $name, $subject, $html, $text);
        if ($ok) {
            markMailQueueSent($pdo, $id);
            error_log('Mail-Queue Worker: Mail erfolgreich versendet, queue_id=' . $id . ', to=' . $to);
        } else {
            markMailQueueFailed($pdo, $id, 'sendTicketSystemEmail lieferte false.');
            error_log('Mail-Queue Versand fehlgeschlagen (false), queue_id=' . $id . ', to=' . $to);
        }
    } catch (Throwable $e) {
        try {
            markMailQueueFailed($pdo, $id, $e->getMessage());
        } catch (Throwable $inner) {
            error_log('Mail-Queue Statusupdate fehlgeschlagen, queue_id=' . $id . ': ' . $inner->getMessage());
        }
        error_log('Mail-Queue Worker Fehler, queue_id=' . $id . ', to=' . $to . ': ' . $e->getMessage());
    }
}

exit(0);
