<?php
session_start();
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/config.php';
require_once __DIR__ . '/../inc/functions.php';
require_once __DIR__ . '/../inc/email_ingest.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
}
$summary = ingestTicketEmails($pdo);

if (!empty($summary['errors'])) {
    $_SESSION['error'] = implode(' • ', array_map(static fn($err) => (string) $err, $summary['errors']));
    header('Location: /ts/admin/dashboard.php');
    exit;
}

header('Location: /ts/admin/dashboard.php?imap=ok');
exit;
